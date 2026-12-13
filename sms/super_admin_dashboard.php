<?php
session_start();
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

// Check if user is logged in and is super admin
requireLogin();
requireRole('super_admin');

// Check activation status - MUST BE BEFORE ANY OUTPUT
require_once 'includes/activation_check.php';

$db = (new Database())->connect();

// Check subscription status
$stmt = $db->query("SELECT * FROM school_settings WHERE id = 1");
$school_settings = $stmt->fetch(PDO::FETCH_ASSOC);

$subscription_expiry = $school_settings['subscription_expiry'] ?? null;
$subscription_active = $school_settings['subscription_active'] ?? 0;
$is_expired = false;
$days_remaining = 0;

if ($subscription_expiry) {
    $expiry_date = new DateTime($subscription_expiry);
    $today = new DateTime();
    $interval = $today->diff($expiry_date);
    $days_remaining = $interval->days;
    
    if ($today > $expiry_date) {
        $is_expired = true;
        $days_remaining = -$days_remaining;
    }
}

// Get dashboard statistics
$stats = [];

// Total users
$stmt = $db->query("SELECT COUNT(*) as count FROM users WHERE status = 'active'");
$stats['total_users'] = $stmt->fetch()['count'];

// Total teachers
$stmt = $db->query("SELECT COUNT(*) as count FROM users WHERE role = 'teacher' AND status = 'active'");
$stats['total_teachers'] = $stmt->fetch()['count'];

// Total students
$stmt = $db->query("SELECT COUNT(*) as count FROM students WHERE status = 'active'");
$stats['total_students'] = $stmt->fetch()['count'];

// Total parents
$stmt = $db->query("SELECT COUNT(*) as count FROM users WHERE role = 'parent' AND status = 'active'");
$stats['total_parents'] = $stmt->fetch()['count'];

// Total classes
$stmt = $db->query("SELECT COUNT(*) as count FROM classes");
$stats['total_classes'] = $stmt->fetch()['count'];

// Get School SMS Balance
require_once 'includes/sms_credit_functions.php';
$school_sms_balance = getSchoolSMSBalance($db);

// Get SMS API settings and balance
$stmt = $db->prepare("SELECT * FROM api_settings WHERE api_type = 'sms' LIMIT 1");
$stmt->execute();
$sms_settings = $stmt->fetch(PDO::FETCH_ASSOC);
$sms_mode = (($sms_settings['sms_mode'] ?? 'system') === 'own') ? 'own' : 'system';

// Get SMS balance from API if configured
$sms_balance = null;
if ($sms_mode === 'own') {
    $own_key = $_SESSION['own_sms_api_key'] ?? '';
    if ($own_key === '') {
        $own_key = (string)($sms_settings['own_api_key'] ?? '');
    }
    if ($own_key !== '') {
        try {
            require_once 'includes/sms_helper.php';
            $sms = new BlessedTextsSMS(
                $own_key,
                $sms_settings['own_sender_id'] ?? ($sms_settings['sender_id'] ?? ''),
                !empty($sms_settings['own_api_url']) ? $sms_settings['own_api_url'] : null
            );
            $balance_result = $sms->getBalance();
            if (!empty($balance_result['success'])) {
                $sms_balance = $balance_result['balance'];
            }
        } catch (Exception $e) {
            $sms_balance = null;
        }
    }
} elseif ($sms_settings && !empty($sms_settings['api_key'])) {
    try {
        require_once 'includes/sms_helper.php';
        $sms = new BlessedTextsSMS($sms_settings['api_key'], $sms_settings['sender_id']);
        $balance_result = $sms->getBalance();
        if ($balance_result['success']) {
            $sms_balance = $balance_result['balance'];
        }
    } catch (Exception $e) {
        // Silently fail if balance check fails
        $sms_balance = null;
    }
}

// Recent activities (last 10 security logs)
try {
    $stmt = $db->query("SELECT * FROM security_logs ORDER BY created_at DESC LIMIT 10");
    $recent_activities = $stmt->fetchAll();
} catch (Exception $e) {
    $recent_activities = [];
}

// Get recent users
$recent_users_query = "SELECT u.*, 
                       CASE 
                           WHEN u.role = 'teacher' THEN t.teacher_id
                           WHEN u.role = 'parent' THEN p.national_id
                           ELSE u.username
                       END as identifier
                       FROM users u 
                       LEFT JOIN teachers t ON u.id = t.user_id 
                       LEFT JOIN parents p ON u.id = p.user_id 
                       WHERE u.status = 'active' 
                       ORDER BY u.created_at DESC 
                       LIMIT 10";
$recent_users = $db->query($recent_users_query)->fetchAll(PDO::FETCH_ASSOC);

// Get data for graphs
// Users by role over time (last 6 months)
$months_data = [];
for ($i = 5; $i >= 0; $i--) {
    $month = date('Y-m', strtotime("-$i months"));
    $stmt = $db->prepare("SELECT 
        COUNT(CASE WHEN role = 'super_admin' THEN 1 END) as admins,
        COUNT(CASE WHEN role = 'teacher' THEN 1 END) as teachers,
        COUNT(CASE WHEN role = 'parent' THEN 1 END) as parents
        FROM users 
        WHERE DATE_FORMAT(created_at, '%Y-%m') <= ?");
    $stmt->execute([$month]);
    $data = $stmt->fetch();
    $months_data[] = [
        'month' => date('M Y', strtotime($month . '-01')),
        'admins' => $data['admins'],
        'teachers' => $data['teachers'],
        'parents' => $data['parents']
    ];
}

// User registrations per month (last 6 months)
$registration_data = [];
for ($i = 5; $i >= 0; $i--) {
    $month = date('Y-m', strtotime("-$i months"));
    $stmt = $db->prepare("SELECT COUNT(*) as count FROM users WHERE DATE_FORMAT(created_at, '%Y-%m') = ?");
    $stmt->execute([$month]);
    $count = $stmt->fetch()['count'];
    $registration_data[] = [
        'month' => date('M Y', strtotime($month . '-01')),
        'count' => $count
    ];
}

// Students enrollment per month (last 6 months)
$student_enrollment_data = [];
for ($i = 5; $i >= 0; $i--) {
    $month = date('Y-m', strtotime("-$i months"));
    $stmt = $db->prepare("SELECT COUNT(*) as count FROM students WHERE DATE_FORMAT(admission_date, '%Y-%m') = ?");
    $stmt->execute([$month]);
    $count = $stmt->fetch()['count'];
    $student_enrollment_data[] = [
        'month' => date('M Y', strtotime($month . '-01')),
        'count' => $count
    ];
}

// Status distribution
$stmt = $db->query("SELECT status, COUNT(*) as count FROM users GROUP BY status");
$status_data = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Students by class
$stmt = $db->query("SELECT c.class_name, COUNT(s.id) as count 
    FROM classes c 
    LEFT JOIN students s ON c.id = s.class_id 
    GROUP BY c.id, c.class_name 
    ORDER BY c.class_name");
$students_by_class = $stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = "Super Admin Dashboard";

// Include header with navigation
include 'includes/header.php';
?>

<style>
/* Dashboard specific styles */
.stats-grid {
    display: grid;
    grid-template-columns: repeat(5, 1fr);
    gap: 16px;
    margin-bottom: 24px;
}

@media (max-width: 1200px) {
    .stats-grid {
        grid-template-columns: repeat(3, 1fr);
    }
}

@media (max-width: 768px) {
    .stats-grid {
        grid-template-columns: repeat(2, 1fr);
        gap: 12px;
    }
}

.stat-card {
    background: var(--bg-card);
    border-radius: 8px;
    padding: 20px;
    box-shadow: var(--shadow-card);
    transition: box-shadow 0.3s, background 0.25s;
    border: 1px solid var(--border-color);
}

.stat-card:hover {
    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
}

.stat-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    margin-bottom: 16px;
}

.stat-icon {
    width: 44px;
    height: 44px;
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: var(--bg-active-nav);
    color: var(--color-primary);
    flex-shrink: 0;
}

.stat-icon.primary,
.stat-icon.success,
.stat-icon.warning,
.stat-icon.error {
    background: var(--bg-active-nav);
    color: var(--color-primary);
}

.stat-icon .material-icons {
    font-size: 22px;
}

.stat-content h3 {
    font-size: 11px;
    font-weight: 500;
    color: var(--text-muted);
    margin: 0 0 8px 0;
    text-transform: uppercase;
    letter-spacing: 0.8px;
}

.stat-value {
    font-size: 32px;
    font-weight: 400;
    color: var(--text-primary);
    margin: 0 0 4px 0;
}

.stat-change {
    font-size: 12px;
    font-weight: 500;
    display: flex;
    align-items: center;
    gap: 4px;
    color: var(--color-primary);
}

.stat-change .material-icons {
    font-size: 16px;
}

/* Quick Actions */
.actions-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 16px;
    margin-bottom: 24px;
}

