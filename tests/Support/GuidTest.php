<?php

declare(strict_types=1);

namespace Kemavo\SeoMatch\Tests\Support;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Kemavo\SeoMatch\Support\Guid;

final class GuidTest extends TestCase
{
    #[DataProvider('dotNetFormats')]
    public function testNormalizesTheFormatsDotNetAccepts(string $input): void
    {
        self::assertSame('0000abcd-0000-4000-8000-00000000ef01', Guid::normalize($input));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function dotNetFormats(): iterable
    {
        yield 'D' => ['0000abcd-0000-4000-8000-00000000ef01'];
        yield 'D upper case' => ['0000ABCD-0000-4000-8000-00000000EF01'];
        yield 'N' => ['0000abcd00004000800000000000ef01'];
        yield 'B' => ['{0000abcd-0000-4000-8000-00000000ef01}'];
        yield 'P' => ['(0000abcd-0000-4000-8000-00000000ef01)'];
        yield 'surrounding spaces' => ["  0000abcd-0000-4000-8000-00000000ef01\n"];
    }

    #[DataProvider('notGuids')]
    public function testRejectsEverythingElse(string $input): void
    {
        self::assertNull(Guid::normalize($input));
        self::assertFalse(Guid::isValid($input));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notGuids(): iterable
    {
        yield 'empty' => [''];
        yield 'word' => ['secret'];
        yield 'too short' => ['0000abcd-0000-4000-8000-00000000ef0'];
        yield 'not hex' => ['z000abcd-0000-4000-8000-00000000ef01'];
        yield 'mixed braces' => ['{0000abcd-0000-4000-8000-00000000ef01)'];
        yield 'path' => ['../../etc/passwd'];
    }

    public function testNullIsNotAGuid(): void
    {
        self::assertNull(Guid::normalize(null));
    }

    public function testGeneratesRandomVersion4Guids(): void
    {
        $guid = Guid::v4();

        self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $guid);
        self::assertNotSame($guid, Guid::v4());
    }
}
