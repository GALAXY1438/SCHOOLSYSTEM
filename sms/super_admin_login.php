<?php
/**
 * Dedicated Super Administrator sign-in.
 *
 * This page is intentionally SEPARATE from the general staff/parent/teacher
 * logins so the highest-privilege account does not share a URL or branding
 * with the public portals (privacy + security). Only accounts whose role is
 * exactly "super_admin" and status "active" may authenticate here; every
 * other attempt gets a generic failure message so no account/role details
 * are disclosed.
 */
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';
require_once 'includes/security.php';
require_once 'includes/activity_log.php';

// Already signed in -> go straight to the correct home.
if (isLoggedIn()) {
    redirect(sms_home_for_session());
}

$error = '';
$db = (new Database())->connect();
$security = new Security($db);

// Login protection is configured in Settings → Security → Login Protection.
ensure_login_protection_columns($db);
$login_guard = login_protection_config();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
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
            // Super administrators only — every other role is invisible here.
            $stmt = $db->prepare("SELECT * FROM users WHERE username = :username AND role = 'super_admin' AND status = 'active'");
            $stmt->execute([':username' => $username]);

            $authenticated = false;
            if ($stmt->rowCount() > 0) {
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
                if (password_verify($password, $user['password'])) {
                    $authenticated = true;

                    $security->logLoginAttempt($username, true);

                    $_SESSION['user_id']   = $user['id'];
                    $_SESSION['username']  = $user['username'];
                    $_SESSION['full_name'] = $user['full_name'];
                    $_SESSION['email']     = $user['email'];
                    $_SESSION['role']      = 'super_admin';
                    $_SESSION['portal']    = 'super_admin';

                    $db->prepare("UPDATE users SET last_login = NOW() WHERE id = :id")
                       ->execute([':id' => $user['id']]);

                    activity_log($db, 'auth.login', "Super administrator \"{$user['username']}\" signed in via the secure portal", [
                        'category'    => 'auth',
                        'entity_type' => 'user',
                        'entity_id'   => $user['id'],
                        'user_id'     => $user['id'],
                        'user_name'   => $user['full_name'] ?: $user['username'],
                        'user_role'   => 'super_admin',
                    ]);

                    session_regenerate_id(true);
                    redirect('super_admin_dashboard.php');
                }
            }

            if (!$authenticated) {
                $security->logLoginAttempt($username, false);
                activity_log($db, 'auth.login_failed', "Failed super-administrator sign-in for username \"{$username}\"", [
                    'category'  => 'auth',
                    'user_name' => $username,
                    'user_role' => null,
                ]);
                $remaining = $rate_limit['remaining'] - 1;
                $error = $remaining > 0
                    ? "Invalid credentials. You have $remaining attempt(s) remaining."
                    : 'Invalid credentials. Account temporarily locked.';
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
    <title>Super Administrator Sign In</title>

    <!-- Keep this private page out of search engines and crawlers -->
    <meta name="robots" content="noindex, nofollow, noarchive">
    <meta name="referrer" content="no-referrer">
    <meta name="theme-color" content="#0b1220">

    <link rel="icon" type="image/png" sizes="32x32" href="assets/images/favicon-32x32.png">
    <link rel="apple-touch-icon" href="assets/images/apple-touch-icon.png">

    <link href="assets/css/icons.css?v=3" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Roboto', 'Segoe UI', Arial, sans-serif;
        }

        body {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
            background:
                radial-gradient(1200px 600px at 15% -10%, rgba(220, 38, 38, 0.16), transparent 60%),
                radial-gradient(900px 500px at 100% 110%, rgba(37, 99, 235, 0.14), transparent 55%),
                linear-gradient(160deg, #0b1220 0%, #0f172a 55%, #120a10 100%);
            color: #e5e7eb;
        }

        .login-container {
            background: rgba(17, 24, 39, 0.92);
            border: 1px solid rgba(148, 163, 184, 0.18);
            border-radius: 14px;
            box-shadow: 0 24px 60px rgba(0, 0, 0, 0.55), inset 0 1px 0 rgba(255, 255, 255, 0.03);
            padding: 40px 32px;
            width: 100%;
            max-width: 420px;
            backdrop-filter: blur(6px);
        }

        .logo-container {
            text-align: center;
            margin-bottom: 28px;
        }

        .logo-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 68px;
            height: 68px;
            margin-bottom: 16px;
            border-radius: 50%;
            background: linear-gradient(135deg, #dc2626 0%, #7f1d1d 100%);
            box-shadow: 0 10px 26px rgba(220, 38, 38, 0.35);
        }

        .logo-icon .mi {
            font-size: 34px;
            color: #ffffff;
        }

        h1 {
            font-size: 22px;
            font-weight: 600;
            color: #f8fafc;
            text-align: center;
            margin-bottom: 8px;
            letter-spacing: 0.2px;
        }

        .subtitle {
            font-size: 13px;
            color: #94a3b8;
            text-align: center;
            margin-bottom: 24px;
            line-height: 1.5;
        }

        .security-note {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            padding: 12px 14px;
            border-radius: 8px;
            margin-bottom: 22px;
            font-size: 12.5px;
            line-height: 1.5;
            color: #fca5a5;
            background: rgba(220, 38, 38, 0.08);
            border: 1px solid rgba(220, 38, 38, 0.28);
        }

        .security-note .mi {
            font-size: 18px;
            margin-top: 1px;
            color: #ef4444;
        }

        .form-group {
            margin-bottom: 18px;
        }

        label {
            display: block;
            font-size: 13px;
            font-weight: 500;
            color: #cbd5e1;
            margin-bottom: 8px;
        }

        .input-wrapper {
            position: relative;
            display: flex;
            align-items: center;
        }

        .input-icon {
            position: absolute;
            left: 12px;
            color: #94a3b8;
            font-size: 20px;
            z-index: 1;
        }

        input {
            width: 100%;
            padding: 12px 12px 12px 44px;
            border: 1px solid rgba(148, 163, 184, 0.28);
            border-radius: 8px;
            font-size: 14px;
            color: #f1f5f9;
            background: rgba(2, 6, 23, 0.6);
            transition: border-color 0.2s, box-shadow 0.2s;
        }

        input:focus {
            outline: none;
            border-color: #ef4444;
            box-shadow: 0 0 0 3px rgba(239, 68, 68, 0.25);
        }

        input::placeholder {
            color: #64748b;
        }

        .password-toggle {
            position: absolute;
            right: 12px;
            background: none;
            border: none;
            cursor: pointer;
            padding: 4px;
            color: #94a3b8;
            display: flex;
            align-items: center;
            z-index: 1;
        }

        .password-toggle:hover {
            color: #e2e8f0;
        }

        .material-btn {
            width: 100%;
            padding: 13px 16px;
            background: linear-gradient(135deg, #dc2626 0%, #b91c1c 100%);
            color: #ffffff;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: filter 0.2s, transform 0.05s;
            margin-top: 6px;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .material-btn:hover {
            filter: brightness(1.08);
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
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 13.5px;
            background: rgba(239, 68, 68, 0.12);
            color: #fecaca;
            border: 1px solid rgba(239, 68, 68, 0.35);
            border-left: 4px solid #ef4444;
        }

        .material-alert .mi {
            margin-right: 12px;
            font-size: 20px;
            color: #ef4444;
        }

        .back-link {
            text-align: center;
            margin-top: 24px;
            padding-top: 18px;
            border-top: 1px solid rgba(148, 163, 184, 0.18);
        }

        .back-link a {
            color: #94a3b8;
            text-decoration: none;
            font-size: 13px;
            font-weight: 500;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            transition: color 0.2s;
        }

        .back-link a:hover {
            color: #e2e8f0;
        }

        .back-link .mi {
            font-size: 18px;
        }

        @media (max-width: 480px) {
            body { padding: 16px; }
            .login-container { padding: 32px 24px; }
            h1 { font-size: 20px; }
        }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="logo-container">
            <div class="logo-icon">
                <span class="mi mi-verified_user"></span>
            </div>
            <h1>Super Administrator</h1>
            <p class="subtitle">Restricted access &middot; Authorised personnel only</p>
        </div>

        <div class="security-note">
            <span class="mi mi-security"></span>
            <span>This is a private sign-in for the system super administrator. All access attempts are monitored and logged.</span>
        </div>

        <?php if ($error): ?>
        <div class="material-alert">
            <span class="mi mi-error"></span>
            <span><?php echo htmlspecialchars($error); ?></span>
        </div>
        <?php endif; ?>

        <form method="POST" action="">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">

            <div class="form-group">
                <label for="username">Administrator Username</label>
                <div class="input-wrapper">
                    <span class="mi input-icon mi-person"></span>
                    <input type="text" id="username" name="username" placeholder="Enter administrator username" required autofocus autocomplete="username" spellcheck="false">
                </div>
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <div class="input-wrapper">
                    <span class="mi input-icon mi-lock"></span>
                    <input type="password" id="password" name="password" placeholder="Enter your password" required autocomplete="current-password">
                    <button type="button" class="password-toggle" onclick="togglePassword()" aria-label="Toggle password visibility">
                        <span class="mi mi-visibility" id="visibility-icon"></span>
                    </button>
                </div>
            </div>

            <button type="submit" class="material-btn">
                <span class="mi mi-login"></span>
                <span>Secure Sign In</span>
            </button>
        </form>

        <div class="back-link">
            <a href="index">
                <span class="mi mi-arrow_back"></span>
                <span>Return to portal</span>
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
