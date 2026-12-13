<?php
// Start session first before any output
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'config/database.php';
require_once 'config/session.php';

if (!isset($_SESSION['superadmin_id'])) {
    header('Location: login.php');
    exit;
}

$database = new SuperAdminDatabase();
$conn = $database->connect();

$success_message = '';
$error_message = '';

// Create system_settings table if it doesn't exist
try {
    $conn->exec("CREATE TABLE IF NOT EXISTS system_settings (
        id INT AUTO_INCREMENT PRIMARY KEY,
        setting_key VARCHAR(100) UNIQUE NOT NULL,
        setting_value TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    )");
} catch (Exception $e) {}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $stmt = $conn->prepare("INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");

        if (isset($_POST['action'])) {
            switch ($_POST['action']) {
                case 'update_system_settings':
                    $settings = [
                        'system_name'       => trim($_POST['system_name']),
                        'system_email'      => trim($_POST['system_email']),
                        'system_phone'      => trim($_POST['system_phone']),
                        'maintenance_mode'  => isset($_POST['maintenance_mode']) ? '1' : '0',
                    ];
                    foreach ($settings as $k => $v) $stmt->execute([$k, $v]);
                    $success_message = "System settings saved successfully.";
                    break;

                case 'update_sms_settings':
                    $settings = [
                        'sms_api_url'         => trim($_POST['sms_api_url']),
                        'sms_api_key'         => trim($_POST['sms_api_key']),
                        'sms_sender_id'       => trim($_POST['sms_sender_id']),
                        'default_sms_credits' => (string)intval($_POST['default_sms_credits']),
                    ];
                    foreach ($settings as $k => $v) $stmt->execute([$k, $v]);
                    $success_message = "SMS settings saved successfully.";
                    break;

                case 'update_payment_settings':
                    $settings = [
                        'payment_api_url'      => trim($_POST['payment_api_url']),
                        'payment_api_key'      => trim($_POST['payment_api_key']),
                        'payment_callback_url' => trim($_POST['payment_callback_url']),
                        'currency'             => trim($_POST['currency']),
                        'till_number'          => trim($_POST['till_number']),
                    ];
                    foreach ($settings as $k => $v) $stmt->execute([$k, $v]);
                    $success_message = "Payment settings saved successfully.";
                    break;
            }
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

// Active tab from POST redirect or GET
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
    .settings-page { padding: 0; }

    /* Page Banner */
    .page-banner {
        background: white;
        border-radius: 8px;
        box-shadow: 0 1px 3px rgba(0,0,0,0.12);
        padding: 20px 24px;
        margin-bottom: 24px;
        display: flex;
        align-items: center;
        gap: 16px;
        border-left: 4px solid #1976d2;
    }
    .page-banner-icon {
        width: 48px; height: 48px;
        background: #e3f2fd;
        border-radius: 50%;
        display: flex; align-items: center; justify-content: center;
    }
    .page-banner-icon .material-icons { color: #1976d2; font-size: 26px; }
    .page-banner h1 { font-size: 20px; font-weight: 600; color: #212121; margin: 0 0 2px; }
    .page-banner p  { font-size: 13px; color: #757575; margin: 0; }

    /* Alert */
    .s-alert {
        display: flex; align-items: center; gap: 12px;
        padding: 14px 18px;
        border-radius: 6px;
        margin-bottom: 20px;
        font-size: 14px;
        font-weight: 500;
    }
    .s-alert.success { background: #e8f5e9; color: #2e7d32; border: 1px solid #a5d6a7; }
    .s-alert.error   { background: #ffebee; color: #c62828; border: 1px solid #ef9a9a; }
    .s-alert .material-icons { font-size: 20px; }

    /* Tab Strip */
    .tab-strip {
        background: white;
        border-radius: 8px;
        box-shadow: 0 1px 3px rgba(0,0,0,0.12);
        display: flex;
        overflow: hidden;
        margin-bottom: 20px;
    }
    .tab-btn {
        flex: 1;
        padding: 16px 12px;
        border: none;
        background: transparent;
        cursor: pointer;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        font-size: 14px;
        font-weight: 500;
        color: #757575;
        border-bottom: 3px solid transparent;
        transition: all 0.2s;
    }
    .tab-btn:hover { background: #f5f5f5; color: #1976d2; }
    .tab-btn.active {
        color: #1976d2;
        border-bottom-color: #1976d2;
        background: #f8f9ff;
    }
    .tab-btn .material-icons { font-size: 20px; }

    /* Settings Card */
    .s-card {
        background: white;
        border-radius: 8px;
        box-shadow: 0 1px 3px rgba(0,0,0,0.12);
        overflow: hidden;
        margin-bottom: 20px;
        display: none;
    }
    .s-card.active { display: block; }

    .s-card-header {
        padding: 18px 24px;
        border-bottom: 1px solid #f0f0f0;
        display: flex;
        align-items: center;
        gap: 12px;
    }
    .s-card-header-icon {
        width: 36px; height: 36px;
        border-radius: 8px;
        display: flex; align-items: center; justify-content: center;
    }
    .s-card-header-icon.blue   { background: #e3f2fd; }
    .s-card-header-icon.green  { background: #e8f5e9; }
    .s-card-header-icon.orange { background: #fff3e0; }
    .s-card-header-icon .material-icons { font-size: 20px; }
    .blue .material-icons   { color: #1976d2; }
    .green .material-icons  { color: #388e3c; }
    .orange .material-icons { color: #f57c00; }
    .s-card-header h3 { font-size: 16px; font-weight: 600; color: #212121; margin: 0; }
    .s-card-header p  { font-size: 12px; color: #757575; margin: 2px 0 0; }

    .s-card-body { padding: 24px; }

    /* Form Elements */
    .form-row {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 20px;
        margin-bottom: 20px;
    }
    .form-row.full { grid-template-columns: 1fr; }
    .form-row.three { grid-template-columns: 1fr 1fr 1fr; }

    .field { display: flex; flex-direction: column; gap: 6px; }
    .field label {
        font-size: 13px;
        font-weight: 600;
        color: #424242;
        display: flex;
        align-items: center;
        gap: 4px;
    }
    .field label .req { color: #f44336; }

    .field input,
    .field select,
    .field textarea {
        padding: 11px 14px;
        border: 1px solid #ddd;
        border-radius: 6px;
        font-size: 14px;
        color: #212121;
        background: white;
        transition: border-color 0.2s, box-shadow 0.2s;
        width: 100%;
    }
    .field input:focus,
    .field select:focus,
    .field textarea:focus {
        outline: none;
        border-color: #1976d2;
        box-shadow: 0 0 0 3px rgba(25,118,210,0.1);
    }
    .field .hint { font-size: 11px; color: #9e9e9e; }

    /* Toggle switch */
    .toggle-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 14px 16px;
        border: 1px solid #e0e0e0;
        border-radius: 6px;
        background: #fafafa;
    }
    .toggle-row-text h4 { font-size: 14px; font-weight: 600; color: #212121; margin: 0 0 2px; }
    .toggle-row-text p  { font-size: 12px; color: #757575; margin: 0; }
    .toggle-switch { position: relative; width: 46px; height: 24px; }
    .toggle-switch input { opacity: 0; width: 0; height: 0; }
    .toggle-slider {
        position: absolute; inset: 0;
        background: #ccc;
        border-radius: 24px;
        cursor: pointer;
        transition: 0.3s;
    }
    .toggle-slider:before {
        content: '';
        position: absolute;
        width: 18px; height: 18px;
        left: 3px; top: 3px;
        background: white;
        border-radius: 50%;
        transition: 0.3s;
    }
    .toggle-switch input:checked + .toggle-slider { background: #1976d2; }
    .toggle-switch input:checked + .toggle-slider:before { transform: translateX(22px); }

    /* Save button */
    .btn-save {
        background: #1976d2;
        color: white;
        border: none;
        padding: 11px 28px;
        border-radius: 6px;
        font-size: 14px;
        font-weight: 500;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        transition: background 0.2s, transform 0.1s;
        letter-spacing: 0.3px;
    }
    .btn-save:hover { background: #1565c0; transform: translateY(-1px); }
    .btn-save:active { transform: translateY(0); }
    .btn-save .material-icons { font-size: 18px; }

    .section-divider {
        border: none;
        border-top: 1px solid #f0f0f0;
        margin: 20px 0;
    }

    .form-footer {
        padding-top: 8px;
        display: flex;
        align-items: center;
        justify-content: space-between;
    }
    .form-footer span { font-size: 12px; color: #9e9e9e; }

    @media (max-width: 768px) {
        .form-row, .form-row.three { grid-template-columns: 1fr; }
        .tab-btn span.tab-label { display: none; }
    }
</style>

<div class="settings-page">

    <!-- Banner -->
    <div class="page-banner">
        <div class="page-banner-icon">
            <span class="material-icons">settings</span>
        </div>
        <div>
            <h1>System Settings</h1>
            <p>Configure system-wide preferences, SMS and payment settings</p>
        </div>
    </div>

    <!-- Alerts -->
    <?php if ($success_message): ?>
    <div class="s-alert success">
        <span class="material-icons">check_circle</span>
        <?php echo htmlspecialchars($success_message); ?>
    </div>
    <?php endif; ?>
    <?php if ($error_message): ?>
    <div class="s-alert error">
        <span class="material-icons">error</span>
        <?php echo htmlspecialchars($error_message); ?>
    </div>
    <?php endif; ?>

    <!-- Tabs -->
    <div class="tab-strip">
        <button class="tab-btn <?php echo $active_tab === 'system' ? 'active' : ''; ?>" onclick="switchTab('system')">
            <span class="material-icons">business</span>
            <span class="tab-label">System</span>
        </button>
        <button class="tab-btn <?php echo $active_tab === 'sms' ? 'active' : ''; ?>" onclick="switchTab('sms')">
            <span class="material-icons">sms</span>
            <span class="tab-label">SMS</span>
        </button>
        <button class="tab-btn <?php echo $active_tab === 'payment' ? 'active' : ''; ?>" onclick="switchTab('payment')">
            <span class="material-icons">payment</span>
            <span class="tab-label">Payment</span>
        </button>
    </div>

    <!-- ── SYSTEM SETTINGS ── -->
    <div id="tab-system" class="s-card <?php echo $active_tab === 'system' ? 'active' : ''; ?>">
        <div class="s-card-header">
            <div class="s-card-header-icon blue">
                <span class="material-icons">business</span>
            </div>
            <div>
                <h3>System Settings</h3>
                <p>General information and system behaviour</p>
            </div>
        </div>
        <div class="s-card-body">
            <form method="POST">
                <input type="hidden" name="action" value="update_system_settings">

                <div class="form-row">
                    <div class="field">
                        <label>System Name <span class="req">*</span></label>
                        <input type="text" name="system_name"
                               value="<?php echo htmlspecialchars($system_name); ?>" required>
                        <span class="hint">Displayed in headers and emails</span>
                    </div>
                    <div class="field">
                        <label>Contact Email <span class="req">*</span></label>
                        <input type="email" name="system_email"
                               value="<?php echo htmlspecialchars($system_email); ?>" required>
                        <span class="hint">Primary system email address</span>
                    </div>
                </div>

                <div class="form-row full">
                    <div class="field">
                        <label>Contact Phone <span class="req">*</span></label>
                        <input type="tel" name="system_phone"
                               value="<?php echo htmlspecialchars($system_phone); ?>" required>
                        <span class="hint">Support phone number</span>
                    </div>
                </div>

                <hr class="section-divider">

                <div class="toggle-row">
                    <div class="toggle-row-text">
                        <h4>Maintenance Mode</h4>
                        <p>When enabled, only super admins can access the system</p>
                    </div>
                    <label class="toggle-switch">
                        <input type="checkbox" name="maintenance_mode"
                               <?php echo $maintenance_mode == '1' ? 'checked' : ''; ?>>
                        <span class="toggle-slider"></span>
                    </label>
                </div>

                <div class="form-footer" style="margin-top:20px;">
                    <span>Fields marked <span style="color:#f44336">*</span> are required</span>
                    <button type="submit" class="btn-save">
                        <span class="material-icons">save</span>
                        Save System Settings
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- ── SMS SETTINGS ── -->
    <div id="tab-sms" class="s-card <?php echo $active_tab === 'sms' ? 'active' : ''; ?>">
        <div class="s-card-header">
            <div class="s-card-header-icon green">
                <span class="material-icons">sms</span>
            </div>
            <div>
                <h3>SMS Settings</h3>
                <p>Configure SMS gateway and default credit allocation</p>
            </div>
        </div>
        <div class="s-card-body">
            <form method="POST">
                <input type="hidden" name="action" value="update_sms_settings">

                <div class="form-row full">
                    <div class="field">
                        <label>SMS API URL</label>
                        <input type="text" name="sms_api_url"
                               value="<?php echo htmlspecialchars($sms_api_url); ?>"
                               placeholder="https://api.smsprovider.com/send">
                        <span class="hint">The endpoint used to dispatch SMS messages</span>
                    </div>
                </div>

                <div class="form-row">
                    <div class="field">
                        <label>SMS API Key</label>
                        <input type="text" name="sms_api_key"
                               value="<?php echo htmlspecialchars($sms_api_key); ?>"
                               placeholder="your-api-key-here"
                               autocomplete="off">
                        <span class="hint">Authentication key for the SMS gateway</span>
                    </div>
                    <div class="field">
                        <label>Sender ID</label>
                        <input type="text" name="sms_sender_id"
                               value="<?php echo htmlspecialchars($sms_sender_id); ?>"
                               placeholder="SCHOOL" maxlength="11">
                        <span class="hint">Alphanumeric sender name (max 11 chars)</span>
                    </div>
                </div>

                <div class="form-row full">
                    <div class="field">
                        <label>Default SMS Credits for New Schools</label>
                        <input type="number" name="default_sms_credits"
                               value="<?php echo htmlspecialchars($default_sms_credits); ?>"
                               min="0" step="1">
                        <span class="hint">Credits automatically allocated when a school is registered</span>
                    </div>
                </div>

                <div class="form-footer">
                    <span></span>
                    <button type="submit" class="btn-save" style="background:#388e3c;">
                        <span class="material-icons">save</span>
                        Save SMS Settings
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- ── PAYMENT SETTINGS ── -->
    <div id="tab-payment" class="s-card <?php echo $active_tab === 'payment' ? 'active' : ''; ?>">
        <div class="s-card-header">
            <div class="s-card-header-icon orange">
                <span class="material-icons">payment</span>
            </div>
            <div>
                <h3>Payment Settings</h3>
                <p>PayHero API configuration and callback URL</p>
            </div>
        </div>
        <div class="s-card-body">
            <form method="POST">
                <input type="hidden" name="action" value="update_payment_settings">

                <div class="form-row full">
                    <div class="field">
                        <label>Payment API URL</label>
                        <input type="text" name="payment_api_url"
                               value="<?php echo htmlspecialchars($payment_api_url); ?>"
                               placeholder="https://api.payhero.co.ke/api/v2/...">
                        <span class="hint">PayHero or equivalent payment gateway endpoint</span>
                    </div>
                </div>

                <div class="form-row">
                    <div class="field">
                        <label>Payment API Key / Auth Token</label>
                        <input type="text" name="payment_api_key"
                               value="<?php echo htmlspecialchars($payment_api_key); ?>"
                               placeholder="Basic xxxxxxx" autocomplete="off">
                        <span class="hint">Authorization header value</span>
                    </div>
                    <div class="field">
                        <label>Currency</label>
                        <select name="currency">
                            <option value="KES" <?php echo $currency === 'KES' ? 'selected' : ''; ?>>KES – Kenyan Shilling</option>
                            <option value="USD" <?php echo $currency === 'USD' ? 'selected' : ''; ?>>USD – US Dollar</option>
                            <option value="EUR" <?php echo $currency === 'EUR' ? 'selected' : ''; ?>>EUR – Euro</option>
                        </select>
                        <span class="hint">Currency used for all transactions</span>
                    </div>
                </div>

                <div class="form-row">
                    <div class="field">
                        <label>Payment Callback URL</label>
                        <input type="text" name="payment_callback_url"
                               value="<?php echo htmlspecialchars($payment_callback_url); ?>"
                               placeholder="https://yourdomain.com/sms_payment_callback.php">
                        <span class="hint">URL where payment notifications are sent</span>
                    </div>
                    <div class="field">
                        <label>Till Number (Manual Payments)</label>
                        <input type="text" name="till_number"
                               value="<?php echo htmlspecialchars($till_number); ?>"
                               placeholder="4086450">
                        <span class="hint">M-PESA till number for manual payments</span>
                    </div>
                </div>

                <div class="form-footer">
                    <span></span>
                    <button type="submit" class="btn-save" style="background:#f57c00;">
                        <span class="material-icons">save</span>
                        Save Payment Settings
                    </button>
                </div>
            </form>
        </div>
    </div>

</div><!-- .settings-page -->

<script>
    function switchTab(tab) {
        // Update buttons
        document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
        event.currentTarget.classList.add('active');
        // Update cards
        document.querySelectorAll('.s-card').forEach(c => c.classList.remove('active'));
        document.getElementById('tab-' + tab).classList.add('active');
    }

    // Auto-dismiss alerts
    setTimeout(() => {
        document.querySelectorAll('.s-alert').forEach(a => {
            a.style.transition = 'opacity 0.4s';
            a.style.opacity = '0';
            setTimeout(() => a.remove(), 400);
        });
    }, 5000);
</script>

<?php include 'includes/footer.php'; ?>
