<?php

namespace App\Http\Middleware;

use App\Services\TokenService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateApiToken
{
    public function __construct(protected TokenService $tokens) {}

    public function handle(Request $request, Closure $next): Response
    {
        $bearer = $request->bearerToken();

        if (! $bearer) {
            return response()->json([
                'message' => 'Thiếu token xác thực. Gửi header Authorization: Bearer <token>.',
            ], 401);
        }

        $resolved = $this->tokens->resolve($bearer);
        if (! $resolved) {
            return response()->json([
                'message' => 'Token không hợp lệ hoặc đã hết hạn.',
            ], 401);
        }

        $request->attributes->set('api_user', $resolved['user']);
        $request->attributes->set('api_token_id', $resolved['token_id']);
        auth()->setUser($resolved['user']);

        return $next($request);
    }
}
