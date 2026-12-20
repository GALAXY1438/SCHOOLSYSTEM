<?php
/**
 * Payroll — Payslips (Module 5)
 *
 * Generate, view, print/PDF and deliver employee payslips.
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

$school = getSchoolSettings();
$school_name = (string)($school['school_name'] ?? 'School');

/* -------------------------------------- direct payslip output (no chrome) */
$period = (string)($_GET['period'] ?? date('Y-m'));
if (!preg_match('/^\d{4}-\d{2}$/', $period)) { $period = date('Y-m'); }
[$start, $end] = payroll_month_bounds($period);

if (isset($_GET['view'])) {
    $row = payroll_payslip_data($db, (int)$_GET['view']);
    if ($row) {
        echo payroll_render_payslip($row, $school);
    } else {
        http_response_code(404);
        echo 'Payslip not found.';
    }
    exit;
}

if (($_GET['print'] ?? '') === 'all') {
    $stmt = $db->prepare("SELECT id FROM payroll WHERE period_start = ? ORDER BY id");
    $stmt->execute([$start]);
    $ids = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    $docs = [];
    foreach ($ids as $id) {
        $row = payroll_payslip_data($db, $id);
        if ($row) { $docs[] = $row; }
    }
    echo payroll_render_payslips($docs, $school, 'Payslips ' . date('F Y', strtotime($start)));
    exit;
}

/* --------------------------------------------------------------- actions */
$message = '';
$message_type = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        $all = ($_POST['send_all'] ?? '') === '1';
        $ids = [];
        if ($all) {
            $stmt = $db->prepare("SELECT id FROM payroll WHERE period_start = ? ORDER BY id");
            $stmt->execute([$start]);
            $ids = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        } else {
            $id = (int)($_POST['payroll_id'] ?? 0);
            if ($id > 0) { $ids = [$id]; }
        }
        if (!$ids) { throw new Exception('No payslips selected.'); }

        if ($action === 'email' || $action === 'sms') {
            $res = payroll_send_payslips($db, $ids, $action, $school_name);
            $label = $action === 'email' ? 'email' : 'SMS';
            $note = $res['sent'] . " payslip $label message" . ($res['sent'] === 1 ? '' : 's') . ' sent';
            if ($res['failed']) { $note .= ', ' . $res['failed'] . ' skipped'; }
            if ($res['errors']) { $note .= '. ' . implode(' | ', array_slice($res['errors'], 0, 3)); }
            $_SESSION['payroll_flash'] = $note;
            $_SESSION['payroll_flash_type'] = $res['sent'] > 0 ? 'success' : 'error';
        }
        header('Location: payroll_payslips?period=' . urlencode($period));
        exit;
    } catch (Throwable $e) {
        $message = $e->getMessage();
        $message_type = 'error';
    }
}

[$message, $message_type] = payroll_pull_flash($message, $message_type);

