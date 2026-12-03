// ============================================================
// darkmode.js — Dark / Light Mode Toggle  (USER)
// Drop this script anywhere after <body>. Works standalone.
// ============================================================

(function () {
    'use strict';

    var STORAGE_KEY = 'moviemet_theme';
    var DEFAULT_THEME = 'dark'; // site default

    // ── Apply theme immediately (before paint) ────────────────
    function applyTheme(theme) {
        document.documentElement.setAttribute('data-theme', theme);
        localStorage.setItem(STORAGE_KEY, theme);
        updateAllToggles(theme);
    }

    function getStoredTheme() {
        return localStorage.getItem(STORAGE_KEY) || DEFAULT_THEME;
    }

    function toggleTheme() {
        var current = document.documentElement.getAttribute('data-theme') || DEFAULT_THEME;
        applyTheme(current === 'dark' ? 'light' : 'dark');
    }

    function updateAllToggles(theme) {
        document.querySelectorAll('.dm-toggle').forEach(function (btn) {
            var icon  = btn.querySelector('.dm-icon');
            var label = btn.querySelector('.dm-label');
            if (icon)  icon.textContent  = theme === 'dark' ? '☀️' : '🌙';
            if (label) label.textContent = theme === 'dark' ? 'Light' : 'Dark';
            btn.setAttribute('title', theme === 'dark' ? 'Switch to light mode' : 'Switch to dark mode');
        });
    }

    // ── Build toggle button HTML ──────────────────────────────
    function createToggleBtn() {
        var btn = document.createElement('button');
        btn.className = 'dm-toggle';
        btn.setAttribute('aria-label', 'Toggle theme');
        btn.innerHTML = '<span class="dm-icon">☀️</span><span class="dm-label">Light</span>';
        btn.addEventListener('click', toggleTheme);
        return btn;
    }

    // ── Inject into navbar if .navbar-actions found ───────────
    function injectIntoNavbar() {
        var targets = document.querySelectorAll('.navbar-actions, .nav-actions, .navbar-right, [data-dm-inject]');
        if (targets.length > 0) {
            targets.forEach(function (t) {
                if (!t.querySelector('.dm-toggle')) {
                    t.insertBefore(createToggleBtn(), t.firstChild);
                }
            });
        } else {
            // Fallback: fixed position toggle
            var fixed = createToggleBtn();
            fixed.style.cssText = 'position:fixed;bottom:24px;right:24px;z-index:9999;background:var(--bg-card);box-shadow:0 4px 20px rgba(0,0,0,0.4);padding:8px 16px;';
            document.body.appendChild(fixed);
        }
    }

    // ── Init ─────────────────────────────────────────────────
    // Apply stored theme synchronously on first load
    applyTheme(getStoredTheme());

    // Inject toggle once DOM is ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', injectIntoNavbar);
    } else {
        injectIntoNavbar();
    }

    // Expose global API
    window.MoviemetTheme = {
        toggle: toggleTheme,
        set: applyTheme,
        get: function () { return document.documentElement.getAttribute('data-theme'); }
    };
})();
