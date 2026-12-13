<?php
/**
 * Backup — full PostgreSQL dump, restore, uploads and daily reminder SMS.
 */
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';
require_once 'includes/sms_credit_functions.php';

requireLogin();
requireRole('super_admin');

$db         = (new Database())->connect();
$backup_dir = __DIR__ . '/backups';
if (!is_dir($backup_dir)) {
    @mkdir($backup_dir, 0755, true);
}

$msg = '';
$msg_type = '';
if (!empty($_SESSION['backup_flash'])) {
    $msg      = $_SESSION['backup_flash']['msg'];
    $msg_type = $_SESSION['backup_flash']['type'];
    unset($_SESSION['backup_flash']);
}

// ── Ensure columns exist (PostgreSQL types) — once per day ──────────────────
$schema_stamp = __DIR__ . '/uploads/.backup_schema_checked';
if (!(is_file($schema_stamp) && trim((string)@file_get_contents($schema_stamp)) === date('Y-m-d'))) {
    foreach ([
        "ALTER TABLE school_settings ADD COLUMN IF NOT EXISTS backup_sms_enabled SMALLINT NOT NULL DEFAULT 0",
        "ALTER TABLE school_settings ADD COLUMN IF NOT EXISTS backup_sms_phone VARCHAR(20) NOT NULL DEFAULT ''",
        "ALTER TABLE school_settings ADD COLUMN IF NOT EXISTS backup_sms_time TIME NOT NULL DEFAULT '07:00:00'",
        "ALTER TABLE school_settings ADD COLUMN IF NOT EXISTS last_backup_date DATE DEFAULT NULL",
        "ALTER TABLE school_settings ADD COLUMN IF NOT EXISTS last_backup_sms_date DATE DEFAULT NULL",
        "ALTER TABLE school_settings ADD COLUMN IF NOT EXISTS backup_reminder_shown DATE DEFAULT NULL",
    ] as $sql) {
        try { $db->exec($sql); } catch (PDOException $ignored) {}
    }
    @file_put_contents($schema_stamp, date('Y-m-d'));
}

// ── PostgreSQL client tool lookup ────────────────────────────────────────────
function find_pg_tool(string $tool): ?string
{
    $candidates = [];
    if (PHP_OS_FAMILY === 'Windows') {
        foreach ([19, 18, 17, 16, 15, 14, 13, 12] as $v) {
            $candidates[] = "C:\\Program Files\\PostgreSQL\\{$v}\\bin\\{$tool}.exe";
        }
        $candidates[] = "C:\\xampp\\postgresql\\bin\\{$tool}.exe";
    } else {
        $candidates = [
            '/usr/bin/' . $tool,
            '/usr/local/bin/' . $tool,
            '/opt/homebrew/bin/' . $tool,
            '/Applications/Postgres.app/Contents/Versions/latest/bin/' . $tool,
        ];
    }
    foreach ($candidates as $candidate) {
        if (is_file($candidate)) return $candidate;
    }

    $finder = PHP_OS_FAMILY === 'Windows'
        ? 'where ' . escapeshellarg($tool) . ' 2>NUL'
        : 'command -v ' . escapeshellarg($tool) . ' 2>/dev/null';
    $out = [];
    $ret = 1;
    @exec($finder, $out, $ret);
    if ($ret === 0 && !empty($out[0])) {
        $path = trim($out[0]);
        if (is_file($path)) return $path;
    }
    return null;
}

function run_pg_tool(array $command, string $password): array
{
    putenv('PGPASSWORD=' . $password);
    putenv('PGCONNECT_TIMEOUT=15');
    putenv('PGCLIENTENCODING=UTF8');

    $proc = @proc_open(
        $command,
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes
    );
    if (!is_resource($proc)) {
        putenv('PGPASSWORD'); putenv('PGCONNECT_TIMEOUT'); putenv('PGCLIENTENCODING');
        return [1, '', 'Could not start ' . basename((string) $command[0]) . '.'];
    }

    fclose($pipes[0]);
    $stdout = (string) stream_get_contents($pipes[1]);
    $stderr = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($proc);

    putenv('PGPASSWORD'); putenv('PGCONNECT_TIMEOUT'); putenv('PGCLIENTENCODING');
    return [$code, $stdout, $stderr];
}

