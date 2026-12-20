<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';
require_once 'includes/secretariat_core.php';
require_once 'includes/files_core.php';
require_once 'includes/library_core.php';
require_once 'includes/boarding_core.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();
ensure_users_role_length($db);

// Make sure the Secretariat permissions exist before roles are edited, so the
// module is always available in Roles & Permissions.
try {
    secretariat_ensure($db);
} catch (Throwable $e) {
    // Ignore — role management still works without it.
}

// Same for the File Organization permissions.
try {
    files_ensure($db);
} catch (Throwable $e) {
    // Ignore — role management still works without it.
}

// And the Library permissions.
try {
    library_ensure($db);
} catch (Throwable $e) {
    // Ignore — role management still works without it.
}

// And the Boarding permissions.
try {
    boarding_ensure_permissions($db);
} catch (Throwable $e) {
    // Ignore — role management still works without it.
}

// Those seeders insert rows with explicit ids, which leaves the id sequences
// behind. Put them back in step so adding a role cannot collide with an
// existing id.
ensure_sequence_synced($db, 'permissions');
ensure_sequence_synced($db, 'role_permissions');
ensure_sequence_synced($db, 'roles');

$message = '';
$message_type = '';
$active_tab = in_array($_GET['tab'] ?? '', ['roles', 'users', 'permissions'], true) ? $_GET['tab'] : 'roles';

// Base roles a super admin may assign to a staff account (users.role).
$pm_base_roles = [
    'admin'         => 'Admin',
    'teacher'       => 'Teacher',
    'accountant'    => 'Accountant',
    'librarian'     => 'Librarian',
    'nurse'         => 'Nurse',
    'security'      => 'Security',
    'support_staff' => 'Support Staff',
    'custom'        => 'Custom (roles below)',
];

function pm_clean($value): string
{
    return trim(strip_tags((string)$value));
}

function pm_permission_ids(array $raw): array
{
    $ids = [];
    foreach ($raw as $id) {
        $id = (int)$id;
        if ($id > 0) {
            $ids[$id] = $id;
        }
    }
    return array_values($ids);
}

