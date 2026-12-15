<?php

namespace App\Services;

use App\Support\MediaTypes;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Upload hui tasveer mehfooz tareeqay se save karta hai.
 *
 * JPG/PNG/WebP/GIF/BMP GD se dobara encode hoti hain taake
 * EXIF/GPS aur doosre metadata nikal jayein. Baaki formats
 * (SVG, AVIF, HEIC, HEIF, TIFF) randomized naam se save hote hain,
 * SVG mein se script aur event handler saaf kar diye jate hain.
 * File ka naam hamesha random hota hai aur extension asal MIME
 * type se banti hai, user ke diye hue naam par bharosa nahi hota.
 */
class ImageSanitizer
{
    private const MAX_PIXELS = 25_000_000;

    /** GD se dobara encode honay walay formats. */
    private const REENCODABLE = ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/bmp', 'image/x-ms-bmp'];

    public function store(UploadedFile $file, string $disk, string $folder): string
    {
        $contents = $this->sanitize($file);
        $extension = MediaTypes::imageExtension($file->getMimeType(), $file->getClientOriginalExtension());
        $path = trim($folder, '/').'/'.Str::random(48).'.'.$extension;

        if (! Storage::disk($disk)->put($path, $contents)) {
            throw new RuntimeException('Image could not be saved.');
        }

        return $path;
    }

    public function sanitize(UploadedFile $file): string
    {
        $mime = $file->getMimeType();
        $ext = strtolower($file->getClientOriginalExtension());
        // HEIC jaisay formats ko kuch server pehchante nahi, wahan
        // extension par bharosa hota hai (validation pehle ho chuki).
        if (! isset(MediaTypes::IMAGE_MIMES[$mime])
            && ! in_array($ext, MediaTypes::IMAGE_EXTENSIONS, true)) {
            throw ValidationException::withMessages([
                'file' => ['Please upload an image file (JPG, PNG, WebP, GIF, BMP, SVG, AVIF, HEIC or TIFF).'],
            ]);
        }
        if ($ext === 'svg' && $mime !== 'image/svg+xml') {
            $mime = 'image/svg+xml';
        }

        $path = $file->getRealPath();
        if (! $path || ! is_file($path)) {
            throw ValidationException::withMessages([
                'file' => ['The uploaded image could not be read. Please upload another image.'],
            ]);
        }

        if ($mime === 'image/svg+xml') {
            return $this->sanitizeSvg((string) file_get_contents($path));
        }

        if (! in_array($mime, self::REENCODABLE, true)) {
            // AVIF/HEIC/HEIF/TIFF: GD inhein nahi parh sakta, file
            // jaisi hai waisi randomized naam se save hogi.
            $contents = file_get_contents($path);
            if ($contents === false || $contents === '') {
                throw new RuntimeException('Image could not be processed.');
            }

            return $contents;
        }

        $info = @getimagesize($path);
        if (! $info) {
            // Kuch BMP/GIF variants getimagesize se na parhe jayein to
            // file ko reject karne ke bajaye jaisi hai save kar do.
            $contents = file_get_contents($path);

            return $contents === false ? throw new RuntimeException('Image could not be processed.') : $contents;
        }
        if (($info[0] * $info[1]) > self::MAX_PIXELS) {
            throw ValidationException::withMessages([
                'file' => ['The uploaded image dimensions are too large.'],
            ]);
        }

        $image = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($path),
            'image/png' => @imagecreatefrompng($path),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
            'image/gif' => @imagecreatefromgif($path),
            default => function_exists('imagecreatefrombmp') ? @imagecreatefrombmp($path) : false,
        };
        if (! $image) {
            $contents = file_get_contents($path);

            return $contents === false ? throw new RuntimeException('Image could not be processed.') : $contents;
        }

        try {
            if ($mime === 'image/jpeg') {
                $image = $this->applyExifOrientation($image, $path);
            }

            // PNG/WebP/GIF ki transparency mehfooz rakho.
            imagealphablending($image, false);
            imagesavealpha($image, true);

            ob_start();
            $ok = match ($mime) {
                'image/png' => imagepng($image, null, 6),
                'image/webp' => function_exists('imagewebp') && imagewebp($image, null, 88),
                'image/gif' => imagegif($image),
                'image/bmp', 'image/x-ms-bmp' => function_exists('imagebmp') && imagebmp($image),
                default => imagejpeg($image, null, 88),
            };
            $contents = ob_get_clean();
        } finally {
            imagedestroy($image);
        }

        if (! $ok || ! is_string($contents) || $contents === '') {
            $raw = file_get_contents($path);
            if ($raw === false || $raw === '') {
                throw new RuntimeException('Image could not be processed.');
            }

            return $raw;
        }

        return $contents;
    }

    /** SVG mein se script, event handler aur javascript: link hatao. */
    private function sanitizeSvg(string $svg): string
    {
        if (! str_contains(strtolower($svg), '<svg')) {
            throw ValidationException::withMessages([
                'file' => ['The uploaded SVG image could not be read.'],
            ]);
        }
        $svg = preg_replace('#<script\b[^>]*>.*?</script\s*>#is', '', $svg) ?? $svg;
        $svg = preg_replace('#<foreignObject\b[^>]*>.*?</foreignObject\s*>#is', '', $svg) ?? $svg;
        $svg = preg_replace('/\son\w+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $svg) ?? $svg;
        $svg = preg_replace('/(href|xlink:href)\s*=\s*("|\')\s*javascript:[^"\']*\2/i', '$1="#"', $svg) ?? $svg;

        return $svg;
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
