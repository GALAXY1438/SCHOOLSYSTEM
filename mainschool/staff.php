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
                $teacher_db_id = (int)$_POST['staff_db_id'];
                $full_name = sanitize($_POST['full_name']);
                $email = sanitize($_POST['email']);
                $phone = sanitize($_POST['phone']);
                $subject = sanitize($_POST['department']);
                $qualification = sanitize($_POST['position']);
                
                try {
                    $db->beginTransaction();
                    
                    // Get user_id from teachers table
                    $stmt = $db->prepare("SELECT user_id FROM teachers WHERE id = ?");
                    $stmt->execute([$teacher_db_id]);
                    $user_id = $stmt->fetchColumn();
                    
                    if (!$user_id) {
                        $message = "Teacher not found!";
                        $message_type = 'error';
                        $db->rollBack();
                        break;
                    }
                    
                    // Update users table
                    $stmt = $db->prepare("UPDATE users SET full_name = ?, email = ?, phone = ? WHERE id = ?");
                    $stmt->execute([$full_name, $email, $phone, $user_id]);
                    
                    // Update teachers table
                    $stmt = $db->prepare("UPDATE teachers SET phone = ?, subject_specialization = ?, qualification = ? WHERE id = ?");
                    $stmt->execute([$phone, $subject, $qualification, $teacher_db_id]);
                    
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
</style>

<?php if ($message): ?>
<div class="alert alert-<?php echo $message_type; ?>">
    <span class="material-icons"><?php echo $message_type == 'success' ? 'check_circle' : 'error'; ?></span>
    <span><?php echo htmlspecialchars($message); ?></span>
</div>
<?php endif; ?>

<div class="staff-header">
    <div>
        <h2 style="margin: 0 0 8px 0;">Staff Management</h2>
        <p style="margin: 0; color: #5f6368;">View and manage all teaching staff and administrative staff members</p>
    </div>
    <button onclick="openAddModal()" class="btn-primary">
        <span class="material-icons">add</span>
        Add Staff Member
    </button>
</div>

<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-value"><?php echo $total_staff; ?></div>
        <div class="stat-label">Total Staff</div>
    </div>
    <div class="stat-card" style="border-left-color: #2e7d32;">
        <div class="stat-value" style="color: #2e7d32;"><?php echo $active_staff; ?></div>
        <div class="stat-label">Active Staff</div>
    </div>
    <div class="stat-card" style="border-left-color: #f57c00;">
        <div class="stat-value" style="color: #f57c00;"><?php echo $total_subjects; ?></div>
        <div class="stat-label">Subjects Taught</div>
    </div>
</div>

<div class="staff-table-container">
    <div class="table-header">
        <h3 style="margin: 0;">All Staff Members</h3>
        <div class="search-box">
            <span class="material-icons">search</span>
            <input type="text" id="searchInput" placeholder="Search staff..." onkeyup="searchStaff()">
        </div>
    </div>
    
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
                    <button onclick='viewStaff(<?php echo json_encode($staff); ?>)' class="action-btn" style="background: #e3f2fd; color: #1976d2;">
                        <span class="material-icons" style="font-size: 16px;">visibility</span>
                        View
                    </button>
                    <button onclick='editStaff(<?php echo json_encode($staff); ?>)' class="action-btn btn-edit">
                        <span class="material-icons" style="font-size: 16px;">edit</span>
                        Edit
                    </button>
                    <button onclick="deleteStaff(<?php echo $staff['id']; ?>, '<?php echo htmlspecialchars($staff['full_name']); ?>', '<?php echo $staff['staff_type']; ?>')" class="action-btn btn-delete">
                        <span class="material-icons" style="font-size: 16px;">delete</span>
                        Delete
                    </button>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<!-- Add Staff Modal -->
<div id="addModal" class="modal">
    <div class="modal-content">
        <h3 style="margin: 0 0 20px 0;">Add New Staff Member</h3>
        
        <form method="POST">
            <input type="hidden" name="action" value="add_staff">
            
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
            
            <div style="display: flex; gap: 12px; justify-content: flex-end; margin-top: 24px;">
                <button type="button" onclick="closeAddModal()" class="btn" style="background: #f5f5f5; color: #202124; padding: 10px 20px; border: none; border-radius: 4px; cursor: pointer;">Cancel</button>
                <button type="submit" class="btn-primary">Add Staff Member</button>
            </div>
        </form>
    </div>
</div>

<!-- View Staff Modal -->
<div id="viewModal" class="modal">
    <div class="modal-content">
        <h3 style="margin: 0 0 20px 0;">Staff Member Details</h3>
        
        <div style="display: grid; gap: 16px;">
            <div style="display: grid; grid-template-columns: 140px 1fr; gap: 12px; padding: 12px; background: #f8f9fa; border-radius: 4px;">
                <strong style="color: #5f6368;">Teacher ID:</strong>
                <span id="view_staff_id"></span>
            </div>
            
            <div style="display: grid; grid-template-columns: 140px 1fr; gap: 12px; padding: 12px;">
                <strong style="color: #5f6368;">Full Name:</strong>
                <span id="view_full_name"></span>
            </div>
            
            <div style="display: grid; grid-template-columns: 140px 1fr; gap: 12px; padding: 12px; background: #f8f9fa; border-radius: 4px;">
                <strong style="color: #5f6368;">Email:</strong>
                <span id="view_email"></span>
            </div>
            
            <div style="display: grid; grid-template-columns: 140px 1fr; gap: 12px; padding: 12px;">
                <strong style="color: #5f6368;">Phone:</strong>
                <span id="view_phone"></span>
            </div>
            
            <div style="display: grid; grid-template-columns: 140px 1fr; gap: 12px; padding: 12px; background: #f8f9fa; border-radius: 4px;">
                <strong style="color: #5f6368;">Subject:</strong>
                <span id="view_department"></span>
            </div>
            
            <div style="display: grid; grid-template-columns: 140px 1fr; gap: 12px; padding: 12px;">
                <strong style="color: #5f6368;">Qualification:</strong>
                <span id="view_position"></span>
            </div>
            
            <div style="display: grid; grid-template-columns: 140px 1fr; gap: 12px; padding: 12px; background: #f8f9fa; border-radius: 4px;">
                <strong style="color: #5f6368;">Status:</strong>
                <span id="view_status"></span>
            </div>
            
            <div style="display: grid; grid-template-columns: 140px 1fr; gap: 12px; padding: 12px;">
                <strong style="color: #5f6368;">Username:</strong>
                <span id="view_username"></span>
            </div>
            
            <div style="display: grid; grid-template-columns: 140px 1fr; gap: 12px; padding: 12px; background: #f8f9fa; border-radius: 4px;">
                <strong style="color: #5f6368;">Last Login:</strong>
                <span id="view_last_login"></span>
            </div>
        </div>
        
        <div style="display: flex; gap: 12px; justify-content: flex-end; margin-top: 24px;">
            <button type="button" onclick="closeViewModal()" class="btn" style="background: #f5f5f5; color: #202124; padding: 10px 20px; border: none; border-radius: 4px; cursor: pointer;">Close</button>
        </div>
    </div>
</div>

<!-- Edit Staff Modal -->
<div id="editModal" class="modal">
    <div class="modal-content">
        <h3 style="margin: 0 0 20px 0;">Edit Staff Member</h3>
        
        <form method="POST" id="editForm">
            <input type="hidden" name="action" value="edit_staff">
            <input type="hidden" name="staff_db_id" id="edit_staff_id">
            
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
                    <label>Subject</label>
                    <input type="text" name="department" id="edit_department" class="form-control">
                </div>
            </div>
            
            <div class="form-group">
                <label>Qualification</label>
                <input type="text" name="position" id="edit_position" class="form-control">
            </div>
            
            <div style="display: flex; gap: 12px; justify-content: flex-end; margin-top: 24px;">
                <button type="button" onclick="closeEditModal()" class="btn" style="background: #f5f5f5; color: #202124; padding: 10px 20px; border: none; border-radius: 4px; cursor: pointer;">Cancel</button>
                <button type="submit" class="btn-primary">Update Staff</button>
            </div>
        </form>
    </div>
</div>

<!-- Delete Confirmation Modal -->
<div id="deleteModal" class="modal">
    <div class="modal-content" style="max-width: 400px;">
        <h3 style="margin: 0 0 16px 0; color: #d32f2f;">Delete Staff Member</h3>
        <p style="color: #5f6368; margin-bottom: 20px;">Are you sure you want to delete <strong id="delete_staff_name"></strong>? This action cannot be undone.</p>
        
        <form method="POST" id="deleteForm">
            <input type="hidden" name="action" value="delete_staff">
            <input type="hidden" name="staff_db_id" id="delete_staff_id">
            <input type="hidden" name="staff_type" id="delete_staff_type">
            
            <div style="display: flex; gap: 12px; justify-content: flex-end;">
                <button type="button" onclick="closeDeleteModal()" class="btn" style="background: #f5f5f5; color: #202124; padding: 10px 20px; border: none; border-radius: 4px; cursor: pointer;">Cancel</button>
                <button type="submit" class="btn" style="background: #d32f2f; color: white; padding: 10px 20px; border: none; border-radius: 4px; cursor: pointer;">Delete</button>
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
