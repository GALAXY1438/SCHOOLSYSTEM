<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$message = '';
$message_type = '';
$activeTab = $_GET['tab'] ?? 'teachers';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $action = $_POST['action'] ?? '';
    
    try {
        if ($action == 'update_teacher_credentials') {
            $user_id = (int)$_POST['user_id'];
            $new_username = sanitize($_POST['new_username']);
            $new_password = $_POST['new_password'];
            
            if (empty($new_username)) {
                throw new Exception("Username cannot be empty");
            }
            
            // Check if username already exists for another user
            $stmt = $db->prepare("SELECT COUNT(*) FROM users WHERE username = ? AND id != ?");
            $stmt->execute([$new_username, $user_id]);
            if ($stmt->fetchColumn() > 0) {
                throw new Exception("Username already exists");
            }
            
            // Update username
            $stmt = $db->prepare("UPDATE users SET username = ? WHERE id = ?");
            $stmt->execute([$new_username, $user_id]);
            
            // Update password if provided
            if (!empty($new_password)) {
                $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                $stmt = $db->prepare("UPDATE users SET password = ? WHERE id = ?");
                $stmt->execute([$hashed_password, $user_id]);
                $message = "Credentials updated successfully! New username: $new_username, New password: $new_password";
            } else {
                $message = "Username updated successfully! New username: $new_username";
            }
            
            $message_type = 'success';
            $activeTab = 'teachers';
        }
        
        if ($action == 'update_parent_credentials') {
            $user_id = (int)$_POST['user_id'];
            $new_username = sanitize($_POST['new_username']);
            $new_password = $_POST['new_password'];
            
            if (empty($new_username)) {
                throw new Exception("Username cannot be empty");
            }
            
            // Check if username already exists for another user
            $stmt = $db->prepare("SELECT COUNT(*) FROM users WHERE username = ? AND id != ?");
            $stmt->execute([$new_username, $user_id]);
            if ($stmt->fetchColumn() > 0) {
                throw new Exception("Username already exists");
            }
            
            // Update username
            $stmt = $db->prepare("UPDATE users SET username = ? WHERE id = ?");
            $stmt->execute([$new_username, $user_id]);
            
            // Update password if provided
            if (!empty($new_password)) {
                $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                $stmt = $db->prepare("UPDATE users SET password = ? WHERE id = ?");
                $stmt->execute([$hashed_password, $user_id]);
                $message = "Credentials updated successfully! New username: $new_username, New password: $new_password";
            } else {
                $message = "Username updated successfully! New username: $new_username";
            }
            
            $message_type = 'success';
            $activeTab = 'parents';
        }
        
        if ($action == 'reset_teacher_password') {
            $user_id = (int)$_POST['user_id'];
            $teacher_id = sanitize($_POST['teacher_id']);
            
            // Reset password to teacher_id
            $hashed_password = password_hash($teacher_id, PASSWORD_DEFAULT);
            $stmt = $db->prepare("UPDATE users SET password = ? WHERE id = ?");
            $stmt->execute([$hashed_password, $user_id]);
            
            $message = "Password reset successfully! New password: $teacher_id";
            $message_type = 'success';
            $activeTab = 'teachers';
        }
        
        if ($action == 'reset_parent_password') {
            $user_id = (int)$_POST['user_id'];
            $parent_phone = sanitize($_POST['parent_phone']);
            
            // Reset password to parent phone
            $hashed_password = password_hash($parent_phone, PASSWORD_DEFAULT);
            $stmt = $db->prepare("UPDATE users SET password = ? WHERE id = ?");
            $stmt->execute([$hashed_password, $user_id]);
            
            $message = "Password reset successfully! New password: $parent_phone";
            $message_type = 'success';
            $activeTab = 'parents';
        }
        
    } catch (Exception $e) {
        $message = "Error: " . $e->getMessage();
        $message_type = 'error';
    }
}

