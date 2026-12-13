<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$exam_id = $_GET['exam_id'] ?? '';
$top_count = $_GET['top_count'] ?? 10;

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

// Get top performers
$top_count_int = (int)$top_count;
$stmt = $db->prepare("
    SELECT 
        s.admission_number, s.first_name, s.last_name, s.photo, c.class_name, c.stream_name,
        ep.position, ep.total_marks, ep.average_percentage, ep.subjects_count
    FROM exam_positions_new ep
    JOIN students s ON ep.student_id = s.id
    JOIN classes c ON s.class_id = c.id
    WHERE ep.exam_id = ?
    ORDER BY ep.position ASC
    LIMIT $top_count_int
");
$stmt->execute([$exam_id]);
$top_students = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Merit List - <?php echo htmlspecialchars($exam['exam_name']); ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Roboto', Arial, sans-serif; font-size: 12px; padding: 20mm; }
        @media print { .no-print { display: none !important; } }
        .header { text-align: center; border-bottom: 3px solid #2e7d32; padding-bottom: 15px; margin-bottom: 20px; }
        .school-logo { width: 70px; height: 70px; object-fit: contain; }
        .school-name { font-size: 22px; font-weight: 700; color: #2e7d32; margin: 10px 0; }
        .document-title { font-size: 18px; font-weight: 600; text-align: center; margin: 20px 0; color: #2e7d32; }
        .merit-table { width: 100%; border-collapse: collapse; margin: 20px 0; }
        .merit-table th { background: #2e7d32; color: white; padding: 12px 8px; text-align: left; font-weight: 600; }
        .merit-table td { padding: 12px 8px; border-bottom: 1px solid #ddd; }
        .merit-table tr:hover { background: #f9f9f9; }
        .student-photo { width: 50px; height: 50px; object-fit: cover; border-radius: 4px; border: 2px solid #2e7d32; }
        .position-badge { display: inline-block; padding: 6px 12px; border-radius: 20px; font-weight: 700; font-size: 14px; }
        .position-1 { background: #ffd700; color: #000; }
        .position-2 { background: #c0c0c0; color: #000; }
        .position-3 { background: #cd7f32; color: #fff; }
        .position-other { background: #e8f5e9; color: #2e7d32; }
        .print-btn { position: fixed; top: 20px; right: 20px; padding: 12px 24px; background: #2e7d32; color: white; border: none; border-radius: 4px; cursor: pointer; font-weight: 500; }
    </style>
</head>
<body>
    <button class="print-btn no-print" onclick="window.print()">🖨️ Print Merit List</button>
    
    <div class="header">
        <?php if (!empty($school['school_logo']) && file_exists($school['school_logo'])): ?>
            <img src="<?php echo htmlspecialchars($school['school_logo']); ?>" alt="Logo" class="school-logo">
        <?php endif; ?>
        <div class="school-name"><?php echo htmlspecialchars($school['school_name'] ?? 'School Name'); ?></div>
    </div>
    
    <div class="document-title">
        🏆 MERIT LIST - TOP <?php echo $top_count; ?> PERFORMERS 🏆<br>
        <span style="font-size: 14px; font-weight: normal;"><?php echo htmlspecialchars($exam['exam_name']); ?> - <?php echo htmlspecialchars($exam['term_name']); ?></span>
    </div>
    
    <table class="merit-table">
        <thead>
            <tr>
                <th style="width: 80px; text-align: center;">Position</th>
                <th style="width: 70px;">Photo</th>
                <th>Student Name</th>
                <th>Admission No.</th>
                <th>Class</th>
                <th style="text-align: center;">Total Marks</th>
                <th style="text-align: center;">Average %</th>
                <th style="text-align: center;">Subjects</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($top_students as $student): ?>
            <?php 
                $position_class = 'position-other';
                if ($student['position'] == 1) $position_class = 'position-1';
                elseif ($student['position'] == 2) $position_class = 'position-2';
                elseif ($student['position'] == 3) $position_class = 'position-3';
            ?>
            <tr>
                <td style="text-align: center;">
                    <span class="position-badge <?php echo $position_class; ?>">
                        <?php if ($student['position'] <= 3): ?>
                            <?php echo ['1st', '2nd', '3rd'][$student['position'] - 1]; ?>
                        <?php else: ?>
                            <?php echo $student['position']; ?>
                        <?php endif; ?>
                    </span>
                </td>
                <td>
                    <?php if (!empty($student['photo']) && file_exists($student['photo'])): ?>
                        <img src="<?php echo htmlspecialchars($student['photo']); ?>" alt="Photo" class="student-photo">
                    <?php else: ?>
                        <div class="student-photo" style="display: flex; align-items: center; justify-content: center; background: #e0e0e0; color: #666; font-size: 10px;">No Photo</div>
                    <?php endif; ?>
                </td>
                <td style="font-weight: 600;"><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></td>
                <td><?php echo htmlspecialchars($student['admission_number']); ?></td>
                <td><?php echo htmlspecialchars($student['class_name']); ?></td>
                <td style="text-align: center; font-weight: 600; color: #2e7d32;"><?php echo $student['total_marks']; ?></td>
                <td style="text-align: center; font-weight: 600; color: #2e7d32;"><?php echo number_format($student['average_percentage'], 1); ?>%</td>
                <td style="text-align: center;"><?php echo $student['subjects_count']; ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    
    <div style="margin-top: 40px; text-align: center; padding: 20px; background: #e8f5e9; border-radius: 8px;">
        <p style="font-size: 16px; font-weight: 600; color: #2e7d32; margin-bottom: 10px;">🎉 Congratulations to all top performers! 🎉</p>
        <p style="font-style: italic; color: #666;">"Success is not final, failure is not fatal: it is the courage to continue that counts."</p>
    </div>
    
    <div style="margin-top: 30px; text-align: right; font-size: 10px; color: #666;">
        <p>Generated on: <?php echo date('d M Y, g:i A'); ?></p>
    </div>
</body>
</html>
