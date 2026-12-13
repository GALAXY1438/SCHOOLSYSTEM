<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$message = '';
$message_type = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'add_staff':
                $full_name = sanitize($_POST['full_name']);
                $email = sanitize($_POST['email']);
                $phone = sanitize($_POST['phone']);
                $role = sanitize($_POST['role']);
                $staff_id = sanitize($_POST['staff_id']);
                $department = sanitize($_POST['department']);
                $position = sanitize($_POST['position']);
                $joining_date = sanitize($_POST['joining_date']);
                $salary = sanitize($_POST['salary']);
                $national_id = sanitize($_POST['national_id']);
                $address = sanitize($_POST['address']);
                
                // Validation
                if (empty($full_name) || empty($email) || empty($role) || empty($staff_id)) {
                    $message = "Please fill in all required fields.";
                    $message_type = 'error';
                    break;
                }
                
                try {
                    $db->beginTransaction();
                    
                    // Check if email exists
                    $stmt = $db->prepare("SELECT COUNT(*) FROM users WHERE email = ?");
                    $stmt->execute([$email]);
                    if ($stmt->fetchColumn() > 0) {
                        $message = "Email already exists!";
                        $message_type = 'error';
                        $db->rollBack();
                        break;
                    }
                    
                    // Check if staff_id exists
                    $stmt = $db->prepare("SELECT COUNT(*) FROM staff WHERE staff_id = ?");
                    $stmt->execute([$staff_id]);
                    if ($stmt->fetchColumn() > 0) {
                        $message = "Staff ID already exists!";
                        $message_type = 'error';
                        $db->rollBack();
                        break;
                    }
                    
                    // Generate username from email
                    $username = explode('@', $email)[0];
                    $password = password_hash('staff123', PASSWORD_DEFAULT);
                    
                    // Insert user
                    $stmt = $db->prepare("INSERT INTO users (username, email, password, full_name, phone, role, status) VALUES (?, ?, ?, ?, ?, ?, 'active')");
                    $stmt->execute([$username, $email, $password, $full_name, $phone, $role]);
                    $user_id = $db->lastInsertId();
                    
                    // Insert staff
                    $stmt = $db->prepare("INSERT INTO staff (user_id, staff_id, department, position, joining_date, salary, national_id, address) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$user_id, $staff_id, $department, $position, $joining_date, $salary, $national_id, $address]);
                    
                    $db->commit();
                    
                    $message = "Staff member '$full_name' added successfully! Username: $username, Password: staff123";
                    $message_type = 'success';
                    
                } catch (Exception $e) {
                    $db->rollBack();
                    $message = "Error adding staff: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
                
            case 'edit_staff':
                $staff_db_id = (int)$_POST['staff_db_id'];
                $staff_type = ($_POST['staff_type'] ?? 'teacher') === 'staff' ? 'staff' : 'teacher';
                $full_name = sanitize($_POST['full_name']);
                $email = sanitize($_POST['email']);
                $phone = sanitize($_POST['phone']);
                $department = sanitize($_POST['department']);
                $position = sanitize($_POST['position']);
                
                try {
                    $db->beginTransaction();
                    
                    $source_table = $staff_type === 'staff' ? 'staff' : 'teachers';
                    $stmt = $db->prepare("SELECT user_id FROM {$source_table} WHERE id = ?");
                    $stmt->execute([$staff_db_id]);
                    $user_id = $stmt->fetchColumn();
                    
                    if (!$user_id) {
                        $message = "Staff member not found!";
                        $message_type = 'error';
                        $db->rollBack();
                        break;
                    }
                    
                    $stmt = $db->prepare("UPDATE users SET full_name = ?, email = ?, phone = ? WHERE id = ?");
                    $stmt->execute([$full_name, $email, $phone, $user_id]);
                    
                    if ($staff_type === 'staff') {
                        $stmt = $db->prepare("UPDATE staff SET department = ?, \"position\" = ? WHERE id = ?");
                        $stmt->execute([$department, $position, $staff_db_id]);
                    } else {
                        $stmt = $db->prepare("UPDATE teachers SET phone = ?, subject_specialization = ?, qualification = ? WHERE id = ?");
                        $stmt->execute([$phone, $department, $position, $staff_db_id]);
                    }
                    
                    $db->commit();
                    
                    $message = "Staff member updated successfully!";
                    $message_type = 'success';
                    
                } catch (Exception $e) {
                    $db->rollBack();
                    $message = "Error updating staff: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
                
            case 'delete_staff':
                $staff_db_id = (int)$_POST['staff_db_id'];
                $staff_type = sanitize($_POST['staff_type']);
                
                try {
                    $db->beginTransaction();
                    
                    if ($staff_type === 'teacher') {
                        // Check if teacher is assigned to any classes
                        $stmt = $db->prepare("SELECT COUNT(*) FROM classes WHERE class_teacher_id = ?");
                        $stmt->execute([$staff_db_id]);
                        $class_count = $stmt->fetchColumn();
                        
                        if ($class_count > 0) {
                            $message = "Cannot delete teacher. They are assigned to $class_count classes.";
                            $message_type = 'error';
                            $db->rollBack();
                            break;
                        }
                        
                        // Get user_id from teachers table
                        $stmt = $db->prepare("SELECT user_id FROM teachers WHERE id = ?");
                        $stmt->execute([$staff_db_id]);
                        $user_id = $stmt->fetchColumn();
                        
                        // Delete related records first (to avoid foreign key constraint violations)
                        
                        // Delete parent-teacher messages
                        $stmt = $db->prepare("DELETE FROM parent_teacher_messages WHERE teacher_id = ?");
                        $stmt->execute([$staff_db_id]);
                        
                        // Delete teacher subject assignments
                        $stmt = $db->prepare("DELETE FROM teacher_subject_assignments WHERE teacher_id = ?");
                        $stmt->execute([$staff_db_id]);
                        
                        // Delete assignments/homework created by teacher
                        $stmt = $db->prepare("DELETE FROM assignments WHERE teacher_id = ?");
                        $stmt->execute([$staff_db_id]);
                        
                        // Delete attendance records created by teacher
                        $stmt = $db->prepare("DELETE FROM attendance WHERE teacher_id = ?");
                        $stmt->execute([$staff_db_id]);
                        
                        // Delete teacher timetable entries
                        $stmt = $db->prepare("DELETE FROM timetable WHERE teacher_id = ?");
                        $stmt->execute([$staff_db_id]);
                        
                        // Delete from teachers table
                        $stmt = $db->prepare("DELETE FROM teachers WHERE id = ?");
                        $stmt->execute([$staff_db_id]);
                    } else {
                        // Get user_id from staff table
                        $stmt = $db->prepare("SELECT user_id FROM staff WHERE id = ?");
                        $stmt->execute([$staff_db_id]);
                        $user_id = $stmt->fetchColumn();
                        
                        // Delete from staff table
                        $stmt = $db->prepare("DELETE FROM staff WHERE id = ?");
                        $stmt->execute([$staff_db_id]);
                    }
                    
                    // Delete from users table
                    if ($user_id) {
                        $stmt = $db->prepare("DELETE FROM users WHERE id = ?");
                        $stmt->execute([$user_id]);
                    }
                    
                    $db->commit();
                    
                    $message = "Staff member deleted successfully!";
                    $message_type = 'success';
                    
                } catch (Exception $e) {
                    $db->rollBack();
                    $message = "Error deleting staff: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
        }
    }
}

// Get all teachers (staff are teachers by default)
$teachers_list = $db->query("
    SELECT 
        t.id,
        t.user_id,
        t.teacher_id as staff_id,
        t.subject_specialization as department,
        t.qualification as position,
        t.phone,
        u.username,
        u.email,
        u.full_name,
        u.role,
        u.status,
        u.last_login,
        'teacher' as staff_type
    FROM teachers t
    JOIN users u ON t.user_id = u.id
    ORDER BY u.full_name ASC
")->fetchAll(PDO::FETCH_ASSOC);

// Get all other staff (BOM, Headteacher, etc.)
try {
    $other_staff = $db->query("
        SELECT 
            s.id,
            s.user_id,
            s.staff_id,
            s.department,
            s.position,
            u.username,
            u.email,
            u.full_name,
            u.phone,
            u.role,
            u.status,
            u.last_login,
            'staff' as staff_type
        FROM staff s
        JOIN users u ON s.user_id = u.id
        ORDER BY u.full_name ASC
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $other_staff = [];
}

// Merge both lists
$staff_list = array_merge($teachers_list, $other_staff);

// Get statistics
$total_staff = count($staff_list);
$active_staff = count(array_filter($staff_list, fn($s) => $s['status'] === 'active'));
$subjects = array_unique(array_filter(array_column($staff_list, 'department')));
$total_subjects = count($subjects);

$page_title = "Staff Management";
include 'includes/header.php';
?>

<style>
.staff-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 24px;
}

.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 20px;
    margin-bottom: 24px;
}

.stat-card {
    background: white;
    padding: 20px;
    border-radius: 8px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    border-left: 4px solid #1976d2;
}

.stat-value {
    font-size: 32px;
    font-weight: 700;
    color: #1976d2;
    margin-bottom: 5px;
}

.stat-label {
    font-size: 14px;
    color: #5f6368;
}

.staff-table-container {
    background: white;
    border-radius: 8px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    overflow: hidden;
}

.table-header {
    padding: 20px;
    border-bottom: 1px solid #e0e0e0;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.search-box {
    position: relative;
    width: 300px;
}

.search-box input {
    width: 100%;
    padding: 10px 10px 10px 40px;
    border: 1px solid #dadce0;
    border-radius: 4px;
    font-size: 14px;
}

.search-box .material-icons {
    position: absolute;
    left: 12px;
    top: 50%;
    transform: translateY(-50%);
    color: #5f6368;
    font-size: 20px;
}

.staff-table {
    width: 100%;
    border-collapse: collapse;
}

.staff-table th {
    background: #f8f9fa;
    padding: 12px;
    text-align: left;
    font-weight: 600;
    color: #202124;
    border-bottom: 2px solid #e0e0e0;
    font-size: 14px;
}

.staff-table td {
    padding: 16px 12px;
    border-bottom: 1px solid #f0f0f0;
    font-size: 14px;
}

.staff-table tr:hover {
    background: #f8f9fa;
}

.status-badge {
    padding: 4px 12px;
    border-radius: 12px;
    font-size: 12px;
    font-weight: 500;
}

.status-active {
    background: #e8f5e9;
    color: #2e7d32;
}

.status-inactive {
    background: #ffebee;
    color: #c62828;
}

.role-badge {
    padding: 4px 12px;
    border-radius: 12px;
    font-size: 12px;
    font-weight: 500;
    background: #e3f2fd;
    color: #1976d2;
}

.action-btn {
    padding: 6px 12px;
    border: none;
    border-radius: 4px;
    font-size: 13px;
    cursor: pointer;
    margin-right: 4px;
    display: inline-flex;
    align-items: center;
    gap: 4px;
}

.btn-edit {
    background: #fff3e0;
    color: #f57c00;
}

.btn-delete {
    background: #ffebee;
    color: #d32f2f;
}

.btn-primary {
    background: #1976d2;
    color: white;
    padding: 12px 24px;
    border: none;
    border-radius: 4px;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 8px;
}

.modal {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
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
    max-width: 600px;
    width: 90%;
    max-height: 90vh;
    overflow-y: auto;
}

.form-group {
    margin-bottom: 16px;
}

.form-group label {
    display: block;
    font-weight: 500;
    margin-bottom: 8px;
    color: #202124;
    font-size: 14px;
}

.form-control {
    width: 100%;
    padding: 10px;
    border: 1px solid #dadce0;
    border-radius: 4px;
    font-size: 14px;
    box-sizing: border-box;
}

.form-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 16px;
}

