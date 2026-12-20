/*
 * Data Import / Export module (shared)
 * ------------------------------------------------------------
 * Declarative usage on any page — add attributes to a data table:
 *   <table data-export data-import="users" data-export-title="Users">
 * The module auto-injects an Export / Import toolbar above the table.
 *
 * Export: choose columns in a modal, then download CSV / XLS / XLSX / PDF.
 *         PDF is a professional A4 report with the school logo and details.
 * Import: upload CSV / XLS / XLSX, preview, then save via api_data_io.php.
 */
(function () {
    'use strict';

    var SCHOOL = window.SMS_SCHOOL || {};
    var API = 'api_data_io.php';
    var overlay = null;
    var current = null;
    var importState = null;

    function q(sel, root) { return (root || document).querySelector(sel); }
    function qa(sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); }
    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
        });
    }
    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function dateStamp() {
        var d = new Date();
        return d.getFullYear() + pad(d.getMonth() + 1) + pad(d.getDate());
    }
    function nowText() {
        var d = new Date();
        return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) + ' ' + pad(d.getHours()) + ':' + pad(d.getMinutes());
    }

    /* ───────────────────────── table reading ───────────────────────── */
    function cellText(td) {
        if (!td) return '';
        var clone = td.cloneNode(true);
        qa('button, a, input, select, svg, script, style, .mi, .row-actions-menu, .dio-toolbar', clone)
            .forEach(function (n) { if (n.parentNode) n.parentNode.removeChild(n); });
        var html = clone.innerHTML
            .replace(/<\/(div|p|li|h[1-6]|td)>/gi, ' ')
            .replace(/<br\s*\/?>/gi, ' ');
        var tmp = document.createElement('div');
        tmp.innerHTML = html;
        return (tmp.textContent || '').replace(/\s+/g, ' ').trim();
    }

    function readTable(table) {
        var headRow = table.querySelector('thead tr:last-child') || table.querySelector('thead tr');
        var ths = headRow ? qa('th', headRow) : [];
        var columns = ths.map(function (th, i) {
            var label = (th.textContent || '').replace(/\s+/g, ' ').trim();
            var skip = th.hasAttribute('data-export-skip') || /^(actions?|manage)$/i.test(label) || !label;
            return { index: i, label: label || ('Column ' + (i + 1)), skip: skip };
        });
        var onlyVisible = table.hasAttribute('data-export-visible');
        var rows = [];
        qa('tbody tr', table).forEach(function (tr) {
            if (onlyVisible && tr.style.display === 'none') return;
            var tds = qa('td', tr);
            if (!tds.length) return;
            if (tds.length === 1 && tds[0].hasAttribute('colspan')) return;
            rows.push(columns.map(function (c) { return cellText(tds[c.index]); }));
        });
        return { columns: columns, rows: rows };
    }

    /* ───────────────────────── modal shell ───────────────────────── */
    function ensureOverlay() {
        if (overlay) return overlay;
        overlay = document.createElement('div');
        overlay.className = 'dio-overlay';
        overlay.innerHTML = '<div class="dio-modal" role="dialog" aria-modal="true"></div>';
        overlay.addEventListener('click', function (e) { if (e.target === overlay) close(); });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && overlay.classList.contains('show')) close(); });
        document.body.appendChild(overlay);
        return overlay;
    }
    function box() { return overlay.querySelector('.dio-modal'); }
    function open(html) {
        ensureOverlay();
        box().innerHTML = html;
        overlay.classList.add('show');
        document.body.style.overflow = 'hidden';
    }
    function close() {
        if (overlay) overlay.classList.remove('show');
        document.body.style.overflow = '';
        current = null;
        importState = null;
    }

    /* ───────────────────────── export ───────────────────────── */
    function openExport(opts) {
        var table = typeof opts.table === 'string' ? q(opts.table) : opts.table;
        if (!table) { alert('Export: table not found on this page.'); return; }
        var data = readTable(table);
        var cols = data.columns.filter(function (c) { return !c.skip; });
        if (!cols.length) { alert('Export: no exportable columns found.'); return; }
        current = { title: opts.title || document.title, columns: cols, rows: data.rows };

        var boxes = cols.map(function (c, i) {
            return '<label class="dio-col"><input type="checkbox" checked data-i="' + i + '"><span>' + esc(c.label) + '</span></label>';
        }).join('');
        var defaultName = String(opts.title || 'report').replace(/[^a-z0-9]+/gi, '_').replace(/^_+|_+$/g, '').toLowerCase() + '_' + dateStamp();

        open(
            '<div class="dio-head"><h3>Export — ' + esc(opts.title || 'Report') + '</h3><button type="button" class="dio-close">&times;</button></div>' +
            '<div class="dio-body">' +
                '<p class="dio-sub">' + data.rows.length + ' record(s). Tick the columns to include, then choose a format.</p>' +
                '<div class="dio-field"><label>File name</label><input type="text" id="dioFile" value="' + esc(defaultName) + '"></div>' +
                '<div style="display:flex;justify-content:space-between;align-items:center;margin-top:8px;">' +
                    '<label style="font-size:12.5px;font-weight:600;">Columns</label>' +
                    '<span><button type="button" class="dio-btn" id="dioAll" style="padding:5px 10px;">Select all</button> ' +
                    '<button type="button" class="dio-btn" id="dioNone" style="padding:5px 10px;">Clear</button></span>' +
                '</div>' +
                '<div class="dio-cols">' + boxes + '</div>' +
                '<div class="dio-note">PDF produces a printable report with the school logo and details.</div>' +
            '</div>' +
            '<div class="dio-foot dio-actions">' +
                '<button type="button" class="dio-btn" data-fmt="csv"><span class="mi mi-download"></span> CSV</button>' +
                '<button type="button" class="dio-btn" data-fmt="xls"><span class="mi mi-download"></span> Excel (XLS)</button>' +
                '<button type="button" class="dio-btn primary" data-fmt="xlsx"><span class="mi mi-download"></span> Excel (XLSX)</button>' +
                '<button type="button" class="dio-btn" data-fmt="pdf"><span class="mi mi-download"></span> PDF</button>' +
            '</div>'
        );

        q('.dio-close', box()).addEventListener('click', close);
        q('#dioAll', box()).addEventListener('click', function () { qa('.dio-col input', box()).forEach(function (b) { b.checked = true; }); });
        q('#dioNone', box()).addEventListener('click', function () { qa('.dio-col input', box()).forEach(function (b) { b.checked = false; }); });
        qa('[data-fmt]', box()).forEach(function (b) {
            b.addEventListener('click', function () { runExport(b.getAttribute('data-fmt')); });
        });
    }

    function selectedCols() {
        return qa('.dio-col input', box())
            .filter(function (b) { return b.checked; })
            .map(function (b) { return current.columns[parseInt(b.getAttribute('data-i'), 10)]; });
    }

    function runExport(fmt) {
        var cols = selectedCols();
        if (!cols.length) { alert('Please select at least one column.'); return; }
        var name = (q('#dioFile', box()).value || 'report').trim().replace(/[\\/:*?"<>|]+/g, '_');
        var matrix = [cols.map(function (c) { return c.label; })]
            .concat(current.rows.map(function (r) { return cols.map(function (c) { return r[c.index]; }); }));

        if (fmt === 'csv') {
            download(name + '.csv', csvText(matrix), 'text/csv;charset=utf-8');
        } else if (fmt === 'xls' || fmt === 'xlsx') {
            exportExcel(matrix, name, fmt);
        } else if (fmt === 'pdf') {
            printPdf(current.title, cols, current.rows, name);
        }
    }

    function csvText(matrix) {
        return '\ufeff' + matrix.map(function (r) {
            return r.map(function (c) {
                var s = String(c == null ? '' : c);
                return /[",\n\r]/.test(s) ? '"' + s.replace(/"/g, '""') + '"' : s;
            }).join(',');
        }).join('\r\n');
    }

    function excelHtml(matrix) {
        var body = matrix.map(function (r) {
            return '<tr>' + r.map(function (c) { return '<td>' + esc(c == null ? '' : c) + '</td>'; }).join('') + '</tr>';
        }).join('');
        return '<html xmlns:x="urn:schemas-microsoft-com:office:excel"><head><meta charset="utf-8">' +
            '<!--[if gte mso 9]><xml><x:ExcelWorkbook><x:ExcelWorksheets><x:ExcelWorksheet>' +
            '<x:Name>Report</x:Name><x:WorksheetOptions><x:DisplayGridlines/></x:WorksheetOptions>' +
            '</x:ExcelWorksheet></x:ExcelWorksheets></x:ExcelWorkbook></xml><![endif]--></head>' +
            '<body><table border="1" cellspacing="0">' + body + '</table></body></html>';
    }

    function exportExcel(matrix, name, fmt) {
        if (window.XLSX) {
            try {
                var ws = XLSX.utils.aoa_to_sheet(matrix);
                ws['!cols'] = matrix[0].map(function (h, i) {
                    var w = String(h).length;
                    matrix.forEach(function (r) { w = Math.max(w, String(r[i] == null ? '' : r[i]).length); });
                    return { wch: Math.min(Math.max(w + 2, 8), 45) };
                });
                var wb = XLSX.utils.book_new();
                XLSX.utils.book_append_sheet(wb, ws, 'Report');
                if (fmt === 'xls') {
                    XLSX.writeFile(wb, name + '.xls', { bookType: 'biff8' });
                } else {
                    XLSX.writeFile(wb, name + '.xlsx');
                }
                return;
            } catch (err) { /* fall through to HTML fallback */ }
        }
        download(name + '.xls', excelHtml(matrix), 'application/vnd.ms-excel;charset=utf-8');
        if (fmt === 'xlsx') {
            alert('Spreadsheet library unavailable — downloaded an Excel-compatible .xls file instead.');
        }
    }

    function download(filename, content, mime) {
        var blob = new Blob([content], { type: mime || 'application/octet-stream' });
        var url = URL.createObjectURL(blob);
        var a = document.createElement('a');
        a.href = url;
        a.download = filename;
        document.body.appendChild(a);
        a.click();
        setTimeout(function () { URL.revokeObjectURL(url); if (a.parentNode) a.parentNode.removeChild(a); }, 2000);
    }

    /* ───────────────────────── PDF (browser print) ───────────────────────── */
    function absUrl(url) {
        if (!url) return '';
        if (/^(https?:|data:)/i.test(url)) return url;
        if (url.charAt(0) === '/') return location.origin + url;
        var base = SCHOOL.base || '/';
        if (base.charAt(base.length - 1) !== '/') base += '/';
        return location.origin + base + String(url).replace(/^\/+/, '');
    }

    function printCss() {
        return '' +
            '@page { size: A4 portrait; margin: 14mm 12mm 16mm; }' +
            '* { box-sizing: border-box; }' +
            'body { font-family: "Segoe UI", Arial, Helvetica, sans-serif; color: #111; margin: 0; }' +
            '.rpt-head { display: flex; align-items: center; gap: 14px; border-bottom: 3px solid #111; padding-bottom: 10px; }' +
            '.rpt-logo { width: 64px; height: 64px; object-fit: contain; }' +
            '.rpt-name { font-size: 20px; font-weight: 800; letter-spacing: .3px; }' +
            '.rpt-motto { font-size: 12px; font-style: italic; color: #444; margin-top: 2px; }' +
            '.rpt-meta-line { font-size: 11px; color: #555; margin-top: 4px; }' +
            '.rpt-title { font-size: 16px; font-weight: 700; margin: 16px 0 6px; text-transform: uppercase; letter-spacing: .5px; }' +
            '.rpt-info { display: flex; flex-wrap: wrap; gap: 6px 20px; font-size: 11px; color: #444; margin-bottom: 10px; }' +
            '.rpt-table { width: 100%; border-collapse: collapse; }' +
            '.rpt-table thead { display: table-header-group; }' +
            '.rpt-table th { background: #111; color: #fff; font-size: 10px; text-transform: uppercase; letter-spacing: .3px; padding: 7px 8px; text-align: left; border: 1px solid #111; }' +
            '.rpt-table td { font-size: 10.5px; padding: 6px 8px; border: 1px solid #d0d0d0; vertical-align: top; }' +
            '.rpt-table tbody tr:nth-child(even) td { background: #f7f7f7; }' +
            '.rpt-foot { position: fixed; bottom: 6mm; left: 12mm; right: 12mm; border-top: 1px solid #ccc; padding-top: 4px; font-size: 9px; color: #666; display: flex; justify-content: space-between; }';
    }

    function printPdf(title, cols, rows, name) {
        var logo = absUrl(SCHOOL.logo || 'assets/images/icon-96x96.png');
        var brand = SCHOOL.name || 'School';
        var head = cols.map(function (c) { return '<th>' + esc(c.label) + '</th>'; }).join('');
        var body = rows.map(function (r) {
            return '<tr>' + cols.map(function (c) { return '<td>' + esc(r[c.index]) + '</td>'; }).join('') + '</tr>';
        }).join('');
        var contact = [SCHOOL.address, SCHOOL.phone, SCHOOL.email, SCHOOL.website].filter(Boolean).map(esc).join(' &nbsp;•&nbsp; ');
        var info = '<span>Generated: ' + esc(nowText()) + '</span><span>Records: ' + rows.length + '</span>'
            + (SCHOOL.year ? '<span>Academic Year: ' + esc(SCHOOL.year) + '</span>' : '')
            + (SCHOOL.term ? '<span>Term: ' + esc(SCHOOL.term) + '</span>' : '');

        var html = '<!DOCTYPE html><html><head><meta charset="utf-8"><title>' + esc(name) + '</title>' +
            '<style>' + printCss() + '</style></head><body>' +
            '<div class="rpt-head">' +
                (logo ? '<img class="rpt-logo" src="' + esc(logo) + '" alt="logo" onerror="this.style.display=\'none\'">' : '') +
                '<div>' +
                    '<div class="rpt-name">' + esc(brand) + '</div>' +
                    (SCHOOL.motto ? '<div class="rpt-motto">' + esc(SCHOOL.motto) + '</div>' : '') +
                    (contact ? '<div class="rpt-meta-line">' + contact + '</div>' : '') +
                '</div>' +
            '</div>' +
            '<div class="rpt-title">' + esc(title) + ' Report</div>' +
            '<div class="rpt-info">' + info + '</div>' +
            '<table class="rpt-table"><thead><tr>' + head + '</tr></thead><tbody>' + body + '</tbody></table>' +
            '<div class="rpt-foot"><span>' + esc(brand) + (SCHOOL.website ? ' • ' + esc(SCHOOL.website) : '') + '</span><span>Generated by SMS</span></div>' +
            '</body></html>';

        var w = window.open('', '_blank');
        if (!w) { alert('Please allow pop-ups for this site to generate the PDF report.'); return; }
        w.document.open();
        w.document.write(html);
        w.document.close();
        w.focus();
        setTimeout(function () { try { w.print(); } catch (e) { /* ignore */ } }, 700);
    }

    /* ───────────────────────── import ───────────────────────── */
    function openImport(opts) {
        current = { dataset: opts.dataset, title: opts.title || 'Records' };
        var tmpl = (opts.template || []).filter(Boolean);
        open(
            '<div class="dio-head"><h3>Import — ' + esc(current.title) + '</h3><button type="button" class="dio-close">&times;</button></div>' +
            '<div class="dio-body">' +
                '<div class="dio-msg" id="dioMsg"></div>' +
                '<p class="dio-sub">Upload a CSV or Excel file. The first row must contain the column headers.</p>' +
                (tmpl.length ? '<div class="dio-note">Expected headers: <code>' + esc(tmpl.join(', ')) + '</code></div>' : '') +
                '<div class="dio-field" style="margin-top:12px;"><label>File (.csv, .xls, .xlsx)</label>' +
                    '<input type="file" id="dioFileInput" accept=".csv,.xls,.xlsx,.txt"></div>' +
                '<div id="dioPreview"></div>' +
            '</div>' +
            '<div class="dio-foot dio-actions">' +
                '<button type="button" class="dio-btn" data-act="cancel">Cancel</button>' +
                '<button type="button" class="dio-btn primary" id="dioImportGo" disabled><span class="mi mi-upload"></span> Import</button>' +
            '</div>'
        );
        q('.dio-close', box()).addEventListener('click', close);
        q('[data-act=cancel]', box()).addEventListener('click', close);
        q('#dioFileInput', box()).addEventListener('change', onFilePick);
        q('#dioImportGo', box()).addEventListener('click', doImport);
    }

    function showMsg(kind, text) {
        var m = q('#dioMsg', box());
        if (!m) return;
        m.className = 'dio-msg show ' + kind;
        m.textContent = text;
    }

    function parseCsv(text) {
        text = text.replace(/^\ufeff/, '');
        var delim = ',';
        var firstLine = text.split(/\r?\n/)[0] || '';
        if (firstLine.indexOf('\t') > -1) delim = '\t';
        else if (firstLine.split(';').length > firstLine.split(',').length) delim = ';';

        var rows = [], row = [], field = '', inQ = false, i = 0;
        for (; i < text.length; i++) {
            var ch = text[i];
            if (inQ) {
                if (ch === '"') { if (text[i + 1] === '"') { field += '"'; i++; } else { inQ = false; } }
                else { field += ch; }
            } else if (ch === '"') {
                inQ = true;
            } else if (ch === delim) {
                row.push(field); field = '';
            } else if (ch === '\n') {
                row.push(field); rows.push(row); row = []; field = '';
            } else if (ch !== '\r') {
                field += ch;
            }
        }
        if (field !== '' || row.length) { row.push(field); rows.push(row); }
        return rows.filter(function (r) { return r.some(function (c) { return String(c).trim() !== ''; }); });
    }

    function onFilePick(e) {
        var file = e.target.files && e.target.files[0];
        if (!file) return;
        var isCsv = /\.(csv|txt)$/i.test(file.name);
        var reader = new FileReader();
        reader.onload = function (ev) {
            var matrix;
            try {
                if (isCsv) {
                    matrix = parseCsv(String(ev.target.result));
                } else if (window.XLSX) {
                    var wb = XLSX.read(new Uint8Array(ev.target.result), { type: 'array' });
                    var ws = wb.Sheets[wb.SheetNames[0]];
                    matrix = XLSX.utils.sheet_to_json(ws, { header: 1, blankrows: false, defval: '' });
                } else {
                    showMsg('err', 'Excel support is unavailable in this browser. Please upload a CSV file.');
                    return;
                }
            } catch (err) {
                showMsg('err', 'Could not read the file: ' + err.message);
                return;
            }
            if (!matrix || !matrix.length) { showMsg('err', 'The file is empty.'); return; }
            var headers = matrix[0].map(function (h) { return String(h == null ? '' : h).trim(); });
            var rows = matrix.slice(1).filter(function (r) { return r.some(function (c) { return String(c == null ? '' : c).trim() !== ''; }); });
            importState = { headers: headers, rows: rows };
            renderPreview(headers, rows);
            q('#dioImportGo', box()).disabled = rows.length === 0;
            showMsg('ok', rows.length + ' row(s) ready to import.');
        };
        if (isCsv) reader.readAsText(file);
        else reader.readAsArrayBuffer(file);
    }

    function renderPreview(headers, rows) {
        var shown = rows.slice(0, 8);
        var head = headers.map(function (h) { return '<th>' + esc(h) + '</th>'; }).join('');
        var body = shown.map(function (r) {
            return '<tr>' + headers.map(function (_, i) { return '<td>' + esc(r[i] == null ? '' : r[i]) + '</td>'; }).join('') + '</tr>';
        }).join('');
        q('#dioPreview', box()).innerHTML =
            '<div class="dio-note" style="margin-bottom:6px;">Preview (first ' + shown.length + ' of ' + rows.length + ' rows)</div>' +
            '<div class="dio-preview"><table><thead><tr>' + head + '</tr></thead><tbody>' + body + '</tbody></table></div>';
    }

    function doImport() {
        if (!importState || !importState.rows.length) return;
        var btn = q('#dioImportGo', box());
        btn.disabled = true;
        btn.textContent = 'Importing…';
        fetch(API + '?action=import', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            credentials: 'same-origin',
            body: JSON.stringify({ dataset: current.dataset, headers: importState.headers, rows: importState.rows })
        }).then(function (r) { return r.json(); }).then(function (res) {
            if (res && res.success) {
                var extra = (res.skipped ? ' ' + res.skipped + ' skipped.' : '') + (res.errors && res.errors.length ? ' ' + res.errors.length + ' error(s).' : '');
                showMsg('ok', 'Imported ' + res.inserted + ' record(s).' + extra);
                btn.textContent = 'Done';
                setTimeout(function () { location.reload(); }, 1600);
            } else {
                showMsg('err', (res && res.error) || 'Import failed.');
                btn.disabled = false;
                btn.innerHTML = '<span class="mi mi-upload"></span> Import';
            }
        }).catch(function (err) {
            showMsg('err', 'Import failed: ' + err.message);
            btn.disabled = false;
            btn.innerHTML = '<span class="mi mi-upload"></span> Import';
        });
    }

    /* ───────────────────────── auto-wire ───────────────────────── */
    function init() {
        qa('table[data-export], table[data-import]').forEach(function (table) {
            if (table.getAttribute('data-dio-ready')) return;
            table.setAttribute('data-dio-ready', '1');
            var title = table.getAttribute('data-export-title') || table.getAttribute('data-import-title') || document.title;
            var toolbar = document.createElement('div');
            toolbar.className = 'dio-toolbar';

            if (table.hasAttribute('data-export')) {
                var be = document.createElement('button');
                be.type = 'button';
                be.className = 'dio-btn';
                be.innerHTML = '<span class="mi mi-download"></span> Export';
                be.addEventListener('click', function () { openExport({ table: table, title: title }); });
                toolbar.appendChild(be);
            }
            if (table.hasAttribute('data-import')) {
                var bi = document.createElement('button');
                bi.type = 'button';
                bi.className = 'dio-btn';
                bi.innerHTML = '<span class="mi mi-upload"></span> Import';
                var tmpl = (table.getAttribute('data-import-cols') || '').split(',').map(function (s) { return s.trim(); }).filter(Boolean);
                bi.addEventListener('click', function () {
                    openImport({ dataset: table.getAttribute('data-import'), title: title, template: tmpl });
                });
                toolbar.appendChild(bi);
            }
            if (toolbar.children.length && table.parentNode) {
                table.parentNode.insertBefore(toolbar, table);
            }
        });
    }

    document.addEventListener('DOMContentLoaded', init);
    window.addEventListener('load', function () { setTimeout(init, 300); });

    window.DataIO = { openExport: openExport, openImport: openImport, init: init };
})();
