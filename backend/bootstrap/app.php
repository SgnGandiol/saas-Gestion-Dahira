<?php

use App\Auth\MemberDeviceAuthenticator;
use App\Http\Middleware\ResolveTenantMiddleware;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Derrière un reverse proxy (Nginx du VPS / Railway) : respecter X-Forwarded-Proto pour générer des URLs https
        $middleware->trustProxies(at: '*');

        // Resolve tenant on every request (graphql + api)
        $middleware->append(ResolveTenantMiddleware::class);

        // Secret d'appareil des membres : aléatoire et stocké haché côté serveur,
        // lu tel quel par MemberDeviceAuthenticator (pas de chiffrement Laravel).
        $middleware->encryptCookies(except: [MemberDeviceAuthenticator::COOKIE]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
