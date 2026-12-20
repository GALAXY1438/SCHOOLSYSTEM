<?php
/**
 * Payroll — Setup & Tax (Module 3.1)
 *
 * General payroll settings, PAYE tax bands, statutory deductions (SHIF, Housing
 * Levy, Pension, NSSF) and any additional fixed deductions.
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
            case 'save_settings':
                $keys = ['currency','pay_day','working_days','hours_per_day','overtime_rate','personal_relief',
                         'payslip_footer','tax_pin','nssf_rate','nssf_tier1','nssf_tier2'];
                foreach ($keys as $k) {
                    if (array_key_exists($k, $_POST)) {
                        payroll_set_setting($db, $k, trim(strip_tags((string)$_POST[$k])));
                    }
                }
                payroll_set_setting($db, 'paye_enabled', isset($_POST['paye_enabled']) ? '1' : '0');
                payroll_set_setting($db, 'nssf_enabled', isset($_POST['nssf_enabled']) ? '1' : '0');
                $_SESSION['payroll_flash'] = 'Payroll settings saved.';
                header('Location: payroll_setup'); exit;

            case 'save_band':
                $id   = (int)($_POST['id'] ?? 0);
                $min  = (float)($_POST['band_min'] ?? 0);
                $max  = ($_POST['band_max'] ?? '') === '' ? null : (float)$_POST['band_max'];
                $rate = (float)($_POST['rate'] ?? 0);
                if ($id > 0) {
                    $db->prepare("UPDATE payroll_tax_bands SET band_min=?, band_max=?, rate=? WHERE id=?")->execute([$min, $max, $rate, $id]);
                } else {
                    $db->prepare("INSERT INTO payroll_tax_bands (band_min, band_max, rate, sort_order) VALUES (?,?,?,?)")->execute([$min, $max, $rate, (int)$min]);
                }
                $_SESSION['payroll_flash'] = 'Tax band saved.';
                header('Location: payroll_setup'); exit;

            case 'delete_band':
                $db->prepare("DELETE FROM payroll_tax_bands WHERE id = ?")->execute([(int)($_POST['id'] ?? 0)]);
                $_SESSION['payroll_flash'] = 'Tax band removed.';
                header('Location: payroll_setup'); exit;

            case 'save_statutory':
                $id    = (int)($_POST['id'] ?? 0);
                $data  = [
                    trim(strip_tags((string)($_POST['name'] ?? ''))),
                    trim(strip_tags((string)($_POST['code'] ?? ''))),
                    ($_POST['calc_type'] ?? 'percent') === 'fixed' ? 'fixed' : 'percent',
                    (float)($_POST['rate'] ?? 0),
                    (float)($_POST['amount'] ?? 0),
                    ($_POST['base'] ?? 'gross') === 'basic' ? 'basic' : 'gross',
                    (float)($_POST['min_amount'] ?? 0),
                    isset($_POST['enabled']) ? 1 : 0,
                ];
                if ($data[0] === '') { throw new Exception('Name is required.'); }
                if ($id > 0) {
                    $db->prepare("UPDATE payroll_statutory SET name=?, code=?, calc_type=?, rate=?, amount=?, base=?, min_amount=?, enabled=? WHERE id=?")
                       ->execute(array_merge($data, [$id]));
                } else {
                    $db->prepare("INSERT INTO payroll_statutory (name, code, calc_type, rate, amount, base, min_amount, enabled) VALUES (?,?,?,?,?,?,?,?)")
                       ->execute($data);
                }
                $_SESSION['payroll_flash'] = 'Statutory deduction saved.';
                header('Location: payroll_setup'); exit;

            case 'delete_statutory':
                $db->prepare("DELETE FROM payroll_statutory WHERE id = ?")->execute([(int)($_POST['id'] ?? 0)]);
                $_SESSION['payroll_flash'] = 'Statutory deduction removed.';
                header('Location: payroll_setup'); exit;
        }
    } catch (Throwable $e) {
        $message = $e->getMessage();
        $message_type = 'error';
    }
}

[$message, $message_type] = payroll_pull_flash($message, $message_type);

/* ------------------------------------------------------------------ data */
$cfg    = payroll_settings($db);
$bands  = payroll_tax_bands($db);
$statut = payroll_statutory_rows($db);

