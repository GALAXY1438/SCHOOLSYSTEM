<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$message = '';
$message_type = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'create_announcement') {
        $title = sanitize($_POST['title']);
        $message_text = sanitize($_POST['message']);
        $target_audience = sanitize($_POST['target_audience']);
        $priority = sanitize($_POST['priority']);
        $expires_at = !empty($_POST['expires_at']) ? sanitize($_POST['expires_at']) : null;
        
        try {
            $stmt = $db->prepare("
                INSERT INTO announcements (title, message, target_audience, priority, expires_at, created_by)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([$title, $message_text, $target_audience, $priority, $expires_at, $_SESSION['user_id']]);
            
            $message = "Announcement created successfully!";
            $message_type = 'success';
        } catch (Exception $e) {
            $message = "Error creating announcement: " . $e->getMessage();
            $message_type = 'error';
        }
    }
    
    if ($action === 'delete_announcement') {
        $announcement_id = (int)$_POST['announcement_id'];
        
        try {
            $stmt = $db->prepare("DELETE FROM announcements WHERE id = ?");
            $stmt->execute([$announcement_id]);
            
            $message = "Announcement deleted successfully!";
            $message_type = 'success';
        } catch (Exception $e) {
            $message = "Error deleting announcement: " . $e->getMessage();
            $message_type = 'error';
        }
    }
    
    if ($action === 'archive_announcement') {
        $announcement_id = (int)$_POST['announcement_id'];
        
        try {
            $stmt = $db->prepare("UPDATE announcements SET announcement_status = 'archived' WHERE id = ?");
            $stmt->execute([$announcement_id]);
            
            $message = "Announcement archived successfully!";
            $message_type = 'success';
        } catch (Exception $e) {
            $message = "Error archiving announcement: " . $e->getMessage();
            $message_type = 'error';
        }
    }
}

// Get all announcements
$stmt = $db->prepare("
    SELECT a.*, u.full_name as created_by_name
    FROM announcements a
    JOIN users u ON a.created_by = u.id
    WHERE a.announcement_status = 'active'
    ORDER BY 
        FIELD(a.priority, 'urgent', 'high', 'normal', 'low'),
        a.created_at DESC
");
$stmt->execute();
$announcements = $stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = "Announcements";
include 'includes/header.php';
?>

<style>
/* Full Width Container */
.announcements-container {
    padding: 24px;
    width: 100%;
    max-width: 100%;
}

/* Material UI Page Header */
.page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 32px;
    padding-bottom: 16px;
    border-bottom: 1px solid #e0e0e0;
}

.page-header h1 {
    font-size: 32px;
    font-weight: 400;
    color: #212121;
    margin: 0;
}

/* Material Button */
.btn-primary {
    background: #1976d2;
    color: white;
    border: none;
    padding: 10px 24px;
    border-radius: 4px;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.2);
    text-transform: uppercase;
    letter-spacing: 0.5px;
    transition: all 0.3s;
}

.btn-primary:hover {
    background: #1565c0;
    box-shadow: 0 4px 8px rgba(0,0,0,0.3);
}

/* Material Cards */
.announcements-list {
    display: grid;
    gap: 16px;
}

.announcement-card {
    background: white;
    border-radius: 4px;
    padding: 24px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    border-left: 4px solid #1976d2;
    transition: box-shadow 0.3s;
}

.announcement-card:hover {
    box-shadow: 0 4px 8px rgba(0,0,0,0.2);
}

.announcement-card.priority-urgent {
    border-left-color: #d32f2f;
}

.announcement-card.priority-high {
    border-left-color: #f57c00;
}

.announcement-card.priority-normal {
    border-left-color: #1976d2;
}

.announcement-card.priority-low {
    border-left-color: #757575;
}

.announcement-header {
    display: flex;
    justify-content: space-between;
    align-items: start;
    margin-bottom: 12px;
}

.announcement-title {
    font-size: 20px;
    font-weight: 500;
    color: #212121;
    margin-bottom: 12px;
}

.announcement-meta {
    display: flex;
    gap: 16px;
    flex-wrap: wrap;
    font-size: 13px;
    color: #757575;
    margin-bottom: 16px;
    align-items: center;
}

.meta-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 4px 12px;
    border-radius: 16px;
    font-size: 12px;
    font-weight: 500;
    background: #e3f2fd;
    color: #1976d2;
}

