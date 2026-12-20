<?php
/**
 * Common Functions
 */

/**
 * Check if user is logged in
 */
function isLoggedIn() {
    return isset($_SESSION['user_id']) && isset($_SESSION['role']);
}

/**
 * Redirect to a page
 */
function redirect($page) {
    header("Location: $page");
    exit;
}

/**
 * True when the caller expects a JSON response (fetch/XHR/AJAX endpoint).
 *
 * Protected AJAX endpoints must never answer with an HTML redirect: the caller
 * runs response.json(), which would throw and surface a misleading error.
 */
function isJsonRequest() {
    if (isset($_GET['ajax']) || isset($_POST['ajax'])) {
        return true;
    }
    if (strcasecmp($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '', 'xmlhttprequest') === 0) {
        return true;
    }
    return stripos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false;
}

/**
 * Answer a JSON caller with an error instead of redirecting to the login page.
 */
function jsonDeny($message, $code = 401) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    if (!headers_sent()) {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
    }
    echo json_encode(['success' => false, 'session_expired' => true, 'error' => $message]);
    exit;
}

/**
 * Require login
 * Also enforces subscription expiry on every protected page.
 */
function requireLogin() {
    if (!isLoggedIn()) {
        if (isJsonRequest()) {
            jsonDeny('Your session has expired. Please log in again.');
        }
        redirect('index.php');
    }

    // Keep the Server Status monitor up to date with this device and honour any
    // disconnect issued from the dashboard before the page is served.
    require_once __DIR__ . '/server_monitor.php';
    server_monitor_boot();

    // Block access system-wide when subscription has expired
    require_once __DIR__ . '/subscription_check.php';

    // Enforce role-based page access for staff (custom-role) users.
    // This is the single guard that stops URL/menu bypass.
    require_once __DIR__ . '/staff_access.php';
    if (!staffCanAccessCurrentPage()) {
        denyStaffAccess();
    }
}

/**
 * Require specific role
 */
function requireRole($role) {
    if (isLoggedIn() && $_SESSION['role'] === $role) {
        return;
    }
    // Staff (custom-role) users may open super-admin pages for which they hold
    // the mapped permission; the central page->permission map decides.
    if ($role === 'super_admin' && isLoggedIn() && ($_SESSION['role'] ?? '') === 'custom') {
        require_once __DIR__ . '/staff_access.php';
        if (staffCanAccessCurrentPage()) {
            return;
        }
    }
    redirect('index.php');
}

/**
 * Home/dashboard page for the current session (used for routing + menu link).
 */
function sms_home_for_session() {
    $role = $_SESSION['role'] ?? '';
    if ($role === 'super_admin') {
        return 'super_admin_dashboard.php';
    }
    if ($role === 'teacher') {
        return 'teacher_dashboard.php';
    }
    if ($role === 'parent') {
        return 'parent_dashboard.php';
    }
    if ($role === 'custom') {
        $portal = $_SESSION['portal'] ?? 'staff';
        if (in_array($portal, ['finance', 'hr', 'security'], true)) {
            return $portal . '_dashboard.php';
        }
        return 'custom_dashboard.php';
    }
    return 'index.php';
}

/**
 * Check if user has a specific permission
 */