function pg_error_text(string $stderr, int $code): string
{
    $text = preg_replace('/\s+/', ' ', trim($stderr));
    if ($text === '') $text = 'pg tool exited with code ' . $code;
    return htmlspecialchars(substr($text, 0, 300));
}

/**
 * Allowed backup file extensions. New backups use ".backup"; ".sql" is kept
 * for files created before the switch so nothing becomes inaccessible.
 */
function backup_ext_ok(string $filename): bool
{
    return in_array(strtolower((string) pathinfo($filename, PATHINFO_EXTENSION)), ['backup', 'sql'], true);
}

function list_backups(string $dir): array
{
    $backups = [];
    if (!is_dir($dir)) return $backups;
    foreach (scandir($dir) as $f) {
        if (!backup_ext_ok($f)) continue;
        $fp = $dir . '/' . $f;
        if (!is_file($fp)) continue;
        $backups[] = ['filename' => $f, 'size' => filesize($fp), 'date' => filemtime($fp)];
    }
    usort($backups, fn($a, $b) => $b['date'] - $a['date']);
    return $backups;
}

// ── POST actions ─────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // Save reminder settings
    if ($action === 'save_settings') {
        $enabled = isset($_POST['backup_sms_enabled']) ? 1 : 0;
        $phone   = preg_replace('/[^0-9+]/', '', trim($_POST['backup_sms_phone'] ?? ''));
        $time    = trim($_POST['backup_sms_time'] ?? '07:00');
        if (strlen($time) === 5) $time .= ':00';

        try {
            $db->prepare("
                UPDATE school_settings
                SET backup_sms_enabled = ?, backup_sms_phone = ?, backup_sms_time = ?
                WHERE id = 1
            ")->execute([$enabled, $phone, $time]);
            $msg = 'Reminder settings saved.';
            $msg_type = 'success';
        } catch (Exception $e) {
            $msg = 'Could not save settings: ' . htmlspecialchars($e->getMessage());
            $msg_type = 'error';
        }
    }

    // Create full PostgreSQL dump
    if ($action === 'create_backup') {
        $pg_dump = find_pg_tool('pg_dump');
        if ($pg_dump === null) {
            $msg = 'pg_dump was not found. Install the PostgreSQL client tools or add their bin folder to PATH.';
            $msg_type = 'error';
        } else {
            $filename = 'backup_' . date('Y-m-d_H-i-s') . '.backup';
            $filepath = $backup_dir . '/' . $filename;

            [$code, , $stderr] = run_pg_tool([
                $pg_dump,
                '--host=' . DB_HOST,
                '--port=' . DB_PORT,
                '--username=' . DB_USER,
                '--no-password',
                '--format=plain',
                '--clean',
                '--if-exists',
                '--no-owner',
                '--no-privileges',
                '--encoding=UTF8',
                '--file=' . $filepath,
                DB_NAME,
            ], DB_PASS);

            $ok = ($code === 0 && is_file($filepath) && filesize($filepath) > 1024);
            if ($ok) {
                $head = (string) file_get_contents($filepath, false, null, 0, 300);
                $ok = str_contains($head, 'PostgreSQL database dump');
            }

            if ($ok) {
                $db->exec("UPDATE school_settings SET last_backup_date = CURRENT_DATE WHERE id = 1");
                $size_kb = number_format(filesize($filepath) / 1024, 1);
                $msg = 'Backup created: <strong>' . htmlspecialchars($filename) . '</strong> (' . $size_kb . ' KB).';
                $msg_type = 'success';
            } else {
                if (is_file($filepath)) @unlink($filepath);
                $msg = 'Backup failed: ' . pg_error_text($stderr, $code);
                $msg_type = 'error';
            }
        }
    }

    // Delete a backup file
    if ($action === 'delete_backup') {
        $fn = basename($_POST['filename'] ?? '');
        $fp = $backup_dir . '/' . $fn;
        if ($fn !== '' && is_file($fp) && backup_ext_ok($fn) && @unlink($fp)) {
            $msg = 'Backup deleted.';
            $msg_type = 'success';
        } else {
            $msg = 'Could not delete that backup.';
            $msg_type = 'error';
        }
    }

    // Upload a .backup file
    if ($action === 'upload_backup') {
        $err = $_FILES['backup_file']['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($err === UPLOAD_ERR_OK) {
            $orig = basename($_FILES['backup_file']['name']);
            if (!backup_ext_ok($orig)) {
                $msg = 'Only .backup files are allowed.';
                $msg_type = 'error';
            } else {
                $save_name = 'uploaded_' . date('Y-m-d_H-i-s') . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $orig);
                $dest      = $backup_dir . '/' . $save_name;
                if (move_uploaded_file($_FILES['backup_file']['tmp_name'], $dest)) {
                    $msg = 'Uploaded <strong>' . htmlspecialchars($save_name) . '</strong> (' . number_format(filesize($dest) / 1024, 1) . ' KB).';
                    $msg_type = 'success';
                } else {
                    $msg = 'Upload failed. Check the backups/ folder permissions.';
                    $msg_type = 'error';
                }
            }
        } else {
            $upload_errors = [
                UPLOAD_ERR_INI_SIZE   => 'File exceeds the server upload limit.',
                UPLOAD_ERR_FORM_SIZE  => 'File exceeds the form upload limit.',
                UPLOAD_ERR_PARTIAL    => 'File was only partially uploaded.',
                UPLOAD_ERR_NO_FILE    => 'No file was selected.',
                UPLOAD_ERR_NO_TMP_DIR => 'Server temporary folder is missing.',
                UPLOAD_ERR_CANT_WRITE => 'Server could not write the file to disk.',
                UPLOAD_ERR_EXTENSION  => 'A PHP extension blocked the upload.',
            ];
            $msg = 'Upload error: ' . ($upload_errors[$err] ?? 'unknown error (' . $err . ').');
            $msg_type = 'error';
        }
    }

    // Restore a backup with psql
    if ($action === 'restore_backup') {
        $fn = basename($_POST['filename'] ?? '');
        $fp = $backup_dir . '/' . $fn;

        if ($fn === '' || !is_file($fp) || !backup_ext_ok($fn)) {
            $msg = 'Backup file not found.';
            $msg_type = 'error';
        } else {
            $psql = find_pg_tool('psql');
            if ($psql === null) {
                $msg = 'psql was not found. Install the PostgreSQL client tools or add their bin folder to PATH.';
                $msg_type = 'error';
            } else {
                [$code, , $stderr] = run_pg_tool([
                    $psql,
                    '--host=' . DB_HOST,
                    '--port=' . DB_PORT,
                    '--username=' . DB_USER,
                    '--no-password',
                    '--dbname=' . DB_NAME,
                    '--set=ON_ERROR_STOP=1',
                    '--single-transaction',
                    '--file=' . $fp,
                ], DB_PASS);

                if ($code === 0) {
                    $_SESSION['backup_flash'] = [
                        'msg'  => 'Database restored from <strong>' . htmlspecialchars($fn) . '</strong>.',
                        'type' => 'success',
                    ];
                    header('Location: backup_settings.php');
                    exit;
                }
                $msg = 'Restore failed: ' . pg_error_text($stderr, $code);
                $msg_type = 'error';
            }
        }
    }

    // Send test SMS
    if ($action === 'test_sms') {
        try {
            require_once 'includes/sms_wrapper.php';
            $stmt = $db->prepare("SELECT * FROM api_settings WHERE api_type = 'sms' LIMIT 1");
            $stmt->execute();
            $sms_cfg = $stmt->fetch(PDO::FETCH_ASSOC);

            $phone = $db->query("SELECT backup_sms_phone FROM school_settings WHERE id = 1")->fetchColumn();

            $own_mode = $sms_cfg ? (sms_delivery_mode($sms_cfg) === 'own') : false;
            if ($own_mode) {
                $own_key = $_SESSION['own_sms_api_key'] ?? ($sms_cfg['own_api_key'] ?? '');
                if ($own_key === '') throw new Exception('Your own SMS provider is not configured.');
            } elseif (!$sms_cfg || empty($sms_cfg['api_key'])) {
                throw new Exception('SMS API is not configured.');
            } elseif (getSchoolSMSBalance($db) <= 0) {
                throw new Exception('No SMS credits left.');
            }
            if (empty($phone)) throw new Exception('Save a phone number first.');

            $result = sendSingleSMSWithBalance($db, $_SESSION['user_id'] ?? null, $phone, 'Test: daily backup reminder from the School Management System.');

            if (!empty($result['success'])) {
                $msg = 'Test SMS sent to ' . htmlspecialchars($phone) . '.'
                    . ($own_mode ? ' Sent via your own provider.' : '');
                $msg_type = 'success';
            } else {
                throw new Exception($result['error'] ?? 'SMS send failed.');
            }
        } catch (Exception $e) {
            $msg = 'Test SMS error: ' . htmlspecialchars($e->getMessage());
            $msg_type = 'error';
        }
    }
}

