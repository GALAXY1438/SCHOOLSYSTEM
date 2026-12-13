<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$grade_id = $_GET['grade_id'] ?? '';
$stream = $_GET['stream'] ?? '';

if (empty($grade_id)) {
    die("Grade is required");
}

// Get grade details
$stmt = $db->prepare("SELECT * FROM cbc_grades WHERE id = ?");
$stmt->execute([$grade_id]);
$grade = $stmt->fetch(PDO::FETCH_ASSOC);

// Get school settings
$stmt = $db->query("SELECT * FROM school_settings WHERE id = 1");
$school = $stmt->fetch(PDO::FETCH_ASSOC);

// Get students
$query = "SELECT s.*, c.class_name, c.stream_name
          FROM students s
          JOIN classes c ON s.class_id = c.id
          WHERE c.grade_level = ? AND s.status = 'active'";
$params = [$grade['grade_name']];

if (!empty($stream)) {
    $query .= " AND c.stream_name = ?";
    $params[] = $stream;
}

$query .= " ORDER BY c.stream_name, s.first_name, s.last_name";

$stmt = $db->prepare($query);
$stmt->execute($params);
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Class Register - <?php echo htmlspecialchars($grade['grade_name']); ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700&display=swap" rel="stylesheet">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Roboto', Arial, sans-serif; font-size: 12px; padding: 20mm; }
        @media print { .no-print { display: none !important; } }
        .header { text-align: center; border-bottom: 3px solid #2e7d32; padding-bottom: 15px; margin-bottom: 20px; }
        .school-logo { width: 60px; height: 60px; object-fit: contain; }
        .school-name { font-size: 20px; font-weight: 700; color: #2e7d32; margin: 10px 0 5px 0; }
        .document-title { font-size: 16px; font-weight: 600; text-align: center; margin: 20px 0; color: #2e7d32; }
        .register-table { width: 100%; border-collapse: collapse; margin: 20px 0; }
        .register-table th { background: #2e7d32; color: white; padding: 10px 8px; text-align: left; font-weight: 600; }
        .register-table td { padding: 10px 8px; border-bottom: 1px solid #ddd; }
        .register-table tr:hover { background: #f9f9f9; }
        .print-btn { position: fixed; top: 20px; right: 20px; padding: 12px 24px; background: #2e7d32; color: white; border: none; border-radius: 4px; cursor: pointer; font-weight: 500; }
    </style>
</head>
<body>
    <button class="print-btn no-print" onclick="window.print()">🖨️ Print Register</button>
    
    <div class="header">
        <?php if (!empty($school['school_logo']) && file_exists($school['school_logo'])): ?>
            <img src="<?php echo htmlspecialchars($school['school_logo']); ?>" alt="Logo" class="school-logo">
        <?php endif; ?>
        <div class="school-name"><?php echo htmlspecialchars($school['school_name'] ?? 'School Name'); ?></div>
    </div>
    
    <div class="document-title">
        CLASS REGISTER - <?php echo htmlspecialchars($grade['grade_name']); ?>
        <?php if (!empty($stream)): ?> STREAM <?php echo htmlspecialchars($stream); ?><?php endif; ?>
    </div>
    
    <table class="register-table">
        <thead>
            <tr>
                <th style="width: 40px;">#</th>
                <th>Admission No.</th>
                <th>Student Name</th>
                <th>Gender</th>
                <th>Stream</th>
                <th>Type</th>
                <th style="width: 100px;">Signature</th>
            </tr>
        </thead>
        <tbody>
            <?php $counter = 1; ?>
            <?php foreach ($students as $student): ?>
            <tr>
                <td><?php echo $counter++; ?></td>
                <td><?php echo htmlspecialchars($student['admission_number']); ?></td>
                <td><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></td>
                <td><?php echo htmlspecialchars($student['gender']); ?></td>
                <td><?php echo htmlspecialchars($student['stream_name'] ?? 'N/A'); ?></td>
                <td><?php echo htmlspecialchars($student['student_type']); ?></td>
                <td></td>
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
