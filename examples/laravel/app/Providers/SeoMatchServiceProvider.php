<?php

namespace App\Providers;

use App\SeoMatch\ArticleHandler;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;
use Kemavo\SeoMatch\Server;
use Kemavo\SeoMatch\ServerOptions;

/**
 * Register in bootstrap/providers.php (Laravel 11+) or config/app.php (Laravel 10).
 *
 * Put the key in .env as SEOMATCH_API_KEY and add to config/services.php:
 *
 *     'seomatch' => ['api_key' => env('SEOMATCH_API_KEY')],
 */
class SeoMatchServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Server::class, fn ($app): Server => new Server(
            new ServerOptions(
                apiKey: (string) config('services.seomatch.api_key'),
                logger: Log::channel(),
            ),
            $app->make(ArticleHandler::class),
        ));
    }
}
