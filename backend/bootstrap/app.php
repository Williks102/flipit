<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // API pure : pas de redirection vers une page de login, toujours un 401.
        $middleware->redirectGuestsTo(fn () => null);

        // API pure : aucune session ni cookie. Les rares pages « web » (accueil JSON, page de retour de
        // paiement) n'en ont pas besoin ; sans cela elles plantaient (500) quand la table `sessions`
        // n'existe pas (SESSION_DRIVER=database par défaut).
        $middleware->web(remove: [
            \Illuminate\Cookie\Middleware\EncryptCookies::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class,
        ]);

        $middleware->alias([
            'paystack.signature' => \App\Http\Middleware\VerifyPaystackSignature::class,
            'feexpay.signature' => \App\Http\Middleware\VerifyFeexPaySignature::class,
            'admin' => \App\Http\Middleware\EnsureAdmin::class,
            'not.blocked' => \App\Http\Middleware\EnsureNotBlocked::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Suivi d'erreurs : sans SENTRY_LARAVEL_DSN, rien n'est envoyé
        \Sentry\Laravel\Integration::handles($exceptions);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
