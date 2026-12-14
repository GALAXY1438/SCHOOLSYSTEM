<?php
require_once 'config/database.php';
require_once 'config/session.php';

// Check if user is logged in as super admin
requireSuperAdminLogin();

// Simple sanitize function
function sanitize($input) {
    return htmlspecialchars(trim($input), ENT_QUOTES, 'UTF-8');
}

$db = (new SuperAdminDatabase())->connect();

if (!$db) {
    die("Database connection failed!");
}

$message = '';
$message_type = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action']) && $_POST['action'] === 'save_settings') {
        $callback_url = isset($_POST['callback_url']) ? sanitize($_POST['callback_url']) : '';
        $api_url = isset($_POST['api_url']) ? sanitize($_POST['api_url']) : '';
        $auth_token = isset($_POST['auth_token']) ? sanitize($_POST['auth_token']) : '';
        $channel_id = isset($_POST['channel_id']) ? sanitize($_POST['channel_id']) : '';
        
        // Validation
        if (empty($callback_url) || empty($api_url) || empty($auth_token) || empty($channel_id)) {
            $message = "All fields are required.";
            $message_type = 'error';
        } else {
            try {
                // Check if settings exist
                $stmt = $db->prepare("SELECT COUNT(*) FROM payment_settings WHERE setting_type = 'sms_payment'");
                $stmt->execute();
                $exists = $stmt->fetchColumn() > 0;
                
                if ($exists) {
                    // Update existing settings
                    $stmt = $db->prepare("
                        UPDATE payment_settings 
                        SET callback_url = ?, api_url = ?, auth_token = ?, channel_id = ?, updated_at = NOW()
                        WHERE setting_type = 'sms_payment'
                    ");
                    $stmt->execute([$callback_url, $api_url, $auth_token, $channel_id]);
                } else {
                    // Insert new settings
                    $stmt = $db->prepare("
                        INSERT INTO payment_settings (setting_type, callback_url, api_url, auth_token, channel_id, created_at, updated_at)
                        VALUES ('sms_payment', ?, ?, ?, ?, NOW(), NOW())
                    ");
                    $stmt->execute([$callback_url, $api_url, $auth_token, $channel_id]);
                }
                
                // Log the action
                $stmt = $db->prepare("
                    INSERT INTO admin_actions (
                        admin_id, action_type, target_school, details, created_at
                    ) VALUES (?, 'payment_settings_update', 'global', ?, NOW())
                ");
                
                $details = "Updated SMS payment settings - Channel ID: {$channel_id}";
                $stmt->execute([getSuperAdminId(), $details]);
                
                $message = "SMS payment settings saved successfully!";
                $message_type = 'success';
                
            } catch (Exception $e) {
                $message = "Error saving settings: " . $e->getMessage();
                $message_type = 'error';
            }
        }
    }
}

// Get current settings
$current_settings = [
    'callback_url' => '',
    'api_url' => 'https://backend.payhero.co.ke/api/v2/payments',
    'auth_token' => '',
    'channel_id' => ''
];

try {
    $stmt = $db->prepare("SELECT * FROM payment_settings WHERE setting_type = 'sms_payment' LIMIT 1");
    $stmt->execute();
    $settings = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($settings) {
        $current_settings = [
            'callback_url' => $settings['callback_url'],
            'api_url' => $settings['api_url'],
            'auth_token' => $settings['auth_token'],
            'channel_id' => $settings['channel_id']
        ];
    }
} catch (Exception $e) {
    // Settings table might not exist, we'll handle this gracefully
}

$page_title = "SMS Payment Settings";
include 'includes/header.php';
?>

<style>
.settings-container {
    max-width: 800px;
    margin: 0 auto;
}

.card {
    background: white;
    border-radius: 8px;
    padding: 24px;
    margin-bottom: 24px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

.card-header {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 8px;
}

.card-title {
    font-size: 20px;
    font-weight: 500;
    color: #202124;
    margin: 0;
}

.card-subtitle {
    color: #5f6368;
    font-size: 14px;
    margin-bottom: 24px;
}

.form-group {
    margin-bottom: 20px;
}

.form-group label {
    display: block;
    font-size: 14px;
    font-weight: 500;
    color: #202124;
    margin-bottom: 8px;
}

.form-group label .required {
    color: #d32f2f;
}

.form-control {
    width: 100%;
    padding: 12px 16px;
    border: 1px solid #dadce0;
    border-radius: 4px;
    font-size: 14px;
    font-family: 'Segoe UI', 'Segoe UI Variable', system-ui, -apple-system, BlinkMacSystemFont, 'Inter', Roboto, 'Helvetica Neue', Arial, sans-serif;
    transition: border-color 0.2s;
    box-sizing: border-box;
}

.form-control:focus {
    outline: none;
    border-color: #1976d2;
    box-shadow: 0 0 0 2px rgba(25, 118, 210, 0.2);
}

.form-control.monospace {
    font-family: 'Courier New', monospace;
    font-size: 13px;
}

.form-help {
    font-size: 12px;
    color: #5f6368;
    margin-top: 4px;
    line-height: 1.4;
}

.current-value {
    background: #f8f9fa;
    padding: 8px 12px;
    border-radius: 4px;
    font-family: 'Courier New', monospace;
    font-size: 12px;
    color: #5f6368;
    margin-top: 4px;
    word-break: break-all;
}

.alert {
    padding: 12px 16px;
    border-radius: 4px;
    margin-bottom: 20px;
    font-size: 14px;
    display: flex;
    align-items: center;
    gap: 8px;
}

.alert.success {
    background: #e8f5e9;
    color: #2e7d32;
    border-left: 4px solid #4caf50;
}

.alert.error {
    background: #ffebee;
    color: #c62828;
    border-left: 4px solid #f44336;
}

.info-card {
    background: #e3f2fd;
    border-left: 4px solid #1976d2;
    padding: 16px;
    border-radius: 4px;
    margin-bottom: 24px;
}

.info-card h4 {
    color: #1976d2;
    margin: 0 0 8px 0;
    font-size: 16px;
    font-weight: 500;
    display: flex;
    align-items: center;
    gap: 8px;
}

.info-card p {
    color: #1976d2;
    margin: 0;
    font-size: 14px;
    line-height: 1.5;
}

.btn {
    padding: 12px 24px;
    border: none;
    border-radius: 4px;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.2s;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    text-decoration: none;
    font-family: 'Segoe UI', 'Segoe UI Variable', system-ui, -apple-system, BlinkMacSystemFont, 'Inter', Roboto, 'Helvetica Neue', Arial, sans-serif;
}

.btn-primary {
    background: #1976d2;
    color: white;
}

.btn-primary:hover {
    background: #1565c0;
    box-shadow: 0 2px 8px rgba(0,0,0,0.2);
}

.btn-secondary {
    background: #f5f5f5;
    color: #5f6368;
    border: 1px solid #dadce0;
}

.btn-secondary:hover {
    background: #e0e0e0;
}

.form-actions {
    display: flex;
    gap: 12px;
    justify-content: flex-end;
    margin-top: 32px;
    padding-top: 24px;
    border-top: 1px solid #e0e0e0;
}

.payhero-header {
    background: linear-gradient(135deg, #1976d2 0%, #1565c0 100%);
    color: white;
    padding: 20px 24px;
    border-radius: 8px 8px 0 0;
    margin: -24px -24px 24px -24px;
}

.payhero-header h3 {
    margin: 0;
    font-size: 18px;
    font-weight: 500;
}

@media (max-width: 768px) {
    .form-actions {
        flex-direction: column;
    }
    
    .btn {
        justify-content: center;
    }
}
</style>

<div class="settings-container">
    <?php if ($message): ?>
    <div class="alert <?php echo $message_type; ?>">
        <span class="mi <?php echo $message_type == 'success' ? 'mi-check_circle' : 'mi-error'; ?>"></span>
        <?php echo htmlspecialchars($message); ?>
    </div>
    <?php endif; ?>

    <!-- Page Header -->
    <div class="card">
        <div class="card-header">
            <span class="mi mi-settings" style="color: #1976d2; font-size: 28px;"></span>
            <div>
                <h1 class="card-title">SMS Payment Settings</h1>
                <p class="card-subtitle">Configure callback URLs and payment gateway settings for SMS credit purchases</p>
            </div>
        </div>
    </div>

    <!-- Important Notice -->
    <div class="info-card">
        <h4>
            <span class="mi mi-info"></span>
            Important for Online Hosting
        </h4>
        <p>When you host your system online, you MUST update the callback URL to match your domain. The callback URL is where PayHero sends payment notifications after MPESA transactions.</p>
    </div>

    <!-- PayHero Settings Form -->
    <div class="card">
        <div class="payhero-header">
            <h3>PayHero Payment Gateway Settings</h3>
        </div>

        <form method="POST" action="">
            <input type="hidden" name="action" value="save_settings">

            <div class="form-group">
                <label for="callback_url">
                    Callback URL <span class="required">*</span>
                </label>
                <input type="url" 
                       name="callback_url" 
                       id="callback_url" 
                       class="form-control monospace" 
                       value="<?php echo htmlspecialchars($current_settings['callback_url']); ?>"
                       placeholder="https://yourdomain.com/schoolmanagementsystem/sms_payment_callback.php"
                       required>
                <?php if (!empty($current_settings['callback_url'])): ?>
                <div class="current-value">
                    <strong>Current:</strong> <?php echo htmlspecialchars($current_settings['callback_url']); ?>
                </div>
                <?php endif; ?>
                <div class="form-help">
                    This URL receives payment notifications from PayHero. Must be publicly accessible.
                </div>
            </div>

            <div class="form-group">
                <label for="api_url">
                    PayHero API URL <span class="required">*</span>
                </label>
                <input type="url" 
                       name="api_url" 
                       id="api_url" 
                       class="form-control monospace" 
                       value="<?php echo htmlspecialchars($current_settings['api_url']); ?>"
                       required>
                <div class="form-help">
                    PayHero API endpoint for processing payments
                </div>
            </div>

            <div class="form-group">
                <label for="auth_token">
                    Authorization Token <span class="required">*</span>
                </label>
                <textarea name="auth_token" 
                          id="auth_token" 
                          class="form-control monospace" 
                          rows="4" 
                          placeholder="Basic dXVzZXJuYW1lOnBhc3N3b3Jk..."
                          required><?php echo htmlspecialchars($current_settings['auth_token']); ?></textarea>
                <div class="form-help">
                    Base64 encoded API credentials from PayHero dashboard
                </div>
            </div>

            <div class="form-group">
                <label for="channel_id">
                    Channel ID <span class="required">*</span>
                </label>
                <input type="text" 
                       name="channel_id" 
                       id="channel_id" 
                       class="form-control" 
                       value="<?php echo htmlspecialchars($current_settings['channel_id']); ?>"
                       placeholder="6745"
                       required>
                <div class="form-help">
                    Your PayHero channel ID from the dashboard
                </div>
            </div>

            <div class="form-actions">
                <a href="sms_management.php" class="btn btn-secondary">
                    <span class="mi mi-arrow_back"></span>
                    Back to SMS Management
                </a>
                <button type="submit" class="btn btn-primary">
                    <span class="mi mi-save"></span>
                    Save Settings
                </button>
            </div>
        </form>
    </div>

    <!-- Test Connection Card -->
    <div class="card">
        <div class="card-header">
            <span class="mi mi-network_check" style="color: #f57c00;"></span>
            <div>
                <h3 class="card-title">Test Connection</h3>
                <p class="card-subtitle">Verify your PayHero API settings</p>
            </div>
        </div>

        <div style="text-align: center; padding: 20px 0;">
            <button type="button" onclick="testConnection()" class="btn btn-primary" id="testBtn">
                <span class="mi mi-play_arrow"></span>
                Test PayHero Connection
            </button>
            <div id="testResult" style="margin-top: 16px;"></div>
        </div>
    </div>
</div>

<script>
function testConnection() {
    const testBtn = document.getElementById('testBtn');
    const testResult = document.getElementById('testResult');
    
    // Show loading state
    testBtn.disabled = true;
    testBtn.innerHTML = '<div style="width: 16px; height: 16px; border: 2px solid white; border-top-color: transparent; border-radius: 50%; animation: spin 0.6s linear infinite; margin-right: 8px;"></div>Testing...';
    
    // Get form values
    const apiUrl = document.getElementById('api_url').value;
    const authToken = document.getElementById('auth_token').value;
    const channelId = document.getElementById('channel_id').value;
    
    if (!apiUrl || !authToken || !channelId) {
        testResult.innerHTML = '<div style="color: #d32f2f; padding: 12px; background: #ffebee; border-radius: 4px;">Please fill in all required fields first.</div>';
        testBtn.disabled = false;
        testBtn.innerHTML = '<span class="mi mi-play_arrow"></span>Test PayHero Connection';
        return;
    }
    
    // Test the connection
    fetch('test_payhero_connection.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
        },
        body: JSON.stringify({
            api_url: apiUrl,
            auth_token: authToken,
            channel_id: channelId
        })
    })
    .then(response => response.json())
    .then(data => {
        testBtn.disabled = false;
        testBtn.innerHTML = '<span class="mi mi-play_arrow"></span>Test PayHero Connection';
        
        if (data.success) {
            testResult.innerHTML = '<div style="color: #2e7d32; padding: 12px; background: #e8f5e9; border-radius: 4px; border-left: 4px solid #4caf50;"><strong>✓ Connection Successful!</strong><br>PayHero API is responding correctly.</div>';
        } else {
            testResult.innerHTML = '<div style="color: #d32f2f; padding: 12px; background: #ffebee; border-radius: 4px; border-left: 4px solid #f44336;"><strong>✗ Connection Failed</strong><br>' + (data.message || 'Unknown error occurred') + '</div>';
        }
    })
    .catch(error => {
        testBtn.disabled = false;
        testBtn.innerHTML = '<span class="mi mi-play_arrow"></span>Test PayHero Connection';
        testResult.innerHTML = '<div style="color: #d32f2f; padding: 12px; background: #ffebee; border-radius: 4px; border-left: 4px solid #f44336;"><strong>✗ Network Error</strong><br>Unable to test connection. Please check your internet connection.</div>';
    });
}

// Add spinner animation
if (!document.getElementById('spinner-style')) {
    const style = document.createElement('style');
    style.id = 'spinner-style';
    style.textContent = '@keyframes spin { 0% { transform: rotate(0deg); } 100% { transform: rotate(360deg); } }';
    document.head.appendChild(style);
}
</script>

<?php include 'includes/footer.php'; ?>