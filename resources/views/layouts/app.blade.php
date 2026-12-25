@php
    $user = auth()->user();
    $modules = \App\Support\Lamoc::modulesFor($user);
    $groups = \App\Support\Lamoc::config('groups', []);
    $routeModuleKey = request()->route('module');
    $activeModule = $routeModuleKey ? ($modules[$routeModuleKey] ?? null) : null;
    $activeResourceKey = request()->route('resource');
    $activeResource = $activeResourceKey ? \App\Support\Lamoc::resource($activeResourceKey) : null;
    $workspaceModule = collect($modules)->first(fn ($m) => ! empty($m['workspace']['route']) && request()->routeIs($m['workspace']['route']));
    $activeModule = $activeModule ?: $workspaceModule;
    $roleLabel = \App\Support\Lamoc::config('roles.'.$user->vai_tro_chinh, $user->vai_tro_chinh);
@endphp
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="api-token" content="{{ session('api_token_plain') }}">
    <meta name="api-base" content="{{ url('/api') }}">
    <meta name="theme-color" content="#0f3556">
    <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}">
    <title>@yield('title', 'Là Mộc · ERP')</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700&family=Lora:ital,wght@0,500;0,600;1,500&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/app.css') }}?v={{ filemtime(public_path('assets/app.css')) }}">
    <link rel="stylesheet" href="{{ asset('assets/workshop.css') }}?v={{ filemtime(public_path('assets/workshop.css')) }}">
</head>
<body class="app-body">
<div class="app-shell">
    <div class="sidebar-backdrop" data-sidebar-close></div>
    <aside class="sidebar" id="sidebar">
        <a class="brand" href="{{ route('dashboard') }}">
            <span class="brand-logo"><img src="{{ asset('assets/logo.png') }}" alt="Logo Nội thất Là Mộc"></span>
            <span class="brand-text">
                <strong>Là Mộc</strong>
                <small>Quản trị xưởng</small>
            </span>
        </a>

        <nav class="side-nav" aria-label="Điều hướng chính">
            @foreach($groups as $groupKey => $groupTitle)
                @php
                    $groupModules = array_filter($modules, fn ($m) => ($m['group'] ?? '') === $groupKey);
                @endphp
                @if(count($groupModules))
                    <div class="nav-group">
                        <div class="nav-group-title">{{ $groupTitle }}</div>
                        @foreach($groupModules as $key => $module)
                            @php
                                $isDashboard = ($module['type'] ?? '') === 'dashboard';
                                $isReports = ($module['type'] ?? '') === 'reports';
                                $workspaceRoute = $module['workspace']['route'] ?? null;
                                $isActive = $isDashboard ? request()->routeIs('dashboard')
                                    : ($isReports ? request()->routeIs('reports')
                                    : ($workspaceRoute ? request()->routeIs($workspaceRoute) : $routeModuleKey === $key));
                                $href = $isDashboard ? route('dashboard')
                                    : ($isReports ? route('reports')
                                    : ($workspaceRoute ? route($workspaceRoute) : route('module', ['module' => $key])));
                            @endphp
                            <a class="nav-link {{ $isActive ? 'is-active' : '' }}" href="{{ $href }}">
                                @include('partials.icon', ['name' => $module['icon'] ?? 'layers'])
                                <span>{{ $module['short'] ?? $module['title'] }}</span>
                            </a>
                            @if($isDashboard && in_array($user->vai_tro_chinh,['ADMIN','QUAN_LY','SALE','XUONG','KHO','KE_TOAN']))
                                <a class="nav-link" href="{{ route('dashboard') }}#viec">@include('partials.icon',['name'=>'users']) Việc theo thợ</a>
                                @if(in_array($user->vai_tro_chinh,['ADMIN','QUAN_LY','SALE']))
                                    <a class="nav-link" href="{{ route('dashboard') }}#mau">@include('partials.icon',['name'=>'layers']) Thư viện mẫu</a>
                                @endif
                                @if($user->vai_tro_chinh!=='XUONG')
                                    <a class="nav-link" href="{{ route('dashboard') }}#kho">@include('partials.icon',['name'=>'box']) Phôi gỗ & sơn</a>
                                @endif
                            @endif
                        @endforeach
                    </div>
                @endif
            @endforeach
        </nav>

        <div class="sidebar-foot">
            <div class="user-card">
                <span class="avatar">{{ mb_strtoupper(mb_substr($user->ho_ten ?? 'LM', 0, 1)) }}</span>
                <span class="user-meta">
                    <strong>{{ $user->ho_ten }}</strong>
                    <small>{{ $roleLabel }}</small>
                </span>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="icon-btn on-dark" type="submit" title="Đăng xuất" aria-label="Đăng xuất">
                        @include('partials.icon', ['name' => 'logout'])
                    </button>
                </form>
            </div>
            <div class="side-note">Bản {{ \App\Support\Lamoc::config('app.version', '1.0') }} · Dữ liệu nội bộ</div>
        </div>
    </aside>

    <div class="main-wrap">
        <header class="topbar">
            <div class="topbar-left">
                <button class="icon-btn menu-toggle" type="button" data-sidebar-open aria-label="Mở menu">
                    @include('partials.icon', ['name' => 'menu'])
                </button>
                <div class="breadcrumb">
                    <a href="{{ route('dashboard') }}">Là Mộc</a>
                    @if(request()->routeIs('dashboard'))
                        <span>/</span><b>Tổng quan</b>
                    @elseif(request()->routeIs('reports'))
                        <span>/</span><b>Báo cáo</b>
                    @elseif($activeModule)
                        <span>/</span><b>{{ $activeModule['short'] ?? $activeModule['title'] }}</b>
                        @if($activeResource)
                            <span>/</span><span class="muted">{{ $activeResource['label'] }}</span>
                        @endif
                    @endif
                </div>
            </div>
            <div class="topbar-right">
                <span class="today">{{ now()->locale('vi')->isoFormat('dddd, D/M/Y') }}</span>
                <span class="role-pill">{{ $roleLabel }}</span>
                <span class="avatar avatar-sm">{{ mb_strtoupper(mb_substr($user->ho_ten ?? 'LM', 0, 1)) }}</span>
            </div>
        </header>

        <main class="page {{ trim($__env->yieldContent('page_class')) }}">
            @yield('content')
        </main>
    </div>
