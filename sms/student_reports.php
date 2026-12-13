<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

// Check if user is logged in and is super admin
requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

if (!$db) {
    die("Database connection failed!");
}

// Get exam ID from URL
$exam_id = isset($_GET['exam_id']) ? (int)$_GET['exam_id'] : 0;
$student_id = isset($_GET['student_id']) ? (int)$_GET['student_id'] : 0;

if ($exam_id <= 0) {
    header('Location: new_exams.php');
    exit;
}

// Get exam details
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
} catch (Exception $e) {
    header('Location: new_exams.php');
    exit;
}

// Get students for this exam
try {
    $students_query = "
        SELECT s.id, s.first_name, s.last_name, s.admission_number, s.photo,
               CONCAT(s.first_name, ' ', s.last_name) as full_name,
               COUNT(ser.id) as subjects_taken,
               AVG(ser.percentage) as average_percentage,
               SUM(ser.marks_obtained) as total_marks
        FROM students s 
        LEFT JOIN student_exam_results ser ON s.id = ser.student_id AND ser.exam_id = ?
        WHERE s.class_id = ? AND s.status = 'active'
        GROUP BY s.id
        ORDER BY average_percentage DESC, s.first_name, s.last_name
    ";
    $stmt = $db->prepare($students_query);
    $stmt->execute([$exam_id, $exam['class_id']]);
    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $students = [];
}

