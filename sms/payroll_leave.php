<?php
/**
 * Payroll — Attendance & Leave: Leave (Module 4)
 *
 * Manage annual, sick and other leave with an approval workflow.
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
$message_type = 'success';

$leave_types = [
    'annual'       => 'Annual leave',
    'sick'         => 'Sick leave',
    'maternity'    => 'Maternity leave',
    'paternity'    => 'Paternity leave',
    'compassionate'=> 'Compassionate leave',
    'unpaid'       => 'Unpaid leave',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        switch ($action) {
            case 'save_leave':
                $staff_id = (int)($_POST['staff_id'] ?? 0);
                $type     = array_key_exists($_POST['leave_type'] ?? '', $leave_types) ? $_POST['leave_type'] : 'annual';
                $sdate    = ($_POST['start_date'] ?? '') ?: date('Y-m-d');
                $edate    = ($_POST['end_date'] ?? '') ?: $sdate;
                $reason   = trim(strip_tags((string)($_POST['reason'] ?? '')));
                if ($staff_id <= 0) { throw new Exception('Select an employee.'); }
                if (strtotime($edate) < strtotime($sdate)) { throw new Exception('End date cannot be before the start date.'); }
                $days = (int)round((strtotime($edate) - strtotime($sdate)) / 86400) + 1;

                $db->prepare("INSERT INTO payroll_leave (staff_id, leave_type, start_date, end_date, days, reason, status) VALUES (?,?,?,?,?,?,'pending')")
                   ->execute([$staff_id, $type, $sdate, $edate, $days, $reason]);
                $_SESSION['payroll_flash'] = 'Leave request recorded.';
                header('Location: payroll_leave'); exit;

            case 'set_status':
                $id = (int)($_POST['id'] ?? 0);
                $status = ($_POST['status'] ?? 'pending') === 'approved' ? 'approved' : (($_POST['status'] ?? '') === 'rejected' ? 'rejected' : 'pending');
                $db->prepare("UPDATE payroll_leave SET status = ?, approved_by = ? WHERE id = ?")->execute([$status, $_SESSION['user_id'] ?? null, $id]);
                $_SESSION['payroll_flash'] = 'Leave ' . $status . '.';
                header('Location: payroll_leave'); exit;

            case 'delete_leave':
                $db->prepare("DELETE FROM payroll_leave WHERE id = ?")->execute([(int)($_POST['id'] ?? 0)]);
                $_SESSION['payroll_flash'] = 'Leave record deleted.';
                header('Location: payroll_leave'); exit;
        }
    } catch (Throwable $e) {
        $message = $e->getMessage();
        $message_type = 'error';
    }
}

[$message, $message_type] = payroll_pull_flash($message, $message_type);

/* ------------------------------------------------------------------ data */
$employees = payroll_employee_list($db);
$default_annual = 21; // statutory annual leave entitlement (days)

