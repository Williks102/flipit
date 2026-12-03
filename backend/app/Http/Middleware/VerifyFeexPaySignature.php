<?php

namespace App\Http\Middleware;

use App\Services\FeexPayService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rejette tout webhook FeexPay dont la signature (HMAC-SHA256 de « timestamp.delivery_id.corps brut »)
 * n'est pas valide, ou dont l'horodatage s'écarte de plus de 5 minutes (rejeu). Exécuté avant toute logique métier.
 */
class VerifyFeexPaySignature
{
    public function handle(Request $request, Closure $next): Response
    {
        $timestamp = $request->header('x-feexpay-timestamp');

        $valid = FeexPayService::isValidSignature(
            $request->getContent(),
            $request->header('x-feexpay-signature'),
            $timestamp,
            $request->header('x-feexpay-delivery-id'),
            [config('services.feexpay.webhook_secret'), config('services.feexpay.webhook_secret_previous')],
        );

        $fresh = is_numeric($timestamp) && abs(time() - (int) $timestamp) <= (int) config('services.feexpay.webhook_tolerance');

        if (! $valid || ! $fresh) {
            return response()->json(['message' => 'Signature invalide.'], 401);
        }

        return $next($request);
    }
}
