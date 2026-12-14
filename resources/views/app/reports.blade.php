@extends('layouts.app')

@section('title', 'Báo cáo & phân tích · Là Mộc')
@section('page_class', 'reports-page')

@section('content')
    <div id="reports-root">
        <div class="page-head">
            <div class="page-head-copy">
                <div class="page-kicker"><span>Tổng quan</span></div>
                <h1>Báo cáo &amp; phân tích</h1>
                <p>Đối chiếu chi phí, năng suất, tồn kho và giá trị bàn giao theo lệnh sản xuất.</p>
            </div>
            <div class="page-actions">
                <button class="btn btn-outline" type="button" id="report-export">
                    @include('partials.icon', ['name' => 'download']) Xuất CSV
                </button>
            </div>
        </div>

        <div class="report-layout">
            <aside class="report-menu" aria-label="Danh sách báo cáo">
                @foreach($reports as $index => $report)
                    <button class="report-item {{ $index === 0 ? 'is-active' : '' }}" type="button"
                            data-report="{{ $report['key'] }}">
                        <span class="report-index">{{ str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) }}</span>
                        <span><b>{{ $report['title'] }}</b><small>{{ $report['desc'] }}</small></span>
                    </button>
                @endforeach
            </aside>

            <section class="panel report-panel">
                <header class="report-head">
                    <div>
                        <span class="eyebrow">Báo cáo vận hành</span>
                        <h2 id="report-title">Đang tải…</h2>
                        <p id="report-desc"></p>
                    </div>
                    <div class="report-head-tools">
                        <div class="report-controls">
                            <label class="mini-field">
                                <span>Từ ngày</span>
                                <input type="date" id="report-from">
                            </label>
                            <label class="mini-field">
                                <span>Đến ngày</span>
                                <input type="date" id="report-to">
                            </label>
                            <button class="btn btn-primary btn-sm" type="button" id="report-refresh">Xem</button>
                        </div>
                        <div class="report-quickbar">
                            <span class="quickbar-label">Lọc nhanh</span>
                            <label class="mini-field">
                                <span>Tháng</span>
                                <select id="report-month">
                                    <option value="">Tất cả</option>
                                    @for($month = 1; $month <= 12; $month++)
                                        <option value="{{ $month }}">Tháng {{ $month }}</option>
                                    @endfor
                                </select>
                            </label>
                            <label class="mini-field">
                                <span>Quý</span>
                                <select id="report-quarter">
                                    <option value="">Tất cả</option>
                                    @for($quarter = 1; $quarter <= 4; $quarter++)
                                        <option value="{{ $quarter }}">Quý {{ $quarter }}</option>
                                    @endfor
                                </select>
                            </label>
                            <label class="mini-field">
                                <span>Năm</span>
                                <select id="report-year">
                                    <option value="">Tất cả</option>
                                </select>
                            </label>
                        </div>
                        <button class="btn btn-sm btn-refresh" type="button" id="report-reload">@include('partials.icon', ['name' => 'refresh']) Làm mới</button>
                    </div>
                </header>

                <div class="report-body">
                    <div class="table-wrap" id="report-table-wrap">
                        <table class="data-table" id="report-table">
                            <thead><tr id="report-head"></tr></thead>
                            <tbody id="report-body"></tbody>
                            <tfoot id="report-foot"></tfoot>
                        </table>
                        <div class="table-loading" id="report-loading">
                            <span></span><span></span><span></span><span></span>
                        </div>
                        <div class="empty-state" id="report-empty" hidden>
                            <div class="empty-illustration">@include('partials.icon', ['name' => 'chart'])</div>
                            <h3>Chưa có số liệu cho báo cáo này</h3>
                            <p>Dữ liệu sẽ xuất hiện khi xưởng phát sinh đơn hàng, lệnh và chi phí.</p>
                        </div>
                    </div>
                    <div class="report-note" id="report-note"></div>
                </div>
            </section>
        </div>
    </div>
@endsection
