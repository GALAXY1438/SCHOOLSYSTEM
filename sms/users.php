<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';
require_once 'includes/activity_log.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();
$message = '';
$message_type = '';

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    
    try {
        if ($action == 'add_user') {
            $username = sanitize($_POST['username']);
            $email = sanitize($_POST['email']);
            $full_name = sanitize($_POST['full_name']);
            $phone = sanitize($_POST['phone']);
            $role = sanitize($_POST['role']);
            $password = $_POST['password'];
            
            // Check username exists
            $stmt = $db->prepare("SELECT COUNT(*) FROM users WHERE username = ?");
            $stmt->execute([$username]);
            if ($stmt->fetchColumn() > 0) {
                throw new Exception("Username already exists!");
            }
            
            // Check email exists
            $stmt = $db->prepare("SELECT COUNT(*) FROM users WHERE email = ?");
            $stmt->execute([$email]);
            if ($stmt->fetchColumn() > 0) {
                throw new Exception("Email already exists!");
            }
            
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $db->prepare("INSERT INTO users (username, email, password, full_name, phone, role, status) VALUES (?, ?, ?, ?, ?, ?, 'active')");
            $stmt->execute([$username, $email, $hashed_password, $full_name, $phone, $role]);
            $new_user_id = (int)$db->lastInsertId();

            activity_log($db, 'user.create', "Created user \"{$username}\" ({$full_name}) with role \"{$role}\"", [
                'category' => 'users', 'entity_type' => 'user', 'entity_id' => $new_user_id,
            ]);

            $message = "User added successfully!";
            $message_type = 'success';
        }
        
        elseif ($action == 'edit_user') {
            $user_id = (int)$_POST['user_id'];
            $username = sanitize($_POST['username']);
            $email = sanitize($_POST['email']);
            $full_name = sanitize($_POST['full_name']);
            $phone = sanitize($_POST['phone']);
            $role = sanitize($_POST['role']);
            $status = sanitize($_POST['status']);
            
            // Check username for other users
            $stmt = $db->prepare("SELECT COUNT(*) FROM users WHERE username = ? AND id != ?");
            $stmt->execute([$username, $user_id]);
            if ($stmt->fetchColumn() > 0) {
                throw new Exception("Username already exists!");
            }
            
            // Check email for other users
            $stmt = $db->prepare("SELECT COUNT(*) FROM users WHERE email = ? AND id != ?");
            $stmt->execute([$email, $user_id]);
            if ($stmt->fetchColumn() > 0) {
                throw new Exception("Email already exists!");
            }
            
            $stmt = $db->prepare("UPDATE users SET username = ?, email = ?, full_name = ?, phone = ?, role = ?, status = ? WHERE id = ?");
            $stmt->execute([$username, $email, $full_name, $phone, $role, $status, $user_id]);

            activity_log($db, 'user.update', "Updated user \"{$username}\" ({$full_name}) — role \"{$role}\", status \"{$status}\"", [
                'category' => 'users', 'entity_type' => 'user', 'entity_id' => $user_id,
            ]);

            $message = "User updated successfully!";
            $message_type = 'success';
        }
        
        elseif ($action == 'reset_password') {
            $user_id = (int)$_POST['user_id'];
            $new_password = $_POST['new_password'];
            
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
            $stmt = $db->prepare("UPDATE users SET password = ? WHERE id = ?");
            $stmt->execute([$hashed_password, $user_id]);

            $tgt = $db->prepare("SELECT username, full_name FROM users WHERE id = ?");
            $tgt->execute([$user_id]);
            $target = $tgt->fetch(PDO::FETCH_ASSOC) ?: [];
            $target_label = $target['username'] ?? ('#' . $user_id);

            activity_log($db, 'user.password', "Reset password for user \"{$target_label}\"", [
                'category' => 'users', 'entity_type' => 'user', 'entity_id' => $user_id,
            ]);

            $message = "Password reset successfully!";
            $message_type = 'success';
        }
        
        elseif ($action == 'delete_user') {
            $user_id = (int)$_POST['user_id'];
            
            if ($user_id == $_SESSION['user_id']) {
                throw new Exception("You cannot delete your own account!");
            }

            $tgt = $db->prepare("SELECT username, full_name FROM users WHERE id = ?");
            $tgt->execute([$user_id]);
            $target = $tgt->fetch(PDO::FETCH_ASSOC) ?: [];
            $target_label = $target['username'] ?? ('#' . $user_id);

            $stmt = $db->prepare("DELETE FROM users WHERE id = ?");
            $stmt->execute([$user_id]);

            activity_log($db, 'user.delete', "Deleted user \"{$target_label}\"" . (!empty($target['full_name']) ? " ({$target['full_name']})" : ''), [
                'category' => 'users', 'entity_type' => 'user', 'entity_id' => $user_id,
            ]);

            $message = "User deleted successfully!";
            $message_type = 'success';
        }
        
    } catch (Exception $e) {
        $message = $e->getMessage();
        $message_type = 'error';
    }
}