// If specific student is requested, get detailed report
$student_report = null;
if ($student_id > 0) {
    try {
        // Get student details
        $stmt = $db->prepare("
            SELECT s.*, CONCAT(s.first_name, ' ', s.last_name) as full_name
            FROM students s 
            WHERE s.id = ? AND s.class_id = ?
        ");
        $stmt->execute([$student_id, $exam['class_id']]);
        $student = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($student) {
            // Get student's exam results with teacher assignments
            $stmt = $db->prepare("
                SELECT ser.*, s.subject_name, es.total_marks as subject_total_marks, es.pass_percentage,
                       t.first_name as teacher_first_name, t.last_name as teacher_last_name,
                       CONCAT(t.first_name, ' ', t.last_name) as teacher_name
                FROM student_exam_results ser
                JOIN subjects s ON ser.subject_id = s.id
                JOIN exam_subjects es ON ser.exam_id = es.exam_id AND ser.subject_id = es.subject_id
                LEFT JOIN teacher_subject_assignments tsa ON s.id = tsa.subject_id AND tsa.class_id = ?
                LEFT JOIN teachers t ON tsa.teacher_id = t.id
                WHERE ser.exam_id = ? AND ser.student_id = ?
                ORDER BY s.subject_name
            ");
            $stmt->execute([$exam['class_id'], $exam_id, $student_id]);
            $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Get student's position and class statistics
            $stmt = $db->prepare("
                SELECT ep.position, ep.total_marks, ep.average_percentage,
                       COUNT(DISTINCT ep2.student_id) as total_students
                FROM exam_positions ep
                LEFT JOIN exam_positions ep2 ON ep.exam_id = ep2.exam_id
                WHERE ep.exam_id = ? AND ep.student_id = ?
                GROUP BY ep.id
            ");
            $stmt->execute([$exam_id, $student_id]);
            $position_data = $stmt->fetch(PDO::FETCH_ASSOC);
            
            // Get grade scales
            $stmt = $db->prepare("
                SELECT * FROM grade_scales 
                WHERE exam_id = ? OR (exam_id IS NULL AND is_default = 1)
                ORDER BY exam_id DESC, min_percentage DESC
            ");
            $stmt->execute([$exam_id]);
            $all_grades = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            $grade_scales = [];
            $has_exam_specific = false;
            
            foreach ($all_grades as $grade) {
                if ($grade['exam_id'] == $exam_id) {
                    $grade_scales[] = $grade;
                    $has_exam_specific = true;
                }
            }
            
            if (!$has_exam_specific) {
                foreach ($all_grades as $grade) {
                    if ($grade['is_default']) {
                        $grade_scales[] = $grade;
                    }
                }
            }
            
            $student_report = [
                'student' => $student,
                'results' => $results,
                'position_data' => $position_data,
                'grade_scales' => $grade_scales
            ];
        }
    } catch (Exception $e) {
        $student_report = null;
    }
}

$page_title = "Student Reports - " . $exam['exam_name'];
include 'includes/header.php';
?>

<style>
/* Transcript Template Styles */
.transcript-container {
    max-width: 210mm;
    margin: 0 auto;
    background: white;
    font-family: 'Arial', sans-serif;
    font-size: 12px;
    line-height: 1.4;
}

.transcript-page {
    padding: 20mm;
    min-height: 297mm;
    background: white;
    position: relative;
}

/* Header Section */
.transcript-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 20px;
    padding-bottom: 15px;
    border-bottom: 2px solid #000;
}

.school-logo {
    width: 80px;
    height: 80px;
}

.logo-placeholder {
    width: 80px;
    height: 80px;
    border: 2px solid #000;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #f8f9fa;
}

.logo-placeholder .material-icons {
    font-size: 32px;
    color: #666;
}

.school-info {
    text-align: center;
    flex: 1;
    margin: 0 20px;
}

.transcript-title {
    font-size: 18px;
    font-weight: bold;
    color: #000;
    margin-bottom: 5px;
    text-transform: uppercase;
    letter-spacing: 1px;
}

.school-name {
    font-size: 16px;
    font-weight: bold;
    color: #000;
    margin-bottom: 3px;
}

.school-contact {
    font-size: 12px;
    color: #666;
}

.student-photo {
    width: 80px;
    height: 100px;
    border: 2px solid #000;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #f8f9fa;
}

.student-photo img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.photo-placeholder {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 100%;
    height: 100%;
}

.photo-placeholder .material-icons {
    font-size: 32px;
    color: #666;
}

/* Student Details Section */
.student-details-section {
    margin-bottom: 20px;
    text-align: center;
}

.student-id {
    font-size: 14px;
    font-weight: bold;
    color: #000;
    margin-bottom: 5px;
}

.class-term {
    font-size: 12px;
    color: #666;
}

/* Results Table */
.results-section {
    margin-bottom: 20px;
}

.results-table {
    width: 100%;
    border-collapse: collapse;
    border: 2px solid #000;
    font-size: 11px;
}

.results-table th {
    background: #f0f0f0;
    border: 1px solid #000;
    padding: 8px 4px;
    text-align: center;
    font-weight: bold;
    font-size: 10px;
}

.results-table td {
    border: 1px solid #000;
    padding: 6px 4px;
    text-align: center;
    vertical-align: middle;
}

.subject-col { width: 25%; }
.marks-col { width: 15%; }
.percent-col { width: 15%; }
.rank-col { width: 10%; }
.comment-col { width: 20%; }
.teacher-col { width: 15%; }

.subject-cell {
    text-align: left !important;
    padding-left: 8px !important;
}

.subject-code {
    font-weight: bold;
    margin-right: 8px;
}

.subject-name {
    font-weight: normal;
}

.percent-cell {
    font-weight: bold;
}

.percentage {
    margin-right: 5px;
}

.grade {
    font-weight: bold;
    color: #000;
}

.comment-cell {
    text-align: left !important;
    padding-left: 6px !important;
    font-size: 10px;
}

.teacher-cell {
    font-size: 10px;
}

/* Term Summary */
.term-summary {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin: 15px 0;
    padding: 10px;
    background: #f8f9fa;
    border: 1px solid #000;
    font-size: 12px;
}

.summary-left, .summary-center, .summary-right {
    flex: 1;
    text-align: center;
}

/* Comments Section */
.comments-section {
    margin: 20px 0;
    border: 1px solid #000;
    padding: 15px;
}

.comments-row {
    display: flex;
    margin-bottom: 15px;
}

.class-teacher-comment {
    flex: 2;
    margin-right: 20px;
}

.signature-box {
    flex: 1;
    display: flex;
    align-items: flex-end;
}

.signature-line {
    width: 100%;
    height: 1px;
    border-bottom: 1px solid #000;
    margin-bottom: 5px;
}

.comment-title {
    font-weight: bold;
    font-size: 11px;
    margin-bottom: 5px;
    text-decoration: underline;
}

.comment-text {
    font-size: 10px;
    line-height: 1.3;
    min-height: 30px;
}

.headteacher-comment {
    margin-bottom: 15px;
}

.parent-signature {
    font-size: 11px;
    font-weight: bold;
}

/* Chart Section */
.chart-section {
    margin: 20px 0;
    border: 1px solid #000;
    padding: 15px;
    min-height: 120px;
}

.chart-legend {
    display: flex;
    gap: 20px;
    margin-bottom: 10px;
    font-size: 10px;
}

.legend-item {
    display: flex;
    align-items: center;
    gap: 5px;
}

.legend-color {
    width: 12px;
    height: 12px;
    border: 1px solid #000;
}

.legend-color.student {
    background: #4285f4;
}

.legend-color.average {
    background: #ea4335;
}

.chart-placeholder {
    display: flex;
    align-items: center;
    justify-content: center;
    height: 80px;
    border: 1px dashed #ccc;
    background: #f9f9f9;
}

.chart-note {
    font-size: 10px;
    color: #666;
    font-style: italic;
}

/* Progress Tracking Table */
.progress-section {
    margin: 20px 0;
}

.progress-table {
    width: 100%;
    border-collapse: collapse;
    border: 1px solid #000;
    font-size: 10px;
}

.progress-table th,
.progress-table td {
    border: 1px solid #000;
    padding: 6px 4px;
    text-align: center;
}

.progress-table th {
    background: #f0f0f0;
    font-weight: bold;
}

.progress-table td:first-child {
    text-align: left;
    padding-left: 8px;
    font-weight: bold;
}

/* Footer */
.transcript-footer {
    position: absolute;
    bottom: 15mm;
    left: 20mm;
    right: 20mm;
    text-align: center;
    font-size: 10px;
    font-style: italic;
    color: #666;
    border-top: 1px solid #ccc;
    padding-top: 10px;
}

/* Print Actions */
.print-actions {
    margin-top: 30px;
    text-align: center;
    gap: 15px;
    display: flex;
    justify-content: center;
}

.print-btn, .back-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 12px 24px;
    border: none;
    border-radius: 6px;
    font-size: 14px;
    font-weight: 500;
    text-decoration: none;
    cursor: pointer;
    transition: all 0.2s;
}

.print-btn {
    background: #1976d2;
    color: white;
}

.print-btn:hover {
    background: #1565c0;
}

.back-btn {
    background: #f8f9fa;
    color: #5f6368;
    border: 1px solid #dadce0;
}

.back-btn:hover {
    background: #e8eaed;
}

/* Student Reports Styles */
.student-report-container {
    max-width: 1000px;
    margin: 0 auto;
    background: white;
    border-radius: 8px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.1);
    overflow: hidden;
}

.report-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 24px;
    background: #f8f9fa;
    border-bottom: 1px solid #e0e0e0;
}

