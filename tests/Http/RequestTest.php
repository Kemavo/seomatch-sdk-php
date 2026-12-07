<?php

declare(strict_types=1);

namespace Kemavo\SeoMatch\Tests\Http;

use PHPUnit\Framework\TestCase;
use Kemavo\SeoMatch\Http\Request;

final class RequestTest extends TestCase
{
    public function testSplitsThePathFromTheQuery(): void
    {
        $request = new Request('post', '/seomatch/api/articles/1/images?name=abc&type=Header');

        self::assertSame('POST', $request->method);
        self::assertSame('/seomatch/api/articles/1/images', $request->path);
        self::assertSame('abc', $request->queryValue('name'));
        self::assertSame('Header', $request->queryValue('type'));
        self::assertNull($request->queryValue('missing'));
    }

    public function testExplicitQueryWins(): void
    {
        $request = new Request('GET', '/x?name=a', ['name' => 'b', 'list' => ['1', '2']]);

        self::assertSame('b', $request->queryValue('name'));
        self::assertNull($request->queryValue('list'), 'Arrays are not single values.');
    }

    public function testReadsHeadersInAnyStyle(): void
    {
        $request = new Request('PUT', '/', null, [
            'X_API_KEY' => 'from-$_SERVER',
            'content-type' => ['application/json', 'charset=utf-8'],
            'Content-Length' => 42,
            'X-Null' => [null],
        ]);

        self::assertSame('from-$_SERVER', $request->header('X-Api-Key'));
        self::assertSame('application/json, charset=utf-8', $request->header('Content-Type'));
        self::assertSame(42, $request->contentLength());
        self::assertSame('', $request->header('x-null'));
    }

    public function testIgnoresAMalformedContentLength(): void
    {
        self::assertNull((new Request('PUT', '/', null, ['Content-Length' => '12abc']))->contentLength());
        self::assertNull((new Request('PUT', '/'))->contentLength());
    }
}
