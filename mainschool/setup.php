<?php
/**
 * First-run setup wizard for a new school.
 *
 * Reachable until config/install.lock exists. Creates the full schema from
 * install/schema.sql, seeds reference data (permissions, grade scale, fee
 * component types), the school profile, the academic calendar and the first
 * administrator account.
 */

session_start();
require_once __DIR__ . '/includes/installer.php';

$installed = installer_is_installed();
$step = max(1, min(6, (int)($_GET['step'] ?? 1)));
$errors = [];
$notice = '';
$done = false;

$cfg = null;
$dbError = '';
$dbState = null;

try {
    require_once __DIR__ . '/config/env.php';
    $cfg = [
        'host' => Env::get('DB_HOST', '127.0.0.1'),
        'port' => Env::get('DB_PORT', '5432'),
        'name' => Env::get('DB_NAME', 'sms1'),
        'user' => Env::get('DB_USER', 'admin'),
        'pass' => Env::get('DB_PASS', 'admin'),
    ];
    $setupPdo = null;
    try {
        $setupPdo = installer_pdo($cfg);
    } catch (Throwable $connEx) {
        // A brand-new school starts from an empty database: create it if needed.
        if (installer_ensure_database($cfg)) {
            $setupPdo = installer_pdo($cfg);
        } else {
            throw $connEx;
        }
    }
    $dbState = installer_database_state($setupPdo);
} catch (Throwable $e) {
    $dbError = $e->getMessage();
}

// A lock copied from another school's folder must not block a fresh database.
if ($installed && $dbState !== null && $dbState['tables'] === 0) {
    $installed = false;
}

$state = $_SESSION['sms_setup'] ?? [];
if (!$installed && $_SERVER['REQUEST_METHOD'] === 'GET' && $step > 1) {
    $completed = 0;
    foreach (['school', 'academic', 'payment', 'admin', 'license'] as $section) {
        if (!empty($state[$section])) {
            $completed++;
        } else {
            break;
        }
    }
    $maxStep = min(6, $completed + 1);
    if ($step > $maxStep) {
        header('Location: setup.php?step=' . $maxStep);
        exit;
    }
}
if (!isset($_SESSION['sms_setup_csrf'])) {
    $_SESSION['sms_setup_csrf'] = bin2hex(random_bytes(16));
}
$csrf = $_SESSION['sms_setup_csrf'];

