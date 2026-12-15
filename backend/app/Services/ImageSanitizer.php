<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Upload hui tasveer ko GD se dobara encode karke save karta hai.
 *
 * Is se EXIF/GPS, camera maloomat aur doosre metadata nikal jate hain.
 * File ka naam hamesha random hota hai aur extension asal MIME type se
 * banti hai, user ke diye hue naam par bharosa nahi kiya jata.
 * Animated WebP/PNG pehla frame ban sakta hai; ye hifazat ke liye
 * jaan boojh kar rakha gaya hai.
 */
class ImageSanitizer
{
    private const MAX_PIXELS = 25_000_000;

    public function store(UploadedFile $file, string $disk, string $folder): string
    {
        $contents = $this->sanitize($file);
        $extension = match ($file->getMimeType()) {
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => 'jpg',
        };
        $path = trim($folder, '/').'/'.Str::random(48).'.'.$extension;

        if (! Storage::disk($disk)->put($path, $contents)) {
            throw new RuntimeException('Image could not be saved.');
        }

        return $path;
    }

    public function sanitize(UploadedFile $file): string
    {
        $path = $file->getRealPath();
        $info = $path ? @getimagesize($path) : false;
        if (! $info || ! in_array($info['mime'] ?? '', ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw ValidationException::withMessages([
                'file' => ['The uploaded image could not be read. Please upload a valid JPG, PNG or WebP image.'],
            ]);
        }
        if (($info[0] * $info[1]) > self::MAX_PIXELS) {
            throw ValidationException::withMessages([
                'file' => ['The uploaded image dimensions are too large.'],
            ]);
        }

        $image = match ($info['mime']) {
            'image/jpeg' => @imagecreatefromjpeg($path),
            'image/png' => @imagecreatefrompng($path),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
        };
        if (! $image) {
            throw ValidationException::withMessages([
                'file' => ['The uploaded image could not be processed. Please upload another image.'],
            ]);
        }

        try {
            if ($info['mime'] === 'image/jpeg') {
                $image = $this->applyExifOrientation($image, $path);
            }

            // PNG/WebP ki transparency mehfooz rakho.
            imagealphablending($image, false);
            imagesavealpha($image, true);

            ob_start();
            $ok = match ($info['mime']) {
                'image/png' => imagepng($image, null, 6),
                'image/webp' => function_exists('imagewebp') && imagewebp($image, null, 88),
                default => imagejpeg($image, null, 88),
            };
            $contents = ob_get_clean();
        } finally {
            imagedestroy($image);
        }

        if (! $ok || ! is_string($contents) || $contents === '') {
            throw new RuntimeException('Image could not be processed.');
        }

        return $contents;
    }

    private function applyExifOrientation($image, string $path)
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }
        $exif = @exif_read_data($path);
        $orientation = (int) ($exif['Orientation'] ?? 1);

        $rotated = match ($orientation) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => false,
        };
        if ($rotated) {
            imagedestroy($image);
            $image = $rotated;
        }
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, $orientation === 4 ? IMG_FLIP_VERTICAL : IMG_FLIP_HORIZONTAL);
        }

        return $image;
    }
}
