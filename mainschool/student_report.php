<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

// Check if user is logged in
requireLogin();

$db = (new Database())->connect();

// Get parameters
$student_id = isset($_GET['student_id']) ? (int)$_GET['student_id'] : 0;
$exam_id = isset($_GET['exam_id']) ? (int)$_GET['exam_id'] : 0;

if ($student_id <= 0 || $exam_id <= 0) {
    die("Invalid student or exam ID");
}

try {
    // Get student details
    $stmt = $db->prepare("
        SELECT s.*, c.class_name, c.grade_level, c.stream_name,
               CONCAT(s.first_name, ' ', s.last_name) as full_name
        FROM students s 
        LEFT JOIN classes c ON s.class_id = c.id 
        WHERE s.id = ?
    ");
    $stmt->execute([$student_id]);
    $student = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$student) {
        die("Student not found");
    }
    
    // Get exam details
    $stmt = $db->prepare("
        SELECT e.*, c.class_name as exam_class
        FROM exams e 
        LEFT JOIN classes c ON e.class_id = c.id 
        WHERE e.id = ?
    ");
    $stmt->execute([$exam_id]);
    $exam = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$exam) {
        die("Exam not found");
    }
    
    // Get student's exam results
    $stmt = $db->prepare("
        SELECT ser.*, s.subject_name, es.total_marks as subject_total_marks
        FROM student_exam_results ser
        JOIN subjects s ON ser.subject_id = s.id
        JOIN exam_subjects es ON ser.exam_id = es.exam_id AND ser.subject_id = es.subject_id
        WHERE ser.student_id = ? AND ser.exam_id = ?
        ORDER BY s.subject_name
    ");
    $stmt->execute([$student_id, $exam_id]);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get student's position
    $stmt = $db->prepare("
        SELECT position, total_marks, average_percentage
        FROM exam_positions 
        WHERE student_id = ? AND exam_id = ?
    ");
    $stmt->execute([$student_id, $exam_id]);
    $position_data = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // Get total students in class for ranking
    $stmt = $db->prepare("
        SELECT COUNT(DISTINCT ep.student_id) as total_students
        FROM exam_positions ep
        WHERE ep.exam_id = ?
    ");
    $stmt->execute([$exam_id]);
    $total_students = $stmt->fetchColumn() ?: 0;
    
    // Calculate totals
    $total_marks_obtained = 0;
    $total_possible_marks = 0;
    $subject_count = count($results);
    
    foreach ($results as $result) {
        $total_marks_obtained += $result['marks_obtained'];
        $total_possible_marks += $result['subject_total_marks'];
    }
    
    $overall_percentage = $total_possible_marks > 0 ? ($total_marks_obtained / $total_possible_marks * 100) : 0;
    
    // Get grade scales for this exam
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
    
    // Function to get CBC grade
    function getCBCGrade($percentage, $grade_scales) {
        foreach ($grade_scales as $grade) {
            if ($percentage >= $grade['min_percentage'] && $percentage <= $grade['max_percentage']) {
                return [
                    'grade' => $grade['grade_letter'],
                    'description' => $grade['description']
                ];
            }
        }
        return ['grade' => '1', 'description' => 'Needs Support'];
    }
    
    $overall_grade = getCBCGrade($overall_percentage, $grade_scales);
    
} catch (Exception $e) {
    die("Error: " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Report - <?php echo htmlspecialchars($student['full_name']); ?></title>
    <style>
        @media print {
            body { margin: 0; }
            .no-print { display: none; }
        }
        
        body {
            font-family: Arial, sans-serif;
            margin: 20px;
            background: #f5f5f5;
        }
        
        .report-container {
            max-width: 800px;
            margin: 0 auto;
            background: white;
            padding: 30px;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        .report-header {
            text-align: center;
            border-bottom: 3px solid #2e7d32;
            padding-bottom: 20px;
            margin-bottom: 30px;
        }
        
        .school-logo {
            width: 80px;
            height: 80px;
            margin: 0 auto 10px;
            background: #2e7d32;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 24px;
            font-weight: bold;
        }
        
        .school-name {
            font-size: 24px;
            font-weight: bold;
            color: #2e7d32;
            margin: 10px 0 5px 0;
        }
        
        .report-title {
            font-size: 18px;
            color: #666;
            margin: 5px 0;
        }
        
        .student-info {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            padding: 20px;
            background: #f8f9fa;
            border-radius: 8px;
        }
        
        .student-details h2 {
            margin: 0 0 10px 0;
            color: #2e7d32;
            font-size: 20px;
        }
        
        .student-details p {
            margin: 5px 0;
            color: #666;
        }
        
        .student-photo {
            width: 100px;
            height: 100px;
            border-radius: 8px;
            background: #e0e0e0;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #999;
            font-size: 12px;
            overflow: hidden;
        }
        
        .student-photo img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .results-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 30px;
        }
        
        .results-table th,
        .results-table td {
            border: 1px solid #ddd;
            padding: 12px 8px;
            text-align: center;
        }
        
        .results-table th {
            background: #2e7d32;
            color: white;
            font-weight: bold;
        }
        
        .results-table tr:nth-child(even) {
            background: #f9f9f9;
        }
        
        .subject-name {
            text-align: left !important;
            font-weight: 500;
        }
        
        .grade-cell {
            font-weight: bold;
            font-size: 16px;
        }
        
        .grade-7 { color: #1b5e20; }
        .grade-6 { color: #2e7d32; }
        .grade-5 { color: #388e3c; }
        .grade-4 { color: #fbc02d; }
        .grade-3 { color: #f57c00; }
        .grade-2 { color: #e64a19; }
        .grade-1 { color: #c62828; }
        
        .summary-section {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .summary-card {
            padding: 20px;
            border-radius: 8px;
            text-align: center;
        }
        
        .overall-grade {
            background: linear-gradient(135deg, #2e7d32, #4caf50);
            color: white;
        }
        
        .class-position {
            background: linear-gradient(135deg, #1976d2, #42a5f5);
            color: white;
        }
        
        .summary-card h3 {
            margin: 0 0 10px 0;
            font-size: 16px;
        }
        
        .summary-card .big-number {
            font-size: 36px;
            font-weight: bold;
            margin: 10px 0;
        }
        
        .cbc-info {
            background: #e8f5e8;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 30px;
        }
        
        .cbc-info h3 {
            color: #2e7d32;
            margin: 0 0 15px 0;
        }
        
        .grade-scale {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 10px;
        }
        
        .grade-item {
            display: flex;
            align-items: center;
            padding: 8px;
            background: white;
            border-radius: 4px;
            font-size: 12px;
        }
        
        .grade-number {
            width: 30px;
            height: 30px;
            border-radius: 50%;
            background: #2e7d32;
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            margin-right: 10px;
        }
        
        .actions {
            text-align: center;
            margin-top: 30px;
        }
        
        .btn {
            padding: 12px 24px;
            margin: 0 10px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 14px;
            text-decoration: none;
            display: inline-block;
        }
        
        .btn-primary {
            background: #2e7d32;
            color: white;
        }
        
        .btn-secondary {
            background: #666;
            color: white;
        }
        
        .btn:hover {
            opacity: 0.9;
        }
    </style>
</head>
<body>
    <div class="report-container">
        <!-- Header -->
        <div class="report-header">
            <div class="school-logo">SMS</div>
            <div class="school-name">School Management System</div>
            <div class="report-title">STUDENT TRANSCRIPT</div>
            <div style="font-size: 14px; color: #666;">
                <?php echo htmlspecialchars($exam['exam_name']); ?> • 
                <?php echo htmlspecialchars($exam['academic_year']); ?> • 
                Term <?php echo htmlspecialchars($exam['term']); ?>
            </div>
        </div>
        
        <!-- Student Info -->
        <div class="student-info">
            <div class="student-details">
                <h2><?php echo htmlspecialchars($student['full_name']); ?></h2>
                <p><strong>Admission Number:</strong> <?php echo htmlspecialchars($student['admission_number']); ?></p>
                <p><strong>Class:</strong> <?php echo htmlspecialchars($student['class_name']); ?></p>
                <p><strong>Stream:</strong> <?php echo htmlspecialchars($student['stream']); ?></p>
            </div>
            <div class="student-photo">
                <?php if ($student['photo']): ?>
                    <img src="<?php echo htmlspecialchars($student['photo']); ?>" alt="Student Photo">
                <?php else: ?>
                    No Photo
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Results Table -->
        <table class="results-table">
            <thead>
                <tr>
                    <th style="width: 40px;">No.</th>
                    <th>Subject</th>
                    <th style="width: 80px;">Marks</th>
                    <th style="width: 80px;">Percent</th>
                    <th style="width: 60px;">Grade</th>
                    <th style="width: 60px;">Rank</th>
                    <th>Comment</th>
                </tr>
            </thead>
            <tbody>
                <?php $counter = 1; ?>
                <?php foreach ($results as $result): ?>
                    <?php 
                        $percentage = $result['percentage'];
                        $grade_info = getCBCGrade($percentage, $grade_scales);
                    ?>
                    <tr>
                        <td><?php echo $counter++; ?></td>
                        <td class="subject-name"><?php echo htmlspecialchars($result['subject_name']); ?></td>
                        <td><?php echo number_format($result['marks_obtained'], 0); ?>/<?php echo number_format($result['subject_total_marks'], 0); ?></td>
                        <td><?php echo number_format($percentage, 0); ?>%</td>
                        <td class="grade-cell grade-<?php echo $grade_info['grade']; ?>">
                            <?php echo $grade_info['grade']; ?>
                        </td>
                        <td>-</td>
                        <td style="font-size: 12px;"><?php echo htmlspecialchars($result['remarks'] ?: $grade_info['description']); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        
        <!-- Summary -->
        <div style="text-align: center; padding: 15px; background: #f0f0f0; border-radius: 8px; margin-bottom: 20px;">
            <strong>This Term:</strong> 
            Total Marks: <?php echo number_format($total_marks_obtained, 0); ?>/<?php echo number_format($total_possible_marks, 0); ?> | 
            Average: <?php echo number_format($overall_percentage, 1); ?>% | 
            Grade: <span class="grade-<?php echo $overall_grade['grade']; ?>" style="font-weight: bold; font-size: 18px;"><?php echo $overall_grade['grade']; ?></span>
        </div>
        
        <!-- Summary Cards -->
        <div class="summary-section">
            <div class="summary-card overall-grade">
                <h3>Overall Grade</h3>
                <div class="big-number"><?php echo $overall_grade['grade']; ?></div>
                <div><?php echo $overall_grade['description']; ?></div>
                <div style="margin-top: 10px; font-size: 14px;">
                    <?php echo number_format($overall_percentage, 1); ?>%
                </div>
            </div>
            <div class="summary-card class-position">
                <h3>Class Position</h3>
                <div class="big-number">
                    <?php echo $position_data ? $position_data['position'] : '-'; ?>
                </div>
                <div>out of <?php echo $total_students; ?> students</div>
            </div>
        </div>
        
        <!-- CBC Grading System Info -->
        <div class="cbc-info">
            <h3>CBC Grading System</h3>
            <div class="grade-scale">
                <?php foreach ($grade_scales as $grade): ?>
                <div class="grade-item">
                    <div class="grade-number"><?php echo $grade['grade_letter']; ?></div>
                    <div>
                        <div style="font-weight: bold;"><?php echo $grade['description']; ?></div>
                        <div style="color: #666;"><?php echo $grade['min_percentage']; ?>% - <?php echo $grade['max_percentage']; ?>%</div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        
        <!-- Actions -->
        <div class="actions no-print">
            <button onclick="window.print()" class="btn btn-primary">Print Report</button>
            <a href="new_exams.php" class="btn btn-secondary">Back to Exams</a>
        </div>
    </div>
</body>
</html>