<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('teacher');

$db = (new Database())->connect();

// Get teacher information
$stmt = $db->prepare("SELECT id FROM teachers WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$teacher = $stmt->fetch();

if (!$teacher) {
    die("Teacher record not found");
}

$message = '';
$message_type = '';

// Get filter parameters
$class_filter = isset($_GET['class_id']) ? (int)$_GET['class_id'] : 0;
$attendance_date = isset($_GET['date']) ? sanitize($_GET['date']) : date('Y-m-d');

// Handle attendance submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'mark_attendance') {
    $date = sanitize($_POST['attendance_date']);
    $class_id = (int)$_POST['class_id'];
    $attendance_data = $_POST['attendance'] ?? [];
    
    try {
        $db->beginTransaction();
        
        // Delete existing attendance for this date and class
        $stmt = $db->prepare("
            DELETE a FROM attendance a
            JOIN students s ON a.student_id = s.id
            WHERE DATE(a.attendance_date) = ? AND s.class_id = ?
        ");
        $stmt->execute([$date, $class_id]);
        
        // Insert new attendance records
        $stmt = $db->prepare("
            INSERT INTO attendance (student_id, attendance_date, status, marked_by)
            VALUES (?, ?, ?, ?)
        ");
        
        foreach ($attendance_data as $student_id => $status) {
            $stmt->execute([$student_id, $date, $status, $_SESSION['user_id']]);
        }
        
        $db->commit();
        $message = "Attendance marked successfully!";
        $message_type = 'success';
    } catch (Exception $e) {
        $db->rollBack();
        $message = "Error marking attendance: " . $e->getMessage();
        $message_type = 'error';
    }
}

// Get teacher's assigned classes
$stmt = $db->prepare("
    SELECT DISTINCT c.id, c.class_name, c.grade_level
    FROM teacher_subject_assignments tsa
    JOIN classes c ON tsa.class_id = c.id
    WHERE tsa.teacher_id = ? AND tsa.is_active = TRUE
    ORDER BY c.class_name
");
$stmt->execute([$teacher['id']]);
$teacher_classes = $stmt->fetchAll(PDO::FETCH_ASSOC);

// If no class selected, use first class
if ($class_filter == 0 && !empty($teacher_classes)) {
    $class_filter = $teacher_classes[0]['id'];
}

// Get students for selected class with their attendance status
$students = [];
if ($class_filter > 0) {
    $stmt = $db->prepare("
        SELECT 
            s.id,
            s.admission_number,
            s.first_name,
            s.last_name,
            s.gender,
            a.status as attendance_status
        FROM students s
        LEFT JOIN attendance a ON s.id = a.student_id AND DATE(a.attendance_date) = ?
        WHERE s.class_id = ? AND s.status = 'active'
        ORDER BY s.first_name, s.last_name
    ");
    $stmt->execute([$attendance_date, $class_filter]);
    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$page_title = "Mark Attendance";
$page_subtitle = "Record student attendance for your classes";
include 'includes/teacher_material_header.php';
?>

<style>
.attendance-container {
    padding: 24px;
    max-width: 1400px;
    margin: 0 auto;
}

.page-header {
    margin-bottom: 24px;
}

.page-header h1 {
    font-size: 28px;
    font-weight: 500;
    color: #202124;
    margin-bottom: 8px;
}

.page-subtitle {
    font-size: 14px;
    color: #5f6368;
}

.filters-card {
    background: white;
    border-radius: 8px;
    padding: 24px;
    margin-bottom: 24px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.12);
}

.filters-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 20px;
}

.filter-group {
    display: flex;
    flex-direction: column;
}

.filter-group label {
    font-size: 13px;
    font-weight: 500;
    color: #5f6368;
    margin-bottom: 8px;
}

.filter-control {
    padding: 10px 12px;
    border: 1px solid #dadce0;
    border-radius: 6px;
    font-size: 14px;
}

.filter-control:focus {
    outline: none;
    border-color: #2e7d32;
    box-shadow: 0 0 0 2px rgba(46, 125, 50, 0.1);
}

.btn-filter {
    background: linear-gradient(135deg, #2e7d32 0%, #4caf50 100%);
    color: white;
    border: none;
    padding: 10px 24px;
    border-radius: 6px;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    display: flex;
    align-items: center;
    gap: 8px;
    align-self: flex-end;
}

.btn-filter:hover {
    transform: translateY(-1px);
    box-shadow: 0 4px 8px rgba(46, 125, 50, 0.3);
}

.attendance-card {
    background: white;
    border-radius: 8px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.12);
    overflow: hidden;
}

.card-header {
    padding: 20px 24px;
    background: linear-gradient(135deg, #2e7d32 0%, #4caf50 100%);
    color: white;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.card-header h2 {
    font-size: 18px;
    font-weight: 500;
}

.date-display {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 14px;
}

.attendance-table {
    width: 100%;
    border-collapse: collapse;
}

.table-wrapper {
    width: 100%;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
}

.attendance-table thead {
    background: #f8f9fa;
}

.attendance-table th {
    padding: 12px 16px;
    text-align: left;
    font-size: 13px;
    font-weight: 600;
    color: #202124;
    border-bottom: 2px solid #e0e0e0;
}

.attendance-table td {
    padding: 16px;
    border-bottom: 1px solid #e0e0e0;
}

.student-info {
    display: flex;
    align-items: center;
    gap: 12px;
}

.student-avatar {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    background: linear-gradient(135deg, #2e7d32 0%, #4caf50 100%);
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-weight: 600;
    font-size: 14px;
}

.student-name {
    font-weight: 500;
    color: #202124;
}

.student-admission {
    font-size: 12px;
    color: #5f6368;
}

.status-buttons {
    display: flex;
    gap: 8px;
}

.status-btn {
    padding: 8px 16px;
    border: 2px solid #dadce0;
    border-radius: 6px;
    background: white;
    cursor: pointer;
    font-size: 13px;
    font-weight: 500;
    transition: all 0.2s;
    display: flex;
    align-items: center;
    gap: 6px;
}

.status-btn input[type="radio"] {
    display: none;
}

.status-btn:hover {
    border-color: #2e7d32;
}

.status-btn.present {
    border-color: #4caf50;
    background: #e8f5e9;
    color: #2e7d32;
}

.status-btn.absent {
    border-color: #f44336;
    background: #ffebee;
    color: #c62828;
}

.status-btn.late {
    border-color: #ff9800;
    background: #fff3e0;
    color: #e65100;
}

.status-btn .material-icons {
    font-size: 18px;
}

.form-actions {
    padding: 20px 24px;
    background: #f8f9fa;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.btn-submit {
    background: linear-gradient(135deg, #2e7d32 0%, #4caf50 100%);
    color: white;
    border: none;
    padding: 12px 32px;
    border-radius: 6px;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    display: flex;
    align-items: center;
    gap: 8px;
}

.btn-submit:hover {
    transform: translateY(-1px);
    box-shadow: 0 4px 8px rgba(46, 125, 50, 0.3);
}

.quick-actions {
    display: flex;
    gap: 12px;
}

.btn-quick {
    padding: 8px 16px;
    border: 1px solid #dadce0;
    border-radius: 6px;
    background: white;
    cursor: pointer;
    font-size: 13px;
    font-weight: 500;
    transition: all 0.2s;
}

.btn-quick:hover {
    background: #f8f9fa;
}

.alert {
    padding: 12px 16px;
    border-radius: 6px;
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

.empty-state {
    text-align: center;
    padding: 60px 20px;
    color: #5f6368;
}

.empty-state .material-icons {
    font-size: 64px;
    color: #dadce0;
    margin-bottom: 16px;
}

.summary-stats {
    display: flex;
    gap: 16px;
    font-size: 14px;
    color: #5f6368;
}

.stat-item {
    display: flex;
    align-items: center;
    gap: 6px;
}

.stat-item .material-icons {
    font-size: 18px;
}

/* Mobile Responsive */
@media (max-width: 768px) {
    .attendance-container {
        padding: 12px;
        max-width: 100%;
        overflow-x: hidden;
    }
    
    .filters-grid {
        grid-template-columns: 1fr;
        gap: 16px;
    }
    
    .filters-card {
        padding: 16px;
    }
    
    .card-header {
        padding: 16px;
        flex-direction: column;
        gap: 8px;
        align-items: flex-start;
    }
    
    .attendance-card {
        margin: 0 -12px;
        border-radius: 0;
    }
    
    .table-wrapper {
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
        width: 100%;
    }
    
    .attendance-table {
        min-width: 100%;
        display: block;
        overflow-x: auto;
    }
    
    .attendance-table thead,
    .attendance-table tbody,
    .attendance-table tr {
        display: table;
        width: 100%;
        table-layout: fixed;
    }
    
    .attendance-table th,
    .attendance-table td {
        padding: 12px 8px;
        font-size: 13px;
    }
    
    .status-buttons {
        flex-direction: column;
        gap: 6px;
    }
    
    .status-btn {
        padding: 10px 12px;
        width: 100%;
        justify-content: center;
    }
    
    .form-actions {
        flex-direction: column;
        gap: 12px;
        padding: 16px;
    }
    
    .quick-actions {
        width: 100%;
        flex-direction: column;
    }
    
    .btn-quick {
        width: 100%;
    }
    
    .btn-submit {
        width: 100%;
        justify-content: center;
    }
}
</style>

<div class="container">
<div class="attendance-container">
    <?php if ($message): ?>
    <div class="alert alert-<?php echo $message_type; ?>">
        <span class="material-icons"><?php echo $message_type === 'success' ? 'check_circle' : 'error'; ?></span>
        <span><?php echo htmlspecialchars($message); ?></span>
    </div>
    <?php endif; ?>
    
    <div class="page-header">
        <h1>Mark Attendance</h1>
        <p class="page-subtitle">Record student attendance for your classes</p>
    </div>
    
    <form method="GET" class="filters-card">
        <div class="filters-grid">
            <div class="filter-group">
                <label>Select Class</label>
                <select name="class_id" class="filter-control" required>
                    <?php foreach ($teacher_classes as $class): ?>
                    <option value="<?php echo $class['id']; ?>" <?php echo $class_filter == $class['id'] ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($class['class_name']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="filter-group">
                <label>Date</label>
                <input type="date" name="date" class="filter-control" value="<?php echo $attendance_date; ?>" max="<?php echo date('Y-m-d'); ?>" required>
            </div>
            
            <button type="submit" class="btn-filter">
                <span class="material-icons">search</span>
                Load Students
            </button>
        </div>
    </form>
    
    <?php if (empty($students)): ?>
    <div class="attendance-card">
        <div class="empty-state">
            <span class="material-icons">groups</span>
            <h3>No Students Found</h3>
            <p>Select a class to mark attendance</p>
        </div>
    </div>
    <?php else: ?>
    <form method="POST" id="attendanceForm">
        <input type="hidden" name="action" value="mark_attendance">
        <input type="hidden" name="attendance_date" value="<?php echo $attendance_date; ?>">
        <input type="hidden" name="class_id" value="<?php echo $class_filter; ?>">
        
        <div class="attendance-card">
            <div class="card-header">
                <h2>Students (<?php echo count($students); ?>)</h2>
                <div class="date-display">
                    <span class="material-icons">event</span>
                    <span><?php echo date('l, F j, Y', strtotime($attendance_date)); ?></span>
                </div>
            </div>
            
            <div class="table-wrapper">
            <table class="attendance-table">
                <thead>
                    <tr>
                        <th>Student</th>
                        <th>Admission No.</th>
                        <th>Gender</th>
                        <th>Attendance Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($students as $student): 
                        $initials = strtoupper(substr($student['first_name'], 0, 1) . substr($student['last_name'], 0, 1));
                        $current_status = $student['attendance_status'] ?? 'present';
                    ?>
                    <tr>
                        <td>
                            <div class="student-info">
                                <div class="student-avatar"><?php echo $initials; ?></div>
                                <div>
                                    <div class="student-name"><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></div>
                                </div>
                            </div>
                        </td>
                        <td class="student-admission"><?php echo htmlspecialchars($student['admission_number']); ?></td>
                        <td><?php echo htmlspecialchars($student['gender']); ?></td>
                        <td>
                            <div class="status-buttons">
                                <label class="status-btn <?php echo $current_status === 'present' ? 'present' : ''; ?>" onclick="selectStatus(this, <?php echo $student['id']; ?>, 'present')">
                                    <input type="radio" name="attendance[<?php echo $student['id']; ?>]" value="present" <?php echo $current_status === 'present' ? 'checked' : ''; ?>>
                                    <span class="material-icons">check_circle</span>
                                    Present
                                </label>
                                <label class="status-btn <?php echo $current_status === 'absent' ? 'absent' : ''; ?>" onclick="selectStatus(this, <?php echo $student['id']; ?>, 'absent')">
                                    <input type="radio" name="attendance[<?php echo $student['id']; ?>]" value="absent" <?php echo $current_status === 'absent' ? 'checked' : ''; ?>>
                                    <span class="material-icons">cancel</span>
                                    Absent
                                </label>
                                <label class="status-btn <?php echo $current_status === 'late' ? 'late' : ''; ?>" onclick="selectStatus(this, <?php echo $student['id']; ?>, 'late')">
                                    <input type="radio" name="attendance[<?php echo $student['id']; ?>]" value="late" <?php echo $current_status === 'late' ? 'checked' : ''; ?>>
                                    <span class="material-icons">schedule</span>
                                    Late
                                </label>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            </div>
            
            <div class="form-actions">
                <div class="quick-actions">
                    <button type="button" class="btn-quick" onclick="markAll('present')">Mark All Present</button>
                    <button type="button" class="btn-quick" onclick="markAll('absent')">Mark All Absent</button>
                </div>
                
                <button type="submit" class="btn-submit">
                    <span class="material-icons">save</span>
                    Save Attendance
                </button>
            </div>
        </div>
    </form>
    <?php endif; ?>
</div>
</div>

<script>
function selectStatus(element, studentId, status) {
    // Remove all status classes from this row's buttons
    const row = element.closest('tr');
    const buttons = row.querySelectorAll('.status-btn');
    buttons.forEach(btn => {
        btn.classList.remove('present', 'absent', 'late');
    });
    
    // Add the selected status class
    element.classList.add(status);
}

function markAll(status) {
    const buttons = document.querySelectorAll('.status-btn');
    buttons.forEach(btn => {
        btn.classList.remove('present', 'absent', 'late');
    });
    
    const radios = document.querySelectorAll(`input[value="${status}"]`);
    radios.forEach(radio => {
        radio.checked = true;
        radio.closest('.status-btn').classList.add(status);
    });
}
</script>

<?php include 'includes/teacher_bottom_nav.php'; ?>
<?php include 'includes/footer.php'; ?>