// Get all teachers with their credentials
$stmt = $db->query("
    SELECT u.id as user_id, u.username, u.email, u.full_name, u.status, 
           t.teacher_id, t.phone
    FROM users u
    JOIN teachers t ON u.id = t.user_id
    WHERE u.role = 'teacher'
    ORDER BY t.teacher_id
");
$teachers = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get all parents with their credentials
$stmt = $db->query("
    SELECT u.id as user_id, u.username, u.email, u.full_name, u.status,
           p.phone, p.id as parent_id,
           GROUP_CONCAT(CONCAT(s.first_name, ' ', s.last_name, ' (', s.admission_number, ')') SEPARATOR ', ') as children
    FROM users u
    JOIN parents p ON u.id = p.user_id
    LEFT JOIN student_parents sp ON p.id = sp.parent_id
    LEFT JOIN students s ON sp.student_id = s.id
    WHERE u.role = 'parent'
    GROUP BY u.id, u.username, u.email, u.full_name, u.status, p.phone, p.id
    ORDER BY u.full_name
");
$parents = $stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = "Manage Login Credentials";
include 'includes/header.php';
?>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

.credentials-container {
    max-width: 100%;
    padding: 0;
}

.page-header {
    background: linear-gradient(135deg, #1976d2 0%, #1565c0 100%);
    color: white;
    padding: 32px 24px;
    margin: -24px -24px 32px -24px;
    border-radius: 0 0 16px 16px;
    box-shadow: 0 4px 12px rgba(25, 118, 210, 0.3);
}

.page-header h1 {
    font-size: 28px;
    font-weight: 600;
    margin-bottom: 8px;
    display: flex;
    align-items: center;
    gap: 16px;
}

.page-header p {
    font-size: 16px;
    opacity: 0.9;
    font-weight: 400;
}

.info-card {
    background: white;
    border-radius: 12px;
    padding: 24px;
    margin-bottom: 32px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.08);
    border: 1px solid #e3f2fd;
    border-left: 4px solid #2196f3;
}

.info-card-header {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 16px;
}

.info-card-header .material-icons {
    color: #2196f3;
    font-size: 24px;
}

.info-card-title {
    font-size: 18px;
    font-weight: 600;
    color: #1976d2;
}

.credentials-grid {
    display: grid;
    grid-template-columns: 300px 1fr;
    gap: 24px;
    height: calc(100vh - 300px);
}

.sidebar-nav {
    background: white;
    border-radius: 12px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.08);
    padding: 8px;
    height: fit-content;
}

.nav-item {
    display: flex;
    align-items: center;
    gap: 16px;
    padding: 16px 20px;
    border-radius: 8px;
    cursor: pointer;
    transition: all 0.2s ease;
    font-weight: 500;
    color: #5f6368;
    margin-bottom: 4px;
}

.nav-item:hover {
    background: #f8f9fa;
    color: #1976d2;
}

.nav-item.active {
    background: linear-gradient(135deg, #e3f2fd 0%, #bbdefb 100%);
    color: #1976d2;
    box-shadow: 0 2px 4px rgba(25, 118, 210, 0.2);
}

.nav-item .material-icons {
    font-size: 24px;
}

.nav-item .nav-text {
    font-size: 15px;
}

.nav-item .nav-count {
    background: #e0e0e0;
    color: #616161;
    padding: 2px 8px;
    border-radius: 12px;
    font-size: 12px;
    font-weight: 600;
    margin-left: auto;
}

.nav-item.active .nav-count {
    background: #1976d2;
    color: white;
}

.content-area {
    background: white;
    border-radius: 12px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.08);
    overflow: hidden;
}

.content-header {
    background: #fafafa;
    padding: 20px 24px;
    border-bottom: 1px solid #e0e0e0;
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.content-title {
    font-size: 20px;
    font-weight: 600;
    color: #202124;
    display: flex;
    align-items: center;
    gap: 12px;
}

.search-box {
    position: relative;
    width: 300px;
}

.search-box input {
    width: 100%;
    padding: 10px 16px 10px 48px;
    border: 1px solid #dadce0;
    border-radius: 24px;
    font-size: 14px;
    background: white;
    transition: all 0.2s ease;
}

.search-box input:focus {
    outline: none;
    border-color: #1976d2;
    box-shadow: 0 0 0 2px rgba(25, 118, 210, 0.2);
}

.search-box .material-icons {
    position: absolute;
    left: 16px;
    top: 50%;
    transform: translateY(-50%);
    color: #9aa0a6;
    font-size: 20px;
}

.table-container {
    overflow-x: auto;
    max-height: calc(100vh - 400px);
}

.modern-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 14px;
}

.modern-table thead {
    position: sticky;
    top: 0;
    z-index: 10;
}

.modern-table th {
    background: #f8f9fa;
    padding: 16px 20px;
    text-align: left;
    font-weight: 600;
    color: #202124;
    font-size: 13px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    border-bottom: 2px solid #e8eaed;
}

.modern-table td {
    padding: 16px 20px;
    border-bottom: 1px solid #f0f0f0;
    color: #5f6368;
    vertical-align: middle;
}

.modern-table tbody tr {
    transition: all 0.2s ease;
}

.modern-table tbody tr:hover {
    background: #f8f9fa;
    transform: translateY(-1px);
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

.user-info {
    display: flex;
    align-items: center;
    gap: 12px;
}

.user-avatar {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    background: linear-gradient(135deg, #1976d2, #42a5f5);
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-weight: 600;
    font-size: 16px;
}

.user-details h4 {
    font-size: 15px;
    font-weight: 600;
    color: #202124;
    margin-bottom: 2px;
}

.user-details p {
    font-size: 13px;
    color: #5f6368;
    margin: 0;
}

.credential-info {
    background: #f8f9fa;
    padding: 8px 12px;
    border-radius: 6px;
    font-family: 'Courier New', monospace;
    font-size: 13px;
    color: #1976d2;
    border: 1px solid #e3f2fd;
}

.status-badge {
    padding: 6px 12px;
    border-radius: 16px;
    font-size: 11px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    display: inline-flex;
    align-items: center;
    gap: 4px;
}

.status-active {
    background: #e8f5e9;
    color: #2e7d32;
}

.status-inactive {
    background: #ffebee;
    color: #d32f2f;
}

.action-buttons {
    display: flex;
    gap: 8px;
}

.btn {
    padding: 8px 16px;
    border: none;
    border-radius: 6px;
    font-size: 13px;
    font-weight: 500;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    text-decoration: none;
    transition: all 0.2s ease;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.btn:hover {
    transform: translateY(-1px);
    box-shadow: 0 2px 8px rgba(0,0,0,0.2);
}

.btn-primary {
    background: linear-gradient(135deg, #1976d2, #1565c0);
    color: white;
}

.btn-secondary {
    background: linear-gradient(135deg, #757575, #616161);
    color: white;
}

.btn-warning {
    background: linear-gradient(135deg, #f57c00, #ef6c00);
    color: white;
}

.btn .material-icons {
    font-size: 16px;
}

.modal {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0,0,0,0.6);
    z-index: 2000;
    align-items: center;
    justify-content: center;
    backdrop-filter: blur(4px);
}

.modal.show {
    display: flex;
}

.modal-content {
    background: white;
    border-radius: 16px;
    padding: 32px;
    max-width: 500px;
    width: 90%;
    max-height: 90vh;
    overflow-y: auto;
    box-shadow: 0 8px 32px rgba(0,0,0,0.3);
    animation: modalSlideIn 0.3s ease;
}

@keyframes modalSlideIn {
    from {
        opacity: 0;
        transform: translateY(-20px) scale(0.95);
    }
    to {
        opacity: 1;
        transform: translateY(0) scale(1);
    }
}

.modal-header {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 24px;
    padding-bottom: 16px;
    border-bottom: 1px solid #e0e0e0;
}

.modal-header .material-icons {
    color: #1976d2;
    font-size: 28px;
}

.modal-header h3 {
    font-size: 20px;
    font-weight: 600;
    color: #202124;
    margin: 0;
}

.form-group {
    margin-bottom: 20px;
}

.form-group label {
    display: block;
    font-weight: 600;
    margin-bottom: 8px;
    color: #202124;
    font-size: 14px;
}

.form-control {
    width: 100%;
    padding: 14px 16px;
    border: 2px solid #e0e0e0;
    border-radius: 8px;
    font-size: 14px;
    transition: all 0.2s ease;
    background: white;
}

.form-control:focus {
    outline: none;
    border-color: #1976d2;
    box-shadow: 0 0 0 3px rgba(25, 118, 210, 0.1);
}

.form-control:read-only {
    background: #f8f9fa;
    color: #5f6368;
}

.form-help {
    font-size: 12px;
    color: #5f6368;
    margin-top: 4px;
}

.password-preview {
    background: linear-gradient(135deg, #e8f5e9, #c8e6c9);
    border: 1px solid #4caf50;
    padding: 16px;
    border-radius: 8px;
    margin: 16px 0;
    text-align: center;
}

.password-preview strong {
    color: #2e7d32;
    font-size: 16px;
}

.modal-actions {
    display: flex;
    gap: 12px;
    justify-content: flex-end;
    margin-top: 32px;
    padding-top: 16px;
    border-top: 1px solid #e0e0e0;
}

.alert {
    padding: 16px 20px;
    border-radius: 8px;
    margin-bottom: 24px;
    display: flex;
    align-items: center;
    gap: 12px;
    font-weight: 500;
}

.alert-success {
    background: linear-gradient(135deg, #e8f5e9, #c8e6c9);
    color: #2e7d32;
    border: 1px solid #4caf50;
}

.alert-error {
    background: linear-gradient(135deg, #ffebee, #ffcdd2);
    color: #c62828;
    border: 1px solid #f44336;
}

.empty-state {
    text-align: center;
    padding: 60px 20px;
    color: #9aa0a6;
}

.empty-state .material-icons {
    font-size: 64px;
    margin-bottom: 16px;
    opacity: 0.5;
}

@media (max-width: 768px) {
    .credentials-grid {
        grid-template-columns: 1fr;
        gap: 16px;
    }
    
    .sidebar-nav {
        display: flex;
        overflow-x: auto;
        padding: 8px;
    }
    
    .nav-item {
        min-width: 200px;
        margin-right: 8px;
        margin-bottom: 0;
    }
    
    .search-box {
        width: 100%;
    }
    
    .content-header {
        flex-direction: column;
        gap: 16px;
        align-items: stretch;
    }
    
    .modal-content {
        margin: 20px;
        width: calc(100% - 40px);
    }
}
</style>

<div class="credentials-container">
    <?php if ($message): ?>
    <div class="alert alert-<?php echo $message_type; ?>">
        <span class="material-icons"><?php echo $message_type == 'success' ? 'check_circle' : 'error'; ?></span>
        <span><?php echo $message; ?></span>
    </div>
    <?php endif; ?>

    <div class="page-header">
        <h1>
            <span class="material-icons">admin_panel_settings</span>
            Manage Login Credentials
        </h1>
        <p>Manage and reset login credentials for teachers and parents</p>
    </div>

    <div class="info-card">
        <div class="info-card-header">
            <span class="material-icons">info</span>
            <div class="info-card-title">Default Credentials Information</div>
        </div>
        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 24px;">
            <div>
                <h4 style="color: #1976d2; margin-bottom: 8px; display: flex; align-items: center; gap: 8px;">
                    <span class="material-icons" style="font-size: 20px;">people</span>
                    Teachers
                </h4>
                <p style="color: #5f6368; margin-bottom: 4px;"><strong>Username:</strong> Teacher ID</p>
                <p style="color: #5f6368;"><strong>Password:</strong> Teacher ID</p>
            </div>
            <div>
                <h4 style="color: #1976d2; margin-bottom: 8px; display: flex; align-items: center; gap: 8px;">
                    <span class="material-icons" style="font-size: 20px;">family_restroom</span>
                    Parents
                </h4>
                <p style="color: #5f6368; margin-bottom: 4px;"><strong>Username:</strong> Student Admission Number</p>
                <p style="color: #5f6368;"><strong>Password:</strong> Parent Phone Number</p>
            </div>
        </div>
    </div>

    <div class="credentials-grid">
        <div class="sidebar-nav">
            <div class="nav-item <?php echo $activeTab == 'teachers' ? 'active' : ''; ?>" onclick="switchTab('teachers')">
                <span class="material-icons">people</span>
                <div class="nav-text">Teachers</div>
                <div class="nav-count"><?php echo count($teachers); ?></div>
            </div>
            <div class="nav-item <?php echo $activeTab == 'parents' ? 'active' : ''; ?>" onclick="switchTab('parents')">
                <span class="material-icons">family_restroom</span>
                <div class="nav-text">Parents</div>
                <div class="nav-count"><?php echo count($parents); ?></div>
            </div>
        </div>

        <div class="content-area">
            <!-- Teachers Tab -->
            <div id="teachers-tab" class="tab-content <?php echo $activeTab == 'teachers' ? 'active' : ''; ?>">
                <div class="content-header">
                    <div class="content-title">
                        <span class="material-icons">people</span>
                        Teacher Credentials
                    </div>
                    <div class="search-box">
                        <span class="material-icons">search</span>
                        <input type="text" placeholder="Search teachers..." id="teacherSearch" onkeyup="filterTable('teachersTable', this.value)">
                    </div>
                </div>
                
                <div class="table-container">
                    <?php if (empty($teachers)): ?>
                        <div class="empty-state">
                            <span class="material-icons">people_outline</span>
                            <h3>No Teachers Found</h3>
                            <p>No teachers have been added to the system yet.</p>
                        </div>
                    <?php else: ?>
                        <table class="modern-table" id="teachersTable">
                            <thead>
                                <tr>
                                    <th>Teacher</th>
                                    <th>Teacher ID</th>
                                    <th>Username</th>
                                    <th>Contact</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($teachers as $teacher): ?>
                                <tr>
                                    <td>
                                        <div class="user-info">
                                            <div class="user-avatar">
                                                <?php echo strtoupper(substr($teacher['full_name'], 0, 1)); ?>
                                            </div>
                                            <div class="user-details">
                                                <h4><?php echo htmlspecialchars($teacher['full_name']); ?></h4>
                                                <p><?php echo htmlspecialchars($teacher['email']); ?></p>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="credential-info">
                                            <?php echo htmlspecialchars($teacher['teacher_id']); ?>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="credential-info">
                                            <?php echo htmlspecialchars($teacher['username']); ?>
                                        </div>
                                    </td>
                                    <td><?php echo htmlspecialchars($teacher['phone']); ?></td>
                                    <td>
                                        <span class="status-badge status-<?php echo $teacher['status']; ?>">
                                            <span class="material-icons" style="font-size: 12px;">
                                                <?php echo $teacher['status'] == 'active' ? 'check_circle' : 'cancel'; ?>
                                            </span>
                                            <?php echo ucfirst($teacher['status']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="action-buttons">
                                            <button onclick='editTeacherCredentials(<?php echo json_encode($teacher); ?>)' class="btn btn-primary">
                                                <span class="material-icons">edit</span>
                                                Edit
                                            </button>
                                            <button onclick='resetTeacherPassword(<?php echo json_encode($teacher); ?>)' class="btn btn-warning">
                                                <span class="material-icons">refresh</span>
                                                Reset
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Parents Tab -->
            <div id="parents-tab" class="tab-content <?php echo $activeTab == 'parents' ? 'active' : ''; ?>">
                <div class="content-header">
                    <div class="content-title">
                        <span class="material-icons">family_restroom</span>
                        Parent Credentials
                    </div>
                    <div class="search-box">
                        <span class="material-icons">search</span>
                        <input type="text" placeholder="Search parents..." id="parentSearch" onkeyup="filterTable('parentsTable', this.value)">
                    </div>
                </div>
                
                <div class="table-container">
                    <?php if (empty($parents)): ?>
                        <div class="empty-state">
                            <span class="material-icons">family_restroom</span>
                            <h3>No Parents Found</h3>
                            <p>No parents have been added to the system yet.</p>
                        </div>
                    <?php else: ?>
                        <table class="modern-table" id="parentsTable">
                            <thead>
                                <tr>
                                    <th>Parent</th>
                                    <th>Username</th>
                                    <th>Phone</th>
                                    <th>Children</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($parents as $parent): ?>
                                <tr>
                                    <td>
                                        <div class="user-info">
                                            <div class="user-avatar">
                                                <?php echo strtoupper(substr($parent['full_name'], 0, 1)); ?>
                                            </div>
                                            <div class="user-details">
                                                <h4><?php echo htmlspecialchars($parent['full_name']); ?></h4>
                                                <p><?php echo htmlspecialchars($parent['email']); ?></p>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="credential-info">
                                            <?php echo htmlspecialchars($parent['username']); ?>
                                        </div>
                                    </td>
                                    <td><?php echo htmlspecialchars($parent['phone']); ?></td>
                                    <td>
                                        <div style="max-width: 200px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="<?php echo htmlspecialchars($parent['children'] ?? 'No children linked'); ?>">
                                            <?php echo htmlspecialchars($parent['children'] ?? 'No children linked'); ?>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="status-badge status-<?php echo $parent['status']; ?>">
                                            <span class="material-icons" style="font-size: 12px;">
                                                <?php echo $parent['status'] == 'active' ? 'check_circle' : 'cancel'; ?>
                                            </span>
                                            <?php echo ucfirst($parent['status']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="action-buttons">
                                            <button onclick='editParentCredentials(<?php echo json_encode($parent); ?>)' class="btn btn-primary">
                                                <span class="material-icons">edit</span>
                                                Edit
                                            </button>
                                            <button onclick='resetParentPassword(<?php echo json_encode($parent); ?>)' class="btn btn-warning">
                                                <span class="material-icons">refresh</span>
                                                Reset
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Edit Teacher Credentials Modal -->
<div id="editTeacherModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <span class="material-icons">edit</span>
            <h3>Edit Teacher Credentials</h3>
        </div>
        
        <form method="POST">
            <input type="hidden" name="action" value="update_teacher_credentials">
            <input type="hidden" name="user_id" id="edit_teacher_user_id">
            
            <div class="form-group">
                <label>Teacher ID</label>
                <input type="text" id="edit_teacher_id" class="form-control" readonly>
            </div>
            
            <div class="form-group">
                <label>Full Name</label>
                <input type="text" id="edit_teacher_name" class="form-control" readonly>
            </div>
            
            <div class="form-group">
                <label>New Username *</label>
                <input type="text" name="new_username" id="edit_teacher_username" class="form-control" required>
                <div class="form-help">Enter a unique username for this teacher</div>
            </div>
            
            <div class="form-group">
                <label>New Password</label>
                <input type="text" name="new_password" id="edit_teacher_password" class="form-control" placeholder="Leave empty to keep current password">
                <div class="form-help">Password will be visible after update for sharing with the teacher</div>
            </div>
            
            <div class="modal-actions">
                <button type="button" onclick="closeEditTeacherModal()" class="btn btn-secondary">
                    <span class="material-icons">close</span>
                    Cancel
                </button>
                <button type="submit" class="btn btn-primary">
                    <span class="material-icons">save</span>
                    Update Credentials
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Reset Teacher Password Modal -->
<div id="resetTeacherModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <span class="material-icons">refresh</span>
            <h3>Reset Teacher Password</h3>
        </div>
        
        <p style="color: #5f6368; margin-bottom: 20px;">This will reset the password to the default Teacher ID. The teacher will need to use this new password to log in.</p>
        
        <form method="POST">
            <input type="hidden" name="action" value="reset_teacher_password">
            <input type="hidden" name="user_id" id="reset_teacher_user_id">
            <input type="hidden" name="teacher_id" id="reset_teacher_id">
            
            <div class="password-preview">
                <strong>New Password: </strong>
                <span id="reset_teacher_password_display" style="font-family: monospace; font-size: 18px;"></span>
            </div>
            
            <div class="modal-actions">
                <button type="button" onclick="closeResetTeacherModal()" class="btn btn-secondary">
                    <span class="material-icons">close</span>
                    Cancel
                </button>
                <button type="submit" class="btn btn-warning">
                    <span class="material-icons">refresh</span>
                    Reset Password
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Parent Credentials Modal -->
<div id="editParentModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <span class="material-icons">edit</span>
            <h3>Edit Parent Credentials</h3>
        </div>
        
        <form method="POST">
            <input type="hidden" name="action" value="update_parent_credentials">
            <input type="hidden" name="user_id" id="edit_parent_user_id">
            
            <div class="form-group">
                <label>Full Name</label>
                <input type="text" id="edit_parent_name" class="form-control" readonly>
            </div>
            
            <div class="form-group">
                <label>Children</label>
                <input type="text" id="edit_parent_children" class="form-control" readonly>
            </div>
            
            <div class="form-group">
                <label>New Username *</label>
                <input type="text" name="new_username" id="edit_parent_username" class="form-control" required>
                <div class="form-help">Enter a unique username for this parent</div>
            </div>
            
            <div class="form-group">
                <label>New Password</label>
                <input type="text" name="new_password" id="edit_parent_password" class="form-control" placeholder="Leave empty to keep current password">
                <div class="form-help">Password will be visible after update for sharing with the parent</div>
            </div>
            
            <div class="modal-actions">
                <button type="button" onclick="closeEditParentModal()" class="btn btn-secondary">
                    <span class="material-icons">close</span>
                    Cancel
                </button>
                <button type="submit" class="btn btn-primary">
                    <span class="material-icons">save</span>
                    Update Credentials
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Reset Parent Password Modal -->
<div id="resetParentModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <span class="material-icons">refresh</span>
            <h3>Reset Parent Password</h3>
        </div>
        
        <p style="color: #5f6368; margin-bottom: 20px;">This will reset the password to the default Parent Phone Number. The parent will need to use this new password to log in.</p>
        
        <form method="POST">
            <input type="hidden" name="action" value="reset_parent_password">
            <input type="hidden" name="user_id" id="reset_parent_user_id">
            <input type="hidden" name="parent_phone" id="reset_parent_phone">
            
            <div class="password-preview">
                <strong>New Password: </strong>
                <span id="reset_parent_password_display" style="font-family: monospace; font-size: 18px;"></span>
            </div>
            
            <div class="modal-actions">
                <button type="button" onclick="closeResetParentModal()" class="btn btn-secondary">
                    <span class="material-icons">close</span>
                    Cancel
                </button>
                <button type="submit" class="btn btn-warning">
                    <span class="material-icons">refresh</span>
                    Reset Password
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function switchTab(tabName) {
    // Update navigation
    document.querySelectorAll('.nav-item').forEach(item => item.classList.remove('active'));
    event.target.closest('.nav-item').classList.add('active');
    
    // Update content
    document.querySelectorAll('.tab-content').forEach(content => content.classList.remove('active'));
    document.getElementById(tabName + '-tab').classList.add('active');
    
    // Update URL
    const url = new URL(window.location);
    url.searchParams.set('tab', tabName);
    window.history.pushState({}, '', url);
}

function filterTable(tableId, searchValue) {
    const table = document.getElementById(tableId);
    const rows = table.getElementsByTagName('tbody')[0].getElementsByTagName('tr');
    
    for (let i = 0; i < rows.length; i++) {
        const row = rows[i];
        const cells = row.getElementsByTagName('td');
        let found = false;
        
        for (let j = 0; j < cells.length; j++) {
            const cellText = cells[j].textContent || cells[j].innerText;
            if (cellText.toLowerCase().indexOf(searchValue.toLowerCase()) > -1) {
                found = true;
                break;
            }
        }
        
        row.style.display = found ? '' : 'none';
    }
}

// Teacher functions
function editTeacherCredentials(teacher) {
    document.getElementById('edit_teacher_user_id').value = teacher.user_id;
    document.getElementById('edit_teacher_id').value = teacher.teacher_id;
    document.getElementById('edit_teacher_name').value = teacher.full_name;
    document.getElementById('edit_teacher_username').value = teacher.username;
    document.getElementById('edit_teacher_password').value = '';
    document.getElementById('editTeacherModal').classList.add('show');
}

function closeEditTeacherModal() {
    document.getElementById('editTeacherModal').classList.remove('show');
}

function resetTeacherPassword(teacher) {
    document.getElementById('reset_teacher_user_id').value = teacher.user_id;
    document.getElementById('reset_teacher_id').value = teacher.teacher_id;
    document.getElementById('reset_teacher_password_display').textContent = teacher.teacher_id;
    document.getElementById('resetTeacherModal').classList.add('show');
}

function closeResetTeacherModal() {
    document.getElementById('resetTeacherModal').classList.remove('show');
}

// Parent functions
function editParentCredentials(parent) {
    document.getElementById('edit_parent_user_id').value = parent.user_id;
    document.getElementById('edit_parent_name').value = parent.full_name;
    document.getElementById('edit_parent_children').value = parent.children || 'No children linked';
    document.getElementById('edit_parent_username').value = parent.username;
    document.getElementById('edit_parent_password').value = '';
    document.getElementById('editParentModal').classList.add('show');
}

function closeEditParentModal() {
    document.getElementById('editParentModal').classList.remove('show');
}

function resetParentPassword(parent) {
    document.getElementById('reset_parent_user_id').value = parent.user_id;
    document.getElementById('reset_parent_phone').value = parent.phone;
    document.getElementById('reset_parent_password_display').textContent = parent.phone;
    document.getElementById('resetParentModal').classList.add('show');
}

function closeResetParentModal() {
    document.getElementById('resetParentModal').classList.remove('show');
}

// Close modals on outside click
window.onclick = function(event) {
    if (event.target.classList.contains('modal')) {
        event.target.classList.remove('show');
    }
}

// Auto-hide alerts
setTimeout(function() {
    const alerts = document.querySelectorAll('.alert');
    alerts.forEach(alert => {
        alert.style.opacity = '0';
        alert.style.transition = 'opacity 0.5s ease';
        setTimeout(() => alert.remove(), 500);
    });
}, 5000);
</script>

<?php include 'includes/footer.php'; ?>