.alert {
    padding: 12px 16px;
    border-radius: 4px;
    margin-bottom: 20px;
    display: flex;
    align-items: center;
    gap: 12px;
}

.alert-success {
    background: #e8f5e9;
    color: #2e7d32;
    border-left: 4px solid #4caf50;
}

.alert-error {
    background: #ffebee;
    color: #c62828;
    border-left: 4px solid #f44336;
}

/* Compact mono standard */
.st-head { display: flex; justify-content: space-between; align-items: flex-end; gap: 16px; flex-wrap: wrap; margin-bottom: 12px; }
.st-head h2 { margin: 0 0 3px; font-size: 20px; font-weight: 600; color: var(--mono-text); }
.st-head p { margin: 0; font-size: 12.5px; color: var(--mono-muted); }
.st-stats { display: flex; gap: 8px; flex-wrap: wrap; }
.st-stat { min-width: 76px; padding: 6px 10px; background: var(--mono-surface); border: 1px solid var(--mono-border); border-radius: 8px; }
.st-stat b { display: block; font-size: 15px; font-weight: 600; color: var(--mono-text); line-height: 1.2; }
.st-stat span { font-size: 9.5px; font-weight: 600; letter-spacing: .4px; text-transform: uppercase; color: var(--mono-muted); }

body .card { background: var(--mono-surface) !important; border: 1px solid var(--mono-border) !important; border-radius: 10px !important; box-shadow: none !important; margin-bottom: 12px !important; }
.card-header { padding: 12px 14px; border-bottom: 1px solid var(--mono-border); display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; }
.card-title { font-size: 14px; font-weight: 600; color: var(--mono-text); margin: 0; }

