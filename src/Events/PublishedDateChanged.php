<?php

declare(strict_types=1);

namespace Kemavo\SeoMatch\Events;

/**
 * SeoMatch set the publication date shown with the article.
 */
final class PublishedDateChanged extends ArticleEvent
{
    /**
     * @param \DateTimeImmutable|null $date The date in UTC; null when it was cleared
     */
    public function __construct(
        string $articleId,
        public readonly ?\DateTimeImmutable $date,
    ) {
        parent::__construct($articleId);
    }
}
