/*
 * Keyboard shortcuts for index.php, plus a bottom panel that lists them while a modifier key is held.
 * The panel follows the one in Weng's sp/rehearse app: Shift held alone (after a short hold),
 * or Ctrl / Alt / Cmd held, shows it. It hides on key release, window blur and tab hide.
 *
 *   L / O  toggle looping the current video (uses the existing Loop video button)
 *   M      toggle mute on the player
 *   N      next video in the playlist (same as the next arrow)
 *   Shift+N  previous video in the playlist (same as the previous arrow)
 *          While a video is looping, N / Shift+N first ask (modal) whether to exit the loop.
 *   Down   scroll to the active playlist (same as the floating down arrow)
 *   Up     scroll back to the top (same as the floating up arrow)
 *   C      jump to Collections, opening the collections panel if it is closed
 *   S / F  jump to Favorites, the shortcut links above the playlist list
 *   P      jump to and highlight the current playlist if it is visible in the list (same as the Scroll button),
 *          otherwise jump to the playlist list
 */
(function () {
    "use strict";

    var SHORTCUTS = [
        { keys: ["L", "O"], label: "Loop or stop looping the current video", or: true },
        { keys: ["M"], label: "Mute or unmute the player" },
        { keys: ["N"], label: "Next video in the playlist" },
        { keys: ["Shift", "N"], label: "Previous video in the playlist" },
        { keys: ["\u2193"], label: "Go to the active playlist" },
        { keys: ["\u2191"], label: "Go back up to the player" },
        { keys: ["C"], label: "Jump to Collections (opens them if closed)" },
        { keys: ["S", "F"], label: "Jump to shortcuts aka favorites", or: true },
        { keys: ["P"], label: "Jump to the current playlist if visible, otherwise Playlists" },
        { keys: ["Shift", "Ctrl", "Alt", "\u2318"], label: "Hold to show these shortcuts", or: true }
    ];

    var SHIFT_HOLD_MS = 400;
    var TOAST_MS = 1800;
    var PENDING_TOAST_KEY = "YT__shortcutPendingToast";
    var PENDING_TOAST_MAX_AGE = 15000;

    var toastEl = null;
    var toastTimer = 0;
    var panelEl = null;
    var panelVisible = false;
    var shiftHints = false;
    var shiftHoldTimer = 0;
    var boundDocs = [];

    // ---------- helpers ----------

    function isEditableTarget(target) {
        if (!target || target.nodeType !== 1) return false;
        var tag = target.tagName;
        if (tag === "INPUT" || tag === "TEXTAREA" || tag === "SELECT") return true;
        if (target.isContentEditable) return true;
        return !!(target.closest && target.closest("[contenteditable=''], [contenteditable='true'], [contenteditable='plaintext-only']"));
    }

    function favsIframe() {
        return document.querySelector("#favs-wrapper iframe");
    }

    function favsDoc() {
        try {
            var frame = favsIframe();
            return frame ? frame.contentDocument : null;
        } catch (e) {
            return null;
        }
    }

    // True when focus is in a text field on the page or inside the favs iframe
    function focusInTextField(eventTarget) {
        if (isEditableTarget(eventTarget)) return true;
        if (isEditableTarget(document.activeElement)) return true;
        var doc = favsDoc();
        if (doc && isEditableTarget(doc.activeElement)) return true;
        return false;
    }

    // While a dialog is open, letters and arrows belong to the dialog (e.g. reordering filter views with Up/Down)
    function dialogOpen() {
        return !!document.querySelector(".modal.in, .modal.show, dialog[open], #watch-history-root.is-open");
    }

    function reducedMotion() {
        return typeof prefersReducedMotion === "function" ? prefersReducedMotion() : false;
    }

    // ---------- toast ----------

    function ensureToast() {
        if (toastEl) return toastEl;
        toastEl = document.createElement("div");
        toastEl.id = "kb-shortcut-toast";
        toastEl.className = "kb-shortcut-toast";
        toastEl.setAttribute("role", "status");
        toastEl.setAttribute("aria-live", "polite");
        toastEl.hidden = true;
        document.body.appendChild(toastEl);
        return toastEl;
    }

    function showToast(message) {
        var el = ensureToast();
        el.textContent = message;
        el.hidden = false;
        // restart the fade-in if a toast is already showing
        el.classList.remove("is-visible");
        void el.offsetWidth;
        el.classList.add("is-visible");
        clearTimeout(toastTimer);
        toastTimer = setTimeout(function () {
            el.classList.remove("is-visible");
            toastTimer = setTimeout(function () { el.hidden = true; }, 220);
        }, TOAST_MS);
    }

    // Looping reloads the page, so the toast is saved and shown after the reload
    function setPendingToast(message) {
        try {
            sessionStorage.setItem(PENDING_TOAST_KEY, JSON.stringify({ message: message, at: Date.now() }));
        } catch (e) {}
    }

    function showPendingToast() {
        var raw = null;
        try {
            raw = sessionStorage.getItem(PENDING_TOAST_KEY);
            if (raw) sessionStorage.removeItem(PENDING_TOAST_KEY);
        } catch (e) {}
        if (!raw) return;
        try {
            var data = JSON.parse(raw);
            if (data && data.message && Date.now() - data.at < PENDING_TOAST_MAX_AGE) {
                showToast(data.message);
            }
        } catch (e) {}
    }

    // ---------- actions ----------

    function toggleLoop() {
        var btn = document.querySelector(".loop-btn");
        if (!btn || typeof handleLoopBtn !== "function") return;
        var wasActive = btn.classList.contains("active");
        setPendingToast(wasActive ? "Exited Loop" : "Loop");
        try {
            handleLoopBtn(window.jQuery ? window.jQuery(btn) : null);
        } catch (e) {
            // Player not ready yet, so the page didn't change
            try { sessionStorage.removeItem(PENDING_TOAST_KEY); } catch (e2) {}
        }
    }

    function toggleMute() {
        var player = window.player1;
        if (!player || typeof player.isMuted !== "function" || typeof player.mute !== "function") {
            showToast("Player not ready");
            return;
        }
        try {
            if (player.isMuted()) {
                player.unMute();
                showToast("Unmuted");
            } else {
                player.mute();
                showToast("Muted");
            }
        } catch (e) {
            showToast("Player not ready");
        }
    }

    function goToPlaylist() {
        if (typeof jumpToActivePlaylist !== "function") return;
        // Run after this keydown finishes: the playlist scroll cancels itself on any keydown
        setTimeout(function () {
            if (activePlaylistMissing()) {
                scrollToFavsElement(favsQuery(".playlists-target"));
                return;
            }
            jumpToActivePlaylist();
        }, 0);
    }

    function activePlaylistMissing() {
        return typeof activePlaylistScrollTarget === "function" && !activePlaylistScrollTarget();
    }

    function goBackUp() {
        if (typeof scrollToPageTop === "function") {
            scrollToPageTop();
        } else {
            window.scrollTo(0, 0);
        }
    }

    // Same as clicking the next / previous video arrows under the player
    function goToNextVideo() {
        if (isLooping()) {
            openExitLoopModal("next");
            return;
        }
        if (typeof openNextVideoInPlaylist === "function") {
            openNextVideoInPlaylist();
        }
    }

    function goToPreviousVideo() {
        if (isLooping()) {
            openExitLoopModal("previous");
            return;
        }
        if (typeof openPreviousVideoInPlaylist === "function") {
            openPreviousVideoInPlaylist();
        }
    }

    // ---------- exit-loop confirmation (N / Shift+N while looping) ----------

    var EXIT_LOOP_ACTION_KEY = "YT__exitLoopThenGo";
    var EXIT_LOOP_ACTION_MAX_AGE = 60000;
    var exitLoopDirection = null;

    // Loop mode is the page loaded with ?loop-video-id=...; the Loop button shows it as active
    function isLooping() {
        try {
            if (new URLSearchParams(window.location.search).has("loop-video-id")) return true;
        } catch (e) {}
        var btn = document.querySelector(".loop-btn");
        return !!(btn && btn.classList.contains("active"));
    }

    function exitLoopModalEl() {
        return document.getElementById("exit-loop-modal");
    }

    function openExitLoopModal(direction) {
        var modal = exitLoopModalEl();
        if (!modal || !window.jQuery || typeof window.jQuery(modal).modal !== "function") {
            return;
        }
        exitLoopDirection = direction === "previous" ? "previous" : "next";
        var isPrev = exitLoopDirection === "previous";
        var title = modal.querySelector("#exit-loop-modal-title");
        var text = modal.querySelector("#exit-loop-modal-text");
        var nextBtn = modal.querySelector(".exit-loop-confirm-next");
        var prevBtn = modal.querySelector(".exit-loop-confirm-prev");
        if (title) title.textContent = isPrev ? "Exit loop and go to the previous video?" : "Exit loop and go to the next video?";
        if (text) text.textContent = isPrev
            ? "This video is looping. Exit the loop and go to the previous video in the playlist?"
            : "This video is looping. Exit the loop and go to the next video in the playlist?";
        if (nextBtn) nextBtn.hidden = isPrev;
        if (prevBtn) prevBtn.hidden = !isPrev;
        window.jQuery(modal).modal("show");
    }

    function closeExitLoopModal() {
        var modal = exitLoopModalEl();
        if (modal && window.jQuery) window.jQuery(modal).modal("hide");
        exitLoopDirection = null;
    }

    // Leaving loop uses the Loop button's own exit (history.back to the playlist page),
    // so remember which way to step and do it once the playlist page is back.
    function confirmExitLoop() {
        var direction = exitLoopDirection;
        if (!direction) return;
        closeExitLoopModal();
        try {
            sessionStorage.setItem(EXIT_LOOP_ACTION_KEY, JSON.stringify({ direction: direction, at: Date.now() }));
        } catch (e) {}
        var btn = document.querySelector(".loop-btn");
        if (btn && typeof handleLoopBtn === "function" && window.jQuery) {
            handleLoopBtn(window.jQuery(btn));
        } else {
            window.history.back();
        }
    }

    function playlistReady() {
        try {
            var player = window.player1;
            if (!player || typeof player.getPlaylist !== "function") return false;
            var list = player.getPlaylist();
            return Array.isArray(list) && list.length > 0;
        } catch (e) {
            return false;
        }
    }

    function runPendingExitLoopAction() {
        var raw = null;
        try {
            raw = sessionStorage.getItem(EXIT_LOOP_ACTION_KEY);
            if (raw) sessionStorage.removeItem(EXIT_LOOP_ACTION_KEY);
        } catch (e) {}
        if (!raw || isLooping()) return;
        var data = null;
        try { data = JSON.parse(raw); } catch (e) { return; }
        if (!data || Date.now() - data.at > EXIT_LOOP_ACTION_MAX_AGE) return;
        var direction = data.direction;

        var started = Date.now();
        var waitForPlaylist = function () {
            if (playlistReady()) {
                // Let the playlist's own start-up (shuffle picks a video shortly after ready) settle first
                setTimeout(function () {
                    if (direction === "previous") {
                        if (typeof openPreviousVideoInPlaylist === "function") openPreviousVideoInPlaylist();
                    } else if (typeof openNextVideoInPlaylist === "function") {
                        openNextVideoInPlaylist();
                    }
                }, 1200);
                return;
            }
            if (Date.now() - started < 20000) setTimeout(waitForPlaylist, 200);
        };
        waitForPlaylist();
    }

    // Keys while the exit-loop modal is open. The main handler ignores keys while a dialog is open,
    // so this listener runs first (capture) and handles the matching shortcut itself.
    function onExitLoopModalKeyDown(event) {
        var modal = exitLoopModalEl();
        if (!modal || !exitLoopDirection || !modal.classList.contains("in")) return;
        if (event.ctrlKey || event.metaKey || event.altKey) return;
        var key = event.key;
        if (key !== "n" && key !== "N") return;
        var wantsPrevious = !!event.shiftKey;
        if ((exitLoopDirection === "previous") !== wantsPrevious) return;
        if (event.repeat) { event.preventDefault(); return; }
        event.preventDefault();
        event.stopPropagation();
        confirmExitLoop();
    }

    function favsQuery(selector) {
        var doc = favsDoc();
        if (!doc) return null;
        return doc.querySelector(selector);
    }

    function scrollToFavsElement(el) {
        if (!el) return false;
        if (typeof scrollPageToFavsElement === "function") {
            return scrollPageToFavsElement(el, "fast");
        }
        return false;
    }

    function scrollToPageElement(el) {
        if (!el) return;
        var top = Math.max(Math.round(el.getBoundingClientRect().top + window.scrollY - 8), 0);
        window.scrollTo({ top: top, behavior: reducedMotion() ? "auto" : "smooth" });
    }

    function jumpToCollections() {
        var panel = document.getElementById("fav-collections-panel");
        if (panel && panel.hidden && typeof openFavCollectionsPanel === "function") {
            openFavCollectionsPanel();
        }
        scrollToPageElement(document.getElementById("section-nav-parent") || panel);
    }

    function jumpToFavorites() {
        var el = favsQuery(".favs-controls .quick-filters") || favsQuery(".favs-controls");
        // Deferred like goToPlaylist: the favs scroll cancels itself on any keydown
        setTimeout(function () {
            if (el) {
                scrollToFavsElement(el);
            } else {
                scrollToPageElement(document.getElementById("favs-section"));
            }
        }, 0);
    }

    function jumpToPlaylists() {
        var el = favsQuery(".playlists-target") || favsQuery("#favs");
        setTimeout(function () {
            if (el) {
                scrollToFavsElement(el);
            } else {
                scrollToPageElement(document.getElementById("favs-wrapper"));
            }
        }, 0);
    }

    // The current playlist's link in the favorites list, only if it is shown (not filtered out). Does not change the filter.
    function visibleCurrentPlaylistLink() {
        var id = window.playlistId;
        if (!id || activePlaylistMissing()) return null;
        var doc = favsDoc();
        if (!doc) return null;
        var links = doc.querySelectorAll(".playlists-target [data-playlist-id]");
        for (var i = 0; i < links.length; i++) {
            if (links[i].getAttribute("data-playlist-id") !== String(id)) continue;
            var li = links[i].closest("li") || links[i];
            // Hidden by the filter (display: none), or inside a hidden parent
            if (li.getClientRects().length === 0) return null;
            return links[i];
        }
        return null;
    }

    // P: current playlist visible -> jump to and highlight it like the Scroll / "Scroll to playlist" button; otherwise Playlists
    function jumpToPlaylistsOrCurrentPlaylist() {
        if (visibleCurrentPlaylistLink() && typeof jumpToActivePlaylist === "function") {
            // Run after this keydown finishes: the playlist scroll cancels itself on any keydown
            setTimeout(function () {
                if (visibleCurrentPlaylistLink()) {
                    jumpToActivePlaylist();
                } else {
                    scrollToFavsElement(favsQuery(".playlists-target"));
                }
            }, 0);
            return;
        }
        jumpToPlaylists();
    }

    // ---------- bottom panel ----------

    function ensurePanel() {
        if (panelEl) return panelEl;
        panelEl = document.createElement("div");
        panelEl.id = "kb-shortcuts-lower-third";
        panelEl.className = "kb-shortcuts-lower-third";
        panelEl.hidden = true;
        panelEl.setAttribute("aria-hidden", "true");

        var box = document.createElement("div");
        box.className = "kb-shortcuts-panel";
        var list = document.createElement("ul");
        list.className = "kb-shortcuts-list";

        SHORTCUTS.forEach(function (item) {
            var li = document.createElement("li");
            var keys = document.createElement("span");
            keys.className = "kb-shortcuts-list__keys";
            item.keys.forEach(function (key, index) {
                if (index > 0) {
                    var or = document.createElement("span");
                    or.className = "kb-shortcuts-list__or";
                    or.textContent = item.or ? "/" : "+";
                    keys.appendChild(or);
                }
                var kbd = document.createElement("kbd");
                kbd.textContent = key;
                keys.appendChild(kbd);
            });
            var label = document.createElement("span");
            label.className = "kb-shortcuts-list__label";
            label.textContent = item.label;
            li.appendChild(keys);
            li.appendChild(label);
            list.appendChild(li);
        });

        box.appendChild(list);
        panelEl.appendChild(box);
        document.body.appendChild(panelEl);
        return panelEl;
    }

    function setPanelVisible(visible) {
        var next = !!visible;
        if (panelVisible === next) return;
        panelVisible = next;
        var el = ensurePanel();
        el.hidden = !next;
        el.classList.toggle("is-visible", next);
        el.setAttribute("aria-hidden", next ? "false" : "true");
    }

    function setShiftHints(next) {
        shiftHints = !!next;
    }

    function clearShiftHoldTimer() {
        if (!shiftHoldTimer) return;
        clearTimeout(shiftHoldTimer);
        shiftHoldTimer = 0;
    }

    function hidePanel() {
        clearShiftHoldTimer();
        setShiftHints(false);
        setPanelVisible(false);
    }

    function syncPanel(event) {
        if (focusInTextField(event.target)) {
            hidePanel();
            return;
        }

        var showShift = event.shiftKey && !event.ctrlKey && !event.altKey && !event.metaKey;
        var otherModifiers = event.ctrlKey || event.altKey || event.metaKey;

        if (showShift) {
            // Wait past a quick Shift + letter combo so the panel doesn't flash
            if (shiftHints) {
                setPanelVisible(true);
                return;
            }
            if (!shiftHoldTimer) {
                shiftHoldTimer = setTimeout(function () {
                    shiftHoldTimer = 0;
                    setShiftHints(true);
                    setPanelVisible(true);
                }, SHIFT_HOLD_MS);
            }
            return;
        }

        clearShiftHoldTimer();
        setShiftHints(false);
        setPanelVisible(otherModifiers);
    }

    // ---------- key handling ----------

    function onKeyDown(event) {
        syncPanel(event);

        if (event.defaultPrevented) return;
        if (event.ctrlKey || event.metaKey || event.altKey) return;
        if (event.repeat || event.isComposing) return;
        if (focusInTextField(event.target)) return;
        if (dialogOpen()) return;

        var key = event.key;
        var handled = true;

        switch (key) {
            case "l":
            case "L":
            case "o":
            case "O":
                toggleLoop();
                break;
            case "m":
            case "M":
                toggleMute();
                break;
            case "n":
            case "N":
                // Shift+N reports key "N"; check shiftKey so Caps Lock doesn't matter
                if (event.shiftKey) {
                    goToPreviousVideo();
                } else {
                    goToNextVideo();
                }
                break;
            case "ArrowDown":
                if (event.shiftKey) { handled = false; break; }
                goToPlaylist();
                break;
            case "ArrowUp":
                if (event.shiftKey) { handled = false; break; }
                goBackUp();
                break;
            case "c":
            case "C":
                jumpToCollections();
                break;
            case "s":
            case "S":
            case "f":
            case "F":
                jumpToFavorites();
                break;
            case "p":
            case "P":
                jumpToPlaylistsOrCurrentPlaylist();
                break;
            default:
                handled = false;
        }

        if (handled) {
            event.preventDefault();
        }
    }

    function onKeyUp(event) {
        syncPanel(event);
    }

    function bindDoc(doc) {
        if (!doc || boundDocs.indexOf(doc) !== -1) return;
        boundDocs.push(doc);
        doc.addEventListener("keydown", onKeyDown);
        doc.addEventListener("keyup", onKeyUp);
    }

    function bindFavsIframe() {
        var frame = favsIframe();
        if (!frame) return;
        var attach = function () {
            var doc = favsDoc();
            if (doc) bindDoc(doc);
        };
        frame.addEventListener("load", attach);
        attach();
    }

    function init() {
        bindDoc(document);
        bindFavsIframe();
        // The iframe is added on document ready, so look again if it wasn't there yet
        if (!favsIframe()) {
            window.addEventListener("load", bindFavsIframe);
            setTimeout(bindFavsIframe, 500);
        }

        window.addEventListener("blur", hidePanel);
        document.addEventListener("visibilitychange", function () {
            if (document.hidden) hidePanel();
        });
        window.addEventListener("pagehide", hidePanel);

        showPendingToast();
        runPendingExitLoopAction();
        document.addEventListener("keydown", onExitLoopModalKeyDown, true);
        var exitLoopModal = exitLoopModalEl();
        if (exitLoopModal && window.jQuery) {
            window.jQuery(exitLoopModal).on("hidden.bs.modal", function () { exitLoopDirection = null; });
            window.jQuery(exitLoopModal).on("click", "[data-exit-loop-confirm]", function () { confirmExitLoop(); });
        }
        // Coming back from the browser's back/forward cache after leaving loop
        window.addEventListener("pageshow", function (event) {
            if (event.persisted) {
                showPendingToast();
                runPendingExitLoopAction();
            }
        });
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", init);
    } else {
        init();
    }
})();
