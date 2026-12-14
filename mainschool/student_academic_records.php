<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$student_id = $_GET['id'] ?? '';

if (empty($student_id)) {
    header('Location: students.php');
    exit;
}

// Get student details
$stmt = $db->prepare("
    SELECT s.*, c.class_name, c.grade_level, c.stream_name
    FROM students s
    LEFT JOIN classes c ON s.class_id = c.id
    WHERE s.id = ?
");
$stmt->execute([$student_id]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    header('Location: students.php');
    exit;
}

// Get all exam results for this student
$stmt = $db->prepare("
    SELECT 
        e.exam_name,
        t.term_number as term,
        ay.year_name as academic_year,
        e.exam_date,
        sub.subject_name,
        ser.marks_obtained,
        ser.grade,
        ser.remarks
    FROM student_exam_results_new ser
    INNER JOIN exams_new e ON ser.exam_id = e.id
    INNER JOIN terms t ON e.term_id = t.id
    INNER JOIN academic_years ay ON e.academic_year_id = ay.id
    INNER JOIN subjects sub ON ser.subject_id = sub.id
    WHERE ser.student_id = ?
    ORDER BY ay.year_name DESC, t.term_number DESC, e.exam_date DESC, sub.subject_name
");
$stmt->execute([$student_id]);
$exam_results = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get exam positions
$stmt = $db->prepare("
    SELECT 
        e.exam_name,
        t.term_number as term,
        ay.year_name as academic_year,
        ep.position,
        ep.total_marks,
        ep.average_percentage,
        (SELECT COUNT(*) FROM exam_positions_new WHERE exam_id = e.id) as total_students
    FROM exam_positions_new ep
    INNER JOIN exams_new e ON ep.exam_id = e.id
    INNER JOIN terms t ON e.term_id = t.id
    INNER JOIN academic_years ay ON e.academic_year_id = ay.id
    WHERE ep.student_id = ?
    ORDER BY ay.year_name DESC, t.term_number DESC
");
$stmt->execute([$student_id]);
$positions = $stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = "Academic Records - " . $student['first_name'] . ' ' . $student['last_name'];
include 'includes/header.php';
?>

<style>
body {
    background: #f5f5f5;
    font-family: 'Segoe UI', 'Segoe UI Variable', system-ui, -apple-system, BlinkMacSystemFont, 'Inter', Roboto, 'Helvetica Neue', Arial, sans-serif;
}

.records-container {
    width: 100%;
    padding: 0;
}

.back-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 10px 20px;
    background: white;
    border: none;
    border-radius: 4px;
    text-decoration: none;
    color: #5f6368;
    font-size: 14px;
    font-weight: 500;
    margin: 16px 24px;
    transition: all 0.2s;
    box-shadow: 0 1px 3px rgba(0,0,0,0.12);
}

.back-btn:hover {
    background: #f8f9fa;
    color: #1976d2;
    box-shadow: 0 2px 8px rgba(0,0,0,0.15);
}

.student-header {
    background: linear-gradient(135deg, #1976d2 0%, #1565c0 100%);
    padding: 48px 24px;
    color: white;
    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
}

.student-name {
    font-size: 32px;
    font-weight: 500;
    margin: 0 0 8px 0;
}

.student-info {
    font-size: 18px;
    opacity: 0.9;
}

.content-section {
    background: white;
    margin: 24px;
    padding: 24px;
    border-radius: 8px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

.section-title {
    font-size: 20px;
    font-weight: 500;
    color: #1976d2;
    margin: 0 0 20px 0;
    display: flex;
    align-items: center;
    gap: 8px;
    padding-bottom: 12px;
    border-bottom: 2px solid #e3f2fd;
}

.material-table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 16px;
}

.material-table th {
    background: #f8f9fa;
    color: #5f6368;
    font-weight: 500;
    font-size: 12px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    padding: 12px;
    text-align: left;
    border-bottom: 2px solid #e0e0e0;
}

.material-table td {
    padding: 12px;
    border-bottom: 1px solid #f0f0f0;
    color: #202124;
}

.material-table tr:hover {
    background: #f8f9fa;
}

.grade-badge {
    padding: 4px 12px;
    border-radius: 12px;
    font-size: 12px;
    font-weight: 500;
    display: inline-block;
}

.grade-A { background: #4caf50; color: white; }
.grade-B { background: #8bc34a; color: white; }
.grade-C { background: #ff9800; color: white; }
.grade-D { background: #ff5722; color: white; }
.grade-E { background: #f44336; color: white; }

.empty-state {
    text-align: center;
    padding: 60px 20px;
    color: #5f6368;
}

.empty-state .mi {
    font-size: 80px;
    color: #dadce0;
    margin-bottom: 16px;
}

.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 16px;
    margin-bottom: 24px;
}

.stat-card {
    background: #f8f9fa;
    padding: 20px;
    border-radius: 8px;
    border-left: 4px solid #1976d2;
}

.stat-label {
    font-size: 12px;
    color: #5f6368;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    margin-bottom: 8px;
}

.stat-value {
    font-size: 24px;
    font-weight: 500;
    color: #202124;
}
</style>

<div class="records-container">
    <a href="students.php" class="back-btn">
        <span class="mi mi-arrow_back"></span>
        Back to Students
    </a>
    
    <div class="student-header">
        <h1 class="student-name"><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></h1>
        <p class="student-info">
            <?php echo htmlspecialchars($student['admission_number']); ?> | 
            <?php echo htmlspecialchars($student['class_name'] ?? 'No Class'); ?>
        </p>
    </div>
    
    <!-- Positions Summary -->
    <?php if (!empty($positions)): ?>
    <div class="content-section">
        <h2 class="section-title">
            <span class="mi mi-emoji_events"></span>
            Exam Positions
        </h2>
        
        <table class="material-table">
            <thead>
                <tr>
                    <th>Exam</th>
                    <th>Term</th>
                    <th>Academic Year</th>
                    <th>Position</th>
                    <th>Total Marks</th>
                    <th>Average</th>
                    <th>Out of Students</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($positions as $pos): ?>
                <tr>
                    <td><?php echo htmlspecialchars($pos['exam_name']); ?></td>
                    <td>Term <?php echo $pos['term']; ?></td>
                    <td><?php echo htmlspecialchars($pos['academic_year']); ?></td>
                    <td><strong><?php echo $pos['position']; ?></strong></td>
                    <td><?php echo $pos['total_marks']; ?></td>
                    <td><?php echo number_format($pos['average_percentage'], 1); ?>%</td>
                    <td><?php echo $pos['total_students']; ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
    
    <!-- Exam Results -->
    <div class="content-section">
        <h2 class="section-title">
            <span class="mi mi-assessment"></span>
            Exam Results
        </h2>
        
        <?php if (empty($exam_results)): ?>
        <div class="empty-state">
            <span class="mi mi-school"></span>
            <p>No exam results recorded yet</p>
        </div>
        <?php else: ?>
        <table class="material-table">
            <thead>
                <tr>
                    <th>Exam</th>
                    <th>Term</th>
                    <th>Academic Year</th>
                    <th>Subject</th>
                    <th>Marks</th>
                    <th>Grade</th>
                    <th>Remarks</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($exam_results as $result): ?>
                <tr>
                    <td><?php echo htmlspecialchars($result['exam_name']); ?></td>
                    <td>Term <?php echo $result['term']; ?></td>
                    <td><?php echo htmlspecialchars($result['academic_year']); ?></td>
                    <td><?php echo htmlspecialchars($result['subject_name']); ?></td>
                    <td><?php echo $result['marks_obtained']; ?></td>
                    <td>
                        <span class="grade-badge grade-<?php echo $result['grade']; ?>">
                            <?php echo htmlspecialchars($result['grade']); ?>
                        </span>
                    </td>
                    <td><?php echo htmlspecialchars($result['remarks'] ?? '-'); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
