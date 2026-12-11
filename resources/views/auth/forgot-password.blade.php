@extends('layouts.guest')

@section('title', 'Quên mật khẩu · Là Mộc')

@section('content')
    <div class="auth-head">
        <span class="eyebrow">Khôi phục truy cập</span>
        <h2>Quên mật khẩu</h2>
        <p>Nhập email đã đăng ký với tài khoản. Hệ thống sẽ gửi liên kết đặt lại mật khẩu, có hiệu lực 60 phút.</p>
    </div>

    @if(session('status'))
        <div class="alert alert-success">{{ session('status') }}</div>
    @endif

    @if($errors->any())
        <div class="alert alert-error">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('password.email') }}" class="auth-form" novalidate>
        @csrf

        <div class="field">
            <label for="email">Email tài khoản</label>
            <div class="input-wrap">
                <span class="input-icon">@include('partials.icon', ['name' => 'users'])</span>
                <input id="email" name="email" type="email" value="{{ old('email') }}"
                       autocomplete="email" autofocus placeholder="ten@lamoc.vn" required>
            </div>
        </div>

        <button class="btn btn-primary btn-block btn-lg" type="submit">
            Gửi liên kết đặt lại
            @include('partials.icon', ['name' => 'arrow-right'])
        </button>
    </form>

    @if(app()->environment('local'))
        <div class="auth-hint">
            <strong>Môi trường local</strong>
            <span>Mail đang ghi vào log. Mở <code>storage/logs/laravel.log</code> để lấy liên kết đặt lại mật khẩu.</span>
        </div>
    @endif

    <p class="auth-switch"><a href="{{ route('login') }}" class="text-link">← Quay lại đăng nhập</a></p>
@endsection
