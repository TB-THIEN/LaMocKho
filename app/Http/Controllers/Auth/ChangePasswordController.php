<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\TokenService;
use App\Support\Lamoc;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class ChangePasswordController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        if (! $request->user()->phai_doi_mat_khau) {
            return redirect()->route('dashboard');
        }

        return view('auth.change-password');
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'mat_khau_hien_tai' => ['required', 'string'],
            'mat_khau' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'mat_khau_hien_tai.required' => 'Vui lòng nhập mật khẩu hiện tại.',
            'mat_khau.required' => 'Vui lòng nhập mật khẩu mới.',
            'mat_khau.min' => 'Mật khẩu mới phải có ít nhất 8 ký tự.',
            'mat_khau.confirmed' => 'Xác nhận mật khẩu không khớp.',
        ]);

        if (! Hash::check($data['mat_khau_hien_tai'], $user->mat_khau)) {
            return back()->withErrors(['mat_khau_hien_tai' => 'Mật khẩu hiện tại không đúng.']);
        }

        if (! preg_match('/[A-Za-z]/', $data['mat_khau']) || ! preg_match('/[0-9]/', $data['mat_khau'])) {
            return back()->withErrors(['mat_khau' => 'Mật khẩu mới phải có cả chữ và số.']);
        }

        if (Hash::check($data['mat_khau'], $user->mat_khau)) {
            return back()->withErrors(['mat_khau' => 'Mật khẩu mới phải khác mật khẩu hiện tại.']);
        }

        DB::transaction(function () use ($request, $user, $data) {
            DB::table('tai_khoan')->where('id', $user->id)->update([
                'mat_khau' => Hash::make($data['mat_khau']),
                'phai_doi_mat_khau' => false,
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);

            // Token cũ không còn hiệu lực; phiên web sẽ được cấp token mới ở trang kế tiếp.
            app(TokenService::class)->revokeAllForUser($user->id);
            $request->session()->forget(['api_token_plain', 'api_token_id']);
        });

        Lamoc::log($user, 'DOI_MAT_KHAU', 'tai_khoan', $user->id);

        $request->session()->regenerate();

        return redirect()->route('dashboard')->with('status', 'Đã đổi mật khẩu. Bạn có thể tiếp tục làm việc.');
    }
}