// ── Download ─────────────────────────────────────────────────────────────────
if (isset($_GET['download'])) {
    $fn = basename($_GET['download']);
    $fp = $backup_dir . '/' . $fn;
    if (is_file($fp) && backup_ext_ok($fn)) {
        // Always hand the file out with a ".backup" name (never ".sql").
        $download_name = pathinfo($fn, PATHINFO_FILENAME) . '.backup';
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $download_name . '"');
        header('Content-Length: ' . filesize($fp));
        header('X-Content-Type-Options: nosniff');
        readfile($fp);
        exit;
    }
}

$settings    = $db->query("SELECT * FROM school_settings WHERE id = 1")->fetch(PDO::FETCH_ASSOC) ?: [];
$sms_balance = getSchoolSMSBalance($db);
$backups     = list_backups($backup_dir);

$page_title = 'Backup';
include 'includes/header.php';
?>

<style>
.bs-page { width: 100%; box-sizing: border-box; padding: 20px 24px 40px; font-family: 'Roboto', 'Segoe UI', Arial, sans-serif; color: var(--mono-text); }
.bs-head { display: flex; align-items: flex-end; justify-content: space-between; gap: 16px; flex-wrap: wrap; margin-bottom: 14px; }
.bs-head h2 { margin: 0 0 3px; font-size: 20px; font-weight: 600; color: var(--mono-text); }
.bs-head p { margin: 0; font-size: 12.5px; color: var(--mono-text-2); }
.bs-meta { font-size: 11.5px; color: var(--mono-muted); }
.bs-meta strong { color: var(--mono-text); font-weight: 600; }

