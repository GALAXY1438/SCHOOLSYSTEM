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
            case 'add_hostel':
                $hostel_name = sanitize($_POST['hostel_name']);
                $hostel_type = sanitize($_POST['hostel_type']);
                $capacity = (int)$_POST['capacity'];
                $description = sanitize($_POST['description']);
                
                try {
                    $stmt = $db->prepare("INSERT INTO hostels (hostel_name, hostel_type, capacity, description, status) VALUES (?, ?, ?, ?, 'active')");
                    $stmt->execute([$hostel_name, $hostel_type, $capacity, $description]);
                    
                    $message = "Hostel '$hostel_name' added successfully!";
                    $message_type = 'success';
                } catch (Exception $e) {
                    $message = "Error adding hostel: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
                
            case 'update_hostel':
                $hostel_id = (int)$_POST['hostel_id'];
                $hostel_name = sanitize($_POST['hostel_name']);
                $hostel_type = sanitize($_POST['hostel_type']);
                $capacity = (int)$_POST['capacity'];
                $description = sanitize($_POST['description']);
                $status = sanitize($_POST['status']);
                
                try {
                    $stmt = $db->prepare("UPDATE hostels SET hostel_name = ?, hostel_type = ?, capacity = ?, description = ?, status = ? WHERE id = ?");
                    $stmt->execute([$hostel_name, $hostel_type, $capacity, $description, $status, $hostel_id]);
                    
                    $message = "Hostel updated successfully!";
                    $message_type = 'success';
                } catch (Exception $e) {
                    $message = "Error updating hostel: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
                
            case 'delete_hostel':
                $hostel_id = (int)$_POST['hostel_id'];
                
                try {
                    $stmt = $db->prepare("DELETE FROM hostels WHERE id = ?");
                    $stmt->execute([$hostel_id]);
                    
                    $message = "Hostel deleted successfully!";
                    $message_type = 'success';
                } catch (Exception $e) {
                    $message = "Error deleting hostel: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;

                
            case 'assign_student':
                $student_id = (int)$_POST['student_id'];
                $hostel_id = (int)$_POST['hostel_id'];
                $room_number = sanitize($_POST['room_number']);
                $bed_number = sanitize($_POST['bed_number']);
                $start_date = sanitize($_POST['start_date']);
                
                try {
                    // Check if student already assigned
                    $stmt = $db->prepare("SELECT COUNT(*) FROM boarding_assignments WHERE student_id = ? AND status = 'active'");
                    $stmt->execute([$student_id]);
                    if ($stmt->fetchColumn() > 0) {
                        $message = "Student is already assigned to a hostel!";
                        $message_type = 'error';
                        break;
                    }
                    
                    $stmt = $db->prepare("INSERT INTO boarding_assignments (student_id, hostel_id, room_number, bed_number, start_date, status) VALUES (?, ?, ?, ?, ?, 'active')");
                    $stmt->execute([$student_id, $hostel_id, $room_number, $bed_number, $start_date]);
                    
                    $message = "Student assigned to hostel successfully!";
                    $message_type = 'success';
                } catch (Exception $e) {
                    $message = "Error assigning student: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
                
            case 'end_assignment':
                $assignment_id = (int)$_POST['assignment_id'];
                $end_date = date('Y-m-d');
                
                try {
                    $stmt = $db->prepare("UPDATE boarding_assignments SET status = 'inactive', end_date = ? WHERE id = ?");
                    $stmt->execute([$end_date, $assignment_id]);
                    
                    $message = "Assignment ended successfully!";
                    $message_type = 'success';
                } catch (Exception $e) {
                    $message = "Error ending assignment: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
        }
    }
}

// Get all hostels
try {
    $hostels_query = "SELECT h.*, 
                             COUNT(DISTINCT ba.student_id) as current_occupancy
                      FROM hostels h
                      LEFT JOIN boarding_assignments ba ON h.id = ba.hostel_id AND ba.status = 'active'
                      GROUP BY h.id
                      ORDER BY h.hostel_type, h.hostel_name";
    $hostels = $db->query($hostels_query)->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $hostels = [];
}

// Get all boarding assignments
try {
    $assignments_query = "SELECT ba.*, 
                                 s.first_name, s.last_name, s.admission_number,
                                 c.class_name,
                                 h.hostel_name, h.hostel_type
                          FROM boarding_assignments ba
                          INNER JOIN students s ON ba.student_id = s.id
                          LEFT JOIN classes c ON s.class_id = c.id
                          INNER JOIN hostels h ON ba.hostel_id = h.id
                          WHERE ba.status = 'active'
                          ORDER BY h.hostel_name, ba.room_number, ba.bed_number";
    $assignments = $db->query($assignments_query)->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $assignments = [];
}

// Get all boarding students for assignment (not day scholars)
try {
    $students_query = "SELECT s.id, s.admission_number, s.first_name, s.last_name, 
                              c.class_name, c.grade_level
                       FROM students s
                       LEFT JOIN classes c ON s.class_id = c.id
                       WHERE s.status = 'active' AND s.student_type = 'Boarding'
                       ORDER BY c.grade_level, s.first_name, s.last_name";
    $students = $db->query($students_query)->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $students = [];
}

// Get all grades for filter
try {
    $grades = $db->query("SELECT DISTINCT grade_number, grade_name FROM cbc_grades ORDER BY grade_number")->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $grades = [];
}

$page_title = "Boarding Management";
include 'includes/header.php';
?>

<style>
/* Modal Styles */
.modal {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0, 0, 0, 0.5);
    z-index: 10000;
    align-items: center;
    justify-content: center;
    padding: 20px;
}

.modal.show {
    display: flex !important;
}

.modal-content {
    background: white;
    border-radius: 12px;
    padding: 0;
    max-width: 600px;
    width: 100%;
    max-height: 90vh;
    overflow: hidden;
    box-shadow: 0 11px 15px -7px rgba(0,0,0,0.2), 0 24px 38px 3px rgba(0,0,0,0.14), 0 9px 46px 8px rgba(0,0,0,0.12);
    animation: modalSlideIn 0.3s ease-out;
}

@keyframes modalSlideIn {
    from {
        opacity: 0;
        transform: translateY(-50px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.modal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 20px 24px;
    border-bottom: 1px solid #e0e0e0;
    background: #fafafa;
}

.modal-title {
    font-size: 20px;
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

.modal-content form {
    padding: 24px;
    overflow-y: auto;
    max-height: calc(90vh - 140px);
}

.modal-footer {
    padding: 16px 24px;
    border-top: 1px solid #e0e0e0;
    background: #fafafa;
    display: flex;
    justify-content: flex-end;
    gap: 12px;
}

.form-group {
    margin-bottom: 20px;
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
    font-family: 'Segoe UI', 'Segoe UI Variable', system-ui, -apple-system, BlinkMacSystemFont, 'Inter', Roboto, 'Helvetica Neue', Arial, sans-serif;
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
    font-family: 'Segoe UI', 'Segoe UI Variable', system-ui, -apple-system, BlinkMacSystemFont, 'Inter', Roboto, 'Helvetica Neue', Arial, sans-serif;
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

.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 20px;
    margin-bottom: 30px;
}

.stat-card {
    background: white;
    border-radius: 12px;
    padding: 24px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
    border-left: 4px solid #1976d2;
}

.stat-card.boys {
    border-left-color: #1976d2;
}

.stat-card.girls {
    border-left-color: #e91e63;
}

.stat-card.total {
    border-left-color: #4caf50;
}

.stat-value {
    font-size: 36px;
    font-weight: 700;
    color: #202124;
    margin: 8px 0;
}

.stat-label {
    font-size: 14px;
    color: #5f6368;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.hostel-card {
    background: white;
    border-radius: 8px;
    padding: 20px;
    margin-bottom: 16px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    transition: all 0.3s;
}

.hostel-card:hover {
    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
}

.hostel-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 16px;
}

.hostel-name {
    font-size: 18px;
    font-weight: 500;
    color: #202124;
}

.hostel-type-badge {
    padding: 4px 12px;
    border-radius: 12px;
    font-size: 12px;
    font-weight: 500;
    text-transform: uppercase;
}

.hostel-type-badge.boys {
    background: #e3f2fd;
    color: #1976d2;
}

.hostel-type-badge.girls {
    background: #fce4ec;
    color: #e91e63;
}

.occupancy-bar {
    height: 8px;
    background: #e0e0e0;
    border-radius: 4px;
    overflow: hidden;
    margin: 12px 0;
}

.occupancy-fill {
    height: 100%;
    background: linear-gradient(90deg, #4caf50, #8bc34a);
    transition: width 0.3s;
}

.occupancy-fill.high {
    background: linear-gradient(90deg, #ff9800, #ff5722);
}

.occupancy-fill.full {
    background: linear-gradient(90deg, #f44336, #d32f2f);
}
</style>

<!-- Success/Error Messages -->
<?php if ($message): ?>
<div class="material-alert <?php echo $message_type; ?>">
    <span class="material-icons"><?php echo $message_type == 'success' ? 'check_circle' : 'error'; ?></span>
    <span><?php echo htmlspecialchars($message); ?></span>
</div>
<?php endif; ?>

<!-- Page Header -->
<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px;">
    <div>
        <h2 style="font-size: 24px; font-weight: 500; color: #202124; margin: 0 0 8px 0;">Boarding Management</h2>
        <p style="color: #5f6368; font-size: 14px; margin: 0;">Manage hostels and student boarding assignments</p>
    </div>
    <div style="display: flex; gap: 12px;">
        <button onclick="openAddHostelModal()" class="material-btn" style="background: #1976d2; color: white;">
            <span class="material-icons">add</span>
            <span>Add Hostel</span>
        </button>
        <button onclick="openAssignStudentModal()" class="material-btn" style="background: #2e7d32; color: white;">
            <span class="material-icons">person_add</span>
            <span>Assign Student</span>
        </button>
    </div>
</div>

<!-- Statistics -->
<?php
$total_capacity = array_sum(array_column($hostels, 'capacity'));
$total_occupancy = array_sum(array_column($hostels, 'current_occupancy'));
$boys_hostels = array_filter($hostels, function($h) { return $h['hostel_type'] == 'boys'; });
$girls_hostels = array_filter($hostels, function($h) { return $h['hostel_type'] == 'girls'; });
$boys_occupancy = array_sum(array_column($boys_hostels, 'current_occupancy'));
$girls_occupancy = array_sum(array_column($girls_hostels, 'current_occupancy'));
?>

<div class="stats-grid">
    <div class="stat-card boys">
        <div class="stat-label">Boys Hostels</div>
        <div class="stat-value"><?php echo $boys_occupancy; ?></div>
        <div style="font-size: 13px; color: #5f6368;">Students in <?php echo count($boys_hostels); ?> hostels</div>
    </div>
    
    <div class="stat-card girls">
        <div class="stat-label">Girls Hostels</div>
        <div class="stat-value"><?php echo $girls_occupancy; ?></div>
        <div style="font-size: 13px; color: #5f6368;">Students in <?php echo count($girls_hostels); ?> hostels</div>
    </div>
    
    <div class="stat-card total">
        <div class="stat-label">Total Occupancy</div>
        <div class="stat-value"><?php echo $total_occupancy; ?> / <?php echo $total_capacity; ?></div>
        <div style="font-size: 13px; color: #5f6368;"><?php echo $total_capacity > 0 ? round(($total_occupancy / $total_capacity) * 100, 1) : 0; ?>% occupied</div>
    </div>
</div>

<!-- Tabs -->
<div class="tabs-container" style="background: white; border-radius: 12px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); margin-bottom: 24px;">
    <div class="tabs-header" style="display: flex; border-bottom: 1px solid #e0e0e0;">
        <button class="tab-button active" onclick="switchTab('hostels')" style="padding: 16px 24px; background: none; border: none; cursor: pointer; font-size: 14px; font-weight: 500; color: #1976d2; border-bottom: 2px solid #1976d2;">
            <span class="material-icons" style="vertical-align: middle; margin-right: 8px;">hotel</span>
            Hostels
        </button>
        <button class="tab-button" onclick="switchTab('assignments')" style="padding: 16px 24px; background: none; border: none; cursor: pointer; font-size: 14px; font-weight: 500; color: #5f6368; border-bottom: 2px solid transparent;">
            <span class="material-icons" style="vertical-align: middle; margin-right: 8px;">people</span>
            Assignments
        </button>
    </div>
    
    <!-- Hostels Tab -->
    <div id="hostels-tab" class="tab-content" style="padding: 24px;">
        <?php if (empty($hostels)): ?>
        <div style="text-align: center; padding: 60px 20px; color: #5f6368;">
            <span class="material-icons" style="font-size: 64px; color: #e0e0e0; display: block; margin-bottom: 16px;">hotel</span>
            <p style="font-size: 16px; margin: 0;">No hostels found</p>
            <p style="font-size: 14px; margin: 8px 0 0 0;">Click "Add Hostel" to create your first hostel</p>
        </div>
        <?php else: ?>
            <?php foreach ($hostels as $hostel): ?>
            <?php
            $occupancy_pct = $hostel['capacity'] > 0 ? ($hostel['current_occupancy'] / $hostel['capacity']) * 100 : 0;
            $fill_class = $occupancy_pct >= 100 ? 'full' : ($occupancy_pct >= 80 ? 'high' : '');
            ?>
            <div class="hostel-card">
                <div class="hostel-header">
                    <div>
                        <div class="hostel-name"><?php echo htmlspecialchars($hostel['hostel_name']); ?></div>
                        <span class="hostel-type-badge <?php echo $hostel['hostel_type']; ?>">
                            <?php echo ucfirst($hostel['hostel_type']); ?> Hostel
                        </span>
                    </div>
                    <div style="display: flex; gap: 8px;">
                        <button onclick="editHostel(<?php echo $hostel['id']; ?>)" class="material-btn outlined" style="padding: 8px 16px;">
                            <span class="material-icons">edit</span>
                        </button>
                        <button onclick="deleteHostel(<?php echo $hostel['id']; ?>, '<?php echo htmlspecialchars($hostel['hostel_name']); ?>')" class="material-btn outlined" style="padding: 8px 16px; color: #d32f2f; border-color: #d32f2f;">
                            <span class="material-icons">delete</span>
                        </button>
                    </div>
                </div>
                
                <div style="margin-bottom: 12px;">
                    <div style="display: flex; justify-content: space-between; font-size: 13px; color: #5f6368; margin-bottom: 4px;">
                        <span>Occupancy</span>
                        <span><strong><?php echo $hostel['current_occupancy']; ?></strong> / <?php echo $hostel['capacity']; ?> (<?php echo round($occupancy_pct, 1); ?>%)</span>
                    </div>
                    <div class="occupancy-bar">
                        <div class="occupancy-fill <?php echo $fill_class; ?>" style="width: <?php echo min($occupancy_pct, 100); ?>%;"></div>
                    </div>
                </div>
                
                <?php if ($hostel['description']): ?>
                <p style="font-size: 14px; color: #5f6368; margin: 0;"><?php echo htmlspecialchars($hostel['description']); ?></p>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
    
    <!-- Assignments Tab -->
    <div id="assignments-tab" class="tab-content" style="display: none; padding: 24px;">
        <?php if (empty($assignments)): ?>
        <div style="text-align: center; padding: 60px 20px; color: #5f6368;">
            <span class="material-icons" style="font-size: 64px; color: #e0e0e0; display: block; margin-bottom: 16px;">people</span>
            <p style="font-size: 16px; margin: 0;">No boarding assignments found</p>
            <p style="font-size: 14px; margin: 8px 0 0 0;">Click "Assign Student" to assign students to hostels</p>
        </div>
        <?php else: ?>
        <table class="material-table">
            <thead>
                <tr>
                    <th>Student</th>
                    <th>Class</th>
                    <th>Hostel</th>
                    <th>Room</th>
                    <th>Bed</th>
                    <th>Start Date</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($assignments as $assignment): ?>
                <tr>
                    <td>
                        <div>
                            <div style="font-weight: 500;"><?php echo htmlspecialchars($assignment['first_name'] . ' ' . $assignment['last_name']); ?></div>
                            <div style="font-size: 12px; color: #5f6368;"><?php echo htmlspecialchars($assignment['admission_number']); ?></div>
                        </div>
                    </td>
                    <td><?php echo htmlspecialchars($assignment['class_name'] ?? 'N/A'); ?></td>
                    <td>
                        <span class="hostel-type-badge <?php echo $assignment['hostel_type']; ?>">
                            <?php echo htmlspecialchars($assignment['hostel_name']); ?>
                        </span>
                    </td>
                    <td><?php echo htmlspecialchars($assignment['room_number']); ?></td>
                    <td><?php echo htmlspecialchars($assignment['bed_number']); ?></td>
                    <td><?php echo date('M d, Y', strtotime($assignment['start_date'])); ?></td>
                    <td>
                        <button onclick="endAssignment(<?php echo $assignment['id']; ?>, '<?php echo htmlspecialchars($assignment['first_name'] . ' ' . $assignment['last_name']); ?>')" class="material-btn outlined" style="padding: 6px 12px; font-size: 13px; color: #d32f2f; border-color: #d32f2f;">
                            <span class="material-icons" style="font-size: 16px;">exit_to_app</span>
                            <span>End Assignment</span>
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
</div>

<!-- Add Hostel Modal -->
<div id="addHostelModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title">Add New Hostel</h3>
            <button onclick="closeModal('addHostelModal')" class="close-btn">
                <span class="material-icons">close</span>
            </button>
        </div>
        
        <form method="POST">
            <input type="hidden" name="action" value="add_hostel">
            
            <div class="form-group">
                <label for="hostel_name">Hostel Name *</label>
                <input type="text" name="hostel_name" id="hostel_name" class="form-control" required>
            </div>
            
            <div class="form-row">
                <div class="form-group">
                    <label for="hostel_type">Hostel Type *</label>
                    <select name="hostel_type" id="hostel_type" class="form-control" required>
                        <option value="">Select Type</option>
                        <option value="boys">Boys Hostel</option>
                        <option value="girls">Girls Hostel</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="capacity">Capacity *</label>
                    <input type="number" name="capacity" id="capacity" class="form-control" required min="1">
                </div>
            </div>
            
            <div class="form-group">
                <label for="description">Description</label>
                <textarea name="description" id="description" class="form-control" rows="3"></textarea>
            </div>
            
            <div class="modal-footer">
                <button type="button" onclick="closeModal('addHostelModal')" class="material-btn outlined">Cancel</button>
                <button type="submit" class="material-btn" style="background: #1976d2; color: white;">
                    <span class="material-icons">add</span>
                    <span>Add Hostel</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Hostel Modal -->
<div id="editHostelModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title">Edit Hostel</h3>
            <button onclick="closeModal('editHostelModal')" class="close-btn">
                <span class="material-icons">close</span>
            </button>
        </div>
        
        <form method="POST">
            <input type="hidden" name="action" value="update_hostel">
            <input type="hidden" name="hostel_id" id="edit_hostel_id">
            
            <div class="form-group">
                <label for="edit_hostel_name">Hostel Name *</label>
                <input type="text" name="hostel_name" id="edit_hostel_name" class="form-control" required>
            </div>
            
            <div class="form-row">
                <div class="form-group">
                    <label for="edit_hostel_type">Hostel Type *</label>
                    <select name="hostel_type" id="edit_hostel_type" class="form-control" required>
                        <option value="boys">Boys Hostel</option>
                        <option value="girls">Girls Hostel</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="edit_capacity">Capacity *</label>
                    <input type="number" name="capacity" id="edit_capacity" class="form-control" required min="1">
                </div>
            </div>
            
            <div class="form-group">
                <label for="edit_description">Description</label>
                <textarea name="description" id="edit_description" class="form-control" rows="3"></textarea>
            </div>
            
            <div class="form-group">
                <label for="edit_status">Status *</label>
                <select name="status" id="edit_status" class="form-control" required>
                    <option value="active">Active</option>
                    <option value="inactive">Inactive</option>
                </select>
            </div>
            
            <div class="modal-footer">
                <button type="button" onclick="closeModal('editHostelModal')" class="material-btn outlined">Cancel</button>
                <button type="submit" class="material-btn" style="background: #1976d2; color: white;">
                    <span class="material-icons">save</span>
                    <span>Update Hostel</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Assign Student Modal -->
<div id="assignStudentModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title">Assign Student to Hostel</h3>
            <button onclick="closeModal('assignStudentModal')" class="close-btn">
                <span class="material-icons">close</span>
            </button>
        </div>
        
        <form method="POST">
            <input type="hidden" name="action" value="assign_student">
            
            <div class="form-group">
                <label for="grade_filter">Filter by Grade</label>
                <select id="grade_filter" class="form-control" onchange="filterStudentsByGrade()">
                    <option value="">All Grades</option>
                    <?php foreach ($grades as $grade): ?>
                    <option value="<?php echo htmlspecialchars($grade['grade_name']); ?>">
                        <?php echo htmlspecialchars($grade['grade_name'] . ' (Grade ' . $grade['grade_number'] . ')'); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
                <small style="color: #5f6368; font-size: 12px; margin-top: 4px; display: block;">
                    Filter students by grade level
                </small>
            </div>
            
            <div class="form-group">
                <label for="student_id">Student * <span style="color: #2e7d32; font-size: 12px;">(Boarding Students Only)</span></label>
                <select name="student_id" id="student_id" class="form-control" required>
                    <option value="">Select Student</option>
                    <?php foreach ($students as $student): ?>
                    <option value="<?php echo $student['id']; ?>" data-grade="<?php echo htmlspecialchars($student['grade_level'] ?? ''); ?>">
                        <?php echo htmlspecialchars($student['admission_number'] . ' - ' . $student['first_name'] . ' ' . $student['last_name'] . ' (' . ($student['grade_level'] ?? 'No Grade') . ')'); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="form-group">
                <label for="hostel_id">Hostel *</label>
                <select name="hostel_id" id="hostel_id" class="form-control" required>
                    <option value="">Select Hostel</option>
                    <?php foreach ($hostels as $hostel): ?>
                    <option value="<?php echo $hostel['id']; ?>">
                        <?php echo htmlspecialchars($hostel['hostel_name'] . ' (' . ucfirst($hostel['hostel_type']) . ') - ' . $hostel['current_occupancy'] . '/' . $hostel['capacity']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="form-row">
                <div class="form-group">
                    <label for="room_number">Room Number *</label>
                    <input type="text" name="room_number" id="room_number" class="form-control" required placeholder="e.g., R101">
                </div>
                
                <div class="form-group">
                    <label for="bed_number">Bed Number *</label>
                    <input type="text" name="bed_number" id="bed_number" class="form-control" required placeholder="e.g., B1">
                </div>
            </div>
            
            <div class="form-group">
                <label for="start_date">Start Date *</label>
                <input type="date" name="start_date" id="start_date" class="form-control" required value="<?php echo date('Y-m-d'); ?>">
            </div>
            
            <div class="modal-footer">
                <button type="button" onclick="closeModal('assignStudentModal')" class="material-btn outlined">Cancel</button>
                <button type="submit" class="material-btn" style="background: #2e7d32; color: white;">
                    <span class="material-icons">person_add</span>
                    <span>Assign Student</span>
                </button>
            </div>
        </form>
    </div>
</div>

<script>
// Tab switching
function switchTab(tabName) {
    // Hide all tabs
    document.querySelectorAll('.tab-content').forEach(tab => {
        tab.style.display = 'none';
    });
    
    // Remove active class from all buttons
    document.querySelectorAll('.tab-button').forEach(btn => {
        btn.classList.remove('active');
        btn.style.color = '#5f6368';
        btn.style.borderBottomColor = 'transparent';
    });
    
    // Show selected tab
    document.getElementById(tabName + '-tab').style.display = 'block';
    
    // Add active class to clicked button
    event.target.closest('.tab-button').classList.add('active');
    event.target.closest('.tab-button').style.color = '#1976d2';
    event.target.closest('.tab-button').style.borderBottomColor = '#1976d2';
}

// Modal functions
function openAddHostelModal() {
    document.getElementById('addHostelModal').classList.add('show');
    document.getElementById('addHostelModal').style.display = 'flex';
}

function openAssignStudentModal() {
    document.getElementById('assignStudentModal').classList.add('show');
    document.getElementById('assignStudentModal').style.display = 'flex';
}

function closeModal(modalId) {
    document.getElementById(modalId).classList.remove('show');
    document.getElementById(modalId).style.display = 'none';
}

// Filter students by grade
function filterStudentsByGrade() {
    const gradeFilter = document.getElementById('grade_filter').value;
    const studentSelect = document.getElementById('student_id');
    const options = studentSelect.querySelectorAll('option');
    
    options.forEach(option => {
        if (option.value === '') {
            // Keep the "Select Student" option
            option.style.display = 'block';
            return;
        }
        
        const studentGrade = option.getAttribute('data-grade');
        
        if (gradeFilter === '' || studentGrade === gradeFilter) {
            option.style.display = 'block';
        } else {
            option.style.display = 'none';
        }
    });
    
    // Reset selection
    studentSelect.value = '';
}
function editHostel(hostelId) {
    const hostels = <?php echo json_encode($hostels); ?>;
    const hostel = hostels.find(h => h.id == hostelId);
    
    if (hostel) {
        document.getElementById('edit_hostel_id').value = hostel.id;
        document.getElementById('edit_hostel_name').value = hostel.hostel_name;
        document.getElementById('edit_hostel_type').value = hostel.hostel_type;
        document.getElementById('edit_capacity').value = hostel.capacity;
        document.getElementById('edit_description').value = hostel.description || '';
        document.getElementById('edit_status').value = hostel.status;
        
        document.getElementById('editHostelModal').classList.add('show');
        document.getElementById('editHostelModal').style.display = 'flex';
    }
}

function deleteHostel(hostelId, hostelName) {
    if (confirm(`Are you sure you want to delete "${hostelName}"?\n\nThis will also remove all student assignments to this hostel.`)) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `
            <input type="hidden" name="action" value="delete_hostel">
            <input type="hidden" name="hostel_id" value="${hostelId}">
        `;
        document.body.appendChild(form);
        form.submit();
    }
}

function endAssignment(assignmentId, studentName) {
    if (confirm(`End boarding assignment for ${studentName}?`)) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `
            <input type="hidden" name="action" value="end_assignment">
            <input type="hidden" name="assignment_id" value="${assignmentId}">
        `;
        document.body.appendChild(form);
        form.submit();
    }
}

// Close modal when clicking outside
window.onclick = function(event) {
    if (event.target.classList.contains('modal')) {
        event.target.classList.remove('show');
        event.target.style.display = 'none';
    }
}
</script>

<?php include 'includes/footer.php'; ?>
