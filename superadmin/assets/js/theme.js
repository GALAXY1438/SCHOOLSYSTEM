/* MONO THEME — shared toggle logic + grayscale chart palette */
(function () {
    'use strict';

    var STORAGE_KEY = 'sms_theme';

    function current() {
        return document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
    }

    function syncUi(theme) {
        var icon = document.getElementById('themeIcon');
        if (icon) icon.className = 'mi ' + (theme === 'dark' ? 'mi-light_mode' : 'mi-dark_mode');
        var btn = document.getElementById('themeToggleBtn');
        if (btn) btn.setAttribute('aria-pressed', theme === 'dark' ? 'true' : 'false');
        var meta = document.querySelector('meta[name="theme-color"]');
        if (meta) meta.setAttribute('content', theme === 'dark' ? '#0a0a0a' : '#ffffff');
        document.querySelectorAll('[data-theme-icon]').forEach(function (el) {
            el.className = 'mi ' + (theme === 'dark' ? 'mi-light_mode' : 'mi-dark_mode');
        });
    }

    function apply(theme) {
        theme = theme === 'dark' ? 'dark' : 'light';
        document.documentElement.setAttribute('data-theme', theme);
        try { localStorage.setItem(STORAGE_KEY, theme); } catch (e) {}
        syncUi(theme);
        recolorCharts(theme);
    }

    function toggle() {
        apply(current() === 'dark' ? 'light' : 'dark');
    }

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
    window.monoTheme = { apply: apply, toggle: toggle, current: current, palette: monoColors };

    function init() {
        syncUi(current());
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
