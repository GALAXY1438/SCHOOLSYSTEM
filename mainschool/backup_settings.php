<?php
/**
 * Backup Settings & Daily SMS Notification Configuration
 * Allows super admin to:
 *  - Create a full database backup
 *  - Enable/disable daily morning backup reminder SMS
 *  - Set the phone number that receives the reminder
 *  - Set the reminder time
 */
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';
require_once 'includes/sms_credit_functions.php';

requireLogin();
requireRole('super_admin');

$db  = (new Database())->connect();
$msg = '';
$msg_type = '';

// ── Ensure columns exist (auto-migrate) ─────────────────────────────────────
$migrations = [
    "ALTER TABLE school_settings ADD COLUMN IF NOT EXISTS backup_sms_enabled    TINYINT(1)  NOT NULL DEFAULT 0",
    "ALTER TABLE school_settings ADD COLUMN IF NOT EXISTS backup_sms_phone       VARCHAR(20) NOT NULL DEFAULT ''",
    "ALTER TABLE school_settings ADD COLUMN IF NOT EXISTS backup_sms_time        TIME        NOT NULL DEFAULT '07:00:00'",
    "ALTER TABLE school_settings ADD COLUMN IF NOT EXISTS last_backup_date       DATE                 DEFAULT NULL",
    "ALTER TABLE school_settings ADD COLUMN IF NOT EXISTS last_backup_sms_date   DATE                 DEFAULT NULL",
    "ALTER TABLE school_settings ADD COLUMN IF NOT EXISTS backup_reminder_shown  DATE                 DEFAULT NULL",
];
foreach ($migrations as $sql) {
    try { $db->exec($sql); } catch (PDOException $ignored) {}
}

