{{--
  x-erp.message-ticker — Broadcast notice ticker (scrolling marquee).

  PRODUCT CONTRACT (per request):
    - Admin publishes a message → EVERY user sees it, on every page,
      with NO button and NO click-to-open. Visibility IS the feature.
    - Multiple messages scroll in ONE continuous seamless loop.
    - Creative, modern marquee: animated red gradient bar, pulsing
      NOTICE badge, per-type chips, edge-fade mask, pause-on-hover.

  Rendering: included directly below <x-erp.top-nav /> in BOTH layouts
  (layouts/admin.blade.php + components/layouts/erp.blade.php). Renders
  NOTHING when there are no visible messages (including no CSS).

  Data: BroadcastMessage::tickerMessages() — 60s cached payload, filtered
  here per current-branch session (branch_id NULL = global). In preview
  mode (admin CRUD page) pass :preview-messages to render arbitrary items
  inline without sticky positioning.

  Stacking: z-index 1049 — above page content + footer dropup (1046),
  below Bootstrap modals (1055), mobile sidebar drawer (1060),
  investigation banner (1070), toasts (1080) and the top nav (1100).

  Sticky offsets: the top nav is 53px tall on <640px (52 + 1px border)
  and 55px on sm+ screens, so the ticker parks at 53px / 55px; the
  sidebar + mobile drawer offset move to 87px / 89px via body:has() —
  the same pattern the layout already uses for the investigation banner.
  In investigation mode add another 36px for the banner band.
--}}

@props([
    'previewMessages' => null,
    'preview' => false,
])

@php
    // Fail-safe: the ticker renders on EVERY page, so a missing table
    // (code deployed before `php artisan migrate`) or a cache backend
    // hiccup must degrade to "no ticker", never a 500.
    try {
        if ($previewMessages !== null) {
            $rcItems = $previewMessages;
        } else {
            $rcItems = collect(\App\Models\BroadcastMessage::tickerMessages())
                ->filter(function ($m) {
                    return empty($m['branch_id'])
                        || (int) $m['branch_id'] === (int) session('branch_id');
                })
                ->values()
                ->all();
        }
    } catch (\Throwable $rcE) {
        $rcItems = [];
    }

    // Scroll duration grows with content length so long message sets
    // never feel rushed. 22s floor, 150s ceiling, ~0.15s per character
    // (the +30 per item covers the chip + separator width).
    $rcChars = 0;
    foreach ($rcItems as $rcM) {
        $rcChars += mb_strlen($rcM['message']) + 30;
    }
    $rcSecs = max(22, min(150, (int) round($rcChars * 0.15)));
@endphp