function pm_existing_ids($db, string $table, array $raw): array
{
    if (!in_array($table, ['permissions', 'roles'], true)) {
        return [];
    }
    $ids = pm_permission_ids($raw);
    if (!$ids) {
        return [];
    }
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $db->prepare("SELECT id FROM $table WHERE id IN ($placeholders)");
    $stmt->execute($ids);
    return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

function pm_role_name_exists($db, string $name, int $ignoreId = 0): bool
{
    $stmt = $db->prepare("SELECT id FROM roles WHERE LOWER(role_name) = LOWER(?) AND id <> ? LIMIT 1");
    $stmt->execute([$name, $ignoreId]);
    return (bool)$stmt->fetchColumn();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    switch ($action) {
        case 'create_role':
            $role_name = pm_clean($_POST['role_name'] ?? '');
            $description = pm_clean($_POST['description'] ?? '');
            $permission_ids = pm_existing_ids($db, 'permissions', $_POST['permissions'] ?? []);
            $create_user = ($_POST['create_user'] ?? '') === '1';

            if ($role_name === '') {
                $message = "Role name is required.";
                $message_type = 'error';
                break;
            }

            if (pm_role_name_exists($db, $role_name)) {
                $message = "A role named \"$role_name\" already exists.";
                $message_type = 'error';
                break;
            }

            $username = pm_clean($_POST['username'] ?? '');
            $email = pm_clean($_POST['email'] ?? '');
            $password = (string)($_POST['password'] ?? '');
            $confirm = (string)($_POST['confirm_password'] ?? '');

            if ($create_user) {
                if ($username === '' || $email === '' || $password === '') {
                    $message = "Username, email and password are required to create the user account.";
                    $message_type = 'error';
                    break;
                }
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $message = "Enter a valid email address for the new user.";
                    $message_type = 'error';
                    break;
                }
                if (strlen($password) < 6) {
                    $message = "Password must be at least 6 characters.";
                    $message_type = 'error';
                    break;
                }
                if ($password !== $confirm) {
                    $message = "Passwords do not match.";
                    $message_type = 'error';
                    break;
                }
            }

            try {
                $db->beginTransaction();

                $stmt = $db->prepare("INSERT INTO roles (role_name, description, is_system_role) VALUES (?, ?, 0)");
                $stmt->execute([$role_name, $description]);
                $role_id = (int)$db->lastInsertId();

                if ($permission_ids) {
                    $stmt = $db->prepare("INSERT INTO role_permissions (role_id, permission_id) VALUES (?, ?)");
                    foreach ($permission_ids as $permission_id) {
                        $stmt->execute([$role_id, $permission_id]);
                    }
                }

                if ($create_user) {
                    $stmt = $db->prepare("SELECT id FROM users WHERE username = ? OR email = ? LIMIT 1");
                    $stmt->execute([$username, $email]);
                    if ($stmt->fetchColumn()) {
                        throw new Exception("A user with that username or email already exists.");
                    }

                    $stmt = $db->prepare("INSERT INTO users (username, email, password, full_name, role, status) VALUES (?, ?, ?, ?, 'custom', 'active')");
                    $stmt->execute([$username, $email, password_hash($password, PASSWORD_DEFAULT), $username]);
                    $user_id = (int)$db->lastInsertId();

                    $stmt = $db->prepare("INSERT INTO user_roles (user_id, role_id, assigned_by) VALUES (?, ?, ?)");
                    $stmt->execute([$user_id, $role_id, $_SESSION['user_id']]);
                }

                $db->commit();
                $_SESSION['permissions_flash'] = $create_user
                    ? "Role \"$role_name\" and user account \"$username\" created."
                    : "Role \"$role_name\" created with " . count($permission_ids) . " permission(s).";
                header("Location: permissions?tab=roles");
                exit;
            } catch (Exception $e) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                $message = "Could not create role: " . $e->getMessage();
                $message_type = 'error';
            }
            break;

        case 'update_role':
            $role_id = (int)($_POST['role_id'] ?? 0);
            $role_name = pm_clean($_POST['role_name'] ?? '');
            $description = pm_clean($_POST['description'] ?? '');
            $permission_ids = pm_existing_ids($db, 'permissions', $_POST['permissions'] ?? []);

            if ($role_id <= 0 || $role_name === '') {
                $message = "Role name is required.";
                $message_type = 'error';
                break;
            }

            if (pm_role_name_exists($db, $role_name, $role_id)) {
                $message = "Another role already uses the name \"$role_name\".";
                $message_type = 'error';
                break;
            }

            try {
                $db->beginTransaction();

                $stmt = $db->prepare("UPDATE roles SET role_name = ?, description = ? WHERE id = ?");
                $stmt->execute([$role_name, $description, $role_id]);
                if ($stmt->rowCount() === 0) {
                    $stmt = $db->prepare("SELECT id FROM roles WHERE id = ?");
                    $stmt->execute([$role_id]);
                    if (!$stmt->fetchColumn()) {
                        throw new Exception("Role not found.");
                    }
                }

                $stmt = $db->prepare("DELETE FROM role_permissions WHERE role_id = ?");
                $stmt->execute([$role_id]);

                if ($permission_ids) {
                    $stmt = $db->prepare("INSERT INTO role_permissions (role_id, permission_id) VALUES (?, ?)");
                    foreach ($permission_ids as $permission_id) {
                        $stmt->execute([$role_id, $permission_id]);
                    }
                }

                $db->commit();
                $_SESSION['permissions_flash'] = "Role \"$role_name\" updated.";
                header("Location: permissions?tab=roles");
                exit;
            } catch (Exception $e) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                $message = "Could not update role: " . $e->getMessage();
                $message_type = 'error';
            }
            break;

        case 'delete_role':
            $role_id = (int)($_POST['role_id'] ?? 0);

            try {
                $stmt = $db->prepare("SELECT role_name, is_system_role FROM roles WHERE id = ?");
                $stmt->execute([$role_id]);
                $role = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$role) {
                    throw new Exception("Role not found.");
                }
                if ((int)$role['is_system_role'] === 1) {
                    throw new Exception("System roles cannot be deleted.");
                }

                $db->beginTransaction();

                $stmt = $db->prepare("SELECT COUNT(*) FROM user_roles WHERE role_id = ?");
                $stmt->execute([$role_id]);
                $assigned = (int)$stmt->fetchColumn();

                $stmt = $db->prepare("DELETE FROM user_roles WHERE role_id = ?");
                $stmt->execute([$role_id]);
                $stmt = $db->prepare("DELETE FROM role_permissions WHERE role_id = ?");
                $stmt->execute([$role_id]);
                $stmt = $db->prepare("DELETE FROM roles WHERE id = ?");
                $stmt->execute([$role_id]);

                $db->commit();
                $_SESSION['permissions_flash'] = "Role \"{$role['role_name']}\" deleted" . ($assigned ? " and removed from $assigned user(s)." : ".");
                header("Location: permissions?tab=roles");
                exit;
            } catch (Exception $e) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                $message = "Could not delete role: " . $e->getMessage();
                $message_type = 'error';
            }
            break;

        case 'assign_user_role':
            $user_id = (int)($_POST['user_id'] ?? 0);
            $role_ids = pm_existing_ids($db, 'roles', $_POST['role_ids'] ?? []);

            try {
                $stmt = $db->prepare("SELECT username, role FROM users WHERE id = ?");
                $stmt->execute([$user_id]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$user) {
                    throw new Exception("User not found.");
                }
                if ($user['role'] === 'super_admin' || $user['role'] === 'parent') {
                    throw new Exception("This account cannot be given custom roles.");
                }

                $db->beginTransaction();
                $stmt = $db->prepare("DELETE FROM user_roles WHERE user_id = ?");
                $stmt->execute([$user_id]);

                if ($role_ids) {
                    $stmt = $db->prepare("INSERT INTO user_roles (user_id, role_id, assigned_by) VALUES (?, ?, ?)");
                    foreach ($role_ids as $role_id) {
                        $stmt->execute([$user_id, $role_id, $_SESSION['user_id']]);
                    }
                }
                $db->commit();

                $_SESSION['permissions_flash'] = "Roles updated for \"{$user['username']}\".";
                header("Location: permissions?tab=users");
                exit;
            } catch (Exception $e) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                $message = "Could not assign roles: " . $e->getMessage();
                $message_type = 'error';
            }
            break;

        case 'update_user':
            $user_id = (int)($_POST['user_id'] ?? 0);
            $email = pm_clean($_POST['email'] ?? '');
            $base_role = pm_clean($_POST['base_role'] ?? '');

            try {
                $stmt = $db->prepare("SELECT username, email, role FROM users WHERE id = ?");
                $stmt->execute([$user_id]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$user) {
                    throw new Exception("User not found.");
                }
                if ($user['role'] === 'super_admin') {
                    throw new Exception("The super admin account cannot be edited here.");
                }
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    throw new Exception("Enter a valid email address.");
                }
                if (!array_key_exists($base_role, $pm_base_roles)) {
                    throw new Exception("Choose a valid base role.");
                }

                $stmt = $db->prepare("SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1");
                $stmt->execute([$email, $user_id]);
                if ($stmt->fetchColumn()) {
                    throw new Exception("Another account already uses that email.");
                }

                $stmt = $db->prepare("UPDATE users SET email = ?, role = ? WHERE id = ?");
                $stmt->execute([$email, $base_role, $user_id]);

                $_SESSION['permissions_flash'] = "Account \"{$user['username']}\" updated.";
                header("Location: permissions?tab=users");
                exit;
            } catch (Exception $e) {
                $message = "Could not update user: " . $e->getMessage();
                $message_type = 'error';
            }
            break;

        case 'delete_user':
            $user_id = (int)($_POST['user_id'] ?? 0);

            try {
                if ($user_id === (int)$_SESSION['user_id']) {
                    throw new Exception("You cannot delete your own account.");
                }

                $stmt = $db->prepare("SELECT username, role FROM users WHERE id = ?");
                $stmt->execute([$user_id]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$user) {
                    throw new Exception("User not found.");
                }
                if (in_array($user['role'], ['super_admin', 'parent', 'student'], true)) {
                    throw new Exception("This account cannot be deleted from role management.");
                }

                $db->beginTransaction();
                $stmt = $db->prepare("DELETE FROM user_roles WHERE user_id = ?");
                $stmt->execute([$user_id]);
                $stmt = $db->prepare("DELETE FROM users WHERE id = ?");
                $stmt->execute([$user_id]);
                $db->commit();

                $_SESSION['permissions_flash'] = "User \"{$user['username']}\" deleted.";
                header("Location: permissions?tab=users");
                exit;
            } catch (Exception $e) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                $message = "Could not delete user: " . $e->getMessage();
                $message_type = 'error';
            }
            break;
    }
}