.student-info {
    display: flex;
    align-items: center;
    gap: 16px;
}

.student-photo {
    width: 80px;
    height: 80px;
    border-radius: 50%;
    background: #e0e0e0;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
}

.student-photo img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.student-photo .material-icons {
    font-size: 32px;
    color: #9aa0a6;
}

.student-details h2 {
    margin: 0 0 4px 0;
    font-size: 24px;
    font-weight: 500;
    color: #202124;
}

.student-details p {
    margin: 2px 0;
    color: #5f6368;
    font-size: 14px;
}

.report-actions {
    display: flex;
    gap: 12px;
}

.report-content {
    padding: 24px;
}

.report-section {
    margin-bottom: 32px;
}

.report-section h3 {
    margin: 0 0 16px 0;
    font-size: 18px;
    font-weight: 500;
    color: #202124;
    border-bottom: 2px solid #1976d2;
    padding-bottom: 8px;
}

.summary-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    gap: 16px;
    margin-bottom: 24px;
}

.summary-item {
    text-align: center;
    padding: 16px;
    background: #f8f9fa;
    border-radius: 8px;
    border: 1px solid #e0e0e0;
}

.summary-item label {
    display: block;
    font-size: 12px;
    font-weight: 500;
    color: #5f6368;
    text-transform: uppercase;
    margin-bottom: 8px;
}

.summary-item .value {
    font-size: 24px;
    font-weight: 600;
    color: #1976d2;
}

.results-table {
    overflow-x: auto;
}

.results-table table {
    width: 100%;
    border-collapse: collapse;
    background: white;
    border-radius: 8px;
    overflow: hidden;
    box-shadow: 0 1px 3px rgba(0,0,0,0.1);
}

.results-table th {
    background: #f8f9fa;
    padding: 12px;
    text-align: left;
    font-weight: 500;
    color: #202124;
    border-bottom: 1px solid #e0e0e0;
}

.results-table td {
    padding: 12px;
    border-bottom: 1px solid #f0f0f0;
}

.grade-badge {
    padding: 4px 8px;
    border-radius: 12px;
    font-size: 12px;
    font-weight: 600;
    text-transform: uppercase;
}

