<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

// Central guard: this page is in the "always allowed" staff list.
requireLogin();

$db = (new Database())->connect();

$total_students = 0;
$total_classes = 0;
$today_records = 0;
$total_records = 0;
$today_present = 0;

try {
    $total_students = (int)$db->query("SELECT COUNT(*) FROM students WHERE status = 'active'")->fetchColumn();
} catch (Throwable $e) {
}
try {
    $total_classes = (int)$db->query("SELECT COUNT(*) FROM classes")->fetchColumn();
} catch (Throwable $e) {
}
try {
    $stmt = $db->prepare("SELECT COUNT(*) FROM attendance WHERE attendance_date = ?");
    $stmt->execute([date('Y-m-d')]);
    $today_records = (int)$stmt->fetchColumn();
} catch (Throwable $e) {
}
try {
    $stmt = $db->prepare("SELECT COUNT(*) FROM attendance WHERE attendance_date = ? AND LOWER(status) IN ('present', 'late')");
    $stmt->execute([date('Y-m-d')]);
    $today_present = (int)$stmt->fetchColumn();
} catch (Throwable $e) {
}
try {
    $total_records = (int)$db->query("SELECT COUNT(*) FROM attendance")->fetchColumn();
} catch (Throwable $e) {
}

// Recent attendance records.
$recent_attendance = [];
try {
    $recent_attendance = $db->query("
        SELECT a.attendance_date, a.status,
               s.first_name, s.last_name, s.admission_number
        FROM attendance a
        JOIN students s ON a.student_id = s.id
        ORDER BY a.attendance_date DESC, a.id DESC
        LIMIT 6
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
}

// Quick links, gated by the same permission each page enforces.
$quick_links = [];
if (userHasPermission('students.view')) {
    $quick_links[] = ['students.php', 'groups', 'Students', 'Student directory'];
}
if (userHasPermission('hr.view_attendance')) {
    $quick_links[] = ['student_attendance.php', 'how_to_reg', 'Student Attendance', 'Attendance records'];
}

$page_title = "Security Dashboard";
include 'includes/header.php';
?>

<style>
.dash-wrap { padding: 20px 22px; display: flex; flex-direction: column; gap: 16px; }
.dash-head h2 { margin: 0; font-size: 20px; font-weight: 600; color: var(--mono-text); }
.dash-head p { margin: 3px 0 0; font-size: 12.5px; color: var(--mono-muted); }
.dash-note { font-size: 11.5px; color: var(--mono-muted); border: 1px dashed var(--mono-border); border-radius: 8px; padding: 9px 12px; display: flex; align-items: center; gap: 8px; }
.dash-note .material-icons { font-size: 16px; }
.dash-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; }
.stat-card { background: var(--mono-surface); border: 1px solid var(--mono-border); border-radius: 10px; padding: 14px 16px; display: flex; align-items: center; gap: 12px; }
.stat-icon { width: 40px; height: 40px; border-radius: 10px; background: var(--mono-surface-2); display: flex; align-items: center; justify-content: center; flex: 0 0 auto; }
.stat-icon .material-icons { font-size: 20px; color: var(--mono-text); }
.stat-meta { display: flex; flex-direction: column; min-width: 0; }
.stat-meta b { font-size: 19px; font-weight: 700; color: var(--mono-text); line-height: 1.15; }
.stat-meta span { font-size: 10.5px; text-transform: uppercase; letter-spacing: .06em; color: var(--mono-muted); }
.dash-card { background: var(--mono-surface); border: 1px solid var(--mono-border); border-radius: 10px; overflow: hidden; }
.dash-card-header { padding: 12px 14px; border-bottom: 1px solid var(--mono-border); display: flex; align-items: center; justify-content: space-between; gap: 10px; }
.dash-card-header h3 { margin: 0; font-size: 14px; font-weight: 600; color: var(--mono-text); }
.dash-body { padding: 14px; }
.dash-links { display: grid; grid-template-columns: repeat(auto-fill, minmax(210px, 1fr)); gap: 10px; }
.dash-link { display: flex; align-items: center; gap: 10px; border: 1px solid var(--mono-border); border-radius: 8px; padding: 12px; text-decoration: none; color: var(--mono-text); transition: background .15s ease, border-color .15s ease; }
.dash-link:hover { background: var(--mono-hover); border-color: var(--mono-border-strong); }
.dash-link-icon { width: 32px; height: 32px; border-radius: 8px; background: var(--mono-surface-2); display: flex; align-items: center; justify-content: center; flex: 0 0 auto; }
.dash-link b { display: block; font-size: 13px; font-weight: 600; }
.dash-link span.sub { display: block; font-size: 11.5px; color: var(--mono-muted); }
.dash-empty { text-align: center; padding: 22px; font-size: 12.5px; color: var(--mono-muted); }
table.mini { width: 100%; border-collapse: collapse; font-size: 12.5px; }
table.mini th, table.mini td { text-align: left; padding: 8px 10px; border-bottom: 1px solid var(--mono-border); }
table.mini th { font-size: 10px; text-transform: uppercase; letter-spacing: .05em; color: var(--mono-muted); font-weight: 600; }
</style>

