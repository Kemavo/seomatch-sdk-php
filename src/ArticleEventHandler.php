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

/**
 * A handler that ignores every event you do not override. Only {@see onArticleCreated()} is required.
 *
 * An ignored event is still answered with success, so SeoMatch does not retry it or report an error.
 */
abstract class ArticleEventHandler implements ArticleEventHandlerInterface
{
    abstract public function onArticleCreated(ArticleCreated $event): ArticleReference;

    public function onTitleChanged(TitleChanged $event): void
    {
    }

    public function onDescriptionChanged(DescriptionChanged $event): void
    {
    }

    public function onCultureChanged(CultureChanged $event): void
    {
    }

    public function onPermissionChanged(PermissionChanged $event): void
    {
    }

    public function onDraftContentChanged(DraftContentChanged $event): void
    {
    }

    public function onArticlePublished(ArticlePublished $event): void
    {
    }

    public function onStatusChanged(StatusChanged $event): void
    {
    }

    public function onFlagsChanged(FlagsChanged $event): void
    {
    }

    public function onPublishedDateChanged(PublishedDateChanged $event): void
    {
    }

    public function onExpiresDateChanged(ExpiresDateChanged $event): void
    {
    }

    public function onImageAdded(ImageAdded $event): void
    {
    }
}
