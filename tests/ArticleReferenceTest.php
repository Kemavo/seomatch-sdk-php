<?php

declare(strict_types=1);

namespace Kemavo\SeoMatch\Tests;

use Kemavo\SeoMatch\ArticleReference;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ArticleReferenceTest extends TestCase
{
    public function testAcceptsUrlSafeIdsAndAbsoluteUrls(): void
    {
        $reference = new ArticleReference(42, 'https://example.com/blog/42');
        self::assertSame('42', $reference->id);
        self::assertSame('https://example.com/blog/42', $reference->url);

        $reference = new ArticleReference(' 00000000-0000-4000-8000-000000000001 ', ' http://localhost:8080/?p=1 ');
        self::assertSame('00000000-0000-4000-8000-000000000001', $reference->id);
        self::assertSame('http://localhost:8080/?p=1', $reference->url);

        self::assertSame(str_repeat('a', 64), (new ArticleReference(str_repeat('a', 64), 'https://example.com'))->id);
    }

    #[DataProvider('invalid')]
    public function testRejects(string|int $id, string $url): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new ArticleReference($id, $url);
    }

    /**
     * @return iterable<string, array{string|int, string}>
     */
    public static function invalid(): iterable
    {
        yield 'empty id' => ['', 'https://example.com/a'];
        yield 'id with a slash' => ['a/b', 'https://example.com/a'];
        yield 'id with a dot' => ['a.b', 'https://example.com/a'];
        yield 'long id' => [str_repeat('a', 65), 'https://example.com/a'];
        yield 'relative url' => ['1', '/blog/1'];
        yield 'empty url' => ['1', ''];
        yield 'other scheme' => ['1', 'ftp://example.com/1'];
        yield 'javascript url' => ['1', 'javascript:alert(1)'];
        yield 'url with a space' => ['1', 'https://example.com/a b'];
        yield 'url with credentials' => ['1', 'https://user:pass@example.com/1'];
    }
}
