<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';
require_once 'includes/sms_balance_helper.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$message = '';
$message_type = '';

// Handle mark as read
if (isset($_GET['mark_read'])) {
    $notification_id = (int)$_GET['mark_read'];
    try {
        $stmt = $db->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND (user_id = ? OR user_id IS NULL)");
        $stmt->execute([$notification_id, $_SESSION['user_id']]);
        header('Location: admin_notifications');
        exit;
    } catch (Exception $e) {
        $message = "Error: " . $e->getMessage();
        $message_type = 'error';
    }
}

// Handle mark all as read
if (isset($_GET['mark_all_read'])) {
    try {
        $stmt = $db->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? OR user_id IS NULL");
        $stmt->execute([$_SESSION['user_id']]);
        $message = "All notifications marked as read!";
        $message_type = 'success';
    } catch (Exception $e) {
        $message = "Error: " . $e->getMessage();
        $message_type = 'error';
    }
}

// Handle delete all notifications
if (isset($_GET['delete_all'])) {
    try {
        $stmt = $db->prepare("DELETE FROM notifications WHERE user_id = ? OR user_id IS NULL");
        $stmt->execute([$_SESSION['user_id']]);
        $message = "All notifications deleted!";
        $message_type = 'success';
    } catch (Exception $e) {
        $message = "Error: " . $e->getMessage();
        $message_type = 'error';
    }
}

// Handle delete notification
if (isset($_GET['delete'])) {
    $notification_id = (int)$_GET['delete'];
    try {
        $stmt = $db->prepare("DELETE FROM notifications WHERE id = ? AND (user_id = ? OR user_id IS NULL)");
        $stmt->execute([$notification_id, $_SESSION['user_id']]);
        $message = "Notification deleted!";
        $message_type = 'success';
    } catch (Exception $e) {
        $message = "Error: " . $e->getMessage();
        $message_type = 'error';
    }
}

