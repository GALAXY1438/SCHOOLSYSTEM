<?php
/**
 * Payroll Access Control Check
 *
 * Include this file at the top of every payroll page, right after
 * requireLogin() / requireRole(), to enforce the admin-configured Payroll
 * gate from Settings → Security. Staff must either enter the shared access
 * key or verify with a one-time code sent to their registered phone and email.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

if (!function_exists('payroll_gate_config')) {
    /** Read the payroll gate configuration from school settings. */
    function payroll_gate_config(): array
    {
        $settings = getSchoolSettings();
        return [
            'enabled'   => !empty($settings['payroll_access_enabled']),
            'key'       => (string)($settings['payroll_access_key'] ?? ''),
            'two_fa'    => !empty($settings['payroll_2fa_enabled']),
            'otp_phone' => trim((string)($settings['payroll_otp_phone'] ?? '')),
            'otp_email' => trim((string)($settings['payroll_otp_email'] ?? '')),
        ];
    }
}

if (!function_exists('payroll_gate_unlocked')) {
    /** True when this session has already passed the gate (valid for one hour). */
    function payroll_gate_unlocked(): bool
    {
        return !empty($_SESSION['payroll_access_granted'])
            && !empty($_SESSION['payroll_access_time'])
            && (time() - (int)$_SESSION['payroll_access_time']) < 3600;
    }
}

if (!function_exists('payroll_gate_grant')) {
    /** Mark the gate as passed for this session. */
    function payroll_gate_grant(): void
    {
        $_SESSION['payroll_access_granted'] = true;
        $_SESSION['payroll_access_time'] = time();
        unset($_SESSION['payroll_otp'], $_SESSION['payroll_otp_expires'], $_SESSION['payroll_otp_attempts']);
    }
}

if (!function_exists('payroll_gate_redirect')) {
    /** Redirect back to the same payroll page, dropping the POST. */
    function payroll_gate_redirect(): void
    {
        $self = $_SERVER['PHP_SELF'] ?? 'payroll';
        $qs = $_SERVER['QUERY_STRING'] ?? '';
        header('Location: ' . $self . ($qs !== '' ? '?' . $qs : ''));
        exit;
    }
}

if (!function_exists('payroll_gate_user')) {
    /** The signed-in account, used to send the verification code. */
    function payroll_gate_user(PDO $db): array
    {
        try {
            $stmt = $db->prepare("SELECT full_name, email, phone FROM users WHERE id = ? LIMIT 1");
            $stmt->execute([$_SESSION['user_id'] ?? 0]);
            return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }
}

if (!function_exists('payroll_gate_send_code')) {
    /**
     * Send a fresh 6-digit code to the account's phone and email.
     * Returns a label of the channels that were sent ('SMS', 'email',
     * 'SMS and email'), or '' when nothing could be delivered.
     */
    function payroll_gate_send_code(PDO $db, array $user): string
    {
        $code = (string)random_int(100000, 999999);
        $_SESSION['payroll_otp'] = password_hash($code, PASSWORD_DEFAULT);
        $_SESSION['payroll_otp_expires'] = time() + 600;
        $_SESSION['payroll_otp_attempts'] = 0;

        $school = (string)(getSchoolSettings()['school_name'] ?? 'School');
        $gate = payroll_gate_config();
        $sent = [];

        // A number/address set in Settings → Security takes priority; otherwise
        // fall back to the contact details on the signed-in account.
        $phone = $gate['otp_phone'] !== '' ? $gate['otp_phone'] : trim((string)($user['phone'] ?? ''));
        if ($phone !== '') {
            try {
                require_once __DIR__ . '/sms_helper.php';
                $result = sms_gateway()->sendSMS(
                    BlessedTextsSMS::formatPhoneNumber($phone),
                    'Payroll access code: ' . $code . '. Valid 10 minutes. Do not share it. - ' . $school
                );
                if (!empty($result['success'])) {
                    $sent[] = 'SMS';
                }
            } catch (Throwable $e) {
                // Ignore — email may still be delivered.
            }
        }

        $email = $gate['otp_email'] !== '' ? $gate['otp_email'] : trim((string)($user['email'] ?? ''));
        if ($email !== '') {
            try {
                require_once __DIR__ . '/email_helper.php';
                $body = '<p>Your payroll access code is:</p>'
                    . '<p style="font-size:22px;font-weight:600;letter-spacing:3px;">' . $code . '</p>'
                    . '<p>It is valid for 10 minutes. Do not share it with anyone.</p>'
                    . '<p>' . htmlspecialchars($school) . '</p>';
                $result = sendEmail($db, $email, 'Payroll access code', $body);
                if (!empty($result['success'])) {
                    $sent[] = 'email';
                }
            } catch (Throwable $e) {
                // Ignore — SMS may still be delivered.
            }
        }

        return implode(' and ', $sent);
    }
}

$payroll_gate = payroll_gate_config();

// Gate off, or this session already passed it — nothing to do.
if (!$payroll_gate['enabled'] || payroll_gate_unlocked()) {
    return;
}

$payroll_gate_db = (new Database())->connect();
$payroll_gate_error = '';
$payroll_gate_notice = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['payroll_gate_action'])) {
    $gate_action = (string)$_POST['payroll_gate_action'];

    if ($gate_action === 'key') {
        $submitted = trim((string)($_POST['payroll_access_key'] ?? ''));
        if ($submitted !== '' && $payroll_gate['key'] !== '' && hash_equals($payroll_gate['key'], $submitted)) {
            payroll_gate_grant();
            payroll_gate_redirect();
        }
        $payroll_gate_error = 'Incorrect access key. Please try again.';
    } elseif ($gate_action === 'send_code') {
        if (!$payroll_gate['two_fa']) {
            $payroll_gate_error = 'SMS/email verification is switched off. Enter the access key instead.';
        } else {
            $channel = payroll_gate_send_code($payroll_gate_db, payroll_gate_user($payroll_gate_db));
            if ($channel === '') {
                unset($_SESSION['payroll_otp'], $_SESSION['payroll_otp_expires'], $_SESSION['payroll_otp_attempts']);
                $payroll_gate_error = 'No code could be sent. Add a phone number or email to your account, or enter the access key instead.';
            } else {
                $payroll_gate_notice = 'A 6-digit code was sent by ' . $channel . '. It expires in 10 minutes.';
            }
        }
    } elseif ($gate_action === 'code') {
        $entered = preg_replace('/\D/', '', (string)($_POST['payroll_otp_code'] ?? ''));
        $hash = (string)($_SESSION['payroll_otp'] ?? '');
        $expires = (int)($_SESSION['payroll_otp_expires'] ?? 0);
        $attempts = (int)($_SESSION['payroll_otp_attempts'] ?? 0) + 1;
        $_SESSION['payroll_otp_attempts'] = $attempts;

        if ($hash === '' || $expires <= time()) {
            unset($_SESSION['payroll_otp'], $_SESSION['payroll_otp_expires']);
            $payroll_gate_error = 'The code has expired. Request a new one.';
        } elseif ($attempts > 5) {
            unset($_SESSION['payroll_otp'], $_SESSION['payroll_otp_expires']);
            $payroll_gate_error = 'Too many attempts. Request a new code.';
        } elseif ($entered !== '' && password_verify($entered, $hash)) {
            payroll_gate_grant();
            payroll_gate_redirect();
        } else {
            $payroll_gate_error = 'That code is not correct. Please check and try again.';
        }
    }
}

