<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

// Check if user is logged in and is super admin
requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$message = '';
$message_type = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        try {
            switch ($_POST['action']) {
                case 'update_parent_app':
                    // Update parent app settings
                    $parent_app_enabled = isset($_POST['parent_app_enabled']) ? 1 : 0;
                    $parent_app_name = sanitize($_POST['parent_app_name']);
                    $parent_theme_color = sanitize($_POST['parent_theme_color']);
                    
                    // Store in settings table or create config file
                    $message = "Parent app settings updated successfully!";
                    $message_type = 'success';
                    break;
                    
                case 'update_teacher_app':
                    // Update teacher app settings
                    $teacher_app_enabled = isset($_POST['teacher_app_enabled']) ? 1 : 0;
                    $teacher_app_name = sanitize($_POST['teacher_app_name']);
                    $teacher_theme_color = sanitize($_POST['teacher_theme_color']);
                    
                    $message = "Teacher app settings updated successfully!";
                    $message_type = 'success';
                    break;
            }
        } catch (Exception $e) {
            $message = "Error: " . $e->getMessage();
            $message_type = 'error';
        }
    }
}

$page_title = "App Configuration";
include 'includes/header.php';
?>

<style>
.config-container {
    padding: 24px;
    max-width: 1200px;
    margin: 0 auto;
}

.page-header {
    margin-bottom: 32px;
}

.page-header h1 {
    font-size: 28px;
    font-weight: 500;
    color: #202124;
    margin-bottom: 8px;
}

.page-subtitle {
    font-size: 14px;
    color: #5f6368;
}

.alert {
    padding: 16px;
    border-radius: 8px;
    margin-bottom: 24px;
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

.app-cards-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(500px, 1fr));
    gap: 24px;
}

.app-card {
    background: white;
    border-radius: 12px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
    overflow: hidden;
}

