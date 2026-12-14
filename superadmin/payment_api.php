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

$message = '';
$message_type = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'save_payhero') {
        try {
            $api_username = trim($_POST['api_username']);
            $api_password = trim($_POST['api_password']);
            $account_id = trim($_POST['account_id']);
            $auth_token = trim($_POST['auth_token']);
            $callback_url = trim($_POST['callback_url']);
            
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
                        auth_token = ?, 
                        callback_url = ?,
                        updated_at = CURRENT_TIMESTAMP
                    WHERE provider_name = 'PayHero'
                ");
                $stmt->execute([$api_username, $api_password, $account_id, $auth_token, $callback_url]);
            } else {
                // Insert new
                $stmt = $db->prepare("
                    INSERT INTO payment_api_settings 
                    (provider_name, api_username, api_password, account_id, auth_token, callback_url, is_active, created_at)
                    VALUES ('PayHero', ?, ?, ?, ?, ?, 1, NOW())
                ");
                $stmt->execute([$api_username, $api_password, $account_id, $auth_token, $callback_url]);
            }
            
            $message = 'PayHero API credentials saved successfully!';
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
                $message = "Payment channel registered successfully! Channel ID: {$result['id']}";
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
                $message = "Payment channel updated successfully!";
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
.api-card {
    background: white;
    border-radius: 8px;
    padding: 32px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    margin-bottom: 24px;
}

.api-header {
    display: flex;
    align-items: center;
    gap: 16px;
    margin-bottom: 24px;
    padding-bottom: 20px;
    border-bottom: 2px solid #e0e0e0;
}

.api-icon {
    width: 64px;
    height: 64px;
    border-radius: 12px;
    background: linear-gradient(135deg, #1976d2 0%, #1565c0 100%);
    display: flex;
    align-items: center;
    justify-content: center;
}

.api-icon .mi {
    font-size: 36px;
    color: white;
}

.api-title h2 {
    font-size: 24px;
    font-weight: 500;
    color: #202124;
    margin-bottom: 4px;
}

.api-title p {
    font-size: 14px;
    color: #5f6368;
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 24px;
    margin-bottom: 24px;
}

.form-group {
    margin-bottom: 24px;
}

.form-group label {
    display: block;
    font-size: 13px;
    font-weight: 500;
    color: #5f6368;
    margin-bottom: 8px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.form-control {
    width: 100%;
    padding: 14px 16px;
    border: 1px solid #dadce0;
    border-radius: 4px;
    font-size: 15px;
    font-family: 'Segoe UI', 'Segoe UI Variable', system-ui, -apple-system, BlinkMacSystemFont, 'Inter', Roboto, 'Helvetica Neue', Arial, sans-serif;
    transition: all 0.2s ease;
    background: #fafafa;
}

.form-control:focus {
    outline: none;
    border-color: #1976d2;
    background: white;
    box-shadow: 0 0 0 3px rgba(25, 118, 210, 0.1);
}

.form-control[readonly] {
    background: #f5f5f5;
    color: #5f6368;
}

.btn {
    padding: 14px 28px;
    border: none;
    border-radius: 4px;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    text-decoration: none;
    transition: all 0.2s ease;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.btn-primary {
    background: #1976d2;
    color: white;
    box-shadow: 0 2px 4px rgba(0,0,0,0.2);
}

.btn-primary:hover {
    background: #1565c0;
    box-shadow: 0 4px 8px rgba(0,0,0,0.3);
}

.btn .mi {
    font-size: 20px;
}

.alert {
    padding: 16px 20px;
    border-radius: 4px;
    margin-bottom: 24px;
    display: flex;
    align-items: center;
    gap: 12px;
    font-size: 14px;
    animation: slideIn 0.3s ease;
}

@keyframes slideIn {
    from {
        opacity: 0;
        transform: translateY(-10px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.alert-success {
    background: #e8f5e9;
    color: #2e7d32;
    border-left: 4px solid #4caf50;
}

.alert-error {
    background: #ffebee;
    color: #c62828;
    border-left: 4px solid #f44336;
}

.alert .mi {
    font-size: 24px;
}

.info-box {
    background: #e3f2fd;
    padding: 20px;
    border-radius: 8px;
    border-left: 4px solid #1976d2;
    margin-bottom: 24px;
}

.info-box h4 {
    margin: 0 0 12px 0;
    color: #1976d2;
    font-size: 16px;
    font-weight: 500;
}

.info-box p {
    margin: 0 0 8px 0;
    color: #1565c0;
    font-size: 14px;
    line-height: 1.6;
}

.info-box code {
    background: rgba(25, 118, 210, 0.1);
    padding: 2px 8px;
    border-radius: 3px;
    font-family: 'Courier New', monospace;
    font-size: 13px;
}

.status-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 12px;
    border-radius: 16px;
    font-size: 12px;
    font-weight: 500;
    text-transform: uppercase;
}

.status-active {
    background: #e8f5e9;
    color: #2e7d32;
}

.status-inactive {
    background: #ffebee;
    color: #c62828;
}
</style>

<div style="padding: 24px;">
    <div style="margin-bottom: 32px;">
        <h1 style="font-size: 28px; font-weight: 600; color: #202124; margin-bottom: 8px;">
            Payment API Configuration
        </h1>
        <p style="color: #5f6368; font-size: 15px;">Configure payment gateway credentials for processing transactions</p>
    </div>

    <?php if ($message): ?>
        <div class="alert alert-<?php echo $message_type; ?>">
            <span class="mi <?php echo $message_type === 'success' ? 'mi-check_circle' : 'mi-error'; ?>"></span>
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>

    <!-- PayHero API Configuration -->
    <div class="api-card">
        <div class="api-header">
            <div class="api-icon">
                <span class="mi mi-payment"></span>
            </div>
            <div class="api-title">
                <h2>PayHero API</h2>
                <p>Configure PayHero payment gateway for MPESA STK Push and payment processing</p>
            </div>
            <?php if ($payhero): ?>
                <div style="margin-left: auto;">
                    <span class="status-badge status-active">
                        <span class="mi mi-check_circle" style="font-size: 16px;"></span>
                        Configured
                    </span>
                </div>
            <?php endif; ?>
        </div>

        <form method="POST" action="">
            <input type="hidden" name="action" value="save_payhero">
            
            <div class="form-grid">
                <div class="form-group">
                    <label>API Username *</label>
                    <input type="text" name="api_username" class="form-control" 
                           value="<?php echo htmlspecialchars($payhero['api_username'] ?? ''); ?>" 
                           placeholder="e.g., vULTj5PJnPoAUFlzFzGo" required>
                </div>

                <div class="form-group">
                    <label>API Password *</label>
                    <div style="position: relative;">
                        <input type="password" name="api_password" id="api_password" class="form-control" 
                               value="<?php echo htmlspecialchars($payhero['api_password'] ?? ''); ?>" 
                               placeholder="Enter API password" required>
                        <button type="button" onclick="togglePassword()" 
                                style="position: absolute; right: 12px; top: 50%; transform: translateY(-50%); background: none; border: none; cursor: pointer; padding: 8px; display: flex; align-items: center;">
                            <span class="mi mi-visibility" id="password_icon" style="color: #5f6368; font-size: 20px;"></span>
                        </button>
                    </div>
                </div>
            </div>

            <div class="form-grid">
                <div class="form-group">
                    <label>Account ID *</label>
                    <input type="text" name="account_id" class="form-control" 
                           value="<?php echo htmlspecialchars($payhero['account_id'] ?? ''); ?>" 
                           placeholder="e.g., 7092" required>
                </div>

                <div class="form-group">
                    <label>Basic Auth Token *</label>
                    <input type="text" name="auth_token" class="form-control" 
                           value="<?php echo htmlspecialchars($payhero['auth_token'] ?? ''); ?>" 
                           placeholder="Basic ..." required>
                </div>
            </div>

            <div class="form-group">
                <label>Callback URL *</label>
                <input type="url" name="callback_url" class="form-control" 
                       value="<?php echo htmlspecialchars($payhero['callback_url'] ?? ''); ?>" 
                       placeholder="https://yourdomain.com/payment_callback.php" required>
                <small style="color: #5f6368; font-size: 12px; display: block; margin-top: 6px;">
                    This URL will receive payment status notifications from PayHero
                </small>
            </div>

            <div style="display: flex; gap: 12px; margin-top: 32px;">
                <button type="submit" class="btn btn-primary">
                    <span class="mi mi-save"></span>
                    Save Configuration
                </button>
                
                <?php if ($payhero && isset($payhero['id'])): ?>
                <a href="test_payhero_connection.php" target="_blank" class="btn" style="background: #4caf50; text-decoration: none;">
                    <span class="mi mi-check_circle"></span>
                    Test Connection
                </a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <!-- Payment Channel Registration -->
    <div class="api-card">
        <div class="api-header">
            <div class="api-icon" style="background: linear-gradient(135deg, #4caf50 0%, #388e3c 100%);">
                <span class="mi mi-account_balance"></span>
            </div>
            <div class="api-title">
                <h2>Payment Channels</h2>
                <p>Register and manage payment channels (Till, Paybill, Bank)</p>
            </div>
        </div>

        <form method="POST" action="" id="channelForm">
            <input type="hidden" name="action" value="register_channel">
            
            <div class="form-grid">
                <div class="form-group">
                    <label>Channel Type *</label>
                    <select name="channel_type" id="channel_type" class="form-control" required onchange="toggleBankFields()">
                        <option value="">-- Select Channel Type --</option>
                        <option value="till">Till Number</option>
                        <option value="paybill">Paybill Number</option>
                        <option value="bank">Bank Account</option>
                    </select>
                </div>

                <div class="form-group" id="short_code_group">
                    <label id="short_code_label">Short Code / Till Number *</label>
                    <input type="text" name="short_code" id="short_code" class="form-control" 
                           placeholder="e.g., 123456" required>
                </div>
            </div>

            <div class="form-group" id="bank_paybill_group" style="display: none;">
                <label>Select Bank *</label>
                <select name="bank_paybill" id="bank_paybill" class="form-control" onchange="updateBankShortCode()">
                    <option value="">-- Select Bank --</option>
                    <?php foreach ($bankPaybills as $bank): ?>
                        <option value="<?php echo htmlspecialchars($bank['paybill']); ?>" 
                                data-name="<?php echo htmlspecialchars($bank['name']); ?>">
                            <?php echo htmlspecialchars($bank['name']); ?> (<?php echo $bank['paybill']; ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group" id="account_number_group" style="display: none;">
                <label>Account Number *</label>
                <input type="text" name="account_number" id="account_number" class="form-control" 
                       placeholder="Enter your bank account number">
            </div>

            <div class="form-group">
                <label>Description *</label>
                <input type="text" name="description" class="form-control" 
                       placeholder="e.g., Main Till, School Paybill, KCB Account" required>
            </div>

            <div style="display: flex; gap: 12px; margin-top: 24px;">
                <button type="submit" class="btn btn-primary" style="background: #4caf50;">
                    <span class="mi mi-add_circle"></span>
                    Register Channel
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
    <div class="api-card">
        <h3 style="margin: 0 0 20px 0; font-size: 18px; font-weight: 500; color: #202124;">
            Registered Payment Channels
        </h3>
        
        <div style="overflow-x: auto;">
            <table style="width: 100%; border-collapse: collapse;">
                <thead>
                    <tr style="background: #f5f5f5; border-bottom: 2px solid #e0e0e0;">
                        <th style="padding: 12px; text-align: left; font-size: 13px; font-weight: 500; color: #5f6368;">Channel ID</th>
                        <th style="padding: 12px; text-align: left; font-size: 13px; font-weight: 500; color: #5f6368;">Type</th>
                        <th style="padding: 12px; text-align: left; font-size: 13px; font-weight: 500; color: #5f6368;">Short Code</th>
                        <th style="padding: 12px; text-align: left; font-size: 13px; font-weight: 500; color: #5f6368;">Account Number</th>
                        <th style="padding: 12px; text-align: left; font-size: 13px; font-weight: 500; color: #5f6368;">Description</th>
                        <th style="padding: 12px; text-align: left; font-size: 13px; font-weight: 500; color: #5f6368;">Balance</th>
                        <th style="padding: 12px; text-align: left; font-size: 13px; font-weight: 500; color: #5f6368;">Status</th>
                        <th style="padding: 12px; text-align: left; font-size: 13px; font-weight: 500; color: #5f6368;">Registered</th>
                        <th style="padding: 12px; text-align: left; font-size: 13px; font-weight: 500; color: #5f6368;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($channels as $channel): ?>
                    <tr style="border-bottom: 1px solid #e0e0e0;">
                        <td style="padding: 12px; font-size: 14px; color: #202124;">
                            <strong><?php echo htmlspecialchars($channel['id']); ?></strong>
                        </td>
                        <td style="padding: 12px; font-size: 14px;">
                            <span style="display: inline-flex; align-items: center; gap: 6px; padding: 4px 12px; border-radius: 12px; font-size: 12px; font-weight: 500; text-transform: uppercase;
                                <?php 
                                if ($channel['channel_type'] === 'till') echo 'background: #e3f2fd; color: #1976d2;';
                                elseif ($channel['channel_type'] === 'paybill') echo 'background: #f3e5f5; color: #7b1fa2;';
                                else echo 'background: #e8f5e9; color: #388e3c;';
                                ?>">
                                <span class="mi 
                                    <?php 
                                    if ($channel['channel_type'] === 'till') echo 'mi-store';
                                    elseif ($channel['channel_type'] === 'paybill') echo 'mi-receipt';
                                    else echo 'mi-account_balance';
                                    ?>
                                " style="font-size: 14px;"></span>
                                <?php echo htmlspecialchars($channel['channel_type']); ?>
                            </span>
                        </td>
                        <td style="padding: 12px; font-size: 14px; color: #202124; font-family: monospace;">
                            <?php echo htmlspecialchars($channel['short_code']); ?>
                        </td>
                        <td style="padding: 12px; font-size: 14px; color: #5f6368; font-family: monospace;">
                            <?php echo htmlspecialchars($channel['account_number'] ?? '-'); ?>
                        </td>
                        <td style="padding: 12px; font-size: 14px; color: #202124;">
                            <?php echo htmlspecialchars($channel['description']); ?>
                        </td>
                        <td style="padding: 12px; font-size: 14px; color: #202124; font-weight: 500;">
                            KES <?php echo number_format($channel['balance_plain'] ?? 0, 2); ?>
                        </td>
                        <td style="padding: 12px;">
                            <span class="status-badge <?php echo $channel['is_active'] ? 'status-active' : 'status-inactive'; ?>">
                                <span class="mi 
                                    <?php echo $channel['is_active'] ? 'mi-check_circle' : 'mi-cancel'; ?>
                                " style="font-size: 14px;"></span>
                                <?php echo $channel['is_active'] ? 'Active' : 'Inactive'; ?>
                            </span>
                        </td>
                        <td style="padding: 12px; font-size: 13px; color: #5f6368;">
                            <?php echo date('M d, Y', strtotime($channel['created_at'])); ?>
                        </td>
                        <td style="padding: 12px;">
                            <button onclick='openEditModal(<?php echo json_encode($channel); ?>)' 
                                    style="background: #1976d2; color: white; border: none; padding: 8px 16px; border-radius: 4px; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; font-size: 13px; font-weight: 500;">
                                <span class="mi mi-edit" style="font-size: 16px;"></span>
                                Edit
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <!-- API Documentation -->
    <div class="api-card">
        <h3 style="margin: 0 0 16px 0; font-size: 18px; font-weight: 500; color: #202124;">
            Current System Configuration
        </h3>
        
        <div style="background: #f8f9fa; padding: 16px; border-radius: 4px; margin-bottom: 12px;">
            <div style="display: flex; justify-content: space-between; align-items: start;">
                <div style="flex: 1;">
                    <strong style="color: #202124; display: block; margin-bottom: 8px;">API Username:</strong>
                    <code style="display: block; color: #1976d2; font-size: 13px; background: white; padding: 8px; border-radius: 4px;">
                        <?php echo htmlspecialchars($payhero['api_username'] ?? 'Not configured'); ?>
                    </code>
                </div>
            </div>
        </div>

        <div style="background: #f8f9fa; padding: 16px; border-radius: 4px; margin-bottom: 12px;">
            <div style="display: flex; justify-content: space-between; align-items: start;">
                <div style="flex: 1;">
                    <strong style="color: #202124; display: block; margin-bottom: 8px;">Account ID:</strong>
                    <code style="display: block; color: #1976d2; font-size: 13px; background: white; padding: 8px; border-radius: 4px;">
                        <?php echo htmlspecialchars($payhero['account_id'] ?? 'Not configured'); ?>
                    </code>
                </div>
            </div>
        </div>

        <div style="background: #f8f9fa; padding: 16px; border-radius: 4px; margin-bottom: 12px;">
            <div style="display: flex; justify-content: space-between; align-items: start;">
                <div style="flex: 1;">
                    <strong style="color: #202124; display: block; margin-bottom: 8px;">Callback URL:</strong>
                    <code style="display: block; color: #1976d2; font-size: 13px; background: white; padding: 8px; border-radius: 4px; word-break: break-all;">
                        <?php echo htmlspecialchars($payhero['callback_url'] ?? 'Not configured'); ?>
                    </code>
                </div>
            </div>
        </div>
    </div>

    <!-- API Documentation -->
    <div class="api-card">
        <h3 style="margin: 0 0 16px 0; font-size: 18px; font-weight: 500; color: #202124;">
            API Endpoints
        </h3>
        
        <div style="background: #f8f9fa; padding: 16px; border-radius: 4px; margin-bottom: 12px;">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <strong style="color: #202124;">Payment API URL:</strong>
                    <code style="display: block; margin-top: 4px; color: #1976d2; font-size: 13px;">
                        https://backend.payhero.co.ke/api/v2/payments
                    </code>
                </div>
            </div>
        </div>

        <div style="background: #f8f9fa; padding: 16px; border-radius: 4px;">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <strong style="color: #202124;">Payment Channels API:</strong>
                    <code style="display: block; margin-top: 4px; color: #1976d2; font-size: 13px;">
                        https://backend.payhero.co.ke/api/v2/payment_channels
                    </code>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Edit Channel Modal -->
<div id="editModal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 9999; align-items: center; justify-content: center;">
    <div style="background: white; border-radius: 8px; width: 90%; max-width: 600px; max-height: 90vh; overflow-y: auto; box-shadow: 0 4px 20px rgba(0,0,0,0.3);">
        <div style="padding: 24px; border-bottom: 1px solid #e0e0e0; display: flex; justify-content: space-between; align-items: center;">
            <h3 style="margin: 0; font-size: 20px; font-weight: 500; color: #202124;">Edit Payment Channel</h3>
            <button onclick="closeEditModal()" style="background: none; border: none; cursor: pointer; padding: 8px;">
                <span class="mi mi-close" style="color: #5f6368;"></span>
            </button>
        </div>
        
        <form id="editChannelForm" method="POST" action="" style="padding: 24px;">
            <input type="hidden" name="action" value="update_channel">
            <input type="hidden" name="channel_id" id="edit_channel_id">
            
            <div style="margin-bottom: 20px;">
                <label style="display: block; font-size: 13px; font-weight: 500; color: #5f6368; margin-bottom: 8px; text-transform: uppercase; letter-spacing: 0.5px;">
                    Channel ID
                </label>
                <input type="text" id="edit_channel_id_display" class="form-control" readonly style="background: #f5f5f5;">
            </div>
            
            <div style="margin-bottom: 20px;">
                <label style="display: block; font-size: 13px; font-weight: 500; color: #5f6368; margin-bottom: 8px; text-transform: uppercase; letter-spacing: 0.5px;">
                    Channel Type
                </label>
                <input type="text" id="edit_channel_type" class="form-control" readonly style="background: #f5f5f5;">
            </div>
            
            <div style="margin-bottom: 20px;">
                <label style="display: block; font-size: 13px; font-weight: 500; color: #5f6368; margin-bottom: 8px; text-transform: uppercase; letter-spacing: 0.5px;">
                    Short Code
                </label>
                <input type="text" name="short_code" id="edit_short_code" class="form-control" required>
            </div>
            
            <div style="margin-bottom: 20px;">
                <label style="display: block; font-size: 13px; font-weight: 500; color: #5f6368; margin-bottom: 8px; text-transform: uppercase; letter-spacing: 0.5px;">
                    Account Number
                </label>
                <input type="text" name="account_number" id="edit_account_number" class="form-control">
            </div>
            
            <div style="margin-bottom: 20px;">
                <label style="display: block; font-size: 13px; font-weight: 500; color: #5f6368; margin-bottom: 8px; text-transform: uppercase; letter-spacing: 0.5px;">
                    Description *
                </label>
                <input type="text" name="description" id="edit_description" class="form-control" required>
            </div>
            
            <div style="margin-bottom: 20px;">
                <label style="display: block; font-size: 13px; font-weight: 500; color: #5f6368; margin-bottom: 8px; text-transform: uppercase; letter-spacing: 0.5px;">
                    Status
                </label>
                <select name="is_active" id="edit_is_active" class="form-control">
                    <option value="1">Active</option>
                    <option value="0">Inactive</option>
                </select>
            </div>
            
            <div style="display: flex; gap: 12px; justify-content: flex-end; margin-top: 24px;">
                <button type="button" onclick="closeEditModal()" class="btn" style="background: #f5f5f5; color: #5f6368;">
                    Cancel
                </button>
                <button type="submit" class="btn btn-primary">
                    <span class="mi mi-save"></span>
                    Save Changes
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
    
    const modal = document.getElementById('editModal');
    modal.style.display = 'flex';
}

function closeEditModal() {
    document.getElementById('editModal').style.display = 'none';
}

// Close modal when clicking outside
document.getElementById('editModal').addEventListener('click', function(e) {
    if (e.target === this) {
        closeEditModal();
    }
});
</script>

<?php include 'includes/footer.php'; ?>
