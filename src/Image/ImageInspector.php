<?php

declare(strict_types=1);

namespace Kemavo\SeoMatch\Image;

/**
 * Recognises image formats from their bytes (never from names or headers the client sent).
 */
final class ImageInspector
{
    /** Extensions of the formats accepted. */
    public const EXTENSIONS = ['png', 'jpg', 'gif', 'webp', 'avif'];

    /**
     * MIME type, extension and dimensions of an accepted image, or null when the bytes are not one.
     * Only raster formats are accepted: SVG can carry scripts.
     *
     * @return array{mime: string, extension: string, width: ?int, height: ?int}|null
     */
    public static function inspect(string $bytes): ?array
    {
        $format = self::sniff($bytes);
        if ($format === null) {
            return null;
        }

        $width = null;
        $height = null;
        $size = @getimagesizefromstring($bytes);
        if (is_array($size) && $size[0] > 0 && $size[1] > 0) {
            $width = $size[0];
            $height = $size[1];
        }

        return ['mime' => $format[0], 'extension' => $format[1], 'width' => $width, 'height' => $height];
    }

    /**
     * @return array{string, string}|null MIME type and extension
     */
    public static function sniff(string $bytes): ?array
    {
        if (str_starts_with($bytes, "\x89PNG\r\n\x1A\n")) {
            return ['image/png', 'png'];
        }
        if (str_starts_with($bytes, "\xFF\xD8\xFF")) {
            return ['image/jpeg', 'jpg'];
        }
        if (str_starts_with($bytes, 'GIF87a') || str_starts_with($bytes, 'GIF89a')) {
            return ['image/gif', 'gif'];
        }
        if (strlen($bytes) >= 12 && substr($bytes, 0, 4) === 'RIFF' && substr($bytes, 8, 4) === 'WEBP') {
            return ['image/webp', 'webp'];
        }
        if (strlen($bytes) >= 12 && substr($bytes, 4, 4) === 'ftyp' && in_array(substr($bytes, 8, 4), ['avif', 'avis'], true)) {
            return ['image/avif', 'avif'];
        }

        return null;
    }
}
