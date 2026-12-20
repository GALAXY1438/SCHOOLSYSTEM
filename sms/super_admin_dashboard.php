<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';
require_once 'includes/security.php';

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

// Handle manual SMS credit top-up request (payment details for admin review)
$topup_open = false;
$topup_message = '';
$topup_message_type = '';
$topup_school_name = $school_settings['school_name'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['sms_topup_submit'])) {
    $topup_open = true;
    $topup_school_name  = trim(sanitize($_POST['topup_school_name'] ?? ''));
    $topup_transaction  = trim(sanitize($_POST['topup_transaction_code'] ?? ''));
    $topup_amount       = (int)($_POST['topup_amount'] ?? 0);

    if ($topup_school_name === '' || $topup_transaction === '' || $topup_amount <= 0) {
        $topup_message = 'Please fill in the school name, the M-PESA transaction code and the amount of money.';
        $topup_message_type = 'error';
    } else {
        try {
            saveSMSCreditRequest($db, $topup_school_name, $topup_transaction, $topup_amount, (int)$_SESSION['user_id']);
            $topup_message = 'Thank you. Your payment details were received and are pending verification — '
                . 'KSh ' . number_format($topup_amount) . ' will be credited once the transaction is confirmed.';
            $topup_message_type = 'success';
        } catch (Throwable $e) {
            $topup_message = 'Could not save your request. Please try again.';
            $topup_message_type = 'error';
        }
    }
}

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

