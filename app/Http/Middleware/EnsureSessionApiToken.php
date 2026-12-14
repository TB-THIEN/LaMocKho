<?php

namespace App\Http\Middleware;

use App\Services\TokenService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bảo đảm phiên web luôn có một API token hợp lệ để JavaScript gọi API.
 * Token được phát hành phía server, không nhận userId từ client.
 */
class EnsureSessionApiToken
{
    public function __construct(protected TokenService $tokens) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::check()) {
            $plain = Session::get('api_token_plain');
            $valid = $plain ? $this->tokens->resolve($plain) : null;

            if (! $valid) {
                $issued = $this->tokens->issue(Auth::user(), 'Web session', 24 * 30);
                Session::put('api_token_plain', $issued['token']);
                Session::put('api_token_id', $issued['id']);
            }
        }

        return $next($request);
    }
}
