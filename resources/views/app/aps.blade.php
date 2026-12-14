@extends('layouts.app')

@section('title', 'Điều độ sản xuất APS/MES · Là Mộc')
@section('page_class', 'workspace-page')

@section('content')
    <div id="aps-root" class="workspace-root">
        <div class="page-head">
            <div class="page-head-copy">
                <div class="page-kicker"><span>Nhóm 12 + 13</span></div>
                <h1>Điều độ sản xuất APS/MES</h1>
                <p>Lập lịch đa mục tiêu dưới ràng buộc chất lượng, công suất, kỹ thuật; lịch chỉ hiệu lực khi được duyệt và không tự cập nhật cam kết khách hàng. Công nhân không cần tài khoản; tách người thực hiện với người nhập liệu; sửa nhật ký đã xác nhận phải có lý do và lịch sử.</p>
            </div>
            <div class="page-actions">
                <a class="btn btn-ghost btn-data-table" href="{{ route('module', ['module' => 'dieu-do', 'resource' => 'aps-lich']) }}">Bảng dữ liệu</a>
            </div>
        </div>

        <nav class="tabs ws-tabs" id="aps-tabs">
            <button type="button" class="tab is-active" data-tab="schedules">Lịch sản xuất</button>
            <button type="button" class="tab" data-tab="tasks">Nhiệm vụ MES</button>
            <button type="button" class="tab" data-tab="logs">Nhật ký &amp; tiến độ</button>
            <button type="button" class="tab" data-tab="issues">Sự cố</button>
            <button type="button" class="tab" data-tab="worker">Màn hình công nhân</button>
            <button type="button" class="tab" data-tab="master">Ràng buộc &amp; ưu tiên</button>
        </nav>

        <section class="data-card" id="aps-panel">
            <div class="ws-loading">Đang tải lịch điều độ…</div>
        </section>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('assets/workspace.js') }}?v={{ filemtime(public_path('assets/workspace.js')) }}" defer></script>
@endpush
