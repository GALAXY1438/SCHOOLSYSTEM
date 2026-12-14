<?php
require_once 'config/database.php';
require_once 'config/session.php';

requireSuperAdminLogin();

function sanitize($input) {
    return htmlspecialchars(trim($input), ENT_QUOTES, 'UTF-8');
}

$db = (new SuperAdminDatabase())->connect();
if (!$db) die("Database connection failed!");

$message      = '';
$message_type = '';

// ── Handle POST actions ──────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {

    $school_database = sanitize($_POST['school_database'] ?? '');
    $notes           = sanitize($_POST['notes'] ?? '');

    switch ($_POST['action']) {

        // ── RECHARGE ──────────────────────────────────────────────────────────
        case 'recharge_sms':
            $credits = (int)($_POST['credits'] ?? 0);

            if (empty($school_database) || $credits <= 0) {
                $message = "Please select a school and enter a valid credits amount.";
                $message_type = 'error';
                break;
            }

            try {
                $school_db = (new SchoolDatabase($school_database))->connect();
                if (!$school_db) throw new Exception("Could not connect to school database.");

                $stmt = $school_db->query("SELECT school_sms_balance FROM school_settings LIMIT 1");
                $current = (int)($stmt->fetchColumn() ?: 0);
                $new_balance = $current + $credits;

                $stmt = $school_db->prepare("UPDATE school_settings SET school_sms_balance = ? WHERE id = 1");
                $stmt->execute([$new_balance]);

                if ($stmt->rowCount() === 0) {
                    $school_db->prepare("INSERT INTO school_settings (school_sms_balance) VALUES (?)")->execute([$credits]);
                    $new_balance = $credits;
                }

                // School log
                $school_db->prepare("
                    INSERT INTO sms_logs (recipient_type, recipients_count, message, status, cost, sent_at)
                    VALUES ('admin_recharge', 1, ?, 'completed', ?, NOW())
                ")->execute(["Admin recharge: +{$credits} credits. Notes: {$notes}", $credits]);

                // Superadmin log
                try {
                    $db->prepare("
                        INSERT INTO admin_actions (admin_id, action_type, target_school, details, created_at)
                        VALUES (?, 'sms_recharge', ?, ?, NOW())
                    ")->execute([getSuperAdminId(), $school_database,
                        "Recharged {$credits} credits. New balance: {$new_balance}. Notes: {$notes}"]);
                } catch (Exception $ignored) {}

                $message = "✅ Successfully added {$credits} SMS credits to <strong>{$school_database}</strong>. New balance: <strong>" . number_format($new_balance) . "</strong>";
                $message_type = 'success';

            } catch (Exception $e) {
                $message = "Error recharging SMS credits: " . $e->getMessage();
                $message_type = 'error';
            }
            break;

        // ── DEDUCT ────────────────────────────────────────────────────────────
        case 'deduct_sms':
            $credits = (int)($_POST['credits'] ?? 0);

            if (empty($school_database) || $credits <= 0) {
                $message = "Please select a school and enter a valid credits amount to deduct.";
                $message_type = 'error';
                break;
            }

            try {
                $school_db = (new SchoolDatabase($school_database))->connect();
                if (!$school_db) throw new Exception("Could not connect to school database.");

                $stmt = $school_db->query("SELECT school_sms_balance FROM school_settings LIMIT 1");
                $current = (int)($stmt->fetchColumn() ?: 0);

                if ($credits > $current) {
                    $message = "Cannot deduct {$credits} credits — current balance is only " . number_format($current) . ".";
                    $message_type = 'error';
                    break;
                }

                $new_balance = $current - $credits;

                $school_db->prepare("UPDATE school_settings SET school_sms_balance = ? WHERE id = 1")
                           ->execute([$new_balance]);

                // School log
                $school_db->prepare("
                    INSERT INTO sms_logs (recipient_type, recipients_count, message, status, cost, sent_at)
                    VALUES ('admin_deduct', 1, ?, 'completed', ?, NOW())
                ")->execute(["Admin deduction: -{$credits} credits. Notes: {$notes}", $credits]);

                // Superadmin log
                try {
                    $db->prepare("
                        INSERT INTO admin_actions (admin_id, action_type, target_school, details, created_at)
                        VALUES (?, 'sms_deduct', ?, ?, NOW())
                    ")->execute([getSuperAdminId(), $school_database,
                        "Deducted {$credits} credits. New balance: {$new_balance}. Notes: {$notes}"]);
                } catch (Exception $ignored) {}

                $message = "✅ Successfully deducted {$credits} SMS credits from <strong>{$school_database}</strong>. New balance: <strong>" . number_format($new_balance) . "</strong>";
                $message_type = 'success';

            } catch (Exception $e) {
                $message = "Error deducting SMS credits: " . $e->getMessage();
                $message_type = 'error';
            }
            break;

        // ── RESET ─────────────────────────────────────────────────────────────
        case 'reset_sms':
            if (empty($school_database)) {
                $message = "Please select a school to reset.";
                $message_type = 'error';
                break;
            }

            // Require the typed confirmation word
            $confirm_word = trim($_POST['confirm_reset'] ?? '');
            if (strtoupper($confirm_word) !== 'RESET') {
                $message = "Reset cancelled — you must type RESET to confirm.";
                $message_type = 'error';
                break;
            }

            try {
                $school_db = (new SchoolDatabase($school_database))->connect();
                if (!$school_db) throw new Exception("Could not connect to school database.");

                $stmt = $school_db->query("SELECT school_sms_balance FROM school_settings LIMIT 1");
                $old_balance = (int)($stmt->fetchColumn() ?: 0);

                $school_db->prepare("UPDATE school_settings SET school_sms_balance = 0 WHERE id = 1")->execute();

                // School log
                $school_db->prepare("
                    INSERT INTO sms_logs (recipient_type, recipients_count, message, status, cost, sent_at)
                    VALUES ('admin_reset', 1, ?, 'completed', 0, NOW())
                ")->execute(["Admin reset balance to 0 (was {$old_balance}). Notes: {$notes}"]);

                // Superadmin log
                try {
                    $db->prepare("
                        INSERT INTO admin_actions (admin_id, action_type, target_school, details, created_at)
                        VALUES (?, 'sms_reset', ?, ?, NOW())
                    ")->execute([getSuperAdminId(), $school_database,
                        "Reset SMS balance to 0 (was {$old_balance}). Notes: {$notes}"]);
                } catch (Exception $ignored) {}

                $message = "✅ SMS balance for <strong>{$school_database}</strong> has been reset to <strong>0</strong> (was {$old_balance}).";
                $message_type = 'success';

            } catch (Exception $e) {
                $message = "Error resetting SMS balance: " . $e->getMessage();
                $message_type = 'error';
            }
            break;
    }
}

