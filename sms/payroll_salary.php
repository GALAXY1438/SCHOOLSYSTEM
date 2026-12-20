<?php
/**
 * Payroll — Salary Management (Module 2)
 *
 * Basic salaries, hourly wages, salary scales, gross/net calculation and
 * salary increments (with a full salary history per employee).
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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        switch ($action) {
            case 'save_salary':
                $staff_id = (int)($_POST['staff_id'] ?? 0);
                if ($staff_id <= 0) { throw new Exception('Select an employee.'); }
                $basic     = max(0, (float)($_POST['basic_salary'] ?? 0));
                $house     = max(0, (float)($_POST['house_allowance'] ?? 0));
                $transport = max(0, (float)($_POST['transport_allowance'] ?? 0));
                $medical   = max(0, (float)($_POST['medical_allowance'] ?? 0));
                $other     = max(0, (float)($_POST['other_allowance'] ?? 0));
                $eff       = ($_POST['effective_date'] ?? '') ?: date('Y-m-d');
                $reason    = trim(strip_tags((string)($_POST['reason'] ?? '')));

                $db->prepare("INSERT INTO payroll_salary
                    (staff_id, basic_salary, house_allowance, transport_allowance, medical_allowance, other_allowance, effective_date, reason)
                    VALUES (?,?,?,?,?,?,?,?)")
                   ->execute([$staff_id, $basic, $house, $transport, $medical, $other, $eff, $reason]);

                // Keep the master staff record in step with the basic salary.
                $db->prepare("UPDATE staff SET salary = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$basic, $staff_id]);

                $_SESSION['payroll_flash'] = 'Salary structure saved.';
                header('Location: payroll_salary?staff=' . $staff_id);
                exit;

            case 'increment':
                $staff_id = (int)($_POST['staff_id'] ?? 0);
                $pct      = (float)($_POST['percent'] ?? 0);
                $eff      = ($_POST['effective_date'] ?? '') ?: date('Y-m-d');
                if ($staff_id <= 0) { throw new Exception('Select an employee.'); }

                $cur = payroll_latest_salary($db, $staff_id);
                $base = $cur ? (float)$cur['basic_salary'] : (float)$db->query("SELECT salary FROM staff WHERE id = " . $staff_id)->fetchColumn();
                $new  = round($base * (1 + $pct / 100), 2);

                $db->prepare("INSERT INTO payroll_salary
                    (staff_id, basic_salary, house_allowance, transport_allowance, medical_allowance, other_allowance, effective_date, reason)
                    VALUES (?,?,?,?,?,?,?,?)")
                   ->execute([
                        $staff_id, $new,
                        $cur['house_allowance'] ?? 0, $cur['transport_allowance'] ?? 0,
                        $cur['medical_allowance'] ?? 0, $cur['other_allowance'] ?? 0,
                        $eff, 'Increment ' . rtrim(rtrim(number_format($pct, 2), '0'), '.') . '%',
                   ]);
                $db->prepare("UPDATE staff SET salary = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$new, $staff_id]);

                $_SESSION['payroll_flash'] = 'Increment applied. New basic salary: ' . payroll_currency($new) . '.';
                header('Location: payroll_salary?staff=' . $staff_id);
                exit;

            case 'delete_salary':
                $id = (int)($_POST['salary_id'] ?? 0);
                $staff_id = (int)($_POST['staff_id'] ?? 0);
                $db->prepare("DELETE FROM payroll_salary WHERE id = ?")->execute([$id]);
                $_SESSION['payroll_flash'] = 'Salary history entry removed.';
                header('Location: payroll_salary?staff=' . $staff_id);
                exit;
        }
    } catch (Throwable $e) {
        $message = $e->getMessage();
        $message_type = 'error';
    }
}

[$message, $message_type] = payroll_pull_flash($message, $message_type);

/* ------------------------------------------------------------------ data */
$employees = payroll_employee_list($db);
$rows = [];
foreach ($employees as $e) {
    $earn = payroll_employee_earnings($db, $e);
    $calc = payroll_compute($db, $e);
    $rows[] = [
        'emp'    => $e,
        'earn'   => $earn,
        'gross'  => $calc['gross'],
        'ded'    => $calc['total_deductions'],
        'net'    => $calc['net'],
        'scale'  => $e['salary_scale'] ?? '',
        'hourly' => (float)($e['hourly_rate'] ?? 0),
    ];
}