.search-box { position: relative; width: 260px; max-width: 100%; }
.search-box input { width: 100%; height: 30px; padding: 0 10px 0 32px; border: 1px solid var(--mono-border); border-radius: 6px; background: var(--mono-surface); color: var(--mono-text); font-family: inherit; font-size: 12px; box-sizing: border-box; }
.search-box input:focus { outline: none; border-color: var(--mono-border-strong); box-shadow: 0 0 0 2px var(--mono-ring); }
.search-box .material-icons { position: absolute; left: 9px; top: 50%; transform: translateY(-50%); color: var(--mono-muted); font-size: 16px; }

.table-container { overflow-x: auto; }
body .staff-table { width: 100%; border-collapse: collapse; }
body .staff-table th { background: var(--mono-surface-2) !important; padding: 8px 12px; text-align: left; font-weight: 600; font-size: 10.5px; letter-spacing: .4px; text-transform: uppercase; color: var(--mono-muted) !important; border-bottom: 1px solid var(--mono-border) !important; }
body .staff-table td { padding: 8px 12px; border-bottom: 1px solid var(--mono-border) !important; font-size: 12.5px; color: var(--mono-text); vertical-align: middle; }
body .staff-table tbody tr:hover { background: var(--mono-hover) !important; }
body .staff-table td[colspan] { color: var(--mono-muted) !important; text-align: center; padding: 22px 12px; }

