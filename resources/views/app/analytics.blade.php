@extends('layouts.app')

@section('title', 'Báo cáo & hỗ trợ quyết định · Là Mộc')
@section('page_class', 'workspace-page')

@section('content')
    <div id="analytics-root" class="workspace-root">
        <div class="page-head">
            <div class="page-head-copy">
                <div class="page-kicker"><span>Báo cáo & hỗ trợ quyết định</span></div>
                <h1>Dashboard, cảnh báo và truy xuất chi tiết</h1>
                <p>Dashboard theo vai trò, KPI bắt buộc không thể ẩn, cảnh báo có ngưỡng và dữ liệu nguồn. Drill-down và xuất dữ liệu được kiểm quyền ở backend; mọi chỉ số đều phân biệt thực tế, dự báo, tạm tính và ngày làm mới.</p>
            </div>
            <div class="page-actions">
                <a class="btn btn-ghost btn-data-table" href="{{ route('module', ['module' => 'phan-tich', 'resource' => 'dashboard-template']) }}">Bảng dữ liệu</a>
            </div>
        </div>

        <nav class="tabs ws-tabs" id="analytics-tabs">
            <button type="button" class="tab is-active" data-tab="dashboard">Bảng điều khiển</button>
            <button type="button" class="tab" data-tab="alerts">Cảnh báo</button>
            <button type="button" class="tab" data-tab="forecast">Dự báo</button>
            <button type="button" class="tab" data-tab="templates">Mẫu dashboard</button>
            <button type="button" class="tab" data-tab="widgets">Widget</button>
            <button type="button" class="tab" data-tab="reports">Báo cáo vận hành</button>
        </nav>

        <section class="data-card" id="analytics-panel">
            <div class="ws-loading">Đang tải bảng điều khiển…</div>
        </section>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('assets/workspace.js') }}?v={{ filemtime(public_path('assets/workspace.js')) }}" defer></script>
@endpush
