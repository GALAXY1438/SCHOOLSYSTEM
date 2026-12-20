<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';
require_once 'includes/security.php';
require_once 'includes/activity_log.php';

// Redirect if already logged in
if (isLoggedIn()) {
    redirect(sms_home_for_session());
}

$error = '';
$secure_portal = false;
$db = (new Database())->connect();
$security = new Security($db);

// Login protection is configured in Settings → Security → Login Protection.
ensure_login_protection_columns($db);
$login_guard = login_protection_config();

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = Security::sanitizeInput($_POST['username'] ?? '', 'username');
    $password = $_POST['password'] ?? '';
    $csrf_token = $_POST['csrf_token'] ?? '';
    
    if (!Security::verifyCSRFToken($csrf_token)) {
        $error = 'Invalid security token. Please refresh the page and try again.';
    } else {
        $rate_limit = $security->checkRateLimit(
            $username,
            $login_guard['max_attempts'],
            $login_guard['window_minutes'] * 60,
            $login_guard['block_ip'] ? $login_guard['lockout_minutes'] * 60 : 0
        );
        
        if (!$rate_limit['allowed']) {
            $error = $rate_limit['message'];
        } else {
            $query = "SELECT * FROM users WHERE username = :username AND status = 'active'";
            $stmt = $db->prepare($query);
            $stmt->execute([':username' => $username]);
            
            if ($stmt->rowCount() > 0) {
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if (password_verify($password, $user['password']) && $user['role'] === 'super_admin') {
                    // Super administrators have their own dedicated, secure sign-in
                    // page. This shared staff/portal page must never admit them
                    // (privacy + security). The link below is only revealed AFTER
                    // the correct super-admin password is supplied, so the portal
                    // location is never disclosed to anyone else.
                    $security->logLoginAttempt($username, false);
                    activity_log($db, 'auth.login_blocked', "Super administrator \"{$username}\" was directed to the secure portal", [
                        'category'  => 'auth',
                        'user_name' => $user['username'],
                        'user_role' => 'super_admin',
                    ]);
                    $error = 'Super Administrator accounts must sign in through the dedicated secure portal.';
                    $secure_portal = true;
                } elseif (password_verify($password, $user['password'])) {
                    $security->logLoginAttempt($username, true);

                    // Check if user has custom roles assigned
                    $role_stmt = $db->prepare("SELECT COUNT(*) as role_count FROM user_roles WHERE user_id = ?");
                    $role_stmt->execute([$user['id']]);
                    $role_count = $role_stmt->fetch(PDO::FETCH_ASSOC)['role_count'];

                    // Staff App disabled -> block custom-role (staff) sign-in.
                    // Super admins are never blocked so settings can be restored.
                    if ($user['role'] !== 'super_admin' && $role_count > 0 && !app_enabled('staff')) {
                        $error = 'The Staff Portal is currently disabled. Please contact the administrator.';
                    } else {
                        $_SESSION['user_id'] = $user['id'];
                        $_SESSION['username'] = $user['username'];
                        $_SESSION['full_name'] = $user['full_name'];
                        $_SESSION['email'] = $user['email'];

                        // Super admin always keeps full access; other users with
                        // custom roles are routed through the permission system
                        if ($user['role'] === 'super_admin') {
                            $_SESSION['role'] = 'super_admin';
                            $_SESSION['portal'] = 'super_admin';
                            $dashboard = 'super_admin_dashboard.php';
                        } elseif ($role_count > 0) {
                            $_SESSION['role'] = 'custom';

                            // Pick the portal from the user's assigned role names.
                            $rs = $db->prepare("SELECT r.role_name FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = ?");
                            $rs->execute([$user['id']]);
                            $role_names = [];
                            foreach ($rs->fetchAll(PDO::FETCH_ASSOC) as $row) {
                                $role_names[] = strtolower(trim((string)$row['role_name']));
                            }
                            $portal = 'staff';
                            foreach (['finance', 'hr', 'security'] as $candidate) {
                                if (in_array($candidate, $role_names, true)) {
                                    $portal = $candidate;
                                    break;
                                }
                            }
                            $_SESSION['portal'] = $portal;
                            $dashboard = $portal === 'staff' ? 'custom_dashboard.php' : $portal . '_dashboard.php';
                        } else {
                            $_SESSION['role'] = $user['role'];
                            $_SESSION['portal'] = $user['role'];
                            $dashboard = $user['role'] . '_dashboard.php';
                        }

                        // Update last login
                        $update_stmt = $db->prepare("UPDATE users SET last_login = NOW() WHERE id = :id");
                        $update_stmt->execute([':id' => $user['id']]);

                        activity_log($db, 'auth.login', "Signed in as \"{$user['username']}\" ({$user['full_name']})", [
                            'category'   => 'auth',
                            'entity_type' => 'user',
                            'entity_id'  => $user['id'],
                            'user_id'    => $user['id'],
                            'user_name'  => $user['full_name'] ?: $user['username'],
                            'user_role'  => $_SESSION['role'] ?? null,
                        ]);

                        session_regenerate_id(true);
                        redirect($dashboard);
                    }
                } else {
                    $security->logLoginAttempt($username, false);
                    activity_log($db, 'auth.login_failed', "Failed sign-in for username \"{$username}\"", [
                        'category'  => 'auth',
                        'user_name' => $username,
                        'user_role' => null,
                    ]);
                    $remaining = $rate_limit['remaining'] - 1;
                    $error = $remaining > 0 ? "Invalid credentials. You have $remaining attempt(s) remaining." : 'Invalid credentials. Account temporarily locked.';
                }
            } else {
                $security->logLoginAttempt($username, false);
                activity_log($db, 'auth.login_failed', "Failed sign-in for unknown username \"{$username}\"", [
                    'category'  => 'auth',
                    'user_name' => $username,
                    'user_role' => null,
                ]);
                $remaining = $rate_limit['remaining'] - 1;
                $error = $remaining > 0 ? "Invalid credentials. You have $remaining attempt(s) remaining." : 'Invalid credentials. Account temporarily locked.';
            }
        }
    }
}

