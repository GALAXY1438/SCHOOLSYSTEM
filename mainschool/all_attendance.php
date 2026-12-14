<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('parent');

$db = (new Database())->connect();

// Get parent information
$stmt = $db->prepare("SELECT id FROM parents WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$parent = $stmt->fetch();

if (!$parent) {
    die("Parent record not found");
}

// Get all children
$stmt = $db->prepare("
    SELECT s.*, c.class_name
    FROM students s
    LEFT JOIN classes c ON s.class_id = c.id
    JOIN student_parents sp ON s.id = sp.student_id
    WHERE sp.parent_id = ? AND s.status = 'active'
");
$stmt->execute([$parent['id']]);
$children = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get selected student or default to first child
$selected_student_id = isset($_GET['student_id']) ? (int)$_GET['student_id'] : ($children[0]['id'] ?? 0);

// Get attendance records for selected student
$attendance_records = [];
if ($selected_student_id) {
    $stmt = $db->prepare("
        SELECT * FROM attendance
        WHERE student_id = ?
        ORDER BY attendance_date DESC
        LIMIT 50
    ");
    $stmt->execute([$selected_student_id]);
    $attendance_records = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get attendance statistics
    $stmt = $db->prepare("
        SELECT 
            COUNT(*) as total_days,
            SUM(CASE WHEN status = 'Present' THEN 1 ELSE 0 END) as present_days,
            SUM(CASE WHEN status = 'Absent' THEN 1 ELSE 0 END) as absent_days,
            SUM(CASE WHEN status = 'Late' THEN 1 ELSE 0 END) as late_days
        FROM attendance
        WHERE student_id = ?
    ");
    $stmt->execute([$selected_student_id]);
    $stats = $stmt->fetch(PDO::FETCH_ASSOC);
}

$page_title = "Attendance Records";
$page_subtitle = "View your children's attendance history";
include 'includes/parent_material_header.php';
?>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: 'Segoe UI', 'Segoe UI Variable', system-ui, -apple-system, BlinkMacSystemFont, 'Inter', Roboto, 'Helvetica Neue', Arial, sans-serif;
    background: #f5f5f5;
    padding-bottom: 70px;
}

.attendance-container {
    padding: 24px;
    max-width: 1200px;
    margin: 0 auto;
}

.back-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 8px 16px;
    background: white;
    border: none;
    border-radius: 4px;
    text-decoration: none;
    color: #5f6368;
    font-size: 14px;
    font-weight: 500;
    margin-bottom: 24px;
    box-shadow: 0 1px 2px rgba(0,0,0,0.1);
}

.back-btn:hover {
    background: #f8f9fa;
}

.student-selector {
    background: white;
    padding: 20px;
    border-radius: 8px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.12);
    margin-bottom: 24px;
}

.student-selector label {
    display: block;
    font-weight: 500;
    margin-bottom: 8px;
    color: #202124;
}

.student-selector select {
    width: 100%;
    padding: 12px;
    border: 1px solid #dadce0;
    border-radius: 4px;
    font-size: 14px;
    background: white;
}

.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 16px;
    margin-bottom: 24px;
}

.stat-card {
    background: white;
    padding: 20px;
    border-radius: 8px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.12);
    text-align: center;
}

.stat-value {
    font-size: 32px;
    font-weight: 500;
    margin-bottom: 4px;
}