if ($message === '' && !empty($_SESSION['permissions_flash'])) {
    $message = $_SESSION['permissions_flash'];
    $message_type = 'success';
    unset($_SESSION['permissions_flash']);
}

$roles = $db->query("
    SELECT r.*, (SELECT COUNT(*) FROM role_permissions rp WHERE rp.role_id = r.id) AS permission_count
    FROM roles r
    ORDER BY r.is_system_role DESC, r.role_name
")->fetchAll(PDO::FETCH_ASSOC);

$permissions = $db->query("SELECT * FROM permissions ORDER BY module, permission_name")->fetchAll(PDO::FETCH_ASSOC);

$users = $db->query("
    SELECT u.id, u.username, u.email, u.role,
           GROUP_CONCAT(r.role_name SEPARATOR ', ') AS roles
    FROM users u
    LEFT JOIN user_roles ur ON u.id = ur.user_id
    LEFT JOIN roles r ON ur.role_id = r.id
    WHERE u.role NOT IN ('parent', 'student')
    GROUP BY u.id
    ORDER BY u.username
")->fetchAll(PDO::FETCH_ASSOC);

$permissions_by_module = [];
foreach ($permissions as $perm) {
    $permissions_by_module[$perm['module']][] = $perm;
}

$module_icons = [
    'Finance' => 'account_balance',
    'HR' => 'badge',
    'Students' => 'school',
    'Exams' => 'quiz',
    'Academic' => 'menu_book',
    'Secretariat' => 'how_to_reg',
    'Files' => 'folder',
    'Library' => 'library_books',
    'Boarding' => 'hotel',
    'System' => 'settings',
];

$page_title = "Permissions";
include 'includes/header.php';
?>
<style>
.pm-head { display: flex; justify-content: space-between; align-items: flex-end; gap: 16px; flex-wrap: wrap; margin-bottom: 12px; }
.pm-head h2 { margin: 0 0 3px; font-size: 20px; font-weight: 600; color: var(--mono-text); }
.pm-head p { margin: 0; font-size: 12.5px; color: var(--mono-muted); }
.pm-stats { display: flex; gap: 8px; flex-wrap: wrap; }
.pm-stat { min-width: 70px; padding: 6px 10px; background: var(--mono-surface); border: 1px solid var(--mono-border); border-radius: 8px; }
.pm-stat b { display: block; font-size: 15px; font-weight: 600; color: var(--mono-text); line-height: 1.2; }
.pm-stat span { font-size: 9.5px; font-weight: 600; letter-spacing: .4px; text-transform: uppercase; color: var(--mono-muted); }

body .card { background: var(--mono-surface) !important; border: 1px solid var(--mono-border) !important; border-radius: 10px !important; box-shadow: none !important; margin-bottom: 12px !important; }
.card-header { padding: 12px 14px; border-bottom: 1px solid var(--mono-border); display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; }
.card-title { font-size: 14px; font-weight: 600; color: var(--mono-text); margin: 0; }
.card-sub { font-size: 11.5px; color: var(--mono-muted); }
.table-container { overflow-x: auto; }

.pm-tabs { display: flex; gap: 6px; margin-bottom: 12px; flex-wrap: wrap; }
.pm-tab { height: 30px; padding: 0 12px; display: inline-flex; align-items: center; gap: 6px; border: 1px solid var(--mono-border); border-radius: 6px; background: var(--mono-surface); color: var(--mono-text-2); font-family: inherit; font-size: 12px; font-weight: 500; cursor: pointer; }
.pm-tab .mi { font-size: 16px; }
.pm-tab:hover { background: var(--mono-hover); }
.pm-tab.active { background: var(--mono-solid); border-color: var(--mono-solid); color: var(--mono-on-solid); }
.tab-content { display: none; }
.tab-content.active { display: block; }

body .data-table { width: 100%; border-collapse: collapse; }
body .data-table th { background: var(--mono-surface-2) !important; padding: 8px 12px; text-align: left; font-weight: 600; font-size: 10.5px; letter-spacing: .4px; text-transform: uppercase; color: var(--mono-muted) !important; border-bottom: 1px solid var(--mono-border) !important; }
body .data-table td { padding: 8px 12px; border-bottom: 1px solid var(--mono-border) !important; font-size: 12.5px; color: var(--mono-text); vertical-align: middle; }
body .data-table tbody tr:hover { background: var(--mono-hover) !important; }
body .data-table td[colspan] { text-align: center; color: var(--mono-muted) !important; padding: 22px 12px; }
.data-table code { font-size: 11.5px; padding: 1px 6px; border: 1px solid var(--mono-border); border-radius: 4px; background: var(--mono-surface-2); }

body .badge { display: inline-block; padding: 1px 8px; border-radius: 999px; font-size: 10px; font-weight: 600; letter-spacing: .4px; text-transform: uppercase; background: transparent !important; color: var(--mono-text-2) !important; border: 1px solid var(--mono-border) !important; }
body .badge-system { color: var(--mono-text) !important; border-color: var(--mono-border-strong) !important; }
body .badge-custom { border-style: dashed !important; }
.role-chip { display: inline-block; padding: 1px 7px; margin: 1px 3px 1px 0; border: 1px solid var(--mono-border); border-radius: 999px; font-size: 10.5px; color: var(--mono-text-2); }

body .material-btn, body .mbtn { height: 30px; padding: 0 12px; display: inline-flex; align-items: center; justify-content: center; gap: 6px; font-family: inherit; font-size: 12px; font-weight: 500; border-radius: 6px; background: transparent; color: var(--mono-text); border: 1px solid var(--mono-border-strong); cursor: pointer; text-decoration: none; }
body .material-btn:hover, body .mbtn:hover { background: var(--mono-hover); }
body .material-btn .mi, body .mbtn .mi { font-size: 16px; }
body .material-btn.primary, body .mbtn.primary { background: var(--mono-solid) !important; color: var(--mono-on-solid) !important; border-color: var(--mono-solid) !important; }
body .mbtn.ghost { border-color: var(--mono-border) !important; }

body .action-btn { height: 28px; width: 28px; padding: 0; display: inline-flex; align-items: center; justify-content: center; border: 1px solid var(--mono-border) !important; border-radius: 6px; background: var(--mono-surface) !important; color: var(--mono-text-2) !important; margin-right: 4px; cursor: pointer; }
body .action-btn:hover { background: var(--mono-hover) !important; color: var(--mono-text) !important; border-color: var(--mono-border-strong) !important; }
body .action-btn .mi { font-size: 16px; }

.pm-search { position: relative; width: 240px; max-width: 100%; }
.pm-search input { width: 100%; height: 30px; padding: 0 10px 0 32px; border: 1px solid var(--mono-border); border-radius: 6px; background: var(--mono-surface); color: var(--mono-text); font-family: inherit; font-size: 12px; box-sizing: border-box; }
.pm-search input:focus { outline: none; border-color: var(--mono-border-strong); box-shadow: 0 0 0 2px var(--mono-ring); }
.pm-search .mi { position: absolute; left: 9px; top: 50%; transform: translateY(-50%); font-size: 16px; color: var(--mono-muted); }

.alert { padding: 10px 12px; border-radius: 8px; margin-bottom: 12px; display: flex; align-items: center; gap: 8px; font-size: 12.5px; background: var(--mono-surface-2) !important; color: var(--mono-text) !important; border: 1px solid var(--mono-border) !important; border-left: 3px solid var(--mono-border-strong) !important; }
.alert .mi { font-size: 16px; }

.modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0, 0, 0, .45); z-index: 1000; align-items: center; justify-content: center; padding: 16px; }
.modal.show { display: flex; }
body .modal-content { background: var(--mono-surface) !important; border: 1px solid var(--mono-border) !important; border-radius: 10px !important; box-shadow: var(--mono-shadow); width: 92%; max-height: 90vh; overflow-y: auto; padding: 0 !important; }
#roleModal.modal .modal-content { max-width: 640px; }
#assignUserRolesModal.modal .modal-content, #deleteModal.modal .modal-content, #editUserModal.modal .modal-content { max-width: 440px; }
.modal-header { padding: 12px 14px; border-bottom: 1px solid var(--mono-border); display: flex; justify-content: space-between; align-items: center; position: sticky; top: 0; background: var(--mono-surface); z-index: 2; }
.modal-title { font-size: 14px; font-weight: 600; color: var(--mono-text); margin: 0; }
.modal-body { padding: 14px; }
.modal-body p { margin: 0 0 10px; font-size: 12.5px; color: var(--mono-muted); }
.modal-footer { padding: 10px 14px; border-top: 1px solid var(--mono-border); display: flex; justify-content: flex-end; gap: 8px; }
.close-btn { display: flex; align-items: center; justify-content: center; width: 26px; height: 26px; padding: 0; background: none; border: none; border-radius: 6px; color: var(--mono-text-2); cursor: pointer; }
.close-btn:hover { background: var(--mono-hover); }
.close-btn .mi { font-size: 17px; }

