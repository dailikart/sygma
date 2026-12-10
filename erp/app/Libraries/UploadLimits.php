<?php

namespace App\Libraries;

use CodeIgniter\HTTP\Files\UploadedFile;

/**
 * PHP's upload limits (upload_max_filesize / post_max_size) and plain-English
 * messages for files PHP refused. Without this, a photo larger than the
 * server's limit was silently dropped and the user only saw "Choose a file".
 */
final class UploadLimits
{
    /** Image / PDF extensions accepted for photos and documents. */
    public const DOC_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'heic', 'heif', 'pdf'];

    /** "8M" / "512K" / "1G" → bytes (0 = no limit). */
    public static function bytes(string $value): int
    {
        $value = trim($value);
        if ($value === '' || $value === '-1') {
            return 0;
        }
        $n = (int) $value;

        return match (strtoupper(substr($value, -1))) {
            'G'     => $n * 1024 ** 3,
            'M'     => $n * 1024 ** 2,
            'K'     => $n * 1024,
            default => $n,
        };
    }

    /** Largest whole request PHP accepts (0 = no limit). */
    public static function maxPostBytes(): int
    {
        return self::bytes((string) ini_get('post_max_size'));
    }

    /** Largest single file PHP accepts (0 = no limit). */
    public static function maxFileBytes(): int
    {
        $limits = array_filter([self::bytes((string) ini_get('upload_max_filesize')), self::maxPostBytes()]);

        return $limits ? min($limits) : 0;
    }

    public static function human(int $bytes): string
    {
        return $bytes >= 1024 ** 2 ? round($bytes / 1024 ** 2, 1) . ' MB' : max(1, (int) round($bytes / 1024)) . ' KB';
    }

    /**
     * Why PHP refused a chosen file, or null when it arrived fine
     * (or no file was chosen in that input).
     */
    public static function error(?UploadedFile $file, string $label = 'File'): ?string
    {
        if ($file === null) {
            return null;
        }

        return match ($file->getError()) {
            UPLOAD_ERR_OK, UPLOAD_ERR_NO_FILE        => null,
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => sprintf('"%s" is too large. The server accepts files up to %s; reduce the photo size or scan at a lower resolution.', $label, self::human(self::maxFileBytes())),
            UPLOAD_ERR_PARTIAL                        => sprintf('"%s" was only partly uploaded (connection dropped). Please try again.', $label),
            default                                   => sprintf('"%s" could not be saved on the server (upload error %d). Ask the administrator to check the PHP temp folder and permissions.', $label, $file->getError()),
        };
    }

    /** Lower-case extension from the file name, falling back to the detected type. */
    public static function extension(UploadedFile $file): string
    {
        return strtolower($file->getClientExtension() ?: (string) $file->guessExtension());
    }
}
