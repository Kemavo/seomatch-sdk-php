<?php

namespace App\SeoMatch;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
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

/**
 * Saves SeoMatch articles in your own "articles" table. An example: adapt the table and columns to your app.
 *
 *     Schema::create('articles', function (Blueprint $table) {
 *         $table->id();
 *         $table->string('title', 500)->nullable();
 *         $table->text('description')->nullable();
 *         $table->longText('draft')->nullable();
 *         $table->longText('content')->nullable();
 *         $table->string('status', 20)->default('Draft');
 *         $table->string('cover')->nullable();
 *         $table->timestamp('published_at')->nullable();
 *         $table->timestamps();
 *     });
 *
 * Events this class does not override (culture, permission, flags, expiry date) are accepted and ignored.
 */
class ArticleHandler extends ArticleEventHandler
{
    public function onArticleCreated(ArticleCreated $event): ArticleReference
    {
        $id = DB::table('articles')->insertGetId(['status' => 'Draft', 'created_at' => now(), 'updated_at' => now()]);

        return new ArticleReference($id, url('/blog/' . $id));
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
            DB::table('articles')->where('id', $event->articleId)->whereNotNull('draft')
                ->update(['content' => DB::raw('draft'), 'updated_at' => now()]);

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
        $this->update($event->articleId, ['published_at' => $event->date]);
    }

    public function onImageAdded(ImageAdded $event): void
    {
        $this->find($event->articleId);

        // "php artisan storage:link" serves the public disk under /storage.
        $path = "seomatch/{$event->articleId}/{$event->fileName()}";
        Storage::disk('public')->put($path, $event->bytes);

        if ($event->type === ImageType::Header) {
            $this->update($event->articleId, ['cover' => Storage::disk('public')->url($path)]);
        }
    }

    /**
     * @param array<string, mixed> $values
     */
    private function update(string $id, array $values): void
    {
        $this->find($id);
        DB::table('articles')->where('id', $id)->update($values + ['updated_at' => now()]);
    }

    private function find(string $id): void
    {
        if (!DB::table('articles')->where('id', $id)->exists()) {
            throw new ArticleNotFoundException($id);
        }
    }
}
