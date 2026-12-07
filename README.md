# SeoMatch SDK for PHP

[![CI](https://github.com/Kemavo/seomatch-sdk-php/actions/workflows/ci.yml/badge.svg)](https://github.com/Kemavo/seomatch-sdk-php/actions/workflows/ci.yml)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

The SeoMatch SDK for PHP lets a custom PHP website receive the articles that [SeoMatch](https://seomatch.net)
publishes to it. SeoMatch calls an endpoint on your site; the SDK checks the API key, validates each call and hands it
to your code as a typed, immutable event. You decide where and how the articles are stored and shown.

[Wire contract](docs/API.md) | [Changelog](CHANGELOG.md) | [Security](SECURITY.md) | [Polski](README.pl.md)

## Overview

- **One endpoint** for every SeoMatch call: plain PHP (a drop-in folder), Laravel, Symfony or any PSR-15 framework.
- **Typed events**: `ArticleCreated`, `TitleChanged`, `ArticlePublished`, `StatusChanged`, `ImageAdded` and more.
  Implement one handler method per event you care about.
- **Secure by default**: constant-time API key check, size limits, images verified by their content, no details
  leaked in error answers.
- **No dependencies**: PHP 8.1 or later. Works without Composer and without `mbstring`, so it runs on shared hosting.

The SDK stores nothing. Your handler saves articles in your own database, files or CMS.

## Getting started

### Prerequisites

- PHP 8.1 or later.
- HTTPS on your site: SeoMatch only calls `https://` addresses, and the API key travels in every request.
- A SeoMatch account with access to the "Własna strona (PHP / API)" integration.

### Install the package

The package is not on Packagist yet. Install it from GitHub with Composer:

```bash
composer config repositories.seomatch-sdk vcs https://github.com/Kemavo/seomatch-sdk-php
composer require kemavo/seomatch-sdk:dev-main
```

Without Composer, download the repository (**Code > Download ZIP**), unpack it outside your web root and
`require '/path/to/seomatch-sdk-php/autoload.php';`.

### Create an API key

The key is a GUID that SeoMatch and your site share. Generate one:

```bash
php vendor/bin/seomatch key
```

Keep it out of your code repository, for example in an environment variable `SEOMATCH_API_KEY`.

## Quick start

The quickest setup for a plain PHP site is the drop-in folder [examples/drop-in](examples/drop-in):

1. Copy the folder into your site as `/seomatch` (keep `.htaccess` on Apache; on nginx use
   [examples/nginx.conf](examples/nginx.conf)).
2. Set `SEOMATCH_API_KEY` for PHP (Apache `SetEnv`, nginx `fastcgi_param`, or your hosting panel).
3. Fill in the TODOs in `SeoMatchArticleHandler.php`: that is where you save to your database.
4. Check it: `https://your-site.example/seomatch/api` answers `{"status":"ok"}`.

In code, the whole endpoint is:

```php
<?php

use Kemavo\SeoMatch\Server;
use Kemavo\SeoMatch\ServerOptions;

require __DIR__ . '/vendor/autoload.php';

$server = new Server(
    new ServerOptions(apiKey: getenv('SEOMATCH_API_KEY') ?: ''),
    new MyArticleHandler(),
);
$server->run();
```

## Write a handler

Extend `ArticleEventHandler` and override the events you need. Only `onArticleCreated()` is required; the base class
accepts and ignores every other event.

```php
<?php

use Kemavo\SeoMatch\ArticleEventHandler;
use Kemavo\SeoMatch\ArticleReference;
use Kemavo\SeoMatch\Events\ArticleCreated;
use Kemavo\SeoMatch\Events\ArticlePublished;
use Kemavo\SeoMatch\Events\DraftContentChanged;
use Kemavo\SeoMatch\Events\ImageAdded;
use Kemavo\SeoMatch\Events\StatusChanged;
use Kemavo\SeoMatch\Events\TitleChanged;
use Kemavo\SeoMatch\Exceptions\ArticleNotFoundException;
use Kemavo\SeoMatch\ImageType;

final class MyArticleHandler extends ArticleEventHandler
{
    public function __construct(private readonly PDO $db)
    {
    }

    public function onArticleCreated(ArticleCreated $event): ArticleReference
    {
        $this->db->exec("INSERT INTO articles (status) VALUES ('Draft')");
        $id = (int) $this->db->lastInsertId();

        // SeoMatch keeps both: it sends the id back in every later call and shows the URL as the article link.
        return new ArticleReference($id, 'https://example.com/blog/' . $id);
    }

    public function onTitleChanged(TitleChanged $event): void
    {
        $this->update($event->articleId, 'title', $event->title);
    }

    public function onDraftContentChanged(DraftContentChanged $event): void
    {
        $this->update($event->articleId, 'draft', $event->html);
    }

    public function onArticlePublished(ArticlePublished $event): void
    {
        if ($event->usesStoredDraft()) {
            // Older SeoMatch versions publish without the content: publish the stored draft.
            $this->mustExist($event->articleId);
            $this->db->prepare('UPDATE articles SET content = draft WHERE id = ? AND draft IS NOT NULL')
                ->execute([$event->articleId]);

            return;
        }

        $this->update($event->articleId, 'content', $event->html);
    }

    public function onStatusChanged(StatusChanged $event): void
    {
        $this->update($event->articleId, 'status', $event->status->value);
    }

    public function onImageAdded(ImageAdded $event): void
    {
        $this->mustExist($event->articleId);
        file_put_contents(__DIR__ . "/uploads/{$event->articleId}-{$event->fileName()}", $event->bytes);

        if ($event->type === ImageType::Header) {
            $this->update($event->articleId, 'cover', "/uploads/{$event->articleId}-{$event->fileName()}");
        }
    }

    private function update(string $id, string $column, ?string $value): void
    {
        $this->mustExist($id);
        $this->db->prepare("UPDATE articles SET {$column} = ? WHERE id = ?")->execute([$value, $id]);
    }

    private function mustExist(string $id): void
    {
        $exists = $this->db->prepare('SELECT 1 FROM articles WHERE id = ?');
        $exists->execute([$id]);
        if ($exists->fetchColumn() === false) {
            throw new ArticleNotFoundException($id); // SeoMatch receives a 404
        }
    }
}
```

Rules for handlers:

- **Idempotent**: SeoMatch may send the same event again. Set values; do not append them.
- **Any order**: after `ArticleCreated`, events can arrive in any order. An article belongs on your site once it has
  the status `Show` and published content, whichever comes last.
- **Not found**: throw `ArticleNotFoundException` for an id you do not know. Any other exception becomes a 500, is
  logged, and SeoMatch reports the call as failed.
- **Fast**: SeoMatch waits up to 60 seconds per call. Queue slow work.

To implement every method yourself, implement `ArticleEventHandlerInterface` instead.

## SeoMatch panel setup

1. In SeoMatch, open **Integracje** (Integrations) and choose the platform **Własna strona (PHP / API)**.
2. **Adres endpointu** (endpoint address): the base URL of your endpoint, for example
   `https://your-site.example/seomatch`. Only `https://`, without `?` or `#`. `/api` at the end is not needed,
   but it does no harm.
3. **Klucz API** (API key): the same GUID as in your `ServerOptions` (letter case does not matter).
4. Save. SeoMatch tests the connection right away (`GET .../api` with the key). A message that the site rejected the
   API key means the endpoint answered 401 or 403.

SeoMatch records the result of every call on the article: the HTTP status and the start of the answer, for example
`{"error":"payload_too_large",...}`.

## Events

Every event is an immutable object in `Kemavo\SeoMatch\Events`. All events except `ArticleCreated` carry
`articleId`, the id you returned from `onArticleCreated()`.

| Handler method | Event and properties | When |
|---|---|---|
| `onArticleCreated` | `ArticleCreated`: `organizationId`, `projectId`, `userId` (GUIDs or `null`) | SeoMatch creates an article. Return an `ArticleReference` (id and absolute URL). |
| `onTitleChanged` | `TitleChanged`: `?string $title` | The title changes; `null` means cleared. |
| `onDescriptionChanged` | `DescriptionChanged`: `?string $description` | The description (meta description) changes. |
| `onCultureChanged` | `CultureChanged`: `?string $culture` | The language changes, for example `pl-pl`. |
| `onPermissionChanged` | `PermissionChanged`: `?string $permission` | Who may read the article changes. |
| `onDraftContentChanged` | `DraftContentChanged`: `?string $html`, `?string $userId` | A new draft of the body. The live article does not change. |
| `onArticlePublished` | `ArticlePublished`: `?string $html`, `usesStoredDraft()` | The body is published. `null` HTML (older SeoMatch versions): publish your stored draft, and keep the live content when there is none. |
| `onStatusChanged` | `StatusChanged`: `ArticleStatus $status` | `Show` lists the article; `Unpublish` keeps only its page reachable; `Hide`, `Verification`, `Draft`, `Archives` hide it. |
| `onFlagsChanged` | `FlagsChanged`: `list<string> $flags`, `has()` | The complete set of flags, for example `Ai`. |
| `onPublishedDateChanged` | `PublishedDateChanged`: `?DateTimeImmutable $date` | The publication date (UTC); `null` means cleared. |
| `onExpiresDateChanged` | `ExpiresDateChanged`: `?DateTimeImmutable $date` | The date after which the article should not be shown. |
| `onImageAdded` | `ImageAdded`: `name`, `ImageType $type`, `bytes`, `mimeType`, `extension`, `width`, `height`, `fileName()` | An image. `Header` is the cover. The bytes are a verified PNG, JPEG, GIF, WebP or AVIF; the same `name` again replaces the image. |

The exact requests behind each event are in [docs/API.md](docs/API.md).

## Configuration

`ServerOptions` takes named arguments, or an array through `ServerOptions::fromArray()` (snake_case keys) or directly
in `new Server([...], $handler)`.

| Option | Array key | Default | Description |
|---|---|---|---|
| `apiKey` | `api_key` | required | The API key (GUID). A list accepts several keys while you rotate them. |
| `basePath` | `base_path` | `null` | Path the endpoint is mounted at, for example `/seomatch`. `null` finds `/api` at the end of any path. |
| `maxBodyBytes` | `max_body_bytes` | 16 MiB | Largest JSON body. |
| `maxImageBytes` | `max_image_bytes` | 10 MiB | Largest image. |
| `assumeTimezone` | `assume_timezone` | `UTC` | Time zone of dates sent without an offset. |
| `logger` | `logger` | `null` | A PSR-3 logger or `callable(string $level, string $message, array $context)`. Never receives the key or bodies. |
| `debug` | `debug` | `false` | Adds exception messages to 500 answers. Never in production. |

## Framework integration

`Server::run()` serves the current PHP request. In a framework, build a `Kemavo\SeoMatch\Http\Request` from the
framework request, call `$server->handle($request)` and return the `Response` (`status`, `headers`, `body`):

- **Laravel**: [examples/laravel](examples/laravel): a handler using the query builder and the public disk, the
  service provider, a controller and a route without CSRF.
- **Symfony**: [examples/symfony](examples/symfony): a handler using Doctrine DBAL, service configuration and a
  controller.
- **PSR-15** (Slim, Mezzio and others): `Kemavo\SeoMatch\Bridge\Psr15\SeoMatchRequestHandler`. It needs
  `psr/http-server-handler` and a PSR-17 factory such as `nyholm/psr7`; the SDK does not require them.

Route every method of `/seomatch/{anything}` to the endpoint. SeoMatch authenticates with its `X-Api-Key` header, so
switch off CSRF protection and session authentication for these routes.

## Troubleshooting

- **SeoMatch says the site rejected the API key (HTTP 401 or 403).** For 401, the key in the panel and in
  `ServerOptions` differ. Compare `curl https://your-site.example/seomatch/api` (`{"status":"ok"}`) with
  `curl -H "X-Api-Key: YOUR-KEY" https://your-site.example/seomatch/api` (should name `seomatch-sdk-php`). The SDK
  never answers 403: that comes from a firewall or WAF (for example ModSecurity, Cloudflare or a bot filter matching
  `User-Agent: SeoMatch/1.0`). Let requests to the endpoint folder through.
- **The address answers 404 or your home page.** Requests do not reach the endpoint. On Apache check that `.htaccess`
  is in the folder and `mod_rewrite` works (`AllowOverride FileInfo`); on nginx add the block from
  `examples/nginx.conf`. In a CMS the folder must exist on disk so that its `.htaccess` wins.
- **413 or images fail.** The request is larger than a limit: raise PHP's `post_max_size`, nginx
  `client_max_body_size` or Apache `LimitRequestBody`, and if needed `maxBodyBytes` / `maxImageBytes`.
- **500 `server_misconfigured`** (drop-in folder): the SDK or the key was not found. The reason is in the PHP error
  log; the key is never written there.
- **500 `internal_error`**: your handler threw an exception. Pass a `logger` to see it, or turn on `debug` while
  developing.

## Security

- The key is compared in constant time and never logged. Without the key, the endpoint only answers
  `{"status":"ok"}` on `/api` and 401 on every article route; your handler is never called.
- Request sizes are limited. Images are recognised by their content (PNG, JPEG, GIF, WebP, AVIF; SVG is refused) and
  named by GUIDs, so file names from the event are safe.
- Article HTML comes from your SeoMatch account and is passed to you unchanged. Sanitise it before output if your site
  needs to.
- Report vulnerabilities privately: see [SECURITY.md](SECURITY.md).

## Development

```bash
composer update
vendor/bin/phpunit
vendor/bin/phpstan analyse
bash tests/e2e/run.sh     # PHP's built-in server and curl, no Composer
```

CI runs PHPUnit and PHPStan (level 9) on PHP 8.1 to 8.4, and an end-to-end test that replays SeoMatch's exact calls
without Composer and without `mbstring`.

## License

[MIT](LICENSE). Copyright (c) 2026 Kemavo.
