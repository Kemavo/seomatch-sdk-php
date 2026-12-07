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
use Kemavo\SeoMatch\Http\HttpException;
use Kemavo\SeoMatch\Http\Request;
use Kemavo\SeoMatch\Http\Response;
use Kemavo\SeoMatch\Image\ImageInspector;
use Kemavo\SeoMatch\Support\DotNetDate;
use Kemavo\SeoMatch\Support\Guid;
use Kemavo\SeoMatch\Support\Json;
use Kemavo\SeoMatch\Support\Text;

/**
 * The endpoint SeoMatch calls: routing, API key check, request parsing and the error answers. Each valid call
 * becomes a typed event for your {@see ArticleEventHandlerInterface}.
 *
 * Framework-agnostic: call run() in a plain PHP script, or build a Request, hand it to handle() and send the
 * Response. The routes are relative to the address entered in the SeoMatch panel, so "https://example.com/seomatch"
 * receives "https://example.com/seomatch/api/articles/{id}/title". See docs/API.md for the wire contract.
 */
final class Server
{
    public const NAME = 'seomatch-sdk-php';

    /** Version of the wire contract this library speaks. */
    public const PROTOCOL_VERSION = '1';

    /** Article ids accepted in URLs. */
    public const ID_PATTERN = '/^[A-Za-z0-9_-]{1,64}$/';

    /** Longest accepted value of each text field, in characters. */
    private const TEXT_LIMITS = ['title' => 500, 'description' => 5000, 'culture' => 35, 'permission' => 255];

    private readonly ServerOptions $options;

    private readonly \DateTimeZone $assumeTimezone;

    /**
     * @param ServerOptions|array<array-key, mixed> $options Options, or an array for {@see ServerOptions::fromArray()}
     */
    public function __construct(
        ServerOptions|array $options,
        private readonly ArticleEventHandlerInterface $handler,
    ) {
        $this->options = $options instanceof ServerOptions ? $options : ServerOptions::fromArray($options);
        $this->assumeTimezone = new \DateTimeZone($this->options->assumeTimezone);
    }

    /**
     * Handles the request PHP is serving now and sends the response.
     */
    public function run(): void
    {
        $this->handle(Request::fromGlobals($this->bodyLimit()))->send();
    }

    /**
     * The largest body any route accepts. Adapters read at most this many bytes plus one, so a larger body is
     * answered with 413 without being read in full.
     */
    public function bodyLimit(): int
    {
        return max($this->options->maxBodyBytes, $this->options->maxImageBytes);
    }

    public function handle(Request $request): Response
    {
        try {
            $response = $this->dispatch($request);
        } catch (HttpException $e) {
            $body = ['error' => $e->error];
            if ($e->detail !== null) {
                $body['detail'] = $e->detail;
            }
            $response = Response::json($body, $e->status, $e->headers);
        } catch (ArticleNotFoundException) {
            $response = Response::json(['error' => 'not_found'], 404);
        } catch (\Throwable $e) {
            $this->log('error', 'SeoMatch: request failed: ' . $e->getMessage(), [
                'exception' => $e::class,
                'method' => $request->method,
                'path' => $request->path,
            ]);
            $body = ['error' => 'internal_error'];
            if ($this->options->debug) {
                $body['detail'] = $e->getMessage();
            }
            $response = Response::json($body, 500);
        }

        $this->log(
            $response->status >= 400 ? 'warning' : 'info',
            sprintf('SeoMatch: %s %s -> %d', $request->method, $request->path, $response->status),
            ['ip' => $request->clientIp],
        );

        return $response;
    }

    private function dispatch(Request $request): Response
    {
        $route = $this->route($request->path);
        if ($route === null) {
            throw HttpException::notFound();
        }

        if (!$route['articles']) {
            $this->allow($request, ['GET', 'HEAD']);

            return $this->ping($request);
        }

        // Every /api/articles route needs the key, before anything else is revealed.
        $this->authorize($request);

        $id = $route['id'];
        if ($id === null) {
            $this->allow($request, ['POST']);

            return $this->create($request);
        }

        $action = $route['action'];
        if ($action === null || preg_match(self::ID_PATTERN, $id) !== 1) {
            throw HttpException::notFound();
        }

        switch ($action) {
            case 'title':
            case 'description':
            case 'culture':
            case 'permission':
                $this->allow($request, ['PUT']);
                $this->setText($request, $id, $action);
                break;
            case 'status':
                $this->allow($request, ['PUT']);
                $this->setStatus($request, $id);
                break;
            case 'draft-content':
                $this->allow($request, ['PUT']);
                $this->setDraft($request, $id);
                break;
            case 'flags':
                $this->allow($request, ['PUT']);
                $this->setFlags($request, $id);
                break;
            case 'published-date':
            case 'expires-date':
                $this->allow($request, ['PUT']);
                $this->setDate($request, $id, $action);
                break;
            case 'publish':
                $this->allow($request, ['POST']);
                $this->publish($request, $id);
                break;
            case 'images':
                $this->allow($request, ['POST']);

                return $this->addImage($request, $id);
            default:
                throw HttpException::notFound();
        }

        return Response::json(['ok' => true]);
    }