function userHasPermission($permission_name) {
    // Super admin has all permissions
    if (isset($_SESSION['role']) && $_SESSION['role'] === 'super_admin') {
        return true;
    }

    // Check if user has the permission through their roles
    if (!isset($_SESSION['user_id'])) {
        return false;
    }

    // Cache the user's granted permission keys/names for this request.
    static $granted = null;
    if ($granted === null) {
        $granted = [];
        try {
            $db = (new Database())->connect();
            $stmt = $db->prepare("
                SELECT DISTINCT p.permission_name, p.permission_key
                FROM user_roles ur
                JOIN role_permissions rp ON ur.role_id = rp.role_id
                JOIN permissions p ON rp.permission_id = p.id
                WHERE ur.user_id = ?
            ");
            $stmt->execute([$_SESSION['user_id']]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $granted[strtolower((string)$row['permission_name'])] = true;
                $granted[strtolower((string)$row['permission_key'])] = true;
            }
        } catch (Throwable $e) {
            $granted = [];
        }
    }

    return isset($granted[strtolower((string)$permission_name)]);
}

/**
 * Require specific permission (for custom role users)
 */
function requirePermission($permission_name) {
    if (!userHasPermission($permission_name)) {
        redirect('index.php');
    }
}

/**
 * Sanitize input
 */
function sanitize($input) {
    return htmlspecialchars(strip_tags(trim($input)), ENT_QUOTES, 'UTF-8');
}

/**
 * Make sure users.role is wide enough for every role slug the app assigns.
 * Older databases created the column as varchar(11), which is too short for
 * values such as "support_staff". Idempotent — safe to call on every request.
 */
function ensure_users_role_length($db): void {
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    $is_mysql = defined('DB_DRIVER') && strtolower((string)DB_DRIVER) === 'mysql';
    try {
        $lookup = $is_mysql
            ? $db->query("SELECT COALESCE(character_maximum_length, 0) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'role'")
            : $db->rawQuery("SELECT COALESCE(character_maximum_length, 0) FROM information_schema.columns WHERE table_schema = 'public' AND table_name = 'users' AND column_name = 'role'");
        $length = (int)$lookup->fetchColumn();
        if ($length > 0 && $length < 50) {
            $db->exec($is_mysql
                ? "ALTER TABLE users MODIFY COLUMN role VARCHAR(50) NOT NULL"
                : "ALTER TABLE users ALTER COLUMN role TYPE varchar(50)");
        }
    } catch (Throwable $e) {
        // Ignore — creating the account is still attempted.
    }
}

/**
 * Keep a table's id sequence ahead of the rows it already holds.
 *
 * The installer and the module seeders insert rows with explicit id values,
 * which bypasses the sequence. Later inserts that do use the sequence (for
 * example creating a role) then collide with an existing id. Calling this
 * after such seeding — or before a sequence-based insert — keeps it in step.
 * No-op on MySQL, which maintains AUTO_INCREMENT on its own.
 */
function ensure_sequence_synced($db, string $table): void {
    if (defined('DB_DRIVER') && strtolower((string)DB_DRIVER) === 'mysql') {
        return;
    }
    $table = preg_replace('/[^A-Za-z0-9_]/', '', $table);
    if ($table === '') {
        return;
    }
    try {
        $sequence = $db->rawQuery("SELECT pg_get_serial_sequence('{$table}', 'id')")->fetchColumn();
        if ($sequence) {
            $db->rawQuery(
                "SELECT setval('{$sequence}', GREATEST((SELECT COALESCE(MAX(id), 1) FROM public.\"{$table}\"), 1))"
            );
        }
    } catch (Throwable $e) {
        // Ignore — the caller's own insert will report any real problem.
    }
}

/**
 * Add a column to a table when it is missing (MySQL and PostgreSQL).
 *
 * Idempotent — mirrors the ADD COLUMN helpers used by the other modules so
 * existing databases upgrade themselves on first use.
 */
function sms_add_column_if_missing($db, string $table, string $column, string $mysql_clause, string $pg_clause): void {
    $is_mysql = defined('DB_DRIVER') && strtolower((string)DB_DRIVER) === 'mysql';
    try {
        $lookup = $is_mysql
            ? $db->query("SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = '{$table}' AND column_name = '{$column}'")
            : $db->rawQuery("SELECT 1 FROM information_schema.columns WHERE table_schema = 'public' AND table_name = '{$table}' AND column_name = '{$column}'");
        if (!$lookup->fetchColumn()) {
            $db->exec("ALTER TABLE {$table} " . ($is_mysql ? $mysql_clause : $pg_clause));
        }
    } catch (Throwable $e) {
        // Ignore — callers fall back to their own defaults.
    }
}

/**
 * Make sure the Ministry identity columns exist.
 *
 * Settings → General keeps the school UIC (Unique Institution Code); each
 * student record keeps an optional UPI / ULI number. Idempotent.
 */
function ensure_general_info_columns($db): void {
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    sms_add_column_if_missing($db, 'school_settings', 'school_uic',
        'ADD COLUMN school_uic varchar(60) DEFAULT NULL',
        'ADD COLUMN school_uic varchar(60) DEFAULT NULL');
    sms_add_column_if_missing($db, 'students', 'upi_number',
        'ADD COLUMN upi_number varchar(40) DEFAULT NULL',
        'ADD COLUMN upi_number varchar(40) DEFAULT NULL');
    sms_add_column_if_missing($db, 'students', 'graduation_year',
        'ADD COLUMN graduation_year smallint DEFAULT NULL',
        'ADD COLUMN graduation_year smallint DEFAULT NULL');
}

/**
 * Make sure the payroll access-gate columns exist on school_settings.
 *
 * The gate is configured from Settings → Security. Idempotent — safe to call
 * on every request so existing databases upgrade themselves.
 */
function ensure_payroll_gate_columns($db): void {
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    $is_mysql = defined('DB_DRIVER') && strtolower((string)DB_DRIVER) === 'mysql';
    $columns = [
        'payroll_access_enabled' => $is_mysql
            ? 'ADD COLUMN payroll_access_enabled TINYINT(1) NOT NULL DEFAULT 0'
            : 'ADD COLUMN payroll_access_enabled smallint NOT NULL DEFAULT 0',
        'payroll_access_key' => 'ADD COLUMN payroll_access_key varchar(100) DEFAULT NULL',
        'payroll_2fa_enabled' => $is_mysql
            ? 'ADD COLUMN payroll_2fa_enabled TINYINT(1) NOT NULL DEFAULT 0'
            : 'ADD COLUMN payroll_2fa_enabled smallint NOT NULL DEFAULT 0',
        'payroll_otp_phone' => 'ADD COLUMN payroll_otp_phone varchar(20) DEFAULT NULL',
        'payroll_otp_email' => 'ADD COLUMN payroll_otp_email varchar(100) DEFAULT NULL',
    ];

    foreach ($columns as $column => $clause) {
        try {
            $lookup = $is_mysql
                ? $db->query("SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'school_settings' AND column_name = '{$column}'")
                : $db->rawQuery("SELECT 1 FROM information_schema.columns WHERE table_schema = 'public' AND table_name = 'school_settings' AND column_name = '{$column}'");
            if (!$lookup->fetchColumn()) {
                $db->exec('ALTER TABLE school_settings ' . $clause);
            }
        } catch (Throwable $e) {
            // Ignore — the settings page simply treats the gate as off.
        }
    }
}

/**
 * Make sure the login-protection columns exist on school_settings.
 *
 * Configured from Settings → Security → Login Protection. Idempotent.
 */
function ensure_login_protection_columns($db): void {
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    $is_mysql = defined('DB_DRIVER') && strtolower((string)DB_DRIVER) === 'mysql';
    $columns = [
        'login_max_attempts'    => 'ADD COLUMN login_max_attempts smallint NOT NULL DEFAULT 5',
        'login_window_minutes'  => 'ADD COLUMN login_window_minutes smallint NOT NULL DEFAULT 5',
        'login_lockout_minutes' => 'ADD COLUMN login_lockout_minutes smallint NOT NULL DEFAULT 15',
        'login_block_ip'        => $is_mysql
            ? 'ADD COLUMN login_block_ip TINYINT(1) NOT NULL DEFAULT 1'
            : 'ADD COLUMN login_block_ip smallint NOT NULL DEFAULT 1',
    ];

    foreach ($columns as $column => $clause) {
        try {
            $lookup = $is_mysql
                ? $db->query("SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'school_settings' AND column_name = '{$column}'")
                : $db->rawQuery("SELECT 1 FROM information_schema.columns WHERE table_schema = 'public' AND table_name = 'school_settings' AND column_name = '{$column}'");
            if (!$lookup->fetchColumn()) {
                $db->exec('ALTER TABLE school_settings ' . $clause);
            }
        } catch (Throwable $e) {
            // Ignore — login falls back to the built-in defaults.
        }
    }
}

/**
 * The login-protection settings, with safe defaults for pre-existing databases.
 *
 * @return array{max_attempts:int,window_minutes:int,lockout_minutes:int,block_ip:bool}
 */
function login_protection_config(): array {
    $settings = function_exists('getSchoolSettings') ? getSchoolSettings() : [];
    return [
        'max_attempts'    => max(1, (int)($settings['login_max_attempts'] ?? 5)),
        'window_minutes'  => max(1, (int)($settings['login_window_minutes'] ?? 5)),
        'lockout_minutes' => max(1, (int)($settings['login_lockout_minutes'] ?? 15)),
        'block_ip'        => !array_key_exists('login_block_ip', $settings) || !empty($settings['login_block_ip']),
    ];
}

/**
 * Format date
 */
function formatDate($date, $format = 'Y-m-d') {
    return date($format, strtotime($date));
}

/**
 * Calculate age from date of birth
 */
function calculateAge($dob) {
    $birthDate = new DateTime($dob);
    $today = new DateTime('today');
    return $birthDate->diff($today)->y;
}

/**
 * Work out a student's exam position live, as a fallback for when the stored
 * exam_positions_new rows are missing for an exam. Mirrors the ranking used by
 * the Exams module: rank by total marks, and students who missed a subject
 * (ABS) get no rank.
 *
 * @return array{position: int|string, total_students: int}
 */
function computeExamPositionLive($db, $exam_id, $student_id) {
    $exam_id = (int)$exam_id;
    $student_id = (int)$student_id;

    $stmt = $db->prepare("
        SELECT student_id,
               SUM(CASE WHEN remarks = 'ABS' OR marks_obtained IS NULL THEN 0 ELSE marks_obtained END) AS total,
               AVG(CASE WHEN remarks = 'ABS' OR marks_obtained IS NULL THEN NULL ELSE percentage END) AS avg_pct,
               SUM(CASE WHEN remarks = 'ABS' OR marks_obtained IS NULL THEN 1 ELSE 0 END) AS abs_count
        FROM student_exam_results_new
        WHERE exam_id = ?
        GROUP BY student_id
        ORDER BY total DESC, avg_pct DESC
    ");
    $stmt->execute([$exam_id]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // The "out of" figure is the whole cohort, not the student's row index.
    $total_students = count($rows);

    $position = null;
    $rank = 1;
    foreach ($rows as $row) {
        if ((int)$row['abs_count'] > 0) {
            continue; // no rank for students with an absent subject
        }
        if ((int)$row['student_id'] === $student_id) {
            $position = $rank;
        }
        $rank++;
    }

    return [
        'position' => $position ?? 'N/A',
        'total_students' => $total_students,
    ];
}

/**
 * Generate random password
 */
function generatePassword($length = 8) {
    $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#$%';
    return substr(str_shuffle($chars), 0, $length);
}

/**
 * Calculate CBC grade from percentage using grade_scale table
 */
function calculateGrade($percentage) {
    global $db;
    
    // If no database connection, use fallback
    if (!isset($db)) {
        try {
            require_once __DIR__ . '/../config/database.php';
            $db = (new Database())->connect();
        } catch (Exception $e) {
            // Fallback to default CBC indicator grades
            if ($percentage >= 90) return 'EE1';
            if ($percentage >= 75) return 'EE2';
            if ($percentage >= 58) return 'ME1';
            if ($percentage >= 41) return 'ME2';
            if ($percentage >= 31) return 'AE1';
            if ($percentage >= 21) return 'AE2';
            if ($percentage >= 11) return 'BE1';
            return 'BE2';
        }
    }
    
    try {
        // Fetch grade scale from database
        $stmt = $db->query("SELECT * FROM grade_scale ORDER BY min_percentage DESC");
        $grade_scale = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Find the appropriate grade based on percentage
        foreach ($grade_scale as $scale) {
            if ($percentage >= $scale['min_percentage'] && $percentage <= $scale['max_percentage']) {
                return $scale['grade_code'];
            }
        }
        
        // Fallback to lowest grade if no match
        return !empty($grade_scale) ? end($grade_scale)['grade_code'] : 'BE2';
        
    } catch (Exception $e) {
        // Fallback to default CBC indicator grades
        if ($percentage >= 90) return 'EE1';
        if ($percentage >= 75) return 'EE2';
        if ($percentage >= 58) return 'ME1';
        if ($percentage >= 41) return 'ME2';
        if ($percentage >= 31) return 'AE1';
        if ($percentage >= 21) return 'AE2';
        if ($percentage >= 11) return 'BE1';
        return 'BE2';
    }
}

/**
 * Get the school settings row (id = 1), cached once per request.
 *
 * Header, footer and helper functions all need settings; loading the row a
 * single time avoids repeated identical queries on every page load.
 */
function getSchoolSettings() {
    static $settings = null;
    if ($settings !== null) {
        return $settings;
    }
    $settings = [];
    try {
        $conn = (new Database())->connect();
        $row = $conn->query("SELECT * FROM school_settings WHERE id = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        if (!empty($row)) {
            $settings = $row;
        }
    } catch (Throwable $e) {
        // leave empty — callers fall back to defaults
    }
    return $settings;
}

/**
 * Get current academic year
 */
function getCurrentAcademicYear() {
    static $year = null;
    if ($year !== null) {
        return $year;
    }
    $year = Env::get('ACADEMIC_YEAR', date('Y'));
    $settings = getSchoolSettings();
    if (!empty($settings['academic_year'])) {
        $year = $settings['academic_year'];
    }
    return $year;
}

/**
 * Get current term number (1–3) from Settings → Academic information
 */
function getCurrentTerm() {
    static $term = null;
    if ($term !== null) {
        return $term;
    }
    $term = (int)Env::get('CURRENT_TERM', 1);
    $settings = getSchoolSettings();
    if (!empty($settings['current_term']) && preg_match('/(\d+)/', $settings['current_term'], $m)) {
        $term = (int)$m[1];
    }
    return $term;
}

/**
 * Format currency
 */
function formatCurrency($amount) {
    return 'KSH ' . number_format($amount, 2);
}

/**
 * Show alert message
 */
function showAlert($message, $type = 'success') {
    $_SESSION['alert_message'] = $message;
    $_SESSION['alert_type'] = $type;
}

/**
 * Get and clear alert
 */
function getAlert() {
    if (isset($_SESSION['alert_message'])) {
        $message = $_SESSION['alert_message'];
        $type = $_SESSION['alert_type'] ?? 'success';
        unset($_SESSION['alert_message']);
        unset($_SESSION['alert_type']);
        return ['message' => $message, 'type' => $type];
    }
    return null;
}

/* ==========================================================================
   App Configuration
   Show/hide features per app. Values are stored as JSON in system_settings.
   ========================================================================== */

/**
 * Default configuration for every app in the suite.
 * Each app: enabled flag, display name, theme colour and per-feature toggles.
 * Feature entry format: key => [label, enabled-by-default].
 */
function app_config_defaults() {
    return [
        'parent' => [
            'enabled' => true,
            'name'    => 'Parent Portal',
            'color'   => '#ff9800',
            'icon'    => 'family_restroom',
            'desc'    => 'Mobile app for parents and guardians',
            'features' => [
                'children'      => ['View Children Information', true],
                'results'       => ['Exam Results & Transcripts', true],
                'assignments'   => ['Assignments & Homework', true],
                'attendance'    => ['Attendance Reports', true],
                'fees'          => ['Fee Statements & Payments', true],
                'announcements' => ['School Announcements', true],
                'reports'       => ['Reports & Printouts', true],
                'chat'          => ['Chat with Teachers', true],
                'resources'     => ['School Resources & Library', true],
                'notifications' => ['Notifications', true],
                'profile'       => ['My Profile', true],
            ],
        ],
        'teacher' => [
            'enabled' => true,
            'name'    => 'Teacher Portal',
            'color'   => '#667eea',
            'icon'    => 'school',
            'desc'    => 'Mobile app for teaching staff',
            'features' => [
                'classes'       => ['Class Management', true],
                'students'      => ['Student Information', true],
                'attendance'    => ['Mark Attendance', true],
                'assignments'   => ['Create Assignments / Homework', true],
                'grades'        => ['Grade Management', true],
                'timetable'     => ['Timetable', true],
                'chat'          => ['Parent Chat', true],
                'reports'       => ['Reports & Analytics', true],
                'notifications' => ['Post Notifications', true],
            ],
        ],
        'staff' => [
            'enabled' => true,
            'name'    => 'Staff Portal',
            'color'   => '#0f9d58',
            'icon'    => 'badge',
            'desc'    => 'Portal for custom-role staff accounts',
            'features' => [
                'finance'        => ['Finance & Fees', true],
                'boarding'       => ['Boarding Management', true],
                'students'       => ['Students', true],
                'hr_staff'       => ['HR & Staff', true],
                'exams'          => ['Exams', true],
                'academics'      => ['Academics', true],
                'administration' => ['Administration', true],
                'my_account'     => ['My Account', true],
            ],
        ],
        'admin' => [
            'enabled' => true,
            'name'    => 'Admin Console',
            'color'   => '#1976d2',
            'icon'    => 'dashboard',
            'desc'    => 'Main web / desktop console for the school',
            'features' => [
                'calendar'          => ['Calendar', true],
                'academics'         => ['Academics (Classes, Students, Teachers, Subjects, Exams)', true],
                'parents'           => ['Parents', true],
                'staff'             => ['Staff', true],
                'printouts'         => ['Printouts', true],
                'school_management' => ['School Management', true],
                'communication'     => ['Communication (Announcements, SMS, Email, WhatsApp)', true],
                'administration'    => ['Administration (Users, Permissions, Credentials)', true],
                'finance'           => ['Finance & Operations', true],
                'boarding'          => ['Boarding Management (Hostels, Rooms & Boarders)', true],
                'library'           => ['Library (Catalogue, Circulation, Fines & Registers)', true],
                'secretarial'       => ['Secretarial (Visitors, Meetings, Files & Clearance)', true],
                'settings'          => ['Settings', true],
                'system'            => ['System & Data', true],
            ],
        ],
    ];
}

/**
 * Cached access to the whole system_settings table (key => value).
 * Returns by reference so writes can update the cache immediately.
 */
function &sys_settings_cache() {
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try {
            $db = (new Database())->connect();
            foreach ($db->query("SELECT setting_key, setting_value FROM system_settings")->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $cache[$row['setting_key']] = $row['setting_value'];
            }
        } catch (Throwable $e) {
            $cache = [];
        }
    }
    return $cache;
}

/** Read a single system setting (falls back to $default). */
function sys_setting_get($key, $default = null) {
    $cache = &sys_settings_cache();
    return array_key_exists($key, $cache) ? $cache[$key] : $default;
}

/** Insert or update a single system setting. */
function sys_setting_set($key, $value) {
    $cache = &sys_settings_cache();
    $cache[$key] = $value; // keep the in-request cache fresh
    try {
        $db = (new Database())->connect();
        // Works on PostgreSQL (the unique index on setting_key exists).
        $stmt = $db->prepare(
            "INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?) "
            . "ON CONFLICT (setting_key) DO UPDATE SET setting_value = EXCLUDED.setting_value, updated_at = CURRENT_TIMESTAMP"
        );
        $stmt->execute([$key, $value]);
        return true;
    } catch (Throwable $e) {
        return false;
    }
}

/** Configuration for every app, with saved values merged over the defaults. */
function app_config_all() {
    $all = [];
    foreach (app_config_defaults() as $app => $def) {
        $saved = json_decode((string) sys_setting_get('app_config_' . $app, ''), true);
        if (is_array($saved)) {
            $merged = $def;
            foreach (['enabled', 'name', 'color'] as $k) {
                if (array_key_exists($k, $saved)) {
                    $merged[$k] = $saved[$k];
                }
            }
            if (isset($saved['features']) && is_array($saved['features'])) {
                foreach ($def['features'] as $fk => $meta) {
                    $merged['features'][$fk] = [
                        $meta[0],
                        array_key_exists($fk, $saved['features']) ? (bool) $saved['features'][$fk] : $meta[1],
                    ];
                }
            }
            $all[$app] = $merged;
        } else {
            $all[$app] = $def;
        }
    }
    return $all;
}

/** Configuration for a single app. */
function app_config($app) {
    $all = app_config_all();
    return $all[$app] ?? [];
}

/** Whether an app is enabled. */
function app_enabled($app) {
    $cfg = app_config($app);
    return !isset($cfg['enabled']) || !empty($cfg['enabled']);
}

/** Whether a specific feature is enabled for an app. */
function app_feature_enabled($app, $feature, $default = true) {
    // Licence gate: the owner's purchased modules cap the admin console.
    if ($app === 'admin' && !module_licensed($feature)) {
        return false;
    }
    $cfg = app_config($app);
    if (empty($cfg['features']) || !isset($cfg['features'][$feature])) {
        return $default;
    }
    return !empty($cfg['features'][$feature][1]);
}

/* --------------------------------------------------------------------------
   Licensed modules (set by the owner via the activation key)
   -------------------------------------------------------------------------- */

/** Module keys that are always available and never gated by the licence. */
function sms_always_modules() {
    return ['administration', 'settings', 'system'];
}

/**
 * Module keys the owner licensed to this school (stored by the activation key).
 * An empty list means "no restriction" — legacy installs keep full access.
 */
function licensed_modules() {
    $raw = (string) sys_setting_get('licensed_modules', '');
    if (trim($raw) === '') {
        return [];
    }
    $out = [];
    foreach (preg_split('/[\s,]+/', $raw) as $key) {
        $key = strtolower(trim($key));
        if ($key !== '' && !in_array($key, $out, true)) {
            $out[] = $key;
        }
    }
    return $out;
}

/** Whether a module is permitted by the school's licence. */
function module_licensed($key) {
    if (in_array($key, sms_always_modules(), true)) {
        return true;
    }
    $licensed = licensed_modules();
    if (!$licensed) {
        return true; // no licence data => unrestricted (legacy installs)
    }
    return in_array(strtolower((string) $key), $licensed, true);
}

/** Persist a whole app configuration (enabled, name, color, features). */
function app_config_save($app, array $cfg) {
    return sys_setting_set('app_config_' . $app, json_encode($cfg, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
}
