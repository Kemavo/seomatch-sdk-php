<?php

declare(strict_types=1);

namespace Kemavo\SeoMatch\Support;

/**
 * UTF-8 text helpers that work without the mbstring extension.
 */
final class Text
{
    /**
     * Length in characters.
     */
    public static function length(string $text): int
    {
        if (function_exists('mb_strlen')) {
            return mb_strlen($text, 'UTF-8');
        }

        $count = preg_match_all('/./su', $text);

        return $count === false ? strlen($text) : $count;
    }
}
