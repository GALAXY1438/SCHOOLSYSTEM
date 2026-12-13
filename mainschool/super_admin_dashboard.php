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

// Get SMS balance from API if configured
$sms_balance = null;
if ($sms_settings && !empty($sms_settings['api_key'])) {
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
</style>

<!-- Daily Backup Check (runs silently once per day) -->
<?php
require_once 'daily_backup_check.php';

?>

<!-- Dashboard Content -->
<div class="dashboard-header" style="margin-bottom: 24px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
    <p style="color: var(--text-secondary); font-size: 14px; margin: 0;">Welcome back, <?php echo htmlspecialchars($_SESSION['full_name']); ?>! Here's what's happening in your school today.</p>
    
    <div style="display: flex; gap: 12px; align-items: center;">
        <!-- Install App Button (PWA) -->
        <button id="installButton" style="display: none; align-items: center; gap: 8px; padding: 10px 20px; background: #1976d2; color: white; border: none; border-radius: 4px; font-weight: 500; cursor: pointer; box-shadow: 0 2px 4px rgba(0,0,0,0.2); transition: all 0.2s;">
            <span class="material-icons" style="font-size: 20px;">get_app</span>
            <span>Install App</span>
        </button>
        
        <!-- Activate Subscription Button -->
        <button onclick="openSubscriptionModal()" style="display: flex; align-items: center; gap: 8px; padding: 10px 20px; background: #1976d2; color: white; border: none; border-radius: 4px; font-weight: 500; cursor: pointer; box-shadow: 0 2px 4px rgba(0,0,0,0.2); transition: all 0.2s;">
            <span class="material-icons" style="font-size: 20px;">card_membership</span>
            <span><?php echo $is_expired ? 'Renew Subscription' : 'Activate Subscription'; ?></span>
        </button>
        
        <!-- SMS Credits Button -->
        <button onclick="window.location.href='sms.php'" style="display: flex; align-items: center; gap: 8px; padding: 10px 20px; background: #2e7d32; color: white; border: none; border-radius: 4px; font-weight: 500; cursor: pointer; box-shadow: 0 2px 4px rgba(0,0,0,0.2); transition: all 0.2s;">
            <span class="material-icons" style="font-size: 20px;">account_balance_wallet</span>
            <span>SMS Credits (<?php echo number_format($school_sms_balance); ?>)</span>
        </button>
    </div>
</div>

<!-- Statistics Cards -->
<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-header">
            <div class="stat-content">
                <h3>Total Users</h3>
                <div class="stat-value"><?php echo number_format($stats['total_users']); ?></div>
                <div class="stat-change">
                    <span class="material-icons">trending_up</span>
                    <span>Active system users</span>
                </div>
            </div>
            <div class="stat-icon primary">
                <span class="material-icons">people</span>
            </div>
        </div>
    </div>
    
    <div class="stat-card">
        <div class="stat-header">
            <div class="stat-content">
                <h3>Teachers</h3>
                <div class="stat-value"><?php echo number_format($stats['total_teachers']); ?></div>
                <div class="stat-change">
                    <span class="material-icons">trending_up</span>
                    <span>Active teachers</span>
                </div>
            </div>
            <div class="stat-icon success">
                <span class="material-icons">school</span>
            </div>
        </div>
    </div>
    
    <div class="stat-card">
        <div class="stat-header">
            <div class="stat-content">
                <h3>Students</h3>
                <div class="stat-value"><?php echo number_format($stats['total_students']); ?></div>
                <div class="stat-change">
                    <span class="material-icons">trending_up</span>
                    <span>Enrolled students</span>
                </div>
            </div>
            <div class="stat-icon warning">
                <span class="material-icons">groups</span>
            </div>
        </div>
    </div>
    
    <div class="stat-card">
        <div class="stat-header">
            <div class="stat-content">
                <h3>Parents</h3>
                <div class="stat-value"><?php echo number_format($stats['total_parents']); ?></div>
                <div class="stat-change">
                    <span class="material-icons">trending_up</span>
                    <span>Registered parents</span>
                </div>
            </div>
            <div class="stat-icon error">
                <span class="material-icons">family_restroom</span>
            </div>
        </div>
    </div>
</div>

<!-- Quick Actions -->
<div class="actions-grid">
    <a href="students.php" class="action-card">
        <div class="action-icon">
            <span class="material-icons">groups</span>
        </div>
        <div class="action-content">
            <h4>Manage Students</h4>
            <p>Student enrollment and records</p>
        </div>
    </a>
    
    <a href="teachers.php" class="action-card">
        <div class="action-icon">
            <span class="material-icons">people</span>
        </div>
        <div class="action-content">
            <h4>Manage Teachers</h4>
            <p>Teacher profiles and assignments</p>
        </div>
    </a>
    
    <a href="classes.php" class="action-card">
        <div class="action-icon">
            <span class="material-icons">school</span>
        </div>
        <div class="action-content">
            <h4>Manage Classes</h4>
            <p>Class setup and assignments</p>
        </div>
    </a>
    
    <a href="finance.php" class="action-card">
        <div class="action-icon">
            <span class="material-icons">account_balance_wallet</span>
        </div>
        <div class="action-content">
            <h4>Finance</h4>
            <p>Fee management and payments</p>
        </div>
    </a>
    
    <a href="reports.php" class="action-card">
        <div class="action-icon">
            <span class="material-icons">print</span>
        </div>
        <div class="action-content">
            <h4>Reports</h4>
            <p>Analytics and reports</p>
        </div>
    </a>
    
    <a href="timetable.php" class="action-card">
        <div class="action-icon">
            <span class="material-icons">schedule</span>
        </div>
        <div class="action-content">
            <h4>Timetable</h4>
            <p>Class scheduling and management</p>
        </div>
    </a>
    
    <a href="payment_settings.php" class="action-card">
        <div class="action-icon">
            <span class="material-icons">payment</span>
        </div>
        <div class="action-content">
            <h4>Payment Settings</h4>
            <p>Configure M-Pesa paybill and account</p>
        </div>
    </a>
    
    <a href="school_resources.php" class="action-card">
        <div class="action-icon">
            <span class="material-icons">library_books</span>
        </div>
        <div class="action-content">
            <h4>School Resources</h4>
            <p>Videos, books, gallery, history & awards</p>
        </div>
    </a>
</div>

<!-- Dashboard Analytics Graphs -->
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
<div id="subscriptionModal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 9999; align-items: center; justify-content: center;">
    <div style="background: white; border-radius: 8px; max-width: 600px; width: 90%; max-height: 90vh; overflow-y: auto; box-shadow: 0 8px 32px rgba(0,0,0,0.3);">
        <div style="background: #1976d2; color: white; padding: 24px; display: flex; justify-content: space-between; align-items: center;">
            <div style="display: flex; align-items: center; gap: 12px;">
                <span class="material-icons" style="font-size: 32px;">card_membership</span>
                <div>
                    <h3 style="margin: 0; font-size: 20px; font-weight: 500;">Activate Subscription</h3>
                    <p style="margin: 0; font-size: 13px; opacity: 0.9;">Pay your termly subscription to continue using the system</p>
                </div>
            </div>
            <button onclick="closeSubscriptionModal()" style="background: none; border: none; color: white; cursor: pointer; padding: 8px;">
                <span class="material-icons">close</span>
            </button>
        </div>
        
        <div style="padding: 32px 24px;">
            <div style="background: #e3f2fd; padding: 20px; border-radius: 8px; margin-bottom: 24px; border-left: 4px solid #1976d2;">
                <h4 style="margin: 0 0 12px 0; color: #1976d2; font-size: 16px; font-weight: 500;">Subscription Details</h4>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px; font-size: 14px;">
                    <div>
                        <strong style="color: #5f6368;">Package:</strong>
                        <div style="color: #202124; font-weight: 500; margin-top: 4px;">Termly Subscription</div>
                    </div>
                    <div>
                        <strong style="color: #5f6368;">Amount:</strong>
                        <div style="color: #202124; font-weight: 500; margin-top: 4px; font-size: 18px;">KES 1</div>
                    </div>
                    <?php if ($subscription_expiry): ?>
                    <div>
                        <strong style="color: #5f6368;">Current Expiry:</strong>
                        <div style="color: <?php echo $is_expired ? '#d32f2f' : '#202124'; ?>; font-weight: 500; margin-top: 4px;">
                            <?php echo date('d M Y', strtotime($subscription_expiry)); ?>
                        </div>
                    </div>
                    <div>
                        <strong style="color: #5f6368;">Status:</strong>
                        <div style="color: <?php echo $is_expired ? '#d32f2f' : '#1976d2'; ?>; font-weight: 500; margin-top: 4px;">
                            <?php echo $is_expired ? 'Expired' : 'Active'; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <form method="POST" action="subscription_payment.php" id="subscriptionPaymentForm">
                <div style="margin-bottom: 20px;">
                    <label style="display: block; font-size: 12px; font-weight: 500; color: rgba(0,0,0,0.6); margin-bottom: 8px; text-transform: uppercase;">Phone Number (MPESA)</label>
                    <div style="position: relative;">
                        <span class="material-icons" style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: rgba(0,0,0,0.54); font-size: 20px;">phone</span>
                        <input type="text" name="phone_number" placeholder="0712345678" required pattern="[0-9]{10}" 
                               style="width: 100%; padding: 16px 16px 16px 44px; border: 1px solid #e0e0e0; border-radius: 4px; font-size: 16px; background: #fafafa;">
                    </div>
                </div>
                
                <div style="margin-bottom: 20px;">
                    <label style="display: block; font-size: 12px; font-weight: 500; color: rgba(0,0,0,0.6); margin-bottom: 8px; text-transform: uppercase;">Subscription Period</label>
                    <div style="position: relative;">
                        <span class="material-icons" style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: rgba(0,0,0,0.54); font-size: 20px;">event</span>
                        <select name="subscription_period" required onchange="updateAmount(this.value)"
                                style="width: 100%; padding: 16px 16px 16px 44px; border: 1px solid #e0e0e0; border-radius: 4px; font-size: 16px; background: #fafafa; cursor: pointer; appearance: none;">
                            <option value="1">1 Term (3 Months) - KES 1</option>
                            <option value="3">3 Terms (1 Year) - KES 3</option>
                        </select>
                    </div>
                </div>
                
                <input type="hidden" name="amount" id="subscription_amount" value="1">
                
                <button type="submit" style="width: 100%; padding: 16px; background: #1976d2; color: white; border: none; border-radius: 4px; font-size: 16px; font-weight: 500; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.2); margin-bottom: 12px;">
                    <span class="material-icons">send</span>
                    Pay via MPESA
                </button>
                
                <!-- Manual Payment Option -->
                <div style="text-align: center; margin: 16px 0;">
                    <p style="margin: 0 0 8px 0; color: #666; font-size: 14px;">OR</p>
                </div>
                
                <button type="button" onclick="showSubscriptionManualPayment()" style="width: 100%; padding: 16px; background: #1976d2; color: white; border: none; border-radius: 4px; font-size: 16px; font-weight: 500; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.2);">
                    <span class="material-icons">account_balance</span>
                    Pay Manually via Till
                </button>
            </form>
        </div>
    </div>
</div>

<!-- Expiry Blocker Modal (Shows when expired) -->
<?php if ($is_expired): ?>
<div id="expiryBlockerModal" style="display: flex; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.9); z-index: 10000; align-items: center; justify-content: center;">
    <div style="background: white; border-radius: 8px; max-width: 500px; width: 90%; box-shadow: 0 8px 32px rgba(0,0,0,0.5);">
        <div style="background: linear-gradient(135deg, #d32f2f 0%, #c62828 100%); color: white; padding: 24px; text-align: center;">
            <span class="material-icons" style="font-size: 64px; display: block; margin-bottom: 12px;">lock</span>
            <h2 style="margin: 0; font-size: 24px; font-weight: 500;">Subscription Expired</h2>
        </div>
        
        <div style="padding: 32px 24px; text-align: center;">
            <p style="font-size: 16px; color: #5f6368; margin-bottom: 24px;">
                Your subscription expired <strong style="color: #d32f2f;"><?php echo abs($days_remaining); ?> days ago</strong>. 
                Please renew your subscription to continue using the system.
            </p>
            
            <div style="background: #ffebee; padding: 16px; border-radius: 8px; margin-bottom: 24px; border-left: 4px solid #d32f2f;">
                <p style="margin: 0; font-size: 14px; color: #c62828;">
                    <strong>Expiry Date:</strong> <?php echo date('d M Y', strtotime($subscription_expiry)); ?>
                </p>
            </div>
            
            <button onclick="openSubscriptionModal()" style="width: 100%; padding: 16px; background: #1976d2; color: white; border: none; border-radius: 4px; font-size: 16px; font-weight: 500; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.2); margin: 0 auto;">
                <span class="material-icons">payment</span>
                Renew Subscription Now
            </button>
            
            <p style="margin-top: 16px; font-size: 12px; color: #9e9e9e;">
                Contact support if you need assistance
            </p>
        </div>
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
        <div style="text-align: center; padding: 20px;">
            <div style="background: #e3f2fd; width: 80px; height: 80px; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 24px;">
                <span class="material-icons" style="font-size: 40px; color: #1976d2;">account_balance</span>
            </div>
            <h4 style="margin: 0 0 16px 0; font-size: 20px; color: #202124; font-weight: 500;">Manual Payment Instructions</h4>
            
            <div style="background: #f8f9fa; border-radius: 8px; padding: 24px; margin-bottom: 24px; text-align: left;">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; padding-bottom: 16px; border-bottom: 1px solid #e0e0e0;">
                    <div>
                        <strong style="color: #1976d2;">Package:</strong>
                        <div style="font-size: 16px; font-weight: 500; color: #202124;">${selectedOption.text}</div>
                    </div>
                    <div style="text-align: right;">
                        <strong style="color: #1976d2;">Amount:</strong>
                        <div style="font-size: 20px; font-weight: 700; color: #1976d2;">KES ${amount}</div>
                    </div>
                </div>
                
                <div style="margin-bottom: 20px;">
                    <h5 style="margin: 0 0 12px 0; font-size: 16px; font-weight: 500; color: #202124; display: flex; align-items: center; gap: 8px;">
                        <span class="material-icons" style="color: #4caf50;">payment</span>
                        Payment Instructions
                    </h5>
                    <ol style="margin: 0; padding-left: 20px; color: #5f6368; line-height: 1.6;">
                        <li>Go to M-PESA on your phone</li>
                        <li>Select "Lipa na M-PESA"</li>
                        <li>Select "Buy Goods and Services"</li>
                        <li>Enter Till Number: <strong style="color: #202124; background: #e3f2fd; padding: 2px 6px; border-radius: 4px; font-family: monospace;">4086450</strong></li>
                        <li>Enter Amount: <strong style="color: #202124;">KES ${amount}</strong></li>
                        <li>Enter your M-PESA PIN</li>
                        <li>Confirm the payment</li>
                    </ol>
                </div>
                
                <div style="background: #e3f2fd; border-left: 4px solid #1976d2; padding: 16px; border-radius: 4px; margin-bottom: 20px;">
                    <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 8px;">
                        <span class="material-icons" style="color: #1976d2; font-size: 20px;">info</span>
                        <strong style="color: #1976d2;">Important</strong>
                    </div>
                    <p style="margin: 0; color: #5f6368; font-size: 14px; line-height: 1.5;">
                        After making the payment, please contact us with your M-PESA confirmation message to activate your subscription.
                    </p>
                </div>
                
                <div style="background: #e3f2fd; border-left: 4px solid #1976d2; padding: 16px; border-radius: 4px;">
                    <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 8px;">
                        <span class="material-icons" style="color: #1976d2; font-size: 20px;">contact_phone</span>
                        <strong style="color: #4caf50;">Contact Information</strong>
                    </div>
                    <div style="color: #5f6368; font-size: 14px; line-height: 1.6;">
                        <div style="margin-bottom: 4px;">
                            <strong>Phone:</strong> <a href="tel:0706039116" style="color: #1976d2; text-decoration: none;">0706039116</a>
                        </div>
                        <div>
                            <strong>Email:</strong> <a href="mailto:dantech1438@gmail.com" style="color: #1976d2; text-decoration: none;">dantech1438@gmail.com</a>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- M-PESA Reference Code Input -->
            <div style="margin-bottom: 24px;">
                <label style="display: block; font-size: 14px; font-weight: 500; color: #202124; margin-bottom: 8px;">
                    <span class="material-icons" style="font-size: 18px; vertical-align: middle; margin-right: 8px; color: #4caf50;">receipt</span>
                    M-PESA Reference Code (Optional)
                </label>
                <div style="position: relative;">
                    <input type="text" id="subscription_mpesa_reference" placeholder="e.g. QHJ7K8L9M0" 
                           style="width: 100%; padding: 12px 16px 12px 44px; border: 1px solid #e0e0e0; border-radius: 4px; font-size: 14px; background: #fafafa; font-family: monospace;">
                    <span class="material-icons" style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: rgba(0,0,0,0.54); font-size: 20px;">confirmation_number</span>
                </div>
                <p style="margin: 8px 0 0 0; font-size: 12px; color: #5f6368;">
                    Paste your M-PESA confirmation code here after making the payment
                </p>
            </div>
            
            <div style="display: flex; gap: 12px; justify-content: center;">
                <button type="button" onclick="closeSubscriptionModal()" style="padding: 12px 24px; background: #f5f5f5; color: #202124; border: none; border-radius: 4px; font-size: 14px; font-weight: 500; cursor: pointer; display: flex; align-items: center; gap: 8px;">
                    <span class="material-icons">close</span>
                    Close
                </button>
                <button type="button" onclick="copySubscriptionTillNumber()" style="padding: 12px 24px; background: #1976d2; color: white; border: none; border-radius: 4px; font-size: 14px; font-weight: 500; cursor: pointer; display: flex; align-items: center; gap: 8px;">
                    <span class="material-icons">content_copy</span>
                    Copy Till Number
                </button>
                <button type="button" onclick="submitManualSubscriptionPayment()" style="padding: 12px 24px; background: #1976d2; color: white; border: none; border-radius: 4px; font-size: 14px; font-weight: 500; cursor: pointer; display: flex; align-items: center; gap: 8px;">
                    <span class="material-icons">send</span>
                    Submit Payment
                </button>
            </div>
        </div>
    `;
}

function copySubscriptionTillNumber() {
    const tillNumber = '4086450';
    
    // Try to copy to clipboard
    if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(tillNumber).then(function() {
            showSubscriptionCopySuccess();
        }).catch(function() {
            fallbackCopySubscriptionTillNumber(tillNumber);
        });
    } else {
        fallbackCopySubscriptionTillNumber(tillNumber);
    }
}

function fallbackCopySubscriptionTillNumber(text) {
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
        showSubscriptionCopySuccess();
    } catch (err) {
        console.error('Fallback: Oops, unable to copy', err);
        alert('Till Number: 4086450\n\nPlease copy this manually.');
    }
    
    document.body.removeChild(textArea);
}

function showSubscriptionCopySuccess() {
    const button = event.target.closest('button');
    const originalContent = button.innerHTML;
    
    button.innerHTML = '<span class="material-icons">check</span>Copied!';
    button.style.background = '#4caf50';
    
    setTimeout(function() {
        button.innerHTML = originalContent;
        button.style.background = '#1976d2';
    }, 2000);
}

function submitManualSubscriptionPayment() {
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
    const submitBtn = event.target;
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
                <div style="text-align: center; padding: 40px 20px;">
                    <div style="background: #e3f2fd; width: 80px; height: 80px; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 24px;">
                        <span class="material-icons" style="font-size: 40px; color: #1976d2;">check_circle</span>
                    </div>
                    <h4 style="margin: 0 0 16px 0; font-size: 20px; color: #202124; font-weight: 500;">Payment Submitted Successfully!</h4>
                    <p style="margin: 0 0 24px 0; color: #5f6368; font-size: 14px; line-height: 1.5;">
                        Your manual payment has been submitted for verification. You will be contacted shortly to confirm and activate your subscription.
                    </p>
                    <div style="background: #e3f2fd; padding: 16px; border-radius: 8px; margin-bottom: 24px;">
                        <p style="margin: 0; font-size: 14px; color: #1976d2;">
                            <strong>Reference:</strong> ${referenceCode}<br>
                            <strong>Package:</strong> ${selectedOption.text}<br>
                            <strong>Amount:</strong> KES ${amount}
                        </p>
                    </div>
                    <button type="button" onclick="closeSubscriptionModal(); location.reload();" style="padding: 12px 24px; background: #4caf50; color: white; border: none; border-radius: 4px; font-size: 14px; font-weight: 500; cursor: pointer;">
                        Close & Refresh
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
<?php if (isset($_GET['payment_ref']) && $_GET['payment_type'] === 'subscription'): ?>
document.addEventListener('DOMContentLoaded', function() {
    openSubscriptionModal();
    showPaymentStatus('<?php echo $_GET['payment_ref']; ?>', 'subscription');
});
<?php endif; ?>

// Check if payment was just initiated
<?php if (isset($_GET['payment_ref']) && $_GET['payment_type'] === 'subscription'): ?>
document.addEventListener('DOMContentLoaded', function() {
    openSubscriptionModal();
    showPaymentStatus('<?php echo $_GET['payment_ref']; ?>', 'subscription');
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
