@extends('layouts.app')

@section('title', 'Quản trị hệ thống · Là Mộc')
@section('page_class', 'workspace-page')

@section('content')
    <div id="admin-root" class="workspace-root">
        <div class="page-head">
            <div class="page-head-copy">
                <div class="page-kicker"><span>Quản trị hệ thống</span></div>
                <h1>Trung tâm quản trị</h1>
                <p>Tài khoản, vai trò, ma trận quyền, token API, nhật ký thao tác và tham số vận hành toàn hệ thống.</p>
            </div>
            <div class="page-actions">
                <a class="btn btn-ghost btn-data-table" href="{{ route('module', ['module' => 'quan-tri', 'resource' => 'tai-khoan']) }}">Bảng dữ liệu</a>
            </div>
        </div>

        <nav class="tabs ws-tabs" id="admin-tabs">
            <button type="button" class="tab is-active" data-tab="accounts">Tài khoản</button>
            <button type="button" class="tab" data-tab="roles">Vai trò & quyền</button>
            <button type="button" class="tab" data-tab="tokens">Token API</button>
            <button type="button" class="tab" data-tab="logs">Nhật ký</button>
            <button type="button" class="tab" data-tab="configs">Cấu hình</button>
        </nav>

        <section class="data-card" id="admin-panel">
            <div class="ws-loading">Đang tải dữ liệu quản trị…</div>
        </section>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('assets/workspace.js') }}?v={{ filemtime(public_path('assets/workspace.js')) }}" defer></script>
@endpush
