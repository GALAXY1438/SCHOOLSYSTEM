<?php
/**
 * Activation Check - Include this at the top of protected pages
 * This will show an overlay if the school is not activated
 */

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/activation_config.php';

// Check if we're on the activation page itself (to avoid infinite loop)
$current_page = basename($_SERVER['PHP_SELF']);
if ($current_page === 'activate_school.php') {
    return;
}

// Check activation status
$activation_status = getCachedActivationStatus();
if ($activation_status === null) {
    $activation_status = checkSchoolActivation();
    storeActivationStatus($activation_status);
}

// If not activated, show overlay
if (empty($activation_status['is_activated']) || empty($activation_status['is_active'])) {
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Activation Required</title>
        <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700&display=swap" rel="stylesheet">
        <link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet">
        <style>
            * {
                margin: 0;
                padding: 0;
                box-sizing: border-box;
            }
            
            body {
                font-family: 'Roboto', sans-serif;
                background: #f5f5f5;
            }
            
            .activation-overlay {
                position: fixed;
                top: 0;
                left: 0;
                width: 100%;
                height: 100%;
                background: rgba(0, 0, 0, 0.5);
                z-index: 999999;
                display: flex;
                align-items: center;
                justify-content: center;
                animation: fadeIn 0.2s ease;
            }
            
            @keyframes fadeIn {
                from { opacity: 0; }
                to { opacity: 1; }
            }
            
            .activation-dialog {
                background: white;
                border-radius: 4px;
                box-shadow: 0 11px 15px -7px rgba(0,0,0,0.2), 0 24px 38px 3px rgba(0,0,0,0.14), 0 9px 46px 8px rgba(0,0,0,0.12);
                max-width: 500px;
                width: 90%;
                max-height: 90vh;
                overflow-y: auto;
                animation: slideUp 0.3s ease;
            }
            
            @keyframes slideUp {
                from {
                    opacity: 0;
                    transform: translateY(20px);
                }
                to {
                    opacity: 1;
                    transform: translateY(0);
                }
            }
            
            .dialog-header {
                padding: 24px 24px 20px;
                border-bottom: 1px solid #e0e0e0;
            }
            
            .dialog-title {
                display: flex;
                align-items: center;
                gap: 12px;
                margin-bottom: 8px;
            }
            
            .dialog-title .material-icons {
                font-size: 28px;
                color: #1976d2;
            }
            
            .dialog-title h2 {
                font-size: 20px;
                font-weight: 500;
                color: rgba(0, 0, 0, 0.87);
            }
            
            .dialog-subtitle {
                font-size: 14px;
                color: rgba(0, 0, 0, 0.6);
                margin-left: 40px;
            }
            
            .dialog-content {
                padding: 24px;
            }
            
            .status-section {
                background: #fafafa;
                border: 1px solid #e0e0e0;
                border-radius: 4px;
                padding: 16px;
                margin-bottom: 24px;
            }
            
            .status-section h3 {
                font-size: 12px;
                font-weight: 500;
                color: rgba(0, 0, 0, 0.6);
                text-transform: uppercase;
                letter-spacing: 0.5px;
                margin-bottom: 12px;
            }
            
            .status-item {
                display: flex;
                justify-content: space-between;
                align-items: center;
                padding: 8px 0;
            }
            
            .status-item:not(:last-child) {
                border-bottom: 1px solid #e0e0e0;
            }
            
            .status-label {
                font-size: 14px;
                color: rgba(0, 0, 0, 0.87);
                display: flex;
                align-items: center;
                gap: 8px;
            }
            
            .status-label .material-icons {
                font-size: 20px;
                color: rgba(0, 0, 0, 0.54);
            }
            
            .status-value {
                font-size: 14px;
                font-weight: 500;
                color: rgba(0, 0, 0, 0.87);
            }
            
            .status-badge {
                display: inline-flex;
                align-items: center;
                gap: 4px;
                padding: 4px 12px;
                border-radius: 16px;
                font-size: 12px;
                font-weight: 500;
                background: #ffebee;
                color: #c62828;
            }
            
            .status-badge .material-icons {
                font-size: 16px;
            }
            
            .features-section {
                margin-top: 24px;
            }
            
            .features-section h3 {
                font-size: 14px;
                font-weight: 500;
                color: rgba(0, 0, 0, 0.87);
                margin-bottom: 12px;
            }
            
            .features-list {
                display: grid;
                gap: 8px;
            }
            
            .feature-item {
                display: flex;
                align-items: center;
                gap: 12px;
                padding: 8px;
                background: #fafafa;
                border-radius: 4px;
            }
            
            .feature-item .material-icons {
                font-size: 20px;
                color: #4caf50;
            }
            
            .feature-item span {
                font-size: 14px;
                color: rgba(0, 0, 0, 0.87);
            }
            
            .dialog-actions {
                padding: 16px 24px;
                border-top: 1px solid #e0e0e0;
                display: flex;
                justify-content: flex-end;
            }
            
            .btn-activate {
                padding: 10px 24px;
                background: #1976d2;
                color: white;
                border: none;
                border-radius: 4px;
                font-size: 14px;
                font-weight: 500;
                cursor: pointer;
                text-transform: uppercase;
                letter-spacing: 0.5px;
                box-shadow: 0 2px 4px rgba(0,0,0,0.2);
                transition: all 0.2s ease;
                display: inline-flex;
                align-items: center;
                gap: 8px;
                text-decoration: none;
            }
            
            .btn-activate:hover {
                background: #1565c0;
                box-shadow: 0 4px 8px rgba(0,0,0,0.3);
            }
            
            .btn-activate:active {
                box-shadow: 0 2px 4px rgba(0,0,0,0.2);
            }
            
            .btn-activate .material-icons {
                font-size: 18px;
            }
            
            @media (max-width: 600px) {
                .dialog-header {
                    padding: 20px 16px 16px;
                }
                
                .dialog-content {
                    padding: 16px;
                }
                
                .dialog-actions {
                    padding: 12px 16px;
                }
            }
        </style>
    </head>
    <body>
        <div class="activation-overlay">
            <div class="activation-dialog">
                <div class="dialog-header">
                    <div class="dialog-title">
                        <span class="material-icons">lock</span>
                        <h2>Activation Required</h2>
                    </div>
                    <p class="dialog-subtitle">Enter your activation key to unlock all features</p>
                </div>
                
                <div class="dialog-content">
                    <div class="status-section">
                        <h3>Current Status</h3>
                        <div class="status-item">
                            <div class="status-label">
                                <span class="material-icons">school</span>
                                <span>School Name</span>
                            </div>
                            <div class="status-value">
                                <?php echo htmlspecialchars($activation_status['school_name'] ?? 'Unknown'); ?>
                            </div>
                        </div>
                        <div class="status-item">
                            <div class="status-label">
                                <span class="material-icons">verified_user</span>
                                <span>Status</span>
                            </div>
                            <span class="status-badge">
                                <span class="material-icons">cancel</span>
                                Not Activated
                            </span>
                        </div>
                    </div>
                    
                    <div class="features-section">
                        <h3>Features You'll Unlock</h3>
                        <div class="features-list">
                            <div class="feature-item">
                                <span class="material-icons">check_circle</span>
                                <span>Student Management</span>
                            </div>
                            <div class="feature-item">
                                <span class="material-icons">check_circle</span>
                                <span>Teacher Management</span>
                            </div>
                            <div class="feature-item">
                                <span class="material-icons">check_circle</span>
                                <span>Fee Collection</span>
                            </div>
                            <div class="feature-item">
                                <span class="material-icons">check_circle</span>
                                <span>SMS Notifications</span>
                            </div>
                            <div class="feature-item">
                                <span class="material-icons">check_circle</span>
                                <span>Exam Management</span>
                            </div>
                            <div class="feature-item">
                                <span class="material-icons">check_circle</span>
                                <span>Attendance Tracking</span>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="dialog-actions">
                    <a href="activate_school.php" class="btn-activate">
                        <span class="material-icons">vpn_key</span>
                        Activate Now
                    </a>
                </div>
            </div>
        </div>
    </body>
    </html>
    <?php
    // Don't execute the rest of the page
    exit;
}
?>