$records = [];
try {
    $records = $db->query("
        SELECT l.*, s.staff_id AS code, u.full_name
        FROM payroll_leave l
        JOIN staff s ON s.id = l.staff_id
        JOIN users u ON u.id = s.user_id
        ORDER BY l.status = 'pending' DESC, l.start_date DESC
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) { $records = []; }

$year = date('Y');
$balance = []; // staff_id => approved annual days this year
foreach ($records as $r) {
    if ($r['status'] === 'approved' && substr((string)$r['start_date'], 0, 4) === $year) {
        $balance[$r['staff_id']] = ($balance[$r['staff_id']] ?? 0) + (float)$r['days'];
    }
}

$pending = count(array_filter($records, fn($r) => $r['status'] === 'pending'));
$approved_this_year = 0;
foreach ($balance as $d) { $approved_this_year += $d; }

$page_title = 'Payroll — Leave Management';
include 'includes/header.php';
require_once 'includes/payroll_nav.php';
payroll_admin_css();
payroll_alert($message, $message_type);
payroll_render_nav('payroll_leave');
?>
<div class="page-head">
    <h2>Leave Management</h2>
    <p>Annual, sick and other leave with a simple approval workflow</p>
</div>

<div class="kpis">
    <div class="kpi"><b><?php echo $pending; ?></b><span>Pending requests</span></div>
    <div class="kpi"><b><?php echo count($records); ?></b><span>Total requests</span></div>
    <div class="kpi"><b><?php echo payroll_fmt($approved_this_year); ?></b><span>Approved days (<?php echo $year; ?>)</span></div>
    <div class="kpi"><b><?php echo $default_annual; ?></b><span>Annual entitlement / staff</span></div>
</div>

<div class="card">
    <div class="card-header">
        <div><h3 class="card-title">Leave requests</h3><p class="card-sub">Pending requests appear first</p></div>
        <button type="button" class="mbtn primary" onclick="openModal('leaveModal')"><span class="mi mi-add"></span> New request</button>
    </div>
    <div class="table-container">
        <table class="data-table">
            <thead><tr><th>Employee</th><th>Type</th><th>Start</th><th>End</th><th class="num">Days</th><th>Reason</th><th>Status</th><th>Actions</th></tr></thead>
            <tbody>
                <?php if (empty($records)): ?>
                <tr><td colspan="8">No leave requests.</td></tr>
                <?php endif; ?>
                <?php foreach ($records as $r): ?>
                <tr>
                    <td><?php echo htmlspecialchars((string)$r['full_name']); ?><br><span class="card-sub"><?php echo htmlspecialchars((string)$r['code']); ?></span></td>
                    <td><?php echo htmlspecialchars($leave_types[$r['leave_type']] ?? ucfirst((string)$r['leave_type'])); ?></td>
                    <td><?php echo htmlspecialchars((string)$r['start_date']); ?></td>
                    <td><?php echo htmlspecialchars((string)$r['end_date']); ?></td>
                    <td class="num"><?php echo payroll_fmt($r['days']); ?></td>
                    <td><?php echo htmlspecialchars((string)($r['reason'] ?: '-')); ?></td>
                    <td>
                        <span class="badge <?php echo $r['status'] === 'approved' ? 'is-approved' : ($r['status'] === 'rejected' ? 'is-rejected' : 'is-pending'); ?>">
                            <?php echo htmlspecialchars(ucfirst((string)$r['status'])); ?>
                        </span>
                    </td>
                    <td>
                        <?php if ($r['status'] === 'pending'): ?>
                        <form method="POST" style="display:inline">
                            <input type="hidden" name="action" value="set_status">
                            <input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>">
                            <input type="hidden" name="status" value="approved">
                            <button type="submit" class="action-btn" title="Approve"><span class="mi mi-check_circle"></span></button>
                        </form>
                        <form method="POST" style="display:inline">
                            <input type="hidden" name="action" value="set_status">
                            <input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>">
                            <input type="hidden" name="status" value="rejected">
                            <button type="submit" class="action-btn" title="Reject"><span class="mi mi-close"></span></button>
                        </form>
                        <?php endif; ?>
                        <form method="POST" style="display:inline" onsubmit="return confirm('Delete this leave record?');">
                            <input type="hidden" name="action" value="delete_leave">
                            <input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>">
                            <button type="submit" class="action-btn" title="Delete"><span class="mi mi-delete"></span></button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if (!empty($balance)): ?>
<div class="card">
    <div class="card-header"><div><h3 class="card-title">Annual leave balance (<?php echo $year; ?>)</h3><p class="card-sub">Approved annual leave days used to date</p></div></div>
    <div class="table-container">
        <table class="data-table">
            <thead><tr><th>Employee</th><th class="num">Entitlement</th><th class="num">Used</th><th class="num">Remaining</th></tr></thead>
            <tbody>
                <?php foreach ($employees as $e): $used = $balance[$e['staff_id']] ?? 0; if ($used <= 0) { continue; } ?>
                <tr>
                    <td><?php echo htmlspecialchars((string)$e['full_name']); ?></td>
                    <td class="num"><?php echo $default_annual; ?></td>
                    <td class="num"><?php echo payroll_fmt($used); ?></td>
                    <td class="num"><?php echo payroll_fmt(max(0, $default_annual - $used)); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<div id="leaveModal" class="modal">
    <div class="modal-content">
        <div class="modal-header"><h3 class="modal-title">New leave request</h3>
            <button type="button" class="close-btn" onclick="closeModal('leaveModal')"><span class="mi mi-close"></span></button></div>
        <form method="POST">
            <input type="hidden" name="action" value="save_leave">
            <div class="modal-body">
                <div class="form-group"><label>Employee</label>
                    <select name="staff_id" required>
                        <option value="">Select employee</option>
                        <?php foreach ($employees as $e): ?>
                        <option value="<?php echo (int)$e['staff_id']; ?>"><?php echo htmlspecialchars((string)$e['full_name'] . ' (' . $e['code'] . ')'); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group"><label>Leave type</label>
                    <select name="leave_type">
                        <?php foreach ($leave_types as $k => $v): ?>
                        <option value="<?php echo $k; ?>"><?php echo htmlspecialchars($v); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-row">
                    <div class="form-group"><label>Start date</label><input type="date" name="start_date" required></div>
                    <div class="form-group"><label>End date</label><input type="date" name="end_date" required></div>
                </div>
                <div class="form-group"><label>Reason</label><input type="text" name="reason"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="mbtn ghost" onclick="closeModal('leaveModal')">Cancel</button>
                <button type="submit" class="mbtn primary">Save request</button>
            </div>
        </form>
    </div>
</div>

<script>
function openModal(id){ document.getElementById(id).classList.add('show'); }
function closeModal(id){ document.getElementById(id).classList.remove('show'); }
document.addEventListener('click', function(e){ if (e.target.classList.contains('modal')) { e.target.classList.remove('show'); } });
</script>

<?php include 'includes/footer.php'; ?>
