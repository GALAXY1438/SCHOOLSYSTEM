<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';
require_once 'includes/departments_core.php';

// Central guard: this page is in the "always allowed" staff list.
requireLogin();

$db = (new Database())->connect();
departments_ensure($db);

$total_staff = 0;
$total_teachers = 0;
$total_parents = 0;
$total_users = 0;
$departments = [];

try {
    $total_staff = (int)$db->query("SELECT COUNT(*) FROM staff")->fetchColumn();
} catch (Throwable $e) {
}
try {
    $total_teachers = (int)$db->query("SELECT COUNT(*) FROM users WHERE role = 'teacher'")->fetchColumn();
} catch (Throwable $e) {
}
try {
    $total_parents = (int)$db->query("SELECT COUNT(*) FROM users WHERE role = 'parent'")->fetchColumn();
} catch (Throwable $e) {
}
try {
    $total_users = (int)$db->query("SELECT COUNT(*) FROM users")->fetchColumn();
} catch (Throwable $e) {
}
try {
    // Prefer the HR-managed department list, falling back to staff records.
    $master = departments_all($db);
    if ($master) {
        foreach (array_slice($master, 0, 8) as $row) {
            $departments[] = ['dept' => $row['name'], 'c' => (int)$row['staff_count']];
        }
    } else {
        $departments = $db->query("
            SELECT COALESCE(NULLIF(department, ''), 'Unassigned') AS dept, COUNT(*) AS c
            FROM staff
            GROUP BY COALESCE(NULLIF(department, ''), 'Unassigned')
            ORDER BY COUNT(*) DESC
            LIMIT 8
        ")->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Throwable $e) {
}

// Recent staff members.
$recent_staff = [];
try {
    $recent_staff = $db->query("
        SELECT u.full_name, u.email, s.staff_id, s.department, s.position
        FROM staff s
        JOIN users u ON s.user_id = u.id
        ORDER BY s.id DESC
        LIMIT 6
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
}

// Quick links, gated by the same permission each page enforces.
$quick_links = [];
if (userHasPermission('hr.view_staff')) {
    $quick_links[] = ['staff.php', 'badge', 'Staff', 'All staff members'];
    $quick_links[] = ['teachers.php', 'people', 'Teachers', 'Teaching staff'];
    $quick_links[] = ['teacher_analytics.php', 'analytics', 'Teacher Analytics', 'Performance overview'];
}
if (userHasPermission('hr.view_attendance')) {
    $quick_links[] = ['student_attendance.php', 'how_to_reg', 'Student Attendance', 'Attendance records'];
}
if (userHasPermission('hr.departments')) {
    $quick_links[] = ['departments.php', 'account_tree', 'Departments', 'Add / edit departments'];
}

$page_title = "HR Dashboard";
include 'includes/header.php';
?>

<style>
.dash-wrap { padding: 20px 22px; display: flex; flex-direction: column; gap: 16px; }
.dash-head h2 { margin: 0; font-size: 20px; font-weight: 600; color: var(--mono-text); }
.dash-head p { margin: 3px 0 0; font-size: 12.5px; color: var(--mono-muted); }
.dash-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; }
.stat-card { background: var(--mono-surface); border: 1px solid var(--mono-border); border-radius: 10px; padding: 14px 16px; display: flex; align-items: center; gap: 12px; }
.stat-icon { width: 40px; height: 40px; border-radius: 10px; background: var(--mono-surface-2); display: flex; align-items: center; justify-content: center; flex: 0 0 auto; }
.stat-icon .mi { font-size: 20px; color: var(--mono-text); }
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
.dept-row { display: flex; align-items: center; gap: 10px; padding: 8px 0; border-bottom: 1px solid var(--mono-border); }
.dept-row:last-child { border-bottom: 0; }
.dept-row .name { font-size: 13px; color: var(--mono-text); }
.dept-row .count { margin-left: auto; font-size: 11px; text-transform: uppercase; letter-spacing: .05em; color: var(--mono-text-2); border: 1px solid var(--mono-border); border-radius: 999px; padding: 3px 9px; }
</style>

<div class="dash-wrap">
    <div class="dash-head">
        <h2>HR Dashboard</h2>
        <p>Signed in as <?php echo htmlspecialchars($_SESSION['full_name'] ?? 'User'); ?></p>
    </div>

    <div class="dash-stats">
        <div class="stat-card">
            <div class="stat-icon"><span class="mi mi-badge"></span></div>
            <div class="stat-meta"><b><?php echo number_format($total_staff); ?></b><span>Staff members</span></div>
        </div>
        <div class="stat-card">
            <div class="stat-icon"><span class="mi mi-people"></span></div>
            <div class="stat-meta"><b><?php echo number_format($total_teachers); ?></b><span>Teachers</span></div>
        </div>
        <div class="stat-card">
            <div class="stat-icon"><span class="mi mi-family_restroom"></span></div>
            <div class="stat-meta"><b><?php echo number_format($total_parents); ?></b><span>Parents</span></div>
        </div>
        <div class="stat-card">
            <div class="stat-icon"><span class="mi mi-manage_accounts"></span></div>
            <div class="stat-meta"><b><?php echo number_format($total_users); ?></b><span>Total accounts</span></div>
        </div>
    </div>

    <div class="dash-card">
        <div class="dash-card-header">
            <h3>Departments</h3>
            <?php if (userHasPermission('hr.departments')): ?>
            <a href="departments.php" style="font-size:12px; font-weight:600; color:var(--mono-text); text-decoration:none; border:1px solid var(--mono-border); border-radius:6px; padding:5px 10px;">Manage</a>
            <?php endif; ?>
        </div>
        <div class="dash-body">
            <?php if (empty($departments)): ?>
                <div class="dash-empty">No staff records yet.</div>
            <?php else: ?>
                <?php foreach ($departments as $dept): ?>
                <div class="dept-row">
                    <span class="mi mi-business" style="font-size:16px;"></span>
                    <span class="name"><?php echo htmlspecialchars((string)$dept['dept']); ?></span>
                    <span class="count"><?php echo (int)$dept['c']; ?></span>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <div class="dash-card">
        <div class="dash-card-header"><h3>Recent staff</h3></div>
        <div class="dash-body">
            <?php if (empty($recent_staff)): ?>
                <div class="dash-empty">No staff records yet.</div>
            <?php else: ?>
                <div style="overflow-x:auto;">
                    <table class="mini">
                        <thead>
                            <tr><th>Name</th><th>Staff ID</th><th>Department</th><th>Position</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recent_staff as $s): ?>
                            <tr>
                                <td><?php echo htmlspecialchars((string)$s['full_name']); ?></td>
                                <td><?php echo htmlspecialchars((string)($s['staff_id'] ?? '-')); ?></td>
                                <td><?php echo htmlspecialchars((string)($s['department'] ?? '-')); ?></td>
                                <td><?php echo htmlspecialchars((string)($s['position'] ?? '-')); ?></td>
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
                <div class="dash-empty">No HR modules are enabled for your role yet.</div>
            <?php else: ?>
                <div class="dash-links">
                    <?php foreach ($quick_links as $link): ?>
                    <a href="<?php echo htmlspecialchars($link[0], ENT_QUOTES, 'UTF-8'); ?>" class="dash-link">
                        <div class="dash-link-icon"><span class="mi <?php echo 'mi-' . ($link[1]); ?>"></span></div>
                        <div><b><?php echo htmlspecialchars($link[2], ENT_QUOTES, 'UTF-8'); ?></b><span class="sub"><?php echo htmlspecialchars($link[3], ENT_QUOTES, 'UTF-8'); ?></span></div>
                    </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
