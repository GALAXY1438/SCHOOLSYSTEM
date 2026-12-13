<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

// Check if user is logged in and is super admin
requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

if (!$db) {
    die("Database connection failed!");
}

// Handle form submissions
$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'add_teacher':
                $full_name = isset($_POST['full_name']) ? sanitize($_POST['full_name']) : '';
                $email = isset($_POST['email']) ? sanitize($_POST['email']) : '';
                $phone = isset($_POST['phone']) ? sanitize($_POST['phone']) : '';
                $teacher_id = isset($_POST['teacher_id']) ? sanitize($_POST['teacher_id']) : '';
                $subject_specialization = isset($_POST['subject_specialization']) ? sanitize($_POST['subject_specialization']) : '';
                $qualification = isset($_POST['qualification']) ? sanitize($_POST['qualification']) : '';
                
                // Validation
                if (empty($full_name) || empty($email) || empty($teacher_id)) {
                    $message = "Please provide teacher name, email, and teacher ID.";
                    $message_type = 'error';
                    break;
                }
                
                try {
                    // Check if email or teacher_id already exists
                    $stmt = $db->prepare("SELECT COUNT(*) FROM users WHERE email = ?");
                    $stmt->execute([$email]);
                    if ($stmt->fetchColumn() > 0) {
                        $message = "Email already exists!";
                        $message_type = 'error';
                        break;
                    }
                    
                    $stmt = $db->prepare("SELECT COUNT(*) FROM teachers WHERE teacher_id = ?");
                    $stmt->execute([$teacher_id]);
                    if ($stmt->fetchColumn() > 0) {
                        $message = "Teacher ID already exists!";
                        $message_type = 'error';
                        break;
                    }
                    
                    // Use teacher_id as username and generate password
                    $username = $teacher_id;
                    $plain_password = $teacher_id; // Password is teacher_id
                    $password = password_hash($plain_password, PASSWORD_DEFAULT);
                    
                    // Start transaction
                    $db->beginTransaction();
                    
                    // Insert into users table
                    $stmt = $db->prepare("INSERT INTO users (username, email, password, full_name, role, status) VALUES (?, ?, ?, ?, 'teacher', 'active')");
                    $stmt->execute([$username, $email, $password, $full_name]);
                    $user_id = $db->lastInsertId();
                    
                    // Insert into teachers table
                    $stmt = $db->prepare("INSERT INTO teachers (user_id, teacher_id, phone, subject_specialization, qualification) VALUES (?, ?, ?, ?, ?)");
                    $stmt->execute([$user_id, $teacher_id, $phone, $subject_specialization, $qualification]);
                    
                    $db->commit();
                    
                    $message = "Teacher '$full_name' added successfully!<br><strong>Login Credentials:</strong><br>Username: $teacher_id<br>Password: $plain_password";
                    $message_type = 'success';
                } catch (PDOException $e) {
                    $db->rollBack();
                    $message = "Error adding teacher: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
                
            case 'update_teacher':
                $teacher_db_id = isset($_POST['teacher_db_id']) ? (int)$_POST['teacher_db_id'] : 0;
                $full_name = isset($_POST['full_name']) ? sanitize($_POST['full_name']) : '';
                $email = isset($_POST['email']) ? sanitize($_POST['email']) : '';
                $phone = isset($_POST['phone']) ? sanitize($_POST['phone']) : '';
                $teacher_id = isset($_POST['teacher_id']) ? sanitize($_POST['teacher_id']) : '';
                $subject_specialization = isset($_POST['subject_specialization']) ? sanitize($_POST['subject_specialization']) : '';
                $qualification = isset($_POST['qualification']) ? sanitize($_POST['qualification']) : '';
                
                // Validation
                if ($teacher_db_id <= 0 || empty($full_name) || empty($email) || empty($teacher_id)) {
                    $message = "Please provide valid teacher information.";
                    $message_type = 'error';
                    break;
                }
                
                try {
                    // Start transaction
                    $db->beginTransaction();
                    
                    // Get user_id from teachers table
                    $stmt = $db->prepare("SELECT user_id FROM teachers WHERE id = ?");
                    $stmt->execute([$teacher_db_id]);
                    $user_id = $stmt->fetchColumn();
                    
                    if (!$user_id) {
                        $message = "Teacher not found!";
                        $message_type = 'error';
                        break;
                    }
                    
                    // Update users table
                    $stmt = $db->prepare("UPDATE users SET full_name = ?, email = ? WHERE id = ?");
                    $stmt->execute([$full_name, $email, $user_id]);
                    
                    // Update teachers table
                    $stmt = $db->prepare("UPDATE teachers SET teacher_id = ?, phone = ?, subject_specialization = ?, qualification = ? WHERE id = ?");
                    $stmt->execute([$teacher_id, $phone, $subject_specialization, $qualification, $teacher_db_id]);
                    
                    $db->commit();
                    
                    $message = "Teacher updated successfully!";
                    $message_type = 'success';
                } catch (PDOException $e) {
                    $db->rollBack();
                    $message = "Error updating teacher: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
                
            case 'delete_teacher':
                $teacher_db_id = isset($_POST['teacher_db_id']) ? (int)$_POST['teacher_db_id'] : 0;
                
                if ($teacher_db_id <= 0) {
                    $message = "Invalid teacher ID provided.";
                    $message_type = 'error';
                    break;
                }
                
                try {
                    // Check if teacher is assigned to any classes
                    $stmt = $db->prepare("SELECT COUNT(*) FROM classes WHERE class_teacher_id = ?");
                    $stmt->execute([$teacher_db_id]);
                    $class_count = $stmt->fetchColumn();
                    
                    if ($class_count > 0) {
                        $message = "Cannot delete teacher. They are assigned to $class_count classes.";
                        $message_type = 'error';
                    } else {
                        // Start transaction
                        $db->beginTransaction();
                        
                        // Get user_id
                        $stmt = $db->prepare("SELECT user_id FROM teachers WHERE id = ?");
                        $stmt->execute([$teacher_db_id]);
                        $user_id = $stmt->fetchColumn();
                        
                        // Delete related records first (to avoid foreign key constraint violations)
                        
                        // Delete parent-teacher messages
                        $stmt = $db->prepare("DELETE FROM parent_teacher_messages WHERE teacher_id = ?");
                        $stmt->execute([$teacher_db_id]);
                        
                        // Delete teacher subject assignments
                        $stmt = $db->prepare("DELETE FROM teacher_subject_assignments WHERE teacher_id = ?");
                        $stmt->execute([$teacher_db_id]);
                        
                        // Delete assignments/homework created by teacher
                        $stmt = $db->prepare("DELETE FROM assignments WHERE teacher_id = ?");
                        $stmt->execute([$teacher_db_id]);
                        
                        // Delete attendance records created by teacher
                        $stmt = $db->prepare("DELETE FROM attendance WHERE teacher_id = ?");
                        $stmt->execute([$teacher_db_id]);
                        
                        // Delete teacher timetable entries
                        $stmt = $db->prepare("DELETE FROM timetable WHERE teacher_id = ?");
                        $stmt->execute([$teacher_db_id]);
                        
                        // Delete from teachers table
                        $stmt = $db->prepare("DELETE FROM teachers WHERE id = ?");
                        $stmt->execute([$teacher_db_id]);
                        
                        // Delete from users table
                        if ($user_id) {
                            $stmt = $db->prepare("DELETE FROM users WHERE id = ?");
                            $stmt->execute([$user_id]);
                        }
                        
                        $db->commit();
                        
                        $message = "Teacher deleted successfully along with all related records!";
                        $message_type = 'success';
                    }
                } catch (PDOException $e) {
                    $db->rollBack();
                    $message = "Error deleting teacher: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
        }
    }
}