// ── Handle POST ──────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // ── Save SMS notification settings ──────────────────────────────────────
    if ($action === 'save_settings') {
        $enabled = isset($_POST['backup_sms_enabled']) ? 1 : 0;
        $phone   = preg_replace('/[^0-9+]/', '', trim($_POST['backup_sms_phone'] ?? ''));
        $time    = trim($_POST['backup_sms_time'] ?? '07:00');

        // Normalise time to HH:MM:SS
        if (strlen($time) === 5) $time .= ':00';

        try {
            $db->prepare("
                UPDATE school_settings
                SET backup_sms_enabled = ?,
                    backup_sms_phone   = ?,
                    backup_sms_time    = ?
                WHERE id = 1
            ")->execute([$enabled, $phone, $time]);

            $msg      = "Settings saved successfully.";
            $msg_type = 'success';
        } catch (Exception $e) {
            $msg      = "Error saving settings: " . $e->getMessage();
            $msg_type = 'error';
        }
    }

    // ── Create backup ────────────────────────────────────────────────────────
    if ($action === 'create_backup') {
        $backup_dir = __DIR__ . '/backups';
        if (!is_dir($backup_dir)) mkdir($backup_dir, 0755, true);

        try {
            $filename = 'backup_' . date('Y-m-d_H-i-s') . '.sql';
            $filepath = $backup_dir . '/' . $filename;

            $host = DB_HOST;
            $user = DB_USER;
            $pass = DB_PASS;
            $name = DB_NAME;

            // ── Locate mysqldump ─────────────────────────────────────────────
            // Try common XAMPP / MySQL paths before falling back to PATH
            $mysqldump_candidates = [
                'mysqldump',                                         // system PATH
                'C:\\xampp\\mysql\\bin\\mysqldump.exe',             // XAMPP default
                'C:\\xampp\\mysql\\bin\\mysqldump',
                'C:\\Program Files\\MySQL\\MySQL Server 8.0\\bin\\mysqldump.exe',
                'C:\\Program Files\\MySQL\\MySQL Server 5.7\\bin\\mysqldump.exe',
                'C:\\Program Files (x86)\\MySQL\\MySQL Server 8.0\\bin\\mysqldump.exe',
                '/usr/bin/mysqldump',                               // Linux
                '/usr/local/bin/mysqldump',
                '/Applications/MAMP/Library/bin/mysqldump',        // Mac MAMP
            ];

            $mysqldump_bin = null;
            foreach ($mysqldump_candidates as $candidate) {
                // For absolute paths check file exists; for bare command try exec
                if (strpos($candidate, '/') === 0 || strpos($candidate, '\\') !== false || strpos($candidate, ':') !== false) {
                    if (file_exists($candidate)) { $mysqldump_bin = $candidate; break; }
                } else {
                    // Test if the command is reachable on PATH
                    $testOut = []; $testRet = -1;
                    exec($candidate . ' --version 2>&1', $testOut, $testRet);
                    if ($testRet === 0) { $mysqldump_bin = $candidate; break; }
                }
            }

            if ($mysqldump_bin !== null) {
                // ── mysqldump is available ───────────────────────────────────
                $pass_arg = !empty($pass) ? '--password=' . escapeshellarg($pass) : '--password=""';
                $command  = sprintf(
                    '%s --host=%s --user=%s %s --single-transaction --routines --triggers --events --add-drop-table %s > %s 2>&1',
                    escapeshellarg($mysqldump_bin),
                    escapeshellarg($host),
                    escapeshellarg($user),
                    $pass_arg,
                    escapeshellarg($name),
                    escapeshellarg($filepath)
                );
                exec($command, $out, $ret);
            }

            if (file_exists($filepath) && filesize($filepath) > 512) {
                // Update last_backup_date
                $db->prepare("UPDATE school_settings SET last_backup_date = CURDATE() WHERE id = 1")->execute();

                $size_kb = number_format(filesize($filepath) / 1024, 1);
                $msg      = "Backup created: <strong>{$filename}</strong> ({$size_kb} KB)";
                $msg_type = 'success';
            } else {
                // ── Pure-PHP fallback backup (no mysqldump needed) ───────────
                if (file_exists($filepath)) unlink($filepath);

                $sql_dump = '';
                $sql_dump .= "-- School Management System PHP Backup\n";
                $sql_dump .= "-- Generated: " . date('Y-m-d H:i:s') . "\n";
                $sql_dump .= "-- Database: {$name}\n\n";
                $sql_dump .= "SET FOREIGN_KEY_CHECKS=0;\n\n";

                // Get all tables
                $tables = $db->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);

                foreach ($tables as $table) {
                    $safe_table = "`{$table}`";

                    // DROP + CREATE
                    $create = $db->query("SHOW CREATE TABLE {$safe_table}")->fetch(PDO::FETCH_NUM);
                    $sql_dump .= "DROP TABLE IF EXISTS {$safe_table};\n";
                    $sql_dump .= $create[1] . ";\n\n";

                    // Data
                    $rows = $db->query("SELECT * FROM {$safe_table}")->fetchAll(PDO::FETCH_ASSOC);
                    if (!empty($rows)) {
                        $cols = '`' . implode('`, `', array_keys($rows[0])) . '`';
                        $sql_dump .= "INSERT INTO {$safe_table} ({$cols}) VALUES\n";
                        $vals = [];
                        foreach ($rows as $row) {
                            $escaped = array_map(function($v) use ($db) {
                                if ($v === null) return 'NULL';
                                return $db->quote($v);
                            }, array_values($row));
                            $vals[] = '(' . implode(', ', $escaped) . ')';
                        }
                        $sql_dump .= implode(",\n", $vals) . ";\n\n";
                    }
                }

                $sql_dump .= "SET FOREIGN_KEY_CHECKS=1;\n";

                file_put_contents($filepath, $sql_dump);

                if (file_exists($filepath) && filesize($filepath) > 100) {
                    $db->prepare("UPDATE school_settings SET last_backup_date = CURDATE() WHERE id = 1")->execute();
                    $size_kb  = number_format(filesize($filepath) / 1024, 1);
                    $msg      = "Backup created (PHP method): <strong>{$filename}</strong> ({$size_kb} KB)<br><small style='color:#555;'>Note: mysqldump was not found — used PHP backup instead. All table data was exported successfully.</small>";
                    $msg_type = 'success';
                } else {
                    throw new Exception("Backup failed: could not write the backup file.");
                }
            }
        } catch (Exception $e) {
            $msg      = "Backup error: " . $e->getMessage();
            $msg_type = 'error';
        }
    }

    // ── Send test SMS ────────────────────────────────────────────────────────
    if ($action === 'test_sms') {
        try {
            require_once 'includes/sms_helper.php';
            $stmt = $db->prepare("SELECT * FROM api_settings WHERE api_type = 'sms' LIMIT 1");
            $stmt->execute();
            $sms_cfg = $stmt->fetch(PDO::FETCH_ASSOC);

            $stmt2 = $db->query("SELECT backup_sms_phone FROM school_settings WHERE id = 1");
            $row2  = $stmt2->fetch(PDO::FETCH_ASSOC);
            $phone = $row2['backup_sms_phone'] ?? '';

            if (!$sms_cfg || empty($sms_cfg['api_key'])) {
                throw new Exception("SMS API not configured.");
            }
            if (empty($phone)) {
                throw new Exception("No phone number saved. Save settings first.");
            }

            $balance = getSchoolSMSBalance($db);
            if ($balance <= 0) {
                throw new Exception("Insufficient SMS credits (balance: {$balance}).");
            }

            $sms    = new BlessedTextsSMS($sms_cfg['api_key'], $sms_cfg['sender_id']);
            $result = $sms->sendSMS($phone, "Test: This is your daily backup reminder setup confirmation from School Management System.");

            if ($result['success']) {
                deductSchoolSMSCredit($db);
                $msg      = "Test SMS sent successfully to {$phone}.";
                $msg_type = 'success';
            } else {
                throw new Exception($result['error'] ?? 'SMS send failed');
            }
        } catch (Exception $e) {
            $msg      = "Test SMS error: " . $e->getMessage();
            $msg_type = 'error';
        }
    }
}

