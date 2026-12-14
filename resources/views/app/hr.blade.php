@extends('layouts.app')

@section('title', 'Nhân sự & chấm công · Là Mộc')
@section('page_class', 'workspace-page')

@section('content')
    <div id="hr-root" class="workspace-root">
        <div class="page-head">
            <div class="page-head-copy">
                <div class="page-kicker"><span>Nhân sự & chấm công</span></div>
                <h1>Đội thợ & chấm công</h1>
                <p>Quản lý hồ sơ thợ, kỹ năng chéo, chấm công theo tháng và bảng lương theo giờ thực tế.</p>
            </div>
            <div class="page-actions">
                <a class="btn btn-ghost btn-data-table" href="{{ route('module', ['module' => 'nhan-su', 'resource' => 'nhan-vien']) }}">Bảng dữ liệu</a>
            </div>
        </div>

        <nav class="tabs ws-tabs" id="hr-tabs">
            <button type="button" class="tab is-active" data-tab="employees">Đội thợ</button>
            <button type="button" class="tab" data-tab="attendance">Bảng chấm công</button>
            <button type="button" class="tab" data-tab="day">Chấm công ngày</button>
            <button type="button" class="tab" data-tab="payroll">Bảng lương</button>
        </nav>

        <section class="data-card" id="hr-panel">
            <div class="ws-loading">Đang tải dữ liệu nhân sự…</div>
        </section>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('assets/workspace.js') }}?v={{ filemtime(public_path('assets/workspace.js')) }}" defer></script>
@endpush
