<?php
/**
 * Fine receipt / notice — printable 80mm thermal (A4 and plain-fax also
 * supported). Opens from the Finance → Fines tab; a settled fine prints as a
 * payment receipt, an outstanding one prints as a demand notice.
 */
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';
require_once 'includes/library_core.php';
require_once 'includes/fines_core.php';

requireLogin();
if (($_SESSION['role'] ?? '') !== 'super_admin' && ($_SESSION['role'] ?? '') !== 'custom') {
    header('Location: index');
    exit;
}

$db = (new Database())->connect();
library_ensure($db);
fines_ensure($db);

// Waive (forgive) the fine straight from the receipt / notice.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'waive_fine') {
    $pkind = ($_POST['kind'] ?? 'central') === 'library' ? 'library' : 'central';
    $pid   = (int)($_POST['id'] ?? 0);
    if ($pid > 0) {
        if ($pkind === 'library') {
            $db->prepare("UPDATE library_loans SET fine_status = 'waived', updated_at = ? WHERE id = ?")
               ->execute([date('Y-m-d H:i:s'), $pid]);
        } else {
            fines_waive($db, $pid);
        }
    }
    header('Location: fines_receipt.php?kind=' . urlencode($pkind) . '&id=' . $pid);
    exit;
}

$kind = ($_GET['kind'] ?? 'central') === 'library' ? 'library' : 'central';
$id   = (int)($_GET['id'] ?? 0);

$fine = null;
if ($kind === 'library') {
    $loan = library_loan_by_id($db, $id);
    if ($loan) {
        $book_title = '';
        try {
            $st = $db->prepare("SELECT title FROM library_books WHERE id = ?");
            $st->execute([$loan['book_id']]);
            $book_title = (string)$st->fetchColumn();
        } catch (Throwable $e) {
            // Library table not ready.
        }
        $fine = [
            'ref'         => 'LIB-FINE-' . $id,
            'fine_type'   => 'Library',
            'person_name' => (string)$loan['borrower_name'],
            'person_ref'  => (string)($loan['borrower_ref'] ?? ''),
            'description' => 'Late return fine' . ($book_title !== '' ? ' — ' . $book_title : ''),
            'amount'      => (float)($loan['fine_amount'] ?? 0),
            'status'      => (string)($loan['fine_status'] ?? 'unpaid'),
            'fine_date'   => (string)($loan['returned_date'] ?: $loan['issued_date']),
            'paid_date'   => (string)($loan['fine_paid_date'] ?? ''),
            'income_ref'  => (string)($loan['income_ref'] ?? ''),
            'recorded_by' => $loan['created_by'] ?? null,
        ];
    }
} else {
    $row = fines_get($db, $id);
    if ($row) {
        $fine = [
            'ref'         => 'FINE-' . $id,
            'fine_type'   => (string)$row['fine_type'],
            'person_name' => (string)$row['person_name'],
            'person_ref'  => (string)($row['person_ref'] ?? ''),
            'description' => (string)($row['description'] ?? ''),
            'amount'      => (float)$row['amount'],
            'status'      => (string)$row['status'],
            'fine_date'   => (string)($row['fine_date'] ?? ''),
            'paid_date'   => (string)($row['paid_date'] ?? ''),
            'income_ref'  => (string)($row['income_ref'] ?? ''),
            'recorded_by' => $row['recorded_by'] ?? null,
        ];
    }
}

if (!$fine) {
    die('Fine not found.');
}

// Who recorded / served the fine.
$served_by = '';
if (!empty($fine['recorded_by'])) {
    try {
        $st = $db->prepare("SELECT username FROM users WHERE id = ?");
        $st->execute([(int)$fine['recorded_by']]);
        $served_by = (string)$st->fetchColumn();
    } catch (Throwable $e) {
        // Users table not ready.
    }
}

// ── Receipt format: 80mm thermal / A4 full page / plain-fax ─────────────────
$receipt_enabled = [
    '80mm' => sys_setting_get('receipt_enable_80mm', '1') === '1',
    'a4'   => sys_setting_get('receipt_enable_a4', '1') === '1',
    'fax'  => sys_setting_get('receipt_enable_fax', '0') === '1',
];
$allowed_formats = array_keys(array_filter($receipt_enabled));
if (!$allowed_formats) {
    $allowed_formats = ['80mm'];
}
$format_labels = ['80mm' => '80mm Thermal', 'a4' => 'A4 Full-Page', 'fax' => 'Plain / Fax'];
$default_format = sys_setting_get('receipt_default_format', '80mm');
$format = isset($_GET['format']) ? sanitize($_GET['format']) : $default_format;
if (!in_array($format, $allowed_formats, true)) {
    $format = in_array($default_format, $allowed_formats, true) ? $default_format : $allowed_formats[0];
}
$printer_hint = (string) sys_setting_get('receipt_printer_' . $format, '');