.bs-panel { background: var(--mono-surface); border: 1px solid var(--mono-border); border-radius: 8px; margin-bottom: 14px; overflow: hidden; }
.bs-panel-head { display: flex; align-items: center; gap: 8px; padding: 11px 14px; border-bottom: 1px solid var(--mono-border); }
.bs-panel-head > .material-icons { font-size: 18px; color: var(--mono-text-2); }
.bs-panel-title { font-size: 13.5px; font-weight: 600; color: var(--mono-text); }
.bs-panel-head .bs-right { margin-left: auto; display: flex; align-items: center; gap: 10px; }
.bs-panel-body { padding: 14px; }
.bs-panel-body.tight { padding: 10px 14px; }

.bs-note { margin: 0 0 12px; font-size: 12px; color: var(--mono-text-2); }
.bs-note:last-child { margin-bottom: 0; }

.bs-btn { height: 30px; padding: 0 12px; display: inline-flex; align-items: center; gap: 6px; font-size: 12px; font-weight: 500; font-family: inherit; border-radius: 6px; border: 1px solid var(--mono-border-strong); background: transparent; color: var(--mono-text); cursor: pointer; text-decoration: none; white-space: nowrap; }
.bs-btn:hover { background: var(--mono-hover); }
.bs-btn.solid { background: var(--mono-solid); border-color: var(--mono-solid); color: var(--mono-on-solid); }
.bs-btn.solid:hover { opacity: .88; background: var(--mono-solid); }
.bs-btn:disabled { opacity: .45; cursor: not-allowed; }
.bs-btn .material-icons { font-size: 15px; }

