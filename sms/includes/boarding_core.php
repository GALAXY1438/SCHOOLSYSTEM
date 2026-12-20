<?php
/**
 * Boarding — shared data layer.
 *
 * Boarding is its own module (hostels, rooms & beds, wardens, boarders and
 * bed assignments). The tables themselves are created on demand by
 * boarding_management.php (bm_ensure_schema); this file only seeds the module
 * permissions so Boarding is always listed in Roles & Permissions.
 */

if (!function_exists('boarding_ensure_permissions')) {
    /**
     * Seed the Boarding permissions and grant them to the system role
     * (super admin) plus any admin/warden/boarding-like role. Existing grants
     * are never removed.
     */
    function boarding_ensure_permissions(PDO $db): void
    {
        $wanted = [
            ['View Boarding',   'boarding.view',   'Boarding', 'Open hostels, rooms, boarders and assignments'],
            ['Manage Hostels',  'boarding.manage', 'Boarding', 'Add, edit and remove hostels, rooms and beds'],
            ['Assign Boarders', 'boarding.assign', 'Boarding', 'Assign boarders to beds and set hostel wardens'],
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
                                      OR UPPER(role_name) LIKE '%WARDEN%'
                                      OR UPPER(role_name) LIKE '%BOARDING%'")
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