.stat-value.present { color: #4caf50; }
.stat-value.absent { color: #f44336; }
.stat-value.late { color: #ff9800; }
.stat-value.rate { color: #2196f3; }

.stat-label {
    font-size: 13px;
    color: #5f6368;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.attendance-list {
    background: white;
    border-radius: 8px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.12);
    overflow: hidden;
}

.attendance-header {
    background: linear-gradient(135deg, #ff6f00 0%, #ff9800 100%);
    color: white;
    padding: 20px 24px;
}

.attendance-header h2 {
    font-size: 18px;
    font-weight: 500;
}

.attendance-item {
    display: flex;
    align-items: center;
    gap: 16px;
    padding: 16px 24px;
    border-bottom: 1px solid #f0f0f0;
    transition: background 0.2s;
}

.attendance-item:hover {
    background: #fafafa;
}

.attendance-item:last-child {
    border-bottom: none;
}

.attendance-icon {
    width: 48px;
    height: 48px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.attendance-icon.present {
    background: #e8f5e9;
    color: #2e7d32;
}

.attendance-icon.absent {
    background: #ffebee;
    color: #c62828;
}

.attendance-icon.late {
    background: #fff3e0;
    color: #e65100;
}

.attendance-icon.excused {
    background: #e3f2fd;
    color: #1565c0;
}

.attendance-details {
    flex: 1;
}

.attendance-date {
    font-size: 14px;
    font-weight: 500;
    color: #202124;
    margin-bottom: 4px;
}

.attendance-status {
    font-size: 13px;
    color: #5f6368;
}

.no-records {
    text-align: center;
    padding: 60px 24px;
    color: #5f6368;
}

.no-records .material-icons {
    font-size: 64px;
    color: #dadce0;
    margin-bottom: 16px;
}

/* Mobile Bottom Navigation */
.mobile-bottom-nav {
    display: none;
    position: fixed;
    bottom: 0;
    left: 0;
    right: 0;
    background: white;
    box-shadow: 0 -2px 8px rgba(0,0,0,0.1);
    z-index: 1000;
}

.mobile-nav-items {
    display: flex;
    justify-content: space-around;
    padding: 8px 0;
}

.mobile-nav-item {
    flex: 1;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 4px;
    padding: 8px;
    text-decoration: none;
    color: #5f6368;
    font-size: 12px;
}

.mobile-nav-item.active {
    color: #ff9800;
}

.mobile-nav-item .material-icons {
    font-size: 24px;
}

@media (max-width: 768px) {
    .attendance-container {
        padding: 16px;
    }
    
    .stats-grid {
        grid-template-columns: repeat(2, 1fr);
    }
    
    .attendance-item {
        padding: 12px 16px;
    }
    
    .mobile-bottom-nav {
        display: block;
    }
}
</style>

<div class="attendance-container">
    <a href="parent_dashboard.php" class="back-btn">
        <span class="material-icons">arrow_back</span>
        Back to Dashboard
    </a>
    
    <?php if (!empty($children)): ?>
        <div class="student-selector">
            <label>Select Student</label>
            <select onchange="window.location.href='all_attendance.php?student_id=' + this.value">
                <?php foreach ($children as $child): ?>
                    <option value="<?php echo $child['id']; ?>" <?php echo $child['id'] == $selected_student_id ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($child['first_name'] . ' ' . $child['last_name'] . ' - ' . $child['class_name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        
        <?php if (isset($stats)): ?>
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-value present"><?php echo $stats['present_days']; ?></div>
                    <div class="stat-label">Present Days</div>
                </div>
                <div class="stat-card">
                    <div class="stat-value absent"><?php echo $stats['absent_days']; ?></div>
                    <div class="stat-label">Absent Days</div>
                </div>
                <div class="stat-card">
                    <div class="stat-value late"><?php echo $stats['late_days']; ?></div>
                    <div class="stat-label">Late Days</div>
                </div>
                <div class="stat-card">
                    <div class="stat-value rate">
                        <?php echo $stats['total_days'] > 0 ? round(($stats['present_days'] / $stats['total_days']) * 100, 1) : 0; ?>%
                    </div>
                    <div class="stat-label">Attendance Rate</div>
                </div>
            </div>
        <?php endif; ?>
        
        <div class="attendance-list">
            <div class="attendance-header">
                <h2>Attendance History</h2>
            </div>
            
            <?php if (empty($attendance_records)): ?>
                <div class="no-records">
                    <span class="material-icons">event_busy</span>
                    <h3>No Attendance Records</h3>
                    <p>Attendance records will appear here once they are recorded.</p>
                </div>
            <?php else: ?>
                <?php foreach ($attendance_records as $record): ?>
                    <div class="attendance-item">
                        <div class="attendance-icon <?php echo strtolower($record['status']); ?>">
                            <span class="material-icons">
                                <?php
                                $icons = [
                                    'Present' => 'check_circle',
                                    'Absent' => 'cancel',
                                    'Late' => 'schedule',
                                    'Excused' => 'info'
                                ];
                                echo $icons[$record['status']] ?? 'help';
                                ?>
                            </span>
                        </div>
                        <div class="attendance-details">
                            <div class="attendance-date">
                                <?php echo date('l, F j, Y', strtotime($record['attendance_date'])); ?>
                            </div>
                            <div class="attendance-status">
                                Status: <strong><?php echo htmlspecialchars($record['status']); ?></strong>
                                <?php if (!empty($record['remarks'])): ?>
                                    - <?php echo htmlspecialchars($record['remarks']); ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="attendance-list">
            <div class="no-records">
                <span class="material-icons">family_restroom</span>
                <h3>No Children Found</h3>
                <p>Please contact the school to link your children to your account.</p>
            </div>
        </div>
    <?php endif; ?>
</div>

<!-- Mobile Bottom Navigation -->
<div class="mobile-bottom-nav">
    <div class="mobile-nav-items">
        <a href="parent_dashboard.php" class="mobile-nav-item">
            <span class="material-icons">home</span>
            <span>Home</span>
        </a>
        <a href="parent_view_results.php?student_id=<?php echo $selected_student_id; ?>" class="mobile-nav-item">
            <span class="material-icons">assessment</span>
            <span>Results</span>
        </a>
        <a href="all_attendance.php" class="mobile-nav-item active">
            <span class="material-icons">how_to_reg</span>
            <span>Attendance</span>
        </a>
        <a href="fee_statements.php" class="mobile-nav-item">
            <span class="material-icons">receipt</span>
            <span>Fees</span>
        </a>
        <a href="profile.php" class="mobile-nav-item">
            <span class="material-icons">person</span>
            <span>Profile</span>
        </a>
    </div>
</div>

<?php include 'includes/parent_bottom_nav.php'; ?>

</body>
</html>
