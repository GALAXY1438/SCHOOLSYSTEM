<?php
require_once 'config/database.php';
require_once 'config/session.php';

requireSuperAdminLogin();

$db = (new SuperAdminDatabase())->connect();

// Ensure the settings table exists (self-healing, prevents fatal errors on a fresh DB)
try {
    $db->exec("CREATE TABLE IF NOT EXISTS payment_api_settings (
        id SERIAL PRIMARY KEY,
        provider_name VARCHAR(50) UNIQUE NOT NULL,
        api_username VARCHAR(255),
        api_password VARCHAR(255),
        account_id VARCHAR(100),
        auth_token TEXT,
        callback_url VARCHAR(500),
        is_active SMALLINT DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
} catch (Exception $e) {}

// SMS recharge needs the registered M-Pesa channel id (added on demand).
try { $db->exec("ALTER TABLE payment_api_settings ADD COLUMN IF NOT EXISTS channel_id VARCHAR(50)"); } catch (Exception $e) {}

$message = '';
$message_type = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'save_payhero') {
        try {
            $api_username = trim($_POST['api_username'] ?? '');
            $api_password = trim($_POST['api_password'] ?? '');
            $account_id = trim($_POST['account_id'] ?? '');
            $channel_id = trim($_POST['channel_id'] ?? '');
            $auth_token = trim($_POST['auth_token'] ?? '');
            $callback_url = trim($_POST['callback_url'] ?? '');

            if ($api_username === '' || $api_password === '' || $account_id === '' || $auth_token === '') {
                throw new Exception('API username, password, account ID and auth token are required.');
            }

            // Check if record exists
            $stmt = $db->query("SELECT id FROM payment_api_settings WHERE provider_name = 'PayHero' LIMIT 1");
            $exists = $stmt->fetch();

            if ($exists) {
                // Update existing
                $stmt = $db->prepare("
                    UPDATE payment_api_settings 
                    SET api_username = ?, 
                        api_password = ?, 
                        account_id = ?, 
                        channel_id = ?,
                        auth_token = ?, 
                        callback_url = ?,
                        updated_at = CURRENT_TIMESTAMP
                    WHERE provider_name = 'PayHero'
                ");
                $stmt->execute([$api_username, $api_password, $account_id, $channel_id, $auth_token, $callback_url]);
            } else {
                // Insert new
                $stmt = $db->prepare("
                    INSERT INTO payment_api_settings 
                    (provider_name, api_username, api_password, account_id, channel_id, auth_token, callback_url, is_active, created_at)
                    VALUES ('PayHero', ?, ?, ?, ?, ?, ?, 1, NOW())
                ");
                $stmt->execute([$api_username, $api_password, $account_id, $channel_id, $auth_token, $callback_url]);
            }
            
            $message = 'PayHero API credentials saved successfully.';
            $message_type = 'success';
            
            logSuperAdminActivity($db, 'payment_api_update', 'Updated PayHero API credentials');
        } catch (Exception $e) {
            $message = 'Error saving credentials: ' . $e->getMessage();
            $message_type = 'error';
        }
    } elseif ($_POST['action'] === 'register_channel') {
        try {
            // Get PayHero config
            $stmt = $db->query("SELECT * FROM payment_api_settings WHERE provider_name = 'PayHero' LIMIT 1");
            $config = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$config) {
                throw new Exception('PayHero API not configured. Please save your credentials first.');
            }
            
            $channel_type = $_POST['channel_type'];
            $short_code = $_POST['short_code'];
            $account_number = $_POST['account_number'] ?? '';
            $description = $_POST['description'];
            
            // Prepare registration data
            $channelData = [
                'channel_type' => $channel_type,
                'account_id' => intval($config['account_id']),
                'short_code' => $short_code,
                'account_number' => $account_number,
                'description' => $description
            ];
            
            // Register with PayHero
            $ch = curl_init('https://backend.payhero.co.ke/api/v2/payment_channels');
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => json_encode($channelData),
                CURLOPT_HTTPHEADER => [
                    'Content-Type: application/json',
                    'Authorization: ' . $config['auth_token']
                ]
            ]);
            
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            
            $result = json_decode($response, true);
            
            if ($httpCode === 201 && isset($result['id'])) {
                $message = "Payment channel registered successfully. Channel ID: {$result['id']}";
                $message_type = 'success';
                
                logSuperAdminActivity($db, 'channel_registered', "Registered {$channel_type} channel: {$result['id']}");
            } else {
                $error_msg = $result['error_message'] ?? $result['message'] ?? 'Unknown error';
                throw new Exception("Registration failed (HTTP {$httpCode}): {$error_msg}");
            }
        } catch (Exception $e) {
            $message = 'Error registering channel: ' . $e->getMessage();
            $message_type = 'error';
        }
    } elseif ($_POST['action'] === 'update_channel') {
        try {
            // Get PayHero config
            $stmt = $db->query("SELECT * FROM payment_api_settings WHERE provider_name = 'PayHero' LIMIT 1");
            $config = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$config) {
                throw new Exception('PayHero API not configured. Please save your credentials first.');
            }
            
            $channel_id = $_POST['channel_id'];
            $short_code = $_POST['short_code'];
            $account_number = $_POST['account_number'] ?? '';
            $description = $_POST['description'];
            $is_active = $_POST['is_active'] == '1';
            
            // Prepare update data
            $updateData = [
                'short_code' => $short_code,
                'account_number' => $account_number,
                'description' => $description,
                'is_active' => $is_active
            ];
            
            // Update with PayHero
            $ch = curl_init("https://backend.payhero.co.ke/api/v2/payment_channels/{$channel_id}");
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CUSTOMREQUEST => 'PATCH',
                CURLOPT_POSTFIELDS => json_encode($updateData),
                CURLOPT_HTTPHEADER => [
                    'Content-Type: application/json',
                    'Authorization: ' . $config['auth_token']
                ]
            ]);
            
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            
            $result = json_decode($response, true);
            
            if ($httpCode === 200 && isset($result['id'])) {
                $message = "Payment channel updated successfully.";
                $message_type = 'success';
                
                logSuperAdminActivity($db, 'channel_updated', "Updated channel: {$channel_id}");
            } else {
                $error_msg = $result['error_message'] ?? $result['message'] ?? 'Unknown error';
                throw new Exception("Update failed (HTTP {$httpCode}): {$error_msg}");
            }
        } catch (Exception $e) {
            $message = 'Error updating channel: ' . $e->getMessage();
            $message_type = 'error';
        }
    }
}

