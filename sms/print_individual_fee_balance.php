<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';
require_once 'includes/library_core.php';
require_once 'includes/fines_core.php';

requireLogin();

$db = (new Database())->connect();
library_ensure($db);
fines_ensure($db);

$student_id = isset($_GET['student_id']) ? (int)$_GET['student_id'] : 0;

if ($student_id <= 0) {
    die('Invalid student ID');
}

// Get current academic year and term (Settings is authoritative)
$current_year = ['year_name' => getCurrentAcademicYear()];
$current_term = ['term_number' => getCurrentTerm()];

// Fetch student details
$stmt = $db->prepare("
    SELECT s.*, c.class_name, c.grade_level
    FROM students s
    LEFT JOIN classes c ON s.class_id = c.id
    WHERE s.id = ?
");
$stmt->execute([$student_id]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    die('Student not found');
}

// Waive (forgive) this student's outstanding fines straight from the statement.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'waive_student_fines') {
    $adm = trim((string)$student['admission_number']);
    $now = date('Y-m-d H:i:s');
    $db->prepare("UPDATE library_loans SET fine_status = 'waived', updated_at = ?
                  WHERE fine_status = 'unpaid' AND borrower_ref = ?")
       ->execute([$now, $adm]);
    $db->prepare("UPDATE fines SET status = 'waived', updated_at = ?
                  WHERE status = 'unpaid' AND (student_id = ? OR (student_id IS NULL AND person_ref = ?))")
       ->execute([$now, $student_id, $adm]);
    header('Location: print_individual_fee_balance.php?student_id=' . $student_id);
    exit;
}

// Outstanding fines (library loans + central fines) that are embedded in the balance.
$fine_due = 0.0;
try {
    $lib_rate = (float)(library_get_settings($db)['fine_per_day'] ?? 0);
    $lfStmt = $db->prepare("SELECT status, due_date, fine_amount, book_consumable FROM library_loans
                            WHERE fine_status = 'unpaid' AND borrower_ref = ?");
    $lfStmt->execute([trim((string)$student['admission_number'])]);
    foreach ($lfStmt->fetchAll(PDO::FETCH_ASSOC) as $lf) {
        if (!empty($lf['book_consumable'])) {
            continue;
        }
        $amt = in_array($lf['status'], ['returned', 'lost', 'consumed'], true)
            ? (float)$lf['fine_amount']
            : library_fine_for((string)$lf['due_date'], $lib_rate);
        if ($amt > 0) {
            $fine_due += $amt;
        }
    }
} catch (Throwable $e) {
    // Library tables not ready.
}
try {
    $cfStmt = $db->prepare("SELECT COALESCE(SUM(amount), 0) FROM fines
                            WHERE status = 'unpaid' AND (student_id = ? OR (student_id IS NULL AND person_ref = ?))");
    $cfStmt->execute([$student_id, trim((string)$student['admission_number'])]);
    $fine_due += (float)$cfStmt->fetchColumn();
} catch (Throwable $e) {
    // Fines table not ready.
}
$fine_due = round($fine_due, 2);

// Get fee structure for this student
$stmt = $db->prepare("
    SELECT fs.*
    FROM fee_structures fs
    LEFT JOIN cbc_grades g ON fs.grade_id = g.id
    WHERE g.grade_name = ?
    AND fs.student_type = ?
    AND fs.academic_year = ?
    AND fs.term = ?
    LIMIT 1
");
$stmt->execute([
    $student['grade_level'],
    $student['student_type'],
    $current_year['year_name'],
    $current_term['term_number']
]);
$fee_structure = $stmt->fetch(PDO::FETCH_ASSOC);

// Get all payments for current term
$stmt = $db->prepare("
    SELECT * FROM fee_payments
    WHERE student_id = ?
    AND academic_year = ?
    AND term = ?
    ORDER BY payment_date DESC
");
$stmt->execute([$student_id, $current_year['year_name'], $current_term['term_number']]);
$payments = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get all active discounts for current term
$stmt = $db->prepare("
    SELECT * FROM fee_discounts
    WHERE student_id = ?
    AND academic_year = ?
    AND term = ?
    AND is_active = 1
    ORDER BY created_at DESC
");
$stmt->execute([$student_id, $current_year['year_name'], $current_term['term_number']]);
$discounts = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate totals
$total_fees = $fee_structure ? $fee_structure['total_amount'] : 0;
$total_paid = array_sum(array_column($payments, 'amount_paid'));
$total_discount = array_sum(array_column($discounts, 'discount_value'));
$balance = $total_fees - $total_paid - $total_discount;

// Get previous balance (if balance carry forward is set up)
$previous_balance = 0;
try {
    $stmt = $db->prepare("
        SELECT previous_balance FROM student_fee_balances
        WHERE student_id = ?
        AND academic_year = ?
        AND term = ?
    ");
    $stmt->execute([$student_id, $current_year['year_name'], $current_term['term_number']]);
    $balance_record = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($balance_record) {
        $previous_balance = $balance_record['previous_balance'];
    }
} catch (Exception $e) {
    // Table doesn't exist yet
}

// Get school settings
$school_settings = $db->query("SELECT * FROM school_settings LIMIT 1")->fetch(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Fee Balance Statement - <?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></title>
    <style>
        @media print {
            .no-print { display: none; }
            @page { 
                margin: 0.5cm;
                size: A4;
            }
        }
        
        body {
            font-family: Arial, sans-serif;
            margin: 10px;
            color: #000;
            font-size: 11px;
            position: relative;
        }
        
        /* Watermark background */
        body::before {
            content: "<?php echo htmlspecialchars($school_settings['school_name'] ?? 'SCHOOL NAME'); ?>";
            position: fixed;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%) rotate(-45deg);
            font-size: 80px;
            font-weight: bold;
            color: rgba(0, 0, 0, 0.03);
            z-index: -1;
            white-space: nowrap;
            pointer-events: none;
        }
        
        .header {
            text-align: center;
            margin-bottom: 15px;
            padding-bottom: 10px;
            border-bottom: 2px solid #000;
        }
        
        .school-logo {
            max-width: 60px;
            max-height: 60px;
            margin-bottom: 5px;
        }
        
        .school-name {
            font-size: 18px;
            font-weight: bold;
            margin-bottom: 2px;
        }
        
        .school-info {
            font-size: 9px;
            color: #333;
            margin: 1px 0;
        }
        
        .title {
            font-size: 14px;
            font-weight: bold;
            text-align: center;
            margin: 10px 0 8px 0;
            text-transform: uppercase;
            letter-spacing: 1px;
        }
        
        .student-section {
            border: 1px solid #000;
            padding: 8px;
            margin-bottom: 10px;
        }
        
        .student-info {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 5px;
            font-size: 10px;
        }
        
        .info-item {
            display: flex;
            gap: 5px;
        }
        
        .info-label {
            font-weight: bold;
            min-width: 80px;
        }
        
        .info-value {
            flex: 1;
        }
        
        .section-title {
            font-size: 11px;
            font-weight: bold;
            margin: 12px 0 5px 0;
            padding: 3px 5px;
            background: #f0f0f0;
            border-left: 3px solid #000;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
            margin: 5px 0;
            font-size: 10px;
        }
        
        table th {
            background: #000;
            color: white;
            padding: 5px;
            text-align: left;
            font-weight: 600;
            font-size: 10px;
        }
        
        table td {
            padding: 4px 5px;
            border-bottom: 1px solid #ddd;
        }
        
        table tr:nth-child(even) {
            background: #f9f9f9;
        }
        
        .amount {
            text-align: right;
        }
        
        .summary-box {
            border: 2px solid #000;
            padding: 8px;
            margin: 10px 0;
            background: #f9f9f9;
        }
        
        .summary-row {
            display: flex;
            justify-content: space-between;
            padding: 3px 0;
            font-size: 11px;
        }
        
        .summary-row.total {
            border-top: 2px solid #000;
            margin-top: 5px;
            padding-top: 5px;
            font-size: 13px;
            font-weight: bold;
        }
        
        .summary-row.previous {
            background: #fff3cd;
            padding: 4px;
            margin-bottom: 5px;
            border-left: 3px solid #ff9800;
        }
        
        .no-payments {
            text-align: center;
            padding: 15px;
            color: #666;
            font-style: italic;
            font-size: 10px;
        }
        
        .footer {
            margin-top: 20px;
            padding-top: 8px;
            border-top: 1px solid #000;
            text-align: center;
            font-size: 8px;
            color: #666;
        }
        
        .signature-section {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 30px;
            margin-top: 25px;
            font-size: 10px;
        }
        
        .signature-box {
            text-align: center;
        }
        
        .signature-line {
            border-top: 1px solid #000;
            margin-top: 30px;
            padding-top: 5px;
            font-weight: bold;
        }
        
        .print-btn {
            background: #1976d2;
            color: white;
            padding: 8px 16px;
            border: none;
            border-radius: 3px;
            cursor: pointer;
            font-size: 12px;
            margin: 5px;
        }
        
        .print-btn:hover {
            background: #1565c0;
        }
        
        .print-btn.close {
            background: #757575;
        }
    </style>
</head>
<body>
    <div class="no-print" style="text-align: center;">
        <button onclick="window.print()" class="print-btn">
            🖨️ Print Statement
        </button>
        <button onclick="window.close()" class="print-btn close">
            ✕ Close
        </button>
        <?php if ($fine_due > 0): ?>
        <form method="POST" style="display: inline;">
            <input type="hidden" name="action" value="waive_student_fines">
            <input type="hidden" name="student_id" value="<?php echo (int)$student_id; ?>">
            <button type="submit" class="print-btn" style="background: #e65100;" onclick="return confirm('Waive all outstanding fines for this student? No money will be recorded.');">
                Waive / Forgive Fines
            </button>
        </form>
        <?php endif; ?>
    </div>

    <div class="header">
        <?php if (!empty($school_settings['logo_path'])): ?>
        <img src="<?php echo htmlspecialchars($school_settings['logo_path']); ?>" alt="School Logo" class="school-logo">
        <?php endif; ?>
        
        <div class="school-name"><?php echo htmlspecialchars($school_settings['school_name'] ?? 'School Name'); ?></div>
        <?php if (!empty($school_settings['school_address'])): ?>
        <div class="school-info"><?php echo htmlspecialchars($school_settings['school_address']); ?></div>
        <?php endif; ?>
        <?php if (!empty($school_settings['school_phone'])): ?>
        <div class="school-info">Tel: <?php echo htmlspecialchars($school_settings['school_phone']); ?></div>
        <?php endif; ?>
        <?php if (!empty($school_settings['school_email'])): ?>
        <div class="school-info">Email: <?php echo htmlspecialchars($school_settings['school_email']); ?></div>
        <?php endif; ?>
    </div>

    <div class="title">Fee Balance Statement</div>

    <div class="student-section">
        <div class="student-info">
            <div class="info-item">
                <div class="info-label">Student Name:</div>
                <div class="info-value"><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></div>
            </div>
            <div class="info-item">
                <div class="info-label">Admission No:</div>
                <div class="info-value"><?php echo htmlspecialchars($student['admission_number']); ?></div>
            </div>
            <div class="info-item">
                <div class="info-label">Class:</div>
                <div class="info-value"><?php echo htmlspecialchars($student['class_name']); ?></div>
            </div>
            <div class="info-item">
                <div class="info-label">Student Type:</div>
                <div class="info-value"><?php echo htmlspecialchars($student['student_type']); ?></div>
            </div>
            <div class="info-item">
                <div class="info-label">Academic Year:</div>
                <div class="info-value"><?php echo htmlspecialchars($current_year['year_name']); ?></div>
            </div>
            <div class="info-item">
                <div class="info-label">Term:</div>
                <div class="info-value">Term <?php echo $current_term['term_number']; ?></div>
            </div>
        </div>
    </div>

    <div class="section-title">Payment History - Current Term</div>

    <?php if (empty($payments)): ?>
        <div class="no-payments">No payments recorded for this term</div>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>Receipt</th>
                    <th>Date</th>
                    <th>Method</th>
                    <th>Reference</th>
                    <th class="amount">Amount (KES)</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($payments as $payment): ?>
                <tr>
                    <td><?php echo str_pad($payment['id'], 6, '0', STR_PAD_LEFT); ?></td>
                    <td><?php echo date('d/m/Y', strtotime($payment['payment_date'])); ?></td>
                    <td><?php echo htmlspecialchars($payment['payment_method']); ?></td>
                    <td><?php echo htmlspecialchars($payment['transaction_reference'] ?? '-'); ?></td>
                    <td class="amount"><?php echo number_format($payment['amount_paid'], 2); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <div class="section-title">Fee Summary</div>

    <div class="summary-box">
        <?php if ($previous_balance > 0): ?>
        <div class="summary-row previous">
            <span>Previous Balance Brought Forward:</span>
            <span>KES <?php echo number_format($previous_balance, 2); ?></span>
        </div>
        <?php elseif ($previous_balance < 0): ?>
        <div class="summary-row" style="background: #d4edda; padding: 4px; margin-bottom: 5px; border-left: 3px solid #28a745; color: #155724;">
            <span>Credit from Previous Term:</span>
            <span>KES <?php echo number_format(abs($previous_balance), 2); ?></span>
        </div>
        <?php endif; ?>
        
        <div class="summary-row">
            <span>Total Fees for Current Term:</span>
            <span>KES <?php echo number_format($total_fees, 2); ?></span>
        </div>
        
        <div class="summary-row">
            <span>Total Paid This Term:</span>
            <span>KES <?php echo number_format($total_paid, 2); ?></span>
        </div>
        
        <?php if ($total_discount > 0): ?>
        <div class="summary-row" style="background: #d4edda; padding: 4px; margin: 5px 0; border-left: 3px solid #4caf50; color: #155724;">
            <span>Total Discount Applied:</span>
            <span>KES <?php echo number_format($total_discount, 2); ?></span>
        </div>
        <?php endif; ?>
        
        <?php if ($fine_due > 0): ?>
        <div class="summary-row" style="background: #fff3cd; padding: 4px; margin: 5px 0; border-left: 3px solid #ff9800; color: #7a4b00;">
            <span>Outstanding Fines (unpaid, embedded in balance):</span>
            <span>KES <?php echo number_format($fine_due, 2); ?></span>
        </div>
        <?php endif; ?>
        
        <?php 
        $final_balance = $balance + $previous_balance + $fine_due;
        $balance_label = $final_balance < 0 ? 'Credit Balance (Overpaid):' : 'Current Balance:';
        $balance_style = $final_balance < 0 ? 'color: #28a745;' : '';
        ?>
        <div class="summary-row total" style="<?php echo $balance_style; ?>">
            <span><?php echo $balance_label; ?></span>
            <span>KES <?php echo number_format(abs($final_balance), 2); ?></span>
        </div>
        
        <?php if ($final_balance < 0): ?>
        <div style="margin-top: 8px; padding: 6px; background: #d4edda; border-radius: 4px; font-size: 9px; color: #155724;">
            <strong>Note:</strong> This credit will be applied to the next term's fees.
        </div>
        <?php endif; ?>
    </div>

    <?php if (!empty($discounts)): ?>
    <div class="section-title">Applied Discounts</div>
    
    <table>
        <thead>
            <tr>
                <th>Discount Type</th>
                <th>Reason</th>
                <th class="amount">Amount (KES)</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($discounts as $discount): ?>
            <tr>
                <td><?php echo $discount['discount_type'] === 'percentage' ? $discount['discount_value'] . '%' : 'Fixed Amount'; ?></td>
                <td><?php echo htmlspecialchars($discount['reason'] ?? '-'); ?></td>
                <td class="amount"><?php echo number_format($discount['discount_value'], 2); ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>

    <?php if ($fee_structure): ?>
    <div class="section-title">Fee Breakdown</div>
    
    <table>
        <thead>
            <tr>
                <th>Fee Component</th>
                <th class="amount">Amount (KES)</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($fee_structure['tuition_fee'] > 0): ?>
            <tr><td>Tuition Fee</td><td class="amount"><?php echo number_format($fee_structure['tuition_fee'], 2); ?></td></tr>
            <?php endif; ?>
            <?php if ($fee_structure['boarding_fee'] > 0): ?>
            <tr><td>Boarding Fee</td><td class="amount"><?php echo number_format($fee_structure['boarding_fee'], 2); ?></td></tr>
            <?php endif; ?>
            <?php if ($fee_structure['transport_fee'] > 0): ?>
            <tr><td>Transport Fee</td><td class="amount"><?php echo number_format($fee_structure['transport_fee'], 2); ?></td></tr>
            <?php endif; ?>
            <?php if ($fee_structure['lunch_fee'] > 0): ?>
            <tr><td>Lunch Fee</td><td class="amount"><?php echo number_format($fee_structure['lunch_fee'], 2); ?></td></tr>
            <?php endif; ?>
            <?php if ($fee_structure['activity_fee'] > 0): ?>
            <tr><td>Activity Fee</td><td class="amount"><?php echo number_format($fee_structure['activity_fee'], 2); ?></td></tr>
            <?php endif; ?>
            <?php if ($fee_structure['exam_fee'] > 0): ?>
            <tr><td>Exam Fee</td><td class="amount"><?php echo number_format($fee_structure['exam_fee'], 2); ?></td></tr>
            <?php endif; ?>
            <?php if ($fee_structure['library_fee'] > 0): ?>
            <tr><td>Library Fee</td><td class="amount"><?php echo number_format($fee_structure['library_fee'], 2); ?></td></tr>
            <?php endif; ?>
            <?php if ($fee_structure['other_fees'] > 0): ?>
            <tr><td>Other Fees</td><td class="amount"><?php echo number_format($fee_structure['other_fees'], 2); ?></td></tr>
            <?php endif; ?>
        </tbody>
    </table>
    <?php endif; ?>

    <div class="signature-section">
        <div class="signature-box">
            <div class="signature-line">Prepared By</div>
        </div>
        <div class="signature-box">
            <div class="signature-line">Parent/Guardian Signature</div>
        </div>
    </div>
</body>
</html>
