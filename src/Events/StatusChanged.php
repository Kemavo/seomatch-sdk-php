<?php

declare(strict_types=1);

namespace Kemavo\SeoMatch\Events;

use Kemavo\SeoMatch\ArticleStatus;

/**
 * SeoMatch changed the article status, which decides whether the article is shown on your site.
 */
final class StatusChanged extends ArticleEvent
{
    public function __construct(
        string $articleId,
        public readonly ArticleStatus $status,
    ) {
        parent::__construct($articleId);
    }
}