// Get current PayHero settings
$stmt = $db->query("SELECT * FROM payment_api_settings WHERE provider_name = 'PayHero' LIMIT 1");
$payhero = $stmt->fetch(PDO::FETCH_ASSOC);

// Default values if not configured yet
if (!$payhero) {
    $payhero = [
        'api_username' => 'vULTj5PJnPoAUFlzFzGo',
        'api_password' => 'zvY7r3YH5NUEueXS56g0dK8UkizOWCJoS3kKpQ4',
        'account_id' => '7092',
        'auth_token' => 'Basic dlVMVGo1UEpuUG9BVUZsekZ6R286enZZN3IzWUg1TlVFdWVYUzU2ZzBkSzhVa2l6Y09XQ0pvUzNrS3BRNA==',
        'callback_url' => 'https://6e67-129-222-187-247.ngrok-free.app/Humanresourse/sms/payment_callback.php'
    ];
}

$is_configured = !empty($payhero['id']) || !empty($payhero['auth_token']);

// Fetch registered payment channels from PayHero
$channels = [];
$bankPaybills = [];

if ($payhero && isset($payhero['auth_token'])) {
    // Fetch payment channels from PayHero
    $ch = curl_init('https://backend.payhero.co.ke/api/v2/payment_channels');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Authorization: ' . $payhero['auth_token']
        ]
    ]);
    $response = curl_exec($ch);
    curl_close($ch);
    $result = json_decode($response, true);
    $channels = $result['payment_channels'] ?? [];
    
    // Fetch bank paybills for dropdown
    $ch = curl_init('https://backend.payhero.co.ke/api/v2/bank_paybills');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Authorization: ' . $payhero['auth_token']
        ]
    ]);
    $response = curl_exec($ch);
    curl_close($ch);
    $result = json_decode($response, true);
    $bankPaybills = $result['bank_paybills'] ?? [];
}

