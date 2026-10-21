<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyInternalSecret
{
    public function handle(Request $request, Closure $next): Response
    {
        $providedSecret = $request->header('X-Internal-Secret');
        $configuredSecret = config('services.internal_secret');

        if (! $providedSecret || ! $configuredSecret || ! hash_equals((string) $configuredSecret, $providedSecret)) {
            return response()->json([
                'success' => false,
                'message' => 'Forbidden',
            ], 403);
        }

        return $next($request);
    }
}