    /**
     * Finds "/api", "/api/articles", "/api/articles/{id}" or "/api/articles/{id}/{action}" at the end of the path
     * (or right after the configured base path).
     *
     * @return array{articles: bool, id: ?string, action: ?string}|null
     */
    private function route(string $path): ?array
    {
        $tail = '/api(?:/(articles)(?:/([^/]+)(?:/([^/]+))?)?)?/*$~i';
        $basePath = $this->options->basePath;
        if ($basePath === null) {
            $pattern = '~' . $tail;
        } else {
            if ($basePath !== '') {
                if (!str_starts_with($path, $basePath . '/')) {
                    return null;
                }
                $path = substr($path, strlen($basePath));
            }
            $pattern = '~^' . $tail;
        }

        if (preg_match($pattern, $path, $match) !== 1) {
            return null;
        }

        $articles = ($match[1] ?? '') !== '';
        $id = ($match[2] ?? '') !== '' ? rawurldecode($match[2]) : null;
        $action = ($match[3] ?? '') !== '' ? strtolower(rawurldecode($match[3])) : null;

        return ['articles' => $articles, 'id' => $id, 'action' => $action];
    }

    /**
     * @param list<string> $methods
     */
    private function allow(Request $request, array $methods): void
    {
        if (!in_array($request->method, $methods, true)) {
            throw HttpException::methodNotAllowed($methods);
        }
    }

    /**
     * GET /api: SeoMatch's connection test. Without a key it only says the endpoint is there; with a key it
     * also checks the key, so a wrong key shows up when the integration is set up.
     */
    private function ping(Request $request): Response
    {
        $key = $request->header('X-Api-Key');
        if ($key === null || trim($key) === '') {
            return Response::json(['status' => 'ok']);
        }

        if (!$this->keyMatches($key)) {
            $this->log('warning', 'SeoMatch: connection test with a wrong API key.', ['ip' => $request->clientIp]);

            throw HttpException::unauthorized();
        }

        return Response::json(['status' => 'ok', 'name' => self::NAME, 'version' => self::PROTOCOL_VERSION]);
    }

    private function authorize(Request $request): void
    {
        $key = $request->header('X-Api-Key');
        if ($key === null || !$this->keyMatches($key)) {
            $this->log('warning', $key === null ? 'SeoMatch: call without an API key.' : 'SeoMatch: call with a wrong API key.', [
                'ip' => $request->clientIp,
                'path' => $request->path,
            ]);

            throw HttpException::unauthorized();
        }
    }

    private function keyMatches(string $key): bool
    {
        $given = Guid::normalize($key) ?? '';
        $matches = false;
        foreach ($this->options->apiKeys as $expected) {
            // hash_equals: the comparison takes as long whatever the key is.
            $matches = hash_equals($expected, $given) || $matches;
        }

        return $matches && $given !== '';
    }

    /**
     * POST /api/articles, body: {"organizationId": guid|null, "userId": guid|null, "projectId": guid|null}.
     */
    private function create(Request $request): Response
    {
        $data = $this->readJson($request, true) ?? [];
        if (!self::isObject($data)) {
            throw HttpException::badRequest('Body must be a JSON object such as {"organizationId": null, "userId": null, "projectId": null}.');
        }

        $reference = $this->handler->onArticleCreated(new ArticleCreated(
            organizationId: self::optionalGuid($data, 'organizationId'),
            projectId: self::optionalGuid($data, 'projectId'),
            userId: self::optionalGuid($data, 'userId'),
        ));

        return Response::json(['id' => $reference->id, 'url' => $reference->url]);
    }