.bs-table-wrap { border: 1px solid var(--mono-border); border-radius: 8px; overflow-x: auto; }
.bs-table { width: 100%; border-collapse: collapse; }
.bs-table th { padding: 8px 12px; text-align: left; font-size: 10.5px; font-weight: 600; letter-spacing: .6px; text-transform: uppercase; color: var(--mono-muted); background: var(--mono-surface-2); border-bottom: 1px solid var(--mono-border); }
.bs-table td { padding: 9px 12px; font-size: 12.5px; border-bottom: 1px solid var(--mono-border); color: var(--mono-text); }
.bs-table tr:last-child td { border-bottom: none; }
.bs-table .num { white-space: nowrap; color: var(--mono-text-2); }
.bs-file { display: flex; align-items: center; gap: 8px; min-width: 0; }
.bs-file > .material-icons { font-size: 17px; color: var(--mono-text-2); flex-shrink: 0; }
.bs-file-name { font-weight: 600; font-size: 12.5px; overflow: hidden; text-overflow: ellipsis; }
.bs-chip { display: inline-block; margin-left: 6px; padding: 1px 6px; font-size: 10px; font-weight: 500; border: 1px solid var(--mono-border); border-radius: 10px; color: var(--mono-text-2); }
.bs-actions-col { width: 104px; text-align: right; }
.bs-empty { padding: 26px 14px; text-align: center; font-size: 12.5px; color: var(--mono-muted); }

.bs-field label { display: block; margin-bottom: 5px; font-size: 10.5px; font-weight: 600; letter-spacing: .5px; text-transform: uppercase; color: var(--mono-muted); }
.bs-input { width: 100%; box-sizing: border-box; height: 32px; padding: 0 10px; font-size: 12.5px; font-family: inherit; color: var(--mono-text); background: var(--mono-bg); border: 1px solid var(--mono-border-strong); border-radius: 6px; }
.bs-input:focus { outline: none; border-color: var(--mono-text-2); box-shadow: 0 0 0 3px var(--mono-ring); }
.bs-grid { display: grid; grid-template-columns: 1fr 170px; gap: 12px; margin-bottom: 12px; }
@media (max-width: 600px) { .bs-grid { grid-template-columns: 1fr; } }

.bs-switch-row { display: flex; align-items: center; gap: 10px; margin-bottom: 12px; }
.bs-switch-row > span { font-size: 12.5px; }
.bs-switch { position: relative; width: 40px; height: 22px; flex-shrink: 0; display: inline-block; }
.bs-switch input { position: absolute; opacity: 0; width: 0; height: 0; }
.bs-switch i { position: absolute; inset: 0; background: var(--mono-border-strong); border-radius: 22px; cursor: pointer; transition: background .2s; }
.bs-switch i::before { content: ''; position: absolute; width: 16px; height: 16px; left: 3px; top: 3px; border-radius: 50%; background: var(--mono-surface); box-shadow: 0 1px 2px rgba(0,0,0,.3); transition: transform .2s; }
.bs-switch input:checked + i { background: var(--mono-solid); }
.bs-switch input:checked + i::before { transform: translateX(18px); background: var(--mono-on-solid); }

.bs-credit { display: inline-flex; align-items: center; gap: 5px; height: 24px; padding: 0 9px; border: 1px solid var(--mono-border); border-radius: 12px; font-size: 11px; color: var(--mono-text-2); }
.bs-credit .material-icons { font-size: 14px; }
.bs-form-actions { display: flex; gap: 8px; flex-wrap: wrap; }

