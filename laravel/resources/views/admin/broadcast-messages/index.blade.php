@extends('layouts.admin')

@push('head_meta')
<style>
    /* Broadcast Messages admin — scoped, self-contained styles.
       Mirrors the notification-rules page conventions (Bootstrap 5
       cards/badges + small custom touches). */
    #broadcast-page .stat-icon {
        width: 48px; height: 48px; border-radius: 0.75rem;
        display: flex; align-items: center; justify-content: center;
        color: #fff; font-size: 1.05rem; flex-shrink: 0;
    }
    #broadcast-page .msg-type-dot {
        width: 8px; height: 8px; border-radius: 50%;
        display: inline-block; flex-shrink: 0;
    }
    #broadcast-page .status-live-dot {
        width: 7px; height: 7px; border-radius: 50%;
        background: #10b981; display: inline-block;
        animation: bcastPulse 1.6s ease-in-out infinite;
    }
    @keyframes bcastPulse {
        0%, 100% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.5); }
        50%      { box-shadow: 0 0 0 4px rgba(16, 185, 129, 0); }
    }
    #broadcast-page .preview-hint {
        font-size: 0.72rem; color: #94a3b8;
        display: flex; align-items: center; gap: 6px; margin-bottom: 0.5rem;
    }
    /* Character counter turns amber near the 300 limit. */
    #msgCount.near-limit { color: #d97706; font-weight: 700; }
</style>
@endpush

@section('content')
@php
    // Draft (create form or edit form) drives the LIVE preview item.
    $draftMessage = old('message', $editing?->message ?? '');
    $draftType    = old('type', $editing?->type ?? 'announcement');

    // Saved, currently-visible messages + the draft = what the preview shows.
    $savedTicker = \App\Models\BroadcastMessage::tickerMessages();
    $previewItems = [];
    if (trim((string) $draftMessage) !== '') {
        $previewItems[] = ['id' => 0, 'message' => $draftMessage, 'type' => $draftType, 'draft' => true];
    }
    foreach ($savedTicker as $rcT) {
        $previewItems[] = $rcT;
    }
    if (empty($previewItems)) {
        $previewItems = [['id' => 0, 'message' => 'Type a message on the left — this bar is exactly how every user will see it scrolling under their top nav.', 'type' => 'announcement', 'draft' => true]];
    }

    $typeBadge = [
        'announcement' => 'bg-warning-subtle text-warning-emphasis',
        'info'         => 'bg-info-subtle text-info-emphasis',
        'success'      => 'bg-success-subtle text-success-emphasis',
        'warning'      => 'bg-warning-subtle text-warning-emphasis',
        'danger'       => 'bg-danger-subtle text-danger-emphasis',
    ];
    $statusBadge = [
        'live'      => 'bg-success-subtle text-success-emphasis',
        'scheduled' => 'bg-info-subtle text-info-emphasis',
        'expired'   => 'bg-secondary-subtle text-secondary-emphasis',
        'paused'    => 'bg-warning-subtle text-warning-emphasis',
    ];
    $statusLabel = [
        'live'      => 'Live now',
        'scheduled' => 'Scheduled',
        'expired'   => 'Expired',
        'paused'    => 'Paused',
    ];
@endphp

