<?php
require_once 'config/database.php';
require_once 'config/session.php';

// Redirect if already logged in
if (isSuperAdminLoggedIn()) {
    header('Location: index.php');
    exit;
}

$db = (new SuperAdminDatabase())->connect();
$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    
    if (empty($username) || empty($password)) {
        $error = 'Please enter both username and password';
    } else {
        try {
            $stmt = $db->prepare("SELECT * FROM superadmin_users WHERE username = ?");
            $stmt->execute([$username]);
            $user = $stmt->fetch();
            
            if ($user && password_verify($password, $user['password'])) {
                // Set session
                $_SESSION['superadmin_id'] = $user['id'];
                $_SESSION['superadmin_username'] = $user['username'];
                $_SESSION['superadmin_name'] = $user['full_name'];
                $_SESSION['superadmin_email'] = $user['email'];
                
                // Update last login
                $stmt = $db->prepare("UPDATE superadmin_users SET last_login = NOW() WHERE id = ?");
                $stmt->execute([$user['id']]);
                
                // Log activity
                logSuperAdminActivity($db, 'login', 'Super admin logged in');
                
                header('Location: index.php');
                exit;
            } else {
                $error = 'Invalid username or password';
            }
        } catch (Exception $e) {
            $error = 'Login failed: ' . $e->getMessage();
            error_log('SuperAdmin Login Error: ' . $e->getMessage());
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Super Admin Login - School Management System</title>

    <!-- PWA Meta Tags -->
    <meta name="description" content="Super Admin - Manage schools, API integrations and system settings">
    <meta name="theme-color" content="#ffffff">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="Super Admin">

    <!-- PWA Manifest & Icons -->
    <link rel="manifest" href="manifest.json">
    <link rel="icon" type="image/png" sizes="96x96" href="assets/images/icon-96x96.png">
    <link rel="apple-touch-icon" href="assets/images/icon-192x192.png">

    <!-- Service Worker Registration -->
    <script>
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', () => {
                navigator.serviceWorker.register('service-worker.js', { scope: './' })
                    .then(reg => console.log('SuperAdmin SW registered', reg.scope))
                    .catch(err => console.log('SuperAdmin SW failed', err));
            });
        }
    </script>

    <!-- Mono theme boot (apply saved light/dark before paint) -->
    <script>
        (function() {
            var t = localStorage.getItem('sms_theme') || 'light';
            document.documentElement.classList.add('theme-booting');
            document.documentElement.setAttribute('data-theme', t);
        })();
    </script>

    <link href="assets/css/icons.css?v=1" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', 'Segoe UI Variable', system-ui, -apple-system, BlinkMacSystemFont, 'Inter', Roboto, 'Helvetica Neue', Arial, sans-serif;
            background: linear-gradient(135deg, #1976d2 0%, #1565c0 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        
        .login-container {
            background: white;
            border-radius: 8px;
            box-shadow: 0 8px 16px rgba(0,0,0,0.2);
            width: 100%;
            max-width: 420px;
            overflow: hidden;
            animation: slideUp 0.4s ease;
        }
        
        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .login-header {
            background: #1976d2;
            padding: 48px 32px;
            text-align: center;
            color: white;
        }
        
        .login-header .mi {
            font-size: 72px;
            margin-bottom: 16px;
            opacity: 0.95;
        }
        
        .login-header h1 {
            font-size: 24px;
            font-weight: 500;
            margin-bottom: 8px;
            letter-spacing: 0.5px;
        }
        
        .login-header p {
            font-size: 14px;
            opacity: 0.9;
            font-weight: 300;
        }
        
        .login-body {
            padding: 32px;
        }
        
        .form-group {
            margin-bottom: 24px;
        }
        
        .form-group label {
            display: block;
            font-size: 12px;
            font-weight: 500;
            color: #5f6368;
            margin-bottom: 8px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .input-wrapper {
            position: relative;
        }
        
        .input-wrapper .mi {
            position: absolute;
            left: 16px;
            top: 50%;
            transform: translateY(-50%);
            color: #9aa0a6;
            font-size: 20px;
        }
        
        .form-control {
            width: 100%;
            padding: 16px 16px 16px 48px;
            border: 1px solid #dadce0;
            border-radius: 4px;
            font-size: 16px;
            transition: all 0.2s ease;
            font-family: 'Segoe UI', 'Segoe UI Variable', system-ui, -apple-system, BlinkMacSystemFont, 'Inter', Roboto, 'Helvetica Neue', Arial, sans-serif;
            background: #fafafa;
        }
        
        .form-control:focus {
            outline: none;
            border-color: #1976d2;
            background: white;
            box-shadow: 0 1px 3px rgba(25, 118, 210, 0.2);
        }
        
        .error-message {
            background: #ffebee;
            color: #c62828;
            padding: 12px 16px;
            border-radius: 4px;
            margin-bottom: 24px;
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 14px;
            border-left: 4px solid #c62828;
        }
        
        .error-message .mi {
            font-size: 20px;
        }
        
        .btn-login {
            width: 100%;
            padding: 16px;
            background: #1976d2;
            color: white;
            border: none;
            border-radius: 4px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.2s ease;
            text-transform: uppercase;
            letter-spacing: 1px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.2);
        }
        
        .btn-login:hover {
            background: #1565c0;
            box-shadow: 0 4px 8px rgba(0,0,0,0.3);
        }
        
        .btn-login:active {
            transform: scale(0.98);
        }
        
        .login-footer {
            text-align: center;
            padding: 24px 32px;
            background: #fafafa;
            font-size: 12px;
            color: #5f6368;
            border-top: 1px solid #e0e0e0;
        }
        
        .checkbox-wrapper {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 24px;
        }
        
        .checkbox-wrapper input[type="checkbox"] {
            width: 18px;
            height: 18px;
            cursor: pointer;
            accent-color: #1976d2;
        }
        
        .checkbox-wrapper label {
            font-size: 14px;
            color: #5f6368;
            cursor: pointer;
            margin: 0;
        }
    </style>

    <script>
    /* PWA Protection */
    (function() {
        const isPWA = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
        if (!isPWA) return;
        document.addEventListener('contextmenu', function(e) { e.preventDefault(); return false; }, true);
        document.addEventListener('keydown', function(e) {
            if (e.key === 'F12' || (e.ctrlKey && e.shiftKey && ['I','i','J','j','C','c'].includes(e.key)) || (e.ctrlKey && ['U','u'].includes(e.key))) {
                e.preventDefault(); e.stopPropagation(); return false;
            }
        }, true);
        document.addEventListener('selectstart', function(e) {
            if (e.target.tagName === 'INPUT' || e.target.tagName === 'TEXTAREA') return;
            e.preventDefault();
        });
    })();
    </script>

    <!-- Mono theme (black & white UI, matches the school app) -->
    <link rel="stylesheet" href="assets/css/mono-theme.css?v=1">
    <link rel="stylesheet" href="assets/css/icons.css?v=1">
</head>
<body>
    <button class="mono-theme-toggle" onclick="toggleTheme()" id="themeToggleBtn" title="Switch theme" aria-label="Switch theme">
        <span class="mi mi-dark_mode" id="themeIcon"></span>
    </button>
    <div class="login-container">
        <div class="login-header">
            <span class="mi mi-admin_panel_settings"></span>
            <h1>Super Admin Portal</h1>
            <p>School Management System</p>
        </div>
        
        <div class="login-body">
            <?php if ($error): ?>
                <div class="error-message">
                    <span class="mi mi-error"></span>
                    <?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>
            
            <form method="POST" action="">
                <div class="form-group">
                    <label>Username</label>
                    <div class="input-wrapper">
                        <span class="mi mi-person"></span>
                        <input type="text" name="username" class="form-control" 
                               placeholder="Enter your username" required autofocus
                               value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>">
                    </div>
                </div>
                
                <div class="form-group">
                    <label>Password</label>
                    <div class="input-wrapper">
                        <span class="mi mi-lock"></span>
                        <input type="password" name="password" class="form-control" 
                               placeholder="Enter your password" required>
                    </div>
                </div>
                
                <div class="checkbox-wrapper">
                    <input type="checkbox" id="remember" name="remember">
                    <label for="remember">Remember me</label>
                </div>
                
                <button type="submit" class="btn-login">
                    Sign In
                </button>
            </form>
        </div>
        
        <div class="login-footer">
            <p>&copy; <?php echo date('Y'); ?> School Management System. All rights reserved.</p>
        </div>
    </div>

    <script src="assets/js/theme.js?v=1"></script>
</body>
</html>
