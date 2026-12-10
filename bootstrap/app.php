<?php

use App\Http\Middleware\EnsureUserIsAdmin;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['admin' => EnsureUserIsAdmin::class]);
        $middleware->append(SecurityHeaders::class);

        // Remembers the password hash in each session and signs the session
        // out once it no longer matches, so changing or resetting the
        // password ends every other login (a stolen cookie, a shared PC).
        $middleware->web(append: [AuthenticateSession::class]);

        // Railway (and most PaaS hosts) terminate TLS at the edge and
        // forward to the app over plain HTTP, adding X-Forwarded-* headers.
        // Without trusting the edge as a proxy, Laravel thinks every
        // request is http://, so asset()/@vite() URLs get generated as
        // http:// and browsers block them as mixed content on the https
        // page.
        $middleware->trustProxies(at: '*');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
