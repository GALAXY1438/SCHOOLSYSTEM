<?php
require_once 'config/database.php';
require_once 'config/session.php';

requireSuperAdminLogin();

$db = (new SuperAdminDatabase())->connect();

// Ensure the settings table exists (self-healing, prevents fatal errors on a fresh DB)
try {
    $db->exec("CREATE TABLE IF NOT EXISTS sms_api_settings (
        id SERIAL PRIMARY KEY,
        provider_name VARCHAR(50) UNIQUE NOT NULL,
        api_key VARCHAR(255),
        sender_id VARCHAR(11),
        api_url VARCHAR(500),
        is_active SMALLINT DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
} catch (Exception $e) {}

$message = '';
$message_type = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'save_sms_api') {
        try {
            $provider   = trim($_POST['provider']);
            $api_key    = trim($_POST['api_key']);
            $sender_id  = trim($_POST['sender_id']);
            $api_url    = trim($_POST['api_url']);

            // Check if record exists (parameterised — no interpolation)
            $stmt = $db->prepare("SELECT id FROM sms_api_settings WHERE provider_name = ? LIMIT 1");
            $stmt->execute([$provider]);
            $exists = $stmt->fetch();
            
            if ($exists) {
                // Update existing
                $stmt = $db->prepare("
                    UPDATE sms_api_settings 
                    SET api_key = ?, 
                        sender_id = ?, 
                        api_url = ?
                    WHERE provider_name = ?
                ");
                $stmt->execute([$api_key, $sender_id, $api_url, $provider]);
            } else {
                // Insert new
                $stmt = $db->prepare("
                    INSERT INTO sms_api_settings 
                    (provider_name, api_key, sender_id, api_url, is_active, created_at)
                    VALUES (?, ?, ?, ?, 1, NOW())
                ");
                $stmt->execute([$provider, $api_key, $sender_id, $api_url]);
            }
            
            $message = 'SMS API credentials saved successfully!';
            $message_type = 'success';
            
            logSuperAdminActivity($db, 'sms_api_update', "Updated {$provider} SMS API credentials");
        } catch (Exception $e) {
            $message = 'Error saving credentials: ' . $e->getMessage();
            $message_type = 'error';
        }
    }
}

// Get current SMS API settings
$stmt = $db->query("SELECT * FROM sms_api_settings WHERE provider_name = 'BlessedTexts' LIMIT 1");
$sms_config = $stmt->fetch(PDO::FETCH_ASSOC);

// Default values if not configured yet - get from school database via SchoolDatabase class
if (!$sms_config) {
    try {
        // Look up which school database to use from the schools registry
        $stmt = $db->query("SELECT database_name FROM schools ORDER BY id LIMIT 1");
        $school_row = $stmt->fetch();
        $school_db_name = $school_row['database_name'] ?? 'sms1';

        $sms_db = (new SchoolDatabase($school_db_name))->connect();

        if ($sms_db) {
            $stmt = $sms_db->query("SELECT * FROM api_settings WHERE api_type = 'sms' LIMIT 1");
            $existing_config = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($existing_config) {
                $sms_config = [
                    'provider'  => 'blessedtexts',
                    'api_key'   => $existing_config['api_key'],
                    'sender_id' => $existing_config['sender_id'],
                    'api_url'   => 'https://api.blessedtexts.com/sms/send',
                ];
            }
        }
    } catch (Exception $e) {
        error_log('sms_api.php fallback config fetch error: ' . $e->getMessage());
    }

    // If still nothing, use empty defaults
    if (!$sms_config) {
        $sms_config = [
            'provider'  => 'blessedtexts',
            'api_key'   => '',
            'sender_id' => '',
            'api_url'   => 'https://api.blessedtexts.com/sms/send',
        ];
    }
}

// Get SMS balance from Blessed Texts API using school DB via SchoolDatabase class
$sms_balance = 0;
$balance_error = '';
try {
    // Resolve the school database name from the registry
    $stmt = $db->query("SELECT database_name FROM schools ORDER BY id LIMIT 1");
    $school_row = $stmt->fetch();
    $school_db_name = $school_row['database_name'] ?? 'sms1';

    $sms_db = (new SchoolDatabase($school_db_name))->connect();

    if ($sms_db) {
        $stmt = $sms_db->query("SELECT * FROM api_settings WHERE api_type = 'sms' LIMIT 1");
        $api_config = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($api_config && !empty($api_config['api_key'])) {
            require_once __DIR__ . '/../sms/includes/sms_helper.php';
            $sms = new BlessedTextsSMS($api_config['api_key'], $api_config['sender_id']);
            $balance_result = $sms->getBalance();

            if ($balance_result['success']) {
                $sms_balance = $balance_result['balance'];
            } else {
                $balance_error = $balance_result['error'] ?? 'Unable to fetch balance';
            }
        }
    } else {
        $balance_error = 'Could not connect to school database';
    }
} catch (Exception $e) {
    $balance_error = 'Error fetching balance: ' . $e->getMessage();
    error_log('sms_api.php balance fetch error: ' . $e->getMessage());
}

$page_title = "SMS API Configuration";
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
    background: linear-gradient(135deg, #ff9800 0%, #f57c00 100%);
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
    border-color: #ff9800;
    background: white;
    box-shadow: 0 0 0 3px rgba(255, 152, 0, 0.1);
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
    background: #ff9800;
    color: white;
    box-shadow: 0 2px 4px rgba(0,0,0,0.2);
}

.btn-primary:hover {
    background: #f57c00;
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
            SMS API Configuration
        </h1>
        <p style="color: #5f6368; font-size: 15px;">Configure SMS gateway credentials for sending messages</p>
    </div>

    <?php if ($message): ?>
        <div class="alert alert-<?php echo $message_type; ?>">
            <span class="mi <?php echo $message_type === 'success' ? 'mi-check_circle' : 'mi-error'; ?>"></span>
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>

    <!-- SMS Balance Card -->
    <div class="api-card" style="background: linear-gradient(135deg, #ff9800 0%, #f57c00 100%); color: white; margin-bottom: 24px;">
        <div style="display: flex; align-items: center; justify-content: space-between;">
            <div style="display: flex; align-items: center; gap: 20px;">
                <div style="width: 80px; height: 80px; background: rgba(255,255,255,0.2); border-radius: 50%; display: flex; align-items: center; justify-content: center;">
                    <span class="mi mi-cloud" style="font-size: 48px; color: white;"></span>
                </div>
                <div>
                    <h3 style="margin: 0 0 8px 0; font-size: 16px; font-weight: 400; opacity: 0.9;">API SMS Balance</h3>
                    <div style="font-size: 48px; font-weight: 700; line-height: 1;">
                        <?php echo number_format($sms_balance); ?>
                    </div>
                    <p style="margin: 8px 0 0 0; font-size: 14px; opacity: 0.9;">
                        <?php if ($balance_error): ?>
                            <span style="background: rgba(244,67,54,0.3); padding: 4px 8px; border-radius: 4px;">
                                <?php echo htmlspecialchars($balance_error); ?>
                            </span>
                        <?php else: ?>
                            Credits available in Blessed Texts API
                        <?php endif; ?>
                    </p>
                </div>
            </div>
            <div style="text-align: right;">
                <a href="https://sms.blessedtexts.com" target="_blank" style="display: inline-flex; align-items: center; gap: 8px; background: white; color: #ff9800; padding: 12px 24px; border-radius: 4px; text-decoration: none; font-weight: 500; font-size: 14px; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 8px;">
                    <span class="mi mi-open_in_new"></span>
                    Buy Credits
                </a>
                <div style="font-size: 12px; opacity: 0.9;">
                    Visit Blessed Texts portal
                </div>
            </div>
        </div>
    </div>

    <!-- Blessed Texts SMS API Configuration -->
    <div class="api-card">
        <div class="api-header">
            <div class="api-icon">
                <span class="mi mi-sms"></span>
            </div>
            <div class="api-title">
                <h2>Blessed Texts SMS API</h2>
                <p>Configure Blessed Texts SMS gateway for sending bulk messages</p>
            </div>
            <?php if ($sms_config && isset($sms_config['id'])): ?>
                <div style="margin-left: auto;">
                    <span class="status-badge status-active">
                        <span class="mi mi-check_circle" style="font-size: 16px;"></span>
                        Configured
                    </span>
                </div>
            <?php endif; ?>
        </div>

        <form method="POST" action="">
            <input type="hidden" name="action" value="save_sms_api">
            <input type="hidden" name="provider" value="blessedtexts">
            
            <div class="form-grid">
                <div class="form-group">
                    <label>API Key *</label>
                    <div style="position: relative;">
                        <input type="password" name="api_key" id="sms_api_key" class="form-control" 
                               value="<?php echo htmlspecialchars($sms_config['api_key'] ?? ''); ?>" 
                               placeholder="Enter your Blessed Texts API key" required>
                        <button type="button" onclick="toggleSMSApiKey()" 
                                style="position: absolute; right: 12px; top: 50%; transform: translateY(-50%); background: none; border: none; cursor: pointer; padding: 8px; display: flex; align-items: center;">
                            <span class="mi mi-visibility" id="sms_api_key_icon" style="color: #5f6368; font-size: 20px;"></span>
                        </button>
                    </div>
                </div>

                <div class="form-group">
                    <label>Sender ID *</label>
                    <input type="text" name="sender_id" class="form-control" 
                           value="<?php echo htmlspecialchars($sms_config['sender_id'] ?? ''); ?>" 
                           placeholder="e.g., SCHOOLSMS" required maxlength="11">
                    <small style="color: #5f6368; font-size: 12px; display: block; margin-top: 6px;">
                        Maximum 11 characters
                    </small>
                </div>
            </div>

            <div class="form-group">
                <label>API URL *</label>
                <input type="url" name="api_url" class="form-control" 
                       value="<?php echo htmlspecialchars($sms_config['api_url'] ?? ''); ?>" 
                       placeholder="https://api.blessedtexts.com/sms/send" required>
                <small style="color: #5f6368; font-size: 12px; display: block; margin-top: 6px;">
                    The endpoint URL for sending SMS messages
                </small>
            </div>

            <div style="display: flex; gap: 12px; margin-top: 32px;">
                <button type="submit" class="btn btn-primary">
                    <span class="mi mi-save"></span>
                    Save Configuration
                </button>
                
                <?php if ($sms_config && isset($sms_config['id'])): ?>
                <a href="test_sms_connection.php" target="_blank" class="btn" style="background: #4caf50; text-decoration: none; color: white;">
                    <span class="mi mi-check_circle"></span>
                    Test Connection
                </a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <!-- Current System Configuration -->
    <div class="api-card">
        <h3 style="margin: 0 0 16px 0; font-size: 18px; font-weight: 500; color: #202124;">
            Current System Configuration
        </h3>
        
        <div style="background: #f8f9fa; padding: 16px; border-radius: 4px; margin-bottom: 12px;">
            <div style="display: flex; justify-content: space-between; align-items: start;">
                <div style="flex: 1;">
                    <strong style="color: #202124; display: block; margin-bottom: 8px;">Provider:</strong>
                    <code style="display: block; color: #ff9800; font-size: 13px; background: white; padding: 8px; border-radius: 4px;">
                        <?php echo htmlspecialchars($sms_config['provider'] ?? 'Not configured'); ?>
                    </code>
                </div>
            </div>
        </div>

        <div style="background: #f8f9fa; padding: 16px; border-radius: 4px; margin-bottom: 12px;">
            <div style="display: flex; justify-content: space-between; align-items: start;">
                <div style="flex: 1;">
                    <strong style="color: #202124; display: block; margin-bottom: 8px;">Sender ID:</strong>
                    <code style="display: block; color: #ff9800; font-size: 13px; background: white; padding: 8px; border-radius: 4px;">
                        <?php echo htmlspecialchars($sms_config['sender_id'] ?? 'Not configured'); ?>
                    </code>
                </div>
            </div>
        </div>

        <div style="background: #f8f9fa; padding: 16px; border-radius: 4px; margin-bottom: 12px;">
            <div style="display: flex; justify-content: space-between; align-items: start;">
                <div style="flex: 1;">
                    <strong style="color: #202124; display: block; margin-bottom: 8px;">API URL:</strong>
                    <code style="display: block; color: #ff9800; font-size: 13px; background: white; padding: 8px; border-radius: 4px; word-break: break-all;">
                        <?php echo htmlspecialchars($sms_config['api_url'] ?? 'Not configured'); ?>
                    </code>
                </div>
            </div>
        </div>
    </div>

    <!-- API Documentation -->
    <div class="api-card">
        <h3 style="margin: 0 0 16px 0; font-size: 18px; font-weight: 500; color: #202124;">
            API Information
        </h3>
        
        <div style="background: #fff3cd; padding: 16px; border-radius: 8px; border-left: 4px solid #ff9800; margin-bottom: 16px;">
            <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 8px;">
                <span class="mi mi-info" style="color: #f57c00;"></span>
                <strong style="color: #e65100;">Where These Credentials Are Used</strong>
            </div>
            <p style="color: #e65100; font-size: 13px; line-height: 1.6; margin: 0;">
                These credentials will be used for:
            </p>
            <ul style="color: #e65100; font-size: 13px; margin: 8px 0 0 20px; line-height: 1.8;">
                <li>Sending SMS notifications to parents</li>
                <li>Sending bulk SMS messages</li>
                <li>Sending attendance alerts</li>
                <li>Sending fee payment reminders</li>
                <li>All system SMS communications</li>
            </ul>
        </div>
    </div>
</div>

<script>
function toggleSMSApiKey() {
    const apiKeyInput = document.getElementById('sms_api_key');
    const apiKeyIcon = document.getElementById('sms_api_key_icon');
    
    if (apiKeyInput.type === 'password') {
        apiKeyInput.type = 'text';
        apiKeyIcon.className = 'mi mi-visibility_off';
    } else {
        apiKeyInput.type = 'password';
        apiKeyIcon.className = 'mi mi-visibility';
    }
}
</script>

<?php include 'includes/footer.php'; ?>
