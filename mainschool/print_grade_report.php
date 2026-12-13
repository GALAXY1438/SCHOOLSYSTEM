<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$exam_id = $_GET['exam_id'] ?? '';
$stream = $_GET['stream'] ?? '';

if (empty($exam_id)) {
    die("Exam ID is required");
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

// Get all students with their results
$query = "
    SELECT 
        s.id, s.admission_number, s.first_name, s.last_name, c.stream_name,
        ep.position, ep.total_marks, ep.average_percentage, ep.subjects_count
    FROM students s
    JOIN classes c ON s.class_id = c.id
    LEFT JOIN exam_positions_new ep ON ep.student_id = s.id AND ep.exam_id = ?
    WHERE c.grade_level = ? AND s.status = 'active'
";
$params = [$exam_id, $exam['grade_name']];

if (!empty($stream)) {
    $query .= " AND c.stream_name = ?";
    $params[] = $stream;
}

$query .= " ORDER BY ep.position ASC, s.first_name";

$stmt = $db->prepare($query);
$stmt->execute($params);
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Grade Report - <?php echo htmlspecialchars($exam['exam_name']); ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700&display=swap" rel="stylesheet">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Roboto', Arial, sans-serif; font-size: 12px; padding: 20mm; }
        @media print { .no-print { display: none !important; } }
        .header { text-align: center; border-bottom: 3px solid #2e7d32; padding-bottom: 15px; margin-bottom: 20px; }
        .school-logo { width: 60px; height: 60px; object-fit: contain; }
        .school-name { font-size: 20px; font-weight: 700; color: #2e7d32; margin: 10px 0; }
        .document-title { font-size: 16px; font-weight: 600; text-align: center; margin: 20px 0; color: #2e7d32; }
        .results-table { width: 100%; border-collapse: collapse; margin: 20px 0; }
        .results-table th { background: #2e7d32; color: white; padding: 10px 8px; text-align: left; font-weight: 600; font-size: 11px; }
        .results-table td { padding: 10px 8px; border-bottom: 1px solid #ddd; }
        .results-table tr:hover { background: #f9f9f9; }
        .print-btn { position: fixed; top: 20px; right: 20px; padding: 12px 24px; background: #2e7d32; color: white; border: none; border-radius: 4px; cursor: pointer; font-weight: 500; }
    </style>
</head>
<body>
    <button class="print-btn no-print" onclick="window.print()">🖨️ Print Report</button>
    
    <div class="header">
        <?php if (!empty($school['school_logo']) && file_exists($school['school_logo'])): ?>
            <img src="<?php echo htmlspecialchars($school['school_logo']); ?>" alt="Logo" class="school-logo">
        <?php endif; ?>
        <div class="school-name"><?php echo htmlspecialchars($school['school_name'] ?? 'School Name'); ?></div>
    </div>
    
    <div class="document-title">
        GRADE REPORT - <?php echo htmlspecialchars($exam['exam_name']); ?><br>
        <span style="font-size: 14px; font-weight: normal;"><?php echo htmlspecialchars($exam['term_name']); ?> - <?php echo htmlspecialchars($exam['year_name']); ?></span>
    </div>
    
    <table class="results-table">
        <thead>
            <tr>
                <th style="width: 60px;">Position</th>
                <th>Admission No.</th>
                <th>Student Name</th>
                <th>Stream</th>
                <th style="text-align: center;">Total Marks</th>
                <th style="text-align: center;">Average %</th>
                <th style="text-align: center;">Subjects</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($students as $student): ?>
            <tr>
                <td style="font-weight: 600; color: #2e7d32;"><?php echo $student['position'] ?: 'N/A'; ?></td>
                <td><?php echo htmlspecialchars($student['admission_number']); ?></td>
                <td><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></td>
                <td><?php echo htmlspecialchars($student['stream_name'] ?? 'N/A'); ?></td>
                <td style="text-align: center;"><?php echo $student['total_marks'] ?: '-'; ?></td>
                <td style="text-align: center;"><?php echo $student['average_percentage'] ? number_format($student['average_percentage'], 1) . '%' : '-'; ?></td>
                <td style="text-align: center;"><?php echo $student['subjects_count'] ?: '-'; ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    
    <div style="margin-top: 40px; text-align: right;">
        <p>Total Students: <strong><?php echo count($students); ?></strong></p>
        <p style="margin-top: 30px;">Generated on: <?php echo date('d M Y, g:i A'); ?></p>
    </div>
</body>
</html>
