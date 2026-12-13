<?php
// Get announcements for current user role
$user_role = $_SESSION['role'];

// Map role to target audience
$target_map = [
    'super_admin' => 'all',
    'teacher' => 'teachers',
    'parent' => 'parents'
];

$target = $target_map[$user_role] ?? 'all';

$stmt = $db->prepare("
    SELECT id, title, message, priority, created_at, target_audience
    FROM announcements
    WHERE announcement_status = 'active'
    AND (target_audience = ? OR target_audience = 'all')
    AND (expires_at IS NULL OR expires_at > NOW())
    ORDER BY 
        FIELD(priority, 'urgent', 'high', 'normal', 'low'),
        created_at DESC
    LIMIT 5
");
$stmt->execute([$target]);
$announcements_widget = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (!empty($announcements_widget)):
?>
<style>
.announcements-widget {
    background: white;
    border-radius: 12px;
    padding: 20px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.12);
    margin-bottom: 24px;
}

.widget-header {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 16px;
    padding-bottom: 12px;
    border-bottom: 2px solid #e0e0e0;
}

.widget-header .material-icons {
    font-size: 28px;
    color: #ff9800;
}

.widget-header h2 {
    font-size: 18px;
    font-weight: 500;
    color: #202124;
}

.announcement-item {
    padding: 12px;
    margin-bottom: 12px;
    border-radius: 6px;
    border-left: 4px solid #1976d2;
    background: #f8f9fa;
}

.announcement-item:last-child {
    margin-bottom: 0;
}

.announcement-item.priority-urgent {
    border-left-color: #d32f2f;
    background: #ffebee;
}

.announcement-item.priority-high {
    border-left-color: #f57c00;
    background: #fff3e0;
}

.announcement-item.priority-normal {
    border-left-color: #1976d2;
    background: #e3f2fd;
}

.announcement-item.priority-low {
    border-left-color: #757575;
    background: #f5f5f5;
}

.announcement-item-title {
    font-size: 14px;
    font-weight: 600;
    color: #202124;
    margin-bottom: 6px;
}

.announcement-item-message {
    font-size: 13px;
    color: #5f6368;
    line-height: 1.5;
    margin-bottom: 8px;
}

.announcement-item-meta {
    display: flex;
    align-items: center;
    gap: 12px;
    font-size: 11px;
    color: #9e9e9e;
}

.priority-tag {
    padding: 2px 8px;
    border-radius: 8px;
    font-size: 10px;
    font-weight: 600;
    text-transform: uppercase;
}

.priority-tag.urgent {
    background: #d32f2f;
    color: white;
}

.priority-tag.high {
    background: #f57c00;
    color: white;
}

.priority-tag.normal {
    background: #1976d2;
    color: white;
}

.priority-tag.low {
    background: #9e9e9e;
    color: white;
}
</style>

<div class="announcements-widget">
    <div class="widget-header">
        <span class="material-icons">campaign</span>
        <h2>School Announcements</h2>
    </div>
    
    <?php foreach ($announcements_widget as $ann): ?>
    <div class="announcement-item priority-<?php echo $ann['priority']; ?>">
        <div class="announcement-item-title">
            <?php echo htmlspecialchars($ann['title']); ?>
            <span class="priority-tag <?php echo $ann['priority']; ?>"><?php echo $ann['priority']; ?></span>
        </div>
        <div class="announcement-item-message">
            <?php 
            $msg = htmlspecialchars($ann['message']);
            echo strlen($msg) > 150 ? substr($msg, 0, 150) . '...' : $msg;
            ?>
        </div>
        <div class="announcement-item-meta">
            <span><?php echo date('M j, Y g:i A', strtotime($ann['created_at'])); ?></span>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>
