<?php
/**
 * System activity log.
 *
 * Records "what happened on the system" — who did what, and when — so the Logs
 * page can show a single timeline (logins, users created/edited/deleted,
 * settings changes, and any other event a module chooses to record).
 *
 * Usage from anywhere:
 *     require_once __DIR__ . '/activity_log.php';
 *     activity_log($db, 'user.create', 'Created user “john” (teacher)', [
 *         'category' => 'users', 'entity_type' => 'user', 'entity_id' => 12,
 *     ]);
 */

if (!function_exists('activity_log_categories')) {

    /**
     * Human labels for the log categories (key => label).
     */
    function activity_log_categories(): array
    {
        return [
            'auth'     => 'Authentication',
            'users'    => 'User Management',
            'students' => 'Students',
            'staff'    => 'Staff',
            'fees'     => 'Fees & Finance',
            'payroll'  => 'Payroll',
            'settings' => 'Settings',
            'system'   => 'System',
            'other'    => 'Other',
        ];
    }

    /**
     * Create the activity_logs table once per request (driver-aware DDL).
     * Safe to call from anywhere; failures are the caller's to handle.
     */
    function activity_log_ensure_table(PDO $db): void
    {
        static $done = false;
        if ($done) {
            return;
        }

        $columns = "
            user_id INT DEFAULT NULL,
            user_name VARCHAR(160) DEFAULT NULL,
            user_role VARCHAR(40) DEFAULT NULL,
            category VARCHAR(40) NOT NULL DEFAULT 'other',
            action VARCHAR(60) NOT NULL,
            description TEXT DEFAULT NULL,
            entity_type VARCHAR(60) DEFAULT NULL,
            entity_id INT DEFAULT NULL,
            ip_address VARCHAR(60) DEFAULT NULL,
            user_agent VARCHAR(255) DEFAULT NULL,
            request_method VARCHAR(10) DEFAULT NULL,
            request_uri VARCHAR(255) DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP";

        if (defined('DB_DRIVER') && DB_DRIVER === 'mysql') {
            $db->exec("CREATE TABLE IF NOT EXISTS activity_logs (
                id INT AUTO_INCREMENT PRIMARY KEY,$columns
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        } else {
            $db->exec("CREATE TABLE IF NOT EXISTS activity_logs (
                id SERIAL PRIMARY KEY,$columns
            )");
        }

        // Network columns added after the table first shipped (existing installs).
        foreach ([
            'user_agent'     => 'VARCHAR(255)',
            'request_method' => 'VARCHAR(10)',
            'request_uri'    => 'VARCHAR(255)',
        ] as $col => $type) {
            try {
                $db->exec("ALTER TABLE activity_logs ADD COLUMN IF NOT EXISTS $col $type");
            } catch (Throwable $e) {
                // MySQL has no ADD COLUMN IF NOT EXISTS: fall back and ignore "duplicate" errors.
                try { $db->exec("ALTER TABLE activity_logs ADD COLUMN $col $type"); } catch (Throwable $e2) {}
            }
        }

        // Index on created_at (newest-first listing). Ignore engines that dislike IF NOT EXISTS.
        try {
            $db->exec("CREATE INDEX IF NOT EXISTS idx_activity_logs_created ON activity_logs (created_at)");
        } catch (Throwable $e) {
            // Non-fatal.
        }

        $done = true;
    }

    /**
     * Record one activity. Never throws — logging must not break a user action.
     *
     * @param array $opts category, action override, entity_type, entity_id,
     *                    user_id, user_name, user_role, ip
     */
    function activity_log(PDO $db, string $action, string $description = '', array $opts = []): void
    {
        try {
            activity_log_ensure_table($db);

            $userId   = $opts['user_id']   ?? ($_SESSION['user_id'] ?? null);
            $userName = $opts['user_name'] ?? ($_SESSION['full_name'] ?? ($_SESSION['username'] ?? null));
            $userRole = $opts['user_role'] ?? ($_SESSION['role'] ?? null);
            $category = $opts['category']  ?? 'other';
            $entityType = $opts['entity_type'] ?? null;
            $entityId   = isset($opts['entity_id']) ? (int)$opts['entity_id'] : null;
            $ip = $opts['ip'] ?? ($_SERVER['REMOTE_ADDR'] ?? null);
            $ua = $opts['user_agent'] ?? ($_SERVER['HTTP_USER_AGENT'] ?? null);
            $reqMethod = $opts['request_method'] ?? ($_SERVER['REQUEST_METHOD'] ?? null);
            $reqUri = $opts['request_uri'] ?? ($_SERVER['REQUEST_URI'] ?? null);

            if (!isset(activity_log_categories()[$category])) {
                $category = 'other';
            }

            $stmt = $db->prepare("INSERT INTO activity_logs
                (user_id, user_name, user_role, category, action, description, entity_type, entity_id, ip_address, user_agent, request_method, request_uri)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([
                $userId !== null ? (int)$userId : null,
                $userName,
                $userRole,
                $category,
                mb_substr($action, 0, 60),
                $description !== '' ? $description : null,
                $entityType,
                $entityId,
                $ip !== null ? mb_substr((string)$ip, 0, 60) : null,
                $ua !== null ? mb_substr((string)$ua, 0, 255) : null,
                $reqMethod !== null ? mb_substr((string)$reqMethod, 0, 10) : null,
                $reqUri !== null ? mb_substr((string)$reqUri, 0, 255) : null,
            ]);

            // Let the request-level auto logger know this action was already
            // recorded explicitly, so it does not duplicate the entry.
            activity_log_mark_explicit();
        } catch (Throwable $e) {
            // Swallow — see docblock.
        }
    }

    /**
     * Flag that something has already been recorded explicitly this request,
     * so the request-level auto logger does not create a duplicate entry.
     */
    function activity_log_mark_explicit(): void
    {
        $GLOBALS['__activity_log_explicit'] = true;
    }

    function activity_log_was_explicit(): bool
    {
        return !empty($GLOBALS['__activity_log_explicit']);
    }

    /**
     * Request-level ("network level") auto logging.
     *
     * Registered once centrally (see config/database.php). On shutdown it records
     * whatever happened in the request — every add / edit / delete (POST), plus
     * page views (GET) — together with the network context (IP, user agent,
     * method, URI). Events that a module already logged explicitly are skipped so
     * the timeline stays free of duplicates.
     */
    function activity_log_autolog_register(): void
    {
        static $registered = false;
        if ($registered) {
            return;
        }
        $registered = true;
        register_shutdown_function('activity_log_autolog_flush');
    }

    /** Map of script slug => log category (used by the auto logger). */
    function activity_log_page_categories(): array
    {
        return [
            // Students & academics
            'students' => 'students', 'add_student' => 'students', 'edit_student' => 'students',
            'my_students' => 'students', 'import_students' => 'students', 'parents' => 'students',
            'edit_parent' => 'students', 'parent_details' => 'students', 'classes' => 'students',
            'grades' => 'students', 'academic_configuration' => 'students', 'subjects' => 'students',
            'exams' => 'students', 'new_exams' => 'students', 'exam_reports' => 'students',
            'exam_analytics' => 'students', 'marks_attendance' => 'students', 'mark_attendance' => 'students',
            'all_attendance' => 'students', 'timetable' => 'students',
            // Staff
            'staff' => 'staff', 'manage_credentials' => 'staff', 'assign_teachers_quick' => 'staff',
            'contact_teachers' => 'staff', 'hr_dashboard' => 'staff',
            // Users & access
            'users' => 'users', 'permissions' => 'users', 'manage_credentials_users' => 'users',
            // Fees & finance
            'fees' => 'fees', 'finance' => 'fees', 'finance_dashboard' => 'fees',
            'fee_statements' => 'fees', 'manage_fee_components' => 'fees', 'pay_fees' => 'fees',
            'process_payment' => 'fees', 'fee_structure' => 'fees', 'child_fees' => 'fees',
            'download_receipt' => 'fees', 'carry_forward_balances' => 'fees',
            // Payroll
            'payroll' => 'payroll', 'hr_payroll' => 'payroll',
            // Settings
            'settings' => 'settings', 'payment_settings' => 'settings', 'school_resources' => 'settings',
            'announcements' => 'settings', 'notifications' => 'settings', 'profile' => 'settings',
            'my_account' => 'settings', 'learning' => 'settings',
            // System
            'backup' => 'system', 'backup_settings' => 'system', 'logs' => 'system',
            'documentation' => 'system', 'calendar' => 'system', 'boarding_management' => 'system',
        ];
    }

    /** Collapse a submitted verb into a small, readable set. */
    function activity_log_normalize_verb(string $verb): string
    {
        $v = strtolower(trim($verb));
        $v = trim((string)preg_replace('/[^a-z0-9]+/', '_', $v), '_');
        if ($v === '') {
            return 'submit';
        }
        if (preg_match('/(add|create|insert|new|register|enroll|import|upload)/', $v)) return 'create';
        if (preg_match('/(edit|update|save|set|modify|change|assign|promote|publish|approve)/', $v)) return 'update';
        if (preg_match('/(delete|remove|destroy|drop|deactivate|archive)/', $v)) return 'delete';
        if (preg_match('/(login|signin|sign_in)/', $v)) return 'login';
        if (preg_match('/(logout|signout|sign_out)/', $v)) return 'logout';
        return substr($v, 0, 40);
    }

    /**
     * Compact "field=value" summary of submitted data for the description.
     * Sensitive fields are masked; long values are truncated.
     */
    function activity_log_post_summary(array $post, int $max = 300): string
    {
        $sensitive = ['csrf_token', 'csrf', 'token', '_token', 'password', 'pass', 'passwd',
            'new_password', 'old_password', 'confirm_password', 'password_confirm', 'api_secret', 'consumer_secret'];
        $parts = [];
        foreach ($post as $k => $v) {
            $key = (string)$k;
            $lk = strtolower($key);
            if (in_array($lk, $sensitive, true) || preg_match('/(password|secret|token)/', $lk)) {
                $parts[] = $key . '=<hidden>';
                continue;
            }
            if (is_array($v)) {
                $parts[] = $key . '[](' . count($v) . ')';
                continue;
            }
            $sv = trim((string)$v);
            if ($sv === '') {
                continue;
            }
            if (mb_strlen($sv) > 60) {
                $sv = mb_substr($sv, 0, 57) . '…';
            }
            $parts[] = $key . '=' . $sv;
        }
        $s = implode(', ', $parts);
        if (mb_strlen($s) > $max) {
            $s = mb_substr($s, 0, $max - 1) . '…';
        }
        return $s !== '' ? $s : '(no fields)';
    }

    /**
     * Shutdown hook: write one row describing the current request.
     */
    function activity_log_autolog_flush(): void
    {
        // Never in CLI, and never twice.
        if (PHP_SAPI === 'cli') {
            return;
        }
        static $ran = false;
        if ($ran) {
            return;
        }
        $ran = true;

        // A module already recorded this request explicitly.
        if (activity_log_was_explicit()) {
            return;
        }

        $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if ($method !== 'POST' && $method !== 'GET') {
            return;
        }

        $scriptName = (string)($_SERVER['SCRIPT_NAME'] ?? ($_SERVER['PHP_SELF'] ?? ''));
        $script = basename($scriptName);
        if ($script === '') {
            return;
        }

        // Only authenticated activity has an author worth recording.
        if (empty($_SESSION['user_id'])) {
            return;
        }

        // Skip helper / API / maintenance / polling endpoints (noise, not actions).
        if (preg_match('#/ajax/#i', $scriptName)) {
            return;
        }
        if (preg_match('/^(api_|get_|check_|debug_|fix_|test_|_test|import_|export_|print_|download_|ajax_)/i', $script)) {
            return;
        }
        if (in_array($script, ['logs.php', 'router.php', 'logout.php', 'index.php'], true)) {
            return;
        }

        $slug = preg_replace('/\.php$/i', '', $script);
        $pageLabel = ucwords(str_replace(['_', '-'], ' ', (string)$slug));
        $categories = activity_log_page_categories();
        $category = $categories[$slug] ?? 'other';

        if ($method === 'POST') {
            $verbRaw = (string)($_POST['action'] ?? $_POST['submit'] ?? $_POST['do'] ?? $_POST['task'] ?? $_POST['op'] ?? $_POST['save'] ?? '');
            $verb = activity_log_normalize_verb($verbRaw);
            $actionKey = $slug . '.' . $verb;
            $summary = activity_log_post_summary($_POST);
            $description = $pageLabel . ' — ' . $summary;
            $entityId = isset($_POST['id']) ? (int)$_POST['id'] : null;
        } else {
            $actionKey = $slug . '.view';
            $description = 'Opened ' . $pageLabel;
            $entityId = null;
        }

        try {
            $db = (new Database())->connect();
            if (!$db instanceof PDO) {
                return;
            }
            activity_log($db, $actionKey, $description, [
                'category'    => $category,
                'entity_type' => $slug,
                'entity_id'   => $entityId,
            ]);
        } catch (Throwable $e) {
            // Never let logging break the response.
        }
    }

    /**
     * Build the WHERE clause + params for a set of filters.
     *
     * @return array{0: string[], 1: array}
     */
    function activity_logs_where(array $filters): array
    {
        $where  = [];
        $params = [];

        if (!empty($filters['category'])) {
            $where[]  = 'category = ?';
            $params[] = $filters['category'];
        }
        if (!empty($filters['user'])) {
            $where[]  = 'user_name = ?';
            $params[] = $filters['user'];
        }
        if (!empty($filters['search'])) {
            $like = '%' . strtolower((string)$filters['search']) . '%';
            $where[] = '(LOWER(description) LIKE ? OR LOWER(action) LIKE ? OR LOWER(user_name) LIKE ?)';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }
        if (!empty($filters['from'])) {
            $where[]  = 'created_at >= ?';
            $params[] = $filters['from'] . ' 00:00:00';
        }
        if (!empty($filters['to'])) {
            $where[]  = 'created_at <= ?';
            $params[] = $filters['to'] . ' 23:59:59';
        }

        return [$where, $params];
    }

    /**
     * Fetch activity rows newest-first.
     */
    function activity_logs_query(PDO $db, array $filters = [], int $limit = 50, int $offset = 0): array
    {
        [$where, $params] = activity_logs_where($filters);
        $sql = 'SELECT * FROM activity_logs';
        if ($where) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY created_at DESC, id DESC LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset);

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Count activity rows for a set of filters.
     */
    function activity_logs_count(PDO $db, array $filters = []): int
    {
        [$where, $params] = activity_logs_where($filters);
        $sql = 'SELECT COUNT(*) FROM activity_logs';
        if ($where) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        return (int)$stmt->fetchColumn();
    }

    /**
     * Distinct user names seen in the log (for the filter dropdown).
     */
    function activity_logs_users(PDO $db): array
    {
        try {
            $rows = $db->query("SELECT DISTINCT user_name FROM activity_logs WHERE user_name IS NOT NULL AND user_name <> '' ORDER BY user_name")->fetchAll(PDO::FETCH_COLUMN);
            return $rows ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * Quick headline numbers for the Logs page.
     *
     * @return array{total:int, today:int, week:int, users:int}
     */
    function activity_logs_summary(PDO $db): array
    {
        $out = ['total' => 0, 'today' => 0, 'week' => 0, 'users' => 0];
        try {
            activity_log_ensure_table($db);
            $out['total'] = (int)$db->query("SELECT COUNT(*) FROM activity_logs")->fetchColumn();
            $out['today'] = (int)$db->query("SELECT COUNT(*) FROM activity_logs WHERE created_at >= CURRENT_DATE")->fetchColumn();
            $weekStmt = $db->prepare("SELECT COUNT(*) FROM activity_logs WHERE created_at >= ?");
            $weekStmt->execute([date('Y-m-d', strtotime('-7 days')) . ' 00:00:00']);
            $out['week']  = (int)$weekStmt->fetchColumn();
            $out['users'] = (int)$db->query("SELECT COUNT(*) FROM users")->fetchColumn();
        } catch (Throwable $e) {
            // Return zeros.
        }
        return $out;
    }

    /**
     * Short, readable label for an action key, e.g. "user.create" => "User created".
     */
    function activity_log_action_label(string $action): string
    {
        $labels = [
            'auth.login'         => 'Signed in',
            'auth.login_failed'  => 'Failed sign-in',
            'auth.logout'        => 'Signed out',
            'user.create'        => 'User created',
            'user.update'        => 'User updated',
            'user.delete'        => 'User deleted',
            'user.password'      => 'Password reset',
        ];
        if (isset($labels[$action])) {
            return $labels[$action];
        }

        // Auto-logged keys look like "<page>.<verb>" — label by the verb.
        $dot = strrpos($action, '.');
        $verb = $dot === false ? $action : substr($action, $dot + 1);
        $verbs = [
            'create' => 'Created', 'update' => 'Updated', 'delete' => 'Deleted',
            'submit' => 'Submitted', 'view' => 'Viewed page',
            'login' => 'Signed in', 'logout' => 'Signed out', 'login_failed' => 'Failed sign-in',
        ];
        if (isset($verbs[$verb])) {
            return $verbs[$verb];
        }

        return ucfirst(str_replace(['.', '_'], ' ', $action));
    }
}
