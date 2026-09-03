<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web routes — uploads + built-frontend serving (SPA-only)
|--------------------------------------------------------------------------
|
| The React SPA (frontend/dist) is the ONLY UI: every path serves index.html
| so direct URLs and hard refreshes render the same React app (JWT auth).
| The old Blade pages (resources/views/*.blade.php with session auth) are
| intentionally NOT registered anymore; the controllers/views remain in the
| repo as dormant code in case they are ever needed again.
*/


/* ---------------- Static uploads (/uploads/*) ---------------- */
Route::get('uploads/{path}', function ($path) {
    $base = realpath(base_path('uploads'));
    if (! $base) {
        abort(404);
    }
    $file = realpath($base.'/'.$path);
    if (! $file || ! str_starts_with($file, $base)) {
        abort(404);
    }

    return response()->file($file);
})->where('path', '.*');

/* ---------------- Serve built frontend (production) ----------------
   The SPA is a Vite/React build. Vite emits hashed asset files under
   /assets/* and a single root index.html; every other path is a client
   route, so we serve index.html for anything that isn't a real file.
   NOTE: base_path() is used instead of realpath() because this Windows
   checkout lives under a path containing emoji, and PHP's realpath()
   fails on such paths.
---------------------------------------------------------------------*/
$frontendDist = base_path('frontend/dist');

// Hashed build assets (JS/CSS/fonts/images) — serve with a long cache.
Route::get('assets/{file}', function ($file) use ($frontendDist) {
    // Normalize the path and forbid traversal.
    $full = $frontendDist.'/assets/'.$file;
    $allowed = $frontendDist.'/assets/';
    if (str_contains($file, '..') || ! str_starts_with($full, $allowed) || ! is_file($full)) {
        abort(404);
    }
    $mime = [
        'js' => 'application/javascript',
        'css' => 'text/css',
        'json' => 'application/json',
        'html' => 'text/html',
        'svg' => 'image/svg+xml',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'woff' => 'font/woff',
        'woff2' => 'font/woff2',
        'ttf' => 'font/ttf',
        'ico' => 'image/x-icon',
    ];
    $ext = strtolower(pathinfo($full, PATHINFO_EXTENSION));
    $contentType = $mime[$ext] ?? null;

    $response = response()->file($full, ['Cache-Control' => 'public, max-age=31536000, immutable']);
    if ($contentType) {
        $response->headers->set('Content-Type', $contentType);
    }
    return $response;
})->where('file', '.*');

// index.html + SPA fallback.
// Serve index.html VERBATIM (no ?v= cache-busters): a query string on the
// entry <script> URL would split it into two browser module records — the
// code-split page chunks import it by its plain URL, so the provider and
// consumers would land in different React Query instances. Cache safety is
// handled by the no-store header below (fresh index every load) and by
// Vite's content-hashed asset filenames (immutable max-age is harmless).
Route::get('/{path?}', function () use ($frontendDist) {
    $index = $frontendDist.'/index.html';
    if (is_file($index)) {
        return response(file_get_contents($index), 200, [
            'Content-Type' => 'text/html; charset=utf-8',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
        ]);
    }
    return response()->json(['success' => false, 'message' => 'مسیر موردنظر یافت نشد.'], 404);
})->where('path', '.*');