    /**
     * PUT title | description | culture | permission, body: a JSON string.
     */
    private function setText(Request $request, string $id, string $field): void
    {
        $value = $this->readJson($request, false);
        if ($value !== null && !is_string($value)) {
            throw HttpException::badRequest('Body must be a JSON string.');
        }
        $value = $value === null ? null : trim($value);
        if ($value === '') {
            $value = null;
        }
        $limit = self::TEXT_LIMITS[$field] ?? 255;
        if ($value !== null && Text::length($value) > $limit) {
            throw HttpException::badRequest(sprintf('The %s is longer than %d characters.', $field, $limit));
        }

        switch ($field) {
            case 'title':
                $this->handler->onTitleChanged(new TitleChanged($id, $value));
                break;
            case 'description':
                $this->handler->onDescriptionChanged(new DescriptionChanged($id, $value));
                break;
            case 'culture':
                $this->handler->onCultureChanged(new CultureChanged($id, $value));
                break;
            default:
                $this->handler->onPermissionChanged(new PermissionChanged($id, $value));
        }
    }

    /**
     * PUT status, body: a JSON string with a status name ("Show") in any case, or its number.
     */
    private function setStatus(Request $request, string $id): void
    {
        $value = $this->readJson($request, false);
        $status = is_string($value) ? ArticleStatus::parse($value) : null;
        if ($status === null) {
            throw HttpException::badRequest(
                'Body must be a JSON string with an article status: ' . implode(', ', ArticleStatus::names()) . '.',
                'invalid_status',
            );
        }

        $this->handler->onStatusChanged(new StatusChanged($id, $status));
    }

    /**
     * PUT draft-content, body: {"Content": "<html>", "UserId": guid|null} (camelCase accepted too).
     */
    private function setDraft(Request $request, string $id): void
    {
        $data = $this->readJson($request, false);
        $userId = null;
        if (is_string($data) || $data === null) {
            $content = $data;
        } elseif (self::isObject($data)) {
            $content = self::field($data, 'content');
            if ($content !== null && !is_string($content)) {
                throw HttpException::badRequest('"Content" must be a string.');
            }
            $userId = self::optionalGuid($data, 'userId');
        } else {
            throw HttpException::badRequest('Body must be a JSON object such as {"Content": "<p>...</p>", "UserId": null}.');
        }

        $this->handler->onDraftContentChanged(new DraftContentChanged($id, $content, $userId));
    }

    /**
     * POST publish. Body {"content": "<html>"}: publish that HTML. Empty body (older SeoMatch versions): publish
     * the stored draft, signalled by a null html.
     */
    private function publish(Request $request, string $id): void
    {
        $data = $this->readJson($request, true);
        $content = null;
        if (is_string($data)) {
            $content = $data;
        } elseif (self::isObject($data)) {
            $content = self::field($data, 'content');
            if ($content !== null && !is_string($content)) {
                throw HttpException::badRequest('"content" must be a string.');
            }
        } elseif ($data !== null) {
            throw HttpException::badRequest('Body must be empty or a JSON object such as {"content": "<p>...</p>"}.');
        }

        $this->handler->onArticlePublished(new ArticlePublished($id, $content));
    }

    /**
     * PUT flags, body: a JSON array of flag names (["Ai"]).
     */
    private function setFlags(Request $request, string $id): void
    {
        $data = $this->readJson($request, false) ?? [];
        if (is_string($data)) {
            $data = [$data];
        }
        if (!is_array($data) || !array_is_list($data)) {
            throw HttpException::badRequest('Body must be a JSON array of flag names such as ["Ai"].');
        }

        $flags = [];
        foreach ($data as $item) {
            if (!is_string($item)) {
                throw HttpException::badRequest('Body must be a JSON array of flag names such as ["Ai"].');
            }
            // A single string may also list several flags: "Ai, Nsfw".
            foreach (explode(',', $item) as $name) {
                $flag = ArticleFlag::normalize($name);
                if ($flag !== null && !in_array($flag, $flags, true)) {
                    $flags[] = $flag;
                }
            }
        }

        $this->handler->onFlagsChanged(new FlagsChanged($id, $flags));
    }

    /**
     * PUT published-date | expires-date, body: a JSON date string such as "2026-12-07T09:30:00Z".
     */
    private function setDate(Request $request, string $id, string $action): void
    {
        $value = $this->readJson($request, false);
        if ($value !== null && !is_string($value)) {
            throw HttpException::badRequest('Body must be a JSON date string such as "2026-12-07T09:30:00Z".', 'invalid_date');
        }
        try {
            $date = $value === null ? null : DotNetDate::parse($value, $this->assumeTimezone);
        } catch (\InvalidArgumentException $e) {
            throw HttpException::badRequest($e->getMessage(), 'invalid_date');
        }

        if ($action === 'published-date') {
            $this->handler->onPublishedDateChanged(new PublishedDateChanged($id, $date));
        } else {
            $this->handler->onExpiresDateChanged(new ExpiresDateChanged($id, $date));
        }
    }

