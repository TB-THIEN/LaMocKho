@extends('layouts.app')

@section('title', 'Đánh giá hiệu quả & KPI · Là Mộc')
@section('page_class', 'workspace-page')

@section('content')
    <div id="evaluation-root" class="workspace-root">
        <div class="page-head">
            <div class="page-head-copy">
                <div class="page-kicker"><span>Đánh giá hiệu quả & KPI</span></div>
                <h1>Chỉ số vận hành có căn cứ</h1>
                <p>Ghi nhận chỉ số theo kỳ, đối tượng và trạng thái dữ liệu. Hệ thống không tự xếp hạng, không kết luận sai phạm, không tính thưởng/phạt; chỉ số cá nhân cần dữ liệu thực tế riêng và dữ liệu thiếu không hiển thị như số 0.</p>
            </div>
            <div class="page-actions">
                <a class="btn btn-ghost btn-data-table" href="{{ route('module', ['module' => 'danh-gia', 'resource' => 'kpi-definition']) }}">Bảng dữ liệu</a>
            </div>
        </div>

        <nav class="tabs ws-tabs" id="evaluation-tabs">
            <button type="button" class="tab is-active" data-tab="definitions">Định nghĩa KPI</button>
            <button type="button" class="tab" data-tab="snapshots">Kỳ chỉ số</button>
            <button type="button" class="tab" data-tab="analysis">Phân tích</button>
            <button type="button" class="tab" data-tab="improvements">Hành động cải tiến</button>
            <button type="button" class="tab" data-tab="notes">Nhận xét</button>
        </nav>

        <section class="data-card" id="evaluation-panel">
            <div class="ws-loading">Đang tải dữ liệu đánh giá…</div>
        </section>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('assets/workspace.js') }}?v={{ filemtime(public_path('assets/workspace.js')) }}" defer></script>
@endpush
