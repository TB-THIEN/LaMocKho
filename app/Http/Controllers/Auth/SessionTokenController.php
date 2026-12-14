<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\TokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Cấp lại API token cho phiên web khi token cũ hết hạn.
 * JavaScript gọi endpoint này một lần rồi thử lại request thay vì tải lại trang.
 */
class SessionTokenController extends Controller
{
    public function __invoke(Request $request, TokenService $tokens): JsonResponse
    {
        $request->session()->forget(['api_token_plain', 'api_token_id']);

        $issued = $tokens->issue($request->user(), 'Web session', 24 * 30);

        $request->session()->put('api_token_plain', $issued['token']);
        $request->session()->put('api_token_id', $issued['id']);

        return response()->json([
            'token' => $issued['token'],
            'expires_at' => $issued['expires_at'],
        ]);
    }
}
