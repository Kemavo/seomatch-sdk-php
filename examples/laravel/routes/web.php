<?php

use App\Http\Controllers\SeoMatchController;
use Illuminate\Support\Facades\Route;

// The endpoint: enter https://your-site/seomatch in the SeoMatch panel. SeoMatch authenticates with its API
// key, not with a session, so the CSRF check is switched off for these routes.
// Laravel 10: use \App\Http\Middleware\VerifyCsrfToken::class instead.
Route::any('/seomatch/{path?}', SeoMatchController::class)
    ->where('path', '.*')
    ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class]);

// Your own pages read your own "articles" table; show "content" as HTML ({!! $article->content !!}) and only
// articles whose status is Show (lists) or Show/Unpublish (the article page).