$page_title = 'Payroll — Setup & Tax';
include 'includes/header.php';
require_once 'includes/payroll_nav.php';
payroll_admin_css();
payroll_alert($message, $message_type);
payroll_render_nav('payroll_setup');
?>
<div class="page-head">
    <h2>Setup &amp; Tax Configuration</h2>
    <p>Payroll cycle, PAYE bands and fixed statutory deductions used by the engine</p>
</div>

<div class="card">
    <div class="card-header"><div><h3 class="card-title">General settings</h3><p class="card-sub">Applies to every payroll computation</p></div></div>
    <form method="POST" style="padding:14px">
        <input type="hidden" name="action" value="save_settings">
        <div class="form-row-3">
            <div class="form-group"><label>Currency</label><input type="text" name="currency" value="<?php echo htmlspecialchars((string)$cfg['currency']); ?>"></div>
            <div class="form-group"><label>Pay day (of month)</label><input type="number" name="pay_day" min="1" max="31" value="<?php echo htmlspecialchars((string)$cfg['pay_day']); ?>"></div>
            <div class="form-group"><label>Working days / month</label><input type="number" name="working_days" min="1" max="31" value="<?php echo htmlspecialchars((string)$cfg['working_days']); ?>"></div>
        </div>
        <div class="form-row-3">
            <div class="form-group"><label>Hours per day</label><input type="number" step="0.5" name="hours_per_day" value="<?php echo htmlspecialchars((string)$cfg['hours_per_day']); ?>"></div>
            <div class="form-group"><label>Overtime rate (x)</label><input type="number" step="0.1" name="overtime_rate" value="<?php echo htmlspecialchars((string)$cfg['overtime_rate']); ?>"></div>
            <div class="form-group"><label>Personal relief</label><input type="number" step="0.01" name="personal_relief" value="<?php echo htmlspecialchars((string)$cfg['personal_relief']); ?>"></div>
        </div>
        <div class="form-row-3">
            <div class="form-group"><label>NSSF rate (%)</label><input type="number" step="0.01" name="nssf_rate" value="<?php echo htmlspecialchars((string)$cfg['nssf_rate']); ?>"></div>
            <div class="form-group"><label>NSSF Tier I cap</label><input type="number" step="0.01" name="nssf_tier1" value="<?php echo htmlspecialchars((string)$cfg['nssf_tier1']); ?>"></div>
            <div class="form-group"><label>NSSF Tier II cap</label><input type="number" step="0.01" name="nssf_tier2" value="<?php echo htmlspecialchars((string)$cfg['nssf_tier2']); ?>"></div>
        </div>
        <div class="form-row">
            <div class="form-group"><label>Employer KRA PIN</label><input type="text" name="tax_pin" value="<?php echo htmlspecialchars((string)$cfg['tax_pin']); ?>"></div>
            <div class="form-group"><label>Payslip footer note</label><input type="text" name="payslip_footer" value="<?php echo htmlspecialchars((string)$cfg['payslip_footer']); ?>"></div>
        </div>
        <label style="display:flex;align-items:center;gap:8px;font-size:12.5px;margin:4px 0"><input type="checkbox" name="paye_enabled" value="1" <?php echo $cfg['paye_enabled'] === '1' ? 'checked' : ''; ?>> Apply PAYE</label>
        <label style="display:flex;align-items:center;gap:8px;font-size:12.5px;margin-bottom:10px"><input type="checkbox" name="nssf_enabled" value="1" <?php echo $cfg['nssf_enabled'] === '1' ? 'checked' : ''; ?>> Apply NSSF</label>
        <button type="submit" class="mbtn primary"><span class="mi mi-done"></span> Save settings</button>
    </form>
</div>

