@extends('layouts.app')

@section('title', 'Bảo hành & làm lại · Là Mộc')
@section('page_class', 'workspace-page')

@section('content')
    <div id="warranty-root" class="workspace-root">
        <div class="page-head">
            <div class="page-head-copy">
                <div class="page-kicker"><span>Bảo hành & làm lại</span></div>
                <h1>Xử lý phát sinh sau bàn giao</h1>
                <p>Tiếp nhận bảo hành, thay đổi yêu cầu, làm lại hoặc phục chế có thu phí. Đánh giá nguyên nhân trước, chỉ phân bổ trách nhiệm khi đã xác định và tổng tỷ lệ phải đúng 100%. Chi phí làm lại do xưởng gây ra không tự tạo doanh thu nội bộ.</p>
            </div>
            <div class="page-actions">
                <a class="btn btn-ghost btn-data-table" href="{{ route('module', ['module' => 'bao-hanh', 'resource' => 'ho-so-phat-sinh']) }}">Bảng dữ liệu</a>
            </div>
        </div>

        <nav class="tabs ws-tabs" id="warranty-tabs">
            <button type="button" class="tab is-active" data-tab="cases">Hồ sơ phát sinh</button>
            <button type="button" class="tab" data-tab="reworks">Lệnh làm lại</button>
        </nav>

        <section class="data-card" id="warranty-panel">
            <div class="ws-loading">Đang tải hồ sơ bảo hành…</div>
        </section>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('assets/workspace.js') }}?v={{ filemtime(public_path('assets/workspace.js')) }}" defer></script>
@endpush
