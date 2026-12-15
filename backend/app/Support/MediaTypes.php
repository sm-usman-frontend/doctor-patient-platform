<?php

namespace App\Support;

/**
 * Upload formats ki ek hi jagah list.
 *
 * User ki khwahish hai ke image/video kisi aam format mein ho to
 * accept ho. Sirf ye mehfooz image/video formats allowed hain,
 * executable ya script file (php, exe, js, html waghera) kabhi nahi.
 */
class MediaTypes
{
    /** MIME => extension */
    public const IMAGE_MIMES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
        'image/bmp' => 'bmp',
        'image/x-ms-bmp' => 'bmp',
        'image/svg+xml' => 'svg',
        'image/avif' => 'avif',
        'image/heic' => 'heic',
        'image/heif' => 'heif',
        'image/heic-sequence' => 'heic',
        'image/heif-sequence' => 'heif',
        'image/tiff' => 'tiff',
    ];

    /** MIME => extension */
    public const VIDEO_MIMES = [
        'video/mp4' => 'mp4',
        'video/quicktime' => 'mov',
        'video/webm' => 'webm',
        'video/x-msvideo' => 'avi',
        'video/avi' => 'avi',
        'video/x-matroska' => 'mkv',
        'video/x-m4v' => 'm4v',
        'video/mp4v-es' => 'mp4',
        'video/3gpp' => '3gp',
        'video/3gpp2' => '3gp',
        'video/x-ms-wmv' => 'wmv',
        'video/x-flv' => 'flv',
        'video/mpeg' => 'mpg',
    ];

    public const IMAGE_EXTENSIONS = [
        'jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp', 'svg', 'avif',
        'heic', 'heif', 'tif', 'tiff',
    ];

    public const VIDEO_EXTENSIONS = [
        'mp4', 'mov', 'webm', 'avi', 'mkv', 'm4v', '3gp', 'wmv', 'flv', 'mpg', 'mpeg',
    ];

    /** Ye MIME kabhi accept nahi, chahe extension kuch bhi ho. */
    private const DANGEROUS_MIMES = [
        'text/x-php', 'application/x-php', 'application/x-httpd-php',
        'text/html', 'application/xhtml+xml', 'text/javascript',
        'application/javascript', 'application/x-javascript',
        'application/x-executable', 'application/x-msdownload',
        'application/x-sh', 'text/x-shellscript', 'application/x-mach-binary',
    ];

    /** Laravel validation ke liye image rules (size alag se jodein). */
    public static function imageRules(bool $required = false): array
    {
        return [
            $required ? 'required' : 'nullable',
            'file',
            self::mediaRule(self::IMAGE_MIMES, self::IMAGE_EXTENSIONS, 'image'),
        ];
    }

    /** Laravel validation ke liye video rules (size alag se jodein). */
    public static function videoRules(bool $required = false): array
    {
        return [
            $required ? 'required' : 'nullable',
            'file',
            self::mediaRule(self::VIDEO_MIMES, self::VIDEO_EXTENSIONS, 'video'),
        ];
    }

    /**
     * Kuch formats (HEIC, MKV, WMV waghera) ko har server ka finfo
     * pehchanta nahi aur application/octet-stream keh deta hai, is
     * liye sirf MIME par sakhti nahi. File tab accept hoti hai jab
     * MIME allowed ho, ya extension allowed ho aur andar ka content
     * script/executable na ho. PHP/HTML/JS/exe hamesha reject hai.
     */
    private static function mediaRule(array $mimes, array $extensions, string $kind): \Closure
    {
        return function ($attribute, $value, $fail) use ($mimes, $extensions, $kind) {
            if (! $value instanceof \Illuminate\Http\UploadedFile) {
                $fail("The {$attribute} must be a valid {$kind} file.");

                return;
            }
            $mime = strtolower((string) $value->getMimeType());
            $ext = strtolower($value->getClientOriginalExtension());
            if (in_array($mime, self::DANGEROUS_MIMES, true) || self::looksLikeScript($value, $ext)) {
                $fail("The {$attribute} must be a valid {$kind} file.");

                return;
            }
            if (isset($mimes[$mime]) || in_array($ext, $extensions, true)) {
                return;
            }
            $fail("The {$attribute} must be a valid {$kind} file.");
        };
    }

    /** File ke shuru mein script/executable nishan hai ya nahi. */
    private static function looksLikeScript(\Illuminate\Http\UploadedFile $file, string $ext): bool
    {
        $head = '';
        $handle = @fopen($file->getPathname(), 'rb');
        if ($handle) {
            $head = (string) fread($handle, 512);
            fclose($handle);
        }
        $trimmed = ltrim($head);
        if (str_starts_with($trimmed, '<?php') || str_starts_with($trimmed, '<?=') || str_starts_with($head, "MZ") || str_starts_with($head, "\x7fELF")) {
            return true;
        }
        // SVG ke ilawa HTML/script wala content image/video nahi hota.
        if ($ext !== 'svg' && preg_match('/^<(?:!doctype\s+html|html[\s>]|script[\s>])/i', $trimmed)) {
            return true;
        }

        return false;
    }

    public static function imageExtension(?string $mime, ?string $clientExtension = null): string
    {
        if (isset(self::IMAGE_MIMES[$mime])) {
            return self::IMAGE_MIMES[$mime];
        }
        $ext = strtolower((string) $clientExtension);
        if ($ext === 'jpeg') {
            return 'jpg';
        }
        if ($ext === 'tif') {
            return 'tiff';
        }

        return in_array($ext, self::IMAGE_EXTENSIONS, true) ? $ext : 'jpg';
    }

    public static function videoExtension(?string $mime, ?string $clientExtension = null): string
    {
        if (isset(self::VIDEO_MIMES[$mime])) {
            return self::VIDEO_MIMES[$mime];
        }
        $ext = strtolower((string) $clientExtension);

        return in_array($ext, self::VIDEO_EXTENSIONS, true) ? $ext : 'mp4';
    }

    /** Browser mein seedha chal sakne wala video format hai ya nahi. */
    public static function browserPlayableVideo(?string $path): bool
    {
        $ext = strtolower(pathinfo((string) $path, PATHINFO_EXTENSION));

        return in_array($ext, ['mp4', 'webm', 'mov', 'm4v'], true);
    }

    /** Browser mein seedha dikh sakne wali image hai ya nahi. */
    public static function browserDisplayableImage(?string $path): bool
    {
        $ext = strtolower(pathinfo((string) $path, PATHINFO_EXTENSION));

        return in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp', 'svg', 'avif'], true);
    }
}
