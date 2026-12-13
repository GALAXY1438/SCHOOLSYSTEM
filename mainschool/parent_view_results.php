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

// Get all exams for dropdown
$stmt = $db->prepare("
    SELECT 
        e.id as exam_id,
        e.exam_name,
        e.exam_date,
        t.term_name,
        ay.year_name
    FROM exams_new e
    JOIN terms t ON e.term_id = t.id
    JOIN academic_years ay ON e.academic_year_id = ay.id
    WHERE e.grade_id = (SELECT id FROM cbc_grades WHERE grade_name = ?)
    ORDER BY e.exam_date DESC
");
$stmt->execute([$student['grade_level']]);
$all_exams = $stmt->fetchAll(PDO::FETCH_ASSOC);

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
    background: #f5f5f5;
    color: #202124;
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
    padding: 8px 16px;
    background: white;
    border: none;
    border-radius: 4px;
    text-decoration: none;
    color: #5f6368;
    font-size: 14px;
    font-weight: 500;
    margin-bottom: 24px;
    box-shadow: 0 1px 2px rgba(0,0,0,0.1);
    transition: all 0.2s;
}

.back-btn:hover {
    background: #f8f9fa;
    box-shadow: 0 2px 4px rgba(0,0,0,0.15);
}

.back-btn .material-icons {
    font-size: 18px;
}

.student-header {
    background: white;
    padding: 24px;
    border-radius: 8px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.12), 0 1px 2px rgba(0,0,0,0.24);
    margin-bottom: 24px;
    display: flex;
    align-items: center;
    gap: 20px;
}

.student-avatar {
    width: 64px;
    height: 64px;
    border-radius: 50%;
    background: linear-gradient(135deg, #ff6f00 0%, #ff9800 100%);
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-size: 24px;
    font-weight: 500;
    flex-shrink: 0;
}

.student-info h1 {
    font-size: 20px;
    font-weight: 500;
    margin-bottom: 4px;
    color: #202124;
}

.student-info p {
    color: #5f6368;
    font-size: 13px;
}

.exam-card {
    background: white;
    border-radius: 8px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.12), 0 1px 2px rgba(0,0,0,0.24);
    margin-bottom: 24px;
    overflow: hidden;
}

