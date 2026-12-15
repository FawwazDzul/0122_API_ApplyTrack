<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use PHPOpenSourceSaver\JWTAuth\Exceptions\JWTException;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccessToken
{
    public function handle(Request $request, Closure $next): Response
    {
        try {
            $payload = JWTAuth::setRequest($request)->parseToken()->getPayload();

            if ($payload->get('type') !== 'access') {
                return response()->json([
                    'message' => 'Token tidak valid untuk mengakses endpoint ini.',
                ], Response::HTTP_UNAUTHORIZED);
            }
        } catch (JWTException) {
            return response()->json([
                'message' => 'Sesi tidak valid atau telah kedaluwarsa. Silakan login kembali.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        return $next($request);
    }
}
