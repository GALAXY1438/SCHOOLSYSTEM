<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$exam_id = $_GET['exam_id'] ?? '';
$admission_number = $_GET['admission_number'] ?? '';

if (empty($exam_id) || empty($admission_number)) {
    die("Exam ID and admission number are required");
}

// Get student
$stmt = $db->prepare("SELECT s.*, c.class_name FROM students s LEFT JOIN classes c ON s.class_id = c.id WHERE s.admission_number = ?");
$stmt->execute([$admission_number]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    die("Student not found");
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

// Get school settings
$stmt = $db->query("SELECT * FROM school_settings WHERE id = 1");
$school = $stmt->fetch(PDO::FETCH_ASSOC);

// Get results
$stmt = $db->prepare("
    SELECT ser.*, s.subject_name, s.subject_code, u.full_name as teacher_name
    FROM student_exam_results_new ser
    JOIN subjects s ON ser.subject_id = s.id
    LEFT JOIN users u ON ser.teacher_id = u.id
    WHERE ser.exam_id = ? AND ser.student_id = ?
    ORDER BY s.subject_name
");
$stmt->execute([$exam_id, $student['id']]);
$results = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate totals
$total_marks = 0;
$total_possible = 0;
foreach ($results as $result) {
    $total_marks += $result['marks_obtained'];
    $total_possible += $result['total_marks'];
}
$average = $total_possible > 0 ? round(($total_marks / $total_possible) * 100, 2) : 0;

// Get position
$stmt = $db->prepare("SELECT position FROM exam_positions_new WHERE exam_id = ? AND student_id = ?");
$stmt->execute([$exam_id, $student['id']]);
$position = $stmt->fetchColumn() ?: 'N/A';

// Get total students in class
$stmt = $db->prepare("SELECT COUNT(DISTINCT student_id) as total FROM exam_positions_new WHERE exam_id = ?");
$stmt->execute([$exam_id]);
$total_students = $stmt->fetchColumn() ?: 0;

// Get stream position (position within the same stream)
$stream_position = 'N/A';
$total_in_stream = 0;
if (!empty($student['stream_name'])) {
    $stmt = $db->prepare("
        SELECT COUNT(*) as total
        FROM students s
        WHERE s.class_id = ? AND s.stream_name = ? AND s.status = 'active'
    ");
    $stmt->execute([$student['class_id'], $student['stream_name']]);
    $total_in_stream = $stmt->fetchColumn() ?: 0;
    
    if ($total_in_stream > 0) {
        $stmt = $db->prepare("
            SELECT COUNT(*) + 1 as position
            FROM exam_positions_new ep
            JOIN students s ON ep.student_id = s.id
            WHERE ep.exam_id = ?
            AND s.class_id = ?
            AND s.stream_name = ?
            AND ep.total_marks > (
                SELECT total_marks 
                FROM exam_positions_new 
                WHERE exam_id = ? AND student_id = ?
            )
        ");
        $stmt->execute([$exam_id, $student['class_id'], $student['stream_name'], $exam_id, $student['id']]);
        $stream_position = $stmt->fetchColumn() ?: 1;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Report Card - <?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700&display=swap" rel="stylesheet">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Roboto', Arial, sans-serif; font-size: 12px; padding: 20mm; }
        @media print { .no-print { display: none !important; } }
        .header { text-align: center; border-bottom: 3px solid #2e7d32; padding-bottom: 15px; margin-bottom: 20px; }
        .school-logo { width: 70px; height: 70px; object-fit: contain; }
        .school-name { font-size: 22px; font-weight: 700; color: #2e7d32; margin: 10px 0; }
        .document-title { font-size: 18px; font-weight: 600; text-align: center; margin: 20px 0; color: #2e7d32; text-transform: uppercase; }
        .info-section { display: flex; justify-content: space-between; margin: 20px 0; padding: 15px; background: #f5f5f5; border-radius: 8px; }
        .info-box { flex: 1; }
        .info-label { font-weight: 600; color: #333; margin-bottom: 5px; }
        .info-value { color: #555; }
        .results-table { width: 100%; border-collapse: collapse; margin: 20px 0; }
        .results-table th { background: #2e7d32; color: white; padding: 10px 8px; text-align: left; font-weight: 600; }
        .results-table td { padding: 10px 8px; border-bottom: 1px solid #ddd; }
        .summary-box { display: flex; gap: 20px; margin: 25px 0; }
        .summary-item { flex: 1; padding: 15px; background: #e8f5e9; border-radius: 8px; text-align: center; }
        .summary-label { font-size: 11px; color: #666; margin-bottom: 5px; }
        .summary-value { font-size: 24px; font-weight: 700; color: #2e7d32; }
        .comment-box { margin: 20px 0; padding: 15px; border: 1px solid #ddd; border-radius: 8px; min-height: 80px; }
        .comment-title { font-weight: 600; margin-bottom: 10px; color: #2e7d32; }
        .signature-section { display: flex; justify-content: space-between; margin-top: 40px; }
        .signature-box { text-align: center; }
        .signature-line { width: 180px; border-top: 1px solid #000; margin: 40px auto 5px auto; }
        .print-btn { position: fixed; top: 20px; right: 20px; padding: 12px 24px; background: #2e7d32; color: white; border: none; border-radius: 4px; cursor: pointer; font-weight: 500; }
    </style>
</head>
<body>
    <button class="print-btn no-print" onclick="window.print()">🖨️ Print Report Card</button>
    
    <div class="header">
        <?php if (!empty($school['school_logo']) && file_exists($school['school_logo'])): ?>
            <img src="<?php echo htmlspecialchars($school['school_logo']); ?>" alt="Logo" class="school-logo">
        <?php endif; ?>
        <div class="school-name"><?php echo htmlspecialchars($school['school_name'] ?? 'School Name'); ?></div>
    </div>
    
    <div class="document-title">Exam Report Card</div>
    
    <div class="info-section">
        <div class="info-box">
            <div class="info-label">Student Name:</div>
            <div class="info-value"><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></div>
        </div>
        <div class="info-box">
            <div class="info-label">Admission No:</div>
            <div class="info-value"><?php echo htmlspecialchars($student['admission_number']); ?></div>
        </div>
        <div class="info-box">
            <div class="info-label">Class:</div>
            <div class="info-value"><?php echo htmlspecialchars($student['class_name'] ?? 'N/A'); ?></div>
        </div>
    </div>
    
    <div class="info-section">
        <div class="info-box">
            <div class="info-label">Exam:</div>
            <div class="info-value"><?php echo htmlspecialchars($exam['exam_name']); ?></div>
        </div>
        <div class="info-box">
            <div class="info-label">Term:</div>
            <div class="info-value"><?php echo htmlspecialchars($exam['term_name']); ?></div>
        </div>
        <div class="info-box">
            <div class="info-label">Academic Year:</div>
            <div class="info-value"><?php echo htmlspecialchars($exam['year_name']); ?></div>
        </div>
    </div>
    
    <table class="results-table">
        <thead>
            <tr>
                <th>#</th>
                <th>Subject</th>
                <th style="text-align: center;">Marks</th>
                <th style="text-align: center;">Percent</th>
                <th style="text-align: center;">Grade</th>
                <th>Remarks</th>
            </tr>
        </thead>
        <tbody>
            <?php $counter = 1; ?>
            <?php foreach ($results as $result): ?>
            <tr>
                <td><?php echo $counter++; ?></td>
                <td><?php echo htmlspecialchars($result['subject_name']); ?></td>
                <td style="text-align: center;"><?php echo $result['marks_obtained']; ?>/<?php echo $result['total_marks']; ?></td>
                <td style="text-align: center;"><?php echo number_format($result['percentage'], 1); ?>%</td>
                <td style="text-align: center; font-weight: 600; color: #2e7d32;"><?php echo htmlspecialchars($result['grade']); ?></td>
                <td><?php echo htmlspecialchars($result['remarks']); ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    
    <div class="summary-box">
        <div class="summary-item">
            <div class="summary-label">Total Marks</div>
            <div class="summary-value"><?php echo $total_marks; ?>/<?php echo $total_possible; ?></div>
        </div>
        <div class="summary-item">
            <div class="summary-label">Average</div>
            <div class="summary-value"><?php echo number_format($average, 1); ?>%</div>
        </div>
        <?php if (!empty($student['stream_name']) && $stream_position !== 'N/A'): ?>
        <div class="summary-item">
            <div class="summary-label">Stream Position</div>
            <div class="summary-value"><?php echo $position; ?>/<?php echo $total_students; ?></div>
        </div>
        <?php endif; ?>
        <div class="summary-item">
            <div class="summary-label">Class Position</div>
            <div class="summary-value"><?php echo $stream_position !== 'N/A' ? $stream_position . '/' . $total_in_stream : $position . '/' . $total_students; ?></div>
        </div>
        <div class="summary-item">
            <div class="summary-label">Subjects</div>
            <div class="summary-value"><?php echo count($results); ?></div>
        </div>
    </div>
    
    <div class="comment-box">
        <div class="comment-title">Class Teacher's Comment:</div>
        <div style="color: #666; font-style: italic;">[To be filled by class teacher]</div>
    </div>
    
    <div class="comment-box">
        <div class="comment-title">Headteacher's Comment:</div>
        <div style="color: #666; font-style: italic;">[To be filled by headteacher]</div>
    </div>
    
    <div class="signature-section">
        <div class="signature-box">
            <div class="signature-line"></div>
            <div style="font-size: 11px; color: #666;">Class Teacher</div>
        </div>
        <div class="signature-box">
            <div class="signature-line"></div>
            <div style="font-size: 11px; color: #666;">Headteacher</div>
        </div>
        <div class="signature-box">
            <div class="signature-line"></div>
            <div style="font-size: 11px; color: #666;">Parent/Guardian</div>
        </div>
    </div>
    
    <div style="text-align: center; margin-top: 30px; padding-top: 15px; border-top: 2px solid #2e7d32; font-size: 10px; color: #666;">
        <p>Generated on: <?php echo date('d M Y, g:i A'); ?></p>
    </div>
</body>
</html>
