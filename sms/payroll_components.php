<?php
/**
 * Payroll — Allowances & Deductions (Module 3)
 *
 * Configure allowance types (house, transport, medical, overtime, bonus),
 * deduction types (advance, loan and any other) and issue staff loans/advances.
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
            case 'save_allowance':
                $id = (int)($_POST['id'] ?? 0);
                $data = [
                    trim(strip_tags((string)($_POST['name'] ?? ''))),
                    trim(strip_tags((string)($_POST['code'] ?? ''))),
                    ($_POST['calc_type'] ?? 'fixed') === 'percent' ? 'percent' : 'fixed',
                    (float)($_POST['amount'] ?? 0),
                    isset($_POST['taxable']) ? 1 : 0,
                    isset($_POST['auto_apply']) ? 1 : 0,
                    isset($_POST['enabled']) ? 1 : 0,
                ];
                if ($data[0] === '') { throw new Exception('Allowance name is required.'); }
                if ($id > 0) {
                    $db->prepare("UPDATE payroll_allowance_types SET name=?, code=?, calc_type=?, amount=?, taxable=?, auto_apply=?, enabled=? WHERE id=?")
                       ->execute(array_merge($data, [$id]));
                } else {
                    $db->prepare("INSERT INTO payroll_allowance_types (name, code, calc_type, amount, taxable, auto_apply, enabled) VALUES (?,?,?,?,?,?,?)")
                       ->execute($data);
                }
                $_SESSION['payroll_flash'] = 'Allowance type saved.';
                header('Location: payroll_components'); exit;

            case 'delete_allowance':
                $db->prepare("DELETE FROM payroll_allowance_types WHERE id = ?")->execute([(int)($_POST['id'] ?? 0)]);
                $_SESSION['payroll_flash'] = 'Allowance type removed.';
                header('Location: payroll_components'); exit;

            case 'save_deduction':
                $id = (int)($_POST['id'] ?? 0);
                $data = [
                    trim(strip_tags((string)($_POST['name'] ?? ''))),
                    trim(strip_tags((string)($_POST['code'] ?? ''))),
                    ($_POST['calc_type'] ?? 'fixed') === 'percent' ? 'percent' : 'fixed',
                    (float)($_POST['amount'] ?? 0),
                    ($_POST['base'] ?? 'gross') === 'basic' ? 'basic' : 'gross',
                    isset($_POST['auto_apply']) ? 1 : 0,
                    isset($_POST['enabled']) ? 1 : 0,
                ];
                if ($data[0] === '') { throw new Exception('Deduction name is required.'); }
                if ($id > 0) {
                    $db->prepare("UPDATE payroll_deduction_types SET name=?, code=?, calc_type=?, amount=?, base=?, auto_apply=?, enabled=? WHERE id=?")
                       ->execute(array_merge($data, [$id]));
                } else {
                    $db->prepare("INSERT INTO payroll_deduction_types (name, code, calc_type, amount, base, auto_apply, enabled) VALUES (?,?,?,?,?,?,?)")
                       ->execute($data);
                }
                $_SESSION['payroll_flash'] = 'Deduction type saved.';
                header('Location: payroll_components'); exit;

            case 'delete_deduction':
                $db->prepare("DELETE FROM payroll_deduction_types WHERE id = ?")->execute([(int)($_POST['id'] ?? 0)]);
                $_SESSION['payroll_flash'] = 'Deduction type removed.';
                header('Location: payroll_components'); exit;

            case 'add_loan':
                $staff_id = (int)($_POST['staff_id'] ?? 0);
                $type     = ($_POST['loan_type'] ?? 'loan') === 'advance' ? 'advance' : 'loan';
                $principal= (float)($_POST['principal'] ?? 0);
                $monthly  = (float)($_POST['monthly_deduction'] ?? 0);
                if ($staff_id <= 0 || $principal <= 0) { throw new Exception('Select an employee and enter an amount.'); }
                $db->prepare("INSERT INTO payroll_loans (staff_id, loan_type, principal, balance, monthly_deduction, status, issued_date, notes)
                              VALUES (?,?,?,?,?,'active',?,?)")
                   ->execute([$staff_id, $type, $principal, $principal, $monthly, ($_POST['issued_date'] ?? '') ?: date('Y-m-d'), trim(strip_tags((string)($_POST['notes'] ?? '')))]);
                $_SESSION['payroll_flash'] = ucfirst($type) . ' issued.';
                header('Location: payroll_components'); exit;

            case 'clear_loan':
                $db->prepare("UPDATE payroll_loans SET balance = 0, status = 'cleared' WHERE id = ?")->execute([(int)($_POST['id'] ?? 0)]);
                $_SESSION['payroll_flash'] = 'Loan cleared.';
                header('Location: payroll_components'); exit;

            case 'delete_loan':
                $db->prepare("DELETE FROM payroll_loans WHERE id = ?")->execute([(int)($_POST['id'] ?? 0)]);
                $_SESSION['payroll_flash'] = 'Loan record removed.';
                header('Location: payroll_components'); exit;
        }
    } catch (Throwable $e) {
        $message = $e->getMessage();
        $message_type = 'error';
    }
}

[$message, $message_type] = payroll_pull_flash($message, $message_type);

/* ------------------------------------------------------------------ data */
$allowances = payroll_allowance_types($db);
$deductions = payroll_deduction_types($db);

