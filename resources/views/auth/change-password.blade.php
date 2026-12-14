@extends('layouts.guest')

@section('title', 'Đổi mật khẩu · Là Mộc')

@section('content')
    <div class="auth-head">
        <span class="eyebrow">Bảo mật tài khoản</span>
        <h2>Đổi mật khẩu</h2>
        <p>Tài khoản của bạn cần đổi mật khẩu trước khi tiếp tục. Mật khẩu mới tối thiểu 8 ký tự, có cả chữ và số.</p>
    </div>

    @if($errors->any())
        <div class="alert alert-error">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('password.change.update') }}" class="auth-form" novalidate>
        @csrf

        <div class="field">
            <label for="mat_khau_hien_tai">Mật khẩu hiện tại</label>
            <div class="input-wrap">
                <span class="input-icon">@include('partials.icon', ['name' => 'shield'])</span>
                <input id="mat_khau_hien_tai" name="mat_khau_hien_tai" type="password"
                       autocomplete="current-password" placeholder="Nhập mật khẩu đang dùng" required autofocus>
                <button class="input-action" type="button" data-password-toggle="#mat_khau_hien_tai" aria-label="Hiện mật khẩu">
                    @include('partials.icon', ['name' => 'eye'])
                </button>
            </div>
        </div>

        <div class="field">
            <label for="mat_khau">Mật khẩu mới</label>
            <div class="input-wrap">
                <span class="input-icon">@include('partials.icon', ['name' => 'shield'])</span>
                <input id="mat_khau" name="mat_khau" type="password" autocomplete="new-password"
                       placeholder="Tối thiểu 8 ký tự, có chữ và số" required>
                <button class="input-action" type="button" data-password-toggle="#mat_khau" aria-label="Hiện mật khẩu">
                    @include('partials.icon', ['name' => 'eye'])
                </button>
            </div>
        </div>

        <div class="field">
            <label for="mat_khau_confirmation">Xác nhận mật khẩu mới</label>
            <div class="input-wrap">
                <span class="input-icon">@include('partials.icon', ['name' => 'check'])</span>
                <input id="mat_khau_confirmation" name="mat_khau_confirmation" type="password"
                       autocomplete="new-password" placeholder="Nhập lại mật khẩu mới" required>
                <button class="input-action" type="button" data-password-toggle="#mat_khau_confirmation" aria-label="Hiện mật khẩu">
                    @include('partials.icon', ['name' => 'eye'])
                </button>
            </div>
        </div>

        <button class="btn btn-primary btn-block btn-lg" type="submit">
            Cập nhật mật khẩu
            @include('partials.icon', ['name' => 'arrow-right'])
        </button>
    </form>

    <div class="auth-switch">
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button class="text-link" type="submit" style="background:none;border:0;padding:0;font:inherit;cursor:pointer;">Đăng xuất</button>
        </form>
    </div>
@endsection
