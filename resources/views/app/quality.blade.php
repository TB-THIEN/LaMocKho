@extends('layouts.app')

@section('title', 'Chất lượng & nghiệm thu · Là Mộc')
@section('page_class', 'workspace-page')

@section('content')
    <div id="quality-root" class="workspace-root">
        <div class="page-head">
            <div class="page-head-copy">
                <div class="page-kicker"><span>Chất lượng & nghiệm thu</span></div>
                <h1>Kiểm soát chất lượng xưởng</h1>
                <p>Từ phiếu kiểm tra → lỗi chất lượng → bàn giao → nghiệm thu từng phần, rồi xử lý phát sinh và phân bổ trách nhiệm chi phí.</p>
            </div>
            <div class="page-actions">
                <a class="btn btn-ghost btn-data-table" href="{{ route('module', ['module' => 'chat-luong', 'resource' => 'kiem-tra']) }}">Bảng dữ liệu</a>
            </div>
        </div>

        <nav class="tabs ws-tabs" id="quality-tabs">
            <button type="button" class="tab is-active" data-tab="inspections">Kiểm tra chất lượng</button>
            <button type="button" class="tab" data-tab="deliveries">Bàn giao & nghiệm thu</button>
            <button type="button" class="tab" data-tab="incidents">Phát sinh & trách nhiệm</button>
        </nav>

        <section class="data-card" id="quality-panel">
            <div class="ws-loading">Đang tải dữ liệu chất lượng…</div>
        </section>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('assets/workspace.js') }}?v={{ filemtime(public_path('assets/workspace.js')) }}" defer></script>
@endpush
