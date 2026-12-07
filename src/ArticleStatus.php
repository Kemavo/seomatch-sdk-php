<?php

declare(strict_types=1);

namespace Kemavo\SeoMatch;

/**
 * Article status as SeoMatch sends it: by name, or by its number (the position in this list).
 */
enum ArticleStatus: string
{
    /** Inactive, shown nowhere. */
    case Hide = 'Hide';

    /** Published: listed and shown on the site. */
    case Show = 'Show';

    /** Published but not listed; reachable only through its link. */
    case Unpublish = 'Unpublish';

    /** Waiting for review before publication. */
    case Verification = 'Verification';

    /** Being edited; shown nowhere. New articles start here. */
    case Draft = 'Draft';

    /** Outdated. */
    case Archives = 'Archives';

    /**
     * Reads a status the way .NET's Enum.TryParse(ignoreCase: true) does: by name in any case, or by its number.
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

    /**
     * Whether the article belongs in lists on your site (status Show).
     */
    public function isListed(): bool
    {
        return $this === self::Show;
    }

    /**
     * Whether the article page may be opened: listed (Show) or reachable only through its link (Unpublish).
     */
    public function isAccessible(): bool
    {
        return $this === self::Show || $this === self::Unpublish;
    }

    /**
     * @return list<string>
     */
    public static function names(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