.form-group { margin-bottom: 10px; }
.form-group label { display: block; margin-bottom: 4px; font-weight: 600; font-size: 10.5px; letter-spacing: .4px; text-transform: uppercase; color: var(--mono-muted); }
.form-group input, .form-group select, .form-group textarea { width: 100%; height: 34px; padding: 0 10px; border: 1px solid var(--mono-border); border-radius: 6px; font-family: inherit; font-size: 12.5px; background: var(--mono-surface); color: var(--mono-text); box-sizing: border-box; }
.form-group textarea { height: auto; min-height: 58px; padding: 8px 10px; resize: vertical; }
.form-group input:focus, .form-group select:focus, .form-group textarea:focus { outline: none; border-color: var(--mono-border-strong); box-shadow: 0 0 0 2px var(--mono-ring); }
.form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 0 12px; }

.perm-section { border: 1px solid var(--mono-border); border-radius: 8px; margin-bottom: 10px; overflow: hidden; }
.perm-section-head { display: flex; align-items: center; gap: 8px; padding: 8px 12px; background: var(--mono-surface-2); border-bottom: 1px solid var(--mono-border); font-size: 11px; font-weight: 600; letter-spacing: .4px; text-transform: uppercase; color: var(--mono-text-2); }
.perm-section-head .mi { font-size: 16px; }
.perm-section-head label { margin-left: auto; display: flex; align-items: center; gap: 5px; font-size: 10.5px; text-transform: none; letter-spacing: 0; cursor: pointer; color: var(--mono-muted); font-weight: 500; }
.perm-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 0; }
.perm-item { display: flex; align-items: flex-start; gap: 8px; padding: 7px 12px; border-bottom: 1px solid var(--mono-border); cursor: pointer; }
.perm-item:nth-last-child(-n+2) { border-bottom: none; }
.perm-item:hover { background: var(--mono-hover); }
.perm-item input[type="checkbox"] { margin: 2px 0 0; accent-color: var(--mono-solid); }
.perm-item strong { display: block; font-size: 12px; font-weight: 500; color: var(--mono-text); }
.perm-item small { display: block; font-size: 10.5px; color: var(--mono-muted); line-height: 1.35; }

