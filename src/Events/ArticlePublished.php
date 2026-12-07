<?php

declare(strict_types=1);

namespace Kemavo\SeoMatch\Events;

/**
 * SeoMatch published the article body: replace the live content.
 *
 * Publishing is not the same as showing: whether the article is visible on your site is decided by
 * {@see StatusChanged}, which can arrive before or after this event.
 */
final class ArticlePublished extends ArticleEvent
{
    /**
     * @param string|null $html The HTML to publish. Null when SeoMatch sent no content (older SeoMatch versions):
     *                          publish the draft you stored on {@see DraftContentChanged} instead, and keep the
     *                          live content when you have no draft.
     */
    public function __construct(
        string $articleId,
        public readonly ?string $html,
    ) {
        parent::__construct($articleId);
    }

    /**
     * Whether you should publish your stored draft because SeoMatch sent no content.
     */
    public function usesStoredDraft(): bool
    {
        return $this->html === null;
    }
}
