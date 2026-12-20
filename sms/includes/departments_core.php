<?php
/**
 * Departments — master list.
 *
 * Shared by HR (where they are maintained) and the Secretariat desk (visitor
 * dropdown). The table is created on demand and seeded once from any
 * departments already recorded against staff, so nothing is lost.
 */

if (!function_exists('departments_ensure')) {
    function departments_ensure(PDO $db): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;

        try {
            departments_ensure_table($db);
        } catch (Throwable $e) {
            error_log('departments_ensure_table failed: ' . $e->getMessage());
        }

        try {
            departments_ensure_permission($db);
        } catch (Throwable $e) {
            error_log('departments_ensure_permission failed: ' . $e->getMessage());
        }
    }
}

if (!function_exists('departments_ensure_table')) {
    function departments_ensure_table(PDO $db): void
    {
        $isMysql = defined('DB_DRIVER') && DB_DRIVER === 'mysql';
        $pk = $isMysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'SERIAL PRIMARY KEY';
        $engine = $isMysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';

        $db->exec("CREATE TABLE IF NOT EXISTS departments (
            id $pk,
            name VARCHAR(120) NOT NULL,
            head VARCHAR(160) DEFAULT NULL,
            description TEXT DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        )$engine");

        // Seed once from departments already recorded on staff.
        $count = (int)$db->query("SELECT COUNT(*) FROM departments")->fetchColumn();
        if ($count === 0) {
            try {
                $existing = $db->query("SELECT DISTINCT department FROM staff
                    WHERE department IS NOT NULL AND department <> ''")->fetchAll(PDO::FETCH_COLUMN);
                $ins = $db->prepare("INSERT INTO departments (name) VALUES (?)");
                foreach ($existing as $name) {
                    $name = trim((string)$name);
                    if ($name !== '') {
                        $ins->execute([$name]);
                    }
                }
            } catch (Throwable $e) {
                // staff table may not exist yet — nothing to seed.
            }
        }
    }
}

if (!function_exists('departments_ensure_permission')) {
    function departments_ensure_permission(PDO $db): void
    {
        $key = 'hr.departments';
        $stmt = $db->prepare("SELECT id FROM permissions WHERE permission_key = ?");
        $stmt->execute([$key]);
        $permId = $stmt->fetchColumn();

        if (!$permId) {
            $nextId = (int)$db->query("SELECT COALESCE(MAX(id), 0) + 1 FROM permissions")->fetchColumn();
            $db->prepare("INSERT INTO permissions (id, permission_name, permission_key, module, description) VALUES (?, ?, ?, ?, ?)")
               ->execute([$nextId, 'Manage Departments', $key, 'HR', 'Add, edit and remove school departments']);
            $permId = $nextId;
        }

        $roleIds = $db->query("SELECT id FROM roles
                               WHERE is_system_role = 1
                                  OR UPPER(role_name) LIKE '%ADMIN%'
                                  OR UPPER(role_name) LIKE '%HR%'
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

if (!function_exists('departments_all')) {
    /** All departments with the number of staff currently assigned to each. */
    function departments_all(PDO $db): array
    {
        try {
            $rows = $db->query("SELECT * FROM departments ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            return [];
        }

        $counts = [];
        try {
            $res = $db->query("SELECT department, COUNT(*) AS c FROM staff
                               WHERE department IS NOT NULL AND department <> ''
                               GROUP BY department")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($res as $r) {
                $counts[trim((string)$r['department'])] = (int)$r['c'];
            }
        } catch (Throwable $e) {
            // staff table unavailable — counts stay zero.
        }

        foreach ($rows as &$row) {
            $row['staff_count'] = $counts[trim((string)$row['name'])] ?? 0;
        }
        unset($row);

        return $rows;
    }
}

if (!function_exists('departments_names')) {
    /** Plain list of department names, used by dropdowns. */
    function departments_names(PDO $db): array
    {
        try {
            return $db->query("SELECT name FROM departments
                               WHERE name IS NOT NULL AND name <> ''
                               ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
        } catch (Throwable $e) {
            return [];
        }
    }
}