<div class="card">
    <div class="card-header">
        <div><h3 class="card-title">PAYE tax bands</h3><p class="card-sub">Progressive rates applied to taxable pay</p></div>
        <button type="button" class="mbtn primary" onclick="newBand()"><span class="mi mi-add"></span> Add band</button>
    </div>
    <div class="table-container">
        <table class="data-table">
            <thead><tr><th class="num">From</th><th class="num">To</th><th class="num">Rate %</th><th></th></tr></thead>
            <tbody>
                <?php if (empty($bands)): ?><tr><td colspan="4">No tax bands configured.</td></tr><?php endif; ?>
                <?php foreach ($bands as $b): ?>
                <tr>
                    <td class="num"><?php echo payroll_fmt($b['band_min']); ?></td>
                    <td class="num"><?php echo $b['band_max'] === null || $b['band_max'] === '' ? '∞' : payroll_fmt($b['band_max']); ?></td>
                    <td class="num"><?php echo payroll_fmt($b['rate']); ?></td>
                    <td>
                        <button type="button" class="action-btn" title="Edit"
                            data-row='<?php echo htmlspecialchars(json_encode($b), ENT_QUOTES); ?>' onclick="editBand(this)"><span class="mi mi-edit"></span></button>
                        <form method="POST" style="display:inline" onsubmit="return confirm('Remove this band?');">
                            <input type="hidden" name="action" value="delete_band">
                            <input type="hidden" name="id" value="<?php echo (int)$b['id']; ?>">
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
        <div><h3 class="card-title">Fixed &amp; statutory deductions</h3><p class="card-sub">SHIF, Housing Levy, Pension and any other fixed deductions</p></div>
        <button type="button" class="mbtn primary" onclick="newStatutory()"><span class="mi mi-add"></span> Add deduction</button>
    </div>
    <div class="table-container">
        <table class="data-table">
            <thead><tr><th>Name</th><th>Type</th><th class="num">Rate %</th><th class="num">Amount</th><th>Base</th><th class="num">Min</th><th>Status</th><th></th></tr></thead>
            <tbody>
                <?php if (empty($statut)): ?><tr><td colspan="8">No statutory deductions configured.</td></tr><?php endif; ?>
                <?php foreach ($statut as $s): ?>
                <tr>
                    <td><?php echo htmlspecialchars((string)$s['name']); ?></td>
                    <td><?php echo htmlspecialchars(ucfirst((string)$s['calc_type'])); ?></td>
                    <td class="num"><?php echo $s['calc_type'] === 'percent' ? payroll_fmt($s['rate']) : '-'; ?></td>
                    <td class="num"><?php echo $s['calc_type'] === 'fixed' ? payroll_fmt($s['amount']) : '-'; ?></td>
                    <td><?php echo htmlspecialchars(ucfirst((string)$s['base'])); ?></td>
                    <td class="num"><?php echo (float)$s['min_amount'] > 0 ? payroll_fmt($s['min_amount']) : '-'; ?></td>
                    <td><?php echo $s['enabled'] ? '<span class="badge is-active">On</span>' : '<span class="badge">Off</span>'; ?></td>
                    <td>
                        <button type="button" class="action-btn" title="Edit"
                            data-row='<?php echo htmlspecialchars(json_encode($s), ENT_QUOTES); ?>' onclick="editStatutory(this)"><span class="mi mi-edit"></span></button>
                        <form method="POST" style="display:inline" onsubmit="return confirm('Remove this deduction?');">
                            <input type="hidden" name="action" value="delete_statutory">
                            <input type="hidden" name="id" value="<?php echo (int)$s['id']; ?>">
                            <button type="submit" class="action-btn" title="Delete"><span class="mi mi-delete"></span></button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Band modal -->
<div id="bandModal" class="modal">
    <div class="modal-content">
        <div class="modal-header"><h3 class="modal-title">PAYE band</h3>
            <button type="button" class="close-btn" onclick="closeModal('bandModal')"><span class="mi mi-close"></span></button></div>
        <form method="POST">
            <input type="hidden" name="action" value="save_band">
            <input type="hidden" name="id" id="bdId">
            <div class="modal-body">
                <div class="form-row">
                    <div class="form-group"><label>From</label><input type="number" step="0.01" name="band_min" id="bdMin" required></div>
                    <div class="form-group"><label>To (blank = no limit)</label><input type="number" step="0.01" name="band_max" id="bdMax"></div>
                </div>
                <div class="form-group"><label>Rate (%)</label><input type="number" step="0.001" name="rate" id="bdRate" required></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="mbtn ghost" onclick="closeModal('bandModal')">Cancel</button>
                <button type="submit" class="mbtn primary">Save</button>
            </div>
        </form>
    </div>
