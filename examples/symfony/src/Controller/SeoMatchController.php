<?php

namespace App\Controller;

use Kemavo\SeoMatch\Http\Request as SeoMatchRequest;
use Kemavo\SeoMatch\Server;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class SeoMatchController
{
    public function __construct(private readonly Server $server)
    {
    }

    /**
     * The endpoint SeoMatch calls: enter https://your-site/seomatch in the SeoMatch panel.
     */
    #[Route('/seomatch/{path}', name: 'seomatch_endpoint', requirements: ['path' => '.*'], defaults: ['path' => ''])]
    public function __invoke(Request $request): Response
    {
        $response = $this->server->handle(new SeoMatchRequest(
            $request->getMethod(),
            $request->getRequestUri(),
            $request->query->all(),
            $request->headers->all(),
            $request->getContent(),
            $request->getSchemeAndHttpHost(),
            $request->getClientIp(),
        ));

        return new Response($response->body, $response->status, $response->headers);
    }
}
