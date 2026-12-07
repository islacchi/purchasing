{{--
    App-wide animation layer (full polish pass).
    Single source of motion for the whole Blade UI: plain-CSS keyframes
    (runtime pages only have the Tailwind Play CDN, so custom animations
    must be plain CSS here — no @theme/@vite route exists) plus the tiny
    vanilla-JS helper used by modals, dropdowns, reveals, counters and the
    cart badge. Zero dependencies.

    Included once per page, before @stack('scripts') (layout) or </body>
    (login). Including pages read window.AppAnims.
--}}
<style>
    /* ------------------------------------------------------------------
     * Keyframes. One easing family for entries: ease-out-quad-ish.
     * Values per the approved spec (300-400ms entries, no bounce).
     * ---------------------------------------------------------------- */

    @keyframes anim-sheet-in {
        from { opacity: 0; transform: scale(0.96) translateY(8px); }
        to   { opacity: 1; transform: scale(1) translateY(0); }
    }
    @keyframes anim-sheet-out {
        from { opacity: 1; transform: scale(1) translateY(0); }
        to   { opacity: 0; transform: scale(0.96) translateY(8px); }
    }
    @keyframes anim-overlay-in {
        from { opacity: 0; }
        to   { opacity: 1; }
    }
    @keyframes anim-overlay-out {
        from { opacity: 1; }
        to   { opacity: 0; }
    }
    @keyframes anim-drop-in {
        from { opacity: 0; transform: translateY(-6px) scale(0.98); }
        to   { opacity: 1; transform: translateY(0) scale(1); }
    }
    @keyframes anim-drop-out {
        from { opacity: 1; transform: translateY(0) scale(1); }
        to   { opacity: 0; transform: translateY(-6px) scale(0.98); }
    }
    @keyframes anim-page-in {
        from { opacity: 0; transform: translateY(8px); }
        to   { opacity: 1; transform: translateY(0); }
    }
    @keyframes anim-reveal {
        from { opacity: 0; transform: translateY(10px); }
        to   { opacity: 1; transform: translateY(0); }
    }
    @keyframes anim-pop {
        0%   { transform: scale(0.8); }
        55%  { transform: scale(1.15); }
        100% { transform: scale(1); }
    }

    /* Entry / exit states, driven by the helper's class dance:
       root.anim-open  -> children rise in;  root.anim-closing -> they sink out. */
    [data-anim-modal].anim-open [data-anim-sheet] {
        animation: anim-sheet-in 240ms cubic-bezier(0.2, 0.8, 0.2, 1) both;
    }
    [data-anim-modal].anim-open [data-anim-overlay] {
        animation: anim-overlay-in 200ms ease-in both;
    }
    [data-anim-modal].anim-closing [data-anim-sheet] {
        animation: anim-sheet-out 180ms ease-in backwards;
    }
    [data-anim-modal].anim-closing [data-anim-overlay] {
        animation: anim-overlay-out 160ms ease-in forwards;
    }

    /* Dropdowns: filter menus, notification/user menus, positioned action menus. */
    [data-anim-drop].anim-open {
        animation: anim-drop-in 120ms cubic-bezier(0.2, 0.8, 0.2, 1) both;
    }
    [data-anim-drop].anim-closing {
        animation: anim-drop-out 100ms ease-in backwards;
    }

    /* Page content and list/case reveals. data-reveal rows are held visible-*
       to-hidden via visibility (no layout shift) until JS releases them. */
    .anim-page-in {
        animation: anim-page-in 200ms cubic-bezier(0.2, 0.8, 0.2, 1) both;
    }
    [data-reveal] {
        visibility: hidden;
        animation: anim-reveal 240ms cubic-bezier(0.2, 0.8, 0.2, 1) both;
    }
    [data-reveal].anim-revealed { visibility: visible; }

    /* Micro-interactions. */
    [data-anim-badge].anim-pulse { animation: anim-pop 300ms cubic-bezier(0.2, 0.8, 0.2, 1); }
    .anim-color {
        transition: background-color 200ms ease, border-color 200ms ease, color 200ms ease;
    }
    button:active:not(:disabled) { transform: scale(0.97); transition: transform 120ms; }

    /* Focus rings ease in instead of snapping (replaces nothing; adds motion). */
    :focus-visible { transition: box-shadow 150ms ease, outline-color 150ms ease; }

    /* Non-essential motion off / print static: match today's instant behavior,
       and never leak animation into the PO/print sheets. */
    @media (prefers-reduced-motion: reduce) {
        [data-anim-modal].anim-open [data-anim-sheet] { animation: none; }
        [data-anim-modal].anim-open [data-anim-overlay] { animation: none; }
        [data-anim-modal].anim-closing [data-anim-sheet] { animation: none; }
        [data-anim-modal].anim-closing [data-anim-overlay] { animation: none; }
        [data-anim-drop].anim-open { animation: none; }
        [data-anim-drop].anim-closing { animation: none; }
        .anim-page-in { animation: none; }
        [data-reveal] { visibility: visible; animation: none; }
        [data-anim-badge].anim-pulse { animation: none; }
        button:active:not(:disabled) { transform: none; }
        .flash-success-overlay.flash-entering { opacity: 1 !important; transition: none; }
        .flash-message.flash-msg-in { opacity: 1 !important; transition: none; }
    }
    @media print {
        [data-anim-modal].anim-open [data-anim-sheet] { animation: none; }
        [data-anim-modal].anim-open [data-anim-overlay] { animation: none; }
        [data-anim-modal].anim-closing [data-anim-sheet] { animation: none; }
        [data-anim-modal].anim-closing [data-anim-overlay] { animation: none; }
        [data-anim-drop].anim-open { animation: none; }
        [data-anim-drop].anim-closing { animation: none; }
        .anim-page-in { animation: none; }
        [data-reveal] { visibility: visible; animation: none; }
        [data-anim-badge].anim-pulse { animation: none; }
        button:active:not(:disabled) { transform: none; }
        .flash-success-overlay.flash-entering { opacity: 1 !important; transition: none; }
        .flash-message.flash-msg-in { opacity: 1 !important; transition: none; }
    }
