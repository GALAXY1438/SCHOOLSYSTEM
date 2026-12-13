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
    SELECT s.*, c.class_name, c.grade_level, p.id as parent_id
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

// Get payments for this term
$stmt = $db->prepare("
    SELECT * FROM fee_payments
    WHERE student_id = ? AND academic_year = ? AND term = ?
    ORDER BY payment_date DESC
");
$stmt->execute([$student_id, $year, $term]);
$payments = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get fee balance
$stmt = $db->prepare("
    SELECT * FROM student_fee_balances
    WHERE student_id = ? AND academic_year = ? AND term = ?
");
$stmt->execute([$student_id, $year, $term]);
$balance = $stmt->fetch(PDO::FETCH_ASSOC);

// Get school settings
$stmt = $db->query("SELECT * FROM school_settings WHERE id = 1");
$school = $stmt->fetch(PDO::FETCH_ASSOC);

$total_paid = $balance['amount_paid'] ?? 0;
$total_fees = $balance['total_fees'] ?? 0;
$remaining_balance = $balance['balance'] ?? 0;
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Payment Receipt</title>
    <style>
        body { font-family: Arial, sans-serif; padding: 40px; }
        .header { text-align: center; margin-bottom: 30px; border-bottom: 2px solid #333; padding-bottom: 20px; }
        .school-name { font-size: 24px; font-weight: bold; margin-bottom: 10px; }
        .document-title { font-size: 18px; color: #666; }
        .student-info { margin: 20px 0; padding: 15px; background: #f5f5f5; border-radius: 8px; }
        .info-row { display: flex; justify-content: space-between; margin-bottom: 8px; }
        .payment-table { width: 100%; border-collapse: collapse; margin: 20px 0; }
        .payment-table th, .payment-table td { padding: 12px; text-align: left; border: 1px solid #ddd; }
        .payment-table th { background: #ff9800; color: white; }
        .summary-box { margin: 20px 0; padding: 20px; background: #fff3e0; border-radius: 8px; border-left: 4px solid #ff9800; }
        .summary-row { display: flex; justify-content: space-between; margin-bottom: 10px; font-size: 16px; }
        .summary-row.total { font-weight: bold; font-size: 18px; padding-top: 10px; border-top: 2px solid #ff9800; }
        .footer { margin-top: 40px; text-align: center; font-size: 12px; color: #666; }
    </style>
</head>
<body>
    <div class="header">
        <div class="school-name"><?php echo htmlspecialchars($school['school_name'] ?? 'School Name'); ?></div>
        <div class="document-title">PAYMENT RECEIPT</div>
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
            <strong>Receipt Date:</strong>
            <span><?php echo date('F j, Y'); ?></span>
        </div>
    </div>
    
    <h3 style="margin: 30px 0 15px 0;">Payment History</h3>
    <table class="payment-table">
        <thead>
            <tr>
                <th>Date</th>
                <th>Payment Method</th>
                <th>Transaction Ref</th>
                <th style="text-align: right;">Amount (KES)</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!empty($payments)): ?>
                <?php foreach ($payments as $payment): ?>
                <tr>
                    <td><?php echo date('M j, Y', strtotime($payment['payment_date'])); ?></td>
                    <td><?php echo htmlspecialchars($payment['payment_method']); ?></td>
                    <td><?php echo htmlspecialchars($payment['transaction_ref'] ?? '-'); ?></td>
                    <td style="text-align: right;"><?php echo number_format($payment['amount_paid'], 2); ?></td>
                </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="4" style="text-align: center; color: #999;">No payments recorded</td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
    
    <div class="summary-box">
        <h3 style="margin: 0 0 15px 0;">Fee Summary</h3>
        <div class="summary-row">
            <span>Total Fees:</span>
            <span>KES <?php echo number_format($total_fees, 2); ?></span>
        </div>
        <div class="summary-row">
            <span>Total Paid:</span>
            <span>KES <?php echo number_format($total_paid, 2); ?></span>
        </div>
        <div class="summary-row total">
            <span>Balance:</span>
            <span>KES <?php echo number_format($remaining_balance, 2); ?></span>
        </div>
    </div>
    
    <div class="footer">
        <p>This is a computer-generated receipt</p>
        <p><?php echo htmlspecialchars($school['school_name'] ?? ''); ?></p>
        <p><?php echo htmlspecialchars($school['address'] ?? ''); ?></p>
    </div>
    
    <script>
        window.onload = function() {
            window.print();
        };
    </script>
</body>
</html>
