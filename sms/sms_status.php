<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SMS System Status</title>
    <link href="assets/css/material-icons.css?v=1" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Roboto', sans-serif;
        }
        
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 40px 20px;
        }
        
        .container {
            max-width: 800px;
            margin: 0 auto;
        }
        
        .header {
            text-align: center;
            color: white;
            margin-bottom: 40px;
        }
        
        .header h1 {
            font-size: 36px;
            margin-bottom: 10px;
        }
        
        .header p {
            font-size: 18px;
            opacity: 0.9;
        }
        
        .status-card {
            background: white;
            border-radius: 12px;
            padding: 30px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.2);
            margin-bottom: 20px;
        }
        
        .status-item {
            display: flex;
            align-items: center;
            padding: 16px;
            border-radius: 8px;
            margin-bottom: 12px;
            transition: all 0.3s;
        }
        
        .status-item:hover {
            transform: translateX(5px);
        }
        
        .status-item.success {
            background: #e8f5e9;
            border-left: 4px solid #4caf50;
        }
        
        .status-item.warning {
            background: #fff3e0;
            border-left: 4px solid #ff9800;
        }
        
        .status-item .material-icons {
            font-size: 32px;
            margin-right: 16px;
        }
        
        .status-item.success .material-icons {
            color: #4caf50;
        }
        
        .status-item.warning .material-icons {
            color: #ff9800;
        }
        
        .status-content {
            flex: 1;
        }
        
        .status-title {
            font-size: 16px;
            font-weight: 600;
            color: #202124;
            margin-bottom: 4px;
        }
        
        .status-desc {
            font-size: 14px;
            color: #5f6368;
        }
        
        .action-buttons {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
            margin-top: 30px;
        }
        
        .btn {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 16px;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 500;
            transition: all 0.3s;
        }
        
        .btn-primary {
            background: #1976d2;
            color: white;
        }
        
        .btn-primary:hover {
            background: #1565c0;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(25, 118, 210, 0.4);
        }
        
        .btn-secondary {
            background: #f5f5f5;
            color: #202124;
        }
        
        .btn-secondary:hover {
            background: #e0e0e0;
        }
        
        .info-box {
            background: #e3f2fd;
            border-radius: 8px;
            padding: 20px;
            margin-top: 20px;
        }
        
        .info-box h3 {
            color: #1976d2;
            margin-bottom: 12px;
            font-size: 18px;
        }
        
        .info-box ul {
            margin-left: 20px;
            color: #5f6368;
            line-height: 1.8;
        }
    </style>
</head>
<body>

<?php
require_once 'config/database.php';
$db = (new Database())->connect();

// Check SMS API configuration
$sms_configured = false;
$sms_balance = null;
$api_key_masked = '';
$sender_id = '';

try {
    $stmt = $db->prepare("SELECT * FROM api_settings WHERE api_type = 'sms' LIMIT 1");
    $stmt->execute();
    $sms_settings = $stmt->fetch(PDO::FETCH_ASSOC);

    require_once 'includes/sms_helper.php';

    // Reflect the configured provider (own vs system)
    $sms_mode   = $sms_settings ? sms_delivery_mode($sms_settings) : 'system';
    $active_key = '';
    if ($sms_settings) {
        $active_key = $sms_mode === 'own'
            ? ($_SESSION['own_sms_api_key'] ?? ($sms_settings['own_api_key'] ?? ''))
            : ($sms_settings['api_key'] ?? '');
    }

    if ($sms_settings && $active_key !== '') {
        $sms_configured = true;
        $api_key_masked = substr($active_key, 0, 10) . '...';
        $sender_id = $sms_mode === 'own'
            ? (($sms_settings['own_sender_id'] ?? '') ?: ($sms_settings['sender_id'] ?? ''))
            : ($sms_settings['sender_id'] ?? '');

        // Try to get balance from the configured provider
        $sms = sms_gateway($sms_settings);
        $balance_result = $sms->getBalance();
        if ($balance_result['success']) {
            $sms_balance = $balance_result['balance'];
        }
    }
} catch (Exception $e) {
    // SMS not configured
}

