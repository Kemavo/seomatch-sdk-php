<?php

declare(strict_types=1);

namespace Kemavo\SeoMatch;

use Kemavo\SeoMatch\Support\Guid;

/**
 * Settings of the endpoint.
 */
final class ServerOptions
{
    public const DEFAULT_MAX_BODY_BYTES = 16_777_216;

    public const DEFAULT_MAX_IMAGE_BYTES = 10_485_760;

    /** @var list<string> Accepted API keys as lower-case GUIDs */
    public readonly array $apiKeys;

    /** Path the endpoint is mounted at, for example "/seomatch"; null to find "/api" at the end of any path. */
    public readonly ?string $basePath;

    /** @var (\Closure(string, string, array<string, mixed>): void)|null */
    public readonly ?\Closure $logger;

    /**
     * @param string|list<string> $apiKey         The API key entered in the SeoMatch panel (a GUID). A list accepts
     *                                            several keys, for rotating the key without downtime.
     * @param string|null         $basePath       Path the endpoint is mounted at, for example "/seomatch". Null: any
     *                                            path ending in "/api", "/api/articles", ... is recognised.
     * @param int                 $maxBodyBytes   Largest JSON body accepted, in bytes
     * @param int                 $maxImageBytes  Largest image accepted, in bytes
     * @param string              $assumeTimezone Time zone of dates SeoMatch sends without an offset
     * @param callable|object|null $logger        A PSR-3 logger, or a callable(string $level, string $message,
     *                                            array $context). It never receives the API key or request bodies.
     * @param bool                $debug          Include exception messages in 500 responses (never in production)
     */
    public function __construct(
        string|array $apiKey,
        ?string $basePath = null,
        public readonly int $maxBodyBytes = self::DEFAULT_MAX_BODY_BYTES,
        public readonly int $maxImageBytes = self::DEFAULT_MAX_IMAGE_BYTES,
        public readonly string $assumeTimezone = 'UTC',
        callable|object|null $logger = null,
        public readonly bool $debug = false,
    ) {
        $keys = [];
        foreach (is_array($apiKey) ? $apiKey : [$apiKey] as $key) {
            $normalized = Guid::normalize($key);
            if ($normalized === null || $normalized === Guid::NIL) {
                throw new \InvalidArgumentException(
                    'The API key must be a GUID such as 00000000-0000-4000-8000-000000000000 (not all zeros), the same value as in the SeoMatch panel.'
                );
            }
            $keys[] = $normalized;
        }
        if ($keys === []) {
            throw new \InvalidArgumentException('Set at least one API key.');
        }
        $this->apiKeys = array_values(array_unique($keys));

        if ($basePath !== null) {
            $basePath = trim(trim($basePath), '/');
            $basePath = $basePath === '' ? '' : '/' . $basePath;
        }
        $this->basePath = $basePath;

        if ($maxBodyBytes < 1 || $maxImageBytes < 1) {
            throw new \InvalidArgumentException('Body size limits must be positive.');
        }

        try {
            new \DateTimeZone($assumeTimezone);
        } catch (\Exception) {
            throw new \InvalidArgumentException(sprintf('Unknown time zone "%s".', $assumeTimezone));
        }

        $this->logger = self::logger($logger);
    }

    /**
     * Builds the options from an array with the keys api_key (or api_keys), base_path, max_body_bytes,
     * max_image_bytes, assume_timezone, logger and debug.
     *
     * @param array<array-key, mixed> $settings
     */
    public static function fromArray(array $settings): self
    {
        $apiKey = $settings['api_key'] ?? $settings['api_keys'] ?? null;
        if (is_array($apiKey)) {
            $keys = [];
            foreach ($apiKey as $key) {
                if (!is_string($key)) {
                    throw new \InvalidArgumentException('"api_key" must be a GUID string or a list of them.');
                }
                $keys[] = $key;
            }
            $apiKey = $keys;
        } elseif (!is_string($apiKey)) {
            throw new \InvalidArgumentException('Set "api_key" to the GUID you entered in the SeoMatch panel.');
        }

        $logger = $settings['logger'] ?? null;
        if (is_string($logger) || is_array($logger)) {
            if (!is_callable($logger)) {
                throw new \InvalidArgumentException('"logger" must be a callable or a PSR-3 logger.');
            }
            $logger = \Closure::fromCallable($logger);
        }
        if (!($logger === null || is_object($logger))) {
            throw new \InvalidArgumentException('"logger" must be a callable or a PSR-3 logger.');
        }

        return new self(
            apiKey: $apiKey,
            basePath: self::stringSetting($settings, 'base_path'),
            maxBodyBytes: self::intSetting($settings, 'max_body_bytes', self::DEFAULT_MAX_BODY_BYTES),
            maxImageBytes: self::intSetting($settings, 'max_image_bytes', self::DEFAULT_MAX_IMAGE_BYTES),
            assumeTimezone: self::stringSetting($settings, 'assume_timezone') ?? 'UTC',
            logger: $logger,
            debug: self::boolSetting($settings, 'debug', false),
        );
    }

    /**
     * @param array<array-key, mixed> $settings
     */
    private static function stringSetting(array $settings, string $name): ?string
    {
        $value = $settings[$name] ?? null;
        if ($value !== null && !is_string($value)) {
            throw new \InvalidArgumentException(sprintf('"%s" must be a string.', $name));
        }

        return $value;
    }

    /**
     * @param array<array-key, mixed> $settings
     */
    private static function intSetting(array $settings, string $name, int $default): int
    {
        $value = $settings[$name] ?? $default;
        if (!is_int($value)) {
            throw new \InvalidArgumentException(sprintf('"%s" must be an integer.', $name));
        }

        return $value;
    }

    /**
     * @param array<array-key, mixed> $settings
     */
    private static function boolSetting(array $settings, string $name, bool $default): bool
    {
        $value = $settings[$name] ?? $default;
        if (!is_bool($value)) {
            throw new \InvalidArgumentException(sprintf('"%s" must be true or false.', $name));
        }

        return $value;
    }

    /**
     * A callable, or a PSR-3 logger (any object with a log($level, $message, $context) method).
     *
     * @return (\Closure(string, string, array<string, mixed>): void)|null
     */
    private static function logger(callable|object|null $logger): ?\Closure
    {
        if ($logger === null) {
            return null;
        }
        if (is_object($logger) && !$logger instanceof \Closure && method_exists($logger, 'log')) {
            /** @param array<string, mixed> $context */
            return static function (string $level, string $message, array $context) use ($logger): void {
                $logger->log($level, $message, $context);
            };
        }
        if (is_callable($logger)) {
            $callable = \Closure::fromCallable($logger);

            /** @param array<string, mixed> $context */
            return static function (string $level, string $message, array $context) use ($callable): void {
                $callable($level, $message, $context);
            };
        }

        throw new \InvalidArgumentException('"logger" must be a callable or a PSR-3 logger.');
    }
}