/* ------------------------------------------------------------------ data */
$entries = [];
try {
    $stmt = $db->prepare("
        SELECT p.*, s.staff_id AS code, s.department, u.full_name, u.email, u.phone
        FROM payroll p
        JOIN staff s ON s.id = p.staff_id
        JOIN users u ON u.id = s.user_id
        WHERE p.period_start = ?
        ORDER BY u.full_name
    ");
    $stmt->execute([$start]);
    $entries = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) { $entries = []; }

$has_email_config = false;
$has_sms_config  = false;
try {
    $has_email_config = (bool)$db->query("SELECT COUNT(*) FROM api_settings WHERE api_type = 'email' AND is_active = 1")->fetchColumn();
    $has_sms_config   = (bool)$db->query("SELECT COUNT(*) FROM api_settings WHERE api_type = 'sms' AND is_active = 1")->fetchColumn();
} catch (Throwable $e) {}

$page_title = 'Payroll — Payslips';
include 'includes/header.php';
require_once 'includes/payroll_nav.php';
payroll_admin_css();
payroll_alert($message, $message_type);
payroll_render_nav('payroll_payslips');
?>
<div class="page-head">
    <h2>Payslip Management</h2>
    <p>Payslips for <?php echo htmlspecialchars(date('F Y', strtotime($start))); ?> — view, print, save as PDF or deliver</p>
</div>

<div class="card">
    <div class="card-header">
        <div><h3 class="card-title">Payslips</h3><p class="card-sub"><?php echo count($entries); ?> payslip<?php echo count($entries) === 1 ? '' : 's'; ?> for this period</p></div>
        <form method="GET" class="pay-toolbar">
            <input type="month" name="period" value="<?php echo htmlspecialchars($period); ?>" onchange="this.form.submit()">
        </form>
        <div class="pay-toolbar">
            <a class="mbtn" href="payroll?period=<?php echo urlencode($period); ?>"><span class="mi mi-add"></span> Run payroll</a>
            <?php if (!empty($entries)): ?>
            <a class="mbtn" target="_blank" href="payroll_payslips?period=<?php echo urlencode($period); ?>&print=all"><span class="mi mi-print"></span> Print all</a>
            <form method="POST" onsubmit="return confirm('Email every payslip for this period?');">
                <input type="hidden" name="action" value="email">
                <input type="hidden" name="send_all" value="1">
                <button type="submit" class="mbtn" <?php echo $has_email_config ? '' : 'disabled'; ?>><span class="mi mi-email"></span> Email all</button>
            </form>
            <form method="POST" onsubmit="return confirm('Send every payslip by SMS for this period?');">
                <input type="hidden" name="action" value="sms">
                <input type="hidden" name="send_all" value="1">
                <button type="submit" class="mbtn" <?php echo $has_sms_config ? '' : 'disabled'; ?>><span class="mi mi-sms"></span> SMS all</button>
            </form>
            <?php endif; ?>
        </div>
    </div>
    <div class="table-container">
        <table class="data-table">
            <thead>
                <tr><th>Staff ID</th><th>Name</th><th>Department</th><th class="num">Gross</th><th class="num">Deductions</th>
                    <th class="num">Net pay</th><th>Status</th><th>Actions</th></tr>
            </thead>
            <tbody>
                <?php if (empty($entries)): ?>
                <tr><td colspan="8">No payslips for this period. Generate payroll first from the dashboard.</td></tr>
                <?php endif; ?>
                <?php foreach ($entries as $e): ?>
                <tr>
                    <td><strong><?php echo htmlspecialchars((string)$e['code']); ?></strong></td>
                    <td><?php echo htmlspecialchars((string)$e['full_name']); ?></td>
                    <td><?php echo htmlspecialchars((string)($e['department'] ?: '-')); ?></td>
                    <td class="num"><?php echo payroll_fmt($e['gross_salary']); ?></td>
                    <td class="num"><?php echo payroll_fmt($e['total_deductions']); ?></td>
                    <td class="num"><strong><?php echo payroll_fmt($e['net_salary']); ?></strong></td>
                    <td><span class="badge <?php echo $e['status'] === 'paid' ? 'is-paid' : 'is-pending'; ?>"><?php echo htmlspecialchars(ucfirst((string)$e['status'])); ?></span></td>
                    <td>
                        <a class="action-btn" title="View payslip" target="_blank" href="payroll_payslips?view=<?php echo (int)$e['id']; ?>"><span class="mi mi-description"></span></a>
                        <a class="action-btn" title="Print / Save as PDF" target="_blank" href="payroll_payslips?view=<?php echo (int)$e['id']; ?>&print=1"><span class="mi mi-print"></span></a>
                        <button type="button" class="action-btn" title="Email" <?php echo (empty($e['email']) || !$has_email_config) ? 'disabled' : ''; ?> onclick="sendOne('email', <?php echo (int)$e['id']; ?>)"><span class="mi mi-email"></span></button>
                        <button type="button" class="action-btn" title="SMS" <?php echo (empty($e['phone']) || !$has_sms_config) ? 'disabled' : ''; ?> onclick="sendOne('sms', <?php echo (int)$e['id']; ?>)"><span class="mi mi-sms"></span></button>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<form method="POST" id="payslipAction" style="display:none;">
    <input type="hidden" name="action" id="psAction">
    <input type="hidden" name="payroll_id" id="psId">
</form>
<script>
function sendOne(action, id){
    document.getElementById('psAction').value = action;
    document.getElementById('psId').value = id;
    document.getElementById('payslipAction').submit();
}
</script>

<?php include 'includes/footer.php'; ?>
