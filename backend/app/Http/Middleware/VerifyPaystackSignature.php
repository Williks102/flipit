<?php

namespace App\Http\Middleware;

use App\Services\PaystackService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rejette toute requête dont l'en-tête x-paystack-signature n'est pas le HMAC-SHA512
 * du corps brut signé avec la clé secrète (CLAUDE.md §3.3). Exécuté avant toute logique métier.
 */
class VerifyPaystackSignature
{
    public function handle(Request $request, Closure $next): Response
    {
        $valid = PaystackService::isValidSignature(
            $request->getContent(),
            $request->header('x-paystack-signature'),
            config('services.paystack.secret_key'),
        );

        if (! $valid) {
            return response()->json(['message' => 'Signature invalide.'], 401);
        }

        return $next($request);
    }
}