$page_title = "Payment API Configuration";
include 'includes/header.php';
?>

<style>
    .page-wrap { width: 100%; }

    .page-head { margin-bottom: 16px; }
    .page-head h1 { font-size: 19px; font-weight: 600; margin: 0 0 3px; }
    .page-head p { margin: 0; font-size: 12.5px; color: var(--mono-muted); }

    /* Card shell — matches the SMS API page so the pages read as one system. */
    .api-card {
        background: var(--mono-surface);
        border: 1px solid var(--mono-border);
        border-radius: 10px;
        padding: 20px;
        box-shadow: var(--mono-shadow);
    }

    /* Card header */
    .api-header { display: flex; align-items: center; gap: 12px; padding-bottom: 12px; margin-bottom: 14px; border-bottom: 1px solid var(--mono-border); }
    .api-header .status-badge { margin-left: auto; }
    .api-icon {
        width: 38px; height: 38px; border-radius: 9px; flex-shrink: 0;
        background: var(--mono-solid); color: var(--mono-on-solid);
        display: flex; align-items: center; justify-content: center;
    }
    .api-icon .mi { font-size: 19px; }
    .api-title h2 { font-size: 14px; font-weight: 600; margin: 0 0 1px; }
    .api-title p { margin: 0; font-size: 11.5px; color: var(--mono-muted); }

    /* Form */
    .form-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
    @media (max-width: 640px) { .form-grid { grid-template-columns: 1fr; } }
    .form-group { margin-bottom: 12px; }
    .form-group label { display: block; font-size: 10.5px; font-weight: 600; letter-spacing: .5px; text-transform: uppercase; color: var(--mono-muted); margin-bottom: 4px; }
    .form-control {
        width: 100%; height: 32px; padding: 0 10px; font-size: 12.5px; font-family: inherit; box-sizing: border-box;
        border: 1px solid var(--mono-border); border-radius: 7px;
        background: var(--mono-surface); color: var(--mono-text);
    }
    .form-control:focus { border-color: var(--mono-border-strong); box-shadow: 0 0 0 2px var(--mono-ring); outline: none; }
    .form-control[readonly] { background: var(--mono-surface-2); color: var(--mono-muted); }
    select.form-control { cursor: pointer; }
    .form-help { font-size: 11px; color: var(--mono-muted); margin-top: 4px; }
    .form-actions { display: flex; gap: 8px; align-items: center; margin-top: 4px; flex-wrap: wrap; }
    .key-wrap { position: relative; }
    .key-wrap .form-control { padding-right: 36px; }
    .key-toggle {
        position: absolute; right: 4px; top: 50%; transform: translateY(-50%);
        width: 26px; height: 26px; border: 0; border-radius: 6px; cursor: pointer;
        background: transparent; color: var(--mono-muted);
        display: flex; align-items: center; justify-content: center;
    }
    .key-toggle:hover { background: var(--mono-hover); color: var(--mono-text); }

    /* Summary key/value rows */
    .kv { display: flex; flex-direction: column; gap: 2px; padding: 9px 0; border-bottom: 1px solid var(--mono-border); }
    .kv:last-child { border-bottom: 0; }
    .kv .k { font-size: 10.5px; font-weight: 600; letter-spacing: .5px; text-transform: uppercase; color: var(--mono-muted); }
    .kv .v { font-size: 12.5px; color: var(--mono-text); word-break: break-all; }
    .kv .v code {
        display: inline-block; background: var(--mono-surface-2); border: 1px solid var(--mono-border);
        border-radius: 5px; padding: 1px 7px; font-size: 12px;
    }

    /* Status pills */
    .status-badge {
        display: inline-flex; align-items: center; gap: 5px; padding: 4px 10px;
        border-radius: 999px; font-size: 11px; font-weight: 600; white-space: nowrap;
        border: 1px solid var(--mono-border) !important;
        border-left-width: 1px !important;
    }
    .status-badge .mi { font-size: 14px; }
    .status-badge.status-active {
        background: var(--mono-solid) !important;
        color: var(--mono-on-solid) !important;
        border-color: var(--mono-border-strong) !important;
    }
    .status-badge.status-inactive {
        background: transparent !important;
        border-style: dashed !important;
        border-color: var(--mono-border-strong) !important;
    }

    /* Channel type chip */
    .type-chip {
        display: inline-flex; align-items: center; gap: 5px; padding: 3px 9px; border-radius: 999px;
        font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: .4px;
        border: 1px solid var(--mono-border); background: var(--mono-surface-2); color: var(--mono-text);
    }
    .type-chip .mi { font-size: 14px; }

    /* Alerts */
    .alert {
        display: flex; align-items: center; gap: 8px;
        padding: 11px 14px; border-radius: 8px; font-size: 12.5px;
    }
    .alert .mi { font-size: 16px; flex-shrink: 0; }

    /* Secondary action reads as an outline button, not a second primary */
    .btn.btn-outline {
        background: transparent !important;
        color: var(--mono-text) !important;
        border: 1px solid var(--mono-border-strong) !important;
    }
    .btn.btn-outline:hover { background: var(--mono-hover) !important; }

    /* Table */
    .table-scroll { overflow-x: auto; }
    table { width: 100%; border-collapse: collapse; }
    th {
        text-align: left; padding: 9px 10px; font-size: 10.5px; font-weight: 600;
        text-transform: uppercase; letter-spacing: .5px; color: var(--mono-muted);
        border-bottom: 1px solid var(--mono-border); white-space: nowrap;
    }
    td { padding: 10px; font-size: 12.5px; border-bottom: 1px solid var(--mono-border); vertical-align: middle; }
    .cell-muted { color: var(--mono-muted); font-size: 11.5px; }
    .code-chip {
        display: inline-block; font-family: 'Consolas', 'Courier New', monospace; font-size: 11.5px;
        background: var(--mono-surface-2); border: 1px solid var(--mono-border); border-radius: 6px;
        padding: 2px 7px; color: var(--mono-text);
    }

    /* Modal */
    .modal-backdrop {
        display: none; position: fixed; inset: 0; z-index: 1000;
        background: rgba(0, 0, 0, .45);
        align-items: center; justify-content: center; padding: 24px;
    }
    .modal-backdrop.open { display: flex; }
    .modal-card {
        width: 100%; max-width: 520px; max-height: 90vh; overflow-y: auto;
        background: var(--mono-surface); border: 1px solid var(--mono-border);
        border-radius: 12px; box-shadow: 0 18px 48px rgba(0, 0, 0, .28);
    }
    .modal-head {
        display: flex; align-items: center; justify-content: space-between; gap: 12px;
        padding: 13px 18px; border-bottom: 1px solid var(--mono-border);
    }
    .modal-head h3 { margin: 0; font-size: 13.5px; font-weight: 600; color: var(--mono-text); }
    .modal-close {
        display: inline-flex; align-items: center; justify-content: center;
        width: 26px; height: 26px; padding: 0; font-family: inherit; cursor: pointer;
        background: none; border: 1px solid transparent; border-radius: 6px; color: var(--mono-muted);
    }
    .modal-close:hover { background: var(--mono-hover); color: var(--mono-text); border-color: var(--mono-border); }
    .modal-close .mi { font-size: 16px; }
    .modal-body { padding: 16px 18px; }
    .modal-foot {
        display: flex; align-items: center; justify-content: flex-end; gap: 8px;
        padding: 13px 18px; border-top: 1px solid var(--mono-border); background: var(--mono-surface-2);
    }