</style>
<script>
    // AppAnims — one tiny motion controller for the Blade UI.
    // Sequencing rules that everything else relies on:
    //  - exits always finish the CSS animation before the elements go
    //    `hidden` (a hard cap keeps slow tabs honest),
    //  - idempotent close while already exiting or already closed,
    //  - programmatic cascades (scroll/resize/outside-click chains) ask for
    //    the FAST path and hide synchronously,
    //  - prefers-reduced-motion turns every path into today's instant one.
    (function () {
        if (window.AppAnims) {
            return;
        }

        var OPT = {
            sheetIn: 240, sheetOut: 180,
            overlayIn: 200, overlayOut: 160,
            dropIn: 120, dropOut: 100,
            revealStep: 80, revealCap: 600,
            pageIn: 200,
            countMs: 500,
            popMs: 300,
            stagger: 15,
            cap: 300
        };

        function isReduced() {
            return !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
        }

        function sheetOf(root)  { return root.querySelector('[data-anim-sheet]') || null; }
        function overlayOf(root) { return root.querySelector('[data-anim-overlay]') || null; }
        function hasClass(el, cls) { return el.classList && el.classList.contains(cls); }
        // Closed means: carries `hidden` (the DOM contract every consumer
        // already uses) — or was closed by the helper itself.
        function isClosed(el) {
            return !el || el.classList.contains('hidden') || (el.dataset && el.dataset.animState === 'closed');
        }

        function markClosed(el) {
            el.dataset.animState = 'closed';
            var s = sheetOf(el), o = overlayOf(el);
            if (s) { s.classList.remove('anim-open', 'anim-closing'); }
            if (o) { o.classList.remove('anim-open', 'anim-closing'); }
            el.classList.remove('anim-open', 'anim-closing', 'flex');
            el.classList.add('hidden');
        }

        // Dialog roots center via flexbox: every one of them declares
        // `items-center` and `flex` together, so restore `flex` on open when
        // the author declared flexbox centering (markClosed strips it again
        // at the end of the exit).
        function modalOpen(root) {
            root.classList.remove('hidden');
            if (root.classList.contains('items-center')) {
                root.classList.add('flex');
            }
            root.dataset.animState = 'open';
            if (isReduced()) {
                return;
            }
            root.classList.add('anim-open');
        }

        function modalExit(root, done) {
            if (root.dataset.animState === 'closing') {
                return; // idempotent: an exit is already in flight
            }
            root.dataset.animState = 'closing';
            var s = sheetOf(root), o = overlayOf(root);
            var visibleSteps = Math.max(
                (o && !isReduced()) ? OPT.overlayOut : 0,
                (s && !isReduced()) ? OPT.sheetOut : 0,
                0
            );

            if (!isReduced()) {
                if (o) { o.classList.remove('anim-open'); o.classList.add('anim-closing'); }
                if (s) { s.classList.remove('anim-open'); s.classList.add('anim-closing'); }
            } else {
                // Reduced motion: synchronous, exactly today's instant close.
                markClosed(root);
                if (done) { done(); }
                return;
            }
            setTimeout(function () {
                if (root.dataset.animState !== 'closing') { return; } // re-opened meanwhile
                markClosed(root);
                if (done) { done(); }
            }, OPT.stagger + visibleSteps + 20);
        }

        function dropOpen(el) {
            if (!el) { return; }
            // Cancel an in-flight exit so a rapid reopen wins (Review Focus #2/#3).
            if (el.dataset && el.dataset.animClosing) {
                if (el._animCloseTimer) { clearTimeout(el._animCloseTimer); el._animCloseTimer = null; }
                delete el.dataset.animClosing;
                el.classList.remove('anim-closing');
            }
            if (isReduced()) {
                el.classList.remove('hidden', 'anim-open', 'anim-closing');
                return;
            }
            el.classList.remove('hidden');
            el.classList.add('anim-open');
        }

        function dropExit(el, cleanup, fast) {
            // Never re-announce: hidden (closed) or already closing is a no-op.
            if (!el || el.classList.contains('hidden') || el.dataset.animClosing) { return; }
            el.dataset.animClosing = '1';

            if (fast || isReduced()) {
                el.classList.remove('anim-open', 'anim-closing');
                el.classList.add('hidden');
                delete el.dataset.animClosing;
                if (cleanup) { cleanup(); }
                return;
            }
            el.classList.remove('anim-open');
            el.classList.add('anim-closing');
            var timer = setTimeout(function () {
                el.classList.remove('anim-open', 'anim-closing');
                el.classList.add('hidden');
                delete el.dataset.animClosing;
                if (cleanup) { cleanup(); }
            }, OPT.dropOut + 20);
            el._animCloseTimer = timer; // test hooks / defensive clear
        }

        function revealIn(root) {
            var els, i, len, delay;
            if (isReduced()) { return; }
            els = root.querySelectorAll ? root.querySelectorAll('[data-reveal]') : [];
            for (i = 0, len = els.length; i < len; i++) {
                delay = Math.min(i * OPT.revealStep, OPT.revealCap) + 'ms';
                els[i].style.animationDelay = delay;
                els[i].dataset.revealed = '1';
                els[i].classList.add('anim-revealed');
            }
        }

        function countUp(el, duration) {
            if (!el) { return; }
            if (isReduced()) { return; }
            if (el.dataset.animated) { return; }             // once per page load
            var raw = el.textContent, digits = raw.replace(/[^0-9.\-]/g, '');
            if (digits === '' || !isFinite(parseFloat(digits))) { return; }
            if (parseFloat(digits) === 0) { return; }         // rendered-zero: skip

            el.dataset.animated = '1';
            var target = parseFloat(digits);
            var dot = digits.indexOf('.');
            var fracLen = dot === -1 ? 0 : digits.length - dot - 1;
            var d = duration || OPT.countMs;
            var shown = 0, steps = 30, t;
            var stepMs = Math.max(1, Math.floor(d / steps));
            function show(v) {
                var txt = v.toLocaleString('en-US', {
                    minimumFractionDigits: fracLen,
                    maximumFractionDigits: fracLen
                });
                el.textContent = (target < 0 && v > 0 ? '-' : '') + txt;
            }
            function finish() {
                clearInterval(t);
                el.textContent = raw; // restore the exact server-rendered text (₱, commas)
            }
            t = setInterval(function () {
                shown += 1;
                show(target * (shown / steps));
                if (shown >= steps) { finish(); }
            }, stepMs);
            setTimeout(finish, d + stepMs + 20);
        }

        function initPage() {
            var main, kids, i, kid;
            if (isReduced()) { return; }
            main = document.querySelector('main');
            if (!main) { return; }

            kids = main.children || [];
            for (i = 0; i < kids.length; i++) {
                kid = kids[i];
                // Flash overlays and fixed-layer dialogs live in <main> on some
                // pages but must never be part of the content fade.
                if (hasClass(kid, 'fixed') || hasClass(kid, 'flash-success-overlay') ||
                    hasClass(kid, 'toast-setup-reminder-overlay')) {
                    continue;
                }
                kid.classList.add('anim-page-in');
            }
            revealIn(document);
            // Count-up hooks are one-per-load and re-entrant; calling countAll
            // here covers modal-free pages (cart, settings stats, catalog).
            window.AppAnims.countAll();
        }

        window.AppAnims = {
            OPT: OPT,
            // Frozen attribute-name constants — the DOM contract of the layer.
            OPEN: Object.freeze({ root: 'data-anim-modal', sheet: 'data-anim-sheet', overlay: 'data-anim-overlay', drop: 'data-anim-drop' }),
            isReduced: isReduced,
            isClosed: function (el) { return isClosed(el); },
            // openModal never refuses: every dialog legitimately starts `hidden`.
            // The only blocked state is an exit already in flight.
            openModal: function (root) {
                if (!root || root.dataset.animState === 'closing') { return; }
                modalOpen(root);
            },
            closeModal: function (root, done) {
                if (!root || isClosed(root)) {
                    // Already closed: simply a no-op (idempotent close). Callers
                    // that need a guarantee run done through closeModal's exit.
                    return;
                }
                modalExit(root, done);
            },
            openDrop: dropOpen,
            closeDrop: dropExit,
            reveal: function (root) {
                revealIn(root || document);
            },
            revealOne: function (el) {
                if (!el) { return; }
                el.dataset.revealed = '1';
                el.classList.add('anim-revealed');
            },
            count: countUp,
            countAll: function () {
                if (isReduced()) { return; }
                var els = document.querySelectorAll('[data-count-up]');
                for (var i = 0; i < els.length; i++) {
                    countUp(els[i], OPT.countMs);
                }
            },
            pop: function (el) {
                if (!el || isReduced()) { return; }
                el.classList.add('anim-pulse');
                var c = OPT.popMs;
                setTimeout(function () { el.classList.remove('anim-pulse'); }, c);
            },
            initPage: initPage
        };
    })();
</script>
