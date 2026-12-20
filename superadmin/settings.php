<?php
require_once 'config/database.php';
require_once 'config/session.php';

requireSuperAdminLogin();

$conn = (new SuperAdminDatabase())->connect();
if (!$conn) {
    exit('Database connection failed.');
}

$success_message = '';
$error_message = '';

// Create system_settings table if it doesn't exist
try {
    $conn->exec("CREATE TABLE IF NOT EXISTS system_settings (
        id SERIAL PRIMARY KEY,
        setting_key VARCHAR(100) UNIQUE NOT NULL,
        setting_value TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
} catch (Exception $e) {}

$upsert_setting = $conn->prepare(
    "INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?)
     ON CONFLICT (setting_key) DO UPDATE
     SET setting_value = EXCLUDED.setting_value, updated_at = CURRENT_TIMESTAMP"
);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    try {
        switch ($_POST['action']) {

            case 'update_system_settings':
                $system_name  = trim($_POST['system_name'] ?? '');
                $system_email = trim($_POST['system_email'] ?? '');
                $system_phone = trim($_POST['system_phone'] ?? '');

                if ($system_name === '') {
                    throw new Exception('System name is required.');
                }
                if ($system_email !== '' && !filter_var($system_email, FILTER_VALIDATE_EMAIL)) {
                    throw new Exception('Please enter a valid contact email address.');
                }

                $settings = [
                    'system_name'      => $system_name,
                    'system_email'     => $system_email,
                    'system_phone'     => $system_phone,
                    'maintenance_mode' => isset($_POST['maintenance_mode']) ? '1' : '0',
                ];
                foreach ($settings as $k => $v) { $upsert_setting->execute([$k, $v]); }

                logSuperAdminActivity($conn, 'settings_updated', 'Updated system settings');
                $success_message = 'System settings saved successfully.';
                break;

            case 'update_sms_settings':
                $sms_api_url  = trim($_POST['sms_api_url'] ?? '');
                $sms_api_key  = trim($_POST['sms_api_key'] ?? '');
                $sms_sender_id = trim($_POST['sms_sender_id'] ?? '');
                $credits      = max(0, (int)($_POST['default_sms_credits'] ?? 0));

                if ($sms_sender_id !== '' && strlen($sms_sender_id) > 11) {
                    throw new Exception('Sender ID must be 11 characters or fewer.');
                }

                $settings = [
                    'sms_api_url'         => $sms_api_url,
                    'sms_api_key'         => $sms_api_key,
                    'sms_sender_id'       => $sms_sender_id,
                    'default_sms_credits' => (string)$credits,
                ];
                foreach ($settings as $k => $v) { $upsert_setting->execute([$k, $v]); }

                logSuperAdminActivity($conn, 'settings_updated', 'Updated SMS settings');
                $success_message = 'SMS settings saved successfully.';
                break;

            case 'update_payment_settings':
                $allowed_currencies = ['KES', 'USD', 'EUR'];
                $currency = $_POST['currency'] ?? 'KES';
                if (!in_array($currency, $allowed_currencies, true)) {
                    $currency = 'KES';
                }

                $settings = [
                    'payment_api_url'      => trim($_POST['payment_api_url'] ?? ''),
                    'payment_api_key'      => trim($_POST['payment_api_key'] ?? ''),
                    'payment_callback_url' => trim($_POST['payment_callback_url'] ?? ''),
                    'currency'             => $currency,
                    'till_number'          => trim($_POST['till_number'] ?? ''),
                ];
                foreach ($settings as $k => $v) { $upsert_setting->execute([$k, $v]); }

                logSuperAdminActivity($conn, 'settings_updated', 'Updated payment settings');
                $success_message = 'Payment settings saved successfully.';
                break;
        }
    } catch (Exception $e) {
        $error_message = "Error: " . $e->getMessage();
    }
}

function getSetting($conn, $key, $default = '') {
    $stmt = $conn->prepare("SELECT setting_value FROM system_settings WHERE setting_key = ?");
    $stmt->execute([$key]);
    $r = $stmt->fetch(PDO::FETCH_ASSOC);
    return $r ? $r['setting_value'] : $default;
}

