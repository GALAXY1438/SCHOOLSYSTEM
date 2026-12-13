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

// Get parent's children's classes
$stmt = $db->prepare("
    SELECT DISTINCT s.class_id, c.class_name, c.stream_name
    FROM student_parents sp
    JOIN students s ON sp.student_id = s.id
    JOIN classes c ON s.class_id = c.id
    WHERE sp.parent_id = ? AND s.status = 'active'
");
$stmt->execute([$parent['id']]);
$children_classes = $stmt->fetchAll(PDO::FETCH_ASSOC);

$class_ids = array_column($children_classes, 'class_id');
$streams = array_unique(array_column($children_classes, 'stream_name'));

// Get notifications for parent's children
$notifications = [];
if (!empty($class_ids)) {
    $placeholders = str_repeat('?,', count($class_ids) - 1) . '?';
    $stream_placeholders = str_repeat('?,', count($streams) - 1) . '?';
    
    $sql = "
        SELECT n.*, t.user_id as teacher_user_id, u.full_name as teacher_name, c.class_name, c.stream_name
        FROM teacher_notifications n
        JOIN teachers t ON n.teacher_id = t.id
        JOIN users u ON t.user_id = u.id
        LEFT JOIN classes c ON n.class_id = c.id
        WHERE (
            n.target_type = 'all_classes' 
            OR (n.target_type = 'specific_class' AND n.class_id IN ($placeholders))
            OR (n.target_type = 'specific_stream' AND n.stream_name IN ($stream_placeholders))
        )
        ORDER BY n.created_at DESC
    ";
    
    $stmt = $db->prepare($sql);
    $params = array_merge($class_ids, $streams);
    $stmt->execute($params);
    $notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$page_title = "Notifications";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $page_title; ?> - SMS</title>
    <link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700&display=swap" rel="stylesheet">
</head>
<body>

<style>
* {
    font-family: 'Roboto', sans-serif;
}

body {
    background: #fafafa;
}

.notifications-container {
    max-width: 800px;
    margin: 0 auto;
    padding: 24px;
}

.page-header {
    background: white;
    padding: 20px;
    border-radius: 8px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    margin-bottom: 24px;
}

.page-header h2 {
    margin: 0;
    color: #1976d2;
    font-size: 24px;
    font-weight: 500;
    display: flex;
    align-items: center;
    gap: 12px;
}

.page-header h2 .material-icons {
    font-size: 28px;
}

.notification-card {
    background: white;
    padding: 20px;
    border-radius: 8px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    margin-bottom: 16px;
    border-left: 4px solid #1976d2;
}

.notification-header {
    display: flex;
    justify-content: space-between;
    align-items: start;
    margin-bottom: 12px;
    gap: 12px;
}

.notification-title {
    font-size: 18px;
    font-weight: 500;
    color: #212121;
    margin-bottom: 4px;
}

.notification-teacher {
    font-size: 13px;
    color: #757575;
    display: flex;
    align-items: center;
    gap: 4px;
}

.notification-teacher .material-icons {
    font-size: 16px;
}

.notification-message {
    color: #424242;
    font-size: 14px;
    line-height: 1.6;
    margin-bottom: 12px;
}

.notification-footer {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    padding-top: 12px;
    border-top: 1px solid #f0f0f0;
}

.notification-target {
    display: flex;
    align-items: center;
    gap: 6px;
    font-size: 12px;
    color: #757575;
    padding: 4px 12px;
    background: #f5f5f5;
    border-radius: 12px;
}

.notification-target .material-icons {
    font-size: 16px;
}

.notification-date {
    font-size: 12px;
    color: #9e9e9e;
}

.empty-state {
    text-align: center;
    padding: 60px 20px;
    background: white;
    border-radius: 8px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

.empty-state .material-icons {
    font-size: 64px;
    color: #e0e0e0;
    margin-bottom: 16px;
}

.empty-state h3 {
    color: #424242;
    font-size: 20px;
    margin-bottom: 8px;
}

.empty-state p {
    color: #757575;
    font-size: 14px;
}

@media (max-width: 768px) {
    .notifications-container {
        padding: 16px;
    }
    
    .page-header {
        padding: 16px;
    }
    
    .page-header h2 {
        font-size: 20px;
    }
    
    .notification-card {
        padding: 16px;
    }
    
    .notification-title {
        font-size: 16px;
    }
    
    .notification-header {
        flex-direction: column;
    }
    
    .notification-footer {
        flex-direction: column;
        align-items: flex-start;
    }
}
</style>

<div class="notifications-container">
    <div class="page-header">
        <h2>
            <span class="material-icons">notifications</span>
            Notifications
        </h2>
    </div>
    
    <?php if (empty($notifications)): ?>
    <div class="empty-state">
        <span class="material-icons">notifications_none</span>
        <h3>No Notifications</h3>
        <p>You don't have any notifications yet</p>
    </div>
    <?php else: ?>
        <?php foreach ($notifications as $notif): ?>
        <div class="notification-card">
            <div class="notification-header">
                <div style="flex: 1;">
                    <div class="notification-title"><?php echo htmlspecialchars($notif['title']); ?></div>
                    <div class="notification-teacher">
                        <span class="material-icons">person</span>
                        <?php echo htmlspecialchars($notif['teacher_name']); ?>
                    </div>
                </div>
            </div>
            
            <div class="notification-message">
                <?php echo nl2br(htmlspecialchars($notif['message'])); ?>
            </div>
            
            <div class="notification-footer">
                <div class="notification-target">
                    <span class="material-icons">
                        <?php 
                        if ($notif['target_type'] === 'all_classes') echo 'school';
                        elseif ($notif['target_type'] === 'specific_class') echo 'class';
                        else echo 'group';
                        ?>
                    </span>
                    <span>
                        <?php 
                        if ($notif['target_type'] === 'all_classes') {
                            echo 'All Classes';
                        } elseif ($notif['target_type'] === 'specific_class') {
                            echo $notif['class_name'] . ' - ' . $notif['stream_name'];
                        } else {
                            echo 'Stream: ' . $notif['stream_name'];
                        }
                        ?>
                    </span>
                </div>
                <div class="notification-date">
                    <?php echo date('M j, Y g:i A', strtotime($notif['created_at'])); ?>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<?php include 'includes/parent_bottom_nav.php'; ?>

</body>
</html>
