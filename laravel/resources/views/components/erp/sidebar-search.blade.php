{{--
    Sidebar menu search — Ctrl+K command-palette style filter for the sidebar.

    Problem: the sidebar carries 100+ menu entries across 3 levels; users can't
    find where a feature lives (Reports? Setup? Administration?).

    Solution: a search box pinned under the sidebar header. Typing filters the
    user's ENTIRE menu tree at once (top-level → children → grandchildren) and
    shows matching entries with their breadcrumb path, e.g.:

        warehouse transfer          Inventory › Warehouse Transfer

    Permission-safe by construction: the index is built from
    MenuService::getFlatMenuIndex(), which flattens the SAME per-user tree the
    sidebar renders (active menus ∩ user's can_view permissions, admin bypass).
    A user can only ever search — and reach — menus they are allowed to see.

    Behavior:
      • Leaf match     → click navigates (like the sidebar link)
      • Group match    → click closes the search, opens that submenu in the
                         sidebar and flash-highlights it (for browsing nearby
                         entries)
      • Ctrl/Cmd+K or "/" focuses the search; Esc clears; ↑/↓ + Enter work
        like a command palette; on mobile Ctrl+K also opens the drawer
      • Search state is fully client-side — no extra HTTP round-trip

    Styling mirrors the sidebar's light slate palette and is scoped to
    #sidebar so it cannot leak into the page content. Hidden when the desktop
    sidebar is collapsed (there is no room for an input at 64px width).

    Props:
      $menuIndex — flat, permission-filtered index (MenuService::getFlatMenuIndex())
--}}
@props(['menuIndex' => []])

@php
    // Defensive normalize: an explicit null passed to :menu-index does NOT
    // trigger the @props default, and array_values(null) would fatal.
    $menuIndex = is_array($menuIndex ?? null) ? $menuIndex : [];

    // The sidebar also hardcodes a few entries outside the DB-driven loop
    // (Dashboard above the tree; Archive + admin-only Compliance below it).
    // Mirror them here so search results stay faithful to what's on screen.
    $searchExtras = [];
    try {
        $searchExtras[] = [
            'id' => 0, 'name' => 'Dashboard', 'url' => route('dashboard'),
            'icon' => 'fas fa-gauge-high', 'path' => [], 'level' => 1,
            'group' => false, 'chain' => [],
        ];
        $searchExtras[] = [
            'id' => 0, 'name' => 'Archive', 'url' => route('admin.archive.index'),
            'icon' => 'fas fa-archive', 'path' => [], 'level' => 1,
            'group' => false, 'chain' => [],
        ];
        if (auth()->check() && auth()->user()->can('manage-system-policy')) {
            $searchExtras[] = [
                'id' => 0, 'name' => 'Compliance', 'url' => route('admin.compliance.index'),
                'icon' => 'fas fa-shield-halved', 'path' => [], 'level' => 1,
                'group' => false, 'chain' => [],
            ];
        }
    } catch (\Throwable $e) {
        // Route resolution failed (e.g. partial route registration in tests) —
        // search simply won't offer the hardcoded entries.
    }

    $searchIndex = array_merge($searchExtras, array_values($menuIndex));
@endphp

<div id="menuSearch" class="menu-search" role="search" aria-label="Search sidebar menus">
    <div class="menu-search-box">
        <i class="fas fa-magnifying-glass menu-search-icon" aria-hidden="true"></i>
        <input type="text"
               id="menuSearchInput"
               class="menu-search-input"
               placeholder="Search menus…  (Ctrl+K)"
               aria-label="Search menus"
               autocomplete="off"
               spellcheck="false">
        <button type="button" id="menuSearchClear" class="menu-search-clear"
                aria-label="Clear menu search" style="display:none;">
            <i class="fas fa-xmark" aria-hidden="true"></i>
        </button>
    </div>

    {{-- Results panel — replaces #sidebarMenu while a search is active
         (toggled via the menu-search-active class on #sidebar) --}}
    <div id="menuSearchResults" class="menu-search-results">
        <div id="menuSearchMeta" class="menu-search-meta" aria-live="polite"></div>
        <ul id="menuSearchList" class="menu-search-list" role="listbox" aria-label="Matching menus"></ul>
        <div id="menuSearchEmpty" class="menu-search-empty" style="display:none;">
            <i class="fas fa-face-meh me-1" aria-hidden="true"></i>
            No menus match "<span id="menuSearchEmptyQuery"></span>".
            <div class="menu-search-empty-hint">You only see menus your account has permission for.</div>
        </div>
    </div>
</div>

{{-- Index payload. JSON_HEX_* flags guarantee the payload can never break out
     of this script tag, even with hostile menu labels. NOTE: @json must be used
     as a bare directive — wrapping it in {{ }} makes the Statements pass compile
     it INSIDE the echo, producing nested <?php tags and a ParseError (HTTP 500)
     at render time. view:cache does not validate generated PHP, so the bug
     only surfaced in the browser. --}}
<script type="application/json" id="menuSearchIndexData">@json($searchIndex, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE)</script>

<style>
    /* ===== Sidebar menu search (scoped to #sidebar) ===== */
    #sidebar .menu-search {
        padding: 10px 12px 8px;
        border-bottom: 1px solid #e2e8f0;
        background: #ffffff;
    }
    #sidebar .menu-search-box { position: relative; }
    #sidebar .menu-search-icon {
        position: absolute; left: 10px; top: 50%; transform: translateY(-50%);
        color: #94a3b8; font-size: 0.78rem; pointer-events: none;
    }
    #sidebar .menu-search-input {
        width: 100%;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        padding: 7px 28px 7px 30px;
        font-size: 0.82rem;
        line-height: 1.4;
        background: #f8fafc;
        color: #1e293b;
        outline: none;
        transition: border-color 0.15s ease, background 0.15s ease, box-shadow 0.15s ease;
    }
    #sidebar .menu-search-input::placeholder { color: #94a3b8; }
    #sidebar .menu-search-input:focus {
        border-color: #6366f1;
        background: #ffffff;
        box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.12);
    }
    #sidebar .menu-search-clear {
        position: absolute; right: 5px; top: 50%; transform: translateY(-50%);
        border: 0; background: transparent; color: #94a3b8;
        cursor: pointer; padding: 4px 6px; font-size: 0.78rem; line-height: 1;
        border-radius: 6px;
    }
    #sidebar .menu-search-clear:hover { color: #ef4444; background: #fef2f2; }

    #sidebar .menu-search-results { display: none; margin-top: 8px; }
    #sidebar.menu-search-active .menu-search-results { display: block; }
    #sidebar.menu-search-active #sidebarMenu { display: none !important; }

    #sidebar .menu-search-meta {
        font-size: 0.66rem; color: #64748b;
        padding: 2px 4px 4px;
        text-transform: uppercase; letter-spacing: 0.5px; font-weight: 600;
    }
    #sidebar .menu-search-list { list-style: none; margin: 0; padding: 0 0 4px; }
    #sidebar .menu-search-item {
        display: flex; align-items: center; gap: 8px;
        padding: 7px 8px; margin: 1px 0;
        border-radius: 8px;
        text-decoration: none;
        color: #1e293b;
        font-size: 0.8rem;
        cursor: pointer;
    }
    #sidebar .menu-search-item:hover,
    #sidebar .menu-search-item.is-current { background: #eef2ff; color: #3730a3; }
    #sidebar .menu-search-item > i.fas { width: 18px; text-align: center; color: #64748b; font-size: 0.8rem; flex-shrink: 0; }
    #sidebar .menu-search-item:hover > i.fas,
    #sidebar .menu-search-item.is-current > i.fas { color: #6366f1; }
    #sidebar .menu-search-item-text { min-width: 0; }
    #sidebar .menu-search-item-name { display: block; line-height: 1.25; word-break: break-word; }
    #sidebar .menu-search-item-name mark {
        background: #fde68a; color: #78350f;
        border-radius: 3px; padding: 0 1px;
    }
    #sidebar .menu-search-item-path {
        display: block;
        font-size: 0.66rem; color: #94a3b8; margin-top: 1px;
        white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
    }
    #sidebar .menu-search-item.is-group .menu-search-item-path { color: #6366f1; font-weight: 600; }
    #sidebar .menu-search-item .menu-search-item-go { margin-left: auto; font-size: 0.7rem; color: #cbd5e1; }
    #sidebar .menu-search-item:hover .menu-search-item-go { color: #6366f1; }

    #sidebar .menu-search-empty { font-size: 0.75rem; color: #64748b; padding: 8px 6px 10px; }
    #sidebar .menu-search-empty-hint { font-size: 0.68rem; color: #cbd5e1; margin-top: 4px; }

    /* Flash-highlight a submenu toggle after "reveal" from a group result */
    #sidebar .menu-search-flash { animation: menuSearchFlash 1.8s ease 1; }
    @keyframes menuSearchFlash {
        0%, 55% { background: #fef3c7; }
        100% { background: transparent; }
    }

    /* Collapsed desktop sidebar has no room for the input */
    @media (min-width: 992px) {
        #sidebar.collapsed .menu-search { display: none; }
    }
</style>

<script>
    // Sidebar menu search — vanilla JS, self-contained IIFE (jQuery not required).
    (function () {
        var root = document.getElementById('menuSearch');
        if (!root) return;

        var sidebar   = root.closest('#sidebar');
        var input     = document.getElementById('menuSearchInput');
        var clearBtn  = document.getElementById('menuSearchClear');
        var resultsEl = document.getElementById('menuSearchResults');
        var listEl    = document.getElementById('menuSearchList');
        var emptyEl   = document.getElementById('menuSearchEmpty');
        var emptyQ    = document.getElementById('menuSearchEmptyQuery');
        var metaEl    = document.getElementById('menuSearchMeta');
        var menuList  = document.getElementById('sidebarMenu');
        var overlay   = document.getElementById('sidebarOverlay');

        if (!sidebar || !input) return;

        var MAX_RESULTS = 40;
        var index = [];
        try {
            var payload = document.getElementById('menuSearchIndexData');
            index = JSON.parse(payload.textContent || '[]');
        } catch (e) {
            index = [];
        }

        // Precompute the searchable haystack (name + breadcrumb path) once.
        index.forEach(function (item) {
            item._pathStr = (item.path || []).join(' › ');
            item._hay = ((item.name || '') + ' ' + item._pathStr).toLowerCase();
        });

        var currentMatches = [];
        var activeIdx = -1;
        var debounceTimer = null;

        // ---------- helpers ----------

        function escHtml(s) {
            return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
                return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
            });
        }

        function rxEscape(s) {
            return s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        }

        // Highlight query tokens inside a name. Both the text and the tokens
        // are HTML-escaped first so matching stays consistent (e.g. "&" typed
        // by the user matches "&amp;" in the escaped markup).
        function highlight(name, tokens) {
            var safe = escHtml(name);
            if (!tokens.length) return safe;
            var parts = tokens
                .map(function (t) { return rxEscape(escHtml(t)); })
                .sort(function (a, b) { return b.length - a.length; });
            var re = new RegExp('(' + parts.join('|') + ')', 'gi');
            return safe.replace(re, '<mark>$1</mark>');
        }

        // Every token must hit somewhere (name or breadcrumb); score prefers
        // name matches over path-only matches and name prefixes over contains.
        function scoreItem(item, tokens) {
            var name = (item.name || '').toLowerCase();
            var s = 0;
            for (var i = 0; i < tokens.length; i++) {
                var t = tokens[i];
                if (name.indexOf(t) === 0) s += 100;
                else if (name.indexOf(t) !== -1) s += 60;
                else if (item._hay.indexOf(t) !== -1) s += 20;
                else return -1;
            }
            return s - item.level;
        }

        function isEditable(el) {
            if (!el) return false;
            var tag = el.tagName;
            return tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || el.isContentEditable;
        }

        function openDrawerIfNeeded() {
            if (window.innerWidth >= 992) return;
            sidebar.classList.add('active');
            if (overlay) overlay.classList.add('active');
            document.body.style.overflow = 'hidden';
        }

        // scrollIntoView is missing in some embedded contexts (and old browsers)
        // — never let a scroll failure abort reveal/keyboard navigation.
        function safeScrollIntoView(el, opts) {
            try {
                if (el && typeof el.scrollIntoView === 'function') el.scrollIntoView(opts);
            } catch (e) { /* no-op */ }
        }

        function closeDrawerIfMobile() {
            if (window.innerWidth >= 992) return;
            sidebar.classList.remove('active');
            if (overlay) overlay.classList.remove('active');
            document.body.style.overflow = '';
        }

        // Persist expanded submenu state using the same storage key the
        // sidebar toggle handlers use (rcerp_sidebar_expanded_v2).
        function persistOpen(targetId, open) {
            try {
                var KEY = 'rcerp_sidebar_expanded_v2';
                var saved = {};
                try { saved = JSON.parse(localStorage.getItem(KEY) || '{}'); } catch (e2) { saved = {}; }
                saved[targetId] = open;
                localStorage.setItem(KEY, JSON.stringify(saved));
            } catch (e3) { /* storage unavailable — ignore */ }
        }

        // ---------- search state ----------

        function enterSearchMode() {
            sidebar.classList.add('menu-search-active');
            clearBtn.style.display = '';
        }

        function reset() {
            clearTimeout(debounceTimer);
            input.value = '';
            sidebar.classList.remove('menu-search-active');
            listEl.innerHTML = '';
            metaEl.textContent = '';
            emptyEl.style.display = 'none';
            clearBtn.style.display = 'none';
            currentMatches = [];
            activeIdx = -1;
        }

        function render(query) {
            var tokens = query.toLowerCase().trim().split(/\s+/).filter(Boolean);

            if (!tokens.length) {
                reset();
                return;
            }

            var matches = [];
            for (var i = 0; i < index.length; i++) {
                var sc = scoreItem(index[i], tokens);
                if (sc >= 0) matches.push({ item: index[i], score: sc, order: i });
                if (matches.length > 400) break; // hard stop for pathological input
            }

            matches.sort(function (a, b) {
                return b.score - a.score || a.order - b.order;
            });
            matches = matches.slice(0, MAX_RESULTS).map(function (m) { return m.item; });

            currentMatches = matches;
            activeIdx = -1;
            listEl.innerHTML = '';

            metaEl.textContent = matches.length
                ? matches.length + (matches.length === 1 ? ' menu found' : ' menus found')
                : '';

            if (!matches.length) {
                emptyQ.textContent = query.trim();
                emptyEl.style.display = '';
            } else {
                emptyEl.style.display = 'none';
                for (var j = 0; j < matches.length; j++) {
                    listEl.appendChild(buildItem(matches[j], tokens, j));
                }
            }

            enterSearchMode();
        }

        function buildItem(item, tokens, idx) {
            var li = document.createElement('li');
            li.setAttribute('role', 'option');
            li.id = 'menuSearchOpt-' + idx;

            var a = document.createElement('a');
            a.className = 'menu-search-item' + (item.group ? ' is-group' : '');

            if (item.group) {
                a.href = '#';
                a.setAttribute('data-group', '1');
                a.setAttribute('data-chain', (item.chain || []).join('|'));
            } else {
                a.href = (item.url && item.url !== '#') ? item.url : '#';
            }

            var icon = document.createElement('i');
            icon.className = item.icon || 'fas fa-circle';
            a.appendChild(icon);

            var text = document.createElement('span');
            text.className = 'menu-search-item-text';

            var name = document.createElement('span');
            name.className = 'menu-search-item-name';
            name.innerHTML = highlight(item.name, tokens);
            text.appendChild(name);

            if (item._pathStr) {
                var path = document.createElement('span');
                path.className = 'menu-search-item-path';
                path.textContent = item._pathStr;
                text.appendChild(path);
            }
            a.appendChild(text);

            if (item.group) {
                var go = document.createElement('i');
                go.className = 'fas fa-angle-right menu-search-item-go';
                go.setAttribute('aria-hidden', 'true');
                a.appendChild(go);
            }

            li.appendChild(a);
            return li;
        }

        // Open the submenu chain for a group result, then reveal it inside the
        // normal sidebar (search exits, the toggle flash-highlights).
        function revealGroup(chainStr, linkEl) {
            var lastToggle = null;
            chainStr.split('|').filter(Boolean).forEach(function (sel) {
                var panel = document.querySelector(sel);
                if (panel) panel.classList.add('is-open');

                var toggle = document.querySelector('[data-target="' + sel + '"]');
                if (toggle) {
                    toggle.setAttribute('aria-expanded', 'true');
                    lastToggle = toggle; // the deepest toggle is the searched-for group
                    persistOpen(sel.replace('#', ''), true);
                }
            });

            reset();

            if (lastToggle) {
                safeScrollIntoView(lastToggle, { block: 'center' });
                lastToggle.classList.remove('menu-search-flash');
                void lastToggle.offsetWidth; // restart the animation
                lastToggle.classList.add('menu-search-flash');
                if (lastToggle.focus) lastToggle.focus();
            }
        }

        function updateActive() {
            var items = listEl.querySelectorAll('a.menu-search-item');
            for (var i = 0; i < items.length; i++) {
                items[i].classList.toggle('is-current', i === activeIdx);
                items[i].setAttribute('aria-selected', i === activeIdx ? 'true' : 'false');
            }
            listEl.setAttribute('aria-activedescendant', activeIdx >= 0 ? 'menuSearchOpt-' + activeIdx : '');
            if (activeIdx >= 0 && items[activeIdx]) {
                safeScrollIntoView(items[activeIdx], { block: 'nearest' });
            }
        }

        // ---------- events ----------

        input.addEventListener('input', function () {
            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(function () {
                render(input.value);
            }, 90);
        });

        input.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                e.preventDefault();
                reset();
                input.blur();
                return;
            }
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                if (!currentMatches.length) return;
                e.preventDefault();
                if (e.key === 'ArrowDown') activeIdx = Math.min(activeIdx + 1, currentMatches.length - 1);
                else activeIdx = Math.max(activeIdx - 1, 0);
                updateActive();
                return;
            }
            if (e.key === 'Enter') {
                e.preventDefault();
                if (activeIdx >= 0 && listEl.querySelector('#menuSearchOpt-' + activeIdx + ' a.menu-search-item')) {
                    listEl.querySelector('#menuSearchOpt-' + activeIdx + ' a.menu-search-item').click();
                } else {
                    var first = listEl.querySelector('a.menu-search-item');
                    if (first) first.click();
                }
            }
        });

        clearBtn.addEventListener('click', function () {
            reset();
            input.focus();
        });

        listEl.addEventListener('click', function (e) {
            var a = e.target.closest ? e.target.closest('a.menu-search-item') : null;
            if (!a) return;

            if (a.getAttribute('data-group') === '1') {
                e.preventDefault();
                revealGroup(a.getAttribute('data-chain') || '', a);
                return;
            }

            // Leaf link: let the browser navigate; just tidy up the drawer.
            closeDrawerIfMobile();
        });

        // Global shortcuts: Ctrl/Cmd+K or "/" focuses the menu search.
        document.addEventListener('keydown', function (e) {
            if ((e.ctrlKey || e.metaKey) && (e.key === 'k' || e.key === 'K')) {
                e.preventDefault();
                openDrawerIfNeeded();
                input.focus();
                input.select();
                return;
            }
            if (e.key === '/' && !isEditable(document.activeElement)) {
                e.preventDefault();
                openDrawerIfNeeded();
                input.focus();
                input.select();
            }
        });
    })();
</script>
