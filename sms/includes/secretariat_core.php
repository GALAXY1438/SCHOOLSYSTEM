<?php
/**
 * Secretariat — shared data layer.
 *
 * The Secretariat desk looks after front-office work that the rest of the
 * system does not cover: recording visitors who come to see someone, and
 * organising / scheduling meetings (with agendas, attendees and minutes).
 *
 * Everything is created on demand so an existing install upgrades itself the
 * first time a Secretariat page (or the menu) is loaded.
 */

if (!function_exists('secretariat_visitor_statuses')) {
    function secretariat_visitor_statuses(): array
    {
        return [
            'in'  => 'Signed in',
            'out' => 'Checked out',
        ];
    }
}

if (!function_exists('secretariat_meeting_statuses')) {
    function secretariat_meeting_statuses(): array
    {
        return [
            'scheduled' => 'Scheduled',
            'completed' => 'Completed',
            'cancelled' => 'Cancelled',
        ];
    }
}

if (!function_exists('secretariat_ensure')) {
    /**
     * Create the Secretariat tables and permissions once per request.
     */
    function secretariat_ensure(PDO $db): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;

        try {
            secretariat_ensure_tables($db);
        } catch (Throwable $e) {
            error_log('secretariat_ensure_tables failed: ' . $e->getMessage());
        }

        try {
            secretariat_ensure_permissions($db);
        } catch (Throwable $e) {
            error_log('secretariat_ensure_permissions failed: ' . $e->getMessage());
        }
    }
}

if (!function_exists('secretariat_ensure_tables')) {
    function secretariat_ensure_tables(PDO $db): void
    {
        $isMysql = defined('DB_DRIVER') && DB_DRIVER === 'mysql';
        $pk = $isMysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'SERIAL PRIMARY KEY';

        $engine = $isMysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';

        $db->exec("CREATE TABLE IF NOT EXISTS visitors (
            id $pk,
            full_name VARCHAR(160) NOT NULL,
            phone VARCHAR(40) DEFAULT NULL,
            id_number VARCHAR(60) DEFAULT NULL,
            organization VARCHAR(160) DEFAULT NULL,
            purpose VARCHAR(200) DEFAULT NULL,
            person_to_visit VARCHAR(160) DEFAULT NULL,
            department VARCHAR(120) DEFAULT NULL,
            badge_no VARCHAR(40) DEFAULT NULL,
            visit_date DATE NOT NULL DEFAULT CURRENT_DATE,
            time_in TIME DEFAULT NULL,
            time_out TIME DEFAULT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'in',
            notes TEXT DEFAULT NULL,
            recorded_by INTEGER DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        )$engine");

        $db->exec("CREATE TABLE IF NOT EXISTS secretariat_meetings (
            id $pk,
            title VARCHAR(200) NOT NULL,
            agenda TEXT DEFAULT NULL,
            venue VARCHAR(160) DEFAULT NULL,
            meeting_date DATE NOT NULL DEFAULT CURRENT_DATE,
            start_time TIME DEFAULT NULL,
            end_time TIME DEFAULT NULL,
            organizer VARCHAR(160) DEFAULT NULL,
            attendees TEXT DEFAULT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'scheduled',
            minutes TEXT DEFAULT NULL,
            created_by INTEGER DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT NULL
        )$engine");
    }
}

