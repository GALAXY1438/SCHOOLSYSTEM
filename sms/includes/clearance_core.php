<?php
/**
 * Clearance — shared data layer.
 *
 * The Clearance desk records the process of a student or alumnus leaving /
 * clearing with the school: it tracks the departments that must sign off,
 * issues the clearance certificate, good-conduct and school-leaving
 * certificates, notifies the parent by SMS, and keeps an alumni register of
 * the certificates collected (with a signature line for the hard copy).
 *
 * Everything is created on demand so an existing install upgrades itself the
 * first time a Clearance page (or the menu) is loaded.
 */

if (!function_exists('clearance_types')) {
    /** Clearance reasons handled by the desk. */
    function clearance_types(): array
    {
        return [
            'transfer'       => 'Transfer',
            'school_leaving' => 'School Leaving',
            'graduation'     => 'Graduation',
            'alumni'         => 'Alumni',
        ];
    }
}

if (!function_exists('clearance_type_label')) {
    function clearance_type_label(string $type): string
    {
        $types = clearance_types();
        return $types[$type] ?? ucfirst(str_replace('_', ' ', $type));
    }
}

if (!function_exists('clearance_certificate_types')) {
    /** Certificates the desk can print / record as collected. */
    function clearance_certificate_types(): array
    {
        return [
            'clearance'      => 'Clearance Certificate',
            'good_conduct'   => 'Good Conduct',
            'school_leaving' => 'School Leaving Certificate',
        ];
    }
}

if (!function_exists('clearance_certificate_label')) {
    function clearance_certificate_label(string $type): string
    {
        $types = clearance_certificate_types();
        return $types[$type] ?? ucfirst(str_replace('_', ' ', $type));
    }
}

if (!function_exists('clearance_statuses')) {
    function clearance_statuses(): array
    {
        return [
            'pending'  => 'Pending',
            'cleared'  => 'Cleared',
            'rejected' => 'Rejected',
        ];
    }
}

if (!function_exists('clearance_status_class')) {
    /** Badge modifier for a clearance status. */
    function clearance_status_class(string $status): string
    {
        switch ($status) {
            case 'cleared':  return 'clr-badge-ok';
            case 'rejected': return 'clr-badge-no';
            default:         return 'clr-badge-wait';
        }
    }
}

if (!function_exists('clearance_default_departments')) {
    /**
     * Departments that must sign a clearance form. Used when the school has
     * not maintained a departments list yet, so the form is always complete.
     */
    function clearance_default_departments(): array
    {
        return [
            'Class Teacher',
            'Finance / Bursar',
            'Library',
            'Boarding / House',
            'Games & Sports',
            'Discipline',
            'Laboratory / Science',
            'Academic Office',
        ];
    }
}

if (!function_exists('clearance_department_names')) {
    /** Departments to list on the clearance form (live list, with fallback). */
    function clearance_department_names(PDO $db): array
    {
        $names = [];
        if (function_exists('departments_names')) {
            try {
                $names = departments_names($db);
            } catch (Throwable $e) {
                $names = [];
            }
        }
        $names = array_values(array_filter(array_map('trim', (array)$names), static fn($n) => $n !== ''));
        if (empty($names)) {
            $names = clearance_default_departments();
        }
        return $names;
    }
}

if (!function_exists('clearance_ensure')) {
    /**
     * Create the Clearance tables and permissions once per request.
     */
    function clearance_ensure(PDO $db): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;

        try {
            clearance_ensure_tables($db);
        } catch (Throwable $e) {
            error_log('clearance_ensure_tables failed: ' . $e->getMessage());
        }

        try {
            clearance_ensure_permissions($db);
        } catch (Throwable $e) {
            error_log('clearance_ensure_permissions failed: ' . $e->getMessage());
        }
    }
}

