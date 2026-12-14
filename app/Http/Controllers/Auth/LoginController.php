<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\TokenService;
use App\Support\Lamoc;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function show(Request $request): View
    {
        if (Auth::check()) {
            $this->forceLogout($request);
        }

        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ten_dang_nhap' => ['required', 'string', 'max:60'],
            'mat_khau' => ['required', 'string'],
        ], [
            'ten_dang_nhap.required' => 'Vui lòng nhập tên đăng nhập.',
            'mat_khau.required' => 'Vui lòng nhập mật khẩu.',
        ]);

        $throttleKey = Str::lower($data['ten_dang_nhap']).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return back()
                ->withInput($request->only('ten_dang_nhap'))
                ->withErrors(['ten_dang_nhap' => "Bạn đã thử quá nhiều lần. Vui lòng thử lại sau {$seconds} giây."]);
        }

        $user = User::query()
            ->where('ten_dang_nhap', $data['ten_dang_nhap'])
            ->where('deleted', 0)
            ->where('trang_thai', 'HOAT_DONG')
            ->first();

        if (! $user || ! Hash::check($data['mat_khau'], $user->mat_khau)) {
            RateLimiter::hit($throttleKey, 60);

            return back()
                ->withInput($request->only('ten_dang_nhap'))
                ->withErrors(['ten_dang_nhap' => 'Tên đăng nhập hoặc mật khẩu không đúng, hoặc tài khoản đang bị khóa.']);
        }

        RateLimiter::clear($throttleKey);
        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        DB::table('tai_khoan')->where('id', $user->id)->update([
            'lan_dang_nhap_cuoi' => now(),
            'updated_date' => now(),
            'updated_user' => $user->id,
        ]);

        Lamoc::log($user, 'DANG_NHAP', 'tai_khoan', $user->id);

        if ($user->phai_doi_mat_khau) {
            return redirect()->route('password.change');
        }

        return redirect()->intended(route('dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        $this->forceLogout($request);

        return redirect()->route('login')->with('status', 'Bạn đã đăng xuất khỏi hệ thống.');
    }

    /**
     * Hủy phiên đăng nhập hiện tại (kèm token API của phiên) để buộc đăng nhập lại.
     */
    public function forceLogout(Request $request): void
    {
        $user = Auth::user();
        $tokenId = $request->session()->get('api_token_id');

        if ($user) {
            if ($tokenId) {
                app(TokenService::class)->revoke((int) $tokenId);
            }
            Lamoc::log($user, 'DANG_XUAT', 'tai_khoan', $user->id);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }
}
