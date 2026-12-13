<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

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
            
            $message = "User updated successfully!";
            $message_type = 'success';
        }
        
        elseif ($action == 'reset_password') {
            $user_id = (int)$_POST['user_id'];
            $new_password = $_POST['new_password'];
            
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
            $stmt = $db->prepare("UPDATE users SET password = ? WHERE id = ?");
            $stmt->execute([$hashed_password, $user_id]);
            
            $message = "Password reset successfully!";
            $message_type = 'success';
        }
        
        elseif ($action == 'delete_user') {
            $user_id = (int)$_POST['user_id'];
            
            if ($user_id == $_SESSION['user_id']) {
                throw new Exception("You cannot delete your own account!");
            }
            
            $stmt = $db->prepare("DELETE FROM users WHERE id = ?");
            $stmt->execute([$user_id]);
            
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
.stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; margin-bottom: 24px; }
.stat-card { background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
.stat-card .stat-value { font-size: 32px; font-weight: 700; color: #1976d2; margin: 8px 0; }
.stat-card .stat-label { font-size: 14px; color: #5f6368; }
.stat-card .material-icons { font-size: 40px; color: #1976d2; opacity: 0.3; }
.card { background: white; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); margin-bottom: 24px; }
.card-header { padding: 20px 24px; border-bottom: 1px solid #e0e0e0; display: flex; justify-content: space-between; align-items: center; }
.card-title { font-size: 18px; font-weight: 500; margin: 0; }
.card-body { padding: 24px; }
.filter-bar { display: flex; gap: 12px; margin-bottom: 20px; flex-wrap: wrap; }
.filter-bar input, .filter-bar select { padding: 10px 16px; border: 1px solid #dadce0; border-radius: 4px; font-size: 14px; flex: 1; min-width: 200px; }
.table-container { overflow-x: auto; }
table { width: 100%; border-collapse: collapse; }
th { background: #f8f9fa; padding: 12px 16px; text-align: left; font-weight: 500; font-size: 13px; color: #5f6368; border-bottom: 2px solid #e0e0e0; }
td { padding: 16px; border-bottom: 1px solid #f0f0f0; font-size: 14px; }
tr:hover { background: #f8f9fa; }
.user-avatar { width: 40px; height: 40px; border-radius: 50%; background: #1976d2; display: inline-flex; align-items: center; justify-content: center; color: white; font-weight: 500; font-size: 16px; margin-right: 12px; }
.badge { padding: 4px 12px; border-radius: 12px; font-size: 12px; font-weight: 500; display: inline-block; }
.badge.active { background: #e8f5e9; color: #2e7d32; }
.badge.inactive { background: #fff3e0; color: #f57c00; }
.badge.suspended { background: #ffebee; color: #c62828; }
.badge.super_admin { background: #e3f2fd; color: #1976d2; }
.badge.teacher { background: #f3e5f5; color: #7b1fa2; }
.badge.parent { background: #e0f2f1; color: #00796b; }
.action-btn { padding: 6px 12px; border: none; border-radius: 4px; cursor: pointer; font-size: 13px; margin-right: 4px; transition: all 0.2s; }
.action-btn.edit { background: #e3f2fd; color: #1976d2; }
.action-btn.edit:hover { background: #1976d2; color: white; }
.action-btn.reset { background: #fff3e0; color: #f57c00; }
.action-btn.reset:hover { background: #f57c00; color: white; }
.action-btn.delete { background: #ffebee; color: #c62828; }
.action-btn.delete:hover { background: #c62828; color: white; }
.modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 1000; align-items: center; justify-content: center; }
.modal.show { display: flex; }
.modal-content { background: white; border-radius: 8px; width: 90%; max-width: 600px; max-height: 90vh; overflow-y: auto; }
.modal-header { padding: 20px 24px; border-bottom: 1px solid #e0e0e0; display: flex; justify-content: space-between; align-items: center; }
.modal-title { font-size: 18px; font-weight: 500; margin: 0; }
.modal-body { padding: 24px; }
.form-group { margin-bottom: 20px; }
.form-group label { display: block; margin-bottom: 8px; font-weight: 500; font-size: 14px; color: #202124; }
.form-group input, .form-group select { width: 100%; padding: 10px 16px; border: 1px solid #dadce0; border-radius: 4px; font-size: 14px; }
.form-group input:focus, .form-group select:focus { outline: none; border-color: #1976d2; }
.modal-footer { padding: 16px 24px; border-top: 1px solid #e0e0e0; display: flex; justify-content: flex-end; gap: 12px; }
.alert { padding: 16px 20px; border-radius: 4px; margin-bottom: 20px; display: flex; align-items: center; gap: 12px; }
.alert.success { background: #e8f5e9; color: #2e7d32; border-left: 4px solid #2e7d32; }
.alert.error { background: #ffebee; color: #c62828; border-left: 4px solid #c62828; }
</style>

<?php if ($message): ?>
<div class="alert <?php echo $message_type; ?>">
    <span class="material-icons"><?php echo $message_type == 'success' ? 'check_circle' : 'error'; ?></span>
    <span><?php echo htmlspecialchars($message); ?></span>
</div>
<?php endif; ?>

<div class="stats-grid">
    <div class="stat-card">
        <span class="material-icons">people</span>
        <div class="stat-value"><?php echo $total_users; ?></div>
        <div class="stat-label">Total Users</div>
    </div>
    <div class="stat-card">
        <span class="material-icons">check_circle</span>
        <div class="stat-value"><?php echo $active_users; ?></div>
        <div class="stat-label">Active Users</div>
    </div>
    <div class="stat-card">
        <span class="material-icons">admin_panel_settings</span>
        <div class="stat-value"><?php echo $admin_count; ?></div>
        <div class="stat-label">Administrators</div>
    </div>
    <div class="stat-card">
        <span class="material-icons">school</span>
        <div class="stat-value"><?php echo $teacher_count; ?></div>
        <div class="stat-label">Teachers</div>
    </div>
    <div class="stat-card">
        <span class="material-icons">family_restroom</span>
        <div class="stat-value"><?php echo $parent_count; ?></div>
        <div class="stat-label">Parents</div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h2 class="card-title">All Users</h2>
        <button class="material-btn" onclick="openAddModal()" style="background: #2e7d32; color: white;">
            <span class="material-icons">add</span>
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
            <button type="submit" class="material-btn" style="background: #1976d2; color: white;">
                <span class="material-icons">search</span>
                <span>Filter</span>
            </button>
            <a href="users.php" class="material-btn outlined">
                <span class="material-icons">clear</span>
                <span>Clear</span>
            </a>
        </form>
        
        <div class="table-container">
            <table>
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
                            <span class="material-icons" style="font-size: 48px; display: block; margin-bottom: 8px;">people_outline</span>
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
                                    <span class="material-icons" style="font-size: 16px;">edit</span>
                                </button>
                                <button class="action-btn reset" onclick="openResetModal(<?php echo $user['id']; ?>, '<?php echo htmlspecialchars($user['full_name']); ?>')">
                                    <span class="material-icons" style="font-size: 16px;">lock_reset</span>
                                </button>
                                <?php if ($user['id'] != $_SESSION['user_id']): ?>
                                <button class="action-btn delete" onclick="confirmDelete(<?php echo $user['id']; ?>, '<?php echo htmlspecialchars($user['full_name']); ?>')">
                                    <span class="material-icons" style="font-size: 16px;">delete</span>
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
                <span class="material-icons">close</span>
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
                <button type="submit" class="material-btn" style="background: #2e7d32; color: white;">
                    <span class="material-icons">add</span>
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
                <span class="material-icons">close</span>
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
                <button type="submit" class="material-btn" style="background: #1976d2; color: white;">
                    <span class="material-icons">save</span>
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
                <span class="material-icons">close</span>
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
                <button type="submit" class="material-btn" style="background: #f57c00; color: white;">
                    <span class="material-icons">lock_reset</span>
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
