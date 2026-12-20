<?php
/**
 * ============================================================
 * Database Migration Runner
 * ============================================================
 * Run this once on any school database after deploying updates.
 * Safe to run multiple times — all migrations are idempotent.
 *
 * URL: http://localhost/schoolmanagementsystem/sms/run_migrations.php
 * ============================================================
 */

require_once 'config/database.php';

// Simple auth: only accessible by super_admin session OR a secret GET key
// You can visit: run_migrations.php?key=migrate2026
$allowed_key = 'migrate2026';
session_start();
$is_super_admin = isset($_SESSION['role']) && $_SESSION['role'] === 'super_admin';
$has_key        = isset($_GET['key']) && $_GET['key'] === $allowed_key;

if (!$is_super_admin && !$has_key) {
    http_response_code(403);
    die('<h2 style="color:red;font-family:sans-serif;">Access denied. Add ?key=migrate2026 to the URL or log in as super admin first.</h2>');
}

try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
        DB_USER,
        DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
} catch (PDOException $e) {
    die('<h2 style="color:red;font-family:sans-serif;">Database connection failed: ' . htmlspecialchars($e->getMessage()) . '</h2>');
}

// ── Migration definitions ─────────────────────────────────────────────────────
// Each migration has: id, description, and an array of SQL statements.
// They are applied in order. Already-applied ones are skipped.
$migrations = [

    [
        'id'   => '001_sort_order_exam_subjects',
        'desc' => 'Add sort_order column to exam_subjects_new for custom subject column ordering',
        'sql'  => [
            "ALTER TABLE exam_subjects_new
             ADD COLUMN IF NOT EXISTS sort_order INT NOT NULL DEFAULT 0",

            // Back-fill: assign alphabetical order to any row that still has sort_order = 0
            // Uses a safe UPDATE with a subquery workaround for MySQL
            "UPDATE exam_subjects_new es
             JOIN (
                 SELECT t.id,
                        (@rn := IF(@prev_exam = t.exam_id, @rn + 1, 0)) AS new_order,
                        @prev_exam := t.exam_id
                 FROM (
                     SELECT es2.id, es2.exam_id
                     FROM exam_subjects_new es2
                     JOIN subjects s ON es2.subject_id = s.id
                     WHERE es2.sort_order = 0
                     ORDER BY es2.exam_id, s.subject_name
                 ) t
                 JOIN (SELECT @rn := -1, @prev_exam := 0) vars
             ) ranked ON es.id = ranked.id
             SET es.sort_order = ranked.new_order
             WHERE es.sort_order = 0",
        ],
    ],

    [
        'id'   => '002_system_settings_table',
        'desc' => 'Create system_settings table for superadmin configurable values',
        'sql'  => [
            "CREATE TABLE IF NOT EXISTS system_settings (
                id            INT AUTO_INCREMENT PRIMARY KEY,
                setting_key   VARCHAR(100) UNIQUE NOT NULL,
                setting_value TEXT,
                created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        ],
    ],

    [
        'id'   => '003_backup_sms_columns',
        'desc' => 'Add backup SMS notification columns to school_settings',
        'sql'  => [
            "ALTER TABLE school_settings ADD COLUMN IF NOT EXISTS backup_sms_enabled   TINYINT(1)  NOT NULL DEFAULT 0",
            "ALTER TABLE school_settings ADD COLUMN IF NOT EXISTS backup_sms_phone      VARCHAR(20) NOT NULL DEFAULT ''",
            "ALTER TABLE school_settings ADD COLUMN IF NOT EXISTS backup_sms_time       TIME        NOT NULL DEFAULT '07:00:00'",
            "ALTER TABLE school_settings ADD COLUMN IF NOT EXISTS last_backup_date      DATE                 DEFAULT NULL",
            "ALTER TABLE school_settings ADD COLUMN IF NOT EXISTS last_backup_sms_date  DATE                 DEFAULT NULL",
            "ALTER TABLE school_settings ADD COLUMN IF NOT EXISTS backup_reminder_shown DATE                 DEFAULT NULL",
        ],
    ],

    [
        'id'   => '004_sms_balance_column',
        'desc' => 'Add sms_balance column to school_settings for SMS credit tracking',
        'sql'  => [
            "ALTER TABLE school_settings ADD COLUMN IF NOT EXISTS sms_balance INT NOT NULL DEFAULT 3",
        ],
    ],

    [
        'id'   => '005_finance_access_config',
        'desc' => 'Ensure finance_access_enabled column exists in school_settings',
        'sql'  => [
            "ALTER TABLE school_settings ADD COLUMN IF NOT EXISTS finance_access_enabled TINYINT(1) NOT NULL DEFAULT 1",
            "ALTER TABLE school_settings ADD COLUMN IF NOT EXISTS finance_access_key     VARCHAR(100) DEFAULT 'FINANCE2026'",
        ],
    ],

    [
        'id'   => '006_add_result_column_student_exam_results',
        'desc' => 'Add result (pass/fail) column to student_exam_results_new if missing',
        'sql'  => [
            "ALTER TABLE student_exam_results_new ADD COLUMN IF NOT EXISTS result VARCHAR(10) DEFAULT NULL",
        ],
    ],

    [
        'id'   => '007_allow_null_marks_for_abs',
        'desc' => 'Allow NULL in marks/percentage columns to support ABS (absent) entries',
        'sql'  => [
            "ALTER TABLE student_exam_results_new MODIFY COLUMN marks_obtained DECIMAL(5,2) NULL DEFAULT NULL",
            "ALTER TABLE student_exam_results_new MODIFY COLUMN percentage DECIMAL(5,2) NULL DEFAULT NULL",
            "ALTER TABLE exam_positions_new MODIFY COLUMN average_percentage DECIMAL(5,2) NULL DEFAULT NULL",
            "ALTER TABLE exam_positions_new MODIFY COLUMN total_marks DECIMAL(7,2) NULL DEFAULT NULL",
        ],
    ],

];