.user-toggle { display: flex; align-items: center; gap: 8px; padding: 10px; border: 1px solid var(--mono-border); border-radius: 8px; background: var(--mono-surface-2); cursor: pointer; margin-bottom: 10px; font-size: 12px; font-weight: 500; color: var(--mono-text); }
.user-toggle input { margin: 0; accent-color: var(--mono-solid); }
.user-toggle .mi { font-size: 16px; color: var(--mono-muted); }
#userFields[hidden] { display: none; }

@media (max-width: 620px) {
    .form-row, .perm-grid { grid-template-columns: 1fr; }
    .pm-search { width: 100%; }
}
</style>

<?php if ($message): ?>
<div class="alert">
    <span class="mi <?php echo 'mi-' . ($message_type === 'success' ? 'check_circle' : 'error'); ?>"></span>
    <span><?php echo htmlspecialchars($message); ?></span>
</div>
<?php endif; ?>

<div class="pm-head">
    <div>
        <h2>Permissions</h2>
        <p>Roles and access for staff accounts</p>
    </div>
    <div class="pm-stats">
        <div class="pm-stat"><b><?php echo count($roles); ?></b><span>Roles</span></div>
        <div class="pm-stat"><b><?php echo count($permissions); ?></b><span>Permissions</span></div>
        <div class="pm-stat"><b><?php echo count($users); ?></b><span>Users</span></div>
    </div>
</div>

<div class="pm-tabs">
    <button class="pm-tab <?php echo $active_tab === 'roles' ? 'active' : ''; ?>" onclick="switchTab('roles', this)">
        <span class="mi mi-admin_panel_settings"></span> Roles
    </button>
    <button class="pm-tab <?php echo $active_tab === 'users' ? 'active' : ''; ?>" onclick="switchTab('users', this)">
        <span class="mi mi-people"></span> User permissions
    </button>
    <button class="pm-tab <?php echo $active_tab === 'permissions' ? 'active' : ''; ?>" onclick="switchTab('permissions', this)">
        <span class="mi mi-security"></span> All permissions
    </button>
</div>

