<?php

declare(strict_types=1);

namespace Kemavo\SeoMatch\Tests\Support;

use Kemavo\SeoMatch\Support\Text;
use PHPUnit\Framework\TestCase;

final class TextTest extends TestCase
{
    public function testCountsCharactersNotBytes(): void
    {
        self::assertSame(17, Text::length('Zażółć gęślą jaźń'));
        self::assertSame(0, Text::length(''));
    }
}