body .status-badge { padding: 1px 8px; border-radius: 999px; font-size: 10px; font-weight: 600; letter-spacing: .4px; text-transform: uppercase; display: inline-block; background: transparent !important; color: var(--mono-text-2) !important; border: 1px solid var(--mono-border) !important; }
body .status-badge.status-active { color: var(--mono-text) !important; border-color: var(--mono-border-strong) !important; }
body .status-badge.status-inactive { border-style: dashed !important; }

body .material-btn, body .mbtn { height: 30px; padding: 0 12px; display: inline-flex; align-items: center; justify-content: center; gap: 6px; font-family: inherit; font-size: 12px; font-weight: 500; border-radius: 6px; background: transparent; color: var(--mono-text); border: 1px solid var(--mono-border-strong); cursor: pointer; text-decoration: none; }
body .material-btn:hover, body .mbtn:hover { background: var(--mono-hover); }
body .material-btn .material-icons, body .mbtn .material-icons { font-size: 16px; }
body .material-btn.primary, body .mbtn.primary { background: var(--mono-solid) !important; color: var(--mono-on-solid) !important; border-color: var(--mono-solid) !important; }
body .mbtn.ghost { border-color: var(--mono-border) !important; }

body .action-btn { height: 28px; width: 28px; padding: 0; display: inline-flex; align-items: center; justify-content: center; border: 1px solid var(--mono-border) !important; border-radius: 6px; background: var(--mono-surface) !important; color: var(--mono-text-2) !important; margin-right: 4px; cursor: pointer; }
body .action-btn:hover { background: var(--mono-hover) !important; color: var(--mono-text) !important; border-color: var(--mono-border-strong) !important; }
body .action-btn .material-icons { font-size: 16px; }

.modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0, 0, 0, .45); z-index: 1000; align-items: center; justify-content: center; padding: 16px; }
.modal.show { display: flex; }
body .modal-content { background: var(--mono-surface) !important; border: 1px solid var(--mono-border) !important; border-radius: 10px !important; box-shadow: var(--mono-shadow); width: 90%; max-width: 460px; max-height: 90vh; overflow-y: auto; padding: 0 !important; }
.modal-header { padding: 12px 14px; border-bottom: 1px solid var(--mono-border); display: flex; justify-content: space-between; align-items: center; }
.modal-title { font-size: 14px; font-weight: 600; color: var(--mono-text); margin: 0; }
.modal-body { padding: 14px; }
.modal-body p { margin: 0 0 10px; font-size: 12.5px; color: var(--mono-muted) !important; }
.modal-footer { padding: 10px 14px; border-top: 1px solid var(--mono-border); display: flex; justify-content: flex-end; gap: 8px; }
.close-btn { display: flex; align-items: center; justify-content: center; width: 26px; height: 26px; padding: 0; background: none; border: none; border-radius: 6px; color: var(--mono-text-2); cursor: pointer; }
.close-btn:hover { background: var(--mono-hover); }
.close-btn .material-icons { font-size: 17px; }

.form-group { margin-bottom: 10px; }
.form-group label { display: block; margin-bottom: 4px; font-weight: 600; font-size: 10.5px; letter-spacing: .4px; text-transform: uppercase; color: var(--mono-muted); }
.form-group input, .form-group select, .form-group textarea { width: 100%; height: 34px; padding: 0 10px; border: 1px solid var(--mono-border); border-radius: 6px; font-family: inherit; font-size: 12.5px; background: var(--mono-surface); color: var(--mono-text); box-sizing: border-box; }
.form-group textarea { height: auto; min-height: 58px; padding: 8px 10px; resize: vertical; }
.form-group input:focus, .form-group select:focus, .form-group textarea:focus { outline: none; border-color: var(--mono-border-strong); box-shadow: 0 0 0 2px var(--mono-ring); }
.form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 0 12px; }

.alert { padding: 10px 12px; border-radius: 8px; margin-bottom: 12px; display: flex; align-items: center; gap: 8px; font-size: 12.5px; background: var(--mono-surface-2) !important; color: var(--mono-text) !important; border: 1px solid var(--mono-border) !important; border-left: 3px solid var(--mono-border-strong) !important; }
.alert .material-icons { font-size: 16px; }

.st-detail { display: grid; gap: 0; border: 1px solid var(--mono-border); border-radius: 8px; overflow: hidden; }
.st-detail .row { display: grid; grid-template-columns: 130px 1fr; gap: 10px; padding: 8px 12px; border-bottom: 1px solid var(--mono-border); font-size: 12.5px; }
.st-detail .row:last-child { border-bottom: none; }
.st-detail .row span:first-child { color: var(--mono-muted); font-size: 10.5px; font-weight: 600; letter-spacing: .4px; text-transform: uppercase; padding-top: 1px; }

@media (max-width: 620px) {
    .form-row { grid-template-columns: 1fr; }
    .search-box { width: 100%; }
}
</style>

<?php if ($message): ?>
<div class="alert alert-<?php echo $message_type; ?>">
    <span class="material-icons"><?php echo $message_type == 'success' ? 'check_circle' : 'error'; ?></span>
    <span><?php echo htmlspecialchars($message); ?></span>
</div>
<?php endif; ?>