.exam-header {
    background: linear-gradient(135deg, #ff6f00 0%, #ff9800 100%);
    color: white;
    padding: 20px 24px;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.exam-title h3 {
    font-size: 18px;
    font-weight: 500;
    margin-bottom: 4px;
}

.exam-title p {
    font-size: 13px;
    opacity: 0.9;
}

.btn-print {
    background: rgba(255,255,255,0.2);
    color: white;
    border: 1px solid rgba(255,255,255,0.3);
    padding: 8px 16px;
    border-radius: 4px;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    font-size: 13px;
    font-weight: 500;
    transition: all 0.2s;
}

.btn-print:hover {
    background: rgba(255,255,255,0.3);
}

.btn-print .material-icons {
    font-size: 18px;
}

.exam-summary {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 0;
    padding: 20px 24px;
    background: #fafafa;
    border-bottom: 1px solid #e0e0e0;
}

.summary-item {
    text-align: center;
    padding: 0 16px;
    border-right: 1px solid #e0e0e0;
}

.summary-item:last-child {
    border-right: none;
}

.summary-label {
    font-size: 11px;
    color: #5f6368;
    margin-bottom: 8px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    font-weight: 500;
}

.summary-value {
    font-size: 24px;
    font-weight: 400;
    color: #202124;
}

.summary-value.position {
    color: #f57c00;
}

.summary-value.average {
    color: #2e7d32;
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
    background: #fafafa;
}

.subjects-table th {
    padding: 12px 24px;
    text-align: left;
    font-weight: 500;
    font-size: 12px;
    color: #5f6368;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    border-bottom: 1px solid #e0e0e0;
}

.subjects-table td {
    padding: 16px 24px;
    text-align: left;
    border-bottom: 1px solid #f0f0f0;
    font-size: 14px;
    color: #202124;
}

.subjects-table tbody tr:hover {
    background: #fafafa;
}

.subjects-table tbody tr:last-child td {
    border-bottom: none;
}

.grade-badge {
    display: inline-block;
    padding: 4px 10px;
    border-radius: 4px;
    font-weight: 500;
    font-size: 13px;
}

.grade-EE1, .grade-EE2 { 
    background: #e8f5e9; 
    color: #2e7d32; 
}

.grade-ME1, .grade-ME2 { 
    background: #fff9c4; 
    color: #f57f17; 
}

.grade-AE1, .grade-AE2 { 
    background: #ffe0b2; 
    color: #e65100; 
}

.grade-BE1, .grade-BE2 { 
    background: #ffcdd2; 
    color: #c62828; 
}

.no-results {
    text-align: center;
    padding: 80px 24px;
    color: #5f6368;
}

.no-results .material-icons {
    font-size: 64px;
    color: #dadce0;
    margin-bottom: 16px;
}

.no-results h3 {
    font-size: 18px;
    font-weight: 500;
    margin-bottom: 8px;
    color: #202124;
}

.no-results p {
    font-size: 14px;
    color: #5f6368;
}

.exam-filter-card {
    background: white;
    border-radius: 8px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.12), 0 1px 2px rgba(0,0,0,0.24);
    margin-bottom: 24px;
    overflow: hidden;
}

.filter-header {
    background: linear-gradient(135deg, #ff6f00 0%, #ff9800 100%);
    color: white;
    padding: 16px 24px;
    display: flex;
    align-items: center;
    gap: 12px;
    font-size: 16px;
    font-weight: 500;
}

.filter-header .material-icons {
    font-size: 22px;
}

.filter-content {
    padding: 20px 24px;
}

.exam-select {
    width: 100%;
    padding: 12px 16px;
    border: 2px solid #e0e0e0;
    border-radius: 8px;
    font-size: 15px;
    font-family: inherit;
    background: white;
    color: #202124;
    cursor: pointer;
    transition: all 0.2s;
}

.exam-select:hover {
    border-color: #ff9800;
}

.exam-select:focus {
    outline: none;
    border-color: #ff6f00;
    box-shadow: 0 0 0 3px rgba(255, 111, 0, 0.1);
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
    
    .exam-header {
        flex-direction: column;
        gap: 16px;
        text-align: center;
        width: 100%;
    }
    
    .exam-summary {
        grid-template-columns: repeat(2, 1fr);
        gap: 16px;
        width: 100%;
    }
    
    .summary-item {
        border-right: none;
        border-bottom: 1px solid #e0e0e0;
        padding-bottom: 16px;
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
        border: 1px solid #e0e0e0;
        border-radius: 8px;
        padding: 12px;
        background: white;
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
        font-weight: 500;
        color: #5f6368;
        font-size: 11px;
    }
    
    /* Make cards more app-like */
    .exam-card {
        border-radius: 12px;
        margin-bottom: 16px;
    }
    
    .student-header {
        border-radius: 12px;
        padding: 20px;
    }
    
    .exam-filter-card {
        border-radius: 12px;
        margin-bottom: 16px;
    }
    
    .filter-header {
        padding: 12px 16px;
        font-size: 14px;
    }
    
    .filter-header .material-icons {
        font-size: 20px;
    }
    
    .filter-content {
        padding: 16px;
    }
    
    .exam-select {
        font-size: 14px;
        padding: 10px 14px;
    }
}
</style>

<script>
function filterByExam(examId) {
    const studentId = <?php echo $student_id; ?>;
    const url = new URL(window.location.href);
    url.searchParams.set('student_id', studentId);
    
    if (examId > 0) {
        url.searchParams.set('exam_id', examId);
    } else {
        url.searchParams.delete('exam_id');
    }
    
    window.location.href = url.toString();
}
</script>

<div class="results-container">
    <a href="parent_dashboard.php" class="back-btn">
        <span class="material-icons">arrow_back</span>
        Back to Dashboard
    </a>
    
    <div class="student-header">
        <div class="student-avatar">
            <?php echo strtoupper(substr($student['first_name'], 0, 1) . substr($student['last_name'], 0, 1)); ?>
        </div>
        <div class="student-info">
            <h1><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></h1>
            <p>
                <strong>Admission Number:</strong> <?php echo htmlspecialchars($student['admission_number']); ?> | 
                <strong>Class:</strong> <?php echo htmlspecialchars($student['class_name']); ?>
            </p>
        </div>
    </div>
    
    <?php if (!empty($all_exams)): ?>
    <div class="exam-filter-card">
        <div class="filter-header">
            <span class="material-icons">filter_list</span>
            <span>Filter by Exam</span>
        </div>
        <div class="filter-content">
            <select id="examFilter" class="exam-select" onchange="filterByExam(this.value)">
                <option value="0" <?php echo $selected_exam_id == 0 ? 'selected' : ''; ?>>All Exams</option>
                <?php foreach ($all_exams as $exam_option): ?>
                <option value="<?php echo $exam_option['exam_id']; ?>" <?php echo $selected_exam_id == $exam_option['exam_id'] ? 'selected' : ''; ?>>
                    <?php echo htmlspecialchars($exam_option['exam_name'] . ' - ' . $exam_option['term_name'] . ' ' . $exam_option['year_name']); ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>
    <?php endif; ?>
    
    <?php if (empty($exams)): ?>
        <div class="exam-card">
            <div class="no-results">
                <span class="material-icons">assessment</span>
                <h3>No Exam Results Available</h3>
                <p>Exam results will appear here once they are published by the school.</p>
            </div>
        </div>
    <?php else: ?>
        <?php foreach ($exams as $exam): ?>
            <?php
            // Get subject results for this exam - Group components with parent
            $stmt = $db->prepare("
                SELECT 
                    COALESCE(ps.subject_name, s.subject_name) as subject_name,
                    SUM(ser.marks_obtained) as marks_obtained,
                    SUM(ser.total_marks) as total_marks,
                    ROUND(AVG(ser.percentage), 2) as percentage,
                    ser.grade,
                    GROUP_CONCAT(DISTINCT ser.remarks SEPARATOR '; ') as remarks
                FROM student_exam_results_new ser
                JOIN subjects s ON ser.subject_id = s.id
                LEFT JOIN subjects ps ON s.parent_subject_id = ps.id
                WHERE ser.exam_id = ? AND ser.student_id = ?
                GROUP BY COALESCE(s.parent_subject_id, s.id)
                ORDER BY subject_name
            ");
            $stmt->execute([$exam['exam_id'], $student_id]);
            $subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            if (empty($subjects)) continue;
            ?>
            
            <div class="exam-card">
                <div class="exam-header">
                    <div class="exam-title">
                        <h3><?php echo htmlspecialchars($exam['exam_name']); ?></h3>
                        <p><?php echo htmlspecialchars($exam['term_name'] . ' - ' . $exam['year_name']); ?> | <?php echo date('M j, Y', strtotime($exam['exam_date'])); ?></p>
                    </div>
                    <a href="print_transcript.php?admission_number=<?php echo urlencode($student['admission_number']); ?><?php echo $selected_exam_id > 0 ? '&exam_id=' . $selected_exam_id : ''; ?>" target="_blank" class="btn-print">
                        <span class="material-icons">print</span>
                        Print Transcript
                    </a>
                </div>
                
                <div class="exam-summary">
                    <div class="summary-item">
                        <div class="summary-label">Position</div>
                        <div class="summary-value position"><?php echo $exam['position'] ?? 'N/A'; ?>/<?php echo $exam['total_students']; ?></div>
                    </div>
                    <div class="summary-item">
                        <div class="summary-label">Total Marks</div>
                        <div class="summary-value"><?php echo round($exam['total_marks']); ?></div>
                    </div>
                    <div class="summary-item">
                        <div class="summary-label">Average</div>
                        <div class="summary-value average"><?php echo number_format($exam['average_percentage'], 1); ?>%</div>
                    </div>
                    <div class="summary-item">
                        <div class="summary-label">Subjects</div>
                        <div class="summary-value"><?php echo $exam['subjects_count']; ?></div>
                    </div>
                </div>
                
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
                            <td><?php echo htmlspecialchars($subject['subject_name']); ?></td>
                            <td style="text-align: center;"><?php echo round($subject['marks_obtained']); ?>/<?php echo round($subject['total_marks']); ?></td>
                            <td style="text-align: center;"><?php echo number_format($subject['percentage'], 1); ?>%</td>
                            <td style="text-align: center;">
                                <span class="grade-badge grade-<?php echo htmlspecialchars($subject['grade']); ?>">
                                    <?php echo htmlspecialchars($subject['grade']); ?>
                                </span>
                            </td>
                            <td><?php echo htmlspecialchars($subject['remarks']); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<!-- Mobile Bottom Navigation -->
<?php include 'includes/parent_bottom_nav.php'; ?>

</body>
</html>
