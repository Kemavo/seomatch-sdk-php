<?php

declare(strict_types=1);

namespace Kemavo\SeoMatch\Events;

/**
 * SeoMatch set who may read the article.
 */
final class PermissionChanged extends ArticleEvent
{
    /**
     * @param string|null $permission Who may read the article, as SeoMatch sends it; null when it was cleared
     */
    public function __construct(
        string $articleId,
        public readonly ?string $permission,
    ) {
        parent::__construct($articleId);
    }
}
