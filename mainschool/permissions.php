<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$message = '';
$message_type = '';
$active_tab = isset($_GET['tab']) ? $_GET['tab'] : 'roles';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'create_role':
            try {
                $role_name = sanitize($_POST['role_name']);
                $description = sanitize($_POST['description']);
                $permissions = $_POST['permissions'] ?? [];
                $create_user = isset($_POST['create_user']) && $_POST['create_user'] == '1';
                
                // Create role
                $stmt = $db->prepare("INSERT INTO roles (role_name, description) VALUES (?, ?)");
                $stmt->execute([$role_name, $description]);
                $role_id = $db->lastInsertId();
                
                // Assign permissions
                if (!empty($permissions)) {
                    $stmt = $db->prepare("INSERT INTO role_permissions (role_id, permission_id) VALUES (?, ?)");
                    foreach ($permissions as $permission_id) {
                        $stmt->execute([$role_id, $permission_id]);
                    }
                }
                
                // Create user if requested
                if ($create_user) {
                    $username = sanitize($_POST['username']);
                    $password = $_POST['password'];
                    $email = sanitize($_POST['email']);
                    
                    // Check if username already exists
                    $stmt = $db->prepare("SELECT id FROM users WHERE username = ?");
                    $stmt->execute([$username]);
                    if ($stmt->fetch()) {
                        throw new Exception("Username already exists");
                    }
                    
                    // Check if email already exists
                    $stmt = $db->prepare("SELECT id FROM users WHERE email = ?");
                    $stmt->execute([$email]);
                    if ($stmt->fetch()) {
                        throw new Exception("Email already exists");
                    }
                    
                    // Create user
                    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                    $stmt = $db->prepare("INSERT INTO users (username, password, email, created_at) VALUES (?, ?, ?, NOW())");
                    $stmt->execute([$username, $hashed_password, $email]);
                    $user_id = $db->lastInsertId();
                    
                    // Assign role to user
                    $stmt = $db->prepare("INSERT INTO user_roles (user_id, role_id, assigned_by) VALUES (?, ?, ?)");
                    $stmt->execute([$user_id, $role_id, $_SESSION['user_id']]);
                    
                    $message = "Role and user account created successfully!";
                } else {
                    $message = "Role created successfully!";
                }
                
                $message_type = 'success';
                header("Location: permissions.php?tab=roles&success=" . urlencode($message));
                exit;
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $message_type = 'error';
            }
            break;
            
        case 'update_role':
            try {
                $role_id = (int)$_POST['role_id'];
                $role_name = sanitize($_POST['role_name']);
                $description = sanitize($_POST['description']);
                $permissions = $_POST['permissions'] ?? [];
                
                // Update role
                $stmt = $db->prepare("UPDATE roles SET role_name = ?, description = ? WHERE id = ?");
                $stmt->execute([$role_name, $description, $role_id]);
                
                // Delete existing permissions
                $stmt = $db->prepare("DELETE FROM role_permissions WHERE role_id = ?");
                $stmt->execute([$role_id]);
                
                // Assign new permissions
                if (!empty($permissions)) {
                    $stmt = $db->prepare("INSERT INTO role_permissions (role_id, permission_id) VALUES (?, ?)");
                    foreach ($permissions as $permission_id) {
                        $stmt->execute([$role_id, $permission_id]);
                    }
                }
                
                $message = "Role updated successfully!";
                $message_type = 'success';
                header("Location: permissions.php?tab=roles&success=" . urlencode($message));
                exit;
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $message_type = 'error';
            }
            break;
            
        case 'delete_role':
            try {
                $role_id = (int)$_POST['role_id'];
                
                // Check if it's a system role
                $stmt = $db->prepare("SELECT is_system_role FROM roles WHERE id = ?");
                $stmt->execute([$role_id]);
                $role = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($role['is_system_role']) {
                    throw new Exception("Cannot delete system roles");
                }
                
                $stmt = $db->prepare("DELETE FROM roles WHERE id = ?");
                $stmt->execute([$role_id]);
                
                $message = "Role deleted successfully!";
                $message_type = 'success';
                header("Location: permissions.php?tab=roles&success=" . urlencode($message));
                exit;
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $message_type = 'error';
            }
            break;
            
        case 'assign_user_role':
            try {
                $user_id = (int)$_POST['user_id'];
                $role_ids = $_POST['role_ids'] ?? [];
                
                // Delete existing roles
                $stmt = $db->prepare("DELETE FROM user_roles WHERE user_id = ?");
                $stmt->execute([$user_id]);
                
                // Assign new roles
                if (!empty($role_ids)) {
                    $stmt = $db->prepare("INSERT INTO user_roles (user_id, role_id, assigned_by) VALUES (?, ?, ?)");
                    foreach ($role_ids as $role_id) {
                        $stmt->execute([$user_id, $role_id, $_SESSION['user_id']]);
                    }
                }
                
                $message = "User roles updated successfully!";
                $message_type = 'success';
                header("Location: permissions.php?tab=users&success=" . urlencode($message));
                exit;
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $message_type = 'error';
            }
            break;
            
        case 'delete_user':
            try {
                $user_id = (int)$_POST['user_id'];
                
                // Prevent deleting yourself
                if ($user_id === $_SESSION['user_id']) {
                    throw new Exception("You cannot delete your own account!");
                }
                
                // Get user info before deletion
                $stmt = $db->prepare("SELECT username FROM users WHERE id = ?");
                $stmt->execute([$user_id]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if (!$user) {
                    throw new Exception("User not found!");
                }
                
                // Delete user roles first
                $stmt = $db->prepare("DELETE FROM user_roles WHERE user_id = ?");
                $stmt->execute([$user_id]);
                
                // Delete the user
                $stmt = $db->prepare("DELETE FROM users WHERE id = ?");
                $stmt->execute([$user_id]);
                
                $message = "User '{$user['username']}' deleted successfully!";
                $message_type = 'success';
                header("Location: permissions.php?tab=users&success=" . urlencode($message));
                exit;
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $message_type = 'error';
            }
            break;
    }
}

