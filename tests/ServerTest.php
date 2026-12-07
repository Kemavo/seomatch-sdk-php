<?php

declare(strict_types=1);

namespace Kemavo\SeoMatch\Tests;

use Kemavo\SeoMatch\ArticleEventHandler;
use Kemavo\SeoMatch\ArticleReference;
use Kemavo\SeoMatch\ArticleStatus;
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
use Kemavo\SeoMatch\Http\Request;
use Kemavo\SeoMatch\Http\Response;
use Kemavo\SeoMatch\ImageType;
use Kemavo\SeoMatch\Server;
use Kemavo\SeoMatch\ServerOptions;
use Kemavo\SeoMatch\Tests\Fixtures\RecordingHandler;
use Kemavo\SeoMatch\Tests\Fixtures\SeoMatchCalls;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The wire contract, replayed with the exact requests SeoMatch sends.
 */
final class ServerTest extends TestCase
{
    private const KEY = SeoMatchCalls::KEY;

    private const WRONG_KEY = '00000000-0000-4000-8000-0000000000ff';

    private const UNKNOWN_ID = '404';

    private const API = '/seomatch/api';

    private RecordingHandler $handler;

    /** @var list<array{string, string}> */
    private array $logs = [];

    protected function setUp(): void
    {
        $this->handler = new RecordingHandler();
    }

    public function testPingWithoutAKeyOnlySaysOk(): void
    {
        $response = $this->call($this->server(), 'GET', self::API, '', null);

        self::assertSame(200, $response->status);
        self::assertSame('{"status":"ok"}', $response->body);
        self::assertSame('application/json; charset=utf-8', $response->header('Content-Type'));
    }

    public function testPingWithTheRightKeyNamesTheLibrary(): void
    {
        $server = $this->server();

        foreach ([self::KEY, strtoupper(self::KEY), '{' . self::KEY . '}', str_replace('-', '', self::KEY)] as $key) {
            $response = $this->call($server, 'GET', self::API, '', $key);
            self::assertSame(200, $response->status);
            self::assertSame(['status' => 'ok', 'name' => 'seomatch-sdk-php', 'version' => '1'], $response->data());
        }
    }

    public function testPingWithAWrongKeyIsRejected(): void
    {
        $response = $this->call($this->server(), 'GET', self::API, '', self::WRONG_KEY);

        self::assertSame(401, $response->status);
        self::assertSame(['error' => 'unauthorized'], $response->data());
    }