</div>

<!-- Statutory modal -->
<div id="statModal" class="modal">
    <div class="modal-content">
        <div class="modal-header"><h3 class="modal-title">Statutory / fixed deduction</h3>
            <button type="button" class="close-btn" onclick="closeModal('statModal')"><span class="mi mi-close"></span></button></div>
        <form method="POST">
            <input type="hidden" name="action" value="save_statutory">
            <input type="hidden" name="id" id="stId">
            <div class="modal-body">
                <div class="form-row">
                    <div class="form-group"><label>Name</label><input type="text" name="name" id="stName" required></div>
                    <div class="form-group"><label>Code</label><input type="text" name="code" id="stCode"></div>
                </div>
                <div class="form-row">
                    <div class="form-group"><label>Calculation</label><select name="calc_type" id="stType"><option value="percent">Percent of base</option><option value="fixed">Fixed amount</option></select></div>
                    <div class="form-group"><label>Base</label><select name="base" id="stBase"><option value="gross">Gross pay</option><option value="basic">Basic salary</option></select></div>
                </div>
                <div class="form-row-3">
                    <div class="form-group"><label>Rate %</label><input type="number" step="0.001" name="rate" id="stRate" value="0"></div>
                    <div class="form-group"><label>Fixed amount</label><input type="number" step="0.01" name="amount" id="stAmount" value="0"></div>
                    <div class="form-group"><label>Minimum</label><input type="number" step="0.01" name="min_amount" id="stMin" value="0"></div>
                </div>
                <label style="display:flex;align-items:center;gap:8px;font-size:12.5px"><input type="checkbox" name="enabled" id="stEnabled" value="1" checked> Enabled</label>
            </div>
            <div class="modal-footer">
                <button type="button" class="mbtn ghost" onclick="closeModal('statModal')">Cancel</button>
                <button type="submit" class="mbtn primary">Save</button>
            </div>
        </form>
    </div>
</div>

<script>
function openModal(id){ document.getElementById(id).classList.add('show'); }
function closeModal(id){ document.getElementById(id).classList.remove('show'); }
function newBand(){
    document.getElementById('bdId').value = 0;
    document.getElementById('bdMin').value = '';
    document.getElementById('bdMax').value = '';
    document.getElementById('bdRate').value = '';
    openModal('bandModal');
}
function editBand(btn){
    var d = JSON.parse(btn.getAttribute('data-row'));
    document.getElementById('bdId').value = d.id;
    document.getElementById('bdMin').value = d.band_min;
    document.getElementById('bdMax').value = d.band_max === null ? '' : d.band_max;
    document.getElementById('bdRate').value = d.rate;
    openModal('bandModal');
}
function newStatutory(){
    document.getElementById('stId').value = 0;
    ['stName','stCode'].forEach(function(i){ document.getElementById(i).value = ''; });
    document.getElementById('stRate').value = '0';
    document.getElementById('stAmount').value = '0';
    document.getElementById('stMin').value = '0';
    document.getElementById('stType').value = 'percent';
    document.getElementById('stBase').value = 'gross';
    document.getElementById('stEnabled').checked = true;
    openModal('statModal');
}
function editStatutory(btn){
    var d = JSON.parse(btn.getAttribute('data-row'));
    document.getElementById('stId').value = d.id;
    document.getElementById('stName').value = d.name || '';
    document.getElementById('stCode').value = d.code || '';
    document.getElementById('stType').value = d.calc_type || 'percent';
    document.getElementById('stBase').value = d.base || 'gross';
    document.getElementById('stRate').value = d.rate;
    document.getElementById('stAmount').value = d.amount;
    document.getElementById('stMin').value = d.min_amount;
    document.getElementById('stEnabled').checked = Number(d.enabled) === 1;
    openModal('statModal');
}
document.addEventListener('click', function(e){ if (e.target.classList.contains('modal')) { e.target.classList.remove('show'); } });
</script>

<?php include 'includes/footer.php'; ?>
