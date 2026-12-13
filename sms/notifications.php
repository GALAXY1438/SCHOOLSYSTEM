<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';
require_once 'includes/sms_balance_helper.php';

requireLogin();

$db = (new Database())->connect();

$message = '';
$message_type = '';

// Handle refresh balance
if (isset($_GET['refresh_balance'])) {
    $balance_data = refreshSMSBalanceCache($db);
    header('Location: notifications.php');
    exit;
}

// Handle mark as read
if (isset($_GET['mark_read'])) {
    $notification_id = (int)$_GET['mark_read'];
    try {
        $stmt = $db->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?");
        $stmt->execute([$notification_id, $_SESSION['user_id']]);
        header('Location: notifications.php');
        exit;
    } catch (Exception $e) {
        $message = "Error: " . $e->getMessage();
        $message_type = 'error';
    }
}

// Handle mark all as read
if (isset($_GET['mark_all_read'])) {
    try {
        $stmt = $db->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $message = "All notifications marked as read!";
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
        $stmt = $db->prepare("DELETE FROM notifications WHERE id = ? AND user_id = ?");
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

// Get upcoming events (next 30 days)
try {
    $today = date('Y-m-d');
    $stmt = $db->prepare("
        SELECT * FROM calendar_events 
        WHERE event_date >= ? 
        AND event_date <= DATE_ADD(?, INTERVAL 30 DAY)
        ORDER BY event_date ASC, event_time ASC
        LIMIT 10
    ");
    $stmt->execute([$today, $today]);
    $upcoming_events = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $upcoming_events = [];
}

// Get SMS balance (only for super_admin)
$sms_balance_data = null;
if ($_SESSION['role'] == 'super_admin') {
    $sms_balance_data = getCachedSMSBalance($db);
}

// Count unread notifications
$unread_count = count(array_filter($notifications, fn($n) => !$n['is_read']));

$page_title = "Notifications";
$page_subtitle = "Stay updated with important alerts";
include 'includes/teacher_material_header.php';
?>

<style>
.notifications-container {
    max-width: 100%;
    margin: 0 auto;
}

.notifications-header {
    background: white;
    padding: 24px;
    border-radius: 8px;
    margin-bottom: 24px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.notification-card {
    background: white;
    border-radius: 8px;
    padding: 20px;
    margin-bottom: 16px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    display: flex;
    gap: 16px;
    transition: all 0.2s;
    border-left: 4px solid transparent;
}

.notification-card:hover {
    box-shadow: 0 4px 8px rgba(0,0,0,0.15);
    transform: translateY(-2px);
}

.notification-card.unread {
    background: #e8f5e9;
    border-left-color: #2e7d32;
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

.notification-icon.success {
    background: #e8f5e9;
    color: #2e7d32;
}

.notification-icon.info {
    background: #e3f2fd;
    color: #1976d2;
}

.notification-icon.warning {
    background: #fff3e0;
    color: #f57c00;
}

.notification-icon.error {
    background: #ffebee;
    color: #d32f2f;
}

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
    margin: 0;
}

.notification-actions {
    display: flex;
    gap: 8px;
    align-items: center;
}

.btn {
    padding: 8px 16px;
    border: none;
    border-radius: 4px;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    text-decoration: none;
    transition: all 0.2s;
}

.btn-primary {
    background: #2e7d32;
    color: white;
}

.btn-primary:hover {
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

.btn-icon {
    padding: 8px;
    border-radius: 50%;
}

.alert {
    padding: 16px;
    border-radius: 4px;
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
    background: white;
    border-radius: 8px;
}

.empty-state .material-icons {
    font-size: 64px;
    color: #e0e0e0;
    margin-bottom: 16px;
}

@media (max-width: 768px) {
    .notifications-header {
        flex-direction: column;
        gap: 16px;
        align-items: stretch;
    }
    
    .notification-card {
        flex-direction: column;
    }
    
    .notification-actions {
        justify-content: flex-start;
    }
}
</style>

<div class="notifications-container">
    <?php if ($message): ?>
    <div class="alert alert-<?php echo $message_type; ?>">
        <span class="material-icons"><?php echo $message_type == 'success' ? 'check_circle' : 'error'; ?></span>
        <span><?php echo htmlspecialchars($message); ?></span>
    </div>
    <?php endif; ?>

    <div class="notifications-header">
        <div>
            <h2 style="margin: 0 0 8px 0;">Notifications</h2>
            <p style="margin: 0; color: #5f6368;">
                <?php echo $unread_count; ?> unread notification<?php echo $unread_count != 1 ? 's' : ''; ?>
            </p>
        </div>
        
        <?php if ($unread_count > 0): ?>
        <a href="?mark_all_read=1" class="btn btn-primary">
            <span class="material-icons">done_all</span>
            Mark All as Read
        </a>
        <?php endif; ?>
    </div>

    <!-- SMS Balance Card (Super Admin Only) -->
    <?php if ($_SESSION['role'] == 'super_admin' && $sms_balance_data): ?>
    <div style="background: white; border-radius: 8px; padding: 24px; margin-bottom: 24px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
        <div style="display: flex; justify-content: space-between; align-items: start;">
            <div style="flex: 1;">
                <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 16px;">
                    <div style="width: 48px; height: 48px; border-radius: 50%; background: <?php echo $sms_balance_data['success'] ? '#e8f5e9' : '#ffebee'; ?>; display: flex; align-items: center; justify-content: center;">
                        <span class="material-icons" style="color: <?php echo $sms_balance_data['success'] ? '#2e7d32' : '#d32f2f'; ?>; font-size: 28px;">sms</span>
                    </div>
                    <div>
                        <h3 style="margin: 0 0 4px 0; color: #202124;">SMS Balance</h3>
                        <p style="margin: 0; font-size: 13px; color: #5f6368;">
                            <?php if (isset($sms_balance_data['cached']) && $sms_balance_data['cached']): ?>
                                Last updated: <?php echo $sms_balance_data['last_updated']; ?>
                            <?php else: ?>
                                Just updated
                            <?php endif; ?>
                        </p>
                    </div>
                </div>
                
                <?php if ($sms_balance_data['success']): ?>
                <div style="display: flex; align-items: baseline; gap: 8px; margin-bottom: 12px;">
                    <span style="font-size: 48px; font-weight: 500; color: <?php 
                        $balance = $sms_balance_data['balance'];
                        if ($balance < 500) echo '#d32f2f';
                        elseif ($balance < 1000) echo '#f57c00';
                        else echo '#2e7d32';
                    ?>;">
                        <?php echo number_format($sms_balance_data['balance']); ?>
                    </span>
                    <span style="font-size: 18px; color: #5f6368;">SMS Credits</span>
                </div>
                
                <?php
                $balance = $sms_balance_data['balance'];
                if ($balance < 500):
                ?>
                <div style="padding: 12px; background: #ffebee; border-left: 4px solid #d32f2f; border-radius: 4px; margin-bottom: 12px;">
                    <div style="display: flex; align-items: center; gap: 8px;">
                        <span class="material-icons" style="color: #d32f2f; font-size: 20px;">warning</span>
                        <span style="color: #c62828; font-weight: 500;">Critical: Balance is very low!</span>
                    </div>
                    <p style="margin: 4px 0 0 28px; font-size: 13px; color: #c62828;">Please recharge immediately to continue sending SMS.</p>
                </div>
                <?php elseif ($balance < 1000): ?>
                <div style="padding: 12px; background: #fff3e0; border-left: 4px solid #f57c00; border-radius: 4px; margin-bottom: 12px;">
                    <div style="display: flex; align-items: center; gap: 8px;">
                        <span class="material-icons" style="color: #f57c00; font-size: 20px;">info</span>
                        <span style="color: #e65100; font-weight: 500;">Low Balance Warning</span>
                    </div>
                    <p style="margin: 4px 0 0 28px; font-size: 13px; color: #e65100;">Consider recharging soon to avoid service interruption.</p>
                </div>
                <?php else: ?>
                <div style="padding: 12px; background: #e8f5e9; border-left: 4px solid #2e7d32; border-radius: 4px; margin-bottom: 12px;">
                    <div style="display: flex; align-items: center; gap: 8px;">
                        <span class="material-icons" style="color: #2e7d32; font-size: 20px;">check_circle</span>
                        <span style="color: #1b5e20; font-weight: 500;">Balance is healthy</span>
                    </div>
                </div>
                <?php endif; ?>
                
                <?php else: ?>
                <div style="padding: 12px; background: #fff3e0; border-left: 4px solid #f57c00; border-radius: 4px; margin-bottom: 12px;">
                    <div style="display: flex; align-items: center; gap: 8px;">
                        <span class="material-icons" style="color: #f57c00; font-size: 20px;">warning</span>
                        <span style="color: #e65100; font-weight: 500;">Unable to retrieve balance</span>
                    </div>
                    <p style="margin: 4px 0 0 28px; font-size: 13px; color: #e65100;"><?php echo htmlspecialchars($sms_balance_data['message']); ?></p>
                    <?php if (strpos($sms_balance_data['message'], 'not configured') !== false || strpos($sms_balance_data['message'], 'endpoint not found') !== false): ?>
                    <p style="margin: 8px 0 0 28px; font-size: 13px;">
                        <a href="settings.php" style="color: #1976d2; text-decoration: none;">
                            <span class="material-icons" style="font-size: 14px; vertical-align: middle;">settings</span>
                            Configure SMS Settings
                        </a>
                    </p>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
                
                <div style="display: flex; gap: 12px;">
                    <a href="?refresh_balance=1" class="btn btn-outlined">
                        <span class="material-icons">refresh</span>
                        Refresh Balance
                    </a>
                    <a href="sms.php" class="btn btn-primary">
                        <span class="material-icons">sms</span>
                        Send SMS
                    </a>
                </div>
            </div>
            
            <!-- Balance Chart/Visual -->
            <div style="margin-left: 24px;">
                <div style="width: 120px; height: 120px; border-radius: 50%; background: conic-gradient(
                    <?php 
                    if ($sms_balance_data['success']) {
                        $balance = $sms_balance_data['balance'];
                        $max = 5000; // Assume max balance for visualization
                        $percentage = min(100, ($balance / $max) * 100);
                        $color = $balance < 500 ? '#d32f2f' : ($balance < 1000 ? '#f57c00' : '#2e7d32');
                        echo "$color 0% {$percentage}%, #e0e0e0 {$percentage}% 100%";
                    } else {
                        echo "#e0e0e0 0% 100%";
                    }
                    ?>
                ); display: flex; align-items: center; justify-content: center; position: relative;">
                    <div style="width: 90px; height: 90px; border-radius: 50%; background: white; display: flex; align-items: center; justify-content: center; flex-direction: column;">
                        <?php if ($sms_balance_data['success']): ?>
                        <span style="font-size: 24px; font-weight: 500; color: #202124;"><?php echo number_format($sms_balance_data['balance']); ?></span>
                        <span style="font-size: 11px; color: #5f6368;">SMS</span>
                        <?php else: ?>
                        <span class="material-icons" style="font-size: 32px; color: #9aa0a6;">error_outline</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Upcoming Events Section -->
    <?php if (!empty($upcoming_events)): ?>
    <div style="background: white; border-radius: 8px; padding: 24px; margin-bottom: 24px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
        <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 20px;">
            <span class="material-icons" style="color: #2e7d32; font-size: 28px;">event</span>
            <h3 style="margin: 0; color: #202124;">Upcoming Events</h3>
        </div>
        
        <div style="display: grid; gap: 12px;">
            <?php foreach ($upcoming_events as $event): ?>
            <?php
            $event_date = strtotime($event['event_date']);
            $days_until = floor(($event_date - strtotime(date('Y-m-d'))) / 86400);
            
            if ($days_until == 0) {
                $badge_text = "Today";
                $badge_color = "#d32f2f";
            } elseif ($days_until == 1) {
                $badge_text = "Tomorrow";
                $badge_color = "#f57c00";
            } elseif ($days_until <= 7) {
                $badge_text = "In {$days_until} days";
                $badge_color = "#2e7d32";
            } else {
                $badge_text = date('M d', $event_date);
                $badge_color = "#1976d2";
            }
            ?>
            <div style="padding: 16px; background: #f8f9fa; border-radius: 8px; border-left: 4px solid <?php echo $badge_color; ?>; display: flex; justify-content: space-between; align-items: start;">
                <div style="flex: 1;">
                    <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 8px;">
                        <h4 style="margin: 0; font-size: 16px; color: #202124;"><?php echo htmlspecialchars($event['title']); ?></h4>
                        <span style="background: <?php echo $badge_color; ?>; color: white; padding: 4px 12px; border-radius: 12px; font-size: 12px; font-weight: 500;">
                            <?php echo $badge_text; ?>
                        </span>
                    </div>
                    
                    <div style="display: flex; gap: 16px; flex-wrap: wrap; font-size: 14px; color: #5f6368;">
                        <div style="display: flex; align-items: center; gap: 6px;">
                            <span class="material-icons" style="font-size: 16px;">event</span>
                            <span><?php echo date('l, M d, Y', $event_date); ?></span>
                        </div>
                        
                        <?php if ($event['event_time']): ?>
                        <div style="display: flex; align-items: center; gap: 6px;">
                            <span class="material-icons" style="font-size: 16px;">schedule</span>
                            <span><?php echo date('g:i A', strtotime($event['event_time'])); ?></span>
                        </div>
                        <?php endif; ?>
                        
                        <?php if ($event['location']): ?>
                        <div style="display: flex; align-items: center; gap: 6px;">
                            <span class="material-icons" style="font-size: 16px;">place</span>
                            <span><?php echo htmlspecialchars($event['location']); ?></span>
                        </div>
                        <?php endif; ?>
                        
                        <?php if ($event['event_type']): ?>
                        <div style="display: flex; align-items: center; gap: 6px;">
                            <span class="material-icons" style="font-size: 16px;">label</span>
                            <span><?php echo htmlspecialchars($event['event_type']); ?></span>
                        </div>
                        <?php endif; ?>
                    </div>
                    
                    <?php if ($event['description']): ?>
                    <p style="margin: 8px 0 0 0; font-size: 13px; color: #5f6368;">
                        <?php echo htmlspecialchars($event['description']); ?>
                    </p>
                    <?php endif; ?>
                </div>
                
                <a href="calendar.php" class="btn btn-outlined" style="margin-left: 16px;">
                    <span class="material-icons">arrow_forward</span>
                </a>
            </div>
            <?php endforeach; ?>
        </div>
        
        <div style="text-align: center; margin-top: 16px;">
            <a href="calendar.php" style="color: #2e7d32; text-decoration: none; font-weight: 500; font-size: 14px;">
                View All Events →
            </a>
        </div>
    </div>
    <?php endif; ?>

    <!-- Notifications List -->
    <h3 style="margin: 0 0 16px 0;">All Notifications</h3>

    <?php if (empty($notifications)): ?>
    <div class="empty-state">
        <span class="material-icons">notifications_none</span>
        <h3 style="margin: 0 0 8px 0; color: #5f6368;">No Notifications</h3>
        <p style="margin: 0; color: #9aa0a6;">You're all caught up! No notifications to display.</p>
    </div>
    <?php else: ?>
        <?php foreach ($notifications as $notification): ?>
        <div class="notification-card <?php echo !$notification['is_read'] ? 'unread' : ''; ?>">
            <div class="notification-icon <?php echo $notification['type'] ?? 'info'; ?>">
                <span class="material-icons">
                    <?php
                    switch ($notification['type'] ?? 'info') {
                        case 'success': echo 'check_circle'; break;
                        case 'warning': echo 'warning'; break;
                        case 'error': echo 'error'; break;
                        default: echo 'info'; break;
                    }
                    ?>
                </span>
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
                    <span class="material-icons">done</span>
                </a>
                <?php endif; ?>
                
                <a href="?delete=<?php echo $notification['id']; ?>" class="btn btn-outlined btn-icon" title="Delete" onclick="return confirm('Delete this notification?')">
                    <span class="material-icons">delete</span>
                </a>
            </div>
        </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<?php include 'includes/footer.php'; ?>