// Get filters
$search = isset($_GET['search']) ? sanitize($_GET['search']) : '';
$role_filter = isset($_GET['role']) ? sanitize($_GET['role']) : '';
$status_filter = isset($_GET['status']) ? sanitize($_GET['status']) : '';

// Build query
$query = "SELECT * FROM users WHERE 1=1";
$params = [];

if (!empty($search)) {
    $query .= " AND (username LIKE ? OR email LIKE ? OR full_name LIKE ? OR phone LIKE ?)";
    $search_param = "%$search%";
    $params = array_merge($params, [$search_param, $search_param, $search_param, $search_param]);
}

if (!empty($role_filter)) {
    $query .= " AND role = ?";
    $params[] = $role_filter;
}

if (!empty($status_filter)) {
    $query .= " AND status = ?";
    $params[] = $status_filter;
}

$query .= " ORDER BY created_at DESC";

$stmt = $db->prepare($query);
$stmt->execute($params);
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get statistics
$stmt = $db->query("SELECT COUNT(*) as total FROM users");
$total_users = $stmt->fetch()['total'];

$stmt = $db->query("SELECT COUNT(*) as total FROM users WHERE status = 'active'");
$active_users = $stmt->fetch()['total'];

$stmt = $db->query("SELECT COUNT(*) as total FROM users WHERE role = 'super_admin'");
$admin_count = $stmt->fetch()['total'];

$stmt = $db->query("SELECT COUNT(*) as total FROM users WHERE role = 'teacher'");
$teacher_count = $stmt->fetch()['total'];

$stmt = $db->query("SELECT COUNT(*) as total FROM users WHERE role = 'parent'");
$parent_count = $stmt->fetch()['total'];

$page_title = 'Users Management';
require_once 'includes/header.php';
?>

<style>
/* Compact mono page */
.us-head { display: flex; justify-content: space-between; align-items: flex-end; gap: 16px; flex-wrap: wrap; margin-bottom: 12px; }
.us-head h2 { margin: 0 0 3px; font-size: 20px; font-weight: 600; color: var(--mono-text); }
.us-head p { margin: 0; font-size: 12.5px; color: var(--mono-muted); }
.us-stats { display: flex; gap: 8px; flex-wrap: wrap; }
.us-stat { min-width: 76px; padding: 6px 10px; background: var(--mono-surface); border: 1px solid var(--mono-border); border-radius: 8px; }
.us-stat b { display: block; font-size: 15px; font-weight: 600; color: var(--mono-text); line-height: 1.2; }
.us-stat span { font-size: 9.5px; font-weight: 600; letter-spacing: .4px; text-transform: uppercase; color: var(--mono-muted); }

