<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();

$db = (new Database())->connect();

$payment_id = isset($_GET['payment_id']) ? (int)$_GET['payment_id'] : 0;

if (!$payment_id) {
    die("Invalid payment ID");
}

// Fetch payment details
$stmt = $db->prepare("
    SELECT fp.*, 
           s.admission_number, s.first_name, s.last_name, s.student_type,
           c.class_name, c.grade_level,
           u.username as received_by_name,
           fs.total_amount as expected_fee
    FROM fee_payments fp
    JOIN students s ON fp.student_id = s.id
    LEFT JOIN classes c ON s.class_id = c.id
    LEFT JOIN users u ON fp.received_by = u.id
    LEFT JOIN fee_structures fs ON c.grade_level = (SELECT grade_name FROM cbc_grades WHERE id = fs.grade_id)
                                 AND s.student_type = fs.student_type
                                 AND fs.academic_year = fp.academic_year
                                 AND fs.term = fp.term
    WHERE fp.id = ?
");
$stmt->execute([$payment_id]);
$payment = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$payment) {
    die("Payment not found");
}

// Calculate balance
$stmt = $db->prepare("
    SELECT 
        COALESCE(fs.total_amount, 0) as expected,
        COALESCE(SUM(fp.amount_paid), 0) as total_paid,
        COALESCE(SUM(fd.discount_value), 0) as total_discount
    FROM students s
    LEFT JOIN classes c ON s.class_id = c.id
    LEFT JOIN fee_structures fs ON c.grade_level = (SELECT grade_name FROM cbc_grades WHERE id = fs.grade_id)
                                 AND s.student_type = fs.student_type
                                 AND fs.academic_year = ?
                                 AND fs.term = ?
    LEFT JOIN fee_payments fp ON s.id = fp.student_id
                               AND fp.academic_year = ?
                               AND fp.term = ?
    LEFT JOIN fee_discounts fd ON s.id = fd.student_id
                                AND fd.academic_year = ?
                                AND fd.term = ?
                                AND fd.is_active = 1
    WHERE s.id = ?
    GROUP BY s.id
");
$stmt->execute([
    $payment['academic_year'], $payment['term'],
    $payment['academic_year'], $payment['term'],
    $payment['academic_year'], $payment['term'],
    $payment['student_id']
]);
$balance_info = $stmt->fetch(PDO::FETCH_ASSOC);

$balance = $balance_info['expected'] - $balance_info['total_paid'] - $balance_info['total_discount'];

// Fetch school settings
$school_settings = $db->query("SELECT * FROM school_settings LIMIT 1")->fetch(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Fee Receipt - <?php echo htmlspecialchars($payment['admission_number']); ?></title>
    <style>
        @media print {
            body {
                margin: 0;
                padding: 0;
            }
            .no-print {
                display: none !important;
            }
            @page {
                size: 80mm auto;
                margin: 0;
            }
        }
        
        body {
            font-family: 'Courier New', monospace;
            font-size: 12px;
            line-height: 1.4;
            margin: 0;
            padding: 10px;
            width: 80mm;
            background: white;
        }
        
        .receipt {
            width: 100%;
            max-width: 80mm;
            margin: 0 auto;
        }
        
        .header {
            text-align: center;
            border-bottom: 2px dashed #000;
            padding-bottom: 10px;
            margin-bottom: 10px;
        }
        
        .school-logo {
            width: 60px;
            height: 60px;
            margin: 0 auto 5px;
        }
        
        .school-name {
            font-size: 16px;
            font-weight: bold;
            margin: 5px 0;
        }
        
        .school-info {
            font-size: 10px;
            margin: 2px 0;
        }
        
        .receipt-title {
            font-size: 14px;
            font-weight: bold;
            margin: 10px 0;
            text-align: center;
            text-decoration: underline;
        }
        
        .info-row {
            display: flex;
            justify-content: space-between;
            margin: 5px 0;
            font-size: 11px;
        }
        
        .info-label {
            font-weight: bold;
        }
        
        .divider {
            border-top: 1px dashed #000;
            margin: 10px 0;
        }
        
        .amount-section {
            margin: 15px 0;
        }
        
        .amount-row {
            display: flex;
            justify-content: space-between;
            margin: 8px 0;
            font-size: 12px;
        }
        
        .amount-row.total {
            font-weight: bold;
            font-size: 14px;
            border-top: 2px solid #000;
            border-bottom: 2px solid #000;
            padding: 8px 0;
            margin-top: 10px;
        }
        
        .footer {
            text-align: center;
            margin-top: 15px;
            padding-top: 10px;
            border-top: 2px dashed #000;
            font-size: 10px;
        }
        
        .signature-section {
            margin-top: 20px;
            text-align: center;
        }
        
        .signature-line {
            border-top: 1px solid #000;
            width: 150px;
            margin: 30px auto 5px;
        }
        
        .print-button {
            position: fixed;
            top: 10px;
            right: 10px;
            padding: 10px 20px;
            background: #1976d2;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 14px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.2);
        }
        
        .print-button:hover {
            background: #1565c0;
        }
    </style>
</head>
<body>
    <button onclick="window.print()" class="print-button no-print">🖨️ Print Receipt</button>
    
    <div class="receipt">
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
        
        <div class="receipt-title">FEE PAYMENT RECEIPT</div>
        
        <div class="info-row">
            <span class="info-label">Receipt No:</span>
            <span><?php echo str_pad($payment['id'], 6, '0', STR_PAD_LEFT); ?></span>
        </div>
        
        <div class="info-row">
            <span class="info-label">Date:</span>
            <span><?php echo date('d/m/Y', strtotime($payment['payment_date'])); ?></span>
        </div>
        
        <div class="info-row">
            <span class="info-label">Time:</span>
            <span><?php echo date('h:i A'); ?></span>
        </div>
        
        <div class="divider"></div>
        
        <div class="info-row">
            <span class="info-label">Student Name:</span>
            <span><?php echo htmlspecialchars($payment['first_name'] . ' ' . $payment['last_name']); ?></span>
        </div>
        
        <div class="info-row">
            <span class="info-label">Adm Number:</span>
            <span><?php echo htmlspecialchars($payment['admission_number']); ?></span>
        </div>
        
        <div class="info-row">
            <span class="info-label">Grade:</span>
            <span><?php echo htmlspecialchars($payment['grade_level']); ?></span>
        </div>
        
        <div class="info-row">
            <span class="info-label">Student Type:</span>
            <span><?php echo htmlspecialchars($payment['student_type']); ?></span>
        </div>
        
        <div class="info-row">
            <span class="info-label">Academic Year:</span>
            <span><?php echo htmlspecialchars($payment['academic_year']); ?> - Term <?php echo $payment['term']; ?></span>
        </div>
        
        <div class="divider"></div>
        
        <div class="amount-section">
            <div class="amount-row">
                <span>Expected Fee:</span>
                <span>KES <?php echo number_format($balance_info['expected'], 2); ?></span>
            </div>
            
            <div class="amount-row">
                <span>Previous Payments:</span>
                <span>KES <?php echo number_format($balance_info['total_paid'] - $payment['amount_paid'], 2); ?></span>
            </div>
            
            <?php if ($balance_info['total_discount'] > 0): ?>
            <div class="amount-row">
                <span>Discount:</span>
                <span>KES <?php echo number_format($balance_info['total_discount'], 2); ?></span>
            </div>
            <?php endif; ?>
            
            <div class="amount-row total">
                <span>AMOUNT PAID:</span>
                <span>KES <?php echo number_format($payment['amount_paid'], 2); ?></span>
            </div>
            
            <div class="amount-row">
                <span>Balance Due:</span>
                <span>KES <?php echo number_format($balance, 2); ?></span>
            </div>
        </div>
        
        <div class="divider"></div>
        
        <div class="info-row">
            <span class="info-label">Payment Method:</span>
            <span><?php echo htmlspecialchars($payment['payment_method']); ?></span>
        </div>
        
        <?php if (!empty($payment['transaction_ref'])): ?>
        <div class="info-row">
            <span class="info-label">Transaction Ref:</span>
            <span><?php echo htmlspecialchars($payment['transaction_ref']); ?></span>
        </div>
        <?php endif; ?>
        
        <?php if (!empty($payment['notes'])): ?>
        <div class="info-row">
            <span class="info-label">Notes:</span>
            <span><?php echo htmlspecialchars($payment['notes']); ?></span>
        </div>
        <?php endif; ?>
        
        <div class="info-row">
            <span class="info-label">Received By:</span>
            <span><?php echo htmlspecialchars($payment['received_by_name']); ?></span>
        </div>
        
        <div class="signature-section">
            <div class="signature-line"></div>
            <div>Authorized Signature</div>
        </div>
        
        <div class="footer">
            <div>Thank you for your payment!</div>
            <div style="margin-top: 5px;">This is a computer-generated receipt</div>
            <div style="margin-top: 5px; font-size: 9px;">Printed on: <?php echo date('d/m/Y h:i A'); ?></div>
        </div>
    </div>
</body>
</html>
