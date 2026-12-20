<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$exam_id = isset($_GET['exam_id']) ? (int)$_GET['exam_id'] : 0;

if ($exam_id <= 0) {
    header('Location: new_exams');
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
    header('Location: new_exams');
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

// Get exam subjects — use the subjects configured on the exam itself
// (exam_subjects_new), in the same order the exam form/print page use. This is
// the authoritative "created exam" data. Only if the exam has no configured
// subjects do we fall back to whatever subjects actually have marks.
$stmt = $db->prepare("
    SELECT es.subject_id AS id, s.subject_name, s.subject_code
    FROM exam_subjects_new es
    JOIN subjects s ON es.subject_id = s.id
    WHERE es.exam_id = ?
    ORDER BY es.sort_order, s.subject_name
");
$stmt->execute([$exam_id]);
$subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (empty($subjects)) {
    $stmt = $db->prepare("
        SELECT DISTINCT s.id, s.subject_name, s.subject_code
        FROM student_exam_results_new ser
        JOIN subjects s ON ser.subject_id = s.id
        WHERE ser.exam_id = ?
        ORDER BY s.subject_name
    ");
    $stmt->execute([$exam_id]);
    $subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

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

// ── Derive Total / Average / Position from the saved results ─────────────────
// exam_positions_new is only populated when marks are saved through the exam
// form; imported or seeded results leave it empty, which made Total / Average /
// Grade / Pos render as "-". Compute them here so these columns are always shown.
// The exam's total possible marks is the sum of the configured subject maxima —
// the same basis the printable results table uses, so both pages agree.
$total_possible = 0.0;
try {
    $total_possible = (float)$db->query("SELECT COALESCE(SUM(total_marks),0) FROM exam_subjects_new WHERE exam_id = " . (int)$exam_id)->fetchColumn();
} catch (Exception $e) {
    $total_possible = 0.0;
}

foreach ($students as &$student) {
    $sum_marks = 0.0;   // SUM(marks_obtained) — the "Total" column
    $has_abs   = false;
    foreach ($subjects as $subj) {
        $r = $results_map[$student['student_id']][$subj['id']] ?? null;
        if (!$r) continue;
        if ($r['remarks'] === 'ABS' || $r['marks_obtained'] === null) { $has_abs = true; continue; }
        $sum_marks += (float)$r['marks_obtained'];
    }
    $student['__total']   = $sum_marks;
    $student['__avg']     = $total_possible > 0 ? round($sum_marks / $total_possible * 100, 2) : null;
    $student['__has_abs'] = $has_abs;
}
unset($student);

// Rank by total marks (then average) descending — students with an ABS subject
// are left unranked (position 0), exactly like new_exams.php.
$rank_candidates = array_values(array_filter($students, function ($s) {
    return !$s['__has_abs'] && $s['__avg'] !== null;
}));
usort($rank_candidates, function ($a, $b) {
    if ($b['__total'] != $a['__total']) return $b['__total'] < $a['__total'] ? -1 : 1;
    if ($b['__avg']   != $a['__avg'])   return $b['__avg']   < $a['__avg']   ? -1 : 1;
    return strcmp($a['first_name'] . ' ' . $a['last_name'], $b['first_name'] . ' ' . $b['last_name']);
});
$rank_map = [];
$rank = 1;
foreach ($rank_candidates as $s) { $rank_map[$s['student_id']] = $rank++; }

foreach ($students as &$student) {
    $student['total_marks']        = $student['__total'];
    $student['average_percentage'] = $student['__avg'];
    $student['position']           = $rank_map[$student['student_id']] ?? 0;
}
unset($student);

// Present ranked students first (in position order), unranked ones last.
usort($students, function ($a, $b) {
    $pa = $a['position'] > 0 ? $a['position'] : PHP_INT_MAX;
    $pb = $b['position'] > 0 ? $b['position'] : PHP_INT_MAX;
    if ($pa != $pb) return $pa < $pb ? -1 : 1;
    return strcmp($a['first_name'] . ' ' . $a['last_name'], $b['first_name'] . ' ' . $b['last_name']);
});

$page_title = "View Exam Results";
include 'includes/header.php';
?>

<style>
/* ---- All colours come from the system mono theme (light + dark) ---- */
.results-container {
    background: var(--mono-surface, #ffffff);
    color: var(--mono-text, #0f0f0f);
    border: 1px solid var(--mono-border, #dedede);
    border-radius: 10px;
    padding: 24px;
    box-shadow: var(--mono-shadow, 0 2px 4px rgba(0,0,0,0.1));
}

.exam-header {
    margin-bottom: 24px;
    padding-bottom: 16px;
    border-bottom: 1px solid var(--mono-border, #e0e0e0);
}

.exam-title {
    font-size: 24px;
    font-weight: 600;
    color: var(--mono-text, #0f0f0f);
    margin: 0 0 8px 0;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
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
    background: var(--mono-surface-2, #f0f0f0);
    color: var(--mono-text, #0f0f0f);
    border: 1px solid var(--mono-border, #dedede);
}

.badge-type, .badge-grade, .badge-term, .badge-year {
    background: var(--mono-surface-2, #f0f0f0);
    color: var(--mono-text, #0f0f0f);
}

.stream-badge {
    background: var(--mono-surface-2, #f0f0f0);
    color: var(--mono-text, #0f0f0f);
    border: 1px solid var(--mono-border, #dedede);
    padding: 6px 16px;
    border-radius: 16px;
    font-size: 13px;
    font-weight: 500;
}

.table-scroll {
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
}

.results-table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 20px;
    table-layout: fixed;
}

.results-table th {
    background: var(--mono-surface-2, #f0f0f0);
    padding: 8px 5px;
    text-align: left;
    font-weight: 600;
    font-size: 12px;
    line-height: 1.2;
    white-space: normal;
    overflow-wrap: anywhere;
    color: var(--mono-text, #0f0f0f);
    border-bottom: 1px solid var(--mono-border, #dedede);
    position: sticky;
    top: 0;
    z-index: 10;
}

.results-table td {
    padding: 8px 5px;
    font-size: 12.5px;
    overflow-wrap: anywhere;
    border-bottom: 1px solid var(--mono-border, #dedede);
    color: var(--mono-text, #0f0f0f);
}

/* Fixed widths for the identifying columns so the subject columns can share
   the remaining space and the whole table fits without a horizontal scroll. */
.results-table th:nth-child(1), .results-table td:nth-child(1) { width: 42px; }
.results-table th:nth-child(2), .results-table td:nth-child(2) { width: 74px; }
.results-table th:nth-child(3), .results-table td:nth-child(3) { width: 140px; }
.results-table th:nth-child(4), .results-table td:nth-child(4) { width: 90px; }

.results-table tbody tr:hover {
    background: var(--mono-hover, #ededed);
}

/* Monochrome grade scale — higher grades solid, lower grades outlined */
.grade-badge {
    padding: 2px 10px;
    border-radius: 10px;
    font-weight: 600;
    font-size: 11px;
    display: inline-block;
    background: var(--mono-surface-2, #f0f0f0);
    color: var(--mono-text, #0f0f0f);
    border: 1px solid var(--mono-border, #dedede);
}

.grade-7, .grade-6, .grade-5 {
    background: var(--mono-solid, #111111);
    color: var(--mono-on-solid, #ffffff);
    border-color: var(--mono-border-strong, #111111);
}
.grade-4 {
    background: var(--mono-surface-2, #f0f0f0);
    color: var(--mono-text, #0f0f0f);
    border-color: var(--mono-border-strong, #111111);
}
.grade-3, .grade-2, .grade-1 {
    background: transparent;
    color: var(--mono-text, #0f0f0f);
    border: 1px dashed var(--mono-border-strong, #111111);
}

.position-badge {
    padding: 6px 12px;
    border-radius: 50%;
    font-weight: 700;
    font-size: 14px;
    display: inline-block;
    min-width: 36px;
    text-align: center;
    background: transparent;
    color: var(--mono-text, #0f0f0f);
    border: 1px solid var(--mono-border, #dedede);
}

.position-1 {
    background: var(--mono-solid, #111111);
    color: var(--mono-on-solid, #ffffff);
    border-color: var(--mono-border-strong, #111111);
}
.position-2 {
    background: var(--mono-surface-2, #f0f0f0);
    color: var(--mono-text, #0f0f0f);
    border-color: var(--mono-border-strong, #111111);
}
.position-3 {
    background: var(--mono-surface-2, #f0f0f0);
    color: var(--mono-text, #0f0f0f);
}
.position-other {
    background: transparent;
    color: var(--mono-muted, #7c7c7c);
}

.action-buttons {
    display: flex;
    gap: 12px;
    margin-bottom: 20px;
    flex-wrap: wrap;
}

.filter-section {
    background: var(--mono-surface-2, #f0f0f0);
    border: 1px solid var(--mono-border, #dedede);
    padding: 16px;
    border-radius: 8px;
    margin-bottom: 20px;
    display: flex;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
}

.filter-section label {
    font-weight: 500;
    color: var(--mono-text, #0f0f0f);
    font-size: 14px;
}

.filter-section select {
    padding: 8px 12px;
    border: 1px solid var(--mono-border, #dedede);
    border-radius: 6px;
    font-size: 14px;
    background: var(--mono-surface, #ffffff);
    color: var(--mono-text, #0f0f0f);
    cursor: pointer;
    min-width: 200px;
}

.filter-section select:focus {
    outline: none;
    border-color: var(--mono-border-strong, #111111);
}

.filter-hint {
    color: var(--mono-muted, #7c7c7c);
    font-size: 13px;
}

.results-table tfoot .foot-total td {
    background: var(--mono-surface-2, #f0f0f0);
    border-top: 2px solid var(--mono-border-strong, #111111);
    font-weight: 700;
    font-size: 13px;
}
.results-table tfoot .foot-ms td {
    background: var(--mono-surface-2, #f0f0f0);
    border-bottom: 2px solid var(--mono-border-strong, #111111);
    font-weight: 700;
    font-size: 13px;
}

.empty-state-box {
    text-align: center;
    padding: 60px 20px;
    color: var(--mono-muted, #7c7c7c);
}
.empty-state-box .mi {
    font-size: 56px;
    color: var(--mono-border, #dedede);
}
.empty-state-box h3 { color: var(--mono-text, #0f0f0f); margin: 12px 0 4px; }

/* ── Responsive: stack the wide results table into cards on small screens ──
   No horizontal scrolling — every value is labelled and wraps on its own row. */
@media (max-width: 1100px) {
    .results-container { padding: 14px; }
    .exam-title { font-size: 18px; }
    .filter-section { flex-direction: column; align-items: stretch; gap: 8px; }
    .filter-section label { display: flex; align-items: center; gap: 6px; }
    .filter-section select { min-width: 0; width: 100%; }
    .action-buttons .btn { flex: 1 1 45%; }

    .table-scroll { overflow-x: visible; }

    .results-table { margin-top: 12px; }
    .results-table thead { display: none; }
    .results-table,
    .results-table tbody,
    .results-table tfoot,
    .results-table tr,
    .results-table td { display: block; width: 100%; }

    .results-table tbody tr,
    .results-table tfoot tr {
        background: var(--mono-surface, #ffffff) !important;
        border: 1px solid var(--mono-border, #dedede);
        border-radius: 10px;
        margin-bottom: 12px;
        padding: 4px 14px;
    }
    .results-table tbody tr:hover { background: var(--mono-surface, #ffffff); }

    .results-table tbody td { background: transparent !important; }
    .results-table td {
        background: transparent !important;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 8px 0;
        border-bottom: 1px solid var(--mono-border, #dedede);
        text-align: right !important;
        word-break: break-word;
    }
    .results-table td:last-child { border-bottom: 0; }

    .results-table td[data-label]::before {
        content: attr(data-label);
        flex: 0 0 auto;
        margin-right: 10px;
        font-weight: 600;
        font-size: 11px;
        letter-spacing: 0.4px;
        text-transform: uppercase;
        color: var(--mono-muted, #7c7c7c);
        text-align: left;
    }

    /* Student name acts as the card header */
    .results-table td.cell-name {
        font-size: 15px;
        padding: 10px 0;
    }

    .results-table tfoot td[colspan] {
        display: block;
        text-align: left !important;
        padding: 8px 0 4px;
        font-size: 12px;
        letter-spacing: 0.5px;
        text-transform: uppercase;
        color: var(--mono-muted, #7c7c7c);
        border-bottom: 1px solid var(--mono-border, #dedede);
    }
    .results-table tfoot td[colspan]::before { content: none; }
    .results-table tfoot td:empty { display: none; }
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
            <span class="mi mi-filter_list" style="vertical-align: middle; font-size: 18px;"></span>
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
            <span class="filter-hint">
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
        <a href="new_exams" class="btn btn-primary">
            <span class="mi mi-arrow_back"></span>
            Back to Exams
        </a>
        <a href="new_exams?edit_results=<?php echo $exam_id; ?>" class="btn btn-outline">
            <span class="mi mi-edit"></span>
            Edit Results
        </a>
        <button onclick="printExamPage()" class="btn btn-success">
            <span class="mi mi-print"></span>
            Print Results
        </button>
        <button onclick="exportViewToExcel()" class="btn btn-outline">
            <span class="mi mi-download"></span>
            Export Excel
        </button>
    </div>

    <?php if (empty($students)): ?>
        <div class="empty-state-box">
            <span class="mi mi-list_alt"></span>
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
        <div class="table-scroll">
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
                            <td class="cell-pos" data-label="Pos">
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
                            <td class="cell-adm" data-label="Admission No"><?php echo htmlspecialchars($student['admission_number']); ?></td>
                            <td class="cell-name" data-label="Student Name" style="font-weight: 500;">
                                <?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?>
                            </td>
                            <td class="cell-class" data-label="Class"><?php echo htmlspecialchars($student['class_name']); ?></td>
                            <?php 
                            $total = 0;
                            $count = 0;
                            $overall_grade = '-';
                            
                            foreach ($subjects as $subject): 
                                $result = $results_map[$student['student_id']][$subject['id']] ?? null;
                                if ($result && ($result['marks_obtained'] === null || $result['remarks'] === 'ABS')):
                                    // Absent / no mark — never pass null to number_format()
                            ?>
                                <td class="cell-subj" data-label="<?php echo htmlspecialchars($subject['subject_name']); ?>" style="text-align: center;">
                                    <span class="grade-badge">ABS</span>
                                </td>
                            <?php elseif ($result):
                                    $mark = (float)$result['marks_obtained'];
                                    $total += $mark;
                                    $count++;
                                    $overall_grade = $result['grade'];
                            ?>
                                <td class="cell-subj" data-label="<?php echo htmlspecialchars($subject['subject_name']); ?>" style="text-align: center;">
                                    <span><?php echo number_format($mark, 1); ?></span>
                                    <span class="grade-badge grade-<?php echo htmlspecialchars((string)$result['grade']); ?>">
                                        <?php echo htmlspecialchars((string)$result['grade']); ?>
                                    </span>
                                </td>
                            <?php else: ?>
                                <td class="cell-subj" data-label="<?php echo htmlspecialchars($subject['subject_name']); ?>" style="text-align: center; color: var(--mono-muted, #9aa0a6);">-</td>
                            <?php endif; endforeach; ?>
                            
                            <td class="cell-total" data-label="Total" style="text-align: center; font-weight: 700; color: var(--mono-text, #0f0f0f);">
                                <?php echo $student['total_marks'] ? number_format($student['total_marks'], 1) : '-'; ?>
                            </td>
                            <td class="cell-avg" data-label="Average" style="text-align: center; font-weight: 500;">
                                <?php echo $student['average_percentage'] ? number_format($student['average_percentage'], 1) . '%' : '-'; ?>
                            </td>
                            <td class="cell-grade" data-label="Grade" style="text-align: center;">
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
                <tr class="foot-total">
                    <td colspan="4" style="text-align:left; padding:8px 12px; letter-spacing:0.5px;">TOTAL</td>
                    <?php
                    $grand_col_sum = 0;
                    foreach ($subj_totals as $si => $col):
                        $grand_col_sum += $col;
                        $d = ($col == floor($col)) ? (int)$col : number_format($col, 2);
                    ?>
                    <td data-label="<?php echo htmlspecialchars($subjects[$si]['subject_name'] ?? 'Subject'); ?>" style="text-align:center;"><?php echo $d; ?></td>
                    <?php endforeach; ?>
                    <td data-label="Total" style="text-align:center; font-weight:700;">
                        <?php echo ($grand_col_sum == floor($grand_col_sum)) ? (int)$grand_col_sum : number_format($grand_col_sum, 2); ?>
                    </td>
                    <td colspan="2"></td>
                </tr>

                <!-- ── M.S row ── -->
                <tr class="foot-ms">
                    <td colspan="4" style="text-align:left; padding:8px 12px; letter-spacing:0.5px;">M.S</td>
                    <?php
                    $grand_ms = 0;
                    foreach ($subj_totals as $si => $col):
                        $sit  = $subj_sitters[$si];
                        $mean = $sit > 0 ? $col / $sit : 0;
                        $grand_ms += $mean;
                    ?>
                    <td data-label="<?php echo htmlspecialchars($subjects[$si]['subject_name'] ?? 'Subject'); ?>" style="text-align:center;"><?php echo number_format($mean, 2); ?></td>
                    <?php endforeach; ?>
                    <td data-label="Mean" style="text-align:center; font-weight:700;">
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
        background:var(--mono-surface, #ffffff); border-radius:10px; width:520px; max-width:95vw;
        max-height:85vh; overflow:hidden; display:flex; flex-direction:column;
        box-shadow:var(--mono-shadow, 0 8px 32px rgba(0,0,0,0.3));
        border:1px solid var(--mono-border, #dedede);">

        <!-- Header -->
        <div style="padding:16px 20px; border-bottom:1px solid var(--mono-border, #dedede); display:flex; align-items:center; gap:10px;">
            <span class="mi mi-tune" style="color:var(--mono-text, #0f0f0f);"></span>
            <strong id="colModalTitle" style="font-size:16px; flex:1; color:var(--mono-text, #0f0f0f);">Choose Columns</strong>
            <button onclick="closeColumnModal()"
                style="background:none;border:none;cursor:pointer;padding:4px;border-radius:4px;">
                <span class="mi mi-close" style="font-size:20px;color:var(--mono-muted, #7c7c7c);"></span>
            </button>
        </div>

        <!-- Body -->
        <div style="padding:16px 20px; overflow-y:auto; flex:1;">

            <!-- Select All -->
            <div style="display:flex; align-items:center; gap:8px; margin-bottom:12px;
                        padding-bottom:10px; border-bottom:1px solid var(--mono-border, #dedede);">
                <input type="checkbox" id="colSelectAll" checked
                       onchange="toggleAllCols(this.checked)"
                       style="width:16px;height:16px;cursor:pointer;">
                <label for="colSelectAll" style="font-weight:600; cursor:pointer; font-size:14px;">
                    Select / Deselect All
                </label>
            </div>

            <!-- Fixed columns -->
            <p style="font-size:11px; color:var(--mono-muted, #7c7c7c); margin-bottom:8px; text-transform:uppercase; letter-spacing:0.5px;">Fixed Columns</p>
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
                              padding:7px 10px; border-radius:6px; border:1px solid var(--mono-border, #dedede);
                              font-size:13px;">
                    <input type="checkbox" class="col-check" value="<?php echo $col['idx']; ?>" checked
                           style="width:15px;height:15px;cursor:pointer;">
                    <?php echo htmlspecialchars($col['label']); ?>
                </label>
                <?php endforeach; ?>
            </div>

            <!-- Subject columns -->
            <p style="font-size:11px; color:var(--mono-muted, #7c7c7c); margin-bottom:8px; text-transform:uppercase; letter-spacing:0.5px;">Subjects</p>
            <div style="display:grid; grid-template-columns:1fr 1fr; gap:6px; margin-bottom:14px;">
                <?php foreach ($subjects as $si => $subj):
                    $col_idx = 4 + $si; // 0=POS,1=ADM,2=NAME,3=CLASS, then subjects
                ?>
                <label style="display:flex; align-items:center; gap:8px; cursor:pointer;
                              padding:7px 10px; border-radius:6px; border:1px solid var(--mono-border, #dedede);
                              font-size:13px;">
                    <input type="checkbox" class="col-check" value="<?php echo $col_idx; ?>" checked
                           style="width:15px;height:15px;cursor:pointer;">
                    <span title="<?php echo htmlspecialchars($subj['subject_name']); ?>">
                        <?php echo htmlspecialchars($subj['subject_code'] ?: $subj['subject_name']); ?>
                        <small style="color:var(--mono-muted, #7c7c7c);">(<?php echo htmlspecialchars($subj['subject_name']); ?>)</small>
                    </span>
                </label>
                <?php endforeach; ?>
            </div>

            <!-- Summary columns -->
            <p style="font-size:11px; color:var(--mono-muted, #7c7c7c); margin-bottom:8px; text-transform:uppercase; letter-spacing:0.5px;">Summary</p>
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
                              padding:7px 10px; border-radius:6px; border:1px solid var(--mono-border, #dedede);
                              font-size:13px;">
                    <input type="checkbox" class="col-check" value="<?php echo $col['idx']; ?>" checked
                           style="width:15px;height:15px;cursor:pointer;">
                    <?php echo $col['label']; ?>
                </label>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Footer -->
        <div style="padding:14px 20px; border-top:1px solid var(--mono-border, #dedede); display:flex; justify-content:flex-end; gap:10px; background:var(--mono-surface-2, #f0f0f0);">
            <button onclick="closeColumnModal()"
                    style="padding:9px 20px; background:transparent; color:var(--mono-text, #0f0f0f);
                           border:1px solid var(--mono-border-strong, #111111);
                           border-radius:6px; cursor:pointer; font-size:14px;">
                Cancel
            </button>
            <button id="colModalActionBtn" onclick="doColAction()"
                    style="padding:9px 24px; background:var(--mono-solid, #111111); color:var(--mono-on-solid, #ffffff);
                           border:1px solid var(--mono-border-strong, #111111); border-radius:6px; cursor:pointer;
                           font-size:14px; font-weight:500;">
                Continue
            </button>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