<div class="dash-wrap">
    <div class="dash-head">
        <h2>Security Dashboard</h2>
        <p>Signed in as <?php echo htmlspecialchars($_SESSION['full_name'] ?? 'User'); ?></p>
    </div>

    <div class="dash-note">
        <span class="material-icons">visibility</span>
        <span>Read-only access: you can view students and attendance, but cannot edit records.</span>
    </div>

    <div class="dash-stats">
        <div class="stat-card">
            <div class="stat-icon"><span class="material-icons">groups</span></div>
            <div class="stat-meta"><b><?php echo number_format($total_students); ?></b><span>Active students</span></div>
        </div>
        <div class="stat-card">
            <div class="stat-icon"><span class="material-icons">school</span></div>
            <div class="stat-meta"><b><?php echo number_format($total_classes); ?></b><span>Classes</span></div>
        </div>
        <div class="stat-card">
            <div class="stat-icon"><span class="material-icons">how_to_reg</span></div>
            <div class="stat-meta"><b><?php echo number_format($today_present); ?></b><span>Present today</span></div>
        </div>
        <div class="stat-card">
            <div class="stat-icon"><span class="material-icons">event_available</span></div>
            <div class="stat-meta"><b><?php echo number_format($today_records); ?></b><span>Marked today</span></div>
        </div>
        <div class="stat-card">
            <div class="stat-icon"><span class="material-icons">history</span></div>
            <div class="stat-meta"><b><?php echo number_format($total_records); ?></b><span>Total attendance records</span></div>
        </div>
    </div>

    <div class="dash-card">
        <div class="dash-card-header"><h3>Recent attendance</h3></div>
        <div class="dash-body">
            <?php if (empty($recent_attendance)): ?>
                <div class="dash-empty">No attendance records yet.</div>
            <?php else: ?>
                <div style="overflow-x:auto;">
                    <table class="mini">
                        <thead>
                            <tr><th>Date</th><th>Student</th><th>Admission No</th><th>Status</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recent_attendance as $a): ?>
                            <tr>
                                <td><?php echo htmlspecialchars(date('d/m/Y', strtotime((string)$a['attendance_date']))); ?></td>
                                <td><?php echo htmlspecialchars(trim(($a['first_name'] ?? '') . ' ' . ($a['last_name'] ?? ''))); ?></td>
                                <td><?php echo htmlspecialchars((string)($a['admission_number'] ?? '-')); ?></td>
                                <td><?php echo htmlspecialchars((string)($a['status'] ?? '-')); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="dash-card">
        <div class="dash-card-header"><h3>Quick access</h3></div>
        <div class="dash-body">
            <?php if (empty($quick_links)): ?>
                <div class="dash-empty">No modules are enabled for your role yet.</div>
            <?php else: ?>
                <div class="dash-links">
                    <?php foreach ($quick_links as $link): ?>
                    <a href="<?php echo htmlspecialchars($link[0], ENT_QUOTES, 'UTF-8'); ?>" class="dash-link">
                        <div class="dash-link-icon"><span class="material-icons"><?php echo $link[1]; ?></span></div>
                        <div><b><?php echo htmlspecialchars($link[2], ENT_QUOTES, 'UTF-8'); ?></b><span class="sub"><?php echo htmlspecialchars($link[3], ENT_QUOTES, 'UTF-8'); ?></span></div>
                    </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
