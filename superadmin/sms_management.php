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

                // School log. sms_logs.recipient_type is varchar(7) and
                // recipient_id / phone_number are NOT NULL with no default,
                // so keep the type short and pass the required columns.
                $school_db->prepare("
                    INSERT INTO sms_logs (recipient_type, recipient_id, recipients_count, phone_number, message, status, cost, sent_at)
                    VALUES ('admin', 0, 1, '', ?, 'completed', ?, NOW())
                ")->execute(["Admin recharge: +{$credits} credits. Notes: {$notes}", $credits]);

                // Superadmin audit log
                logSuperAdminActivity($db, 'sms_recharge',
                    "Recharged {$credits} credits to {$school_database}. New balance: {$new_balance}."
                    . ($notes !== '' ? " Notes: {$notes}" : ''));

                $message = "Successfully added {$credits} SMS credits to <strong>{$school_database}</strong>. New balance: <strong>" . number_format($new_balance) . "</strong>";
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
                    INSERT INTO sms_logs (recipient_type, recipient_id, recipients_count, phone_number, message, status, cost, sent_at)
                    VALUES ('admin', 0, 1, '', ?, 'completed', ?, NOW())
                ")->execute(["Admin deduction: -{$credits} credits. Notes: {$notes}", $credits]);

                // Superadmin audit log
                logSuperAdminActivity($db, 'sms_deduct',
                    "Deducted {$credits} credits from {$school_database}. New balance: {$new_balance}."
                    . ($notes !== '' ? " Notes: {$notes}" : ''));

                $message = "Successfully deducted {$credits} SMS credits from <strong>{$school_database}</strong>. New balance: <strong>" . number_format($new_balance) . "</strong>";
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
                    INSERT INTO sms_logs (recipient_type, recipient_id, recipients_count, phone_number, message, status, cost, sent_at)
                    VALUES ('admin', 0, 1, '', ?, 'completed', 0, NOW())
                ")->execute(["Admin reset balance to 0 (was {$old_balance}). Notes: {$notes}"]);

                // Superadmin audit log
                logSuperAdminActivity($db, 'sms_reset',
                    "Reset {$school_database} SMS balance to 0 (was {$old_balance})."
                    . ($notes !== '' ? " Notes: {$notes}" : ''));

                $message = "SMS balance for <strong>{$school_database}</strong> has been reset to <strong>0</strong> (was {$old_balance}).";
                $message_type = 'success';

            } catch (Exception $e) {
                $message = "Error resetting SMS balance: " . $e->getMessage();
                $message_type = 'error';
            }
            break;
    }
}

