@extends('layouts.app')

@section('title', $resource['label'].' · '.$module['title'].' · Là Mộc')
@section('page_class', 'module-page')

@section('content')
    <div id="resource-root" data-resource="{{ $activeResource }}" data-module="{{ $moduleKey }}">
        <div class="page-head">
            <div class="page-head-copy">
                <div class="page-kicker">
                    @unless($moduleKey === 'san-pham')
                        <span class="code-chip">{{ $resource['code'] ?? 'F--' }}</span>
                    @endunless
                    <span>{{ $module['title'] }}</span>
                </div>
                <h1>{{ $resource['label'] }}</h1>
                <p>{{ $resource['desc'] ?? '' }}</p>
            </div>
            <div class="page-actions">
                @if(! empty($module['workspace']) && Route::has($module['workspace']['route']))
                    <a class="btn btn-outline" href="{{ route($module['workspace']['route']) }}">
                        @include('partials.icon', ['name' => 'layers'])
                        <span>{{ $module['workspace']['label'] }}</span>
                    </a>
                @endif
                <div id="resource-actions" class="action-cluster"></div>
            </div>
        </div>

        <nav class="tabs" aria-label="Bảng dữ liệu trong phân hệ">
            @foreach($module['resources'] as $resourceKey)
                @php
                    $tab = \App\Support\Lamoc::resource($resourceKey);
                @endphp
                @if($tab)
                    <a class="tab {{ $resourceKey === $activeResource ? 'is-active' : '' }}"
                       href="{{ route('module', ['module' => $moduleKey, 'resource' => $resourceKey]) }}">
                        <span>{{ $tab['label'] }}</span>
                        @unless($moduleKey === 'san-pham')
                            <small>{{ $tab['code'] ?? '' }}</small>
                        @endunless
                    </a>
                @endif
            @endforeach
        </nav>

        <section class="data-card">
            <div class="data-toolbar" id="resource-toolbar">
                <div class="toolbar-search">
                    <span class="search-icon">@include('partials.icon', ['name' => 'search'])</span>
                    <input type="search" id="resource-search" placeholder="Tìm nhanh…" autocomplete="off" aria-label="Tìm nhanh">
                </div>
                <div class="toolbar-filters" id="resource-filters"></div>
                <div class="toolbar-extra" id="resource-extra"></div>
            </div>

            <div class="table-wrap" id="resource-table-wrap">
                <table class="data-table" id="resource-table">
                    <thead><tr id="resource-head"></tr></thead>
                    <tbody id="resource-body"></tbody>
                </table>

                <div class="table-loading" id="resource-loading">
                    <span></span><span></span><span></span><span></span><span></span>
                </div>

                <div class="empty-state" id="resource-empty" hidden>
                    <div class="empty-illustration">@include('partials.icon', ['name' => 'wood'])</div>
                    <h3>Chưa có dữ liệu phù hợp</h3>
                    <p>Thử xóa bộ lọc hoặc thêm bản ghi đầu tiên cho bảng này.</p>
                    <div id="resource-empty-actions"></div>
                </div>
            </div>

            <div class="data-foot">
                <div class="table-summary" id="resource-summary">Đang tải dữ liệu…</div>
                <div class="pagination" id="resource-pagination"></div>
            </div>
        </section>
    </div>
@endsection
