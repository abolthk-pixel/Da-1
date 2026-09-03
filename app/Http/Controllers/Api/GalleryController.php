<?php

namespace App\Http\Controllers\Api;

use App\Models\Album;
use App\Models\MediaComment;
use App\Models\MediaFavorite;
use App\Models\MediaItem;
use App\Support\AppError;
use App\Support\AuditLogger;
use App\Support\Constants;
use App\Support\Helpers;
use App\Support\UploadService;
use Illuminate\Http\Request;

class GalleryController extends ApiController
{
    /* ================= Albums ================= */

    public function listAlbums(Request $request)
    {
        $query = Album::with('cover');
        if ($request->user()->role !== Constants::ROLES['admin'] && $request->user()->role !== Constants::ROLES['teacher']) {
            $query->where('is_public', true);
        }
        $albums = $query->orderByDesc('created_at')->get();

        $counts = MediaItem::selectRaw('album_id, COUNT(*) as count')
            ->whereIn('album_id', $albums->pluck('id')->all() ?: [-1])
            ->groupBy('album_id')
            ->pluck('count', 'album_id');

        $data = $albums->map(function ($a) use ($counts) {
            $arr = $a->toArray();
            $arr['mediaCount'] = (int) ($counts[$a->id] ?? 0);

            return $arr;
        });

        return response()->json(['success' => true, 'data' => $data]);
    }

    public function getAlbum(Request $request, $id)
    {
        $album = Album::with(['cover', 'albumCreator:id,first_name,last_name'])->find($id);
        if (! $album) {
            throw new AppError('آلبوم یافت نشد.', 404);
        }
        if (! $album->is_public && $request->user()->role !== Constants::ROLES['admin'] && $request->user()->role !== Constants::ROLES['teacher']) {
            throw new AppError('آلبوم یافت نشد.', 404);
        }

        return response()->json(['success' => true, 'data' => $album]);
    }

    public function createAlbum(Request $request)
    {
        $data = $this->body([
            'title' => 'required|string|max:150',
            'description' => 'nullable|string|max:500',
            'coverMediaId' => 'nullable|integer',
            'isPublic' => 'nullable|boolean',
        ]);
        $album = Album::create(array_merge($this->snake($data), ['created_by' => $request->user()->id]));
        AuditLogger::log($request, 'album.create', 'Album', $album->id, ['title' => $album->title]);

        return response()->json(['success' => true, 'message' => 'آلبوم ایجاد شد.', 'data' => $album], 201);
    }

    public function updateAlbum(Request $request, $id)
    {
        $album = Album::find($id);
        if (! $album) {
            throw new AppError('آلبوم یافت نشد.', 404);
        }
        $data = $this->body([
            'title' => 'sometimes|string|max:150',
            'description' => 'nullable|string|max:500',
            'coverMediaId' => 'nullable|integer',
            'isPublic' => 'nullable|boolean',
        ]);
        $album->update($this->snake($data));
        AuditLogger::log($request, 'album.update', 'Album', $album->id);

        return response()->json(['success' => true, 'message' => 'آلبوم به‌روزرسانی شد.', 'data' => $album]);
    }

    public function deleteAlbum(Request $request, $id)
    {
        $album = Album::find($id);
        if (! $album) {
            throw new AppError('آلبوم یافت نشد.', 404);
        }
        foreach (MediaItem::where('album_id', $album->id)->get() as $m) {
            UploadService::remove($m->url);
            if ($m->thumbnail_url) {
                UploadService::remove($m->thumbnail_url);
            }
        }
        $album->delete();
        AuditLogger::log($request, 'album.delete', 'Album', $id);

        return response()->json(['success' => true, 'message' => 'آلبوم حذف شد.']);
    }

    /* ================= Media ================= */

    public function uploadMedia(Request $request)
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

        $albumId = $request->input('albumId') ?: null;
        $created = [];
        foreach ($files as $file) {
            // Capture metadata BEFORE moving the file (store() relocates the
            // temp file, after which getSize/getMimeType would fail).
            $size = $file->getSize();
            $mime = $file->getMimeType();
            $title = $file->getClientOriginalName();
            $url = UploadService::store($file);
            $item = MediaItem::create([
                'album_id' => $albumId,
                'title' => $title,
                'type' => UploadService::classifyMime($mime ?: 'application/octet-stream'),
                'url' => $url,
                'mime_type' => $mime,
                'size_bytes' => $size,
                'is_public' => $request->input('isPublic') !== 'false',
                'uploaded_by' => $request->user()->id,
                'metadata' => ['originalName' => $title],
            ]);
            $created[] = $item;
        }
        AuditLogger::log($request, 'media.upload', 'MediaItem', null, ['count' => count($created), 'albumId' => $albumId]);

