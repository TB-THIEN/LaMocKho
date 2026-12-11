@extends('layouts.app')

@section('title', 'Tổng quan vận hành · Là Mộc')
@section('page_class', 'dashboard-page')

@php
    $modules = \App\Support\Lamoc::modulesFor(auth()->user());
    $hour = (int) now()->format('H');
    $greeting = $hour < 11 ? 'Chào buổi sáng' : ($hour < 14 ? 'Chào buổi trưa' : ($hour < 18 ? 'Chào buổi chiều' : 'Chào buổi tối'));
@endphp

@section('content')
    <div id="dashboard-root">
        <div class="page-head dashboard-head">
            <div class="page-head-copy">
                <div class="page-kicker"><span class="code-chip">F01</span><span>Tổng quan</span></div>
                <h1>{{ $greeting }}, {{ auth()->user()->ho_ten }}</h1>
                <p>Nhịp vận hành xưởng hôm nay: đơn hàng, lệnh sản xuất, vật tư và chất lượng.</p>
            </div>
            <div class="quick-actions">
                @if(isset($modules['don-hang']))
                    <a class="btn btn-primary" href="{{ route('module', ['module' => 'don-hang', 'resource' => 'don-hang']) }}">
                        @include('partials.icon', ['name' => 'plus']) Tạo đơn hàng
                    </a>
                @endif
                @if(isset($modules['kho-vat-tu']))
                    <a class="btn btn-outline" href="{{ route('module', ['module' => 'kho-vat-tu', 'resource' => 'giao-dich-kho']) }}">
                        @include('partials.icon', ['name' => 'box']) Nhập vật tư
                    </a>
                @endif
            </div>
        </div>

        <div class="kpi-grid">
            <article class="kpi-card tone-green">
                <span class="kpi-icon">@include('partials.icon', ['name' => 'clipboard'])</span>
                <span class="kpi-label">Đơn hàng đang chạy</span>
                <strong class="kpi-value" data-kpi="active_orders">—</strong>
                <small>Chưa giao hoặc chưa hủy</small>
            </article>
            <article class="kpi-card tone-forest">
                <span class="kpi-icon">@include('partials.icon', ['name' => 'layers'])</span>
                <span class="kpi-label">Lệnh sản xuất mở</span>
                <strong class="kpi-value" data-kpi="open_work_orders">—</strong>
                <small>Đang chờ, sẵn sàng hoặc đang làm</small>
            </article>
            <article class="kpi-card tone-ochre">
                <span class="kpi-icon">@include('partials.icon', ['name' => 'receipt'])</span>
                <span class="kpi-label">Giá trị đơn tháng này</span>
                <strong class="kpi-value" data-kpi="month_order_value" data-format="money">—</strong>
                <small>Tổng giá trị đơn đặt trong tháng</small>
            </article>
            <article class="kpi-card tone-clay">
                <span class="kpi-icon">@include('partials.icon', ['name' => 'clock'])</span>
                <span class="kpi-label">Giờ công tháng này</span>
                <strong class="kpi-value" data-kpi="month_labor_hours" data-format="number">—</strong>
                <small>Giờ thực tế đã ghi nhận</small>
            </article>
        </div>

        <div class="mini-kpi-row">
            <div class="mini-kpi"><span>Chờ kiểm chất lượng</span><b data-kpi="pending_qc">—</b></div>
            <div class="mini-kpi"><span>Vật tư dưới định mức</span><b data-kpi="low_stock">—</b></div>
            <div class="mini-kpi"><span>Giá trị bàn giao tháng</span><b data-kpi="month_delivery_value" data-format="money">—</b></div>
        </div>

        <div class="dash-grid">
            <section class="panel chart-panel">
                <header class="panel-head">
                    <div><h2>Giá trị đơn hàng 6 tháng</h2><p>Xu hướng đơn đặt theo tháng</p></div>
                    <a class="text-link" href="{{ route('reports') }}">Xem báo cáo →</a>
                </header>
                <div class="bar-chart" id="dashboard-chart" aria-label="Biểu đồ giá trị đơn hàng 6 tháng"></div>
            </section>

            <section class="panel">
                <header class="panel-head">
                    <div><h2>Cảnh báo vật tư</h2><p>Tồn khả dụng dưới định mức tối thiểu</p></div>
                    @if(isset($modules['kho-vat-tu']))
                        <a class="text-link" href="{{ route('module', ['module' => 'kho-vat-tu', 'resource' => 'vat-tu']) }}">Mở kho →</a>
                    @endif
                </header>
                <div class="panel-body" id="dashboard-low-stock"></div>
            </section>

            <section class="panel panel-wide">
                <header class="panel-head">
                    <div><h2>Đơn hàng gần đây</h2><p>Đơn mới nhất và mốc hẹn giao</p></div>
                    @if(isset($modules['don-hang']))
                        <a class="text-link" href="{{ route('module', ['module' => 'don-hang', 'resource' => 'don-hang']) }}">Tất cả đơn →</a>
                    @endif
                </header>
                <div class="panel-body" id="dashboard-orders"></div>
            </section>

            <section class="panel">
                <header class="panel-head">
                    <div><h2>Tiến độ lệnh</h2><p>Sản lượng đã nhận trên phân bổ</p></div>
                    @if(isset($modules['don-hang']))
                        <a class="text-link" href="{{ route('module', ['module' => 'don-hang', 'resource' => 'lenh']) }}">Mở lệnh →</a>
                    @endif
                </header>
                <div class="panel-body" id="dashboard-work-orders"></div>
            </section>
        </div>
    </div>
@endsection