.action-card {
    background: var(--bg-card);
    border-radius: 8px;
    padding: 18px 20px;
    box-shadow: var(--shadow-card);
    border: 1px solid var(--border-color);
    text-decoration: none;
    color: inherit;
    transition: all 0.2s;
    display: flex;
    align-items: center;
    gap: 16px;
}

.action-card:hover {
    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
    transform: translateY(-1px);
    border-color: var(--color-primary);
}

.action-icon {
    width: 38px;
    height: 38px;
    border-radius: 8px;
    background: var(--bg-active-nav);
    color: var(--color-primary);
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.action-content h4 {
    font-size: 14px;
    font-weight: 500;
    color: var(--text-primary);
    margin: 0 0 4px 0;
}

.action-content p {
    font-size: 12px;
    color: var(--text-secondary);
    margin: 0;
}

/* Table Card */
.table-card {
    background: var(--bg-card);
    border-radius: 8px;
    padding: 20px;
    box-shadow: var(--shadow-card);
    border: 1px solid var(--border-color);
    margin-bottom: 24px;
}

.table-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
    padding-bottom: 16px;
    border-bottom: 1px solid var(--border-color);
}

.table-header h3 {
    font-size: 16px;
    font-weight: 500;
    color: var(--text-primary);
    margin: 0 0 4px 0;
}

.table-header p {
    font-size: 14px;
    color: var(--text-secondary);
    margin: 0;
}

.material-table {
    width: 100%;
    border-collapse: collapse;
}

.material-table thead {
    background: var(--bg-hover);
}

.material-table th {
    padding: 12px 16px;
    text-align: left;
    font-size: 12px;
    font-weight: 500;
    color: var(--text-muted);
    text-transform: uppercase;
    letter-spacing: 0.5px;
    border-bottom: 1px solid var(--border-color);
}

.material-table td {
    padding: 16px;
    border-bottom: 1px solid var(--border-light);
    font-size: 14px;
    color: var(--text-primary);
}

.material-table tbody tr:hover {
    background: var(--bg-hover);
}

.user-info-cell {
    display: flex;
    align-items: center;
    gap: 12px;
}

.user-avatar-table {
    width: 36px;
    height: 36px;
    border-radius: 8px;
    background: var(--color-primary);
    display: flex;
    align-items: center;
    justify-content: center;
    color: #ffffff;
    font-weight: 500;
    font-size: 14px;
    flex-shrink: 0;
}

.status-chip {
    padding: 4px 12px;
    border-radius: 16px;
    font-size: 12px;
    font-weight: 500;
}

.status-chip.active {
    background: var(--bg-active-nav);
    color: var(--color-primary);
}

.status-chip.inactive {
    background: #ffebee;
    color: #c62828;
}

.role-chip {
    padding: 4px 8px;
    border-radius: 4px;
    font-size: 11px;
    font-weight: 500;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    background: var(--bg-active-nav);
    color: var(--color-primary);
}

.role-chip.super_admin,
.role-chip.teacher,
.role-chip.parent {
    background: var(--bg-active-nav);
    color: var(--color-primary);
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

/* Charts Grid */
.charts-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(450px, 1fr));
    gap: 20px;
    margin-bottom: 24px;
}

.chart-card {
    background: var(--bg-card);
    padding: 20px;
    border-radius: 8px;
    box-shadow: var(--shadow-card);
    border: 1px solid var(--border-color);
    height: 300px;
}

.chart-card.full-width {
    grid-column: 1 / -1;
    height: 280px;
}

.chart-title {
    font-size: 14px;
    font-weight: 500;
    margin-bottom: 12px;
    color: var(--text-primary);
}

.chart-card canvas {
    max-height: 240px;
}

/* Mobile Responsive */
@media (max-width: 768px) {
    .actions-grid {
        grid-template-columns: 1fr;
        gap: 12px;
    }
    
    .table-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 12px;
    }
    
    .charts-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 480px) {
    .stats-grid {
        grid-template-columns: 1fr;
    }
    
    .stat-value {
        font-size: 24px;
    }
}

/* ===== Compact dashboard summary ===== */
.sa-dash {
    font-family: 'Roboto', 'Segoe UI', Arial, sans-serif;
    font-size: 13px;
    line-height: 1.5;
    color: var(--mono-text, #0f0f0f);
}

.sa-topbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    flex-wrap: wrap;
    margin-bottom: 16px;
}

