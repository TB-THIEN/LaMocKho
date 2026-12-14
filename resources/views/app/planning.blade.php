@extends('layouts.app')

@section('title', 'Lịch xưởng & công suất · Là Mộc')
@section('page_class', 'workspace-page')

@section('content')
    <div id="planning-root" class="workspace-root">
        <div class="page-head">
            <div class="page-head-copy">
                <div class="page-kicker"><span>Kế hoạch & công suất</span></div>
                <h1>Lịch xưởng & công suất</h1>
                <p>Cân đối quỹ giờ theo nhóm Chính · Phụ · Sơn, xếp lịch lệnh theo thứ tự công đoạn và cảnh báo quá tải.</p>
            </div>
            <div class="page-actions">
                <a class="btn btn-ghost btn-data-table" href="{{ route('module', ['module' => 'ke-hoach', 'resource' => 'lich-san-xuat']) }}">Bảng dữ liệu</a>
            </div>
        </div>

        <nav class="tabs ws-tabs" id="planning-tabs">
            <button type="button" class="tab is-active" data-tab="board">Bảng công suất</button>
            <button type="button" class="tab" data-tab="schedule">Xếp lịch</button>
            <button type="button" class="tab" data-tab="worklogs">Nhật ký công</button>
        </nav>

        <section class="data-card" id="planning-panel">
            <div class="ws-loading">Đang tải lịch xưởng…</div>
        </section>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('assets/workspace.js') }}?v={{ filemtime(public_path('assets/workspace.js')) }}" defer></script>
@endpush
