/* ============================================================
   ROW ACTIONS MENU (auto)
   Any table with an "Actions" column gets its action buttons
   collapsed into one Actions menu.
   Original controls are kept hidden in place, so inline onclick
   handlers and nested POST forms continue to work unchanged.
   ============================================================ */
(function () {
    'use strict';

    var HEADER_RE = /^(actions?|manage|operations?)\b/i;

    var ICON_LABEL = {
        visibility: 'View',
        edit: 'Edit',
        delete: 'Delete',
        add: 'Add',
        add_circle: 'Add',
        refresh: 'Reset',
        restart_alt: 'Reset',
        download: 'Download',
        print: 'Print',
        check_circle: 'Approve',
        cancel: 'Reject',
        more_vert: 'More',
        arrow_forward: 'Open',
        payments: 'Pay'
    };

    var ICON_RULES = [
        [/print/i, 'print'],
        [/download|export/i, 'download'],
        [/delete|remove|trash|clear/i, 'delete'],
        [/reset|restart|refresh/i, 'restart_alt'],
        [/edit|update|modify|rename/i, 'edit'],
        [/view|details?|show|preview|inspect/i, 'visibility'],
        [/approve|activate|enable|publish/i, 'check_circle'],
        [/reject|deactivate|disable|suspend|block/i, 'cancel'],
        [/sms|message|notify|remind/i, 'sms'],
        [/pay|fee/i, 'payments'],
        [/add|create|new|assign|enroll/i, 'add'],
        [/open|go to|continue/i, 'arrow_forward']
    ];

    function iconNameOf(el) {
        var ic = el.querySelector ? el.querySelector('.mi') : null;
        if (!ic) return '';
        // Icons are declared through a class (e.g. class="mi mi-delete"), so the
        // element itself is usually empty. Fall back to text for legacy markup.
        var fromClass = (ic.className || '').match(/(?:^|\s)mi-([a-z0-9_]+)/i);
        if (fromClass) return fromClass[1];
        var text = (ic.textContent || '').trim();
        return /^[a-z0-9_]+$/i.test(text) ? text : '';
    }

    /* Only apply a class when icons.css actually defines it; a bare ".mi" paints
       as a solid block because the mask variable is never set. */
    var iconExistsCache = {};
    function iconClassExists(name) {
        if (Object.prototype.hasOwnProperty.call(iconExistsCache, name)) {
            return iconExistsCache[name];
        }
        var probe = document.createElement('span');
        probe.className = 'mi mi-' + name;
        probe.style.cssText = 'position:absolute;left:-9999px;top:-9999px;width:1px;height:1px;opacity:0;pointer-events:none;';
        (document.body || document.documentElement).appendChild(probe);
        var mask = window.getComputedStyle(probe).getPropertyValue('--mi').trim();
        probe.parentNode.removeChild(probe);
        return (iconExistsCache[name] = mask !== '');
    }

    function labelOf(el) {
        var explicit = (el.getAttribute('data-label') || el.getAttribute('aria-label') || el.getAttribute('title') || '').trim();
        if (explicit) return explicit;
        if (el.value && (el.tagName === 'INPUT')) return el.value.trim();

        var icon = iconNameOf(el);
        var clone = el.cloneNode(true);
        clone.querySelectorAll('.mi').forEach(function (n) { n.parentNode.removeChild(n); });
        var text = (clone.textContent || '').replace(/\s+/g, ' ').trim();
        if (text) return text;
        if (icon && ICON_LABEL[icon]) return ICON_LABEL[icon];
        if (icon) return icon.replace(/_/g, ' ').replace(/\b\w/g, function (c) { return c.toUpperCase(); });
        return 'Action';
    }

    function iconFor(el, label) {
        var icon = iconNameOf(el);
        if (icon) return icon;
        for (var i = 0; i < ICON_RULES.length; i++) {
            if (ICON_RULES[i][0].test(label)) return ICON_RULES[i][1];
        }
        return 'chevron_right';
    }

    function isDanger(el, label) {
        var cls = el.className && el.className.baseVal !== undefined ? el.className.baseVal : (el.className || '');
        return /danger|delete|remove|reject|dangerous/i.test(cls + ' ' + label);
    }

    function closeAll() {
        document.querySelectorAll('.ra-wrap.open').forEach(function (wrap) {
            wrap.classList.remove('open');
            var btn = wrap.querySelector('.ra-btn');
            if (btn) btn.setAttribute('aria-expanded', 'false');
        });
    }

    function positionMenu(wrap) {
        var btn = wrap.querySelector('.ra-btn');
        var menu = wrap.querySelector('.ra-menu');
        if (!btn || !menu) return;
        var r = btn.getBoundingClientRect();
        menu.style.left = '0px';
        menu.style.top = '0px';
        var mw = menu.offsetWidth;
        var mh = menu.offsetHeight;
        var left = Math.min(r.right - mw, window.innerWidth - mw - 8);
        left = Math.max(8, left);
        var top = r.bottom + 4;
        if (top + mh > window.innerHeight - 8) {
            top = Math.max(8, r.top - mh - 4);
        }
        menu.style.left = left + 'px';
        menu.style.top = top + 'px';
    }

    function toggle(wrap) {
        var isOpen = wrap.classList.contains('open');
        closeAll();
        if (!isOpen) {
            wrap.classList.add('open');
            var btn = wrap.querySelector('.ra-btn');
            if (btn) btn.setAttribute('aria-expanded', 'true');
            positionMenu(wrap);
        }
    }

    function buildMenu(cell, controls) {
        var wrap = document.createElement('div');
        wrap.className = 'ra-wrap';

        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'ra-btn';
        btn.setAttribute('aria-haspopup', 'true');
        btn.setAttribute('aria-expanded', 'false');
        btn.title = 'Row actions';
        btn.innerHTML = '<span>Actions</span><span class="mi mi-expand_more"></span>';
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            toggle(wrap);
        });

        var menu = document.createElement('div');
        menu.className = 'ra-menu';
        menu.setAttribute('role', 'menu');

        var separated = false;
        controls.forEach(function (orig) {
            var label = labelOf(orig);
            var danger = isDanger(orig, label);

            if (danger && !separated && menu.children.length > 0) {
                var sep = document.createElement('div');
                sep.className = 'ra-sep';
                menu.appendChild(sep);
                separated = true;
            }

            var item = document.createElement('button');
            item.type = 'button';
            item.className = 'ra-item' + (danger ? ' is-danger' : '');
            item.setAttribute('role', 'menuitem');
            var icon = document.createElement('span');
            var iconName = iconFor(orig, label);
            if (!iconClassExists(iconName)) iconName = 'chevron_right';
            icon.className = 'mi mi-' + iconName;
            var text = document.createElement('span');
            text.className = 'ra-item-label';
            text.textContent = label;
            item.appendChild(icon);
            item.appendChild(text);
            item.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                closeAll();
                orig.click();
            });
            menu.appendChild(item);

            orig.classList.add('ra-original');
        });

        wrap.appendChild(btn);
        wrap.appendChild(menu);
        cell.appendChild(wrap);
    }

    function enhanceTable(table) {
        var headers = table.querySelectorAll('thead th');
        var index = -1;
        for (var i = 0; i < headers.length; i++) {
            if (HEADER_RE.test(headers[i].textContent.trim())) { index = i; break; }
        }
        if (index === -1) return;

        table.querySelectorAll('tbody tr').forEach(function (row) {
            var cell = row.children[index];
            if (!cell || cell.dataset.raDone) return;
            cell.dataset.raDone = '1';
            if (cell.querySelector('.ra-wrap') || cell.querySelector('.row-actions')) return;

            var controls = Array.prototype.filter.call(
                cell.querySelectorAll('button, a[href], input[type="submit"], input[type="button"]'),
                function (el) { return !el.disabled; }
            );
            if (controls.length === 0) return;

            buildMenu(cell, controls);
        });
    }

    function enhance() {
        document.querySelectorAll('table').forEach(enhanceTable);
    }

    document.addEventListener('click', function (e) {
        if (!e.target.closest('.ra-wrap')) closeAll();
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') closeAll();
    });
    window.addEventListener('scroll', closeAll, true);
    window.addEventListener('resize', closeAll);

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', enhance);
    } else {
        enhance();
    }

    /* Catch rows added later (AJAX-rendered tables) */
    var pending = null;
    var observer = new MutationObserver(function (mutations) {
        for (var i = 0; i < mutations.length; i++) {
            if (mutations[i].addedNodes.length) {
                clearTimeout(pending);
                pending = setTimeout(enhance, 120);
                return;
            }
        }
    });
    observer.observe(document.documentElement, { childList: true, subtree: true });

    window.smsRowActions = { enhance: enhance };
})();
