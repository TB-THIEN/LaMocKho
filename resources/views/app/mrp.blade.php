@extends('layouts.app')

@section('title', 'Hoạch định MRP · Là Mộc')
@section('page_class', 'workspace-page')

@section('content')
    <div id="mrp-root" class="workspace-root">
        <div class="page-head">
            <div class="page-head-copy">
                <div class="page-kicker"><span>Mua hàng & nguồn cung</span></div>
                <h1>Hoạch định MRP</h1>
                <p>Bung nhu cầu từ BOM đã duyệt, tính thiếu hụt theo ngày cần và đề xuất hạn đặt trước lead time.</p>
            </div>
            <div class="page-actions">
                <a class="btn btn-ghost btn-data-table" href="{{ route('module', ['module' => 'mua-hang', 'resource' => 'yeu-cau-mua']) }}">Bảng dữ liệu</a>
            </div>
        </div>

        <nav class="tabs ws-tabs" id="mrp-tabs">
            <button type="button" class="tab is-active" data-tab="run">Chạy MRP</button>
            <button type="button" class="tab" data-tab="requests">Yêu cầu mua</button>
            <button type="button" class="tab" data-tab="orders">Đơn mua</button>
        </nav>

        <section class="data-card" id="mrp-panel">
            <div class="ws-loading">Đang tải dữ liệu hoạch định…</div>
        </section>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('assets/workspace.js') }}?v={{ filemtime(public_path('assets/workspace.js')) }}" defer></script>
@endpush