$loans = [];
try {
    $loans = $db->query("
        SELECT l.*, s.staff_id AS code, u.full_name
        FROM payroll_loans l
        JOIN staff s ON s.id = l.staff_id
        JOIN users u ON u.id = s.user_id
        ORDER BY l.status, l.id DESC
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) { $loans = []; }

$employees = payroll_employee_list($db);
$loan_total = 0.0;
foreach ($loans as $l) { if ($l['status'] === 'active') { $loan_total += (float)$l['balance']; } }

$page_title = 'Payroll — Allowances & Deductions';
include 'includes/header.php';
require_once 'includes/payroll_nav.php';
payroll_admin_css();
payroll_alert($message, $message_type);
payroll_render_nav('payroll_components');
?>
<style>
.three-col { display:grid; grid-template-columns:1fr 1fr 1fr; gap:12px; align-items:start; }
@media (max-width:900px){ .three-col { grid-template-columns:1fr; } }
</style>
<div class="page-head">
    <h2>Allowances &amp; Deductions</h2>
    <p>Configure the earnings and deductions applied when a payroll run is generated</p>
</div>

<div class="kpis">
    <div class="kpi"><b><?php echo count($allowances); ?></b><span>Allowance types</span></div>
    <div class="kpi"><b><?php echo count($deductions); ?></b><span>Deduction types</span></div>
    <div class="kpi"><b><?php echo count(array_filter($loans, fn($l) => $l['status'] === 'active')); ?></b><span>Active loans</span></div>
    <div class="kpi"><b><?php echo payroll_currency($loan_total); ?></b><span>Outstanding balance</span></div>
</div>

<div class="three-col">
    <div class="card">
        <div class="card-header">
            <div><h3 class="card-title">Allowances</h3><p class="card-sub">Auto-applied when enabled</p></div>
            <button type="button" class="mbtn primary" onclick="newAllowance()"><span class="mi mi-add"></span> Add</button>
        </div>
        <div class="table-container">
            <table class="data-table">
                <thead><tr><th>Name</th><th class="num">Amount</th><th>Auto</th><th></th></tr></thead>
                <tbody>
                    <?php if (empty($allowances)): ?><tr><td colspan="4">No allowance types.</td></tr><?php endif; ?>
                    <?php foreach ($allowances as $a): ?>
                    <tr>
                        <td><?php echo htmlspecialchars((string)$a['name']); ?><br><span class="card-sub"><?php echo htmlspecialchars(ucfirst((string)$a['calc_type'])); ?><?php echo $a['taxable'] ? ' · taxable' : ''; ?></span></td>
                        <td class="num"><?php echo $a['calc_type'] === 'percent' ? payroll_fmt($a['amount']) . '%' : payroll_fmt($a['amount']); ?></td>
                        <td><?php echo $a['auto_apply'] ? '<span class="badge is-active">Yes</span>' : '<span class="badge">No</span>'; ?></td>
                        <td>
                            <button type="button" class="action-btn" title="Edit"
                                data-row='<?php echo htmlspecialchars(json_encode($a), ENT_QUOTES); ?>' onclick="editAllowance(this)"><span class="mi mi-edit"></span></button>
                            <form method="POST" style="display:inline" onsubmit="return confirm('Remove this allowance type?');">
                                <input type="hidden" name="action" value="delete_allowance">
                                <input type="hidden" name="id" value="<?php echo (int)$a['id']; ?>">
                                <button type="submit" class="action-btn" title="Delete"><span class="mi mi-delete"></span></button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <div><h3 class="card-title">Other deductions</h3><p class="card-sub">Advances, loans &amp; others</p></div>
            <button type="button" class="mbtn primary" onclick="newDeduction()"><span class="mi mi-add"></span> Add</button>
        </div>
        <div class="table-container">
            <table class="data-table">
                <thead><tr><th>Name</th><th class="num">Amount</th><th>Base</th><th></th></tr></thead>
                <tbody>
                    <?php if (empty($deductions)): ?><tr><td colspan="4">No deduction types.</td></tr><?php endif; ?>
                    <?php foreach ($deductions as $d): ?>
                    <tr>
                        <td><?php echo htmlspecialchars((string)$d['name']); ?><br><span class="card-sub"><?php echo htmlspecialchars(ucfirst((string)$d['calc_type'])); ?><?php echo $d['auto_apply'] ? ' · auto' : ''; ?></span></td>
                        <td class="num"><?php echo $d['calc_type'] === 'percent' ? payroll_fmt($d['amount']) . '%' : payroll_fmt($d['amount']); ?></td>
                        <td><?php echo htmlspecialchars(ucfirst((string)$d['base'])); ?></td>
                        <td>
                            <button type="button" class="action-btn" title="Edit"
                                data-row='<?php echo htmlspecialchars(json_encode($d), ENT_QUOTES); ?>' onclick="editDeduction(this)"><span class="mi mi-edit"></span></button>
                            <form method="POST" style="display:inline" onsubmit="return confirm('Remove this deduction type?');">
                                <input type="hidden" name="action" value="delete_deduction">
                                <input type="hidden" name="id" value="<?php echo (int)$d['id']; ?>">
                                <button type="submit" class="action-btn" title="Delete"><span class="mi mi-delete"></span></button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <div><h3 class="card-title">Salary advances &amp; loans</h3><p class="card-sub">Recovered from net pay</p></div>
            <button type="button" class="mbtn primary" onclick="openModal('loanModal')"><span class="mi mi-add"></span> Issue</button>
        </div>
        <div class="table-container">
            <table class="data-table">
                <thead><tr><th>Employee</th><th>Type</th><th class="num">Balance</th><th class="num">Monthly</th><th></th></tr></thead>
                <tbody>
                    <?php if (empty($loans)): ?><tr><td colspan="5">No loans recorded.</td></tr><?php endif; ?>
                    <?php foreach ($loans as $l): ?>
                    <tr>
                        <td><?php echo htmlspecialchars((string)$l['full_name']); ?><br><span class="card-sub"><?php echo htmlspecialchars((string)$l['code']); ?></span></td>
                        <td><?php echo htmlspecialchars(ucfirst((string)$l['loan_type'])); ?></td>
                        <td class="num"><?php echo payroll_fmt($l['balance']); ?></td>
                        <td class="num"><?php echo payroll_fmt($l['monthly_deduction']); ?></td>
                        <td>
                            <?php if ($l['status'] === 'active'): ?>
                            <form method="POST" style="display:inline" onsubmit="return confirm('Mark this loan as fully cleared?');">
                                <input type="hidden" name="action" value="clear_loan">
                                <input type="hidden" name="id" value="<?php echo (int)$l['id']; ?>">
                                <button type="submit" class="action-btn" title="Clear"><span class="mi mi-done"></span></button>
                            </form>
                            <?php else: ?>
                            <span class="badge is-paid">Cleared</span>
                            <?php endif; ?>
                            <form method="POST" style="display:inline" onsubmit="return confirm('Delete this loan record?');">
                                <input type="hidden" name="action" value="delete_loan">
                                <input type="hidden" name="id" value="<?php echo (int)$l['id']; ?>">
                                <button type="submit" class="action-btn" title="Delete"><span class="mi mi-delete"></span></button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Allowance modal -->
<div id="allowanceModal" class="modal">
    <div class="modal-content">
        <div class="modal-header"><h3 class="modal-title">Allowance type</h3>
            <button type="button" class="close-btn" onclick="closeModal('allowanceModal')"><span class="mi mi-close"></span></button></div>
        <form method="POST">
            <input type="hidden" name="action" value="save_allowance">
            <input type="hidden" name="id" id="alId">
            <div class="modal-body">
                <div class="form-row">
                    <div class="form-group"><label>Name</label><input type="text" name="name" id="alName" required></div>
                    <div class="form-group"><label>Code</label><input type="text" name="code" id="alCode"></div>
                </div>
                <div class="form-row">
                    <div class="form-group"><label>Calculation</label><select name="calc_type" id="alType"><option value="fixed">Fixed amount</option><option value="percent">Percent of basic</option></select></div>
                    <div class="form-group"><label>Amount / percent</label><input type="number" step="0.01" min="0" name="amount" id="alAmount" value="0"></div>
                </div>
                <label style="display:flex;align-items:center;gap:8px;font-size:12.5px;margin-bottom:8px"><input type="checkbox" name="taxable" id="alTaxable" value="1"> Taxable</label>
                <label style="display:flex;align-items:center;gap:8px;font-size:12.5px;margin-bottom:8px"><input type="checkbox" name="auto_apply" id="alAuto" value="1"> Auto-apply to every payslip</label>
                <label style="display:flex;align-items:center;gap:8px;font-size:12.5px"><input type="checkbox" name="enabled" id="alEnabled" value="1" checked> Enabled</label>
            </div>
            <div class="modal-footer">
                <button type="button" class="mbtn ghost" onclick="closeModal('allowanceModal')">Cancel</button>
                <button type="submit" class="mbtn primary">Save</button>
            </div>
        </form>
    </div>
</div>

<!-- Deduction modal -->
<div id="deductionModal" class="modal">
    <div class="modal-content">
        <div class="modal-header"><h3 class="modal-title">Deduction type</h3>
            <button type="button" class="close-btn" onclick="closeModal('deductionModal')"><span class="mi mi-close"></span></button></div>
        <form method="POST">
            <input type="hidden" name="action" value="save_deduction">
            <input type="hidden" name="id" id="ddId">
            <div class="modal-body">
                <div class="form-row">
                    <div class="form-group"><label>Name</label><input type="text" name="name" id="ddName" required></div>
                    <div class="form-group"><label>Code</label><input type="text" name="code" id="ddCode"></div>
                </div>
                <div class="form-row">
                    <div class="form-group"><label>Calculation</label><select name="calc_type" id="ddType"><option value="fixed">Fixed amount</option><option value="percent">Percent</option></select></div>
                    <div class="form-group"><label>Amount / percent</label><input type="number" step="0.01" min="0" name="amount" id="ddAmount" value="0"></div>
                </div>
                <div class="form-group"><label>Base</label><select name="base" id="ddBase"><option value="gross">Gross pay</option><option value="basic">Basic salary</option></select></div>
                <label style="display:flex;align-items:center;gap:8px;font-size:12.5px;margin-bottom:8px"><input type="checkbox" name="auto_apply" id="ddAuto" value="1"> Auto-apply to every payslip</label>
                <label style="display:flex;align-items:center;gap:8px;font-size:12.5px"><input type="checkbox" name="enabled" id="ddEnabled" value="1" checked> Enabled</label>
            </div>
            <div class="modal-footer">
                <button type="button" class="mbtn ghost" onclick="closeModal('deductionModal')">Cancel</button>
                <button type="submit" class="mbtn primary">Save</button>
            </div>
        </form>
    </div>
</div>

<!-- Loan modal -->
<div id="loanModal" class="modal">
    <div class="modal-content">
        <div class="modal-header"><h3 class="modal-title">Issue advance / loan</h3>
            <button type="button" class="close-btn" onclick="closeModal('loanModal')"><span class="mi mi-close"></span></button></div>
        <form method="POST">
            <input type="hidden" name="action" value="add_loan">
            <div class="modal-body">
                <div class="form-group"><label>Employee</label>
                    <select name="staff_id" required>
                        <option value="">Select employee</option>
                        <?php foreach ($employees as $e): ?>
                        <option value="<?php echo (int)$e['staff_id']; ?>"><?php echo htmlspecialchars((string)$e['full_name'] . ' (' . $e['code'] . ')'); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-row">
                    <div class="form-group"><label>Type</label><select name="loan_type"><option value="loan">Loan</option><option value="advance">Salary advance</option></select></div>
                    <div class="form-group"><label>Issued date</label><input type="date" name="issued_date" value="<?php echo date('Y-m-d'); ?>"></div>
                </div>
                <div class="form-row">
                    <div class="form-group"><label>Principal</label><input type="number" step="0.01" min="0" name="principal" required></div>
                    <div class="form-group"><label>Monthly deduction</label><input type="number" step="0.01" min="0" name="monthly_deduction" value="0"></div>
                </div>
                <div class="form-group"><label>Notes</label><input type="text" name="notes"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="mbtn ghost" onclick="closeModal('loanModal')">Cancel</button>
                <button type="submit" class="mbtn primary">Issue</button>
            </div>
        </form>
    </div>
</div>

<script>
function openModal(id){ document.getElementById(id).classList.add('show'); }
function closeModal(id){ document.getElementById(id).classList.remove('show'); }
function newAllowance(){
    document.getElementById('alId').value = 0;
    ['alName','alCode'].forEach(function(i){ document.getElementById(i).value = ''; });
    document.getElementById('alAmount').value = '0.00';
    document.getElementById('alType').value = 'fixed';
    document.getElementById('alTaxable').checked = true;
    document.getElementById('alAuto').checked = false;
    document.getElementById('alEnabled').checked = true;
    openModal('allowanceModal');
}
function editAllowance(btn){
    var d = JSON.parse(btn.getAttribute('data-row'));
    document.getElementById('alId').value = d.id;
    document.getElementById('alName').value = d.name || '';
    document.getElementById('alCode').value = d.code || '';
    document.getElementById('alType').value = d.calc_type || 'fixed';
    document.getElementById('alAmount').value = Number(d.amount || 0).toFixed(2);
    document.getElementById('alTaxable').checked = Number(d.taxable) === 1;
    document.getElementById('alAuto').checked = Number(d.auto_apply) === 1;
    document.getElementById('alEnabled').checked = Number(d.enabled) === 1;
    openModal('allowanceModal');
}
function newDeduction(){
    document.getElementById('ddId').value = 0;
    ['ddName','ddCode'].forEach(function(i){ document.getElementById(i).value = ''; });
    document.getElementById('ddAmount').value = '0.00';
    document.getElementById('ddType').value = 'fixed';
    document.getElementById('ddBase').value = 'gross';
    document.getElementById('ddAuto').checked = false;
    document.getElementById('ddEnabled').checked = true;
    openModal('deductionModal');
}
function editDeduction(btn){
    var d = JSON.parse(btn.getAttribute('data-row'));
    document.getElementById('ddId').value = d.id;
    document.getElementById('ddName').value = d.name || '';
    document.getElementById('ddCode').value = d.code || '';
    document.getElementById('ddType').value = d.calc_type || 'fixed';
    document.getElementById('ddAmount').value = Number(d.amount || 0).toFixed(2);
    document.getElementById('ddBase').value = d.base || 'gross';
    document.getElementById('ddAuto').checked = Number(d.auto_apply) === 1;
    document.getElementById('ddEnabled').checked = Number(d.enabled) === 1;
    openModal('deductionModal');
}
document.addEventListener('click', function(e){ if (e.target.classList.contains('modal')) { e.target.classList.remove('show'); } });
</script>

<?php include 'includes/footer.php'; ?>
