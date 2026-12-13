<?php
/**
 * Migration: Add backup notification settings columns to school_settings
 * Run ONCE via browser, then delete this file.
 */
require_once 'config/database.php';
$db = (new Database())->connect();

$columns = [
    "ALTER TABLE school_settings ADD COLUMN IF NOT EXISTS backup_sms_enabled    SMALLINT    NOT NULL DEFAULT 0",
    "ALTER TABLE school_settings ADD COLUMN IF NOT EXISTS backup_sms_phone       VARCHAR(20) NOT NULL DEFAULT ''",
    "ALTER TABLE school_settings ADD COLUMN IF NOT EXISTS backup_sms_time        TIME        NOT NULL DEFAULT '07:00:00'",
    "ALTER TABLE school_settings ADD COLUMN IF NOT EXISTS last_backup_date       DATE                 DEFAULT NULL",
    "ALTER TABLE school_settings ADD COLUMN IF NOT EXISTS last_backup_sms_date   DATE                 DEFAULT NULL",
    "ALTER TABLE school_settings ADD COLUMN IF NOT EXISTS backup_reminder_shown  DATE                 DEFAULT NULL",
];

echo "<h2>Backup Settings Migration</h2>";
foreach ($columns as $sql) {
    try {
        $db->exec($sql);
        preg_match('/ADD COLUMN IF NOT EXISTS (\w+)/', $sql, $m);
        echo "✅ Column <code>{$m[1]}</code> OK<br>";
    } catch (PDOException $e) {
        echo "⚠️ " . htmlspecialchars($e->getMessage()) . "<br>";
    }
}
echo "<br><strong>Done. <a href='backup_settings.php'>Go to Backup Settings</a> — then delete this file.</strong>";
?>
