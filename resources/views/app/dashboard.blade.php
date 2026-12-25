@extends('layouts.app')

@section('title', 'Tổng quan vận hành · Là Mộc')
@section('page_class', 'dashboard-page')

@php
    $modules = \App\Support\Lamoc::modulesFor(auth()->user());
    $hour = (int) now()->format('H');
    $greeting = $hour < 11 ? 'Chào buổi sáng' : ($hour < 14 ? 'Chào buổi trưa' : ($hour < 18 ? 'Chào buổi chiều' : 'Chào buổi tối'));
@endphp

@section('content')
    @if(in_array(auth()->user()->vai_tro_chinh,['ADMIN','QUAN_LY','SALE','XUONG','KHO','KE_TOAN']))
        <div id="workshop" data-base="{{ url('xuong') }}" aria-live="polite">Đang tải tiến độ xưởng…</div>
        <dialog id="work-modal" aria-labelledby="work-title"></dialog>
        @push('scripts')
            <script src="{{ asset('assets/workshop.js') }}?v={{ filemtime(public_path('assets/workshop.js')) }}" defer></script>
        @endpush
    @endif
    @if(auth()->user()->vai_tro_chinh!=='XUONG')
    <div id="dashboard-root">
        <div class="page-head dashboard-head">
            <div class="page-head-copy">
                <div class="page-kicker"><span>Tổng quan</span></div>
                <h1>{{ $greeting }}, {{ auth()->user()->ho_ten }}</h1>
                <p>Nhịp vận hành xưởng hôm nay: đơn hàng, lệnh sản xuất, vật tư và chất lượng.</p>
            </div>
            <div class="quick-actions">
                @if(in_array(auth()->user()->vai_tro_chinh,['ADMIN','QUAN_LY','SALE']))
                    <a class="btn btn-primary" href="#tao-don">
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
            <section class="panel panel-wide">
                <header class="panel-head">
                    <div><h2>Tiến độ theo công đoạn</h2><p>Lượng đạt trên lượng giao việc theo nhóm Chính · Phụ · Sơn (MES)</p></div>
                    @if(isset($modules['dieu-do']))
                        <a class="text-link" href="{{ route('aps') }}">Điều độ APS/MES →</a>
                    @endif
                </header>
                <div class="panel-body">
                    @if(collect($stageProgress)->sum('giao') > 0)
                        @foreach($stageProgress as $stage)
                            <div class="stage-row">
                                <span class="stage-name"><span class="stage-dot {{ $stage['class'] }}"></span>{{ $stage['label'] }}</span>
                                <div class="stage-track"><div class="stage-fill {{ $stage['class'] }}" style="width: {{ $stage['pct'] }}%"></div></div>
                                <span class="stage-meta"><b>{{ rtrim(rtrim(number_format($stage['dat'], 1), '0'), '.') }}</b> / {{ rtrim(rtrim(number_format($stage['giao'], 1), '0'), '.') }} · {{ $stage['pct'] }}%</span>
                            </div>
                        @endforeach
                    @else
                        <div class="empty-note">Chưa có nhiệm vụ MES/lệnh công nào để tính tiến độ. Khi giao việc theo nhóm Chính–Phụ–Sơn, biểu đồ này sẽ chạy theo lượng đạt.</div>
                    @endif
                    @if(!empty($groupLoad))
                        <p class="muted" style="margin-top:10px;font-size:11.5px">Tải 7 ngày tới:
                            @foreach($groupLoad as $nhom => $gio)
                                <b>{{ $nhom }}</b> {{ rtrim(rtrim(number_format((float) $gio, 1), '0'), '.') }}h{{ $loop->last ? '' : ' · ' }}
                            @endforeach
                        </p>
                    @endif
                </div>
            </section>

            <section class="panel panel-wide">
                <header class="panel-head">
                    <div><h2>Lệnh cần chú ý</h2><p>Quá hoặc sắp tới mốc cam kết trong 7 ngày</p></div>
                    @if(isset($modules['don-hang']))
                        <a class="text-link" href="{{ route('module', ['module' => 'don-hang', 'resource' => 'lenh']) }}">Tất cả lệnh →</a>
                    @endif
                </header>
                <div class="panel-body">
                    @if(!empty($attentionOrders))
                        <table class="data-table attn-table">
                            <thead><tr><th>Lệnh</th><th>Mục đích</th><th>Cam kết</th><th>Tiến độ</th><th>Ưu tiên</th></tr></thead>
                            <tbody>
                            @foreach($attentionOrders as $lenh)
                                <tr>
                                    <td><b>{{ $lenh['ma'] }}</b></td>
                                    <td>{{ $lenh['muc_dich'] ?: '—' }}</td>
                                    <td class="{{ $lenh['qua_han'] ? 'attn-overdue' : 'attn-soon' }}">{{ \Illuminate\Support\Carbon::parse($lenh['ngay_cam_ket'])->format('d/m/Y') }}{{ $lenh['qua_han'] ? ' (quá hạn)' : '' }}</td>
                                    <td>{{ $lenh['pct'] }}% ({{ rtrim(rtrim(number_format($lenh['dat'], 1), '0'), '.') }}/{{ rtrim(rtrim(number_format($lenh['giao'], 1), '0'), '.') }})</td>
                                    <td>{{ $lenh['uu_tien'] ?: '—' }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    @else
                        <div class="empty-note">Không có lệnh nào quá hoặc sắp tới mốc cam kết trong 7 ngày.</div>
                    @endif
                </div>
            </section>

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
    @endif
@endsection
