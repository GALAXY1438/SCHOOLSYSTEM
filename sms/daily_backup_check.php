<?php
/**
 * Daily Backup Check & SMS Reminder
 * ──────────────────────────────────
 * Triggered two ways:
 *   1. Automatically on every admin dashboard page-load (silently, once per day)
 *   2. Via Windows Task Scheduler / cron:
 *      php C:\xampp\htdocs\schoolmanagementsystem\sms\daily_backup_check.php
 *
 * What it does:
 *   a) Creates an in-app notification reminding the admin to back up
 *   b) If SMS is enabled and current time >= configured time, sends a morning SMS
 *   c) Records both actions so they only happen ONCE per calendar day
 */

$is_cli = (php_sapi_name() === 'cli');

if (!$is_cli) {
    // When called from a web page, don't produce visible output
    ob_start();

    // Web requests only need the daily checks once per hour per session;
    // dashboard reloads must not re-run the schema/notification work.
    if (session_status() === PHP_SESSION_ACTIVE
        && ($_SESSION['daily_backup_check_hour'] ?? '') === date('Y-m-d H')) {
        ob_end_clean();
        return;
    }
    $_SESSION['daily_backup_check_hour'] = date('Y-m-d H');
}

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/sms_credit_functions.php';

function daily_log($msg) {
    global $is_cli;
    if ($is_cli) echo $msg . PHP_EOL;
}

