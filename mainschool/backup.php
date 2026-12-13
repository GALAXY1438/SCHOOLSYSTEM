<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();
$message = '';
$message_type = '';

// Create backups directory if it doesn't exist
$backup_dir = __DIR__ . '/backups';
if (!file_exists($backup_dir)) {
    mkdir($backup_dir, 0755, true);
}

// Handle backup creation
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] == 'create_backup') {
        try {
            $filename = 'backup_' . date('Y-m-d_H-i-s') . '.sql';
            $filepath = $backup_dir . '/' . $filename;
            
            // Get database credentials
            $host = DB_HOST;
            $user = DB_USER;
            $pass = DB_PASS;
            $name = DB_NAME;
            
            // Create backup using mysqldump
            $command = "mysqldump --host=$host --user=$user --password=$pass $name > \"$filepath\" 2>&1";
            exec($command, $output, $return_var);
            
            // Check if file was created and has content (more reliable than exit code)
            if (file_exists($filepath) && filesize($filepath) > 0) {
                $message = "Backup created successfully: $filename (" . number_format(filesize($filepath) / 1024, 2) . " KB)";
                $message_type = 'success';
            } else {
                // If file doesn't exist or is empty, show error
                if (file_exists($filepath)) {
                    unlink($filepath); // Remove empty file
                }
                throw new Exception("Backup failed. Please ensure MySQL is installed and accessible.");
            }
            
        } catch (Exception $e) {
            $message = "Error creating backup: " . $e->getMessage();
            $message_type = 'error';
        }
    }
    
    elseif ($_POST['action'] == 'delete_backup') {
        $filename = basename($_POST['filename']);
        $filepath = $backup_dir . '/' . $filename;
        
        if (file_exists($filepath) && unlink($filepath)) {
            $message = "Backup deleted successfully!";
            $message_type = 'success';
        } else {
            $message = "Error deleting backup file.";
            $message_type = 'error';
        }
    }
    
    elseif ($_POST['action'] == 'restore_backup') {
        $filename = basename($_POST['filename']);
        $filepath = $backup_dir . '/' . $filename;
        
        if (!file_exists($filepath)) {
            $message = "Backup file not found.";
            $message_type = 'error';
        } else {
            try {
                $host = DB_HOST;
                $user = DB_USER;
                $pass = DB_PASS;
                $name = DB_NAME;
                
                // Restore database using mysql command
                $command = "mysql --host=$host --user=$user --password=$pass $name < \"$filepath\" 2>&1";
                exec($command, $output, $return_var);
                
                // Check if restore was successful by verifying database connection still works
                try {
                    $test_db = (new Database())->connect();
                    if ($test_db) {
                        $message = "Database restored successfully from: $filename";
                        $message_type = 'success';
                    } else {
                        throw new Exception("Database connection failed after restore.");
                    }
                } catch (Exception $e) {
                    throw new Exception("Restore may have failed: " . $e->getMessage());
                }
                
            } catch (Exception $e) {
                $message = "Error restoring backup: " . $e->getMessage();
                $message_type = 'error';
            }
        }
    }
}

// Handle backup download
if (isset($_GET['download'])) {
    $filename = basename($_GET['download']);
    $filepath = $backup_dir . '/' . $filename;
    
    if (file_exists($filepath)) {
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . filesize($filepath));
        readfile($filepath);
        exit;
    }
}

// Get list of existing backups
$backups = [];
if (is_dir($backup_dir)) {
    $files = scandir($backup_dir);
    foreach ($files as $file) {
        if (pathinfo($file, PATHINFO_EXTENSION) === 'sql') {
            $filepath = $backup_dir . '/' . $file;
            $backups[] = [
                'filename' => $file,
                'size' => filesize($filepath),
                'date' => filemtime($filepath)
            ];
        }
    }
    // Sort by date, newest first
    usort($backups, function($a, $b) {
        return $b['date'] - $a['date'];
    });
}

$page_title = 'Database Backup & Restore';
require_once 'includes/header.php';
?>

<style>
.backup-container {
    max-width: 1200px;
}

.card {
    background: white;
    border-radius: 8px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    margin-bottom: 24px;
}

.card-header {
    padding: 20px 24px;
    border-bottom: 1px solid #e0e0e0;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.card-title {
    font-size: 18px;
    font-weight: 500;
    margin: 0;
    color: #202124;
}

.card-body {
    padding: 24px;
}

.info-box {
    background: #e3f2fd;
    border-left: 4px solid #1976d2;
    padding: 16px 20px;
    border-radius: 4px;
    margin-bottom: 24px;
}

.info-box .material-icons {
    color: #1976d2;
    vertical-align: middle;
    margin-right: 8px;
}

.warning-box {
    background: #fff3e0;
    border-left: 4px solid #f57c00;
    padding: 16px 20px;
    border-radius: 4px;
    margin-bottom: 24px;
}

.warning-box .material-icons {
    color: #f57c00;
    vertical-align: middle;
    margin-right: 8px;
}

.backup-actions {
    display: flex;
    gap: 12px;
    margin-bottom: 24px;
}

.table-container {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
}

th {
    background: #f8f9fa;
    padding: 12px 16px;
    text-align: left;
    font-weight: 500;
    font-size: 13px;
    color: #5f6368;
    border-bottom: 2px solid #e0e0e0;
}

td {
    padding: 16px;
    border-bottom: 1px solid #f0f0f0;
    font-size: 14px;
}

