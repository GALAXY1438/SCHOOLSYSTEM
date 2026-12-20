<?php
/**
 * Payroll Management System — dashboard hub and monthly payroll run.
 *
 * Every payroll module is reached from here. The monthly run generates one
 * payslip entry per active staff member using the shared payroll engine.
 */
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';
require_once 'includes/payroll_core.php';

requireLogin();
requireRole('super_admin');

// Payroll is protected by the Settings → Security access gate.
require_once 'includes/payroll_access_check.php';

$db = (new Database())->connect();
payroll_bootstrap($db);

$message = '';
$message_type = '';

$school_settings = getSchoolSettings();
$school_name = (string)($school_settings['school_name'] ?? 'School');

/* --------------------------------------------------------------- actions */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $period = (string)($_POST['period'] ?? date('Y-m'));

    try {
        switch ($action) {
            case 'generate':
                [$start, $end] = payroll_month_bounds($period);
                $employees = payroll_employee_list($db, ['active_only' => true]);
                if (!$employees) {
                    throw new Exception("No active staff found. Add staff first.");
                }

                $insert = $db->prepare("
                    INSERT INTO payroll
                        (staff_id, user_id, period_start, period_end, basic_salary, allowances, deductions,
                         net_salary, gross_salary, taxable_pay, paye, statutory_total, loan_deduction,
                         other_deductions, overtime_pay, total_allowances, total_deductions,
                         attendance_days, overtime_hours, status, generated_by)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'pending',?)
                ");
                $itemIns = $db->prepare("INSERT INTO payroll_items (payroll_id, item_type, name, amount) VALUES (?,?,?,?)");
                $exists  = $db->prepare("SELECT id FROM payroll WHERE staff_id = ? AND period_start = ? LIMIT 1");

                $created = 0;
                $db->beginTransaction();
                foreach ($employees as $emp) {
                    $exists->execute([$emp['staff_id'], $start]);
                    if ($exists->fetchColumn()) { continue; }

                    $att = payroll_attendance_summary($db, (int)$emp['staff_id'], $start, $end);
                    $calc = payroll_compute($db, $emp, ['attendance' => ['overtime' => $att['overtime']]]);

                    $insert->execute([
                        $emp['staff_id'], $emp['user_id'], $start, $end,
                        $calc['basic'], $calc['total_allowances'], $calc['total_deductions'], $calc['net'],
                        $calc['gross'], $calc['taxable'], $calc['paye'], $calc['statutory_total'],
                        $calc['loan_deduction'], $calc['other_total'], $calc['overtime_pay'],
                        $calc['total_allowances'], $calc['total_deductions'],
                        $att['days'], $calc['overtime_hours'],
                        $_SESSION['user_id'] ?? null,
                    ]);
                    $pid = (int)$db->lastInsertId();
                    foreach ($calc['items'] as $it) {
                        $itemIns->execute([$pid, $it['type'], $it['name'], $it['amount']]);
                    }
                    $created++;
                }
                $db->commit();

                $_SESSION['payroll_flash'] = $created
                    ? "Generated $created payslip" . ($created === 1 ? '' : 's') . " for " . date('F Y', strtotime($start)) . "."
                    : "All active staff already have payroll for " . date('F Y', strtotime($start)) . ".";
                header("Location: payroll?period=" . urlencode($period));
                exit;

            case 'update':
                $id = (int)($_POST['payroll_id'] ?? 0);
                $allowances = (float)($_POST['allowances'] ?? 0);
                $deductions = (float)($_POST['deductions'] ?? 0);
                $status = ($_POST['status'] ?? 'pending') === 'paid' ? 'paid' : 'pending';
                $method = trim(strip_tags((string)($_POST['payment_method'] ?? '')));
                $notes  = trim(strip_tags((string)($_POST['notes'] ?? '')));

                $stmt = $db->prepare("SELECT basic_salary, gross_salary, status FROM payroll WHERE id = ?");
                $stmt->execute([$id]);
                $cur = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!$cur) { throw new Exception("Payroll entry not found."); }

                $gross = (float)$cur['gross_salary'] > 0 ? (float)$cur['gross_salary'] : (float)$cur['basic_salary'];
                $net = $gross + 0 - $deductions; // allowances already inside gross apart from adjustments
                $net = (float)$cur['basic_salary'] + $allowances - $deductions;

                $stmt = $db->prepare("
                    UPDATE payroll
                       SET allowances = ?, deductions = ?, net_salary = ?, total_allowances = ?,
                           total_deductions = ?, status = ?, payment_method = ?,
                           payment_date = CASE WHEN ? = 'paid' THEN CURRENT_DATE ELSE payment_date END,
                           notes = ?, updated_at = CURRENT_TIMESTAMP
                     WHERE id = ?
                ");
                $stmt->execute([$allowances, $deductions, $net, $allowances, $deductions, $status, $method, $status, $notes, $id]);

                if ($status === 'paid' && ($cur['status'] ?? '') !== 'paid') {
                    payroll_apply_loan_repayments($db, (int)$db->query("SELECT staff_id FROM payroll WHERE id = " . $id)->fetchColumn());
                }

                $_SESSION['payroll_flash'] = "Payroll entry updated.";
                header("Location: payroll?period=" . urlencode($period));
                exit;

            case 'mark_paid':
                $id = (int)($_POST['payroll_id'] ?? 0);
                $stmt = $db->prepare("SELECT staff_id, status, net_salary, payment_method FROM payroll WHERE id = ?");
                $stmt->execute([$id]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!$row) { throw new Exception("Payroll entry not found."); }

                $db->prepare("UPDATE payroll SET status = 'paid', payment_date = CURRENT_DATE, updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$id]);

                // Record the payment and reduce any outstanding loans once.
                $db->prepare("INSERT INTO payroll_payments (payroll_id, staff_id, amount, method, paid_date, status) VALUES (?,?,?,?,CURRENT_DATE,'paid')")
                   ->execute([$id, $row['staff_id'], $row['net_salary'], $row['payment_method'] ?: 'bank']);
                if (($row['status'] ?? '') !== 'paid') {
                    payroll_apply_loan_repayments($db, (int)$row['staff_id']);
                }

                $_SESSION['payroll_flash'] = "Payslip marked as paid.";
                header("Location: payroll?period=" . urlencode($period));
                exit;

            case 'delete':
                $id = (int)($_POST['payroll_id'] ?? 0);
                $db->prepare("DELETE FROM payroll_items WHERE payroll_id = ?")->execute([$id]);
                $db->prepare("DELETE FROM payroll WHERE id = ?")->execute([$id]);
                $_SESSION['payroll_flash'] = "Payroll entry deleted.";
                header("Location: payroll?period=" . urlencode($period));
                exit;

            case 'email':
            case 'sms':
                $all = ($_POST['send_all'] ?? '') === '1';
                $ids = [];
                if ($all) {
                    [$start] = payroll_month_bounds($period);
                    $stmt = $db->prepare("SELECT id FROM payroll WHERE period_start = ? ORDER BY id");
                    $stmt->execute([$start]);
                    $ids = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
                } else {
                    $id = (int)($_POST['payroll_id'] ?? 0);
                    if ($id > 0) { $ids = [$id]; }
                }
                if (!$ids) { throw new Exception("No payroll entries to send."); }

                $sent = 0; $failed = 0; $errors = [];
                if ($action === 'email') {
                    require_once 'includes/email_helper.php';
                    foreach ($ids as $id) {
                        $row = payroll_payslip_data($db, $id);
                        if (!$row || empty($row['email'])) { $failed++; continue; }
                        $result = sendEmail($db, $row['email'],
                            'Payslip - ' . date('F Y', strtotime($row['period_start'])),
                            payroll_payslip_email($row, $school_name));
                        if (!empty($result['success'])) {
                            $sent++;
                            $db->prepare("UPDATE payroll SET email_sent_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$id]);
                        } else {
                            $failed++;
                            $errors[] = ($row['full_name'] ?: 'Staff') . ': ' . ($result['message'] ?? 'send failed');
                        }
                    }
                    $label = 'email';
                } else {
                    require_once 'includes/sms_helper.php';
                    require_once 'includes/sms_credit_functions.php';
                    $settings = $db->query("SELECT * FROM api_settings WHERE api_type = 'sms' LIMIT 1")->fetch(PDO::FETCH_ASSOC) ?: [];
                    $gateway = sms_gateway($settings);
                    foreach ($ids as $id) {
                        $row = payroll_payslip_data($db, $id);
                        if (!$row || empty($row['phone'])) { $failed++; continue; }
                        $phone = BlessedTextsSMS::formatPhoneNumber((string)$row['phone']);
                        $body = 'PAYSLIP ' . date('M Y', strtotime($row['period_start'])) . ': Net '
                              . payroll_fmt($row['net_salary']) . ' (ID ' . $row['code'] . '). - ' . $school_name;
                        $result = $gateway->sendSMS($phone, $body);
                        payroll_log_sms($db, $row, $phone, $body, $result);
                        if (!empty($result['success'])) {
                            if (sms_delivery_mode($settings) === 'system') { deductSchoolSMSCredit($db); }
                            $sent++;
                            $db->prepare("UPDATE payroll SET sms_sent_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$id]);
                        } else {
                            $failed++;
                            $errors[] = ($row['full_name'] ?: 'Staff') . ': ' . ($result['error'] ?? 'send failed');
                        }
                    }
                    $label = 'SMS';
                }
                $note = "$sent payslip $label message" . ($sent === 1 ? '' : 's') . " sent";
                if ($failed) { $note .= ", $failed skipped (missing contact or delivery failed)"; }
                $note .= '.';
                if ($errors) { $note .= ' ' . implode(' | ', array_slice($errors, 0, 3)); }
                $_SESSION['payroll_flash'] = $note;
                $_SESSION['payroll_flash_type'] = $sent > 0 ? 'success' : 'error';
                header("Location: payroll?period=" . urlencode($period));
                exit;
        }
    } catch (Exception $e) {
        if ($db->inTransaction()) { $db->rollBack(); }
        $message = $e->getMessage();
        $message_type = 'error';
    } catch (Throwable $e) {
        if ($db->inTransaction()) { $db->rollBack(); }
        $message = 'Unexpected error: ' . $e->getMessage();
        $message_type = 'error';
    }
}

if ($message === '' && !empty($_SESSION['payroll_flash'])) {
    $message = $_SESSION['payroll_flash'];
    $message_type = $_SESSION['payroll_flash_type'] ?? 'success';
    unset($_SESSION['payroll_flash'], $_SESSION['payroll_flash_type']);
}

/* ------------------------------------------------------------------ data */
$period = (string)($_GET['period'] ?? date('Y-m'));
if (!preg_match('/^\d{4}-\d{2}$/', $period)) { $period = date('Y-m'); }
[$period_start, $period_end] = payroll_month_bounds($period);

$entries = [];
$stats = ['total' => 0, 'pending' => 0, 'paid' => 0, 'gross' => 0.0, 'net' => 0.0, 'statutory' => 0.0, 'paid_amount' => 0.0];
try {
    $stmt = $db->prepare("
        SELECT p.*, s.staff_id AS code, s.department, s.\"position\" AS position,
               u.full_name, u.email, u.phone
        FROM payroll p
        JOIN staff s ON s.id = p.staff_id
        JOIN users u ON u.id = s.user_id
        WHERE p.period_start = ?
        ORDER BY u.full_name
    ");
    $stmt->execute([$period_start]);
    $entries = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($entries as $e) {
        $stats['total']++;
        $stats['gross'] += (float)$e['gross_salary'];
        $stats['net'] += (float)$e['net_salary'];
        $stats['statutory'] += (float)$e['statutory_total'] + (float)$e['paye'];
        if ($e['status'] === 'paid') { $stats['paid']++; $stats['paid_amount'] += (float)$e['net_salary']; }
        else { $stats['pending']++; }
    }
} catch (Throwable $e) { $entries = []; }

$staff_total = 0;
try { $staff_total = (int)$db->query("SELECT COUNT(*) FROM staff")->fetchColumn(); } catch (Throwable $e) {}

$has_email_config = false;
$has_sms_config  = false;
try {
    $has_email_config = (bool)$db->query("SELECT COUNT(*) FROM api_settings WHERE api_type = 'email' AND is_active = 1")->fetchColumn();
    $has_sms_config   = (bool)$db->query("SELECT COUNT(*) FROM api_settings WHERE api_type = 'sms' AND is_active = 1")->fetchColumn();
} catch (Throwable $e) {}

/* ------------------------------------------------------ small helpers */
if (!function_exists('payroll_payslip_email')) {
    function payroll_payslip_email(array $row, string $school): string
    {
        return '<p>Hello ' . htmlspecialchars((string)$row['full_name']) . ',</p>'
            . '<p>Your payslip for <strong>' . htmlspecialchars(date('F Y', strtotime($row['period_start']))) . '</strong> is ready.</p>'
            . '<table cellpadding="6" style="border-collapse:collapse;font-family:Arial,sans-serif;font-size:14px;">'
            . '<tr><td>Staff ID</td><td><strong>' . htmlspecialchars((string)$row['code']) . '</strong></td></tr>'
            . '<tr><td>Basic salary</td><td>' . payroll_fmt($row['basic_salary']) . '</td></tr>'
            . '<tr><td>Gross pay</td><td>' . payroll_fmt($row['gross_salary']) . '</td></tr>'
            . '<tr><td>PAYE</td><td>' . payroll_fmt($row['paye']) . '</td></tr>'
            . '<tr><td>Total deductions</td><td>' . payroll_fmt($row['total_deductions']) . '</td></tr>'
            . '<tr><td>Net pay</td><td><strong>' . payroll_fmt($row['net_salary']) . '</strong></td></tr>'
            . '</table><p>' . htmlspecialchars($school) . '</p>';
    }
}

if (!function_exists('payroll_apply_loan_repayments')) {
    function payroll_apply_loan_repayments($db, int $staff_id): void
    {
        foreach (payroll_active_loans($db, $staff_id) as $ln) {
            $due = min((float)$ln['monthly_deduction'], (float)$ln['balance']);
            if ($due <= 0) { continue; }
            $balance = (float)$ln['balance'] - $due;
            $status = $balance <= 0 ? 'cleared' : 'active';
            $db->prepare("UPDATE payroll_loans SET balance = ?, status = ? WHERE id = ?")->execute([$balance, $status, $ln['id']]);
        }
    }
}

if (!function_exists('payroll_log_sms')) {
    function payroll_log_sms($db, array $row, string $phone, string $msg, array $result): void
    {
        try {
            $ok = !empty($result['success']);
            $db->prepare("
                INSERT INTO sms_logs
                    (recipient_type, recipients_count, recipient_id, phone_number, message,
                     message_type, status, sent_at, cost, sms_id, error_message, created_at)
                VALUES ('staff', 1, ?, ?, ?, 'payroll', ?, CURRENT_TIMESTAMP, ?, ?, ?, CURRENT_TIMESTAMP)
            ")->execute([
                (int)$row['user_id'], $phone, $msg, $ok ? 'sent' : 'failed',
                $ok ? ($result['cost'] ?? 0) : 0,
                $ok ? ($result['message_id'] ?? '') : null,
                $ok ? null : ($result['error'] ?? 'Unknown error'),
            ]);
        } catch (Throwable $e) { /* logging must not break the action */ }
    }
}

$page_title = "Payroll";
include 'includes/header.php';
require_once 'includes/payroll_nav.php';
?>
<style>
body .card { background: var(--mono-surface) !important; border: 1px solid var(--mono-border) !important; border-radius: 10px !important; box-shadow: none !important; margin-bottom: 12px !important; }
.card-header { padding: 12px 14px; border-bottom: 1px solid var(--mono-border); display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; }
.card-title { font-size: 14px; font-weight: 600; color: var(--mono-text); margin: 0; }
.card-sub { font-size: 11.5px; color: var(--mono-muted); }
.page-head { margin-bottom: 12px; }
.page-head h2 { margin: 0 0 3px; font-size: 20px; font-weight: 600; color: var(--mono-text); }
.page-head p { margin: 0; font-size: 12.5px; color: var(--mono-muted); }
.kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 10px; margin-bottom: 14px; }
.kpi { padding: 12px 14px; background: var(--mono-surface); border: 1px solid var(--mono-border); border-radius: 10px; }
.kpi b { display: block; font-size: 19px; font-weight: 600; color: var(--mono-text); line-height: 1.25; }
.kpi span { font-size: 10px; font-weight: 600; letter-spacing: .4px; text-transform: uppercase; color: var(--mono-muted); }
.table-container { overflow-x: auto; }
body .data-table { width: 100%; border-collapse: collapse; }
body .data-table th { background: var(--mono-surface-2) !important; padding: 8px 12px; text-align: left; font-weight: 600; font-size: 10.5px; letter-spacing: .4px; text-transform: uppercase; color: var(--mono-muted) !important; border-bottom: 1px solid var(--mono-border) !important; }
body .data-table td { padding: 8px 12px; border-bottom: 1px solid var(--mono-border) !important; font-size: 12.5px; color: var(--mono-text); vertical-align: middle; }
body .data-table tbody tr:hover { background: var(--mono-hover) !important; }
body .data-table td[colspan] { text-align: center; color: var(--mono-muted) !important; padding: 22px 12px; }
body .data-table td.num, body .data-table th.num { text-align: right; font-variant-numeric: tabular-nums; }
body .badge { display: inline-block; padding: 1px 8px; border-radius: 999px; font-size: 10px; font-weight: 600; letter-spacing: .4px; text-transform: uppercase; background: transparent !important; color: var(--mono-text-2) !important; border: 1px solid var(--mono-border) !important; }
body .badge.is-paid { color: var(--mono-text) !important; border-color: var(--mono-border-strong) !important; }
body .badge.is-pending { border-style: dashed !important; }
body .mbtn { height: 30px; padding: 0 12px; display: inline-flex; align-items: center; justify-content: center; gap: 6px; font-family: inherit; font-size: 12px; font-weight: 500; border-radius: 6px; background: transparent; color: var(--mono-text); border: 1px solid var(--mono-border-strong); cursor: pointer; text-decoration: none; }
body .mbtn:hover { background: var(--mono-hover); }
body .mbtn .mi { font-size: 16px; }
body .mbtn.primary { background: var(--mono-solid) !important; color: var(--mono-on-solid) !important; border-color: var(--mono-solid) !important; }
body .mbtn.ghost { border-color: var(--mono-border) !important; }
body .mbtn:disabled { opacity: .45; cursor: not-allowed; }
body .action-btn { height: 28px; min-width: 28px; padding: 0 8px; display: inline-flex; align-items: center; justify-content: center; gap: 4px; border: 1px solid var(--mono-border) !important; border-radius: 6px; background: var(--mono-surface) !important; color: var(--mono-text-2) !important; margin-right: 4px; cursor: pointer; font-family: inherit; font-size: 11.5px; text-decoration: none; }
body .action-btn:hover { background: var(--mono-hover) !important; color: var(--mono-text) !important; border-color: var(--mono-border-strong) !important; }
body .action-btn .mi { font-size: 16px; }
.pay-toolbar { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.pay-toolbar input[type="month"] { height: 30px; padding: 0 10px; border: 1px solid var(--mono-border); border-radius: 6px; background: var(--mono-surface); color: var(--mono-text); font-family: inherit; font-size: 12px; }
.alert { padding: 10px 12px; border-radius: 8px; margin-bottom: 12px; display: flex; align-items: center; gap: 8px; font-size: 12.5px; background: var(--mono-surface-2) !important; color: var(--mono-text) !important; border: 1px solid var(--mono-border) !important; border-left: 3px solid var(--mono-border-strong) !important; }
.alert .mi { font-size: 16px; }
.modal { display: none; position: fixed; inset: 0; background: rgba(0,0,0,.45); z-index: 1000; align-items: center; justify-content: center; padding: 16px; }
.modal.show { display: flex; }
body .modal-content { background: var(--mono-surface) !important; border: 1px solid var(--mono-border) !important; border-radius: 10px !important; box-shadow: var(--mono-shadow); width: 92%; max-width: 460px; max-height: 90vh; overflow-y: auto; padding: 0 !important; }
.modal-header { padding: 12px 14px; border-bottom: 1px solid var(--mono-border); display: flex; justify-content: space-between; align-items: center; }
.modal-title { font-size: 14px; font-weight: 600; color: var(--mono-text); margin: 0; }
.modal-body { padding: 14px; }
.modal-footer { padding: 10px 14px; border-top: 1px solid var(--mono-border); display: flex; justify-content: flex-end; gap: 8px; }
.close-btn { display: flex; align-items: center; justify-content: center; width: 26px; height: 26px; padding: 0; background: none; border: none; border-radius: 6px; color: var(--mono-text-2); cursor: pointer; }
.close-btn:hover { background: var(--mono-hover); }
.form-group { margin-bottom: 10px; }
.form-group label { display: block; margin-bottom: 4px; font-weight: 600; font-size: 10.5px; letter-spacing: .4px; text-transform: uppercase; color: var(--mono-muted); }
.form-group input, .form-group select, .form-group textarea { width: 100%; height: 34px; padding: 0 10px; border: 1px solid var(--mono-border); border-radius: 6px; font-family: inherit; font-size: 12.5px; background: var(--mono-surface); color: var(--mono-text); box-sizing: border-box; }
.form-group textarea { height: auto; min-height: 58px; padding: 8px 10px; resize: vertical; }
.form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 0 12px; }
.pay-net { margin-top: 4px; padding: 8px 10px; border: 1px dashed var(--mono-border); border-radius: 6px; font-size: 12.5px; display: flex; justify-content: space-between; }
@media (max-width: 620px) { .form-row { grid-template-columns: 1fr; } }
</style>

<?php if ($message): ?>
<div class="alert">
    <span class="mi <?php echo 'mi-' . ($message_type === 'success' ? 'check_circle' : 'error'); ?>"></span>
    <span><?php echo htmlspecialchars($message); ?></span>
</div>
<?php endif; ?>

<?php payroll_render_nav('payroll'); ?>

<div class="page-head">
    <h2>Payroll Dashboard</h2>
    <p>Salary runs for <?php echo htmlspecialchars(date('F Y', strtotime($period_start))); ?> &middot; <?php echo $staff_total; ?> staff on record</p>
</div>

<div class="kpis">
    <div class="kpi"><b><?php echo $stats['total']; ?></b><span>Payslips this month</span></div>
    <div class="kpi"><b><?php echo payroll_currency($stats['gross']); ?></b><span>Gross pay</span></div>
    <div class="kpi"><b><?php echo payroll_currency($stats['statutory']); ?></b><span>PAYE &amp; statutory</span></div>
    <div class="kpi"><b><?php echo payroll_currency($stats['net']); ?></b><span>Net payable</span></div>
    <div class="kpi"><b><?php echo $stats['paid']; ?> / <?php echo $stats['pending']; ?></b><span>Paid / pending</span></div>
</div>

<div class="card">
    <div class="card-header">
        <div>
            <h3 class="card-title">Monthly payroll run</h3>
            <p class="card-sub">Generate payslips from active staff salary structures</p>
        </div>
        <form method="GET" class="pay-toolbar">
            <input type="month" name="period" value="<?php echo htmlspecialchars($period); ?>" onchange="this.form.submit()">
        </form>
        <div class="pay-toolbar">
            <form method="POST" onsubmit="return confirm('Generate payroll for all active staff for this period?');">
                <input type="hidden" name="action" value="generate">
                <input type="hidden" name="period" value="<?php echo htmlspecialchars($period); ?>">
                <button type="submit" class="mbtn primary"><span class="mi mi-add"></span> Generate payroll</button>
            </form>
            <?php if ($stats['total'] > 0): ?>
            <form method="POST" onsubmit="return confirm('Email every payslip for this period?');">
                <input type="hidden" name="action" value="email">
                <input type="hidden" name="period" value="<?php echo htmlspecialchars($period); ?>">
                <input type="hidden" name="send_all" value="1">
                <button type="submit" class="mbtn" <?php echo $has_email_config ? '' : 'disabled'; ?>><span class="mi mi-email"></span> Email all</button>
            </form>
            <form method="POST" onsubmit="return confirm('Send every payslip by SMS for this period?');">
                <input type="hidden" name="action" value="sms">
                <input type="hidden" name="period" value="<?php echo htmlspecialchars($period); ?>">
                <input type="hidden" name="send_all" value="1">
                <button type="submit" class="mbtn" <?php echo $has_sms_config ? '' : 'disabled'; ?>><span class="mi mi-sms"></span> SMS all</button>
            </form>
            <?php endif; ?>
        </div>
    </div>
    <div class="table-container">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Staff ID</th>
                    <th>Name</th>
                    <th>Department</th>
                    <th class="num">Basic</th>
                    <th class="num">Gross</th>
                    <th class="num">PAYE</th>
                    <th class="num">Deductions</th>
                    <th class="num">Net pay</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($entries)): ?>
                <tr><td colspan="10">No payroll for this period yet. Use “Generate payroll” to create payslips from staff records.</td></tr>
                <?php endif; ?>
                <?php foreach ($entries as $e): ?>
                <tr>
                    <td><strong><?php echo htmlspecialchars($e['code']); ?></strong></td>
                    <td><?php echo htmlspecialchars($e['full_name']); ?></td>
                    <td><?php echo htmlspecialchars($e['department'] ?: '-'); ?></td>
                    <td class="num"><?php echo payroll_fmt($e['basic_salary']); ?></td>
                    <td class="num"><?php echo payroll_fmt($e['gross_salary']); ?></td>
                    <td class="num"><?php echo payroll_fmt($e['paye']); ?></td>
                    <td class="num"><?php echo payroll_fmt($e['total_deductions']); ?></td>
                    <td class="num"><strong><?php echo payroll_fmt($e['net_salary']); ?></strong></td>
                    <td><span class="badge <?php echo $e['status'] === 'paid' ? 'is-paid' : 'is-pending'; ?>"><?php echo htmlspecialchars(ucfirst($e['status'])); ?></span></td>
                    <td>
                        <a class="action-btn" title="View payslip" href="payroll_payslips?view=<?php echo (int)$e['id']; ?>"><span class="mi mi-description"></span></a>
                        <button type="button" class="action-btn" title="Edit"
                                data-pay='<?php echo htmlspecialchars(json_encode([
                                    'id' => (int)$e['id'],
                                    'name' => $e['full_name'],
                                    'basic' => (float)$e['basic_salary'],
                                    'allowances' => (float)$e['total_allowances'],
                                    'deductions' => (float)$e['total_deductions'],
                                    'status' => $e['status'],
                                    'method' => $e['payment_method'],
                                    'notes' => $e['notes'],
                                ]), ENT_QUOTES); ?>'
                                onclick="editPayroll(this)"><span class="mi mi-edit"></span></button>
                        <?php if ($e['status'] !== 'paid'): ?>
                        <button type="button" class="action-btn" title="Mark paid" onclick="submitPayroll('mark_paid', <?php echo (int)$e['id']; ?>)"><span class="mi mi-check_circle"></span></button>
                        <?php endif; ?>
                        <button type="button" class="action-btn" title="Email payslip" <?php echo (empty($e['email']) || !$has_email_config) ? 'disabled' : ''; ?> onclick="submitPayroll('email', <?php echo (int)$e['id']; ?>)"><span class="mi mi-email"></span></button>
                        <button type="button" class="action-btn" title="SMS payslip" <?php echo (empty($e['phone']) || !$has_sms_config) ? 'disabled' : ''; ?> onclick="submitPayroll('sms', <?php echo (int)$e['id']; ?>)"><span class="mi mi-sms"></span></button>
                        <button type="button" class="action-btn" title="Delete" data-name="<?php echo htmlspecialchars($e['full_name']); ?>" onclick="confirmPayrollDelete(<?php echo (int)$e['id']; ?>, this)"><span class="mi mi-delete"></span></button>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div id="payrollEditModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title">Edit payslip — <span id="peName"></span></h3>
            <button type="button" class="close-btn" onclick="closeModal('payrollEditModal')"><span class="mi mi-close"></span></button>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="period" value="<?php echo htmlspecialchars($period); ?>">
            <input type="hidden" name="payroll_id" id="peId">
            <div class="modal-body">
                <div class="form-row">
                    <div class="form-group">
                        <label>Basic salary</label>
                        <input type="text" id="peBasic" value="0.00" readonly style="background: var(--mono-surface-2);">
                    </div>
                    <div class="form-group">
                        <label>Status</label>
                        <select name="status" id="peStatus">
                            <option value="pending">Pending</option>
                            <option value="paid">Paid</option>
                        </select>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group"><label>Allowances</label><input type="number" name="allowances" id="peAllowances" step="0.01" min="0" value="0"></div>
                    <div class="form-group"><label>Deductions</label><input type="number" name="deductions" id="peDeductions" step="0.01" min="0" value="0"></div>
                </div>
                <div class="form-group"><label>Payment method</label><input type="text" name="payment_method" id="peMethod" maxlength="50" placeholder="e.g. Bank transfer, M-Pesa"></div>
                <div class="form-group"><label>Notes</label><textarea name="notes" id="peNotes" rows="2"></textarea></div>
                <div class="pay-net"><span>Net pay</span><b id="peNet">0.00</b></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="mbtn ghost" onclick="closeModal('payrollEditModal')">Cancel</button>
                <button type="submit" class="mbtn primary">Save</button>
            </div>
        </form>
    </div>
