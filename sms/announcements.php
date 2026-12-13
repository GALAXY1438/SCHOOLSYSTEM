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

/* Compact dialog */
.modal {
    display: none;
    position: fixed;
    inset: 0;
    z-index: 1000;
    align-items: center;
    justify-content: center;
    padding: 16px;
    background: rgba(0,0,0,0.45);
}

.modal.show {
    display: flex;
}

.modal-content {
    width: 100%;
    max-width: 440px;
    max-height: 90vh;
    overflow-y: auto;
    padding: 14px;
    background: var(--mono-surface, #fff);
    border: 1px solid var(--mono-border, #dedede);
    border-radius: 10px;
    box-shadow: var(--mono-shadow, 0 18px 40px rgba(0,0,0,0.18));
}

.modal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 12px;
    padding-bottom: 10px;
    border-bottom: 1px solid var(--mono-border, #dedede);
}

.modal-header h2 {
    margin: 0;
    font-size: 14px;
    font-weight: 600;
    color: var(--mono-text, #111);
}

.close-btn {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 28px;
    height: 28px;
    padding: 0;
    background: none;
    border: none;
    border-radius: 6px;
    color: var(--mono-text-2, #4a4a4a);
    cursor: pointer;
}

.close-btn .material-icons { font-size: 18px; }

.close-btn:hover {
    background: var(--mono-hover, #ededed);
}

/* Compact form */
.form-group {
    margin-bottom: 10px;
}

.form-group label {
    display: block;
    margin-bottom: 5px;
    font-size: 10.5px;
    font-weight: 600;
    letter-spacing: .5px;
    text-transform: uppercase;
    color: var(--mono-muted, #7c7c7c);
}

.form-control {
    width: 100%;
    padding: 7px 10px;
    box-sizing: border-box;
    background: var(--mono-surface-2, #f7f7f7);
    border: 1px solid var(--mono-border, #dedede);
    border-radius: 6px;
    font-size: 12.5px;
    font-family: 'Roboto', 'Segoe UI', Arial, sans-serif;
    color: var(--mono-text, #111);
}

.form-control:focus {
    outline: none;
    border-color: var(--mono-border-strong, #111);
    box-shadow: 0 0 0 2px var(--mono-ring, rgba(0,0,0,.08));
}

textarea.form-control {
    min-height: 84px;
    resize: vertical;
}

.modal-actions {
    display: flex;
    justify-content: flex-end;
    gap: 8px;
    margin-top: 14px;
}

.modal-btn {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    height: 30px;
    padding: 0 12px;
    font-family: inherit;
    font-size: 12px;
    font-weight: 500;
    color: var(--mono-text, #111);
    background: transparent;
    border: 1px solid var(--mono-border-strong, #111);
    border-radius: 6px;
    cursor: pointer;
}

.modal-btn .material-icons { font-size: 16px; }

.modal-btn:hover { background: var(--mono-hover, #ededed); }

.modal-btn-primary {
    background: var(--mono-solid, #111);
    border-color: var(--mono-solid, #111);
    color: var(--mono-on-solid, #fff);
}

.modal-btn-primary:hover {
    background: var(--mono-solid, #111);
    color: var(--mono-on-solid, #fff);
    opacity: .9;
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

<style>
/* Compact monochrome announcements layout */
.announcements-container { padding: 0; }
.announcements-container .page-header {
    margin: 0 0 18px;
    padding: 0 0 12px;
    border-bottom: 1px solid var(--mono-border);
}
.announcements-container .page-header h1 {
    font-size: 20px !important;
    font-weight: 600 !important;
    line-height: 1.3;
    color: var(--mono-text);
}
.announcements-container .btn-primary {
    height: 30px;
    padding: 0 12px;
    border: 1px solid var(--mono-border-strong);
    border-radius: 6px;
    font-size: 12px;
    font-weight: 500;
    letter-spacing: 0;
    text-transform: none;
    box-shadow: none;
    background: var(--mono-solid);
    color: var(--mono-on-solid);
}
.announcements-container .btn-primary:hover {
    background: var(--mono-text-2);
    box-shadow: none;
}
.announcements-container .announcement-card {
    padding: 16px;
    border: 1px solid var(--mono-border);
    border-left: 3px solid var(--mono-border-strong);
    border-radius: 10px;
    box-shadow: none;
    background: var(--mono-surface);
}
.announcements-container .announcement-card:hover { box-shadow: none; }
.announcements-container .announcement-card.priority-urgent { border-left-color: var(--mono-border-strong); }
.announcements-container .announcement-card.priority-high { border-left-color: var(--mono-text-2); }
.announcements-container .announcement-card.priority-normal { border-left-color: var(--mono-muted); }
.announcements-container .announcement-card.priority-low { border-left-color: var(--mono-border); }
.announcement-title {
    font-size: 14px;
    font-weight: 600;
    color: var(--mono-text);
}
.announcement-meta { gap: 10px; font-size: 11.5px; color: var(--mono-muted); }
.meta-badge, .priority-badge {
    padding: 2px 8px;
    border: 1px solid var(--mono-border);
    border-radius: 999px;
    font-size: 10px;
    font-weight: 600;
    letter-spacing: .4px;
    text-transform: uppercase;
    background: var(--mono-surface-2);
    color: var(--mono-text);
}
.priority-badge.priority-urgent {
    background: var(--mono-solid);
    border-color: var(--mono-border-strong);
    color: var(--mono-on-solid);
}
.announcement-message {
    font-size: 12.5px;
    line-height: 1.6;
    color: var(--mono-text-2);
}
.announcement-actions {
    gap: 6px;
    padding-top: 10px;
    border-top: 1px solid var(--mono-border);
}
.announcement-actions .btn-icon {
    height: 28px;
    padding: 0 10px;
    border-radius: 6px;
    font-size: 11.5px;
    letter-spacing: 0;
    text-transform: none;
    box-shadow: none;
}
.announcement-actions .btn-archive {
    background: transparent;
    color: var(--mono-text);
    border: 1px solid var(--mono-border-strong);
}
.announcement-actions .btn-archive:hover { background: var(--mono-hover); }
.announcement-actions .btn-delete {
    background: transparent;
    color: var(--mono-text);
    border: 1px dashed var(--mono-border-strong);
}
.announcement-actions .btn-delete:hover {
    background: var(--mono-solid);
    color: var(--mono-on-solid);
}
.announcements-container .empty-state { padding: 48px 20px; }
.announcements-container .empty-state .material-icons {
    font-size: 44px;
    color: var(--mono-muted);
    margin-bottom: 10px;
}
.announcements-container .empty-state h3 {
    font-size: 14px;
    font-weight: 600;
    color: var(--mono-text);
    margin-bottom: 4px;
}
.announcements-container .empty-state p {
    font-size: 12.5px;
    color: var(--mono-muted);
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
            <h2>New announcement</h2>
            <button onclick="closeCreateModal()" class="close-btn" aria-label="Close">
                <span class="material-icons">close</span>
            </button>
        </div>
        
        <form method="POST">
            <input type="hidden" name="action" value="create_announcement">
            
            <div class="form-group">
                <label>Title</label>
                <input type="text" name="title" required class="form-control" placeholder="Short title">
            </div>
            
            <div class="form-group">
                <label>Message</label>
                <textarea name="message" required class="form-control" placeholder="Write the announcement"></textarea>
            </div>
            
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                <div class="form-group">
                    <label>Audience</label>
                    <select name="target_audience" required class="form-control">
                        <option value="all">Everyone</option>
                        <option value="teachers">Teachers</option>
                        <option value="parents">Parents</option>
                        <option value="students">Students</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label>Priority</label>
                    <select name="priority" required class="form-control">
                        <option value="normal">Normal</option>
                        <option value="high">High</option>
                        <option value="urgent">Urgent</option>
                        <option value="low">Low</option>
                    </select>
                </div>
            </div>
            
            <div class="form-group">
                <label>Expires (optional)</label>
                <input type="datetime-local" name="expires_at" class="form-control">
            </div>
            
            <div class="modal-actions">
                <button type="button" onclick="closeCreateModal()" class="modal-btn">
                    Cancel
                </button>
                <button type="submit" class="modal-btn modal-btn-primary">
                    <span class="material-icons">send</span>
                    Post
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

document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') closeCreateModal();
});
</script>

<?php include 'includes/footer.php'; ?>