if (!function_exists('secretariat_ensure_permissions')) {
    /**
     * Make sure the Secretariat permissions exist and are held by the system
     * role (super admin) plus any role that looks like a secretary, so the
     * module works out of the box. Existing grants are never removed.
     */
    function secretariat_ensure_permissions(PDO $db): void
    {
        $wanted = [
            ['View Secretariat', 'secretariat.view',     'Secretariat', 'Open the Secretariat desk (visitors and meetings)'],
            ['Manage Visitors',  'secretariat.visitors', 'Secretariat', 'Record and manage visitor entries'],
            ['Manage Meetings',  'secretariat.meetings', 'Secretariat', 'Schedule and manage meetings'],
        ];

        foreach ($wanted as [$name, $key, $module, $description]) {
            $stmt = $db->prepare("SELECT id FROM permissions WHERE permission_key = ?");
            $stmt->execute([$key]);
            $permId = $stmt->fetchColumn();

            if (!$permId) {
                $nextId = (int)$db->query("SELECT COALESCE(MAX(id), 0) + 1 FROM permissions")->fetchColumn();
                $db->prepare("INSERT INTO permissions (id, permission_name, permission_key, module, description) VALUES (?, ?, ?, ?, ?)")
                   ->execute([$nextId, $name, $key, $module, $description]);
                $permId = $nextId;
            }

            $roleIds = $db->query("SELECT id FROM roles
                                   WHERE is_system_role = 1
                                      OR UPPER(role_name) LIKE '%SECRETAR%'
                                      OR UPPER(role_name) LIKE '%RECEPTION%'
                                      OR UPPER(role_name) LIKE '%ADMIN%'")
                          ->fetchAll(PDO::FETCH_COLUMN);

            foreach ($roleIds as $roleId) {
                $chk = $db->prepare("SELECT 1 FROM role_permissions WHERE role_id = ? AND permission_id = ?");
                $chk->execute([$roleId, $permId]);
                if ($chk->fetchColumn()) {
                    continue;
                }
                $linkId = (int)$db->query("SELECT COALESCE(MAX(id), 0) + 1 FROM role_permissions")->fetchColumn();
                $db->prepare("INSERT INTO role_permissions (id, role_id, permission_id) VALUES (?, ?, ?)")
                   ->execute([$linkId, $roleId, $permId]);
            }
        }
    }
}

if (!function_exists('secretariat_meeting_status_class')) {
    /** Badge modifier for a meeting status. */
    function secretariat_meeting_status_class(string $status): string
    {
        switch ($status) {
            case 'completed': return 'sec-badge-ok';
            case 'cancelled': return 'sec-badge-no';
            default:          return 'sec-badge-wait';
        }
    }
}

if (!function_exists('secretariat_visitor_status_class')) {
    /** Badge modifier for a visitor status. */
    function secretariat_visitor_status_class(string $status): string
    {
        return $status === 'out' ? 'sec-badge-no' : 'sec-badge-ok';
    }
}

if (!function_exists('secretariat_send_thankyou_sms')) {
    /**
     * Send the visitor a thank-you SMS on check-out, using whatever SMS
     * provider is configured under Settings → SMS. Never throws — returns a
     * short note (empty when there was nothing to send) for the flash message.
     */
    function secretariat_send_thankyou_sms(PDO $db, array $visitor): string
    {
        $phone = trim((string)($visitor['phone'] ?? ''));
        if ($phone === '') {
            return '';
        }

        require_once __DIR__ . '/sms_wrapper.php';

        $school_name = '';
        if (function_exists('getSchoolSettings')) {
            $settings = getSchoolSettings();
            $school_name = trim((string)($settings['school_name'] ?? ''));
        }
        if ($school_name === '') {
            $school_name = 'the school';
        }

        $name = trim((string)($visitor['full_name'] ?? '')) ?: 'Visitor';
        $message = 'Hello ' . $name . ', thank you for visiting ' . $school_name
                 . '. We appreciate your time.';

        try {
            $result = sendSingleSMSWithBalance($db, (int)($_SESSION['user_id'] ?? 0), $phone, $message);
            if (!empty($result['success'])) {
                return ' Thank-you SMS sent to ' . $phone . '.';
            }
            return ' (Thank-you SMS not sent: ' . ($result['error'] ?? 'unknown reason') . ')';
        } catch (Throwable $e) {
            return ' (Thank-you SMS not sent: ' . $e->getMessage() . ')';
        }
    }
}