    /**
     * POST images?name={guid}&type={ImageType}, body: the image bytes. Type Header is the cover image.
     */
    private function addImage(Request $request, string $id): Response
    {
        $nameParameter = $request->queryValue('name');
        $name = $nameParameter === null || trim($nameParameter) === '' ? Guid::v4() : Guid::normalize($nameParameter);
        if ($name === null) {
            throw HttpException::badRequest('Query parameter "name" must be a GUID.', 'invalid_name');
        }

        $typeParameter = $request->queryValue('type');
        $type = $typeParameter === null || trim($typeParameter) === '' ? ImageType::None : ImageType::parse($typeParameter);
        if ($type === null) {
            throw HttpException::badRequest(
                'Query parameter "type" must be one of: ' . implode(', ', array_map(static fn (ImageType $t): string => $t->value, ImageType::cases())) . '.',
                'invalid_type',
            );
        }

        $this->guardSize($request, $this->options->maxImageBytes);
        if ($request->body === '') {
            throw HttpException::badRequest('The image is empty.', 'empty_body');
        }
        $image = ImageInspector::inspect($request->body);
        if ($image === null) {
            throw HttpException::unsupportedMediaType('Only PNG, JPEG, GIF, WebP and AVIF images are accepted.');
        }

        $this->handler->onImageAdded(new ImageAdded(
            $id,
            $name,
            $type,
            $request->body,
            $image['mime'],
            $image['extension'],
            $image['width'],
            $image['height'],
        ));

        return Response::json(['ok' => true, 'name' => $name]);
    }

    /**
     * The decoded JSON body; null for JSON null and, when $allowEmpty, for an empty body.
     */
    private function readJson(Request $request, bool $allowEmpty): mixed
    {
        $this->guardSize($request, $this->options->maxBodyBytes);

        $body = trim($request->body);
        if ($body === '') {
            if ($allowEmpty) {
                return null;
            }

            throw HttpException::badRequest('The body is empty.', 'empty_body');
        }

        try {
            return Json::decode($body);
        } catch (\JsonException $e) {
            throw HttpException::badRequest('The body is not valid JSON: ' . $e->getMessage());
        }
    }

    private function guardSize(Request $request, int $limit): void
    {
        $declared = $request->contentLength();
        if (($declared !== null && $declared > $limit) || strlen($request->body) > $limit) {
            throw HttpException::tooLarge($limit);
        }
        if ($declared !== null && $declared > 0 && $request->body === '') {
            throw HttpException::tooLarge(
                $limit,
                'The request body did not reach PHP; raise post_max_size (and check upload limits) on the server.',
            );
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    private function log(string $level, string $message, array $context = []): void
    {
        $logger = $this->options->logger;
        if ($logger === null) {
            if ($level === 'error') {
                error_log($message);
            }

            return;
        }

        try {
            $logger($level, $message, $context);
        } catch (\Throwable) {
            // A broken logger must not break SeoMatch's call.
        }
    }

    /**
     * Whether decoded JSON is an object ({} decodes to an empty array too).
     *
     * @phpstan-assert-if-true array<array-key, mixed> $data
     */
    private static function isObject(mixed $data): bool
    {
        return is_array($data) && ($data === [] || !array_is_list($data));
    }

    /**
     * A property of a JSON object, matched case-insensitively ("Content" or "content").
     *
     * @param array<array-key, mixed> $data
     */
    private static function field(array $data, string $name): mixed
    {
        if (array_key_exists($name, $data)) {
            return $data[$name];
        }
        foreach ($data as $key => $value) {
            if (strcasecmp((string) $key, $name) === 0) {
                return $value;
            }
        }

        return null;
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private static function optionalGuid(array $data, string $name): ?string
    {
        $value = self::field($data, $name);
        if ($value === null || $value === '') {
            return null;
        }

        $guid = is_string($value) ? Guid::normalize($value) : null;
        if ($guid === null) {
            throw HttpException::badRequest(sprintf('"%s" must be a GUID or null.', $name));
        }

        return $guid;
    }
}
