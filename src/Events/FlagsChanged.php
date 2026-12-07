<?php

declare(strict_types=1);

namespace Kemavo\SeoMatch\Events;

/**
 * SeoMatch replaced the article flags (for example "Ai" for an article written with AI).
 */
final class FlagsChanged extends ArticleEvent
{
    /**
     * @param list<string> $flags The complete set of flags; empty when the article has none. Known names use the
     *                            spelling of {@see \Kemavo\SeoMatch\ArticleFlag}; unknown names are kept as sent.
     */
    public function __construct(
        string $articleId,
        public readonly array $flags,
    ) {
        parent::__construct($articleId);
    }

    /**
     * Whether a flag is set, compared case-insensitively.
     */
    public function has(string $flag): bool
    {
        foreach ($this->flags as $set) {
            if (strcasecmp($set, $flag) === 0) {
                return true;
            }
        }

        return false;
    }
}
