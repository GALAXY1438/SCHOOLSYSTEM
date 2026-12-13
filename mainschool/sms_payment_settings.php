<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$message = '';
$message_type = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $callback_url = sanitize($_POST['callback_url']);
    $api_url = sanitize($_POST['api_url']);
    $auth_token = sanitize($_POST['auth_token']);
    $channel_id = intval($_POST['channel_id']);
    
    try {
        // Check if settings exist
        $stmt = $db->query("SELECT COUNT(*) as count FROM sms_payment_settings");
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($result['count'] > 0) {
            // Update existing settings
            $stmt = $db->prepare("
                UPDATE sms_payment_settings 
                SET callback_url = ?, api_url = ?, auth_token = ?, channel_id = ?, updated_at = NOW()
                WHERE id = 1
            ");
            $stmt->execute([$callback_url, $api_url, $auth_token, $channel_id]);
        } else {
            // Insert new settings
            $stmt = $db->prepare("
                INSERT INTO sms_payment_settings (callback_url, api_url, auth_token, channel_id, created_at, updated_at)
                VALUES (?, ?, ?, ?, NOW(), NOW())
            ");
            $stmt->execute([$callback_url, $api_url, $auth_token, $channel_id]);
        }
        
        $message = "SMS Payment settings updated successfully!";
        $message_type = 'success';
        
    } catch (Exception $e) {
        $message = "Error updating settings: " . $e->getMessage();
        $message_type = 'error';
    }
}

// Get current settings
$current_settings = [
    'callback_url' => 'https://yourdomain.com/sms_payment_callback.php',
    'api_url' => 'https://backend.payhero.co.ke/api/v2/payments',
    'auth_token' => 'Basic dlVMVGo1UEpuUG9BVUZsekZ6R286enZZN3IzWUg1TlVFdWVYUzU2ZzBkSzhVa2l6Y09XQ0pvUzNrS3BRNA==',
    'channel_id' => 6745
];

try {
    $stmt = $db->query("SELECT * FROM sms_payment_settings WHERE id = 1");
    $settings = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($settings) {
        $current_settings = $settings;
    }
} catch (Exception $e) {
    // Table might not exist, create it
    try {
        $db->exec("
            CREATE TABLE IF NOT EXISTS sms_payment_settings (
                id INT AUTO_INCREMENT PRIMARY KEY,
                callback_url VARCHAR(500) NOT NULL,
                api_url VARCHAR(500) NOT NULL,
                auth_token TEXT NOT NULL,
                channel_id INT NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            )
        ");
    } catch (Exception $e2) {
        // Ignore table creation errors
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SMS Payment Settings</title>
    <link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #f5f5f5;
            color: #202124;
        }

        .container {
            max-width: 800px;
            margin: 40px auto;
            padding: 0 20px;
        }

        .header {
            background: white;
            padding: 24px;
            border-radius: 8px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            margin-bottom: 24px;
        }

        .header h1 {
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 24px;
            font-weight: 500;
            color: #1976d2;
        }

        .header p {
            margin-top: 8px;
            color: #5f6368;
            font-size: 14px;
        }

        .settings-card {
            background: white;
            border-radius: 8px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            overflow: hidden;
        }

        .card-header {
            background: linear-gradient(135deg, #1976d2 0%, #1565c0 100%);
            color: white;
            padding: 20px 24px;
        }

        .card-header h2 {
            font-size: 18px;
            font-weight: 500;
        }

        .card-body {
            padding: 32px 24px;
        }

        .form-group {
            margin-bottom: 24px;
        }

        .form-group label {
            display: block;
            font-size: 14px;
            font-weight: 500;
            color: #202124;
            margin-bottom: 8px;
        }

        .form-group input, .form-group textarea {
            width: 100%;
            padding: 12px 16px;
            border: 1px solid #dadce0;
            border-radius: 4px;
            font-size: 14px;
            transition: border-color 0.2s;
        }

        .form-group input:focus, .form-group textarea:focus {
            outline: none;
            border-color: #1976d2;
            box-shadow: 0 0 0 2px rgba(25, 118, 210, 0.2);
        }

        .form-group small {
            display: block;
            margin-top: 6px;
            font-size: 12px;
            color: #5f6368;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 12px 24px;
            border: none;
            border-radius: 4px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.2s;
            text-decoration: none;
        }

        .btn-primary {
            background: #1976d2;
            color: white;
        }

        .btn-primary:hover {
            background: #1565c0;
            box-shadow: 0 2px 8px rgba(25, 118, 210, 0.3);
        }

        .btn-secondary {
            background: #f5f5f5;
            color: #202124;
        }

        .btn-secondary:hover {
            background: #e8e8e8;
        }

        .alert {
            padding: 16px;
            border-radius: 4px;
            margin-bottom: 24px;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .alert-success {
            background: #e8f5e9;
            color: #2e7d32;
            border: 1px solid #c8e6c9;
        }

        .alert-error {
            background: #ffebee;
            color: #c62828;
            border: 1px solid #ffcdd2;
        }

        .info-box {
            background: #e3f2fd;
            border: 1px solid #bbdefb;
            border-radius: 4px;
            padding: 16px;
            margin-bottom: 24px;
        }

        .info-box h3 {
            color: #1976d2;
            font-size: 16px;
            margin-bottom: 8px;
        }

        .info-box p {
            color: #1565c0;
            font-size: 14px;
            line-height: 1.5;
        }

        .current-url {
            background: #f8f9fa;
            border: 1px solid #e9ecef;
            border-radius: 4px;
            padding: 12px;
            font-family: monospace;
            font-size: 13px;
            word-break: break-all;
            color: #495057;
        }

        .actions {
            display: flex;
            gap: 12px;
            justify-content: flex-end;
            margin-top: 32px;
            padding-top: 24px;
            border-top: 1px solid #e0e0e0;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>
                <span class="material-icons">settings</span>
                SMS Payment Settings
            </h1>
            <p>Configure callback URLs and payment gateway settings for SMS credit purchases</p>
        </div>

        <?php if ($message): ?>
            <div class="alert alert-<?php echo $message_type; ?>">
                <span class="material-icons">
                    <?php echo $message_type === 'success' ? 'check_circle' : 'error'; ?>
                </span>
                <?php echo $message; ?>
            </div>
        <?php endif; ?>

        <div class="info-box">
            <h3>🌐 Important for Online Hosting</h3>
            <p>When you host your system online, you MUST update the callback URL to match your domain. 
            The callback URL is where PayHero sends payment notifications after MPESA transactions.</p>
        </div>

        <div class="settings-card">
            <div class="card-header">
                <h2>PayHero Payment Gateway Settings</h2>
            </div>
            <div class="card-body">
                <form method="POST">
                    <div class="form-group">
                        <label for="callback_url">Callback URL *</label>
                        <input type="url" id="callback_url" name="callback_url" 
                               value="<?php echo htmlspecialchars($current_settings['callback_url']); ?>" 
                               placeholder="https://yourdomain.com/sms_payment_callback.php" required>
                        <small>
                            <strong>Current:</strong><br>
                            <div class="current-url"><?php echo htmlspecialchars($current_settings['callback_url']); ?></div>
                            This URL receives payment notifications from PayHero. Must be publicly accessible.
                        </small>
                    </div>

                    <div class="form-group">
                        <label for="api_url">PayHero API URL *</label>
                        <input type="url" id="api_url" name="api_url" 
                               value="<?php echo htmlspecialchars($current_settings['api_url']); ?>" 
                               placeholder="https://backend.payhero.co.ke/api/v2/payments" required>
                        <small>PayHero API endpoint for processing payments</small>
                    </div>

                    <div class="form-group">
                        <label for="auth_token">Authorization Token *</label>
                        <textarea id="auth_token" name="auth_token" rows="3" required 
                                  placeholder="Basic your_base64_encoded_credentials"><?php echo htmlspecialchars($current_settings['auth_token']); ?></textarea>
                        <small>Base64 encoded API credentials from PayHero dashboard</small>
                    </div>

                    <div class="form-group">
                        <label for="channel_id">Channel ID *</label>
                        <input type="number" id="channel_id" name="channel_id" 
                               value="<?php echo $current_settings['channel_id']; ?>" 
                               placeholder="6745" required>
                        <small>Your PayHero channel ID from the dashboard</small>
                    </div>

                    <div class="actions">
                        <a href="sms.php" class="btn btn-secondary">
                            <span class="material-icons">arrow_back</span>
                            Back to SMS
                        </a>
                        <button type="submit" class="btn btn-primary">
                            <span class="material-icons">save</span>
                            Save Settings
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</body>
</html>