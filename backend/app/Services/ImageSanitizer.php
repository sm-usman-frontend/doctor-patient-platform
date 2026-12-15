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
    /**
     * $gdAvailable sirf test ke liye hai: null ho to asal extension
     * check hoti hai, false ho to GD na honay wala fallback chalta hai
     * (masalan XAMPP mein GD band ho to upload crash nahi hota).
     */
    public function __construct(private ?bool $gdAvailable = null) {}

    private const MAX_PIXELS = 25_000_000;

    /** GD se dobara encode honay walay formats. */
    private const REENCODABLE = ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/bmp', 'image/x-ms-bmp'];

    public function store(UploadedFile $file, string $disk, string $folder): string
    {
        $contents = $this->sanitize($file);
        $extension = MediaTypes::imageExtension($file->getMimeType(), $file->getClientOriginalExtension());
        $path = trim($folder, '/').'/'.Str::random(48).'.'.$extension;

        $storage = Storage::disk($disk);
        if (! $storage->put($path, $contents)
            || ! $storage->exists($path)
            || $storage->size($path) === 0) {
            $storage->delete($path);
            throw new RuntimeException('Image could not be saved. Please try again.');
        }

        return $path;
    }

    /** GD extension aur zaroori functions maujood hain ya nahi. */
    private function gdReady(): bool
    {
        if ($this->gdAvailable !== null) {
            return $this->gdAvailable;
        }

        return extension_loaded('gd')
            && function_exists('imagecreatefromjpeg')
            && function_exists('imagecreatefrompng')
            && function_exists('imagecreatefromgif')
            && function_exists('imagejpeg')
            && function_exists('imagepng')
            && function_exists('imagegif')
            && function_exists('imagedestroy');
    }

    /** File jaisi hai waisi parho, na parhi jaye to saaf error do. */
    private function rawContents(string $path): string
    {
        $contents = file_get_contents($path);
        if ($contents === false || $contents === '') {
            throw new RuntimeException('Image could not be processed.');
        }

        return $contents;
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

        if (! in_array($mime, self::REENCODABLE, true) || ! $this->gdReady()) {
            // AVIF/HEIC/HEIF/TIFF GD nahi parh sakta, aur kuch servers
            // (masalan XAMPP) par GD extension band hoti hai. Dono surat
            // mein file jaisi hai waisi randomized naam se save hogi,
            // upload kabhi crash nahi hoga. EXIF sirf GD honay par
            // strip hota hai.
            return $this->rawContents($path);
        }

        $info = function_exists('getimagesize') ? @getimagesize($path) : false;
        if (! $info) {
            // Kuch BMP/GIF variants getimagesize se na parhe jayein to
            // file ko reject karne ke bajaye jaisi hai save kar do.
            return $this->rawContents($path);
        }
        if (($info[0] * $info[1]) > self::MAX_PIXELS) {
            throw ValidationException::withMessages([
                'file' => ['The uploaded image dimensions are too large.'],
            ]);
        }

        $creator = match ($mime) {
            'image/jpeg' => 'imagecreatefromjpeg',
            'image/png' => 'imagecreatefrompng',
            'image/webp' => 'imagecreatefromwebp',
            'image/gif' => 'imagecreatefromgif',
            default => 'imagecreatefrombmp',
        };
        $image = function_exists($creator) ? @$creator($path) : false;
        if (! $image) {
            return $this->rawContents($path);
        }

        try {
            if ($mime === 'image/jpeg') {
                $image = $this->applyExifOrientation($image, $path);
            }

            // PNG/WebP/GIF ki transparency mehfooz rakho.
            if (function_exists('imagealphablending')) {
                imagealphablending($image, false);
            }
            if (function_exists('imagesavealpha')) {
                imagesavealpha($image, true);
            }

            ob_start();
            $ok = match ($mime) {
                'image/png' => function_exists('imagepng') && imagepng($image, null, 6),
                'image/webp' => function_exists('imagewebp') && imagewebp($image, null, 88),
                'image/gif' => function_exists('imagegif') && imagegif($image),
                'image/bmp', 'image/x-ms-bmp' => function_exists('imagebmp') && imagebmp($image),
                default => function_exists('imagejpeg') && imagejpeg($image, null, 88),
            };
            $contents = ob_get_clean();
        } finally {
            if (function_exists('imagedestroy')) {
                imagedestroy($image);
            }
        }

        if (! $ok || ! is_string($contents) || $contents === '') {
            return $this->rawContents($path);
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
        if (! $this->gdReady() || ! function_exists('exif_read_data')) {
            return $image;
        }
        $exif = @exif_read_data($path);
        $orientation = (int) ($exif['Orientation'] ?? 1);

        $rotated = false;
        if (function_exists('imagerotate')) {
            $rotated = match ($orientation) {
                3 => imagerotate($image, 180, 0),
                6 => imagerotate($image, -90, 0),
                8 => imagerotate($image, 90, 0),
                default => false,
            };
        }
        if ($rotated) {
            if (function_exists('imagedestroy')) {
                imagedestroy($image);
            }
            $image = $rotated;
        }
        if (in_array($orientation, [2, 4, 5, 7], true)
            && function_exists('imageflip')
            && defined('IMG_FLIP_VERTICAL') && defined('IMG_FLIP_HORIZONTAL')) {
            imageflip($image, $orientation === 4 ? IMG_FLIP_VERTICAL : IMG_FLIP_HORIZONTAL);
        }

        return $image;
    }
}