if (!function_exists('clearance_ensure_tables')) {
    function clearance_ensure_tables(PDO $db): void
    {
        $isMysql = defined('DB_DRIVER') && DB_DRIVER === 'mysql';
        $pk = $isMysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'SERIAL PRIMARY KEY';
        $engine = $isMysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';

        // Main clearance / transfer / alumni record.
        $db->exec("CREATE TABLE IF NOT EXISTS clearances (
            id $pk,
            student_id INTEGER DEFAULT NULL,
            student_name VARCHAR(200) NOT NULL,
            admission_number VARCHAR(60) DEFAULT NULL,
            upi_number VARCHAR(60) DEFAULT NULL,
            class_name VARCHAR(120) DEFAULT NULL,
            clearance_type VARCHAR(40) NOT NULL DEFAULT 'transfer',
            reason VARCHAR(200) DEFAULT NULL,
            destination VARCHAR(200) DEFAULT NULL,
            parent_phone VARCHAR(40) DEFAULT NULL,
            request_date DATE NOT NULL DEFAULT CURRENT_DATE,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            cleared_date DATE DEFAULT NULL,
            sms_sent INTEGER NOT NULL DEFAULT 0,
            notes TEXT DEFAULT NULL,
            created_by INTEGER DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT NULL
        )$engine");

        // Per-department sign-off for a clearance.
        $db->exec("CREATE TABLE IF NOT EXISTS clearance_departments (
            id $pk,
            clearance_id INTEGER NOT NULL,
            department VARCHAR(160) NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            remarks VARCHAR(255) DEFAULT NULL,
            cleared_by INTEGER DEFAULT NULL,
            cleared_at TIMESTAMP DEFAULT NULL
        )$engine");

        // Uploaded custom certificate forms (school's own layout).
        $db->exec("CREATE TABLE IF NOT EXISTS clearance_templates (
            id $pk,
            certificate_type VARCHAR(40) NOT NULL,
            form_name VARCHAR(160) DEFAULT NULL,
            file_path VARCHAR(255) NOT NULL,
            is_active INTEGER NOT NULL DEFAULT 1,
            uploaded_by INTEGER DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        )$engine");

        // Alumni register of certificates collected (signed for on the hard copy).
        $db->exec("CREATE TABLE IF NOT EXISTS clearance_collections (
            id $pk,
            clearance_id INTEGER DEFAULT NULL,
            student_name VARCHAR(200) NOT NULL,
            admission_number VARCHAR(60) DEFAULT NULL,
            certificate_type VARCHAR(40) NOT NULL,
            copies INTEGER NOT NULL DEFAULT 1,
            collected_by VARCHAR(200) DEFAULT NULL,
            collector_id_number VARCHAR(60) DEFAULT NULL,
            collector_phone VARCHAR(40) DEFAULT NULL,
            signature VARCHAR(200) DEFAULT NULL,
            collected_date DATE NOT NULL DEFAULT CURRENT_DATE,
            issued_by INTEGER DEFAULT NULL,
            remarks VARCHAR(255) DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        )$engine");
    }
}

if (!function_exists('clearance_ensure_permissions')) {
    /**
     * Make sure the Clearance permissions exist and are held by the system
     * role (super admin) plus any role that looks like a secretary / admin,
     * so the module works out of the box. Existing grants are never removed.
     */
    function clearance_ensure_permissions(PDO $db): void
    {
        $wanted = [
            ['View Clearance',  'clearance.view',   'Clearance', 'Open the Clearance desk (transfers, certificates and alumni)'],
            ['Manage Clearance', 'clearance.manage', 'Clearance', 'Record clearances, sign off departments, issue certificates and notify parents'],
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

if (!function_exists('clearance_student_phone')) {
    /**
     * Best phone number for the student's parent / guardian, or '' when none
     * is on file.
     */
    function clearance_student_phone(PDO $db, $student_id): string
    {
        $student_id = (int)$student_id;
        if ($student_id <= 0) {
            return '';
        }
        try {
            $stmt = $db->prepare("SELECT p.phone
                FROM student_parents sp
                JOIN parents p ON sp.parent_id = p.id
                WHERE sp.student_id = ? AND p.phone IS NOT NULL AND p.phone <> ''
                ORDER BY sp.is_primary DESC
                LIMIT 1");
            $stmt->execute([$student_id]);
            return trim((string)$stmt->fetchColumn());
        } catch (Throwable $e) {
            return '';
        }
    }
}

if (!function_exists('clearance_send_cleared_sms')) {
    /**
     * Tell the parent the student has been cleared. Never throws — returns a
     * short note (empty when there was nothing to send) for the flash message.
     */
    function clearance_send_cleared_sms(PDO $db, array $clearance): string
    {
        $phone = trim((string)($clearance['parent_phone'] ?? ''));
        if ($phone === '') {
            return ' No SMS sent — the parent has no phone number on file.';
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

        $name = trim((string)($clearance['student_name'] ?? '')) ?: 'the student';
        $message = 'Dear parent, ' . $name . ' has been fully cleared by ' . $school_name
                 . '. You may now collect the certificates from the school office. Thank you.';

        try {
            $result = sendSingleSMSWithBalance($db, (int)($_SESSION['user_id'] ?? 0), $phone, $message);
            if (!empty($result['success'])) {
                return ' SMS sent to ' . $phone . '.';
            }
            return ' (SMS not sent: ' . ($result['error'] ?? 'unknown reason') . ')';
        } catch (Throwable $e) {
            return ' (SMS not sent: ' . $e->getMessage() . ')';
        }
    }
}

if (!function_exists('clearance_active_template')) {
    /** The school's active uploaded form for a certificate type, or null. */
    function clearance_active_template(PDO $db, string $type): ?array
    {
        try {
            $stmt = $db->prepare("SELECT * FROM clearance_templates
                WHERE certificate_type = ? AND is_active = 1
                ORDER BY id DESC LIMIT 1");
            $stmt->execute([$type]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return $row ?: null;
        } catch (Throwable $e) {
            return null;
        }
    }
}
