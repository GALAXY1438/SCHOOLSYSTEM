<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();

$db = (new Database())->connect();

// Get user role
$user_role = $_SESSION['role'];

// Map role to target audience
$target_map = [
    'super_admin' => 'all',
    'teacher' => 'teachers',
    'parent' => 'parents'
];

$target = $target_map[$user_role] ?? 'all';

// Get announcements for this user
$stmt = $db->prepare("
    SELECT a.*, u.full_name as created_by_name
    FROM announcements a
    JOIN users u ON a.created_by = u.id
    WHERE a.announcement_status = 'active'
    AND (a.target_audience = ? OR a.target_audience = 'all')
    AND (a.expires_at IS NULL OR a.expires_at > NOW())
    ORDER BY 
        FIELD(a.priority, 'urgent', 'high', 'normal', 'low'),
        a.created_at DESC
");
$stmt->execute([$target]);
$announcements = $stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = "School Announcements";
$page_subtitle = "Stay updated with school news and announcements";

// Use appropriate header based on role
if ($user_role === 'parent') {
    include 'includes/parent_material_header.php';
} elseif ($user_role === 'teacher') {
    include 'includes/teacher_material_header.php';
} else {
    include 'includes/header.php';
}

// Set color theme based on role
$theme_color = $user_role === 'teacher' ? '#2e7d32' : '#ff9800';
$theme_light = $user_role === 'teacher' ? '#4caf50' : '#ffb74d';
?>

<style>
.announcements-container {
    padding: 0;
    max-width: 100%;
    margin: 0;
    padding-bottom: 20px;
}

/* Gradient Header Section */
.page-header-section {
    background: linear-gradient(135deg, #ff6f00 0%, #ff9800 100%);
    padding: 32px 24px;
    margin: -16px -16px 24px -16px;
    border-radius: 0;
    box-shadow: 0 4px 12px rgba(255, 111, 0, 0.2);
}

.page-header {
    max-width: 1200px;
    margin: 0 auto;
    text-align: center;
}

.page-header .material-icons {
    font-size: 56px;
    color: white;
    margin-bottom: 12px;
}

.page-header h1 {
    font-size: 26px;
    font-weight: 600;
    color: white;
    margin: 0 0 8px 0;
}

.page-subtitle {
    font-size: 14px;
    color: rgba(255, 255, 255, 0.9);
}

.announcements-list {
    display: flex;
    flex-direction: column;
    gap: 16px;
    max-width: 1200px;
    margin: 0 auto;
    padding: 0 16px;
}

.announcement-card {
    background: white;
    border-radius: 12px;
    padding: 24px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    border-left: 6px solid #1976d2;
    transition: all 0.3s;
}

.announcement-card:hover {
    box-shadow: 0 4px 8px rgba(0,0,0,0.15);
    transform: translateY(-2px);
}

.announcement-card.priority-urgent {
    border-left-color: #d32f2f;
    background: linear-gradient(to right, #ffebee 0%, white 10%);
}

.announcement-card.priority-high {
    border-left-color: #f57c00;
    background: linear-gradient(to right, #fff3e0 0%, white 10%);
}

.announcement-card.priority-normal {
    border-left-color: #1976d2;
    background: linear-gradient(to right, #e3f2fd 0%, white 10%);
}

.announcement-card.priority-low {
    border-left-color: #757575;
    background: linear-gradient(to right, #f5f5f5 0%, white 10%);
}

.announcement-header {
    display: flex;
    justify-content: space-between;
    align-items: start;
    margin-bottom: 16px;
}

.announcement-title {
    font-size: 22px;
    font-weight: 500;
    color: #202124;
    margin-bottom: 12px;
}

.announcement-meta {
    display: flex;
    gap: 16px;
    flex-wrap: wrap;
    font-size: 13px;
    color: #5f6368;
    margin-bottom: 16px;
}

.meta-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 14px;
    border-radius: 16px;
    font-size: 12px;
    font-weight: 500;
}

.target-all {
    background: #e3f2fd;
    color: #1565c0;
}

.target-teachers {
    background: #e8f5e9;
    color: #2e7d32;
}

.target-parents {
    background: #fff3e0;
    color: #e65100;
}

.target-students {
    background: #f3e5f5;
    color: #7b1fa2;
}

.priority-badge {
    padding: 6px 14px;
    border-radius: 16px;
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.priority-urgent {
    background: #d32f2f;
    color: white;
}

.priority-high {
    background: #f57c00;
    color: white;
}

.priority-normal {
    background: #1976d2;
    color: white;
}

.priority-low {
    background: #9e9e9e;
    color: white;
}

.announcement-message {
    color: #202124;
    font-size: 15px;
    line-height: 1.7;
    margin-bottom: 16px;
    padding: 16px;
    background: #f8f9fa;
    border-radius: 8px;
}

.announcement-footer {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 12px;
    color: #9e9e9e;
    padding-top: 12px;
    border-top: 1px solid #e0e0e0;
}

.announcement-footer .material-icons {
    font-size: 16px;
}

.empty-state {
    text-align: center;
    padding: 80px 20px;
    color: #5f6368;
}

.empty-state .material-icons {
    font-size: 80px;
    color: #dadce0;
    margin-bottom: 16px;
}

.empty-state h3 {
    font-size: 20px;
    color: #202124;
    margin-bottom: 8px;
}
</style>

<div class="announcements-container">
    <!-- Gradient Header Section -->
    <div class="page-header-section">
        <div class="page-header">
            <span class="material-icons">campaign</span>
            <h1>School Announcements</h1>
            <p class="page-subtitle">Stay updated with the latest school news and information</p>
        </div>
    </div>
    
    <?php if (empty($announcements)): ?>
    <div class="empty-state">
        <span class="material-icons">campaign</span>
        <h3>No Announcements</h3>
        <p>There are no active announcements at this time</p>
    </div>
    <?php else: ?>
    <div class="announcements-list">
        <?php foreach ($announcements as $announcement): ?>
        <div class="announcement-card priority-<?php echo $announcement['priority']; ?>">
            <div class="announcement-header">
                <div style="flex: 1;">
                    <h3 class="announcement-title"><?php echo htmlspecialchars($announcement['title']); ?></h3>
                    <div class="announcement-meta">
                        <span class="meta-badge target-<?php echo $announcement['target_audience']; ?>">
                            <span class="material-icons" style="font-size: 14px;">
                                <?php 
                                echo $announcement['target_audience'] === 'all' ? 'public' : 
                                     ($announcement['target_audience'] === 'teachers' ? 'school' : 
                                     ($announcement['target_audience'] === 'parents' ? 'family_restroom' : 'groups'));
                                ?>
                            </span>
                            <?php echo ucfirst($announcement['target_audience']); ?>
                        </span>
                        <span class="priority-badge priority-<?php echo $announcement['priority']; ?>">
                            <?php echo $announcement['priority']; ?>
                        </span>
                    </div>
                </div>
            </div>
            
            <div class="announcement-message">
                <?php echo nl2br(htmlspecialchars($announcement['message'])); ?>
            </div>
            
            <div class="announcement-footer">
                <span class="material-icons">person</span>
                <span>Posted by <?php echo htmlspecialchars($announcement['created_by_name']); ?></span>
                <span style="margin: 0 8px;">•</span>
                <span class="material-icons">schedule</span>
                <span><?php echo date('M j, Y g:i A', strtotime($announcement['created_at'])); ?></span>
                <?php if ($announcement['expires_at']): ?>
                <span style="margin: 0 8px;">•</span>
                <span class="material-icons">event</span>
                <span>Expires: <?php echo date('M j, Y', strtotime($announcement['expires_at'])); ?></span>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

<?php 
// Use appropriate bottom nav based on role
if ($user_role === 'parent') {
    include 'includes/parent_bottom_nav.php';
} elseif ($user_role === 'teacher') {
    include 'includes/teacher_bottom_nav.php';
}
?>

<?php include 'includes/bottom_utility_bar.php'; ?>
</body>
</html>