body .card { background: var(--mono-surface) !important; border: 1px solid var(--mono-border) !important; border-radius: 10px !important; box-shadow: none !important; margin-bottom: 12px !important; }
.card-header { padding: 12px 14px; border-bottom: 1px solid var(--mono-border); }
.card-title { font-size: 14px; font-weight: 600; color: var(--mono-text); }
.card-body { padding: 14px; }

.filter-bar { display: flex; gap: 8px; margin-bottom: 12px; flex-wrap: wrap; }
.filter-bar input, .filter-bar select { height: 30px; padding: 0 10px; border: 1px solid var(--mono-border); border-radius: 6px; background: var(--mono-surface); color: var(--mono-text); font-family: inherit; font-size: 12px; flex: 1 1 150px; min-width: 0; }
.filter-bar input:focus, .filter-bar select:focus { outline: none; border-color: var(--mono-border-strong); box-shadow: 0 0 0 2px var(--mono-ring); }

body .material-btn { height: 30px; padding: 0 12px; font-family: inherit; font-size: 12px; font-weight: 500; border-radius: 6px; background: transparent !important; color: var(--mono-text) !important; border: 1px solid var(--mono-border-strong) !important; box-shadow: none !important; text-transform: none; }
body .material-btn:hover { background: var(--mono-hover) !important; color: var(--mono-text) !important; }
body .material-btn .mi { font-size: 16px; }
body .material-btn.primary, body .material-btn[type="submit"] { background: var(--mono-solid) !important; color: var(--mono-on-solid) !important; border-color: var(--mono-solid) !important; }
body .material-btn.outlined { background: transparent !important; color: var(--mono-text) !important; border: 1px solid var(--mono-border) !important; }

.table-container { overflow-x: auto; }
.table-container table { width: 100%; border-collapse: collapse; }
.table-container th { background: var(--mono-surface-2) !important; padding: 8px 12px; text-align: left; font-weight: 600; font-size: 10.5px; letter-spacing: .4px; text-transform: uppercase; color: var(--mono-muted); border-bottom: 1px solid var(--mono-border); }
.table-container td { padding: 8px 12px; border-bottom: 1px solid var(--mono-border); font-size: 12.5px; color: var(--mono-text); vertical-align: middle; }
.table-container tbody tr:hover { background: var(--mono-hover); }
.table-container td[colspan] { color: var(--mono-muted) !important; }
.table-container td div[style*="color: #5f6368"] { color: var(--mono-muted) !important; }

.user-avatar { width: 30px; height: 30px; border-radius: 999px; background: var(--mono-solid); color: var(--mono-on-solid); display: inline-flex; align-items: center; justify-content: center; font-weight: 600; font-size: 11px; margin-right: 10px; }

body .badge { padding: 1px 8px; border-radius: 999px; font-size: 10px; font-weight: 600; letter-spacing: .4px; text-transform: uppercase; display: inline-block; background: transparent !important; color: var(--mono-text-2) !important; border: 1px solid var(--mono-border) !important; }
body .badge.active, body .badge.super_admin { color: var(--mono-text) !important; border-color: var(--mono-border-strong) !important; }
body .badge.suspended { border-style: dashed !important; }

body .action-btn { height: 28px; width: 28px; padding: 0; display: inline-flex; align-items: center; justify-content: center; border: 1px solid var(--mono-border) !important; border-radius: 6px; background: var(--mono-surface) !important; color: var(--mono-text-2) !important; margin-right: 4px; }
body .action-btn:hover { background: var(--mono-hover) !important; color: var(--mono-text) !important; border-color: var(--mono-border-strong) !important; }

.modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0, 0, 0, .45); z-index: 1000; align-items: center; justify-content: center; padding: 16px; }
.modal.show { display: flex; }
body .modal-content { background: var(--mono-surface) !important; border: 1px solid var(--mono-border) !important; border-radius: 10px !important; box-shadow: var(--mono-shadow); width: 90%; max-width: 420px; max-height: 90vh; overflow-y: auto; }
.modal-header { padding: 12px 14px; border-bottom: 1px solid var(--mono-border); display: flex; justify-content: space-between; align-items: center; }
.modal-title { font-size: 14px; font-weight: 600; color: var(--mono-text); margin: 0; }
.modal-body { padding: 14px; }
.modal-body p { margin: 0 0 10px; font-size: 12.5px; color: var(--mono-muted) !important; }
.form-group { margin-bottom: 10px; }
.form-group label { display: block; margin-bottom: 4px; font-weight: 600; font-size: 10.5px; letter-spacing: .4px; text-transform: uppercase; color: var(--mono-muted); }
.form-group input, .form-group select { width: 100%; height: 34px; padding: 0 10px; border: 1px solid var(--mono-border); border-radius: 6px; font-family: inherit; font-size: 12.5px; background: var(--mono-surface); color: var(--mono-text); box-sizing: border-box; }
.form-group input:focus, .form-group select:focus { outline: none; border-color: var(--mono-border-strong); box-shadow: 0 0 0 2px var(--mono-ring); }
.modal-footer { padding: 10px 14px; border-top: 1px solid var(--mono-border); display: flex; justify-content: flex-end; gap: 8px; }
.modal-footer .material-btn { height: 30px; }

.alert { padding: 10px 12px; border-radius: 8px; margin-bottom: 12px; display: flex; align-items: center; gap: 8px; font-size: 12.5px; background: var(--mono-surface-2) !important; color: var(--mono-text) !important; border: 1px solid var(--mono-border) !important; border-left: 3px solid var(--mono-border-strong) !important; }
.alert .mi { font-size: 16px; }
</style>

<?php if ($message): ?>
<div class="alert <?php echo $message_type; ?>">
    <span class="mi <?php echo 'mi-' . ($message_type == 'success' ? 'check_circle' : 'error'); ?>"></span>
    <span><?php echo htmlspecialchars($message); ?></span>
</div>
<?php endif; ?>

