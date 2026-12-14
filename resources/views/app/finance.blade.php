@extends('layouts.app')

@section('title', 'Tài chính & chi phí · Là Mộc')
@section('page_class', 'workspace-page')

@section('content')
    <div id="finance-root" class="workspace-root">
        <div class="page-head">
            <div class="page-head-copy">
                <div class="page-kicker"><span>Tài chính & chi phí</span></div>
                <h1>Điều hành chi phí</h1>
                <p>Ghi nhận → trình duyệt → phân bổ chi phí về lệnh sản xuất, khóa sổ kỳ kế toán và theo dõi bộ chỉ số KPI.</p>
            </div>
            <div class="page-actions">
                <a class="btn btn-ghost btn-data-table" href="{{ route('module', ['module' => 'tai-chinh', 'resource' => 'chi-phi']) }}">Bảng dữ liệu</a>
            </div>
        </div>

        <nav class="tabs ws-tabs" id="finance-tabs">
            <button type="button" class="tab is-active" data-tab="costs">Chi phí</button>
            <button type="button" class="tab" data-tab="periods">Kỳ kế toán</button>
            <button type="button" class="tab" data-tab="kpi">Chỉ số KPI</button>
        </nav>

        <section class="data-card" id="finance-panel">
            <div class="ws-loading">Đang tải dữ liệu tài chính…</div>
        </section>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('assets/workspace.js') }}?v={{ filemtime(public_path('assets/workspace.js')) }}" defer></script>
@endpush
