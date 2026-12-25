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

        if ((bool) $resolved['user']->phai_doi_mat_khau) {
            return response()->json([
                'message' => 'Tài khoản cần đổi mật khẩu trước khi sử dụng API. Vui lòng đăng nhập giao diện web.',
            ], 403);
        }

        if ($resolved['user']->vai_tro_chinh === 'XUONG') {
            abort_unless($request->is('api/auth/me', 'api/auth/logout'), 403);
        }

        $request->attributes->set('api_user', $resolved['user']);
        $request->attributes->set('api_token_id', $resolved['token_id']);
        auth()->setUser($resolved['user']);

        return $next($request);
    }
}
