<?php
// Updated: Fixed table name from results to exam_results
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('teacher');

$db = (new Database())->connect();

// Get teacher information
$stmt = $db->prepare("SELECT id FROM teachers WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$teacher = $stmt->fetch();

if (!$teacher) {
    die("Teacher record not found");
}

// Get teacher's subjects and classes
$stmt = $db->prepare("
    SELECT DISTINCT s.id as subject_id, s.subject_name, c.id as class_id, c.class_name, c.grade_level, c.stream_name
    FROM teacher_subject_assignments tsa
    JOIN subjects s ON tsa.subject_id = s.id
    JOIN classes c ON tsa.class_id = c.id
    WHERE tsa.teacher_id = ? AND tsa.is_active = TRUE
    ORDER BY c.class_name, s.subject_name
");
$stmt->execute([$teacher['id']]);
$teaching_assignments = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get available exams
$stmt = $db->prepare("
    SELECT DISTINCT e.id, e.exam_name, et.type_name, t.term_name, ay.year_name
    FROM exams_new e
    JOIN exam_types et ON e.exam_type_id = et.id
    JOIN terms t ON e.term_id = t.id
    JOIN academic_years ay ON e.academic_year_id = ay.id
    ORDER BY e.exam_date DESC
");
$stmt->execute();
$available_exams = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get selected exam
$selected_exam_id = isset($_GET['exam_id']) ? (int)$_GET['exam_id'] : ($available_exams[0]['id'] ?? 0);

// Get subject performance data
$subject_performance = [];
foreach ($teaching_assignments as $assignment) {
    $stmt = $db->prepare("
        SELECT 
            AVG(r.marks_obtained) as avg_marks,
            MAX(r.marks_obtained) as max_marks,
            MIN(r.marks_obtained) as min_marks,
            COUNT(DISTINCT r.student_id) as student_count,
            AVG(r.total_marks) as total_marks
        FROM student_exam_results_new r
        JOIN students s ON r.student_id = s.id
        WHERE r.subject_id = ? AND s.class_id = ? AND r.exam_id = ?
    ");
    $stmt->execute([$assignment['subject_id'], $assignment['class_id'], $selected_exam_id]);
    $performance = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($performance && $performance['student_count'] > 0 && $performance['total_marks'] > 0) {
        $subject_performance[] = [
            'subject' => $assignment['subject_name'],
            'class' => $assignment['class_name'],
            'stream' => $assignment['stream_name'],
            'avg_marks' => round($performance['avg_marks'], 1),
            'max_marks' => $performance['max_marks'],
            'min_marks' => $performance['min_marks'],
            'total_marks' => round($performance['total_marks'], 0),
            'student_count' => $performance['student_count'],
            'avg_percentage' => round($performance['avg_marks'] / $performance['total_marks'] * 100, 1)
        ];
    }
}

// Get best performing students per subject
$best_students = [];
foreach ($teaching_assignments as $assignment) {
    $stmt = $db->prepare("
        SELECT 
            s.id, s.admission_number, s.first_name, s.last_name,
            r.marks_obtained as avg_marks,
            r.total_marks as total_marks,
            r.percentage as avg_percentage
        FROM student_exam_results_new r
        JOIN students s ON r.student_id = s.id
        WHERE r.subject_id = ? 
        AND s.class_id = ? 
        AND r.exam_id = ?
        AND s.status = 'active'
        ORDER BY r.marks_obtained DESC
        LIMIT 5
    ");
    $stmt->execute([$assignment['subject_id'], $assignment['class_id'], $selected_exam_id]);
    $top_students = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (!empty($top_students)) {
        $best_students[$assignment['subject_name'] . ' - ' . $assignment['class_name']] = $top_students;
    }
}

$page_title = "Performance Reports";
$show_back_button = true;
$back_url = "teacher_dashboard.php";
include 'includes/teacher_material_header.php';
?>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    background: #f5f5f5;
    font-family: 'Roboto', sans-serif;
}

.reports-container {
    max-width: 100%;
    padding: 0;
}

.section-card {
    background: white;
    border-radius: 12px;
    padding: 24px;
    margin-bottom: 24px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.08);
    border: 1px solid #e0e0e0;
}

.section-header {
    font-size: 18px;
    font-weight: 600;
    color: #202124;
    margin-bottom: 20px;
    display: flex;
    align-items: center;
    gap: 10px;
}

.section-header .material-icons {
    color: #673ab7;
    font-size: 24px;
}

.performance-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
    gap: 16px;
}

.performance-card {
    background: white;
    border-radius: 12px;
    padding: 20px;
    border-left: 4px solid #673ab7;
    box-shadow: 0 2px 8px rgba(0,0,0,0.08);
    transition: all 0.3s;
}

.performance-card:hover {
    box-shadow: 0 4px 16px rgba(103, 58, 183, 0.2);
    transform: translateY(-2px);
}

.performance-header {
    margin-bottom: 16px;
}

.subject-title {
    font-size: 16px;
    font-weight: 600;
    color: #202124;
    margin-bottom: 6px;
}

.class-info {
    font-size: 12px;
    color: #5f6368;
    display: flex;
    align-items: center;
    gap: 6px;
}

.class-info .material-icons {
    font-size: 14px;
}

.performance-stats {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 12px;
}

.stat-item {
    text-align: center;
    padding: 16px 12px;
    background: #f8f9fa;
    border-radius: 8px;
    transition: all 0.2s;
}

.stat-item:hover {
    background: #e8eaf6;
}

.stat-value {
    font-size: 24px;
    font-weight: 700;
    color: #673ab7;
    margin-bottom: 4px;
    line-height: 1;
}

.stat-label {
    font-size: 10px;
    color: #9e9e9e;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.students-section {
    margin-top: 24px;
}

.subject-section-title {
    font-size: 16px;
    font-weight: 600;
    color: #202124;
    margin-bottom: 16px;
    padding: 12px 16px;
    background: #f8f9fa;
    border-radius: 8px;
    display: flex;
    align-items: center;
    gap: 8px;
}

.subject-section-title .material-icons {
    color: #673ab7;
    font-size: 20px;
}

.students-table {
    width: 100%;
    border-collapse: separate;
    border-spacing: 0;
    margin-top: 12px;
    border-radius: 8px;
    overflow: hidden;
    box-shadow: 0 2px 8px rgba(0,0,0,0.08);
    font-size: 13px;
}

.students-table thead {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
}

.students-table th {
    padding: 12px;
    text-align: left;
    font-weight: 600;
    font-size: 12px;
    text-transform: uppercase;
}

.students-table td {
    padding: 12px;
    border-bottom: 1px solid #f0f0f0;
    background: white;
}

.students-table tbody tr:hover {
    background: #f8f9fa;
}

.rank-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 32px;
    height: 32px;
    border-radius: 50%;
    font-weight: 700;
    font-size: 13px;
}

.rank-1 {
    background: linear-gradient(135deg, #ffd700 0%, #ffed4e 100%);
    color: #f57f17;
}

.rank-2 {
    background: linear-gradient(135deg, #c0c0c0 0%, #e8e8e8 100%);
    color: #616161;
}

.rank-3 {
    background: linear-gradient(135deg, #cd7f32 0%, #d4a574 100%);
    color: #5d4037;
}

.rank-other {
    background: #e8eaf6;
    color: #673ab7;
}

.empty-state {
    text-align: center;
    padding: 60px 20px;
    color: #9e9e9e;
}

.empty-state .material-icons {
    font-size: 64px;
    color: #e0e0e0;
    margin-bottom: 16px;
}

.empty-state h3 {
    font-size: 18px;
    color: #5f6368;
    margin-bottom: 8px;
}

.empty-state p {
    font-size: 14px;
}

/* Exam Filter */
.exam-filter {
    background: white;
    border-radius: 12px;
    padding: 20px;
    margin-bottom: 24px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.08);
    border: 1px solid #e0e0e0;
}

.filter-label {
    font-size: 14px;
    font-weight: 600;
    color: #202124;
    margin-bottom: 12px;
    display: flex;
    align-items: center;
    gap: 8px;
}

.filter-label .material-icons {
    color: #673ab7;
    font-size: 20px;
}

.exam-select {
    width: 100%;
    padding: 12px 16px;
    border: 2px solid #e0e0e0;
    border-radius: 8px;
    font-size: 14px;
    font-family: inherit;
    background: white;
    cursor: pointer;
    transition: all 0.3s;
}

.exam-select:focus {
    outline: none;
    border-color: #673ab7;
    box-shadow: 0 0 0 3px rgba(103, 58, 183, 0.1);
}

.exam-select:hover {
    border-color: #9e9e9e;
}

/* Mobile Responsive */
@media (max-width: 768px) {
    .section-card {
        padding: 16px;
        margin-bottom: 16px;
        border-radius: 8px;
    }
    
    .section-header {
        font-size: 16px;
        margin-bottom: 16px;
    }
    
    .section-header .material-icons {
        font-size: 20px;
    }
    
    .performance-grid {
        grid-template-columns: 1fr;
        gap: 12px;
    }
    
    .performance-card {
        padding: 16px;
    }
    
    .subject-title {
        font-size: 14px;
    }
    
    .class-info {
        font-size: 11px;
    }
    
    .performance-stats {
        grid-template-columns: repeat(2, 1fr);
        gap: 8px;
    }
    
    .stat-item {
        padding: 12px 8px;
    }
    
    .stat-value {
        font-size: 20px;
    }
    
    .stat-label {
        font-size: 9px;
    }
    
    .subject-section-title {
        font-size: 14px;
        padding: 10px 12px;
    }
    
    .subject-section-title .material-icons {
        font-size: 18px;
    }
    
    .students-table {
        font-size: 11px;
    }
    
    .students-table th,
    .students-table td {
        padding: 8px;
    }
    
    .students-table th {
        font-size: 10px;
    }
    
    .rank-badge {
        width: 28px;
        height: 28px;
        font-size: 11px;
    }
    
    /* Stack table on very small screens */
    @media (max-width: 480px) {
        .students-table {
            display: block;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }
    }
}

/* Tablet */
@media (min-width: 769px) and (max-width: 1024px) {
    .performance-grid {
        grid-template-columns: repeat(2, 1fr);
    }
}

/* Desktop */
@media (min-width: 1025px) {
    .performance-grid {
        grid-template-columns: repeat(3, 1fr);
    }
}
</style>

<div class="reports-container">
    <!-- Exam Filter -->
    <div class="exam-filter">
        <label class="filter-label">
            <span class="material-icons">filter_list</span>
            Select Exam
        </label>
        <select class="exam-select" onchange="window.location.href='teacher_reports.php?exam_id=' + this.value">
            <?php if (empty($available_exams)): ?>
            <option value="">No exams available</option>
            <?php else: ?>
                <?php foreach ($available_exams as $exam): ?>
                <option value="<?php echo $exam['id']; ?>" <?php echo $exam['id'] == $selected_exam_id ? 'selected' : ''; ?>>
                    <?php echo htmlspecialchars($exam['exam_name'] . ' - ' . $exam['type_name'] . ' (' . $exam['term_name'] . ', ' . $exam['year_name'] . ')'); ?>
                </option>
                <?php endforeach; ?>
            <?php endif; ?>
        </select>
    </div>
    
    <!-- Subject Performance Overview -->
    <div class="section-card">
        <div class="section-header">
            <span class="material-icons">analytics</span>
            Subject Performance Overview
        </div>
        
        <?php if (empty($subject_performance)): ?>
        <div class="empty-state">
            <span class="material-icons">assessment</span>
            <h3>No Performance Data</h3>
            <p>No exam results available for your subjects yet</p>
        </div>
        <?php else: ?>
        <div class="performance-grid">
            <?php foreach ($subject_performance as $perf): ?>
            <div class="performance-card">
                <div class="performance-header">
                    <div class="subject-title"><?php echo htmlspecialchars($perf['subject']); ?></div>
                    <div class="class-info">
                        <span class="material-icons">class</span>
                        <?php echo htmlspecialchars($perf['class']); ?>
                        <?php if ($perf['stream']): ?>
                        - <?php echo htmlspecialchars($perf['stream']); ?>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div class="performance-stats">
                    <div class="stat-item">
                        <div class="stat-value"><?php echo $perf['avg_percentage']; ?>%</div>
                        <div class="stat-label">Average</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-value"><?php echo $perf['student_count']; ?></div>
                        <div class="stat-label">Students</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-value"><?php echo $perf['max_marks']; ?></div>
                        <div class="stat-label">Highest</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-value"><?php echo $perf['min_marks']; ?></div>
                        <div class="stat-label">Lowest</div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
    
    <!-- Best Performing Students -->
    <?php if (!empty($best_students)): ?>
    <div class="section-card">
        <div class="section-header">
            <span class="material-icons">emoji_events</span>
            Top Performing Students
        </div>
        
        <?php foreach ($best_students as $subject_class => $students): ?>
        <div style="margin-bottom: 48px;">
            <h3 class="subject-section-title">
                <span class="material-icons">emoji_events</span>
                <?php echo htmlspecialchars($subject_class); ?>
            </h3>
            
            <table class="students-table">
                <thead>
                    <tr>
                        <th>Rank</th>
                        <th>Admission No</th>
                        <th>Student Name</th>
                        <th>Average Marks</th>
                        <th>Percentage</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($students as $index => $student): 
                        $rank = $index + 1;
                        $percentage = round($student['avg_percentage'], 1);
                        $rank_class = $rank <= 3 ? "rank-$rank" : "rank-other";
                    ?>
                    <tr>
                        <td>
                            <span class="rank-badge <?php echo $rank_class; ?>">
                                <?php echo $rank; ?>
                            </span>
                        </td>
                        <td><?php echo htmlspecialchars($student['admission_number']); ?></td>
                        <td><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></td>
                        <td><?php echo round($student['avg_marks'], 1); ?> / <?php echo $student['total_marks']; ?></td>
                        <td><?php echo $percentage; ?>%</td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

<?php include 'includes/teacher_bottom_nav.php'; ?>

</body>
</html>