$school_settings = $db->query("SELECT * FROM school_settings LIMIT 1")->fetch(PDO::FETCH_ASSOC) ?: [];
$school_logo = '';
if (!empty($school_settings['school_logo']) && file_exists($school_settings['school_logo'])) {
    $school_logo = $school_settings['school_logo'];
}

$is_paid   = ($fine['status'] === 'paid');
$is_waived = ($fine['status'] === 'waived');
$title = $is_paid ? 'FINE PAYMENT RECEIPT' : ($is_waived ? 'FINE WAIVER NOTE' : 'FINE DEMAND NOTICE');
$status_label = $is_paid ? 'PAID' : ($is_waived ? 'WAIVED' : 'OUTSTANDING');
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Fine <?php echo htmlspecialchars($fine['ref']); ?></title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 12px; background: #fff; color: #000; }
        .receipt { margin: 0 auto; }
        .header { text-align: center; border-bottom: 2px dashed #000; padding-bottom: 10px; margin-bottom: 10px; }
        .school-logo { display: block; width: 60px; height: 60px; object-fit: contain; margin: 0 auto 5px; }
        .school-name { font-size: 16px; font-weight: bold; margin: 5px 0; }
        .school-info { font-size: 10px; margin: 2px 0; }
        .receipt-title { font-size: 14px; font-weight: bold; margin: 10px 0; text-align: center; text-decoration: underline; letter-spacing: .5px; }
        .info-row { display: flex; justify-content: space-between; gap: 10px; margin: 5px 0; font-size: 11px; }
        .info-label { font-weight: bold; }
        .info-row > span:last-child { text-align: right; word-break: break-word; }
        .divider { border-top: 1px dashed #000; margin: 10px 0; }
        .amount-section { margin: 15px 0; }
        .amount-row { display: flex; justify-content: space-between; margin: 8px 0; font-size: 12px; }
        .amount-row.total { font-weight: bold; font-size: 14px; border-top: 2px solid #000; border-bottom: 2px solid #000; padding: 8px 0; margin-top: 10px; }
        .status-stamp { text-align: center; font-weight: bold; font-size: 15px; letter-spacing: 3px; border: 2px solid #000; padding: 6px; margin: 12px 0; }
        .footer { text-align: center; margin-top: 15px; padding-top: 10px; border-top: 2px dashed #000; font-size: 10px; }
        .signature-section { margin-top: 20px; text-align: center; font-size: 11px; }
        .signature-line { border-top: 1px solid #000; width: 150px; margin: 30px auto 5px; }

        body.fmt-80mm { width: 80mm; font-family: 'Courier New', monospace; font-size: 12px; line-height: 1.4; }
        body.fmt-80mm .receipt { max-width: 80mm; }

        body.fmt-fax { max-width: 190mm; font-family: 'Courier New', monospace; font-size: 13px; line-height: 1.5; }
        body.fmt-fax .header { border-bottom: 2px solid #000; }

        body.fmt-a4 { max-width: 190mm; font-family: 'Segoe UI', Arial, sans-serif; font-size: 13px; line-height: 1.5; }
        body.fmt-a4 .header { border-bottom: 3px solid #111827; padding-bottom: 18px; margin-bottom: 22px; }
        body.fmt-a4 .school-logo { width: 84px; height: 84px; }
        body.fmt-a4 .school-name { font-size: 26px; }
        body.fmt-a4 .school-info { font-size: 12px; }
        body.fmt-a4 .receipt-title { font-size: 20px; text-decoration: none; letter-spacing: 2px; }
        body.fmt-a4 .info-row, body.fmt-a4 .amount-row { font-size: 13px; }
        body.fmt-a4 .amount-row.total { font-size: 16px; }
        body.fmt-a4 .divider { border-top: 1px solid #cbd5e1; }
        body.fmt-a4 .footer { border-top: 2px solid #111827; }

        .print-toolbar { position: fixed; top: 10px; right: 10px; display: flex; flex-direction: column; align-items: flex-end; gap: 8px; font-family: 'Segoe UI', Arial, sans-serif; z-index: 999; }
        .print-toolbar .tb-row { display: flex; gap: 8px; flex-wrap: wrap; justify-content: flex-end; }
        .print-toolbar button, .print-toolbar a { padding: 9px 16px; border: none; border-radius: 6px; cursor: pointer; font-size: 13px; text-decoration: none; background: #1976d2; color: #fff; }
        .print-toolbar button { background: #111827; }
        .print-toolbar a { background: #e5e7eb; color: #111827; }
        .print-toolbar .tb-hint { background: #f3f4f6; color: #374151; font-size: 12px; padding: 6px 10px; border-radius: 6px; max-width: 260px; text-align: right; }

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
                <a href="fines_receipt.php?kind=<?php echo urlencode($kind); ?>&amp;id=<?php echo $id; ?>&amp;format=<?php echo urlencode($f); ?>">
                    <?php echo htmlspecialchars($format_labels[$f] ?? $f); ?>
                </a>
            <?php endforeach; ?>
        </div>
        <?php if ($fine['status'] === 'unpaid'): ?>
        <div class="tb-row">
            <form method="POST" style="margin:0;" onsubmit="return confirm('Waive (forgive) this fine? No money will be recorded.');">
                <input type="hidden" name="action" value="waive_fine">
                <input type="hidden" name="kind" value="<?php echo htmlspecialchars($kind); ?>">
                <input type="hidden" name="id" value="<?php echo (int)$id; ?>">
                <button type="submit" style="background: #e65100;">Waive / Forgive Fine</button>
            </form>
        </div>
        <?php endif; ?>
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

        <div class="receipt-title"><?php echo $title; ?></div>

        <div class="info-row">
            <span class="info-label">Receipt No:</span>
            <span><?php echo htmlspecialchars($fine['ref']); ?></span>
        </div>
        <div class="info-row">
            <span class="info-label">Date:</span>
            <span><?php echo $fine['fine_date'] ? date('d/m/Y', strtotime($fine['fine_date'])) : date('d/m/Y'); ?></span>
        </div>
        <div class="info-row">
            <span class="info-label">Printed:</span>
            <span><?php echo date('d/m/Y h:i A'); ?></span>
        </div>

        <div class="divider"></div>

        <div class="info-row">
            <span class="info-label">Name:</span>
            <span><?php echo htmlspecialchars($fine['person_name']); ?></span>
        </div>
        <?php if ($fine['person_ref'] !== ''): ?>
        <div class="info-row">
            <span class="info-label">Adm / Ref No:</span>
            <span><?php echo htmlspecialchars($fine['person_ref']); ?></span>
        </div>
        <?php endif; ?>
        <div class="info-row">
            <span class="info-label">Fine Type:</span>
            <span><?php echo htmlspecialchars($fine['fine_type']); ?></span>
        </div>
        <?php if ($fine['description'] !== ''): ?>
        <div class="info-row">
            <span class="info-label">Reason:</span>
            <span><?php echo htmlspecialchars($fine['description']); ?></span>
        </div>
        <?php endif; ?>

        <div class="divider"></div>

        <div class="amount-section">
            <div class="amount-row total">
                <span>AMOUNT:</span>
                <span>KES <?php echo number_format($fine['amount'], 2); ?></span>
            </div>
        </div>

        <div class="status-stamp"><?php echo $status_label; ?></div>

        <?php if ($is_paid): ?>
        <div class="info-row">
            <span class="info-label">Paid On:</span>
            <span><?php echo $fine['paid_date'] ? date('d/m/Y', strtotime($fine['paid_date'])) : '-'; ?></span>
        </div>
        <?php if ($fine['income_ref'] !== ''): ?>
        <div class="info-row">
            <span class="info-label">Income Ref:</span>
            <span><?php echo htmlspecialchars($fine['income_ref']); ?></span>
        </div>
        <?php endif; ?>
        <?php endif; ?>

        <?php if ($served_by !== ''): ?>
        <div class="info-row">
            <span class="info-label">Served By:</span>
            <span><?php echo htmlspecialchars($served_by); ?></span>
        </div>
        <?php endif; ?>

        <div class="signature-section">
            <div class="signature-line"></div>
            <div>Authorized Signature</div>
        </div>

        <div class="footer">
            <?php if ($is_paid): ?>
            <div>Thank you. This fine has been settled.</div>
            <?php elseif ($is_waived): ?>
            <div>This fine has been waived.</div>
            <?php else: ?>
            <div>Please settle this fine at the Finance office.</div>
            <?php endif; ?>
            <div style="margin-top: 5px;">This is a computer-generated document</div>
        </div>
    </div>
</body>
</html>
