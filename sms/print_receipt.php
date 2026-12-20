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
if (!$school_settings) {
    $school_settings = [];
}

// ── Receipt format: 80mm thermal / A4 full page / plain-fax ─────────────────
// The formats offered here are configured on Settings > Payments > Fees & Finance
// ("Receipts & Printing").
$receipt_enabled = [
    '80mm' => sys_setting_get('receipt_enable_80mm', '1') === '1',
    'a4'   => sys_setting_get('receipt_enable_a4', '1') === '1',
    'fax'  => sys_setting_get('receipt_enable_fax', '0') === '1',
];
$allowed_formats = array_keys(array_filter($receipt_enabled));
if (!$allowed_formats) {
    $allowed_formats = ['80mm'];
}
$format_labels = [
    '80mm' => '80mm Thermal',
    'a4'   => 'A4 Full-Page',
    'fax'  => 'Plain / Fax',
];
$default_format = sys_setting_get('receipt_default_format', '80mm');
$format = isset($_GET['format']) ? sanitize($_GET['format']) : $default_format;
if (!in_array($format, $allowed_formats, true)) {
    $format = in_array($default_format, $allowed_formats, true) ? $default_format : $allowed_formats[0];
}
$printer_hint = (string) sys_setting_get('receipt_printer_' . $format, '');