.bs-upload { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
.bs-file-label { font-size: 12px; color: var(--mono-muted); }
.bs-file-label.has-file { color: var(--mono-text); }

.bs-alert { display: flex; align-items: flex-start; gap: 8px; padding: 10px 12px; margin-bottom: 14px; font-size: 12.5px; line-height: 1.45; background: var(--mono-surface); border: 1px solid var(--mono-border); border-left: 3px solid var(--mono-solid); border-radius: 6px; }
.bs-alert .material-icons { font-size: 18px; color: var(--mono-text); flex-shrink: 0; }

/* Actions dropdown */
.bs-page .row-actions { position: relative; display: inline-block; }
.bs-page .row-actions-btn { display: inline-flex; align-items: center; gap: 4px; height: 28px; padding: 0 10px; font-size: 12px; font-weight: 500; font-family: inherit; background: transparent; color: var(--mono-text); border: 1px solid var(--mono-border); border-radius: 6px; cursor: pointer; }
.bs-page .row-actions-btn:hover { background: var(--mono-hover); border-color: var(--mono-border-strong); }
.bs-page .row-actions-btn .material-icons { font-size: 16px; }
.bs-page .row-actions.open .row-actions-btn { background: var(--mono-solid); color: var(--mono-on-solid); border-color: var(--mono-solid); }
.bs-page .row-actions-menu { position: fixed; top: 0; left: 0; z-index: 3000; display: none; min-width: 180px; padding: 6px; background: var(--mono-surface); border: 1px solid var(--mono-border); border-radius: 8px; box-shadow: var(--mono-shadow); }
.bs-page .row-actions.open .row-actions-menu { display: block; }
.bs-page .row-action-item { display: flex; align-items: center; gap: 8px; width: 100%; padding: 7px 10px; border: none; border-radius: 6px; background: transparent; color: var(--mono-text); font-size: 12.5px; font-family: inherit; text-align: left; cursor: pointer; }
.bs-page .row-action-item .material-icons { font-size: 16px; color: var(--mono-text-2); }
.bs-page .row-action-item:hover { background: var(--mono-hover); }
.bs-page .row-action-divider { height: 1px; margin: 4px 2px; background: var(--mono-border); }
</style>

<div class="bs-page">

    <header class="bs-head">
        <div>
            <h2>Backup</h2>
            <p>Full database snapshots, restore and daily SMS reminder.</p>
        </div>
        <div class="bs-meta">
            <?php if (!empty($settings['last_backup_date'])): ?>
                Last backup: <strong><?php echo date('d M Y', strtotime($settings['last_backup_date'])); ?></strong>
            <?php else: ?>
                <strong>No backup yet</strong>
            <?php endif; ?>
        </div>
    </header>

    <?php if ($msg): ?>
    <div class="bs-alert">
        <span class="material-icons"><?php echo $msg_type === 'success' ? 'check_circle' : 'error'; ?></span>
        <span><?php echo $msg; ?></span>
    </div>
    <?php endif; ?>

    <!-- Database backup + saved files -->
    <section class="bs-panel">
        <div class="bs-panel-head">
            <span class="material-icons">backup</span>
            <span class="bs-panel-title">Database backup</span>
            <div class="bs-right">
                <form method="POST">
                    <input type="hidden" name="action" value="create_backup">
                    <button type="submit" class="bs-btn solid">
                        <span class="material-icons">save</span>
                        Create backup
                    </button>
                </form>
            </div>
        </div>
        <div class="bs-panel-body">
            <p class="bs-note">Complete PostgreSQL dump of every table and its data.</p>

            <?php if (empty($backups)): ?>
                <div class="bs-table-wrap"><div class="bs-empty">No backups yet.</div></div>
            <?php else: ?>
            <div class="bs-table-wrap">
                <table class="bs-table">
                    <thead>
                        <tr>
                            <th>File</th>
                            <th>Created</th>
                            <th>Size</th>
                            <th class="bs-actions-col">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($backups as $bk): ?>
                        <tr>
                            <td>
                                <div class="bs-file">
                                    <span class="material-icons">description</span>
                                    <span class="bs-file-name"><?php echo htmlspecialchars($bk['filename']); ?></span>
                                    <?php if (strpos($bk['filename'], 'uploaded_') === 0): ?>
                                        <span class="bs-chip">uploaded</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="num"><?php echo date('d M Y H:i', $bk['date']); ?></td>
                            <td class="num"><?php echo number_format($bk['size'] / 1024, 1); ?> KB</td>
                            <td>
                                <div class="row-actions">
                                    <button type="button" class="row-actions-btn"
                                            onclick="toggleBackupActions(this, event)"
                                            aria-haspopup="true" aria-expanded="false">
                                        <span>Actions</span>
                                        <span class="material-icons">expand_more</span>
                                    </button>
                                    <div class="row-actions-menu" role="menu">
                                        <a class="row-action-item" role="menuitem" href="?download=<?php echo urlencode($bk['filename']); ?>">
                                            <span class="material-icons">download</span>
                                            <span>Download</span>
                                        </a>
                                        <button type="button" class="row-action-item" role="menuitem" onclick="restoreBackup('<?php echo htmlspecialchars($bk['filename'], ENT_QUOTES); ?>')">
                                            <span class="material-icons">restore</span>
                                            <span>Restore</span>
                                        </button>
                                        <div class="row-action-divider"></div>
                                        <button type="button" class="row-action-item" role="menuitem" onclick="deleteBackup('<?php echo htmlspecialchars($bk['filename'], ENT_QUOTES); ?>')">
                                            <span class="material-icons">delete</span>
                                            <span>Delete</span>
                                        </button>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>

            <p class="bs-note" style="margin-top:10px;">Restore replaces all current data — use a .backup file.</p>
        </div>
    </section>

    <!-- Upload -->
    <section class="bs-panel">
        <div class="bs-panel-head">
            <span class="material-icons">cloud_upload</span>
            <span class="bs-panel-title">Upload backup</span>
        </div>
        <div class="bs-panel-body tight">
            <form method="POST" enctype="multipart/form-data" class="bs-upload" id="uploadForm">
                <input type="hidden" name="action" value="upload_backup">
                <input type="file" id="backupFileInput" name="backup_file" accept=".backup,.sql" style="display:none;" onchange="updateFileLabel(this)">
                <button type="button" class="bs-btn" onclick="document.getElementById('backupFileInput').click()">
                    <span class="material-icons">folder_open</span>
                    Choose .backup file
                </button>
                <span class="bs-file-label" id="fileLabel">No file selected</span>
                <button type="submit" class="bs-btn solid" id="uploadBtn" disabled>
                    <span class="material-icons">upload</span>
                    Upload
                </button>
            </form>
        </div>
    </section>

    <!-- Daily reminder SMS -->
    <section class="bs-panel">
        <div class="bs-panel-head">
            <span class="material-icons">notifications</span>
            <span class="bs-panel-title">Daily reminder SMS</span>
            <div class="bs-right">
                <span class="bs-credit">
                    <span class="material-icons">sms</span>
                    <?php echo number_format($sms_balance); ?> credits
                </span>
            </div>
        </div>
        <div class="bs-panel-body">
            <form method="POST" id="settingsForm">
                <input type="hidden" name="action" value="save_settings">

                <div class="bs-switch-row">
                    <label class="bs-switch">
                        <input type="checkbox" name="backup_sms_enabled" id="smsToggle"
                               <?php echo ($settings['backup_sms_enabled'] ?? 0) ? 'checked' : ''; ?>>
                        <i></i>
                    </label>
                    <span>Send one reminder message each morning</span>
                </div>

                <div id="smsFields" class="bs-grid" style="<?php echo ($settings['backup_sms_enabled'] ?? 0) ? '' : 'display:none;'; ?>">
                    <div class="bs-field">
                        <label for="backup_sms_phone">Phone number</label>
                        <input type="tel" id="backup_sms_phone" name="backup_sms_phone" class="bs-input"
                               value="<?php echo htmlspecialchars($settings['backup_sms_phone'] ?? ''); ?>"
                               placeholder="07XXXXXXXX">
                    </div>
                    <div class="bs-field">
                        <label for="backup_sms_time">Send time</label>
                        <input type="time" id="backup_sms_time" name="backup_sms_time" class="bs-input"
                               value="<?php echo htmlspecialchars(substr($settings['backup_sms_time'] ?? '07:00:00', 0, 5)); ?>">
                    </div>
                </div>

                <?php if ($sms_balance <= 0): ?>
                <p class="bs-note">No SMS credits left — recharge before enabling reminders.</p>
                <?php endif; ?>

                <div class="bs-form-actions">
                    <button type="submit" class="bs-btn solid">Save changes</button>
                    <button type="button" class="bs-btn" id="testBtn" onclick="sendTestSMS()"
                            style="<?php echo ($settings['backup_sms_enabled'] ?? 0) ? '' : 'display:none;'; ?>">
                        Send test SMS
                    </button>
                </div>
            </form>
        </div>
    </section>

</div>

<form method="POST" id="delForm" style="display:none;">
    <input type="hidden" name="action" value="delete_backup">
    <input type="hidden" name="filename" id="delFilename">
</form>
<form method="POST" id="restoreForm" style="display:none;">
    <input type="hidden" name="action" value="restore_backup">
    <input type="hidden" name="filename" id="restoreFilename">
</form>

<script>
// ── Actions dropdown ────────────────────────────────────────────────────────
function toggleBackupActions(btn, event) {
    if (event) event.stopPropagation();
    const wrap = btn.closest('.row-actions');
    if (!wrap) return;

    const wasOpen = wrap.classList.contains('open');
    closeBackupActionMenus();
    if (wasOpen) return;

    wrap.classList.add('open');
    btn.setAttribute('aria-expanded', 'true');
    positionBackupActionsMenu(wrap);
}

function positionBackupActionsMenu(wrap) {
    const btn  = wrap.querySelector('.row-actions-btn');
    const menu = wrap.querySelector('.row-actions-menu');
    if (!btn || !menu) return;

    const rect = btn.getBoundingClientRect();
    const menuWidth = menu.offsetWidth;
    const menuHeight = menu.offsetHeight;

    let left = rect.right - menuWidth;
    left = Math.max(8, Math.min(left, window.innerWidth - menuWidth - 8));

    let top = rect.bottom + 6;
    if (top + menuHeight > window.innerHeight - 8) {
        top = Math.max(8, rect.top - menuHeight - 6);
    }

    menu.style.left = left + 'px';
    menu.style.top = top + 'px';
}

function closeBackupActionMenus() {
    document.querySelectorAll('.row-actions.open').forEach(function (wrap) {
        wrap.classList.remove('open');
        const btn = wrap.querySelector('.row-actions-btn');
        if (btn) btn.setAttribute('aria-expanded', 'false');
    });
}

document.addEventListener('click', function (e) {
    if (!e.target.closest('.row-actions')) closeBackupActionMenus();
});
document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') closeBackupActionMenus();
});
window.addEventListener('scroll', closeBackupActionMenus, true);
window.addEventListener('resize', closeBackupActionMenus);

