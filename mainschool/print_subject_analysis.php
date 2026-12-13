<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$exam_id = $_GET['exam_id'] ?? '';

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

// Get subject analysis
$stmt = $db->prepare("
    SELECT 
        s.subject_name, s.subject_code,
        COUNT(ser.id) as student_count,
        AVG(ser.percentage) as avg_percentage,
        MAX(ser.percentage) as max_percentage,
        MIN(ser.percentage) as min_percentage,
        SUM(CASE WHEN ser.percentage >= 50 THEN 1 ELSE 0 END) as passed_count,
        SUM(CASE WHEN ser.percentage < 50 THEN 1 ELSE 0 END) as failed_count
    FROM student_exam_results_new ser
    JOIN subjects s ON ser.subject_id = s.id
    WHERE ser.exam_id = ?
    GROUP BY ser.subject_id, s.subject_name, s.subject_code
    ORDER BY s.subject_name
");
$stmt->execute([$exam_id]);
$subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Subject Analysis - <?php echo htmlspecialchars($exam['exam_name']); ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700&display=swap" rel="stylesheet">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Roboto', Arial, sans-serif; font-size: 12px; padding: 20mm; }
        @media print { .no-print { display: none !important; } }
        .header { text-align: center; border-bottom: 3px solid #2e7d32; padding-bottom: 15px; margin-bottom: 20px; }
        .school-logo { width: 60px; height: 60px; object-fit: contain; }
        .school-name { font-size: 20px; font-weight: 700; color: #2e7d32; margin: 10px 0; }
        .document-title { font-size: 16px; font-weight: 600; text-align: center; margin: 20px 0; color: #2e7d32; }
        .analysis-table { width: 100%; border-collapse: collapse; margin: 20px 0; }
        .analysis-table th { background: #2e7d32; color: white; padding: 10px 8px; text-align: left; font-weight: 600; font-size: 11px; }
        .analysis-table td { padding: 10px 8px; border-bottom: 1px solid #ddd; }
        .analysis-table tr:hover { background: #f9f9f9; }
        .print-btn { position: fixed; top: 20px; right: 20px; padding: 12px 24px; background: #2e7d32; color: white; border: none; border-radius: 4px; cursor: pointer; font-weight: 500; }
        .pass-rate { padding: 4px 8px; border-radius: 4px; font-weight: 600; }
        .pass-rate.high { background: #c8e6c9; color: #2e7d32; }
        .pass-rate.medium { background: #fff9c4; color: #f57f17; }
        .pass-rate.low { background: #ffcdd2; color: #c62828; }
    </style>
</head>
<body>
    <button class="print-btn no-print" onclick="window.print()">🖨️ Print Analysis</button>
    
    <div class="header">
        <?php if (!empty($school['school_logo']) && file_exists($school['school_logo'])): ?>
            <img src="<?php echo htmlspecialchars($school['school_logo']); ?>" alt="Logo" class="school-logo">
        <?php endif; ?>
        <div class="school-name"><?php echo htmlspecialchars($school['school_name'] ?? 'School Name'); ?></div>
    </div>
    
    <div class="document-title">
        SUBJECT ANALYSIS - <?php echo htmlspecialchars($exam['exam_name']); ?><br>
        <span style="font-size: 14px; font-weight: normal;"><?php echo htmlspecialchars($exam['term_name']); ?> - <?php echo htmlspecialchars($exam['year_name']); ?></span>
    </div>
    
    <table class="analysis-table">
        <thead>
            <tr>
                <th>#</th>
                <th>Subject</th>
                <th style="text-align: center;">Students</th>
                <th style="text-align: center;">Average %</th>
                <th style="text-align: center;">Highest %</th>
                <th style="text-align: center;">Lowest %</th>
                <th style="text-align: center;">Passed</th>
                <th style="text-align: center;">Failed</th>
                <th style="text-align: center;">Pass Rate</th>
            </tr>
        </thead>
        <tbody>
            <?php $counter = 1; ?>
            <?php foreach ($subjects as $subject): ?>
            <?php 
                $pass_rate = $subject['student_count'] > 0 ? ($subject['passed_count'] / $subject['student_count']) * 100 : 0;
                $rate_class = $pass_rate >= 70 ? 'high' : ($pass_rate >= 50 ? 'medium' : 'low');
            ?>
            <tr>
                <td><?php echo $counter++; ?></td>
                <td><?php echo htmlspecialchars($subject['subject_name']); ?></td>
                <td style="text-align: center;"><?php echo $subject['student_count']; ?></td>
                <td style="text-align: center;"><?php echo number_format($subject['avg_percentage'], 1); ?>%</td>
                <td style="text-align: center;"><?php echo number_format($subject['max_percentage'], 1); ?>%</td>
                <td style="text-align: center;"><?php echo number_format($subject['min_percentage'], 1); ?>%</td>
                <td style="text-align: center; color: #2e7d32; font-weight: 600;"><?php echo $subject['passed_count']; ?></td>
                <td style="text-align: center; color: #c62828; font-weight: 600;"><?php echo $subject['failed_count']; ?></td>
                <td style="text-align: center;">
                    <span class="pass-rate <?php echo $rate_class; ?>"><?php echo number_format($pass_rate, 1); ?>%</span>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    
    <div style="margin-top: 40px;">
        <p><strong>Legend:</strong></p>
        <p style="margin-top: 10px;">
            <span class="pass-rate high" style="display: inline-block; margin-right: 15px;">≥70% Pass Rate</span>
            <span class="pass-rate medium" style="display: inline-block; margin-right: 15px;">50-69% Pass Rate</span>
            <span class="pass-rate low" style="display: inline-block;"><50% Pass Rate</span>
        </p>
        <p style="margin-top: 30px; text-align: right;">Generated on: <?php echo date('d M Y, g:i A'); ?></p>
    </div>
</body>
</html>