$selected = null;
$history = [];
$view_staff = (int)($_GET['staff'] ?? 0);
if ($view_staff > 0) {
    $selected = payroll_employee_get($db, $view_staff);
    if ($selected) {
        try {
            $stmt = $db->prepare("SELECT * FROM payroll_salary WHERE staff_id = ? ORDER BY effective_date DESC NULLS LAST, id DESC");
            $stmt->execute([$view_staff]);
            $history = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            $stmt = $db->prepare("SELECT * FROM payroll_salary WHERE staff_id = ? ORDER BY id DESC");
            $stmt->execute([$view_staff]);
            $history = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
    }
}

$totals = ['basic' => 0.0, 'gross' => 0.0, 'net' => 0.0];
foreach ($rows as $r) { $totals['basic'] += $r['earn']['basic']; $totals['gross'] += $r['gross']; $totals['net'] += $r['net']; }

$page_title = 'Payroll — Salary Structure';
include 'includes/header.php';
require_once 'includes/payroll_nav.php';
payroll_admin_css();
payroll_alert($message, $message_type);
payroll_render_nav('payroll_salary');
?>
<div class="page-head">
    <h2>Salary Management</h2>
    <p>Basic salaries, allowances, hourly wages, scales and computed gross / net pay</p>
</div>

<div class="kpis">
    <div class="kpi"><b><?php echo payroll_currency($totals['basic']); ?></b><span>Total basic (monthly)</span></div>
    <div class="kpi"><b><?php echo payroll_currency($totals['gross']); ?></b><span>Total gross</span></div>
    <div class="kpi"><b><?php echo payroll_currency($totals['net']); ?></b><span>Total net</span></div>
    <div class="kpi"><b><?php echo count($rows); ?></b><span>Employees</span></div>
</div>

<div class="card">
    <div class="card-header">
        <div><h3 class="card-title">Salary structure</h3><p class="card-sub">Latest effective salary for each employee</p></div>
    </div>
    <div class="table-container">
        <table class="data-table">
            <thead>
                <tr><th>Staff ID</th><th>Name</th><th>Scale</th><th class="num">Basic</th><th class="num">Allowances</th>
                    <th class="num">Gross</th><th class="num">Deductions</th><th class="num">Net</th><th>Actions</th></tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                <tr><td colspan="9">No staff on record. Add staff first.</td></tr>
                <?php endif; ?>
                <?php foreach ($rows as $r): $e = $r['emp']; ?>
                <tr>
                    <td><strong><?php echo htmlspecialchars((string)$e['code']); ?></strong></td>
                    <td><?php echo htmlspecialchars((string)$e['full_name']); ?></td>
                    <td><?php echo htmlspecialchars((string)($r['scale'] ?: '-')); ?></td>
                    <td class="num"><?php echo payroll_fmt($r['earn']['basic']); ?></td>
                    <td class="num"><?php echo payroll_fmt($r['earn']['house'] + $r['earn']['transport'] + $r['earn']['medical'] + $r['earn']['other']); ?></td>
                    <td class="num"><?php echo payroll_fmt($r['gross']); ?></td>
                    <td class="num"><?php echo payroll_fmt($r['ded']); ?></td>
                    <td class="num"><strong><?php echo payroll_fmt($r['net']); ?></strong></td>
                    <td>
                        <button type="button" class="action-btn" title="Set salary"
                            data-sal='<?php echo htmlspecialchars(json_encode([
                                'staff_id' => (int)$e['staff_id'], 'name' => $e['full_name'],
                                'basic' => $r['earn']['basic'], 'house' => $r['earn']['house'],
                                'transport' => $r['earn']['transport'], 'medical' => $r['earn']['medical'],
                                'other' => $r['earn']['other'],
                            ]), ENT_QUOTES); ?>'
                            onclick="editSalary(this)"><span class="mi mi-edit"></span></button>
                        <a class="action-btn" title="Increment & history" href="payroll_salary?staff=<?php echo (int)$e['staff_id']; ?>"><span class="mi mi-trending_up"></span></a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($selected): ?>