</div>

<div class="overlay" id="drawer-overlay" hidden></div>
<aside class="drawer" id="drawer" hidden aria-label="Chi tiết bản ghi">
    <header class="drawer-head">
        <div>
            <span class="eyebrow" id="drawer-eyebrow">Chi tiết</span>
            <h2 id="drawer-title">Bản ghi</h2>
        </div>
        <button class="icon-btn" type="button" data-drawer-close aria-label="Đóng">
            @include('partials.icon', ['name' => 'close'])
        </button>
    </header>
    <div class="drawer-body" id="drawer-body"></div>
    <footer class="drawer-foot" id="drawer-foot"></footer>
</aside>

<div class="modal" id="confirm-modal" hidden>
    <div class="modal-card">
        <div class="modal-icon">@include('partials.icon', ['name' => 'alert'])</div>
        <h3 id="confirm-title">Xác nhận</h3>
        <p id="confirm-text"></p>
        <div class="modal-actions">
            <button class="btn btn-ghost" type="button" data-confirm-cancel>Hủy</button>
            <button class="btn btn-danger" type="button" data-confirm-ok>Đồng ý</button>
        </div>
    </div>
</div>

<div class="toast-stack" id="toast-stack" aria-live="polite"></div>

@if(session('status'))
    <div data-flash="{{ session('status') }}" data-flash-type="success" hidden></div>
@endif
@if($errors->any())
    <div data-flash="{{ $errors->first() }}" data-flash-type="error" hidden></div>
@endif

<script src="{{ asset('assets/app.js') }}?v={{ filemtime(public_path('assets/app.js')) }}" defer></script>
@stack('scripts')
</body>
</html>
