
// ══════════════════════════════════════════════════════════════════
// PRINT LIST — column-picker modal (v2 – fixed)
// ══════════════════════════════════════════════════════════════════

const PRINT_LIST_COLUMNS = [
    { key: 'admission_number', label: 'Admission Number',    checked: true  },
    { key: 'full_name',        label: 'Full Name',           checked: true  },
    { key: 'class_name',       label: 'Class',               checked: true  },
    { key: 'student_type',     label: 'Type (Day/Boarding)', checked: true  },
    { key: 'gender',           label: 'Gender',              checked: true  },
    { key: 'age',              label: 'Age',                 checked: false },
    { key: 'parents',          label: 'Parent / Guardian',   checked: true  },
    { key: 'parent_phone',     label: 'Parent Phone',        checked: false },
    { key: 'house',            label: 'House',               checked: false },
    { key: 'dormitory',        label: 'Dormitory',           checked: false },
    { key: 'bed_number',       label: 'Bed Number',          checked: false },
    { key: 'blood_group',      label: 'Blood Group',         checked: false },
    { key: 'religion',         label: 'Religion',            checked: false },
    { key: 'nationality',      label: 'Nationality',         checked: false },
    { key: 'transport_mode',   label: 'Transport Mode',      checked: false },
    { key: 'admission_date',   label: 'Admission Date',      checked: false },
];

function openPrintListModal() {
    const old = document.getElementById('printListModal');
    if (old) old.remove();
    const modal = buildPrintListModal();
    document.body.appendChild(modal);
    modal.classList.add('show');
}

function closePrintListModal() {
    const modal = document.getElementById('printListModal');
    if (modal) modal.classList.remove('show');
}

