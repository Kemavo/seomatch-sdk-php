<?php

namespace App\SeoMatch;

use Doctrine\DBAL\Connection;
use Kemavo\SeoMatch\ArticleEventHandler;
use Kemavo\SeoMatch\ArticleReference;
use Kemavo\SeoMatch\Events\ArticleCreated;
use Kemavo\SeoMatch\Events\ArticlePublished;
use Kemavo\SeoMatch\Events\DescriptionChanged;
use Kemavo\SeoMatch\Events\DraftContentChanged;
use Kemavo\SeoMatch\Events\ImageAdded;
use Kemavo\SeoMatch\Events\PublishedDateChanged;
use Kemavo\SeoMatch\Events\StatusChanged;
use Kemavo\SeoMatch\Events\TitleChanged;
use Kemavo\SeoMatch\Exceptions\ArticleNotFoundException;
use Kemavo\SeoMatch\ImageType;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Saves SeoMatch articles in your own "article" table with Doctrine DBAL. An example: adapt the table and columns
 * (id, title, description, draft, content, status, cover, published_at, updated_at) to your app.
 *
 * Events this class does not override (culture, permission, flags, expiry date) are accepted and ignored.
 */
final class ArticleHandler extends ArticleEventHandler
{
    public function __construct(
        private readonly Connection $db,
        private readonly UrlGeneratorInterface $urls,
        #[Autowire('%kernel.project_dir%/public/uploads/seomatch')]
        private readonly string $uploadDir,
    ) {
    }

    public function onArticleCreated(ArticleCreated $event): ArticleReference
    {
        $this->db->insert('article', ['status' => 'Draft', 'updated_at' => date('Y-m-d H:i:s')]);
        $id = (string) $this->db->lastInsertId();

        return new ArticleReference($id, $this->urls->generate('blog_show', ['id' => $id], UrlGeneratorInterface::ABSOLUTE_URL));
    }

    public function onTitleChanged(TitleChanged $event): void
    {
        $this->update($event->articleId, ['title' => $event->title]);
    }

    public function onDescriptionChanged(DescriptionChanged $event): void
    {
        $this->update($event->articleId, ['description' => $event->description]);
    }

    public function onDraftContentChanged(DraftContentChanged $event): void
    {
        $this->update($event->articleId, ['draft' => $event->html]);
    }

    public function onArticlePublished(ArticlePublished $event): void
    {
        if ($event->usesStoredDraft()) {
            // An older SeoMatch version: publish the stored draft, and keep the live content when there is none.
            $this->find($event->articleId);
            $this->db->executeStatement(
                'UPDATE article SET content = draft, updated_at = ? WHERE id = ? AND draft IS NOT NULL',
                [date('Y-m-d H:i:s'), $event->articleId],
            );

            return;
        }

        $this->update($event->articleId, ['content' => $event->html, 'draft' => $event->html]);
    }

    public function onStatusChanged(StatusChanged $event): void
    {
        // Show: listed. Unpublish: not listed, but the page opens. Anything else: hidden.
        $this->update($event->articleId, ['status' => $event->status->value]);
    }

    public function onPublishedDateChanged(PublishedDateChanged $event): void
    {
        $this->update($event->articleId, ['published_at' => $event->date?->format('Y-m-d H:i:s')]);
    }

    public function onImageAdded(ImageAdded $event): void
    {
        $this->find($event->articleId);

        $dir = $this->uploadDir . '/' . $event->articleId;
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        file_put_contents($dir . '/' . $event->fileName(), $event->bytes);

        if ($event->type === ImageType::Header) {
            $this->update($event->articleId, ['cover' => "/uploads/seomatch/{$event->articleId}/{$event->fileName()}"]);
        }
    }

    /**
     * @param array<string, mixed> $values
     */
    private function update(string $id, array $values): void
    {
        $this->find($id);
        $this->db->update('article', $values + ['updated_at' => date('Y-m-d H:i:s')], ['id' => $id]);
    }

    private function find(string $id): void
    {
        if ($this->db->fetchOne('SELECT 1 FROM article WHERE id = ?', [$id]) === false) {
            throw new ArticleNotFoundException($id);
        }
    }
}