function e(?string $v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function setup_term_defaults(int $year): array
{
    return [
        ['start' => $year . '-01-05', 'end' => $year . '-04-10'],
        ['start' => $year . '-05-05', 'end' => $year . '-08-08'],
        ['start' => $year . '-09-01', 'end' => $year . '-11-28'],
    ];
}

$defaultYear = (int)date('Y');
$yearForDefaults = (int)($state['academic']['year'] ?? $defaultYear);
$termDefaults = setup_term_defaults($yearForDefaults);
for ($i = 0; $i < 3; $i++) {
    if (!empty($state['academic']['terms'][$i]['start'])) {
        $termDefaults[$i] = $state['academic']['terms'][$i];
    }
}

if (!$installed && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedStep = (int)($_POST['step'] ?? 0);
    $action = $_POST['action'] ?? '';
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) {
        $errors[] = 'Your session expired. Please submit the form again.';
        $step = $postedStep ?: 1;
    } elseif ($action === 'mark_installed' && $dbState && $dbState['has_school_settings']) {
        if (installer_write_lock(['source' => 'existing database'])) {
            header('Location: setup.php');
            exit;
        }
        $errors[] = 'Could not write config/install.lock. Check folder permissions.';
    } elseif ($action === 'install' && $postedStep === 6) {
        try {
            $doneInfo = [
                'school' => $state['school'],
                'academic' => $state['academic'],
                'admin' => $state['admin'],
            ];
            installer_run($setupPdo, $state);
            $done = true;
            $installed = true;
            unset($_SESSION['sms_setup']);
            $state = [];
            if (!installer_write_lock(['source' => 'wizard', 'db' => $cfg['name']])) {
                $notice = 'Installed, but config/install.lock could not be written. Set up the database backup now, then create an empty install.lock file in the config folder so this wizard stops appearing.';
            }
        } catch (Throwable $e) {
            $errors[] = 'Install failed: ' . $e->getMessage();
            $step = 5;
        }
    } elseif ($postedStep === 5) {
        $data = $state;
        $licenseKey = trim($_POST['license_key'] ?? '');
        if ($licenseKey === '') {
            $errors[] = 'Enter the license key issued from the SuperAdmin dashboard.';
        } else {
            require_once __DIR__ . '/config/license.php';
            $licenseSchoolName = (string)($data['school']['name'] ?? ($state['school']['name'] ?? ''));
            $licenseCheck = sms_license_validate($licenseKey, $licenseSchoolName);
            if (!$licenseCheck['valid']) {
                $errors[] = $licenseCheck['message'];
            } else {
                $data['license'] = ['key' => $licenseKey, 'expiry' => $licenseCheck['expiry']];
            }
        }

        if (!$errors) {
            $_SESSION['sms_setup'] = $data;
            header('Location: setup.php?step=6');
            exit;
        }
        $state = $data;
        $step = 5;
    } elseif ($postedStep >= 1 && $postedStep <= 4) {
        $data = $state;
        if ($postedStep === 1) {
            $name = trim($_POST['school_name'] ?? '');
            $email = trim($_POST['school_email'] ?? '');
            if (strlen($name) < 2) {
                $errors[] = 'Enter the school name.';
            }
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'The school email address is not valid.';
            }
            $data['school'] = [
                'name' => $name,
                'motto' => trim($_POST['school_motto'] ?? ''),
                'email' => $email,
                'phone' => trim($_POST['school_phone'] ?? ''),
                'address' => trim($_POST['school_address'] ?? ''),
                'website' => trim($_POST['school_website'] ?? ''),
            ];
        } elseif ($postedStep === 2) {
            $year = trim($_POST['year'] ?? '');
            $currentTerm = (int)($_POST['current_term'] ?? 1);
            if (!preg_match('/^\d{4}$/', $year) || (int)$year < 2000 || (int)$year > 2100) {
                $errors[] = 'Enter a valid four-digit academic year.';
            }
            if ($currentTerm < 1 || $currentTerm > 3) {
                $errors[] = 'Select the current term.';
            }
            $terms = [];
            for ($i = 1; $i <= 3; $i++) {
                $start = trim($_POST["t{$i}s"] ?? '');
                $end = trim($_POST["t{$i}e"] ?? '');
                $startOk = DateTime::createFromFormat('Y-m-d', $start);
                $endOk = DateTime::createFromFormat('Y-m-d', $end);
                if (!$startOk || !$endOk) {
                    $errors[] = "Term {$i} dates are invalid.";
                } elseif ($start >= $end) {
                    $errors[] = "Term {$i} must end after it starts.";
                }
                $terms[] = ['start' => $start, 'end' => $end];
            }
            $data['academic'] = [
                'year' => $year,
                'current_term' => $currentTerm,
                'currency' => $data['payment']['currency'] ?? 'KES',
                'terms' => $terms,
            ];
        } elseif ($postedStep === 3) {
            $currency = strtoupper(trim($_POST['currency'] ?? 'KES'));
            if (!in_array($currency, ['KES', 'UGX', 'TZS', 'USD', 'EUR', 'GBP', 'RWF', 'NGN', 'ZAR'], true)) {
                $currency = 'KES';
            }
            $paybill = trim($_POST['paybill'] ?? '');
            $till = trim($_POST['till'] ?? '');
            if ($paybill !== '' && !preg_match('/^\d{4,10}$/', $paybill)) {
                $errors[] = 'The M-Pesa paybill should be 4 to 10 digits.';
            }
            if ($till !== '' && !preg_match('/^\d{4,10}$/', $till)) {
                $errors[] = 'The M-Pesa till number should be 4 to 10 digits.';
            }
            $data['payment'] = [
                'currency' => $currency,
                'paybill' => $paybill,
                'account' => trim($_POST['account'] ?? ''),
                'till' => $till,
                'instructions' => trim($_POST['instructions'] ?? ''),
                'bank_name' => trim($_POST['bank_name'] ?? ''),
                'bank_account_number' => trim($_POST['bank_account_number'] ?? ''),
                'bank_account_name' => trim($_POST['bank_account_name'] ?? ''),
                'bank_branch' => trim($_POST['bank_branch'] ?? ''),
                'bank_swift_code' => trim($_POST['bank_swift_code'] ?? ''),
                'bank_instructions' => trim($_POST['bank_instructions'] ?? ''),
            ];
            $data['academic']['currency'] = $currency;
        } elseif ($postedStep === 4) {
            $username = trim($_POST['admin_username'] ?? '');
            $email = trim($_POST['admin_email'] ?? '');
            $password = (string)($_POST['admin_password'] ?? '');
            $confirm = (string)($_POST['admin_password2'] ?? '');
            $fullName = trim($_POST['admin_name'] ?? '');
            if ($fullName === '') {
                $errors[] = 'Enter the administrator full name.';
            }
            if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) {
                $errors[] = 'Username must be 3 to 50 characters (letters, numbers, dot, dash, underscore).';
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Enter a valid administrator email.';
            }
            if (strlen($password) < 8) {
                $errors[] = 'Password must be at least 8 characters.';
            } elseif ($password !== $confirm) {
                $errors[] = 'The two passwords do not match.';
            }
            $data['admin'] = [
                'full_name' => $fullName,
                'username' => $username,
                'email' => $email,
                'password' => $password,
            ];
        }

        if (!$errors) {
            $_SESSION['sms_setup'] = $data;
            header('Location: setup.php?step=' . min(6, $postedStep + 1));
            exit;
        }
        $state = $data;
        $step = $postedStep;
        $yearForDefaults = (int)($state['academic']['year'] ?? $defaultYear);
        $termDefaults = setup_term_defaults($yearForDefaults);
        for ($i = 0; $i < 3; $i++) {
            if (!empty($state['academic']['terms'][$i]['start'])) {
                $termDefaults[$i] = $state['academic']['terms'][$i];
            }
        }
    }
}