// ── Reminder toggle ─────────────────────────────────────────────────────────
document.getElementById('smsToggle').addEventListener('change', function () {
    document.getElementById('smsFields').style.display = this.checked ? '' : 'none';
    document.getElementById('testBtn').style.display   = this.checked ? '' : 'none';
});

// ── Upload ──────────────────────────────────────────────────────────────────
function updateFileLabel(input) {
    const label = document.getElementById('fileLabel');
    const btn   = document.getElementById('uploadBtn');
    if (input.files && input.files[0]) {
        label.textContent = input.files[0].name + ' (' + (input.files[0].size / 1024).toFixed(1) + ' KB)';
        label.classList.add('has-file');
        btn.disabled = false;
    } else {
        label.textContent = 'No file selected';
        label.classList.remove('has-file');
        btn.disabled = true;
    }
}

// ── Restore / Delete / Test SMS ─────────────────────────────────────────────
function restoreBackup(fn) {
    closeBackupActionMenus();
    if (!confirm('Restore "' + fn + '"?\n\nThis replaces all current data and cannot be undone.')) return;
    if (!confirm('Final confirmation — restore the database now?')) return;
    document.getElementById('restoreFilename').value = fn;
    document.getElementById('restoreForm').submit();
}

function deleteBackup(fn) {
    closeBackupActionMenus();
    if (!confirm('Delete backup "' + fn + '"?\nThis cannot be undone.')) return;
    document.getElementById('delFilename').value = fn;
    document.getElementById('delForm').submit();
}

function sendTestSMS() {
    if (!confirm('Send a test SMS to the saved phone number?')) return;
    const form = document.createElement('form');
    form.method = 'POST';
    form.innerHTML = '<input type="hidden" name="action" value="test_sms">';
    document.body.appendChild(form);
    form.submit();
}
</script>

<?php include 'includes/footer.php'; ?>