function buildPrintListModal() {
    const modal = document.createElement('div');
    modal.id = 'printListModal';
    modal.className = 'modal';
    modal.style.zIndex = '99999';

    // Build grade/stream options from PHP_CLASSES
    const gradeSet = new Set();
    (PHP_CLASSES || []).forEach(function(c) { if (c.class_name) gradeSet.add(c.class_name); });
    let gradeOptions = '<option value="">All Classes / Streams</option>';
    gradeSet.forEach(function(g) {
        gradeOptions += '<option value="' + plEscHtml(g) + '">' + plEscHtml(g) + '</option>';
    });

    // Build column checkboxes
    let checkboxRows = '';
    PRINT_LIST_COLUMNS.forEach(function(col) {
        checkboxRows += '<label style="display:flex;align-items:center;gap:10px;padding:8px 10px;cursor:pointer;background:white;"' +
            ' onmouseover="this.style.background=\'#f5f5f5\'" onmouseout="this.style.background=\'white\'">' +
            '<input type="checkbox" id="plcol_' + col.key + '" value="' + col.key + '"' +
            (col.checked ? ' checked' : '') +
            ' style="width:16px;height:16px;accent-color:#388e3c;cursor:pointer;flex-shrink:0;">' +
            '<span style="font-size:13px;color:#333;">' + col.label + '</span></label>';
    });

    modal.innerHTML =
        '<div class="modal-content" style="max-width:580px;max-height:92vh;overflow-y:auto;border-radius:8px;">' +
        '<div class="modal-header" style="background:#388e3c;border-radius:8px 8px 0 0;">' +
        '<h3 class="modal-title" style="color:white;display:flex;align-items:center;gap:8px;font-size:16px;">' +
        '<span class="material-icons">checklist</span> Print Student List</h3>' +
        '<button onclick="closePrintListModal()" class="close-btn" style="color:white;background:none;border:none;cursor:pointer;">' +
        '<span class="material-icons">close</span></button></div>' +
        '<div style="padding:20px 24px 0;">' +
        '<div style="margin-bottom:16px;">' +
        '<label style="display:block;font-size:13px;font-weight:600;color:#333;margin-bottom:6px;">' +
        '<span class="material-icons" style="font-size:15px;vertical-align:middle;margin-right:4px;">filter_list</span>' +
        'Filter by Grade / Stream</label>' +
        '<select id="plGradeFilter" style="width:100%;padding:10px 12px;border:1px solid #dadce0;border-radius:4px;font-size:13px;color:#333;">' +
        gradeOptions + '</select>' +
        '<p style="margin:4px 0 0;font-size:11px;color:#888;">Leave as "All Classes / Streams" to print all visible students.</p></div>' +
        '<hr style="border:none;border-top:1px solid #e0e0e0;margin:0 0 16px;">' +
        '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">' +
        '<span style="font-size:13px;font-weight:600;color:#333;">Select Columns to Include</span>' +
        '<div style="display:flex;gap:8px;">' +
        '<button onclick="plSelectAll(true)" style="font-size:11px;padding:4px 10px;background:#e8f5e9;color:#2e7d32;border:1px solid #a5d6a7;border-radius:4px;cursor:pointer;">✓ All</button>' +
        '<button onclick="plSelectAll(false)" style="font-size:11px;padding:4px 10px;background:#fafafa;color:#666;border:1px solid #ccc;border-radius:4px;cursor:pointer;">✗ None</button>' +
        '</div></div>' +
        '<div style="display:grid;grid-template-columns:1fr 1fr;border:1px solid #e0e0e0;border-radius:6px;overflow:hidden;gap:1px;background:#e0e0e0;">' +
        checkboxRows + '</div></div>' +
        '<div style="padding:16px 24px 20px;display:flex;gap:10px;flex-wrap:wrap;justify-content:flex-end;border-top:1px solid #e0e0e0;margin-top:16px;">' +
        '<button onclick="closePrintListModal()" style="padding:10px 16px;background:white;color:#555;border:1px solid #ccc;border-radius:4px;cursor:pointer;font-size:13px;margin-right:auto;">Cancel</button>' +
        '<button onclick="executePrintList(\'excel\')" style="padding:10px 18px;background:white;color:#1976d2;border:1px solid #1976d2;border-radius:4px;cursor:pointer;font-size:13px;font-weight:500;display:flex;align-items:center;gap:6px;">' +
        '<span class="material-icons" style="font-size:18px;">download</span> Export Excel</button>' +
        '<button onclick="executePrintList(\'print\')" style="padding:10px 18px;background:#388e3c;color:white;border:none;border-radius:4px;cursor:pointer;font-size:13px;font-weight:600;display:flex;align-items:center;gap:6px;">' +
        '<span class="material-icons" style="font-size:18px;">print</span> Print</button>' +
        '</div></div>';

    modal.addEventListener('click', function(e) { if (e.target === modal) closePrintListModal(); });
    return modal;
}

function plSelectAll(state) {
    PRINT_LIST_COLUMNS.forEach(function(col) {
        var el = document.getElementById('plcol_' + col.key);
        if (el) el.checked = state;
    });
}

// Gather ONLY student-profiles rows (avoids other tables on the page)
function gatherPrintListData(gradeFilter) {
    var profileTable = document.getElementById('studentProfilesTable');
    if (!profileTable) { return []; }

    var allRows = Array.from(profileTable.querySelectorAll('tbody tr'));

    return allRows
        .filter(function(row) {
            if (row.style.display === 'none') return false;
            var nameEl = row.querySelector('.student-name');
            if (!nameEl || !nameEl.textContent.trim()) return false;
            return true;
        })
        .filter(function(row) {
            if (!gradeFilter) return true;
            var cells = row.querySelectorAll('td');
            var className = cells[2] ? cells[2].textContent.trim() : '';
            return className === gradeFilter;
        })
        .map(function(row) {
            var cells = row.querySelectorAll('td');
            var parentsTitle = '';
            var pnEl = cells[6] ? cells[6].querySelector('.parents-names') : null;
            if (pnEl) parentsTitle = (pnEl.getAttribute('title') || '').trim();
            if (!parentsTitle && cells[6]) {
                var pcEl = cells[6].querySelector('.parents-count');
                if (pcEl) parentsTitle = pcEl.textContent.trim();
            }
            return {
                admission_number: cells[1] && cells[1].querySelector('.student-admission')
                    ? cells[1].querySelector('.student-admission').textContent.trim() : '',
                full_name:        cells[1] && cells[1].querySelector('.student-name')
                    ? cells[1].querySelector('.student-name').textContent.trim() : '',
                class_name:       cells[2] ? cells[2].textContent.trim() : '',
                student_type:     cells[3] ? cells[3].textContent.trim() : '',
                gender:           cells[4] ? cells[4].textContent.trim() : '',
                age:              cells[5] ? cells[5].textContent.trim() : '',
                parents:          parentsTitle,
                parent_phone:     row.dataset.parentPhone   || '',
                house:            row.dataset.house         || '',
                dormitory:        row.dataset.dormitory     || '',
                bed_number:       row.dataset.bedNumber     || '',
                blood_group:      row.dataset.bloodGroup    || '',
                religion:         row.dataset.religion      || '',
                nationality:      row.dataset.nationality   || '',
                transport_mode:   row.dataset.transportMode || '',
                admission_date:   row.dataset.admissionDate || '',
            };
        });
}

