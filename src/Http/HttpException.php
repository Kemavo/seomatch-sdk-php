<?php

declare(strict_types=1);

namespace Kemavo\SeoMatch\Http;

/**
 * An error answered with a status code and {"error": "...", "detail": "..."}.
 */
final class HttpException extends \RuntimeException
{
    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        public readonly int $status,
        public readonly string $error,
        public readonly ?string $detail = null,
        public readonly array $headers = [],
    ) {
        parent::__construct($detail ?? $error, $status);
    }

    public static function badRequest(string $detail, string $error = 'invalid_body'): self
    {
        return new self(400, $error, $detail);
    }

    public static function unauthorized(): self
    {
        return new self(401, 'unauthorized');
    }

    public static function notFound(): self
    {
        return new self(404, 'not_found');
    }

    /**
     * @param list<string> $allowed
     */
    public static function methodNotAllowed(array $allowed): self
    {
        return new self(405, 'method_not_allowed', null, ['Allow' => implode(', ', $allowed)]);
    }

    public static function tooLarge(int $limit, ?string $detail = null): self
    {
        return new self(413, 'payload_too_large', $detail ?? sprintf('The body is larger than the limit of %d bytes.', $limit));
    }

    public static function unsupportedMediaType(string $detail): self
    {
        return new self(415, 'unsupported_media_type', $detail);
    }
}