// Get all teachers
try {
    $teachers_query = "SELECT t.*, u.full_name, u.email, u.status,
                              COUNT(c.id) as assigned_classes
                       FROM teachers t 
                       JOIN users u ON t.user_id = u.id 
                       LEFT JOIN classes c ON t.id = c.class_teacher_id
                       GROUP BY t.id, u.id
                       ORDER BY u.full_name";
    $teachers = $db->query($teachers_query)->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $teachers = [];
    if (empty($message)) {
        $message = "Error fetching teachers: " . $e->getMessage();
        $message_type = 'error';
    }
}

$page_title = "Teachers Management";
include 'includes/header.php';
?>
<style>
/* Page specific styles */
.tabs-container {
    background: #ffffff;
    border-radius: 4px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1), 0 1px 2px rgba(0,0,0,0.06);
    margin-bottom: 24px;
}

.tabs-header {
    display: flex;
    border-bottom: 1px solid #e0e0e0;
}

.tab-button {
    padding: 16px 24px;
    background: none;
    border: none;
    cursor: pointer;
    font-size: 14px;
    font-weight: 500;
    color: #5f6368;
    border-bottom: 2px solid transparent;
    transition: all 0.2s;
}

.tab-button.active {
    color: #1976d2;
    border-bottom-color: #1976d2;
}

.tab-button:hover {
    background: #f8f9fa;
}

.tab-content {
    display: none;
    padding: 24px;
}

.tab-content.active {
    display: block;
}

.teacher-card {
    background: #ffffff;
    border-radius: 4px;
    padding: 20px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1), 0 1px 2px rgba(0,0,0,0.06);
    margin-bottom: 16px;
    transition: all 0.2s;
}

.teacher-card:hover {
    box-shadow: 0 4px 8px rgba(0,0,0,0.15), 0 2px 4px rgba(0,0,0,0.1);
}

.teacher-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 16px;
}

.teacher-title {
    font-size: 18px;
    font-weight: 500;
    color: #202124;
    margin: 0;
}

.teacher-badge {
    padding: 4px 12px;
    border-radius: 16px;
    font-size: 12px;
    font-weight: 500;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    background: #e8f5e9;
    color: #2e7d32;
}

.teacher-info {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 16px;
    margin-bottom: 16px;
}

.info-item {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 14px;
    color: #5f6368;
}

.info-item .material-icons {
    font-size: 18px;
    color: #9aa0a6;
}

.teacher-actions {
    display: flex;
    gap: 8px;
}