        return response()->json(['success' => true, 'message' => count($created).' مورد آپلود شد.', 'data' => $created], 201);
    }

    public function listMedia(Request $request)
    {
        [$page, $limit, $offset] = Helpers::paginate($request);

        $query = MediaItem::query();
        if ($request->query('albumId')) {
            $query->where('album_id', $request->query('albumId'));
        }
        if ($request->query('type')) {
            $query->where('type', $request->query('type'));
        }
        if ($request->user()->role !== Constants::ROLES['admin'] && $request->user()->role !== Constants::ROLES['teacher']) {
            $query->where('is_public', true);
        }

        $count = (clone $query)->count();
        $rows = $query->with(['uploader:id,first_name,last_name', 'album'])
            ->orderByDesc('created_at')
            ->offset($offset)
            ->limit($limit)
            ->get();

        $favoriteIds = MediaFavorite::where('user_id', $request->user()->id)->pluck('media_item_id')->map(fn ($v) => (string) $v)->all();
        $favoriteSet = array_flip($favoriteIds);

        $data = $rows->map(function ($m) use ($favoriteSet) {
            $arr = $m->toArray();
            $arr['isFavorite'] = isset($favoriteSet[(string) $m->id]);

            return $arr;
        });

        return response()->json(Helpers::paginated($data, $count, $page, $limit));
    }

    public function getMedia(Request $request, $id)
    {
        $item = MediaItem::with(['uploader:id,first_name,last_name', 'album'])->find($id);
        if (! $item) {
            throw new AppError('مورد یافت نشد.', 404);
        }
        if (! $item->is_public && $request->user()->role !== Constants::ROLES['admin'] && $request->user()->role !== Constants::ROLES['teacher']) {
            throw new AppError('مورد یافت نشد.', 404);
        }
        $isFavorite = MediaFavorite::where('media_item_id', $item->id)->where('user_id', $request->user()->id)->exists();
        $arr = $item->toArray();
        $arr['isFavorite'] = $isFavorite;

        return response()->json(['success' => true, 'data' => $arr]);
    }

    public function updateMedia(Request $request, $id)
    {
        $item = MediaItem::find($id);
        if (! $item) {
            throw new AppError('مورد یافت نشد.', 404);
        }
        $data = $this->body([
            'title' => 'nullable|string|max:200',
            'description' => 'nullable|string|max:500',
            'albumId' => 'nullable|integer',
            'tags' => 'nullable|array',
            'isPublic' => 'nullable|boolean',
        ]);
        $item->update($this->snake($data));
        AuditLogger::log($request, 'media.update', 'MediaItem', $item->id);

        return response()->json(['success' => true, 'message' => 'مورد به‌روزرسانی شد.', 'data' => $item]);
    }

    public function deleteMedia(Request $request, $id)
    {
        $item = MediaItem::find($id);
        if (! $item) {
            throw new AppError('مورد یافت نشد.', 404);
        }
        UploadService::remove($item->url);
        if ($item->thumbnail_url) {
            UploadService::remove($item->thumbnail_url);
        }
        $item->delete();
        AuditLogger::log($request, 'media.delete', 'MediaItem', $id);

        return response()->json(['success' => true, 'message' => 'مورد حذف شد.']);
    }

    /* ================= Favorites ================= */

    public function toggleFavorite(Request $request, $id)
    {
        $item = MediaItem::find($id);
        if (! $item) {
            throw new AppError('مورد یافت نشد.', 404);
        }
        $existing = MediaFavorite::where('media_item_id', $item->id)->where('user_id', $request->user()->id)->first();
        if ($existing) {
            $existing->delete();

            return response()->json(['success' => true, 'message' => 'از علاقه‌مندی‌ها حذف شد.', 'data' => ['isFavorite' => false]]);
        }
        MediaFavorite::create(['media_item_id' => $item->id, 'user_id' => $request->user()->id]);

        return response()->json(['success' => true, 'message' => 'به علاقه‌مندی‌ها اضافه شد.', 'data' => ['isFavorite' => true]], 201);
    }

    public function myFavorites(Request $request)
    {
        $rows = MediaFavorite::with('mediaItem.album')
            ->where('user_id', $request->user()->id)
            ->orderByDesc('created_at')
            ->get()
            ->pluck('mediaItem');

        return response()->json(['success' => true, 'data' => $rows]);
    }

    /* ================= Comments ================= */

    public function listComments(Request $request, $mediaId)
    {
        $rows = MediaComment::with('mediaCommenter:id,first_name,last_name')
            ->where('media_item_id', $mediaId)
            ->orderBy('created_at')
            ->limit(200)
            ->get();

        return response()->json(['success' => true, 'data' => $rows]);
    }

    public function createComment(Request $request, $mediaId)
    {
        $data = $this->body(['content' => 'required|string|max:1000']);
        $item = MediaItem::find($mediaId);
        if (! $item) {
            throw new AppError('مورد یافت نشد.', 404);
        }
        $comment = MediaComment::create([
            'media_item_id' => $item->id,
            'user_id' => $request->user()->id,
            'content' => $data['content'],
        ]);

        return response()->json(['success' => true, 'message' => 'نظر ثبت شد.', 'data' => $comment], 201);
    }

    public function deleteComment(Request $request, $id)
    {
        $comment = MediaComment::find($id);
        if (! $comment) {
            throw new AppError('نظر یافت نشد.', 404);
        }
        if ($request->user()->role !== Constants::ROLES['admin'] && (string) $comment->user_id !== (string) $request->user()->id) {
            throw new AppError('شما نمی‌توانید این نظر را حذف کنید.', 403);
        }
        $comment->delete();

        return response()->json(['success' => true, 'message' => 'نظر حذف شد.']);
    }

    /* ================= Stats ================= */

    public function stats(Request $request)
    {
        $albums = Album::count();
        $items = MediaItem::count();
        $favorites = MediaFavorite::count();
        $storage = MediaItem::sum('size_bytes') ?: 0;

        return response()->json(['success' => true, 'data' => [
            'albums' => $albums,
            'items' => $items,
            'favorites' => $favorites,
            'storageBytes' => $storage,
        ]]);
    }
}