.grade-a { background: #e8f5e8; color: #2e7d32; }
.grade-b { background: #e3f2fd; color: #1976d2; }
.grade-c { background: #fff3e0; color: #f57c00; }
.grade-d { background: #fce4ec; color: #c2185b; }
.grade-e { background: #ffebee; color: #d32f2f; }

.grade-scale-reference {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 12px;
}

.grade-ref-item {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 12px;
    background: #f8f9fa;
    border-radius: 8px;
    border: 1px solid #e0e0e0;
}

.grade-letter {
    font-size: 20px;
    font-weight: bold;
    color: #1976d2;
    min-width: 24px;
}

.grade-range {
    font-size: 14px;
    font-weight: 500;
    color: #5f6368;
}

.grade-desc {
    font-size: 12px;
    color: #9aa0a6;
}

/* Students List Styles */
.students-list-container {
    max-width: 1200px;
    margin: 0 auto;
    padding: 20px;
}

.list-header {
    text-align: center;
    margin-bottom: 32px;
}

.list-header h3 {
    margin: 0 0 8px 0;
    font-size: 24px;
    font-weight: 500;
    color: #202124;
}

.list-header p {
    margin: 0;
    color: #5f6368;
    font-size: 16px;
}

.students-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
    gap: 20px;
}

/* Print Options Styles */
.print-options {
    display: flex;
    gap: 16px;
    justify-content: center;
    margin: 20px 0;
    flex-wrap: wrap;
}

.print-all-btn {
    background: #1976d2;
    color: white;
    padding: 12px 24px;
    border: none;
    border-radius: 8px;
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.2s;
}

.print-all-btn:hover {
    background: #1565c0;
    transform: translateY(-1px);
}

.print-selected-btn {
    background: #388e3c;
    color: white;
    padding: 12px 24px;
    border: none;
    border-radius: 8px;
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.2s;
}

.print-selected-btn:hover {
    background: #2e7d32;
    transform: translateY(-1px);
}

/* Updated Student Card Styles */
.student-card {
    background: white;
    border-radius: 12px;
    padding: 16px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
    cursor: pointer;
    transition: all 0.2s;
    position: relative;
    user-select: none;
    display: flex;
    flex-direction: column;
    gap: 12px;
}

.student-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 16px rgba(0,0,0,0.15);
    background: #f8f9fa;
}

.student-card:active {
    transform: translateY(0);
    box-shadow: 0 2px 8px rgba(0,0,0,0.2);
}

.student-card.selected {
    border: 2px solid #1976d2;
    background: #e3f2fd;
}

.student-checkbox {
    position: absolute;
    top: 12px;
    left: 12px;
    z-index: 10;
}

.student-checkbox input[type="checkbox"] {
    width: 18px;
    height: 18px;
    cursor: pointer;
}

.student-photo {
    width: 60px;
    height: 60px;
    margin: 0 auto 12px auto;
    align-self: center;
}

.student-actions {
    display: flex;
    gap: 8px;
    justify-content: center;
    margin-top: auto;
}

.action-btn {
    width: 36px;
    height: 36px;
    border: none;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: all 0.2s;
    font-size: 18px;
}

.view-btn {
    background: #1976d2;
    color: white;
}

.view-btn:hover {
    background: #1565c0;
    transform: scale(1.1);
}

.print-btn {
    background: #388e3c;
    color: white;
}

.print-btn:hover {
    background: #2e7d32;
    transform: scale(1.1);
}

.student-card .student-photo {
    width: 60px;
    height: 60px;
    margin-bottom: 16px;
}

.student-card h4 {
    margin: 0 0 4px 0;
    font-size: 18px;
    font-weight: 500;
    color: #202124;
}

.student-card .admission {
    margin: 0 0 16px 0;
    color: #5f6368;
    font-size: 14px;
}

.student-stats {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 12px;
}

.stat {
    text-align: center;
}

.stat label {
    display: block;
    font-size: 11px;
    font-weight: 500;
    color: #5f6368;
    text-transform: uppercase;
    margin-bottom: 4px;
}

.stat span {
    font-size: 16px;
    font-weight: 600;
    color: #1976d2;
}

.view-report-btn {
    position: absolute;
    top: 16px;
    right: 16px;
    width: 32px;
    height: 32px;
    border-radius: 50%;
    background: #1976d2;
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
    opacity: 0;
    transition: opacity 0.2s;
}

.student-card:hover .view-report-btn {
    opacity: 1;
}

.back-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 40px;
    height: 40px;
    border-radius: 50%;
    background: #f8f9fa;
    color: #5f6368;
    text-decoration: none;
    margin-right: 16px;
    transition: background-color 0.2s;
}

.back-btn:hover {
    background: #e8eaed;
}

.empty-state {
    text-align: center;
    padding: 60px 20px;
    color: #5f6368;
}

.empty-state .material-icons {
    font-size: 64px;
    color: #e0e0e0;
    margin-bottom: 16px;
}

.empty-state h4 {
    margin: 0 0 8px 0;
    font-size: 20px;
    font-weight: 500;
}

.empty-state p {
    margin: 0;
    font-size: 16px;
}

/* Print Styles */
.no-print {
    display: block;
}

@media print {
    .page-header, .report-actions, .back-btn, .no-print {
        display: none !important;
    }
    
    .dashboard-container {
        margin: 0 !important;
        padding: 0 !important;
    }
    
    .transcript-container {
        max-width: none !important;
        margin: 0 !important;
        box-shadow: none !important;
    }
    
    .transcript-page {
        padding: 15mm !important;
        margin: 0 !important;
        min-height: auto !important;
        page-break-inside: avoid;
    }
    
    .transcript-header {
        border-bottom: 2px solid #000 !important;
    }
    
    .results-table {
        border: 2px solid #000 !important;
    }
    
    .results-table th {
        background: #f0f0f0 !important;
        border: 1px solid #000 !important;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }
    
    .results-table td {
        border: 1px solid #000 !important;
    }
    
    .term-summary {
        background: #f8f9fa !important;
        border: 1px solid #000 !important;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }
    
    .comments-section {
        border: 1px solid #000 !important;
    }
    
    .chart-section {
        border: 1px solid #000 !important;
    }
    
    .progress-table th {
        background: #f0f0f0 !important;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }
    
    .transcript-footer {
        position: fixed;
        bottom: 10mm;
    }
    
    /* Ensure proper page breaks */
    .results-section {
        page-break-inside: avoid;
    }
    
    .comments-section {
        page-break-inside: avoid;
    }
    
    .progress-section {
        page-break-inside: avoid;
    }
}

@page {
    size: A4;
    margin: 15mm;
}
</style>

<div class="dashboard-container">
    <?php if ($student_report): ?>
        <!-- Student Transcript Report -->
        <div class="transcript-container">
            <div class="transcript-page">
                <!-- Header Section -->
                <div class="transcript-header">
                    <div class="school-logo">
                        <div class="logo-placeholder">
                            <span class="material-icons">school</span>
                        </div>
                    </div>
                    
                    <div class="school-info">
                        <div class="transcript-title">STUDENT TRANSCRIPT</div>
                        <div class="school-name">School Management System</div>
                        <div class="school-contact">Tel: 0700000000</div>
                    </div>
                    
                    <div class="student-photo">
                        <?php if ($student_report['student']['photo']): ?>
                            <img src="<?php echo htmlspecialchars($student_report['student']['photo']); ?>" alt="Student Photo">
                        <?php else: ?>
                            <div class="photo-placeholder">
                                <span class="material-icons">person</span>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Student Details -->
                <div class="student-details-section">
                    <div class="student-id"><?php echo htmlspecialchars($student_report['student']['admission_number']); ?> <?php echo htmlspecialchars($student_report['student']['full_name']); ?></div>
                    <div class="class-term">Grade <?php echo htmlspecialchars($exam['grade_level']); ?> <?php echo htmlspecialchars($exam['stream_name']); ?> Term <?php echo htmlspecialchars($exam['term']); ?> <?php echo htmlspecialchars($exam['academic_year']); ?></div>
                </div>

                <!-- Results Table -->
                <div class="results-section">
                    <table class="results-table">
                        <thead>
                            <tr>
                                <th class="subject-col">Subject</th>
                                <th class="marks-col">Marks</th>
                                <th class="percent-col">Percent</th>
                                <th class="rank-col">Rank</th>
                                <th class="comment-col">Comment</th>
                                <th class="teacher-col">Teacher</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $subject_counter = 101;
                            foreach ($student_report['results'] as $result): 
                            ?>
                            <tr>
                                <td class="subject-cell">
                                    <span class="subject-code"><?php echo $subject_counter; ?></span>
                                    <span class="subject-name"><?php echo htmlspecialchars($result['subject_name']); ?></span>
                                </td>
                                <td class="marks-cell"><?php echo number_format($result['marks_obtained'], 0); ?>/<?php echo number_format($result['subject_total_marks'], 0); ?></td>
                                <td class="percent-cell">
                                    <span class="percentage"><?php echo number_format($result['percentage'], 0); ?>%</span>
                                    <span class="grade"><?php echo htmlspecialchars($result['grade']); ?></span>
                                </td>
                                <td class="rank-cell">
                                    <?php 
                                    $position = $student_report['position_data']['position'] ?? 1;
                                    $total = $student_report['position_data']['total_students'] ?? 1;
                                    echo $position . ' / ' . $total;
                                    ?>
                                </td>
                                <td class="comment-cell"><?php echo htmlspecialchars($result['remarks']); ?></td>
                                <td class="teacher-cell">
                                    <?php 
                                    $teacher_name = $result['teacher_name'] ?? 'Teacher';
                                    $teacher_parts = explode(' ', $teacher_name);
                                    $teacher_initials = '';
                                    foreach ($teacher_parts as $part) {
                                        $teacher_initials .= strtoupper(substr($part, 0, 1)) . '. ';
                                    }
                                    echo trim($teacher_initials);
                                    ?>
                                </td>
                            </tr>
                            <?php 
                            $subject_counter += 100;
                            endforeach; 
                            ?>
                        </tbody>
                    </table>
                </div>

                <!-- Term Summary -->
                <div class="term-summary">
                    <div class="summary-left">
                        <strong>This Term:</strong>
                    </div>
                    <div class="summary-center">
                        <strong>Total Marks: <?php echo number_format($student_report['position_data']['total_marks'] ?? 0, 0); ?>/<?php echo count($student_report['results']) * 100; ?></strong>
                    </div>
                    <div class="summary-right">
                        <strong>Average Marks: <?php echo number_format($student_report['position_data']['average_percentage'] ?? 0, 0); ?>% <?php 
                        $avg = $student_report['position_data']['average_percentage'] ?? 0;
                        $overall_grade = 'E';
                        foreach ($student_report['grade_scales'] as $grade) {
                            if ($avg >= $grade['min_percentage'] && $avg <= $grade['max_percentage']) {
                                $overall_grade = $grade['grade_letter'];
                                break;
                            }
                        }
                        echo $overall_grade;
                        ?></strong>
                    </div>
                </div>

                <!-- Comments Section -->
                <div class="comments-section">
                    <div class="comments-row">
                        <div class="class-teacher-comment">
                            <div class="comment-title">Class Teacher's Comment</div>
                            <div class="comment-text">
                                <?php 
                                $avg = $student_report['position_data']['average_percentage'] ?? 0;
                                if ($avg >= 80) {
                                    echo "Excellent performance! Keep up the outstanding work.";
                                } elseif ($avg >= 70) {
                                    echo "Very good work! Continue with this effort.";
                                } elseif ($avg >= 60) {
                                    echo "Good performance. You can do even better.";
                                } elseif ($avg >= 50) {
                                    echo "Satisfactory work. More effort needed.";
                                } else {
                                    echo "Below average. Needs improvement.";
                                }
                                ?>
                            </div>
                        </div>
                        
                        <div class="signature-box">
                            <div class="signature-line"></div>
                        </div>
                    </div>
                    
                    <div class="headteacher-comment">
                        <div class="comment-title">Headteacher's Comment</div>
                        <div class="comment-text">
                            <?php 
                            $position = $student_report['position_data']['position'] ?? 1;
                            if ($position == 1) {
                                echo "Congratulations on your excellent performance. Keep it up!";
                            } elseif ($position <= 3) {
                                echo "Well done! You are among the top performers in your class.";
                            } else {
                                echo "Good effort. Continue working hard to improve your performance.";
                            }
                            ?>
                        </div>
                    </div>
                    
                    <div class="parent-signature">
                        <strong>Parent's Signature:</strong> ................................................
                    </div>
                </div>

                <!-- Performance Chart Placeholder -->
                <div class="chart-section">
                    <div class="chart-legend">
                        <span class="legend-item"><span class="legend-color student"></span> Student</span>
                        <span class="legend-item"><span class="legend-color average"></span> Class Average</span>
                    </div>
                    <div class="chart-placeholder">
                        <div class="chart-note">Performance chart would be displayed here</div>
                    </div>
                </div>

                <!-- Progress Tracking Table -->
                <div class="progress-section">
                    <table class="progress-table">
                        <thead>
                            <tr>
                                <th>Exam</th>
                                <th>4 T1</th>
                                <th>4 T2</th>
                                <th>4 T3</th>
                                <th>5 T1</th>
                                <th>5 T2</th>
                                <th>5 T3</th>
                                <th>6 T1</th>
                                <th>6 T2</th>
                                <th>6 T3</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td><strong>Marks</strong></td>
                                <td></td><td></td><td></td><td></td><td></td><td></td><td></td><td></td><td></td>
                            </tr>
                            <tr>
                                <td><strong>Rank</strong></td>
                                <td></td><td></td><td></td><td></td><td></td><td></td><td></td><td></td><td></td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Footer -->
                <div class="transcript-footer">
                    <div class="footer-text">Happiness lies in the joy of achievement and the thrill of creative effort - Franklin D. Roosevelt</div>
                </div>

                <!-- Print Actions (hidden in print) -->
                <div class="print-actions no-print">
                    <button onclick="window.print()" class="material-btn print-btn">
                        <span class="material-icons">print</span>
                        Print Transcript
                    </button>
                    <a href="?exam_id=<?php echo $exam_id; ?>" class="material-btn back-btn">
                        <span class="material-icons">arrow_back</span>
                        Back to List
                    </a>
                </div>
            </div>
        </div>
    <?php else: ?>
        <!-- Students List (unchanged) -->
        <div class="page-header">
            <div class="header-content">
                <div class="header-left">
                    <a href="new_exams.php" class="back-btn">
                        <span class="material-icons">arrow_back</span>
                    </a>
                    <div>
                        <h1>Student Reports</h1>
                        <p style="color: #5f6368; margin: 4px 0 0 0;">
                            <?php echo htmlspecialchars($exam['exam_name']); ?> • 
                            <?php echo htmlspecialchars($exam['class_name']); ?> • 
                            <?php echo date('M j, Y', strtotime($exam['exam_date'])); ?>
                        </p>
                    </div>
                </div>
            </div>
        </div>

        <div class="content-area">
            <div class="students-list-container">
                <div class="list-header">
                    <h3>Student Reports - Print Options</h3>
                    <p>Select printing options for student transcripts</p>
                    
                    <div class="print-options">
                        <button onclick="printAllReports()" class="material-btn print-all-btn">
                            <span class="material-icons">print</span>
                            Print All Student Reports
                        </button>
                        <button onclick="printSelectedReports()" class="material-btn print-selected-btn">
                            <span class="material-icons">checklist</span>
                            Print Selected Reports
                        </button>
                    </div>
                    
                    <!-- Debug info -->
                    <div style="background: #f0f0f0; padding: 10px; margin: 10px 0; border-radius: 5px; font-size: 12px;">
                        <strong>Debug Info:</strong><br>
                        Exam ID: <?php echo $exam_id; ?><br>
                        Exam Name: <?php echo htmlspecialchars($exam['exam_name'] ?? 'N/A'); ?><br>
                        Class ID: <?php echo $exam['class_id'] ?? 'N/A'; ?><br>
                        Students Found: <?php echo count($students); ?><br>
                        <?php if (!empty($students)): ?>
                            First Student ID: <?php echo $students[0]['id'] ?? 'N/A'; ?><br>
                            First Student Name: <?php echo htmlspecialchars($students[0]['full_name'] ?? 'N/A'); ?>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if (empty($students)): ?>
                    <div class="empty-state">
                        <span class="material-icons">school</span>
                        <h4>No Students Found</h4>
                        <p>No students found for this exam or no results have been entered yet.</p>
                    </div>
                <?php else: ?>
                    <div class="students-grid">
                        <?php foreach ($students as $index => $student): ?>
                        <div class="student-card" onclick="toggleStudentSelection(<?php echo $student['id']; ?>)">
                            <div class="student-checkbox">
                                <input type="checkbox" id="student_<?php echo $student['id']; ?>" value="<?php echo $student['id']; ?>" class="student-select">
                            </div>
                            <div class="student-photo">
                                <?php if ($student['photo']): ?>
                                    <img src="<?php echo htmlspecialchars($student['photo']); ?>" alt="Student Photo">
                                <?php else: ?>
                                    <span class="material-icons">person</span>
                                <?php endif; ?>
                            </div>
                            <div class="student-details">
                                <h4><?php echo htmlspecialchars($student['full_name']); ?></h4>
                                <p class="admission"><?php echo htmlspecialchars($student['admission_number']); ?></p>
                                <div class="student-stats">
                                    <div class="stat">
                                        <label>Average</label>
                                        <span><?php echo number_format($student['average_percentage'] ?? 0, 1); ?>%</span>
                                    </div>
                                    <div class="stat">
                                        <label>Position</label>
                                        <span><?php echo $index + 1; ?></span>
                                    </div>
                                    <div class="stat">
                                        <label>Subjects</label>
                                        <span><?php echo $student['subjects_taken']; ?></span>
                                    </div>
                                </div>
                            </div>
                            <div class="student-actions">
                                <button onclick="event.stopPropagation(); viewStudentReport(<?php echo $student['id']; ?>)" class="action-btn view-btn" title="View Report">
                                    <span class="material-icons">visibility</span>
                                </button>
                                <button onclick="event.stopPropagation(); printSingleReport(<?php echo $student['id']; ?>)" class="action-btn print-btn" title="Print Report">
                                    <span class="material-icons">print</span>
                                </button>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>


<script>
function viewStudentReport(studentId) {
    const examId = <?php echo json_encode($exam_id); ?>;
    console.log('Navigating to student report:', studentId, 'for exam:', examId);
    window.location.href = `?exam_id=${examId}&student_id=${studentId}`;
}

function toggleStudentSelection(studentId) {
    const checkbox = document.getElementById(`student_${studentId}`);
    const card = checkbox.closest('.student-card');
    
    checkbox.checked = !checkbox.checked;
    
    if (checkbox.checked) {
        card.classList.add('selected');
    } else {
        card.classList.remove('selected');
    }
    
    updatePrintButtonStates();
}

function updatePrintButtonStates() {
    const selectedCheckboxes = document.querySelectorAll('.student-select:checked');
    const printSelectedBtn = document.querySelector('.print-selected-btn');
    
    if (printSelectedBtn) {
        if (selectedCheckboxes.length > 0) {
            printSelectedBtn.textContent = `Print ${selectedCheckboxes.length} Selected Reports`;
            printSelectedBtn.disabled = false;
            printSelectedBtn.style.opacity = '1';
        } else {
            printSelectedBtn.textContent = 'Print Selected Reports';
            printSelectedBtn.disabled = true;
            printSelectedBtn.style.opacity = '0.5';
        }
    }
}

function printSingleReport(studentId) {
    const examId = <?php echo json_encode($exam_id); ?>;
    console.log('Printing single report for student:', studentId);
    
    // Open the student report in a new window and print it
    const printWindow = window.open(`?exam_id=${examId}&student_id=${studentId}&print=1`, '_blank');
    
    printWindow.onload = function() {
        setTimeout(() => {
            printWindow.print();
            printWindow.close();
        }, 1000);
    };
}

function printAllReports() {
    const examId = <?php echo json_encode($exam_id); ?>;
    const studentCards = document.querySelectorAll('.student-card');
    
    if (studentCards.length === 0) {
        alert('No students found to print reports for.');
        return;
    }
    
    if (confirm(`Are you sure you want to print reports for all ${studentCards.length} students? This may take a while.`)) {
        console.log('Printing all reports for exam:', examId);
        
        // Open print page for all students
        const printWindow = window.open(`print_all_reports.php?exam_id=${examId}`, '_blank');
        
        printWindow.onload = function() {
            setTimeout(() => {
                printWindow.print();
            }, 2000);
        };
    }
}

function printSelectedReports() {
    const examId = <?php echo json_encode($exam_id); ?>;
    const selectedCheckboxes = document.querySelectorAll('.student-select:checked');
    
    if (selectedCheckboxes.length === 0) {
        alert('Please select at least one student to print reports for.');
        return;
    }
    
    const studentIds = Array.from(selectedCheckboxes).map(cb => cb.value);
    
    if (confirm(`Are you sure you want to print reports for ${studentIds.length} selected students?`)) {
        console.log('Printing selected reports:', studentIds);
        
        // Open print page for selected students
        const printWindow = window.open(`print_selected_reports.php?exam_id=${examId}&students=${studentIds.join(',')}`, '_blank');
        
        printWindow.onload = function() {
            setTimeout(() => {
                printWindow.print();
            }, 2000);
        };
    }
}

// Add click event listeners
document.addEventListener('DOMContentLoaded', function() {
    console.log('DOM loaded, setting up print functionality');
    
    // Update button states on load
    updatePrintButtonStates();
    
    // Add event listeners to checkboxes
    const checkboxes = document.querySelectorAll('.student-select');
    checkboxes.forEach(checkbox => {
        checkbox.addEventListener('change', updatePrintButtonStates);
    });
});
</script>

<?php include 'includes/footer.php'; ?>
