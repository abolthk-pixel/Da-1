<?php

namespace App\Http\Controllers\Api;

use App\Models\FileFolder;
use App\Models\FileItem;
use App\Models\FileShare;
use App\Models\FileVersion;
use App\Support\AppError;
use App\Support\AuditLogger;
use App\Support\Constants;
use App\Support\Helpers;
use App\Support\UploadService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class FileController extends ApiController
{
    private function scopeWhere(Request $request, array $extra = []): array
    {
        if ($request->user()->role === Constants::ROLES['admin']) {
            return $extra;
        }
        $sharedIds = FileShare::where('shared_with_user_id', $request->user()->id)->pluck('file_item_id')->all();

        return array_merge($extra, [
            fn ($q) => $q->where('uploaded_by', $request->user()->id)->orWhereIn('id', $sharedIds),
        ]);
    }

    private function assertCanAccessFile(Request $request, FileItem $file): void
    {
        if ($request->user()->role === Constants::ROLES['admin']) {
            return;
        }
        if ((string) $file->uploaded_by === (string) $request->user()->id) {
            return;
        }
        $shared = FileShare::where('file_item_id', $file->id)->where('shared_with_user_id', $request->user()->id)->exists();
        if ($shared) {
            return;
        }
        throw new AppError('شما دسترسی لازم به این فایل را ندارید.', 403);
    }

    private function assertOwnsFile(Request $request, FileItem $file): void
    {
        if ($request->user()->role === Constants::ROLES['admin']) {
            return;
        }
        if ((string) $file->uploaded_by !== (string) $request->user()->id) {
            throw new AppError('شما فقط فایل‌های خودتان را می‌توانید تغییر دهید.', 403);
        }
    }

    private function assertOwnsFolder(Request $request, FileFolder $folder): void
    {
        if ($request->user()->role === Constants::ROLES['admin']) {
            return;
        }
        if ((string) $folder->created_by !== (string) $request->user()->id) {
            throw new AppError('شما فقط پوشه‌های خودتان را می‌توانید تغییر دهید.', 403);
        }
    }

    private function assertTargetFolder(Request $request, $folderId): void
    {
        if (! $folderId) {
            return;
        }
        $target = FileFolder::find($folderId);
        if (! $target || $target->is_trashed) {
            throw new AppError('پوشه‌ی مقصد یافت نشد.', 404);
        }
        if ($request->user()->role !== Constants::ROLES['admin'] && (string) $target->created_by !== (string) $request->user()->id) {
            throw new AppError('شما فقط می‌توانید به پوشه‌های خودتان منتقل کنید.', 403);
        }
    }

    /* ================= Folders ================= */

    public function listFolders(Request $request)
    {
        $query = FileFolder::query();
        if ($request->user()->role !== Constants::ROLES['admin']) {
            $sharedIds = FileShare::where('shared_with_user_id', $request->user()->id)->pluck('file_item_id')->all();
            $query->where(fn (Builder $q) => $q->where('created_by', $request->user()->id)->orWhereIn('id', $sharedIds));
        }
        $query->where('is_trashed', false);
        $query->where('parent_id', $request->query('parentId') ?: null);
        $rows = $query->orderBy('name')->get();

        return response()->json(['success' => true, 'data' => $rows]);
    }

    public function createFolder(Request $request)
    {
        $data = $this->body([
            'name' => 'required|string|max:150',
            'parentId' => 'nullable|integer',
        ]);
        $folder = FileFolder::create(array_merge($this->snake($data), ['created_by' => $request->user()->id]));
        AuditLogger::log($request, 'folder.create', 'FileFolder', $folder->id);

        return response()->json(['success' => true, 'message' => 'پوشه ایجاد شد.', 'data' => $folder], 201);
    }

    public function updateFolder(Request $request, $id)
    {
        $folder = FileFolder::find($id);
        if (! $folder) {
            throw new AppError('پوشه یافت نشد.', 404);
        }
        $this->assertOwnsFolder($request, $folder);
        $data = $this->body([
            'name' => 'sometimes|string|max:150',
            'parentId' => 'nullable|integer',
        ]);
        $folder->update($this->snake($data));

        return response()->json(['success' => true, 'message' => 'پوشه به‌روزرسانی شد.', 'data' => $folder]);
    }

    public function trashFolder(Request $request, $id)
    {
        $folder = FileFolder::find($id);
        if (! $folder) {
            throw new AppError('پوشه یافت نشد.', 404);
        }
        $this->assertOwnsFolder($request, $folder);
        $folder->update(['is_trashed' => true, 'trashed_at' => now()]);
        FileItem::where('folder_id', $folder->id)->update(['is_trashed' => true, 'trashed_at' => now()]);
        AuditLogger::log($request, 'folder.trash', 'FileFolder', $folder->id);

        return response()->json(['success' => true, 'message' => 'پوشه به سطل زباله منتقل شد.']);
    }

    public function restoreFolder(Request $request, $id)
    {
        $folder = FileFolder::find($id);
        if (! $folder) {
            throw new AppError('پوشه یافت نشد.', 404);
        }
        $this->assertOwnsFolder($request, $folder);
        $folder->update(['is_trashed' => false, 'trashed_at' => null]);
        FileItem::where('folder_id', $folder->id)->update(['is_trashed' => false, 'trashed_at' => null]);

        return response()->json(['success' => true, 'message' => 'پوشه بازیابی شد.']);
    }

    /* ================= Files ================= */

    public function uploadFiles(Request $request)
    {
        $files = $request->file('files', []);
        if (! is_array($files)) {
            $files = [$files];
        }
        $files = array_values(array_filter($files));
        if (! count($files)) {
            throw new AppError('هیچ فایلی ارسال نشده است.', 422);
        }
        if (count($files) > 20) {
            throw new AppError('حداکثر ۲۰ فایل را می‌توانید آپلود کنید.', 422);
        }
        $folderId = $request->input('folderId') ?: null;
        $created = [];
        foreach ($files as $file) {
            // Capture metadata BEFORE moving the file (store() relocates the
            // temp file, after which getSize/getMimeType would fail).
            $size = $file->getSize();
            $mime = $file->getMimeType();
            $name = $file->getClientOriginalName();
            $item = FileItem::create([
                'name' => $name,
                'folder_id' => $folderId,
                'url' => UploadService::store($file),
                'size_bytes' => $size,
                'mime_type' => $mime,
                'uploaded_by' => $request->user()->id,
            ]);
            $created[] = $item;
        }
        AuditLogger::log($request, 'file.upload', 'FileItem', null, ['count' => count($created), 'folderId' => $folderId]);

        return response()->json(['success' => true, 'message' => count($created).' فایل آپلود شد.', 'data' => $created], 201);
    }

    public function listFiles(Request $request)
    {
        [$page, $limit, $offset] = Helpers::paginate($request);

        $query = FileItem::query();
        if ($request->user()->role !== Constants::ROLES['admin']) {
            $sharedIds = FileShare::where('shared_with_user_id', $request->user()->id)->pluck('file_item_id')->all();
            $query->where(fn (Builder $q) => $q->where('uploaded_by', $request->user()->id)->orWhereIn('id', $sharedIds));
        }
        $query->where('is_trashed', $request->query('trash') === 'true');
        if ($request->query('folderId')) {
            $query->where('folder_id', $request->query('folderId'));
        } elseif ($request->query('favorites') !== 'true') {
            $query->whereNull('folder_id');
        }
        if ($request->query('favorites') === 'true') {
            $query->where('is_favorite', true);
        }

        if ($request->query('sort') === 'name') {
            $query->orderBy('name');
        } elseif ($request->query('sort') === 'size') {
            $query->orderByDesc('size_bytes');
        } elseif ($request->query('sort') === 'updated') {
            $query->orderByDesc('updated_at');
        } else {
            $query->orderByDesc('created_at');
        }

        $count = (clone $query)->count();
        $rows = $query->with(['uploader:id,first_name,last_name', 'shares'])
            ->offset($offset)->limit($limit)->get();

        return response()->json(Helpers::paginated($rows, $count, $page, $limit));
    }

    public function getFile(Request $request, $id)
    {
        $file = FileItem::with(['uploader:id,first_name,last_name', 'folder', 'shares', 'versions'])->find($id);
        if (! $file) {
            throw new AppError('فایل یافت نشد.', 404);
        }
        $this->assertCanAccessFile($request, $file);

        return response()->json(['success' => true, 'data' => $file]);
    }

    public function updateFile(Request $request, $id)
    {
        $file = FileItem::find($id);
        if (! $file) {
            throw new AppError('فایل یافت نشد.', 404);
        }
        if ($request->user()->role !== Constants::ROLES['admin'] && (string) $file->uploaded_by !== (string) $request->user()->id) {
            throw new AppError('شما فقط فایل‌های خودتان را می‌توانید ویرایش کنید.', 403);
        }
        $data = $this->body([
            'name' => 'sometimes|string|max:255',
            'folderId' => 'nullable|integer',
            'isFavorite' => 'nullable|boolean',
        ]);
        if (isset($data['folderId'])) {
            $this->assertTargetFolder($request, $data['folderId']);
        }
        $file->update($this->snake($data));

        return response()->json(['success' => true, 'message' => 'فایل به‌روزرسانی شد.', 'data' => $file]);
    }

    public function moveFile(Request $request, $id)
    {
        $file = FileItem::find($id);
        if (! $file) {
            throw new AppError('فایل یافت نشد.', 404);
        }
        if ($request->user()->role !== Constants::ROLES['admin'] && (string) $file->uploaded_by !== (string) $request->user()->id) {
            throw new AppError('شما فقط فایل‌های خودتان را می‌توانید جابه‌جا کنید.', 403);
        }
        $data = $this->body(['folderId' => 'nullable|integer']);
        $folderId = $data['folderId'] ?? null;
        $this->assertTargetFolder($request, $folderId);
        $file->update(['folder_id' => $folderId]);
        AuditLogger::log($request, 'file.move', 'FileItem', $file->id, ['toFolder' => $folderId]);

        return response()->json(['success' => true, 'message' => 'فایل منتقل شد.', 'data' => $file]);
    }

    public function copyFile(Request $request, $id)
    {
        $file = FileItem::find($id);
        if (! $file) {
            throw new AppError('فایل یافت نشد.', 404);
        }
        if ($request->user()->role !== Constants::ROLES['admin'] && (string) $file->uploaded_by !== (string) $request->user()->id) {
            throw new AppError('شما فقط فایل‌های خودتان را می‌توانید کپی کنید.', 403);
        }
        $data = $this->body(['folderId' => 'nullable|integer']);
        $folderId = $data['folderId'] ?? $file->folder_id;
        $this->assertTargetFolder($request, $folderId);
        $copy = FileItem::create([
            'name' => $file->name,
            'folder_id' => $folderId,
            'url' => $file->url,
            'size_bytes' => $file->size_bytes,
            'mime_type' => $file->mime_type,
            'version' => 1,
            'uploaded_by' => $request->user()->id,
        ]);
        AuditLogger::log($request, 'file.copy', 'FileItem', $copy->id, ['source' => $file->id, 'toFolder' => $folderId]);

        return response()->json(['success' => true, 'message' => 'کپی فایل ساخته شد.', 'data' => $copy], 201);
    }

    public function toggleFavorite(Request $request, $id)
    {
        $file = FileItem::find($id);
        if (! $file) {
            throw new AppError('فایل یافت نشد.', 404);
        }
        $this->assertCanAccessFile($request, $file);
        $next = ! $file->is_favorite;
        $file->update(['is_favorite' => $next]);

        return response()->json([
            'success' => true,
            'message' => $next ? 'به علاقه‌مندی‌ها اضافه شد.' : 'از علاقه‌مندی‌ها حذف شد.',
            'data' => ['isFavorite' => $next],
        ]);
    }

    public function uploadVersion(Request $request, $id)
    {
        $file = FileItem::find($id);
        if (! $file) {
            throw new AppError('فایل یافت نشد.', 404);
        }
        $this->assertOwnsFile($request, $file);
        $newFile = $request->file('file');
        if (! $newFile) {
            throw new AppError('فایل جدید ارسال نشده است.', 422);
        }
        FileVersion::create([
            'file_item_id' => $file->id,
            'version' => $file->version,
            'url' => $file->url,
            'size_bytes' => $file->size_bytes,
            'uploaded_by' => $file->uploaded_by,
        ]);
        UploadService::remove($file->url);
        $newSize = $newFile->getSize();
        $newMime = $newFile->getMimeType();
        $newName = $newFile->getClientOriginalName();
        $newUrl = UploadService::store($newFile);
        $file->update([
            'url' => $newUrl,
            'size_bytes' => $newSize,
            'mime_type' => $newMime,
            'name' => $newName,
            'version' => $file->version + 1,
        ]);
        AuditLogger::log($request, 'file.newVersion', 'FileItem', $file->id, ['version' => $file->version]);

        return response()->json(['success' => true, 'message' => 'نسخه‌ی جدید ذخیره شد.', 'data' => $file]);
    }

    public function trashFile(Request $request, $id)
    {
        $file = FileItem::find($id);
        if (! $file) {
            throw new AppError('فایل یافت نشد.', 404);
        }
        $this->assertOwnsFile($request, $file);
        $file->update(['is_trashed' => true, 'trashed_at' => now()]);
        AuditLogger::log($request, 'file.trash', 'FileItem', $file->id);

        return response()->json(['success' => true, 'message' => 'فایل به سطل زباله منتقل شد.']);
    }

    public function restoreFile(Request $request, $id)
    {
        $file = FileItem::find($id);
        if (! $file) {
            throw new AppError('فایل یافت نشد.', 404);
        }
        $this->assertOwnsFile($request, $file);
        $file->update(['is_trashed' => false, 'trashed_at' => null]);

        return response()->json(['success' => true, 'message' => 'فایل بازیابی شد.']);
    }

    public function deleteFile(Request $request, $id)
    {
        $file = FileItem::find($id);
        if (! $file) {
            throw new AppError('فایل یافت نشد.', 404);
        }
        $this->assertOwnsFile($request, $file);
        UploadService::remove($file->url);
        $file->delete();
        AuditLogger::log($request, 'file.delete', 'FileItem', $id);

        return response()->json(['success' => true, 'message' => 'فایل برای همیشه حذف شد.']);
    }

    /* ================= Shares ================= */

    public function listShares(Request $request)
    {
        $query = FileShare::query();
        if ($request->user()->role !== Constants::ROLES['admin']) {
            $query->where('created_by', $request->user()->id);
        }
        if ($request->query('fileId')) {
            $query->where('file_item_id', $request->query('fileId'));
        }
        $rows = $query->with(['fileItem:id,name', 'sharedWith:id,first_name,last_name'])
            ->orderByDesc('created_at')
            ->get();

        return response()->json(['success' => true, 'data' => $rows]);
    }

    public function createShare(Request $request, $fileId)
    {
        $data = $this->body([
            'sharedWithUserId' => 'nullable|integer',
            'permission' => 'nullable|in:view,edit',
        ]);
        $file = FileItem::find($fileId);
        if (! $file) {
            throw new AppError('فایل یافت نشد.', 404);
        }
        $this->assertOwnsFile($request, $file);
        $share = FileShare::create([
            'file_item_id' => $file->id,
            'shared_with_user_id' => $data['sharedWithUserId'] ?? null,
            'permission' => $data['permission'] ?? 'view',
            'token' => bin2hex(random_bytes(24)),
            'created_by' => $request->user()->id,
        ]);
        AuditLogger::log($request, 'file.share', 'FileShare', $share->id);

        return response()->json(['success' => true, 'message' => 'اشتراک‌گذاری انجام شد.', 'data' => $share], 201);
    }

    public function revokeShare(Request $request, $id)
    {
        $share = FileShare::find($id);
        if (! $share) {
            throw new AppError('اشتراک یافت نشد.', 404);
        }
        if ($request->user()->role !== Constants::ROLES['admin'] && (string) $share->created_by !== (string) $request->user()->id) {
            throw new AppError('شما فقط اشتراک‌های خودتان را می‌توانید لغو کنید.', 403);
        }
        $share->delete();
        AuditLogger::log($request, 'file.revokeShare', 'FileShare', $id);

        return response()->json(['success' => true, 'message' => 'اشتراک لغو شد.']);
    }

    public function accessByToken(Request $request, $token)
    {
        $share = FileShare::with('fileItem')->where('token', $token)->first();
        if (! $share) {
            throw new AppError('لینک اشتراک نامعتبر است.', 404);
        }
        if ($request->query('download') === '1' && $share->fileItem) {
            $base = basename($share->fileItem->url);

            return redirect('/uploads/'.$base.'?download=1');
        }

        return response()->json(['success' => true, 'data' => ['file' => $share->fileItem, 'permission' => $share->permission]]);
    }

    /* ================= Search & storage ================= */

    public function searchFiles(Request $request)
    {
        $q = $request->query('q') ?: '';
        $filesQuery = FileItem::query();
        $foldersQuery = FileFolder::query();
        if ($request->user()->role !== Constants::ROLES['admin']) {
            $sharedIds = FileShare::where('shared_with_user_id', $request->user()->id)->pluck('file_item_id')->all();
            $filesQuery->where(fn (Builder $q2) => $q2->where('uploaded_by', $request->user()->id)->orWhereIn('id', $sharedIds));
            $foldersQuery->where(fn (Builder $q2) => $q2->where('created_by', $request->user()->id)->orWhereIn('id', $sharedIds));
        }
        $filesQuery->where('is_trashed', false);
        if ($q) {
            $filesQuery->where('name', 'like', '%'.$q.'%');
            $foldersQuery->where('name', 'like', '%'.$q.'%');
        }
        $files = $filesQuery->orderByDesc('updated_at')->limit(50)->get();
        $folders = $foldersQuery->where('is_trashed', false)->limit(20)->get();

        return response()->json(['success' => true, 'data' => ['files' => $files, 'folders' => $folders]]);
    }

    public function storageStats(Request $request)
    {
        $sharedIds = [];
        if ($request->user()->role !== Constants::ROLES['admin']) {
            $sharedIds = FileShare::where('shared_with_user_id', $request->user()->id)->pluck('file_item_id')->all();
        }

        $base = function (Builder $q) use ($request, $sharedIds) {
            if ($request->user()->role !== Constants::ROLES['admin']) {
                $q->where(fn ($q2) => $q2->where('uploaded_by', $request->user()->id)->orWhereIn('id', $sharedIds));
            }
        };

        $fileQuery = FileItem::query();
        $base($fileQuery);
        $totalFiles = (clone $fileQuery)->where('is_trashed', false)->count();
        $totalSize = (clone $fileQuery)->where('is_trashed', false)->sum('size_bytes') ?: 0;
        $trashedFiles = (clone $fileQuery)->where('is_trashed', true)->count();
        $sharedFiles = FileShare::where('created_by', $request->user()->id)->count();

        $folderQuery = FileFolder::query();
        if ($request->user()->role !== Constants::ROLES['admin']) {
            $folderQuery->where(fn ($q2) => $q2->where('created_by', $request->user()->id)->orWhereIn('id', $sharedIds));
        }
        $totalFolders = $folderQuery->where('is_trashed', false)->count();

        return response()->json(['success' => true, 'data' => [
            'totalFiles' => $totalFiles,
            'totalSize' => $totalSize,
            'trashedFiles' => $trashedFiles,
            'sharedFiles' => $sharedFiles,
            'totalFolders' => $totalFolders,
        ]]);
    }
}
