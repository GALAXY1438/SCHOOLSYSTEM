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
        // Redirect to remove POST data (preserve embed + tab so dashboard frames stay intact)
        $fa_params = [];
        if (!empty($_GET['embed'])) {
            $fa_params[] = 'embed=' . urlencode((string)$_GET['embed']);
        }
        if (isset($_GET['tab'])) {
            $fa_params[] = 'tab=' . urlencode((string)$_GET['tab']);
        }
        header('Location: ' . $_SERVER['PHP_SELF'] . (!empty($fa_params) ? '?' . implode('&', $fa_params) : ''));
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
        <title>Finance Access - School Management System</title>
        <link href="assets/css/material-icons.css?v=1" rel="stylesheet">
        <style>
            * { margin: 0; padding: 0; box-sizing: border-box; }

            body {
                font-family: 'Roboto', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
                background: var(--mono-bg, #f4f4f4);
                color: var(--mono-text, #0f0f0f);
                min-height: 100vh;
                display: flex;
                align-items: center;
                justify-content: center;
                padding: 20px;
            }

            .fa-card {
                width: 100%;
                max-width: 380px;
                background: var(--mono-surface, #ffffff);
                border: 1px solid var(--mono-border, #dedede);
                border-radius: 10px;
                padding: 22px;
            }

            .fa-card h1 {
                font-size: 18px;
                font-weight: 600;
                line-height: 1.3;
                margin-bottom: 4px;
                color: var(--mono-text, #0f0f0f) !important;
            }

            .fa-badge {
                width: 40px;
                height: 40px;
                border-radius: 10px;
                border: 1px solid var(--mono-border, #dedede);
                background: var(--mono-surface-2, #f0f0f0);
                display: flex;
                align-items: center;
                justify-content: center;
                margin-bottom: 14px;
            }

            .fa-badge .material-icons { font-size: 20px; color: var(--mono-text, #0f0f0f); }

            .sub {
                font-size: 12.5px;
                line-height: 1.5;
                color: var(--mono-muted, #7c7c7c);
                margin-bottom: 16px;
            }

            .fa-card label {
                display: block;
                font-size: 10.5px;
                font-weight: 600;
                letter-spacing: .4px;
                text-transform: uppercase;
                color: var(--mono-muted, #7c7c7c) !important;
                margin-bottom: 4px;
            }

            .fa-card input[type="password"] {
                width: 100%;
                height: 34px;
                padding: 0 10px;
                border: 1px solid var(--mono-border, #dedede);
                border-radius: 6px;
                font-family: inherit;
                font-size: 12.5px;
                color: var(--mono-text, #0f0f0f);
                background: var(--mono-surface, #ffffff);
            }

            .fa-card input[type="password"]:focus {
                outline: none;
                border-color: var(--mono-border-strong, #111111);
                box-shadow: 0 0 0 2px var(--mono-ring, rgba(0, 0, 0, 0.16));
            }

            .fa-error {
                display: flex;
                align-items: center;
                gap: 6px;
                font-size: 12px;
                background: var(--mono-surface-2, #f0f0f0);
                border: 1px solid var(--mono-border, #dedede);
                border-left: 3px solid var(--mono-border-strong, #111111);
                border-radius: 6px;
                padding: 8px 10px;
                margin-bottom: 12px;
                color: var(--mono-text, #0f0f0f);
            }

            .fa-error .material-icons { font-size: 15px; }

            .btn-access {
                width: 100%;
                height: 34px;
                margin-top: 12px;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                gap: 6px;
                border: 1px solid var(--mono-solid, #111111);
                border-radius: 6px;
                background: var(--mono-solid, #111111);
                color: var(--mono-on-solid, #ffffff);
                font-family: inherit;
                font-size: 12px;
                font-weight: 500;
                cursor: pointer;
            }

            .btn-access:hover { opacity: .85; }
            .btn-access:disabled { opacity: .6; cursor: wait; }
            .btn-access .material-icons { font-size: 15px; }

            .fa-note {
                display: flex;
                align-items: flex-start;
                gap: 6px;
                margin-top: 16px;
                padding-top: 12px;
                border-top: 1px solid var(--mono-border, #dedede);
                font-size: 11.5px;
                line-height: 1.5;
                color: var(--mono-muted, #7c7c7c);
            }

            .fa-note .material-icons { font-size: 14px; margin-top: 1px; }

            .fa-contact {
                margin-top: 8px;
                font-size: 11.5px;
                color: var(--mono-muted, #7c7c7c);
            }

            .fa-contact a { color: var(--mono-text, #0f0f0f); text-decoration: none; }
            .fa-contact a:hover { text-decoration: underline; }
        </style>
    </head>
    <body>
        <div class="fa-card">
            <div class="fa-badge">
                <span class="material-icons">lock</span>
            </div>
            <h1>Finance access</h1>
            <p class="sub">Enter the access key to open the finance module.</p>

            <?php if (isset($finance_access_error)): ?>
            <div class="fa-error">
                <span class="material-icons">error</span>
                <span><?php echo htmlspecialchars($finance_access_error); ?></span>
            </div>
            <?php endif; ?>

            <form method="POST">
                <label for="finance_access_key">Access key</label>
                <input type="password"
                       id="finance_access_key"
                       name="finance_access_key"
                       placeholder="Enter key"
                       required
                       autocomplete="off">
                <button type="submit" class="btn-access">
                    <span class="material-icons">lock_open</span> Unlock
                </button>
            </form>

            <div class="fa-note">
                <span class="material-icons">schedule</span>
                <span>Access stays unlocked for one hour after entering the key.</span>
            </div>
            <div class="fa-contact">
                Need access? <a href="tel:0706039116">0706039116</a> · <a href="mailto:dantech1438@gmail.com">dantech1438@gmail.com</a>
            </div>
        </div>

        <script>
            document.getElementById('finance_access_key').focus();

            document.querySelector('form').addEventListener('submit', function (e) {
                var value = document.getElementById('finance_access_key').value.trim();
                if (!value) {
                    e.preventDefault();
                    return;
                }
                var btn = document.querySelector('.btn-access');
                btn.disabled = true;
                btn.innerHTML = '<span class="material-icons">hourglass_empty</span> Checking';
            });
        </script>
    </body>
    </html>
    <?php
    exit;
}
?>