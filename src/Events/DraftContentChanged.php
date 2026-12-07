<?php

declare(strict_types=1);

namespace Kemavo\SeoMatch\Events;

/**
 * SeoMatch saved a new draft of the article body. The live article does not change until {@see ArticlePublished}.
 *
 * Store the draft: older SeoMatch versions publish without sending the content again, and then you publish the
 * draft you stored here.
 */
final class DraftContentChanged extends ArticleEvent
{
    /**
     * @param string|null $html   The draft HTML as SeoMatch sent it; null when it sent none
     * @param string|null $userId The author of the draft (a lower-case GUID), or null when not sent
     */
    public function __construct(
        string $articleId,
        public readonly ?string $html,
        public readonly ?string $userId,
    ) {
        parent::__construct($articleId);
    }
}