<div id="roles-tab" class="tab-content <?php echo $active_tab === 'roles' ? 'active' : ''; ?>">
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Roles</h3>
            <button type="button" class="material-btn primary" onclick="openRoleModal()">
                <span class="mi mi-add"></span> Create Role
            </button>
        </div>
        <div class="table-container">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Role</th>
                        <th>Description</th>
                        <th>Type</th>
                        <th>Permissions</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($roles)): ?>
                    <tr><td colspan="5">No roles found.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($roles as $role): ?>
                    <tr>
                        <td><strong><?php echo htmlspecialchars($role['role_name']); ?></strong></td>
                        <td><?php echo htmlspecialchars($role['description'] ?: '-'); ?></td>
                        <td>
                            <span class="badge <?php echo $role['is_system_role'] ? 'badge-system' : 'badge-custom'; ?>">
                                <?php echo $role['is_system_role'] ? 'System' : 'Custom'; ?>
                            </span>
                        </td>
                        <td><?php echo (int)$role['permission_count']; ?></td>
                        <td>
                            <button type="button" class="action-btn" title="Edit"
                                    onclick="editRole(<?php echo (int)$role['id']; ?>)">
                                <span class="mi mi-edit"></span>
                            </button>
                            <?php if (!$role['is_system_role']): ?>
                            <button type="button" class="action-btn" title="Delete"
                                    data-name="<?php echo htmlspecialchars($role['role_name']); ?>"
                                    onclick="confirmDelete('role', <?php echo (int)$role['id']; ?>, this)">
                                <span class="mi mi-delete"></span>
                            </button>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div id="users-tab" class="tab-content <?php echo $active_tab === 'users' ? 'active' : ''; ?>">
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Staff accounts</h3>
            <div class="pm-search">
                <span class="mi mi-search"></span>
                <input type="text" id="userSearch" placeholder="Search users..." onkeyup="filterUsers()">
            </div>
        </div>
        <div class="table-container">
            <table class="data-table" id="usersTable">
                <thead>
                    <tr>
                        <th>Username</th>
                        <th>Email</th>
                        <th>Base role</th>
                        <th>Custom roles</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($users)): ?>
                    <tr><td colspan="5">No staff accounts yet. Create one from a role or from Staff.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($users as $user): ?>
                    <tr>
                        <td><strong><?php echo htmlspecialchars($user['username']); ?></strong></td>
                        <td><?php echo htmlspecialchars($user['email']); ?></td>
                        <td><span class="badge"><?php echo htmlspecialchars(str_replace('_', ' ', $user['role'])); ?></span></td>
                        <td>
                            <?php if ($user['roles']): ?>
                                <?php foreach (explode(', ', $user['roles']) as $role_name): ?>
                                <span class="role-chip"><?php echo htmlspecialchars($role_name); ?></span>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <span class="card-sub">None</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($user['role'] !== 'super_admin'): ?>
                            <button type="button" class="action-btn" title="Edit"
                                    onclick="editUser(<?php echo (int)$user['id']; ?>, this)"
                                    data-username="<?php echo htmlspecialchars($user['username']); ?>"
                                    data-email="<?php echo htmlspecialchars($user['email']); ?>"
                                    data-role="<?php echo htmlspecialchars($user['role']); ?>">
                                <span class="mi mi-edit"></span>
                            </button>
                            <button type="button" class="action-btn" title="Manage roles"
                                    data-name="<?php echo htmlspecialchars($user['username']); ?>"
                                    onclick="assignUserRoles(<?php echo (int)$user['id']; ?>, this)">
                                <span class="mi mi-manage_accounts"></span>
                            </button>
                            <button type="button" class="action-btn" title="Delete"
                                    data-name="<?php echo htmlspecialchars($user['username']); ?>"
                                    onclick="confirmDelete('user', <?php echo (int)$user['id']; ?>, this)">
                                <span class="mi mi-delete"></span>
                            </button>
                            <?php else: ?>
                            <span class="card-sub">Full access</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div id="permissions-tab" class="tab-content <?php echo $active_tab === 'permissions' ? 'active' : ''; ?>">
    <?php foreach ($permissions_by_module as $module => $perms): ?>
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"><?php echo htmlspecialchars($module); ?></h3>
            <span class="card-sub"><?php echo count($perms); ?> permission(s)</span>
        </div>
        <div class="table-container">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Permission</th>
                        <th>Key</th>
                        <th>Description</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($perms as $perm): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($perm['permission_name']); ?></td>
                        <td><code><?php echo htmlspecialchars($perm['permission_key']); ?></code></td>
                        <td><?php echo htmlspecialchars($perm['description'] ?: '-'); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<div id="roleModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title" id="roleModalTitle">Create Role</h3>
            <button type="button" class="close-btn" onclick="closeModal('roleModal')"><span class="mi mi-close"></span></button>
        </div>
        <form method="POST" id="roleForm">
            <input type="hidden" name="action" id="roleAction" value="create_role">
            <input type="hidden" name="role_id" id="roleId" value="">
            <div class="modal-body">
                <div class="form-row">
                    <div class="form-group">
                        <label>Role name *</label>
                        <input type="text" name="role_name" id="roleName" required maxlength="100" placeholder="e.g. Finance Manager">
                    </div>
                    <div class="form-group">
                        <label>Description</label>
                        <input type="text" name="description" id="roleDescription" placeholder="What this role can do">
                    </div>
                </div>

                <div id="createUserSection">
                    <label class="user-toggle">
                        <input type="checkbox" id="createUserCheckbox" name="create_user" value="1">
                        <span class="mi mi-person_add"></span> Also create a login account with this role
                    </label>
                    <div id="userFields" hidden>
                        <div class="form-row">
                            <div class="form-group">
                                <label>Username *</label>
                                <input type="text" name="username" id="newUsername" placeholder="e.g. finance">
                            </div>
                            <div class="form-group">
                                <label>Email *</label>
                                <input type="email" name="email" id="newUserEmail" placeholder="name@school.com">
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label>Password *</label>
                                <input type="password" name="password" id="newUserPassword" autocomplete="new-password">
                            </div>
                            <div class="form-group">
                                <label>Confirm password *</label>
                                <input type="password" name="confirm_password" id="newUserConfirm" autocomplete="new-password">
                            </div>
                        </div>
                    </div>
                </div>

                <div class="form-group" style="margin-top: 10px;">
                    <label>Permissions</label>
                    <?php foreach ($permissions_by_module as $module => $perms): ?>
                    <div class="perm-section">
                        <div class="perm-section-head">
                            <span class="mi <?php echo 'mi-' . ($module_icons[$module] ?? 'folder'); ?>"></span>
                            <?php echo htmlspecialchars($module); ?>
                            <label>
                                <input type="checkbox" onchange="toggleModule(this)"> All
                            </label>
                        </div>
                        <div class="perm-grid">
                            <?php foreach ($perms as $perm): ?>
                            <label class="perm-item">
                                <input type="checkbox" class="role-permission" name="permissions[]" value="<?php echo (int)$perm['id']; ?>" id="perm_<?php echo (int)$perm['id']; ?>">
                                <span>
                                    <strong><?php echo htmlspecialchars($perm['permission_name']); ?></strong>
                                    <small><?php echo htmlspecialchars($perm['description'] ?: $perm['permission_key']); ?></small>
                                </span>
                            </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="mbtn ghost" onclick="closeModal('roleModal')">Cancel</button>
                <button type="submit" class="mbtn primary">Save Role</button>
            </div>
        </form>
    </div>