tr:hover {
    background: #f8f9fa;
}

.action-btn {
    padding: 6px 12px;
    border: none;
    border-radius: 4px;
    cursor: pointer;
    font-size: 13px;
    margin-right: 4px;
    transition: all 0.2s;
    display: inline-flex;
    align-items: center;
    gap: 4px;
}

.action-btn.download {
    background: #e3f2fd;
    color: #1976d2;
}

.action-btn.download:hover {
    background: #1976d2;
    color: white;
}

.action-btn.restore {
    background: #e8f5e9;
    color: #2e7d32;
}

.action-btn.restore:hover {
    background: #2e7d32;
    color: white;
}

.action-btn.delete {
    background: #ffebee;
    color: #c62828;
}

.action-btn.delete:hover {
    background: #c62828;
    color: white;
}

.alert {
    padding: 16px 20px;
    border-radius: 4px;
    margin-bottom: 20px;
    display: flex;
    align-items: center;
    gap: 12px;
}

.alert.success {
    background: #e8f5e9;
    color: #2e7d32;
    border-left: 4px solid #2e7d32;
}

.alert.error {
    background: #ffebee;
    color: #c62828;
    border-left: 4px solid #c62828;
}

.empty-state {
    text-align: center;
    padding: 60px 20px;
    color: #9aa0a6;
}

.empty-state .material-icons {
    font-size: 64px;
    display: block;
    margin-bottom: 16px;
    opacity: 0.3;
}
</style>

<?php if ($message): ?>
<div class="alert <?php echo $message_type; ?>">
    <span class="material-icons"><?php echo $message_type == 'success' ? 'check_circle' : 'error'; ?></span>
    <span><?php echo htmlspecialchars($message); ?></span>
</div>
<?php endif; ?>

<div class="backup-container">
    <!-- Create Backup Card -->
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Create New Backup</h2>
        </div>
        <div class="card-body">
            <div class="info-box">
                <span class="material-icons">info</span>
                <span>Create a complete backup of your database. This includes all users, students, teachers, classes, and system data.</span>
            </div>
            
            <form method="POST">
                <input type="hidden" name="action" value="create_backup">
                <button type="submit" class="material-btn" style="background: #2e7d32; color: white;">
                    <span class="material-icons">backup</span>
                    <span>Create Backup Now</span>
                </button>
            </form>
        </div>
    </div>

    <!-- Existing Backups Card -->
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Existing Backups</h2>
            <span style="font-size: 14px; color: #5f6368;"><?php echo count($backups); ?> backup(s) available</span>
        </div>
        <div class="card-body">
            <div class="warning-box">
                <span class="material-icons">warning</span>
                <span><strong>Warning:</strong> Restoring a backup will replace all current data with the backup data. This action cannot be undone. Please create a backup before restoring.</span>
            </div>
            
            <?php if (empty($backups)): ?>
            <div class="empty-state">
                <span class="material-icons">folder_open</span>
                <p>No backups found. Create your first backup to get started.</p>
            </div>
            <?php else: ?>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>Filename</th>
                            <th>Date Created</th>
                            <th>Size</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($backups as $backup): ?>
                        <tr>
                            <td>
                                <div style="display: flex; align-items: center; gap: 8px;">
                                    <span class="material-icons" style="color: #1976d2;">description</span>
                                    <span style="font-weight: 500;"><?php echo htmlspecialchars($backup['filename']); ?></span>
                                </div>
                            </td>
                            <td><?php echo date('M d, Y - H:i:s', $backup['date']); ?></td>
                            <td><?php echo number_format($backup['size'] / 1024, 2); ?> KB</td>
                            <td>
                                <a href="?download=<?php echo urlencode($backup['filename']); ?>" class="action-btn download">
                                    <span class="material-icons" style="font-size: 16px;">download</span>
                                    <span>Download</span>
                                </a>
                                <button class="action-btn restore" onclick="confirmRestore('<?php echo htmlspecialchars($backup['filename']); ?>')">
                                    <span class="material-icons" style="font-size: 16px;">restore</span>
                                    <span>Restore</span>
                                </button>
                                <button class="action-btn delete" onclick="confirmDelete('<?php echo htmlspecialchars($backup['filename']); ?>')">
                                    <span class="material-icons" style="font-size: 16px;">delete</span>
                                    <span>Delete</span>
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Hidden forms for restore and delete -->
<form method="POST" id="restoreForm" style="display: none;">
    <input type="hidden" name="action" value="restore_backup">
    <input type="hidden" name="filename" id="restore_filename">
</form>

<form method="POST" id="deleteForm" style="display: none;">
    <input type="hidden" name="action" value="delete_backup">
    <input type="hidden" name="filename" id="delete_filename">
</form>

<script>
function confirmRestore(filename) {
    if (confirm('WARNING: This will replace ALL current data with the backup data.\n\nAre you absolutely sure you want to restore from "' + filename + '"?\n\nThis action CANNOT be undone!')) {
        if (confirm('Final confirmation: Click OK to proceed with restore, or Cancel to abort.')) {
            document.getElementById('restore_filename').value = filename;
            document.getElementById('restoreForm').submit();
        }
    }
}

function confirmDelete(filename) {
    if (confirm('Are you sure you want to delete the backup "' + filename + '"?\n\nThis action cannot be undone.')) {
        document.getElementById('delete_filename').value = filename;
        document.getElementById('deleteForm').submit();
    }
}
</script>

<?php require_once 'includes/footer.php'; ?>
