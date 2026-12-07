<?php

declare(strict_types=1);

namespace Kemavo\SeoMatch\Tests\Fixtures;

use Kemavo\SeoMatch\ArticleEventHandlerInterface;
use Kemavo\SeoMatch\ArticleReference;
use Kemavo\SeoMatch\Events\ArticleCreated;
use Kemavo\SeoMatch\Events\ArticleEvent;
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
 * A handler that records every event, knows only the articles it created and numbers them 1, 2, 3...
 */
final class RecordingHandler implements ArticleEventHandlerInterface
{
    /** @var list<ArticleCreated|ArticleEvent> */
    public array $events = [];

    /** @var list<string> */
    public array $articles = [];

    /** Thrown by every method when set. */
    public ?\Throwable $failure = null;

    public function __construct(private readonly string $siteUrl = 'https://example.com/blog/')
    {
    }

    /**
     * The recorded events of one class.
     *
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return list<T>
     */
    public function eventsOf(string $class): array
    {
        $events = [];
        foreach ($this->events as $event) {
            if ($event instanceof $class) {
                $events[] = $event;
            }
        }

        return $events;
    }

    /**
     * Class names of the recorded events, without the namespace.
     *
     * @return list<string>
     */
    public function names(): array
    {
        return array_map(static fn (object $event): string => (new \ReflectionClass($event))->getShortName(), $this->events);
    }

    public function onArticleCreated(ArticleCreated $event): ArticleReference
    {
        $this->fail();
        $this->events[] = $event;
        $id = (string) (count($this->articles) + 1);
        $this->articles[] = $id;

        return new ArticleReference((int) $id, $this->siteUrl . $id);
    }

    public function onTitleChanged(TitleChanged $event): void
    {
        $this->record($event);
    }

    public function onDescriptionChanged(DescriptionChanged $event): void
    {
        $this->record($event);
    }

    public function onCultureChanged(CultureChanged $event): void
    {
        $this->record($event);
    }

    public function onPermissionChanged(PermissionChanged $event): void
    {
        $this->record($event);
    }

    public function onDraftContentChanged(DraftContentChanged $event): void
    {
        $this->record($event);
    }

    public function onArticlePublished(ArticlePublished $event): void
    {
        $this->record($event);
    }

    public function onStatusChanged(StatusChanged $event): void
    {
        $this->record($event);
    }

    public function onFlagsChanged(FlagsChanged $event): void
    {
        $this->record($event);
    }

    public function onPublishedDateChanged(PublishedDateChanged $event): void
    {
        $this->record($event);
    }

    public function onExpiresDateChanged(ExpiresDateChanged $event): void
    {
        $this->record($event);
    }

    public function onImageAdded(ImageAdded $event): void
    {
        $this->record($event);
    }

    private function record(ArticleEvent $event): void
    {
        $this->fail();
        if (!in_array($event->articleId, $this->articles, true)) {
            throw new ArticleNotFoundException($event->articleId);
        }
        $this->events[] = $event;
    }

    private function fail(): void
    {
        if ($this->failure !== null) {
            throw $this->failure;
        }
    }
}
