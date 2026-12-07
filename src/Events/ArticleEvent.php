<?php

declare(strict_types=1);

namespace Kemavo\SeoMatch\Events;

/**
 * Base class of every event about an article that already exists on your site.
 */
abstract class ArticleEvent
{
    /**
     * @param string $articleId The id your handler returned for {@see ArticleCreated}
     */
    public function __construct(
        public readonly string $articleId,
    ) {
    }
}
