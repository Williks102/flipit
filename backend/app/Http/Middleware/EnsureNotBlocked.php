<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Un compte suspendu ne peut plus rien faire, même avec un jeton encore valide (après auth:sanctum). */
class EnsureNotBlocked
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->isBlocked()) {
            return response()->json(['message' => 'Votre compte est suspendu. Contactez le support.'], 403);
        }

        return $next($request);
    }
}