$school = $state['school'] ?? ['name' => '', 'motto' => '', 'email' => '', 'phone' => '', 'address' => '', 'website' => ''];
$academic = $state['academic'] ?? ['year' => (string)$defaultYear, 'current_term' => 1, 'currency' => 'KES'];
$payment = $state['payment'] ?? ['currency' => 'KES', 'paybill' => '', 'account' => '', 'till' => '', 'instructions' => '', 'bank_name' => '', 'bank_account_number' => '', 'bank_account_name' => '', 'bank_branch' => '', 'bank_swift_code' => '', 'bank_instructions' => ''];
$admin = $state['admin'] ?? ['full_name' => '', 'username' => '', 'email' => '', 'password' => ''];
$license = $state['license'] ?? ['key' => '', 'expiry' => ''];

$canInstall = !$installed && $cfg !== null && $dbState !== null && $dbState['tables'] === 0;
$markExisting = !$installed && $dbState !== null && $dbState['tables'] > 0 && $dbState['has_school_settings'] && $dbError === '';
$tableCount = installer_table_count();

$stepLabels = [1 => 'School', 2 => 'Academic calendar', 3 => 'Payments', 4 => 'Administrator', 5 => 'License', 6 => 'Install'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Setup - School Management System</title>
    <link href="assets/css/icons.css?v=3" rel="stylesheet">
    <style>
        :root {
            --bg: #f4f4f4;
            --surface: #ffffff;
            --surface-2: #f7f7f7;
            --border: #dedede;
            --border-strong: #111111;
            --text: #111111;
            --text-2: #4a4a4a;
            --muted: #7c7c7c;
            --ok: #111111;
            --err: #b3261e;
            --radius: 10px;
        }
        @media (prefers-color-scheme: dark) {
            :root {
                --bg: #111111;
                --surface: #1a1a1a;
                --surface-2: #202020;
                --border: #333333;
                --border-strong: #f2f2f2;
                --text: #f2f2f2;
                --text-2: #c6c6c6;
                --muted: #8e8e8e;
                --ok: #f2f2f2;
                --err: #ff8a80;
            }
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            padding: 32px 16px;
            background: var(--bg);
            color: var(--text);
            font-family: 'Segoe UI', 'Segoe UI Variable', system-ui, -apple-system, BlinkMacSystemFont, 'Inter', Roboto, 'Helvetica Neue', Arial, sans-serif;
            display: flex;
            justify-content: center;
            align-items: flex-start;
        }
        .wrap { width: 100%; max-width: 680px; }
        .brand {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 18px;
        }
        .brand-icon {
            width: 34px;
            height: 34px;
            border-radius: 9px;
            background: var(--text);
            color: var(--surface);
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .brand-icon .mi { font-size: 20px; }
        .brand-name { font-size: 14px; font-weight: 600; letter-spacing: .2px; }
        .brand-sub { font-size: 11.5px; color: var(--muted); margin-top: 1px; }
        .steps {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            margin-bottom: 14px;
        }
        .step-chip {
            display: flex;
            align-items: center;
            gap: 6px;
            padding: 5px 10px;
            font-size: 11px;
            color: var(--muted);
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 999px;
        }
        .step-chip.current { color: var(--text); border-color: var(--border-strong); font-weight: 600; }
        .step-chip.done { color: var(--text); }
        .step-num { font-weight: 700; }
        .card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            padding: 22px;
        }
        h1 { margin: 0 0 4px; font-size: 18px; font-weight: 600; }
        .lead { margin: 0 0 18px; font-size: 12.5px; color: var(--muted); line-height: 1.5; }
        .field { margin-bottom: 14px; }
        .field label {
            display: block;
            margin-bottom: 5px;
            font-size: 10.5px;
            font-weight: 600;
            letter-spacing: .5px;
            text-transform: uppercase;
            color: var(--muted);
        }
        .field input, .field select, .field textarea {
            width: 100%;
            height: 38px;
            padding: 0 11px;
            font-family: inherit;
            font-size: 13px;
            color: var(--text);
            background: var(--surface-2);
            border: 1px solid var(--border);
            border-radius: 7px;
        }
        .field textarea { height: auto; min-height: 64px; padding: 9px 11px; resize: vertical; line-height: 1.45; }
        .field input:focus, .field select:focus, .field textarea:focus {
            outline: none;
            border-color: var(--border-strong);
            box-shadow: 0 0 0 2px rgba(128, 128, 128, .18);
        }
        .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 0 14px; }
        .hint { margin: 4px 0 0; font-size: 11px; color: var(--muted); line-height: 1.45; }
        .actions { display: flex; gap: 8px; margin-top: 20px; justify-content: flex-end; }
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            height: 36px;
            padding: 0 16px;
            font-family: inherit;
            font-size: 12.5px;
            font-weight: 500;
            border-radius: 7px;
            border: 1px solid var(--border-strong);
            cursor: pointer;
            text-decoration: none;
        }
        .btn .mi { font-size: 17px; }
        .btn.primary { background: var(--text); color: var(--surface); }
        .btn.ghost { background: transparent; color: var(--text); }
        .btn.ghost:hover { background: var(--surface-2); }
        .alert {
            padding: 10px 12px;
            margin-bottom: 14px;
            font-size: 12.5px;
            line-height: 1.5;
            border: 1px solid var(--border);
            border-left: 3px solid var(--err);
            border-radius: 7px;
            background: var(--surface-2);
            color: var(--text);
        }
        .alert.ok { border-left-color: var(--ok); }
        .db-line { display: flex; align-items: center; gap: 6px; font-size: 11.5px; color: var(--muted); margin-bottom: 16px; }
        .db-line .dot { width: 7px; height: 7px; border-radius: 50%; background: var(--err); }
        .db-line .dot.ok { background: var(--ok); }
        .summary { border: 1px solid var(--border); border-radius: 8px; overflow: hidden; margin-bottom: 16px; }
        .summary-row { display: flex; justify-content: space-between; gap: 12px; padding: 9px 12px; font-size: 12.5px; border-bottom: 1px solid var(--border); }
        .summary-row:last-child { border-bottom: none; }
        .summary-row span:first-child { color: var(--muted); font-size: 11px; text-transform: uppercase; letter-spacing: .4px; padding-top: 1px; }
        .summary-row span:last-child { text-align: right; font-weight: 500; }
        .check-list { margin: 0 0 16px; padding: 0; list-style: none; }
        .check-list li { display: flex; gap: 8px; align-items: flex-start; font-size: 12.5px; color: var(--text-2); padding: 4px 0; }
        .check-list .mi { font-size: 16px; color: var(--muted); }
        .success-mark {
            width: 54px; height: 54px; border-radius: 50%;
            background: var(--text); color: var(--surface);
            display: flex; align-items: center; justify-content: center;
            margin-bottom: 16px;
        }
        .success-mark .mi { font-size: 28px; }
        @media (max-width: 520px) {
            .grid-2 { grid-template-columns: 1fr; }
            .card { padding: 18px 14px; }
        }
    </style>