// Logo + signatures uploaded on Settings -> School Signatures.
$school_logo = '';
if (!empty($school_settings['school_logo']) && file_exists($school_settings['school_logo'])) {
    $school_logo = $school_settings['school_logo'];
}
$school_signature = '';
if (!empty($school_settings['school_signature']) && file_exists($school_settings['school_signature'])) {
    $school_signature = $school_settings['school_signature'];
}
$principal_signature = '';
if (!empty($school_settings['principal_signature']) && file_exists($school_settings['principal_signature'])) {
    $principal_signature = $school_settings['principal_signature'];
} elseif ($school_signature !== '') {
    $principal_signature = $school_signature;
}
$principal_name = trim((string)($school_settings['principal_name'] ?? ''));
if ($principal_name === '') {
    $principal_name = 'Principal';
}
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Fee Receipt - <?php echo htmlspecialchars($payment['admission_number']); ?></title>
    <style>
        * { box-sizing: border-box; }

        body {
            margin: 0;
            padding: 12px;
            background: white;
            color: #000;
        }

        .receipt { margin: 0 auto; }

        .header {
            text-align: center;
            border-bottom: 2px dashed #000;
            padding-bottom: 10px;
            margin-bottom: 10px;
        }

        .school-logo {
            display: block;
            width: 60px;
            height: 60px;
            object-fit: contain;
            margin: 0 auto 5px;
        }

        .school-name { font-size: 16px; font-weight: bold; margin: 5px 0; }
        .school-info { font-size: 10px; margin: 2px 0; }

        .receipt-title {
            font-size: 14px;
            font-weight: bold;
            margin: 10px 0;
            text-align: center;
            text-decoration: underline;
            letter-spacing: .5px;
        }

        .info-row {
            display: flex;
            justify-content: space-between;
            gap: 10px;
            margin: 5px 0;
            font-size: 11px;
        }
        .info-label { font-weight: bold; }
        .info-row > span:last-child { text-align: right; }

        .divider { border-top: 1px dashed #000; margin: 10px 0; }

        .amount-section { margin: 15px 0; }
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

        .signature-section { margin-top: 20px; text-align: center; }
        .signature-line { border-top: 1px solid #000; width: 150px; margin: 30px auto 5px; }

        /* ── 80mm thermal ─────────────────────────────── */
        body.fmt-80mm {
            width: 80mm;
            font-family: 'Courier New', monospace;
            font-size: 12px;
            line-height: 1.4;
        }
        body.fmt-80mm .receipt { max-width: 80mm; }

        /* ── Plain / fax ──────────────────────────────── */
        body.fmt-fax {
            max-width: 190mm;
            font-family: 'Courier New', monospace;
            font-size: 13px;
            line-height: 1.5;
        }
        body.fmt-fax .header { border-bottom: 2px solid #000; }

        /* ── A4 full page ─────────────────────────────── */
        body.fmt-a4 {
            max-width: 190mm;
            font-family: 'Segoe UI', Arial, Helvetica, sans-serif;
            font-size: 13px;
            line-height: 1.5;
        }
        body.fmt-a4 .header { border-bottom: 3px solid #111827; padding-bottom: 18px; margin-bottom: 22px; }
        body.fmt-a4 .school-logo { width: 84px; height: 84px; }
        body.fmt-a4 .school-name { font-size: 26px; letter-spacing: .5px; }
        body.fmt-a4 .school-info { font-size: 12px; }
        body.fmt-a4 .receipt-title { font-size: 20px; text-decoration: none; letter-spacing: 2px; margin: 18px 0; }
        body.fmt-a4 .info-row,
        body.fmt-a4 .amount-row { font-size: 13px; }
        body.fmt-a4 .amount-row.total { font-size: 16px; }
        body.fmt-a4 .divider { border-top: 1px solid #cbd5e1; }
        body.fmt-a4 .footer { border-top: 2px solid #111827; }

        .a4-signatures {
            display: flex;
            justify-content: space-between;
            gap: 60px;
            margin-top: 50px;
            page-break-inside: avoid;
        }
        .a4-signatures .sig-block { flex: 1; text-align: center; }
        .a4-signatures .sig-img-wrap {
            height: 60px;
            display: flex;
            align-items: flex-end;
            justify-content: center;
        }
        .a4-signatures .sig-img { max-height: 60px; max-width: 200px; object-fit: contain; }
        .a4-signatures .sig-line { border-top: 1px solid #000; width: 80%; margin: 6px auto 8px; }
        .a4-signatures .sig-name { font-weight: 600; }
        .a4-signatures .sig-role { font-size: 11px; color: #5f6368; }

        /* ── On-screen toolbar ────────────────────────── */
        .print-toolbar {
            position: fixed;
            top: 10px;
            right: 10px;
            display: flex;
            flex-direction: column;
            align-items: flex-end;
            gap: 8px;
            font-family: 'Segoe UI', Arial, sans-serif;
            z-index: 999;
        }
        .print-toolbar .tb-row { display: flex; gap: 8px; }
        .print-toolbar button,
        .print-toolbar a {
            padding: 9px 16px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 13px;
            text-decoration: none;
            background: #1976d2;
            color: #fff;
        }
        .print-toolbar button { background: #111827; }
        .print-toolbar a { background: #e5e7eb; color: #111827; }
        .print-toolbar .tb-hint {
            background: #f3f4f6;
            color: #374151;
            font-size: 12px;
            padding: 6px 10px;
            border-radius: 6px;
            max-width: 260px;
            text-align: right;
        }

        @media print {
            body { padding: 0; }
            .print-toolbar { display: none !important; }
        }
    </style>
    <style>
        @page {
            size: <?php echo $format === '80mm' ? '80mm auto' : 'A4'; ?>;
            margin: <?php echo $format === '80mm' ? '0' : '12mm'; ?>;
        }
    </style>
</head>
<body class="fmt-<?php echo htmlspecialchars($format); ?>">
    <div class="print-toolbar">
        <div class="tb-row">
            <button onclick="window.print()">🖨️ Print Receipt</button>
            <?php foreach ($allowed_formats as $f): ?>
                <?php if ($f === $format) { continue; } ?>
                <a href="print_receipt.php?payment_id=<?php echo $payment_id; ?>&amp;format=<?php echo urlencode($f); ?>">
                    <?php echo htmlspecialchars($format_labels[$f] ?? $f); ?>
                </a>
            <?php endforeach; ?>
        </div>
        <?php if ($printer_hint !== ''): ?>
            <div class="tb-hint">Configured printer: <?php echo htmlspecialchars($printer_hint); ?></div>
        <?php endif; ?>
    </div>

    <div class="receipt">
        <div class="header">
            <?php if ($school_logo !== ''): ?>
            <img src="<?php echo htmlspecialchars($school_logo); ?>" alt="School Logo" class="school-logo">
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

        <?php if ($format === 'a4'): ?>
        <div class="a4-signatures">
            <div class="sig-block">
                <div class="sig-img-wrap">
                    <?php if ($school_signature !== ''): ?>
                        <img src="<?php echo htmlspecialchars($school_signature); ?>" alt="Finance Signature" class="sig-img">
                    <?php endif; ?>
                </div>
                <div class="sig-line"></div>
                <div class="sig-name">School Finance Office</div>
                <div class="sig-role">Prepared By</div>
            </div>
            <div class="sig-block">
                <div class="sig-img-wrap">
                    <?php if ($principal_signature !== ''): ?>
                        <img src="<?php echo htmlspecialchars($principal_signature); ?>" alt="Principal Signature" class="sig-img">
                    <?php endif; ?>
                </div>
                <div class="sig-line"></div>
                <div class="sig-name"><?php echo htmlspecialchars($principal_name); ?></div>
                <div class="sig-role">Principal / School Administrator</div>
            </div>
        </div>
        <?php else: ?>
        <div class="signature-section">
            <div class="signature-line"></div>
            <div>Authorized Signature</div>
        </div>
        <?php endif; ?>

        <div class="footer">
            <div>Thank you for your payment!</div>
            <div style="margin-top: 5px;">This is a computer-generated receipt</div>
            <div style="margin-top: 5px; font-size: 9px;">Printed on: <?php echo date('d/m/Y h:i A'); ?></div>
        </div>
    </div>
</body>
</html>