$csrf_token = Security::generateCSRFToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Staff Portal - Sign In</title>

    <!-- PWA Meta Tags -->
    <meta name="description" content="School Management System Staff Portal">
    <meta name="theme-color" media="(prefers-color-scheme: light)" content="#ffffff">
    <meta name="theme-color" media="(prefers-color-scheme: dark)" content="#141414">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="SMS">

    <!-- PWA Manifest & Icons -->
    <link rel="manifest" href="manifest.json">
    <link rel="icon" type="image/png" sizes="32x32" href="assets/images/favicon-32x32.png">
    <link rel="apple-touch-icon" href="assets/images/apple-touch-icon.png">

    <!-- Service Worker Registration -->
    <script>
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', function () {
                navigator.serviceWorker.register('service-worker.js', { scope: './' })
                    .catch(function (err) { console.log('SW registration failed', err); });
            });
        }
    </script>

    <link href="assets/css/icons.css?v=3" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Roboto', sans-serif;
        }
        
        body {
            background: #f5f5f5;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
        }
        
        .login-container {
            background: #ffffff;
            border-radius: 8px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1), 0 1px 2px rgba(0,0,0,0.06);
            padding: 40px 32px;
            width: 100%;
            max-width: 400px;
        }
        
        .logo-container {
            text-align: center;
            margin-bottom: 32px;
        }
        
        .logo-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 64px;
            height: 64px;
            margin-bottom: 16px;
        }
        
        .logo-icon img {
            width: 64px;
            height: 64px;
            display: block;
            border-radius: 16px;
        }
        
        h1 {
            font-size: 24px;
            font-weight: 500;
            color: #202124;
            text-align: center;
            margin-bottom: 8px;
        }
        
        .subtitle {
            font-size: 14px;
            color: #5f6368;
            text-align: center;
            margin-bottom: 32px;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        label {
            display: block;
            font-size: 14px;
            font-weight: 500;
            color: #202124;
            margin-bottom: 8px;
        }
        
        .input-container {
            position: relative;
        }
        
        .input-wrapper {
            position: relative;
            display: flex;
            align-items: center;
        }
        
        .input-icon {
            position: absolute;
            left: 12px;
            color: #5f6368;
            font-size: 20px;
            z-index: 1;
        }
        
        input {
            width: 100%;
            padding: 12px 12px 12px 44px;
            border: 1px solid #dadce0;
            border-radius: 4px;
            font-size: 14px;
            font-family: 'Roboto', sans-serif;
            color: #202124;
            transition: all 0.2s;
            background: #ffffff;
        }
        
        input:focus {
            outline: none;
            border-color: #1976d2;
            box-shadow: 0 0 0 2px rgba(25, 118, 210, 0.2);
        }
        
        input::placeholder {
            color: #9aa0a6;
        }
        
        .password-toggle {
            position: absolute;
            right: 12px;
            background: none;
            border: none;
            cursor: pointer;
            padding: 4px;
            color: #5f6368;
            display: flex;
            align-items: center;
            z-index: 1;
        }
        
        .password-toggle:hover {
            color: #202124;
        }
        
        .password-toggle .mi {
            font-size: 20px;
        }
        
        .material-btn {
            width: 100%;
            padding: 12px 16px;
            background: #1976d2;
            color: #ffffff;
            border: none;
            border-radius: 4px;
            font-size: 14px;
            font-weight: 500;
            font-family: 'Roboto', sans-serif;
            cursor: pointer;
            transition: all 0.2s;
            margin-top: 8px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }
        
        .material-btn:hover {
            background: #1565c0;
            box-shadow: 0 2px 4px rgba(0,0,0,0.2);
        }
        
        .material-btn:active {
            transform: translateY(1px);
        }
        
        .material-btn .mi {
            font-size: 18px;
        }
        
        .material-alert {
            display: flex;
            align-items: center;
            padding: 12px 16px;
            border-radius: 4px;
            margin-bottom: 20px;
            font-size: 14px;
            background: #ffebee;
            color: #c62828;
            border-left: 4px solid #f44336;
        }
        
        .material-alert .mi {
            margin-right: 12px;
            font-size: 20px;
        }
        
        .back-link {
            text-align: center;
            margin-top: 24px;
            padding-top: 20px;
            border-top: 1px solid #e0e0e0;
        }
        
        .back-link a {
            color: #1976d2;
            text-decoration: none;
            font-size: 14px;
            font-weight: 500;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            transition: all 0.2s;
        }
        
        .back-link a:hover {
            text-decoration: underline;
        }
        
        .back-link .mi {
            font-size: 18px;
        }
        
        .forgot-password {
            text-align: right;
            margin-top: 8px;
            margin-bottom: 16px;
        }
        
        .forgot-password a {
            color: #1976d2;
            text-decoration: none;
            font-size: 13px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.2s;
        }
        
        .forgot-password a:hover {
            text-decoration: underline;
        }
        
        /* Modal Styles */
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.5);
            animation: fadeIn 0.3s;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }
        
        .modal-content {
            background-color: #ffffff;
            margin: 10% auto;
            padding: 0;
            border-radius: 8px;
            width: 90%;
            max-width: 400px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            animation: slideDown 0.3s;
        }
        
        @keyframes slideDown {
            from {
                transform: translateY(-50px);
                opacity: 0;
            }
            to {
                transform: translateY(0);
                opacity: 1;
            }
        }
        
        .modal-header {
            padding: 20px 24px;
            border-bottom: 1px solid #e0e0e0;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        
        .modal-header h2 {
            font-size: 18px;
            font-weight: 500;
            color: #202124;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .modal-header .mi {
            color: #1976d2;
        }
        
        .close {
            color: #5f6368;
            font-size: 28px;
            font-weight: 300;
            cursor: pointer;
            border: none;
            background: none;
            padding: 0;
            width: 28px;
            height: 28px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            transition: all 0.2s;
        }
        
        .close:hover {
            background-color: #f5f5f5;
            color: #202124;
        }
        
        .modal-body {
            padding: 24px;
        }
        
        .contact-info {
            text-align: center;
        }
        
        .contact-info p {
            font-size: 14px;
            color: #5f6368;
            margin-bottom: 20px;
            line-height: 1.5;
        }
        
        .phone-number {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
            padding: 16px 20px;
            background: #e3f2fd;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        
        .phone-number .mi {
            color: #1976d2;
            font-size: 24px;
        }
        
        .phone-number a {
            color: #1976d2;
            text-decoration: none;
            font-size: 18px;
            font-weight: 500;
            letter-spacing: 0.5px;
        }
        
        .phone-number a:hover {
            text-decoration: underline;
        }
        
        .modal-footer {
            padding: 16px 24px;
            border-top: 1px solid #e0e0e0;
            text-align: right;
        }
        
        .modal-btn {
            padding: 8px 16px;
            background: #1976d2;
            color: #ffffff;
            border: none;
            border-radius: 4px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.2s;
        }
        
        .modal-btn:hover {
            background: #1565c0;
        }
        
        /* Mobile Responsive */
        @media (max-width: 480px) {
            body {
                padding: 16px;
            }
            
            .login-container {
                padding: 32px 24px;
            }
            
            h1 {
                font-size: 20px;
            }
            
            .subtitle {
                font-size: 13px;
            }
            
            input {
                padding: 10px 10px 10px 40px;
                font-size: 14px;
            }
            
            .material-btn {
                padding: 10px 16px;
                font-size: 13px;
            }
        }
    </style>

    <link rel="stylesheet" href="assets/css/mono-theme.css?v=9">
    <script src="assets/js/theme.js?v=2" defer></script>
    <script>
        (function() {
            var m = localStorage.getItem('sms_theme') || 'system';
            var t = (m === 'light' || m === 'dark') ? m
                  : ((window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) ? 'dark' : 'light');
            document.documentElement.classList.add('theme-booting');
            document.documentElement.setAttribute('data-theme-mode', m);
            document.documentElement.setAttribute('data-theme', t);
        })();
    </script>
</head>
<body>
    <button class="mono-theme-toggle" onclick="toggleTheme()" id="themeToggleBtn" title="Switch theme" aria-label="Switch theme">
        <span class="mi mi-dark_mode" id="themeIcon"></span>
    </button>
    <div class="login-container">
        <div class="logo-container">
            <div class="logo-icon">
                <img src="assets/images/icon-192x192.png" alt="School Management System">
            </div>
            <h1>Staff Portal</h1>
            <p class="subtitle">Staff &amp; Administration sign-in</p>
        </div>
        
        <?php if ($error): ?>
        <div class="material-alert">
            <span class="mi mi-error"></span>
            <span><?php echo htmlspecialchars($error); ?>
                <?php if ($secure_portal): ?>
                    <a href="super_admin_login" style="color:#c62828; font-weight:600; margin-left:6px; text-decoration:underline;">Open secure portal</a>
                <?php endif; ?>
            </span>
        </div>
        <?php endif; ?>
        
        <form method="POST" action="">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
            
            <div class="form-group">
                <label for="username">Username</label>
                <div class="input-container">
                    <div class="input-wrapper">
                        <span class="mi input-icon mi-person"></span>
                        <input type="text" id="username" name="username" placeholder="Enter your username" required autofocus autocomplete="username">
                    </div>
                </div>
            </div>
            
            <div class="form-group">
                <label for="password">Password</label>
                <div class="input-container">
                    <div class="input-wrapper">
                        <span class="mi input-icon mi-lock"></span>
                        <input type="password" id="password" name="password" placeholder="Enter your password" required autocomplete="current-password">
                        <button type="button" class="password-toggle" onclick="togglePassword()">
                            <span class="mi mi-visibility" id="visibility-icon"></span>
                        </button>
                    </div>
                </div>
            </div>
            
            <div class="forgot-password">
                <a onclick="openForgotPasswordModal()">Forgot Password?</a>
            </div>
            
            <button type="submit" class="material-btn">
                <span class="mi mi-login"></span>
                <span>Sign In</span>
            </button>
        </form>
        
        <div class="back-link">
            <a href="index">
                <span class="mi mi-arrow_back"></span>
                <span>Back to Main Page</span>
            </a>
        </div>
    </div>
    
    <!-- Forgot Password Modal -->
    <div id="forgotPasswordModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>
                    <span class="mi mi-help_outline"></span>
                    Forgot Password?
                </h2>
                <button class="close" onclick="closeForgotPasswordModal()">&times;</button>
            </div>
            <div class="modal-body">
                <div class="contact-info">
                    <p>Please contact the administrator to reset your password.</p>
                    <div class="phone-number">
                        <span class="mi mi-phone"></span>
                        <a href="tel:0706039116">0706039116</a>
                    </div>
                    <p style="font-size: 13px; color: #9aa0a6; margin-bottom: 16px;">Click the number to call directly</p>
                    <div class="phone-number" style="background: #f3e5f5;">
                        <span class="mi mi-email" style="color: #7b1fa2;"></span>
                        <a href="mailto:dantech1438@gmail.com" style="color: #7b1fa2;">dantech1438@gmail.com</a>
                    </div>
                    <p style="font-size: 13px; color: #9aa0a6;">Click the email to send a message</p>
                </div>
            </div>
            <div class="modal-footer">
                <button class="modal-btn" onclick="closeForgotPasswordModal()">Close</button>
            </div>
        </div>
    </div>
    
    <script>
        function togglePassword() {
            const passwordInput = document.getElementById('password');
            const visibilityIcon = document.getElementById('visibility-icon');
            
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                visibilityIcon.textContent = 'visibility_off';
            } else {
                passwordInput.type = 'password';
                visibilityIcon.textContent = 'visibility';
            }
        }
        
        function openForgotPasswordModal() {
            document.getElementById('forgotPasswordModal').style.display = 'block';
        }
        
        function closeForgotPasswordModal() {
            document.getElementById('forgotPasswordModal').style.display = 'none';
        }
        
        // Close modal when clicking outside of it
        window.onclick = function(event) {
            const modal = document.getElementById('forgotPasswordModal');
            if (event.target == modal) {
                closeForgotPasswordModal();
            }
        }
        
        // Close modal with Escape key
        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') {
                closeForgotPasswordModal();
            }
        });
    </script>
</body>
</html>