@if (!empty($rcItems))
<style>
    /* ── Sidebar / drawer must clear the sticky ticker band ──
       topnav (53px mobile / 55px sm+) + ticker (34px) = 87px / 89px.
       !important beats the layout's `height: calc(100vh - 52px) !important`. */
    body:has(> .rc-msg-ticker) #sidebar { top: 87px !important; height: calc(100vh - 87px) !important; }
    body:has(> .rc-msg-ticker) #sidebarOverlay { top: 87px !important; }
    @media (min-width: 640px) {
        body:has(> .rc-msg-ticker) #sidebar { top: 89px !important; height: calc(100vh - 89px) !important; }
        body:has(> .rc-msg-ticker) #sidebarOverlay { top: 89px !important; }
    }

    .rc-msg-ticker {
        position: sticky;
        top: 53px;
        z-index: 1049;
    }
    @media (min-width: 640px) {
        .rc-msg-ticker { top: 55px; }
    }

    /* Investigation mode pushes everything down another 36px. */
    body:has(> .investigation-banner) .rc-msg-ticker:not(.rc-msg-ticker--inline) { top: 89px; }
    @media (min-width: 640px) {
        body:has(> .investigation-banner) .rc-msg-ticker:not(.rc-msg-ticker--inline) { top: 91px; }
    }
    body:has(> .investigation-banner):has(> .rc-msg-ticker) #sidebar { top: 123px !important; height: calc(100vh - 123px) !important; }

    /* ── Inline preview mode (admin page) — never sticky ── */
    .rc-msg-ticker.rc-msg-ticker--inline {
        position: relative !important;
        top: 0 !important;
        z-index: 1;
        border-radius: 12px;
        box-shadow: 0 6px 18px -8px rgba(127, 29, 29, 0.45);
    }

    /* ── The bar itself — animated red gradient (the "notice" band) ── */
    .rc-msg-bar {
        display: flex;
        align-items: center;
        height: 34px;
        padding: 0 10px;
        background: linear-gradient(110deg, #450a0a 0%, #dc2626 25%, #f43f5e 50%, #e11d48 75%, #450a0a 100%);
        background-size: 250% 100%;
        animation: rcMsgGlow 16s ease-in-out infinite;
        box-shadow: 0 2px 10px -2px rgba(0, 0, 0, 0.18);
        border-bottom: 1px solid rgba(0, 0, 0, 0.25);
    }
    @keyframes rcMsgGlow {
        0%   { background-position: 0% 50%; }
        50%  { background-position: 100% 50%; }
        100% { background-position: 0% 50%; }
    }

    /* ── NOTICE badge — white pill + pinging megaphone ── */
    .rc-msg-badge {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        flex-shrink: 0;
        background: #ffffff;
        color: #b91c1c;
        border-radius: 999px;
        padding: 4px 12px;
        margin-right: 12px;
        font-size: 0.68rem;
        font-weight: 800;
        letter-spacing: 0.14em;
        box-shadow: 0 1px 4px rgba(0, 0, 0, 0.25);
        user-select: none;
    }
    .rc-msg-badge-icon {
        position: relative;
        display: inline-flex;
        font-size: 0.72rem;
    }
    .rc-msg-badge-icon::after {
        content: '';
        position: absolute;
        inset: -4px;
        border-radius: 50%;
        border: 1.5px solid rgba(185, 28, 28, 0.45);
        animation: rcMsgPing 1.8s cubic-bezier(0, 0, 0.2, 1) infinite;
    }
    @keyframes rcMsgPing {
        0%        { transform: scale(0.55); opacity: 1; }
        70%, 100% { transform: scale(1.45); opacity: 0; }
    }

    /* ── Scrolling viewport — edge fade + seamless -50% loop ── */
    .rc-msg-viewport {
        flex: 1 1 auto;
        overflow: hidden;
        -webkit-mask-image: linear-gradient(90deg, transparent 0, #000 16px, #000 calc(100% - 16px), transparent 100%);
        mask-image: linear-gradient(90deg, transparent 0, #000 16px, #000 calc(100% - 16px), transparent 100%);
    }
    .rc-msg-track {
        display: flex;
        width: max-content;
        animation: rcMsgScroll var(--rc-msg-secs, 30s) linear infinite;
        will-change: transform;
    }
    /* Hover anywhere on the bar → freeze the scroll so people can read. */
    .rc-msg-bar:hover .rc-msg-track { animation-play-state: paused; }
    @keyframes rcMsgScroll {
        to { transform: translateX(-50%); }
    }
    .rc-msg-half { display: flex; align-items: center; }

    /* ── One message ── */
    .rc-msg-item {
        display: inline-flex;
        align-items: center;
        flex-shrink: 0;
        padding: 0 8px;
    }
    .rc-msg-chip {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        background: rgba(255, 255, 255, 0.16);
        border: 1px solid rgba(255, 255, 255, 0.28);
        color: #fff;
        border-radius: 999px;
        padding: 2px 9px;
        font-size: 0.62rem;
        font-weight: 700;
        letter-spacing: 0.05em;
        text-transform: uppercase;
        white-space: nowrap;
    }
    .rc-msg-dot {
        width: 6px;
        height: 6px;
        border-radius: 50%;
        flex-shrink: 0;
    }
    .rc-msg-text {
        color: #fff;
        font-size: 0.8rem;
        font-weight: 600;
        letter-spacing: 0.01em;
        margin-left: 10px;
        text-shadow: 0 1px 2px rgba(0, 0, 0, 0.35);
        white-space: nowrap;
    }
    .rc-msg-sep {
        font-size: 5px;
        color: rgba(255, 255, 255, 0.55);
        margin-left: 12px;
    }

    /* ── Mobile compaction ── */
    @media (max-width: 639.98px) {
        .rc-msg-badge-text { display: none; }
        .rc-msg-chip-label { display: none; }
        .rc-msg-text { font-size: 0.72rem; }
        .rc-msg-bar { height: 32px; padding: 0 8px; }
        .rc-msg-badge { padding: 3px 8px; margin-right: 8px; }
    }

    /* ── Accessibility: respect reduced-motion ── */
    @media (prefers-reduced-motion: reduce) {
        .rc-msg-track,
        .rc-msg-bar,
        .rc-msg-badge-icon::after { animation: none !important; }
        .rc-msg-viewport { overflow-x: auto; }
    }
</style>

<div class="rc-msg-ticker no-print{{ $preview ? ' rc-msg-ticker--inline' : '' }}"
     role="region" aria-label="Notice ticker">
    <div class="rc-msg-bar">
        <span class="rc-msg-badge">
            <span class="rc-msg-badge-icon"><i class="fas fa-bullhorn"></i></span>
            <span class="rc-msg-badge-text">NOTICE</span>
        </span>

        <div class="rc-msg-viewport">
            <div class="rc-msg-track" style="--rc-msg-secs: {{ $rcSecs }}s;">
                {{-- Half 1 — visible content --}}
                <div class="rc-msg-half">
                    @foreach ($rcItems as $rcM)
                        <span class="rc-msg-item{{ !empty($rcM['draft']) ? ' rc-msg-draft' : '' }}">
                            <span class="rc-msg-chip">
                                <span class="rc-msg-dot" style="background: {{ \App\Models\BroadcastMessage::typeDot($rcM['type']) }}; box-shadow: 0 0 6px {{ \App\Models\BroadcastMessage::typeDot($rcM['type']) }};"></span>
                                <i class="fas {{ \App\Models\BroadcastMessage::typeIcon($rcM['type']) }}"></i>
                                <span class="rc-msg-chip-label">{{ \App\Models\BroadcastMessage::typeLabel($rcM['type']) }}</span>
                            </span>
                            <span class="rc-msg-text">{{ $rcM['message'] }}</span>
                            <i class="fas fa-circle rc-msg-sep"></i>
                        </span>
                    @endforeach
                </div>
                {{-- Half 2 — exact duplicate for the seamless -50% loop (hidden from AT) --}}
                <div class="rc-msg-half" aria-hidden="true">
                    @foreach ($rcItems as $rcM)
                        <span class="rc-msg-item{{ !empty($rcM['draft']) ? ' rc-msg-draft' : '' }}">
                            <span class="rc-msg-chip">
                                <span class="rc-msg-dot" style="background: {{ \App\Models\BroadcastMessage::typeDot($rcM['type']) }}; box-shadow: 0 0 6px {{ \App\Models\BroadcastMessage::typeDot($rcM['type']) }};"></span>
                                <i class="fas {{ \App\Models\BroadcastMessage::typeIcon($rcM['type']) }}"></i>
                                <span class="rc-msg-chip-label">{{ \App\Models\BroadcastMessage::typeLabel($rcM['type']) }}</span>
                            </span>
                            <span class="rc-msg-text">{{ $rcM['message'] }}</span>
                            <i class="fas fa-circle rc-msg-sep"></i>
                        </span>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</div>
@endif