$system_name          = getSetting($conn, 'system_name',          'School Management System');
$system_email         = getSetting($conn, 'system_email',         'dantech1438@gmail.com');
$system_phone         = getSetting($conn, 'system_phone',         '0706039116');
$maintenance_mode     = getSetting($conn, 'maintenance_mode',     '0');

$sms_api_url          = getSetting($conn, 'sms_api_url',          '');
$sms_api_key          = getSetting($conn, 'sms_api_key',          '');
$sms_sender_id        = getSetting($conn, 'sms_sender_id',        'SCHOOL');
$default_sms_credits  = getSetting($conn, 'default_sms_credits',  '3');

$payment_api_url      = getSetting($conn, 'payment_api_url',      '');
$payment_api_key      = getSetting($conn, 'payment_api_key',      '');
$payment_callback_url = getSetting($conn, 'payment_callback_url', '');
$currency             = getSetting($conn, 'currency',             'KES');
$till_number          = getSetting($conn, 'till_number',          '4086450');

// Active tab from POST action or GET
$active_tab = $_GET['tab'] ?? 'system';
if (!empty($success_message) || !empty($error_message)) {
    if (isset($_POST['action'])) {
        if ($_POST['action'] === 'update_system_settings')  $active_tab = 'system';
        if ($_POST['action'] === 'update_sms_settings')     $active_tab = 'sms';
        if ($_POST['action'] === 'update_payment_settings') $active_tab = 'payment';
    }
}

$page_title = "System Settings";
include 'includes/header.php';
?>