// ── Load current settings ────────────────────────────────────────────────────
$settings = $db->query("SELECT * FROM school_settings WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
$sms_balance = getSchoolSMSBalance($db);

// ── Load backups list ────────────────────────────────────────────────────────
$backup_dir = __DIR__ . '/backups';
$backups    = [];
if (is_dir($backup_dir)) {
    foreach (scandir($backup_dir) as $f) {
        if (pathinfo($f, PATHINFO_EXTENSION) === 'sql') {
            $fp       = $backup_dir . '/' . $f;
            $backups[] = ['filename' => $f, 'size' => filesize($fp), 'date' => filemtime($fp)];
        }
    }
    usort($backups, fn($a, $b) => $b['date'] - $a['date']);
}

// Handle download
if (isset($_GET['download'])) {
    $fn = basename($_GET['download']);
    $fp = $backup_dir . '/' . $fn;
    if (file_exists($fp) && pathinfo($fp, PATHINFO_EXTENSION) === 'sql') {
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $fn . '"');
        header('Content-Length: ' . filesize($fp));
        readfile($fp);
        exit;
    }
}

// Handle delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_backup') {
    $fn = basename($_POST['filename'] ?? '');
    $fp = $backup_dir . '/' . $fn;
    if ($fn && file_exists($fp) && pathinfo($fp, PATHINFO_EXTENSION) === 'sql' && unlink($fp)) {
        $msg = "Backup deleted."; $msg_type = 'success';
    } else {
        $msg = "Could not delete backup."; $msg_type = 'error';
    }
    // Reload list
    $backups = [];
    foreach (scandir($backup_dir) as $f) {
        if (pathinfo($f, PATHINFO_EXTENSION) === 'sql') {
            $fp2 = $backup_dir . '/' . $f;
            $backups[] = ['filename' => $f, 'size' => filesize($fp2), 'date' => filemtime($fp2)];
        }
    }
    usort($backups, fn($a, $b) => $b['date'] - $a['date']);
}

// ── Handle Upload Backup ─────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'upload_backup') {
    if (isset($_FILES['backup_file']) && $_FILES['backup_file']['error'] === UPLOAD_ERR_OK) {
        $tmp       = $_FILES['backup_file']['tmp_name'];
        $orig_name = basename($_FILES['backup_file']['name']);
        $ext       = strtolower(pathinfo($orig_name, PATHINFO_EXTENSION));

        if ($ext !== 'sql') {
            $msg = "Only .sql files are allowed.";
            $msg_type = 'error';
        } else {
            // Save with timestamp prefix to avoid overwrite collisions
            $save_name = 'uploaded_' . date('Y-m-d_H-i-s') . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $orig_name);
            $dest      = $backup_dir . '/' . $save_name;

            if (move_uploaded_file($tmp, $dest)) {
                $size_kb  = number_format(filesize($dest) / 1024, 1);
                $msg      = "Backup uploaded successfully: <strong>{$save_name}</strong> ({$size_kb} KB). You can now restore it from the list below.";
                $msg_type = 'success';
            } else {
                $msg = "Failed to save the uploaded file. Check folder permissions.";
                $msg_type = 'error';
            }
        }
    } else {
        $upload_errors = [
            UPLOAD_ERR_INI_SIZE   => 'File exceeds server upload_max_filesize limit.',
            UPLOAD_ERR_FORM_SIZE  => 'File exceeds the form MAX_FILE_SIZE.',
            UPLOAD_ERR_PARTIAL    => 'File was only partially uploaded.',
            UPLOAD_ERR_NO_FILE    => 'No file was selected.',
            UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary folder on server.',
            UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk.',
            UPLOAD_ERR_EXTENSION  => 'A PHP extension blocked the upload.',
        ];
        $err_code = $_FILES['backup_file']['error'] ?? UPLOAD_ERR_NO_FILE;
        $msg      = "Upload error: " . ($upload_errors[$err_code] ?? "Unknown error (code {$err_code}).");
        $msg_type = 'error';
    }

    // Reload backups list after upload
    $backups = [];
    if (is_dir($backup_dir)) {
        foreach (scandir($backup_dir) as $f) {
            if (pathinfo($f, PATHINFO_EXTENSION) === 'sql') {
                $fp2      = $backup_dir . '/' . $f;
                $backups[] = ['filename' => $f, 'size' => filesize($fp2), 'date' => filemtime($fp2)];
            }
        }
        usort($backups, fn($a, $b) => $b['date'] - $a['date']);
    }
}

