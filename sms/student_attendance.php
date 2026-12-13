<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$student_id = $_GET['id'] ?? '';

if (empty($student_id)) {
    header('Location: students.php');
    exit;
}

// Get student details
$stmt = $db->prepare("
    SELECT s.*, c.class_name, c.grade_level, c.stream_name
    FROM students s
    LEFT JOIN classes c ON s.class_id = c.id
    WHERE s.id = ?
");
$stmt->execute([$student_id]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    header('Location: students.php');
    exit;
}

// Get attendance records
$stmt = $db->prepare("
    SELECT 
        attendance_date,
        status,
        remarks,
        marked_by
    FROM attendance
    WHERE student_id = ?
    ORDER BY attendance_date DESC
    LIMIT 100
");
$stmt->execute([$student_id]);
$attendance_records = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate statistics
$total_days = count($attendance_records);
$present_count = 0;
$absent_count = 0;
$late_count = 0;
$excused_count = 0;

foreach ($attendance_records as $record) {
    switch ($record['status']) {
        case 'present':
            $present_count++;
            break;
        case 'absent':
            $absent_count++;
            break;
        case 'late':
            $late_count++;
            break;
        case 'excused':
            $excused_count++;
            break;
    }
}

$attendance_rate = $total_days > 0 ? round(($present_count / $total_days) * 100, 1) : 0;

$page_title = "Attendance Records - " . $student['first_name'] . ' ' . $student['last_name'];
include 'includes/header.php';
?>

<style>
body {
    background: #f5f5f5;
    font-family: 'Roboto', sans-serif;
}

.attendance-container {
    width: 100%;
    padding: 0;
}

.back-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 10px 20px;
    background: white;
    border: none;
    border-radius: 4px;
    text-decoration: none;
    color: #5f6368;
    font-size: 14px;
    font-weight: 500;
    margin: 16px 24px;
    transition: all 0.2s;
    box-shadow: 0 1px 3px rgba(0,0,0,0.12);
}

.back-btn:hover {
    background: #f8f9fa;
    color: #1976d2;
    box-shadow: 0 2px 8px rgba(0,0,0,0.15);
}

.student-header {
    background: linear-gradient(135deg, #1976d2 0%, #1565c0 100%);
    padding: 48px 24px;
    color: white;
    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
}

.student-name {
    font-size: 32px;
    font-weight: 500;
    margin: 0 0 8px 0;
}

.student-info {
    font-size: 18px;
    opacity: 0.9;
}

.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 16px;
    margin: 24px;
}

.stat-card {
    background: white;
    padding: 24px;
    border-radius: 8px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    border-left: 4px solid #1976d2;
}

.stat-card.present { border-left-color: #4caf50; }
.stat-card.absent { border-left-color: #f44336; }
.stat-card.late { border-left-color: #ff9800; }
.stat-card.rate { border-left-color: #1976d2; }

.stat-label {
    font-size: 12px;
    color: #5f6368;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    margin-bottom: 8px;
    display: flex;
    align-items: center;
    gap: 6px;
}

.stat-value {
    font-size: 32px;
    font-weight: 500;
    color: #202124;
}

.content-section {
    background: white;
    margin: 0 24px 24px 24px;
    padding: 24px;
    border-radius: 8px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

.section-title {
    font-size: 20px;
    font-weight: 500;
    color: #1976d2;
    margin: 0 0 20px 0;
    display: flex;
    align-items: center;
    gap: 8px;
    padding-bottom: 12px;
    border-bottom: 2px solid #e3f2fd;
}

.material-table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 16px;
}

.material-table th {
    background: #f8f9fa;
    color: #5f6368;
    font-weight: 500;
    font-size: 12px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    padding: 12px;
    text-align: left;
    border-bottom: 2px solid #e0e0e0;
}

.material-table td {
    padding: 12px;
    border-bottom: 1px solid #f0f0f0;
    color: #202124;
}

.material-table tr:hover {
    background: #f8f9fa;
}

.status-badge {
    padding: 4px 12px;
    border-radius: 12px;
    font-size: 12px;
    font-weight: 500;
    display: inline-block;
}

.status-present { background: #4caf50; color: white; }
.status-absent { background: #f44336; color: white; }
.status-late { background: #ff9800; color: white; }
.status-excused { background: #2196f3; color: white; }

.empty-state {
    text-align: center;
    padding: 60px 20px;
    color: #5f6368;
}

.empty-state .material-icons {
    font-size: 80px;
    color: #dadce0;
    margin-bottom: 16px;
}

/* Compact monochrome layout */
.back-btn {
    height: 30px !important;
    padding: 0 12px !important;
    margin: 0 0 12px !important;
    background: transparent !important;
    border: 1px solid var(--mono-border-strong) !important;
    border-radius: 6px !important;
    color: var(--mono-text) !important;
    font-size: 12px !important;
    font-weight: 500 !important;
    box-shadow: none !important;
}
.back-btn:hover {
    background: var(--mono-hover) !important;
    color: var(--mono-text) !important;
    box-shadow: none !important;
}
.back-btn .material-icons { font-size: 16px !important; }
.student-header { padding: 16px 18px !important; }
.stats-grid {
    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)) !important;
    gap: 10px !important;
    margin: 14px 0 !important;
}
.stat-card {
    padding: 12px 14px !important;
    border-radius: 10px !important;
    border: 1px solid var(--mono-border) !important;
    border-left-width: 1px !important;
    background: var(--mono-surface) !important;
    box-shadow: none !important;
}
.stat-label {
    font-size: 9.5px !important;
    letter-spacing: .5px !important;
    color: var(--mono-muted) !important;
    margin-bottom: 6px !important;
}
.stat-label .material-icons { font-size: 14px !important; color: var(--mono-muted) !important; }
.stat-value { font-size: 20px !important; font-weight: 600 !important; color: var(--mono-text) !important; }
.content-section {
    margin: 0 0 14px !important;
    padding: 14px 16px !important;
    border: 1px solid var(--mono-border) !important;
    border-radius: 10px !important;
    box-shadow: none !important;
    background: var(--mono-surface) !important;
}
.content-section .section-title { margin-bottom: 10px !important; padding-bottom: 8px !important; }
.material-table { margin-top: 0 !important; }
.material-table th {
    background: var(--mono-surface-2) !important;
    color: var(--mono-muted) !important;
    font-size: 10.5px !important;
    font-weight: 600 !important;
    padding: 8px 10px !important;
    border-bottom: 1px solid var(--mono-border) !important;
}
.material-table td {
    padding: 8px 10px !important;
    font-size: 12.5px !important;
    color: var(--mono-text) !important;
    border-bottom: 1px solid var(--mono-border) !important;
}
.material-table tr:hover { background: var(--mono-hover) !important; }
.status-badge {
    padding: 2px 9px !important;
    border-radius: 999px !important;
    font-size: 10px !important;
    font-weight: 600 !important;
    text-transform: uppercase !important;
    letter-spacing: .3px !important;
    background: var(--mono-surface-2) !important;
    color: var(--mono-text) !important;
    border: 1px solid var(--mono-border) !important;
}
.status-present, .status-absent, .status-late, .status-excused {
    background: var(--mono-surface-2) !important;
    color: var(--mono-text) !important;
    border: 1px solid var(--mono-border) !important;
}
.status-present { border-color: var(--mono-border-strong) !important; }
.empty-state { padding: 32px 16px !important; }
.empty-state .material-icons { font-size: 40px !important; color: var(--mono-muted) !important; margin-bottom: 8px !important; }
</style>

<div class="attendance-container">
    <a href="students.php" class="back-btn">
        <span class="material-icons">arrow_back</span>
        Back to Students
    </a>
    
    <div class="student-header">
        <h1 class="student-name"><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></h1>
        <p class="student-info">
            <?php echo htmlspecialchars($student['admission_number']); ?> | 
            <?php echo htmlspecialchars($student['class_name'] ?? 'No Class'); ?>
        </p>
    </div>
    
    <!-- Statistics -->
    <div class="stats-grid">
        <div class="stat-card rate">
            <div class="stat-label">
                <span class="material-icons" style="font-size: 16px;">trending_up</span>
                Attendance Rate
            </div>
            <div class="stat-value"><?php echo $attendance_rate; ?>%</div>
        </div>
        
        <div class="stat-card present">
            <div class="stat-label">
                <span class="material-icons" style="font-size: 16px;">check_circle</span>
                Present
            </div>
            <div class="stat-value"><?php echo $present_count; ?></div>
        </div>
        
        <div class="stat-card absent">
            <div class="stat-label">
                <span class="material-icons" style="font-size: 16px;">cancel</span>
                Absent
            </div>
            <div class="stat-value"><?php echo $absent_count; ?></div>
        </div>
        
        <div class="stat-card late">
            <div class="stat-label">
                <span class="material-icons" style="font-size: 16px;">schedule</span>
                Late
            </div>
            <div class="stat-value"><?php echo $late_count; ?></div>
        </div>
    </div>
    
    <!-- Attendance Records -->
    <div class="content-section">
        <h2 class="section-title">
            <span class="material-icons">how_to_reg</span>
            Attendance History (Last 100 Days)
        </h2>
        
        <?php if (empty($attendance_records)): ?>
        <div class="empty-state">
            <span class="material-icons">event_busy</span>
            <p>No attendance records found</p>
        </div>
        <?php else: ?>
        <table class="material-table">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Day</th>
                    <th>Status</th>
                    <th>Remarks</th>
                    <th>Recorded</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($attendance_records as $record): ?>
                <tr>
                    <td><?php echo date('M d, Y', strtotime($record['attendance_date'])); ?></td>
                    <td><?php echo date('l', strtotime($record['attendance_date'])); ?></td>
                    <td>
                        <span class="status-badge status-<?php echo $record['status']; ?>">
                            <?php echo ucfirst($record['status']); ?>
                        </span>
                    </td>
                    <td><?php echo htmlspecialchars($record['remarks'] ?? '-'); ?></td>
                    <td><?php echo date('M d, Y', strtotime($record['attendance_date'])); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