</head>
<body>
<div class="wrap">
    <div class="brand">
        <div class="brand-icon"><span class="mi mi-school"></span></div>
        <div>
            <div class="brand-name">School Management System</div>
            <div class="brand-sub">First-run setup</div>
        </div>
    </div>

<?php if ($installed && !$done): ?>
    <div class="card">
        <h1>Already installed</h1>
        <p class="lead">This system has already been set up on this server. The installer is locked to protect school data.</p>
        <div class="actions">
            <a class="btn primary" href="admin_login.php">Go to login</a>
        </div>
    </div>
<?php elseif ($done): ?>
    <div class="card">
        <div class="success-mark"><span class="mi mi-check"></span></div>
        <h1>Setup complete</h1>
        <?php if ($notice !== ''): ?>
            <div class="alert"><?php echo e($notice); ?></div>
        <?php endif; ?>
        <p class="lead">
            <?php echo e($doneInfo['school']['name'] ?: 'Your school'); ?> is ready. The database was created with
            <?php echo (int)$tableCount; ?> tables, the default permission set, the CBC grade scale, fee component types,
            the <?php echo e($doneInfo['academic']['year']); ?> academic calendar and your administrator account.
        </p>
        <ul class="check-list">
            <li><span class="mi mi-check"></span><span>Sign in with username <strong><?php echo e($doneInfo['admin']['username']); ?></strong></span></li>
            <li><span class="mi mi-info"></span><span>The dashboard asks for a license activation key until activation is completed.</span></li>
            <li><span class="mi mi-info"></span><span>Next steps inside the app: classes, subjects, teachers, fee structure, then students.</span></li>
        </ul>
        <div class="actions">
            <a class="btn ghost" href="activate_school.php">Activate license</a>
            <a class="btn primary" href="admin_login.php">Go to login</a>
        </div>
    </div>
