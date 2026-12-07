<?php

declare(strict_types=1);

namespace Kemavo\SeoMatch\Tests\Image;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Kemavo\SeoMatch\Image\ImageInspector;
use Kemavo\SeoMatch\Tests\Fixtures\SeoMatchCalls;

final class ImageInspectorTest extends TestCase
{
    public function testReadsPngDimensions(): void
    {
        self::assertSame(['mime' => 'image/png', 'extension' => 'png', 'width' => 1, 'height' => 1], ImageInspector::inspect(SeoMatchCalls::png()));
    }

    #[DataProvider('signatures')]
    public function testRecognisesFormatsByTheirBytes(string $bytes, ?string $extension): void
    {
        $format = ImageInspector::sniff($bytes);

        self::assertSame($extension, $format === null ? null : $format[1]);
    }

    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function signatures(): iterable
    {
        yield 'jpeg' => ["\xFF\xD8\xFF\xE0\x00\x10JFIF", 'jpg'];
        yield 'gif' => ['GIF89a' . str_repeat("\0", 10), 'gif'];
        yield 'webp' => ["RIFF\x24\x00\x00\x00WEBPVP8 ", 'webp'];
        yield 'avif' => ["\x00\x00\x00\x1CftypavifXXXX", 'avif'];
        yield 'svg' => ['<svg xmlns="http://www.w3.org/2000/svg"/>', null];
        yield 'html' => ['<html><script>alert(1)</script>', null];
        yield 'php' => ['<?php phpinfo();', null];
        yield 'pdf' => ['%PDF-1.7', null];
        yield 'empty' => ['', null];
    }
}
