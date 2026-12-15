<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Public media (doctor/clinic image aur video) serve karta hai.
 *
 * Aam tor par `php artisan storage:link` ka symlink ye kaam karta hai,
 * lekin Windows/XAMPP par symlink aksar banta hi nahi aur /storage/...
 * URL 404 de deta hai, jis se profile par image/video nazar nahi aati.
 * Ye route usi URL par fallback hai: symlink ho to web server file
 * seedha de deta hai, na ho to ye controller de deta hai.
 *
 * Mehfooz hai: sirf storage/app/public (public disk) ke andar ki file
 * milti hai, path traversal band hai, aur private payment screenshot
 * is route se kabhi nahi mil sakta kyunke woh doosri disk par hai.
 */
class PublicMediaController extends Controller
{
    public function show(Request $request, string $path): BinaryFileResponse
    {
        $path = str_replace('\\', '/', urldecode($path));

        // Traversal aur ajeeb characters bilkul band.
        if ($path === '' || str_contains($path, '..') || str_contains($path, "\0") || str_starts_with($path, '/')) {
            abort(404);
        }

        $disk = Storage::disk('public');
        $root = realpath($disk->path(''));
        $fullPath = $root !== false ? realpath($disk->path($path)) : false;

        // File asal mein public disk ke andar hi honi chahiye.
        if ($root === false || $fullPath === false
            || ! str_starts_with($fullPath, $root.DIRECTORY_SEPARATOR)
            || ! is_file($fullPath)) {
            abort(404);
        }

        $mime = mime_content_type($fullPath) ?: 'application/octet-stream';

        // BinaryFileResponse video ke liye Range request bhi sambhalta
        // hai, is liye video seek/play sahi chalta hai.
        return response()->file($fullPath, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline; filename="'.basename($fullPath).'"',
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
