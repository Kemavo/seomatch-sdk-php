<?php

/*
 * The endpoint of the end-to-end test, for PHP's built-in server: php -S 127.0.0.1:8080 tests/e2e/endpoint.php
 *
 * Every event is appended as a JSON line to $SEOMATCH_E2E_DIR/events.jsonl (image bytes as their SHA-1). Article
 * ids are e2e-1, e2e-2, ...; other ids are unknown (404). Uses the bundled autoloader only: no Composer.
 */

declare(strict_types=1);

require __DIR__ . '/../../autoload.php';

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
use Kemavo\SeoMatch\Server;

final class FileRecordingHandler implements ArticleEventHandlerInterface
{
    public function __construct(private readonly string $dir)
    {
    }

    public function onArticleCreated(ArticleCreated $event): ArticleReference
    {
        $this->record($event);
        $id = 'e2e-' . (count($this->ids()) + 1);
        file_put_contents($this->dir . '/ids.txt', $id . "\n", FILE_APPEND | LOCK_EX);

        return new ArticleReference($id, 'https://shop.example.com/blog/' . $id);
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

    /**
     * @return list<string>
     */
    private function ids(): array
    {
        $lines = @file($this->dir . '/ids.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        return $lines === false ? [] : $lines;
    }

    private function record(object $event): void
    {
        if ($event instanceof ArticleEvent && !in_array($event->articleId, $this->ids(), true)) {
            throw new ArticleNotFoundException($event->articleId);
        }

        $line = ['event' => (new \ReflectionClass($event))->getShortName()];
        foreach (get_object_vars($event) as $name => $value) {
            if ($value instanceof \DateTimeInterface) {
                $value = $value->format('Y-m-d\TH:i:s.uP');
            } elseif ($value instanceof \BackedEnum) {
                $value = $value->value;
            } elseif ($name === 'bytes' && is_string($value)) {
                $value = sha1($value);
            }
            $line[$name] = $value;
        }

        file_put_contents(
            $this->dir . '/events.jsonl',
            json_encode($line, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n",
            FILE_APPEND | LOCK_EX,
        );
    }
}

$dir = getenv('SEOMATCH_E2E_DIR');
$key = getenv('SEOMATCH_API_KEY');
if (!is_string($dir) || !is_string($key)) {
    fwrite(STDERR, "Set SEOMATCH_E2E_DIR and SEOMATCH_API_KEY.\n");
    exit(1);
}

(new Server(
    [
        'api_key' => $key,
        'max_body_bytes' => 1048576,
        'max_image_bytes' => 1048576,
        'logger' => static function (string $level, string $message) use ($dir): void {
            file_put_contents($dir . '/server.log', "[{$level}] {$message}\n", FILE_APPEND | LOCK_EX);
        },
    ],
    new FileRecordingHandler($dir),
))->run();