<div class="us-head">
    <div>
        <h2>Users</h2>
        <p>All accounts across roles — search, filter and manage access.</p>
    </div>
    <div class="us-stats">
        <div class="us-stat"><b><?php echo $total_users; ?></b><span>Total</span></div>
        <div class="us-stat"><b><?php echo $active_users; ?></b><span>Active</span></div>
        <div class="us-stat"><b><?php echo $admin_count; ?></b><span>Admins</span></div>
        <div class="us-stat"><b><?php echo $teacher_count; ?></b><span>Teachers</span></div>
        <div class="us-stat"><b><?php echo $parent_count; ?></b><span>Parents</span></div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h2 class="card-title">All Users</h2>
        <button class="material-btn primary" onclick="openAddModal()">
            <span class="mi mi-add"></span>
            <span>Add User</span>
        </button>
    </div>
    <div class="card-body">
        <form method="GET" class="filter-bar">
            <input type="text" name="search" placeholder="Search by name, email, username..." value="<?php echo htmlspecialchars($search); ?>">
            <select name="role">
                <option value="">All Roles</option>
                <option value="super_admin" <?php echo $role_filter == 'super_admin' ? 'selected' : ''; ?>>Super Admin</option>
                <option value="teacher" <?php echo $role_filter == 'teacher' ? 'selected' : ''; ?>>Teacher</option>
                <option value="parent" <?php echo $role_filter == 'parent' ? 'selected' : ''; ?>>Parent</option>
            </select>
            <select name="status">
                <option value="">All Status</option>
                <option value="active" <?php echo $status_filter == 'active' ? 'selected' : ''; ?>>Active</option>
                <option value="inactive" <?php echo $status_filter == 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                <option value="suspended" <?php echo $status_filter == 'suspended' ? 'selected' : ''; ?>>Suspended</option>
            </select>
            <button type="submit" class="material-btn primary">
                <span class="mi mi-search"></span>
                <span>Filter</span>
            </button>
            <a href="users" class="material-btn outlined">
                <span class="mi mi-clear"></span>
                <span>Clear</span>
            </a>
        </form>
        
        <div class="table-container">
            <table data-export data-import="users" data-export-title="Users" data-import-cols="Full Name, Username, Email, Phone, Role, Status">
                <thead>
                    <tr>
                        <th>User</th>
                        <th>Email</th>
                        <th>Role</th>
                        <th>Phone</th>
                        <th>Status</th>
                        <th>Created</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($users)): ?>
                    <tr>
                        <td colspan="7" style="text-align: center; padding: 40px; color: #9aa0a6;">
                            <span class="mi mi-people_outline" style="font-size: 48px; display: block; margin-bottom: 8px;"></span>
                            No users found
                        </td>
                    </tr>
                    <?php else: ?>
                        <?php foreach ($users as $user): ?>
                        <tr>
                            <td>
                                <div style="display: flex; align-items: center;">
                                    <div class="user-avatar">
                                        <?php echo strtoupper(substr($user['full_name'], 0, 1)); ?>
                                    </div>
                                    <div>
                                        <div style="font-weight: 500;"><?php echo htmlspecialchars($user['full_name']); ?></div>
                                        <div style="font-size: 12px; color: #5f6368;">@<?php echo htmlspecialchars($user['username']); ?></div>
                                    </div>
                                </div>
                            </td>
                            <td><?php echo htmlspecialchars($user['email']); ?></td>
                            <td><span class="badge <?php echo $user['role']; ?>"><?php echo ucfirst(str_replace('_', ' ', $user['role'])); ?></span></td>
                            <td><?php echo htmlspecialchars($user['phone'] ?? '-'); ?></td>
                            <td><span class="badge <?php echo $user['status']; ?>"><?php echo ucfirst($user['status']); ?></span></td>
                            <td><?php echo date('M d, Y', strtotime($user['created_at'])); ?></td>
                            <td>
                                <button class="action-btn edit" onclick='openEditModal(<?php echo json_encode($user); ?>)'>
                                    <span class="mi mi-edit" style="font-size: 16px;"></span>
                                </button>
                                <button class="action-btn reset" onclick="openResetModal(<?php echo $user['id']; ?>, '<?php echo htmlspecialchars($user['full_name']); ?>')">
                                    <span class="mi mi-lock_reset" style="font-size: 16px;"></span>
                                </button>
                                <?php if ($user['id'] != $_SESSION['user_id']): ?>
                                <button class="action-btn delete" onclick="confirmDelete(<?php echo $user['id']; ?>, '<?php echo htmlspecialchars($user['full_name']); ?>')">
                                    <span class="mi mi-delete" style="font-size: 16px;"></span>
                                </button>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Add User Modal -->
<div class="modal" id="addModal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title">Add New User</h3>
            <button onclick="closeModal('addModal')" style="background: none; border: none; cursor: pointer;">
                <span class="mi mi-close"></span>
            </button>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="add_user">
            <div class="modal-body">
                <div class="form-group">
                    <label>Full Name <span style="color: red;">*</span></label>
                    <input type="text" name="full_name" required>
                </div>
                <div class="form-group">
                    <label>Username <span style="color: red;">*</span></label>
                    <input type="text" name="username" required>
                </div>
                <div class="form-group">
                    <label>Email <span style="color: red;">*</span></label>
                    <input type="email" name="email" required>
                </div>
                <div class="form-group">
                    <label>Phone</label>
                    <input type="text" name="phone">
                </div>
                <div class="form-group">
                    <label>Role <span style="color: red;">*</span></label>
                    <select name="role" required>
                        <option value="">Select Role</option>
                        <option value="super_admin">Super Admin</option>
                        <option value="teacher">Teacher</option>
                        <option value="parent">Parent</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Password <span style="color: red;">*</span></label>
                    <input type="password" name="password" required>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="material-btn outlined" onclick="closeModal('addModal')">Cancel</button>
                <button type="submit" class="material-btn primary">
                    <span class="mi mi-add"></span>
                    <span>Add User</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Edit User Modal -->