// Get all notifications for current user
try {
    $stmt = $db->prepare("
        SELECT * FROM notifications 
        WHERE user_id = ? OR user_id IS NULL
        ORDER BY created_at DESC
    ");
    $stmt->execute([$_SESSION['user_id']]);
    $notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $notifications = [];
    $message = "Error loading notifications. Please run setup script.";
    $message_type = 'error';
}

// Get SMS balance
$sms_balance = null;
$sms_balance_error = null;
$sms_settings = null;

// Get SMS settings from api_settings table
try {
    $stmt = $db->prepare("SELECT * FROM api_settings WHERE api_type = 'sms' LIMIT 1");
    $stmt->execute();
    $sms_settings = $stmt->fetch(PDO::FETCH_ASSOC);

    // Use the configured provider (own vs system) for the balance lookup
    require_once 'includes/sms_helper.php';
    $sms_ready = $sms_settings && (sms_delivery_mode($sms_settings) === 'own'
        ? (($_SESSION['own_sms_api_key'] ?? ($sms_settings['own_api_key'] ?? '')) !== '')
        : !empty($sms_settings['api_key']));

    if ($sms_ready) {
        try {
            $sms = sms_gateway($sms_settings);
            $balance_result = $sms->getBalance();
            if ($balance_result['success']) {
                $sms_balance = $balance_result['balance'];
            } else {
                $sms_balance_error = $balance_result['message'] ?? 'Unable to retrieve balance';
            }
        } catch (Exception $e) {
            $sms_balance_error = 'Error: ' . $e->getMessage();
        }
    } else {
        $sms_balance_error = 'SMS not configured';
    }
} catch (Exception $e) {
    $sms_balance_error = 'SMS settings not found';
}

// Which provider the balance came from (mirrors the Settings page)
$sms_balance_caption = (($sms_settings['sms_mode'] ?? 'system') === 'own') ? 'Own provider' : 'System credits';

// Count unread notifications
$unread_count = count(array_filter($notifications, fn($n) => !$n['is_read']));

$page_title = "Admin Notifications";
include 'includes/header.php';
?>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

.notifications-page {
    background: #f5f5f5;
    min-height: 100vh;
    padding: 24px;
}

.page-header {
    background: linear-gradient(135deg, #1976d2 0%, #1565c0 100%);
    padding: 32px 24px;
    color: white;
    border-radius: 8px;
    margin-bottom: 24px;
    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
}

.page-title {
    font-size: 28px;
    font-weight: 500;
    margin: 0 0 8px 0;
}

.page-subtitle {
    font-size: 16px;
    opacity: 0.9;
    margin: 0;
}

.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
    gap: 20px;
    margin-bottom: 24px;
}

.stat-card {
    background: white;
    padding: 24px;
    border-radius: 8px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    border-left: 4px solid #1976d2;
    transition: all 0.3s;
}

.stat-card:hover {
    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
    transform: translateY(-2px);
}

.stat-card.sms { border-left-color: #2e7d32; }
.stat-card.unread { border-left-color: #f57c00; }
.stat-card.total { border-left-color: #1976d2; }

.stat-header {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 16px;
}

.stat-icon {
    width: 48px;
    height: 48px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
}

.stat-icon.blue { background: #e3f2fd; color: #1976d2; }
.stat-icon.green { background: #e8f5e9; color: #2e7d32; }
.stat-icon.orange { background: #fff3e0; color: #f57c00; }

.stat-value {
    font-size: 36px;
    font-weight: 500;
    color: #202124;
    margin-bottom: 4px;
}

.stat-label {
    font-size: 14px;
    color: #5f6368;
}

.actions-bar {
    background: white;
    padding: 16px 24px;
    border-radius: 8px;
    margin-bottom: 24px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
}

.btn {
    padding: 10px 20px;
    border: none;
    border-radius: 4px;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    text-decoration: none;
    transition: all 0.2s;
}

.btn-primary {
    background: #1976d2;
    color: white;
}

.btn-primary:hover {
    background: #1565c0;
    box-shadow: 0 2px 8px rgba(25, 118, 210, 0.3);
}

.btn-success {
    background: #2e7d32;
    color: white;
}

.btn-success:hover {
    background: #1b5e20;
}

.btn-outlined {
    background: transparent;
    color: #5f6368;
    border: 1px solid #dadce0;
}

.btn-outlined:hover {
    background: #f8f9fa;
}

.notifications-container {
    background: white;
    border-radius: 8px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    overflow: hidden;
}

.notification-item {
    padding: 20px 24px;
    border-bottom: 1px solid #f0f0f0;
    display: flex;
    gap: 16px;
    transition: all 0.2s;
}

.notification-item:hover {
    background: #f8f9fa;
}

.notification-item:last-child {
    border-bottom: none;
}

.notification-item.unread {
    background: #e3f2fd;
    border-left: 4px solid #1976d2;
}

.notification-icon {
    width: 48px;
    height: 48px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.notification-icon.success { background: #e8f5e9; color: #2e7d32; }
.notification-icon.info { background: #e3f2fd; color: #1976d2; }
.notification-icon.warning { background: #fff3e0; color: #f57c00; }
.notification-icon.error { background: #ffebee; color: #d32f2f; }

.notification-content {
    flex: 1;
}

.notification-title {
    font-size: 16px;
    font-weight: 500;
    color: #202124;
    margin: 0 0 8px 0;
}

.notification-message {
    font-size: 14px;
    color: #5f6368;
    margin: 0 0 8px 0;
    line-height: 1.5;
}

.notification-time {
    font-size: 12px;
    color: #9aa0a6;
}

.notification-actions {
    display: flex;
    gap: 8px;
    align-items: center;
}

.btn-icon {
    padding: 8px;
    border-radius: 50%;
    width: 40px;
    height: 40px;
    display: flex;
    align-items: center;
    justify-content: center;
}

.empty-state {
    text-align: center;
    padding: 80px 20px;
}

.empty-state .mi {
    font-size: 80px;
    color: #e0e0e0;
    margin-bottom: 16px;
}

.alert {
    padding: 16px 24px;
    border-radius: 8px;
    margin-bottom: 24px;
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

@media (max-width: 768px) {
    .notifications-page {
        padding: 16px;
    }
    
    .stats-grid {
        grid-template-columns: 1fr;
    }
    
    .actions-bar {
        flex-direction: column;
        align-items: stretch;
    }
    
    .notification-item {
        flex-direction: column;
    }
}

/* Compact monochrome layout */
.notifications-page { background: var(--mono-bg) !important; padding: 0 !important; }
.page-header {
    background: var(--mono-surface) !important;
    background-image: none !important;
    color: var(--mono-text) !important;
    padding: 16px 18px !important;
    border: 1px solid var(--mono-border) !important;
    border-radius: 10px !important;
    box-shadow: none !important;
    margin-bottom: 14px !important;
}
.page-title { font-size: 20px !important; font-weight: 600 !important; color: var(--mono-text) !important; margin: 0 0 2px !important; }
.page-subtitle { font-size: 12.5px !important; color: var(--mono-muted) !important; opacity: 1 !important; }
.stats-grid { grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)) !important; gap: 10px !important; margin-bottom: 14px !important; }
.stat-card {
    padding: 12px 14px !important;
    border: 1px solid var(--mono-border) !important;
    border-left-width: 1px !important;
    border-radius: 10px !important;
    background: var(--mono-surface) !important;
    box-shadow: none !important;
}
.stat-card:hover { box-shadow: none !important; transform: none !important; }
.stat-header { gap: 8px !important; margin-bottom: 8px !important; }
.stat-icon { width: 30px !important; height: 30px !important; border-radius: 8px !important; background: var(--mono-solid) !important; color: var(--mono-on-solid) !important; }
.stat-icon .mi { font-size: 16px !important; color: var(--mono-on-solid) !important; }
.stat-value { font-size: 24px !important; font-weight: 600 !important; color: var(--mono-text) !important; margin-bottom: 2px !important; }
.stat-label { font-size: 12px !important; color: var(--mono-muted) !important; }
.stat-status { display: inline-flex; align-items: center; gap: 5px; font-size: 12px !important; color: var(--mono-text-2) !important; }
.stat-status .mi { font-size: 14px !important; }
.stat-link { display: inline-flex; align-items: center; gap: 5px; font-size: 12px !important; color: var(--mono-text) !important; text-decoration: underline; margin-top: 4px; }
.actions-bar {
    background: var(--mono-surface) !important;
    padding: 12px 16px !important;
    border: 1px solid var(--mono-border) !important;
    border-radius: 10px !important;
    box-shadow: none !important;
    margin-bottom: 14px !important;
}
.actions-bar h3 { font-size: 13px !important; font-weight: 600 !important; color: var(--mono-text) !important; text-transform: none !important; }
.btn { padding: 8px 14px !important; font-size: 12.5px !important; border-radius: 8px !important; border: 1px solid var(--mono-border) !important; }
.btn .mi { font-size: 15px !important; }
.btn-primary { background: var(--mono-solid) !important; color: var(--mono-on-solid) !important; }
.btn-primary:hover { background: var(--mono-solid) !important; opacity: .88; }
.btn-success { background: var(--mono-surface-2) !important; color: var(--mono-text) !important; }
.btn-success:hover { background: var(--mono-hover) !important; }
.btn-outlined { background: var(--mono-surface) !important; color: var(--mono-text) !important; }
.btn-outlined:hover { background: var(--mono-hover) !important; }
.btn-danger { background: #c62828 !important; color: #ffffff !important; border-color: #c62828 !important; }
.btn-danger:hover { background: #b71c1c !important; border-color: #b71c1c !important; }
.btn-danger .mi { color: #ffffff !important; }
.notifications-container { background: var(--mono-surface) !important; border: 1px solid var(--mono-border) !important; border-radius: 10px !important; box-shadow: none !important; }
.notification-item { padding: 12px 16px !important; border-bottom: 1px solid var(--mono-border) !important; gap: 12px !important; }
.notification-item:hover { background: var(--mono-hover) !important; }
.notification-item.unread { background: var(--mono-surface-2) !important; border-left: 3px solid var(--mono-solid) !important; }
.notification-icon { width: 32px !important; height: 32px !important; border-radius: 8px !important; background: var(--mono-surface-2) !important; color: var(--mono-text) !important; }
.notification-icon .mi { font-size: 17px !important; color: var(--mono-text) !important; }
.notification-title { font-size: 13.5px !important; font-weight: 600 !important; color: var(--mono-text) !important; margin: 0 0 3px !important; }
.notification-message { font-size: 12.5px !important; color: var(--mono-text-2) !important; margin: 0 0 4px !important; line-height: 1.5 !important; }
.notification-time { font-size: 11.5px !important; color: var(--mono-muted) !important; margin: 0 !important; }
.btn-icon { width: 32px !important; height: 32px !important; padding: 0 !important; border-radius: 8px !important; }
.empty-state { padding: 56px 20px !important; }
.empty-state .mi { font-size: 48px !important; color: var(--mono-border) !important; margin-bottom: 12px !important; }
.empty-state h3 { font-size: 15px !important; color: var(--mono-text) !important; }
.empty-state p { font-size: 12.5px !important; color: var(--mono-muted) !important; }
.alert { padding: 11px 16px !important; border-radius: 8px !important; font-size: 12.5px !important; margin-bottom: 14px !important; }
.alert-success { background: var(--mono-surface-2) !important; color: var(--mono-text) !important; border-left: 3px solid var(--mono-solid) !important; }
.alert-error { background: var(--mono-surface-2) !important; color: #c62828 !important; border-left: 3px solid #c62828 !important; }
</style>

<div class="notifications-page">
    <?php if ($message): ?>
    <div class="alert alert-<?php echo $message_type; ?>">
        <span class="mi <?php echo 'mi-' . ($message_type == 'success' ? 'check_circle' : 'error'); ?>"></span>
        <span><?php echo htmlspecialchars($message); ?></span>
    </div>
    <?php endif; ?>

    <div class="page-header">
        <h1 class="page-title">Admin Notifications</h1>
        <p class="page-subtitle">Stay updated with important system alerts and messages</p>
    </div>

    <!-- Statistics Cards -->
    <div class="stats-grid">
        <div class="stat-card sms">
            <div class="stat-header">
                <div class="stat-icon green">
                    <span class="mi mi-sms"></span>
                </div>
                <div>
                    <div class="stat-label">SMS Balance</div>
                </div>
            </div>
            <div class="stat-value">
                <?php echo $sms_balance !== null ? number_format($sms_balance) : 'N/A'; ?>
            </div>
            <div class="stat-label">
                <?php if ($sms_balance !== null): ?>
                    <span class="stat-status"><span class="mi mi-check_circle"></span><?php echo htmlspecialchars($sms_balance_caption); ?></span>
                <?php else: ?>
                    <span class="stat-status"><span class="mi mi-info"></span><?php echo htmlspecialchars($sms_balance_error); ?></span>
                    <br>
                    <a href="settings" class="stat-link"><span class="mi mi-settings"></span>Configure SMS</a>
                <?php endif; ?>
            </div>
        </div>

        <div class="stat-card unread">
            <div class="stat-header">
                <div class="stat-icon orange">
                    <span class="mi mi-notifications"></span>
                </div>
                <div>
                    <div class="stat-label">Unread Notifications</div>
                </div>
            </div>
            <div class="stat-value"><?php echo $unread_count; ?></div>
            <div class="stat-label">Requires attention</div>
        </div>

        <div class="stat-card total">
            <div class="stat-header">
                <div class="stat-icon blue">
                    <span class="mi mi-inbox"></span>
                </div>
                <div>
                    <div class="stat-label">Total Notifications</div>
                </div>
            </div>
            <div class="stat-value"><?php echo count($notifications); ?></div>
            <div class="stat-label">All messages</div>
        </div>
    </div>

    <!-- Actions Bar -->
    <div class="actions-bar">
        <div>
            <h3>All Notifications</h3>
        </div>
        <div style="display: flex; gap: 12px; flex-wrap: wrap;">
            <a href="recharge_sms" class="btn btn-primary">
                <span class="mi mi-add_card"></span>
                Recharge SMS
            </a>
            <?php if ($sms_balance !== null): ?>
            <a href="sms" class="btn btn-outlined">
                <span class="mi mi-sms"></span>
                Send SMS
            </a>
            <?php endif; ?>
            <?php if ($unread_count > 0): ?>
            <a href="?mark_all_read=1" class="btn btn-success">
                <span class="mi mi-done_all"></span>
                Mark All Read
            </a>
            <?php endif; ?>
            <?php if (!empty($notifications)): ?>
            <a href="?delete_all=1" class="btn btn-danger" onclick="return confirm('Delete all notifications? This cannot be undone.');">
                <span class="mi mi-delete"></span>
                Delete All
            </a>
            <?php endif; ?>
        </div>
    </div>

    <!-- Notifications List -->
    <div class="notifications-container">
        <?php if (empty($notifications)): ?>
        <div class="empty-state">
            <span class="mi mi-notifications_none"></span>
            <h3>No Notifications</h3>
            <p>You're all caught up! No notifications to display.</p>
        </div>
        <?php else: ?>
            <?php foreach ($notifications as $notification): ?>
            <?php
            $n_type = $notification['type'] ?? 'info';
            switch ($n_type) {
                case 'success': $n_icon = 'check_circle'; break;
                case 'warning': $n_icon = 'warning'; break;
                case 'error':   $n_icon = 'error'; break;
                default:        $n_icon = 'info'; break;
            }
            ?>
            <div class="notification-item <?php echo !$notification['is_read'] ? 'unread' : ''; ?>">
                <div class="notification-icon <?php echo htmlspecialchars($n_type); ?>">
                    <span class="mi mi-<?php echo $n_icon; ?>"></span>
                </div>
                
                <div class="notification-content">
                    <h4 class="notification-title"><?php echo htmlspecialchars($notification['title']); ?></h4>
                    <p class="notification-message"><?php echo htmlspecialchars($notification['message']); ?></p>
                    <p class="notification-time">
                        <?php
                        $time = strtotime($notification['created_at']);
                        $diff = time() - $time;
                        
                        if ($diff < 60) {
                            echo 'Just now';
                        } elseif ($diff < 3600) {
                            echo floor($diff / 60) . ' minutes ago';
                        } elseif ($diff < 86400) {
                            echo floor($diff / 3600) . ' hours ago';
                        } elseif ($diff < 604800) {
                            echo floor($diff / 86400) . ' days ago';
                        } else {
                            echo date('M d, Y g:i A', $time);
                        }
                        ?>
                    </p>
                </div>
                
                <div class="notification-actions">
                    <?php if (!$notification['is_read']): ?>
                    <a href="?mark_read=<?php echo $notification['id']; ?>" class="btn btn-outlined btn-icon" title="Mark as read">
                        <span class="mi mi-done"></span>
                    </a>
                    <?php endif; ?>
                    
                    <a href="?delete=<?php echo $notification['id']; ?>" class="btn btn-outlined btn-icon" title="Delete" onclick="return confirm('Delete this notification?')">
                        <span class="mi mi-delete"></span>
                    </a>
                </div>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
