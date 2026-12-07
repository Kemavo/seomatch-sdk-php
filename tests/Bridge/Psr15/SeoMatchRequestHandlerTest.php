<?php

declare(strict_types=1);

namespace Kemavo\SeoMatch\Tests\Bridge\Psr15;

use Kemavo\SeoMatch\Bridge\Psr15\SeoMatchRequestHandler;
use Kemavo\SeoMatch\Events\ImageAdded;
use Kemavo\SeoMatch\ImageType;
use Kemavo\SeoMatch\Server;
use Kemavo\SeoMatch\ServerOptions;
use Kemavo\SeoMatch\Tests\Fixtures\RecordingHandler;
use Kemavo\SeoMatch\Tests\Fixtures\SeoMatchCalls;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;

final class SeoMatchRequestHandlerTest extends TestCase
{
    private Psr17Factory $factory;

    private RecordingHandler $events;

    private SeoMatchRequestHandler $handler;

    protected function setUp(): void
    {
        $this->factory = new Psr17Factory();
        $this->events = new RecordingHandler();
        $options = new ServerOptions(SeoMatchCalls::KEY, maxBodyBytes: 4096, maxImageBytes: 2048);
        $this->handler = new SeoMatchRequestHandler(new Server($options, $this->events), $this->factory, $this->factory);
    }

    public function testPing(): void
    {
        $response = $this->send('GET', '/seomatch/api', '', null);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('{"status":"ok"}', (string) $response->getBody());
        self::assertSame('application/json; charset=utf-8', $response->getHeaderLine('Content-Type'));
    }

    public function testRunsTheSeoMatchCallSequence(): void
    {
        $created = $this->send('POST', '/seomatch/api/articles', SeoMatchCalls::CREATE);
        self::assertSame(200, $created->getStatusCode(), (string) $created->getBody());
        self::assertSame('{"id":"1","url":"https://example.com/blog/1"}', (string) $created->getBody());

        self::assertSame(200, $this->send('PUT', '/seomatch/api/articles/1/title', SeoMatchCalls::TITLE)->getStatusCode());
        $image = $this->send('POST', '/seomatch/api/articles/1/images?name=' . SeoMatchCalls::IMAGE_NAME . '&type=Header', SeoMatchCalls::png());
        self::assertSame(200, $image->getStatusCode(), (string) $image->getBody());
        self::assertSame(200, $this->send('POST', '/seomatch/api/articles/1/publish', SeoMatchCalls::PUBLISH_WITH_CONTENT)->getStatusCode());
        self::assertSame(200, $this->send('PUT', '/seomatch/api/articles/1/status', SeoMatchCalls::STATUS_SHOW)->getStatusCode());

        self::assertSame(['ArticleCreated', 'TitleChanged', 'ImageAdded', 'ArticlePublished', 'StatusChanged'], $this->events->names());
    }

    public function testRejectsAWrongKey(): void
    {
        $response = $this->send('POST', '/seomatch/api/articles', SeoMatchCalls::CREATE, '00000000-0000-4000-8000-0000000000ff');

        self::assertSame(401, $response->getStatusCode());
        self::assertSame('{"error":"unauthorized"}', (string) $response->getBody());
    }

    public function testAnUnknownArticleIs404(): void
    {
        $response = $this->send('PUT', '/seomatch/api/articles/99/title', SeoMatchCalls::TITLE);

        self::assertSame(404, $response->getStatusCode());
        self::assertSame('{"error":"not_found"}', (string) $response->getBody());
    }

    public function testRejectsALargeBodyWithoutReadingItAll(): void
    {
        self::assertSame(200, $this->send('POST', '/seomatch/api/articles', SeoMatchCalls::CREATE)->getStatusCode());

        $response = $this->send('PUT', '/seomatch/api/articles/1/draft-content', '{"Content":"' . str_repeat('x', 10000) . '"}');

        self::assertSame(413, $response->getStatusCode());
    }

    public function testUsesParsedQueryParameters(): void
    {
        self::assertSame(200, $this->send('POST', '/seomatch/api/articles', SeoMatchCalls::CREATE)->getStatusCode());

        $request = $this->factory->createServerRequest('POST', 'https://example.com/seomatch/api/articles/1/images')
            ->withQueryParams(['name' => SeoMatchCalls::IMAGE_NAME, 'type' => 'Gallery'])
            ->withHeader('X-Api-Key', SeoMatchCalls::KEY)
            ->withBody($this->factory->createStream(SeoMatchCalls::png()));

        $response = $this->handler->handle($request);

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $image = $this->events->eventsOf(ImageAdded::class)[0];
        self::assertSame(SeoMatchCalls::IMAGE_NAME, $image->name);
        self::assertSame(ImageType::Gallery, $image->type);
    }

    private function send(string $method, string $target, string $body = '', ?string $key = SeoMatchCalls::KEY): ResponseInterface
    {
        $request = $this->factory->createServerRequest($method, 'https://example.com' . $target, ['REMOTE_ADDR' => '203.0.113.7'])
            ->withBody($this->factory->createStream($body));
        if ($key !== null) {
            $request = $request->withHeader('X-Api-Key', $key);
        }
        if ($body !== '') {
            $request = $request->withHeader('Content-Type', 'application/json')->withHeader('Content-Length', (string) strlen($body));
        }

        return $this->handler->handle($request);
    }
}