// ── Migration tracking table ──────────────────────────────────────────────────
$pdo->exec("CREATE TABLE IF NOT EXISTS _migrations (
    id          VARCHAR(100) PRIMARY KEY,
    description TEXT,
    applied_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// ── Run migrations ────────────────────────────────────────────────────────────
$results   = [];
$applied   = 0;
$skipped   = 0;
$errors    = 0;

foreach ($migrations as $migration) {
    // Check if already applied
    $check = $pdo->prepare("SELECT id FROM _migrations WHERE id = ?");
    $check->execute([$migration['id']]);
    if ($check->fetch()) {
        $results[] = ['status' => 'skipped', 'id' => $migration['id'], 'desc' => $migration['desc'], 'note' => 'Already applied'];
        $skipped++;
        continue;
    }

    // Run each SQL statement
    $migration_ok = true;
    $error_msg    = '';
    foreach ($migration['sql'] as $sql) {
        try {
            $pdo->exec(trim($sql));
        } catch (PDOException $e) {
            // Ignore "Duplicate column" (1060) — means column already exists
            if ($e->getCode() == '42000' && str_contains($e->getMessage(), 'Duplicate column')) {
                continue;
            }
            $migration_ok = false;
            $error_msg    = $e->getMessage();
            break;
        }
    }

    if ($migration_ok) {
        $pdo->prepare("INSERT IGNORE INTO _migrations (id, description) VALUES (?, ?)")
            ->execute([$migration['id'], $migration['desc']]);
        $results[] = ['status' => 'applied', 'id' => $migration['id'], 'desc' => $migration['desc']];
        $applied++;
    } else {
        $results[] = ['status' => 'error', 'id' => $migration['id'], 'desc' => $migration['desc'], 'note' => $error_msg];
        $errors++;
    }
}

// ── Show table of subjects (so you can verify they're all there) ──────────────
$subjects_list = $pdo->query("SELECT id, subject_name, subject_code, is_active FROM subjects ORDER BY subject_name")->fetchAll(PDO::FETCH_ASSOC);
$exam_subjects_count = $pdo->query("SELECT COUNT(DISTINCT subject_id) FROM exam_subjects_new")->fetchColumn();

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Database Migration Runner</title>
    <link href="assets/css/icons.css?v=3" rel="stylesheet">
    <style>
        body { font-family: 'Segoe UI', 'Segoe UI Variable', system-ui, -apple-system, BlinkMacSystemFont, 'Inter', Roboto, 'Helvetica Neue', Arial, sans-serif; background: #f5f5f5; margin: 0; padding: 24px; color: #212121; }
        .wrap { max-width: 900px; margin: 0 auto; }
        .card { background: white; border-radius: 8px; box-shadow: 0 2px 6px rgba(0,0,0,0.1); margin-bottom: 20px; overflow: hidden; }
        .card-head { padding: 16px 20px; border-bottom: 1px solid #e0e0e0; display: flex; align-items: center; gap: 10px; font-size: 16px; font-weight: 600; color: #212121; }
        .card-body { padding: 20px; }
        .summary { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; margin-bottom: 20px; }
        .pill { border-radius: 8px; padding: 16px; text-align: center; }
        .pill-applied { background: #e8f5e9; color: #2e7d32; }
        .pill-skipped { background: #e3f2fd; color: #1565c0; }
        .pill-error   { background: #ffebee; color: #b71c1c; }
        .pill-num  { font-size: 32px; font-weight: 700; margin-bottom: 4px; }
        .pill-label{ font-size: 13px; font-weight: 500; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        th { background: #f5f5f5; padding: 10px 12px; text-align: left; font-weight: 600; border-bottom: 2px solid #e0e0e0; }
        td { padding: 10px 12px; border-bottom: 1px solid #f0f0f0; vertical-align: middle; }
        tr:hover td { background: #fafafa; }
        .badge { display: inline-flex; align-items: center; gap: 4px; padding: 3px 10px; border-radius: 12px; font-size: 11px; font-weight: 600; text-transform: uppercase; }
        .badge-applied { background: #e8f5e9; color: #2e7d32; }
        .badge-skipped { background: #e3f2fd; color: #1565c0; }
        .badge-error   { background: #ffebee; color: #b71c1c; }
        .note-error { font-size: 11px; color: #b71c1c; margin-top: 3px; font-family: monospace; }
        .info-box { background: #e3f2fd; border-left: 4px solid #1976d2; padding: 12px 16px; border-radius: 4px; font-size: 13px; color: #0d47a1; margin-bottom: 20px; }
        .btn { display: inline-flex; align-items: center; gap: 6px; padding: 9px 20px; background: #1976d2; color: white; border: none; border-radius: 4px; font-size: 13px; font-weight: 500; cursor: pointer; text-decoration: none; }
        .btn:hover { background: #1565c0; }
    </style>
</head>
<body>
<div class="wrap">

    <div style="margin-bottom:20px;">
        <h1 style="margin:0 0 4px; font-size:22px; font-weight:600;">
            <span class="mi mi-update" style="vertical-align:middle; color:#1976d2;"></span>
            Database Migration Runner
        </h1>
        <p style="margin:0; color:#757575; font-size:14px;">
            Database: <strong><?php echo htmlspecialchars(DB_NAME); ?></strong> &nbsp;·&nbsp;
            <?php echo count($migrations); ?> migrations defined
        </p>
    </div>

    <!-- Summary -->
    <div class="summary">
        <div class="pill pill-applied">
            <div class="pill-num"><?php echo $applied; ?></div>
            <div class="pill-label">Applied Now</div>
        </div>
        <div class="pill pill-skipped">
            <div class="pill-num"><?php echo $skipped; ?></div>
            <div class="pill-label">Already Done</div>
        </div>
        <div class="pill pill-error">
            <div class="pill-num"><?php echo $errors; ?></div>
            <div class="pill-label">Errors</div>
        </div>
    </div>

    <?php if ($errors === 0 && $applied >= 0): ?>
    <div class="info-box">
        <span class="mi mi-check_circle" style="vertical-align:middle; font-size:16px;"></span>
        <?php if ($applied > 0): ?>
            <strong><?php echo $applied; ?> migration(s) applied successfully.</strong>
            The database is now up to date.
        <?php else: ?>
            <strong>All migrations were already applied.</strong> Database is up to date — nothing to do.
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- Migration results table -->
    <div class="card">
        <div class="card-head">
            <span class="mi mi-table_view" style="color:#1976d2;"></span>
            Migration Results
        </div>
        <div class="card-body" style="padding:0;">
            <table>
                <thead>
                    <tr>
                        <th style="width:200px;">ID</th>
                        <th>Description</th>
                        <th style="width:100px;">Status</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($results as $r): ?>
                <tr>
                    <td style="font-family:monospace; font-size:12px;"><?php echo htmlspecialchars($r['id']); ?></td>
                    <td>
                        <?php echo htmlspecialchars($r['desc']); ?>
                        <?php if (!empty($r['note']) && $r['status'] === 'error'): ?>
                            <div class="note-error"><?php echo htmlspecialchars($r['note']); ?></div>
                        <?php endif; ?>
                    </td>
                    <td>
                        <span class="badge badge-<?php echo $r['status']; ?>">
                            <?php echo $r['status']; ?>
                        </span>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Subjects list -->
    <div class="card">
        <div class="card-head">
            <span class="mi mi-book" style="color:#388e3c;"></span>
            Subjects in Database
            <span style="margin-left:auto; font-size:13px; font-weight:400; color:#757575;">
                <?php echo count($subjects_list); ?> subjects &nbsp;·&nbsp; <?php echo $exam_subjects_count; ?> used in exams
            </span>
        </div>
        <div class="card-body" style="padding:0;">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Subject Name</th>
                        <th>Code</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($subjects_list as $s): ?>
                <tr>
                    <td style="color:#9e9e9e;"><?php echo $s['id']; ?></td>
                    <td><strong><?php echo htmlspecialchars($s['subject_name']); ?></strong></td>
                    <td style="font-family:monospace;"><?php echo htmlspecialchars($s['subject_code']); ?></td>
                    <td>
                        <?php if ($s['is_active']): ?>
                            <span class="badge badge-applied">Active</span>
                        <?php else: ?>
                            <span class="badge badge-error">Inactive</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div style="text-align:center; padding:8px;">
        <a href="new_exams.php" class="btn">
            <span class="mi mi-arrow_back" style="font-size:16px;"></span>
            Back to Exams
        </a>
        &nbsp;
        <a href="run_migrations.php?key=<?php echo $allowed_key; ?>" class="btn" style="background:#388e3c;">
            <span class="mi mi-refresh" style="font-size:16px;"></span>
            Run Again
        </a>
    </div>

</div>
</body>
</html>
