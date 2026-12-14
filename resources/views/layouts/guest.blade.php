<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0e3b2e">
    <title>@yield('title', 'Đăng nhập · Là Mộc')</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700&family=Lora:ital,wght@0,500;0,600;1,500&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/app.css') }}?v={{ filemtime(public_path('assets/app.css')) }}">
</head>
<body class="auth-body">
<div class="auth-shell">
    <section class="auth-brand">
        <div class="auth-brand-glow"></div>
        <a class="brand on-dark auth-logo" href="{{ route('login') }}">
            <span class="brand-mark">@include('partials.icon', ['name' => 'wood'])</span>
            <span class="brand-text"><strong>Là Mộc</strong><small>Xưởng gỗ · ERP</small></span>
        </a>

        <div class="auth-copy">
            <span class="eyebrow on-dark">Vận hành xưởng, gọn trong một nơi</span>
            <h1>Từ tấm gỗ đến<br><em>thành phẩm</em>.</h1>
            <p>Đơn hàng, vật tư, lệnh sản xuất, giờ công và chi phí — tất cả được nối liền trên một hệ thống duy nhất cho xưởng Là Mộc.</p>
            <ul class="auth-points">
                <li><span class="point-icon">@include('partials.icon', ['name' => 'layers'])</span><span><b>Định mức rõ ràng</b><small>Phiên bản kỹ thuật, BOM và định mức công theo từng mẫu.</small></span></li>
                <li><span class="point-icon">@include('partials.icon', ['name' => 'box'])</span><span><b>Kho theo lô</b><small>Tồn thực tế, đang giữ và khả dụng luôn tách bạch.</small></span></li>
                <li><span class="point-icon">@include('partials.icon', ['name' => 'chart'])</span><span><b>Chi phí nhìn thấy</b><small>Theo dõi chi phí và tiến độ theo từng lệnh sản xuất.</small></span></li>
            </ul>
        </div>

        <div class="auth-brand-foot">
            <span>Xưởng gỗ · Nội thất · Sản xuất theo đơn</span>
            <span>© {{ date('Y') }} Là Mộc</span>
        </div>
    </section>

    <section class="auth-panel">
        <div class="auth-panel-inner">
            @yield('content')
        </div>
        <div class="auth-panel-foot">Hệ thống quản trị nội bộ · Dữ liệu được bảo vệ bằng token</div>
    </section>
</div>
<script src="{{ asset('assets/app.js') }}?v={{ filemtime(public_path('assets/app.js')) }}" defer></script>
</body>
</html>