</div>

<form method="POST" id="payrollActionForm" style="display:none;">
    <input type="hidden" name="action" id="paAction">
    <input type="hidden" name="period" value="<?php echo htmlspecialchars($period); ?>">
    <input type="hidden" name="payroll_id" id="paId">
</form>

<script>
function openModal(id){ document.getElementById(id).classList.add('show'); }
function closeModal(id){ document.getElementById(id).classList.remove('show'); }
function editPayroll(btn){
    var d = JSON.parse(btn.getAttribute('data-pay'));
    document.getElementById('peId').value = d.id;
    document.getElementById('peName').textContent = d.name || '';
    document.getElementById('peBasic').value = Number(d.basic).toFixed(2);
    document.getElementById('peAllowances').value = Number(d.allowances).toFixed(2);
    document.getElementById('peDeductions').value = Number(d.deductions).toFixed(2);
    document.getElementById('peStatus').value = d.status === 'paid' ? 'paid' : 'pending';
    document.getElementById('peMethod').value = d.method || '';
    document.getElementById('peNotes').value = d.notes || '';
    recalcNet();
    openModal('payrollEditModal');
}
function recalcNet(){
    var basic = parseFloat(document.getElementById('peBasic').value) || 0;
    var allow = parseFloat(document.getElementById('peAllowances').value) || 0;
    var ded = parseFloat(document.getElementById('peDeductions').value) || 0;
    document.getElementById('peNet').textContent = (basic + allow - ded).toFixed(2);
}
document.getElementById('peAllowances').addEventListener('input', recalcNet);
document.getElementById('peDeductions').addEventListener('input', recalcNet);
function submitPayroll(action, id){
    document.getElementById('paAction').value = action;
    document.getElementById('paId').value = id;
    document.getElementById('payrollActionForm').submit();
}
function confirmPayrollDelete(id, btn){
    var name = btn ? btn.getAttribute('data-name') : 'this entry';
    if (confirm('Delete the payroll entry for ' + name + '?')) { submitPayroll('delete', id); }
}
document.addEventListener('click', function(e){ if (e.target.classList.contains('modal')) { e.target.classList.remove('show'); } });
</script>

<?php include 'includes/footer.php'; ?>
