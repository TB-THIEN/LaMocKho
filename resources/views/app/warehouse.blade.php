@extends('layouts.app')

@section('title', 'Điều hành kho · Là Mộc')
@section('page_class', 'workspace-page')

@section('content')
    <div id="warehouse-root" class="workspace-root">
        <div class="page-head">
            <div class="page-head-copy">
                <div class="page-kicker"><span>Kho & vật tư</span></div>
                <h1>Điều hành kho theo lô</h1>
                <p>Tồn khả dụng = tồn thực tế − đang giữ; mọi xuất, trả, điều chỉnh đều để lại dấu vết giao dịch.</p>
            </div>
            <div class="page-actions">
                <a class="btn btn-ghost btn-data-table" href="{{ route('module', ['module' => 'kho-vat-tu', 'resource' => 'lo-vat-tu']) }}">Bảng dữ liệu</a>
                <button class="btn btn-outline" type="button" id="wh-stocktake">Kiểm kê</button>
                <button class="btn btn-primary" type="button" id="wh-receive">Nhập kho</button>
            </div>
        </div>

        <div class="ws-stats" id="wh-stats"></div>

        <nav class="tabs ws-tabs" id="wh-tabs">
            <button type="button" class="tab is-active" data-tab="summary">Tồn & khả dụng</button>
            <button type="button" class="tab" data-tab="lots">Lô vật tư</button>
            <button type="button" class="tab" data-tab="holds">Giữ vật tư</button>
            <button type="button" class="tab" data-tab="stocktakes">Kiểm kê</button>
            <button type="button" class="tab" data-tab="transactions">Giao dịch</button>
        </nav>

        <section class="data-card" id="wh-panel">
            <div class="ws-loading">Đang tải dữ liệu kho…</div>
        </section>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('assets/workspace.js') }}?v={{ filemtime(public_path('assets/workspace.js')) }}" defer></script>
@endpush
