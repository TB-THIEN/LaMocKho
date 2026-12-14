@extends('layouts.app')

@section('title', 'Không gian kỹ thuật · Là Mộc')
@section('page_class', 'workspace-page')

@section('content')
    <div id="pdm-root" class="workspace-root">
        <div class="page-head">
            <div class="page-head-copy">
                <div class="page-kicker"><span>Hồ sơ kỹ thuật</span></div>
                <h1>Không gian kỹ thuật</h1>
                <p>Quản lý phiên bản, cấu tạo, BOM và định mức công theo vòng đời Nháp → Chờ duyệt → Đã duyệt.</p>
            </div>
            <div class="page-actions">
                <a class="btn btn-ghost btn-data-table" href="{{ route('module', ['module' => 'san-pham', 'resource' => 'phien-ban']) }}">Bảng dữ liệu</a>
                <button class="btn btn-primary" type="button" id="pdm-create">Tạo phiên bản</button>
            </div>
        </div>

        <div class="ws-stats" id="pdm-stats"></div>

        <div class="ws-layout">
            <section class="data-card ws-side">
                <div class="ws-side-head">
                    <strong>Phiên bản kỹ thuật</strong>
                    <span class="muted" id="pdm-count">—</span>
                </div>
                <div class="ws-toolbar">
                    <input type="search" id="pdm-search" placeholder="Tìm mã, sản phẩm, biến thể…" autocomplete="off">
                    <select id="pdm-status" aria-label="Lọc trạng thái">
                        <option value="">Tất cả trạng thái</option>
                        <option value="NHAP">Nháp</option>
                        <option value="CHO_DUYET">Chờ duyệt</option>
                        <option value="DA_DUYET">Đã duyệt</option>
                        <option value="TU_CHOI">Từ chối</option>
                    </select>
                    <button class="btn btn-sm btn-refresh" type="button" id="pdm-refresh">@include('partials.icon', ['name' => 'refresh']) Làm mới</button>
                </div>
                <div class="ws-cards" id="pdm-version-list">
                    <div class="ws-loading">Đang tải…</div>
                </div>
            </section>

            <section class="data-card ws-main" id="pdm-detail">
                <div class="ws-empty">
                    <div class="empty-illustration">@include('partials.icon', ['name' => 'layers'])</div>
                    <h3>Chọn một phiên bản</h3>
                    <p>Chọn phiên bản bên trái để xem cấu tạo, BOM, định mức công và chi phí.</p>
                </div>
            </section>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('assets/workspace.js') }}?v={{ filemtime(public_path('assets/workspace.js')) }}" defer></script>
@endpush