// ── Load schools + balances ─────────────────────────────────────────────────
$schools = [];
try {
    $stmt = $db->query("SELECT database_name, school_name FROM schools WHERE status = 'active' ORDER BY school_name");
    $schools = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $schools = [
        ['database_name' => 'mainschool', 'school_name' => 'Main School (Template)'],
        ['database_name' => 'sms1',       'school_name' => 'SMS School'],
    ];
}

$school_balances = [];
foreach ($schools as $school) {
    try {
        $school_db = (new SchoolDatabase($school['database_name']))->connect();
        $balance   = 0;
        if ($school_db) {
            $stmt    = $school_db->query("SELECT school_sms_balance FROM school_settings LIMIT 1");
            $balance = (int)($stmt->fetchColumn() ?: 0);
        }
        $school_balances[$school['database_name']] = $balance;
    } catch (Exception $e) {
        $school_balances[$school['database_name']] = 0;
    }
}

$page_title = "SMS Management";
include 'includes/header.php';
?>

<style>
/* ── Base cards ─────────────────────────────────────────────────────────── */
.card {
    background: white;
    border-radius: 8px;
    padding: 24px;
    margin-bottom: 24px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}
.card-title {
    font-size: 18px;
    font-weight: 500;
    margin-bottom: 20px;
    display: flex;
    align-items: center;
    gap: 8px;
    color: #202124;
}

