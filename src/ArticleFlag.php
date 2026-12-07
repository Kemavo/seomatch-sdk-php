<?php

declare(strict_types=1);

namespace Kemavo\SeoMatch;

/**
 * Names of the article flags SeoMatch sends.
 */
final class ArticleFlag
{
    /** Written with AI. */
    public const AI = 'Ai';

    /** Not safe for work. */
    public const NSFW = 'Nsfw';

    /** Sponsored content. */
    public const SPONSOR = 'Sponsor';

    /** Premium content. */
    public const PREMIUM = 'Premium';

    public const KNOWN = [self::AI, self::NSFW, self::SPONSOR, self::PREMIUM];

    /**
     * The canonical spelling of a flag name, or null for "None" and values that are not flag names.
     * Unknown names are kept as they are, for flags SeoMatch may add later.
     */
    public static function normalize(string $flag): ?string
    {
        $flag = trim($flag);
        foreach (self::KNOWN as $known) {
            if (strcasecmp($known, $flag) === 0) {
                return $known;
            }
        }

        if (strcasecmp($flag, 'None') === 0 || preg_match('/^[A-Za-z][A-Za-z0-9_]{0,49}$/', $flag) !== 1) {
            return null;
        }

        return $flag;
    }
}
