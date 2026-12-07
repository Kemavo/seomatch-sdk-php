# SeoMatch SDK for PHP: wire contract, version 1

This is the HTTP contract between SeoMatch (seomatch.net) and an endpoint on your site. SeoMatch is the client; your
site is the server. The SDK implements the server side: it checks the key, parses each call and hands it to your
handler as a typed event. You only need this document to debug an integration or to implement the contract without
the SDK.

SeoMatch versions differ in two details, and the SDK accepts both:

- current versions send the API key on every request and publish with the content in the body;
- older versions send the key only when it is a GUID and publish with an empty body.

## Base URL and routing

In the SeoMatch panel you add a "Własna strona (PHP / API)" site with a base URL, for example
`https://example.com/seomatch`. The panel accepts only absolute `https://` addresses without a query (`?`) or fragment
(`#`); the address may contain a path and is saved without a trailing slash. Every route is the base URL followed by a
path from the table below, so `https://example.com/seomatch/api/articles/{id}/title`.

The SDK routes by the end of the request path: it finds `/api`, `/api/articles`, `/api/articles/{id}` or
`/api/articles/{id}/{action}` at the end of the path, whatever comes before it. So the same front controller works in any
folder, behind `/index.php/...` style URLs (PATH_INFO) and behind rewrites. Set `basePath` (for example `/seomatch`) to
require the routes to start right after that prefix instead.

Matching is case-insensitive for `api`, `articles` and the action. `{id}` is percent-decoded and must match
`[A-Za-z0-9_-]{1,64}`; anything else is 404. A trailing slash is allowed. Because the match is at the end of the path, a
base URL typed with `/api` at the end (`https://example.com/seomatch/api`) still works.

## What SeoMatch sends

On every request, including the connection test:

- `X-Api-Key`: the key exactly as it was saved in the panel (trimmed; any letter case),
- `Accept: application/json` and `User-Agent: SeoMatch/1.0`,
- JSON bodies with `Content-Type: application/json; charset=utf-8`, images with `application/octet-stream`.

SeoMatch waits 60 seconds per call and does not retry. Any `2xx` answer is success. Anything else is recorded as a
failure on the article's link in SeoMatch, with the status code and the first 200 characters of the answer (the key
masked), so the `error` and `detail` of the SDK's error answers are what the customer sees there.

## Authentication

Every `/api/articles*` request carries the key in a header:

```
X-Api-Key: 00000000-0000-4000-8000-00000000000a
```

- The key is a GUID, configured on both sides (the panel and `ServerOptions`). The SDK refuses to start with a key that
  is not a GUID or is all zeros.
- Comparison is constant-time (`hash_equals`) after normalising both sides the way .NET's `Guid.TryParse` reads them:
  the `D`, `N`, `B` and `P` formats and any letter case are the same key.
- Several keys may be configured at once (`apiKey: [$new, $old]`) to rotate a key without downtime.
- A missing or wrong key on any `/api/articles*` route answers `401 {"error":"unauthorized"}` before anything else is
  checked, so an unauthenticated caller cannot learn whether an article exists. Your handler is not called.
- The key is never written to logs or error messages.
- Use HTTPS: the key travels in every request.

## Connection test: `GET /api`

| Request | Response |
|---|---|
| no `X-Api-Key` header | `200 {"status":"ok"}` |
| a wrong key | `401 {"error":"unauthorized"}` |
| the right key | `200 {"status":"ok","name":"seomatch-sdk-php","version":"1"}` |

SeoMatch calls it before every operation and requires `200` with `"status":"ok"`. The answer without a key stays `200`
because older SeoMatch versions send the header only when the key is a GUID. A `401` or `403` answer shows up in the
panel as a wrong API key. `HEAD` is accepted too. The connection test never reaches your handler.

## Request bodies

JSON bodies are UTF-8, written by .NET's System.Text.Json with its default options:

- property names exactly as declared (`organizationId` in the create call, `Content` / `UserId` in the draft call),
- `<`, `>`, `&`, `'`, `"`, `+` and every non-ASCII character escaped as `\u003C`, `\u0107` and so on,
- dates as ISO 8601 strings with up to seven fractional digits, ending in `Z`, in an offset, or in nothing when the
  value has no time zone.

The SDK decodes JSON properly, so the escaping does not matter. It also accepts a UTF-8 byte order mark and surrounding
whitespace. Property names are matched case-insensitively (`Content` and `content` are the same). The `Content-Type`
header is not checked.

## Responses

Every answer is JSON with `Content-Type: application/json; charset=utf-8`, `Cache-Control: no-store` and
`X-Content-Type-Options: nosniff`. Successful calls answer `200 {"ok":true}` unless the table below says otherwise;
SeoMatch only looks at the status code. Errors answer:

```json
{"error": "invalid_body", "detail": "Body must be a JSON string."}
```