// ── Load schools + balances ─────────────────────────────────────────────────
// `schools.is_active` is the real column (there is no `status` column), and
// `database_name` is the join key that points at each school's own database.
$schools = [];
try {
    $stmt = $db->query("SELECT database_name, school_name FROM schools WHERE is_active = 1 ORDER BY school_name");
    $schools = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log('sms_management.php school list failed: ' . $e->getMessage());
    $message = 'Could not load the school list: ' . $e->getMessage();
    $message_type = 'error';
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
    .sms-page { width: 100%; }

    /* ── Base cards ─────────────────────────────────────────────────────── */
    .card {
        background: var(--mono-surface);
        border: 1px solid var(--mono-border);
        border-radius: 10px;
        padding: 20px;
        margin-bottom: 18px;
        box-shadow: var(--mono-shadow);
    }
    .card-title {
        font-size: 14px;
        font-weight: 600;
        margin: 0 0 16px;
        display: flex;
        align-items: center;
        gap: 8px;
        color: var(--mono-text);
    }
    .card-title .mi { font-size: 18px; }

    /* ── Tabs ───────────────────────────────────────────────────────────── */
    .tabs {
        display: flex;
        gap: 4px;
        border-bottom: 1px solid var(--mono-border);
        margin-bottom: 18px;
        flex-wrap: wrap;
    }
    .tab-btn {
        padding: 8px 14px;
        border: none;
        background: none;
        font-size: 12.5px;
        font-weight: 600;
        font-family: inherit;
        cursor: pointer;
        color: var(--mono-muted);
        border-bottom: 2px solid transparent;
        margin-bottom: -1px;
        display: flex;
        align-items: center;
        gap: 6px;
        transition: all .15s ease;
    }
    .tab-btn .mi { font-size: 16px; }
    .tab-btn:hover { background: var(--mono-hover); color: var(--mono-text); }
    .tab-btn.active,
    .tab-btn.tab-deduct.active,
    .tab-btn.tab-reset.active {
        color: var(--mono-text);
        border-bottom-color: var(--mono-border-strong);
    }
    .tab-panel { display: none; }
    .tab-panel.active { display: block; }

    /* ── Form controls ──────────────────────────────────────────────────── */
    .form-group { margin-bottom: 14px; }
    .form-group label {
        display: block;
        font-size: 10.5px;
        font-weight: 600;
        color: var(--mono-muted);
        margin-bottom: 4px;
        text-transform: uppercase;
        letter-spacing: .5px;
    }
    .form-control {
        width: 100%;
        height: 32px;
        padding: 0 10px;
        border: 1px solid var(--mono-border);
        border-radius: 7px;
        font-size: 12.5px;
        font-family: inherit;
        background: var(--mono-surface);
        color: var(--mono-text);
        box-sizing: border-box;
    }
    textarea.form-control { height: auto; padding: 8px 10px; resize: vertical; }
    .form-control:focus,
    .form-control.deduct:focus,
    .form-control.reset-ctrl:focus {
        outline: none;
        border-color: var(--mono-border-strong);
        box-shadow: 0 0 0 2px var(--mono-ring);
    }

    .form-row {
        display: grid;
        grid-template-columns: 2fr 1fr;
        gap: 14px;
    }
    @media (max-width: 768px) { .form-row { grid-template-columns: 1fr; } }

    /* ── Secondary button ───────────────────────────────────────────────── */
    .btn.btn-secondary {
        background: transparent !important;
        color: var(--mono-text) !important;
        border: 1px solid var(--mono-border-strong) !important;
    }
    .btn.btn-secondary:hover { background: var(--mono-hover) !important; }

    /* ── Alert ──────────────────────────────────────────────────────────── */
    .alert {
        padding: 11px 14px;
        border-radius: 8px;
        margin-bottom: 16px;
        font-size: 12.5px;
        display: flex;
        align-items: flex-start;
        gap: 9px;
        line-height: 1.5;
    }
    .alert .mi { font-size: 17px; flex-shrink: 0; }

    /* ── School balance cards ───────────────────────────────────────────── */
    .schools-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(230px, 1fr));
        gap: 12px;
    }
    .school-card {
        background: var(--mono-surface);
        border: 1px solid var(--mono-border);
        border-left: 3px solid var(--mono-border-strong) !important;
        border-radius: 9px;
        padding: 14px 16px;
    }
    .school-name   { font-size: 14px; font-weight: 600; color: var(--mono-text); margin-bottom: 3px; }
    .school-db     { font-size: 11px; color: var(--mono-muted); font-family: monospace; margin-bottom: 10px; }
    .balance-num   { font-size: 26px; font-weight: 700; color: var(--mono-text) !important; display: flex; align-items: center; gap: 6px; line-height: 1.1; }
    .balance-label { font-size: 11px; color: var(--mono-muted); margin-top: 2px; }
    .balance-zero  { color: var(--mono-muted) !important; }

    /* ── Reset warning box ──────────────────────────────────────────────── */
    .reset-warning {
        background: var(--mono-surface-2);
        border: 1px solid var(--mono-border);
        border-left: 4px solid var(--mono-border-strong) !important;
        border-radius: 8px;
        padding: 12px 14px;
        margin-bottom: 16px;
        display: flex;
        gap: 10px;
        align-items: flex-start;
        font-size: 12.5px;
        color: var(--mono-text-2);
        line-height: 1.6;
    }
    .reset-warning .mi { font-size: 18px; color: var(--mono-text); flex-shrink: 0; }
    .reset-warning code {
        background: var(--mono-surface);
        border: 1px solid var(--mono-border);
        border-radius: 4px;
        padding: 1px 6px;
        font-size: 12px;
    }
</style>

<div class="sms-page">

<?php if ($message): ?>
<div class="alert <?php echo $message_type; ?>">
    <span class="mi <?php echo $message_type === 'success' ? 'mi-check_circle' : 'mi-error'; ?>" style="font-size:17px;flex-shrink:0;"></span>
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
            <span class="mi mi-warning" style="font-size:18px;flex-shrink:0;"></span>
            <div>
                <strong>This action sets the school's SMS balance to exactly 0.</strong><br>
                It cannot be undone. To confirm, select a school, type <code>RESET</code> in the confirmation field below, then click the button.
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

</div><!-- /.sms-page -->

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
