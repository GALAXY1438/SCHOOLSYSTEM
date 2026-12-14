<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('teacher');

$db = (new Database())->connect();

// Get teacher information
$stmt = $db->prepare("SELECT id FROM teachers WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$teacher = $stmt->fetch();

if (!$teacher) {
    die("Teacher record not found");
}

$message = '';
$message_type = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'post_notification') {
        $title = sanitize($_POST['title'] ?? '');
        $notification_message = sanitize($_POST['message'] ?? '');
        $target_type = $_POST['target_type'] ?? '';
        $class_id = $_POST['class_id'] ?? null;
        $stream_name = $_POST['stream_name'] ?? null;
        
        if (empty($title) || empty($notification_message) || empty($target_type)) {
            $message = "Please fill all required fields";
            $message_type = 'error';
        } else {
            try {
                $stmt = $db->prepare("
                    INSERT INTO teacher_notifications (teacher_id, title, message, target_type, class_id, stream_name, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, NOW())
                ");
                $stmt->execute([$teacher['id'], $title, $notification_message, $target_type, $class_id, $stream_name]);
                
                $message = "Notification posted successfully!";
                $message_type = 'success';
            } catch (PDOException $e) {
                $message = "Error: " . $e->getMessage();
                $message_type = 'error';
            }
        }
    } elseif ($action === 'delete_notification') {
        $notification_id = (int)$_POST['notification_id'];
        
        try {
            $stmt = $db->prepare("DELETE FROM teacher_notifications WHERE id = ? AND teacher_id = ?");
            $stmt->execute([$notification_id, $teacher['id']]);
            
            $message = "Notification deleted successfully!";
            $message_type = 'success';
        } catch (PDOException $e) {
            $message = "Error: " . $e->getMessage();
            $message_type = 'error';
        }
    }
}