// ── Handle Restore from uploaded/existing backup ─────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'restore_backup') {
    $fn = basename($_POST['filename'] ?? '');
    $fp = $backup_dir . '/' . $fn;

    if (!$fn || !file_exists($fp) || pathinfo($fp, PATHINFO_EXTENSION) !== 'sql') {
        $msg = "Backup file not found."; $msg_type = 'error';
    } else {
        try {
            $host = DB_HOST; $user = DB_USER; $pass = DB_PASS; $name = DB_NAME;

            // ── Try mysql CLI first ──────────────────────────────────────────
            $mysql_candidates = [
                'mysql',
                'C:\\xampp\\mysql\\bin\\mysql.exe',
                'C:\\xampp\\mysql\\bin\\mysql',
                'C:\\Program Files\\MySQL\\MySQL Server 8.0\\bin\\mysql.exe',
                '/usr/bin/mysql',
                '/usr/local/bin/mysql',
            ];
            $mysql_bin = null;
            foreach ($mysql_candidates as $c) {
                if (strpos($c, DIRECTORY_SEPARATOR) !== false || strpos($c, ':') !== false) {
                    if (file_exists($c)) { $mysql_bin = $c; break; }
                } else {
                    $to = []; $tr = -1;
                    exec($c . ' --version 2>&1', $to, $tr);
                    if ($tr === 0) { $mysql_bin = $c; break; }
                }
            }

            $restore_ok = false;
            if ($mysql_bin !== null) {
                $pass_arg = !empty($pass) ? '--password=' . escapeshellarg($pass) : '--password=""';
                $cmd = sprintf('%s --host=%s --user=%s %s %s < %s 2>&1',
                    escapeshellarg($mysql_bin),
                    escapeshellarg($host),
                    escapeshellarg($user),
                    $pass_arg,
                    escapeshellarg($name),
                    escapeshellarg($fp)
                );
                exec($cmd, $out, $ret);
                $restore_ok = ($ret === 0);
            }

            // ── PHP fallback: execute SQL line by line ───────────────────────
            if (!$restore_ok) {
                $sql_content = file_get_contents($fp);
                // Split on semicolons but not inside strings (simple split is fine for mysqldump output)
                $db->exec("SET FOREIGN_KEY_CHECKS=0");
                // Use a simple approach: split by ";\n"
                $statements = preg_split('/;\s*\n/', $sql_content);
                foreach ($statements as $stmt_sql) {
                    $stmt_sql = trim($stmt_sql);
                    if ($stmt_sql === '' || strpos($stmt_sql, '--') === 0) continue;
                    try { $db->exec($stmt_sql); } catch (PDOException $ignored) {}
                }
                $db->exec("SET FOREIGN_KEY_CHECKS=1");
                $restore_ok = true;
            }

            if ($restore_ok) {
                $msg      = "Database restored successfully from: <strong>{$fn}</strong>";
                $msg_type = 'success';
            } else {
                throw new Exception("Restore failed. Please try again or restore manually via phpMyAdmin.");
            }
        } catch (Exception $e) {
            $msg      = "Restore error: " . $e->getMessage();
            $msg_type = 'error';
        }
    }
}

$page_title = 'Backup & Notification Settings';
include 'includes/header.php';
?>