<?php elseif ($cfg === null): ?>
    <div class="card">
        <h1>Configuration needed</h1>
        <p class="lead">The installer could not read the database configuration from <code>.env</code>.</p>
        <div class="alert"><?php echo e($dbError); ?></div>
        <p class="hint">
            Create a <code>.env</code> file in the <code>sms</code> folder (copy the sample values) with at least
            DB_HOST, DB_PORT, DB_NAME, DB_USER and DB_PASS, then reload this page.
        </p>
    </div>
<?php elseif ($dbState !== null && !$dbError && $dbState['tables'] > 0 && !$dbState['has_school_settings']): ?>
    <div class="card">
        <h1>Database not empty</h1>
        <p class="lead">This database already contains <?php echo (int)$dbState['tables']; ?> tables, but it is not a recognised school database. Setup was stopped so nothing is overwritten.</p>
        <p class="hint">Point <code>DB_NAME</code> in <code>.env</code> at a new, empty PostgreSQL database and reload.</p>
        <div class="actions"><a class="btn ghost" href="setup.php">Reload</a></div>
    </div>
<?php elseif ($markExisting): ?>
    <div class="card">
        <h1>Existing installation detected</h1>
        <p class="lead">The configured database already has a school profile, so this copy has been used before. Mark it as installed to skip the wizard.</p>
        <div class="summary">
            <div class="summary-row"><span>Database</span><span><?php echo e($cfg['name']); ?> @ <?php echo e($cfg['host']); ?>:<?php echo e($cfg['port']); ?></span></div>
            <div class="summary-row"><span>Tables</span><span><?php echo (int)$dbState['tables']; ?></span></div>
        </div>
        <form method="post">
            <input type="hidden" name="csrf" value="<?php echo e($csrf); ?>">
            <input type="hidden" name="step" value="1">
            <input type="hidden" name="action" value="mark_installed">
            <div class="actions"><button class="btn primary" type="submit">Mark as installed</button></div>
        </form>
    </div>
