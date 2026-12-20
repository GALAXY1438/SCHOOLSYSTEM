<?php
/**
 * File Organization — shared data layer.
 *
 * A simple register of the school's files/folders so documents can be traced:
 * what the file is, where it is kept, who is responsible for it and whether it
 * is still open. Created on demand so existing installs upgrade themselves.
 */

if (!function_exists('files_statuses')) {
    /** Status labels for a file record. */
    function files_statuses(): array
    {
        return [
            'open'     => 'Open',
            'pending'  => 'Pending',
            'closed'   => 'Closed',
            'archived' => 'Archived',
        ];
    }
}

if (!function_exists('files_categories')) {
    /** Suggested file categories (free text is also allowed). */
    function files_categories(): array
    {
        return [
            'Administrative',
            'Academic',
            'Finance',
            'Human Resource',
            'Students',
            'Procurement',
            'Correspondence',
            'Legal',
            'Other',
        ];
    }
}

if (!function_exists('files_status_class')) {
    /** Badge modifier for a file status. */
    function files_status_class(string $status): string
    {
        switch ($status) {
            case 'closed':   return 'file-badge-ok';
            case 'archived': return 'file-badge-no';
            case 'pending':  return 'file-badge-wait';
            default:         return 'file-badge-open';
        }
    }
}

if (!function_exists('files_ensure')) {
    /** Create the file-records table and permissions once per request. */
    function files_ensure(PDO $db): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;

        try {
            files_ensure_table($db);
        } catch (Throwable $e) {
            error_log('files_ensure_table failed: ' . $e->getMessage());
        }

        try {
            files_ensure_permissions($db);
        } catch (Throwable $e) {
            error_log('files_ensure_permissions failed: ' . $e->getMessage());
        }
    }
}

if (!function_exists('files_ensure_table')) {
    function files_ensure_table(PDO $db): void
    {
        $isMysql = defined('DB_DRIVER') && DB_DRIVER === 'mysql';
        $pk = $isMysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'SERIAL PRIMARY KEY';
        $engine = $isMysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';

        $db->exec("CREATE TABLE IF NOT EXISTS file_records (
            id $pk,
            file_no VARCHAR(60) DEFAULT NULL,
            title VARCHAR(200) NOT NULL,
            category VARCHAR(80) DEFAULT NULL,
            department VARCHAR(120) DEFAULT NULL,
            location VARCHAR(160) DEFAULT NULL,
            custodian VARCHAR(160) DEFAULT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'open',
            opened_date DATE DEFAULT NULL,
            due_date DATE DEFAULT NULL,
            notes TEXT DEFAULT NULL,
            created_by INTEGER DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT NULL
        )$engine");
    }
}

if (!function_exists('files_ensure_permissions')) {
    /**
     * Seed the File Organization permissions and grant them to the system role
     * (super admin) plus any admin-like role. Existing grants are never removed.
     */
    function files_ensure_permissions(PDO $db): void
    {
        $wanted = [
            ['View Files',   'files.view',   'Files', 'Open the file organization register'],
            ['Manage Files', 'files.manage', 'Files', 'Add, edit and remove file records'],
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
                                      OR UPPER(role_name) LIKE '%ADMIN%'
                                      OR UPPER(role_name) LIKE '%SECRETAR%'")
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

if (!function_exists('files_all')) {
    /**
     * File records with optional search term and status filter.
     *
     * @return array<int,array<string,mixed>>
     */
    function files_all(PDO $db, string $q = '', string $status = ''): array
    {
        $sql = "SELECT * FROM file_records WHERE 1 = 1";
        $params = [];

        if ($q !== '') {
            $sql .= " AND (LOWER(title) LIKE LOWER(?) OR LOWER(file_no) LIKE LOWER(?)
                        OR LOWER(department) LIKE LOWER(?) OR LOWER(custodian) LIKE LOWER(?)
                        OR LOWER(location) LIKE LOWER(?) OR LOWER(category) LIKE LOWER(?))";
            $like = '%' . $q . '%';
            $params = array_merge($params, [$like, $like, $like, $like, $like, $like]);
        }

        if ($status !== '' && isset(files_statuses()[$status])) {
            $sql .= " AND status = ?";
            $params[] = $status;
        }

        $sql .= " ORDER BY id DESC LIMIT 500";

        try {
            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            return [];
        }
    }
}

if (!function_exists('files_departments')) {
    /** Department names for the file form dropdown, falling back to staff values. */
    function files_departments(PDO $db): array
    {
        $names = [];
        if (function_exists('departments_names')) {
            $names = departments_names($db);
        }
        if (empty($names)) {
            try {
                $names = $db->query("SELECT DISTINCT department FROM staff
                    WHERE department IS NOT NULL AND department <> ''
                    ORDER BY department")->fetchAll(PDO::FETCH_COLUMN);
            } catch (Throwable $e) {
                $names = [];
            }
        }
        return $names;
    }
}
