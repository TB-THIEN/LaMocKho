<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\TokenService;
use App\Support\Lamoc;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PasswordResetController extends Controller
{
    public function showRequest(): View
    {
        return view('auth.forgot-password');
    }

    public function sendResetLink(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:150'],
        ], [
            'email.required' => 'Vui lòng nhập email đã đăng ký.',
            'email.email' => 'Email không đúng định dạng.',
        ]);

        $user = User::query()
            ->where('email', $data['email'])
            ->where('deleted', 0)
            ->where('trang_thai', 'HOAT_DONG')
            ->first();

        if ($user) {
            $token = Str::random(64);

            DB::table('dat_lai_mat_khau')->where('email', $user->email)->update([
                'da_dung' => 1,
                'updated_date' => now(),
            ]);

            DB::table('dat_lai_mat_khau')->insert([
                'email' => $user->email,
                'token_hash' => hash('sha256', $token),
                'het_han' => now()->addMinutes(60),
                'da_dung' => 0,
                'deleted' => 0,
                'created_date' => now(),
                'created_user' => $user->id,
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);

            $link = route('password.reset', ['token' => $token, 'email' => $user->email]);
            $body = "Xin chào {$user->ho_ten},\n\n"
                ."Bạn (hoặc ai đó) đã yêu cầu đặt lại mật khẩu cho tài khoản Là Mộc.\n"
                ."Mở liên kết sau để đặt mật khẩu mới (hết hạn sau 60 phút):\n\n"
                .$link."\n\n"
                ."Nếu bạn không yêu cầu, hãy bỏ qua email này.\n\n"
                ."Là Mộc · Xưởng gỗ";

            try {
                Mail::raw($body, function ($message) use ($user) {
                    $message->to($user->email)->subject('Đặt lại mật khẩu · Là Mộc');
                });
            } catch (\Throwable $e) {
                report($e);
            }

            Lamoc::log($user, 'YEU_CAU_DAT_LAI_MAT_KHAU', 'tai_khoan', $user->id);
        }

        return back()->with('status', 'Nếu email tồn tại trong hệ thống, liên kết đặt lại mật khẩu đã được gửi. Vui lòng kiểm tra hộp thư.');
    }

    public function showReset(Request $request, string $token): View
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    public function reset(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:150'],
            'token' => ['required', 'string'],
            'mat_khau' => ['required', 'string', 'min:6', 'confirmed'],
        ], [
            'mat_khau.required' => 'Vui lòng nhập mật khẩu mới.',
            'mat_khau.min' => 'Mật khẩu phải có ít nhất 6 ký tự.',
            'mat_khau.confirmed' => 'Xác nhận mật khẩu không khớp.',
        ]);

        $record = DB::table('dat_lai_mat_khau')
            ->where('email', $data['email'])
            ->where('da_dung', 0)
            ->where('deleted', 0)
            ->orderByDesc('id')
            ->first();

        $valid = $record
            && hash_equals($record->token_hash, hash('sha256', $data['token']))
            && $record->het_han
            && now()->lessThanOrEqualTo($record->het_han);

        if (! $valid) {
            return back()
                ->withInput($request->only('email'))
                ->withErrors(['token' => 'Liên kết đặt lại mật khẩu không hợp lệ hoặc đã hết hạn. Vui lòng yêu cầu liên kết mới.']);
        }

        $user = User::where('email', $data['email'])->where('deleted', 0)->first();
        if (! $user) {
            return back()->withErrors(['email' => 'Không tìm thấy tài khoản tương ứng.']);
        }

        DB::transaction(function () use ($data, $record, $user) {
            DB::table('tai_khoan')->where('id', $user->id)->update([
                'mat_khau' => Hash::make($data['mat_khau']),
                'phai_doi_mat_khau' => false,
                'updated_date' => now(),
                'updated_user' => $user->id,
            ]);

            DB::table('dat_lai_mat_khau')->where('id', $record->id)->update([
                'da_dung' => 1,
                'updated_date' => now(),
            ]);
        });

        app(TokenService::class)->revokeAllForUser($user->id);
        Lamoc::log($user, 'DAT_LAI_MAT_KHAU', 'tai_khoan', $user->id);

        return redirect()->route('login')->with('status', 'Mật khẩu đã được cập nhật. Vui lòng đăng nhập lại.');
    }
}