    #[DataProvider('articleRoutes')]
    public function testArticleRoutesNeedTheKey(string $method, string $path, string $body): void
    {
        $server = $this->server();
        $this->handler->articles = ['1'];

        foreach ([null, '', 'not-a-guid', self::WRONG_KEY] as $key) {
            $response = $this->call($server, $method, self::API . $path, $body, $key);
            self::assertSame(401, $response->status, sprintf('%s %s with key %s', $method, $path, var_export($key, true)));
            self::assertSame(['error' => 'unauthorized'], $response->data());
        }
        self::assertSame([], $this->handler->events);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function articleRoutes(): iterable
    {
        yield 'create' => ['POST', '/articles', SeoMatchCalls::CREATE];
        yield 'title' => ['PUT', '/articles/1/title', SeoMatchCalls::TITLE];
        yield 'draft' => ['PUT', '/articles/1/draft-content', SeoMatchCalls::DRAFT];
        yield 'publish' => ['POST', '/articles/1/publish', ''];
        yield 'status' => ['PUT', '/articles/1/status', SeoMatchCalls::STATUS_SHOW];
        yield 'image' => ['POST', '/articles/1/images?name=' . SeoMatchCalls::IMAGE_NAME . '&type=Header', 'x'];
        yield 'unknown action' => ['PUT', '/articles/1/nothing', '""'];
    }

    /**
     * The calls SeoMatch makes for a new article, each preceded by the connection test, become one typed event
     * each, in the same order.
     */
    public function testTheCallsSeoMatchMakesForANewArticle(): void
    {
        $server = $this->server();

        $id = $this->createArticle($server);
        $this->replay($server, $id, [
            ['PUT', 'culture', SeoMatchCalls::CULTURE],
            ['PUT', 'title', SeoMatchCalls::TITLE],
            ['PUT', 'description', SeoMatchCalls::DESCRIPTION],
            ['PUT', 'draft-content', SeoMatchCalls::DRAFT],
            ['PUT', 'flags', SeoMatchCalls::FLAGS],
            ['IMAGE', 'Header', ''],
            ['POST', 'publish', ''],
            ['PUT', 'status', SeoMatchCalls::STATUS_SHOW],
            ['PUT', 'published-date', SeoMatchCalls::PUBLISHED_DATE],
        ]);

        self::assertSame([
            'ArticleCreated',
            'CultureChanged',
            'TitleChanged',
            'DescriptionChanged',
            'DraftContentChanged',
            'FlagsChanged',
            'ImageAdded',
            'ArticlePublished',
            'StatusChanged',
            'PublishedDateChanged',
        ], $this->handler->names());

        $created = $this->handler->eventsOf(ArticleCreated::class)[0];
        self::assertSame(SeoMatchCalls::ORGANIZATION_ID, $created->organizationId);
        self::assertSame(SeoMatchCalls::PROJECT_ID, $created->projectId);
        self::assertSame(SeoMatchCalls::USER_ID, $created->userId);

        $culture = $this->handler->eventsOf(CultureChanged::class)[0];
        self::assertSame($id, $culture->articleId);
        self::assertSame('pl-pl', $culture->culture);
        self::assertSame(SeoMatchCalls::TITLE_TEXT, $this->handler->eventsOf(TitleChanged::class)[0]->title);
        self::assertSame(SeoMatchCalls::DESCRIPTION_TEXT, $this->handler->eventsOf(DescriptionChanged::class)[0]->description);

        $draft = $this->handler->eventsOf(DraftContentChanged::class)[0];
        self::assertSame(SeoMatchCalls::CONTENT_HTML, $draft->html);
        self::assertSame(SeoMatchCalls::USER_ID, $draft->userId);

        self::assertSame(['Ai'], $this->handler->eventsOf(FlagsChanged::class)[0]->flags);

        $image = $this->handler->eventsOf(ImageAdded::class)[0];
        self::assertSame(SeoMatchCalls::IMAGE_NAME, $image->name);
        self::assertSame(ImageType::Header, $image->type);
        self::assertSame(SeoMatchCalls::png(), $image->bytes);
        self::assertSame('image/png', $image->mimeType);
        self::assertSame(SeoMatchCalls::IMAGE_NAME . '.png', $image->fileName());
        self::assertSame([1, 1], [$image->width, $image->height]);

        $published = $this->handler->eventsOf(ArticlePublished::class)[0];
        self::assertNull($published->html, 'An empty publish asks for the stored draft.');
        self::assertTrue($published->usesStoredDraft());

        self::assertSame(ArticleStatus::Show, $this->handler->eventsOf(StatusChanged::class)[0]->status);

        $date = $this->handler->eventsOf(PublishedDateChanged::class)[0]->date;
        self::assertNotNull($date);
        self::assertSame('2026-12-07T09:30:00.123456+00:00', $date->format('Y-m-d\TH:i:s.uP'));
    }

    /**
     * When an article is sent again, SeoMatch publishes with the content in the body and no draft call.
     */
    public function testPublishWithContentInTheBody(): void
    {
        $server = $this->server();

        $id = $this->createArticle($server);
        $this->replay($server, $id, [
            ['POST', 'publish', SeoMatchCalls::PUBLISH_WITH_CONTENT],
            // PascalCase, as some .NET serializers write it, and a bare JSON string work too.
            ['POST', 'publish', '{"Content":"<p>B</p>"}'],
            ['POST', 'publish', '"<p>C</p>"'],
            ['POST', 'publish', '{"content":""}'],
        ]);

        $html = array_map(static fn (ArticlePublished $e): ?string => $e->html, $this->handler->eventsOf(ArticlePublished::class));
        self::assertSame([SeoMatchCalls::PUBLISHED_HTML, '<p>B</p>', '<p>C</p>', ''], $html);
    }

    public function testPublishWithoutContentAsksForTheStoredDraft(): void
    {
        $server = $this->server();

        $id = $this->createArticle($server);
        $this->replay($server, $id, [
            ['POST', 'publish', ''],
            ['POST', 'publish', '{}'],
            ['POST', 'publish', '{"content":null}'],
            ['POST', 'publish', 'null'],
        ]);

        foreach ($this->handler->eventsOf(ArticlePublished::class) as $event) {
            self::assertTrue($event->usesStoredDraft());
        }
        self::assertCount(4, $this->handler->eventsOf(ArticlePublished::class));
    }

    public function testDraftContent(): void
    {
        $server = $this->server();

        $id = $this->createArticle($server);
        $this->replay($server, $id, [
            ['PUT', 'draft-content', SeoMatchCalls::DRAFT_WITHOUT_USER],
            ['PUT', 'draft-content', '{"content":"<p>camel</p>","userId":"' . strtoupper(SeoMatchCalls::USER_ID) . '"}'],
            ['PUT', 'draft-content', '"<p>bare</p>"'],
            ['PUT', 'draft-content', '{"Content":null,"UserId":null}'],
        ]);

        $drafts = array_map(
            static fn (DraftContentChanged $e): array => [$e->html, $e->userId],
            $this->handler->eventsOf(DraftContentChanged::class),
        );
        self::assertSame([
            ['<p>Druga wersja.</p>', null],
            ['<p>camel</p>', SeoMatchCalls::USER_ID],
            ['<p>bare</p>', null],
            [null, null],
        ], $drafts);
    }

    public function testTextIsTrimmedAndEmptyMeansCleared(): void
    {
        $server = $this->server();

        $id = $this->createArticle($server);
        $this->replay($server, $id, [
            ['PUT', 'title', '"  Tytuł  "'],
            ['PUT', 'title', '"   "'],
            ['PUT', 'title', 'null'],
            ['PUT', 'description', '""'],
            ['PUT', 'culture', '"pl-PL"'],
            ['PUT', 'permission', '"Public"'],
        ]);

        self::assertSame(['Tytuł', null, null], array_map(static fn (TitleChanged $e): ?string => $e->title, $this->handler->eventsOf(TitleChanged::class)));
        self::assertNull($this->handler->eventsOf(DescriptionChanged::class)[0]->description);
        self::assertSame('pl-PL', $this->handler->eventsOf(CultureChanged::class)[0]->culture);
        self::assertSame('Public', $this->handler->eventsOf(PermissionChanged::class)[0]->permission);
    }

    public function testStatusNamesAreCaseInsensitive(): void
    {
        $server = $this->server();
        $id = $this->createArticle($server);

        $expected = ['"show"' => ArticleStatus::Show, '"UNPUBLISH"' => ArticleStatus::Unpublish, '"3"' => ArticleStatus::Verification, '" Hide "' => ArticleStatus::Hide, '"archives"' => ArticleStatus::Archives, '"Draft"' => ArticleStatus::Draft];
        foreach ($expected as $body => $status) {
            $this->replay($server, $id, [['PUT', 'status', $body]]);
            $events = $this->handler->eventsOf(StatusChanged::class);
            self::assertSame($status, $events[count($events) - 1]->status);
        }

        foreach (['"Bogus"', '"Published"', '1', 'null', '["Show"]', '"9"'] as $body) {
            $response = $this->call($server, 'PUT', self::API . "/articles/{$id}/status", $body);
            self::assertSame(400, $response->status, $body);
            self::assertSame('invalid_status', self::json($response)['error']);
        }
        self::assertCount(count($expected), $this->handler->eventsOf(StatusChanged::class));
    }

    public function testFlags(): void
    {
        $server = $this->server();
        $id = $this->createArticle($server);

        $this->replay($server, $id, [
            ['PUT', 'flags', '["ai","Sponsor","Ai","None","Future_Flag","<script>"]'],
            ['PUT', 'flags', '"Ai, Nsfw"'],
            ['PUT', 'flags', '[]'],
        ]);

        $flags = $this->handler->eventsOf(FlagsChanged::class);
        self::assertSame(['Ai', 'Sponsor', 'Future_Flag'], $flags[0]->flags);
        self::assertTrue($flags[0]->has('future_flag'));
        self::assertFalse($flags[0]->has('Nsfw'));
        self::assertSame(['Ai', 'Nsfw'], $flags[1]->flags);
        self::assertSame([], $flags[2]->flags);

        self::assertSame(400, $this->call($server, 'PUT', self::API . "/articles/{$id}/flags", '{"Ai":true}')->status);
        self::assertSame(400, $this->call($server, 'PUT', self::API . "/articles/{$id}/flags", '[1]')->status);
    }

    public function testDates(): void
    {
        $server = $this->server();
        $id = $this->createArticle($server);

        $this->replay($server, $id, [
            ['PUT', 'published-date', '"2026-12-07T10:30:00+01:00"'],
            ['PUT', 'expires-date', '"2027-01-31T00:00:00"'],
            // DateTime.MinValue, and null, clear a date.
            ['PUT', 'expires-date', '"0001-01-01T00:00:00"'],
            ['PUT', 'published-date', 'null'],
        ]);

        $published = $this->handler->eventsOf(PublishedDateChanged::class);
        $expires = $this->handler->eventsOf(ExpiresDateChanged::class);
        self::assertSame('2026-12-07T09:30:00+00:00', $published[0]->date?->format('c'));
        self::assertSame('2027-01-31T00:00:00+00:00', $expires[0]->date?->format('c'));
        self::assertNull($expires[1]->date);
        self::assertNull($published[1]->date);

        $response = $this->call($server, 'PUT', self::API . "/articles/{$id}/published-date", '"next week"');
        self::assertSame(400, $response->status);
        self::assertSame('invalid_date', self::json($response)['error']);

        // A date without an offset is read in the configured time zone.
        $handler = new RecordingHandler();
        $warsaw = $this->server(['assume_timezone' => 'Europe/Warsaw'], $handler);
        $handler->articles = ['1'];
        self::assertSame(200, $this->call($warsaw, 'PUT', self::API . '/articles/1/expires-date', '"2027-01-31T00:00:00"')->status);
        self::assertSame('2027-01-30T23:00:00+00:00', $handler->eventsOf(ExpiresDateChanged::class)[0]->date?->format('c'));
    }

    /**
     * The handler throws ArticleNotFoundException for ids it does not know; SeoMatch gets a 404.
     */
    public function testUnknownArticlesAre404(): void
    {
        $server = $this->server();
        $missing = self::UNKNOWN_ID;

        $calls = [
            ['PUT', '/title', SeoMatchCalls::TITLE],
            ['PUT', '/description', SeoMatchCalls::DESCRIPTION],
            ['PUT', '/culture', SeoMatchCalls::CULTURE],
            ['PUT', '/permission', '"public"'],
            ['PUT', '/status', SeoMatchCalls::STATUS_SHOW],
            ['PUT', '/draft-content', SeoMatchCalls::DRAFT],
            ['PUT', '/flags', SeoMatchCalls::FLAGS],
            ['PUT', '/published-date', SeoMatchCalls::PUBLISHED_DATE],
            ['PUT', '/expires-date', SeoMatchCalls::PUBLISHED_DATE],
            ['POST', '/publish', ''],
        ];
        foreach ($calls as [$method, $action, $body]) {
            $response = $this->call($server, $method, self::API . '/articles/' . $missing . $action, $body);
            self::assertSame(404, $response->status, $method . ' ' . $action);
            self::assertSame(['error' => 'not_found'], $response->data());
        }

        $image = $this->call($server, 'POST', self::API . "/articles/{$missing}/images?name=" . SeoMatchCalls::IMAGE_NAME . '&type=Header', SeoMatchCalls::png(), self::KEY, 'application/octet-stream');
        self::assertSame(404, $image->status);

        // There is no route for reading an article back, and ids that are not URL-safe never reach the handler.
        self::assertSame(404, $this->call($server, 'GET', self::API . '/articles/1')->status);
        self::assertSame(404, $this->call($server, 'PUT', self::API . '/articles/..%2F..%2Fetc/title', SeoMatchCalls::TITLE)->status);
        self::assertSame(404, $this->call($server, 'GET', '/somewhere/else')->status);
        self::assertSame([], $this->handler->events);
    }

    public function testInvalidBodiesAre400(): void
    {
        $server = $this->server();
        $id = $this->createArticle($server);

        $cases = [
            ['PUT', 'title', '{"title":"x"}'],
            ['PUT', 'title', 'Bez cudzysłowów'],
            ['PUT', 'title', ''],
            ['PUT', 'title', json_encode(str_repeat('a', 501)) ?: ''],
            ['PUT', 'description', json_encode(str_repeat('ą', 5001)) ?: ''],
            ['PUT', 'culture', json_encode(str_repeat('a', 36)) ?: ''],
            ['PUT', 'draft-content', '[1, 2]'],
            ['PUT', 'draft-content', '{"Content":42}'],
            ['PUT', 'draft-content', '{"Content":"x","UserId":"not-a-guid"}'],
            ['POST', 'publish', '42'],
            ['POST', 'publish', '{"content":["x"]}'],
            ['PUT', 'published-date', '20261207'],
        ];
        foreach ($cases as [$method, $action, $body]) {
            $response = $this->call($server, $method, self::API . "/articles/{$id}/{$action}", $body);
            self::assertSame(400, $response->status, $action . ' ' . $body);
            self::assertArrayHasKey('error', self::json($response));
        }

        self::assertSame(400, $this->call($server, 'POST', self::API . '/articles', '{"organizationId":"x"}')->status);
        self::assertSame(400, $this->call($server, 'POST', self::API . '/articles', '[1]')->status);
        self::assertSame(['ArticleCreated'], $this->handler->names(), 'No invalid call reached the handler.');
    }

    public function testCreateAcceptsAnEmptyBodyAndNulls(): void
    {
        $server = $this->server();

        foreach (['', '{}', '{"organizationId":null,"userId":null,"projectId":null}', '{"OrganizationId":""}'] as $number => $body) {
            $response = $this->call($server, 'POST', self::API . '/articles', $body);
            self::assertSame(200, $response->status, $body);
            $expectedId = (string) ($number + 1);
            // A numeric id from the handler is sent as a string.
            self::assertSame(['id' => $expectedId, 'url' => 'https://example.com/blog/' . $expectedId], $response->data());
        }

        foreach ($this->handler->eventsOf(ArticleCreated::class) as $event) {
            self::assertSame([null, null, null], [$event->organizationId, $event->projectId, $event->userId]);
        }
    }

    public function testImages(): void
    {
        $server = $this->server();
        $id = $this->createArticle($server);
        $path = self::API . "/articles/{$id}/images";

        $bad = [
            ['?name=not-a-guid&type=Header', SeoMatchCalls::png(), 400, 'invalid_name'],
            ['?name=' . SeoMatchCalls::IMAGE_NAME . '&type=Poster', SeoMatchCalls::png(), 400, 'invalid_type'],
            ['?name=' . SeoMatchCalls::IMAGE_NAME . '&type=Header', '', 400, 'empty_body'],
            ['?name=' . SeoMatchCalls::IMAGE_NAME . '&type=Header', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', 415, 'unsupported_media_type'],
            ['?name=' . SeoMatchCalls::IMAGE_NAME . '&type=Header', '<?php echo 1;', 415, 'unsupported_media_type'],
        ];
        foreach ($bad as [$query, $body, $status, $error]) {
            $response = $this->call($server, 'POST', $path . $query, $body, self::KEY, 'application/octet-stream');
            self::assertSame($status, $response->status, $query);
            self::assertSame($error, self::json($response)['error']);
        }
        self::assertSame([], $this->handler->eventsOf(ImageAdded::class));

        $cases = [
            ['?name=' . strtoupper(SeoMatchCalls::IMAGE_NAME) . '&type=Header', ImageType::Header],
            ['?name=' . SeoMatchCalls::IMAGE_NAME . '&type=content', ImageType::Content],
            ['?name=' . SeoMatchCalls::IMAGE_NAME . '&type=1', ImageType::Header],
            ['?name=' . SeoMatchCalls::IMAGE_NAME, ImageType::None],
        ];
        foreach ($cases as [$query, $type]) {
            $response = $this->call($server, 'POST', $path . $query, SeoMatchCalls::png(), self::KEY, 'image/jpeg');
            self::assertSame(['ok' => true, 'name' => SeoMatchCalls::IMAGE_NAME], $response->data(), $query);
            $events = $this->handler->eventsOf(ImageAdded::class);
            $event = $events[count($events) - 1];
            self::assertSame($type, $event->type, $query);
            self::assertSame('image/png', $event->mimeType, 'The MIME type comes from the bytes, not the request.');
            self::assertSame('png', $event->extension);
            self::assertSame(strlen(SeoMatchCalls::png()), $event->size());
        }

        // Without a name the image gets a new GUID.
        $response = $this->call($server, 'POST', $path . '?type=Gallery', SeoMatchCalls::png(), self::KEY, 'application/octet-stream');
        $name = self::json($response)['name'];
        self::assertIsString($name);
        self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $name);
    }

    public function testBodySizeLimits(): void
    {
        $server = $this->server(['max_body_bytes' => 1000, 'max_image_bytes' => 2000]);
        $id = $this->createArticle($server);
        self::assertSame(2000, $server->bodyLimit());

        $tooLong = '{"Content":"' . str_repeat('a', 1000) . '","UserId":null}';
        $response = $this->call($server, 'PUT', self::API . "/articles/{$id}/draft-content", $tooLong);
        self::assertSame(413, $response->status);
        self::assertSame('payload_too_large', self::json($response)['error']);

        $image = SeoMatchCalls::png() . str_repeat("\0", 2000);
        $response = $this->call($server, 'POST', self::API . "/articles/{$id}/images?name=" . SeoMatchCalls::IMAGE_NAME . '&type=Header', $image, self::KEY, 'application/octet-stream');
        self::assertSame(413, $response->status);

        // A declared length over the limit is refused before the body matters.
        $request = new Request('PUT', self::API . "/articles/{$id}/title", null, ['X-Api-Key' => self::KEY, 'Content-Length' => '5000'], '"x"');
        self::assertSame(413, $server->handle($request)->status);

        // A body PHP dropped (post_max_size) is reported as too large, not as an empty body.
        $request = new Request('POST', self::API . "/articles/{$id}/images?name=" . SeoMatchCalls::IMAGE_NAME . '&type=Header', null, ['X-Api-Key' => self::KEY, 'Content-Length' => '900'], '');
        $response = $server->handle($request);
        self::assertSame(413, $response->status);
        self::assertStringContainsString('post_max_size', (string) self::json($response)['detail']);

        self::assertSame(['ArticleCreated'], $this->handler->names());
    }

    public function testWrongMethodsAre405(): void
    {
        $server = $this->server();
        $id = $this->createArticle($server);

        $response = $this->call($server, 'GET', self::API . "/articles/{$id}/title");
        self::assertSame(405, $response->status);
        self::assertSame('PUT', $response->header('Allow'));

        self::assertSame(405, $this->call($server, 'POST', self::API)->status);
        self::assertSame(405, $this->call($server, 'GET', self::API . '/articles')->status);
        self::assertSame(405, $this->call($server, 'PUT', self::API . "/articles/{$id}/publish", '""')->status);
        self::assertSame(405, $this->call($server, 'PUT', self::API . "/articles/{$id}/images", 'x')->status);
    }

    public function testRoutesAreFoundUnderAnyPrefix(): void
    {
        $server = $this->server();

        foreach (['/api', '/api/', '/seomatch/api', '/a/b/c/api', '/seomatch-api.php/api', '/index.php/seomatch/API'] as $path) {
            self::assertSame(200, $this->call($server, 'GET', $path, '', null)->status, $path);
        }
        self::assertSame(200, $this->call($server, 'HEAD', '/api', '', null)->status);
        foreach (['/apis', '/api/x', '/api/articles/1/2/3'] as $path) {
            self::assertSame(404, $this->call($server, 'GET', $path, '', null)->status, $path);
        }

        $response = $this->call($server, 'POST', '/a/b/api/articles/', SeoMatchCalls::CREATE);
        self::assertSame(200, $response->status);
        self::assertSame(200, $this->call($server, 'PUT', '/a/b/API/Articles/1/TITLE', SeoMatchCalls::TITLE)->status);
    }

    /**
     * The calls of SeoMatch's "Własna strona (PHP / API)" integration with its headers: the key exactly as the
     * customer typed it (upper case here), Accept and User-Agent; text in System.Text.Json's \uXXXX escapes.
     * When an article is sent again the order is create, title, description, publish with content, the Header
     * image and the status last.
     */
    public function testTheApiIntegrationCalls(): void
    {
        $handler = new RecordingHandler('https://shop.example.com/blog/');
        $server = $this->server([], $handler);
        $send = static function (string $method, string $path, string $body = '', string $key = self::KEY, string $type = 'application/json; charset=utf-8') use ($server): Response {
            $headers = ['X-Api-Key' => strtoupper($key), 'Accept' => 'application/json', 'User-Agent' => 'SeoMatch/1.0'];
            if ($body !== '') {
                $headers['Content-Type'] = $type;
                $headers['Content-Length'] = (string) strlen($body);
            }

            return $server->handle(new Request($method, $path, null, $headers, $body, 'https://shop.example.com', '203.0.113.7'));
        };

        $ping = $send('GET', '/seomatch/api');
        self::assertSame(200, $ping->status);
        self::assertSame('ok', self::json($ping)['status']);

        // 401 and 403 on the ping read as "wrong API key" in the panel; the library answers 401.
        self::assertSame(401, $send('GET', '/seomatch/api', '', self::WRONG_KEY)->status);

        $created = self::json($send('POST', '/seomatch/api/articles', '{"organizationId":null,"userId":null,"projectId":null}'));
        self::assertSame(['id' => '1', 'url' => 'https://shop.example.com/blog/1'], $created);

        // "\x5C" is a backslash: System.Text.Json's \uXXXX escapes, as SeoMatch writes them.
        $calls = [
            ['PUT', 'title', "\"Jak wybra\x5Cu0107 rower\""],
            ['PUT', 'description', "\"Kr\x5Cu00F3tki opis\""],
            ['PUT', 'culture', '"pl-PL"'],
            ['PUT', 'permission', '"Public"'],
            ['PUT', 'flags', '["Featured","Pinned"]'],
            ['PUT', 'published-date', '"2026-12-07T10:30:00Z"'],
            ['PUT', 'expires-date', '"2027-01-31T23:59:59Z"'],
            ['PUT', 'draft-content', '{"Content":"","UserId":null}'],
            ['POST', 'publish', "{\"content\":\"\x5Cu003Ch2\x5Cu003ETytu\x5Cu0142\x5Cu003C/h2\x5Cu003E\x5Cu003Cp\x5Cu003ETre\x5Cu015B\x5Cu0107 \x5Cu0026 \x5Cu0022cytat\x5Cu0022\x5Cu003C/p\x5Cu003E\"}"],
        ];
        foreach ($calls as [$method, $action, $body]) {
            $response = $send($method, "/seomatch/api/articles/1/{$action}", $body);
            self::assertSame(200, $response->status, "{$action}: {$response->body}");
            self::assertSame(['ok' => true], $response->data());
        }
        $image = $send('POST', '/seomatch/api/articles/1/images?name=' . SeoMatchCalls::IMAGE_NAME . '&type=Header', SeoMatchCalls::png(), self::KEY, 'application/octet-stream');
        self::assertSame(200, $image->status, $image->body);
        self::assertSame(200, $send('PUT', '/seomatch/api/articles/1/status', '"Show"')->status);

        self::assertSame('Jak wybrać rower', $handler->eventsOf(TitleChanged::class)[0]->title);
        self::assertSame('Krótki opis', $handler->eventsOf(DescriptionChanged::class)[0]->description);
        self::assertSame('pl-PL', $handler->eventsOf(CultureChanged::class)[0]->culture);
        self::assertSame('Public', $handler->eventsOf(PermissionChanged::class)[0]->permission);
        self::assertSame(['Featured', 'Pinned'], $handler->eventsOf(FlagsChanged::class)[0]->flags);
        self::assertSame('2026-12-07T10:30:00+00:00', $handler->eventsOf(PublishedDateChanged::class)[0]->date?->format('c'));
        self::assertSame('2027-01-31T23:59:59+00:00', $handler->eventsOf(ExpiresDateChanged::class)[0]->date?->format('c'));
        self::assertSame('', $handler->eventsOf(DraftContentChanged::class)[0]->html);
        self::assertSame('<h2>Tytuł</h2><p>Treść & "cytat"</p>', $handler->eventsOf(ArticlePublished::class)[0]->html);
        self::assertSame(ImageType::Header, $handler->eventsOf(ImageAdded::class)[0]->type);
        self::assertSame(ArticleStatus::Show, $handler->eventsOf(StatusChanged::class)[0]->status);

        // A base URL typed with "/api" at the end ("https://shop.example.com/seomatch/api") still routes.
        self::assertSame(200, $send('GET', '/seomatch/api/api')->status);
        self::assertSame(200, $send('PUT', '/seomatch/api/api/articles/1/status', '"Show"')->status);
    }

    public function testAConfiguredBasePathIsRequired(): void
    {
        $server = $this->server(['base_path' => '/seomatch/']);

        self::assertSame(200, $this->call($server, 'GET', '/seomatch/api', '', null)->status);
        self::assertSame(404, $this->call($server, 'GET', '/other/api', '', null)->status);
        self::assertSame(404, $this->call($server, 'GET', '/seomatch/x/api', '', null)->status);

        $root = $this->server(['base_path' => '/']);
        self::assertSame(200, $this->call($root, 'GET', '/api', '', null)->status);
        self::assertSame(404, $this->call($root, 'GET', '/seomatch/api', '', null)->status);
    }

    public function testTheBaseHandlerAcceptsEveryEventItDoesNotOverride(): void
    {
        $handler = new class () extends ArticleEventHandler {
            public function onArticleCreated(ArticleCreated $event): ArticleReference
            {
                return new ArticleReference('a_1', 'https://example.com/a_1');
            }
        };
        $server = new Server(['api_key' => self::KEY], $handler);

        self::assertSame(['id' => 'a_1', 'url' => 'https://example.com/a_1'], $this->call($server, 'POST', self::API . '/articles', SeoMatchCalls::CREATE)->data());
        $this->replay($server, 'a_1', [
            ['PUT', 'culture', SeoMatchCalls::CULTURE],
            ['PUT', 'title', SeoMatchCalls::TITLE],
            ['PUT', 'description', SeoMatchCalls::DESCRIPTION],
            ['PUT', 'permission', '"Public"'],
            ['PUT', 'draft-content', SeoMatchCalls::DRAFT],
            ['PUT', 'flags', SeoMatchCalls::FLAGS],
            ['IMAGE', 'Header', ''],
            ['POST', 'publish', ''],
            ['PUT', 'status', SeoMatchCalls::STATUS_SHOW],
            ['PUT', 'published-date', SeoMatchCalls::PUBLISHED_DATE],
            ['PUT', 'expires-date', SeoMatchCalls::PUBLISHED_DATE],
        ]);
    }

    public function testHandlerErrorsAre500AndDoNotLeakDetailsOrTheKey(): void
    {
        $server = $this->server();
        $this->handler->failure = new \RuntimeException('SQLSTATE[HY000] database is locked');

        $response = $this->call($server, 'POST', self::API . '/articles', SeoMatchCalls::CREATE);
        self::assertSame(500, $response->status);
        self::assertSame(['error' => 'internal_error'], $response->data());

        $logged = implode("\n", array_column($this->logs, 1));
        self::assertStringContainsString('database is locked', $logged);
        self::assertStringNotContainsString(self::KEY, $logged);
        self::assertContains('error', array_column($this->logs, 0));

        // A handler that returns an invalid reference fails the same way.
        $this->handler->failure = null;
        $invalid = $this->server([], new RecordingHandler('/relative/'));
        self::assertSame(500, $this->call($invalid, 'POST', self::API . '/articles', SeoMatchCalls::CREATE)->status);

        // In debug mode the message is included, for development.
        $handler = new RecordingHandler();
        $handler->failure = new \RuntimeException('database is locked');
        $debug = $this->server(['debug' => true], $handler);
        self::assertSame(['error' => 'internal_error', 'detail' => 'database is locked'], $this->call($debug, 'POST', self::API . '/articles')->data());
    }

    public function testABrokenLoggerDoesNotBreakTheCall(): void
    {
        $server = new Server(new ServerOptions(self::KEY, logger: static function (): void {
            throw new \RuntimeException('log disk full');
        }), $this->handler);

        self::assertSame(200, $this->call($server, 'POST', self::API . '/articles')->status);
    }

    public function testKeyRotation(): void
    {
        $old = self::WRONG_KEY;
        $server = $this->server(['api_key' => [self::KEY, $old]]);

        self::assertSame(200, $this->call($server, 'POST', self::API . '/articles', '', $old)->status);
        self::assertSame(200, $this->call($server, 'POST', self::API . '/articles', '', self::KEY)->status);
    }

    /**
     * @param array<string, mixed> $settings
     */
    private function server(array $settings = [], ?RecordingHandler $handler = null): Server
    {
        $options = ServerOptions::fromArray($settings + [
            'api_key' => self::KEY,
            'logger' => function (string $level, string $message): void {
                $this->logs[] = [$level, $message];
            },
        ]);

        return new Server($options, $handler ?? $this->handler);
    }

    private function call(Server $server, string $method, string $target, string $body = '', ?string $key = self::KEY, ?string $contentType = 'application/json; charset=utf-8'): Response
    {
        $headers = ['Host' => 'example.com', 'Content-Length' => (string) strlen($body)];
        if ($key !== null) {
            $headers['X-Api-Key'] = $key;
        }
        if ($body !== '' && $contentType !== null) {
            $headers['Content-Type'] = $contentType;
        }

        return $server->handle(new Request($method, $target, null, $headers, $body, 'https://example.com', '203.0.113.7'));
    }

    private function createArticle(Server $server): string
    {
        self::assertSame(200, $this->call($server, 'GET', self::API)->status);
        $response = $this->call($server, 'POST', self::API . '/articles', SeoMatchCalls::CREATE);
        self::assertSame(200, $response->status, $response->body);

        $id = self::json($response)['id'];
        self::assertIsString($id);

        return $id;
    }

    /**
     * @param list<array{string, string, string}> $calls [method, action, body]; method IMAGE sends the PNG fixture with action as its type
     */
    private function replay(Server $server, string $id, array $calls): void
    {
        foreach ($calls as [$method, $action, $body]) {
            // SeoMatch runs the connection test before every call.
            self::assertSame(200, $this->call($server, 'GET', self::API)->status);

            if ($method === 'IMAGE') {
                $target = self::API . "/articles/{$id}/images?name=" . SeoMatchCalls::IMAGE_NAME . '&type=' . $action;
                $response = $this->call($server, 'POST', $target, SeoMatchCalls::png(), self::KEY, 'application/octet-stream');
            } else {
                // An empty publish has no body and no Content-Type.
                $response = $this->call($server, $method, self::API . "/articles/{$id}/{$action}", $body, self::KEY, $body === '' ? null : 'application/json; charset=utf-8');
            }

            self::assertSame(200, $response->status, "{$method} {$action}: {$response->body}");
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function json(Response $response): array
    {
        $data = $response->data();
        self::assertIsArray($data);

        return $data;
    }
}
