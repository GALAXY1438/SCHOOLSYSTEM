<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';
require_once 'includes/security.php';

// Redirect if already logged in
if (isLoggedIn()) {
    if ($_SESSION['role'] === 'parent') {
        redirect('parent_dashboard.php');
    } else {
        redirect('index.php');
    }
}

$error = '';
$db = (new Database())->connect();
$security = new Security($db);

// App Configuration: block sign-in and apply the app name/theme colour
$app_cfg = app_config('parent');
$parent_app_on = !empty($app_cfg['enabled']);
$app_name = $app_cfg['name'] ?? 'Parent Portal';
$app_color = $app_cfg['color'] ?? '#f57c00';

if ($_SERVER['REQUEST_METHOD'] == 'POST' && !$parent_app_on) {
    $error = 'Sign-in is currently disabled for the ' . $app_name . '. Please contact the school administrator.';
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && $parent_app_on) {
    $username = Security::sanitizeInput($_POST['username'] ?? '', 'username');
    $password = $_POST['password'] ?? '';
    $csrf_token = $_POST['csrf_token'] ?? '';
    
    if (!Security::verifyCSRFToken($csrf_token)) {
        $error = 'Invalid security token. Please refresh the page and try again.';
    } else {
        $rate_limit = $security->checkRateLimit($username, 5, 300);
        
        if (!$rate_limit['allowed']) {
            $error = $rate_limit['message'];
        } else {
            $query = "SELECT * FROM users WHERE username = :username AND role = 'parent' AND status = 'active'";
            $stmt = $db->prepare($query);
            $stmt->execute([':username' => $username]);
            
            if ($stmt->rowCount() > 0) {
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if (password_verify($password, $user['password'])) {
                    $security->logLoginAttempt($username, true);
                    
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['username'] = $user['username'];
                    $_SESSION['full_name'] = $user['full_name'];
                    $_SESSION['role'] = $user['role'];
                    $_SESSION['email'] = $user['email'];
                    
                    // Update last login
                    $update_stmt = $db->prepare("UPDATE users SET last_login = NOW() WHERE id = :id");
                    $update_stmt->execute([':id' => $user['id']]);
                    
                    session_regenerate_id(true);
                    redirect('parent_dashboard.php');
                } else {
                    $security->logLoginAttempt($username, false);
                    $remaining = $rate_limit['remaining'] - 1;
                    $error = $remaining > 0 ? "Invalid credentials. You have $remaining attempt(s) remaining." : 'Invalid credentials. Account temporarily locked.';
                }
            } else {
                $security->logLoginAttempt($username, false);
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
    <title><?php echo htmlspecialchars($app_name); ?> - Sign In</title>

    <!-- PWA Meta Tags -->
    <meta name="theme-color" media="(prefers-color-scheme: light)" content="#ffffff">
    <meta name="theme-color" media="(prefers-color-scheme: dark)" content="#141414">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="<?php echo htmlspecialchars($app_name); ?>">

    <!-- PWA Manifest & Icons -->
    <link rel="manifest" href="manifest-parent.json">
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
            border-radius: 16px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
            padding: 48px 40px;
            width: 100%;
            max-width: 450px;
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
            font-size: 28px;
            font-weight: 500;
            color: #202124;
            text-align: center;
            margin-bottom: 8px;
        }
        
        .subtitle {
            font-size: 16px;
            color: #5f6368;
            text-align: center;
            margin-bottom: 32px;
        }
        
        .form-group {
            margin-bottom: 24px;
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
            left: 16px;
            color: #5f6368;
            font-size: 20px;
            z-index: 1;
        }
        
        input {
            width: 100%;
            padding: 16px 16px 16px 52px;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            font-size: 16px;
            font-family: 'Roboto', sans-serif;
            color: #202124;
            transition: all 0.3s;
            background: #ffffff;
        }
        
        input:focus {
            outline: none;
            border-color: #4facfe;
            box-shadow: 0 0 0 3px rgba(79, 172, 254, 0.1);
        }
        
        input::placeholder {
            color: #9aa0a6;
        }
        
        .password-toggle {
            position: absolute;
            right: 16px;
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
            background: #f57c00;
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
            background: #ef6c00;
            box-shadow: 0 2px 4px rgba(0,0,0,0.2);
        }
        
        .btn-login:active {
            transform: translateY(0);
        }
        
        .btn-login .mi {
            font-size: 20px;
        }
        
        .alert {
            padding: 16px;
            border-radius: 8px;
            margin-bottom: 24px;
            font-size: 14px;
            background: #ffebee;
            color: #c62828;
            border: 1px solid #ffcdd2;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        .alert .mi {
            font-size: 20px;
        }
        
        .forgot-password {
            text-align: center;
            margin-top: 16px;
        }
        
        .forgot-password a {
            color: #4facfe;
            text-decoration: none;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
        }
        
        .forgot-password a:hover {
            text-decoration: underline;
        }
        
        .back-link {
            text-align: center;
            margin-top: 32px;
            padding-top: 24px;
            border-top: 1px solid #e0e0e0;
        }
        
        .back-link a {
            color: #4facfe;
            text-decoration: none;
            font-size: 14px;
            font-weight: 500;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            transition: all 0.3s;
        }
        
        .back-link a:hover {
            color: #00f2fe;
            text-decoration: underline;
        }
        
        .back-link .mi {
            font-size: 18px;
        }
        
        /* Mobile Responsive */
        @media (max-width: 480px) {
            .login-container {
                padding: 32px 24px;
                margin: 16px;
            }
            
            h1 {
                font-size: 24px;
            }
            
            .subtitle {
                font-size: 14px;
            }
            
            input {
                padding: 14px 14px 14px 48px;
                font-size: 16px;
            }
            
            .btn-login {
                padding: 14px;
                font-size: 14px;
            }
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

    <link rel="stylesheet" href="assets/css/mono-theme.css?v=9">
    <style>
        /* App Config → Parent App theme colour, applied to the sign-in button */
        :root { --app-accent: <?php echo htmlspecialchars($app_color); ?>; }
        body .login-container .material-btn {
            background: var(--app-accent) !important;
            color: #ffffff !important;
            border-color: var(--app-accent) !important;
        }
        body .login-container .material-btn:hover {
            background: var(--app-accent) !important;
            color: #ffffff !important;
            filter: brightness(0.92);
        }
        body .login-container .logo-icon { background: var(--app-accent) !important; }
    </style>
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
                <img src="assets/images/icon-192x192.png" alt="<?php echo htmlspecialchars($app_name); ?>">
            </div>
            <h1><?php echo htmlspecialchars($app_name); ?></h1>
            <p class="subtitle">Track your child's progress</p>
        </div>
        
        <?php if ($error): ?>
        <div class="alert">
            <span class="mi mi-error"></span>
            <span><?php echo htmlspecialchars($error); ?></span>
        </div>
        <?php endif; ?>
        
        <?php if ($parent_app_on): ?>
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
            
            <button type="submit" class="material-btn" style="background: <?php echo htmlspecialchars($app_color); ?>;">
                <span class="mi mi-login"></span>
                <span>Sign In</span>
            </button>
        </form>
        
        <div class="forgot-password">
            <a onclick="alert('Please contact the school administrator for password reset.')">Forgot Password?</a>
        </div>
        <?php else: ?>
        <div style="text-align:center; padding: 16px 0 8px; color:#5f6368;">
            <span class="mi mi-lock" style="font-size:40px; display:block; margin-bottom:12px;"></span>
            <p style="font-size:14px;">This app has been disabled by the administrator.</p>
        </div>
        <?php endif; ?>
        
        <div class="back-link">
            <a href="index">
                <span class="mi mi-arrow_back"></span>
                <span>Back to Main Page</span>
            </a>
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
    </script>
</body>
</html>