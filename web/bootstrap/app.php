<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prependToGroup('web', \App\Http\Middleware\ResolveTenantMiddleware::class);
        $middleware->prependToGroup('api', \App\Http\Middleware\ResolveTenantMiddleware::class);

        $middleware->alias([
            'auth.session' => \App\Http\Middleware\AuthSessionMiddleware::class,
            'auth.mobile'  => \App\Http\Middleware\MobileTokenAuth::class,
            'admin'        => \App\Http\Middleware\EnsureAdmin::class,
            'developer'    => \App\Http\Middleware\EnsureDeveloper::class,
            'business'     => \App\Http\Middleware\EnsureNotDeveloper::class,
            'mobile.business' => \App\Http\Middleware\MobileBusinessAccess::class,
            'readonly'     => \App\Http\Middleware\EnsureReadOnlyAllowed::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();

$app->usePublicPath($app->basePath('public_html'));

return $app;