| Status | `error` | When |
|---|---|---|
| 400 | `invalid_body` | the body is not valid JSON or not the expected shape, a text field is too long, a GUID field is not a GUID |
| 400 | `empty_body` | a body is required and missing, or an image has no bytes |
| 400 | `invalid_status` | an unknown article status |
| 400 | `invalid_date` | a date that cannot be read |
| 400 | `invalid_name` / `invalid_type` | the image query parameters are wrong |
| 401 | `unauthorized` | no key or a wrong key |
| 404 | `not_found` | an unknown route or action, an id that is not URL-safe, or your handler threw `ArticleNotFoundException` |
| 405 | `method_not_allowed` | a known route with the wrong method (with an `Allow` header) |
| 413 | `payload_too_large` | the body is larger than `maxBodyBytes` (JSON) or `maxImageBytes` (images), or PHP's own `post_max_size` dropped it |
| 415 | `unsupported_media_type` | the image is not PNG, JPEG, GIF, WebP or AVIF |
| 500 | `internal_error` | your handler threw any other exception, or something else failed; the message goes to the log (and to the answer only with `debug`) |

`detail` is a human-readable explanation and may change; rely on the status and `error`. A request that fails
validation (400, 401, 405, 413, 415) never reaches your handler.

## Routes and events

`{id}` is the id your handler returned for the create call.

| Method and path | Body | Event |
|---|---|---|
| `GET /api` | none | none (see "Connection test") |
| `POST /api/articles` | `{"organizationId": guid\|null, "userId": guid\|null, "projectId": guid\|null}` | `ArticleCreated`; answers `{"id": "...", "url": "..."}` |
| `PUT /api/articles/{id}/title` | JSON string | `TitleChanged` |
| `PUT /api/articles/{id}/description` | JSON string | `DescriptionChanged` |
| `PUT /api/articles/{id}/culture` | JSON string | `CultureChanged` |
| `PUT /api/articles/{id}/permission` | JSON string | `PermissionChanged` |
| `PUT /api/articles/{id}/status` | JSON string | `StatusChanged` |
| `PUT /api/articles/{id}/draft-content` | `{"Content": string, "UserId": guid\|null}` | `DraftContentChanged` |
| `POST /api/articles/{id}/publish` | empty, or `{"content": string}` | `ArticlePublished` |
| `PUT /api/articles/{id}/flags` | JSON array of strings | `FlagsChanged` |
| `PUT /api/articles/{id}/published-date` | JSON date string | `PublishedDateChanged` |
| `PUT /api/articles/{id}/expires-date` | JSON date string | `ExpiresDateChanged` |
| `POST /api/articles/{id}/images?name={guid}&type={type}` | the image bytes | `ImageAdded`; answers `{"ok":true,"name":"..."}` |

There is no route for reading an article back: `GET /api/articles/{id}` is 404.

### `POST /api/articles`

```json
{"organizationId":"00000000-0000-4000-8000-000000000001","userId":"00000000-0000-4000-8000-000000000002","projectId":"00000000-0000-4000-8000-000000000003"}
```

SeoMatch asks your site to create an empty article. Your handler creates a hidden record and returns an
`ArticleReference`; the SDK answers with it:

```json
{"id":"42","url":"https://example.com/blog/42"}
```

- `id` is always sent as a string. It must match `[A-Za-z0-9_-]{1,64}`, because SeoMatch puts it in the path of every
  later call; a database key or a GUID works.
- `url` must be an absolute `http(s)` URL. SeoMatch shows it as the article link. The article has no title yet, so a
  URL built from the id is the safe choice.
- An empty body or `{}` is accepted; each id may be `null` or absent. GUIDs reach the event in lower case. Any other
  shape is 400.

### Text fields: `title`, `description`, `culture`, `permission`

The body is a bare JSON string, for example `"Jak wybra\u0107 najlepszy ekspres do kawy?"`. Values are trimmed; `null`
or an empty string reaches the event as `null` (the field was cleared). Limits, in characters: title 500, description
5000, culture 35, permission 255; a longer value is 400. Culture is passed as sent (`pl-pl`, `pl-PL`).

### `status`

A JSON string with a status name, in any letter case: `Hide`, `Show`, `Unpublish`, `Verification`, `Draft`,
`Archives`. As with .NET's `Enum.TryParse`, the numbers `"0"` to `"5"` are accepted too, in that order. Anything else is
`400 invalid_status`. The event carries the `ArticleStatus` enum:

| Status | Meaning for your site |
|---|---|
| `Show` | published: listed and its page opens (`isListed()`, `isAccessible()`) |
| `Unpublish` | not listed, but its page still opens through the link (`isAccessible()`) |
| `Hide`, `Verification`, `Draft`, `Archives` | hidden; new articles start as `Draft` |

The status decides visibility on its own. It can arrive before or after the content: show an article once it has both
the status `Show` and published content.

### `draft-content`

```json
{"Content":"\u003Ch2\u003EWst\u0119p\u003C/h2\u003E...","UserId":"00000000-0000-4000-8000-000000000002"}
```

