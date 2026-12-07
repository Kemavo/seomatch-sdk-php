<?php

declare(strict_types=1);

namespace Kemavo\SeoMatch;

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

/**
 * Receives the events SeoMatch sends about articles. You store them in your own system.
 *
 * Extend {@see ArticleEventHandler} to implement only the events you need.
 *
 * - Every event except {@see ArticleCreated} names an article by the id you returned when it was created. Throw
 *   {@see ArticleNotFoundException} when you do not know that id; SeoMatch gets a 404.
 * - SeoMatch may send the same event again (for example when an article is sent again), and events can arrive in
 *   any order. Make each method idempotent: set the value, do not append it.
 * - Any other exception is logged and answered with a 500; SeoMatch reports the call as failed.
 */
interface ArticleEventHandlerInterface
{
    /**
     * SeoMatch created an article. Create a hidden record for it and return its id and public URL.
     */
    public function onArticleCreated(ArticleCreated $event): ArticleReference;

    /**
     * @throws ArticleNotFoundException
     */
    public function onTitleChanged(TitleChanged $event): void;

    /**
     * @throws ArticleNotFoundException
     */
    public function onDescriptionChanged(DescriptionChanged $event): void;

    /**
     * @throws ArticleNotFoundException
     */
    public function onCultureChanged(CultureChanged $event): void;

    /**
     * @throws ArticleNotFoundException
     */
    public function onPermissionChanged(PermissionChanged $event): void;

    /**
     * @throws ArticleNotFoundException
     */
    public function onDraftContentChanged(DraftContentChanged $event): void;

    /**
     * When {@see ArticlePublished::$html} is null, publish the draft stored on {@see onDraftContentChanged()}.
     *
     * @throws ArticleNotFoundException
     */
    public function onArticlePublished(ArticlePublished $event): void;

    /**
     * @throws ArticleNotFoundException
     */
    public function onStatusChanged(StatusChanged $event): void;

    /**
     * @throws ArticleNotFoundException
     */
    public function onFlagsChanged(FlagsChanged $event): void;

    /**
     * @throws ArticleNotFoundException
     */
    public function onPublishedDateChanged(PublishedDateChanged $event): void;

    /**
     * @throws ArticleNotFoundException
     */
    public function onExpiresDateChanged(ExpiresDateChanged $event): void;

    /**
     * @throws ArticleNotFoundException
     */
    public function onImageAdded(ImageAdded $event): void;
}
