<?php

declare(strict_types=1);

namespace Kemavo\SeoMatch\Events;

/**
 * SeoMatch set the article description.
 */
final class DescriptionChanged extends ArticleEvent
{
    /**
     * @param string|null $description The new description (meta description), trimmed; null when it was cleared
     */
    public function __construct(
        string $articleId,
        public readonly ?string $description,
    ) {
        parent::__construct($articleId);
    }
}
