<?php

declare(strict_types=1);

namespace Kemavo\SeoMatch;

/**
 * Role of an image SeoMatch sends: by name, or by its number (the position in this list).
 */
enum ImageType: string
{
    /** Uploaded but not used anywhere. */
    case None = 'None';

    /** The article's main (cover) image. */
    case Header = 'Header';

    /** An image in the article body. */
    case Content = 'Content';

    /** A gallery image. */
    case Gallery = 'Gallery';

    /** A background, e.g. for sponsored content. */
    case Background = 'Background';

    /**
     * Reads a type by name in any case, or by its number.
     */
    public static function parse(string $value): ?self
    {
        $value = trim($value);
        if (preg_match('/^\d{1,3}$/', $value) === 1) {
            return self::cases()[(int) $value] ?? null;
        }

        foreach (self::cases() as $case) {
            if (strcasecmp($case->value, $value) === 0) {
                return $case;
            }
        }

        return null;
    }
}
