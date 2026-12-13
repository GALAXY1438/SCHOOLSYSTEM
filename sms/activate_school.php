<?php
/**
 * School Activation Page
 * Enter activation key to activate the school
 */
session_start();
require_once 'config/activation_config.php';

$message = '';
$message_type = '';

// Check current activation status
$activation_status = checkSchoolActivation();

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['activation_key'])) {
    $activation_key = trim(strtoupper($_POST['activation_key']));
    
    if (empty($activation_key)) {
        $message = 'Please enter an activation key';
        $message_type = 'error';
    } else {
        // Validate activation key
        $result = validateActivationKey($activation_key);
        
        if ($result['success']) {
            $message = $result['message'];
            $message_type = 'success';
            
            // Update cached status
            $activation_status = checkSchoolActivation();
            storeActivationStatus($activation_status);
            
            // Redirect to dashboard after 2 seconds
            header("Refresh: 2; url=super_admin_dashboard.php");
        } else {
            $message = $result['message'];
            $message_type = 'error';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Activate School</title>
    <link href="assets/css/material-icons.css?v=1" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Roboto', sans-serif;
            background: var(--mono-bg);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        
        .activation-container {
            background: var(--mono-surface);
            color: var(--mono-text);
            border: 1px solid var(--mono-border);
            border-radius: 8px;
            box-shadow: var(--mono-shadow);
            max-width: 500px;
            width: 100%;
            overflow: hidden;
        }
        
        .activation-header {
            padding: 24px 24px 20px;
            border-bottom: 1px solid var(--mono-border);
        }
        
        .header-title {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 8px;
        }
        
        .header-title .material-icons {
            font-size: 28px;
            color: var(--mono-text);
        }
        
        .header-title h1 {
            font-size: 20px;
            font-weight: 600;
            color: var(--mono-text);
        }
        
        .header-subtitle {
            font-size: 14px;
            color: var(--mono-muted);
            margin-left: 40px;
        }
        
        .activation-body {
            padding: 24px;
        }
        
        .alert {
            padding: 12px 16px;
            border-radius: 4px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 14px;
            background: var(--mono-surface-2);
            color: var(--mono-text);
            border: 1px solid var(--mono-border);
            border-left: 4px solid var(--mono-border-strong);
        }
        
        .alert-success {
            background: var(--mono-surface-2);
            color: var(--mono-text);
            border-left: 4px solid var(--mono-border-strong);
        }
        
        .alert-error {
            background: var(--mono-surface-2);
            color: var(--mono-text);
            border-left: 4px dashed var(--mono-border-strong);
        }
        
        .alert .material-icons {
            font-size: 20px;
        }
        
        .status-card {
            background: var(--mono-surface-2);
            border: 1px solid var(--mono-border);
            border-radius: 4px;
            padding: 16px;
            margin-bottom: 24px;
        }
        
        .status-card h3 {
            font-size: 12px;
            font-weight: 500;
            color: var(--mono-muted);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 12px;
        }
        
        .status-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            padding: 8px 0;
        }
        
        .status-item:not(:last-child) {
            border-bottom: 1px solid var(--mono-border);
        }
        
        .status-label {
            font-size: 14px;
            color: var(--mono-text);
            flex-shrink: 0;
        }
        
        .status-value {
            font-size: 14px;
            font-weight: 500;
            color: var(--mono-text);
            text-align: right;
            word-break: break-word;
        }
        
        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 4px 12px;
            border-radius: 16px;
            font-size: 12px;
            font-weight: 500;
        }
        
        .badge-success {
            background: var(--mono-solid);
            color: var(--mono-on-solid);
            border: 1px solid var(--mono-border-strong);
        }
        
        .badge-error {
            background: transparent;
            color: var(--mono-text);
            border: 1px dashed var(--mono-border-strong);
        }
        
        .badge .material-icons {
            font-size: 16px;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            font-size: 12px;
            font-weight: 500;
            color: var(--mono-muted);
            margin-bottom: 8px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .input-wrapper {
            position: relative;
        }
        
        .form-control {
            width: 100%;
            padding: 14px 16px;
            border: 1px solid var(--mono-border);
            border-radius: 4px;
            font-size: 16px;
            font-family: 'Roboto', monospace;
            letter-spacing: 2px;
            text-align: center;
            text-transform: uppercase;
            background: var(--mono-surface);
            color: var(--mono-text);
            transition: all 0.2s ease;
        }
        
        .form-control:focus {
            outline: none;
            border-color: var(--mono-border-strong);
            box-shadow: 0 0 0 2px var(--mono-ring);
        }
        
        .form-hint {
            font-size: 12px;
            color: var(--mono-muted);
            margin-top: 8px;
        }
        
        .btn-activate {
            width: 100%;
            padding: 12px 24px;
            background: var(--mono-solid);
            color: var(--mono-on-solid);
            border: 1px solid var(--mono-border-strong);
            border-radius: 4px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            box-shadow: none;
            transition: all 0.2s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }
        
        .btn-activate:hover {
            background: var(--mono-text-2);
            color: var(--mono-surface);
        }
        
        .btn-activate:active {
            box-shadow: none;
        }
        
        .btn-activate .material-icons {
            font-size: 18px;
        }
        
        .btn-dashboard {
            width: 100%;
            padding: 12px 24px;
            background: var(--mono-solid);
            color: var(--mono-on-solid);
            border: 1px solid var(--mono-border-strong);
            border-radius: 4px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            box-shadow: none;
            transition: all 0.2s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            text-decoration: none;
        }
        
        .btn-dashboard:hover {
            background: var(--mono-text-2);
            color: var(--mono-surface);
        }
        
        .help-section {
            margin-top: 24px;
            padding-top: 24px;
            border-top: 1px solid var(--mono-border);
            text-align: center;
        }
        
        .help-section p {
            font-size: 12px;
            color: var(--mono-muted);
            margin-bottom: 8px;
        }
        
        .help-section a {
            color: var(--mono-text);
            text-decoration: none;
            font-weight: 500;
        }
        
        .help-section a:hover {
            text-decoration: underline;
        }
        
        .features-section {
            margin-top: 24px;
            padding: 16px;
            background: var(--mono-surface-2);
            border: 1px solid var(--mono-border);
            border-radius: 4px;
        }
        
        .features-section h3 {
            font-size: 14px;
            font-weight: 500;
            color: var(--mono-text);
            margin-bottom: 12px;
            text-align: center;
        }
        
        .features-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 8px;
        }
        
        .feature-item {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 13px;
            color: var(--mono-text);
        }
        
        .feature-item .material-icons {
            font-size: 18px;
            color: var(--mono-text);
        }
        
        @media (max-width: 600px) {
            .features-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>

    <link rel="stylesheet" href="assets/css/mono-theme.css?v=7">
    <script src="assets/js/theme.js?v=1" defer></script>
    <script>
        (function() {
            var t = localStorage.getItem('sms_theme') || 'light';
            document.documentElement.classList.add('theme-booting');
            document.documentElement.setAttribute('data-theme', t);
        })();
    </script>
</head>
<body>
    <button class="mono-theme-toggle" onclick="toggleTheme()" id="themeToggleBtn" title="Switch theme" aria-label="Switch theme">
        <span class="material-icons" id="themeIcon">dark_mode</span>
    </button>
    <div class="activation-container">
        <div class="activation-header">
            <div class="header-title">
                <span class="material-icons">vpn_key</span>
                <h1>School Activation</h1>
            </div>
            <p class="header-subtitle">Enter your activation key to unlock all features</p>
        </div>
        
        <div class="activation-body">
            <?php if ($message): ?>
                <div class="alert alert-<?php echo $message_type; ?>">
                    <span class="material-icons">
                        <?php echo $message_type === 'success' ? 'check_circle' : 'error'; ?>
                    </span>
                    <?php echo htmlspecialchars($message); ?>
                </div>
            <?php endif; ?>
            
            <div class="status-card">
                <h3>Current Status</h3>
                <div class="status-item">
                    <span class="status-label">School Name</span>
                    <span class="status-value">
                        <?php echo htmlspecialchars($activation_status['school_name'] ?? 'Unknown'); ?>
                    </span>
                </div>
                <div class="status-item">
                    <span class="status-label">Activation Status</span>
                    <span class="status-badge <?php echo $activation_status['is_activated'] ? 'badge-success' : 'badge-error'; ?>">
                        <span class="material-icons">
                            <?php echo $activation_status['is_activated'] ? 'check_circle' : 'cancel'; ?>
                        </span>
                        <?php echo $activation_status['is_activated'] ? 'Activated' : 'Not Activated'; ?>
                    </span>
                </div>
                <?php if ($activation_status['is_activated']): ?>
                <div class="status-item">
                    <span class="status-label">Activated On</span>
                    <span class="status-value">
                        <?php
                            $activatedAt = $activation_status['activated_at'] ?? null;
                            echo $activatedAt ? date('M d, Y', strtotime($activatedAt)) : '—';
                        ?>
                    </span>
                </div>
                <?php endif; ?>
            </div>
            
            <?php if (!$activation_status['is_activated']): ?>
            <form method="POST" action="">
                <div class="form-group">
                    <label>Activation Key</label>
                    <div class="input-wrapper">
                        <input type="text" 
                               name="activation_key" 
                               class="form-control" 
                               placeholder="XXXX-XXXX-XXXX-XXXX"
                               maxlength="19"
                               pattern="[A-Za-z0-9]{4}-[A-Za-z0-9]{4}-[A-Za-z0-9]{4}-[A-Za-z0-9]{4}"
                               required
                               autofocus>
                    </div>
                    <p class="form-hint">Enter the 16-character activation key provided by your administrator</p>
                </div>
                
                <button type="submit" class="btn-activate">
                    <span class="material-icons">vpn_key</span>
                    Activate School
                </button>
            </form>
            
            <div class="help-section">
                <p>Don't have an activation key?</p>
                <p>Contact support: <a href="tel:0706039116">0706039116</a> | <a href="mailto:dantech1438@gmail.com">dantech1438@gmail.com</a></p>
            </div>
            <?php else: ?>
            <div style="text-align: center; padding: 16px 0;">
                <p style="color: #2e7d32; font-size: 16px; margin-bottom: 20px; display: flex; align-items: center; justify-content: center; gap: 8px;">
                    <span class="material-icons" style="font-size: 24px;">check_circle</span>
                    Your school is activated and ready to use!
                </p>
                <a href="super_admin_dashboard.php" class="btn-dashboard">
                    <span class="material-icons">dashboard</span>
                    Go to Dashboard
                </a>
            </div>
            <?php endif; ?>
            
            <?php if (!$activation_status['is_activated']): ?>
            <div class="features-section">
                <h3>Features You'll Unlock</h3>
                <div class="features-grid">
                    <div class="feature-item">
                        <span class="material-icons">check</span>
                        <span>Student Management</span>
                    </div>
                    <div class="feature-item">
                        <span class="material-icons">check</span>
                        <span>Teacher Management</span>
                    </div>
                    <div class="feature-item">
                        <span class="material-icons">check</span>
                        <span>Fee Collection</span>
                    </div>
                    <div class="feature-item">
                        <span class="material-icons">check</span>
                        <span>SMS Notifications</span>
                    </div>
                    <div class="feature-item">
                        <span class="material-icons">check</span>
                        <span>Exam Management</span>
                    </div>
                    <div class="feature-item">
                        <span class="material-icons">check</span>
                        <span>Attendance Tracking</span>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
    
    <script>
        // Auto-format activation key input
        document.querySelector('.form-control')?.addEventListener('input', function(e) {
            let value = e.target.value.replace(/[^A-Za-z0-9]/g, '').toUpperCase();
            let formatted = '';
            
            for (let i = 0; i < value.length && i < 16; i++) {
                if (i > 0 && i % 4 === 0) {
                    formatted += '-';
                }
                formatted += value[i];
            }
            
            e.target.value = formatted;
        });
    </script>
</body>
</html>