<?php elseif (!$canInstall): ?>
    <div class="card">
        <h1>Database connection problem</h1>
        <p class="lead">The installer could not connect to the configured database.</p>
        <div class="alert"><?php echo e($dbError); ?></div>
        <p class="hint">
            Check that PostgreSQL is running, the database exists (for example <code>createdb sms_schoolname</code>)
            and that the credentials in <code>.env</code> are correct.
        </p>
    </div>
<?php else: ?>
    <div class="steps">
        <?php foreach ($stepLabels as $n => $label): ?>
            <div class="step-chip <?php echo $n === $step ? 'current' : ($n < $step ? 'done' : ''); ?>">
                <span class="step-num"><?php echo $n; ?></span><?php echo e($label); ?>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="card">
        <div class="db-line">
            <span class="dot ok"></span>
            Connected to <?php echo e($cfg['name']); ?> @ <?php echo e($cfg['host']); ?>:<?php echo e($cfg['port']); ?> &middot; <?php echo (int)$tableCount; ?> tables will be created
        </div>

        <?php foreach ($errors as $error): ?>
            <div class="alert"><?php echo e($error); ?></div>
        <?php endforeach; ?>
        <?php if ($notice !== ''): ?>
            <div class="alert ok"><?php echo e($notice); ?></div>
        <?php endif; ?>

        <?php if ($step === 1): ?>
            <h1>School details</h1>
            <p class="lead">These appear on receipts, report cards and the portal.</p>
            <form method="post">
                <input type="hidden" name="csrf" value="<?php echo e($csrf); ?>">
                <input type="hidden" name="step" value="1">
                <div class="field">
                    <label for="school_name">School name</label>
                    <input id="school_name" name="school_name" value="<?php echo e($school['name']); ?>" required maxlength="150">
                </div>
                <div class="field">
                    <label for="school_motto">Motto</label>
                    <input id="school_motto" name="school_motto" value="<?php echo e($school['motto']); ?>" maxlength="150">
                </div>
                <div class="grid-2">
                    <div class="field">
                        <label for="school_email">Email</label>
                        <input id="school_email" name="school_email" type="email" value="<?php echo e($school['email']); ?>">
                    </div>
                    <div class="field">
                        <label for="school_phone">Phone</label>
                        <input id="school_phone" name="school_phone" value="<?php echo e($school['phone']); ?>" maxlength="40">
                    </div>
                </div>
                <div class="field">
                    <label for="school_address">Address</label>
                    <input id="school_address" name="school_address" value="<?php echo e($school['address']); ?>" maxlength="200">
                </div>
                <div class="field">
                    <label for="school_website">Website</label>
                    <input id="school_website" name="school_website" value="<?php echo e($school['website']); ?>" maxlength="150">
                </div>
                <div class="actions"><button class="btn primary" type="submit">Continue</button></div>
            </form>

        <?php elseif ($step === 2): ?>
            <h1>Academic calendar</h1>
            <p class="lead">Creates the current academic year and its three terms. Adjust the dates to your term calendar.</p>
            <form method="post">
                <input type="hidden" name="csrf" value="<?php echo e($csrf); ?>">
                <input type="hidden" name="step" value="2">
                <div class="grid-2">
                    <div class="field">
                        <label for="year">Academic year</label>
                        <input id="year" name="year" value="<?php echo e($academic['year']); ?>" pattern="\d{4}" maxlength="4" required>
                    </div>
                    <div class="field">
                        <label for="current_term">Current term</label>
                        <select id="current_term" name="current_term">
                            <?php for ($t = 1; $t <= 3; $t++): ?>
                                <option value="<?php echo $t; ?>" <?php echo (int)$academic['current_term'] === $t ? 'selected' : ''; ?>>Term <?php echo $t; ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>
                </div>
                <?php for ($i = 1; $i <= 3; $i++): ?>
                    <div class="grid-2">
                        <div class="field">
                            <label for="t<?php echo $i; ?>s">Term <?php echo $i; ?> starts</label>
                            <input id="t<?php echo $i; ?>s" name="t<?php echo $i; ?>s" type="date" value="<?php echo e($termDefaults[$i - 1]['start']); ?>" required>
                        </div>
                        <div class="field">
                            <label for="t<?php echo $i; ?>e">Term <?php echo $i; ?> ends</label>
                            <input id="t<?php echo $i; ?>e" name="t<?php echo $i; ?>e" type="date" value="<?php echo e($termDefaults[$i - 1]['end']); ?>" required>
                        </div>
                    </div>
                <?php endfor; ?>
                <div class="actions">
                    <a class="btn ghost" href="setup.php?step=1">Back</a>
                    <button class="btn primary" type="submit">Continue</button>
                </div>
            </form>

        <?php elseif ($step === 3): ?>
            <h1>Payments</h1>
            <p class="lead">Fee payment details shown to parents. All fields are optional and can be edited later in School Settings.</p>
            <form method="post">
                <input type="hidden" name="csrf" value="<?php echo e($csrf); ?>">
                <input type="hidden" name="step" value="3">
                <div class="grid-2">
                    <div class="field">
                        <label for="currency">Currency</label>
                        <select id="currency" name="currency">
                            <?php foreach (['KES', 'UGX', 'TZS', 'USD', 'EUR', 'GBP', 'RWF', 'NGN', 'ZAR'] as $cur): ?>
                                <option value="<?php echo $cur; ?>" <?php echo $payment['currency'] === $cur ? 'selected' : ''; ?>><?php echo $cur; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label for="paybill">M-Pesa paybill</label>
                        <input id="paybill" name="paybill" value="<?php echo e($payment['paybill']); ?>" inputmode="numeric" maxlength="10">
                    </div>
                </div>
                <div class="grid-2">
                    <div class="field">
                        <label for="account">Paybill account</label>
                        <input id="account" name="account" value="<?php echo e($payment['account']); ?>" maxlength="40">
                    </div>
                    <div class="field">
                        <label for="till">M-Pesa till number</label>
                        <input id="till" name="till" value="<?php echo e($payment['till']); ?>" inputmode="numeric" maxlength="10">
                    </div>
                </div>
                <div class="field">
                    <label for="instructions">Payment instructions</label>
                    <textarea id="instructions" name="instructions" maxlength="400"><?php echo e($payment['instructions']); ?></textarea>
                </div>
                <div class="grid-2">
                    <div class="field">
                        <label for="bank_name">Bank name</label>
                        <input id="bank_name" name="bank_name" value="<?php echo e($payment['bank_name']); ?>" maxlength="100">
                    </div>
                    <div class="field">
                        <label for="bank_branch">Bank branch</label>
                        <input id="bank_branch" name="bank_branch" value="<?php echo e($payment['bank_branch']); ?>" maxlength="100">
                    </div>
                </div>
                <div class="grid-2">
                    <div class="field">
                        <label for="bank_account_name">Account name</label>
                        <input id="bank_account_name" name="bank_account_name" value="<?php echo e($payment['bank_account_name']); ?>" maxlength="100">
                    </div>
                    <div class="field">
                        <label for="bank_account_number">Account number</label>
                        <input id="bank_account_number" name="bank_account_number" value="<?php echo e($payment['bank_account_number']); ?>" maxlength="40">
                    </div>
                </div>
                <div class="field">
                    <label for="bank_instructions">Bank instructions</label>
                    <textarea id="bank_instructions" name="bank_instructions" maxlength="400"><?php echo e($payment['bank_instructions']); ?></textarea>
                </div>
                <div class="actions">
                    <a class="btn ghost" href="setup.php?step=2">Back</a>
                    <button class="btn primary" type="submit">Continue</button>
                </div>
            </form>

        <?php elseif ($step === 4): ?>
            <h1>Administrator account</h1>
            <p class="lead">This account has full access. You can add teachers and other staff after signing in.</p>
            <form method="post" autocomplete="off">
                <input type="hidden" name="csrf" value="<?php echo e($csrf); ?>">
                <input type="hidden" name="step" value="4">
                <div class="field">
                    <label for="admin_name">Full name</label>
                    <input id="admin_name" name="admin_name" value="<?php echo e($admin['full_name']); ?>" required maxlength="120">
                </div>
                <div class="grid-2">
                    <div class="field">
                        <label for="admin_username">Username</label>
                        <input id="admin_username" name="admin_username" value="<?php echo e($admin['username']); ?>" required maxlength="50" autocapitalize="none" spellcheck="false">
                    </div>
                    <div class="field">
                        <label for="admin_email">Email</label>
                        <input id="admin_email" name="admin_email" type="email" value="<?php echo e($admin['email']); ?>" required>
                    </div>
                </div>
                <div class="grid-2">
                    <div class="field">
                        <label for="admin_password">Password</label>
                        <input id="admin_password" name="admin_password" type="password" minlength="8" required autocomplete="new-password">
                    </div>
                    <div class="field">
                        <label for="admin_password2">Confirm password</label>
                        <input id="admin_password2" name="admin_password2" type="password" minlength="8" required autocomplete="new-password">
                    </div>
                </div>
                <p class="hint">Minimum 8 characters. This password is stored hashed.</p>
                <div class="actions">
                    <a class="btn ghost" href="setup.php?step=3">Back</a>
                    <button class="btn primary" type="submit">Continue</button>
                </div>
            </form>

        <?php elseif ($step === 5): ?>
            <h1>License key</h1>
            <p class="lead">Enter the license key generated for this school in the SuperAdmin dashboard. The key is checked offline and is bound to the school name.</p>
            <form method="post" autocomplete="off">
                <input type="hidden" name="csrf" value="<?php echo e($csrf); ?>">
                <input type="hidden" name="step" value="5">
                <div class="field">
                    <label for="license_key">License key</label>
                    <input id="license_key" name="license_key" value="<?php echo e($license['key']); ?>" placeholder="XXXXX-XXXXX-XXXXX-XXXXX" spellcheck="false" autocomplete="off" required>
                </div>
                <p class="hint">Bound to <strong><?php echo e($school['name'] !== '' ? $school['name'] : 'the school name'); ?></strong>. Keys are issued per school and cannot be shared.</p>
                <div class="actions">
                    <a class="btn ghost" href="setup.php?step=4">Back</a>
                    <button class="btn primary" type="submit">Continue</button>
                </div>
            </form>

        <?php else: ?>
            <h1>Ready to install</h1>
            <p class="lead">Review the summary, then create the database structure and seed data.</p>
            <div class="summary">
                <div class="summary-row"><span>School</span><span><?php echo e($school['name']); ?></span></div>
                <div class="summary-row"><span>Academic year</span><span><?php echo e($academic['year']); ?> &middot; Term <?php echo (int)$academic['current_term']; ?></span></div>
                <div class="summary-row"><span>Currency</span><span><?php echo e($payment['currency']); ?></span></div>
                <div class="summary-row"><span>M-Pesa</span><span><?php echo e($payment['paybill'] !== '' ? 'Paybill ' . $payment['paybill'] : ($payment['till'] !== '' ? 'Till ' . $payment['till'] : 'Not set')); ?></span></div>
                <div class="summary-row"><span>Administrator</span><span><?php echo e($admin['username']); ?> &middot; <?php echo e($admin['email']); ?></span></div>
                <div class="summary-row"><span>License</span><span><?php echo $license['expiry'] !== '' ? 'Valid until ' . e(date('M d, Y', strtotime($license['expiry']))) : 'Not provided'; ?></span></div>
                <div class="summary-row"><span>Database</span><span><?php echo e($cfg['name']); ?> @ <?php echo e($cfg['host']); ?></span></div>
            </div>
            <ul class="check-list">
                <li><span class="mi mi-check"></span><span><?php echo (int)$tableCount; ?> tables (students, parents, staff, finance, exams, reports)</span></li>
                <li><span class="mi mi-check"></span><span>Permission set, CBC grade scale and fee component types</span></li>
                <li><span class="mi mi-check"></span><span>Academic year and three terms</span></li>
                <li><span class="mi mi-check"></span><span>First administrator account</span></li>
            </ul>
            <p class="hint">No existing data is changed. This database is empty; the install runs in a single transaction.</p>
            <form method="post">
                <input type="hidden" name="csrf" value="<?php echo e($csrf); ?>">
                <input type="hidden" name="step" value="6">
                <input type="hidden" name="action" value="install">
                <div class="actions">
                    <a class="btn ghost" href="setup.php?step=5">Back</a>
                    <button class="btn primary" type="submit"><span class="mi mi-bolt"></span>Install now</button>
                </div>
            </form>
        <?php endif; ?>
    </div>
<?php endif; ?>
</div>
</body>
</html>
