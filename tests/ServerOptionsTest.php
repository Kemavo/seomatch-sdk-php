<?php

declare(strict_types=1);

namespace Kemavo\SeoMatch\Tests;

use Kemavo\SeoMatch\ServerOptions;
use Kemavo\SeoMatch\Support\Guid;
use Kemavo\SeoMatch\Tests\Fixtures\SeoMatchCalls;
use PHPUnit\Framework\TestCase;

final class ServerOptionsTest extends TestCase
{
    public function testDefaults(): void
    {
        $options = ServerOptions::fromArray(['api_key' => strtoupper('{' . SeoMatchCalls::KEY . '}')]);

        self::assertSame([SeoMatchCalls::KEY], $options->apiKeys);
        self::assertNull($options->basePath);
        self::assertSame(ServerOptions::DEFAULT_MAX_BODY_BYTES, $options->maxBodyBytes);
        self::assertSame(ServerOptions::DEFAULT_MAX_IMAGE_BYTES, $options->maxImageBytes);
        self::assertSame('UTC', $options->assumeTimezone);
        self::assertNull($options->logger);
        self::assertFalse($options->debug);
    }

    public function testReadsEverySetting(): void
    {
        $options = ServerOptions::fromArray([
            'api_keys' => [SeoMatchCalls::KEY, SeoMatchCalls::KEY, '00000000-0000-4000-8000-0000000000ff'],
            'base_path' => 'seomatch/',
            'max_body_bytes' => 1000,
            'max_image_bytes' => 2000,
            'assume_timezone' => 'Europe/Warsaw',
            'logger' => 'error_log',
            'debug' => true,
        ]);

        self::assertSame([SeoMatchCalls::KEY, '00000000-0000-4000-8000-0000000000ff'], $options->apiKeys);
        self::assertSame('/seomatch', $options->basePath);
        self::assertSame([1000, 2000], [$options->maxBodyBytes, $options->maxImageBytes]);
        self::assertSame('Europe/Warsaw', $options->assumeTimezone);
        self::assertNotNull($options->logger);
        self::assertTrue($options->debug);
    }

    public function testAcceptsAPsr3Logger(): void
    {
        $logger = new class () {
            /** @var list<array{string, string, array<string, mixed>}> */
            public array $lines = [];

            /**
             * @param array<string, mixed> $context
             */
            public function log(string $level, string $message, array $context = []): void
            {
                $this->lines[] = [$level, $message, $context];
            }
        };

        $options = ServerOptions::fromArray(['api_key' => SeoMatchCalls::KEY, 'logger' => $logger]);
        self::assertNotNull($options->logger);
        ($options->logger)('info', 'hello', ['a' => 1]);

        self::assertSame([['info', 'hello', ['a' => 1]]], $logger->lines);
    }

    public function testRejectsKeysThatAreNotGuids(): void
    {
        foreach (['', 'tajne-haslo', Guid::NIL] as $key) {
            try {
                ServerOptions::fromArray(['api_key' => $key]);
                self::fail('Accepted ' . $key);
            } catch (\InvalidArgumentException $e) {
                self::assertStringNotContainsString('tajne', $e->getMessage(), 'The message never repeats the key.');
            }
        }

        $this->expectException(\InvalidArgumentException::class);
        ServerOptions::fromArray([]);
    }

    public function testRejectsInvalidSettings(): void
    {
        $invalid = [
            ['api_key' => [SeoMatchCalls::KEY, 1]],
            ['api_key' => []],
            ['max_body_bytes' => '1000'],
            ['max_image_bytes' => 0],
            ['assume_timezone' => 'Mars/Olympus'],
            ['logger' => 42],
            ['logger' => 'no_such_function_here'],
            ['debug' => 'yes'],
            ['base_path' => 5],
        ];
        foreach ($invalid as $settings) {
            try {
                ServerOptions::fromArray($settings + ['api_key' => SeoMatchCalls::KEY]);
                self::fail('Accepted ' . json_encode($settings));
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