try {
    $db      = (new Database())->connect();
    $today   = date('Y-m-d');
    $now_hms = date('H:i:s');

    // ── Ensure columns exist (once per calendar day, not on every load) ──────
    $schema_stamp = __DIR__ . '/uploads/.backup_schema_checked';
    $schema_ok = $is_cli || (is_file($schema_stamp) && trim((string)@file_get_contents($schema_stamp)) === $today);
    if (!$schema_ok) {
        $cols = [
            "ALTER TABLE school_settings ADD COLUMN IF NOT EXISTS backup_sms_enabled    SMALLINT    NOT NULL DEFAULT 0",
            "ALTER TABLE school_settings ADD COLUMN IF NOT EXISTS backup_sms_phone       VARCHAR(20) NOT NULL DEFAULT ''",
            "ALTER TABLE school_settings ADD COLUMN IF NOT EXISTS backup_sms_time        TIME        NOT NULL DEFAULT '07:00:00'",
            "ALTER TABLE school_settings ADD COLUMN IF NOT EXISTS last_backup_date       DATE                 DEFAULT NULL",
            "ALTER TABLE school_settings ADD COLUMN IF NOT EXISTS last_backup_sms_date   DATE                 DEFAULT NULL",
            "ALTER TABLE school_settings ADD COLUMN IF NOT EXISTS backup_reminder_shown  DATE                 DEFAULT NULL",
        ];
        foreach ($cols as $sql) { try { $db->exec($sql); } catch (PDOException $ig) {} }
        if (!$is_cli) { @file_put_contents($schema_stamp, $today); }
    }

    // ── Load settings ────────────────────────────────────────────────────────
    $st  = $db->query("SELECT * FROM school_settings WHERE id = 1");
    $cfg = $st->fetch(PDO::FETCH_ASSOC);
    if (!$cfg) { daily_log("No school_settings row found."); exit(1); }

    $last_backup      = $cfg['last_backup_date']      ?? null;
    $last_sms         = $cfg['last_backup_sms_date']  ?? null;
    $last_notif       = $cfg['backup_reminder_shown'] ?? null;
    $sms_enabled      = (int)($cfg['backup_sms_enabled'] ?? 0);
    $sms_phone        = $cfg['backup_sms_phone']  ?? '';
    $sms_time         = $cfg['backup_sms_time']   ?? '07:00:00';
    $backed_up_today  = ($last_backup === $today);

    // ── (a) In-app notification (once per day, only if not backed up today) ──
    if ($last_notif !== $today && !$backed_up_today) {
        try {
            // Get all super_admin user IDs
            $admins = $db->query("SELECT id FROM users WHERE role = 'super_admin' AND status = 'active'")->fetchAll(PDO::FETCH_COLUMN);

            $title   = '⚠️ Daily Backup Reminder';
            $message = "Today is {$today}. No backup has been created yet today. "
                     . "Please visit Backup Settings and create a backup to protect your data.";

            foreach ($admins as $uid) {
                // Avoid duplicate notification for same day
                $exists = $db->prepare("
                    SELECT id FROM notifications
                    WHERE user_id = ? AND title = ? AND DATE(created_at) = ?
                    LIMIT 1
                ");
                $exists->execute([$uid, $title, $today]);
                if ($exists->fetch()) continue;

                $db->prepare("
                    INSERT INTO notifications (user_id, title, message, type, is_read, created_at)
                    VALUES (?, ?, ?, 'warning', 0, NOW())
                ")->execute([$uid, $title, $message]);
            }

            $db->prepare("UPDATE school_settings SET backup_reminder_shown = ? WHERE id = 1")->execute([$today]);
            daily_log("✅ In-app backup reminder notification created for " . count($admins) . " admin(s).");
        } catch (Exception $e) {
            daily_log("In-app notification error: " . $e->getMessage());
        }
    } else {
        daily_log("In-app notification already sent today or backup already done.");
    }

    // ── (b) Morning SMS (once per day, only if enabled and time reached) ─────
    if ($sms_enabled && !empty($sms_phone) && $last_sms !== $today && $now_hms >= $sms_time) {
        try {
            require_once __DIR__ . '/includes/sms_wrapper.php';

            $stmt = $db->prepare("SELECT * FROM api_settings WHERE api_type = 'sms' LIMIT 1");
            $stmt->execute();
            $api = $stmt->fetch(PDO::FETCH_ASSOC);

            $own_mode = $api ? (sms_delivery_mode($api) === 'own') : false;
            if ($own_mode) {
                $own_key = $_SESSION['own_sms_api_key'] ?? ($api['own_api_key'] ?? '');
                if ($own_key === '') {
                    throw new Exception("Your own SMS provider is not configured.");
                }
            } elseif (!$api || empty($api['api_key'])) {
                throw new Exception("SMS API not configured.");
            } else {
                $balance = getSchoolSMSBalance($db);
                if ($balance <= 0) {
                    throw new Exception("Insufficient SMS credits (balance: {$balance}).");
                }
            }

            $school_name = $cfg['school_name'] ?? 'School';
            $sms_msg = "Good morning! This is your daily backup reminder for {$school_name}. "
                     . "Today is " . date('d M Y') . ". "
                     . ($backed_up_today
                        ? "✅ A backup was already created today."
                        : "⚠️ No backup yet today — please back up your data now.");

            $result = sendSingleSMSWithBalance($db, null, $sms_phone, $sms_msg);

            if (!empty($result['success'])) {
                $db->prepare("UPDATE school_settings SET last_backup_sms_date = ? WHERE id = 1")->execute([$today]);

                // Log it
                $db->prepare("
                    INSERT INTO sms_logs (recipient_type, recipients_count, message, status, cost, sent_at)
                    VALUES ('admin_backup_reminder', 1, ?, 'sent', 1, NOW())
                ")->execute([$sms_msg]);

                daily_log("✅ Backup reminder SMS sent to {$sms_phone}."
                    . ($own_mode ? " Sent via the school's own provider." : " Credits remaining: " . getSchoolSMSBalance($db)));
            } else {
                throw new Exception($result['error'] ?? 'Unknown SMS error');
            }
        } catch (Exception $e) {
            daily_log("SMS error: " . $e->getMessage());
        }
    } else {
        if (!$sms_enabled)               daily_log("SMS reminders disabled.");
        elseif (empty($sms_phone))        daily_log("No phone number configured.");
        elseif ($last_sms === $today)     daily_log("Backup reminder SMS already sent today.");
        elseif ($now_hms < $sms_time)     daily_log("Not yet time to send ({$now_hms} < {$sms_time}).");
    }

} catch (Exception $e) {
    daily_log("Fatal error: " . $e->getMessage());
}

if (!$is_cli) {
    ob_end_clean();
}
?>
