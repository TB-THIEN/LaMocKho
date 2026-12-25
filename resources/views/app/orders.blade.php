@extends('layouts.app')

@section('title', 'Đơn hàng & lệnh sản xuất · Là Mộc')
@section('page_class', 'workspace-page')

@section('content')
    <div id="orders-root" class="workspace-root">
        <div class="page-head">
            <div class="page-head-copy">
                <div class="page-kicker"><span>Đơn hàng & sản xuất</span></div>
                <h1>Điều hành đơn hàng</h1>
                <p>Từ yêu cầu → đơn hàng → lệnh sản xuất: phân bổ sản lượng, bung nhu cầu vật tư và giờ công theo BOM đã duyệt.</p>
            </div>
            <div class="page-actions">
                @if(in_array(auth()->user()->vai_tro_chinh,['ADMIN','QUAN_LY','SALE']))
                    <a class="btn btn-primary" href="{{ route('dashboard') }}#tao-don">Tạo đơn đặt làm</a>
                @endif
                <a class="btn btn-outline" href="{{ route('dashboard') }}">Tiến độ xưởng</a>
                <a class="btn btn-ghost btn-data-table" href="{{ route('module', ['module' => 'don-hang', 'resource' => 'yeu-cau']) }}">Bảng dữ liệu</a>
            </div>
        </div>

        <nav class="tabs ws-tabs" id="orders-tabs">
            <button type="button" class="tab is-active" data-tab="requests">Yêu cầu</button>
            <button type="button" class="tab" data-tab="orders">Đơn hàng</button>
            <button type="button" class="tab" data-tab="flow">Quy trình cũ · 9 bước</button>
            <button type="button" class="tab" data-tab="work">Lệnh sản xuất</button>
            <button type="button" class="tab" data-tab="customers">Khách hàng</button>
        </nav>

        <section class="data-card" id="orders-panel">
            <div class="ws-loading">Đang tải dữ liệu đơn hàng…</div>
        </section>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('assets/workspace.js') }}?v={{ filemtime(public_path('assets/workspace.js')) }}" defer></script>
@endpush
