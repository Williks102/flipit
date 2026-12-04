<?php

/**
 * Suivi d'erreurs Sentry. Sans SENTRY_LARAVEL_DSN, le SDK est inactif (aucun envoi, aucun coût).
 * Aucune donnée personnelle par défaut : pas d'adresse IP, pas d'e-mail, pas de corps de requête.
 */
return [
    'dsn' => env('SENTRY_LARAVEL_DSN', env('SENTRY_DSN')),
    'release' => env('SENTRY_RELEASE'),
    'environment' => env('SENTRY_ENVIRONMENT', env('APP_ENV', 'production')),
    'send_default_pii' => false,
    'traces_sample_rate' => 0.0,
    'ignore_exceptions' => [
        \Illuminate\Validation\ValidationException::class,
        \Illuminate\Auth\AuthenticationException::class,
        \Illuminate\Auth\Access\AuthorizationException::class,
        \Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class,
    ],
];
