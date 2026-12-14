@extends('layouts.app')

@section('title', 'Mô hình kinh doanh nội bộ & cơ cấu chi phí · Là Mộc')
@section('page_class', 'workspace-page')

@section('content')
    <div id="internal-root" class="workspace-root">
        <div class="page-head">
            <div class="page-head-copy">
                <div class="page-kicker"><span>Nhóm 02 + 03</span></div>
                <h1>Mô hình kinh doanh nội bộ &amp; cơ cấu chi phí</h1>
                <p>Giá giao nội bộ giữa Xưởng và Văn phòng chỉ phân chia lợi ích, không làm tăng doanh thu toàn Là Mộc. Doanh thu nội bộ ghi nhận một lần theo lượng nghiệm thu; tỷ trọng chi phí là tham chiếu, không phải ngưỡng cứng.</p>
            </div>
            <div class="page-actions">
                <a class="btn btn-ghost btn-data-table" href="{{ route('module', ['module' => 'noi-bo', 'resource' => 'noi-bo-gia']) }}">Bảng dữ liệu</a>
            </div>
        </div>

        <nav class="tabs ws-tabs" id="internal-tabs">
            <button type="button" class="tab is-active" data-tab="prices">Giá giao nội bộ</button>
            <button type="button" class="tab" data-tab="analysis">P&amp;L nội bộ</button>
            <button type="button" class="tab" data-tab="costs">Chi phí &amp; nghiệm thu</button>
            <button type="button" class="tab" data-tab="references">Tham chiếu thương mại</button>
            <button type="button" class="tab" data-tab="structure">Cơ cấu &amp; kịch bản</button>
            <button type="button" class="tab" data-tab="policies">Chính sách biên</button>
        </nav>

        <section class="data-card" id="internal-panel">
            <div class="ws-loading">Đang tải dữ liệu nội bộ…</div>
        </section>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('assets/workspace.js') }}?v={{ filemtime(public_path('assets/workspace.js')) }}" defer></script>
@endpush
