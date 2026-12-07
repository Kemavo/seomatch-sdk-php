<?php

declare(strict_types=1);

namespace Kemavo\SeoMatch\Http;

/**
 * A request to the endpoint, independent of any framework.
 */
final class Request
{
    public readonly string $method;

    /** The URL path, without the query string. */
    public readonly string $path;

    /** @var array<string, mixed> */
    public readonly array $query;

    /** @var array<string, string> Lower-case header name => value */
    private array $headers = [];

    /**
     * @param string                       $target  The path, optionally with its query string ("/seomatch/api/articles/1/images?name=...&type=Header")
     * @param array<array-key, mixed>|null $query   Query parameters; read from $target when null
     * @param array<array-key, mixed>      $headers Header name (any case, "_" or "-") => value or list of values
     * @param string|null                  $origin  "scheme://host" of the request, used for absolute URLs when no site URL is configured
     */
    public function __construct(
        string $method,
        string $target,
        ?array $query = null,
        array $headers = [],
        public readonly string $body = '',
        public readonly ?string $origin = null,
        public readonly ?string $clientIp = null,
    ) {
        $this->method = strtoupper(trim($method));

        $queryStart = strpos($target, '?');
        $this->path = $queryStart === false ? $target : substr($target, 0, $queryStart);

        if ($query === null) {
            $query = [];
            if ($queryStart !== false) {
                parse_str(substr($target, $queryStart + 1), $query);
            }
        }
        $normalized = [];
        foreach ($query as $name => $value) {
            $normalized[(string) $name] = $value;
        }
        $this->query = $normalized;

        foreach ($headers as $name => $value) {
            if (is_array($value)) {
                $value = implode(', ', array_filter($value, 'is_string'));
            }
            if (is_int($value)) {
                $value = (string) $value;
            }
            if (is_string($value)) {
                $this->headers[strtolower(str_replace('_', '-', (string) $name))] = $value;
            }
        }
    }

    /**
     * The request PHP is serving now ($_SERVER and php://input). Reads at most $maxBodyBytes + 1 bytes of the
     * body, so a larger body is detected without reading it all.
     */
    public static function fromGlobals(int $maxBodyBytes = 33554432): self
    {
        /** @var array<array-key, mixed> $server */
        $server = $_SERVER;

        $headers = [];
        foreach ($server as $key => $value) {
            $key = (string) $key;
            if (!is_string($value)) {
                continue;
            }
            if (str_starts_with($key, 'HTTP_')) {
                $headers[substr($key, 5)] = $value;
            } elseif ($key === 'CONTENT_TYPE' || $key === 'CONTENT_LENGTH') {
                $headers[$key] = $value;
            }
        }

        $body = '';
        if ($maxBodyBytes > 0) {
            $read = @file_get_contents('php://input', false, null, 0, $maxBodyBytes + 1);
            $body = is_string($read) ? $read : '';
        }

        $https = strtolower(self::serverValue($server, 'HTTPS') ?? '');
        $forwardedProto = strtolower(trim(explode(',', $headers['X_FORWARDED_PROTO'] ?? '')[0]));
        $secure = ($https !== '' && $https !== 'off')
            || self::serverValue($server, 'SERVER_PORT') === '443'
            || $forwardedProto === 'https';

        $host = self::serverValue($server, 'HTTP_HOST') ?? self::serverValue($server, 'SERVER_NAME');
        $origin = null;
        if ($host !== null && preg_match('/^(?:[A-Za-z0-9.\-]+|\[[0-9A-Fa-f:.]+\])(?::\d{1,5})?$/', $host) === 1) {
            $origin = ($secure ? 'https' : 'http') . '://' . $host;
        }

        return new self(
            self::serverValue($server, 'REQUEST_METHOD') ?? 'GET',
            self::serverValue($server, 'REQUEST_URI') ?? '/',
            null,
            $headers,
            $body,
            $origin,
            self::serverValue($server, 'REMOTE_ADDR'),
        );
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    /**
     * @return array<string, string> Lower-case header name => value
     */
    public function headers(): array
    {
        return $this->headers;
    }

    /**
     * A query parameter, when it is a single string.
     */
    public function queryValue(string $name): ?string
    {
        $value = $this->query[$name] ?? null;

        return is_string($value) ? $value : null;
    }

    /**
     * The Content-Length the client declared, if any.
     */
    public function contentLength(): ?int
    {
        $value = $this->header('Content-Length');
        if ($value === null || preg_match('/^\s*\d{1,18}\s*$/', $value) !== 1) {
            return null;
        }

        return (int) trim($value);
    }

    /**
     * @param array<array-key, mixed> $server
     */
    private static function serverValue(array $server, string $key): ?string
    {
        $value = $server[$key] ?? null;
        if (is_int($value)) {
            return (string) $value;
        }

        return is_string($value) && $value !== '' ? $value : null;
    }
}