<style>
    .page-wrap { width: 100%; }

    .page-head { margin-bottom: 16px; }
    .page-head h1 { font-size: 19px; font-weight: 600; margin: 0 0 3px; }
    .page-head p { margin: 0; font-size: 12.5px; color: var(--mono-muted); }

    /* Card shell — matches the SMS API / Payment API pages */
    .api-card {
        background: var(--mono-surface);
        border: 1px solid var(--mono-border);
        border-radius: 10px;
        padding: 20px;
        box-shadow: var(--mono-shadow);
        margin-bottom: 20px;
    }
    .s-card { display: none; }
    .s-card.active { display: block; }

    .api-header { display: flex; align-items: center; gap: 12px; padding-bottom: 12px; margin-bottom: 14px; border-bottom: 1px solid var(--mono-border); }
    .api-icon {
        width: 38px; height: 38px; border-radius: 9px; flex-shrink: 0;
        background: var(--mono-solid); color: var(--mono-on-solid);
        display: flex; align-items: center; justify-content: center;
    }
    .api-icon .mi { font-size: 19px; }
    .api-title h2 { font-size: 14px; font-weight: 600; margin: 0 0 1px; }
    .api-title p { margin: 0; font-size: 11.5px; color: var(--mono-muted); }

    /* Tab strip */
    .tab-strip {
        display: flex; gap: 6px; padding: 6px; margin-bottom: 20px;
        background: var(--mono-surface); border: 1px solid var(--mono-border);
        border-radius: 10px; box-shadow: var(--mono-shadow);
    }
    .tab-btn {
        flex: 1; display: inline-flex; align-items: center; justify-content: center; gap: 8px;
        padding: 10px 12px; border: 0; border-radius: 7px; background: transparent;
        color: var(--mono-muted); font-family: inherit; font-size: 12.5px; font-weight: 600;
        cursor: pointer; transition: background-color .15s ease, color .15s ease;
    }
    .tab-btn:hover { background: var(--mono-hover); color: var(--mono-text); }
    .tab-btn.active { background: var(--mono-solid); color: var(--mono-on-solid); }
    .tab-btn .mi { font-size: 17px; }

    /* Form */
    .form-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
    .form-grid.three { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    .form-grid .full { grid-column: 1 / -1; }
    @media (max-width: 768px) { .form-grid, .form-grid.three { grid-template-columns: 1fr; } }

    .form-group { margin-bottom: 12px; }
    .form-group label { display: block; font-size: 10.5px; font-weight: 600; letter-spacing: .5px; text-transform: uppercase; color: var(--mono-muted); margin-bottom: 4px; }
    .form-group label .req { color: var(--mono-text); }
    .form-control {
        width: 100%; height: 32px; padding: 0 10px; font-size: 12.5px; font-family: inherit; box-sizing: border-box;
        border: 1px solid var(--mono-border); border-radius: 7px;
        background: var(--mono-surface); color: var(--mono-text);
    }
    textarea.form-control { height: auto; min-height: 74px; padding: 8px 10px; resize: vertical; }
    .form-control:focus { border-color: var(--mono-border-strong); box-shadow: 0 0 0 2px var(--mono-ring); outline: none; }
    select.form-control { cursor: pointer; }
    .form-help { font-size: 11px; color: var(--mono-muted); margin-top: 4px; }
    .form-actions { display: flex; align-items: center; justify-content: flex-end; gap: 8px; margin-top: 6px; }

    .section-divider { border: none; border-top: 1px solid var(--mono-border); margin: 16px 0; }

    /* Toggle switch */
    .toggle-row {
        display: flex; align-items: center; justify-content: space-between; gap: 12px;
        padding: 12px 14px; border: 1px solid var(--mono-border); border-radius: 8px; background: var(--mono-surface-2);
    }
    .toggle-row-text h4 { font-size: 12.5px; font-weight: 600; color: var(--mono-text); margin: 0 0 2px; }
    .toggle-row-text p  { font-size: 11.5px; color: var(--mono-muted); margin: 0; }
    .toggle-switch { position: relative; width: 42px; height: 22px; flex-shrink: 0; }
    .toggle-switch input { opacity: 0; width: 0; height: 0; }
    .toggle-slider { position: absolute; inset: 0; background: var(--mono-border-strong); border-radius: 22px; cursor: pointer; transition: .3s; }
    .toggle-slider:before { content: ''; position: absolute; width: 16px; height: 16px; left: 3px; top: 3px; background: var(--mono-surface); border-radius: 50%; transition: .3s; }
    .toggle-switch input:checked + .toggle-slider { background: var(--mono-solid); }
    .toggle-switch input:checked + .toggle-slider:before { transform: translateX(20px); }

    /* Alerts */
    .alert {
        display: flex; align-items: center; gap: 8px;
        padding: 11px 14px; border-radius: 8px; font-size: 12.5px;
        border: 1px solid var(--mono-border); background: var(--mono-surface); color: var(--mono-text);
        margin-bottom: 20px;
    }
    .alert .mi { font-size: 16px; flex-shrink: 0; }
    .alert.error { border-style: dashed; border-color: var(--mono-border-strong); }
</style>

<div class="page-wrap">

    <div class="page-head">
        <h1>System Settings</h1>
        <p>Configure system-wide preferences, SMS and payment settings</p>
    </div>

    <?php if ($success_message): ?>
        <div class="alert">
            <span class="mi mi-check_circle"></span>
            <span><?php echo htmlspecialchars($success_message); ?></span>
        </div>
    <?php endif; ?>
    <?php if ($error_message): ?>
        <div class="alert error">
            <span class="mi mi-error"></span>
            <span><?php echo htmlspecialchars($error_message); ?></span>
        </div>
    <?php endif; ?>

    <!-- Tabs -->
    <div class="tab-strip">
        <button type="button" class="tab-btn <?php echo $active_tab === 'system' ? 'active' : ''; ?>" onclick="switchTab('system', this)">
            <span class="mi mi-business"></span>
            <span class="tab-label">System</span>
        </button>
        <button type="button" class="tab-btn <?php echo $active_tab === 'sms' ? 'active' : ''; ?>" onclick="switchTab('sms', this)">
            <span class="mi mi-sms"></span>
            <span class="tab-label">SMS</span>
        </button>
        <button type="button" class="tab-btn <?php echo $active_tab === 'payment' ? 'active' : ''; ?>" onclick="switchTab('payment', this)">
            <span class="mi mi-payment"></span>
            <span class="tab-label">Payment</span>
        </button>
    </div>

    <!-- ── SYSTEM SETTINGS ── -->
    <div id="tab-system" class="s-card api-card <?php echo $active_tab === 'system' ? 'active' : ''; ?>">
        <div class="api-header">
            <div class="api-icon"><span class="mi mi-business"></span></div>
            <div class="api-title">
                <h2>System Settings</h2>
                <p>General information and system behaviour</p>
            </div>
        </div>

        <form method="POST">
            <input type="hidden" name="action" value="update_system_settings">

            <div class="form-grid">
                <div class="form-group">
                    <label for="system_name">System Name <span class="req">*</span></label>
                    <input type="text" id="system_name" name="system_name" class="form-control"
                           value="<?php echo htmlspecialchars($system_name); ?>" required>
                    <div class="form-help">Displayed in headers and emails</div>
                </div>
                <div class="form-group">
                    <label for="system_email">Contact Email <span class="req">*</span></label>
                    <input type="email" id="system_email" name="system_email" class="form-control"
                           value="<?php echo htmlspecialchars($system_email); ?>" required>
                    <div class="form-help">Primary system email address</div>
                </div>
            </div>

            <div class="form-group">
                <label for="system_phone">Contact Phone <span class="req">*</span></label>
                <input type="tel" id="system_phone" name="system_phone" class="form-control"
                       value="<?php echo htmlspecialchars($system_phone); ?>" required>
                <div class="form-help">Support phone number</div>
            </div>

            <hr class="section-divider">

            <div class="toggle-row">
                <div class="toggle-row-text">
                    <h4>Maintenance Mode</h4>
                    <p>When enabled, only super admins can access the system</p>
                </div>
                <label class="toggle-switch">
                    <input type="checkbox" name="maintenance_mode" <?php echo $maintenance_mode == '1' ? 'checked' : ''; ?>>
                    <span class="toggle-slider"></span>
                </label>
            </div>

            <div class="form-actions" style="margin-top: 20px;">
                <button type="submit" class="btn btn-primary">
                    <span class="mi mi-save"></span> Save System Settings
                </button>
            </div>
        </form>
    </div>

    <!-- ── SMS SETTINGS ── -->
    <div id="tab-sms" class="s-card api-card <?php echo $active_tab === 'sms' ? 'active' : ''; ?>">
        <div class="api-header">
            <div class="api-icon"><span class="mi mi-sms"></span></div>
            <div class="api-title">
                <h2>SMS Settings</h2>
                <p>Configure SMS gateway and default credit allocation</p>
            </div>
        </div>

        <form method="POST">
            <input type="hidden" name="action" value="update_sms_settings">

            <div class="form-group">
                <label for="sms_api_url">SMS API URL</label>
                <input type="text" id="sms_api_url" name="sms_api_url" class="form-control"
                       value="<?php echo htmlspecialchars($sms_api_url); ?>"
                       placeholder="https://api.smsprovider.com/send">
                <div class="form-help">The endpoint used to dispatch SMS messages</div>
            </div>

            <div class="form-grid">
                <div class="form-group">
                    <label for="sms_api_key">SMS API Key</label>
                    <input type="text" id="sms_api_key" name="sms_api_key" class="form-control"
                           value="<?php echo htmlspecialchars($sms_api_key); ?>"
                           placeholder="your-api-key-here" autocomplete="off">
                    <div class="form-help">Authentication key for the SMS gateway</div>
                </div>
                <div class="form-group">
                    <label for="sms_sender_id">Sender ID</label>
                    <input type="text" id="sms_sender_id" name="sms_sender_id" class="form-control"
                           value="<?php echo htmlspecialchars($sms_sender_id); ?>"
                           placeholder="SCHOOL" maxlength="11">
                    <div class="form-help">Alphanumeric sender name (max 11 chars)</div>
                </div>
            </div>

            <div class="form-group">
                <label for="default_sms_credits">Default SMS Credits for New Schools</label>
                <input type="number" id="default_sms_credits" name="default_sms_credits" class="form-control"
                       value="<?php echo htmlspecialchars($default_sms_credits); ?>" min="0" step="1">
                <div class="form-help">Credits automatically allocated to a school's balance when it is registered</div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">
                    <span class="mi mi-save"></span> Save SMS Settings
                </button>
            </div>
        </form>
    </div>

    <!-- ── PAYMENT SETTINGS ── -->
    <div id="tab-payment" class="s-card api-card <?php echo $active_tab === 'payment' ? 'active' : ''; ?>">
        <div class="api-header">
            <div class="api-icon"><span class="mi mi-payment"></span></div>
            <div class="api-title">
                <h2>Payment Settings</h2>
                <p>PayHero API configuration and callback URL</p>
            </div>
        </div>

        <form method="POST">
            <input type="hidden" name="action" value="update_payment_settings">

            <div class="form-group">
                <label for="payment_api_url">Payment API URL</label>
                <input type="text" id="payment_api_url" name="payment_api_url" class="form-control"
                       value="<?php echo htmlspecialchars($payment_api_url); ?>"
                       placeholder="https://api.payhero.co.ke/api/v2/...">
                <div class="form-help">PayHero or equivalent payment gateway endpoint</div>
            </div>

            <div class="form-grid">
                <div class="form-group">
                    <label for="payment_api_key">Payment API Key / Auth Token</label>
                    <input type="text" id="payment_api_key" name="payment_api_key" class="form-control"
                           value="<?php echo htmlspecialchars($payment_api_key); ?>"
                           placeholder="Basic xxxxxxx" autocomplete="off">
                    <div class="form-help">Authorization header value</div>
                </div>
                <div class="form-group">
                    <label for="currency">Currency</label>
                    <select id="currency" name="currency" class="form-control">
                        <option value="KES" <?php echo $currency === 'KES' ? 'selected' : ''; ?>>KES – Kenyan Shilling</option>
                        <option value="USD" <?php echo $currency === 'USD' ? 'selected' : ''; ?>>USD – US Dollar</option>
                        <option value="EUR" <?php echo $currency === 'EUR' ? 'selected' : ''; ?>>EUR – Euro</option>
                    </select>
                    <div class="form-help">Currency used for all transactions</div>
                </div>
            </div>

            <div class="form-grid">
                <div class="form-group">
                    <label for="payment_callback_url">Payment Callback URL</label>
                    <input type="text" id="payment_callback_url" name="payment_callback_url" class="form-control"
                           value="<?php echo htmlspecialchars($payment_callback_url); ?>"
                           placeholder="https://yourdomain.com/sms_payment_callback.php">
                    <div class="form-help">URL where payment notifications are sent</div>
                </div>
                <div class="form-group">
                    <label for="till_number">Till Number (Manual Payments)</label>
                    <input type="text" id="till_number" name="till_number" class="form-control"
                           value="<?php echo htmlspecialchars($till_number); ?>"
                           placeholder="4086450">
                    <div class="form-help">M-PESA till number for manual payments</div>
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">
                    <span class="mi mi-save"></span> Save Payment Settings
                </button>
            </div>
        </form>
    </div>

</div><!-- .page-wrap -->

<script>
    function switchTab(tab, btn) {
        document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
        if (btn) { btn.classList.add('active'); }

        document.querySelectorAll('.s-card').forEach(c => c.classList.remove('active'));
        document.getElementById('tab-' + tab).classList.add('active');
    }

    // Auto-dismiss alerts
    setTimeout(function () {
        document.querySelectorAll('.alert').forEach(function (a) {
            a.style.transition = 'opacity 0.4s';
            a.style.opacity = '0';
            setTimeout(() => a.remove(), 400);
        });
    }, 5000);
</script>

<?php include 'includes/footer.php'; ?>