function getSelectedCols() {
    return PRINT_LIST_COLUMNS.filter(function(col) {
        var el = document.getElementById('plcol_' + col.key);
        return el && el.checked;
    });
}

function executePrintList(mode) {
    var selectedCols = getSelectedCols();
    if (selectedCols.length === 0) { alert('Please select at least one column.'); return; }
    var gradeFilter = document.getElementById('plGradeFilter') ? document.getElementById('plGradeFilter').value : '';
    var students = gatherPrintListData(gradeFilter);
    if (students.length === 0) { alert('No students found for the selected filters.'); return; }
    closePrintListModal();
    if (mode === 'excel') printListExportExcel(students, selectedCols, gradeFilter);
    else printListOpenPrintWindow(students, selectedCols, gradeFilter);
}

// Export to CSV/Excel
function printListExportExcel(students, cols, gradeFilter) {
    function esc(v) { return '"' + String(v === null || v === undefined ? '' : v).replace(/"/g, '""') + '"'; }
    var csv = 'data:text/csv;charset=utf-8,';
    csv += esc('#') + ',' + cols.map(function(c){ return esc(c.label); }).join(',') + '\n';
    students.forEach(function(s, i) {
        csv += esc(i + 1) + ',' + cols.map(function(c){ return esc(s[c.key] || ''); }).join(',') + '\n';
    });
    var suffix = gradeFilter ? gradeFilter.replace(/\s+/g, '_') : 'All';
    var fname  = 'student_list_' + suffix + '_' + new Date().toISOString().split('T')[0] + '.csv';
    var link   = document.createElement('a');
    link.setAttribute('href', encodeURI(csv));
    link.setAttribute('download', fname);
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    if (typeof showNotification === 'function') showNotification('Exported ' + students.length + ' students to Excel', 'success');
}

// Print window
function printListOpenPrintWindow(students, cols, gradeFilter) {
    var schoolName = (typeof PHP_SCHOOL_NAME !== 'undefined' && PHP_SCHOOL_NAME)
        ? PHP_SCHOOL_NAME
        : (document.querySelector('.sidebar-header h2') ? document.querySelector('.sidebar-header h2').textContent.trim() : 'School Management System');

    var headerCells = '<th style="width:36px;text-align:center;">#</th>' +
        cols.map(function(c){ return '<th>' + plEscHtml(c.label) + '</th>'; }).join('');

    var bodyRows = students.map(function(s, i) {
        return '<tr><td style="text-align:center;font-weight:600;">' + (i+1) + '</td>' +
            cols.map(function(c){ return '<td>' + (s[c.key] ? plEscHtml(s[c.key]) : '—') + '</td>'; }).join('') +
            '</tr>';
    }).join('');

    var classLabel = gradeFilter || 'All Classes';
    var genderVal  = document.getElementById('genderFilter') ? document.getElementById('genderFilter').value : '';
    var typeVal    = document.getElementById('typeFilter')   ? document.getElementById('typeFilter').value   : '';
    var printDate  = new Date().toLocaleDateString('en-GB', { year:'numeric', month:'long', day:'numeric' });
    var listTitle  = gradeFilter ? 'Student List \u2014 ' + gradeFilter : 'Student List \u2014 All Classes';

    var filterParts = ['Class/Stream: <strong>' + plEscHtml(classLabel) + '</strong>'];
    if (genderVal) filterParts.push('Gender: <strong>' + plEscHtml(genderVal) + '</strong>');
    if (typeVal)   filterParts.push('Type: <strong>'   + plEscHtml(typeVal)   + '</strong>');
    filterParts.push('Total: <strong>' + students.length + ' student(s)</strong>');
    var filterBar = filterParts.join(' &nbsp;|&nbsp; ');

    var html = '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">' +
        '<title>' + plEscHtml(listTitle) + '</title><style>' +
        '* { box-sizing:border-box; margin:0; padding:0; }' +
        'body { font-family:Arial,sans-serif; font-size:11.5px; color:#111; padding:14px; }' +
        '.rpt-header { text-align:center; margin-bottom:14px; padding-bottom:10px; border-bottom:3px solid #388e3c; }' +
        '.rpt-school { font-size:19px; font-weight:700; color:#1b5e20; letter-spacing:.5px; text-transform:uppercase; margin-bottom:2px; }' +
        '.rpt-title  { font-size:14px; font-weight:600; color:#388e3c; margin-bottom:2px; }' +
        '.rpt-date   { font-size:11px; color:#666; }' +
        '.rpt-filters { font-size:11px; color:#444; margin-bottom:10px; text-align:center; background:#f1f8e9; padding:6px 12px; border-radius:4px; }' +
        'table { width:100%; border-collapse:collapse; margin-bottom:16px; }' +
        'thead th { background:#388e3c; color:#fff; padding:7px 6px; text-align:left; font-size:10.5px; font-weight:700; border:1px solid #2e7d32; }' +
        'tbody tr:nth-child(even) { background:#f1f8e9; }' +
        'tbody td { padding:5px 6px; border:1px solid #ddd; font-size:10.5px; vertical-align:top; }' +
        '.rpt-footer { font-size:10px; color:#888; text-align:center; border-top:1px solid #ccc; padding-top:6px; margin-top:4px; }' +
        '@media print { @page { size:A4 landscape; margin:8mm; } .no-print { display:none !important; } body { padding:0; } }' +
        '</style></head><body>' +
        '<div class="rpt-header">' +
        '<div class="rpt-school">' + plEscHtml(schoolName) + '</div>' +
        '<div class="rpt-title">'  + plEscHtml(listTitle)  + '</div>' +
        '<div class="rpt-date">Printed: ' + printDate + '</div>' +
        '</div>' +
        '<div class="rpt-filters">' + filterBar + '</div>' +
        '<table><thead><tr>' + headerCells + '</tr></thead><tbody>' + bodyRows + '</tbody></table>' +
        '<div class="rpt-footer">' + plEscHtml(schoolName) + ' &mdash; ' + plEscHtml(listTitle) + ' &mdash; ' + printDate + ' &mdash; ' + students.length + ' student(s)</div>' +
        '<div class="no-print" style="text-align:center;margin-top:18px;display:flex;justify-content:center;gap:12px;">' +
        '<button onclick="window.print()" style="padding:10px 28px;background:#388e3c;color:white;border:none;border-radius:4px;cursor:pointer;font-size:14px;font-weight:600;">\uD83D\uDDB8\uFE0F Print</button>' +
        '<button onclick="window.close()" style="padding:10px 28px;background:#757575;color:white;border:none;border-radius:4px;cursor:pointer;font-size:14px;">Close</button>' +
        '</div></body></html>';

    var win = window.open('', '_blank', 'width=1150,height=780');
    if (!win) { alert('Please allow pop-ups for this site to use Print.'); return; }
    win.document.write(html);
    win.document.close();
    win.focus();
}

function plEscHtml(text) {
    return String(text === null || text === undefined ? '' : text)
        .replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}
