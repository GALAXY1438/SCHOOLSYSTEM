/* MONO THEME — shared toggle logic + grayscale chart palette */
(function () {
    'use strict';

    var STORAGE_KEY = 'sms_theme';
    /* Preference cycle: light -> dark -> system (follows the operating system). */
    var NEXT_MODE  = { light: 'dark', dark: 'system', system: 'light' };

    function prefersDark() {
        return !!(window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches);
    }

    /* Resolve a stored mode (light | dark | system) to the appearance to paint. */
    function resolve(mode) {
        if (mode === 'light' || mode === 'dark') return mode;
        return prefersDark() ? 'dark' : 'light';
    }

    /* Stored preference, defaulting to following the operating system. */
    function mode() {
        var m = null;
        try { m = localStorage.getItem(STORAGE_KEY); } catch (e) {}
        if (m !== 'light' && m !== 'dark' && m !== 'system') {
            m = document.documentElement.getAttribute('data-theme-mode');
        }
        return (m === 'light' || m === 'dark' || m === 'system') ? m : 'system';
    }

    function current() {
        return document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
    }

    function syncUi(m) {
        var applied  = resolve(m);
        var iconName = applied === 'dark' ? 'mi-light_mode' : 'mi-dark_mode';
        var label    = m === 'system' ? 'System' : (m === 'dark' ? 'Dark' : 'Light');
        var icon = document.getElementById('themeIcon');
        if (icon) icon.className = 'mi ' + iconName;
        var labelEl = document.getElementById('themeLabel');
        if (labelEl) labelEl.textContent = label;
        var btn = document.getElementById('themeToggleBtn');
        if (btn) {
            btn.setAttribute('aria-pressed', applied === 'dark' ? 'true' : 'false');
            btn.setAttribute('title', 'Theme: ' + label);
        }
        var meta = document.querySelector('meta[name="theme-color"]');
        if (meta) meta.setAttribute('content', applied === 'dark' ? '#0a0a0a' : '#ffffff');
        document.querySelectorAll('[data-theme-icon]').forEach(function (el) {
            el.className = 'mi ' + iconName;
        });
    }

    function apply(m) {
        if (m !== 'light' && m !== 'dark' && m !== 'system') m = 'system';
        var applied = resolve(m);
        document.documentElement.setAttribute('data-theme-mode', m);
        document.documentElement.setAttribute('data-theme', applied);
        try { localStorage.setItem(STORAGE_KEY, m); } catch (e) {}
        syncUi(m);
        recolorCharts(applied);
    }

    function toggle() {
        apply(NEXT_MODE[mode()] || 'light');
    }

    /* One-time migration: before "system" existed the app wrote a stored 'light'
       default on every page load, so a stored 'light' is indistinguishable from
       "never chosen". Treat it as no preference and start following the OS;
       an explicit 'dark' choice is preserved. */
    (function migrateOldDefault() {
        try {
            var MARK = STORAGE_KEY + '_auto';
            if (localStorage.getItem(MARK) === '1') return;
            localStorage.setItem(MARK, '1');
            if (localStorage.getItem(STORAGE_KEY) === 'light') {
                localStorage.setItem(STORAGE_KEY, 'system');
                document.documentElement.setAttribute('data-theme-mode', 'system');
                document.documentElement.setAttribute('data-theme', resolve('system'));
            }
        } catch (e) {}
    })();

    var monoColors = {
        light: ['#111111', '#3a3a3a', '#5c5c5c', '#7a7a7a', '#9a9a9a', '#b5b5b5', '#cfcfcf', '#e2e2e2'],
        dark:  ['#f5f5f5', '#d6d6d6', '#b8b8b8', '#9a9a9a', '#7d7d7d', '#646464', '#4c4c4c', '#363636']
    };

    function recolorCharts(theme) {
        if (typeof Chart === 'undefined') return;
        var palette = monoColors[theme === 'dark' ? 'dark' : 'light'];
        var line = theme === 'dark' ? '#2b2b2b' : '#dedede';
        Chart.defaults.color = theme === 'dark' ? '#c7c7c7' : '#4a4a4a';
        Chart.defaults.borderColor = line;
        Object.keys(Chart.instances || {}).forEach(function (id) {
            var chart = Chart.instances[id];
            if (!chart || !chart.data || !chart.data.datasets) return;
            chart.data.datasets.forEach(function (ds, i) {
                var c = palette[i % palette.length];
                if (ds.type === 'line' || (chart.config && chart.config.type === 'line')) {
                    ds.borderColor = c;
                    ds.pointBackgroundColor = c;
                    ds.backgroundColor = theme === 'dark' ? 'rgba(245,245,245,0.10)' : 'rgba(17,17,17,0.06)';
                } else if (ds.backgroundColor && typeof ds.backgroundColor === 'string') {
                    ds.backgroundColor = c;
                    ds.borderColor = c;
                } else if (Array.isArray(ds.backgroundColor)) {
                    ds.backgroundColor = palette.slice(0, ds.backgroundColor.length);
                } else {
                    ds.backgroundColor = palette;
                }
                if (!ds.originalLabelColor) ds.originalLabelColor = ds.label;
            });
            if (chart.options && chart.options.scales) {
                Object.keys(chart.options.scales).forEach(function (k) {
                    var sc = chart.options.scales[k];
                    if (sc.grid) sc.grid.color = line;
                    if (sc.ticks) sc.ticks.color = Chart.defaults.color;
                });
            }
            chart.update('none');
        });
    }

    window.applyTheme = apply;
    window.toggleTheme = toggle;
    window.monoTheme = { apply: apply, toggle: toggle, current: current, mode: mode, resolve: resolve, palette: monoColors };

    function init() {
        syncUi(mode());
        /* While following the system, repaint when the OS switches appearance. */
        if (window.matchMedia) {
            var mq = window.matchMedia('(prefers-color-scheme: dark)');
            var onScheme = function () { if (mode() === 'system') apply('system'); };
            if (mq.addEventListener) mq.addEventListener('change', onScheme);
            else if (mq.addListener) mq.addListener(onScheme);
        }
        var bootCleared = false;
        var clearBoot = function () {
            if (bootCleared) return;
            bootCleared = true;
            document.documentElement.classList.remove('theme-booting');
        };
        requestAnimationFrame(function () { requestAnimationFrame(clearBoot); });
        setTimeout(clearBoot, 300);
        window.addEventListener('load', clearBoot);
        if (document.readyState === 'complete') {
            recolorCharts(current());
        } else {
            window.addEventListener('load', function () { recolorCharts(current()); });
        }
        if (typeof Chart !== 'undefined' && Chart.defaults) {
            Chart.defaults.color = current() === 'dark' ? '#c7c7c7' : '#4a4a4a';
            Chart.defaults.borderColor = current() === 'dark' ? '#2b2b2b' : '#dedede';
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
