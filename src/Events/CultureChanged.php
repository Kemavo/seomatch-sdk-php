<?php

declare(strict_types=1);

namespace Kemavo\SeoMatch\Events;

/**
 * SeoMatch set the article language.
 */
final class CultureChanged extends ArticleEvent
{
    /**
     * @param string|null $culture The article language as SeoMatch sends it, for example "pl-pl"; null when it was cleared
     */
    public function __construct(
        string $articleId,
        public readonly ?string $culture,
    ) {
        parent::__construct($articleId);
    }
}
