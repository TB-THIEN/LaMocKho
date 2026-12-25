<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Chặn mọi trang nghiệp vụ khi tài khoản còn cờ phai_doi_mat_khau.
 * Người dùng chỉ được vào trang đổi mật khẩu hoặc đăng xuất.
 */
class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && (bool) $user->phai_doi_mat_khau) {
            if ($request->routeIs('password.change') || $request->routeIs('password.change.update') || $request->routeIs('logout')) {
                return $next($request);
            }

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Tài khoản cần đổi mật khẩu trước khi tiếp tục sử dụng hệ thống.',
                ], 403);
            }

            return redirect()->route('password.change');
        }

        if ($user?->vai_tro_chinh === 'XUONG') {
            abort_unless($request->routeIs('dashboard', 'session.token') || $request->is('xuong/*'), 403);
        }

        return $next($request);
    }
}