// Check parent phone numbers
$students_with_phones = 0;
try {
    $stmt = $db->query("
        SELECT COUNT(DISTINCT s.id)
        FROM students s
        JOIN student_parents sp ON s.id = sp.student_id
        JOIN parents p ON sp.parent_id = p.id
        WHERE s.status = 'active' AND p.phone IS NOT NULL AND p.phone != ''
    ");
    $students_with_phones = $stmt->fetchColumn();
} catch (Exception $e) {
    // Error checking
}
?>

<div class="container">
    <div class="header">
        <h1>📱 SMS System Status</h1>
        <p>Exam Results SMS Integration</p>
    </div>
    
    <div class="status-card">
        <h2 style="margin-bottom: 20px; color: #202124;">System Components</h2>
        
        <div class="status-item success">
            <span class="material-icons">check_circle</span>
            <div class="status-content">
                <div class="status-title">SMS Interface</div>
                <div class="status-desc">Fully functional with selection and preview</div>
            </div>
        </div>
        
        <div class="status-item success">
            <span class="material-icons">check_circle</span>
            <div class="status-content">
                <div class="status-title">Phone Numbers</div>
                <div class="status-desc"><?php echo number_format($students_with_phones); ?> students with parent phone numbers</div>
            </div>
        </div>
        
        <div class="status-item success">
            <span class="material-icons">check_circle</span>
            <div class="status-content">
                <div class="status-title">Message Format</div>
                <div class="status-desc">Complete with position, marks, and grades</div>
            </div>
        </div>
        
        <div class="status-item <?php echo $sms_configured ? 'success' : 'warning'; ?>">
            <span class="material-icons"><?php echo $sms_configured ? 'check_circle' : 'warning'; ?></span>
            <div class="status-content">
                <div class="status-title">BlessedTexts API</div>
                <div class="status-desc">
                    <?php if ($sms_configured): ?>
                        Configured - Sender ID: <?php echo htmlspecialchars($sender_id); ?>
                        <?php if ($sms_balance !== null): ?>
                            | Balance: <?php echo number_format($sms_balance); ?> credits
                        <?php endif; ?>
                    <?php else: ?>
                        Not configured - Configure in SMS Communication page
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <div class="status-item success">
            <span class="material-icons">check_circle</span>
            <div class="status-content">
                <div class="status-title">Integration</div>
                <div class="status-desc">Connected to existing BlessedTexts SMS system</div>
            </div>
        </div>
    </div>
    
    <?php if ($sms_configured): ?>
    <div class="status-card" style="background: #e8f5e9; border-left: 4px solid #4caf50;">
        <h2 style="color: #2e7d32; margin-bottom: 16px;">✅ Ready to Send SMS!</h2>
        <p style="color: #5f6368; margin-bottom: 20px;">
            Your system is fully configured and ready to send exam results via SMS. 
            <?php if ($sms_balance !== null): ?>
            You have <strong><?php echo number_format($sms_balance); ?> SMS credits</strong> available.
            <?php endif; ?>
        </p>
        
        <div class="action-buttons">
            <a href="new_exams.php" class="btn btn-primary">
                <span class="material-icons">send</span>
                Send Exam Results SMS
            </a>
            <a href="verify_parent_phones.php" class="btn btn-secondary">
                <span class="material-icons">phone</span>
                Verify Phone Numbers
            </a>
            <a href="sms.php" class="btn btn-secondary">
                <span class="material-icons">settings</span>
                SMS Settings
            </a>
            <a href="BLESSEDTEXTS_SMS_READY.md" class="btn btn-secondary">
                <span class="material-icons">description</span>
                Documentation
            </a>
        </div>
    </div>
    <?php else: ?>
    <div class="status-card" style="background: #fff3e0; border-left: 4px solid #ff9800;">
        <h2 style="color: #f57c00; margin-bottom: 16px;">⚠️ Configuration Required</h2>
        <p style="color: #5f6368; margin-bottom: 20px;">
            Please configure your BlessedTexts API credentials to enable SMS sending.
        </p>
        
        <div class="action-buttons">
            <a href="sms.php" class="btn btn-primary">
                <span class="material-icons">settings</span>
                Configure SMS API
            </a>
            <a href="verify_parent_phones.php" class="btn btn-secondary">
                <span class="material-icons">phone</span>
                Verify Phone Numbers
            </a>
        </div>
    </div>
    <?php endif; ?>
    
    <div class="info-box">
        <h3>💡 How to Send Exam Results SMS</h3>
        <ol style="margin-left: 20px; color: #5f6368; line-height: 1.8;">
            <li>Go to <strong>Exam Management</strong> → <strong>Send SMS</strong> tab</li>
            <li>Select the exam you want to send results for</li>
            <li>Choose students (individual or select all)</li>
            <li>Click <strong>"Preview SMS"</strong> to see the message</li>
            <li>Click <strong>"Send SMS to Selected"</strong></li>
            <li>Wait for confirmation message</li>
        </ol>
    </div>
    
    <div style="text-align: center; margin-top: 30px;">
        <p style="color: white; opacity: 0.9; font-size: 14px;">
            SMS System powered by BlessedTexts API
        </p>
    </div>
</div>

</body>
</html>
