<?php
/**
 * Payroll — Payment Management (Module 8)
 *
 * Process salary payments, record dates/methods, track paid vs unpaid,
 * summarise and export bank payment schedules (CSV).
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

$period = (string)($_GET['period'] ?? $_POST['period'] ?? date('Y-m'));
if (!preg_match('/^\d{4}-\d{2}$/', $period)) { $period = date('Y-m'); }
[$start, $end] = payroll_month_bounds($period);

/* ---------------------------------------------------- CSV export (direct) */
if (($_GET['export'] ?? '') === 'schedule') {
    $stmt = $db->prepare("
        SELECT s.staff_id AS code, u.full_name, pe.bank_name, pe.bank_account, pe.payment_method,
               p.net_salary, p.status
        FROM payroll p
        JOIN staff s ON s.id = p.staff_id
        JOIN users u ON u.id = s.user_id
        LEFT JOIN payroll_employee pe ON pe.staff_id = s.id
        WHERE p.period_start = ?
        ORDER BY u.full_name
    ");
    $stmt->execute([$start]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="bank_schedule_' . $period . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Staff ID', 'Employee', 'Bank', 'Account No', 'Method', 'Amount', 'Status']);
    foreach ($rows as $r) {
        fputcsv($out, [
            $r['code'], $r['full_name'], $r['bank_name'] ?? '', $r['bank_account'] ?? '',
            $r['payment_method'] ?? 'bank', number_format((float)$r['net_salary'], 2, '.', ''), $r['status'],
        ]);
    }
    fclose($out);
    exit;
}

/* --------------------------------------------------------------- actions */
$message = '';
$message_type = 'success';

function payroll_record_payment($db, int $payroll_id, string $method, string $reference, string $paid_date): void
{
    $stmt = $db->prepare("SELECT staff_id, status, net_salary FROM payroll WHERE id = ?");
    $stmt->execute([$payroll_id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) { return; }

    $method = $method !== '' ? $method : 'bank';
    $paid_date = $paid_date !== '' ? $paid_date : date('Y-m-d');

    $db->prepare("UPDATE payroll SET status = 'paid', payment_method = ?, payment_date = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
       ->execute([$method, $paid_date, $payroll_id]);

    $db->prepare("INSERT INTO payroll_payments (payroll_id, staff_id, amount, method, reference, paid_date, status) VALUES (?,?,?,?,?,?,'paid')")
       ->execute([$payroll_id, $row['staff_id'], $row['net_salary'], $method, $reference, $paid_date]);

    if (($row['status'] ?? '') !== 'paid') {
        payroll_apply_loan_repayments($db, (int)$row['staff_id']);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        switch ($action) {
            case 'pay':
                $id = (int)($_POST['payroll_id'] ?? 0);
                payroll_record_payment($db, $id,
                    trim(strip_tags((string)($_POST['method'] ?? 'bank'))),
                    trim(strip_tags((string)($_POST['reference'] ?? ''))),
                    (string)($_POST['paid_date'] ?? date('Y-m-d')));
                $_SESSION['payroll_flash'] = 'Payment recorded.';
                header('Location: payroll_payments?period=' . urlencode($period)); exit;

            case 'pay_all':
                $method = trim(strip_tags((string)($_POST['method'] ?? 'bank')));
                $paid_date = (string)($_POST['paid_date'] ?? date('Y-m-d'));
                $stmt = $db->prepare("SELECT id FROM payroll WHERE period_start = ? AND status <> 'paid' ORDER BY id");
                $stmt->execute([$start]);
                $ids = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
                $count = 0;
                $db->beginTransaction();
                foreach ($ids as $id) { payroll_record_payment($db, $id, $method, '', $paid_date); $count++; }
                $db->commit();
                $_SESSION['payroll_flash'] = $count ? "$count salary payment" . ($count === 1 ? '' : 's') . ' processed.' : 'All salaries already paid for this period.';
                header('Location: payroll_payments?period=' . urlencode($period)); exit;

            case 'reverse':
                $id = (int)($_POST['payroll_id'] ?? 0);
                $db->prepare("DELETE FROM payroll_payments WHERE payroll_id = ?")->execute([$id]);
                $db->prepare("UPDATE payroll SET status = 'pending', payment_date = NULL, updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$id]);
                $_SESSION['payroll_flash'] = 'Payment reversed.';
                header('Location: payroll_payments?period=' . urlencode($period)); exit;
        }
    } catch (Throwable $e) {
        if ($db->inTransaction()) { $db->rollBack(); }
        $message = $e->getMessage();
        $message_type = 'error';
    }
}

[$message, $message_type] = payroll_pull_flash($message, $message_type);

/* ------------------------------------------------------------------ data */
$entries = [];
try {
    $stmt = $db->prepare("
        SELECT p.*, s.staff_id AS code, u.full_name,
               pe.bank_name, pe.bank_account, pe.payment_method
        FROM payroll p
        JOIN staff s ON s.id = p.staff_id
        JOIN users u ON u.id = s.user_id
        LEFT JOIN payroll_employee pe ON pe.staff_id = s.id
        WHERE p.period_start = ?
        ORDER BY u.full_name
    ");
    $stmt->execute([$start]);
    $entries = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) { $entries = []; }

$totals = ['payable' => 0.0, 'paid' => 0.0, 'unpaid' => 0.0, 'paid_count' => 0, 'unpaid_count' => 0];
foreach ($entries as $e) {
    $net = (float)$e['net_salary'];
    $totals['payable'] += $net;
    if ($e['status'] === 'paid') { $totals['paid'] += $net; $totals['paid_count']++; }
    else { $totals['unpaid'] += $net; $totals['unpaid_count']++; }
}

$payments = [];
try {
    $stmt = $db->prepare("
        SELECT pm.*, u.full_name, s.staff_id AS code
        FROM payroll_payments pm
        JOIN staff s ON s.id = pm.staff_id
        JOIN users u ON u.id = s.user_id
        WHERE pm.paid_date BETWEEN ? AND ?
        ORDER BY pm.paid_date DESC, pm.id DESC
    ");
    $stmt->execute([$start, $end]);
    $payments = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) { $payments = []; }

$page_title = 'Payroll — Payments';
include 'includes/header.php';
require_once 'includes/payroll_nav.php';
payroll_admin_css();
payroll_alert($message, $message_type);
payroll_render_nav('payroll_payments');
?>
<div class="page-head">
    <h2>Payment Management</h2>
    <p>Process salaries, record payment details and export bank schedules for <?php echo htmlspecialchars(date('F Y', strtotime($start))); ?></p>
</div>

<div class="kpis">
    <div class="kpi"><b><?php echo payroll_currency($totals['payable']); ?></b><span>Total payable</span></div>
    <div class="kpi"><b><?php echo payroll_currency($totals['paid']); ?></b><span>Paid (<?php echo $totals['paid_count']; ?>)</span></div>
    <div class="kpi"><b><?php echo payroll_currency($totals['unpaid']); ?></b><span>Outstanding (<?php echo $totals['unpaid_count']; ?>)</span></div>
    <div class="kpi"><b><?php echo count($payments); ?></b><span>Transactions this month</span></div>
</div>

<div class="card">
    <div class="card-header">
        <div><h3 class="card-title">Salary payments</h3><p class="card-sub">Mark pending salaries as paid and record the payment method</p></div>
        <form method="GET" class="pay-toolbar">
            <input type="month" name="period" value="<?php echo htmlspecialchars($period); ?>" onchange="this.form.submit()">
        </form>
        <div class="pay-toolbar">
            <a class="mbtn" href="payroll_payments?period=<?php echo urlencode($period); ?>&export=schedule"><span class="mi mi-description"></span> Export bank schedule</a>
            <?php if ($totals['unpaid_count'] > 0): ?>
            <button type="button" class="mbtn primary" onclick="openModal('payAllModal')"><span class="mi mi-done"></span> Pay all pending</button>
            <?php endif; ?>
        </div>
    </div>
    <div class="table-container">
        <table class="data-table">
            <thead>
                <tr><th>Staff ID</th><th>Name</th><th>Bank / Account</th><th class="num">Net pay</th><th>Method</th><th>Paid on</th><th>Status</th><th>Actions</th></tr>
            </thead>
            <tbody>
                <?php if (empty($entries)): ?>
                <tr><td colspan="8">No payroll for this period. Run payroll first.</td></tr>
                <?php endif; ?>
                <?php foreach ($entries as $e): ?>
                <tr>
                    <td><strong><?php echo htmlspecialchars((string)$e['code']); ?></strong></td>
                    <td><?php echo htmlspecialchars((string)$e['full_name']); ?></td>
                    <td><?php echo htmlspecialchars((string)($e['bank_name'] ?: '-')) ; echo $e['bank_account'] ? ' · ' . htmlspecialchars((string)$e['bank_account']) : ''; ?></td>
                    <td class="num"><strong><?php echo payroll_fmt($e['net_salary']); ?></strong></td>
                    <td><?php echo htmlspecialchars(ucfirst((string)($e['payment_method'] ?: '-'))); ?></td>
                    <td><?php echo htmlspecialchars((string)($e['payment_date'] ?: '-')); ?></td>
                    <td><span class="badge <?php echo $e['status'] === 'paid' ? 'is-paid' : 'is-pending'; ?>"><?php echo htmlspecialchars(ucfirst((string)$e['status'])); ?></span></td>
                    <td>
                        <?php if ($e['status'] !== 'paid'): ?>
                        <button type="button" class="action-btn" title="Process payment"
                            data-pay='<?php echo htmlspecialchars(json_encode(['id' => (int)$e['id'], 'name' => $e['full_name'], 'method' => $e['payment_method'] ?: 'bank']), ENT_QUOTES); ?>'
                            onclick="payOne(this)"><span class="mi mi-payments"></span></button>
                        <?php else: ?>
                        <form method="POST" style="display:inline" onsubmit="return confirm('Reverse this payment?');">
                            <input type="hidden" name="action" value="reverse">
                            <input type="hidden" name="period" value="<?php echo htmlspecialchars($period); ?>">
                            <input type="hidden" name="payroll_id" value="<?php echo (int)$e['id']; ?>">
                            <button type="submit" class="action-btn" title="Reverse"><span class="mi mi-history"></span></button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <div class="card-header"><div><h3 class="card-title">Payment summary</h3><p class="card-sub">Transactions recorded in <?php echo htmlspecialchars(date('F Y', strtotime($start))); ?></p></div></div>
    <div class="table-container">
        <table class="data-table">
            <thead><tr><th>Date</th><th>Employee</th><th class="num">Amount</th><th>Method</th><th>Reference</th><th>Status</th></tr></thead>
            <tbody>
                <?php if (empty($payments)): ?>
                <tr><td colspan="6">No payments recorded this month.</td></tr>
                <?php endif; ?>
                <?php foreach ($payments as $p): ?>
                <tr>
                    <td><?php echo htmlspecialchars((string)$p['paid_date']); ?></td>
                    <td><?php echo htmlspecialchars((string)$p['full_name']); ?> <span class="card-sub">(<?php echo htmlspecialchars((string)$p['code']); ?>)</span></td>
                    <td class="num"><?php echo payroll_fmt($p['amount']); ?></td>
                    <td><?php echo htmlspecialchars(ucfirst((string)$p['method'])); ?></td>
                    <td><?php echo htmlspecialchars((string)($p['reference'] ?: '-')); ?></td>
                    <td><span class="badge is-paid"><?php echo htmlspecialchars(ucfirst((string)$p['status'])); ?></span></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div id="payModal" class="modal">
    <div class="modal-content">
        <div class="modal-header"><h3 class="modal-title">Process payment — <span id="pmName"></span></h3>
            <button type="button" class="close-btn" onclick="closeModal('payModal')"><span class="mi mi-close"></span></button></div>
        <form method="POST">
            <input type="hidden" name="action" value="pay">
            <input type="hidden" name="period" value="<?php echo htmlspecialchars($period); ?>">
            <input type="hidden" name="payroll_id" id="pmId">
            <div class="modal-body">
                <div class="form-group"><label>Payment method</label>
                    <select name="method" id="pmMethod">
                        <option value="bank">Bank transfer</option>
                        <option value="mpesa">M-Pesa</option>
                        <option value="cash">Cash</option>
                        <option value="cheque">Cheque</option>
                    </select>
                </div>
                <div class="form-row">
                    <div class="form-group"><label>Payment date</label><input type="date" name="paid_date" value="<?php echo date('Y-m-d'); ?>"></div>
                    <div class="form-group"><label>Reference</label><input type="text" name="reference" placeholder="Txn / voucher no"></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="mbtn ghost" onclick="closeModal('payModal')">Cancel</button>
                <button type="submit" class="mbtn primary">Record payment</button>
            </div>
        </form>
    </div>
</div>

<div id="payAllModal" class="modal">
    <div class="modal-content">
        <div class="modal-header"><h3 class="modal-title">Pay all pending salaries</h3>
            <button type="button" class="close-btn" onclick="closeModal('payAllModal')"><span class="mi mi-close"></span></button></div>
        <form method="POST" onsubmit="return confirm('Process payment for all pending salaries this period?');">
            <input type="hidden" name="action" value="pay_all">
            <input type="hidden" name="period" value="<?php echo htmlspecialchars($period); ?>">
            <div class="modal-body">
                <div class="form-group"><label>Payment method</label>
                    <select name="method">
                        <option value="bank">Bank transfer</option>
                        <option value="mpesa">M-Pesa</option>
                        <option value="cash">Cash</option>
                        <option value="cheque">Cheque</option>
                    </select>
                </div>
                <div class="form-group"><label>Payment date</label><input type="date" name="paid_date" value="<?php echo date('Y-m-d'); ?>"></div>
                <p class="form-hint"><?php echo $totals['unpaid_count']; ?> pending salary payment(s), total <?php echo payroll_currency($totals['unpaid']); ?>.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="mbtn ghost" onclick="closeModal('payAllModal')">Cancel</button>
                <button type="submit" class="mbtn primary">Process all</button>
            </div>
        </form>
    </div>
</div>

<script>
function openModal(id){ document.getElementById(id).classList.add('show'); }
function closeModal(id){ document.getElementById(id).classList.remove('show'); }
function payOne(btn){
    var d = JSON.parse(btn.getAttribute('data-pay'));
    document.getElementById('pmId').value = d.id;
    document.getElementById('pmName').textContent = d.name || '';
    document.getElementById('pmMethod').value = d.method || 'bank';
    openModal('payModal');
}
document.addEventListener('click', function(e){ if (e.target.classList.contains('modal')) { e.target.classList.remove('show'); } });
</script>

<?php include 'includes/footer.php'; ?>
