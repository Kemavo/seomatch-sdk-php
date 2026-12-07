# Changelog

All notable changes to the SeoMatch SDK for PHP are documented in this file. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project uses
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- `Server`: the endpoint SeoMatch calls (`/api`, `/api/articles`, `/api/articles/{id}/{action}`), with a
  constant-time, case-insensitive API key check, the `GET /api` connection test and JSON errors
  (400, 401, 404, 405, 413, 415, 500). Works in plain PHP (`run()`) or any framework (`handle()`).
- `ArticleEventHandlerInterface` with one method per event, and the `ArticleEventHandler` base class that
  accepts and ignores the events a handler does not override.
- Immutable events: `ArticleCreated`, `TitleChanged`, `DescriptionChanged`, `CultureChanged`,
  `PermissionChanged`, `DraftContentChanged`, `ArticlePublished`, `StatusChanged`, `FlagsChanged`,
  `PublishedDateChanged`, `ExpiresDateChanged` and `ImageAdded` (bytes checked to be PNG, JPEG, GIF, WebP or
  AVIF).
- `ArticleReference`, the answer to `ArticleCreated`, and `ArticleNotFoundException` for a 404.
- `ServerOptions`: API keys (with rotation), base path, body and image size limits, time zone of dates without
  an offset, a PSR-3 or callable logger, debug mode.
- `SeoMatchRequestHandler`, a PSR-15 bridge with no hard dependency.
- `bin/seomatch key`, which prints a new random API key.
- Examples: a drop-in folder for plain PHP sites, Laravel, Symfony and nginx.
- Runs on PHP 8.1 to 8.4 without Composer and without mbstring.