<div class="card">
    <div class="card-header">
        <div><h3 class="card-title">Salary history — <?php echo htmlspecialchars((string)$selected['full_name']); ?></h3>
        <p class="card-sub">Apply an increment or review past salary structures</p></div>
        <form method="POST" class="pay-toolbar" onsubmit="return confirm('Apply this increment?');">
            <input type="hidden" name="action" value="increment">
            <input type="hidden" name="staff_id" value="<?php echo (int)$selected['staff_id']; ?>">
            <input type="number" step="0.01" name="percent" placeholder="Increment %" required style="width:120px">
            <input type="date" name="effective_date" value="<?php echo date('Y-m-d'); ?>">
            <button type="submit" class="mbtn primary"><span class="mi mi-trending_up"></span> Increment</button>
        </form>
    </div>
    <div class="table-container">
        <table class="data-table">
            <thead><tr><th>Effective</th><th class="num">Basic</th><th class="num">House</th><th class="num">Transport</th>
                <th class="num">Medical</th><th class="num">Other</th><th>Reason</th><th>Actions</th></tr></thead>
            <tbody>
                <?php if (empty($history)): ?>
                <tr><td colspan="8">No salary structure recorded. Use the edit action to set one.</td></tr>
                <?php endif; ?>
                <?php foreach ($history as $h): ?>
                <tr>
                    <td><?php echo htmlspecialchars((string)$h['effective_date']); ?></td>
                    <td class="num"><?php echo payroll_fmt($h['basic_salary']); ?></td>
                    <td class="num"><?php echo payroll_fmt($h['house_allowance']); ?></td>
                    <td class="num"><?php echo payroll_fmt($h['transport_allowance']); ?></td>
                    <td class="num"><?php echo payroll_fmt($h['medical_allowance']); ?></td>
                    <td class="num"><?php echo payroll_fmt($h['other_allowance']); ?></td>
                    <td><?php echo htmlspecialchars((string)($h['reason'] ?: '-')); ?></td>
                    <td>
                        <form method="POST" style="display:inline" onsubmit="return confirm('Remove this entry?');">
                            <input type="hidden" name="action" value="delete_salary">
                            <input type="hidden" name="salary_id" value="<?php echo (int)$h['id']; ?>">
                            <input type="hidden" name="staff_id" value="<?php echo (int)$selected['staff_id']; ?>">
                            <button type="submit" class="action-btn" title="Delete"><span class="mi mi-delete"></span></button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<div id="salaryModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title">Set salary — <span id="salName"></span></h3>
            <button type="button" class="close-btn" onclick="closeModal('salaryModal')"><span class="mi mi-close"></span></button>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="save_salary">
            <input type="hidden" name="staff_id" id="salStaffId">
            <div class="modal-body">
                <div class="form-group"><label>Basic salary</label><input type="number" step="0.01" min="0" name="basic_salary" id="salBasic" required></div>
                <div class="form-row-3">
                    <div class="form-group"><label>House</label><input type="number" step="0.01" min="0" name="house_allowance" id="salHouse" value="0"></div>
                    <div class="form-group"><label>Transport</label><input type="number" step="0.01" min="0" name="transport_allowance" id="salTransport" value="0"></div>
                    <div class="form-group"><label>Medical</label><input type="number" step="0.01" min="0" name="medical_allowance" id="salMedical" value="0"></div>
                </div>
                <div class="form-row">
                    <div class="form-group"><label>Other allowance</label><input type="number" step="0.01" min="0" name="other_allowance" id="salOther" value="0"></div>
                    <div class="form-group"><label>Effective date</label><input type="date" name="effective_date" id="salEffective" value="<?php echo date('Y-m-d'); ?>"></div>
                </div>
                <div class="form-group"><label>Reason / note</label><input type="text" name="reason" id="salReason" placeholder="e.g. Annual review"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="mbtn ghost" onclick="closeModal('salaryModal')">Cancel</button>
                <button type="submit" class="mbtn primary">Save</button>
            </div>
        </form>
    </div>
</div>

<script>
function openModal(id){ document.getElementById(id).classList.add('show'); }
function closeModal(id){ document.getElementById(id).classList.remove('show'); }
function editSalary(btn){
    var d = JSON.parse(btn.getAttribute('data-sal'));
    document.getElementById('salStaffId').value = d.staff_id;
    document.getElementById('salName').textContent = d.name || '';
    document.getElementById('salBasic').value = Number(d.basic || 0).toFixed(2);
    document.getElementById('salHouse').value = Number(d.house || 0).toFixed(2);
    document.getElementById('salTransport').value = Number(d.transport || 0).toFixed(2);
    document.getElementById('salMedical').value = Number(d.medical || 0).toFixed(2);
    document.getElementById('salOther').value = Number(d.other || 0).toFixed(2);
    openModal('salaryModal');
}
document.addEventListener('click', function(e){ if (e.target.classList.contains('modal')) { e.target.classList.remove('show'); } });
</script>

<?php include 'includes/footer.php'; ?>
