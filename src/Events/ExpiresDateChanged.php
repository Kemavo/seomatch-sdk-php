<?php

declare(strict_types=1);

namespace Kemavo\SeoMatch\Events;

/**
 * SeoMatch set the date after which the article should no longer be shown.
 */
final class ExpiresDateChanged extends ArticleEvent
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
