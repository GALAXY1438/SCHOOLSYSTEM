<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('parent');

$db = (new Database())->connect();

// Get parent information
$stmt = $db->prepare("SELECT id FROM parents WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$parent = $stmt->fetch();

if (!$parent) {
    die("Parent record not found");
}

// Get student ID from URL
$student_id = isset($_GET['student_id']) ? (int)$_GET['student_id'] : 0;
$selected_exam_id = isset($_GET['exam_id']) ? (int)$_GET['exam_id'] : 0;

// Verify this student belongs to this parent
$stmt = $db->prepare("
    SELECT s.*, c.class_name, c.grade_level
    FROM students s
    LEFT JOIN classes c ON s.class_id = c.id
    JOIN student_parents sp ON s.id = sp.student_id
    WHERE s.id = ? AND sp.parent_id = ?
");
$stmt->execute([$student_id, $parent['id']]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    die("Student not found or access denied");
}

// Get exam results - filter by selected exam if specified
$where_clause = "e.grade_id = (SELECT id FROM cbc_grades WHERE grade_name = ?)";
$params = [$student_id, $student['grade_level']];

if ($selected_exam_id > 0) {
    $where_clause .= " AND e.id = ?";
    $params[] = $selected_exam_id;
}

$stmt = $db->prepare("
    SELECT 
        e.id as exam_id,
        e.exam_name,
        e.exam_date,
        t.term_name,
        ay.year_name,
        ep.position,
        ep.total_marks,
        ep.average_percentage,
        ep.subjects_count,
        (SELECT COUNT(*) FROM exam_positions_new WHERE exam_id = e.id) as total_students
    FROM exams_new e
    JOIN terms t ON e.term_id = t.id
    JOIN academic_years ay ON e.academic_year_id = ay.id
    LEFT JOIN exam_positions_new ep ON e.id = ep.exam_id AND ep.student_id = ?
    WHERE $where_clause
    ORDER BY e.exam_date DESC
");
$stmt->execute($params);
$exams = $stmt->fetchAll(PDO::FETCH_ASSOC);

// If an exam has no stored ranking yet, work out the position live so parents
// still see a real rank instead of "N/A/0".
foreach ($exams as &$exam) {
    if ($exam['position'] === null || (int)($exam['total_students'] ?? 0) === 0) {
        $live = computeExamPositionLive($db, $exam['exam_id'], $student_id);
        $exam['position'] = $live['position'];
        $exam['total_students'] = $live['total_students'];
    }
}
unset($exam);

// Gather each exam's subject results (one tab per exam)
$exam_data = [];
foreach ($exams as $exam) {
    // Get subject results for this exam - Group components with parent
    $stmt = $db->prepare("
        SELECT 
            COALESCE(ps.subject_name, s.subject_name) as subject_name,
            SUM(ser.marks_obtained) as marks_obtained,
            SUM(ser.total_marks) as total_marks,
            ROUND(AVG(ser.percentage), 2) as percentage,
            MAX(ser.grade) as grade,
            GROUP_CONCAT(DISTINCT ser.remarks SEPARATOR '; ') as remarks
        FROM student_exam_results_new ser
        JOIN subjects s ON ser.subject_id = s.id
        LEFT JOIN subjects ps ON s.parent_subject_id = ps.id
        WHERE ser.exam_id = ? AND ser.student_id = ?
        GROUP BY COALESCE(s.parent_subject_id, s.id), COALESCE(ps.subject_name, s.subject_name)
        ORDER BY subject_name
    ");
    $stmt->execute([$exam['exam_id'], $student_id]);
    $subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($subjects)) {
        continue;
    }

    // Null-safe summary values, falling back to computed subject totals
    $total_marks = $exam['total_marks'];
    if ($total_marks === null) {
        $total_marks = array_sum(array_map('floatval', array_column($subjects, 'marks_obtained')));
    }
    $average = $exam['average_percentage'];
    if ($average === null) {
        $average = array_sum(array_map('floatval', array_column($subjects, 'percentage'))) / count($subjects);
    }
    $subjects_count = $exam['subjects_count'] ?? count($subjects);

    $exam_data[] = [
        'exam' => $exam,
        'subjects' => $subjects,
        'total_marks' => $total_marks,
        'average' => $average,
        'subjects_count' => $subjects_count,
    ];
}

// Decide which exam tab opens first
$valid_exam_ids = array_map(static fn($d) => (int)$d['exam']['exam_id'], $exam_data);
$active_exam_id = in_array($selected_exam_id, $valid_exam_ids, true)
    ? $selected_exam_id
    : ($valid_exam_ids[0] ?? 0);

$page_title = "Exam Results - " . $student['first_name'] . " " . $student['last_name'];
$page_subtitle = "View exam results and academic performance";
include 'includes/parent_material_header.php';
?>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

html, body {
    max-width: 100vw;
    overflow-x: hidden;
}

body {
    font-family: 'Roboto', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
    background: var(--mono-bg, #f4f4f4);
    color: var(--mono-text, #0f0f0f);
    padding-bottom: 70px; /* Space for bottom nav on mobile */
}

.results-container {
    padding: 24px;
    max-width: 1200px;
    margin: 0 auto;
    width: 100%;
    overflow-x: hidden;
}

.back-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 8px 14px;
    background: var(--mono-surface, #fff);
    border: 1px solid var(--mono-border, #dedede);
    border-radius: 6px;
    text-decoration: none;
    color: var(--mono-text-2, #4a4a4a);
    font-size: 13px;
    font-weight: 500;
    margin-bottom: 20px;
    transition: background .2s, color .2s;
}

.back-btn:hover {
    background: var(--mono-hover, #ededed);
    color: var(--mono-text, #0f0f0f);
}

.back-btn .mi {
    font-size: 18px;
}

.student-header {
    background: var(--mono-surface, #fff);
    padding: 18px 20px;
    border: 1px solid var(--mono-border, #dedede);
    border-radius: 10px;
    margin-bottom: 20px;
    display: flex;
    align-items: center;
    gap: 16px;
}

.student-avatar {
    width: 48px;
    height: 48px;
    border-radius: 10px;
    background: var(--app-accent, #ff9800);
    color: #ffffff;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 17px;
    font-weight: 600;
    flex-shrink: 0;
}

.student-info h1 {
    font-size: 18px;
    font-weight: 600;
    margin-bottom: 3px;
    color: var(--mono-text, #0f0f0f);
}

.student-info p {
    color: var(--mono-muted, #7c7c7c);
    font-size: 12.5px;
}

/* ---------- Exam tab bar ---------- */
.exam-tabs {
    display: flex;
    gap: 6px;
    flex-wrap: wrap;
    padding: 6px;
    background: var(--mono-surface-2, #f0f0f0);
    border: 1px solid var(--mono-border, #dedede);
    border-radius: 10px;
    margin-bottom: 20px;
}

.exam-tab {
    flex: 1 1 auto;
    padding: 9px 14px;
    border: 1px solid transparent;
    border-radius: 7px;
    background: transparent;
    color: var(--mono-text-2, #4a4a4a);
    font-family: inherit;
    font-size: 13px;
    font-weight: 500;
    cursor: pointer;
    white-space: nowrap;
    text-align: center;
    transition: background .18s, color .18s;
}

.exam-tab:hover {
    background: var(--mono-hover, #ededed);
    color: var(--mono-text, #0f0f0f);
}

.exam-tab.active {
    background: var(--mono-solid, #111111);
    color: var(--mono-on-solid, #ffffff);
    border-color: var(--mono-border-strong, #111111);
}

.exam-tab .tab-sub {
    display: block;
    font-size: 11px;
    font-weight: 400;
    opacity: .75;
    margin-top: 2px;
}

.exam-panel {
    display: none;
}

.exam-panel.active {
    display: block;
}

.exam-card {
    background: var(--mono-surface, #fff);
    border: 1px solid var(--mono-border, #dedede);
    border-radius: 10px;
    margin-bottom: 20px;
    overflow: hidden;
}

.exam-header {
    background: var(--mono-surface, #fff);
    color: var(--mono-text, #0f0f0f);
    padding: 16px 20px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    border-bottom: 1px solid var(--mono-border, #dedede);
}

.exam-title h3 {
    font-size: 16px;
    font-weight: 600;
    margin-bottom: 3px;
}

.exam-title p {
    font-size: 12.5px;
    color: var(--mono-muted, #7c7c7c);
}

.btn-print {
    background: transparent;
    color: var(--mono-text, #0f0f0f);
    border: 1px solid var(--mono-border-strong, #111111);
    padding: 8px 14px;
    border-radius: 6px;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-size: 12.5px;
    font-weight: 500;
    white-space: nowrap;
    transition: background .2s, color .2s;
}

.btn-print:hover {
    background: var(--mono-solid, #111111);
    color: var(--mono-on-solid, #ffffff);
}

.btn-print .mi {
    font-size: 16px;
}

.exam-summary {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 0;
    padding: 18px 20px;
    background: var(--mono-surface-2, #f0f0f0);
    border-bottom: 1px solid var(--mono-border, #dedede);
}

.summary-item {
    text-align: center;
    padding: 0 14px;
    border-right: 1px solid var(--mono-border, #dedede);
}

.summary-item:last-child {
    border-right: none;
}

.summary-label {
    font-size: 11px;
    color: var(--mono-muted, #7c7c7c);
    margin-bottom: 6px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    font-weight: 600;
}

.summary-value {
    font-size: 22px;
    font-weight: 600;
    color: var(--mono-text, #0f0f0f);
}

.subjects-table {
    width: 100%;
    border-collapse: collapse;
    table-layout: fixed;
}

.table-wrapper {
    width: 100%;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
}

.subjects-table thead {
    background: var(--mono-surface-2, #f0f0f0);
}

.subjects-table th {
    padding: 12px 20px;
    text-align: left;
    font-weight: 600;
    font-size: 11px;
    color: var(--mono-muted, #7c7c7c);
    text-transform: uppercase;
    letter-spacing: 0.5px;
    border-bottom: 1px solid var(--mono-border, #dedede);
}

.subjects-table td {
    padding: 14px 20px;
    text-align: left;
    border-bottom: 1px solid var(--mono-border, #dedede);
    font-size: 13.5px;
    color: var(--mono-text, #0f0f0f);
}

.subjects-table tbody tr:hover {
    background: var(--mono-hover, #ededed);
}

.subjects-table tbody tr:last-child td {
    border-bottom: none;
}

.grade-badge {
    display: inline-block;
    padding: 3px 9px;
    border-radius: 5px;
    font-weight: 600;
    font-size: 12.5px;
    background: var(--mono-surface-2, #f0f0f0);
    color: var(--mono-text, #0f0f0f);
    border: 1px solid var(--mono-border, #dedede);
}

/* Monochrome grade scale keeps a subtle hierarchy */
.grade-EE1, .grade-EE2 {
    background: var(--mono-solid, #111111);
    color: var(--mono-on-solid, #ffffff);
    border-color: var(--mono-border-strong, #111111);
}

.grade-ME1, .grade-ME2 {
    background: var(--mono-surface-2, #f0f0f0);
    color: var(--mono-text, #0f0f0f);
}

.grade-AE1, .grade-AE2 {
    background: transparent;
    border: 1px solid var(--mono-border-strong, #111111);
}

.grade-BE1, .grade-BE2 {
    background: transparent;
    border: 1px dashed var(--mono-border-strong, #111111);
}

.no-results {
    text-align: center;
    padding: 60px 24px;
    color: var(--mono-muted, #7c7c7c);
}

.no-results .mi {
    font-size: 56px;
    color: var(--mono-border, #dedede);
    margin-bottom: 14px;
}

.no-results h3 {
    font-size: 16px;
    font-weight: 600;
    margin-bottom: 6px;
    color: var(--mono-text, #0f0f0f);
}

.no-results p {
    font-size: 13px;
    color: var(--mono-muted, #7c7c7c);
}

@media (max-width: 768px) {
    html, body {
        max-width: 100vw;
        overflow-x: hidden;
        position: relative;
    }

    .results-container {
        padding: 16px;
        width: 100%;
        max-width: 100vw;
    }

    .student-header {
        flex-direction: column;
        text-align: center;
        width: 100%;
    }

    .exam-tab {
        flex: 1 1 100%;
    }

    .exam-header {
        flex-direction: column;
        gap: 12px;
        text-align: center;
        width: 100%;
    }

    .exam-summary {
        grid-template-columns: repeat(2, 1fr);
        gap: 14px;
        width: 100%;
    }

    .summary-item {
        border-right: none;
        border-bottom: 1px solid var(--mono-border, #dedede);
        padding-bottom: 14px;
    }

    .summary-item:nth-child(3),
    .summary-item:nth-child(4) {
        border-bottom: none;
        padding-bottom: 0;
    }

    .subjects-table {
        font-size: 11px;
        display: block;
        width: 100%;
    }

    .subjects-table thead,
    .subjects-table tbody,
    .subjects-table tr,
    .subjects-table th,
    .subjects-table td {
        display: block;
        width: 100%;
    }

    .subjects-table thead {
        display: none;
    }

    .subjects-table tr {
        margin-bottom: 16px;
        border: 1px solid var(--mono-border, #dedede);
        border-radius: 8px;
        padding: 12px;
        background: var(--mono-surface, #fff);
    }

    .subjects-table td {
        padding: 8px 0;
        text-align: left;
        border: none;
        position: relative;
        padding-left: 50%;
    }

    .subjects-table td:before {
        content: attr(data-label);
        position: absolute;
        left: 0;
        width: 45%;
        padding-right: 10px;
        font-weight: 600;
        color: var(--mono-muted, #7c7c7c);
        font-size: 11px;
    }
}
</style>

<script>
function switchExamTab(examId) {
    document.querySelectorAll('.exam-tab').forEach(function (tab) {
        tab.classList.toggle('active', tab.dataset.exam === String(examId));
    });
    document.querySelectorAll('.exam-panel').forEach(function (panel) {
        panel.classList.toggle('active', panel.dataset.exam === String(examId));
    });
    try {
        const url = new URL(window.location.href);
        url.searchParams.set('student_id', <?php echo (int)$student_id; ?>);
        url.searchParams.set('exam_id', examId);
        window.history.replaceState({}, '', url.toString());
    } catch (e) { /* no-op */ }
}
</script>

<div class="results-container">
    <a href="parent_dashboard" class="back-btn">
        <span class="mi mi-arrow_back"></span>
        Back to Dashboard
    </a>

    <div class="student-header">
        <div class="student-avatar">
            <?php echo strtoupper(substr($student['first_name'], 0, 1) . substr($student['last_name'], 0, 1)); ?>
        </div>
        <div class="student-info">
            <h1><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></h1>
            <p>
                <strong>Admission Number:</strong> <?php echo htmlspecialchars((string)($student['admission_number'] ?? '')); ?> |
                <strong>Class:</strong> <?php echo htmlspecialchars((string)($student['class_name'] ?? '')); ?>
            </p>
        </div>
    </div>

    <?php if (empty($exam_data)): ?>
        <div class="exam-card">
            <div class="no-results">
                <span class="mi mi-assessment"></span>
                <h3>No Exam Results Available</h3>
                <p>Exam results will appear here once they are published by the school.</p>
            </div>
        </div>
    <?php else: ?>
        <div class="exam-tabs" role="tablist">
            <?php foreach ($exam_data as $data): $exam = $data['exam']; ?>
                <button type="button"
                        class="exam-tab <?php echo ((int)$exam['exam_id'] === $active_exam_id) ? 'active' : ''; ?>"
                        data-exam="<?php echo (int)$exam['exam_id']; ?>"
                        role="tab"
                        onclick="switchExamTab(<?php echo (int)$exam['exam_id']; ?>)">
                    <?php echo htmlspecialchars($exam['exam_name']); ?>
                    <span class="tab-sub"><?php echo htmlspecialchars($exam['term_name'] . ' · ' . $exam['year_name']); ?></span>
                </button>
            <?php endforeach; ?>
        </div>

        <?php foreach ($exam_data as $data): $exam = $data['exam']; $subjects = $data['subjects']; ?>
            <div class="exam-panel <?php echo ((int)$exam['exam_id'] === $active_exam_id) ? 'active' : ''; ?>"
                 data-exam="<?php echo (int)$exam['exam_id']; ?>">
                <div class="exam-card">
                    <div class="exam-header">
                        <div class="exam-title">
                            <h3><?php echo htmlspecialchars($exam['exam_name']); ?></h3>
                            <p><?php echo htmlspecialchars($exam['term_name'] . ' - ' . $exam['year_name']); ?> | <?php echo date('M j, Y', strtotime($exam['exam_date'])); ?></p>
                        </div>
                        <a href="print_transcript?admission_number=<?php echo urlencode($student['admission_number']); ?>&exam_id=<?php echo (int)$exam['exam_id']; ?>" target="_blank" class="btn-print">
                            <span class="mi mi-print"></span>
                            Print Transcript
                        </a>
                    </div>

                    <div class="exam-summary">
                        <div class="summary-item">
                            <div class="summary-label">Position</div>
                            <div class="summary-value"><?php echo is_numeric($exam['position']) ? (int)$exam['position'] : 'N/A'; ?>/<?php echo (int)($exam['total_students'] ?? 0); ?></div>
                        </div>
                        <div class="summary-item">
                            <div class="summary-label">Total Marks</div>
                            <div class="summary-value"><?php echo round((float)$data['total_marks']); ?></div>
                        </div>
                        <div class="summary-item">
                            <div class="summary-label">Average</div>
                            <div class="summary-value"><?php echo number_format((float)$data['average'], 1); ?>%</div>
                        </div>
                        <div class="summary-item">
                            <div class="summary-label">Subjects</div>
                            <div class="summary-value"><?php echo (int)$data['subjects_count']; ?></div>
                        </div>
                    </div>

                    <div class="table-wrapper">
                        <table class="subjects-table">
                            <thead>
                                <tr>
                                    <th>Subject</th>
                                    <th style="text-align: center;">Marks</th>
                                    <th style="text-align: center;">Percentage</th>
                                    <th style="text-align: center;">Grade</th>
                                    <th>Remarks</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($subjects as $subject): ?>
                                <tr>
                                    <td data-label="Subject"><?php echo htmlspecialchars(html_entity_decode((string)($subject['subject_name'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8')); ?></td>
                                    <td data-label="Marks" style="text-align: center;"><?php echo round((float)($subject['marks_obtained'] ?? 0)); ?>/<?php echo round((float)($subject['total_marks'] ?? 0)); ?></td>
                                    <td data-label="Percentage" style="text-align: center;"><?php echo number_format((float)($subject['percentage'] ?? 0), 1); ?>%</td>
                                    <td data-label="Grade" style="text-align: center;">
                                        <span class="grade-badge grade-<?php echo htmlspecialchars((string)($subject['grade'] ?? '')); ?>">
                                            <?php echo htmlspecialchars((string)($subject['grade'] ?? '—')); ?>
                                        </span>
                                    </td>
                                    <td data-label="Remarks"><?php echo htmlspecialchars((string)($subject['remarks'] ?? '—')); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<!-- Mobile Bottom Navigation -->
<?php include 'includes/parent_bottom_nav.php'; ?>

</body>
</html>
