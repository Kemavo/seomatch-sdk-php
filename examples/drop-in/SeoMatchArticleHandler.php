<?php

declare(strict_types=1);

use Kemavo\SeoMatch\ArticleEventHandler;
use Kemavo\SeoMatch\ArticleReference;
use Kemavo\SeoMatch\Events\ArticleCreated;
use Kemavo\SeoMatch\Events\ArticlePublished;
use Kemavo\SeoMatch\Events\CultureChanged;
use Kemavo\SeoMatch\Events\DescriptionChanged;
use Kemavo\SeoMatch\Events\DraftContentChanged;
use Kemavo\SeoMatch\Events\ExpiresDateChanged;
use Kemavo\SeoMatch\Events\FlagsChanged;
use Kemavo\SeoMatch\Events\ImageAdded;
use Kemavo\SeoMatch\Events\PermissionChanged;
use Kemavo\SeoMatch\Events\PublishedDateChanged;
use Kemavo\SeoMatch\Events\StatusChanged;
use Kemavo\SeoMatch\Events\TitleChanged;
use Kemavo\SeoMatch\Exceptions\ArticleNotFoundException;
use Kemavo\SeoMatch\ImageType;

/**
 * Saves what SeoMatch sends in your own database. Replace each TODO with your code.
 *
 * - Every event except ArticleCreated carries $event->articleId: the id you returned from onArticleCreated().
 *   When your database has no such article, throw new ArticleNotFoundException($event->articleId).
 * - SeoMatch may send an event again, and events can arrive in any order: set values, do not append them.
 * - Delete the methods you do not need; the base class accepts and ignores those events.
 * - The HTML comes from your SeoMatch account. Run it through your sanitiser if your site needs one.
 */
final class SeoMatchArticleHandler extends ArticleEventHandler
{
    /** TODO: the public address of your site, used for article URLs. */
    private const SITE_URL = 'https://example.com';

    public function onArticleCreated(ArticleCreated $event): ArticleReference
    {
        // TODO: insert a new, hidden article and use its id, for example:
        //   $pdo->prepare('INSERT INTO articles (status, created_at) VALUES (?, NOW())')->execute(['Draft']);
        //   $id = (int) $pdo->lastInsertId();
        // $event->organizationId, $event->projectId and $event->userId say where the article comes from.
        $id = bin2hex(random_bytes(8));

        // TODO: the address at which your site will show the article.
        return new ArticleReference($id, self::SITE_URL . '/blog/' . $id);
    }

    public function onTitleChanged(TitleChanged $event): void
    {
        // TODO: UPDATE articles SET title = :title WHERE id = :id
        //   with $event->title (null when it was cleared) and $event->articleId.
        //   Build your slug from the title here if your URLs use one.
        $this->requireArticle($event->articleId);
    }

    public function onDescriptionChanged(DescriptionChanged $event): void
    {
        // TODO: save $event->description, for example as the meta description.
        $this->requireArticle($event->articleId);
    }

    public function onCultureChanged(CultureChanged $event): void
    {
        // TODO: save $event->culture, the article language (for example "pl-pl").
        $this->requireArticle($event->articleId);
    }

    public function onPermissionChanged(PermissionChanged $event): void
    {
        // TODO: save $event->permission if your site restricts who may read articles.
        $this->requireArticle($event->articleId);
    }

    public function onDraftContentChanged(DraftContentChanged $event): void
    {
        // TODO: save $event->html as the draft. The live article must not change yet: older SeoMatch versions
        //   publish without sending the content again, and then onArticlePublished() publishes this draft.
        $this->requireArticle($event->articleId);
    }

    public function onArticlePublished(ArticlePublished $event): void
    {
        $this->requireArticle($event->articleId);

        if ($event->usesStoredDraft()) {
            // TODO: copy the stored draft to the live content, for example:
            //   UPDATE articles SET content = draft WHERE id = :id AND draft IS NOT NULL
            //   (keep the live content when there is no draft).
            return;
        }

        // TODO: save $event->html as the live content (and as the draft, so both stay the same).
    }

    public function onStatusChanged(StatusChanged $event): void
    {
        $this->requireArticle($event->articleId);

        // TODO: save $event->status->value. List the article when $event->status->isListed() (Show); let its
        //   page open when $event->status->isAccessible() (Show, or Unpublish: reachable only through its link).
        //   Hide it for any other status.
    }

    public function onFlagsChanged(FlagsChanged $event): void
    {
        // TODO: save $event->flags, for example to label articles written with AI: $event->has('Ai').
        $this->requireArticle($event->articleId);
    }

    public function onPublishedDateChanged(PublishedDateChanged $event): void
    {
        // TODO: save $event->date (UTC, null when cleared) as the publication date shown with the article.
        $this->requireArticle($event->articleId);
    }

    public function onExpiresDateChanged(ExpiresDateChanged $event): void
    {
        // TODO: save $event->date (UTC, null when cleared); stop showing the article after it.
        $this->requireArticle($event->articleId);
    }

    public function onImageAdded(ImageAdded $event): void
    {
        $this->requireArticle($event->articleId);

        // TODO: store the image file and remember its URL, for example:
        //   file_put_contents("/var/www/uploads/{$event->articleId}-{$event->fileName()}", $event->bytes);
        if ($event->type === ImageType::Header) {
            // TODO: this image is the cover of the article.
        }
    }

    /**
     * Throws ArticleNotFoundException when the article is not in your database; SeoMatch then gets a 404.
     */
    private function requireArticle(string $articleId): void
    {
        // TODO: SELECT 1 FROM articles WHERE id = :id with $articleId, and when there is no such row:
        //   throw new ArticleNotFoundException($articleId);
    }
}
