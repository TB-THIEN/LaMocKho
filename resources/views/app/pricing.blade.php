@extends('layouts.app')

@section('title', 'Định giá & báo giá nội bộ · Là Mộc')
@section('page_class', 'workspace-page')

@section('content')
    <div id="pricing-root" class="workspace-root">
        <div class="page-head">
            <div class="page-head-copy">
                <div class="page-kicker"><span>Định giá & báo giá nội bộ</span></div>
                <h1>Tính dự toán và duyệt giá chốt</h1>
                <p>Hệ thống tính giá vốn từ dòng dự toán; xưởng và văn phòng đề xuất, thương lượng từng vòng; Giám đốc duyệt giá cuối. Giá đã duyệt được khóa bằng snapshot và mọi thay đổi phải tạo phiên bản mới.</p>
            </div>
            <div class="page-actions">
                <a class="btn btn-ghost btn-data-table" href="{{ route('module', ['module' => 'dinh-gia', 'resource' => 'bao-gia']) }}">Bảng dữ liệu</a>
            </div>
        </div>

        <nav class="tabs ws-tabs" id="pricing-tabs">
            <button type="button" class="tab is-active" data-tab="quotes">Báo giá nội bộ</button>
            <button type="button" class="tab" data-tab="pending">Chờ duyệt & trả sửa</button>
        </nav>

        <section class="data-card" id="pricing-panel">
            <div class="ws-loading">Đang tải báo giá nội bộ…</div>
        </section>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('assets/workspace.js') }}?v={{ filemtime(public_path('assets/workspace.js')) }}" defer></script>
@endpush