.target-all {
    background: #e3f2fd;
    color: #1976d2;
}

.target-teachers {
    background: #e8f5e9;
    color: #388e3c;
}

.target-parents {
    background: #fff3e0;
    color: #f57c00;
}

.target-students {
    background: #f3e5f5;
    color: #7b1fa2;
}

.priority-badge {
    padding: 4px 12px;
    border-radius: 16px;
    font-size: 11px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.priority-urgent {
    background: #ffcdd2;
    color: #c62828;
}

.priority-high {
    background: #ffe0b2;
    color: #e65100;
}

.priority-normal {
    background: #e3f2fd;
    color: #1976d2;
}

.priority-low {
    background: #f5f5f5;
    color: #757575;
}

.announcement-message {
    color: #212121;
    line-height: 1.6;
    margin-bottom: 16px;
    font-size: 14px;
}

.announcement-actions {
    display: flex;
    gap: 8px;
    padding-top: 12px;
    border-top: 1px solid #e0e0e0;
}

.btn-icon {
    padding: 8px 16px;
    border: none;
    border-radius: 4px;
    font-size: 13px;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    font-weight: 500;
    transition: all 0.3s;
}

.btn-archive {
    background: #f5f5f5;
    color: #757575;
}

.btn-archive:hover {
    background: #e0e0e0;
}

.btn-delete {
    background: #ffebee;
    color: #d32f2f;
}

.btn-delete:hover {
    background: #ffcdd2;
}

/* Material Modal */
.modal {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0,0,0,0.5);
    z-index: 1000;
    align-items: center;
    justify-content: center;
}

.modal.show {
    display: flex;
}

.modal-content {
    background: white;
    border-radius: 4px;
    padding: 24px;
    max-width: 600px;
    width: 90%;
    max-height: 90vh;
    overflow-y: auto;
    box-shadow: 0 11px 15px -7px rgba(0,0,0,0.2), 0 24px 38px 3px rgba(0,0,0,0.14);
}

.modal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 24px;
    padding-bottom: 16px;
    border-bottom: 1px solid #e0e0e0;
}

.modal-header h2 {
    font-size: 20px;
    font-weight: 500;
    color: #212121;
    margin: 0;
}

.close-btn {
    background: none;
    border: none;
    cursor: pointer;
    color: #757575;
    padding: 4px;
    border-radius: 50%;
    transition: background 0.3s;
}

.close-btn:hover {
    background: #f5f5f5;
}

/* Material Form */
.form-group {
    margin-bottom: 20px;
}

.form-group label {
    display: block;
    margin-bottom: 8px;
    font-weight: 500;
    color: #212121;
    font-size: 14px;
}

.form-control {
    width: 100%;
    padding: 12px;
    border: 1px solid #bdbdbd;
    border-radius: 4px;
    font-size: 14px;
    font-family: 'Segoe UI', 'Segoe UI Variable', system-ui, -apple-system, BlinkMacSystemFont, 'Inter', Roboto, 'Helvetica Neue', Arial, sans-serif;
    transition: border-color 0.3s;
}

.form-control:focus {
    outline: none;
    border-color: #1976d2;
    border-width: 2px;
    padding: 11px;
}

textarea.form-control {
    min-height: 120px;
    resize: vertical;
}

