<?php

declare(strict_types=1);

namespace Kemavo\SeoMatch\Exceptions;

/**
 * Throw it from a handler when the article id is not known to your site. SeoMatch receives a 404.
 */
final class ArticleNotFoundException extends \RuntimeException
{
    public function __construct(
        public readonly ?string $articleId = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct(
            $articleId === null ? 'The article was not found.' : sprintf('Article "%s" was not found.', $articleId),
            0,
            $previous,
        );
    }
}