.btn-sm {
    padding: 6px 12px;
    font-size: 12px;
    border-radius: 4px;
    border: none;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 4px;
    text-decoration: none;
    transition: all 0.2s;
}

.btn-primary { background: #1976d2; color: white; }
.btn-primary:hover { background: #1565c0; }

.btn-danger { background: #d32f2f; color: white; }
.btn-danger:hover { background: #c62828; }

.btn-success { background: #388e3c; color: white; }
.btn-success:hover { background: #2e7d32; }

.modal {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0,0,0,0.5);
    z-index: 10000;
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
    max-width: 600px;
    width: 90%;
    max-height: 90vh;
    overflow-y: auto;
}

.modal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
    padding-bottom: 16px;
    border-bottom: 1px solid #e0e0e0;
}

.modal-title {
    font-size: 18px;
    font-weight: 500;
    color: #202124;
    margin: 0;
}

.close-btn {
    background: none;
    border: none;
    cursor: pointer;
    padding: 4px;
    color: #5f6368;
    border-radius: 50%;
    transition: background 0.2s;
}

.close-btn:hover {
    background: #f5f5f5;
}

.form-group {
    margin-bottom: 16px;
}

.form-group label {
    display: block;
    font-size: 14px;
    font-weight: 500;
    color: #202124;
    margin-bottom: 8px;
}

.form-control {
    width: 100%;
    padding: 12px;
    border: 1px solid #dadce0;
    border-radius: 4px;
    font-size: 14px;
    font-family: 'Roboto', sans-serif;
    transition: border-color 0.2s;
    box-sizing: border-box;
}

.form-control:focus {
    outline: none;
    border-color: #1976d2;
    box-shadow: 0 0 0 2px rgba(25, 118, 210, 0.2);
}

.form-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 16px;
}

.form-actions {
    display: flex;
    justify-content: flex-end;
    gap: 12px;
    margin-top: 24px;
}

.material-alert {
    display: flex;
    align-items: center;
    padding: 12px 16px;
    border-radius: 4px;
    margin-bottom: 20px;
    font-size: 14px;
}

.material-alert.success {
    background: #e8f5e9;
    color: #2e7d32;
    border-left: 4px solid #4caf50;
}

.material-alert.error {
    background: #ffebee;
    color: #c62828;
    border-left: 4px solid #f44336;
}

.material-alert .material-icons {
    margin-right: 12px;
    font-size: 20px;
}

.empty-state {
    text-align: center;
    padding: 60px 20px;
    color: #5f6368;
}

.empty-state .material-icons {
    font-size: 64px;
    color: #e0e0e0;
    margin-bottom: 16px;
}

.material-btn {
    padding: 8px 16px;
    border: none;
    border-radius: 4px;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.2s;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    text-decoration: none;
    font-family: 'Roboto', sans-serif;
}

.material-btn:hover {
    box-shadow: 0 2px 4px rgba(0,0,0,0.2);
}

.material-btn.outlined {
    background: transparent;
    color: #1976d2;
    border: 1px solid #dadce0;
}

.material-btn.outlined:hover {
    background: #f8f9fa;
    border-color: #1976d2;
}

.status-active {
    color: #2e7d32;
    font-weight: 500;
}

.status-inactive {
    color: #d32f2f;
    font-weight: 500;
}

/* Mobile Responsive */
@media (max-width: 768px) {
    .tabs-header {
        flex-direction: column;
    }
    
    .tab-button {
        text-align: left;
        border-bottom: 1px solid #e0e0e0;
        border-right: none;
    }
    
    .tab-button.active {
        border-bottom-color: #e0e0e0;
        border-left: 3px solid #1976d2;
    }
    
    .teacher-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 12px;
    }
    
    .teacher-info {
        grid-template-columns: 1fr;
        gap: 8px;
    }
    
    .teacher-actions {
        width: 100%;
        justify-content: flex-start;
    }
    
    .modal-content {
        margin: 16px;
        width: calc(100% - 32px);
    }
    
    .form-row {
        grid-template-columns: 1fr;
    }
}

/* Material UI Table Styles */
.table-container {
    background: white;
    border-radius: 8px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.1);
    overflow: hidden;
}

.material-table {
    width: 100%;
    border-collapse: collapse;
    background: white;
}

.material-table thead {
    background: #f8f9fa;
}

.material-table th {
    padding: 16px;
    text-align: left;
    font-weight: 500;
    font-size: 14px;
    color: #202124;
    border-bottom: 1px solid #e0e0e0;
}

.material-table td {
    padding: 16px;
    border-bottom: 1px solid #f0f0f0;
    font-size: 14px;
    color: #202124;
    vertical-align: middle;
}

.material-table tbody tr:hover {
    background: #f8f9fa;
}

.material-table tbody tr:last-child td {
    border-bottom: none;
}

.table-actions {
    display: flex;
    gap: 8px;
    align-items: center;
}

.btn-sm {
    padding: 8px;
    border: none;
    border-radius: 4px;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    transition: all 0.2s;
    min-width: 36px;
    height: 36px;
}

.btn-sm .material-icons {
    font-size: 18px;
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

.status-badge {
    padding: 4px 8px;
    border-radius: 12px;
    font-size: 12px;
    font-weight: 500;
    text-transform: uppercase;
}

.status-active {
    background: #e8f5e8;
    color: #2e7d32;
}

.status-inactive {
    background: #ffebee;
    color: #d32f2f;
}

.search-filter-section {
    animation: slideIn 0.3s ease-out;
}

@keyframes slideIn {
    from {
        opacity: 0;
        transform: translateY(-10px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.teacher-row.hidden {
    display: none;
}

@media print {
    .search-filter-section,
    .table-actions,
    .material-btn {
        display: none !important;
    }
    
    .table-container {
        box-shadow: none;
    }
    
    .material-table th,
    .material-table td {
        border: 1px solid #000 !important;
        padding: 8px !important;
    }
    
    .material-table thead {
        background: #f0f0f0 !important;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }
}
/* Compact mono standard */
.st-head { display: flex; justify-content: space-between; align-items: flex-end; gap: 16px; flex-wrap: wrap; margin-bottom: 12px; }
.st-head h2 { margin: 0 0 3px; font-size: 20px; font-weight: 600; color: var(--mono-text); }
.st-head p { margin: 0; font-size: 12.5px; color: var(--mono-muted); }
.st-stats { display: flex; gap: 8px; flex-wrap: wrap; }
.st-stat { background: var(--mono-surface); border: 1px solid var(--mono-border); border-radius: 8px; padding: 6px 10px; display: flex; flex-direction: column; min-width: 84px; }
.st-stat b { font-size: 15px; font-weight: 600; color: var(--mono-text); line-height: 1.2; }
.st-stat span { font-size: 9.5px; text-transform: uppercase; letter-spacing: .06em; color: var(--mono-muted); }

.tabs-container { background: transparent !important; box-shadow: none !important; border-radius: 0 !important; margin-bottom: 0 !important; }
.tabs-header { display: none !important; }
.tab-content { padding: 0 !important; }

body .card { background: var(--mono-surface) !important; border: 1px solid var(--mono-border) !important; border-radius: 10px !important; box-shadow: none !important; overflow: hidden; }
.card-header { padding: 12px 14px; border-bottom: 1px solid var(--mono-border); display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; }
.card-title { font-size: 14px; font-weight: 600; color: var(--mono-text); margin: 0; }
.toolbar-actions { display: flex; gap: 6px; flex-wrap: wrap; }
.card-toolbar { padding: 10px 14px; border-bottom: 1px solid var(--mono-border); display: flex; gap: 8px; align-items: center; flex-wrap: wrap; background: var(--mono-surface); }
.card-body { padding: 0; }

body .material-btn, body .mbtn { height: 30px; padding: 0 12px; display: inline-flex; align-items: center; justify-content: center; gap: 6px; font-family: inherit; font-size: 12px; font-weight: 500; border-radius: 6px; background: transparent !important; color: var(--mono-text) !important; border: 1px solid var(--mono-border-strong) !important; box-shadow: none !important; cursor: pointer; text-decoration: none; }
body .material-btn:hover, body .mbtn:hover { background: var(--mono-hover) !important; }
body .material-btn .material-icons, body .mbtn .material-icons { font-size: 16px; }
body .material-btn.primary, body .mbtn.primary { background: var(--mono-solid) !important; color: var(--mono-on-solid) !important; border-color: var(--mono-solid) !important; }
body .material-btn.ghost, body .mbtn.ghost { border-color: var(--mono-border) !important; }

.sf-search { position: relative; flex: 1; min-width: 220px; }
.sf-search .material-icons { position: absolute; left: 9px; top: 50%; transform: translateY(-50%); font-size: 17px; color: var(--mono-muted); }
.sf-search input { width: 100%; height: 30px; padding: 0 10px 0 32px; border: 1px solid var(--mono-border); border-radius: 6px; font-family: inherit; font-size: 12px; background: var(--mono-surface); color: var(--mono-text); box-sizing: border-box; }
.sf-select { height: 30px; padding: 0 8px; border: 1px solid var(--mono-border); border-radius: 6px; font-family: inherit; font-size: 12px; background: var(--mono-surface); color: var(--mono-text); }
.sf-search input:focus, .sf-select:focus { outline: none; border-color: var(--mono-border-strong); box-shadow: 0 0 0 2px var(--mono-ring); }

.table-container { background: transparent !important; border-radius: 0 !important; box-shadow: none !important; }
body .material-table { width: 100%; border-collapse: collapse; background: transparent; }
body .material-table thead { background: var(--mono-surface-2) !important; }
body .material-table th { padding: 8px 12px !important; text-align: left; font-weight: 600; font-size: 10.5px !important; letter-spacing: .05em; text-transform: uppercase; color: var(--mono-muted) !important; border-bottom: 1px solid var(--mono-border) !important; }
body .material-table td { padding: 8px 12px !important; border-bottom: 1px solid var(--mono-border) !important; font-size: 12.5px !important; color: var(--mono-text) !important; vertical-align: middle; }
body .material-table tbody tr:hover { background: var(--mono-hover) !important; }
body .material-table tbody tr:last-child td { border-bottom: none !important; }
body .material-table td strong { font-weight: 600; }
body .material-table td div[style*="font-size: 12px"] { font-size: 11px !important; color: var(--mono-muted) !important; }
body .material-table td div[style*="font-size: 13px"] { font-size: 12px !important; }
body .material-table td div[style*="color: #5f6368"], body .material-table td span[style*="color: #5f6368"] { color: var(--mono-text-2) !important; }

.table-actions { display: flex; gap: 6px; align-items: center; }
body .btn-sm { width: 28px; height: 28px; min-width: 28px; padding: 0 !important; border: 1px solid var(--mono-border) !important; border-radius: 6px !important; background: transparent !important; color: var(--mono-text) !important; display: inline-flex; align-items: center; justify-content: center; cursor: pointer; }
body .btn-sm:hover { background: var(--mono-hover) !important; }
body .btn-sm .material-icons { font-size: 16px; }

body .status-badge { display: inline-block; padding: 1px 8px; border-radius: 999px; font-size: 10px !important; font-weight: 600; letter-spacing: .4px; text-transform: uppercase; background: transparent !important; color: var(--mono-text-2) !important; border: 1px solid var(--mono-border) !important; }
body .status-badge.status-active { color: var(--mono-text) !important; border-color: var(--mono-border-strong) !important; }
body .status-badge.status-inactive { border-style: dashed !important; }

body .material-alert { padding: 10px 12px; border-radius: 8px; margin-bottom: 12px; font-size: 12.5px; background: var(--mono-surface-2) !important; color: var(--mono-text) !important; border: 1px solid var(--mono-border) !important; border-left: 3px solid var(--mono-border-strong) !important; }
body .material-alert .material-icons { font-size: 16px; margin-right: 8px; }

body .empty-state { padding: 40px 20px; color: var(--mono-muted); }
body .empty-state .material-icons { font-size: 44px; color: var(--mono-muted); margin-bottom: 10px; }
body .empty-state h3 { margin: 0 0 4px; font-size: 14px !important; font-weight: 600; color: var(--mono-text); }
body .empty-state p { margin: 0 0 14px; font-size: 12px; }

body .modal { background: rgba(0,0,0,.38); }
body .modal-content { background: var(--mono-surface) !important; border-radius: 10px !important; padding: 0 !important; max-width: 560px; width: 92%; box-shadow: 0 24px 60px rgba(0,0,0,.18) !important; }
body .modal-header { margin: 0 !important; padding: 12px 14px !important; border-bottom: 1px solid var(--mono-border) !important; }
body .modal-title { font-size: 14px !important; font-weight: 600 !important; color: var(--mono-text) !important; }
body .close-btn { width: 26px; height: 26px; display: inline-flex; align-items: center; justify-content: center; border-radius: 6px; color: var(--mono-text-2); }
body .close-btn:hover { background: var(--mono-hover); }
body .close-btn .material-icons { font-size: 17px; }
body .modal-content form { padding: 14px; }
body .form-group { margin-bottom: 10px; }
body .form-group label { display: block; margin-bottom: 4px; font-weight: 600; font-size: 10.5px !important; letter-spacing: .4px; text-transform: uppercase; color: var(--mono-muted) !important; }
body .form-control { width: 100%; height: 34px; padding: 0 10px; border: 1px solid var(--mono-border) !important; border-radius: 6px; font-family: inherit; font-size: 12.5px !important; background: var(--mono-surface); color: var(--mono-text); box-sizing: border-box; }
body .form-control:focus { outline: none; border-color: var(--mono-border-strong) !important; box-shadow: 0 0 0 2px var(--mono-ring) !important; }
body .form-row { gap: 0 12px !important; }
body .form-actions { margin: 4px -14px -14px !important; padding: 10px 14px; border-top: 1px solid var(--mono-border); justify-content: flex-end; gap: 8px; }
body .material-btn.outlined, body .mbtn.outlined { background: transparent !important; color: var(--mono-text) !important; border-color: var(--mono-border) !important; }

@media (max-width: 768px) {
    .card-header, .card-toolbar { flex-direction: column; align-items: stretch; }
    body .form-row { grid-template-columns: 1fr; }
}
</style>

<?php if ($message): ?>
<div class="material-alert <?php echo $message_type; ?>">
    <span class="material-icons"><?php echo $message_type == 'success' ? 'check_circle' : 'error'; ?></span>
    <span><?php echo htmlspecialchars($message); ?></span>
</div>
<?php endif; ?>

<div class="st-head">
    <div>
        <h2>Teachers</h2>
        <p>Manage teaching staff and class assignments</p>
    </div>
    <div class="st-stats">
        <div class="st-stat"><b><?php echo count($teachers); ?></b><span>Total</span></div>
        <div class="st-stat"><b><?php echo count(array_filter($teachers, function ($t) { return $t['status'] === 'active'; })); ?></b><span>Active</span></div>
        <div class="st-stat"><b><?php echo count(array_unique(array_filter(array_column($teachers, 'subject_specialization')))); ?></b><span>Subjects</span></div>
    </div>
</div>

<!-- Teachers -->
<div class="tabs-container">
    <div id="teachers-tab" class="tab-content active">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Teaching staff (<span id="teacherCount"><?php echo count($teachers); ?></span>)</h3>
                <div class="toolbar-actions">
                    <button onclick="printTeachers()" class="mbtn ghost">
                        <span class="material-icons">print</span> Print
                    </button>
                    <button onclick="exportTeachers()" class="mbtn ghost">
                        <span class="material-icons">download</span> Export
                    </button>
                    <button onclick="openAddTeacherModal()" class="mbtn primary">
                        <span class="material-icons">add</span> Add teacher
                    </button>
                </div>
            </div>

            <div class="search-filter-section card-toolbar">
                <div class="sf-search">
                    <span class="material-icons">search</span>
                    <input type="text" id="teacherSearch" placeholder="Search name, email, phone or subject" onkeyup="filterTeachers()">
                </div>
                <select id="statusFilter" class="sf-select" onchange="filterTeachers()">
                    <option value="">All status</option>
                    <option value="active">Active</option>
                    <option value="inactive">Inactive</option>
                </select>
                <select id="subjectFilter" class="sf-select" onchange="filterTeachers()">
                    <option value="">All subjects</option>
                    <?php
                    $subjects = array_unique(array_filter(array_column($teachers, 'subject_specialization')));
                    sort($subjects);
                    foreach ($subjects as $subject): ?>
                        <option value="<?php echo htmlspecialchars($subject); ?>"><?php echo htmlspecialchars($subject); ?></option>
                    <?php endforeach; ?>
                </select>
                <button onclick="clearFilters()" class="mbtn ghost">
                    <span class="material-icons">filter_alt_off</span> Clear
                </button>
            </div>
        
        <?php if (empty($teachers)): ?>
        <div class="empty-state">
            <span class="material-icons">person</span>
            <h3>No teachers yet</h3>
            <p>Add your first teacher to start assigning classes.</p>
            <button onclick="openAddTeacherModal()" class="mbtn primary">
                <span class="material-icons">add</span> Add teacher
            </button>
        </div>
        <?php else: ?>
        <div class="table-container">
            <table class="material-table" id="teachersTable">
                <thead>
                    <tr>
                        <th style="width: 20%;">Name & ID</th>
                        <th style="width: 18%;">Contact</th>
                        <th style="width: 15%;">Subject</th>
                        <th style="width: 15%;">Qualification</th>
                        <th style="width: 12%;">Classes</th>
                        <th style="width: 10%;">Status</th>
                        <th style="width: 10%;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($teachers as $teacher): ?>
                    <tr class="teacher-row" data-name="<?php echo htmlspecialchars(strtolower($teacher['full_name'])); ?>" 
                        data-email="<?php echo htmlspecialchars(strtolower($teacher['email'])); ?>"
                        data-phone="<?php echo htmlspecialchars($teacher['phone']); ?>"
                        data-subject="<?php echo htmlspecialchars(strtolower($teacher['subject_specialization'] ?? '')); ?>"
                        data-status="<?php echo $teacher['status']; ?>">
                        <td>
                            <div>
                                <strong><?php echo htmlspecialchars($teacher['full_name']); ?></strong>
                                <div style="font-size: 12px; color: #5f6368; margin-top: 2px;">
                                    ID: <?php echo htmlspecialchars($teacher['teacher_id']); ?>
                                </div>
                            </div>
                        </td>
                        <td>
                            <div style="font-size: 13px;">
                                <div style="display: flex; align-items: center; gap: 4px; margin-bottom: 2px;">
                                    <span class="material-icons" style="font-size: 14px; color: #5f6368;">email</span>
                                    <span><?php echo htmlspecialchars($teacher['email']); ?></span>
                                </div>
                                <?php if ($teacher['phone']): ?>
                                <div style="display: flex; align-items: center; gap: 4px;">
                                    <span class="material-icons" style="font-size: 14px; color: #5f6368;">phone</span>
                                    <span><?php echo htmlspecialchars($teacher['phone']); ?></span>
                                </div>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td>
                            <span style="color: #5f6368;">
                                <?php echo $teacher['subject_specialization'] ? htmlspecialchars($teacher['subject_specialization']) : 'Not specified'; ?>
                            </span>
                        </td>
                        <td>
                            <span style="color: #5f6368;">
                                <?php echo $teacher['qualification'] ? htmlspecialchars($teacher['qualification']) : 'Not specified'; ?>
                            </span>
                        </td>
                        <td>
                            <div style="display: flex; align-items: center; gap: 4px;">
                                <span class="material-icons" style="font-size: 16px; color: #5f6368;">class</span>
                                <span><?php echo $teacher['assigned_classes']; ?></span>
                            </div>
                        </td>
                        <td>
                            <span class="status-badge status-<?php echo $teacher['status']; ?>">
                                <?php echo ucfirst($teacher['status']); ?>
                            </span>
                        </td>
                        <td>
                            <div class="table-actions">
                                <button onclick="editTeacher(<?php echo $teacher['id']; ?>)" class="btn-sm btn-primary" title="Edit Teacher">
                                    <span class="material-icons">edit</span>
                                </button>
                                <button onclick="deleteTeacher(<?php echo $teacher['id']; ?>, '<?php echo htmlspecialchars($teacher['full_name']); ?>')" class="btn-sm btn-danger" title="Delete Teacher">
                                    <span class="material-icons">delete</span>
                                </button>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
        </div><!-- /card -->
    </div>
</div>

<!-- Add Teacher Modal -->
<div id="addTeacherModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title">Add New Teacher</h3>
            <button class="close-btn" onclick="closeModal('addTeacherModal')">
                <span class="material-icons">close</span>
            </button>
        </div>
        <form method="POST" action="">
            <input type="hidden" name="action" value="add_teacher">
            
            <div class="form-row">
                <div class="form-group">
                    <label for="full_name">Full Name *</label>
                    <input type="text" id="full_name" name="full_name" class="form-control" required>
                </div>
                <div class="form-group">
                    <label for="teacher_id">Teacher ID *</label>
                    <input type="text" id="teacher_id" name="teacher_id" class="form-control" required placeholder="e.g., TCH001">
                </div>
            </div>
            
            <div class="form-row">
                <div class="form-group">
                    <label for="email">Email Address *</label>
                    <input type="email" id="email" name="email" class="form-control" required>
                </div>
                <div class="form-group">
                    <label for="phone">Phone Number</label>
                    <input type="tel" id="phone" name="phone" class="form-control" placeholder="e.g., +254700000000">
                </div>
            </div>
            
            <div class="form-row">
                <div class="form-group">
                    <label for="subject_specialization">Subject Specialization</label>
                    <input type="text" id="subject_specialization" name="subject_specialization" class="form-control" placeholder="e.g., Mathematics, English">
                </div>
                <div class="form-group">
                    <label for="qualification">Qualification</label>
                    <input type="text" id="qualification" name="qualification" class="form-control" placeholder="e.g., Bachelor of Education">
                </div>
            </div>
            
            <div class="form-actions">
                <button type="button" onclick="closeModal('addTeacherModal')" class="mbtn ghost">Cancel</button>
                <button type="submit" class="mbtn primary">Add teacher</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Teacher Modal -->
<div id="editTeacherModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title">Edit Teacher</h3>
            <button class="close-btn" onclick="closeModal('editTeacherModal')">
                <span class="material-icons">close</span>
            </button>
        </div>
        <form method="POST" action="">
            <input type="hidden" name="action" value="update_teacher">
            <input type="hidden" id="edit_teacher_db_id" name="teacher_db_id">
            
            <div class="form-row">
                <div class="form-group">
                    <label for="edit_full_name">Full Name *</label>
                    <input type="text" id="edit_full_name" name="full_name" class="form-control" required>
                </div>
                <div class="form-group">
                    <label for="edit_teacher_id">Teacher ID *</label>
                    <input type="text" id="edit_teacher_id" name="teacher_id" class="form-control" required>
                </div>
            </div>
            
            <div class="form-row">
                <div class="form-group">
                    <label for="edit_email">Email Address *</label>
                    <input type="email" id="edit_email" name="email" class="form-control" required>
                </div>
                <div class="form-group">
                    <label for="edit_phone">Phone Number</label>
                    <input type="tel" id="edit_phone" name="phone" class="form-control">
                </div>
            </div>
            
            <div class="form-row">
                <div class="form-group">
                    <label for="edit_subject_specialization">Subject Specialization</label>
                    <input type="text" id="edit_subject_specialization" name="subject_specialization" class="form-control">
                </div>
                <div class="form-group">
                    <label for="edit_qualification">Qualification</label>
                    <input type="text" id="edit_qualification" name="qualification" class="form-control">
                </div>
            </div>
            
            <div class="form-actions">
                <button type="button" onclick="closeModal('editTeacherModal')" class="mbtn ghost">Cancel</button>
                <button type="submit" class="mbtn primary">Save changes</button>
            </div>
        </form>
    </div>
</div>

<script>
// Tab switching functionality
function switchTab(tabName) {
    // Remove active class from all tab buttons and contents
    document.querySelectorAll('.tab-button').forEach(btn => btn.classList.remove('active'));
    document.querySelectorAll('.tab-content').forEach(content => content.classList.remove('active'));
    
    // Add active class to clicked tab button and corresponding content
    event.target.closest('.tab-button').classList.add('active');
    document.getElementById(tabName + '-tab').classList.add('active');
}

// Modal functions
function openAddTeacherModal() {
    document.getElementById('addTeacherModal').classList.add('show');
}

function closeModal(modalId) {
    document.getElementById(modalId).classList.remove('show');
}

// Edit teacher function
function editTeacher(teacherId) {
    // Find teacher data
    const teacherData = <?php echo json_encode($teachers); ?>;
    const teacher = teacherData.find(t => t.id == teacherId);
    
    if (teacher) {
        // Populate edit form
        document.getElementById('edit_teacher_db_id').value = teacher.id;
        document.getElementById('edit_full_name').value = teacher.full_name;
        document.getElementById('edit_teacher_id').value = teacher.teacher_id;
        document.getElementById('edit_email').value = teacher.email;
        document.getElementById('edit_phone').value = teacher.phone || '';
        document.getElementById('edit_subject_specialization').value = teacher.subject_specialization || '';
        document.getElementById('edit_qualification').value = teacher.qualification || '';
        
        // Show modal
        document.getElementById('editTeacherModal').classList.add('show');
    }
}

// Delete teacher function
function deleteTeacher(teacherId, teacherName) {
    if (confirm(`Are you sure you want to delete teacher "${teacherName}"?\n\nThis action cannot be undone.`)) {
        // Create form and submit
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = '';
        
        const actionInput = document.createElement('input');
        actionInput.type = 'hidden';
        actionInput.name = 'action';
        actionInput.value = 'delete_teacher';
        
        const idInput = document.createElement('input');
        idInput.type = 'hidden';
        idInput.name = 'teacher_db_id';
        idInput.value = teacherId;
        
        form.appendChild(actionInput);
        form.appendChild(idInput);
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

// Close modal with Escape key
document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        document.querySelectorAll('.modal.show').forEach(modal => {
            modal.classList.remove('show');
        });
    }
});

// Search and Filter Functions
function filterTeachers() {
    const searchTerm = document.getElementById('teacherSearch').value.toLowerCase();
    const statusFilter = document.getElementById('statusFilter').value;
    const subjectFilter = document.getElementById('subjectFilter').value.toLowerCase();
    
    const rows = document.querySelectorAll('.teacher-row');
    let visibleCount = 0;
    
    rows.forEach(row => {
        const name = row.dataset.name || '';
        const email = row.dataset.email || '';
        const phone = row.dataset.phone || '';
        const subject = row.dataset.subject || '';
        const status = row.dataset.status || '';
        
        const matchesSearch = !searchTerm || 
            name.includes(searchTerm) || 
            email.includes(searchTerm) || 
            phone.includes(searchTerm) || 
            subject.includes(searchTerm);
            
        const matchesStatus = !statusFilter || status === statusFilter;
        const matchesSubject = !subjectFilter || subject.includes(subjectFilter);
        
        if (matchesSearch && matchesStatus && matchesSubject) {
            row.classList.remove('hidden');
            visibleCount++;
        } else {
            row.classList.add('hidden');
        }
    });
    
    // Update count
    document.getElementById('teacherCount').textContent = visibleCount;
}

function clearFilters() {
    document.getElementById('teacherSearch').value = '';
    document.getElementById('statusFilter').value = '';
    document.getElementById('subjectFilter').value = '';
    filterTeachers();
}

// Print Function
function printTeachers() {
    const printWindow = window.open('', '_blank');
    const tableHtml = document.querySelector('.table-container').outerHTML;
    
    printWindow.document.write(`
        <!DOCTYPE html>
        <html>
        <head>
            <title>Teachers List - School Management System</title>
            <style>
                body { font-family: Arial, sans-serif; margin: 20px; }
                .table-container { box-shadow: none; }
                table { width: 100%; border-collapse: collapse; }
                th, td { border: 1px solid #000; padding: 8px; text-align: left; }
                th { background: #f0f0f0; font-weight: bold; }
                .table-actions { display: none; }
                .status-badge { padding: 2px 6px; border-radius: 8px; font-size: 10px; }
                .status-active { background: #e8f5e8; color: #2e7d32; }
                .status-inactive { background: #ffebee; color: #d32f2f; }
                h1 { text-align: center; margin-bottom: 20px; }
                .print-date { text-align: right; font-size: 12px; color: #666; margin-bottom: 10px; }
            </style>
        </head>
        <body>
            <h1>Teaching Staff Directory</h1>
            <div class="print-date">Printed on: ${new Date().toLocaleDateString()}</div>
            ${tableHtml}
        </body>
        </html>
    `);
    
    printWindow.document.close();
    printWindow.focus();
    setTimeout(() => {
        printWindow.print();
        printWindow.close();
    }, 250);
}

// Export Function
function exportTeachers() {
    const rows = document.querySelectorAll('.teacher-row:not(.hidden)');
    let csvContent = "Name,Teacher ID,Email,Phone,Subject,Qualification,Classes,Status\n";
    
    rows.forEach(row => {
        const cells = row.querySelectorAll('td');
        const name = cells[0].querySelector('strong').textContent;
        const teacherId = cells[0].querySelector('div div').textContent.replace('ID: ', '');
        const email = cells[1].querySelector('div div span:last-child').textContent;
        const phone = cells[1].querySelectorAll('div div').length > 1 ? 
            cells[1].querySelectorAll('div div')[1].querySelector('span:last-child').textContent : '';
        const subject = cells[2].textContent.trim();
        const qualification = cells[3].textContent.trim();
        const classes = cells[4].querySelector('span:last-child').textContent;
        const status = cells[5].textContent.trim();
        
        csvContent += `"${name}","${teacherId}","${email}","${phone}","${subject}","${qualification}","${classes}","${status}"\n`;
    });
    
    const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
    const link = document.createElement('a');
    const url = URL.createObjectURL(blob);
    link.setAttribute('href', url);
    link.setAttribute('download', `teachers_${new Date().toISOString().split('T')[0]}.csv`);
    link.style.visibility = 'hidden';
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
}
</script>

<?php include 'includes/footer.php'; ?>