<div class="container-fluid py-2" id="broadcast-page">

    {{-- =================== HERO HEADER =================== --}}
    <header class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 p-3 rounded-3 text-white"
            style="background: linear-gradient(135deg,#b91c1c,#f43f5e);">
        <div>
            <h1 class="h4 mb-1"><i class="fas fa-bullhorn me-2"></i>{{ $title }}</h1>
            <p class="mb-0 small opacity-75">
                Publish scrolling notices that <strong>every user sees automatically</strong> under their top nav — no button, no click-to-open. Multiple messages scroll in one continuous loop; pause-on-hover lets people read.
            </p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="{{ route('dashboard') }}" class="btn btn-outline-light btn-sm">
                <i class="fas fa-gauge-high me-1"></i> View dashboard
            </a>
        </div>
    </header>

    {{-- =================== FLASH MESSAGES =================== --}}
    @if (session('success'))
        <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm d-flex align-items-center" role="alert">
            <i class="fas fa-circle-check me-2"></i>
            <div>{{ session('success') }}</div>
            <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm" role="alert">
            <div class="fw-semibold mb-1"><i class="fas fa-triangle-exclamation me-2"></i>Please fix the following:</div>
            <ul class="mb-0 ps-3">
                @foreach ($errors->all() as $rcErr)
                    <li>{{ $rcErr }}</li>
                @endforeach
            </ul>
            <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    {{-- =================== STAT CARDS (4) =================== --}}
    <div class="row g-3 mb-3">
        <div class="col-sm-6 col-lg-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body d-flex align-items-center">
                    <div class="stat-icon me-3" style="background:#6366f1;"><i class="fas fa-list"></i></div>
                    <div>
                        <div class="h4 mb-0">{{ number_format((int) $stats['total']) }}</div>
                        <div class="text-muted small">Total messages</div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body d-flex align-items-center">
                    <div class="stat-icon me-3" style="background:#10b981;"><i class="fas fa-tower-broadcast"></i></div>
                    <div>
                        <div class="h4 mb-0">{{ number_format((int) $stats['live']) }}</div>
                        <div class="text-muted small">Live on the ticker</div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body d-flex align-items-center">
                    <div class="stat-icon me-3" style="background:#0ea5e9;"><i class="fas fa-clock"></i></div>
                    <div>
                        <div class="h4 mb-0">{{ number_format((int) $stats['scheduled']) }}</div>
                        <div class="text-muted small">Scheduled</div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body d-flex align-items-center">
                    <div class="stat-icon me-3" style="background:#f59e0b;"><i class="fas fa-pause"></i></div>
                    <div>
                        <div class="h4 mb-0">{{ number_format((int) $stats['paused']) }}</div>
                        <div class="text-muted small">Paused</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3">
        {{-- =================== LEFT: FORM + LIVE PREVIEW =================== --}}
        <div class="col-lg-5">
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-white d-flex align-items-center py-3">
                    <strong>
                        @if ($editing)
                            <i class="fas fa-pen me-2 text-danger"></i>Edit message #{{ $editing->id }}
                        @else
                            <i class="fas fa-paper-plane me-2 text-danger"></i>Publish a message
                        @endif
                    </strong>
                    @if ($editing)
                        <a href="{{ route('admin.broadcast-messages.index') }}" class="btn btn-sm btn-link ms-auto text-decoration-none">New message instead</a>
                    @endif
                </div>
                <div class="card-body">
                    <form method="POST"
                          action="{{ $editing ? route('admin.broadcast-messages.update', $editing->id) : route('admin.broadcast-messages.store') }}">
                        @csrf

                        <label class="form-label small fw-semibold mb-1" for="msgInput">Message <span class="text-danger">*</span></label>
                        <textarea name="message" id="msgInput" class="form-control" rows="3" maxlength="300" required
                                  placeholder="e.g. Month-end closing: submit all pending bills by 30 Dec.">{{ $draftMessage }}</textarea>
                        <div class="d-flex justify-content-between align-items-center mt-1 mb-3">
                            <small class="text-muted">Keep it short — it scrolls across the screen. Max 300 characters.</small>
                            <small class="text-muted"><span id="msgCount">{{ mb_strlen((string) $draftMessage) }}</span>/300</small>
                        </div>

                        <div class="row g-2">
                            <div class="col-sm-6">
                                <label class="form-label small fw-semibold mb-1" for="msgType">Type</label>
                                <select name="type" id="msgType" class="form-select">
                                    @foreach ($types as $rcKey => $rcMeta)
                                        <option value="{{ $rcKey }}" @selected(old('type', $draftType) === $rcKey)>{{ $rcMeta['label'] }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-sm-6">
                                <label class="form-label small fw-semibold mb-1" for="msgBranch">Audience</label>
                                <select name="branch_id" id="msgBranch" class="form-select">
                                    <option value="">All branches — everyone</option>
                                    @foreach ($branches as $rcBranch)
                                        <option value="{{ $rcBranch->id }}" @selected((string) old('branch_id', $editing?->branch_id) === (string) $rcBranch->id)>
                                            {{ $rcBranch->branch_name }} ({{ $rcBranch->branch_code }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div class="row g-2 mt-0">
                            <div class="col-sm-6">
                                <label class="form-label small fw-semibold mb-1" for="msgStarts">Starts at (optional)</label>
                                <input type="datetime-local" name="starts_at" id="msgStarts" class="form-control"
                                       value="{{ old('starts_at', $editing?->starts_at?->format('Y-m-d\\TH:i')) }}">
                            </div>
                            <div class="col-sm-6">
                                <label class="form-label small fw-semibold mb-1" for="msgEnds">Ends at (optional)</label>
                                <input type="datetime-local" name="ends_at" id="msgEnds" class="form-control"
                                       value="{{ old('ends_at', $editing?->ends_at?->format('Y-m-d\\TH:i')) }}">
                            </div>
                        </div>
                        <small class="text-muted d-block mb-3">Leave both empty to start immediately and run until paused. Scheduled messages appear on the ticker automatically.</small>

                        <div class="row g-2 align-items-end">
                            <div class="col-4">
                                <label class="form-label small fw-semibold mb-1" for="msgOrder">Sort order</label>
                                <input type="number" name="sort_order" id="msgOrder" class="form-control" min="0" max="999"
                                       value="{{ old('sort_order', $editing?->sort_order ?? 0) }}">
                            </div>
                            <div class="col-8">
                                <div class="form-check form-switch mt-3">
                                    <input type="hidden" name="is_active" value="0">
                                    <input class="form-check-input" type="checkbox" role="switch" id="msgActive"
                                           name="is_active" value="1" @checked(old('is_active', $editing?->is_active ?? true))>
                                    <label class="form-check-label small fw-semibold" for="msgActive">Active (visible on the ticker)</label>
                                </div>
                            </div>
                        </div>

                        <div class="d-flex gap-2 mt-3">
                            <button type="submit" class="btn text-white" style="background:linear-gradient(135deg,#dc2626,#f43f5e);">
                                <i class="fas fa-{{ $editing ? 'floppy-disk' : 'paper-plane' }} me-1"></i>
                                {{ $editing ? 'Save changes' : 'Publish message' }}
                            </button>
                            @if ($editing)
                                <a href="{{ route('admin.broadcast-messages.index') }}" class="btn btn-outline-secondary">Cancel</a>
                            @endif
                        </div>
                    </form>
                </div>
            </div>

            {{-- =================== LIVE PREVIEW =================== --}}
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white d-flex align-items-center py-3">
                    <strong><i class="fas fa-eye me-2 text-danger"></i>Live preview</strong>
                </div>
                <div class="card-body">
                    <p class="preview-hint">
                        <i class="fas fa-circle-info"></i>
                        @if ($editing)
                            Shows your saved messages plus this draft — pause-on-hover works here too.
                        @else
                            The scrolling bar your users will see, plus your draft as the first item.
                        @endif
                    </p>
                    <x-erp.message-ticker :preview-messages="$previewItems" :preview="true" />
                </div>
            </div>
        </div>

        {{-- =================== RIGHT: MESSAGE LIST =================== --}}
        <div class="col-lg-7">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white d-flex align-items-center py-3">
                    <strong><i class="fas fa-layer-group me-2 text-danger"></i>All messages</strong>
                    <span class="badge rounded-pill bg-light text-dark border ms-2">{{ $messages->count() }}</span>
                </div>
                <div class="card-body">
                    @if ($messages->isEmpty())
                        <div class="text-center text-muted py-5">
                            <i class="fas fa-bullhorn fa-2x mb-3 d-block opacity-50"></i>
                            No broadcast messages yet — publish your first one from the form.
                        </div>
                    @else
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th style="min-width:220px;">Message</th>
                                        <th>Type</th>
                                        <th>Audience</th>
                                        <th>Schedule</th>
                                        <th>Status</th>
                                        <th class="text-end">Order</th>
                                        <th class="text-end">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($messages as $rcMsg)
                                        @php
                                            $rcStatus = $rcMsg->statusKey();
                                        @endphp
                                        <tr @class(['table-warning' => $editing?->id === $rcMsg->id])>
                                            <td>
                                                <div class="fw-semibold text-body" title="{{ $rcMsg->message }}">{{ \Str::limit($rcMsg->message, 90) }}</div>
                                                <small class="text-muted">
                                                    <i class="far fa-clock me-1"></i>{{ $rcMsg->created_at?->format('d M Y, H:i') }}
                                                    @if ($rcMsg->creator)
                                                        · by {{ $rcMsg->creator->username }}
                                                    @endif
                                                </small>
                                            </td>
                                            <td>
                                                <span class="badge {{ $typeBadge[$rcMsg->type] ?? 'bg-light text-dark' }} d-inline-flex align-items-center gap-1">
                                                    <span class="msg-type-dot" style="background: {{ \App\Models\BroadcastMessage::typeDot($rcMsg->type) }};"></span>
                                                    {{ \App\Models\BroadcastMessage::typeLabel($rcMsg->type) }}
                                                </span>
                                            </td>
                                            <td>
                                                @if ($rcMsg->branch)
                                                    <span class="badge bg-light text-dark border">{{ $rcMsg->branch->branch_name }}</span>
                                                @else
                                                    <span class="badge bg-dark bg-opacity-75">All branches</span>
                                                @endif
                                            </td>
                                            <td class="small text-muted" style="white-space:nowrap;">
                                                {{ $rcMsg->starts_at?->format('d M H:i') ?? 'Now' }}
                                                <i class="fas fa-arrow-right mx-1" style="font-size:0.6rem;"></i>
                                                {{ $rcMsg->ends_at?->format('d M H:i') ?? 'No end' }}
                                            </td>
                                            <td>
                                                <span class="badge rounded-pill {{ $statusBadge[$rcStatus] ?? 'bg-light text-dark' }} d-inline-flex align-items-center gap-1">
                                                    @if ($rcStatus === 'live')<span class="status-live-dot"></span>@endif
                                                    {{ $statusLabel[$rcStatus] ?? $rcStatus }}
                                                </span>
                                            </td>
                                            <td class="text-end text-muted">{{ $rcMsg->sort_order }}</td>
                                            <td class="text-end">
                                                <div class="btn-group btn-group-sm">
                                                    <form method="POST" action="{{ route('admin.broadcast-messages.toggle', $rcMsg->id) }}" class="d-inline">
                                                        @csrf
                                                        <button type="submit" class="btn btn-outline-{{ $rcMsg->is_active ? 'warning' : 'success' }}"
                                                                title="{{ $rcMsg->is_active ? 'Pause (hide from the ticker)' : 'Resume (show on the ticker)' }}">
                                                            <i class="fas fa-{{ $rcMsg->is_active ? 'pause' : 'play' }}"></i>
                                                        </button>
                                                    </form>
                                                    <a href="{{ route('admin.broadcast-messages.edit', $rcMsg->id) }}"
                                                       class="btn btn-outline-secondary" title="Edit">
                                                        <i class="fas fa-pen"></i>
                                                    </a>
                                                    <button type="button"
                                                            class="btn btn-outline-danger btn-delete-msg"
                                                            data-name="{{ \Str::limit($rcMsg->message, 60) }}"
                                                            data-url="{{ route('admin.broadcast-messages.destroy', $rcMsg->id) }}"
                                                            title="Delete">
                                                        <i class="fas fa-trash"></i>
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    (function () {
        var msgInput = document.getElementById('msgInput');
        var msgCount = document.getElementById('msgCount');
        var msgType  = document.getElementById('msgType');
        if (!msgInput) return;

        // ── Character counter (amber near the 300 limit) ──
        function updateCount() {
            var len = msgInput.value.length;
            msgCount.textContent = len;
            msgCount.classList.toggle('near-limit', len > 260);
        }
        msgInput.addEventListener('input', updateCount);
        updateCount();

        // ── Live draft preview: the ticker component marks draft items
        //    with .rc-msg-draft; typing updates EVERY copy (both loop
        //    halves) so the seamless loop stays in sync. ──
        var typeMeta = @json(\App\Models\BroadcastMessage::TYPES);

        function updateDraftPreview() {
            var txt = msgInput.value.trim() || 'Your message will appear here — start typing…';
            var meta = typeMeta[msgType.value] || typeMeta['announcement'];
            document.querySelectorAll('.rc-msg-draft').forEach(function (item) {
                var textEl = item.querySelector('.rc-msg-text');
                if (textEl) textEl.textContent = txt;
                var dotEl = item.querySelector('.rc-msg-dot');
                if (dotEl) {
                    dotEl.style.background = meta.dot;
                    dotEl.style.boxShadow = '0 0 6px ' + meta.dot;
                }
                var iconEl = item.querySelector('.rc-msg-chip .fas');
                if (iconEl) iconEl.className = 'fas ' + meta.icon;
                var labelEl = item.querySelector('.rc-msg-chip-label');
                if (labelEl) labelEl.textContent = meta.label;
            });
        }
        msgInput.addEventListener('input', updateDraftPreview);
        msgType.addEventListener('change', updateDraftPreview);
    })();

    // ── SweetAlert2 delete confirmation (mirrors notification-rules page) ──
    $(function () {
        $(document).on('click', '.btn-delete-msg', function () {
            var name = $(this).data('name');
            var url  = $(this).data('url');
            Swal.fire({
                title: 'Delete message?',
                html: 'Remove <strong>"' + name + '"</strong> from the ticker?<br>This cannot be undone.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#dc3545',
                cancelButtonColor: '#6c757d',
                confirmButtonText: '<i class="fas fa-trash"></i> Yes, delete it',
                cancelButtonText: 'Cancel'
            }).then(function (res) {
                if (!res.isConfirmed) return;
                var csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
                var form = document.createElement('form');
                form.method = 'POST';
                form.action = url;
                form.innerHTML =
                    '<input type="hidden" name="_token" value="' + csrfToken + '">' +
                    '<input type="hidden" name="_method" value="DELETE">';
                document.body.appendChild(form);
                form.submit();
            });
        });
    });
</script>
@endpush
