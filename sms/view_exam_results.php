<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$exam_id = isset($_GET['exam_id']) ? (int)$_GET['exam_id'] : 0;

if ($exam_id <= 0) {
    header('Location: new_exams.php');
    exit;
}

// Get exam details
$stmt = $db->prepare("
    SELECT e.*, et.type_name, g.grade_name, t.term_name, ay.year_name
    FROM exams_new e
    JOIN exam_types et ON e.exam_type_id = et.id
    JOIN cbc_grades g ON e.grade_id = g.id
    JOIN terms t ON e.term_id = t.id
    JOIN academic_years ay ON e.academic_year_id = ay.id
    WHERE e.id = ?
");
$stmt->execute([$exam_id]);
$exam = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$exam) {
    header('Location: new_exams.php');
    exit;
}

// Get available streams for this grade
$stmt = $db->prepare("
    SELECT DISTINCT c.id, c.class_name
    FROM classes c
    JOIN students s ON s.class_id = c.id
    WHERE c.grade_level = ? AND s.status = 'active'
    AND EXISTS (SELECT 1 FROM student_exam_results_new ser WHERE ser.student_id = s.id AND ser.exam_id = ?)
    ORDER BY c.class_name
");
$stmt->execute([$exam['grade_name'], $exam_id]);
$streams = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get selected stream filter
$selected_stream = isset($_GET['stream_id']) ? (int)$_GET['stream_id'] : 0;

// Get exam subjects
$stmt = $db->prepare("
    SELECT DISTINCT s.id, s.subject_name, s.subject_code
    FROM student_exam_results_new ser
    JOIN subjects s ON ser.subject_id = s.id
    WHERE ser.exam_id = ?
    ORDER BY s.subject_name
");
$stmt->execute([$exam_id]);
$subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get student results with positions
if ($selected_stream > 0) {
    // Filter by specific stream and recalculate positions
    $stmt = $db->prepare("
        SELECT 
            s.id as student_id,
            s.first_name,
            s.last_name,
            s.admission_number,
            c.class_name,
            ep.total_marks,
            ep.average_percentage
        FROM students s
        JOIN classes c ON s.class_id = c.id
        LEFT JOIN exam_positions_new ep ON s.id = ep.student_id AND ep.exam_id = ?
        WHERE c.id = ? AND s.status = 'active'
        AND EXISTS (SELECT 1 FROM student_exam_results_new WHERE student_id = s.id AND exam_id = ?)
        ORDER BY ep.total_marks DESC, ep.average_percentage DESC, s.first_name, s.last_name
    ");
    $stmt->execute([$exam_id, $selected_stream, $exam_id]);
    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Recalculate positions within this stream
    $position = 1;
    foreach ($students as &$student) {
        $student['position'] = $position++;
    }
    unset($student);
} else {
    // Show all students with overall positions
    $stmt = $db->prepare("
        SELECT 
            s.id as student_id,
            s.first_name,
            s.last_name,
            s.admission_number,
            c.class_name,
            ep.position,
            ep.total_marks,
            ep.average_percentage
        FROM students s
        JOIN classes c ON s.class_id = c.id
        LEFT JOIN exam_positions_new ep ON s.id = ep.student_id AND ep.exam_id = ?
        WHERE c.grade_level = ? AND s.status = 'active'
        AND EXISTS (SELECT 1 FROM student_exam_results_new WHERE student_id = s.id AND exam_id = ?)
        ORDER BY ep.position ASC, s.first_name, s.last_name
    ");
    $stmt->execute([$exam_id, $exam['grade_name'], $exam_id]);
    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Get all results for quick lookup
$results_map = [];
if (!empty($students)) {
    $student_ids = array_column($students, 'student_id');
    $placeholders = str_repeat('?,', count($student_ids) - 1) . '?';
    
    $stmt = $db->prepare("
        SELECT student_id, subject_id, marks_obtained, percentage, grade, remarks
        FROM student_exam_results_new
        WHERE exam_id = ? AND student_id IN ($placeholders)
    ");
    $stmt->execute(array_merge([$exam_id], $student_ids));
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($results as $result) {
        $results_map[$result['student_id']][$result['subject_id']] = $result;
    }
}

$page_title = "View Exam Results";
include 'includes/header.php';
?>

<style>
.results-container {
    background: white;
    border-radius: 8px;
    padding: 24px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

.exam-header {
    margin-bottom: 24px;
    padding-bottom: 16px;
    border-bottom: 2px solid #e0e0e0;
}

.exam-title {
    font-size: 24px;
    font-weight: 600;
    color: #202124;
    margin: 0 0 8px 0;
}

.exam-meta {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
}

.meta-badge {
    padding: 6px 16px;
    border-radius: 16px;
    font-size: 13px;
    font-weight: 500;
}

.badge-type { background: #e3f2fd; color: #1976d2; }
.badge-grade { background: #e8f5e9; color: #2e7d32; }
.badge-term { background: #fff3e0; color: #f57c00; }
.badge-year { background: #f3e5f5; color: #7b1fa2; }

.results-table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 20px;
}

.results-table th {
    background: #f8f9fa;
    padding: 12px;
    text-align: left;
    font-weight: 600;
    color: #202124;
    border-bottom: 2px solid #e0e0e0;
    position: sticky;
    top: 0;
    z-index: 10;
}

.results-table td {
    padding: 12px;
    border-bottom: 1px solid #e0e0e0;
}

.results-table tbody tr:hover {
    background: #f8f9fa;
}

.grade-badge {
    padding: 4px 12px;
    border-radius: 12px;
    font-weight: 600;
    font-size: 13px;
    display: inline-block;
}

.grade-7 { background: #1b5e20; color: #ffffff; }
.grade-6 { background: #2e7d32; color: #ffffff; }
.grade-5 { background: #388e3c; color: #ffffff; }
.grade-4 { background: #fbc02d; color: #000000; }
.grade-3 { background: #f57c00; color: #ffffff; }
.grade-2 { background: #e64a19; color: #ffffff; }
.grade-1 { background: #d32f2f; color: #ffffff; }

.position-badge {
    padding: 6px 12px;
    border-radius: 50%;
    font-weight: 700;
    font-size: 14px;
    display: inline-block;
    min-width: 36px;
    text-align: center;
}

.position-1 { background: #ffd700; color: #000; }
.position-2 { background: #c0c0c0; color: #000; }
.position-3 { background: #cd7f32; color: #fff; }
.position-other { background: #e0e0e0; color: #202124; }

.action-buttons {
    display: flex;
    gap: 12px;
    margin-bottom: 20px;
}

.btn {
    padding: 10px 20px;
    border: none;
    border-radius: 4px;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    text-decoration: none;
    transition: all 0.2s;
}

.btn-primary { background: #1976d2; color: white; }
.btn-success { background: #2e7d32; color: white; }
.btn:hover { opacity: 0.9; transform: translateY(-1px); }

.filter-section {
    background: #f8f9fa;
    padding: 16px;
    border-radius: 8px;
    margin-bottom: 20px;
    display: flex;
    align-items: center;
    gap: 12px;
}

.filter-section label {
    font-weight: 500;
    color: #202124;
    font-size: 14px;
}

.filter-section select {
    padding: 8px 12px;
    border: 1px solid #dadce0;
    border-radius: 4px;
    font-size: 14px;
    background: white;
    cursor: pointer;
    min-width: 200px;
}

.filter-section select:focus {
    outline: none;
    border-color: #1976d2;
}

.stream-badge {
    background: #e8f5e9;
    color: #2e7d32;
    padding: 6px 16px;
    border-radius: 16px;
    font-size: 13px;
    font-weight: 500;
    margin-left: 8px;
}

@media print {
    .action-buttons, .sidebar, .top-bar, .filter-section { display: none; }
    .main-content { margin-left: 0; }
}
</style>

<div class="results-container">
    <div class="exam-header">
        <h1 class="exam-title">
            <?php echo htmlspecialchars($exam['exam_name']); ?>
            <?php if ($selected_stream > 0): 
                $stream_name = '';
                foreach ($streams as $stream) {
                    if ($stream['id'] == $selected_stream) {
                        $stream_name = $stream['class_name'];
                        break;
                    }
                }
            ?>
                <span class="stream-badge"><?php echo htmlspecialchars($stream_name); ?></span>
            <?php endif; ?>
        </h1>
        <div class="exam-meta">
            <span class="meta-badge badge-type"><?php echo $exam['type_name']; ?></span>
            <span class="meta-badge badge-grade"><?php echo $exam['grade_name']; ?></span>
            <span class="meta-badge badge-term"><?php echo $exam['term_name']; ?></span>
            <span class="meta-badge badge-year"><?php echo $exam['year_name']; ?></span>
        </div>
    </div>

    <?php if (count($streams) > 1): ?>
    <div class="filter-section">
        <label for="stream_filter">
            <span class="material-icons" style="vertical-align: middle; font-size: 18px;">filter_list</span>
            Filter by Stream:
        </label>
        <select id="stream_filter" onchange="filterByStream(this.value)">
            <option value="0" <?php echo $selected_stream == 0 ? 'selected' : ''; ?>>All Streams (Overall Positions)</option>
            <?php foreach ($streams as $stream): ?>
                <option value="<?php echo $stream['id']; ?>" <?php echo $selected_stream == $stream['id'] ? 'selected' : ''; ?>>
                    <?php echo htmlspecialchars($stream['class_name']); ?>
                </option>
            <?php endforeach; ?>
        </select>
        <?php if ($selected_stream > 0): ?>
            <span style="color: #5f6368; font-size: 13px;">
                (Positions calculated within this stream only)
            </span>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <script>
    function filterByStream(streamId) {
        const url = new URL(window.location.href);
        if (streamId == 0) {
            url.searchParams.delete('stream_id');
        } else {
            url.searchParams.set('stream_id', streamId);
        }
        window.location.href = url.toString();
    }
    </script>

    <div class="action-buttons">
        <a href="new_exams.php" class="btn btn-primary">
            <span class="material-icons">arrow_back</span>
            Back to Exams
        </a>
        <a href="new_exams.php?edit_results=<?php echo $exam_id; ?>" class="btn" style="background: #f57c00; color: white;">
            <span class="material-icons">edit</span>
            Edit Results
        </a>
        <button onclick="printExamPage()" class="btn btn-success">
            <span class="material-icons">print</span>W
            Print Results
        </button>
        <button onclick="exportViewToExcel()" class="btn" style="background: #1e7e34; color: white;">
            <span class="material-icons">download</span>
            Export Excel
        </button>
    </div>

    <?php if (empty($students)): ?>
        <div style="text-align: center; padding: 60px 20px; color: #5f6368;">
            <span class="material-icons" style="font-size: 64px; color: #e0e0e0;">assignment</span>
            <h3>No Results Found</h3>
            <p>No results have been saved for this exam yet.</p>
        </div>
    <?php else: ?>
        <?php
        // Pre-compute per-subject totals for TOTAL and M.S rows
        $subj_totals  = array_fill(0, count($subjects), 0);
        $subj_sitters = array_fill(0, count($subjects), 0);
        $grand_total  = 0;
        $grand_sit    = 0;
        foreach ($students as $stu) {
            $has_abs = false;
            foreach ($subjects as $si => $subj) {
                $r = $results_map[$stu['student_id']][$subj['id']] ?? null;
                if (!$r) continue;
                if ($r['remarks'] === 'ABS' || $r['marks_obtained'] === null) { $has_abs = true; continue; }
                $subj_totals[$si]  += (float)$r['marks_obtained'];
                $subj_sitters[$si] += 1;
            }
            if (!$has_abs && $stu['total_marks']) {
                $grand_total += (float)$stu['total_marks'];
                $grand_sit++;
            }
        }
        ?>
        <div style="overflow-x: auto;">
            <table class="results-table">
                <thead>
                    <tr>
                        <th style="width: 60px;">Pos</th>
                        <th>Admission No</th>
                        <th>Student Name</th>
                        <th>Class</th>
                        <?php foreach ($subjects as $subject): ?>
                            <th style="text-align: center;"><?php echo htmlspecialchars($subject['subject_name']); ?></th>
                        <?php endforeach; ?>
                        <th style="text-align: center;">Total</th>
                        <th style="text-align: center;">Average</th>
                        <th style="text-align: center;">Grade</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($students as $student): ?>
                        <tr>
                            <td>
                                <?php 
                                $pos = $student['position'] ?? 0;
                                $pos_class = 'position-other';
                                if ($pos == 1) $pos_class = 'position-1';
                                elseif ($pos == 2) $pos_class = 'position-2';
                                elseif ($pos == 3) $pos_class = 'position-3';
                                ?>
                                <span class="position-badge <?php echo $pos_class; ?>">
                                    <?php echo $pos > 0 ? $pos : '-'; ?>
                                </span>
                            </td>
                            <td><?php echo htmlspecialchars($student['admission_number']); ?></td>
                            <td style="font-weight: 500;">
                                <?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?>
                            </td>
                            <td><?php echo htmlspecialchars($student['class_name']); ?></td>
                            <?php 
                            $total = 0;
                            $count = 0;
                            $overall_grade = '-';
                            
                            foreach ($subjects as $subject): 
                                $result = $results_map[$student['student_id']][$subject['id']] ?? null;
                                if ($result):
                                    $total += $result['marks_obtained'];
                                    $count++;
                                    $overall_grade = $result['grade'];
                            ?>
                                <td style="text-align: center;">
                                    <div><?php echo number_format($result['marks_obtained'], 1); ?></div>
                                    <div style="font-size: 11px; color: #5f6368;">
                                        <span class="grade-badge grade-<?php echo $result['grade']; ?>">
                                            <?php echo $result['grade']; ?>
                                        </span>
                                    </div>
                                </td>
                            <?php else: ?>
                                <td style="text-align: center; color: #9aa0a6;">-</td>
                            <?php endif; endforeach; ?>
                            
                            <td style="text-align: center; font-weight: 600; color: #1976d2;">
                                <?php echo $student['total_marks'] ? number_format($student['total_marks'], 1) : '-'; ?>
                            </td>
                            <td style="text-align: center; font-weight: 500;">
                                <?php echo $student['average_percentage'] ? number_format($student['average_percentage'], 1) . '%' : '-'; ?>
                            </td>
                            <td style="text-align: center;">
                                <?php if ($student['average_percentage']): 
                                    $avg_grade = calculateGrade($student['average_percentage']);
                                ?>
                                    <span class="grade-badge grade-<?php echo $avg_grade; ?>">
                                        <?php echo $avg_grade; ?>
                                    </span>
                                <?php else: ?>
                                    -
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>

                <!-- ── TOTAL row ── -->
                <tfoot>
                <tr style="background:#dce8ff; font-weight:700; border-top:3px double #1976d2; font-size:13px;">
                    <td colspan="4" style="text-align:left; padding:8px 12px; letter-spacing:0.5px;">TOTAL</td>
                    <?php
                    $grand_col_sum = 0;
                    foreach ($subj_totals as $si => $col):
                        $grand_col_sum += $col;
                        $d = ($col == floor($col)) ? (int)$col : number_format($col, 2);
                    ?>
                    <td style="text-align:center;"><?php echo $d; ?></td>
                    <?php endforeach; ?>
                    <td style="text-align:center; font-weight:700;">
                        <?php echo ($grand_col_sum == floor($grand_col_sum)) ? (int)$grand_col_sum : number_format($grand_col_sum, 2); ?>
                    </td>
                    <td colspan="2"></td>
                </tr>

                <!-- ── M.S row ── -->
                <tr style="background:#fff8e1; font-weight:700; border-bottom:2px solid #f57c00; font-size:13px;">
                    <td colspan="4" style="text-align:left; padding:8px 12px; letter-spacing:0.5px;">M.S</td>
                    <?php
                    $grand_ms = 0;
                    foreach ($subj_totals as $si => $col):
                        $sit  = $subj_sitters[$si];
                        $mean = $sit > 0 ? $col / $sit : 0;
                        $grand_ms += $mean;
                    ?>
                    <td style="text-align:center;"><?php echo number_format($mean, 2); ?></td>
                    <?php endforeach; ?>
                    <td style="text-align:center; font-weight:700;">
                        <?php echo $grand_sit > 0 ? number_format($grand_total / $grand_sit, 2) : '0.00'; ?>
                    </td>
                    <td colspan="2"></td>
                </tr>
                </tfoot>
            </table>
        </div>
    <?php endif; ?>
</div>

<script>
// ── Print: open dedicated standalone print page (no sidebar) ─────────────────
function printExamPage() {
    openColumnModal('print');
}

// ── Export to Excel ───────────────────────────────────────────────────────────
function exportViewToExcel() {
    openColumnModal('export');
}

// ── Column selector modal ─────────────────────────────────────────────────────
let _modalAction = 'print';

function openColumnModal(action) {
    _modalAction = action;
    document.getElementById('colModalTitle').textContent =
        action === 'print' ? 'Choose Columns to Print' : 'Choose Columns to Export';
    document.getElementById('colModalActionBtn').textContent =
        action === 'print' ? '🖨️ Print' : '⬇️ Export Excel';
    document.getElementById('colModal').style.display = 'flex';
}

function closeColumnModal() {
    document.getElementById('colModal').style.display = 'none';
}

function toggleAllCols(checked) {
    document.querySelectorAll('.col-check').forEach(cb => cb.checked = checked);
}

function doColAction() {
    // Collect selected column indices
    const checks = Array.from(document.querySelectorAll('.col-check'));
    const selected = new Set(checks.filter(cb => cb.checked).map(cb => parseInt(cb.value)));

    if (selected.size === 0) { alert('Please select at least one column.'); return; }

    closeColumnModal();

    if (_modalAction === 'print') {
        doPrintWithCols(selected);
    } else {
        doExportWithCols(selected);
    }
}

// Fixed columns always included: POS(0), ADM(1), NAME(2), CLASS(3)
// Subject columns start at index 4, then TOTAL, AVG, GRADE at end

function doPrintWithCols(selected) {
    // Build query string with selected subject IDs + fixed col flags
    const streamSel  = document.getElementById('stream_filter');
    let streamName   = '';
    if (streamSel && streamSel.value != '0') {
        streamName = streamSel.options[streamSel.selectedIndex].text.trim();
    }

    // Encode selected column indices as CSV
    const colList = Array.from(selected).join(',');
    let url = 'print_exam_results.php?exam_id=<?php echo $exam_id; ?>&cols=' + encodeURIComponent(colList);
    if (streamName) url += '&stream=' + encodeURIComponent(streamName);
    window.open(url, '_blank');
}

function doExportWithCols(selected) {
    const table = document.querySelector('.results-table');
    if (!table) { alert('No results table found.'); return; }

    let csv = '\uFEFF';
    const title = <?php echo json_encode($exam['exam_name'] . ' - ' . $exam['grade_name'] . ' - ' . $exam['term_name']); ?>;
    csv += '"' + title + '"\n';
    csv += '"Generated: <?php echo date('d/m/Y H:i'); ?>"\n\n';

    // Headers — only include selected columns
    const headerCells = Array.from(table.querySelectorAll('thead tr:first-child th'));
    const headers = headerCells
        .filter((_, i) => selected.has(i))
        .map(th => '"' + th.innerText.replace(/\n/g,' ').trim() + '"');
    csv += headers.join(',') + '\n';

    // Body rows
    table.querySelectorAll('tbody tr').forEach(tr => {
        const cols = Array.from(tr.querySelectorAll('td'))
            .filter((_, i) => selected.has(i))
            .map(td => '"' + td.innerText.replace(/\n/g,' ').trim().replace(/"/g,'""') + '"');
        if (cols.length) csv += cols.join(',') + '\n';
    });

    // TOTAL / M.S from tfoot — filter columns too
    table.querySelectorAll('tfoot tr').forEach(tr => {
        // tfoot colspan cells need special handling — build a flat cell array first
        const cells = [];
        let colIdx = 0;
        tr.querySelectorAll('td').forEach(td => {
            const span = parseInt(td.getAttribute('colspan') || '1');
            cells.push({ text: td.innerText.replace(/\n/g,' ').trim(), span });
            colIdx += span;
        });
        // Expand colspan into individual columns
        const flat = [];
        cells.forEach(c => { for (let i = 0; i < c.span; i++) flat.push(c.text); });
        const filtered = flat.filter((_, i) => selected.has(i));
        if (filtered.length) csv += filtered.map(t => '"'+t.replace(/"/g,'""')+'"').join(',') + '\n';
    });

    const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    const link = document.createElement('a');
    link.href = URL.createObjectURL(blob);
    const fname = <?php echo json_encode(preg_replace('/[^a-zA-Z0-9_-]/', '_', $exam['exam_name'] . '_' . $exam['grade_name'])); ?>;
    link.download = fname + '_Results_<?php echo date('Y-m-d'); ?>.csv';
    link.style.display = 'none';
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
}
</script>

<!-- ── Column Selector Modal ──────────────────────────────────────────────── -->
<div id="colModal" style="
    display:none; position:fixed; inset:0; background:rgba(0,0,0,0.5);
    z-index:9999; align-items:center; justify-content:center;">
    <div style="
        background:white; border-radius:10px; width:520px; max-width:95vw;
        max-height:85vh; overflow:hidden; display:flex; flex-direction:column;
        box-shadow:0 8px 32px rgba(0,0,0,0.3);">

        <!-- Header -->
        <div style="padding:16px 20px; border-bottom:1px solid #e0e0e0; display:flex; align-items:center; gap:10px;">
            <span class="material-icons" style="color:#1976d2;">tune</span>
            <strong id="colModalTitle" style="font-size:16px; flex:1;">Choose Columns</strong>
            <button onclick="closeColumnModal()"
                style="background:none;border:none;cursor:pointer;padding:4px;border-radius:4px;">
                <span class="material-icons" style="font-size:20px;color:#757575;">close</span>
            </button>
        </div>

        <!-- Body -->
        <div style="padding:16px 20px; overflow-y:auto; flex:1;">

            <!-- Select All -->
            <div style="display:flex; align-items:center; gap:8px; margin-bottom:12px;
                        padding-bottom:10px; border-bottom:1px solid #f0f0f0;">
                <input type="checkbox" id="colSelectAll" checked
                       onchange="toggleAllCols(this.checked)"
                       style="width:16px;height:16px;cursor:pointer;">
                <label for="colSelectAll" style="font-weight:600; cursor:pointer; font-size:14px;">
                    Select / Deselect All
                </label>
            </div>

            <!-- Fixed columns -->
            <p style="font-size:11px; color:#9e9e9e; margin-bottom:8px; text-transform:uppercase; letter-spacing:0.5px;">Fixed Columns</p>
            <div style="display:grid; grid-template-columns:1fr 1fr; gap:6px; margin-bottom:14px;">
                <?php
                $fixed_cols = [
                    ['idx'=>0, 'label'=>'Position (POS)'],
                    ['idx'=>1, 'label'=>'Admission No'],
                    ['idx'=>2, 'label'=>'Student Name'],
                    ['idx'=>3, 'label'=>'Class / Stream'],
                ];
                foreach ($fixed_cols as $col): ?>
                <label style="display:flex; align-items:center; gap:8px; cursor:pointer;
                              padding:7px 10px; border-radius:6px; border:1px solid #e0e0e0;
                              font-size:13px;">
                    <input type="checkbox" class="col-check" value="<?php echo $col['idx']; ?>" checked
                           style="width:15px;height:15px;cursor:pointer;">
                    <?php echo htmlspecialchars($col['label']); ?>
                </label>
                <?php endforeach; ?>
            </div>

            <!-- Subject columns -->
            <p style="font-size:11px; color:#9e9e9e; margin-bottom:8px; text-transform:uppercase; letter-spacing:0.5px;">Subjects</p>
            <div style="display:grid; grid-template-columns:1fr 1fr; gap:6px; margin-bottom:14px;">
                <?php foreach ($subjects as $si => $subj):
                    $col_idx = 4 + $si; // 0=POS,1=ADM,2=NAME,3=CLASS, then subjects
                ?>
                <label style="display:flex; align-items:center; gap:8px; cursor:pointer;
                              padding:7px 10px; border-radius:6px; border:1px solid #e0e0e0;
                              font-size:13px;">
                    <input type="checkbox" class="col-check" value="<?php echo $col_idx; ?>" checked
                           style="width:15px;height:15px;cursor:pointer;">
                    <span title="<?php echo htmlspecialchars($subj['subject_name']); ?>">
                        <?php echo htmlspecialchars($subj['subject_code'] ?: $subj['subject_name']); ?>
                        <small style="color:#9e9e9e;">(<?php echo htmlspecialchars($subj['subject_name']); ?>)</small>
                    </span>
                </label>
                <?php endforeach; ?>
            </div>

            <!-- Summary columns -->
            <p style="font-size:11px; color:#9e9e9e; margin-bottom:8px; text-transform:uppercase; letter-spacing:0.5px;">Summary</p>
            <div style="display:grid; grid-template-columns:1fr 1fr 1fr; gap:6px;">
                <?php
                $subj_count = count($subjects);
                $summary_cols = [
                    ['idx' => 4 + $subj_count,     'label' => 'Total'],
                    ['idx' => 4 + $subj_count + 1,  'label' => 'Average %'],
                    ['idx' => 4 + $subj_count + 2,  'label' => 'Grade'],
                ];
                foreach ($summary_cols as $col): ?>
                <label style="display:flex; align-items:center; gap:8px; cursor:pointer;
                              padding:7px 10px; border-radius:6px; border:1px solid #e0e0e0;
                              font-size:13px;">
                    <input type="checkbox" class="col-check" value="<?php echo $col['idx']; ?>" checked
                           style="width:15px;height:15px;cursor:pointer;">
                    <?php echo $col['label']; ?>
                </label>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Footer -->
        <div style="padding:14px 20px; border-top:1px solid #e0e0e0; display:flex; justify-content:flex-end; gap:10px; background:#fafafa;">
            <button onclick="closeColumnModal()"
                    style="padding:9px 20px; background:#f5f5f5; border:1px solid #ddd;
                           border-radius:6px; cursor:pointer; font-size:14px;">
                Cancel
            </button>
            <button id="colModalActionBtn" onclick="doColAction()"
                    style="padding:9px 24px; background:#1976d2; color:white;
                           border:none; border-radius:6px; cursor:pointer;
                           font-size:14px; font-weight:500;">
                Continue
            </button>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