<div class="st-head">
    <div>
        <h2>Staff</h2>
        <p>Teaching and administrative staff records</p>
    </div>
    <div class="st-stats">
        <div class="st-stat"><b><?php echo $total_staff; ?></b><span>Total</span></div>
        <div class="st-stat"><b><?php echo $active_staff; ?></b><span>Active</span></div>
        <div class="st-stat"><b><?php echo $total_subjects; ?></b><span>Subjects</span></div>
        <button onclick="openAddModal()" class="material-btn primary">
            <span class="material-icons">add</span> Add Staff
        </button>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h3 class="card-title">All Staff Members</h3>
        <div class="search-box">
            <span class="material-icons">search</span>
            <input type="text" id="searchInput" placeholder="Search staff..." onkeyup="searchStaff()">
        </div>
    </div>
    <div class="table-container">
        <table class="staff-table" id="staffTable">
            <thead>
                <tr>
                    <th>Staff ID</th>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Phone</th>
                    <th>Department</th>
                    <th>Position</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($staff_list)): ?>
                <tr><td colspan="8">No staff members yet. Use Add Staff to create the first record.</td></tr>
                <?php endif; ?>
                <?php foreach ($staff_list as $staff): ?>
                <tr>
                    <td><strong><?php echo htmlspecialchars($staff['staff_id']); ?></strong></td>
                    <td><?php echo htmlspecialchars($staff['full_name']); ?></td>
                    <td><?php echo htmlspecialchars($staff['email']); ?></td>
                    <td><?php echo htmlspecialchars($staff['phone'] ?: '-'); ?></td>
                    <td><?php echo htmlspecialchars($staff['department'] ?: '-'); ?></td>
                    <td><?php echo htmlspecialchars($staff['position'] ?: '-'); ?></td>
                    <td>
                        <span class="status-badge status-<?php echo $staff['status']; ?>">
                            <?php echo ucfirst($staff['status']); ?>
                        </span>
                    </td>
                    <td>
                        <button onclick='viewStaff(<?php echo json_encode($staff); ?>)' class="action-btn" title="View">
                            <span class="material-icons">visibility</span>
                        </button>
                        <button onclick='editStaff(<?php echo json_encode($staff); ?>)' class="action-btn" title="Edit">
                            <span class="material-icons">edit</span>
                        </button>
                        <button onclick="deleteStaff(<?php echo $staff['id']; ?>, '<?php echo htmlspecialchars($staff['full_name']); ?>', '<?php echo $staff['staff_type']; ?>')" class="action-btn" title="Delete">
                            <span class="material-icons">delete</span>
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Add Staff Modal -->
<div id="addModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title">Add Staff</h3>
            <button type="button" class="close-btn" onclick="closeAddModal()"><span class="material-icons">close</span></button>
        </div>
        
        <form method="POST">
            <input type="hidden" name="action" value="add_staff">
            <div class="modal-body">
            
            <div class="form-row">
                <div class="form-group">
                    <label>Full Name *</label>
                    <input type="text" name="full_name" class="form-control" required>
                </div>
                <div class="form-group">
                    <label>Staff ID *</label>
                    <input type="text" name="staff_id" class="form-control" placeholder="e.g., STF001" required>
                </div>
            </div>
            
            <div class="form-row">
                <div class="form-group">
                    <label>Email *</label>
                    <input type="email" name="email" class="form-control" required>
                </div>
                <div class="form-group">
                    <label>Phone</label>
                    <input type="tel" name="phone" class="form-control" placeholder="+254712345678">
                </div>
            </div>
            
            <div class="form-row">
                <div class="form-group">
                    <label>Role *</label>
                    <select name="role" class="form-control" required>
                        <option value="">Select Role</option>
                        <option value="admin">Admin</option>
                        <option value="teacher">Teacher</option>
                        <option value="accountant">Accountant</option>
                        <option value="librarian">Librarian</option>
                        <option value="nurse">Nurse</option>
                        <option value="security">Security</option>
                        <option value="support_staff">Support Staff</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Department</label>
                    <input type="text" name="department" class="form-control" placeholder="e.g., Administration">
                </div>
            </div>
            
            <div class="form-row">
                <div class="form-group">
                    <label>Position/Designation *</label>
                    <select name="position" class="form-control" required>
                        <option value="">Select Position</option>
                        <optgroup label="School Leadership">
                            <option value="Headteacher">Headteacher</option>
                            <option value="Deputy Headteacher">Deputy Headteacher</option>
                            <option value="Principal">Principal</option>
                            <option value="Deputy Principal">Deputy Principal</option>
                            <option value="Director">Director</option>
                        </optgroup>
                        <optgroup label="Board of Management (BOM)">
                            <option value="BOM Chairperson">BOM Chairperson</option>
                            <option value="BOM Vice Chairperson">BOM Vice Chairperson</option>
                            <option value="BOM Secretary">BOM Secretary</option>
                            <option value="BOM Treasurer">BOM Treasurer</option>
                            <option value="BOM Member">BOM Member</option>
                        </optgroup>
                        <optgroup label="Academic Staff">
                            <option value="Senior Teacher">Senior Teacher</option>
                            <option value="Head of Department">Head of Department</option>
                            <option value="Subject Teacher">Subject Teacher</option>
                            <option value="Class Teacher">Class Teacher</option>
                        </optgroup>
                        <optgroup label="Administrative Staff">
                            <option value="School Administrator">School Administrator</option>
                            <option value="Office Manager">Office Manager</option>
                            <option value="Secretary">Secretary</option>
                            <option value="Receptionist">Receptionist</option>
                            <option value="Clerk">Clerk</option>
                        </optgroup>
                        <optgroup label="Finance & Accounts">
                            <option value="Accountant">Accountant</option>
                            <option value="Bursar">Bursar</option>
                            <option value="Finance Officer">Finance Officer</option>
                        </optgroup>
                        <optgroup label="Support Services">
                            <option value="Librarian">Librarian</option>
                            <option value="Lab Technician">Lab Technician</option>
                            <option value="ICT Officer">ICT Officer</option>
                            <option value="Nurse">Nurse</option>
                            <option value="Counselor">Counselor</option>
                            <option value="Sports Coach">Sports Coach</option>
                        </optgroup>
                        <optgroup label="Operations">
                            <option value="Security Officer">Security Officer</option>
                            <option value="Watchman">Watchman</option>
                            <option value="Driver">Driver</option>
                            <option value="Cleaner">Cleaner</option>
                            <option value="Cook">Cook</option>
                            <option value="Groundskeeper">Groundskeeper</option>
                        </optgroup>
                        <optgroup label="Other">
                            <option value="Other">Other (Specify in Department)</option>
                        </optgroup>
                    </select>
                </div>
                <div class="form-group">
                    <label>Joining Date</label>
                    <input type="date" name="joining_date" class="form-control">
                </div>
            </div>
            
            <div class="form-row">
                <div class="form-group">
                    <label>Salary</label>
                    <input type="number" name="salary" class="form-control" step="0.01" placeholder="0.00">
                </div>
                <div class="form-group">
                    <label>National ID</label>
                    <input type="text" name="national_id" class="form-control">
                </div>
            </div>
            
            <div class="form-group">
                <label>Address</label>
                <textarea name="address" class="form-control" rows="2"></textarea>
            </div>
            
            </div>
            <div class="modal-footer">
                <button type="button" onclick="closeAddModal()" class="mbtn ghost">Cancel</button>
                <button type="submit" class="mbtn primary">Add Staff</button>
            </div>
        </form>
    </div>