// Get teacher's classes
$stmt = $db->prepare("
    SELECT DISTINCT c.id, c.class_name, c.stream_name
    FROM teacher_subject_assignments tsa
    JOIN classes c ON tsa.class_id = c.id
    WHERE tsa.teacher_id = ? AND tsa.is_active = TRUE
    ORDER BY c.class_name, c.stream_name
");
$stmt->execute([$teacher['id']]);
$classes = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get distinct streams
$streams = array_unique(array_column($classes, 'stream_name'));

// Get recent notifications
$stmt = $db->prepare("
    SELECT n.*, c.class_name, c.stream_name as class_stream
    FROM teacher_notifications n
    LEFT JOIN classes c ON n.class_id = c.id
    WHERE n.teacher_id = ?
    ORDER BY n.created_at DESC
    LIMIT 10
");
$stmt->execute([$teacher['id']]);
$recent_notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = "Post Notification";
$show_back_button = true;
$back_url = "teacher_dashboard.php";
include 'includes/teacher_material_header.php';
?>

<style>
* {
    font-family: 'Segoe UI', 'Segoe UI Variable', system-ui, -apple-system, BlinkMacSystemFont, 'Inter', Roboto, 'Helvetica Neue', Arial, sans-serif;
}

body {
    background: #fafafa;
}

.notification-container {
    max-width: 800px;
    margin: 0 auto;
    padding: 24px;
    margin-top: 100px;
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

.page-header h2 .mi {
    font-size: 28px;
}

.form-card {
    background: white;
    padding: 24px;
    border-radius: 8px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    margin-bottom: 24px;
}

.form-group {
    margin-bottom: 20px;
}

.form-group label {
    display: block;
    font-weight: 500;
    margin-bottom: 8px;
    color: #424242;
    font-size: 14px;
}

.form-control {
    width: 100%;
    padding: 12px;
    border: 1px solid #e0e0e0;
    border-radius: 4px;
    font-size: 14px;
    box-sizing: border-box;
    font-family: inherit;
}

.form-control:focus {
    outline: none;
    border-color: #1976d2;
    box-shadow: 0 0 0 3px rgba(25, 118, 210, 0.1);
}

textarea.form-control {
    min-height: 120px;
    resize: vertical;
}

.radio-group {
    display: flex;
    flex-direction: column;
    gap: 12px;
}

.radio-option {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 12px;
    border: 2px solid #e0e0e0;
    border-radius: 8px;
    cursor: pointer;
    transition: all 0.2s;
}

.radio-option:hover {
    border-color: #1976d2;
    background: #f5f9ff;
}

.radio-option input[type="radio"] {
    width: 20px;
    height: 20px;
    cursor: pointer;
}

.radio-option input[type="radio"]:checked + label {
    color: #1976d2;
    font-weight: 500;
}

.btn {
    padding: 12px 24px;
    border: none;
    border-radius: 4px;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    transition: all 0.2s;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.btn-primary {
    background: #1976d2;
    color: white;
    box-shadow: 0 2px 4px rgba(0,0,0,0.2);
}

.btn-primary:hover {
    background: #1565c0;
    box-shadow: 0 4px 8px rgba(0,0,0,0.3);
}

.alert {
    padding: 14px 16px;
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

.recent-notifications {
    background: white;
    padding: 20px;
    border-radius: 8px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

.recent-notifications h3 {
    margin: 0 0 16px 0;
    color: #424242;
    font-size: 18px;
    font-weight: 500;
}

.notification-item {
    padding: 16px;
    border: 1px solid #e0e0e0;
    border-radius: 8px;
    margin-bottom: 12px;
    position: relative;
}

.notification-item:last-child {
    margin-bottom: 0;
}

.notification-header {
    display: flex;
    justify-content: space-between;
    align-items: start;
    margin-bottom: 8px;
}

.notification-title {
    font-weight: 500;
    color: #212121;
    margin-bottom: 4px;
    font-size: 15px;
    flex: 1;
}

.notification-message {
    color: #616161;
    font-size: 13px;
    margin-bottom: 8px;
}

.notification-meta {
    display: flex;
    gap: 16px;
    font-size: 12px;
    color: #9e9e9e;
}

.delete-btn {
    background: #f44336;
    color: white;
    border: none;
    padding: 6px 12px;
    border-radius: 4px;
    cursor: pointer;
    font-size: 12px;
    display: flex;
    align-items: center;
    gap: 4px;
    transition: all 0.2s;
}

.delete-btn:hover {
    background: #d32f2f;
}

.delete-btn .mi {
    font-size: 16px;
}

.target-select {
    display: none;
    margin-top: 12px;
}

.target-select.show {
    display: block;
}

@media (max-width: 768px) {
    .notification-container {
        padding: 16px;
        margin-top: 0;
    }
    
    .page-header h2 {
        font-size: 20px;
    }
    
    .form-card {
        padding: 16px;
    }
    
    .radio-group {
        gap: 8px;
    }
    
    .radio-option {
        padding: 10px;
    }
    
    .notification-meta {
        flex-direction: column;
        gap: 4px;
    }
}
</style>

<div class="notification-container">
    <div class="page-header">
        <h2>
            <span class="mi mi-notifications_active"></span>
            Post Notification
        </h2>
    </div>
    
    <?php if ($message): ?>
    <div class="alert alert-<?php echo $message_type; ?>">
        <span class="mi <?php echo 'mi-' . ($message_type === 'success' ? 'check_circle' : 'error'); ?>"></span>
        <?php echo htmlspecialchars($message); ?>
    </div>
    <?php endif; ?>
    
    <div class="form-card">
        <form method="POST">
            <input type="hidden" name="action" value="post_notification">
            
            <div class="form-group">
                <label>Notification Title *</label>
                <input type="text" name="title" class="form-control" placeholder="e.g., Important Announcement" required>
            </div>
            
            <div class="form-group">
                <label>Message *</label>
                <textarea name="message" class="form-control" placeholder="Enter your notification message..." required></textarea>
            </div>
            
            <div class="form-group">
                <label>Send To *</label>
                <div class="radio-group">
                    <div class="radio-option">
                        <input type="radio" name="target_type" value="all_classes" id="all_classes" onchange="toggleTargetSelect()" required>
                        <label for="all_classes">All My Classes</label>
                    </div>
                    
                    <div class="radio-option">
                        <input type="radio" name="target_type" value="specific_class" id="specific_class" onchange="toggleTargetSelect()">
                        <label for="specific_class">Specific Class</label>
                    </div>
                    
                    <div class="radio-option">
                        <input type="radio" name="target_type" value="specific_stream" id="specific_stream" onchange="toggleTargetSelect()">
                        <label for="specific_stream">Specific Stream</label>
                    </div>
                </div>
                
                <div id="class_select" class="target-select">
                    <label>Select Class</label>
                    <select name="class_id" class="form-control">
                        <option value="">Choose a class</option>
                        <?php foreach ($classes as $class): ?>
                        <option value="<?php echo $class['id']; ?>">
                            <?php echo htmlspecialchars($class['class_name'] . ' - ' . $class['stream_name']); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div id="stream_select" class="target-select">
                    <label>Select Stream</label>
                    <select name="stream_name" class="form-control">
                        <option value="">Choose a stream</option>
                        <?php foreach ($streams as $stream): ?>
                        <option value="<?php echo htmlspecialchars($stream); ?>">
                            <?php echo htmlspecialchars($stream); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            
            <button type="submit" class="btn btn-primary">
                <span class="mi mi-send"></span>
                Post Notification
            </button>
        </form>
    </div>
    
    <?php if (!empty($recent_notifications)): ?>
    <div class="recent-notifications">
        <h3>Recent Notifications</h3>
        <?php foreach ($recent_notifications as $notif): ?>
        <div class="notification-item">
            <div class="notification-title"><?php echo htmlspecialchars($notif['title']); ?></div>
            <div class="notification-message"><?php echo htmlspecialchars($notif['message']); ?></div>
            <div class="notification-meta">
                <span>
                    <?php 
                    if ($notif['target_type'] === 'all_classes') {
                        echo 'All Classes';
                    } elseif ($notif['target_type'] === 'specific_class') {
                        echo $notif['class_name'] . ' - ' . $notif['class_stream'];
                    } else {
                        echo 'Stream: ' . $notif['stream_name'];
                    }
                    ?>
                </span>
                <span><?php echo date('M j, Y g:i A', strtotime($notif['created_at'])); ?></span>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

<script>
function toggleTargetSelect() {
    const allClasses = document.getElementById('all_classes');
    const specificClass = document.getElementById('specific_class');
    const specificStream = document.getElementById('specific_stream');
    
    const classSelect = document.getElementById('class_select');
    const streamSelect = document.getElementById('stream_select');
    
    classSelect.classList.remove('show');
    streamSelect.classList.remove('show');
    
    if (specificClass.checked) {
        classSelect.classList.add('show');
    } else if (specificStream.checked) {
        streamSelect.classList.add('show');
    }
}
</script>

<?php include 'includes/teacher_bottom_nav.php'; ?>

</body>
</html>
