@extends('layouts.guest')

@section('title', 'Đặt lại mật khẩu · Là Mộc')

@section('content')
    <div class="auth-head">
        <span class="eyebrow">Bảo mật tài khoản</span>
        <h2>Đặt lại mật khẩu</h2>
        <p>Chọn mật khẩu mới cho tài khoản <b>{{ $email ?: 'của bạn' }}</b>. Tối thiểu 6 ký tự.</p>
    </div>

    @if($errors->any())
        <div class="alert alert-error">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('password.update') }}" class="auth-form" novalidate>
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">

        <div class="field">
            <label for="email">Email tài khoản</label>
            <div class="input-wrap">
                <span class="input-icon">@include('partials.icon', ['name' => 'users'])</span>
                <input id="email" name="email" type="email" value="{{ old('email', $email) }}"
                       autocomplete="email" placeholder="ten@lamoc.vn" required>
            </div>
        </div>

        <div class="field">
            <label for="mat_khau">Mật khẩu mới</label>
            <div class="input-wrap">
                <span class="input-icon">@include('partials.icon', ['name' => 'shield'])</span>
                <input id="mat_khau" name="mat_khau" type="password" autocomplete="new-password"
                       placeholder="Tối thiểu 6 ký tự" required>
                <button class="input-action" type="button" data-password-toggle="#mat_khau" aria-label="Hiện mật khẩu">
                    @include('partials.icon', ['name' => 'eye'])
                </button>
            </div>
        </div>

        <div class="field">
            <label for="mat_khau_confirmation">Xác nhận mật khẩu</label>
            <div class="input-wrap">
                <span class="input-icon">@include('partials.icon', ['name' => 'check'])</span>
                <input id="mat_khau_confirmation" name="mat_khau_confirmation" type="password"
                       autocomplete="new-password" placeholder="Nhập lại mật khẩu" required>
            </div>
        </div>

        <button class="btn btn-primary btn-block btn-lg" type="submit">
            Cập nhật mật khẩu
            @include('partials.icon', ['name' => 'arrow-right'])
        </button>
    </form>

    <p class="auth-switch"><a href="{{ route('login') }}" class="text-link">← Quay lại đăng nhập</a></p>
@endsection
