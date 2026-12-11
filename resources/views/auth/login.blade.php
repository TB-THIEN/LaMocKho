@extends('layouts.guest')

@section('title', 'Đăng nhập · Là Mộc')

@section('content')
    <div class="auth-head">
        <span class="eyebrow">Chào mừng trở lại</span>
        <h2>Đăng nhập xưởng</h2>
        <p>Dùng tên đăng nhập nội bộ do quản trị viên cấp.</p>
    </div>

    @if(session('status'))
        <div class="alert alert-success">{{ session('status') }}</div>
    @endif

    @if($errors->any())
        <div class="alert alert-error">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('login.attempt') }}" class="auth-form" novalidate>
        @csrf

        <div class="field">
            <label for="ten_dang_nhap">Tên đăng nhập</label>
            <div class="input-wrap">
                <span class="input-icon">@include('partials.icon', ['name' => 'users'])</span>
                <input id="ten_dang_nhap" name="ten_dang_nhap" type="text" value="{{ old('ten_dang_nhap') }}"
                       autocomplete="username" autofocus placeholder="vd: admin" required>
            </div>
        </div>

        <div class="field">
            <label for="mat_khau">Mật khẩu</label>
            <div class="input-wrap">
                <span class="input-icon">@include('partials.icon', ['name' => 'shield'])</span>
                <input id="mat_khau" name="mat_khau" type="password" autocomplete="current-password"
                       placeholder="Nhập mật khẩu" required>
                <button class="input-action" type="button" data-password-toggle="#mat_khau" aria-label="Hiện mật khẩu">
                    @include('partials.icon', ['name' => 'eye'])
                </button>
            </div>
        </div>

        <div class="auth-row">
            <label class="check">
                <input type="checkbox" name="remember" value="1" @checked(old('remember'))>
                <span>Ghi nhớ đăng nhập</span>
            </label>
            <a href="{{ route('password.request') }}" class="text-link">Quên mật khẩu?</a>
        </div>

        <button class="btn btn-primary btn-block btn-lg" type="submit">
            Vào hệ thống
            @include('partials.icon', ['name' => 'arrow-right'])
        </button>
    </form>

    @if(app()->environment('local'))
        <div class="auth-hint">
            <strong>Tài khoản khởi tạo</strong>
            <span><code>admin</code> / <code>Admin@123</code> — đổi mật khẩu sau lần đăng nhập đầu tiên.</span>
        </div>
    @endif

    <p class="auth-switch">Cần cấp lại quyền truy cập? Liên hệ quản trị viên hệ thống.</p>
@endsection