$payroll_gate_step = (!empty($_SESSION['payroll_otp']) && (int)($_SESSION['payroll_otp_expires'] ?? 0) > time())
    ? 'code' : 'start';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payroll Access - School Management System</title>
    <link href="assets/css/icons.css?v=3" rel="stylesheet">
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
        .pg-card {
            width: 100%;
            max-width: 400px;
            background: var(--mono-surface, #ffffff);
            border: 1px solid var(--mono-border, #dedede);
            border-radius: 10px;
            padding: 22px;
        }
        .pg-badge {
            width: 40px; height: 40px;
            border-radius: 10px;
            border: 1px solid var(--mono-border, #dedede);
            background: var(--mono-surface-2, #f0f0f0);
            display: flex; align-items: center; justify-content: center;
            margin-bottom: 14px;
        }
        .pg-badge .mi { font-size: 20px; color: var(--mono-text, #0f0f0f); }
        .pg-card h1 { font-size: 18px; font-weight: 600; line-height: 1.3; margin-bottom: 4px; }
        .sub { font-size: 12.5px; line-height: 1.5; color: var(--mono-muted, #7c7c7c); margin-bottom: 16px; }
        .pg-card label {
            display: block; font-size: 10.5px; font-weight: 600;
            letter-spacing: .4px; text-transform: uppercase;
            color: var(--mono-muted, #7c7c7c) !important; margin-bottom: 4px;
        }
        .pg-card input[type="password"], .pg-card input[type="text"] {
            width: 100%; height: 36px; padding: 0 10px;
            border: 1px solid var(--mono-border, #dedede); border-radius: 6px;
            font-family: inherit; font-size: 13px;
            color: var(--mono-text, #0f0f0f); background: var(--mono-surface, #ffffff);
        }
        .pg-card input:focus {
            outline: none; border-color: var(--mono-border-strong, #111111);
            box-shadow: 0 0 0 2px var(--mono-ring, rgba(0,0,0,.16));
        }
        .pg-code-input { letter-spacing: 6px; text-align: center; font-size: 18px !important; font-weight: 600; }
        .pg-msg {
            display: flex; align-items: center; gap: 6px;
            font-size: 12px; background: var(--mono-surface-2, #f0f0f0);
            border: 1px solid var(--mono-border, #dedede);
            border-left: 3px solid var(--mono-border-strong, #111111);
            border-radius: 6px; padding: 8px 10px; margin-bottom: 12px;
            color: var(--mono-text, #0f0f0f);
        }
        .pg-msg .mi { font-size: 15px; }
        .pg-msg.ok { border-left-style: solid; }
        .pg-btn {
            width: 100%; height: 36px; margin-top: 12px;
            display: inline-flex; align-items: center; justify-content: center; gap: 6px;
            border: 1px solid var(--mono-solid, #111111); border-radius: 6px;
            background: var(--mono-solid, #111111); color: var(--mono-on-solid, #ffffff);
            font-family: inherit; font-size: 12.5px; font-weight: 500; cursor: pointer;
        }
        .pg-btn:hover { opacity: .85; }
        .pg-btn.ghost { background: transparent; color: var(--mono-text, #0f0f0f); border-color: var(--mono-border-strong, #111111); }
        .pg-btn .mi { font-size: 15px; }
        .pg-or { text-align: center; font-size: 11px; letter-spacing: 1px; text-transform: uppercase; color: var(--mono-muted, #7c7c7c); margin: 16px 0 4px; }
        .pg-note {
            display: flex; align-items: flex-start; gap: 6px; margin-top: 16px;
            padding-top: 12px; border-top: 1px solid var(--mono-border, #dedede);
            font-size: 11.5px; line-height: 1.5; color: var(--mono-muted, #7c7c7c);
        }
        .pg-note .mi { font-size: 14px; margin-top: 1px; }
    </style>
</head>
<body>
    <div class="pg-card">
        <div class="pg-badge"><span class="mi mi-lock"></span></div>
        <h1>Payroll access</h1>
        <p class="sub">This module is protected. Unlock it with the access key<?php echo $payroll_gate['two_fa'] ? ' or a one-time code' : ''; ?>.</p>

        <?php if ($payroll_gate_error !== ''): ?>
        <div class="pg-msg"><span class="mi mi-error"></span><span><?php echo htmlspecialchars($payroll_gate_error); ?></span></div>
        <?php elseif ($payroll_gate_notice !== ''): ?>
        <div class="pg-msg ok"><span class="mi mi-check_circle"></span><span><?php echo htmlspecialchars($payroll_gate_notice); ?></span></div>
        <?php endif; ?>

        <?php if ($payroll_gate_step === 'code'): ?>
        <form method="POST">
            <input type="hidden" name="payroll_gate_action" value="code">
            <label for="payroll_otp_code">Verification code</label>
            <input type="text" inputmode="numeric" maxlength="6" id="payroll_otp_code" name="payroll_otp_code"
                   class="pg-code-input" placeholder="000000" autocomplete="one-time-code" required autofocus>
            <button type="submit" class="pg-btn"><span class="mi mi-lock_open"></span> Verify code</button>
        </form>

        <form method="POST">
            <input type="hidden" name="payroll_gate_action" value="send_code">
            <button type="submit" class="pg-btn ghost"><span class="mi mi-sms"></span> Send a new code</button>
        </form>

        <div class="pg-or">or use the access key</div>
        <?php endif; ?>

        <form method="POST">
            <input type="hidden" name="payroll_gate_action" value="key">
            <label for="payroll_access_key">Access key</label>
            <input type="password" id="payroll_access_key" name="payroll_access_key"
                   placeholder="Enter key" autocomplete="off" required<?php echo $payroll_gate_step === 'code' ? '' : ' autofocus'; ?>>
            <button type="submit" class="pg-btn"><span class="mi mi-lock_open"></span> Unlock</button>
        </form>

        <?php if ($payroll_gate['two_fa'] && $payroll_gate_step !== 'code'): ?>
        <div class="pg-or">or</div>
        <form method="POST" onsubmit="return this.dataset.busy !== '1' && (this.dataset.busy = '1');">
            <input type="hidden" name="payroll_gate_action" value="send_code">
            <button type="submit" class="pg-btn ghost"><span class="mi mi-sms"></span> Send a code by SMS &amp; email</button>
        </form>
        <?php endif; ?>

        <div class="pg-note">
            <span class="mi mi-schedule"></span>
            <span>Access stays unlocked for one hour after you enter the key or the code.</span>
        </div>
    </div>

    <script>
        var first = document.querySelector('input[autofocus]');
        if (first) { first.focus(); }
        document.querySelectorAll('form').forEach(function (f) {
            f.addEventListener('submit', function () {
                var btn = f.querySelector('.pg-btn');
                if (btn && !btn.classList.contains('ghost')) {
                    btn.innerHTML = '<span class="mi mi-hourglass_empty"></span> Checking';
                }
            });
        });
    </script>
</body>
</html>
<?php
exit;
