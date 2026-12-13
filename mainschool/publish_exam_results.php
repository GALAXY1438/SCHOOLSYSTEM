<?php
/**
 * Publish Exam Results
 * This page allows admins to publish exam results and notify parents
 */

require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';
require_once 'includes/notification_helper.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$message = '';
$message_type = '';

// Handle publish action
if (isset($_POST['publish_exam'])) {
    $exam_id = (int)$_POST['exam_id'];
    
    try {
        // Get exam details
        $stmt = $db->prepare("SELECT exam_name, class_name FROM exams_new WHERE id = ?");
        $stmt->execute([$exam_id]);
        $exam = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($exam) {
            // Update exam status to published
            $stmt = $db->prepare("UPDATE exams_new SET status = 'published', updated_at = NOW() WHERE id = ?");
            $stmt->execute([$exam_id]);
            
            // Notify all parents
            notifyRole($db, 'parent', 
                'Exam Results Published', 
                "Exam results for '{$exam['exam_name']}' ({$exam['class_name']}) are now available. Check your child's performance.",
                'success'
            );
            
            // Notify all users
            notifyAllUsers($db, 
                'Exam Results Available', 
                "Results for '{$exam['exam_name']}' ({$exam['class_name']}) have been published.",
                'info'
            );
            
            $message = "Exam results published successfully! Notifications sent to parents.";
            $message_type = 'success';
        }
    } catch (Exception $e) {
        $message = "Error: " . $e->getMessage();
        $message_type = 'error';
    }
}

// Get completed exams that haven't been published
$stmt = $db->query("
    SELECT * FROM exams_new 
    WHERE status = 'completed' 
    ORDER BY exam_date DESC
");
$completed_exams = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get published exams
$stmt = $db->query("
    SELECT * FROM exams_new 
    WHERE status = 'published' 
    ORDER BY updated_at DESC
    LIMIT 10
");
$published_exams = $stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = "Publish Exam Results";
include 'includes/header.php';
?>

<style>
.publish-container {
    max-width: 100%;
}

.exam-card {
    background: white;
    border-radius: 8px;
    padding: 20px;
    margin-bottom: 16px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.exam-info h4 {
    margin: 0 0 8px 0;
    color: #202124;
}

.exam-meta {
    display: flex;
    gap: 16px;
    font-size: 14px;
    color: #5f6368;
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
}

.btn-success {
    background: #2e7d32;
    color: white;
}

.btn-success:hover {
    background: #1b5e20;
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

.status-badge {
    padding: 4px 12px;
    border-radius: 12px;
    font-size: 12px;
    font-weight: 500;
}

.status-completed {
    background: #fff3e0;
    color: #f57c00;
}

.status-published {
    background: #e8f5e9;
    color: #2e7d32;
}
</style>

<div class="publish-container">
    <?php if ($message): ?>
    <div class="alert alert-<?php echo $message_type; ?>">
        <span class="material-icons"><?php echo $message_type == 'success' ? 'check_circle' : 'error'; ?></span>
        <span><?php echo htmlspecialchars($message); ?></span>
    </div>
    <?php endif; ?>

    <h2 style="margin: 0 0 24px 0;">Publish Exam Results</h2>

    <h3 style="margin: 0 0 16px 0;">Completed Exams (Ready to Publish)</h3>
    
    <?php if (empty($completed_exams)): ?>
    <div style="text-align: center; padding: 60px 20px; background: white; border-radius: 8px; margin-bottom: 32px;">
        <span class="material-icons" style="font-size: 64px; color: #e0e0e0;">assignment_turned_in</span>
        <h3 style="margin: 16px 0 8px 0; color: #5f6368;">No Completed Exams</h3>
        <p style="margin: 0; color: #9aa0a6;">All exams have been published or are still in progress</p>
    </div>
    <?php else: ?>
        <?php foreach ($completed_exams as $exam): ?>
        <div class="exam-card">
            <div class="exam-info">
                <h4><?php echo htmlspecialchars($exam['exam_name']); ?></h4>
                <div class="exam-meta">
                    <span><span class="material-icons" style="font-size: 16px; vertical-align: middle;">school</span> <?php echo htmlspecialchars($exam['class_name']); ?></span>
                    <span><span class="material-icons" style="font-size: 16px; vertical-align: middle;">event</span> <?php echo date('M d, Y', strtotime($exam['exam_date'])); ?></span>
                    <span class="status-badge status-completed">Completed</span>
                </div>
            </div>
            
            <form method="POST" style="margin: 0;">
                <input type="hidden" name="exam_id" value="<?php echo $exam['id']; ?>">
                <button type="submit" name="publish_exam" class="btn btn-success" onclick="return confirm('Publish results and notify parents?')">
                    <span class="material-icons">publish</span>
                    Publish Results
                </button>
            </form>
        </div>
        <?php endforeach; ?>
    <?php endif; ?>

    <h3 style="margin: 32px 0 16px 0;">Recently Published Exams</h3>
    
    <?php if (empty($published_exams)): ?>
    <div style="text-align: center; padding: 40px 20px; background: white; border-radius: 8px;">
        <p style="margin: 0; color: #9aa0a6;">No published exams yet</p>
    </div>
    <?php else: ?>
        <?php foreach ($published_exams as $exam): ?>
        <div class="exam-card">
            <div class="exam-info">
                <h4><?php echo htmlspecialchars($exam['exam_name']); ?></h4>
                <div class="exam-meta">
                    <span><span class="material-icons" style="font-size: 16px; vertical-align: middle;">school</span> <?php echo htmlspecialchars($exam['class_name']); ?></span>
                    <span><span class="material-icons" style="font-size: 16px; vertical-align: middle;">event</span> <?php echo date('M d, Y', strtotime($exam['exam_date'])); ?></span>
                    <span><span class="material-icons" style="font-size: 16px; vertical-align: middle;">schedule</span> Published: <?php echo date('M d, Y g:i A', strtotime($exam['updated_at'])); ?></span>
                    <span class="status-badge status-published">Published</span>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<?php include 'includes/footer.php'; ?>
