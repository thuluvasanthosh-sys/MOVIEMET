/* ============================================================
   theme.js — Dark / Light Mode Toggle
   Include this after style.css and before </body>
   ============================================================ */

(function () {
    'use strict';

    var STORAGE_KEY = 'moviemet_theme';
    var root = document.documentElement;

    /* ── Apply a theme ─────────────────────────────────────── */
    function applyTheme(theme) {
        if (theme === 'light') {
            root.setAttribute('data-theme', 'light');
        } else {
            root.removeAttribute('data-theme');
        }
        localStorage.setItem(STORAGE_KEY, theme);
        updateToggleButtons(theme);
    }

    /* ── Update all toggle button icons / labels ───────────── */
    function updateToggleButtons(theme) {
        document.querySelectorAll('.theme-toggle-btn').forEach(function (btn) {
            var isDark = (theme !== 'light');
            btn.innerHTML = isDark
                ? '<span class="theme-icon">☀️</span><span class="theme-label">Light Mode</span>'
                : '<span class="theme-icon">🌙</span><span class="theme-label">Dark Mode</span>';
            btn.setAttribute('title', isDark ? 'Switch to Light Mode' : 'Switch to Dark Mode');
            btn.setAttribute('data-theme', isDark ? 'dark' : 'light');
        });
    }

    /* ── Toggle handler ────────────────────────────────────── */
    function toggleTheme() {
        var current = localStorage.getItem(STORAGE_KEY) || 'dark';
        applyTheme(current === 'dark' ? 'light' : 'dark');
    }

    /* ── Init on DOM ready ─────────────────────────────────── */
    function init() {
        var saved = localStorage.getItem(STORAGE_KEY);
        var preferred = (saved === 'light') ? 'light' : 'dark';
        applyTheme(preferred);

        /* Attach click handlers to any existing buttons */
        document.querySelectorAll('.theme-toggle-btn').forEach(function (btn) {
            btn.addEventListener('click', toggleTheme);
        });

        /* Observe dynamically injected buttons */
        if (window.MutationObserver) {
            new MutationObserver(function (mutations) {
                mutations.forEach(function (m) {
                    m.addedNodes.forEach(function (node) {
                        if (node.nodeType !== 1) return;
                        var btns = node.querySelectorAll ? node.querySelectorAll('.theme-toggle-btn') : [];
                        btns.forEach(function (b) {
                            b.removeEventListener('click', toggleTheme);
                            b.addEventListener('click', toggleTheme);
                            updateToggleButtons(localStorage.getItem(STORAGE_KEY) || 'dark');
                        });
                        if (node.classList && node.classList.contains('theme-toggle-btn')) {
                            node.removeEventListener('click', toggleTheme);
                            node.addEventListener('click', toggleTheme);
                            updateToggleButtons(localStorage.getItem(STORAGE_KEY) || 'dark');
                        }
                    });
                });
            }).observe(document.body, { childList: true, subtree: true });
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

    /* ── Expose globally so PHP pages can call it ──────────── */
    window.moviemetTheme = { toggle: toggleTheme, apply: applyTheme };
})();