<div class="modal" id="editModal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title">Edit User</h3>
            <button onclick="closeModal('editModal')" style="background: none; border: none; cursor: pointer;">
                <span class="mi mi-close"></span>
            </button>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="edit_user">
            <input type="hidden" name="user_id" id="edit_user_id">
            <div class="modal-body">
                <div class="form-group">
                    <label>Full Name <span style="color: red;">*</span></label>
                    <input type="text" name="full_name" id="edit_full_name" required>
                </div>
                <div class="form-group">
                    <label>Username <span style="color: red;">*</span></label>
                    <input type="text" name="username" id="edit_username" required>
                </div>
                <div class="form-group">
                    <label>Email <span style="color: red;">*</span></label>
                    <input type="email" name="email" id="edit_email" required>
                </div>
                <div class="form-group">
                    <label>Phone</label>
                    <input type="text" name="phone" id="edit_phone">
                </div>
                <div class="form-group">
                    <label>Role <span style="color: red;">*</span></label>
                    <select name="role" id="edit_role" required>
                        <option value="super_admin">Super Admin</option>
                        <option value="teacher">Teacher</option>
                        <option value="parent">Parent</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Status <span style="color: red;">*</span></label>
                    <select name="status" id="edit_status" required>
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                        <option value="suspended">Suspended</option>
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="material-btn outlined" onclick="closeModal('editModal')">Cancel</button>
                <button type="submit" class="material-btn primary">
                    <span class="mi mi-save"></span>
                    <span>Save Changes</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Reset Password Modal -->
<div class="modal" id="resetModal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title">Reset Password</h3>
            <button onclick="closeModal('resetModal')" style="background: none; border: none; cursor: pointer;">
                <span class="mi mi-close"></span>
            </button>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="reset_password">
            <input type="hidden" name="user_id" id="reset_user_id">
            <div class="modal-body">
                <p style="margin-bottom: 20px; color: #5f6368;">Reset password for <strong id="reset_user_name"></strong></p>
                <div class="form-group">
                    <label>New Password <span style="color: red;">*</span></label>
                    <input type="password" name="new_password" required>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="material-btn outlined" onclick="closeModal('resetModal')">Cancel</button>
                <button type="submit" class="material-btn primary">
                    <span class="mi mi-lock_reset"></span>
                    <span>Reset Password</span>
                </button>
            </div>
        </form>
    </div>
</div>

<form method="POST" id="deleteForm" style="display: none;">
    <input type="hidden" name="action" value="delete_user">
    <input type="hidden" name="user_id" id="delete_user_id">
</form>

<script>
function openAddModal() {
    document.getElementById('addModal').classList.add('show');
}

function openEditModal(user) {
    document.getElementById('edit_user_id').value = user.id;
    document.getElementById('edit_full_name').value = user.full_name;
    document.getElementById('edit_username').value = user.username;
    document.getElementById('edit_email').value = user.email;
    document.getElementById('edit_phone').value = user.phone || '';
    document.getElementById('edit_role').value = user.role;
    document.getElementById('edit_status').value = user.status;
    document.getElementById('editModal').classList.add('show');
}

function openResetModal(userId, userName) {
    document.getElementById('reset_user_id').value = userId;
    document.getElementById('reset_user_name').textContent = userName;
    document.getElementById('resetModal').classList.add('show');
}

function closeModal(modalId) {
    document.getElementById(modalId).classList.remove('show');
}

function confirmDelete(userId, userName) {
    if (confirm('Are you sure you want to delete user "' + userName + '"? This action cannot be undone.')) {
        document.getElementById('delete_user_id').value = userId;
        document.getElementById('deleteForm').submit();
    }
}

document.querySelectorAll('.modal').forEach(modal => {
    modal.addEventListener('click', function(e) {
        if (e.target === this) {
            this.classList.remove('show');
        }
    });
});
</script>

<?php require_once 'includes/footer.php'; ?>
