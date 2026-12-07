<?php

declare(strict_types=1);

namespace Kemavo\SeoMatch\Tests\Support;

use Kemavo\SeoMatch\Support\Json;
use PHPUnit\Framework\TestCase;

final class JsonTest extends TestCase
{
    public function testReadsWhatSystemTextJsonWrites(): void
    {
        // System.Text.Json escapes HTML-sensitive and non-ASCII characters by default ("\x5C" is a backslash).
        $decoded = Json::decode("\"\x5Cu003Ch2\x5Cu003EWst\x5Cu0119p\x5Cu003C/h2\x5Cu003E \x5Cu0026 \x5Cu0022cytat\x5Cu0022\"");

        self::assertSame('<h2>Wstęp</h2> & "cytat"', $decoded);
        self::assertSame('{"a":"ł/ó"}', Json::encode(['a' => 'ł/ó']));
    }

    public function testIgnoresAByteOrderMark(): void
    {
        self::assertSame(['a' => 1], Json::decode("\xEF\xBB\xBF{\"a\":1}"));
    }
}