.stat-icon .mi {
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

.stat-change .mi {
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

.sa-chip .mi {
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

.sa-stat > .mi {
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

.sa-action .mi {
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

.sa-control-item > .mi {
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

.sa-analytics-head > .mi:first-child {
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
    gap: 14px;
    margin-bottom: 0;
}

.sa-analytics-body .chart-card,
.sa-analytics-body .chart-card.full-width {
    height: auto;
    padding: 12px 14px 6px;
    display: flex;
    flex-direction: column;
    border-radius: 8px;
}

.sa-analytics-body .chart-card.full-width {
    grid-column: 1 / -1;
}

.sa-analytics-body .chart-head {
    display: flex;
    align-items: baseline;
    justify-content: space-between;
    gap: 8px;
    margin-bottom: 8px;
}

.sa-analytics-body .chart-title {
    font-size: 12.5px;
    font-weight: 600;
    margin: 0;
    color: var(--mono-text, #0f0f0f);
}

.sa-analytics-body .chart-sub {
    font-size: 11px;
    color: var(--mono-muted, #7c7c7c);
    white-space: nowrap;
}

.sa-analytics-body .chart-canvas {
    position: relative;
    height: 186px;
}

.sa-analytics-body .chart-card.full-width .chart-canvas {
    height: 206px;
}

@media (max-width: 1100px) {
    .sa-stats {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }
}

@media (max-width: 900px) {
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
.sub-close .mi { font-size: 18px; }
.sub-body { padding: 14px; }
.sub-summary { display: grid; grid-template-columns: 1fr 1fr; gap: 8px 12px; padding: 10px 12px; margin-bottom: 12px; background: var(--mono-surface-2, #f7f7f7); border: 1px solid var(--mono-border, #dedede); border-radius: 8px; }
.sub-lbl { font-size: 10px; font-weight: 600; letter-spacing: .5px; text-transform: uppercase; color: var(--mono-muted, #7c7c7c); }
.sub-val { margin-top: 2px; font-size: 12.5px; font-weight: 600; color: var(--mono-text, #111); }
.sub-field { margin-bottom: 10px; }
.sub-field label { display: block; margin-bottom: 5px; font-size: 10.5px; font-weight: 600; letter-spacing: .5px; text-transform: uppercase; color: var(--mono-muted, #7c7c7c); }
.sub-input { width: 100%; height: 34px; padding: 0 10px; box-sizing: border-box; font-family: inherit; font-size: 12.5px; color: var(--mono-text, #111); background: var(--mono-surface-2, #f7f7f7); border: 1px solid var(--mono-border, #dedede); border-radius: 6px; }
.sub-input:focus { outline: none; border-color: var(--mono-border-strong, #111); box-shadow: 0 0 0 2px var(--mono-ring, rgba(0,0,0,.08)); }
.sub-btn { display: flex; align-items: center; justify-content: center; gap: 6px; width: 100%; height: 32px; padding: 0 12px; font-family: inherit; font-size: 12px; font-weight: 500; color: var(--mono-text, #111); background: transparent; border: 1px solid var(--mono-border-strong, #111); border-radius: 6px; cursor: pointer; text-decoration: none; }
.sub-btn .mi { font-size: 16px; }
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
.sub-success > .mi { font-size: 28px; }
.sub-success h4 { margin: 8px 0 6px; font-size: 14px; font-weight: 600; }
.sub-success p { margin: 0 0 10px; font-size: 12px; color: var(--mono-muted, #7c7c7c); }
#subscriptionModal { display: none; position: fixed; inset: 0; z-index: 9999; align-items: center; justify-content: center; padding: 16px; background: rgba(0,0,0,.45); }
#smsTopupModal { display: none; position: fixed; inset: 0; z-index: 9999; align-items: center; justify-content: center; padding: 16px; background: rgba(0,0,0,.45); }
.sub-note { display: flex; align-items: flex-start; gap: 8px; padding: 9px 11px; margin-bottom: 12px; font-size: 12px; line-height: 1.5; border-radius: 6px; border: 1px solid var(--mono-border, #dedede); }
.sub-note .mi { font-size: 16px; flex: 0 0 auto; margin-top: 1px; }
.sub-note.ok  { background: rgba(46,125,50,.10); border-color: rgba(46,125,50,.35); color: #1b5e20; }
.sub-note.err { background: rgba(211,47,47,.10); border-color: rgba(211,47,47,.35); color: #b71c1c; }
.sub-pay strong { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 13.5px; color: var(--mono-text, #111); }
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
            <span class="mi mi-get_app"></span>
            <span>Install App</span>
        </button>

        <!-- Activate Subscription Button -->
        <button onclick="openSubscriptionModal()" class="sa-chip">
            <span class="mi mi-card_membership"></span>
            <span><?php echo $is_expired ? 'Renew Subscription' : 'Activate Subscription'; ?></span>
        </button>

        <!-- SMS Credits / Provider — opens the buy-credits popup -->
        <button type="button" class="sa-chip" onclick="openSmsTopup()">
            <span class="mi mi-account_balance_wallet"></span>
            <?php if ($sms_mode === 'own'): ?>
                <span><?php echo $sms_balance !== null ? 'SMS Balance: ' . htmlspecialchars((string)$sms_balance) : 'SMS: Own Provider'; ?></span>
            <?php else: ?>
                <span>SMS Credits: <?php echo number_format($school_sms_balance); ?></span>
            <?php endif; ?>
        </button>
    </div>
</div>

<!-- Summary -->
<section class="sa-stats" aria-label="School summary">
    <div class="sa-stat">
        <span class="mi mi-people"></span>
        <div class="sa-stat-body">
            <span class="sa-stat-label">Users</span>
            <span class="sa-stat-value"><?php echo number_format($stats['total_users']); ?></span>
        </div>
    </div>
    <div class="sa-stat">
        <span class="mi mi-school"></span>
        <div class="sa-stat-body">
            <span class="sa-stat-label">Teachers</span>
            <span class="sa-stat-value"><?php echo number_format($stats['total_teachers']); ?></span>
        </div>
    </div>
    <div class="sa-stat">
        <span class="mi mi-groups"></span>
        <div class="sa-stat-body">
            <span class="sa-stat-label">Students</span>
            <span class="sa-stat-value"><?php echo number_format($stats['total_students']); ?></span>
        </div>
    </div>
    <div class="sa-stat">
        <span class="mi mi-family_restroom"></span>
        <div class="sa-stat-body">
            <span class="sa-stat-label">Parents</span>
            <span class="sa-stat-value"><?php echo number_format($stats['total_parents']); ?></span>
        </div>
    </div>
    <div class="sa-stat">
        <span class="mi mi-class"></span>
        <div class="sa-stat-body">
            <span class="sa-stat-label">Classes</span>
            <span class="sa-stat-value"><?php echo number_format($stats['total_classes']); ?></span>
        </div>
    </div>
</section>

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
            <span class="mi <?php echo 'mi-' . ($app_active ? 'verified' : 'gpp_maybe'); ?>"></span>
            <div class="sa-control-body">
                <span class="sa-control-label">App</span>
                <span class="sa-control-value"><?php echo $app_active ? 'Active' : ($app_activated ? 'Activated (subscription inactive)' : 'Not activated'); ?></span>
            </div>
        </div>
        <div class="sa-control-item">
            <span class="mi mi-card_membership"></span>
            <div class="sa-control-body">
                <span class="sa-control-label">License</span>
                <span class="sa-control-value"><?php echo htmlspecialchars($license_status); ?></span>
            </div>
        </div>
        <?php if ($subscription_expiry): ?>
        <div class="sa-control-item">
            <span class="mi mi-event"></span>
            <div class="sa-control-body">
                <span class="sa-control-label"><?php echo $is_expired ? 'Expired' : 'Expires'; ?></span>
                <span class="sa-control-value"><?php echo date('d M Y', strtotime($subscription_expiry)); ?></span>
            </div>
        </div>
        <?php endif; ?>
        <a href="activate_school" class="sa-chip">
            <span class="mi mi-vpn_key"></span>
            <span><?php echo $app_activated ? 'Manage activation' : 'Activate app'; ?></span>
        </a>
    </div>
</section>

<!-- Server status & connections launcher — opens a live terminal monitor -->
<section class="srv-launch">
    <style>
    .srv-launch { display: flex; align-items: center; gap: 14px; flex-wrap: wrap; background: var(--mono-surface, #fff); border: 1px solid var(--mono-border, #dedede); border-radius: 12px; padding: 14px 16px; margin-bottom: 20px; }
    .srv-launch-icon { width: 42px; height: 42px; border-radius: 10px; background: #0b0f0c; display: flex; align-items: center; justify-content: center; flex: 0 0 auto; }
    .srv-launch-icon .mi { font-size: 21px; color: #33ff88; }
    .srv-launch-text { flex: 1 1 auto; min-width: 0; }
    .srv-launch-text h3 { margin: 0; font-size: 15px; font-weight: 600; color: var(--mono-text, #111); }
    .srv-launch-text p { margin: 2px 0 0; font-size: 12.5px; color: var(--mono-muted, #7c7c7c); }
    .srv-launch-btn { margin-left: auto; display: inline-flex; align-items: center; gap: 7px; padding: 9px 16px; border: none; border-radius: 8px; background: var(--mono-solid, #111); color: var(--mono-on-solid, #fff); font-family: inherit; font-size: 13px; font-weight: 500; cursor: pointer; white-space: nowrap; }
    .srv-launch-btn:hover { opacity: .88; }
    .srv-launch-btn .mi { font-size: 17px; }
    @media (max-width: 640px) { .srv-launch-btn { margin-left: 0; } }
    </style>
    <div class="srv-launch-icon"><span class="mi mi-dns"></span></div>
    <div class="srv-launch-text">
        <h3>Server status &amp; connections</h3>
        <p>Live monitor of every device connected to this server — disconnect or reconnect any of them.</p>
    </div>
    <button type="button" class="srv-launch-btn" onclick="openServerMonitor()">
        <span class="mi mi-dns"></span><span>Open server monitor</span>
    </button>
</section>

<!-- Finance Management launcher — opens the finance workspace in a new window -->
<section class="fin-launch">
    <style>
    .fin-launch { display: flex; align-items: center; gap: 14px; flex-wrap: wrap; background: var(--mono-surface, #fff); border: 1px solid var(--mono-border, #dedede); border-radius: 12px; padding: 14px 16px; margin-bottom: 20px; }
    .fin-launch-icon { width: 42px; height: 42px; border-radius: 10px; background: var(--mono-surface-2, #f2f2f2); display: flex; align-items: center; justify-content: center; flex: 0 0 auto; }
    .fin-launch-icon .mi { font-size: 21px; color: var(--mono-text, #111); }
    .fin-launch-text { flex: 1 1 auto; min-width: 0; }
    .fin-launch-text h3 { margin: 0; font-size: 15px; font-weight: 600; color: var(--mono-text, #111); }
    .fin-launch-text p { margin: 2px 0 0; font-size: 12.5px; color: var(--mono-muted, #7c7c7c); }
    .fin-launch-btn { margin-left: auto; display: inline-flex; align-items: center; gap: 7px; padding: 9px 16px; border-radius: 8px; background: var(--mono-solid, #111); color: var(--mono-on-solid, #fff); font-size: 13px; font-weight: 500; text-decoration: none; white-space: nowrap; }
    .fin-launch-btn:hover { opacity: .88; }
    .fin-launch-btn .mi { font-size: 17px; }
    @media (max-width: 640px) { .fin-launch-btn { margin-left: 0; } }
    </style>
    <div class="fin-launch-icon"><span class="mi mi-account_balance"></span></div>
    <div class="fin-launch-text">
        <h3>Finance Management</h3>
        <p>Fee structures, payments, accounts and reports — opens in a new window.</p>
    </div>
    <a class="fin-launch-btn" href="finance" target="_blank" rel="noopener">
        <span class="mi mi-open_in_new"></span><span>Open Finance Management</span>
    </a>
</section>

<!-- Dashboard Analytics Graphs -->
<section class="sa-analytics" id="analyticsSection">
    <button type="button" class="sa-analytics-head" id="analyticsToggle" aria-expanded="false" aria-controls="analyticsBody">
        <span class="mi mi-insights"></span>
        <span>Analytics &amp; charts</span>
        <span class="sa-analytics-hint" id="analyticsHint">Show</span>
        <span class="mi sa-chevron mi-expand_more"></span>
    </button>

    <div class="sa-analytics-body" id="analyticsBody">
        <div class="charts-grid">
            <div class="chart-card">
                <div class="chart-head">
                    <h3 class="chart-title">Students by class</h3>
                    <span class="chart-sub">Active enrolment</span>
                </div>
                <div class="chart-canvas"><canvas id="studentsBarChart"></canvas></div>
            </div>

            <div class="chart-card">
                <div class="chart-head">
                    <h3 class="chart-title">Users by role</h3>
                    <span class="chart-sub">All accounts</span>
                </div>
                <div class="chart-canvas"><canvas id="rolesDoughnutChart"></canvas></div>
            </div>

            <div class="chart-card">
                <div class="chart-head">
                    <h3 class="chart-title">Accounts by status</h3>
                    <span class="chart-sub">Active vs inactive</span>
                </div>
                <div class="chart-canvas"><canvas id="statusDoughnutChart"></canvas></div>
            </div>

            <div class="chart-card">
                <div class="chart-head">
                    <h3 class="chart-title">Accounts by role</h3>
                    <span class="chart-sub">Last 6 months</span>
                </div>
                <div class="chart-canvas"><canvas id="roleTrendChart"></canvas></div>
            </div>

            <div class="chart-card full-width">
                <div class="chart-head">
                    <h3 class="chart-title">School growth trend</h3>
                    <span class="chart-sub">Last 6 months</span>
                </div>
                <div class="chart-canvas"><canvas id="growthLineChart"></canvas></div>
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
const registrationData = <?php echo json_encode($registration_data); ?>;
const studentEnrollmentData = <?php echo json_encode($student_enrollment_data); ?>;
const studentsByClass = <?php echo json_encode($students_by_class); ?>;
const statusBreakdown = <?php echo json_encode($status_data); ?>;
const monthsByRole = <?php echo json_encode($months_data); ?>;
const totalUsers = <?php echo (int)$stats['total_users']; ?>;
const totalTeachers = <?php echo (int)$stats['total_teachers']; ?>;
const totalParents = <?php echo (int)$stats['total_parents']; ?>;

// Chart colors â€” 2 colors only: blue + green + a light grey for 3rd series
const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
const gridColor  = isDark ? 'rgba(255,255,255,0.07)' : 'rgba(0,0,0,0.06)';
const tickColor  = isDark ? '#9aa0a6' : '#5f6368';
const legendColor = isDark ? '#e8eaed' : '#202124';

// Fluent-inspired restrained palette
const palette = {
    blue:     '#0f6cbd',
    blueSoft: 'rgba(15,108,189,0.12)',
    green:    '#107c10',
    grey:     '#8a8886'
};

// Chart.js global defaults
Chart.defaults.font.family = "'Segoe UI', 'Roboto', Arial, sans-serif";
Chart.defaults.font.size = 11;
Chart.defaults.color = tickColor;
Chart.defaults.borderColor = gridColor;

// Shared, professional tooltip + legend styling
const tooltipBase = {
    backgroundColor: isDark ? '#252525' : '#ffffff',
    titleColor: legendColor,
    bodyColor: tickColor,
    borderColor: isDark ? 'rgba(255,255,255,0.12)' : 'rgba(17,17,17,0.10)',
    borderWidth: 1,
    padding: 10,
    cornerRadius: 6,
    boxPadding: 4,
    displayColors: true
};

const legendBase = {
    position: 'bottom',
    labels: {
        boxWidth: 10,
        boxHeight: 10,
        usePointStyle: true,
        pointStyle: 'circle',
        padding: 14,
        color: legendColor,
        font: { size: 11 }
    }
};

// 1. Users by role (doughnut)
const rolesDoughnutCtx = document.getElementById('rolesDoughnutChart').getContext('2d');
new Chart(rolesDoughnutCtx, {
    type: 'doughnut',
    data: {
        labels: ['Administrators', 'Teachers', 'Parents'],
        datasets: [{
            data: [
                Math.max(totalUsers - totalTeachers - totalParents, 0),
                totalTeachers,
                totalParents
            ],
            backgroundColor: [palette.blue, palette.green, palette.grey],
            borderColor: isDark ? '#1f1f1f' : '#ffffff',
            borderWidth: 2,
            hoverOffset: 4
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        cutout: '62%',
        plugins: {
            legend: legendBase,
            tooltip: Object.assign({}, tooltipBase, {
                callbacks: {
                    label: function(context) {
                        const value = context.parsed || 0;
                        const total = context.dataset.data.reduce((a, b) => a + b, 0);
                        const percentage = total > 0 ? ((value / total) * 100).toFixed(1) : '0.0';
                        return ' ' + context.label + ': ' + value + ' (' + percentage + '%)';
                    }
                }
            })
        }
    }
});

// 2. Students by class (bar)
const studentsBarCtx = document.getElementById('studentsBarChart').getContext('2d');
new Chart(studentsBarCtx, {
    type: 'bar',
    data: {
        labels: studentsByClass.map(item => item.class_name),
        datasets: [{
            label: 'Students',
            data: studentsByClass.map(item => item.count),
            backgroundColor: palette.blue,
            hoverBackgroundColor: '#0a5490',
            borderRadius: 4,
            maxBarThickness: 38
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        layout: { padding: { top: 4 } },
        scales: {
            x: {
                grid: { display: false },
                border: { display: false },
                ticks: { font: { size: 10 }, maxRotation: 0, autoSkip: true }
            },
            y: {
                beginAtZero: true,
                ticks: {
                    precision: 0,
                    font: { size: 10 }
                },
                grid: { color: gridColor, drawTicks: false },
                border: { display: false }
            }
        },
        plugins: {
            legend: { display: false },
            tooltip: Object.assign({}, tooltipBase, { displayColors: false })
        }
    }
});

// 3. School growth trend (line, last 6 months)
const growthLineCtx = document.getElementById('growthLineChart').getContext('2d');
new Chart(growthLineCtx, {
    type: 'line',
    data: {
        labels: registrationData.map(item => item.month),
        datasets: [
            {
                label: 'New users',
                data: registrationData.map(item => item.count),
                borderColor: palette.blue,
                backgroundColor: palette.blueSoft,
                borderWidth: 2,
                fill: true,
                tension: 0.35,
                pointRadius: 2.5,
                pointHoverRadius: 5,
                pointBackgroundColor: palette.blue,
                pointBorderColor: isDark ? '#1f1f1f' : '#ffffff',
                pointBorderWidth: 1.5
            },
            {
                label: 'New students',
                data: studentEnrollmentData.map(item => item.count),
                borderColor: palette.green,
                backgroundColor: 'rgba(16,124,16,0.10)',
                borderWidth: 2,
                fill: true,
                tension: 0.35,
                pointRadius: 2.5,
                pointHoverRadius: 5,
                pointBackgroundColor: palette.green,
                pointBorderColor: isDark ? '#1f1f1f' : '#ffffff',
                pointBorderWidth: 1.5
            }
        ]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        layout: { padding: { top: 4 } },
        scales: {
            x: {
                grid: { display: false },
                border: { display: false },
                ticks: { font: { size: 10 } }
            },
            y: {
                beginAtZero: true,
                ticks: {
                    precision: 0,
                    font: { size: 10 }
                },
                grid: { color: gridColor, drawTicks: false },
                border: { display: false }
            }
        },
        plugins: {
            legend: legendBase,
            tooltip: tooltipBase
        }
    }
});

// 4. Accounts by status (doughnut)
const statusDoughnutCtx = document.getElementById('statusDoughnutChart').getContext('2d');
new Chart(statusDoughnutCtx, {
    type: 'doughnut',
    data: {
        labels: statusBreakdown.map(item => {
            const s = String(item.status || 'unknown');
            return s.charAt(0).toUpperCase() + s.slice(1);
        }),
        datasets: [{
            data: statusBreakdown.map(item => parseInt(item.count, 10) || 0),
            backgroundColor: [palette.blue, palette.green, palette.grey],
            borderColor: isDark ? '#1f1f1f' : '#ffffff',
            borderWidth: 2,
            hoverOffset: 4
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        cutout: '62%',
        plugins: {
            legend: legendBase,
            tooltip: Object.assign({}, tooltipBase, {
                callbacks: {
                    label: function(context) {
                        const value = context.parsed || 0;
                        const total = context.dataset.data.reduce((a, b) => a + b, 0);
                        const percentage = total > 0 ? ((value / total) * 100).toFixed(1) : '0.0';
                        return ' ' + context.label + ': ' + value + ' (' + percentage + '%)';
                    }
                }
            })
        }
    }
});

// 5. Accounts by role over time (line, last 6 months)
const roleTrendCtx = document.getElementById('roleTrendChart').getContext('2d');
new Chart(roleTrendCtx, {
    type: 'line',
    data: {
        labels: monthsByRole.map(item => item.month),
        datasets: [
            {
                label: 'Administrators',
                data: monthsByRole.map(item => item.admins),
                borderColor: palette.blue,
                backgroundColor: palette.blueSoft,
                borderWidth: 2,
                fill: false,
                tension: 0.35,
                pointRadius: 2.5,
                pointHoverRadius: 5,
                pointBackgroundColor: palette.blue,
                pointBorderColor: isDark ? '#1f1f1f' : '#ffffff',
                pointBorderWidth: 1.5
            },
            {
                label: 'Teachers',
                data: monthsByRole.map(item => item.teachers),
                borderColor: palette.green,
                backgroundColor: 'rgba(16,124,16,0.10)',
                borderWidth: 2,
                fill: false,
                tension: 0.35,
                pointRadius: 2.5,
                pointHoverRadius: 5,
                pointBackgroundColor: palette.green,
                pointBorderColor: isDark ? '#1f1f1f' : '#ffffff',
                pointBorderWidth: 1.5
            },
            {
                label: 'Parents',
                data: monthsByRole.map(item => item.parents),
                borderColor: palette.grey,
                backgroundColor: 'rgba(138,136,134,0.10)',
                borderWidth: 2,
                fill: false,
                tension: 0.35,
                pointRadius: 2.5,
                pointHoverRadius: 5,
                pointBackgroundColor: palette.grey,
                pointBorderColor: isDark ? '#1f1f1f' : '#ffffff',
                pointBorderWidth: 1.5
            }
        ]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        layout: { padding: { top: 4 } },
        scales: {
            x: {
                grid: { display: false },
                border: { display: false },
                ticks: { font: { size: 10 } }
            },
            y: {
                beginAtZero: true,
                ticks: {
                    precision: 0,
                    font: { size: 10 }
                },
                grid: { color: gridColor, drawTicks: false },
                border: { display: false }
            }
        },
        plugins: {
            legend: legendBase,
            tooltip: tooltipBase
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
                <span class="mi mi-close"></span>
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

            <form method="POST" action="subscription_payment" id="subscriptionPaymentForm">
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
                    <span class="mi mi-send"></span>
                    Pay via M-PESA
                </button>

                <div class="sub-or">or</div>

                <button type="button" onclick="showSubscriptionManualPayment()" class="sub-btn">
                    <span class="mi mi-account_balance"></span>
                    Pay manually via till
                </button>
            </form>
        </div>
    </div>
</div>

<!-- Buy SMS Credits Modal -->
<div id="smsTopupModal" style="display: <?php echo $topup_open ? 'flex' : 'none'; ?>;">
    <div class="sub-dialog">
        <div class="sub-head">
            <div>
                <h3>Buy SMS credits</h3>
                <p>Pay via M-PESA, then record your details below.</p>
            </div>
            <button type="button" onclick="closeSmsTopup()" class="sub-close" aria-label="Close">
                <span class="mi mi-close"></span>
            </button>
        </div>

        <div class="sub-body">
            <div class="sub-summary">
                <div>
                    <div class="sub-lbl">Paybill</div>
                    <div class="sub-val sub-pay"><strong>247247</strong></div>
                </div>
                <div>
                    <div class="sub-lbl">Account no.</div>
                    <div class="sub-val sub-pay"><strong>554926</strong></div>
                </div>
            </div>

            <ol class="sub-steps">
                <li>On your phone: <strong>M-PESA → Lipa na M-PESA → Pay Bill</strong>.</li>
                <li>Business no. <strong>247247</strong>, Account no. <strong>554926</strong>.</li>
                <li>Enter the amount of money you want to pay and confirm.</li>
                <li>Record the M-PESA code below so we can verify it.</li>
            </ol>

            <div class="sub-note">
                <span class="mi mi-info"></span>
                <span>Automatic STK push payment will be implemented soon. For now, credits are added after the administrator verifies your M-PESA transaction code.</span>
            </div>

            <?php if ($topup_message): ?>
            <div class="sub-note <?php echo $topup_message_type === 'success' ? 'ok' : 'err'; ?>">
                <span class="mi mi-<?php echo $topup_message_type === 'success' ? 'check_circle' : 'error'; ?>"></span>
                <span><?php echo htmlspecialchars($topup_message); ?></span>
            </div>
            <?php endif; ?>

            <form method="POST" action="" id="smsTopupForm">
                <div class="sub-field">
                    <label for="topup_school_name">Name of school</label>
                    <input type="text" id="topup_school_name" name="topup_school_name" class="sub-input" required
                           value="<?php echo htmlspecialchars($topup_school_name); ?>">
                </div>

                <div class="sub-field">
                    <label for="topup_transaction_code">M-PESA transaction code</label>
                    <input type="text" id="topup_transaction_code" name="topup_transaction_code" class="sub-input" required
                           placeholder="e.g. QTX1A2B3C4" value="">
                </div>

                <div class="sub-field">
                    <label for="topup_amount">Amount of money (KSh)</label>
                    <input type="number" id="topup_amount" name="topup_amount" class="sub-input" required
                           min="1" step="1" placeholder="e.g. 1000">
                </div>

                <input type="hidden" name="sms_topup_submit" value="1">

                <button type="submit" class="sub-btn sub-btn-primary">
                    <span class="mi mi-save"></span>
                    Submit payment details
                </button>
            </form>
        </div>
    </div>
</div>

<!-- Expiry Blocker Modal (Shows when expired) -->
<?php if ($is_expired): ?>
<div id="expiryBlockerModal">
    <div class="expiry-dialog">
        <span class="mi expiry-icon mi-lock"></span>
        <h3>Subscription expired</h3>
        <p>
            Expired <?php echo abs($days_remaining); ?> day(s) ago on
            <?php echo date('d M Y', strtotime($subscription_expiry)); ?>.
        </p>
        <button onclick="openSubscriptionModal()" class="sub-btn sub-btn-primary">
            <span class="mi mi-payment"></span>
            Renew subscription
        </button>
        <p class="sub-hint">Need help? Contact support.</p>
    </div>
</div>
<?php endif; ?>

<script>
let paymentCheckInterval = null;

function openSmsTopup() {
    document.getElementById('smsTopupModal').style.display = 'flex';
}

function closeSmsTopup() {
    document.getElementById('smsTopupModal').style.display = 'none';
}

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
                    <span class="mi mi-content_copy"></span>
                    Copy till
                </button>
                <button type="button" onclick="submitManualSubscriptionPayment(this)" class="sub-btn sub-btn-primary">
                    <span class="mi mi-send"></span>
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

    button.innerHTML = '<span class="mi mi-check"></span>Copied';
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
                    <span class="mi mi-check_circle"></span>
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
                    statusMsg.innerHTML = '<div style="display: flex; align-items: center; justify-content: center; gap: 8px;"><span class="mi mi-check_circle"></span><span>âœ“ Payment successful! Subscription activated</span></div>';
                    
                    // Auto-close and reload after 2 seconds
                    setTimeout(function() {
                        window.location.href = 'super_admin_dashboard?success=Subscription activated successfully!';
                    }, 2000);
                    
                } else if (data.status === 'failed') {
                    clearInterval(paymentCheckInterval);
                    statusMsg.style.background = '#ffebee';
                    statusMsg.style.color = '#c62828';
                    statusMsg.innerHTML = '<div style="display: flex; align-items: center; justify-content: center; gap: 8px;"><span class="mi mi-cancel"></span><span>âœ— Payment cancelled or failed</span></div>';
                    
                    // Reset form after 3 seconds
                    setTimeout(function() {
                        form.innerHTML = formContent;
                    }, 3000);
                    
                } else if (attempts > 120) {
                    // Stop after 2 minutes (120 seconds)
                    clearInterval(paymentCheckInterval);
                    statusMsg.style.background = '#e3f2fd';
                    statusMsg.style.color = '#1976d2';
                    statusMsg.innerHTML = '<div style="display: flex; align-items: center; justify-content: center; gap: 8px;"><span class="mi mi-warning"></span><span>âš  Payment timeout. Check your phone or try again</span></div>';
                    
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

<!-- Server status & connections — live terminal monitor -->
<div id="serverMonitorModal" role="dialog" aria-modal="true" aria-label="Server status and connections">
    <style>
    #serverMonitorModal { display: none; position: fixed; inset: 0; z-index: 10001; align-items: center; justify-content: center; padding: 16px; background: rgba(0,0,0,.62); }
    #serverMonitorModal.open { display: flex; }
    .srv-dialog { width: 100%; max-width: 780px; max-height: 88vh; display: flex; flex-direction: column; background: #0b0f0c; border: 1px solid #1f3a2a; border-radius: 12px; overflow: hidden; box-shadow: 0 24px 60px rgba(0,0,0,.5); font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, "Courier New", monospace; }
    .srv-bar { display: flex; align-items: center; gap: 8px; padding: 9px 12px; background: #0f1a12; border-bottom: 1px solid #1f3a2a; }
    .srv-dot { width: 11px; height: 11px; border-radius: 50%; display: inline-block; flex: 0 0 auto; }
    .srv-dot.r { background: #ff5f56; } .srv-dot.y { background: #ffbd2e; } .srv-dot.g { background: #27c93f; }
    .srv-bar-title { flex: 1 1 auto; margin-left: 6px; font-size: 11.5px; color: #6fdc9b; letter-spacing: .3px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .srv-bar-btn { display: inline-flex; align-items: center; justify-content: center; width: 28px; height: 24px; background: transparent; border: 1px solid #1f3a2a; border-radius: 6px; color: #6fdc9b; cursor: pointer; }
    .srv-bar-btn:hover { background: #16261c; }
    .srv-bar-btn .mi { font-size: 15px; }
    .srv-term { padding: 14px; overflow-y: auto; font-size: 12px; line-height: 1.6; color: #b6f7cf; }
    .srv-line { white-space: pre-wrap; word-break: break-word; }
    .srv-dim { color: #4c8a63; }
    .srv-ok { color: #33ff88; }
    .srv-warn { color: #ffd166; }
    .srv-kv { display: grid; grid-template-columns: 84px 1fr; gap: 2px 10px; margin-bottom: 6px; }
    .srv-kv .k { color: #4c8a63; }
    .srv-kv .v { color: #d6ffe7; }
    .srv-sep { border-top: 1px dashed #1f3a2a; margin: 10px 0; }
    .srv-dev { border: 1px solid #1f3a2a; border-radius: 8px; padding: 8px 10px; margin-bottom: 8px; background: #0e1712; }
    .srv-dev-head { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
    .srv-badge { font-size: 10px; font-weight: 700; letter-spacing: .5px; padding: 2px 7px; border-radius: 20px; }
    .srv-badge.on { background: rgba(51,255,136,.14); color: #33ff88; border: 1px solid rgba(51,255,136,.4); }
    .srv-badge.off { background: rgba(255,209,102,.12); color: #ffd166; border: 1px solid rgba(255,209,102,.35); }
    .srv-badge.rev { background: rgba(255,107,107,.14); color: #ff6b6b; border: 1px solid rgba(255,107,107,.4); }
    .srv-dev-name { font-weight: 700; color: #e9fff2; }
    .srv-dev-meta { margin-top: 5px; color: #7fbf98; font-size: 11px; display: flex; flex-wrap: wrap; gap: 4px 14px; }
    .srv-dev-actions { margin-left: auto; display: flex; gap: 6px; }
    .srv-act { display: inline-flex; align-items: center; gap: 5px; padding: 4px 10px; border-radius: 6px; font-family: inherit; font-size: 11px; font-weight: 600; cursor: pointer; border: 1px solid; background: transparent; }
    .srv-act.disc { color: #ff6b6b; border-color: rgba(255,107,107,.5); }
    .srv-act.disc:hover { background: rgba(255,107,107,.14); }
    .srv-act.recon { color: #33ff88; border-color: rgba(51,255,136,.5); }
    .srv-act.recon:hover { background: rgba(51,255,136,.14); }
    .srv-act .mi { font-size: 14px; }
    .srv-foot { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 8px 12px; border-top: 1px solid #1f3a2a; background: #0f1a12; font-size: 11px; color: #6fdc9b; }
    @media (max-width: 560px) { .srv-dev-actions { margin-left: 0; width: 100%; } }
    .srv-net-badge { display: inline-block; font-size: 10px; font-weight: 700; letter-spacing: .4px; padding: 1px 7px; border-radius: 20px; margin-right: 6px; }
    .srv-net-badge.up { background: rgba(51,255,136,.14); color: #33ff88; border: 1px solid rgba(51,255,136,.4); }
    .srv-net-badge.down { background: rgba(255,107,107,.14); color: #ff6b6b; border: 1px solid rgba(255,107,107,.4); }
    .srv-alert { margin: 8px 0; padding: 7px 10px; border-radius: 8px; background: rgba(255,107,107,.12); border: 1px solid rgba(255,107,107,.4); color: #ffb3b3; }
    .srv-alert.ok { background: rgba(51,255,136,.10); border-color: rgba(51,255,136,.35); color: #9ff7c2; }
    </style>
    <div class="srv-dialog">
        <div class="srv-bar">
            <span class="srv-dot r"></span><span class="srv-dot y"></span><span class="srv-dot g"></span>
            <span class="srv-bar-title">server@school:~$ status --connections --live</span>
            <button type="button" class="srv-bar-btn" onclick="refreshServerMonitor()" title="Refresh now" aria-label="Refresh"><span class="mi mi-sync"></span></button>
            <button type="button" class="srv-bar-btn" onclick="closeServerMonitor()" title="Close" aria-label="Close"><span class="mi mi-close"></span></button>
        </div>
        <div class="srv-term" id="srvTerm">
            <div class="srv-line srv-dim">Connecting to server monitor…</div>
        </div>
        <div class="srv-foot">
            <span id="srvStatus">initialising…</span>
            <span class="srv-dim">auto-refresh every 5s</span>
        </div>
    </div>
</div>

<script>
(function () {
    var URL = 'server_status';
    var CSRF = '<?php echo Security::generateCSRFToken(); ?>';
    var timer = null;
    var busy = false;

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];
        });
    }

    function renderInfo(info, school, net) {
        var html = '<div class="srv-kv">'
            + '<span class="k">host</span><span class="v">' + esc(info.hostname) + '</span>'
            + '<span class="k">address</span><span class="v">' + esc(info.url) + '</span>'
            + '<span class="k">server</span><span class="v">' + esc(info.server) + '</span>'
            + '<span class="k">php</span><span class="v">' + esc(info.php) + '</span>'
            + '<span class="k">os</span><span class="v">' + esc(info.os) + '</span>'
            + '<span class="k">time</span><span class="v">' + esc(info.time) + '</span>';
        if (school) {
            html += '<span class="k">school</span><span class="v">' + esc(school)
                 + ' <span class="srv-dim">(this school only)</span></span>';
        }
        html += '</div>';
        if (net) {
            var lan = net.lan
                ? '<span class="srv-net-badge up">LAN UP</span>'
                : '<span class="srv-net-badge down">LAN?</span>';
            var inet = net.internet
                ? '<span class="srv-net-badge up">INTERNET UP</span>'
                : '<span class="srv-net-badge down">NO INTERNET</span>';
            var sms = net.sms_ready
                ? '<span class="srv-ok">SMS ready</span>'
                : '<span class="srv-warn">SMS will fail</span>';
            html += '<div class="srv-kv"><span class="k">network</span><span class="v">'
                 + lan + inet + sms
                 + '<span class="srv-dim"> &nbsp;checked ' + esc(net.checked_ago) + '</span></span></div>';
        }
        return html;
    }

    function renderConnections(list) {
        if (!list.length) {
            return '<div class="srv-line srv-dim">No devices have connected yet.</div>';
        }
        var html = '';
        list.forEach(function (c) {
            var badge = c.revoked ? '<span class="srv-badge rev">DISCONNECTED</span>'
                     : (c.online ? '<span class="srv-badge on">ONLINE</span>'
                                 : '<span class="srv-badge off">IDLE</span>');
            var name = esc(c.user) + (c.username && c.username !== c.user ? ' <span class="srv-dim">(' + esc(c.username) + ')</span>' : '');
            var actions;
            if (c.self) {
                actions = '<span class="srv-dim" style="font-size:11px;">this device</span>';
            } else if (c.revoked) {
                actions = '<button type="button" class="srv-act recon" onclick="serverMonitorAct(\'reconnect\',' + c.id + ')"><span class="mi mi-play_arrow"></span>Reconnect</button>';
            } else {
                actions = '<button type="button" class="srv-act disc" onclick="serverMonitorAct(\'disconnect\',' + c.id + ')"><span class="mi mi-logout"></span>Disconnect</button>';
            }
            html += '<div class="srv-dev">'
                + '<div class="srv-dev-head">' + badge
                + '<span class="srv-dev-name">' + name + '</span>'
                + '<span class="srv-dim">' + esc(c.role) + '</span>'
                + '<span class="srv-dev-actions">' + actions + '</span></div>'
                + '<div class="srv-dev-meta">'
                + '<span>IP ' + esc(c.ip) + '</span>'
                + '<span>' + esc(c.device) + '</span>'
                + '<span>seen ' + esc(c.last_seen_ago) + '</span>'
                + '</div></div>';
        });
        return html;
    }

    function paint(data) {
        var term = document.getElementById('srvTerm');
        var alert = '';
        if (data.net && !data.net.internet) {
            alert = '<div class="srv-alert">No internet access detected on the server — SMS messages cannot be sent until the connection is restored.</div>';
        } else if (data.net && data.net.internet) {
            alert = '<div class="srv-alert ok">Internet reachable — SMS gateway ' + esc(data.net.gateway) + ' is available.</div>';
        }

        term.innerHTML = '<div class="srv-line srv-ok">$ status --connections</div>'
            + renderInfo(data.server, data.school, data.net)
            + '<div class="srv-sep"></div>'
            + alert
            + '<div class="srv-line"><span class="srv-ok">' + data.online + '</span> online &middot; '
            + data.total + ' tracked</div><div style="height:8px"></div>'
            + renderConnections(data.connections);

        var st = document.getElementById('srvStatus');
        st.textContent = 'updated ' + data.generated_at + ' · ' + data.online + ' online / ' + data.total + ' devices';
        st.className = data.online > 0 ? 'srv-ok' : '';
    }

    function load() {
        if (busy) { return; }
        busy = true;
        fetch(URL + '?action=list', { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data && data.success) { paint(data); }
                else { document.getElementById('srvStatus').textContent = (data && data.error) || 'Monitor unavailable.'; }
            })
            .catch(function () {
                document.getElementById('srvStatus').textContent = 'Connection to monitor failed.';
            })
            .then(function () { busy = false; });
    }

    window.openServerMonitor = function () {
        document.getElementById('serverMonitorModal').classList.add('open');
        load();
        if (timer) { clearInterval(timer); }
        timer = setInterval(load, 5000);
    };

    window.closeServerMonitor = function () {
        document.getElementById('serverMonitorModal').classList.remove('open');
        if (timer) { clearInterval(timer); timer = null; }
    };

    window.refreshServerMonitor = load;

    window.serverMonitorAct = function (action, id) {
        var msg = action === 'disconnect'
            ? 'Disconnect this device? It will be signed out immediately.'
            : 'Reconnect this device so it can sign in again?';
        if (!window.confirm(msg)) { return; }

        var body = new URLSearchParams();
        body.append('action', action);
        body.append('id', id);
        body.append('csrf_token', CSRF);

        fetch(URL, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: body.toString()
        })
        .then(function (r) { return r.json(); })
        .then(function (data) {
            if (!data.success) { alert(data.error || 'Action failed.'); }
            load();
        })
        .catch(function () { alert('Action failed — could not reach the server.'); });
    };

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && document.getElementById('serverMonitorModal').classList.contains('open')) {
            window.closeServerMonitor();
        }
    });
})();
</script>

<?php include 'includes/footer.php'; ?>
