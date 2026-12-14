@extends('layouts.app')

@section('title', 'Chính sách tiếp nhận đơn hàng · Là Mộc')
@section('page_class', 'workspace-page')

@section('content')
    <div id="intake-root" class="workspace-root">
        <div class="page-head">
            <div class="page-head-copy">
                <div class="page-kicker"><span>Nhóm 05</span></div>
                <h1>Chính sách tiếp nhận đơn hàng</h1>
                <p>Đơn dưới mục tiêu không bị tự động từ chối; đơn lỗ phải được phê duyệt ngoại lệ. Thay đổi phạm vi/giá/ngày phải đánh giá lại và giữ vết quyết định cũ. Không cam kết chính thức trước khi xác nhận khả thi kỹ thuật và công suất.</p>
            </div>
            <div class="page-actions">
                <a class="btn btn-ghost btn-data-table" href="{{ route('module', ['module' => 'tiep-nhan', 'resource' => 'tiep-nhan-ho-so']) }}">Bảng dữ liệu</a>
            </div>
        </div>

        <nav class="tabs ws-tabs" id="intake-tabs">
            <button type="button" class="tab is-active" data-tab="cases">Hồ sơ tiếp nhận</button>
            <button type="button" class="tab" data-tab="commitments">Cam kết khách hàng</button>
            <button type="button" class="tab" data-tab="policies">Chính sách</button>
        </nav>

        <section class="data-card" id="intake-panel">
            <div class="ws-loading">Đang tải hồ sơ tiếp nhận…</div>
        </section>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('assets/workspace.js') }}?v={{ filemtime(public_path('assets/workspace.js')) }}" defer></script>
@endpush