.sa-page-title {
    margin: 0;
    font-size: 18px;
    font-weight: 600;
    letter-spacing: -0.2px;
    color: var(--mono-text, #0f0f0f);
}

.sa-page-sub {
    margin: 2px 0 0;
    font-size: 13px;
    color: var(--mono-muted, #7c7c7c);
}

.sa-topbar-actions {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}

.sa-chip {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 7px 12px;
    font-family: inherit;
    font-size: 12px;
    font-weight: 500;
    line-height: 1;
    color: var(--mono-text, #0f0f0f);
    background: var(--mono-surface, #ffffff);
    border: 1px solid var(--mono-border, #dedede);
    border-radius: 6px;
    cursor: pointer;
    text-decoration: none;
    transition: background 0.15s, border-color 0.15s;
}

.sa-chip:hover {
    background: var(--mono-hover, #ededed);
    border-color: var(--mono-border-strong, #111111);
}

.sa-chip .material-icons {
    font-size: 16px;
}

.sa-stats {
    display: grid;
    grid-template-columns: repeat(5, minmax(0, 1fr));
    gap: 10px;
    margin-bottom: 16px;
}

.sa-stat {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 12px 14px;
    background: var(--mono-surface, #ffffff);
    border: 1px solid var(--mono-border, #dedede);
    border-radius: 8px;
}

.sa-stat > .material-icons {
    font-size: 20px;
    color: var(--mono-muted, #7c7c7c);
}

.sa-stat-body {
    display: flex;
    flex-direction: column;
    line-height: 1.2;
    min-width: 0;
}

.sa-stat-label {
    font-size: 11px;
    font-weight: 500;
    letter-spacing: 0.6px;
    text-transform: uppercase;
    color: var(--mono-muted, #7c7c7c);
}

.sa-stat-value {
    font-size: 22px;
    font-weight: 600;
    color: var(--mono-text, #0f0f0f);
}

.sa-section-label {
    margin: 0 0 8px;
    font-size: 12px;
    font-weight: 600;
    letter-spacing: 0.6px;
    text-transform: uppercase;
    color: var(--mono-muted, #7c7c7c);
}

.sa-actions {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
    gap: 8px;
    margin-bottom: 16px;
}

.sa-action {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 10px 12px;
    background: var(--mono-surface, #ffffff);
    border: 1px solid var(--mono-border, #dedede);
    border-radius: 8px;
    color: var(--mono-text, #0f0f0f);
    font-size: 13px;
    font-weight: 500;
    text-decoration: none;
    transition: background 0.15s, border-color 0.15s;
}

.sa-action:hover {
    background: var(--mono-hover, #ededed);
    border-color: var(--mono-border-strong, #111111);
}

.sa-action .material-icons {
    font-size: 18px;
    color: var(--mono-text-2, #4a4a4a);
}

/* System control center */
.sa-control-status {
    display: flex;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
    padding: 12px 14px;
    background: var(--mono-surface, #ffffff);
    border: 1px solid var(--mono-border, #dedede);
    border-radius: 8px;
    margin-bottom: 16px;
}

.sa-control-item {
    display: flex;
    align-items: center;
    gap: 9px;
    padding-right: 12px;
    border-right: 1px solid var(--mono-border, #dedede);
}

.sa-control-item:last-of-type {
    border-right: 0;
}

.sa-control-item > .material-icons {
    font-size: 20px;
    color: var(--mono-muted, #7c7c7c);
}

.sa-control-body {
    display: flex;
    flex-direction: column;
    line-height: 1.2;
}

.sa-control-label {
    font-size: 10.5px;
    font-weight: 600;
    letter-spacing: 0.5px;
    text-transform: uppercase;
    color: var(--mono-muted, #7c7c7c);
}

.sa-control-value {
    font-size: 13px;
    font-weight: 600;
    color: var(--mono-text, #0f0f0f);
}

.sa-control-status .sa-chip {
    margin-left: auto;
}

.sa-control-group {
    margin-bottom: 16px;
}

.sa-analytics {
    background: var(--mono-surface, #ffffff);
    border: 1px solid var(--mono-border, #dedede);
    border-radius: 10px;
    overflow: hidden;
    margin-bottom: 24px;
}

.sa-analytics-head {
    width: 100%;
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 12px 16px;
    background: none;
    border: 0;
    color: var(--mono-text, #0f0f0f);
    font-family: inherit;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    text-align: left;
}

.sa-analytics-head:hover {
    background: var(--mono-hover, #ededed);
}

.sa-analytics-head > .material-icons:first-child {
    font-size: 18px;
    color: var(--mono-muted, #7c7c7c);
}

.sa-analytics-hint {
    margin-left: auto;
    font-size: 12px;
    font-weight: 500;
    color: var(--mono-muted, #7c7c7c);
}

.sa-chevron {
    font-size: 20px;
}

.sa-analytics.open .sa-chevron {
    transform: rotate(180deg);
}

.sa-analytics-body {
    max-height: 0;
    overflow: hidden;
    padding: 0 16px;
    border-top: 1px solid transparent;
}

.sa-analytics.open .sa-analytics-body {
    max-height: 2400px;
    padding: 16px;
    border-top-color: var(--mono-border, #dedede);
}

.sa-analytics-body .charts-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px;
    margin-bottom: 0;
}

.sa-analytics-body .chart-card {
    height: 260px;
    padding: 14px;
}

.sa-analytics-body .chart-card.full-width {
    height: 240px;
}

.sa-analytics-body .chart-card canvas {
    max-height: 200px;
}

.sa-analytics-body .chart-title {
    font-size: 13px;
    font-weight: 600;
    margin-bottom: 10px;
}

@media (max-width: 1100px) {
    .sa-stats {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }

    .sa-analytics-body .charts-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 700px) {
    .sa-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .sa-actions {
        grid-template-columns: 1fr;
    }
}
</style>

<!-- Daily Backup Check (runs silently once per day) -->
<?php
require_once 'daily_backup_check.php';

?>

<div class="sa-dash">
<div class="sa-topbar">
    <div>
<style>
.sub-dialog { width: 100%; max-width: 420px; max-height: 90vh; overflow-y: auto; background: var(--mono-surface, #fff); border: 1px solid var(--mono-border, #dedede); border-radius: 10px; box-shadow: var(--mono-shadow, 0 18px 40px rgba(0,0,0,.18)); }
.sub-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 8px; padding: 12px 14px; border-bottom: 1px solid var(--mono-border, #dedede); }
.sub-head h3 { margin: 0; font-size: 14px; font-weight: 600; color: var(--mono-text, #111); }
.sub-head p { margin: 3px 0 0; font-size: 11.5px; color: var(--mono-muted, #7c7c7c); }
.sub-close { display: flex; align-items: center; justify-content: center; width: 28px; height: 28px; padding: 0; background: none; border: none; border-radius: 6px; color: var(--mono-text-2, #4a4a4a); cursor: pointer; }
.sub-close:hover { background: var(--mono-hover, #ededed); }
.sub-close .material-icons { font-size: 18px; }
.sub-body { padding: 14px; }
.sub-summary { display: grid; grid-template-columns: 1fr 1fr; gap: 8px 12px; padding: 10px 12px; margin-bottom: 12px; background: var(--mono-surface-2, #f7f7f7); border: 1px solid var(--mono-border, #dedede); border-radius: 8px; }
.sub-lbl { font-size: 10px; font-weight: 600; letter-spacing: .5px; text-transform: uppercase; color: var(--mono-muted, #7c7c7c); }
.sub-val { margin-top: 2px; font-size: 12.5px; font-weight: 600; color: var(--mono-text, #111); }
.sub-field { margin-bottom: 10px; }
.sub-field label { display: block; margin-bottom: 5px; font-size: 10.5px; font-weight: 600; letter-spacing: .5px; text-transform: uppercase; color: var(--mono-muted, #7c7c7c); }
.sub-input { width: 100%; height: 34px; padding: 0 10px; box-sizing: border-box; font-family: inherit; font-size: 12.5px; color: var(--mono-text, #111); background: var(--mono-surface-2, #f7f7f7); border: 1px solid var(--mono-border, #dedede); border-radius: 6px; }
.sub-input:focus { outline: none; border-color: var(--mono-border-strong, #111); box-shadow: 0 0 0 2px var(--mono-ring, rgba(0,0,0,.08)); }
.sub-btn { display: flex; align-items: center; justify-content: center; gap: 6px; width: 100%; height: 32px; padding: 0 12px; font-family: inherit; font-size: 12px; font-weight: 500; color: var(--mono-text, #111); background: transparent; border: 1px solid var(--mono-border-strong, #111); border-radius: 6px; cursor: pointer; text-decoration: none; }
.sub-btn .material-icons { font-size: 16px; }
.sub-btn:hover { background: var(--mono-hover, #ededed); }
.sub-btn + .sub-btn { margin-top: 8px; }
.sub-btn-primary { background: var(--mono-solid, #111); border-color: var(--mono-solid, #111); color: var(--mono-on-solid, #fff); }
.sub-btn-primary:hover { background: var(--mono-solid, #111); color: var(--mono-on-solid, #fff); opacity: .9; }
.sub-btn.is-copied { background: var(--mono-solid, #111); color: var(--mono-on-solid, #fff); }
.sub-or { margin: 10px 0; text-align: center; font-size: 11px; color: var(--mono-muted, #7c7c7c); }
.sub-steps { margin: 0 0 12px; padding-left: 18px; font-size: 12px; line-height: 1.6; color: var(--mono-text-2, #4a4a4a); }
.sub-steps strong { color: var(--mono-text, #111); }
.sub-hint { margin: 8px 0 0; font-size: 11px; color: var(--mono-muted, #7c7c7c); }
.sub-actions { display: flex; gap: 8px; margin-top: 12px; }
.sub-actions .sub-btn { margin-top: 0; }
.sub-success { text-align: center; padding: 6px 0 2px; }
.sub-success > .material-icons { font-size: 28px; }
.sub-success h4 { margin: 8px 0 6px; font-size: 14px; font-weight: 600; }
.sub-success p { margin: 0 0 10px; font-size: 12px; color: var(--mono-muted, #7c7c7c); }
#subscriptionModal { display: none; position: fixed; inset: 0; z-index: 9999; align-items: center; justify-content: center; padding: 16px; background: rgba(0,0,0,.45); }
#expiryBlockerModal { display: flex; position: fixed; inset: 0; z-index: 10000; align-items: center; justify-content: center; padding: 16px; background: rgba(0,0,0,.55); }
.expiry-dialog { width: 100%; max-width: 360px; padding: 20px; text-align: center; background: var(--mono-surface, #fff); border: 1px solid var(--mono-border, #dedede); border-radius: 10px; box-shadow: var(--mono-shadow, 0 18px 40px rgba(0,0,0,.18)); }
.expiry-dialog .expiry-icon { font-size: 30px; }
.expiry-dialog h3 { margin: 8px 0 6px; font-size: 15px; font-weight: 600; color: var(--mono-text, #111); }
.expiry-dialog p { margin: 0 0 12px; font-size: 12px; color: var(--mono-muted, #7c7c7c); }
</style>

        <h2 class="sa-page-title">Dashboard overview</h2>
        <p class="sa-page-sub">Welcome back, <?php echo htmlspecialchars($_SESSION['full_name']); ?>. Here is a quick summary of your school.</p>
    </div>

    <div class="sa-topbar-actions">
        <!-- Install App Button (PWA) -->
        <button id="installButton" class="sa-chip" style="display: none;">
            <span class="material-icons">get_app</span>
            <span>Install App</span>
        </button>

        <!-- Activate Subscription Button -->
        <button onclick="openSubscriptionModal()" class="sa-chip">
            <span class="material-icons">card_membership</span>
            <span><?php echo $is_expired ? 'Renew Subscription' : 'Activate Subscription'; ?></span>
        </button>

        <!-- SMS Credits / Provider -->
        <a href="sms.php" class="sa-chip">
            <span class="material-icons">account_balance_wallet</span>
            <?php if ($sms_mode === 'own'): ?>
                <span><?php echo $sms_balance !== null ? 'SMS Balance: ' . htmlspecialchars((string)$sms_balance) : 'SMS: Own Provider'; ?></span>
            <?php else: ?>
                <span>SMS Credits: <?php echo number_format($school_sms_balance); ?></span>
            <?php endif; ?>
        </a>
    </div>
</div>

<!-- Summary -->
<section class="sa-stats" aria-label="School summary">
    <div class="sa-stat">
        <span class="material-icons">people</span>
        <div class="sa-stat-body">
            <span class="sa-stat-label">Users</span>
            <span class="sa-stat-value"><?php echo number_format($stats['total_users']); ?></span>
        </div>
    </div>
    <div class="sa-stat">
        <span class="material-icons">school</span>
        <div class="sa-stat-body">
            <span class="sa-stat-label">Teachers</span>
            <span class="sa-stat-value"><?php echo number_format($stats['total_teachers']); ?></span>
        </div>
    </div>
    <div class="sa-stat">
        <span class="material-icons">groups</span>
        <div class="sa-stat-body">
            <span class="sa-stat-label">Students</span>
            <span class="sa-stat-value"><?php echo number_format($stats['total_students']); ?></span>
        </div>
    </div>
    <div class="sa-stat">
        <span class="material-icons">family_restroom</span>
        <div class="sa-stat-body">
            <span class="sa-stat-label">Parents</span>
            <span class="sa-stat-value"><?php echo number_format($stats['total_parents']); ?></span>
        </div>
    </div>
    <div class="sa-stat">
        <span class="material-icons">class</span>
        <div class="sa-stat-body">
            <span class="sa-stat-label">Classes</span>
            <span class="sa-stat-value"><?php echo number_format($stats['total_classes']); ?></span>
        </div>
    </div>
</section>

<!-- Quick Actions -->
<p class="sa-section-label">Quick actions</p>
<nav class="sa-actions" aria-label="Quick actions">
    <a href="students.php" class="sa-action">
        <span class="material-icons">groups</span>
        <span>Students</span>
    </a>
    <a href="teachers.php" class="sa-action">
        <span class="material-icons">people</span>
        <span>Teachers</span>
    </a>
    <a href="classes.php" class="sa-action">
        <span class="material-icons">school</span>
        <span>Classes</span>
    </a>
    <a href="finance.php" class="sa-action">
        <span class="material-icons">account_balance_wallet</span>
        <span>Finance</span>
    </a>
    <a href="printouts.php" class="sa-action">
        <span class="material-icons">print</span>
        <span>Reports</span>
    </a>
    <a href="timetable.php" class="sa-action">
        <span class="material-icons">schedule</span>
        <span>Timetable</span>
    </a>
    <a href="settings.php?tab=payments" class="sa-action">
        <span class="material-icons">payment</span>
        <span>Payment Settings</span>
    </a>
    <a href="school_resources.php" class="sa-action">
        <span class="material-icons">library_books</span>
        <span>Resources</span>
    </a>
</nav>

<!-- System control center -->
<?php
$app_activated  = !empty($activation_status['is_activated']);
$app_active     = !empty($activation_status['is_active']);
$license_status = $subscription_active ? ($is_expired ? 'Expired' : 'Active') : 'Inactive';
?>
<p class="sa-section-label">System control</p>
<section class="sa-control-group" aria-label="App activation and license">
    <div class="sa-control-status">
        <div class="sa-control-item">
            <span class="material-icons"><?php echo $app_active ? 'verified' : 'gpp_maybe'; ?></span>
            <div class="sa-control-body">
                <span class="sa-control-label">App</span>
                <span class="sa-control-value"><?php echo $app_active ? 'Active' : ($app_activated ? 'Activated (subscription inactive)' : 'Not activated'); ?></span>
            </div>
        </div>
        <div class="sa-control-item">
            <span class="material-icons">card_membership</span>
            <div class="sa-control-body">
                <span class="sa-control-label">License</span>
                <span class="sa-control-value"><?php echo htmlspecialchars($license_status); ?></span>
            </div>
        </div>
        <?php if ($subscription_expiry): ?>
        <div class="sa-control-item">
            <span class="material-icons">event</span>
            <div class="sa-control-body">
                <span class="sa-control-label"><?php echo $is_expired ? 'Expired' : 'Expires'; ?></span>
                <span class="sa-control-value"><?php echo date('d M Y', strtotime($subscription_expiry)); ?></span>
            </div>
        </div>
        <?php endif; ?>
        <a href="activate_school.php" class="sa-chip">
            <span class="material-icons">vpn_key</span>
            <span><?php echo $app_activated ? 'Manage activation' : 'Activate app'; ?></span>
        </a>
    </div>
</section>

<section class="sa-control-group" aria-label="Messaging controls">
    <p class="sa-section-label">Messaging</p>
    <nav class="sa-actions">
        <a href="announcements.php" class="sa-action">
            <span class="material-icons">campaign</span>
            <span>Announcements</span>
        </a>
        <a href="sms.php" class="sa-action">
            <span class="material-icons">sms</span>
            <span>Send SMS</span>
        </a>
        <a href="send_message.php" class="sa-action">
            <span class="material-icons">forum</span>
            <span>Send Message</span>
        </a>
        <a href="email.php" class="sa-action">
            <span class="material-icons">email</span>
            <span>Email</span>
        </a>
        <a href="whatsapp.php" class="sa-action">
            <span class="material-icons">chat</span>
            <span>WhatsApp</span>
        </a>
        <a href="admin_notifications.php" class="sa-action">
            <span class="material-icons">notifications_active</span>
            <span>Notifications</span>
        </a>
    </nav>
</section>

<section class="sa-control-group" aria-label="App control">
    <p class="sa-section-label">App control</p>
    <nav class="sa-actions">
        <a href="app_config.php" class="sa-action">
            <span class="material-icons">phone_android</span>
            <span>App Config</span>
        </a>
        <a href="permissions.php" class="sa-action">
            <span class="material-icons">lock</span>
            <span>Permissions</span>
        </a>
        <a href="users.php" class="sa-action">
            <span class="material-icons">manage_accounts</span>
            <span>Users</span>
        </a>
        <a href="manage_credentials.php" class="sa-action">
            <span class="material-icons">vpn_key</span>
            <span>Login Credentials</span>
        </a>
        <a href="settings.php" class="sa-action">
            <span class="material-icons">settings</span>
            <span>System Settings</span>
        </a>
        <a href="settings.php#network" class="sa-action">
            <span class="material-icons">lan</span>
            <span>Network &amp; Hosting</span>
        </a>
        <a href="backup_settings.php" class="sa-action">
            <span class="material-icons">backup</span>
            <span>Backup</span>
        </a>
        <a href="check_system_status.php" class="sa-action">
            <span class="material-icons">monitor_heart</span>
            <span>System Status</span>
        </a>
        <a href="security_dashboard.php" class="sa-action">
            <span class="material-icons">security</span>
            <span>Security</span>
        </a>
    </nav>
</section>

<!-- Finance Management launcher — opens the finance workspace in a new window -->
<section class="fin-launch">
    <style>
    .fin-launch { display: flex; align-items: center; gap: 14px; flex-wrap: wrap; background: var(--mono-surface, #fff); border: 1px solid var(--mono-border, #dedede); border-radius: 12px; padding: 14px 16px; margin-bottom: 20px; }
    .fin-launch-icon { width: 42px; height: 42px; border-radius: 10px; background: var(--mono-surface-2, #f2f2f2); display: flex; align-items: center; justify-content: center; flex: 0 0 auto; }
    .fin-launch-icon .material-icons { font-size: 21px; color: var(--mono-text, #111); }
    .fin-launch-text { flex: 1 1 auto; min-width: 0; }
    .fin-launch-text h3 { margin: 0; font-size: 15px; font-weight: 600; color: var(--mono-text, #111); }
    .fin-launch-text p { margin: 2px 0 0; font-size: 12.5px; color: var(--mono-muted, #7c7c7c); }
    .fin-launch-btn { margin-left: auto; display: inline-flex; align-items: center; gap: 7px; padding: 9px 16px; border-radius: 8px; background: var(--mono-solid, #111); color: var(--mono-on-solid, #fff); font-size: 13px; font-weight: 500; text-decoration: none; white-space: nowrap; }
    .fin-launch-btn:hover { opacity: .88; }
    .fin-launch-btn .material-icons { font-size: 17px; }
    @media (max-width: 640px) { .fin-launch-btn { margin-left: 0; } }
    </style>
    <div class="fin-launch-icon"><span class="material-icons">account_balance</span></div>
    <div class="fin-launch-text">
        <h3>Finance Management</h3>
        <p>Fee structures, payments, accounts and reports — opens in a new window.</p>
    </div>
    <a class="fin-launch-btn" href="finance.php" target="_blank" rel="noopener">
        <span class="material-icons">open_in_new</span><span>Open Finance Management</span>
    </a>
</section>

<!-- Dashboard Analytics Graphs -->
<section class="sa-analytics" id="analyticsSection">
    <button type="button" class="sa-analytics-head" id="analyticsToggle" aria-expanded="false" aria-controls="analyticsBody">
        <span class="material-icons">insights</span>
        <span>Analytics &amp; charts</span>
        <span class="sa-analytics-hint" id="analyticsHint">Show</span>
        <span class="material-icons sa-chevron">expand_more</span>
    </button>

    <div class="sa-analytics-body" id="analyticsBody">
<div class="charts-grid">
    <!-- Pie Chart - Users by Role -->
    <div class="chart-card">
        <h3 class="chart-title">Users Distribution by Role</h3>
        <canvas id="rolesPieChart"></canvas>
    </div>
    
    <!-- Doughnut Chart - Status Distribution -->
    <div class="chart-card">
        <h3 class="chart-title">Users Status Distribution</h3>
        <canvas id="statusDoughnutChart"></canvas>
    </div>
    
    <!-- Bar Chart - Students by Class -->
    <div class="chart-card full-width">
        <h3 class="chart-title">Students Distribution by Class</h3>
        <canvas id="studentsBarChart"></canvas>
    </div>
    
    <!-- Line Chart - User Registrations -->
    <div class="chart-card full-width">
        <h3 class="chart-title">User Registrations Trend (Last 6 Months)</h3>
        <canvas id="registrationsLineChart"></canvas>
    </div>
    
    <!-- Area Chart - Student Enrollments -->
    <div class="chart-card full-width">
        <h3 class="chart-title">Student Enrollment Trend (Last 6 Months)</h3>
        <canvas id="enrollmentAreaChart"></canvas>
    </div>
    
    <!-- Stacked Bar Chart - Users Growth by Role -->
    <div class="chart-card full-width">
        <h3 class="chart-title">User Growth by Role (Last 6 Months)</h3>
        <canvas id="rolesStackedChart"></canvas>
    </div>
</div>
    </div>
</section>
</div>
<!-- /sa-dash -->

<script>
(function () {
    var section = document.getElementById('analyticsSection');
    var btn = document.getElementById('analyticsToggle');
    var hint = document.getElementById('analyticsHint');
    if (!section || !btn) { return; }

    function resizeCharts() {
        if (!window.Chart || !Chart.instances) { return; }
        Object.keys(Chart.instances).forEach(function (key) {
            var chart = Chart.instances[key];
            if (chart && typeof chart.resize === 'function') { chart.resize(); }
        });
    }

    function setOpen(open, persist) {
        section.classList.toggle('open', open);
        btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (hint) { hint.textContent = open ? 'Hide' : 'Show'; }
        if (open) {
            resizeCharts();
            setTimeout(resizeCharts, 50);
            setTimeout(resizeCharts, 300);
        }
        if (persist) {
            try { localStorage.setItem('sms_dash_charts_open', open ? '1' : '0'); } catch (e) {}
        }
    }

    var saved = null;
    try { saved = localStorage.getItem('sms_dash_charts_open'); } catch (e) {}
    setOpen(saved === '1', false);

    btn.addEventListener('click', function () {
        setOpen(!section.classList.contains('open'), true);
    });
})();
</script>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
// Prepare data for charts
const monthsData = <?php echo json_encode($months_data); ?>;
const registrationData = <?php echo json_encode($registration_data); ?>;
const studentEnrollmentData = <?php echo json_encode($student_enrollment_data); ?>;
const statusData = <?php echo json_encode($status_data); ?>;
const studentsByClass = <?php echo json_encode($students_by_class); ?>;

// Chart colors â€” 2 colors only: blue + green + a light grey for 3rd series
const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
const gridColor  = isDark ? 'rgba(255,255,255,0.07)' : 'rgba(0,0,0,0.06)';
const tickColor  = isDark ? '#9aa0a6' : '#5f6368';
const legendColor = isDark ? '#e8eaed' : '#202124';

const colors = {
    admin:     '#1976d2',
    teacher:   '#2e7d32',
    parent:    '#546e7a',
    student:   '#1976d2',
    active:    '#1976d2',
    inactive:  '#546e7a',
    suspended: '#b0bec5'
};

// Chart.js global defaults for dark mode compatibility
Chart.defaults.color = tickColor;
Chart.defaults.borderColor = gridColor;

// 1. Pie Chart - Users by Role
const rolesPieCtx = document.getElementById('rolesPieChart').getContext('2d');
new Chart(rolesPieCtx, {
    type: 'pie',
    data: {
        labels: ['Super Admins', 'Teachers', 'Parents'],
        datasets: [{
            data: [<?php echo $stats['total_users'] - $stats['total_teachers'] - $stats['total_parents']; ?>, <?php echo $stats['total_teachers']; ?>, <?php echo $stats['total_parents']; ?>],
            backgroundColor: [colors.admin, colors.teacher, colors.parent],
            borderWidth: 2,
            borderColor: '#fff'
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: {
                position: 'bottom',
                labels: {
                    padding: 10,
                    font: { size: 11 },
                    boxWidth: 12
                }
            },
            tooltip: {
                callbacks: {
                    label: function(context) {
                        const label = context.label || '';
                        const value = context.parsed || 0;
                        const total = context.dataset.data.reduce((a, b) => a + b, 0);
                        const percentage = total > 0 ? ((value / total) * 100).toFixed(1) : 0;
                        return label + ': ' + value + ' (' + percentage + '%)';
                    }
                }
            }
        }
    }
});

// 2. Doughnut Chart - Status Distribution
const statusDoughnutCtx = document.getElementById('statusDoughnutChart').getContext('2d');
const statusLabels = statusData.map(item => item.status.charAt(0).toUpperCase() + item.status.slice(1));
const statusCounts = statusData.map(item => item.count);
const statusColors = statusData.map(item => colors[item.status] || '#9e9e9e');

new Chart(statusDoughnutCtx, {
    type: 'doughnut',
    data: {
        labels: statusLabels,
        datasets: [{
            data: statusCounts,
            backgroundColor: statusColors,
            borderWidth: 2,
            borderColor: '#fff'
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: {
                position: 'bottom',
                labels: {
                    padding: 10,
                    font: { size: 11 },
                    boxWidth: 12
                }
            },
            tooltip: {
                callbacks: {
                    label: function(context) {
                        const label = context.label || '';
                        const value = context.parsed || 0;
                        const total = context.dataset.data.reduce((a, b) => a + b, 0);
                        const percentage = total > 0 ? ((value / total) * 100).toFixed(1) : 0;
                        return label + ': ' + value + ' (' + percentage + '%)';
                    }
                }
            }
        }
    }
});

// 3. Bar Chart - Students by Class
const studentsBarCtx = document.getElementById('studentsBarChart').getContext('2d');
new Chart(studentsBarCtx, {
    type: 'bar',
    data: {
        labels: studentsByClass.map(item => item.class_name),
        datasets: [{
            label: 'Number of Students',
            data: studentsByClass.map(item => item.count),
            backgroundColor: colors.student,
            borderRadius: 4
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        scales: {
            x: {
                grid: { display: false },
                ticks: { font: { size: 10 } }
            },
            y: {
                beginAtZero: true,
                ticks: { 
                    stepSize: 1,
                    font: { size: 10 }
                },
                grid: { color: gridColor }
            }
        },
        plugins: {
            legend: { display: false }
        }
    }
});

// 4. Line Chart - User Registrations
const registrationsLineCtx = document.getElementById('registrationsLineChart').getContext('2d');
new Chart(registrationsLineCtx, {
    type: 'line',
    data: {
        labels: registrationData.map(item => item.month),
        datasets: [{
            label: 'New Registrations',
            data: registrationData.map(item => item.count),
            borderColor: colors.admin,
            backgroundColor: 'rgba(25, 118, 210, 0.12)',
            borderWidth: 2,
            fill: true,
            tension: 0.4,
            pointRadius: 3,
            pointHoverRadius: 5,
            pointBackgroundColor: colors.admin,
            pointBorderColor: '#fff',
            pointBorderWidth: 2
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        scales: {
            x: {
                grid: { display: false },
                ticks: { font: { size: 10 } }
            },
            y: {
                beginAtZero: true,
                ticks: { 
                    stepSize: 1,
                    font: { size: 10 }
                },
                grid: { color: gridColor }
            }
        },
        plugins: {
            legend: { display: false },
            tooltip: {
                mode: 'index',
                intersect: false
            }
        }
    }
});

// 5. Area Chart - Student Enrollments
const enrollmentAreaCtx = document.getElementById('enrollmentAreaChart').getContext('2d');
new Chart(enrollmentAreaCtx, {
    type: 'line',
    data: {
        labels: studentEnrollmentData.map(item => item.month),
        datasets: [{
            label: 'New Enrollments',
            data: studentEnrollmentData.map(item => item.count),
            borderColor: colors.student,
            backgroundColor: 'rgba(25, 118, 210, 0.12)',
            borderWidth: 2,
            fill: true,
            tension: 0.4,
            pointRadius: 3,
            pointHoverRadius: 5,
            pointBackgroundColor: colors.student,
            pointBorderColor: '#fff',
            pointBorderWidth: 2
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        scales: {
            x: {
                grid: { display: false },
                ticks: { font: { size: 10 } }
            },
            y: {
                beginAtZero: true,
                ticks: { 
                    stepSize: 1,
                    font: { size: 10 }
                },
                grid: { color: gridColor }
            }
        },
        plugins: {
            legend: { display: false },
            tooltip: {
                mode: 'index',
                intersect: false
            }
        }
    }
});

// 6. Stacked Bar Chart - Users Growth by Role
const rolesStackedCtx = document.getElementById('rolesStackedChart').getContext('2d');
new Chart(rolesStackedCtx, {
    type: 'bar',
    data: {
        labels: monthsData.map(item => item.month),
        datasets: [
            {
                label: 'Super Admins',
                data: monthsData.map(item => item.admins),
                backgroundColor: colors.admin,
                borderRadius: 4
            },
            {
                label: 'Teachers',
                data: monthsData.map(item => item.teachers),
                backgroundColor: colors.teacher,
                borderRadius: 4
            },
            {
                label: 'Parents',
                data: monthsData.map(item => item.parents),
                backgroundColor: colors.parent,
                borderRadius: 4
            }
        ]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        scales: {
            x: {
                stacked: true,
                grid: { display: false },
                ticks: { font: { size: 10 } }
            },
            y: {
                stacked: true,
                beginAtZero: true,
                ticks: { 
                    stepSize: 1,
                    font: { size: 10 }
                },
                grid: { color: gridColor }
            }
        },
        plugins: {
            legend: {
                position: 'top',
                labels: {
                    padding: 10,
                    font: { size: 11 },
                    boxWidth: 12
                }
            }
        }
    }
});
</script>

<!-- Subscription Activation Modal -->
<div id="subscriptionModal">
    <div class="sub-dialog">
        <div class="sub-head">
            <div>
                <h3>Activate subscription</h3>
                <p>Pay your termly subscription.</p>
            </div>
            <button type="button" onclick="closeSubscriptionModal()" class="sub-close" aria-label="Close">
                <span class="material-icons">close</span>
            </button>
        </div>

        <div class="sub-body">
            <div class="sub-summary">
                <div>
                    <div class="sub-lbl">Package</div>
                    <div class="sub-val">Termly</div>
                </div>
                <div>
                    <div class="sub-lbl">Amount</div>
                    <div class="sub-val">KES 1</div>
                </div>
                <?php if ($subscription_expiry): ?>
                <div>
                    <div class="sub-lbl">Expires</div>
                    <div class="sub-val"><?php echo date('d M Y', strtotime($subscription_expiry)); ?></div>
                </div>
                <div>
                    <div class="sub-lbl">Status</div>
                    <div class="sub-val"><?php echo $is_expired ? 'Expired' : 'Active'; ?></div>
                </div>
                <?php endif; ?>
            </div>

            <form method="POST" action="subscription_payment.php" id="subscriptionPaymentForm">
                <div class="sub-field">
                    <label for="sub_phone">Phone number</label>
                    <input type="text" id="sub_phone" name="phone_number" placeholder="0712345678" required pattern="[0-9]{10}" class="sub-input">
                </div>

                <div class="sub-field">
                    <label for="sub_period">Period</label>
                    <select name="subscription_period" id="sub_period" required onchange="updateAmount(this.value)" class="sub-input">
                        <option value="1">1 term — KES 1</option>
                        <option value="3">3 terms — KES 3</option>
                    </select>
                </div>

                <input type="hidden" name="amount" id="subscription_amount" value="1">

                <button type="submit" class="sub-btn sub-btn-primary">
                    <span class="material-icons">send</span>
                    Pay via M-PESA
                </button>

                <div class="sub-or">or</div>

                <button type="button" onclick="showSubscriptionManualPayment()" class="sub-btn">
                    <span class="material-icons">account_balance</span>
                    Pay manually via till
                </button>
            </form>
        </div>
    </div>
</div>

<!-- Expiry Blocker Modal (Shows when expired) -->
<?php if ($is_expired): ?>
<div id="expiryBlockerModal">
    <div class="expiry-dialog">
        <span class="material-icons expiry-icon">lock</span>
        <h3>Subscription expired</h3>
        <p>
            Expired <?php echo abs($days_remaining); ?> day(s) ago on
            <?php echo date('d M Y', strtotime($subscription_expiry)); ?>.
        </p>
        <button onclick="openSubscriptionModal()" class="sub-btn sub-btn-primary">
            <span class="material-icons">payment</span>
            Renew subscription
        </button>
        <p class="sub-hint">Need help? Contact support.</p>
    </div>
</div>
<?php endif; ?>

<script>
let paymentCheckInterval = null;

function openSubscriptionModal() {
    document.getElementById('subscriptionModal').style.display = 'flex';
    <?php if ($is_expired): ?>
    document.getElementById('expiryBlockerModal').style.display = 'none';
    <?php endif; ?>
}

function closeSubscriptionModal() {
    <?php if ($is_expired): ?>
    // Don't allow closing if expired - show blocker again
    document.getElementById('expiryBlockerModal').style.display = 'flex';
    <?php else: ?>
    document.getElementById('subscriptionModal').style.display = 'none';
    <?php endif; ?>
    
    // Stop checking payment status
    if (paymentCheckInterval) {
        clearInterval(paymentCheckInterval);
        paymentCheckInterval = null;
    }
}

function updateAmount(period) {
    const amounts = {
        '1': 1,
        '3': 3
    };
    document.getElementById('subscription_amount').value = amounts[period];
}

function showSubscriptionManualPayment() {
    const form = document.getElementById('subscriptionPaymentForm');
    const periodSelect = document.querySelector('select[name="subscription_period"]');
    const selectedOption = periodSelect.options[periodSelect.selectedIndex];
    const amount = document.getElementById('subscription_amount').value;
    
    // Show manual payment instructions
    form.innerHTML = `
        <div class="sub-manual">
            <div class="sub-summary">
                <div>
                    <div class="sub-lbl">Package</div>
                    <div class="sub-val">${selectedOption.text}</div>
                </div>
                <div>
                    <div class="sub-lbl">Amount</div>
                    <div class="sub-val">KES ${amount}</div>
                </div>
            </div>

            <ol class="sub-steps">
                <li>Open M-PESA and choose Lipa na M-PESA &rarr; Buy Goods</li>
                <li>Enter till number <strong>4086450</strong></li>
                <li>Enter amount <strong>KES ${amount}</strong> and your PIN</li>
                <li>Paste the M-PESA confirmation code below</li>
            </ol>

            <div class="sub-field">
                <label for="subscription_mpesa_reference">M-PESA reference</label>
                <input type="text" id="subscription_mpesa_reference" class="sub-input" placeholder="e.g. QHJ7K8L9M0">
            </div>

            <p class="sub-hint">Need help? 0706039116 &middot; dantech1438@gmail.com</p>

            <div class="sub-actions">
                <button type="button" onclick="closeSubscriptionModal()" class="sub-btn">Cancel</button>
                <button type="button" onclick="copySubscriptionTillNumber(this)" class="sub-btn">
                    <span class="material-icons">content_copy</span>
                    Copy till
                </button>
                <button type="button" onclick="submitManualSubscriptionPayment(this)" class="sub-btn sub-btn-primary">
                    <span class="material-icons">send</span>
                    Submit
                </button>
            </div>
        </div>
    `;
}

function copySubscriptionTillNumber(btn) {
    const tillNumber = '4086450';
    
    // Try to copy to clipboard
    if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(tillNumber).then(function() {
            showSubscriptionCopySuccess(btn);
        }).catch(function() {
            fallbackCopySubscriptionTillNumber(tillNumber, btn);
        });
    } else {
        fallbackCopySubscriptionTillNumber(tillNumber, btn);
    }
}

function fallbackCopySubscriptionTillNumber(text, btn) {
    const textArea = document.createElement("textarea");
    textArea.value = text;
    textArea.style.top = "0";
    textArea.style.left = "0";
    textArea.style.position = "fixed";
    document.body.appendChild(textArea);
    textArea.focus();
    textArea.select();
    
    try {
        document.execCommand('copy');
        showSubscriptionCopySuccess(btn);
    } catch (err) {
        console.error('Fallback: Oops, unable to copy', err);
        alert('Till Number: 4086450\n\nPlease copy this manually.');
    }
    
    document.body.removeChild(textArea);
}

function showSubscriptionCopySuccess(button) {
    if (!button) { return; }
    const originalContent = button.innerHTML;

    button.innerHTML = '<span class="material-icons">check</span>Copied';
    button.classList.add('is-copied');

    setTimeout(function() {
        button.innerHTML = originalContent;
        button.classList.remove('is-copied');
    }, 2000);
}

function submitManualSubscriptionPayment(submitBtn) {
    const referenceCode = document.getElementById('subscription_mpesa_reference').value.trim();
    const periodSelect = document.querySelector('select[name="subscription_period"]');
    const selectedOption = periodSelect.options[periodSelect.selectedIndex];
    const amount = document.getElementById('subscription_amount').value;
    
    if (!referenceCode) {
        alert('Please enter your M-PESA reference code');
        document.getElementById('subscription_mpesa_reference').focus();
        return;
    }
    
    if (referenceCode.length < 8) {
        alert('Please enter a valid M-PESA reference code (at least 8 characters)');
        document.getElementById('subscription_mpesa_reference').focus();
        return;
    }
    
    // Show loading state
    const originalContent = submitBtn.innerHTML;
    submitBtn.disabled = true;
    submitBtn.innerHTML = '<div style="width: 16px; height: 16px; border: 2px solid white; border-top-color: transparent; border-radius: 50%; animation: spin 0.6s linear infinite; margin-right: 8px;"></div>Submitting...';
    
    // Submit manual payment
    const formData = new FormData();
    formData.append('action', 'submit_manual_subscription_payment');
    formData.append('mpesa_reference', referenceCode);
    formData.append('subscription_period', periodSelect.value);
    formData.append('amount', amount);
    
    fetch('manual_subscription_payment.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        submitBtn.disabled = false;
        submitBtn.innerHTML = originalContent;
        
        if (data.success) {
            // Show success message
            const form = document.getElementById('subscriptionPaymentForm');
            form.innerHTML = `
                <div class="sub-success">
                    <span class="material-icons">check_circle</span>
                    <h4>Payment submitted</h4>
                    <p>We will verify your M-PESA payment and activate the subscription shortly.</p>
                    <div class="sub-summary" style="text-align: left;">
                        <div>
                            <div class="sub-lbl">Reference</div>
                            <div class="sub-val">${referenceCode}</div>
                        </div>
                        <div>
                            <div class="sub-lbl">Amount</div>
                            <div class="sub-val">KES ${amount}</div>
                        </div>
                    </div>
                    <button type="button" onclick="closeSubscriptionModal(); location.reload();" class="sub-btn sub-btn-primary">
                        Close &amp; refresh
                    </button>
                </div>
            `;
        } else {
            alert('Error: ' + (data.message || 'Failed to submit payment. Please try again.'));
        }
    })
    .catch(error => {
        submitBtn.disabled = false;
        submitBtn.innerHTML = originalContent;
        alert('Network error. Please check your connection and try again.');
        console.error('Error:', error);
    });
}

// Check if payment was just initiated
<?php if (isset($_GET['payment_ref']) && ($_GET['payment_type'] ?? '') === 'subscription'): ?>
document.addEventListener('DOMContentLoaded', function() {
    openSubscriptionModal();
    showPaymentStatus(<?php echo json_encode((string)$_GET['payment_ref']); ?>, 'subscription');
});
<?php endif; ?>

function showPaymentStatus(reference, type) {
    const form = document.getElementById('subscriptionPaymentForm');
    const formContent = form.innerHTML;
    
    // Show loading state with animated spinner
    form.innerHTML = `
        <div style="text-align: center; padding: 40px 20px;">
            <div style="width: 80px; height: 80px; border: 5px solid #bbdefb; border-top-color: #1976d2; border-radius: 50%; margin: 0 auto 24px; animation: spin 0.8s linear infinite;"></div>
            <h4 style="margin: 0 0 12px 0; font-size: 20px; color: #202124; font-weight: 500;">Processing Payment...</h4>
            <p style="margin: 0 0 8px 0; color: #5f6368; font-size: 15px;">Please complete the payment on your phone</p>
            <p style="margin: 0; color: #9e9e9e; font-size: 13px; font-family: monospace;">Ref: ${reference}</p>
            <div id="status-message" style="margin-top: 24px; padding: 16px; background: #e3f2fd; border-radius: 8px; color: #1976d2; font-size: 14px; font-weight: 500;">
                <div style="display: flex; align-items: center; justify-content: center; gap: 8px;">
                    <div style="width: 16px; height: 16px; border: 2px solid #1976d2; border-top-color: transparent; border-radius: 50%; animation: spin 0.6s linear infinite;"></div>
                    <span>Checking payment status...</span>
                </div>
            </div>
        </div>
    `;
    
    // Add spinner animation if not exists
    if (!document.getElementById('spinner-style')) {
        const style = document.createElement('style');
        style.id = 'spinner-style';
        style.textContent = '@keyframes spin { 0% { transform: rotate(0deg); } 100% { transform: rotate(360deg); } }';
        document.head.appendChild(style);
    }
    
    // Start polling for payment status every 1 second
    let attempts = 0;
    paymentCheckInterval = setInterval(function() {
        attempts++;
        
        fetch('check_payment_status.php?reference=' + reference + '&type=' + type + '&t=' + Date.now())
            .then(response => response.json())
            .then(data => {
                const statusMsg = document.getElementById('status-message');
                
                if (data.status === 'completed') {
                    clearInterval(paymentCheckInterval);
                    statusMsg.style.background = '#e8f5e9';
                    statusMsg.style.color = '#2e7d32';
                    statusMsg.innerHTML = '<div style="display: flex; align-items: center; justify-content: center; gap: 8px;"><span class="material-icons">check_circle</span><span>âœ“ Payment successful! Subscription activated</span></div>';
                    
                    // Auto-close and reload after 2 seconds
                    setTimeout(function() {
                        window.location.href = 'super_admin_dashboard.php?success=Subscription activated successfully!';
                    }, 2000);
                    
                } else if (data.status === 'failed') {
                    clearInterval(paymentCheckInterval);
                    statusMsg.style.background = '#ffebee';
                    statusMsg.style.color = '#c62828';
                    statusMsg.innerHTML = '<div style="display: flex; align-items: center; justify-content: center; gap: 8px;"><span class="material-icons">cancel</span><span>âœ— Payment cancelled or failed</span></div>';
                    
                    // Reset form after 3 seconds
                    setTimeout(function() {
                        form.innerHTML = formContent;
                    }, 3000);
                    
                } else if (attempts > 120) {
                    // Stop after 2 minutes (120 seconds)
                    clearInterval(paymentCheckInterval);
                    statusMsg.style.background = '#e3f2fd';
                    statusMsg.style.color = '#1976d2';
                    statusMsg.innerHTML = '<div style="display: flex; align-items: center; justify-content: center; gap: 8px;"><span class="material-icons">warning</span><span>âš  Payment timeout. Check your phone or try again</span></div>';
                    
                    setTimeout(function() {
                        form.innerHTML = formContent;
                    }, 3000);
                } else {
                    // Update status message with attempt count
                    statusMsg.innerHTML = '<div style="display: flex; align-items: center; justify-content: center; gap: 8px;"><div style="width: 16px; height: 16px; border: 2px solid #1976d2; border-top-color: transparent; border-radius: 50%; animation: spin 0.6s linear infinite;"></div><span>Checking payment status... (' + attempts + 's)</span></div>';
                }
            })
            .catch(error => {
                console.error('Error checking payment status:', error);
            });
    }, 1000); // Check every 1 second (1000ms)
}

// PWA Install functionality
let deferredPrompt;
const installButton = document.getElementById('installButton');

window.addEventListener('beforeinstallprompt', (e) => {
    // Prevent the mini-infobar from appearing on mobile
    e.preventDefault();
    // Stash the event so it can be triggered later
    deferredPrompt = e;
    // Show the install button
    installButton.style.display = 'flex';
});

installButton.addEventListener('click', async () => {
    if (!deferredPrompt) {
        return;
    }
    // Show the install prompt
    deferredPrompt.prompt();
    // Wait for the user to respond to the prompt
    const { outcome } = await deferredPrompt.userChoice;
    console.log(`User response to the install prompt: ${outcome}`);
    // Clear the deferredPrompt so it can only be used once
    deferredPrompt = null;
    // Hide the install button
    installButton.style.display = 'none';
});

// Hide install button if app is already installed
window.addEventListener('appinstalled', () => {
    installButton.style.display = 'none';
    console.log('PWA was installed');
});
</script>

<?php include 'includes/footer.php'; ?>
