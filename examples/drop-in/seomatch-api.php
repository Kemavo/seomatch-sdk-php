<?php

/*
 * SeoMatch SDK for PHP: the endpoint SeoMatch calls, as a drop-in folder for a plain PHP site.
 *
 * 1. Copy this folder into your site, for example as /seomatch. On Apache keep the .htaccess; on nginx see
 *    examples/nginx.conf. Every request under the folder must reach this file.
 * 2. Make the SDK loadable: "composer require kemavo/seomatch-sdk" in your project, or copy the SDK anywhere and
 *    set the SEOMATCH_AUTOLOAD environment variable to its autoload.php.
 * 3. Set the SEOMATCH_API_KEY environment variable to the API key you enter in the SeoMatch panel
 *    ("php vendor/bin/seomatch key" prints a new one).
 * 4. Fill in the TODOs in SeoMatchArticleHandler.php: that is where articles are saved in your own database.
 * 5. In the SeoMatch panel add a "Własna strona (PHP / API)" site with the address https://your-site/seomatch
 *    and the same API key.
 */

declare(strict_types=1);

use Kemavo\SeoMatch\Server;
use Kemavo\SeoMatch\ServerOptions;

(static function (): void {
    // Apache SetEnv and nginx fastcgi_param land in $_SERVER; a shell export in the environment.
    $setting = static function (string $name): ?string {
        $value = $_SERVER[$name] ?? getenv($name);

        return is_string($value) && $value !== '' ? $value : null;
    };

    if (!class_exists(Server::class)) {
        $autoloaders = array_filter([
            $setting('SEOMATCH_AUTOLOAD'),
            __DIR__ . '/vendor/autoload.php',
            __DIR__ . '/../vendor/autoload.php',
            __DIR__ . '/../../vendor/autoload.php',
        ]);
        foreach ($autoloaders as $autoloader) {
            if (is_file($autoloader)) {
                require_once $autoloader;
                break;
            }
        }
    }

    try {
        require_once __DIR__ . '/SeoMatchArticleHandler.php';

        $server = new Server(
            new ServerOptions(
                apiKey: $setting('SEOMATCH_API_KEY') ?? '',
                // basePath: '/seomatch',
                // logger: static function (string $level, string $message): void {
                //     error_log("SeoMatch [{$level}] {$message}");
                // },
            ),
            new SeoMatchArticleHandler(),
        );
    } catch (\Throwable $e) {
        // The reason goes to the server's error log only; the caller learns nothing about the setup.
        error_log('SeoMatch endpoint is not configured: ' . $e->getMessage());
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
        }
        echo '{"error":"server_misconfigured"}';

        return;
    }

    $server->run();
})();