/* ── Tabs ───────────────────────────────────────────────────────────────── */
.tabs {
    display: flex;
    gap: 4px;
    border-bottom: 2px solid #e0e0e0;
    margin-bottom: 24px;
    flex-wrap: wrap;
}
.tab-btn {
    padding: 10px 20px;
    border: none;
    background: none;
    font-size: 14px;
    font-weight: 500;
    font-family: 'Segoe UI', 'Segoe UI Variable', system-ui, -apple-system, BlinkMacSystemFont, 'Inter', Roboto, 'Helvetica Neue', Arial, sans-serif;
    cursor: pointer;
    color: #5f6368;
    border-bottom: 3px solid transparent;
    margin-bottom: -2px;
    display: flex;
    align-items: center;
    gap: 6px;
    transition: all 0.2s;
    border-radius: 4px 4px 0 0;
}
.tab-btn:hover { background: #f5f5f5; color: #202124; }
.tab-btn.active { color: #1976d2; border-bottom-color: #1976d2; }
.tab-btn.tab-deduct.active  { color: #f57c00; border-bottom-color: #f57c00; }
.tab-btn.tab-reset.active   { color: #d32f2f; border-bottom-color: #d32f2f; }
.tab-panel { display: none; }
.tab-panel.active { display: block; }

/* ── Form controls ──────────────────────────────────────────────────────── */
.form-group { margin-bottom: 18px; }
.form-group label {
    display: block;
    font-size: 13px;
    font-weight: 500;
    color: #5f6368;
    margin-bottom: 6px;
    text-transform: uppercase;
    letter-spacing: 0.4px;
}
.form-control {
    width: 100%;
    padding: 12px 14px;
    border: 1px solid #dadce0;
    border-radius: 4px;
    font-size: 14px;
    font-family: 'Segoe UI', 'Segoe UI Variable', system-ui, -apple-system, BlinkMacSystemFont, 'Inter', Roboto, 'Helvetica Neue', Arial, sans-serif;
    transition: border-color 0.2s;
    background: #fafafa;
    box-sizing: border-box;
}
.form-control:focus {
    outline: none;
    background: white;
    box-shadow: 0 0 0 3px rgba(25,118,210,0.12);
    border-color: #1976d2;
}
.form-control.deduct:focus  { border-color: #f57c00; box-shadow: 0 0 0 3px rgba(245,124,0,0.12); }
.form-control.reset-ctrl:focus { border-color: #d32f2f; box-shadow: 0 0 0 3px rgba(211,47,47,0.12); }

.form-row {
    display: grid;
    grid-template-columns: 2fr 1fr;
    gap: 16px;
}
@media (max-width: 768px) { .form-row { grid-template-columns: 1fr; } }

/* ── Buttons ────────────────────────────────────────────────────────────── */
.btn {
    padding: 12px 24px;
    border: none;
    border-radius: 4px;
    font-size: 14px;
    font-weight: 500;
    font-family: 'Segoe UI', 'Segoe UI Variable', system-ui, -apple-system, BlinkMacSystemFont, 'Inter', Roboto, 'Helvetica Neue', Arial, sans-serif;
    cursor: pointer;
    transition: all 0.2s;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    text-decoration: none;
    letter-spacing: 0.3px;
}
.btn-primary  { background: #1976d2; color: white; }
.btn-primary:hover  { background: #1565c0; box-shadow: 0 2px 8px rgba(0,0,0,0.2); }
.btn-warning  { background: #f57c00; color: white; }
.btn-warning:hover  { background: #e65100; box-shadow: 0 2px 8px rgba(0,0,0,0.2); }
.btn-danger   { background: #d32f2f; color: white; }
.btn-danger:hover   { background: #b71c1c; box-shadow: 0 2px 8px rgba(0,0,0,0.2); }
.btn-secondary { background: #f5f5f5; color: #5f6368; border: 1px solid #dadce0; }
.btn-secondary:hover { background: #e0e0e0; }

/* ── Alert ──────────────────────────────────────────────────────────────── */
.alert {
    padding: 14px 18px;
    border-radius: 4px;
    margin-bottom: 20px;
    font-size: 14px;
    display: flex;
    align-items: flex-start;
    gap: 10px;
    line-height: 1.5;
}
.alert.success { background: #e8f5e9; color: #1b5e20; border-left: 4px solid #4caf50; }
.alert.error   { background: #ffebee; color: #b71c1c; border-left: 4px solid #f44336; }

/* ── School balance cards ───────────────────────────────────────────────── */
.schools-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
    gap: 16px;
}
.school-card {
    background: #fffde7;
    border-radius: 8px;
    padding: 20px;
    border-left: 4px solid #f57c00;
    position: relative;
}
.school-name   { font-size: 15px; font-weight: 600; color: #202124; margin-bottom: 4px; }
.school-db     { font-size: 11px; color: #9e9e9e; font-family: monospace; margin-bottom: 12px; }
.balance-num   { font-size: 28px; font-weight: 700; color: #f57c00; display: flex; align-items: center; gap: 6px; }
.balance-label { font-size: 12px; color: #757575; margin-top: 4px; }
.balance-zero  { color: #bdbdbd; }

/* ── Reset warning box ──────────────────────────────────────────────────── */
.reset-warning {
    background: #fff3e0;
    border: 1px solid #ffcc80;
    border-radius: 6px;
    padding: 14px 16px;
    margin-bottom: 20px;
    display: flex;
    gap: 10px;
    align-items: flex-start;
    font-size: 13px;
    color: #e65100;
    line-height: 1.6;
}
</style>

<div style="padding: 24px;">

<?php if ($message): ?>
<div class="alert <?php echo $message_type; ?>">
    <span class="mi <?php echo $message_type === 'success' ? 'mi-check_circle' : 'mi-error'; ?>" style="font-size:20px;flex-shrink:0;"></span>
    <span><?php echo $message; ?></span>
</div>
<?php endif; ?>

<!-- ── School SMS Balances ── -->
<div class="card">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;">
        <h2 class="card-title" style="margin:0;">
            <span class="mi mi-account_balance_wallet"></span>
            School SMS Balances
        </h2>
        <a href="sms_payment_settings.php" class="btn btn-secondary">
            <span class="mi mi-settings" style="font-size:18px;"></span>
            Payment Settings
        </a>
    </div>
    <div class="schools-grid">
        <?php foreach ($schools as $school): 
            $bal = $school_balances[$school['database_name']]; ?>
        <div class="school-card">
            <div class="school-name"><?php echo htmlspecialchars($school['school_name']); ?></div>
            <div class="school-db"><?php echo htmlspecialchars($school['database_name']); ?></div>
            <div class="balance-num <?php echo $bal == 0 ? 'balance-zero' : ''; ?>">
                <span class="mi mi-sms" style="font-size:22px;"></span>
                <?php echo number_format($bal); ?>
            </div>
            <div class="balance-label">SMS Credits Available</div>
        </div>
        <?php endforeach; ?>
    </div>
</div>

<!-- ── Manage Credits (Tabbed) ── -->
<div class="card">
    <h2 class="card-title">
        <span class="mi mi-manage_accounts"></span>
        Manage SMS Credits
    </h2>

    <!-- Tabs -->
    <div class="tabs">
        <button class="tab-btn active" onclick="switchTab('recharge', this)">
            <span class="mi mi-add_card" style="font-size:18px;"></span>
            Recharge
        </button>
        <button class="tab-btn tab-deduct" onclick="switchTab('deduct', this)">
            <span class="mi mi-remove_circle_outline" style="font-size:18px;"></span>
            Deduct
        </button>
        <button class="tab-btn tab-reset" onclick="switchTab('reset', this)">
            <span class="mi mi-restart_alt" style="font-size:18px;"></span>
            Reset to Zero
        </button>
    </div>

    <!-- ── TAB: RECHARGE ── -->
    <div id="tab-recharge" class="tab-panel active">
        <form method="POST" action="">
            <input type="hidden" name="action" value="recharge_sms">
            <div class="form-row">
                <div class="form-group">
                    <label>Select School</label>
                    <select name="school_database" class="form-control" required>
                        <option value="">Choose a school…</option>
                        <?php foreach ($schools as $s): ?>
                        <option value="<?php echo htmlspecialchars($s['database_name']); ?>">
                            <?php echo htmlspecialchars($s['school_name']); ?>
                            (<?php echo number_format($school_balances[$s['database_name']]); ?> credits)
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Credits to Add</label>
                    <input type="number" name="credits" class="form-control" min="1" max="100000" placeholder="e.g. 500" required>
                </div>
            </div>
            <div class="form-group">
                <label>Notes (Optional)</label>
                <textarea name="notes" class="form-control" rows="2" placeholder="Payment reference, reason, etc."></textarea>
            </div>
            <button type="submit" class="btn btn-primary">
                <span class="mi mi-add"></span>
                Recharge SMS Credits
            </button>
        </form>
    </div>

    <!-- ── TAB: DEDUCT ── -->
    <div id="tab-deduct" class="tab-panel">
        <form method="POST" action="">
            <input type="hidden" name="action" value="deduct_sms">
            <div class="form-row">
                <div class="form-group">
                    <label>Select School</label>
                    <select name="school_database" class="form-control deduct" required>
                        <option value="">Choose a school…</option>
                        <?php foreach ($schools as $s): ?>
                        <option value="<?php echo htmlspecialchars($s['database_name']); ?>">
                            <?php echo htmlspecialchars($s['school_name']); ?>
                            (<?php echo number_format($school_balances[$s['database_name']]); ?> credits)
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Credits to Deduct</label>
                    <input type="number" name="credits" class="form-control deduct" min="1" max="100000" placeholder="e.g. 50" required>
                </div>
            </div>
            <div class="form-group">
                <label>Reason (Optional)</label>
                <textarea name="notes" class="form-control deduct" rows="2" placeholder="Reason for deduction…"></textarea>
            </div>
            <button type="submit" class="btn btn-warning"
                onclick="return confirm('Are you sure you want to DEDUCT credits from this school?')">
                <span class="mi mi-remove_circle_outline"></span>
                Deduct SMS Credits
            </button>
        </form>
    </div>

    <!-- ── TAB: RESET ── -->
    <div id="tab-reset" class="tab-panel">
        <div class="reset-warning">
            <span class="mi mi-warning" style="font-size:22px;flex-shrink:0;"></span>
            <div>
                <strong>This action sets the school's SMS balance to exactly 0.</strong><br>
                It cannot be undone. To confirm, select a school, type <code style="background:#ffe0b2;padding:1px 5px;border-radius:3px;">RESET</code> in the confirmation field below, then click the button.
            </div>
        </div>
        <form method="POST" action=""
              onsubmit="return confirmReset(this)">
            <input type="hidden" name="action" value="reset_sms">
            <div class="form-row">
                <div class="form-group">
                    <label>Select School</label>
                    <select name="school_database" class="form-control reset-ctrl" required>
                        <option value="">Choose a school…</option>
                        <?php foreach ($schools as $s): ?>
                        <option value="<?php echo htmlspecialchars($s['database_name']); ?>">
                            <?php echo htmlspecialchars($s['school_name']); ?>
                            (<?php echo number_format($school_balances[$s['database_name']]); ?> credits)
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Type RESET to confirm</label>
                    <input type="text" name="confirm_reset" class="form-control reset-ctrl"
                           placeholder="Type RESET" autocomplete="off" required>
                </div>
            </div>
            <div class="form-group">
                <label>Reason (Optional)</label>
                <textarea name="notes" class="form-control reset-ctrl" rows="2" placeholder="Reason for reset…"></textarea>
            </div>
            <button type="submit" class="btn btn-danger">
                <span class="mi mi-restart_alt"></span>
                Reset Balance to Zero
            </button>
        </form>
    </div>
</div>

</div><!-- /padding wrapper -->

<script>
// ── Tab switcher ────────────────────────────────────────────────────────────
function switchTab(name, btn) {
    document.querySelectorAll('.tab-panel').forEach(p => p.classList.remove('active'));
    document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
    document.getElementById('tab-' + name).classList.add('active');
    btn.classList.add('active');
}

// ── Reset confirmation ──────────────────────────────────────────────────────
function confirmReset(form) {
    const school = form.school_database.value;
    const word   = form.confirm_reset.value.trim().toUpperCase();
    if (word !== 'RESET') {
        alert('You must type RESET (in capitals) to confirm.');
        return false;
    }
    return confirm('⚠️ This will set the SMS balance of "' + school + '" to ZERO.\n\nAre you absolutely sure?');
}

// ── Auto-refresh every 60 s ─────────────────────────────────────────────────
setInterval(() => location.reload(), 60000);
</script>

<?php include 'includes/footer.php'; ?>
