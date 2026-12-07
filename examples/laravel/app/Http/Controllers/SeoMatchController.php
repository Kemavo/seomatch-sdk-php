<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Kemavo\SeoMatch\Http\Request as SeoMatchRequest;
use Kemavo\SeoMatch\Server;

/**
 * The endpoint SeoMatch calls. Route: see routes/web.php in this folder.
 */
class SeoMatchController extends Controller
{
    public function __invoke(Request $request, Server $server): Response
    {
        $response = $server->handle(new SeoMatchRequest(
            $request->getMethod(),
            $request->getRequestUri(),
            $request->query->all(),
            $request->headers->all(),
            $request->getContent(),
            $request->getSchemeAndHttpHost(),
            $request->ip(),
        ));

        return new Response($response->body, $response->status, $response->headers);
    }
}