</div>

<div id="assignUserRolesModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title">Roles for <span id="assignUsername"></span></h3>
            <button type="button" class="close-btn" onclick="closeModal('assignUserRolesModal')"><span class="mi mi-close"></span></button>
        </div>
        <form method="POST" id="assignRolesForm">
            <input type="hidden" name="action" value="assign_user_role">
            <input type="hidden" name="user_id" id="assignUserId">
            <div class="modal-body">
                <p>Checked roles apply immediately at the user's next login.</p>
                <?php foreach ($roles as $role): ?>
                <label class="perm-item" style="border: 1px solid var(--mono-border); border-radius: 6px; margin-bottom: 6px;">
                    <input type="checkbox" name="role_ids[]" value="<?php echo (int)$role['id']; ?>" id="user_role_<?php echo (int)$role['id']; ?>" class="user-role-checkbox">
                    <span>
                        <strong><?php echo htmlspecialchars($role['role_name']); ?></strong>
                        <small><?php echo htmlspecialchars($role['description'] ?: $role['permission_count'] . ' permissions'); ?></small>
                    </span>
                </label>
                <?php endforeach; ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="mbtn ghost" onclick="closeModal('assignUserRolesModal')">Cancel</button>
                <button type="submit" class="mbtn primary">Save Roles</button>
            </div>
        </form>
    </div>
</div>

