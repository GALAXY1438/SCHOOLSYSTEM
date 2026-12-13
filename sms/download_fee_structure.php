<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('parent');

$db = (new Database())->connect();

$student_id = (int)$_GET['student_id'];
$year = sanitize($_GET['year']);
$term = (int)$_GET['term'];

// Verify parent has access to this student
$stmt = $db->prepare("
    SELECT s.*, c.class_name, c.grade_level, c.id as class_id, p.id as parent_id
    FROM students s
    LEFT JOIN classes c ON s.class_id = c.id
    JOIN student_parents sp ON s.id = sp.student_id
    JOIN parents p ON sp.parent_id = p.id
    WHERE s.id = ? AND p.user_id = ?
");
$stmt->execute([$student_id, $_SESSION['user_id']]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    die("Access denied");
}

// Get fee structure - match by grade_level and student_type
$stmt = $db->prepare("
    SELECT fs.* 
    FROM fee_structures fs
    JOIN cbc_grades g ON fs.grade_id = g.id
    WHERE g.grade_name = ? 
    AND fs.student_type = ? 
    AND fs.academic_year = ? 
    AND fs.term = ?
    LIMIT 1
");
$stmt->execute([
    $student['grade_level'], 
    $student['student_type'], 
    $year, 
    $term
]);
$fee_structure = $stmt->fetch(PDO::FETCH_ASSOC);

// Get school settings
$stmt = $db->query("SELECT * FROM school_settings WHERE id = 1");
$school = $stmt->fetch(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Fee Structure</title>
    <style>
        body { font-family: Arial, sans-serif; padding: 40px; }
        .header { text-align: center; margin-bottom: 30px; border-bottom: 2px solid #333; padding-bottom: 20px; }
        .school-name { font-size: 24px; font-weight: bold; margin-bottom: 10px; }
        .document-title { font-size: 18px; color: #666; }
        .student-info { margin: 20px 0; padding: 15px; background: #f5f5f5; border-radius: 8px; }
        .info-row { display: flex; justify-content: space-between; margin-bottom: 8px; }
        .fee-table { width: 100%; border-collapse: collapse; margin: 20px 0; }
        .fee-table th, .fee-table td { padding: 12px; text-align: left; border: 1px solid #ddd; }
        .fee-table th { background: #ff9800; color: white; }
        .total-row { font-weight: bold; background: #fff3e0; }
        .footer { margin-top: 40px; text-align: center; font-size: 12px; color: #666; }
        @media print {
            .no-print { display: none; }
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="school-name"><?php echo htmlspecialchars($school['school_name'] ?? 'School Name'); ?></div>
        <div class="document-title">FEE STRUCTURE</div>
        <div style="font-size: 14px; color: #666; margin-top: 10px;">
            Academic Year: <?php echo htmlspecialchars($year); ?> | Term: <?php echo $term; ?>
        </div>
    </div>
    
    <div class="student-info">
        <div class="info-row">
            <strong>Student Name:</strong>
            <span><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></span>
        </div>
        <div class="info-row">
            <strong>Admission Number:</strong>
            <span><?php echo htmlspecialchars($student['admission_number']); ?></span>
        </div>
        <div class="info-row">
            <strong>Class:</strong>
            <span><?php echo htmlspecialchars($student['class_name']); ?></span>
        </div>
        <div class="info-row">
            <strong>Student Type:</strong>
            <span><?php echo htmlspecialchars(ucfirst($student['student_type'])); ?></span>
        </div>
    </div>
    
    <table class="fee-table">
        <thead>
            <tr>
                <th>Fee Component</th>
                <th style="text-align: right;">Amount (KES)</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($fee_structure): ?>
                <?php if ($fee_structure['tuition_fee'] > 0): ?>
                <tr>
                    <td>Tuition Fee</td>
                    <td style="text-align: right;"><?php echo number_format($fee_structure['tuition_fee'], 2); ?></td>
                </tr>
                <?php endif; ?>
                <?php if ($fee_structure['boarding_fee'] > 0): ?>
                <tr>
                    <td>Boarding Fee</td>
                    <td style="text-align: right;"><?php echo number_format($fee_structure['boarding_fee'], 2); ?></td>
                </tr>
                <?php endif; ?>
                <?php if ($fee_structure['transport_fee'] > 0): ?>
                <tr>
                    <td>Transport Fee</td>
                    <td style="text-align: right;"><?php echo number_format($fee_structure['transport_fee'], 2); ?></td>
                </tr>
                <?php endif; ?>
                <?php if ($fee_structure['lunch_fee'] > 0): ?>
                <tr>
                    <td>Lunch Fee</td>
                    <td style="text-align: right;"><?php echo number_format($fee_structure['lunch_fee'], 2); ?></td>
                </tr>
                <?php endif; ?>
                <?php if ($fee_structure['activity_fee'] > 0): ?>
                <tr>
                    <td>Activity Fee</td>
                    <td style="text-align: right;"><?php echo number_format($fee_structure['activity_fee'], 2); ?></td>
                </tr>
                <?php endif; ?>
                <?php if ($fee_structure['exam_fee'] > 0): ?>
                <tr>
                    <td>Exam Fee</td>
                    <td style="text-align: right;"><?php echo number_format($fee_structure['exam_fee'], 2); ?></td>
                </tr>
                <?php endif; ?>
                <?php if ($fee_structure['library_fee'] > 0): ?>
                <tr>
                    <td>Library Fee</td>
                    <td style="text-align: right;"><?php echo number_format($fee_structure['library_fee'], 2); ?></td>
                </tr>
                <?php endif; ?>
                <?php if ($fee_structure['other_fees'] > 0): ?>
                <tr>
                    <td>Other Fees</td>
                    <td style="text-align: right;"><?php echo number_format($fee_structure['other_fees'], 2); ?></td>
                </tr>
                <?php endif; ?>
                <tr class="total-row">
                    <td>TOTAL FEES</td>
                    <td style="text-align: right;"><?php echo number_format($fee_structure['total_amount'], 2); ?></td>
                </tr>
            <?php else: ?>
                <tr>
                    <td colspan="2" style="text-align: center; color: #999;">No fee structure found for this term</td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
    
    <div class="footer">
        <p>Generated on <?php echo date('F j, Y'); ?></p>
        <p><?php echo htmlspecialchars($school['school_name'] ?? ''); ?></p>
    </div>
    
    <div class="no-print" style="position: fixed; top: 20px; right: 20px;">
        <button onclick="window.print()" style="padding: 12px 24px; background: #ff9800; color: white; border: none; border-radius: 4px; cursor: pointer; font-weight: 500;">
            🖨️ Print/Download
        </button>
    </div>
    
    <script>
        // Auto-print on load
        window.onload = function() {
            setTimeout(function() {
                window.print();
            }, 500);
        };
    </script>
</body>
</html>
