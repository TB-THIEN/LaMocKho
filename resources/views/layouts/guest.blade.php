<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0f3556">
    <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}">
    <title>@yield('title', 'Đăng nhập · Là Mộc')</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700&family=Lora:ital,wght@0,500;0,600;1,500&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/app.css') }}?v={{ filemtime(public_path('assets/app.css')) }}">
</head>
<body class="auth-body {{ request()->routeIs('login') ? 'login-banner' : '' }}">
<div class="auth-shell">
    <section class="auth-brand has-banner">
        {{-- Ảnh thương hiệu Là Mộc (thương hiệu.png) --}}
        <img class="auth-banner-img" src="{{ asset('assets/thương hiệu.png') }}" alt="Là Mộc — Nội thất F&amp;B · Kiến tạo không gian, nâng tầm trải nghiệm">

    </section>

    <section class="auth-panel">
        <div class="auth-panel-inner">
            @yield('content')
        </div>
    </section>
</div>
<script src="{{ asset('assets/app.js') }}?v={{ filemtime(public_path('assets/app.js')) }}" defer></script>
</body>
</html>