</div>

<!-- View Staff Modal -->
<div id="viewModal" class="modal">
    <div class="modal-content" style="max-width: 480px;">
        <div class="modal-header">
            <h3 class="modal-title">Staff Details</h3>
            <button type="button" class="close-btn" onclick="closeViewModal()"><span class="material-icons">close</span></button>
        </div>
        <div class="modal-body">
            <div class="st-detail">
                <div class="row"><span>Staff ID</span><span id="view_staff_id"></span></div>
                <div class="row"><span>Full Name</span><span id="view_full_name"></span></div>
                <div class="row"><span>Email</span><span id="view_email"></span></div>
                <div class="row"><span>Phone</span><span id="view_phone"></span></div>
                <div class="row"><span>Department</span><span id="view_department"></span></div>
                <div class="row"><span>Position</span><span id="view_position"></span></div>
                <div class="row"><span>Status</span><span id="view_status"></span></div>
                <div class="row"><span>Username</span><span id="view_username"></span></div>
                <div class="row"><span>Last Login</span><span id="view_last_login"></span></div>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" onclick="closeViewModal()" class="mbtn ghost">Close</button>
        </div>
    </div>
</div>

<!-- Edit Staff Modal -->
<div id="editModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title">Edit Staff</h3>
            <button type="button" class="close-btn" onclick="closeEditModal()"><span class="material-icons">close</span></button>
        </div>
        
        <form method="POST" id="editForm">
            <div class="modal-body">
                <input type="hidden" name="action" value="edit_staff">
                <input type="hidden" name="staff_db_id" id="edit_staff_id">
                <input type="hidden" name="staff_type" id="edit_staff_type">
                
                <div class="form-row">
                    <div class="form-group">
                        <label>Full Name *</label>
                        <input type="text" name="full_name" id="edit_full_name" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label>Email *</label>
                        <input type="email" name="email" id="edit_email" class="form-control" required>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label>Phone</label>
                        <input type="tel" name="phone" id="edit_phone" class="form-control">
                    </div>
                    <div class="form-group">
                        <label>Department / Subject</label>
                        <input type="text" name="department" id="edit_department" class="form-control">
                    </div>
                </div>
                
                <div class="form-group">
                    <label>Position / Qualification</label>
                    <input type="text" name="position" id="edit_position" class="form-control">
                </div>
            </div>
            
            <div class="modal-footer">
                <button type="button" onclick="closeEditModal()" class="mbtn ghost">Cancel</button>
                <button type="submit" class="mbtn primary">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<!-- Delete Confirmation Modal -->