<div id="editUserModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title">Edit <span id="editUserTitle"></span></h3>
            <button type="button" class="close-btn" onclick="closeModal('editUserModal')"><span class="mi mi-close"></span></button>
        </div>
        <form method="POST" id="editUserForm">
            <input type="hidden" name="action" value="update_user">
            <input type="hidden" name="user_id" id="editUserId">
            <div class="modal-body">
                <div class="form-group">
                    <label>Email *</label>
                    <input type="email" name="email" id="editUserEmail" required maxlength="150" placeholder="name@school.com">
                </div>
                <div class="form-group">
                    <label>Base role *</label>
                    <select name="base_role" id="editUserRole" required>
                        <?php foreach ($pm_base_roles as $pm_role_key => $pm_role_label): ?>
                        <option value="<?php echo htmlspecialchars($pm_role_key); ?>"><?php echo htmlspecialchars($pm_role_label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <p>Changing the base role changes which portal and menus this account uses. Custom roles below are managed separately.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="mbtn ghost" onclick="closeModal('editUserModal')">Cancel</button>
                <button type="submit" class="mbtn primary">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<div id="deleteModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title" id="deleteTitle">Delete</h3>
            <button type="button" class="close-btn" onclick="closeModal('deleteModal')"><span class="mi mi-close"></span></button>
        </div>
        <form method="POST" id="deleteForm">
            <input type="hidden" name="action" id="deleteAction" value="">
            <input type="hidden" name="role_id" id="deleteRoleId" value="">
            <input type="hidden" name="user_id" id="deleteUserId" value="">
            <div class="modal-body">
                <p id="deleteText"></p>
            </div>
            <div class="modal-footer">
                <button type="button" class="mbtn ghost" onclick="closeModal('deleteModal')">Cancel</button>
                <button type="submit" class="mbtn primary">Delete</button>
            </div>
        </form>
    </div>
</div>

<script>
var permissionsByRoleUrl = 'get_role.php';
var userRolesUrl = 'get_user_roles.php';

function switchTab(name, btn) {
    document.querySelectorAll('.tab-content').forEach(function (el) { el.classList.remove('active'); });
    document.querySelectorAll('.pm-tab').forEach(function (el) { el.classList.remove('active'); });
    document.getElementById(name + '-tab').classList.add('active');
    if (btn) btn.classList.add('active');
    history.replaceState(null, '', '?tab=' + name);
}

function openModal(id) { document.getElementById(id).classList.add('show'); }
function closeModal(id) { document.getElementById(id).classList.remove('show'); }

function openRoleModal() {
    document.getElementById('roleModalTitle').textContent = 'Create Role';
    document.getElementById('roleAction').value = 'create_role';
    document.getElementById('roleForm').reset();
    document.getElementById('roleId').value = '';
    document.getElementById('createUserSection').style.display = '';
    document.getElementById('userFields').hidden = true;
    setUserFieldsRequired(false);
    document.querySelectorAll('.role-permission').forEach(function (cb) { cb.checked = false; });
    document.querySelectorAll('#roleForm .perm-section-head input[type="checkbox"]').forEach(function (cb) { cb.checked = false; });
    openModal('roleModal');
}

function editRole(roleId) {
    fetch(permissionsByRoleUrl + '?id=' + encodeURIComponent(roleId))
        .then(function (response) {
            if (!response.ok) throw new Error('Role could not be loaded.');
            return response.json();
        })
        .then(function (data) {
            document.getElementById('roleModalTitle').textContent = 'Edit Role';
            document.getElementById('roleAction').value = 'update_role';
            document.getElementById('roleId').value = data.id;
            document.getElementById('roleName').value = data.role_name;
            document.getElementById('roleDescription').value = data.description || '';
            document.getElementById('createUserSection').style.display = 'none';

            document.querySelectorAll('.role-permission').forEach(function (cb) { cb.checked = false; });
            (data.permissions || []).forEach(function (permId) {
                var checkbox = document.getElementById('perm_' + permId);
                if (checkbox) checkbox.checked = true;
            });
            syncModuleToggles();
            openModal('roleModal');
        })
        .catch(function (error) { alert(error.message); });
}

function setUserFieldsRequired(required) {
    ['newUsername', 'newUserEmail', 'newUserPassword', 'newUserConfirm'].forEach(function (id) {
        document.getElementById(id).required = required;
    });
}

function toggleModule(box) {
    var section = box.closest('.perm-section');
    section.querySelectorAll('.role-permission').forEach(function (cb) { cb.checked = box.checked; });
}

function syncModuleToggles() {
    document.querySelectorAll('#roleForm .perm-section').forEach(function (section) {
        var boxes = section.querySelectorAll('.role-permission');
        var checked = section.querySelectorAll('.role-permission:checked');
        var toggle = section.querySelector('.perm-section-head input[type="checkbox"]');
        if (toggle) {
            toggle.checked = boxes.length > 0 && boxes.length === checked.length;
            toggle.indeterminate = checked.length > 0 && checked.length < boxes.length;
        }
    });
}

function confirmDelete(kind, id, btn) {
    var isRole = kind === 'role';
    var name = btn ? btn.getAttribute('data-name') : 'this record';
    document.getElementById('deleteTitle').textContent = isRole ? 'Delete Role' : 'Delete User';
    document.getElementById('deleteAction').value = isRole ? 'delete_role' : 'delete_user';
    document.getElementById('deleteRoleId').value = isRole ? id : '';
    document.getElementById('deleteUserId').value = isRole ? '' : id;
    document.getElementById('deleteText').textContent = isRole
        ? 'Delete the role "' + name + '"? It will be removed from every user.'
        : 'Delete the user "' + name + '"? The login account will be removed.';
    openModal('deleteModal');
}

function assignUserRoles(userId, btn) {
    var username = btn ? btn.getAttribute('data-name') : '';
    document.getElementById('assignUsername').textContent = username;
    document.getElementById('assignUserId').value = userId;
    document.querySelectorAll('.user-role-checkbox').forEach(function (cb) { cb.checked = false; });

    fetch(userRolesUrl + '?user_id=' + encodeURIComponent(userId))
        .then(function (response) {
            if (!response.ok) throw new Error('Roles could not be loaded.');
            return response.json();
        })
        .then(function (data) {
            (data.role_ids || []).forEach(function (roleId) {
                var checkbox = document.getElementById('user_role_' + roleId);
                if (checkbox) checkbox.checked = true;
            });
            openModal('assignUserRolesModal');
        })
        .catch(function (error) {
            alert(error.message);
            openModal('assignUserRolesModal');
        });
}

function editUser(userId, btn) {
    document.getElementById('editUserTitle').textContent = btn ? btn.getAttribute('data-username') : '';
    document.getElementById('editUserId').value = userId;
    document.getElementById('editUserEmail').value = btn ? btn.getAttribute('data-email') : '';
    document.getElementById('editUserRole').value = btn ? (btn.getAttribute('data-role') || 'custom') : 'custom';
    openModal('editUserModal');
}

function filterUsers() {
    var filter = document.getElementById('userSearch').value.toLowerCase();
    var rows = document.querySelectorAll('#usersTable tbody tr');
    rows.forEach(function (row) {
        if (row.querySelector('td[colspan]')) return;
        row.style.display = row.textContent.toLowerCase().indexOf(filter) > -1 ? '' : 'none';
    });
}

document.getElementById('createUserCheckbox').addEventListener('change', function () {
    document.getElementById('userFields').hidden = !this.checked;
    setUserFieldsRequired(this.checked);
});

document.getElementById('roleForm').addEventListener('submit', function (e) {
    if (document.getElementById('createUserCheckbox').checked) {
        var password = document.getElementById('newUserPassword').value;
        var confirm = document.getElementById('newUserConfirm').value;
        if (password !== confirm) {
            e.preventDefault();
            alert('Passwords do not match.');
            return;
        }
        if (password.length < 6) {
            e.preventDefault();
            alert('Password must be at least 6 characters.');
        }
    }
});

document.getElementById('roleForm').addEventListener('change', function (e) {
    if (e.target.classList.contains('role-permission')) syncModuleToggles();
});

document.addEventListener('click', function (event) {
    if (event.target.classList.contains('modal')) {
        event.target.classList.remove('show');
    }
});
</script>

<?php include 'includes/footer.php'; ?>
