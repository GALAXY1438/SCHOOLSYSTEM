<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$exam_id = (int)($_GET['exam_id'] ?? $_GET['id'] ?? 0);

if ($exam_id <= 0) {
    header('Location: new_exams.php');
    exit;
}

$exam = null;
$students = [];
$total_subjects = 0;
$error_message = '';

try {
    $stmt = $db->prepare("
        SELECT e.*, c.class_name, c.grade_level, c.stream_name
        FROM exams e
        LEFT JOIN classes c ON e.class_id = c.id
        WHERE e.id = ?
    ");
    $stmt->execute([$exam_id]);
    $exam = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$exam) {
        header('Location: new_exams.php');
        exit;
    }

    $stmt = $db->prepare("
        SELECT s.id, s.first_name, s.last_name, s.admission_number,
               CONCAT(s.first_name, ' ', s.last_name) AS full_name,
               ep.position, ep.total_marks, ep.average_percentage,
               (SELECT COUNT(*) FROM student_exam_results ser
                 WHERE ser.student_id = s.id AND ser.exam_id = ?) AS subjects_completed
        FROM students s
        LEFT JOIN exam_positions ep ON ep.student_id = s.id AND ep.exam_id = ?
        WHERE s.class_id = ? AND s.status = 'active'
        ORDER BY ep.position ASC NULLS LAST, s.first_name, s.last_name
    ");
    $stmt->execute([$exam_id, $exam_id, $exam['class_id']]);
    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $db->prepare("SELECT COUNT(*) FROM exam_subjects WHERE exam_id = ?");
    $stmt->execute([$exam_id]);
    $total_subjects = (int)$stmt->fetchColumn();
} catch (Exception $e) {
    $error_message = $e->getMessage();
}

$ranked = 0;
$avg_sum = 0.0;
$avg_n = 0;
foreach ($students as $s) {
    if ($s['position'] !== null) {
        $ranked++;
    }
    if ($s['average_percentage'] !== null) {
        $avg_sum += (float)$s['average_percentage'];
        $avg_n++;
    }
}
$class_average = $avg_n > 0 ? round($avg_sum / $avg_n, 1) : null;

$page_title = "Exam Reports - " . ($exam['exam_name'] ?? '');
include 'includes/header.php';
?>

<style>
.reports-container { padding: 0; }
.report-back {
    display: inline-flex; align-items: center; gap: 6px;
    height: 30px; padding: 0 12px; margin: 0 0 12px;
    background: transparent; border: 1px solid var(--mono-border-strong);
    border-radius: 6px; color: var(--mono-text); font-size: 12px;
    font-weight: 500; text-decoration: none;
}
.report-back:hover { background: var(--mono-hover); }
.report-back .material-icons { font-size: 16px; }
.report-header {
    background: var(--mono-surface); border: 1px solid var(--mono-border);
    border-radius: 10px; padding: 16px 18px; margin-bottom: 14px;
}
.report-header h1 { font-size: 20px; font-weight: 600; margin: 0 0 4px; color: var(--mono-text); }
.report-header p { font-size: 12.5px; color: var(--mono-muted); margin: 0; }
.summary-cards {
    display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    gap: 10px; margin-bottom: 14px;
}
.summary-card {
    display: flex; align-items: center; gap: 12px;
    background: var(--mono-surface); border: 1px solid var(--mono-border);
    border-radius: 10px; padding: 12px 14px;
}
.card-icon {
    width: 34px; height: 34px; border-radius: 8px; flex: none;
    display: flex; align-items: center; justify-content: center;
    background: var(--mono-surface-2) !important;
}
.card-icon .material-icons { font-size: 18px; color: var(--mono-text) !important; }
.card-content h3 { font-size: 20px; font-weight: 600; margin: 0; color: var(--mono-text); line-height: 1.2; }
.card-content p { font-size: 9.5px; text-transform: uppercase; letter-spacing: .5px; color: var(--mono-muted); margin: 2px 0 0; }
.report-card {
    background: var(--mono-surface); border: 1px solid var(--mono-border);
    border-radius: 10px; padding: 14px 16px; margin-bottom: 14px;
}
.report-card .section-title {
    font-size: 14px; font-weight: 600; color: var(--mono-text);
    margin: 0 0 10px; padding-bottom: 8px; border-bottom: 1px solid var(--mono-border);
}
.report-table { width: 100%; border-collapse: collapse; }
.report-table th {
    background: var(--mono-surface-2); color: var(--mono-muted);
    font-size: 10.5px; font-weight: 600; text-transform: uppercase; letter-spacing: .5px;
    text-align: left; padding: 8px 10px; border-bottom: 1px solid var(--mono-border);
}
.report-table td {
    padding: 8px 10px; font-size: 12.5px; color: var(--mono-text);
    border-bottom: 1px solid var(--mono-border);
}
.report-table tr:hover td { background: var(--mono-hover); }
.pos-pill {
    display: inline-block; min-width: 26px; text-align: center;
    padding: 2px 9px; border-radius: 999px; font-size: 10px; font-weight: 600;
    background: var(--mono-surface-2); border: 1px solid var(--mono-border);
}
.empty-state { text-align: center; padding: 32px 16px; color: var(--mono-muted); }
.empty-state .material-icons { font-size: 40px; color: var(--mono-muted); display: block; margin-bottom: 8px; }
.alert-error {
    background: var(--mono-surface-2); border: 1px solid var(--mono-border-strong);
    border-radius: 8px; padding: 12px 14px; font-size: 12.5px; color: var(--mono-text);
    margin-bottom: 14px;
}
</style>

<div class="reports-container">
    <a href="new_exams.php" class="report-back">
        <span class="material-icons">arrow_back</span> Back to Exams
    </a>

    <div class="report-header">
        <h1>Exam Reports</h1>
        <p>
            <?php echo htmlspecialchars($exam['exam_name'] ?? 'Exam'); ?> &bull;
            <?php echo htmlspecialchars($exam['class_name'] ?? 'All Classes'); ?> &bull;
            <?php echo !empty($exam['exam_date']) ? date('M j, Y', strtotime($exam['exam_date'])) : 'No date'; ?>
        </p>
    </div>

    <?php if ($error_message): ?>
    <div class="alert-error"><?php echo htmlspecialchars($error_message); ?></div>
    <?php endif; ?>

    <div class="summary-cards">
        <div class="summary-card">
            <div class="card-icon"><span class="material-icons">school</span></div>
            <div class="card-content">
                <h3><?php echo count($students); ?></h3>
                <p>Total Students</p>
            </div>
        </div>
        <div class="summary-card">
            <div class="card-icon"><span class="material-icons">menu_book</span></div>
            <div class="card-content">
                <h3><?php echo $total_subjects; ?></h3>
                <p>Subjects</p>
            </div>
        </div>
        <div class="summary-card">
            <div class="card-icon"><span class="material-icons">leaderboard</span></div>
            <div class="card-content">
                <h3><?php echo $ranked; ?></h3>
                <p>Ranked Students</p>
            </div>
        </div>
        <div class="summary-card">
            <div class="card-icon"><span class="material-icons">insights</span></div>
            <div class="card-content">
                <h3><?php echo $class_average !== null ? $class_average . '%' : '—'; ?></h3>
                <p>Class Average</p>
            </div>
        </div>
    </div>

    <div class="report-card">
        <h2 class="section-title">Student Results</h2>
        <?php if (empty($students)): ?>
        <div class="empty-state">
            <span class="material-icons">event_busy</span>
            No active students in this class.
        </div>
        <?php else: ?>
        <table class="report-table">
            <thead>
                <tr>
                    <th style="width:64px;">Pos</th>
                    <th>Student</th>
                    <th>Adm. No</th>
                    <th style="width:90px;">Subjects</th>
                    <th style="width:110px;">Total Marks</th>
                    <th style="width:110px;">Average</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($students as $s): ?>
                <tr>
                    <td>
                        <?php if ($s['position'] !== null): ?>
                        <span class="pos-pill"><?php echo (int)$s['position']; ?></span>
                        <?php else: ?>—<?php endif; ?>
                    </td>
                    <td><?php echo htmlspecialchars($s['full_name']); ?></td>
                    <td><?php echo htmlspecialchars($s['admission_number']); ?></td>
                    <td><?php echo (int)$s['subjects_completed']; ?></td>
                    <td><?php echo $s['total_marks'] !== null ? rtrim(rtrim(number_format((float)$s['total_marks'], 1), '0'), '.') : '—'; ?></td>
                    <td><?php echo $s['average_percentage'] !== null ? rtrim(rtrim(number_format((float)$s['average_percentage'], 1), '0'), '.') . '%' : '—'; ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