<div id="deleteModal" class="modal">
    <div class="modal-content" style="max-width: 400px;">
        <div class="modal-header">
            <h3 class="modal-title">Delete Staff</h3>
            <button type="button" class="close-btn" onclick="closeDeleteModal()"><span class="material-icons">close</span></button>
        </div>
        <div class="modal-body">
            <p>Remove <strong id="delete_staff_name"></strong> and their login account? This cannot be undone.</p>
        </div>
        
        <form method="POST" id="deleteForm">
            <input type="hidden" name="action" value="delete_staff">
            <input type="hidden" name="staff_db_id" id="delete_staff_id">
            <input type="hidden" name="staff_type" id="delete_staff_type">
            
            <div class="modal-footer">
                <button type="button" onclick="closeDeleteModal()" class="mbtn ghost">Cancel</button>
                <button type="submit" class="mbtn primary">Delete</button>
            </div>
        </form>
    </div>
</div>

<script>
function openAddModal() {
    document.getElementById('addModal').classList.add('show');
}

function closeAddModal() {
    document.getElementById('addModal').classList.remove('show');
}

function viewStaff(staff) {
    document.getElementById('view_staff_id').textContent = staff.staff_id || '-';
    document.getElementById('view_full_name').textContent = staff.full_name || '-';
    document.getElementById('view_email').textContent = staff.email || '-';
    document.getElementById('view_phone').textContent = staff.phone || '-';
    document.getElementById('view_department').textContent = staff.department || 'Not specified';
    document.getElementById('view_position').textContent = staff.position || 'Not specified';
    document.getElementById('view_status').innerHTML = '<span class="status-badge status-' + staff.status + '">' + staff.status.charAt(0).toUpperCase() + staff.status.slice(1) + '</span>';
    document.getElementById('view_username').textContent = staff.username || '-';
    document.getElementById('view_last_login').textContent = staff.last_login || 'Never';
    
    document.getElementById('viewModal').classList.add('show');
}

function closeViewModal() {
    document.getElementById('viewModal').classList.remove('show');
}

function editStaff(staff) {
    document.getElementById('edit_staff_id').value = staff.id;
    document.getElementById('edit_staff_type').value = staff.staff_type || 'teacher';
    document.getElementById('edit_full_name').value = staff.full_name;
    document.getElementById('edit_email').value = staff.email;
    document.getElementById('edit_phone').value = staff.phone || '';
    document.getElementById('edit_department').value = staff.department || '';
    document.getElementById('edit_position').value = staff.position || '';
    
    document.getElementById('editModal').classList.add('show');
}

function closeEditModal() {
    document.getElementById('editModal').classList.remove('show');
}

function deleteStaff(id, name, staffType) {
    document.getElementById('delete_staff_id').value = id;
    document.getElementById('delete_staff_name').textContent = name;
    document.getElementById('delete_staff_type').value = staffType;
    document.getElementById('deleteModal').classList.add('show');
}

function closeDeleteModal() {
    document.getElementById('deleteModal').classList.remove('show');
}

function searchStaff() {
    const input = document.getElementById('searchInput');
    const filter = input.value.toUpperCase();
    const table = document.getElementById('staffTable');
    const tr = table.getElementsByTagName('tr');
    
    for (let i = 1; i < tr.length; i++) {
        const td = tr[i].getElementsByTagName('td');
        let found = false;
        
        for (let j = 0; j < td.length; j++) {
            if (td[j]) {
                const txtValue = td[j].textContent || td[j].innerText;
                if (txtValue.toUpperCase().indexOf(filter) > -1) {
                    found = true;
                    break;
                }
            }
        }
        
        tr[i].style.display = found ? '' : 'none';
    }
}

// Close modals on outside click
window.onclick = function(event) {
    if (event.target.classList.contains('modal')) {
        event.target.classList.remove('show');
    }
}
</script>

<?php include 'includes/footer.php'; ?>
