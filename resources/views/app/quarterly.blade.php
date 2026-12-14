@extends('layouts.app')

@section('title', 'Bù trừ lợi nhuận theo quý · Là Mộc')
@section('page_class', 'workspace-page')

@section('content')
    <div id="quarterly-root" class="workspace-root">
        <div class="page-head">
            <div class="page-head-copy">
                <div class="page-kicker"><span>Nhóm 04</span></div>
                <h1>Bù trừ lợi nhuận theo quý</h1>
                <p>Quý là kỳ kiểm soát mục tiêu 12–15%. Biên quý tính gia quyền trên tổng lợi nhuận / tổng doanh thu, không lấy trung bình cộng các tháng. Dự báo tách khỏi thực hiện; tiền cọc là dòng tiền, không phải doanh thu.</p>
            </div>
            <div class="page-actions">
                <a class="btn btn-ghost btn-data-table" href="{{ route('module', ['module' => 'loi-nhuan-quy', 'resource' => 'quy-ky']) }}">Bảng dữ liệu</a>
            </div>
        </div>

        <nav class="tabs ws-tabs" id="quarterly-tabs">
            <button type="button" class="tab is-active" data-tab="periods">Kỳ quý</button>
            <button type="button" class="tab" data-tab="analysis">Kiểm soát quý</button>
            <button type="button" class="tab" data-tab="results">Kết quả thực hiện</button>
            <button type="button" class="tab" data-tab="forecasts">Dự báo</button>
            <button type="button" class="tab" data-tab="scenarios">Kịch bản</button>
        </nav>

        <section class="data-card" id="quarterly-panel">
            <div class="ws-loading">Đang tải dữ liệu quý…</div>
        </section>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('assets/workspace.js') }}?v={{ filemtime(public_path('assets/workspace.js')) }}" defer></script>
@endpush