// Fetch data
$roles = $db->query("SELECT * FROM roles ORDER BY is_system_role DESC, role_name")->fetchAll(PDO::FETCH_ASSOC);
$permissions = $db->query("SELECT * FROM permissions ORDER BY module, permission_name")->fetchAll(PDO::FETCH_ASSOC);
$users = $db->query("
    SELECT u.*, 
           GROUP_CONCAT(r.role_name SEPARATOR ', ') as roles
    FROM users u
    LEFT JOIN user_roles ur ON u.id = ur.user_id
    LEFT JOIN roles r ON ur.role_id = r.id
    GROUP BY u.id
    ORDER BY u.username
")->fetchAll(PDO::FETCH_ASSOC);

// Group permissions by module
$permissions_by_module = [];
foreach ($permissions as $perm) {
    $permissions_by_module[$perm['module']][] = $perm;
}

$page_title = "Permissions Management";
include 'includes/header.php';
?>

<style>
.permissions-container {
    padding: 24px;
    width: 100%;
    max-width: 100%;
}

.page-header {
    background: white;
    padding: 24px;
    border-radius: 8px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    margin-bottom: 24px;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.page-title {
    display: flex;
    align-items: center;
    gap: 12px;
}

.page-title .material-icons {
    font-size: 32px;
    color: #1976d2;
}

.page-title h1 {
    margin: 0;
    font-size: 24px;
    font-weight: 500;
}

.page-subtitle {
    margin: 4px 0 0 44px;
    color: #5f6368;
    font-size: 14px;
}

.tabs {
    display: flex;
    gap: 0;
    background: white;
    border-radius: 8px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    margin-bottom: 24px;
    overflow: hidden;
}

.tab {
    padding: 16px 24px;
    background: white;
    border: none;
    cursor: pointer;
    font-size: 14px;
    font-weight: 500;
    color: #5f6368;
    border-bottom: 3px solid transparent;
    transition: all 0.3s;
    display: flex;
    align-items: center;
    gap: 8px;
}

.tab .material-icons {
    font-size: 20px;
}

.tab:hover {
    background: #f8f9fa;
}

.tab.active {
    color: #1976d2;
    border-bottom-color: #1976d2;
    background: #e3f2fd;
}

.tab-content {
    display: none;
}

.tab-content.active {
    display: block;
}

.content-card {
    background: white;
    border-radius: 8px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    padding: 24px;
}

.card-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 24px;
}

.card-header h3 {
    margin: 0;
    font-size: 20px;
    font-weight: 500;
}

.btn {
    padding: 10px 20px;
    border: none;
    border-radius: 4px;
    cursor: pointer;
    font-size: 14px;
    font-weight: 500;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    transition: all 0.3s;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

.btn .material-icons {
    font-size: 18px;
}

.btn:hover {
    box-shadow: 0 4px 8px rgba(0,0,0,0.2);
    transform: translateY(-1px);
}

.btn-primary {
    background: #1976d2;
    color: white;
}

.btn-primary:hover {
    background: #1565c0;
}

.btn-danger {
    background: #d32f2f;
    color: white;
}

.btn-danger:hover {
    background: #c62828;
}

.btn-success {
    background: #2e7d32;
    color: white;
}

.btn-success:hover {
    background: #1b5e20;
}

.data-table {
    width: 100%;
    border-collapse: collapse;
}

.data-table th,
.data-table td {
    padding: 16px;
    text-align: left;
    border-bottom: 1px solid #e0e0e0;
}

.data-table th {
    background: #f8f9fa;
    font-weight: 600;
    color: #202124;
    font-size: 14px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.data-table tbody tr {
    transition: background 0.2s;
}

.data-table tbody tr:hover {
    background: #f8f9fa;
}

.badge {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 6px 12px;
    border-radius: 16px;
    font-size: 12px;
    font-weight: 600;
}

.badge .material-icons {
    font-size: 16px;
}

.badge-system {
    background: #e3f2fd;
    color: #1976d2;
}

.badge-custom {
    background: #f3e5f5;
    color: #7b1fa2;
}

.modal {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(0,0,0,0.5);
    z-index: 1000;
    align-items: center;
    justify-content: center;
}

.modal.show {
    display: flex;
}

.modal-content {
    background: white;
    border-radius: 8px;
    padding: 24px;
    max-width: 800px;
    width: 90%;
    max-height: 90vh;
    overflow-y: auto;
    box-shadow: 0 8px 16px rgba(0,0,0,0.2);
}

.modal-header {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 24px;
}

.modal-header .material-icons {
    font-size: 28px;
    color: #1976d2;
}

.modal-header h3 {
    margin: 0;
    font-size: 20px;
    font-weight: 500;
}

.form-group {
    margin-bottom: 20px;
}

.form-group label {
    display: block;
    margin-bottom: 8px;
    font-weight: 500;
    color: #202124;
}

.form-control {
    width: 100%;
    padding: 12px;
    border: 1px solid #dadce0;
    border-radius: 4px;
    font-size: 14px;
    transition: border-color 0.3s;
}

.form-control:focus {
    outline: none;
    border-color: #1976d2;
    box-shadow: 0 0 0 2px rgba(25, 118, 210, 0.1);
}

.permission-group {
    margin-bottom: 24px;
    border: 1px solid #e0e0e0;
    border-radius: 8px;
    padding: 16px;
    background: #fafafa;
}

.permission-group h4 {
    margin: 0 0 16px 0;
    color: #1976d2;
    font-size: 16px;
    font-weight: 600;
    display: flex;
    align-items: center;
    gap: 8px;
}

.permission-group h4 .material-icons {
    font-size: 20px;
}

.permission-checkbox {
    display: flex;
    align-items: center;
    gap: 12px;
    margin: 12px 0;
    padding: 8px;
    border-radius: 4px;
    transition: background 0.2s;
}

.permission-checkbox:hover {
    background: white;
}

.permission-checkbox input[type="checkbox"] {
    width: 20px;
    height: 20px;
    cursor: pointer;
}

.permission-checkbox label {
    margin: 0 !important;
    font-weight: normal !important;
    cursor: pointer;
    flex: 1;
}

.alert {
    padding: 16px;
    border-radius: 4px;
    margin-bottom: 24px;
    display: flex;
    align-items: center;
    gap: 12px;
}

.alert .material-icons {
    font-size: 24px;
}

.alert-success {
    background: #e8f5e9;
    color: #2e7d32;
    border-left: 4px solid #2e7d32;
}

.alert-error {
    background: #ffebee;
    color: #c62828;
    border-left: 4px solid #c62828;
}

.action-buttons {
    display: flex;
    gap: 8px;
}

.btn-small {
    padding: 6px 12px;
    font-size: 12px;
}
</style>

<div class="permissions-container">
    <?php if (isset($_GET['success'])): ?>
    <div class="alert alert-success">
        <span class="material-icons">check_circle</span>
        <span><?php echo htmlspecialchars($_GET['success']); ?></span>
    </div>
    <?php endif; ?>
    
    <?php if ($message): ?>
    <div class="alert alert-<?php echo $message_type; ?>">
        <span class="material-icons"><?php echo $message_type == 'success' ? 'check_circle' : 'error'; ?></span>
        <span><?php echo htmlspecialchars($message); ?></span>
    </div>
    <?php endif; ?>
    
    <div class="page-header">
        <div>
            <div class="page-title">
                <span class="material-icons">lock</span>
                <h1>Permissions Management</h1>
            </div>
            <p class="page-subtitle">Manage roles and user permissions</p>
        </div>
    </div>
    
    <!-- Tabs -->
    <div class="tabs">
        <button class="tab <?php echo $active_tab == 'roles' ? 'active' : ''; ?>" onclick="switchTab('roles')">
            <span class="material-icons">admin_panel_settings</span>
            <span>Roles</span>
        </button>
        <button class="tab <?php echo $active_tab == 'users' ? 'active' : ''; ?>" onclick="switchTab('users')">
            <span class="material-icons">people</span>
            <span>User Permissions</span>
        </button>
        <button class="tab <?php echo $active_tab == 'permissions' ? 'active' : ''; ?>" onclick="switchTab('permissions')">
            <span class="material-icons">security</span>
            <span>All Permissions</span>
        </button>
    </div>
    
    <!-- Roles Tab -->
    <div id="roles-tab" class="tab-content <?php echo $active_tab == 'roles' ? 'active' : ''; ?>">
        <div class="content-card">
            <div class="card-header">
                <h3>Roles</h3>
                <button onclick="openModal('createRoleModal')" class="btn btn-primary">
                    <span class="material-icons">add</span>
                    <span>Create Role</span>
                </button>
            </div>
            
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Role Name</th>
                        <th>Description</th>
                        <th>Type</th>
                        <th>Permissions Count</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($roles as $role): 
                        $perm_count = $db->query("SELECT COUNT(*) FROM role_permissions WHERE role_id = " . $role['id'])->fetchColumn();
                    ?>
                    <tr>
                        <td><strong><?php echo htmlspecialchars($role['role_name']); ?></strong></td>
                        <td><?php echo htmlspecialchars($role['description']); ?></td>
                        <td>
                            <span class="badge <?php echo $role['is_system_role'] ? 'badge-system' : 'badge-custom'; ?>">
                                <span class="material-icons"><?php echo $role['is_system_role'] ? 'verified' : 'label'; ?></span>
                                <?php echo $role['is_system_role'] ? 'System' : 'Custom'; ?>
                            </span>
                        </td>
                        <td><?php echo $perm_count; ?> permissions</td>
                        <td>
                            <div class="action-buttons">
                                <button onclick="editRole(<?php echo $role['id']; ?>)" class="btn btn-primary btn-small">
                                    <span class="material-icons">edit</span>
                                    <span>Edit</span>
                                </button>
                                <?php if (!$role['is_system_role']): ?>
                                <button onclick="deleteRole(<?php echo $role['id']; ?>, '<?php echo htmlspecialchars($role['role_name']); ?>')" 
                                        class="btn btn-danger btn-small">
                                    <span class="material-icons">delete</span>
                                    <span>Delete</span>
                                </button>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    
    <!-- User Permissions Tab -->
    <div id="users-tab" class="tab-content <?php echo $active_tab == 'users' ? 'active' : ''; ?>">
        <div class="content-card">
            <div class="card-header">
                <div>
                    <h3>Assign Roles to Users</h3>
                    <p style="margin: 4px 0 0 0; color: #5f6368; font-size: 14px;">Manage which roles are assigned to each user</p>
                </div>
            </div>
            
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Username</th>
                        <th>Email</th>
                        <th>Current Roles</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $user): ?>
                    <tr>
                        <td>
                            <div style="display: flex; align-items: center; gap: 8px;">
                                <span class="material-icons" style="color: #5f6368;">person</span>
                                <strong><?php echo htmlspecialchars($user['username']); ?></strong>
                            </div>
                        </td>
                        <td><?php echo htmlspecialchars($user['email']); ?></td>
                        <td><?php echo htmlspecialchars($user['roles'] ?: 'No roles assigned'); ?></td>
                        <td>
                            <div style="display: flex; gap: 8px;">
                                <button onclick="assignUserRoles(<?php echo $user['id']; ?>, '<?php echo htmlspecialchars($user['username']); ?>')" 
                                        class="btn btn-primary btn-small">
                                    <span class="material-icons">manage_accounts</span>
                                    <span>Manage Roles</span>
                                </button>
                                <button onclick="deleteUser(<?php echo $user['id']; ?>, '<?php echo htmlspecialchars($user['username']); ?>')" 
                                        class="btn btn-danger btn-small">
                                    <span class="material-icons">delete</span>
                                    <span>Delete</span>
                                </button>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    
    <!-- All Permissions Tab -->
    <div id="permissions-tab" class="tab-content <?php echo $active_tab == 'permissions' ? 'active' : ''; ?>">
        <h3>All System Permissions</h3>
        <p>View all available permissions in the system</p>
        
        <?php foreach ($permissions_by_module as $module => $perms): ?>
        <div class="permission-group">
            <h4><?php echo htmlspecialchars($module); ?> Module</h4>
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
                        <td><strong><?php echo htmlspecialchars($perm['permission_name']); ?></strong></td>
                        <td><code><?php echo htmlspecialchars($perm['permission_key']); ?></code></td>
                        <td><?php echo htmlspecialchars($perm['description']); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endforeach; ?>
    </div>
</div>

<!-- Create/Edit Role Modal -->
<div id="createRoleModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <span class="material-icons">admin_panel_settings</span>
            <h3 id="roleModalTitle">Create Role</h3>
        </div>
        <form method="POST" id="roleForm">
            <input type="hidden" name="action" id="roleAction" value="create_role">
            <input type="hidden" name="role_id" id="roleId">
            
            <div class="form-group">
                <label>Role Name *</label>
                <input type="text" name="role_name" id="roleName" class="form-control" required placeholder="e.g., Finance Manager">
            </div>
            
            <div class="form-group">
                <label>Description</label>
                <textarea name="description" id="roleDescription" class="form-control" rows="3" placeholder="Describe what this role can do..."></textarea>
            </div>
            
            <!-- Create User Account Section -->
            <div id="createUserSection" style="border: 2px solid #e3f2fd; border-radius: 8px; padding: 16px; margin-bottom: 20px; background: #f8f9fa;">
                <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 16px;">
                    <input type="checkbox" id="createUserCheckbox" name="create_user" value="1" style="width: 20px; height: 20px; cursor: pointer;">
                    <label for="createUserCheckbox" style="margin: 0 !important; cursor: pointer; font-weight: 600; color: #1976d2; font-size: 15px;">
                        <span class="material-icons" style="vertical-align: middle; font-size: 20px;">person_add</span>
                        Create User Account with this Role
                    </label>
                </div>
                
                <div id="userFields" style="display: none;">
                    <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 16px; margin-bottom: 16px;">
                        <div class="form-group" style="margin-bottom: 0;">
                            <label>Username *</label>
                            <input type="text" name="username" id="username" class="form-control" placeholder="e.g., finance.manager">
                        </div>
                        
                        <div class="form-group" style="margin-bottom: 0;">
                            <label>Email *</label>
                            <input type="email" name="email" id="userEmail" class="form-control" placeholder="e.g., finance@school.com">
                        </div>
                    </div>
                    
                    <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 16px;">
                        <div class="form-group" style="margin-bottom: 0;">
                            <label>Password *</label>
                            <input type="password" name="password" id="userPassword" class="form-control" placeholder="Enter password">
                        </div>
                        
                        <div class="form-group" style="margin-bottom: 0;">
                            <label>Confirm Password *</label>
                            <input type="password" id="confirmPassword" class="form-control" placeholder="Confirm password">
                        </div>
                    </div>
                    <small style="color: #5f6368; display: block; margin-top: 8px;">
                        <span class="material-icons" style="font-size: 14px; vertical-align: middle;">info</span>
                        This user will be created with the selected permissions from this role
                    </small>
                </div>
            </div>
            
            <div class="form-group">
                <label>Assign Permissions</label>
                <?php 
                $module_icons = [
                    'Finance' => 'account_balance',
                    'HR' => 'badge',
                    'Students' => 'school',
                    'Exams' => 'quiz',
                    'Academic' => 'menu_book',
                    'System' => 'settings'
                ];
                foreach ($permissions_by_module as $module => $perms): 
                ?>
                <div class="permission-group">
                    <h4>
                        <span class="material-icons"><?php echo $module_icons[$module] ?? 'folder'; ?></span>
                        <?php echo htmlspecialchars($module); ?>
                    </h4>
                    <?php foreach ($perms as $perm): ?>
                    <div class="permission-checkbox">
                        <input type="checkbox" name="permissions[]" value="<?php echo $perm['id']; ?>" 
                               id="perm_<?php echo $perm['id']; ?>" class="role-permission">
                        <label for="perm_<?php echo $perm['id']; ?>">
                            <?php echo htmlspecialchars($perm['permission_name']); ?>
                            <br><small style="color: #5f6368;"><?php echo htmlspecialchars($perm['description']); ?></small>
                        </label>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endforeach; ?>
            </div>
            
            <div style="display: flex; gap: 12px; justify-content: flex-end; margin-top: 20px;">
                <button type="button" onclick="closeModal('createRoleModal')" class="btn" style="background: #5f6368; color: white;">
                    <span class="material-icons">close</span>
                    <span>Cancel</span>
                </button>
                <button type="submit" class="btn btn-primary">
                    <span class="material-icons">save</span>
                    <span>Save Role</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Assign User Roles Modal -->
<div id="assignUserRolesModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <span class="material-icons">manage_accounts</span>
            <h3>Assign Roles to <span id="assignUsername"></span></h3>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="assign_user_role">
            <input type="hidden" name="user_id" id="assignUserId">
            
            <div class="form-group">
                <label>Select Roles</label>
                <?php foreach ($roles as $role): ?>
                <div class="permission-checkbox">
                    <input type="checkbox" name="role_ids[]" value="<?php echo $role['id']; ?>" 
                           id="user_role_<?php echo $role['id']; ?>" class="user-role-checkbox">
                    <label for="user_role_<?php echo $role['id']; ?>">
                        <strong><?php echo htmlspecialchars($role['role_name']); ?></strong>
                        <br><small style="color: #5f6368;"><?php echo htmlspecialchars($role['description']); ?></small>
                    </label>
                </div>
                <?php endforeach; ?>
            </div>
            
            <div style="display: flex; gap: 12px; justify-content: flex-end; margin-top: 20px;">
                <button type="button" onclick="closeModal('assignUserRolesModal')" class="btn" style="background: #5f6368; color: white;">
                    <span class="material-icons">close</span>
                    <span>Cancel</span>
                </button>
                <button type="submit" class="btn btn-success">
                    <span class="material-icons">check</span>
                    <span>Save Roles</span>
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function switchTab(tabName) {
    document.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
    document.querySelectorAll('.tab-content').forEach(t => t.classList.remove('active'));
    
    event.target.closest('.tab').classList.add('active');
    document.getElementById(tabName + '-tab').classList.add('active');
    
    history.pushState(null, '', '?tab=' + tabName);
}

function openModal(modalId) {
    console.log('Opening modal:', modalId);
    document.getElementById(modalId).classList.add('show');
}

function closeModal(modalId) {
    console.log('Closing modal:', modalId);
    document.getElementById(modalId).classList.remove('show');
}

function editRole(roleId) {
    console.log('Editing role:', roleId);
    
    // Fetch role data via AJAX
    fetch('get_role.php?id=' + roleId)
        .then(response => {
            console.log('Response status:', response.status);
            if (!response.ok) {
                throw new Error('Network response was not ok');
            }
            return response.json();
        })
        .then(data => {
            console.log('Role data:', data);
            
            document.getElementById('roleModalTitle').textContent = 'Edit Role';
            document.getElementById('roleAction').value = 'update_role';
            document.getElementById('roleId').value = data.id;
            document.getElementById('roleName').value = data.role_name;
            document.getElementById('roleDescription').value = data.description || '';
            
            // Uncheck all permissions first
            document.querySelectorAll('.role-permission').forEach(cb => cb.checked = false);
            
            // Check assigned permissions
            if (data.permissions && data.permissions.length > 0) {
                data.permissions.forEach(permId => {
                    const checkbox = document.getElementById('perm_' + permId);
                    if (checkbox) checkbox.checked = true;
                });
            }
            
            openModal('createRoleModal');
        })
        .catch(error => {
            console.error('Error fetching role:', error);
            alert('Error loading role data: ' + error.message + '\n\nPlease check the browser console for more details.');
        });
}

function deleteRole(roleId, roleName) {
    if (confirm('Are you sure you want to delete the role "' + roleName + '"?\n\nThis will remove the role from all users.')) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `
            <input type="hidden" name="action" value="delete_role">
            <input type="hidden" name="role_id" value="${roleId}">
        `;
        document.body.appendChild(form);
        form.submit();
    }
}

function assignUserRoles(userId, username) {
    console.log('Assigning roles to user:', userId, username);
    
    document.getElementById('assignUsername').textContent = username;
    document.getElementById('assignUserId').value = userId;
    
    // Fetch user's current roles
    fetch('get_user_roles.php?user_id=' + userId)
        .then(response => {
            console.log('Response status:', response.status);
            if (!response.ok) {
                throw new Error('Network response was not ok');
            }
            return response.json();
        })
        .then(data => {
            console.log('User roles data:', data);
            
            // Uncheck all roles first
            document.querySelectorAll('.user-role-checkbox').forEach(cb => cb.checked = false);
            
            // Check assigned roles
            if (data.role_ids && data.role_ids.length > 0) {
                data.role_ids.forEach(roleId => {
                    const checkbox = document.getElementById('user_role_' + roleId);
                    if (checkbox) checkbox.checked = true;
                });
            }
            
            openModal('assignUserRolesModal');
        })
        .catch(error => {
            console.error('Error fetching user roles:', error);
            alert('Error loading user roles: ' + error.message + '\n\nOpening modal anyway...');
            // Still open the modal even if fetch fails
            document.querySelectorAll('.user-role-checkbox').forEach(cb => cb.checked = false);
            openModal('assignUserRolesModal');
        });
}

function deleteUser(userId, username) {
    if (confirm('Are you sure you want to delete user "' + username + '"?\n\nThis will permanently delete the user account and all associated data.')) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `
            <input type="hidden" name="action" value="delete_user">
            <input type="hidden" name="user_id" value="${userId}">
        `;
        document.body.appendChild(form);
        form.submit();
    }
}