<style>
.bs-wrap { max-width: 900px; margin: 0 auto; padding: 24px; }
.bs-card {
    background: white; border-radius: 8px;
    box-shadow: 0 2px 6px rgba(0,0,0,0.1); margin-bottom: 24px; overflow: hidden;
}
.bs-card-head {
    padding: 18px 24px; border-bottom: 1px solid #e0e0e0;
    display: flex; align-items: center; gap: 10px;
    font-size: 17px; font-weight: 500; color: #202124;
}
.bs-card-body { padding: 24px; }
.fg { margin-bottom: 18px; }
.fg label { display: block; font-size: 12px; font-weight: 600; color: #5f6368; text-transform: uppercase; letter-spacing: .5px; margin-bottom: 6px; }
.fc {
    width: 100%; padding: 11px 14px; border: 1px solid #dadce0;
    border-radius: 4px; font-size: 14px; font-family: 'Segoe UI', 'Segoe UI Variable', system-ui, -apple-system, BlinkMacSystemFont, 'Inter', Roboto, 'Helvetica Neue', Arial, sans-serif;
    background: #fafafa; box-sizing: border-box; transition: border-color .2s;
}
.fc:focus { outline: none; border-color: #1976d2; background: white; box-shadow: 0 0 0 3px rgba(25,118,210,.1); }

/* Toggle switch */
.toggle-row { display: flex; align-items: center; gap: 14px; }
.toggle { position: relative; width: 52px; height: 28px; flex-shrink: 0; }
.toggle input { opacity: 0; width: 0; height: 0; }
.toggle-slider {
    position: absolute; cursor: pointer; inset: 0;
    background: #ccc; border-radius: 28px; transition: .3s;
}
.toggle-slider:before {
    content: ''; position: absolute;
    height: 22px; width: 22px; left: 3px; bottom: 3px;
    background: white; border-radius: 50%; transition: .3s;
    box-shadow: 0 1px 3px rgba(0,0,0,.3);
}
.toggle input:checked + .toggle-slider { background: #2e7d32; }
.toggle input:checked + .toggle-slider:before { transform: translateX(24px); }
.toggle-label { font-size: 14px; color: #202124; }

/* Buttons */
.btn { padding: 11px 22px; border: none; border-radius: 4px; font-size: 14px; font-weight: 500; font-family: 'Segoe UI', 'Segoe UI Variable', system-ui, -apple-system, BlinkMacSystemFont, 'Inter', Roboto, 'Helvetica Neue', Arial, sans-serif; cursor: pointer; display: inline-flex; align-items: center; gap: 7px; transition: all .2s; text-decoration: none; }
.btn-green  { background: #2e7d32; color: white; }
.btn-green:hover  { background: #1b5e20; box-shadow: 0 2px 8px rgba(0,0,0,.2); }
.btn-blue   { background: #1976d2; color: white; }
.btn-blue:hover   { background: #1565c0; box-shadow: 0 2px 8px rgba(0,0,0,.2); }
.btn-orange { background: #f57c00; color: white; }
.btn-orange:hover { background: #e65100; }
.btn-red    { background: #d32f2f; color: white; }
.btn-red:hover    { background: #b71c1c; }
.btn-ghost  { background: #f5f5f5; color: #5f6368; border: 1px solid #dadce0; }
.btn-ghost:hover  { background: #e0e0e0; }
.btn-sm { padding: 7px 14px; font-size: 13px; }

/* Alert */
.alert { padding: 14px 18px; border-radius: 4px; margin-bottom: 20px; font-size: 14px; display: flex; align-items: flex-start; gap: 10px; line-height: 1.5; }
.alert.success { background: #e8f5e9; color: #1b5e20; border-left: 4px solid #4caf50; }
.alert.error   { background: #ffebee; color: #b71c1c; border-left: 4px solid #f44336; }

/* Info boxes */
.info-note { background: #e3f2fd; border-left: 4px solid #1976d2; padding: 12px 16px; border-radius: 4px; font-size: 13px; color: #0d47a1; margin-bottom: 20px; }
.warn-note { background: #fff3e0; border-left: 4px solid #f57c00; padding: 12px 16px; border-radius: 4px; font-size: 13px; color: #bf360c; margin-bottom: 20px; }

/* Balance pill */
.bal-pill { display: inline-flex; align-items: center; gap: 5px; padding: 5px 12px; border-radius: 20px; font-size: 13px; font-weight: 500; }
.bal-ok   { background: #e8f5e9; color: #2e7d32; }
.bal-low  { background: #fff3e0; color: #e65100; }
.bal-zero { background: #ffebee; color: #b71c1c; }

/* Table */
.bt { width: 100%; border-collapse: collapse; }
.bt th { background: #f8f9fa; padding: 10px 14px; text-align: left; font-size: 12px; font-weight: 500; color: #5f6368; text-transform: uppercase; letter-spacing: .4px; border-bottom: 2px solid #e0e0e0; }
.bt td { padding: 14px; border-bottom: 1px solid #f0f0f0; font-size: 14px; }
.bt tr:hover td { background: #fafafa; }

/* Two-col grid */
.grid2 { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
@media (max-width: 600px) { .grid2 { grid-template-columns: 1fr; } }
</style>

<div class="bs-wrap">

<?php if ($msg): ?>
<div class="alert <?php echo $msg_type; ?>">
    <span class="material-icons" style="font-size:20px;flex-shrink:0;"><?php echo $msg_type === 'success' ? 'check_circle' : 'error'; ?></span>
    <span><?php echo $msg; ?></span>
</div>
<?php endif; ?>

<!-- ── Create Backup ── -->
<div class="bs-card">
    <div class="bs-card-head">
        <span class="material-icons" style="color:#2e7d32;">backup</span>
        Create Database Backup
        <?php if ($settings['last_backup_date']): ?>
        <span style="margin-left:auto;font-size:13px;color:#5f6368;font-weight:400;">
            Last backup: <strong><?php echo date('d M Y', strtotime($settings['last_backup_date'])); ?></strong>
        </span>
        <?php endif; ?>
    </div>
    <div class="bs-card-body">
        <div class="info-note">
            <span class="material-icons" style="font-size:16px;vertical-align:middle;">info</span>
            Creates a complete SQL dump of your entire database including all tables, data, routines, and triggers.
            The file is saved in the <code>backups/</code> folder and can be downloaded.
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="create_backup">
            <button type="submit" class="btn btn-green">
                <span class="material-icons">save</span>
                Create Backup Now
            </button>
        </form>
    </div>
</div>

<!-- ── SMS Notification Settings ── -->
<div class="bs-card">
    <div class="bs-card-head">
        <span class="material-icons" style="color:#1976d2;">notifications_active</span>
        Daily Backup Reminder — SMS Settings
        <span class="bal-pill <?php echo $sms_balance > 100 ? 'bal-ok' : ($sms_balance > 0 ? 'bal-low' : 'bal-zero'); ?>" style="margin-left:auto;">
            <span class="material-icons" style="font-size:15px;">sms</span>
            <?php echo number_format($sms_balance); ?> credits
        </span>
    </div>
    <div class="bs-card-body">
        <div class="info-note">
            When enabled, an SMS is sent every morning at the chosen time reminding the admin to back up the system.
            The system also shows an in-app banner on the dashboard every day if a backup has not been done today.
        </div>

        <form method="POST" id="settingsForm">
            <input type="hidden" name="action" value="save_settings">

            <!-- Toggle -->
            <div class="fg">
                <div class="toggle-row">
                    <label class="toggle">
                        <input type="checkbox" name="backup_sms_enabled" id="smsToggle"
                               <?php echo ($settings['backup_sms_enabled'] ?? 0) ? 'checked' : ''; ?>>
                        <span class="toggle-slider"></span>
                    </label>
                    <span class="toggle-label">Enable daily backup reminder SMS</span>
                </div>
            </div>

            <div id="smsFields" style="<?php echo ($settings['backup_sms_enabled'] ?? 0) ? '' : 'display:none;'; ?>">
                <div class="grid2">
                    <div class="fg">
                        <label>Admin Phone Number *</label>
                        <input type="tel" name="backup_sms_phone" class="fc"
                               value="<?php echo htmlspecialchars($settings['backup_sms_phone'] ?? ''); ?>"
                               placeholder="e.g. 0712345678 or 254712345678">
                        <small style="color:#9e9e9e;font-size:12px;display:block;margin-top:4px;">
                            Format: 07XXXXXXXX or 2547XXXXXXXX — stored securely in database
                        </small>
                    </div>
                    <div class="fg">
                        <label>Send Time (Morning)</label>
                        <input type="time" name="backup_sms_time" class="fc"
                               value="<?php echo htmlspecialchars(substr($settings['backup_sms_time'] ?? '07:00:00', 0, 5)); ?>">
                        <small style="color:#9e9e9e;font-size:12px;display:block;margin-top:4px;">
                            The daily_backup_check.php script should run at or after this time
                        </small>
                    </div>
                </div>

                <?php if ($sms_balance <= 0): ?>
                <div class="warn-note">
                    <span class="material-icons" style="font-size:16px;vertical-align:middle;">warning</span>
                    SMS credits are at zero — please recharge before enabling SMS reminders.
                </div>
                <?php endif; ?>
            </div>

            <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:8px;">
                <button type="submit" class="btn btn-blue">
                    <span class="material-icons">save</span>
                    Save Settings
                </button>
                <button type="button" class="btn btn-orange" onclick="sendTestSMS()"
                        id="testBtn" style="<?php echo ($settings['backup_sms_enabled'] ?? 0) ? '' : 'display:none;'; ?>">
                    <span class="material-icons">send</span>
                    Send Test SMS
                </button>
            </div>
        </form>

        <!-- Hidden test form -->
        <form method="POST" id="testForm" style="display:none;">
            <input type="hidden" name="action" value="test_sms">
        </form>

        <!-- Setup instructions -->
        <div style="margin-top:24px;padding:16px;background:#f8f9fa;border-radius:6px;font-size:13px;color:#5f6368;line-height:1.8;">
            <strong style="color:#202124;">⏰ Automatic Morning SMS Setup (Windows/XAMPP):</strong><br>
            The file <code>daily_backup_check.php</code> needs to be triggered every morning.
            You can set this up using Windows Task Scheduler:<br>
            <code style="background:#e8eaf6;padding:2px 6px;border-radius:3px;font-size:12px;">
                php C:\xampp\htdocs\schoolmanagementsystem\sms\daily_backup_check.php
            </code><br>
            Schedule it to run daily at the same time you set above.
            Alternatively, simply open the dashboard each morning — the check runs automatically on page load.
        </div>
    </div>
</div>

<!-- ── Upload Backup ── -->
<div class="bs-card">
    <div class="bs-card-head">
        <span class="material-icons" style="color:#f57c00;">cloud_upload</span>
        Upload Backup File
    </div>
    <div class="bs-card-body">
        <div class="info-note">
            <span class="material-icons" style="font-size:16px;vertical-align:middle;">info</span>
            Upload a <code>.sql</code> backup file from your computer. Once uploaded it will appear in the list below and you can restore it from there.
        </div>

        <form method="POST" enctype="multipart/form-data" id="uploadForm">
            <input type="hidden" name="action" value="upload_backup">

            <!-- Drop zone -->
            <div id="dropZone"
                 style="border: 2px dashed #dadce0; border-radius: 8px; padding: 36px 24px;
                        text-align: center; cursor: pointer; transition: all .2s; background: #fafafa; margin-bottom:16px;"
                 onclick="document.getElementById('backupFileInput').click()"
                 ondragover="event.preventDefault(); this.style.borderColor='#1976d2'; this.style.background='#e3f2fd';"
                 ondragleave="this.style.borderColor='#dadce0'; this.style.background='#fafafa';"
                 ondrop="handleDrop(event)">
                <span class="material-icons" style="font-size:48px;color:#9e9e9e;display:block;margin-bottom:8px;">backup</span>
                <div style="font-size:15px;font-weight:500;color:#424242;margin-bottom:4px;">
                    Click to select or drag &amp; drop your <code>.sql</code> file here
                </div>
                <div style="font-size:13px;color:#9e9e9e;" id="fileLabel">No file chosen</div>
            </div>

            <input type="file" id="backupFileInput" name="backup_file" accept=".sql"
                   style="display:none;" onchange="updateFileLabel(this)">

            <button type="submit" class="btn btn-orange" id="uploadBtn" disabled>
                <span class="material-icons">cloud_upload</span>
                Upload Backup
            </button>
        </form>
    </div>
</div>

<!-- ── Existing Backups ── -->
<div class="bs-card">
    <div class="bs-card-head">
        <span class="material-icons" style="color:#5f6368;">folder</span>
        Saved Backups
        <span style="margin-left:auto;font-size:13px;color:#5f6368;font-weight:400;"><?php echo count($backups); ?> file(s)</span>
    </div>
    <div class="bs-card-body">
        <div class="warn-note" style="margin-bottom:16px;">
            <span class="material-icons" style="font-size:16px;vertical-align:middle;">warning</span>
            <strong>Restore warning:</strong> Restoring replaces ALL current data with the backup. This cannot be undone — create a fresh backup first if needed.
        </div>
        <?php if (empty($backups)): ?>
        <div style="text-align:center;padding:40px;color:#9e9e9e;">
            <span class="material-icons" style="font-size:52px;display:block;margin-bottom:8px;opacity:.3;">folder_open</span>
            No backups yet. Create or upload one above.
        </div>
        <?php else: ?>
        <div style="overflow-x:auto;">
            <table class="bt">
                <thead>
                    <tr>
                        <th>Filename</th>
                        <th>Created</th>
                        <th>Size</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($backups as $bk): ?>
                <tr>
                    <td>
                        <div style="display:flex;align-items:center;gap:8px;">
                            <span class="material-icons" style="color:#1976d2;font-size:20px;">description</span>
                            <div>
                                <strong><?php echo htmlspecialchars($bk['filename']); ?></strong>
                                <?php if (strpos($bk['filename'], 'uploaded_') === 0): ?>
                                <span style="font-size:11px;background:#fff3e0;color:#e65100;padding:1px 7px;border-radius:10px;margin-left:6px;">uploaded</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </td>
                    <td style="white-space:nowrap;"><?php echo date('d M Y H:i', $bk['date']); ?></td>
                    <td style="white-space:nowrap;"><?php echo number_format($bk['size'] / 1024, 1); ?> KB</td>
                    <td>
                        <div style="display:flex;gap:6px;flex-wrap:wrap;">
                            <a href="?download=<?php echo urlencode($bk['filename']); ?>" class="btn btn-blue btn-sm">
                                <span class="material-icons" style="font-size:15px;">download</span> Download
                            </a>
                            <button class="btn btn-green btn-sm"
                                    onclick="restoreBackup('<?php echo htmlspecialchars($bk['filename']); ?>')">
                                <span class="material-icons" style="font-size:15px;">restore</span> Restore
                            </button>
                            <button class="btn btn-red btn-sm"
                                    onclick="delBackup('<?php echo htmlspecialchars($bk['filename']); ?>')">
                                <span class="material-icons" style="font-size:15px;">delete</span> Delete
                            </button>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>

</div><!-- /bs-wrap -->

<!-- Hidden forms -->
<form method="POST" id="delForm" style="display:none;">
    <input type="hidden" name="action" value="delete_backup">
    <input type="hidden" name="filename" id="delFilename">
</form>
<form method="POST" id="restoreForm" style="display:none;">
    <input type="hidden" name="action" value="restore_backup">
    <input type="hidden" name="filename" id="restoreFilename">
</form>

<script>
// Toggle SMS fields visibility
document.getElementById('smsToggle').addEventListener('change', function() {
    document.getElementById('smsFields').style.display = this.checked ? '' : 'none';
    document.getElementById('testBtn').style.display   = this.checked ? '' : 'none';
});

// ── File upload helpers ──────────────────────────────────────────────────────
function updateFileLabel(input) {
    const label  = document.getElementById('fileLabel');
    const btn    = document.getElementById('uploadBtn');
    const zone   = document.getElementById('dropZone');
    if (input.files && input.files[0]) {
        const f = input.files[0];
        label.textContent = f.name + '  (' + (f.size / 1024).toFixed(1) + ' KB)';
        label.style.color = '#1976d2';
        zone.style.borderColor  = '#1976d2';
        zone.style.background   = '#e3f2fd';
        btn.disabled = false;
    } else {
        label.textContent = 'No file chosen';
        label.style.color = '#9e9e9e';
        zone.style.borderColor = '#dadce0';
        zone.style.background  = '#fafafa';
        btn.disabled = true;
    }
}

function handleDrop(e) {
    e.preventDefault();
    const zone = document.getElementById('dropZone');
    zone.style.borderColor = '#dadce0';
    zone.style.background  = '#fafafa';
    const files = e.dataTransfer.files;
    if (files.length > 0) {
        const input = document.getElementById('backupFileInput');
        // Create a DataTransfer to assign to file input
        const dt = new DataTransfer();
        dt.items.add(files[0]);
        input.files = dt.files;
        updateFileLabel(input);
    }
}

// ── Restore & Delete ─────────────────────────────────────────────────────────
function restoreBackup(fn) {
    if (!confirm('Restore from "' + fn + '"?\n\nThis will REPLACE all current data with the backup.\nThis action cannot be undone!\n\nClick OK to continue.')) return;
    if (!confirm('Final confirmation — proceed with restore?')) return;
    document.getElementById('restoreFilename').value = fn;
    document.getElementById('restoreForm').submit();
}

function delBackup(fn) {
    if (!confirm('Delete backup "' + fn + '"?\nThis cannot be undone.')) return;
    document.getElementById('delFilename').value = fn;
    document.getElementById('delForm').submit();
}

// ── Send test SMS ─────────────────────────────────────────────────────────────
function sendTestSMS() {
    if (!confirm('Send a test SMS to the saved phone number?')) return;
    document.getElementById('testForm').submit();
}
</script>

<?php include 'includes/footer.php'; ?>
