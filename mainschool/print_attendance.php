<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$grade_id = $_GET['grade_id'] ?? '';
$start_date = $_GET['start_date'] ?? '';
$end_date = $_GET['end_date'] ?? '';

if (empty($grade_id) || empty($start_date) || empty($end_date)) {
    die("Grade, start date, and end date are required");
}

// Get grade details
$stmt = $db->prepare("SELECT * FROM cbc_grades WHERE id = ?");
$stmt->execute([$grade_id]);
$grade = $stmt->fetch(PDO::FETCH_ASSOC);

// Get school settings
$stmt = $db->query("SELECT * FROM school_settings WHERE id = 1");
$school = $stmt->fetch(PDO::FETCH_ASSOC);

// Get students with attendance summary
$stmt = $db->prepare("
    SELECT 
        s.admission_number, s.first_name, s.last_name, c.class_name, c.stream_name,
        COUNT(DISTINCT a.attendance_date) as days_present,
        (SELECT COUNT(DISTINCT attendance_date) FROM attendance WHERE attendance_date BETWEEN ? AND ?) as total_days
    FROM students s
    JOIN classes c ON s.class_id = c.id
    LEFT JOIN attendance a ON s.id = a.student_id AND a.status = 'present' AND a.attendance_date BETWEEN ? AND ?
    WHERE c.grade_level = ? AND s.status = 'active'
    GROUP BY s.id
    ORDER BY c.stream_name, s.first_name, s.last_name
");
$stmt->execute([$start_date, $end_date, $start_date, $end_date, $grade['grade_name']]);
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate total days
$total_days = 0;
if (!empty($students)) {
    $total_days = $students[0]['total_days'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Attendance Report - <?php echo htmlspecialchars($grade['grade_name']); ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700&display=swap" rel="stylesheet">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Roboto', Arial, sans-serif; font-size: 12px; padding: 20mm; }
        @media print { .no-print { display: none !important; } }
        .header { text-align: center; border-bottom: 3px solid #2e7d32; padding-bottom: 15px; margin-bottom: 20px; }
        .school-logo { width: 60px; height: 60px; object-fit: contain; }
        .school-name { font-size: 20px; font-weight: 700; color: #2e7d32; margin: 10px 0; }
        .document-title { font-size: 16px; font-weight: 600; text-align: center; margin: 20px 0; color: #2e7d32; }
        .info-box { padding: 15px; background: #f5f5f5; border-radius: 8px; margin: 20px 0; }
        .attendance-table { width: 100%; border-collapse: collapse; margin: 20px 0; }
        .attendance-table th { background: #2e7d32; color: white; padding: 10px 8px; text-align: left; font-weight: 600; font-size: 11px; }
        .attendance-table td { padding: 10px 8px; border-bottom: 1px solid #ddd; }
        .attendance-table tr:hover { background: #f9f9f9; }
        .attendance-rate { padding: 4px 8px; border-radius: 4px; font-weight: 600; }
        .rate-high { background: #c8e6c9; color: #2e7d32; }
        .rate-medium { background: #fff9c4; color: #f57f17; }
        .rate-low { background: #ffcdd2; color: #c62828; }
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
    
    <div class="document-title">ATTENDANCE REPORT - <?php echo htmlspecialchars($grade['grade_name']); ?></div>
    
    <div class="info-box">
        <strong>Period:</strong> <?php echo date('d M Y', strtotime($start_date)); ?> to <?php echo date('d M Y', strtotime($end_date)); ?><br>
        <strong>Total School Days:</strong> <?php echo $total_days; ?>
    </div>
    
    <table class="attendance-table">
        <thead>
            <tr>
                <th>#</th>
                <th>Admission No.</th>
                <th>Student Name</th>
                <th>Stream</th>
                <th style="text-align: center;">Days Present</th>
                <th style="text-align: center;">Days Absent</th>
                <th style="text-align: center;">Attendance Rate</th>
            </tr>
        </thead>
        <tbody>
            <?php $counter = 1; ?>
            <?php foreach ($students as $student): ?>
            <?php 
                $days_absent = $total_days - $student['days_present'];
                $attendance_rate = $total_days > 0 ? ($student['days_present'] / $total_days) * 100 : 0;
                $rate_class = $attendance_rate >= 90 ? 'rate-high' : ($attendance_rate >= 75 ? 'rate-medium' : 'rate-low');
            ?>
            <tr>
                <td><?php echo $counter++; ?></td>
                <td><?php echo htmlspecialchars($student['admission_number']); ?></td>
                <td><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></td>
                <td><?php echo htmlspecialchars($student['stream_name'] ?? 'N/A'); ?></td>
                <td style="text-align: center; color: #2e7d32; font-weight: 600;"><?php echo $student['days_present']; ?></td>
                <td style="text-align: center; color: #c62828; font-weight: 600;"><?php echo $days_absent; ?></td>
                <td style="text-align: center;">
                    <span class="attendance-rate <?php echo $rate_class; ?>"><?php echo number_format($attendance_rate, 1); ?>%</span>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    
    <div style="margin-top: 40px;">
        <p><strong>Legend:</strong></p>
        <p style="margin-top: 10px;">
            <span class="attendance-rate rate-high" style="display: inline-block; margin-right: 15px;">≥90% Excellent</span>
            <span class="attendance-rate rate-medium" style="display: inline-block; margin-right: 15px;">75-89% Good</span>
            <span class="attendance-rate rate-low" style="display: inline-block;"><75% Needs Improvement</span>
        </p>
        <p style="margin-top: 30px; text-align: right;">Generated on: <?php echo date('d M Y, g:i A'); ?></p>
    </div>
</body>
</html>