// Close modal when clicking outside
document.addEventListener('click', function(event) {
    if (event.target.classList.contains('modal')) {
        event.target.classList.remove('show');
    }
});

// Reset form when creating new role
document.addEventListener('DOMContentLoaded', function() {
    const createButton = document.querySelector('[onclick*="createRoleModal"]');
    if (createButton) {
        createButton.addEventListener('click', function(e) {
            e.stopPropagation();
            document.getElementById('roleModalTitle').textContent = 'Create Role';
            document.getElementById('roleAction').value = 'create_role';
            document.getElementById('roleForm').reset();
            document.getElementById('roleId').value = '';
            document.getElementById('userFields').style.display = 'none';
            document.getElementById('createUserCheckbox').checked = false;
        });
    }
    
    // Toggle user fields when checkbox is clicked
    const createUserCheckbox = document.getElementById('createUserCheckbox');
    if (createUserCheckbox) {
        createUserCheckbox.addEventListener('change', function() {
            const userFields = document.getElementById('userFields');
            const usernameField = document.getElementById('username');
            const emailField = document.getElementById('userEmail');
            const passwordField = document.getElementById('userPassword');
            const confirmPasswordField = document.getElementById('confirmPassword');
            
            if (this.checked) {
                userFields.style.display = 'block';
                usernameField.required = true;
                emailField.required = true;
                passwordField.required = true;
                confirmPasswordField.required = true;
            } else {
                userFields.style.display = 'none';
                usernameField.required = false;
                emailField.required = false;
                passwordField.required = false;
                confirmPasswordField.required = false;
            }
        });
    }
    
    // Form validation
    const roleForm = document.getElementById('roleForm');
    if (roleForm) {
        roleForm.addEventListener('submit', function(e) {
            const createUserChecked = document.getElementById('createUserCheckbox').checked;
            
            if (createUserChecked) {
                const password = document.getElementById('userPassword').value;
                const confirmPassword = document.getElementById('confirmPassword').value;
                
                if (password !== confirmPassword) {
                    e.preventDefault();
                    alert('Passwords do not match!');
                    return false;
                }
                
                if (password.length < 6) {
                    e.preventDefault();
                    alert('Password must be at least 6 characters long!');
                    return false;
                }
            }
        });
    }
});
</script>

<?php include 'includes/footer.php'; ?>