</style>

<div class="page-wrap">

    <div class="page-head">
        <h1>Payment API Configuration</h1>
        <p>Configure payment gateway credentials for processing transactions</p>
    </div>

    <?php if ($message): ?>
        <div class="alert alert-<?php echo $message_type === 'success' ? 'success' : 'error'; ?>" style="margin-bottom: 20px;">
            <span class="mi <?php echo $message_type === 'success' ? 'mi-check_circle' : 'mi-error'; ?>"></span>
            <span><?php echo htmlspecialchars($message); ?></span>
        </div>
    <?php endif; ?>

    <!-- PayHero API Configuration -->
    <div class="api-card" style="margin-bottom: 20px;">
        <div class="api-header">
            <div class="api-icon"><span class="mi mi-payment"></span></div>
            <div class="api-title">
                <h2>PayHero API</h2>
                <p>Credentials for MPESA STK Push and payment processing</p>
            </div>
            <?php if ($is_configured): ?>
                <span class="status-badge status-active"><span class="mi mi-check_circle"></span> Configured</span>
            <?php else: ?>
                <span class="status-badge status-inactive"><span class="mi mi-warning"></span> Not configured</span>
            <?php endif; ?>
        </div>

        <form method="POST" action="">
            <input type="hidden" name="action" value="save_payhero">

            <div class="form-grid">
                <div class="form-group">
                    <label for="api_username">API Username *</label>
                    <input type="text" id="api_username" name="api_username" class="form-control"
                           value="<?php echo htmlspecialchars($payhero['api_username'] ?? ''); ?>"
                           placeholder="e.g., vULTj5PJnPoAUFlzFzGo" required>
                </div>

                <div class="form-group">
                    <label for="api_password">API Password *</label>
                    <div class="key-wrap">
                        <input type="password" name="api_password" id="api_password" class="form-control"
                               value="<?php echo htmlspecialchars($payhero['api_password'] ?? ''); ?>"
                               placeholder="Enter API password" required autocomplete="off">
                        <button type="button" class="key-toggle" onclick="togglePassword()" aria-label="Show or hide password">
                            <span class="mi mi-visibility" id="password_icon"></span>
                        </button>
                    </div>
                </div>
            </div>

            <div class="form-grid">
                <div class="form-group">
                    <label for="account_id">Account ID *</label>
                    <input type="text" id="account_id" name="account_id" class="form-control"
                           value="<?php echo htmlspecialchars($payhero['account_id'] ?? ''); ?>"
                           placeholder="e.g., 7092" required>
                </div>

                <div class="form-group">
                    <label for="auth_token">Basic Auth Token *</label>
                    <input type="text" id="auth_token" name="auth_token" class="form-control"
                           value="<?php echo htmlspecialchars($payhero['auth_token'] ?? ''); ?>"
                           placeholder="Basic ..." required>
                </div>
            </div>

            <div class="form-group">
                <label for="channel_id">M-Pesa Channel ID</label>
                <input type="text" id="channel_id" name="channel_id" class="form-control"
                       value="<?php echo htmlspecialchars($payhero['channel_id'] ?? ''); ?>"
                       placeholder="e.g., 6745">
                <div class="form-help">Channel used when schools buy SMS credits. Leave blank to use the Account ID.</div>
            </div>

            <div class="form-group">
                <label for="callback_url">Callback URL *</label>
                <input type="url" id="callback_url" name="callback_url" class="form-control"
                       value="<?php echo htmlspecialchars($payhero['callback_url'] ?? ''); ?>"
                       placeholder="https://yourdomain.com/payment_callback.php" required>
                <div class="form-help">This URL will receive payment status notifications from PayHero</div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">
                    <span class="mi mi-save"></span> Save Configuration
                </button>
                <?php if ($is_configured): ?>
                    <a class="btn btn-outline" href="test_payhero_connection.php" target="_blank" rel="noopener">
                        <span class="mi mi-check_circle"></span> Test Connection
                    </a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <!-- Payment Channel Registration -->
    <div class="api-card" style="margin-bottom: 20px;">
        <div class="api-header">
            <div class="api-icon"><span class="mi mi-account_balance"></span></div>
            <div class="api-title">
                <h2>Payment Channels</h2>
                <p>Register and manage payment channels (Till, Paybill, Bank)</p>
            </div>
        </div>

        <form method="POST" action="" id="channelForm">
            <input type="hidden" name="action" value="register_channel">

            <div class="form-grid">
                <div class="form-group">
                    <label for="channel_type">Channel Type *</label>
                    <select name="channel_type" id="channel_type" class="form-control" required onchange="toggleBankFields()">
                        <option value="">-- Select Channel Type --</option>
                        <option value="till">Till Number</option>
                        <option value="paybill">Paybill Number</option>
                        <option value="bank">Bank Account</option>
                    </select>
                </div>

                <div class="form-group" id="short_code_group">
                    <label id="short_code_label" for="short_code">Short Code / Till Number *</label>
                    <input type="text" name="short_code" id="short_code" class="form-control"
                           placeholder="e.g., 123456" required>
                </div>
            </div>

            <div class="form-group" id="bank_paybill_group" style="display: none;">
                <label for="bank_paybill">Select Bank *</label>
                <select name="bank_paybill" id="bank_paybill" class="form-control" onchange="updateBankShortCode()">
                    <option value="">-- Select Bank --</option>
                    <?php foreach ($bankPaybills as $bank): ?>
                        <option value="<?php echo htmlspecialchars($bank['paybill']); ?>"
                                data-name="<?php echo htmlspecialchars($bank['name']); ?>">
                            <?php echo htmlspecialchars($bank['name']); ?> (<?php echo htmlspecialchars($bank['paybill']); ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group" id="account_number_group" style="display: none;">
                <label for="account_number">Account Number *</label>
                <input type="text" name="account_number" id="account_number" class="form-control"
                       placeholder="Enter your bank account number">
            </div>

            <div class="form-group">
                <label for="description">Description *</label>
                <input type="text" id="description" name="description" class="form-control"
                       placeholder="e.g., Main Till, School Paybill, KCB Account" required>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">
                    <span class="mi mi-add_circle"></span> Register Channel
                </button>
            </div>
        </form>

        <script>
        function toggleBankFields() {
            const channelType = document.getElementById('channel_type').value;
            const shortCodeGroup = document.getElementById('short_code_group');
            const shortCodeLabel = document.getElementById('short_code_label');
            const shortCodeInput = document.getElementById('short_code');
            const bankPaybillGroup = document.getElementById('bank_paybill_group');
            const accountNumberGroup = document.getElementById('account_number_group');
            const accountNumberInput = document.getElementById('account_number');
            
            if (channelType === 'bank') {
                // Show bank-specific fields
                bankPaybillGroup.style.display = 'block';
                accountNumberGroup.style.display = 'block';
                shortCodeGroup.style.display = 'none';
                shortCodeInput.removeAttribute('required');
                accountNumberInput.setAttribute('required', 'required');
                document.getElementById('bank_paybill').setAttribute('required', 'required');
            } else if (channelType === 'till') {
                // Till number
                shortCodeLabel.textContent = 'Till Number *';
                shortCodeInput.placeholder = 'e.g., 123456';
                shortCodeGroup.style.display = 'block';
                bankPaybillGroup.style.display = 'none';
                accountNumberGroup.style.display = 'none';
                shortCodeInput.setAttribute('required', 'required');
                accountNumberInput.removeAttribute('required');
                document.getElementById('bank_paybill').removeAttribute('required');
            } else if (channelType === 'paybill') {
                // Paybill number
                shortCodeLabel.textContent = 'Paybill Number *';
                shortCodeInput.placeholder = 'e.g., 400200';
                shortCodeGroup.style.display = 'block';
                bankPaybillGroup.style.display = 'none';
                accountNumberGroup.style.display = 'none';
                shortCodeInput.setAttribute('required', 'required');
                accountNumberInput.removeAttribute('required');
                document.getElementById('bank_paybill').removeAttribute('required');
            } else {
                // Reset
                shortCodeGroup.style.display = 'block';
                bankPaybillGroup.style.display = 'none';
                accountNumberGroup.style.display = 'none';
            }
        }
        
        function updateBankShortCode() {
            const bankSelect = document.getElementById('bank_paybill');
            const shortCodeInput = document.getElementById('short_code');
            shortCodeInput.value = bankSelect.value;
        }
        </script>
    </div>

    <!-- Registered Channels Table -->
    <?php if (count($channels) > 0): ?>
    <div class="api-card" style="margin-bottom: 20px;">
        <h3 style="font-size: 13px; font-weight: 600; margin: 0 0 10px;">Registered Payment Channels</h3>

        <div class="table-scroll">
            <table>
                <thead>
                    <tr>
                        <th>Channel ID</th>
                        <th>Type</th>
                        <th>Short Code</th>
                        <th>Account Number</th>
                        <th>Description</th>
                        <th>Balance</th>
                        <th>Status</th>
                        <th>Registered</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($channels as $channel): ?>
                    <?php
                        $ctype = $channel['channel_type'] ?? '';
                        $ctype_icon = $ctype === 'till' ? 'mi-store' : ($ctype === 'paybill' ? 'mi-receipt' : 'mi-account_balance');
                    ?>
                    <tr>
                        <td><span class="code-chip"><?php echo htmlspecialchars($channel['id']); ?></span></td>
                        <td>
                            <span class="type-chip">
                                <span class="mi <?php echo $ctype_icon; ?>"></span>
                                <?php echo htmlspecialchars($ctype); ?>
                            </span>
                        </td>
                        <td><span class="code-chip"><?php echo htmlspecialchars($channel['short_code']); ?></span></td>
                        <td class="cell-muted"><?php echo htmlspecialchars($channel['account_number'] ?? '-'); ?></td>
                        <td><?php echo htmlspecialchars($channel['description']); ?></td>
                        <td>KES <?php echo number_format($channel['balance_plain'] ?? 0, 2); ?></td>
                        <td>
                            <span class="status-badge <?php echo $channel['is_active'] ? 'status-active' : 'status-inactive'; ?>">
                                <span class="mi <?php echo $channel['is_active'] ? 'mi-check_circle' : 'mi-cancel'; ?>"></span>
                                <?php echo $channel['is_active'] ? 'Active' : 'Inactive'; ?>
                            </span>
                        </td>
                        <td class="cell-muted"><?php echo date('M d, Y', strtotime($channel['created_at'])); ?></td>
                        <td>
                            <button type="button" class="btn" onclick="openEditModal(<?php echo htmlspecialchars(json_encode($channel), ENT_QUOTES); ?>)">
                                <span class="mi mi-edit"></span> Edit
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <!-- Current System Configuration -->
    <div class="api-card" style="margin-bottom: 20px;">
        <h3 style="font-size: 13px; font-weight: 600; margin: 0 0 4px;">Current System Configuration</h3>

        <div class="kv">
            <span class="k">API Username</span>
            <span class="v"><code><?php echo htmlspecialchars($payhero['api_username'] ?? 'Not configured'); ?></code></span>
        </div>
        <div class="kv">
            <span class="k">Account ID</span>
            <span class="v"><code><?php echo htmlspecialchars($payhero['account_id'] ?? 'Not configured'); ?></code></span>
        </div>
        <div class="kv">
            <span class="k">Callback URL</span>
            <span class="v"><?php echo htmlspecialchars($payhero['callback_url'] ?? 'Not configured'); ?></span>
        </div>
    </div>

    <!-- API Endpoints -->
    <div class="api-card">
        <h3 style="font-size: 13px; font-weight: 600; margin: 0 0 4px;">API Endpoints</h3>

        <div class="kv">
            <span class="k">Payment API URL</span>
            <span class="v"><code>https://backend.payhero.co.ke/api/v2/payments</code></span>
        </div>
        <div class="kv">
            <span class="k">Payment Channels API</span>
            <span class="v"><code>https://backend.payhero.co.ke/api/v2/payment_channels</code></span>
        </div>
    </div>
</div>

<!-- Edit Channel Modal -->
<div id="editModal" class="modal-backdrop">
    <div class="modal-card" role="dialog" aria-modal="true" aria-labelledby="editModalTitle">
        <div class="modal-head">
            <h3 id="editModalTitle">Edit Payment Channel</h3>
            <button type="button" class="modal-close" onclick="closeEditModal()" aria-label="Close">
                <span class="mi mi-close"></span>
            </button>
        </div>

        <form id="editChannelForm" method="POST" action="">
            <input type="hidden" name="action" value="update_channel">
            <input type="hidden" name="channel_id" id="edit_channel_id">

            <div class="modal-body">
                <div class="form-grid">
                    <div class="form-group">
                        <label for="edit_channel_id_display">Channel ID</label>
                        <input type="text" id="edit_channel_id_display" class="form-control" readonly>
                    </div>
                    <div class="form-group">
                        <label for="edit_channel_type">Channel Type</label>
                        <input type="text" id="edit_channel_type" class="form-control" readonly>
                    </div>
                </div>

                <div class="form-group">
                    <label for="edit_short_code">Short Code</label>
                    <input type="text" name="short_code" id="edit_short_code" class="form-control" required>
                </div>

                <div class="form-group">
                    <label for="edit_account_number">Account Number</label>
                    <input type="text" name="account_number" id="edit_account_number" class="form-control">
                </div>

                <div class="form-group">
                    <label for="edit_description">Description *</label>
                    <input type="text" name="description" id="edit_description" class="form-control" required>
                </div>

                <div class="form-group" style="margin-bottom: 0;">
                    <label for="edit_is_active">Status</label>
                    <select name="is_active" id="edit_is_active" class="form-control">
                        <option value="1">Active</option>
                        <option value="0">Inactive</option>
                    </select>
                </div>
            </div>

            <div class="modal-foot">
                <button type="button" class="btn btn-outline" onclick="closeEditModal()">Cancel</button>
                <button type="submit" class="btn btn-primary">
                    <span class="mi mi-save"></span> Save Changes
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function togglePassword() {
    const passwordInput = document.getElementById('api_password');
    const passwordIcon = document.getElementById('password_icon');

    if (passwordInput.type === 'password') {
        passwordInput.type = 'text';
        passwordIcon.className = 'mi mi-visibility_off';
    } else {
        passwordInput.type = 'password';
        passwordIcon.className = 'mi mi-visibility';
    }
}

function openEditModal(channel) {
    document.getElementById('edit_channel_id').value = channel.id;
    document.getElementById('edit_channel_id_display').value = channel.id;
    document.getElementById('edit_channel_type').value = channel.channel_type;
    document.getElementById('edit_short_code').value = channel.short_code;
    document.getElementById('edit_account_number').value = channel.account_number || '';
    document.getElementById('edit_description').value = channel.description;
    document.getElementById('edit_is_active').value = channel.is_active ? '1' : '0';

    document.getElementById('editModal').classList.add('open');
}

function closeEditModal() {
    document.getElementById('editModal').classList.remove('open');
}

// Close modal when clicking outside
document.getElementById('editModal').addEventListener('click', function (e) {
    if (e.target === this) { closeEditModal(); }
});
document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') { closeEditModal(); }
});
</script>

<?php include 'includes/footer.php'; ?>
