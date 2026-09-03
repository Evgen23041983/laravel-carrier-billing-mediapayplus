<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Trust the reverse proxy in front of the app so Laravel knows the original
        // request was HTTPS (needed for correct scheme detection / secure cookies),
        // not just for the forced URL scheme in AppServiceProvider.
        $middleware->trustProxies(at: '*');

        $middleware->alias([
            'add.number'      => \App\Http\Middleware\AddNumber::class,
            'add.pin'         => \App\Http\Middleware\AddPin::class,
            'api.key'         => \App\Http\Middleware\checkData::class,
            'notification'    => \App\Http\Middleware\Notification::class,
            'idex.callback'   => \App\Http\Middleware\IdexCallbackAuth::class,
            'mo.notification' => \App\Http\Middleware\NormalizesMoNotification::class,
            'mo.delivery'     => \App\Http\Middleware\NormalizesMoDelivery::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