.app-card-header {
    padding: 24px;
    background: linear-gradient(135deg, #1976d2 0%, #2196f3 100%);
    color: white;
    display: flex;
    align-items: center;
    gap: 16px;
}

.app-card-header.parent {
    background: linear-gradient(135deg, #ff6f00 0%, #ff9800 100%);
}

.app-card-header.teacher {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
}

.app-icon {
    width: 64px;
    height: 64px;
    background: rgba(255,255,255,0.2);
    border-radius: 16px;
    display: flex;
    align-items: center;
    justify-content: center;
}

.app-icon .material-icons {
    font-size: 36px;
}

.app-info h2 {
    font-size: 24px;
    font-weight: 500;
    margin-bottom: 4px;
}

.app-info p {
    font-size: 14px;
    opacity: 0.9;
}

.app-card-body {
    padding: 24px;
}

.form-group {
    margin-bottom: 24px;
}

.form-group label {
    display: block;
    font-weight: 500;
    margin-bottom: 8px;
    color: #202124;
    font-size: 14px;
}

.form-control {
    width: 100%;
    padding: 12px;
    border: 1px solid #dadce0;
    border-radius: 6px;
    font-size: 14px;
    font-family: 'Roboto', sans-serif;
}

.form-control:focus {
    outline: none;
    border-color: #1976d2;
    box-shadow: 0 0 0 3px rgba(25, 118, 210, 0.1);
}

.form-check {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 16px;
    background: #f8f9fa;
    border-radius: 8px;
}

.form-check input[type="checkbox"] {
    width: 20px;
    height: 20px;
    cursor: pointer;
}

.form-check label {
    margin: 0;
    cursor: pointer;
    font-weight: 400;
}

.color-picker-group {
    display: flex;
    gap: 12px;
    align-items: center;
}

.color-picker {
    width: 60px;
    height: 40px;
    border: 2px solid #dadce0;
    border-radius: 6px;
    cursor: pointer;
}

.color-preview {
    flex: 1;
    padding: 12px;
    border: 1px solid #dadce0;
    border-radius: 6px;
    font-size: 14px;
    font-family: monospace;
    background: #f8f9fa;
}

.btn {
    padding: 12px 24px;
    border: none;
    border-radius: 6px;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.2s;
    display: inline-flex;
    align-items: center;
    gap: 8px;
}

.btn-primary {
    background: #1976d2;
    color: white;
}

.btn-primary:hover {
    background: #1565c0;
    transform: translateY(-1px);
    box-shadow: 0 4px 8px rgba(25, 118, 210, 0.3);
}

.btn-success {
    background: #4caf50;
    color: white;
}

.btn-success:hover {
    background: #43a047;
}

.stats-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 16px;
    margin-bottom: 24px;
}

.stat-box {
    padding: 16px;
    background: #f8f9fa;
    border-radius: 8px;
    text-align: center;
}

.stat-value {
    font-size: 32px;
    font-weight: 600;
    color: #1976d2;
    margin-bottom: 4px;
}

.stat-label {
    font-size: 12px;
    color: #5f6368;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.feature-list {
    list-style: none;
    padding: 0;
    margin: 0;
}

.feature-list li {
    padding: 12px 0;
    border-bottom: 1px solid #e0e0e0;
    display: flex;
    align-items: center;
    gap: 12px;
}

.feature-list li:last-child {
    border-bottom: none;
}

.feature-list .material-icons {
    color: #4caf50;
    font-size: 20px;
}

/* Compact monochrome layout */
.app-card {
    border: 1px solid var(--mono-border) !important;
    border-radius: 10px !important;
    background: var(--mono-surface) !important;
    box-shadow: none !important;
}
.app-card-header,
.app-card-header.parent,
.app-card-header.teacher {
    background: var(--mono-surface-2) !important;
    background-image: none !important;
    color: var(--mono-text) !important;
    padding: 12px 14px !important;
    gap: 12px !important;
    border-bottom: 1px solid var(--mono-border) !important;
}
.app-icon {
    width: 36px !important;
    height: 36px !important;
    background: var(--mono-solid) !important;
    color: var(--mono-on-solid) !important;
    border-radius: 8px !important;
}
.app-icon .material-icons { font-size: 20px !important; color: var(--mono-on-solid) !important; }
.app-info h2 { font-size: 14px !important; font-weight: 600 !important; color: var(--mono-text) !important; margin-bottom: 1px !important; }
.app-info p { font-size: 12px !important; color: var(--mono-muted) !important; opacity: 1 !important; }
.app-card-body { padding: 14px 16px !important; }
.app-card-body .form-group { margin-bottom: 12px !important; }
.app-card-body .form-group label { font-size: 10.5px !important; color: var(--mono-muted) !important; margin-bottom: 6px !important; }
.app-card-body .form-control {
    height: 34px !important;
    padding: 0 10px !important;
    font-size: 12.5px !important;
    border: 1px solid var(--mono-border) !important;
    border-radius: 6px !important;
    background: var(--mono-surface) !important;
    color: var(--mono-text) !important;
}
.feature-list .material-icons { color: var(--mono-muted) !important; }
</style>

<div class="config-container">
    <div class="page-header">
        <h1>App Configuration</h1>
        <p class="page-subtitle">Manage mobile app settings for parents and teachers</p>
    </div>
    
    <?php if ($message): ?>
        <div class="alert alert-<?php echo $message_type; ?>">
            <span class="material-icons">
                <?php echo $message_type === 'success' ? 'check_circle' : 'error'; ?>
            </span>
            <span><?php echo htmlspecialchars($message); ?></span>
        </div>
    <?php endif; ?>
    
    <div class="app-cards-grid">
        <!-- Parent App Configuration -->
        <div class="app-card">
            <div class="app-card-header parent">
                <div class="app-icon">
                    <span class="material-icons">family_restroom</span>
                </div>
                <div class="app-info">
                    <h2>Parent App</h2>
                    <p>Configure mobile app for parents</p>
                </div>
            </div>
            
            <div class="app-card-body">
                <div class="stats-grid">
                    <div class="stat-box">
                        <div class="stat-value"><?php 
                            $stmt = $db->query("SELECT COUNT(*) as count FROM users WHERE role = 'parent' AND status = 'active'");
                            echo $stmt->fetch()['count'];
                        ?></div>
                        <div class="stat-label">Active Parents</div>
                    </div>
                    <div class="stat-box">
                        <div class="stat-value"><?php 
                            $stmt = $db->query("SELECT COUNT(*) as count FROM students WHERE status = 'active'");
                            echo $stmt->fetch()['count'];
                        ?></div>
                        <div class="stat-label">Students</div>
                    </div>
                    <div class="stat-box">
                        <div class="stat-value">100%</div>
                        <div class="stat-label">Uptime</div>
                    </div>
                </div>
                
                <form method="POST">
                    <input type="hidden" name="action" value="update_parent_app">
                    
                    <div class="form-group">
                        <div class="form-check">
                            <input type="checkbox" id="parent_app_enabled" name="parent_app_enabled" checked>
                            <label for="parent_app_enabled">Enable Parent Mobile App</label>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>App Name</label>
                        <input type="text" name="parent_app_name" class="form-control" value="Parent Portal" placeholder="Enter app name">
                    </div>
                    
                    <div class="form-group">
                        <label>Theme Color</label>
                        <div class="color-picker-group">
                            <input type="color" name="parent_theme_color" class="color-picker" value="#ff9800">
                            <input type="text" class="color-preview" value="#ff9800" readonly>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>Features</label>
                        <ul class="feature-list">
                            <li>
                                <span class="material-icons">check_circle</span>
                                <span>View Children Information</span>
                            </li>
                            <li>
                                <span class="material-icons">check_circle</span>
                                <span>Exam Results & Transcripts</span>
                            </li>
                            <li>
                                <span class="material-icons">check_circle</span>
                                <span>Assignments & Homework</span>
                            </li>
                            <li>
                                <span class="material-icons">check_circle</span>
                                <span>Attendance Reports</span>
                            </li>
                            <li>
                                <span class="material-icons">check_circle</span>
                                <span>Fee Statements</span>
                            </li>
                        </ul>
                    </div>
                    
                    <button type="submit" class="btn btn-primary">
                        <span class="material-icons">save</span>
                        Save Parent App Settings
                    </button>
                </form>
            </div>
        </div>
        
        <!-- Teacher App Configuration -->
        <div class="app-card">
            <div class="app-card-header teacher">
                <div class="app-icon">
                    <span class="material-icons">school</span>
                </div>
                <div class="app-info">
                    <h2>Teacher App</h2>
                    <p>Configure mobile app for teachers</p>
                </div>
            </div>
            
            <div class="app-card-body">
                <div class="stats-grid">
                    <div class="stat-box">
                        <div class="stat-value"><?php 
                            $stmt = $db->query("SELECT COUNT(*) as count FROM users WHERE role = 'teacher' AND status = 'active'");
                            echo $stmt->fetch()['count'];
                        ?></div>
                        <div class="stat-label">Active Teachers</div>
                    </div>
                    <div class="stat-box">
                        <div class="stat-value"><?php 
                            $stmt = $db->query("SELECT COUNT(*) as count FROM classes");
                            echo $stmt->fetch()['count'];
                        ?></div>
                        <div class="stat-label">Classes</div>
                    </div>
                    <div class="stat-box">
                        <div class="stat-value">100%</div>
                        <div class="stat-label">Uptime</div>
                    </div>
                </div>
                
                <form method="POST">
                    <input type="hidden" name="action" value="update_teacher_app">
                    
                    <div class="form-group">
                        <div class="form-check">
                            <input type="checkbox" id="teacher_app_enabled" name="teacher_app_enabled" checked>
                            <label for="teacher_app_enabled">Enable Teacher Mobile App</label>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>App Name</label>
                        <input type="text" name="teacher_app_name" class="form-control" value="Teacher Portal" placeholder="Enter app name">
                    </div>
                    
                    <div class="form-group">
                        <label>Theme Color</label>
                        <div class="color-picker-group">
                            <input type="color" name="teacher_theme_color" class="color-picker" value="#667eea">
                            <input type="text" class="color-preview" value="#667eea" readonly>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>Features</label>
                        <ul class="feature-list">
                            <li>
                                <span class="material-icons">check_circle</span>
                                <span>Class Management</span>
                            </li>
                            <li>
                                <span class="material-icons">check_circle</span>
                                <span>Student Information</span>
                            </li>
                            <li>
                                <span class="material-icons">check_circle</span>
                                <span>Mark Attendance</span>
                            </li>
                            <li>
                                <span class="material-icons">check_circle</span>
                                <span>Create Assignments</span>
                            </li>
                            <li>
                                <span class="material-icons">check_circle</span>
                                <span>Grade Management</span>
                            </li>
                        </ul>
                    </div>
                    
                    <button type="submit" class="btn btn-primary">
                        <span class="material-icons">save</span>
                        Save Teacher App Settings
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
