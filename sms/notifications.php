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
    header('Location: notifications');
    exit;
}

// Handle mark as read
if (isset($_GET['mark_read'])) {
    $notification_id = (int)$_GET['mark_read'];
    try {
        $stmt = $db->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND (user_id = ? OR user_id IS NULL)");
        $stmt->execute([$notification_id, $_SESSION['user_id']]);
        header('Location: notifications');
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
include 'includes/header.php';
?>

<style>
/* ── Notifications page — follows the system configured theme ───────────── */
.notif-page { max-width: 1100px; margin: 0 auto; }

/* Toolbar */
.notif-toolbar {
    display: flex; justify-content: space-between; align-items: center; gap: 16px;
    background: var(--bg-card); border: 1px solid var(--border-color); border-radius: 12px;
    padding: 18px 22px; margin-bottom: 20px; box-shadow: var(--shadow-card);
}
.notif-toolbar h2 { margin: 0; font-size: 18px; font-weight: 650; color: var(--text-primary); }
.notif-toolbar .sub { margin: 4px 0 0; font-size: 13px; color: var(--text-secondary); }

/* Cards */
.card {
    background: var(--bg-card); border: 1px solid var(--border-color); border-radius: 12px;
    box-shadow: var(--shadow-card); margin-bottom: 16px; padding: 20px; color: var(--text-primary);
}
.card h3 {
    margin: 0 0 16px; font-size: 15px; font-weight: 650; color: var(--text-primary);
    display: flex; align-items: center; gap: 10px;
}
.card h3 .mi { font-size: 20px; color: var(--text-secondary); }

/* Notification item */
.notification-card {
    display: flex; gap: 16px; align-items: flex-start;
    background: var(--bg-card); border: 1px solid var(--border-color);
    border-left: 4px solid transparent; border-radius: 12px;
    padding: 18px 20px; margin-bottom: 12px; box-shadow: var(--shadow-card);
    transition: box-shadow .2s, transform .2s;
}
.notification-card:hover { transform: translateY(-2px); box-shadow: var(--shadow-dropdown); }
.notification-card.unread { border-left-color: var(--color-primary); background: var(--bg-notif-unread); }

.notification-icon {
    width: 44px; height: 44px; border-radius: 50%; flex-shrink: 0;
    display: flex; align-items: center; justify-content: center;
    background: var(--bg-hover); color: var(--text-primary);
}
.notification-icon .mi { font-size: 22px; }
.notification-icon.success { background: rgba(46,125,50,.12);  color: #2e7d32; }
.notification-icon.info    { background: rgba(25,118,210,.12); color: #1976d2; }
.notification-icon.warning { background: rgba(245,124,0,.14);  color: #f57c00; }
.notification-icon.error   { background: rgba(211,47,47,.12);  color: #d32f2f; }

.notification-content { flex: 1; min-width: 0; }
.notification-title   { margin: 0 0 6px; font-size: 15px; font-weight: 600; color: var(--text-primary); }
.notification-message { margin: 0 0 6px; font-size: 14px; line-height: 1.5; color: var(--text-secondary); }
.notification-time    { margin: 0; font-size: 12px; color: var(--text-muted); }
.notification-actions { display: flex; gap: 8px; align-items: center; }

/* Buttons */
.btn {
    display: inline-flex; align-items: center; gap: 6px; padding: 8px 14px; border-radius: 8px;
    font-size: 13px; font-weight: 600; text-decoration: none; cursor: pointer;
    border: 1px solid transparent; transition: background .15s, color .15s, filter .15s;
}
.btn-solid { background: var(--color-primary); color: var(--text-active-nav); border-color: var(--color-primary); }
.btn-solid:hover { filter: brightness(.92); }
.btn-outline { background: transparent; color: var(--text-secondary); border-color: var(--border-color); }
.btn-outline:hover { background: var(--bg-hover); color: var(--text-primary); }
.btn-icon { padding: 8px; border-radius: 8px; }

/* Alerts */
.alert {
    display: flex; align-items: center; gap: 10px; padding: 12px 16px; border-radius: 10px;
    margin-bottom: 18px; font-size: 14px; border: 1px solid var(--border-color); color: var(--text-primary);
}
.alert-success { background: rgba(46,125,50,.12); color: #2e7d32; border-color: rgba(46,125,50,.35); }
.alert-error   { background: rgba(211,47,47,.12); color: #c62828; border-color: rgba(211,47,47,.35); }

/* Empty state */
.empty-state {
    text-align: center; padding: 56px 20px; background: var(--bg-card);
    border: 1px solid var(--border-color); border-radius: 12px;
}
.empty-state .mi { display: block; font-size: 56px; color: var(--text-muted); margin-bottom: 12px; }
.empty-state h3 { margin: 0 0 6px; color: var(--text-primary); font-size: 16px; }
.empty-state p { margin: 0; color: var(--text-muted); font-size: 14px; }

/* Status chips */
.status-chip {
    display: inline-flex; align-items: center; gap: 8px; padding: 8px 14px;
    border-radius: 10px; font-size: 13px; font-weight: 600;
}
.status-chip.ok     { background: rgba(46,125,50,.12); color: #2e7d32; }
.status-chip.warn   { background: rgba(245,124,0,.14); color: #e65100; }
.status-chip.danger { background: rgba(211,47,47,.12); color: #c62828; }

/* Balance ring */
.balance-ring {
    width: 110px; height: 110px; border-radius: 50%; flex-shrink: 0;
    background: conic-gradient(var(--ring, var(--color-primary)) 0% var(--pct, 0%), var(--bg-hover) var(--pct, 0%) 100%);
    display: flex; align-items: center; justify-content: center;
}
.balance-ring-inner {
    width: 82px; height: 82px; border-radius: 50%; background: var(--bg-card);
    display: flex; flex-direction: column; align-items: center; justify-content: center; color: var(--text-primary);
}
.balance-ring-inner span { font-size: 20px; font-weight: 700; }
.balance-ring-inner small { font-size: 11px; color: var(--text-muted); }
.balance-value { font-size: 44px; font-weight: 700; line-height: 1; color: var(--text-primary); }

/* Events */
.event-item {
    display: flex; justify-content: space-between; align-items: flex-start; gap: 16px;
    padding: 14px 16px; background: var(--bg-hover); border-left: 4px solid var(--color-primary);
    border-radius: 10px;
}
.event-title { margin: 0; font-size: 15px; color: var(--text-primary); }
.event-meta { display: flex; gap: 14px; flex-wrap: wrap; font-size: 13px; color: var(--text-secondary); margin-top: 6px; }
.event-meta .mi { font-size: 16px; vertical-align: middle; }
.event-badge {
    padding: 3px 10px; border-radius: 999px; font-size: 12px; font-weight: 600;
    background: var(--color-primary); color: var(--text-active-nav); white-space: nowrap;
}
.muted { color: var(--text-secondary); }

@media (max-width: 720px) {
    .notif-toolbar { flex-direction: column; align-items: stretch; }
    .notification-card { flex-direction: column; }
}
</style>

<div class="notif-page">
    <?php if ($message): ?>
    <div class="alert alert-<?php echo $message_type; ?>">
        <span class="mi <?php echo 'mi-' . ($message_type == 'success' ? 'check_circle' : 'error'); ?>"></span>
        <span><?php echo htmlspecialchars($message); ?></span>
    </div>
    <?php endif; ?>

    <!-- Toolbar -->
    <div class="notif-toolbar">
        <div>
            <h2>Notifications</h2>
            <p class="sub"><?php echo $unread_count; ?> unread notification<?php echo $unread_count != 1 ? 's' : ''; ?></p>
        </div>
        <?php if ($unread_count > 0): ?>
        <a href="?mark_all_read=1" class="btn btn-solid">
            <span class="mi mi-done_all"></span>
            Mark all as read
        </a>
        <?php endif; ?>
    </div>

    <!-- SMS Balance Card (Super Admin Only) -->
    <?php if ($_SESSION['role'] == 'super_admin' && $sms_balance_data): ?>
    <div class="card">
        <h3><span class="mi mi-sms"></span> SMS Balance</h3>
        <?php if (!empty($sms_balance_data['success'])):
            $balance = (float)$sms_balance_data['balance'];
            $chip    = $balance < 500 ? 'danger' : ($balance < 1000 ? 'warn' : 'ok');
            $chipIcon = $chip === 'ok' ? 'check_circle' : ($chip === 'warn' ? 'info' : 'warning');
            $chipText = $balance < 500 ? 'Critical — recharge now' : ($balance < 1000 ? 'Low balance' : 'Healthy');
            $pct = min(100, max(0, ($balance / 5000) * 100));
            $ring = $balance < 500 ? '#d32f2f' : ($balance < 1000 ? '#f57c00' : '#2e7d32');
        ?>
        <div style="display:flex; align-items:center; gap:28px; flex-wrap:wrap;">
            <div class="balance-ring" style="--pct:<?php echo round($pct, 1); ?>%; --ring:<?php echo $ring; ?>;">
                <div class="balance-ring-inner">
                    <span><?php echo number_format($balance); ?></span>
                    <small>SMS</small>
                </div>
            </div>
            <div style="flex:1; min-width:200px;">
                <div class="balance-value"><?php echo number_format($balance); ?></div>
                <div class="muted" style="font-size:13px; margin:6px 0 14px;">SMS credits</div>
                <div class="status-chip <?php echo $chip; ?>">
                    <span class="mi mi-<?php echo $chipIcon; ?>"></span>
                    <?php echo $chipText; ?>
                </div>
                <p class="muted" style="font-size:12px; margin:14px 0 0;">
                    <?php if (!empty($sms_balance_data['cached'])): ?>
                        Last updated: <?php echo htmlspecialchars($sms_balance_data['last_updated'] ?? ''); ?>
                    <?php else: ?>
                        Just updated
                    <?php endif; ?>
                </p>
            </div>
        </div>
        <?php else: ?>
        <div class="status-chip warn"><span class="mi mi-warning"></span> Unable to retrieve balance</div>
        <p class="muted" style="font-size:13px; margin:12px 0 0;"><?php echo htmlspecialchars($sms_balance_data['message'] ?? ''); ?></p>
        <?php if (strpos((string)($sms_balance_data['message'] ?? ''), 'not configured') !== false || strpos((string)($sms_balance_data['message'] ?? ''), 'endpoint not found') !== false): ?>
        <p style="margin:10px 0 0; font-size:13px;">
            <a href="settings" style="color: var(--text-primary); text-decoration: underline;">
                <span class="mi mi-settings" style="font-size:14px; vertical-align:middle;"></span>
                Configure SMS settings
            </a>
        </p>
        <?php endif; ?>
        <?php endif; ?>

        <div style="display:flex; gap:10px; margin-top:18px; flex-wrap:wrap;">
            <a href="?refresh_balance=1" class="btn btn-outline">
                <span class="mi mi-refresh"></span>
                Refresh balance
            </a>
            <a href="sms" class="btn btn-solid">
                <span class="mi mi-sms"></span>
                Send SMS
            </a>
        </div>
    </div>
    <?php endif; ?>

    <!-- Upcoming Events -->
    <?php if (!empty($upcoming_events)): ?>
    <div class="card">
        <h3><span class="mi mi-event"></span> Upcoming Events</h3>
        <div style="display:grid; gap:12px;">
            <?php foreach ($upcoming_events as $event):
                $event_date = strtotime($event['event_date']);
                $days_until = floor(($event_date - strtotime(date('Y-m-d'))) / 86400);
                if ($days_until == 0) {
                    $badge_text = "Today";        $badge_color = "#d32f2f";
                } elseif ($days_until == 1) {
                    $badge_text = "Tomorrow";     $badge_color = "#f57c00";
                } elseif ($days_until <= 7) {
                    $badge_text = "In {$days_until} days"; $badge_color = "#2e7d32";
                } else {
                    $badge_text = date('M d', $event_date); $badge_color = "#1976d2";
                }
            ?>
            <div class="event-item" style="border-left-color: <?php echo $badge_color; ?>;">
                <div style="flex:1;">
                    <div style="display:flex; align-items:center; gap:12px; margin-bottom:8px; flex-wrap:wrap;">
                        <h4 class="event-title"><?php echo htmlspecialchars($event['title']); ?></h4>
                        <span class="event-badge" style="background: <?php echo $badge_color; ?>; color:#fff;"><?php echo $badge_text; ?></span>
                    </div>
                    <div class="event-meta">
                        <span><span class="mi mi-event"></span> <?php echo date('l, M d, Y', $event_date); ?></span>
                        <?php if ($event['event_time']): ?>
                        <span><span class="mi mi-schedule"></span> <?php echo date('g:i A', strtotime($event['event_time'])); ?></span>
                        <?php endif; ?>
                        <?php if ($event['location']): ?>
                        <span><span class="mi mi-place"></span> <?php echo htmlspecialchars($event['location']); ?></span>
                        <?php endif; ?>
                        <?php if ($event['event_type']): ?>
                        <span><span class="mi mi-label"></span> <?php echo htmlspecialchars($event['event_type']); ?></span>
                        <?php endif; ?>
                    </div>
                    <?php if ($event['description']): ?>
                    <p class="muted" style="margin:8px 0 0; font-size:13px;"><?php echo htmlspecialchars($event['description']); ?></p>
                    <?php endif; ?>
                </div>
                <a href="calendar" class="btn btn-outline"><span class="mi mi-arrow_forward"></span></a>
            </div>
            <?php endforeach; ?>
        </div>
        <div style="text-align:center; margin-top:16px;">
            <a href="calendar" class="btn btn-outline">View all events</a>
        </div>
    </div>
    <?php endif; ?>

    <!-- Notifications List -->
    <h3 style="margin: 4px 0 16px; font-size: 15px; font-weight: 650; color: var(--text-primary);">All Notifications</h3>

    <?php if (empty($notifications)): ?>
    <div class="empty-state">
        <span class="mi mi-notifications_none"></span>
        <h3>No notifications</h3>
        <p>You're all caught up! No notifications to display.</p>
    </div>
    <?php else: ?>
        <?php foreach ($notifications as $notification): ?>
        <div class="notification-card <?php echo !$notification['is_read'] ? 'unread' : ''; ?>">
            <div class="notification-icon <?php echo htmlspecialchars($notification['type'] ?? 'info'); ?>">
                <?php
                $n_type = $notification['type'] ?? 'info';
                $n_icon = $n_type === 'success' ? 'check_circle' : ($n_type === 'warning' ? 'warning' : ($n_type === 'error' ? 'error' : 'info'));
                ?>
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
                <a href="?mark_read=<?php echo $notification['id']; ?>" class="btn btn-outline btn-icon" title="Mark as read">
                    <span class="mi mi-done"></span>
                </a>
                <?php endif; ?>

                <a href="?delete=<?php echo $notification['id']; ?>" class="btn btn-outline btn-icon" title="Delete" onclick="return confirm('Delete this notification?')">
                    <span class="mi mi-delete"></span>
                </a>
            </div>
        </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<?php include 'includes/footer.php'; ?>
