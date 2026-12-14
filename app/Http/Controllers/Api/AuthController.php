<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\TokenService;
use App\Support\Lamoc;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function login(Request $request, TokenService $tokens): JsonResponse
    {
        $data = $request->validate([
            'ten_dang_nhap' => ['required', 'string', 'max:60'],
            'mat_khau' => ['required', 'string'],
            'ten_thiet_bi' => ['nullable', 'string', 'max:120'],
        ]);

        $key = 'api-login|'.Str::lower($data['ten_dang_nhap']).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 8)) {
            return response()->json([
                'message' => 'Quá nhiều lần đăng nhập. Vui lòng thử lại sau '.RateLimiter::availableIn($key).' giây.',
            ], 429);
        }

        $user = User::query()
            ->where('ten_dang_nhap', $data['ten_dang_nhap'])
            ->where('deleted', 0)
            ->where('trang_thai', 'HOAT_DONG')
            ->first();

        if (! $user || ! Hash::check($data['mat_khau'], $user->mat_khau)) {
            RateLimiter::hit($key, 60);

            return response()->json(['message' => 'Tên đăng nhập hoặc mật khẩu không đúng.'], 401);
        }

        RateLimiter::clear($key);

        if ($user->phai_doi_mat_khau) {
            return response()->json([
                'message' => 'Tài khoản cần đổi mật khẩu trên giao diện web trước khi sử dụng API.',
            ], 403);
        }

        $issued = $tokens->issue($user, $data['ten_thiet_bi'] ?? 'API client', 24 * 30);

        DB::table('tai_khoan')->where('id', $user->id)->update([
            'lan_dang_nhap_cuoi' => now(),
            'updated_date' => now(),
            'updated_user' => $user->id,
        ]);
        Lamoc::log($user, 'DANG_NHAP_API', 'tai_khoan', $user->id, ['device' => $data['ten_thiet_bi'] ?? null]);

        return response()->json([
            'message' => 'Đăng nhập thành công.',
            'token' => $issued['token'],
            'token_type' => 'Bearer',
            'expires_at' => $issued['expires_at'],
            'user' => $this->userPayload($user),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['user' => $this->userPayload($request->attributes->get('api_user'))]);
    }

    public function logout(Request $request, TokenService $tokens): JsonResponse
    {
        $tokenId = (int) $request->attributes->get('api_token_id');
        if ($tokenId) {
            $tokens->revoke($tokenId);
        }

        return response()->json(['message' => 'Đã thu hồi token hiện tại.']);
    }

    protected function userPayload(?User $user): array
    {
        if (! $user) {
            return [];
        }

        return [
            'id' => $user->id,
            'ten_dang_nhap' => $user->ten_dang_nhap,
            'ho_ten' => $user->ho_ten,
            'email' => $user->email,
            'vai_tro_chinh' => $user->vai_tro_chinh,
            'vai_tro_ten' => Lamoc::config('roles.'.$user->vai_tro_chinh, $user->vai_tro_chinh),
            'trang_thai' => $user->trang_thai,
            'phai_doi_mat_khau' => (bool) $user->phai_doi_mat_khau,
        ];
    }
}
