<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;

/**
 * Central upload pipeline — port of the Node backend's utils/upload.js.
 * Files land in <repo-root>/uploads (served by the /uploads/* static route
 * in routes/web.php) and get a random timestamped name; the original name
 * travels as metadata, never as the stored filename.
 */
class UploadService
{
    public const ALLOWED_MIME_TYPES = [
        // images
        'image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/svg+xml', 'image/avif',
        // documents
        'application/pdf', 'text/plain', 'text/csv', 'application/json',
        'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/vnd.ms-powerpoint', 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        // video
        'video/mp4', 'video/webm', 'video/quicktime',
        // audio
        'audio/webm', 'audio/ogg', 'audio/mpeg', 'audio/mp3', 'audio/wav', 'audio/x-wav', 'audio/mp4', 'audio/aac', 'audio/x-m4a',
        // archives
        'application/zip',
    ];

    public static function uploadDir(): string
    {
        return base_path('uploads');
    }

    public static function classifyMime(string $mime): string
    {
        if (str_starts_with($mime, 'image/')) {
            return 'image';
        }
        if (str_starts_with($mime, 'video/')) {
            return 'video';
        }
        if (str_starts_with($mime, 'audio/')) {
            return 'audio';
        }

        return 'document';
    }

    /**
     * Validates and stores a single uploaded file. Returns the public URL.
     *
     * @throws AppError 415 when the mime type is not allowed, 413 when too large
     */
    public static function store(UploadedFile $file, int $maxMb = 50): string
    {
        $mime = $file->getMimeType() ?: 'application/octet-stream';
        if (! in_array($mime, self::ALLOWED_MIME_TYPES, true)) {
            throw new AppError('نوع فایل مجاز نیست. فایل‌های تصویری، PDF، ورد، اکسل و ویدیو مجازند.', 415);
        }
        if ($file->getSize() > $maxMb * 1024 * 1024) {
            throw new AppError("حجم فایل نباید بیشتر از {$maxMb} مگابایت باشد.", 413);
        }

        $ext = strtolower(pathinfo($file->getClientOriginalName(), PATHINFO_EXTENSION));
        $ext = substr($ext, 0, 10);
        $name = time().'-'.bin2hex(random_bytes(8)).($ext ? '.'.$ext : '');

        $dir = self::uploadDir();
        if (! is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }
        $file->move($dir, $name);

        return '/uploads/'.$name;
    }

    /** Best-effort removal of a stored file by its public URL. */
    public static function remove(string $url): void
    {
        if (! $url) {
            return;
        }
        $base = basename($url);
        if (str_contains($base, '..') || str_contains($base, '/') || str_contains($base, '\\')) {
            return;
        }
        $full = self::uploadDir().DIRECTORY_SEPARATOR.$base;
        if (is_file($full)) {
            @unlink($full);
        }
    }
}
