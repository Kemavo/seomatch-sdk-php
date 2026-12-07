<?php

declare(strict_types=1);

namespace Kemavo\SeoMatch\Bridge\Psr15;

use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Kemavo\SeoMatch\Http\Request;
use Kemavo\SeoMatch\Server;

/**
 * The endpoint as a PSR-15 request handler, for Slim, Mezzio and other PSR-15 stacks.
 *
 * Needs psr/http-server-handler and a PSR-17 factory (for example nyholm/psr7); the library itself does not
 * depend on them. Route every method of "/seomatch/{path:.*}" (or whichever prefix you chose) here:
 *
 *     $factory = new \Nyholm\Psr7\Factory\Psr17Factory();
 *     $handler = new SeoMatchRequestHandler($server, $factory, $factory);
 *     $app->any('/seomatch[/{path:.*}]', fn ($request) => $handler->handle($request));
 */
final class SeoMatchRequestHandler implements RequestHandlerInterface
{
    public function __construct(
        private readonly Server $server,
        private readonly ResponseFactoryInterface $responses,
        private readonly StreamFactoryInterface $streams,
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $uri = $request->getUri();
        $target = $uri->getPath();
        if ($uri->getQuery() !== '') {
            $target .= '?' . $uri->getQuery();
        }

        $headers = [];
        foreach ($request->getHeaders() as $name => $values) {
            $headers[(string) $name] = implode(', ', $values);
        }

        $origin = null;
        if ($uri->getScheme() !== '' && $uri->getAuthority() !== '') {
            $origin = $uri->getScheme() . '://' . $uri->getAuthority();
        }

        $serverParams = $request->getServerParams();
        $clientIp = $serverParams['REMOTE_ADDR'] ?? null;

        $query = $request->getQueryParams();

        $response = $this->server->handle(new Request(
            $request->getMethod(),
            $target,
            $query === [] ? null : $query,
            $headers,
            self::read($request->getBody(), $this->server->bodyLimit() + 1),
            $origin,
            is_string($clientIp) ? $clientIp : null,
        ));

        $psrResponse = $this->responses->createResponse($response->status);
        foreach ($response->headers as $name => $value) {
            $psrResponse = $psrResponse->withHeader($name, $value);
        }

        return $psrResponse->withBody($this->streams->createStream($response->body));
    }

    private static function read(StreamInterface $stream, int $limit): string
    {
        if ($stream->isSeekable()) {
            $stream->rewind();
        }

        $body = '';
        while (strlen($body) < $limit && !$stream->eof()) {
            $chunk = $stream->read(min(65536, $limit - strlen($body)));
            if ($chunk === '') {
                break;
            }
            $body .= $chunk;
        }

        return $body;
    }
}