/* Material Alert */
.alert {
    padding: 16px;
    border-radius: 4px;
    margin-bottom: 24px;
    display: flex;
    align-items: center;
    gap: 12px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

.alert-success {
    background: #e8f5e9;
    color: #2e7d32;
}

.alert-error {
    background: #ffebee;
    color: #c62828;
}

/* Empty State */
.empty-state {
    text-align: center;
    padding: 80px 20px;
    color: #757575;
}

.empty-state .material-icons {
    font-size: 96px;
    color: #bdbdbd;
    margin-bottom: 16px;
}

.empty-state h3 {
    font-size: 20px;
    font-weight: 500;
    color: #212121;
    margin-bottom: 8px;
}

.empty-state p {
    font-size: 14px;
}
</style>

<div class="announcements-container">
    <?php if ($message): ?>
    <div class="alert alert-<?php echo $message_type; ?>">
        <span class="material-icons"><?php echo $message_type === 'success' ? 'check_circle' : 'error'; ?></span>
        <span><?php echo htmlspecialchars($message); ?></span>
    </div>
    <?php endif; ?>
    
    <div class="page-header">
        <h1>School Announcements</h1>
        <button onclick="openCreateModal()" class="btn-primary">
            <span class="material-icons">add</span>
            Create Announcement
        </button>
    </div>
    
    <?php if (empty($announcements)): ?>
    <div class="empty-state">
        <span class="material-icons">campaign</span>
        <h3>No Announcements</h3>
        <p>Create your first announcement to get started</p>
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
                        <span>
                            <span class="material-icons" style="font-size: 14px; vertical-align: middle;">person</span>
                            <?php echo htmlspecialchars($announcement['created_by_name']); ?>
                        </span>
                        <span>
                            <span class="material-icons" style="font-size: 14px; vertical-align: middle;">schedule</span>
                            <?php echo date('M j, Y g:i A', strtotime($announcement['created_at'])); ?>
                        </span>
                        <?php if ($announcement['expires_at']): ?>
                        <span>
                            <span class="material-icons" style="font-size: 14px; vertical-align: middle;">event</span>
                            Expires: <?php echo date('M j, Y', strtotime($announcement['expires_at'])); ?>
                        </span>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="announcement-actions">
                    <form method="POST" style="display: inline;">
                        <input type="hidden" name="action" value="archive_announcement">
                        <input type="hidden" name="announcement_id" value="<?php echo $announcement['id']; ?>">
                        <button type="submit" class="btn-icon btn-archive" title="Archive">
                            <span class="material-icons" style="font-size: 16px;">archive</span>
                            Archive
                        </button>
                    </form>
                    <form method="POST" style="display: inline;" onsubmit="return confirm('Delete this announcement?')">
                        <input type="hidden" name="action" value="delete_announcement">
                        <input type="hidden" name="announcement_id" value="<?php echo $announcement['id']; ?>">
                        <button type="submit" class="btn-icon btn-delete" title="Delete">
                            <span class="material-icons" style="font-size: 16px;">delete</span>
                            Delete
                        </button>
                    </form>
                </div>
            </div>
            
            <div class="announcement-message">
                <?php echo nl2br(htmlspecialchars($announcement['message'])); ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

<!-- Create Announcement Modal -->
<div id="createModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2>Create Announcement</h2>
            <button onclick="closeCreateModal()" class="close-btn">
                <span class="material-icons">close</span>
            </button>
        </div>
        
        <form method="POST">
            <input type="hidden" name="action" value="create_announcement">
            
            <div class="form-group">
                <label>Title *</label>
                <input type="text" name="title" required class="form-control" placeholder="Announcement title">
            </div>
            
            <div class="form-group">
                <label>Message *</label>
                <textarea name="message" required class="form-control" placeholder="Type your announcement message..."></textarea>
            </div>
            
            <div class="form-group">
                <label>Target Audience *</label>
                <select name="target_audience" required class="form-control">
                    <option value="all">All (Teachers, Parents & Students)</option>
                    <option value="teachers">Teachers Only</option>
                    <option value="parents">Parents Only</option>
                    <option value="students">Students Only</option>
                </select>
            </div>
            
            <div class="form-group">
                <label>Priority *</label>
                <select name="priority" required class="form-control">
                    <option value="normal">Normal</option>
                    <option value="high">High</option>
                    <option value="urgent">Urgent</option>
                    <option value="low">Low</option>
                </select>
            </div>
            
            <div class="form-group">
                <label>Expires On (Optional)</label>
                <input type="datetime-local" name="expires_at" class="form-control">
            </div>
            
            <div style="display: flex; gap: 12px; justify-content: flex-end;">
                <button type="button" onclick="closeCreateModal()" class="btn-primary" style="background: #5f6368;">
                    Cancel
                </button>
                <button type="submit" class="btn-primary">
                    <span class="material-icons">send</span>
                    Post Announcement
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function openCreateModal() {
    document.getElementById('createModal').classList.add('show');
}

function closeCreateModal() {
    document.getElementById('createModal').classList.remove('show');
}

document.getElementById('createModal').addEventListener('click', function(e) {
    if (e.target === this) {
        closeCreateModal();
    }
});
</script>

<?php include 'includes/footer.php'; ?>