A new draft of the article body and its author. The live article does not change until it is published. `UserId` may
be `null` or absent. A bare JSON string is accepted as the content too.

Store the draft: older SeoMatch versions publish without sending the content again.

### `publish`

- **`{"content": "<html>"}`** (current versions; `Content` works too): `ArticlePublished::$html` is that HTML. Publish
  it, and store it as the draft as well, so both stay the same.
- **Empty body** (older versions: `Content-Length: 0`, no `Content-Type`), `{}` or `{"content": null}`:
  `ArticlePublished::$html` is `null` and `usesStoredDraft()` is `true`. Publish the draft you stored on
  `DraftContentChanged`. When you have no draft, keep the live content: an empty publish should never take an article
  down.

The HTML is passed as sent; the SDK strips nothing. Sanitise it before output if your site needs to.

### `flags`

A JSON array of flag names, for example `["Ai"]`; `[]` clears them, and the event always carries the complete set.
Known flags arrive in their canonical spelling (`Ai`, `Nsfw`, `Sponsor`, `Premium`, matched case-insensitively). `None`
is dropped. Unknown names that look like identifiers (`^[A-Za-z][A-Za-z0-9_]{0,49}$`) are kept, so a new flag does not
break older sites. A comma-separated JSON string (`"Ai, Nsfw"`) is accepted as well.

### `published-date` and `expires-date`

A JSON date string:

- `"2026-12-07T09:30:00.1234567Z"`: UTC,
- `"2026-12-07T10:30:00+01:00"`: with an offset,
- `"2026-12-07T09:30:00"`: no time zone; read in `assumeTimezone` (default UTC).

The event carries a `DateTimeImmutable` in UTC with microsecond precision. `"0001-01-01T00:00:00"` (.NET's
`DateTime.MinValue`) and `null` mean the date was cleared and arrive as `null`. An unreadable value is
`400 invalid_date`.

### `images`

`POST /api/articles/{id}/images?name=00000000-0000-4000-8000-000000000004&type=Header`, body: the raw image bytes
(`Content-Type: application/octet-stream`; the header is not required).

- `name` is a GUID in any .NET format and reaches the event in lower case; use it in the file name. The same name sent
  again replaces the image. Without `name` the SDK makes up a new GUID.
- `type` is a name or number: `None`, `Header`, `Content`, `Gallery`, `Background`. Without `type`: `None`. `Header`
  is the cover image.
- The bytes must be a PNG, JPEG, GIF, WebP or AVIF image, recognised by their content, not by a header or a file name
  (`415` otherwise). SVG is refused because it can carry scripts. The event carries the MIME type and file extension
  read from the bytes, and the width and height when they can be read.
- Answer: `{"ok":true,"name":"00000000-0000-4000-8000-000000000004"}`.

## Call sequences

A new article, with a connection test before every call:

```
POST /api/articles
PUT  culture, title, description, draft-content, flags
POST images?name=...&type=Header
POST publish            (older versions: empty body, the draft goes live)
PUT  status "Show"      (may come earlier or later, from a separate change)
PUT  published-date
```

An article sent again from SeoMatch:

```
POST /api/articles
PUT  title, description (description only when there is one)
POST publish            {"content": "..."}
POST images?name=...&type=Header   (only when the article has a cover)
PUT  status             (last, so the article goes public only once its content is in place; not sent for Draft)
```

Sending an article again creates a new article on your site, and it does not send culture, flags or dates.

Other changes arrive one call at a time as they happen in SeoMatch. The tests in this repository replay these sequences
with the exact bodies (`tests/Fixtures/SeoMatchCalls.php`, `tests/e2e/run.sh`).

## Delivery

- **Order**: after the create call, events can arrive in any order. Do not assume the title comes before the content.
- **Repeats**: the same event can arrive again. Make every handler method idempotent: set the value, do not append it.
- **No retries**: a failed call is not sent again automatically; it shows as an error on the article's link in
  SeoMatch, where it can be sent again by hand.
- **Time**: SeoMatch waits up to 60 seconds. Keep handlers fast; move slow work (image resizing, cache warm-up) to a
  queue.

## Limits

| `ServerOptions` | Default | Applies to |
|---|---|---|
| `maxBodyBytes` | 16 MiB | each JSON request |
| `maxImageBytes` | 10 MiB | each image |

`Server::run()` and the bridges read at most the larger limit plus one byte, so an oversized request is refused without
being read in full. PHP's `post_max_size` (and the web server's own limit, such as nginx `client_max_body_size`) must
be at least as large. When PHP drops a body for being too large, the SDK sees a declared `Content-Length` with no body
and answers 413 with a hint about `post_max_size`.

## Versioning

The authenticated connection test reports `"version":"1"`. Additions that older endpoints can ignore (new optional
fields, new routes) keep version 1. A change that breaks an endpoint gets a new version number.
