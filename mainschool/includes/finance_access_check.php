<?php
/**
 * Finance Access Control Check
 * Include this file at the top of finance pages to enforce access control
 */

require_once 'config/finance_config.php';

// Handle access key submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['finance_access_key'])) {
    $submitted_key = trim($_POST['finance_access_key']);
    
    if (validateFinanceAccessKey($submitted_key)) {
        grantFinanceAccess();
        // Redirect to remove POST data
        header('Location: ' . $_SERVER['PHP_SELF'] . (isset($_GET['tab']) ? '?tab=' . $_GET['tab'] : ''));
        exit;
    } else {
        $finance_access_error = "Invalid access key. Please contact the administrator.";
    }
}

// Check if access is granted
if (!isFinanceAccessGranted()) {
    
    // Show access control modal
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Finance Access Required</title>
        <link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet">
        <style>
            * {
                margin: 0;
                padding: 0;
                box-sizing: border-box;
            }
            
            body {
                font-family: 'Roboto', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
                background: #f5f5f5;
                min-height: 100vh;
                display: flex;
                align-items: center;
                justify-content: center;
                padding: 20px;
            }
            
            .finance-access-container {
                background: white;
                border-radius: 8px;
                box-shadow: 0 2px 10px rgba(0,0,0,0.1);
                padding: 32px;
                max-width: 450px;
                width: 100%;
                text-align: center;
                border: 1px solid #e0e0e0;
            }
            
            .finance-icon {
                background: #1976d2;
                color: white;
                width: 64px;
                height: 64px;
                border-radius: 50%;
                display: flex;
                align-items: center;
                justify-content: center;
                margin: 0 auto 20px;
            }
            
            .finance-icon .material-icons {
                font-size: 32px;
            }
            
            h1 {
                color: #212121;
                font-size: 24px;
                font-weight: 500;
                margin-bottom: 8px;
            }
            
            .subtitle {
                color: #757575;
                font-size: 14px;
                margin-bottom: 24px;
                line-height: 1.4;
            }
            
            .access-form {
                margin-bottom: 20px;
            }
            
            .form-group {
                margin-bottom: 16px;
                text-align: left;
            }
            
            label {
                display: block;
                color: #424242;
                font-weight: 500;
                margin-bottom: 6px;
                font-size: 14px;
            }
            
            .input-container {
                position: relative;
            }
            
            input[type="password"] {
                width: 100%;
                padding: 12px 16px;
                border: 1px solid #dadce0;
                border-radius: 4px;
                font-size: 14px;
                transition: border-color 0.2s ease;
                background: white;
            }
            
            input[type="password"]:focus {
                outline: none;
                border-color: #1976d2;
                box-shadow: 0 0 0 2px rgba(25, 118, 210, 0.2);
            }
            
            .btn-access {
                background: #1976d2;
                color: white;
                border: none;
                padding: 12px 24px;
                border-radius: 4px;
                font-size: 14px;
                font-weight: 500;
                cursor: pointer;
                width: 100%;
                transition: background-color 0.2s ease;
                display: flex;
                align-items: center;
                justify-content: center;
                gap: 8px;
                text-transform: uppercase;
                letter-spacing: 0.5px;
            }
            
            .btn-access:hover {
                background: #1565c0;
            }
            
            .btn-access:active {
                background: #0d47a1;
            }
            
            .error-message {
                background: #ffebee;
                color: #c62828;
                padding: 12px 16px;
                border-radius: 4px;
                margin-bottom: 16px;
                border-left: 4px solid #f44336;
                text-align: left;
                font-size: 14px;
            }
            
            .info-box {
                background: #f8f9fa;
                border: 1px solid #e0e0e0;
                border-radius: 4px;
                padding: 16px;
                margin-top: 20px;
                text-align: left;
            }
            
            .info-box h4 {
                color: #1976d2;
                font-size: 14px;
                font-weight: 500;
                margin-bottom: 8px;
                display: flex;
                align-items: center;
                gap: 6px;
            }
            
            .info-box p {
                color: #616161;
                font-size: 13px;
                line-height: 1.4;
                margin: 0;
            }
            
            .contact-info {
                background: #fafafa;
                border-radius: 4px;
                padding: 16px;
                margin-top: 16px;
                border: 1px solid #e0e0e0;
            }
            
            .contact-info h5 {
                color: #424242;
                font-size: 14px;
                font-weight: 500;
                margin-bottom: 8px;
            }
            
            .contact-details {
                display: flex;
                flex-direction: column;
                gap: 6px;
            }
            
            .contact-item {
                color: #616161;
                font-size: 13px;
                display: flex;
                align-items: center;
                gap: 8px;
            }
            
            .contact-item .material-icons {
                font-size: 18px;
                color: #1976d2;
            }
            
            @media (max-width: 480px) {
                .finance-access-container {
                    padding: 24px;
                    margin: 10px;
                }
                
                h1 {
                    font-size: 20px;
                }
                
                .subtitle {
                    font-size: 13px;
                }
            }
        </style>
    </head>
    <body>
        <div class="finance-access-container">
            <div class="finance-icon">
                <span class="material-icons">security</span>
            </div>
            
            <h1>Finance Access Required</h1>
            <p class="subtitle">
                The finance module is protected and requires an access key to continue. 
                Please enter the access key to proceed.
            </p>
            
            <?php if (isset($finance_access_error)): ?>
                <div class="error-message">
                    <strong>Access Denied:</strong> <?php echo htmlspecialchars($finance_access_error); ?>
                </div>
            <?php endif; ?>
            
            <form method="POST" class="access-form">
                <div class="form-group">
                    <label for="finance_access_key">
                        <span class="material-icons" style="vertical-align: middle; margin-right: 4px; font-size: 18px;">vpn_key</span>
                        Access Key
                    </label>
                    <div class="input-container">
                        <input type="password" 
                               id="finance_access_key" 
                               name="finance_access_key" 
                               placeholder="Enter finance access key"
                               required
                               autocomplete="off">
                    </div>
                </div>
                
                <button type="submit" class="btn-access">
                    <span class="material-icons">lock_open</span>
                    Access Finance Module
                </button>
            </form>
            
            <div class="info-box">
                <h4>
                    <span class="material-icons">info</span>
                    Access Information
                </h4>
                <p>
                    This security measure protects sensitive financial data. Your access will remain active for 1 hour after successful authentication.
                </p>
            </div>
            
            <div class="contact-info">
                <h5>Need Access?</h5>
                <div class="contact-details">
                    <div class="contact-item">
                        <span class="material-icons">phone</span>
                        <span>0706039116</span>
                    </div>
                    <div class="contact-item">
                        <span class="material-icons">email</span>
                        <span>dantech1438@gmail.com</span>
                    </div>
                </div>
            </div>
        </div>
        
        <script>
            // Auto-focus on the access key input
            document.getElementById('finance_access_key').focus();
            
            // Handle form submission
            document.querySelector('.access-form').addEventListener('submit', function(e) {
                const accessKey = document.getElementById('finance_access_key').value.trim();
                if (!accessKey) {
                    e.preventDefault();
                    alert('Please enter an access key');
                    return;
                }
                
                // Show loading state
                const submitBtn = document.querySelector('.btn-access');
                const originalText = submitBtn.innerHTML;
                submitBtn.innerHTML = '<span class="material-icons">hourglass_empty</span> Verifying...';
                submitBtn.disabled = true;
                
                // Re-enable button after a delay if form doesn't submit
                setTimeout(() => {
                    submitBtn.innerHTML = originalText;
                    submitBtn.disabled = false;
                }, 3000);
            });
        </script>
    </body>
    </html>
    <?php
    exit;
}
?>