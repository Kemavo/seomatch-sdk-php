<?php

declare(strict_types=1);

namespace Kemavo\SeoMatch\Events;

/**
 * SeoMatch set the article title.
 */
final class TitleChanged extends ArticleEvent
{
    /**
     * @param string|null $title The new title, trimmed; null when it was cleared
     */
    public function __construct(
        string $articleId,
        public readonly ?string $title,
    ) {
        parent::__construct($articleId);
    }
}
