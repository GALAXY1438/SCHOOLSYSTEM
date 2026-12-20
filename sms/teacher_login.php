<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';
require_once 'includes/security.php';

// Redirect if already logged in
if (isLoggedIn()) {
    if ($_SESSION['role'] === 'teacher') {
        redirect('teacher_dashboard.php');
    } else {
        redirect('index.php');
    }
}

$error = '';
$db = (new Database())->connect();
$security = new Security($db);

// App Configuration: block sign-in and apply the app name/theme colour
$app_cfg = app_config('teacher');
$teacher_app_on = !empty($app_cfg['enabled']);
$app_name = $app_cfg['name'] ?? 'Teacher Portal';
$app_color = $app_cfg['color'] ?? '#667eea';

if ($_SERVER['REQUEST_METHOD'] == 'POST' && !$teacher_app_on) {
    $error = 'Sign-in is currently disabled for the ' . $app_name . '. Please contact the school administrator.';
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && $teacher_app_on) {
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
            $query = "SELECT * FROM users WHERE username = :username AND role = 'teacher' AND status = 'active'";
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
                    redirect('teacher_dashboard.php');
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
    <link rel="manifest" href="manifest-teacher.json">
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
            -webkit-tap-highlight-color: transparent;
        }
        
        body {
            font-family: 'Roboto', sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 0;
            overflow-x: hidden;
        }
        
        .login-container {
            background: #ffffff;
            width: 100%;
            max-width: 100%;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            position: relative;
        }
        
        .app-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            padding: 60px 24px 80px;
            text-align: center;
            position: relative;
            border-radius: 0 0 32px 32px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.1);
        }
        
        .logo-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 80px;
            height: 80px;
            border-radius: 24px;
            overflow: hidden;
            margin-bottom: 20px;
        }
        
        .logo-icon img {
            width: 80px;
            height: 80px;
            display: block;
            border-radius: 24px;
        }
        
        h1 {
            font-size: 32px;
            font-weight: 600;
            color: #ffffff;
            margin-bottom: 8px;
            text-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        .subtitle {
            font-size: 16px;
            color: rgba(255,255,255,0.9);
            font-weight: 400;
        }
        
        .form-container {
            flex: 1;
            padding: 40px 24px 24px;
            margin-top: -40px;
            background: #ffffff;
            border-radius: 32px 32px 0 0;
            position: relative;
            z-index: 1;
        }
        
        .form-group {
            margin-bottom: 24px;
        }
        
        label {
            display: block;
            font-size: 14px;
            font-weight: 500;
            color: #1a1a1a;
            margin-bottom: 10px;
            padding-left: 4px;
        }
        
        .input-wrapper {
            position: relative;
            display: flex;
            align-items: center;
        }
        
        .input-icon {
            position: absolute;
            left: 18px;
            color: #667eea;
            font-size: 22px;
            z-index: 1;
        }
        
        input {
            width: 100%;
            padding: 18px 18px 18px 56px;
            border: 2px solid #e8e8e8;
            border-radius: 16px;
            font-size: 16px;
            font-family: 'Roboto', sans-serif;
            color: #1a1a1a;
            transition: all 0.3s;
            background: #f8f9fa;
        }
        
        input:focus {
            outline: none;
            border-color: #667eea;
            background: #ffffff;
            box-shadow: 0 0 0 4px rgba(102, 126, 234, 0.1);
        }
        
        input::placeholder {
            color: #9ca3af;
        }
        
        .password-toggle {
            position: absolute;
            right: 18px;
            background: none;
            border: none;
            cursor: pointer;
            padding: 8px;
            color: #667eea;
            display: flex;
            align-items: center;
            z-index: 1;
            border-radius: 50%;
            transition: all 0.3s;
        }
        
        .password-toggle:active {
            background: rgba(102, 126, 234, 0.1);
        }
        
        .password-toggle .mi {
            font-size: 22px;
        }
        
        .material-btn {
            width: 100%;
            padding: 18px 24px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: #ffffff;
            border: none;
            border-radius: 16px;
            font-size: 16px;
            font-weight: 600;
            font-family: 'Roboto', sans-serif;
            cursor: pointer;
            transition: all 0.3s;
            margin-top: 12px;
            letter-spacing: 0.5px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            box-shadow: 0 4px 20px rgba(102, 126, 234, 0.4);
        }
        
        .material-btn:active {
            transform: scale(0.98);
            box-shadow: 0 2px 10px rgba(102, 126, 234, 0.3);
        }
        
        .material-btn .mi {
            font-size: 22px;
        }
        
        .alert {
            padding: 16px 18px;
            border-radius: 16px;
            margin-bottom: 24px;
            font-size: 14px;
            background: #fee;
            color: #c62828;
            border: 2px solid #ffcdd2;
            display: flex;
            align-items: flex-start;
            gap: 12px;
            animation: slideIn 0.3s ease;
        }
        
        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .alert .mi {
            font-size: 22px;
            flex-shrink: 0;
        }
        
        .forgot-password {
            text-align: center;
            margin-top: 20px;
        }
        
        .forgot-password a {
            color: #667eea;
            text-decoration: none;
            font-size: 15px;
            font-weight: 500;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 8px 12px;
            border-radius: 8px;
            transition: all 0.3s;
        }
        
        .forgot-password a:active {
            background: rgba(102, 126, 234, 0.1);
        }
        
        .back-link {
            text-align: center;
            margin-top: 32px;
            padding-top: 24px;
            border-top: 1px solid #e8e8e8;
        }
        
        .back-link a {
            color: #667eea;
            text-decoration: none;
            font-size: 15px;
            font-weight: 500;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 10px 16px;
            border-radius: 12px;
            transition: all 0.3s;
        }
        
        .back-link a:active {
            background: rgba(102, 126, 234, 0.1);
        }
        
        .back-link .mi {
            font-size: 20px;
        }
        
        /* Desktop View */
        @media (min-width: 769px) {
            body {
                padding: 24px;
            }
            
            .login-container {
                max-width: 480px;
                min-height: auto;
                border-radius: 32px;
                box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            }
            
            .app-header {
                border-radius: 32px 32px 0 0;
            }
            
            .form-container {
                border-radius: 0 0 32px 32px;
            }
            
            .material-btn:hover {
                transform: translateY(-2px);
                box-shadow: 0 6px 30px rgba(102, 126, 234, 0.5);
            }
            
            .forgot-password a:hover {
                background: rgba(102, 126, 234, 0.1);
            }
            
            .back-link a:hover {
                background: rgba(102, 126, 234, 0.1);
            }
        }
        
        /* Mobile Optimizations */
        @media (max-width: 768px) {
            .app-header {
                padding: 50px 20px 70px;
            }
            
            .logo-icon {
                width: 70px;
                height: 70px;
                border-radius: 20px;
            }
            
            .logo-icon .mi {
                font-size: 42px;
            }
            
            h1 {
                font-size: 28px;
            }
            
            .subtitle {
                font-size: 15px;
            }
            
            .form-container {
                padding: 32px 20px 20px;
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
    <!-- App Configuration: keep the configured theme colour on the sign-in page
         (overrides the monochrome theme's neutralisation of the header/button) -->
    <style>
        :root { --app-accent: <?php echo htmlspecialchars($app_color); ?>; }
        body .login-container .app-header { background: var(--app-accent) !important; }
        body .form-container .material-btn {
            background: var(--app-accent) !important;
            border-color: var(--app-accent) !important;
            color: #ffffff !important;
        }
        body .form-container .material-btn:hover {
            background: var(--app-accent) !important;
            color: #ffffff !important;
            filter: brightness(0.92);
        }
        body .input-icon,
        body .password-toggle,
        body .forgot-password a,
        body .back-link a { color: var(--app-accent) !important; }
        body input:focus {
            border-color: var(--app-accent) !important;
            box-shadow: 0 0 0 4px rgba(0, 0, 0, 0.06) !important;
        }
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
        <div class="app-header" style="background: <?php echo htmlspecialchars($app_color); ?>;">
            <div class="logo-icon">
                <img src="assets/images/icon-192x192.png" alt="<?php echo htmlspecialchars($app_name); ?>">
            </div>
            <h1><?php echo htmlspecialchars($app_name); ?></h1>
            <p class="subtitle">Access your classes and students</p>
        </div>
        
        <div class="form-container">
            <?php if ($error): ?>
            <div class="alert">
                <span class="mi mi-error"></span>
                <span><?php echo htmlspecialchars($error); ?></span>
            </div>
            <?php endif; ?>
            
            <?php if ($teacher_app_on): ?>
            <form method="POST" action="">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                
                <div class="form-group">
                    <label for="username">Username</label>
                    <div class="input-wrapper">
                        <span class="mi input-icon mi-person"></span>
                        <input type="text" id="username" name="username" placeholder="Enter your username" required autofocus autocomplete="username">
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="password">Password</label>
                    <div class="input-wrapper">
                        <span class="mi input-icon mi-lock"></span>
                        <input type="password" id="password" name="password" placeholder="Enter your password" required autocomplete="current-password">
                        <button type="button" class="password-toggle" onclick="togglePassword()">
                            <span class="mi mi-visibility" id="visibility-icon"></span>
                        </button>
                    </div>
                </div>
                
                <button type="submit" class="material-btn" style="background: <?php echo htmlspecialchars($app_color); ?>;">
                    <span class="mi mi-login"></span>
                    <span>Sign In</span>
                </button>
            </form>
            
            <div class="forgot-password">
                <a onclick="alert('Please contact the administrator for password reset.')">
                    <span class="mi mi-help_outline" style="font-size: 18px; vertical-align: middle;"></span>
                    Forgot Password?
                </a>
            </div>
            <?php else: ?>
            <div style="text-align:center; padding: 24px 0; color:#5f6368;">
                <span class="mi mi-lock" style="font-size:40px; display:block; margin-bottom:12px;"></span>
                <p style="font-size:15px;">This app has been disabled by the administrator.</p>
            </div>
            <?php endif; ?>
            
            <div class="back-link">
                <a href="index">
                    <span class="mi mi-arrow_back"></span>
                    <span>Back to Main Page</span>
                </a>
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
    </script>
</body>
</html>