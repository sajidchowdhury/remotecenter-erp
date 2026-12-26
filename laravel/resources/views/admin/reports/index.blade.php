@extends('layouts.admin')

@php
    $accentColors = [
        'sales'     => ['bg' => '#2563eb', 'soft' => 'primary',   'text' => 'primary'],
        'purchase'  => ['bg' => '#f59e0b', 'soft' => 'warning',    'text' => 'warning text-dark'],
        'inventory' => ['bg' => '#14b8a6', 'soft' => 'info',       'text' => 'info text-dark'],
        'finance'   => ['bg' => '#6366f1', 'soft' => 'indigo',     'text' => 'primary'],
        'ops'       => ['bg' => '#64748b', 'soft' => 'secondary',  'text' => 'secondary'],
    ];
    $accentMap = [
        'sales'     => '#2563eb',
        'purchase'  => '#f59e0b',
        'inventory' => '#14b8a6',
        'finance'   => '#6366f1',
        'ops'       => '#64748b',
    ];
@endphp

@section('content')
<div class="container-fluid py-2">

    {{-- Hero header --}}
    <header class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 p-3 rounded-3 text-white" style="background:linear-gradient(135deg,#1e293b,#475569);">
        <div>
            <h1 class="h3 mb-1">
                <i class="fas fa-chart-pie me-2"></i> Reports
            </h1>
            <p class="mb-0 opacity-75">Financial &amp; operational reports — branch-wise &amp; fiscal-year controlled.</p>
        </div>
        <div class="d-flex flex-wrap gap-1">
            <a href="{{ route('admin.reconciliation.index') }}" class="btn btn-light btn-sm">
                <i class="fas fa-scale-balanced me-1"></i> GL Reconciliation
            </a>
        </div>
    </header>

    {{-- Report search — client-side filter over every card on this page.
         "/" focuses it (capture-phase handler below wins over the sidebar
         palette's bubble-phase "/" shortcut); Esc clears. --}}
    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <div class="position-relative flex-grow-1" style="max-width:520px;">
            <i class="fas fa-magnifying-glass position-absolute text-muted"
               style="left:12px;top:50%;transform:translateY(-50%);" aria-hidden="true"></i>
            <input type="search" id="reportSearchInput" class="form-control ps-4"
                   aria-label="Search reports" role="searchbox"
                   placeholder="Search reports by name, keyword or tag…  ( / )"
                   autocomplete="off" spellcheck="false">
        </div>
        <span id="reportSearchMeta" class="badge bg-light text-dark border" aria-live="polite"></span>
        <button type="button" id="reportSearchClear" class="btn btn-sm btn-outline-secondary d-none">
            <i class="fas fa-xmark me-1"></i> Clear
        </button>
    </div>

    {{-- Featured reports --}}
    @if (!empty($featured))
    <div class="mb-4 report-featured-block">
        <h2 class="h6 text-uppercase text-muted mb-2"><i class="fas fa-star me-1"></i> Featured reports</h2>
        <div class="row g-3">
            @foreach ($featured as $r)
                @php
                    $params = \App\Helpers\ReportsCatalog::buildRunParams($r, 'mtd');
                    $searchable = strtolower($r['title'].' '.($r['tagline'] ?? '').' '.implode(' ', $r['tags'] ?? []).' '.($r['category_label'] ?? ''));
                @endphp
                <div class="col-md-6 col-xl-3 report-card-col" data-search="{{ $searchable }}" data-report-id="{{ $r['id'] }}">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-body">
                            <div class="d-flex align-items-start mb-2">
                                <span class="rounded-3 d-flex align-items-center justify-content-center text-white flex-shrink-0"
                                      style="width:42px;height:42px;background:{{ $accentMap[$r['category_accent'] ?? 'finance'] }};">
                                    <i class="fas {{ $r['icon'] }}"></i>
                                </span>
                                <div class="ms-2">
                                    <div class="fw-semibold">{{ $r['title'] }}</div>
                                    <small class="text-muted">{{ $r['tagline'] }}</small>
                                </div>
                            </div>
                            <div class="mb-2">
                                @foreach (($r['tags'] ?? []) as $tag)
                                    <span class="badge bg-light text-dark border me-1">{{ $tag }}</span>
                                @endforeach
                            </div>
                        </div>
                        <div class="card-footer bg-white border-0 pt-0">
                            <a href="{{ route($r['route'], $params) }}" class="btn btn-outline-primary btn-sm w-100">
                                <i class="fas fa-play me-1"></i> Run report
                            </a>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
    @endif

    {{-- Category sections --}}
    @foreach ($categories as $cat)
        @php $accent = $accentMap[$cat['accent']] ?? '#64748b'; @endphp
        <div class="card border-0 shadow-sm mb-4 report-category-card">
            <div class="card-header bg-white d-flex align-items-center gap-2 py-2">
                <span class="rounded-3 d-flex align-items-center justify-content-center text-white"
                      style="width:38px;height:38px;background:{{ $accent }};">
                    <i class="fas {{ $cat['icon'] }}"></i>
                </span>
                <div class="flex-grow-1">
                    <div class="fw-semibold">{{ $cat['label'] }}</div>
                    <small class="text-muted">{{ $cat['tagline'] }}</small>
                </div>
                <span class="badge bg-light text-dark border">{{ count($cat['reports']) }} reports</span>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    @foreach ($cat['reports'] as $r)
                        @php
                            $params = \App\Helpers\ReportsCatalog::buildRunParams($r, 'mtd');
                            $searchable = strtolower($r['title'].' '.($r['tagline'] ?? '').' '.implode(' ', $r['tags'] ?? []).' '.$cat['label']);
                        @endphp
                        <div class="col-md-6 col-xl-4 report-card-col" data-search="{{ $searchable }}" data-report-id="{{ $r['id'] }}">
                            <div class="card border h-100" style="border-color:#e9ecef;">
                                <div class="card-body d-flex flex-column">
                                    <div class="d-flex align-items-start mb-2">
                                        <span class="rounded-3 d-flex align-items-center justify-content-center text-white flex-shrink-0"
                                              style="width:36px;height:36px;background:{{ $accent }};">
                                            <i class="fas {{ $r['icon'] }}"></i>
                                        </span>
                                        <div class="ms-2 flex-grow-1">
                                            <div class="fw-semibold small">{{ $r['title'] }}</div>
                                            <small class="text-muted" style="font-size:.78rem;">{{ $r['tagline'] }}</small>
                                        </div>
                                    </div>
                                    <div class="mb-2">
                                        @foreach (($r['tags'] ?? []) as $tag)
                                            <span class="badge bg-light text-secondary border me-1" style="font-size:.68rem;">{{ $tag }}</span>
                                        @endforeach
                                    </div>
                                    <div class="mt-auto">
                                        <a href="{{ route($r['route'], $params) }}" class="btn btn-sm btn-outline-secondary w-100">
                                            <i class="fas fa-play me-1"></i> Run report
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    @endforeach

    {{-- No-match state (shown by the search script below) --}}
    <div id="reportSearchEmpty" class="text-center text-muted py-5 d-none">
        <i class="fas fa-face-meh fa-2x mb-2"></i>
        <div class="fw-semibold">No reports match "<span id="reportSearchEmptyQuery"></span>"</div>
        <div class="small">Try a shorter keyword — e.g. stock, ledger, due, audit, margin.</div>
    </div>

</div>

<script>
    // Reports hub search — pure client-side filter over every report card on
    // this page (featured + all category sections). Multi-token AND match
    // against title + tagline + tags + category label (data-search attrs).
    (function () {
        'use strict';
        var input = document.getElementById('reportSearchInput');
        if (!input) return;

        var cols = Array.prototype.slice.call(document.querySelectorAll('.report-card-col'));
        var meta = document.getElementById('reportSearchMeta');
        var clearBtn = document.getElementById('reportSearchClear');
        var emptyBox = document.getElementById('reportSearchEmpty');
        var emptyQuery = document.getElementById('reportSearchEmptyQuery');
        // Featured cards duplicate category cards — count UNIQUE reports.
        var totalReports = {{ count(\App\Helpers\ReportsCatalog::all()) }};

        function isEditable(el) {
            if (!el) return false;
            var tag = (el.tagName || '').toLowerCase();
            return tag === 'input' || tag === 'textarea' || tag === 'select' || el.isContentEditable;
        }

        function apply() {
            var tokens = input.value.trim().toLowerCase().split(/\s+/).filter(Boolean);
            var visibleIds = {};

            cols.forEach(function (col) {
                var hay = col.getAttribute('data-search') || '';
                var hit = !tokens.length || tokens.every(function (t) { return hay.indexOf(t) !== -1; });
                col.classList.toggle('d-none', !hit);
                if (hit && col.dataset.reportId) visibleIds[col.dataset.reportId] = 1;
            });
            var shown = Object.keys(visibleIds).length;

            // Hide the featured row / category cards left with zero visible reports.
            document.querySelectorAll('.report-category-card, .report-featured-block').forEach(function (block) {
                var visible = block.querySelectorAll('.report-card-col:not(.d-none)').length;
                block.classList.toggle('d-none', tokens.length > 0 && visible === 0);
            });

            if (meta) meta.textContent = tokens.length
                ? (shown + ' of ' + totalReports + ' reports')
                : (totalReports + ' reports');
            if (clearBtn) clearBtn.classList.toggle('d-none', tokens.length === 0);
            if (emptyBox) {
                emptyBox.classList.toggle('d-none', !(tokens.length && shown === 0));
                if (emptyQuery) emptyQuery.textContent = input.value.trim();
            }
        }

        input.addEventListener('input', apply);
        if (clearBtn) clearBtn.addEventListener('click', function () {
            input.value = '';
            apply();
            input.focus();
        });

        // "/" focuses this page's search. Capture phase + stopImmediatePropagation
        // so the sidebar palette's global "/" handler (bubble phase on document)
        // never also fires. Esc clears when the box has focus.
        document.addEventListener('keydown', function (e) {
            if (e.key === '/' && !isEditable(document.activeElement)) {
                e.preventDefault();
                e.stopImmediatePropagation();
                input.focus();
                input.select();
            } else if (e.key === 'Escape' && document.activeElement === input) {
                input.value = '';
                apply();
                input.blur();
            }
        }, true);

        // Initial count badge.
        apply();
    })();
</script>
@endsection
