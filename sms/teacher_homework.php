<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('teacher');

$db = (new Database())->connect();
$teacher_id = $_SESSION['user_id'];

$message = '';
$message_type = '';

// Get teacher record
$stmt = $db->prepare("SELECT id FROM teachers WHERE user_id = ?");
$stmt->execute([$teacher_id]);
$teacher = $stmt->fetch();

if (!$teacher) {
    die("Teacher record not found");
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'create_assignment') {
        $class_id = $_POST['class_id'] ?? '';
        $subject_id = $_POST['subject_id'] ?? '';
        $title = $_POST['title'] ?? '';
        $description = $_POST['description'] ?? '';
        $due_date = $_POST['due_date'] ?? '';
        $total_marks = $_POST['total_marks'] ?? 100;
        
        if (empty($class_id) || empty($subject_id) || empty($title) || empty($due_date)) {
            $message = "Please fill all required fields";
            $message_type = "error";
        } else {
            // Handle file upload
            $file_path = null;
            if (isset($_FILES['assignment_file']) && $_FILES['assignment_file']['error'] === UPLOAD_ERR_OK) {
                $upload_dir = 'uploads/assignments/';
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0777, true);
                }
                
                $file_extension = pathinfo($_FILES['assignment_file']['name'], PATHINFO_EXTENSION);
                $file_name = uniqid() . '_' . time() . '.' . $file_extension;
                $file_path = $upload_dir . $file_name;
                
                if (!move_uploaded_file($_FILES['assignment_file']['tmp_name'], $file_path)) {
                    $file_path = null;
                    $message = "Warning: File upload failed. Assignment created without attachment.";
                    $message_type = "warning";
                }
            }
            
            try {
                $stmt = $db->prepare("
                    INSERT INTO assignments (class_id, subject_id, teacher_id, title, description, due_date, total_marks, file_path, status, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active', NOW())
                ");
                $stmt->execute([$class_id, $subject_id, $teacher['id'], $title, $description, $due_date, $total_marks, $file_path]);
                
                if (!$message) {
                    $message = "Assignment created successfully!" . ($file_path ? " File uploaded." : "");
                }
                if (!$message_type) {
                    $message_type = "success";
                }
            } catch (PDOException $e) {
                $message = "Error creating assignment: " . $e->getMessage();
                $message_type = "error";
            }
        }
    } elseif ($action === 'delete_assignment') {
        $assignment_id = $_POST['assignment_id'] ?? '';
        
        if (!empty($assignment_id)) {
            try {
                $stmt = $db->prepare("DELETE FROM assignments WHERE id = ? AND teacher_id = ?");
                $stmt->execute([$assignment_id, $teacher['id']]);
                
                $message = "Assignment deleted successfully!";
                $message_type = "success";
            } catch (PDOException $e) {
                $message = "Error deleting assignment: " . $e->getMessage();
                $message_type = "error";
            }
        }
    }
}

// Get teacher's assigned classes and subjects
$stmt = $db->prepare("
    SELECT DISTINCT
        c.id as class_id,
        c.class_name,
        s.id as subject_id,
        s.subject_name
    FROM teacher_subject_assignments tsa
    JOIN classes c ON tsa.class_id = c.id
    JOIN subjects s ON tsa.subject_id = s.id
    WHERE tsa.teacher_id = ? AND tsa.is_active = TRUE
    ORDER BY c.class_name, s.subject_name
");
$stmt->execute([$teacher['id']]);
$teaching_assignments = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get all assignments created by this teacher
$stmt = $db->prepare("
    SELECT a.*, c.class_name, s.subject_name,
           COUNT(DISTINCT sub.id) as submission_count,
           COUNT(DISTINCT CASE WHEN sub.status = 'graded' THEN sub.id END) as graded_count
    FROM assignments a
    JOIN classes c ON a.class_id = c.id
    JOIN subjects s ON a.subject_id = s.id
    LEFT JOIN assignment_submissions sub ON a.id = sub.assignment_id
    WHERE a.teacher_id = ?
    GROUP BY a.id, c.class_name, s.subject_name
    ORDER BY a.due_date DESC, a.created_at DESC
");
$stmt->execute([$teacher['id']]);
$assignments = $stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = "Homework & Assignments";
$show_back_button = true;
$back_url = "teacher_dashboard.php";
include 'includes/teacher_material_header.php';
?>

<style>
/* Light Material UI Theme with Compact Design */
* {
    font-family: 'Roboto', 'Segoe UI', sans-serif;
}

body {
    background: #fafafa;
}

.homework-container {
    padding: 0;
    max-width: 100%;
    margin: 0;
    padding-bottom: 70px;
    background: #fafafa;
}

/* Compact Header */
.page-header-section {
    background: #fff;
    padding: 12px 16px;
    border-bottom: 1px solid #e0e0e0;
    box-shadow: 0 1px 3px rgba(0,0,0,0.06);
    margin-top: 120px;
}

.page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    max-width: 1400px;
    margin: 0 auto;
    gap: 12px;
}

.page-header-left {
    display: flex;
    align-items: center;
    gap: 12px;
    flex: 1;
}

.back-button {
    background: #f5f5f5;
    border: 1px solid #e0e0e0;
    border-radius: 50%;
    width: 36px;
    height: 36px;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: all 0.2s;
    flex-shrink: 0;
}

.back-button:hover {
    background: #eeeeee;
    border-color: #1976d2;
}

.back-button .material-icons {
    font-size: 20px;
    color: #424242;
}

.page-header-title {
    flex: 1;
}

.page-header-title h2 {
    margin: 0;
    color: #1976d2;
    font-size: 16px;
    font-weight: 500;
    display: flex;
    align-items: center;
    gap: 8px;
}

.page-header-title h2 .material-icons {
    font-size: 20px;
}

.page-header-title p {
    color: #757575;
    margin: 2px 0 0 0;
    font-size: 11px;
}

/* Compact Buttons */
.btn {
    padding: 6px 12px;
    border: none;
    border-radius: 4px;
    font-size: 12px;
    font-weight: 500;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 4px;
    transition: all 0.2s;
    text-decoration: none;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.btn .material-icons {
    font-size: 16px;
}

.btn-primary {
    background: #1976d2;
    color: white;
    box-shadow: 0 1px 3px rgba(0,0,0,0.12);
}

.btn-primary:hover {
    background: #1565c0;
    box-shadow: 0 2px 4px rgba(0,0,0,0.18);
}

.btn-secondary {
    background: #f5f5f5;
    color: #424242;
    border: 1px solid #e0e0e0;
}

.btn-secondary:hover {
    background: #eeeeee;
}

.btn-danger {
    background: #d32f2f;
    color: white;
}

.btn-danger:hover {
    background: #c62828;
}

/* Action Bar */
.action-bar {
    padding: 12px 16px;
    background: #fff;
    border-bottom: 1px solid #e0e0e0;
    display: flex;
    justify-content: flex-end;
}

/* Compact Assignment Cards */
.assignments-grid {
    display: grid;
    gap: 12px;
    padding: 12px;
}

.assignment-card {
    background: white;
    border-radius: 4px;
    padding: 12px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.08);
    transition: all 0.2s;
    border: 1px solid #e0e0e0;
}

.assignment-card:hover {
    box-shadow: 0 2px 6px rgba(0,0,0,0.12);
    border-color: #1976d2;
}

.assignment-header {
    display: flex;
    justify-content: space-between;
    align-items: start;
    margin-bottom: 8px;
    gap: 8px;
}

.assignment-title {
    font-size: 14px;
    font-weight: 500;
    color: #212121;
    margin-bottom: 4px;
    line-height: 1.3;
}

.assignment-meta {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 8px;
}

.meta-item {
    display: flex;
    align-items: center;
    gap: 4px;
    font-size: 11px;
    color: #757575;
}

.meta-item .material-icons {
    font-size: 14px;
}

/* Compact Stats */
.assignment-stats {
    display: flex;
    gap: 8px;
    padding: 8px;
    background: #f5f5f5;
    border-radius: 4px;
    margin-top: 8px;
}

.stat-box {
    flex: 1;
    text-align: center;
}

.stat-value {
    font-size: 16px;
    font-weight: 500;
    color: #1976d2;
}

.stat-label {
    font-size: 10px;
    color: #757575;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.assignment-actions {
    display: flex;
    gap: 6px;
    flex-wrap: wrap;
    margin-top: 8px;
}

/* Compact Description Box */
.description-box {
    padding: 8px;
    background: #f9f9f9;
    border-radius: 4px;
    margin: 8px 0;
    font-size: 12px;
    color: #616161;
    line-height: 1.4;
    border-left: 2px solid #e0e0e0;
}

/* Compact Attachment Box */
.attachment-box {
    padding: 8px;
    background: #e8f5e9;
    border-radius: 4px;
    margin: 8px 0;
    display: flex;
    align-items: center;
    gap: 8px;
    border-left: 2px solid #4caf50;
}

.attachment-box .material-icons {
    color: #4caf50;
    font-size: 18px;
}

.attachment-info {
    flex: 1;
}

.attachment-title {
    font-weight: 500;
    color: #2e7d32;
    font-size: 11px;
}

.attachment-filename {
    font-size: 10px;
    color: #616161;
}

/* Compact Badges */
.badge {
    padding: 2px 8px;
    border-radius: 12px;
    font-size: 10px;
    font-weight: 500;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.badge-primary {
    background: #e3f2fd;
    color: #1976d2;
}

.badge-secondary {
    background: #f3e5f5;
    color: #7b1fa2;
}

/* Modal */
.modal {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0,0,0,0.5);
    z-index: 9999;
    align-items: center;
    justify-content: center;
    padding: 16px;
    overflow-y: auto;
}

.modal.show {
    display: flex;
}

.modal-content {
    background: white;
    border-radius: 4px;
    padding: 16px;
    max-width: 500px;
    width: 100%;
    max-height: 85vh;
    overflow-y: auto;
    box-shadow: 0 4px 12px rgba(0,0,0,0.3);
    margin: auto;
}

.modal-content h3 {
    color: #212121;
    font-size: 16px;
    font-weight: 500;
    margin-bottom: 16px;
}

.form-group {
    margin-bottom: 12px;
}

.form-group label {
    display: block;
    font-weight: 500;
    margin-bottom: 4px;
    color: #424242;
    font-size: 12px;
}

.form-control {
    width: 100%;
    padding: 8px;
    border: 1px solid #e0e0e0;
    border-radius: 4px;
    font-size: 13px;
    box-sizing: border-box;
}

.form-control:focus {
    outline: none;
    border-color: #1976d2;
    box-shadow: 0 0 0 2px rgba(25, 118, 210, 0.1);
}

textarea.form-control {
    min-height: 80px;
    resize: vertical;
}

/* Empty State */
.empty-state {
    text-align: center;
    padding: 40px 16px;
    color: #757575;
    background: white;
    border-radius: 4px;
    margin: 12px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.08);
}

.empty-state .material-icons {
    font-size: 48px;
    color: #e0e0e0;
    margin-bottom: 12px;
}

.empty-state h3 {
    color: #424242;
    font-size: 14px;
    margin-bottom: 4px;
    font-weight: 500;
}

.empty-state p {
    font-size: 12px;
}

/* Alert */
.alert {
    padding: 10px 12px;
    margin: 12px;
    border-radius: 4px;
    font-size: 12px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.08);
}

.alert-success {
    background: #e8f5e9;
    color: #2e7d32;
    border-left: 3px solid #4caf50;
}

.alert-error {
    background: #ffebee;
    color: #c62828;
    border-left: 3px solid #f44336;
}

/* Mobile Responsive */
@media (max-width: 768px) {
    .homework-container {
        padding-bottom: 70px;
    }
    
    .page-header-section {
        margin-top: 0;
        padding: 10px 12px;
    }
    
    .page-header {
        gap: 8px;
    }
    
    .back-button {
        width: 32px;
        height: 32px;
    }
    
    .back-button .material-icons {
        font-size: 18px;
    }
    
    .page-header-title h2 {
        font-size: 14px;
    }
    
    .page-header-title h2 .material-icons {
        font-size: 18px;
    }
    
    .page-header-title p {
        font-size: 10px;
    }
    
    .page-header .btn-primary {
        padding: 6px 10px;
        font-size: 11px;
    }
    
    .page-header .btn-primary .material-icons {
        font-size: 14px;
    }
    
    .assignments-grid {
        grid-template-columns: 1fr;
    }
    
    .assignment-header {
        flex-direction: column;
        gap: 8px;
    }
    
    .assignment-meta {
        flex-direction: column;
        gap: 6px;
    }
    
    .assignment-stats {
        gap: 6px;
    }
    
    .stat-value {
        font-size: 14px;
    }
    
    .assignment-actions {
        flex-direction: column;
    }
    
    .assignment-actions .btn {
        width: 100%;
        justify-content: center;
    }
    
    .modal {
        padding: 8px;
        align-items: flex-start;
        padding-top: 20px;
    }
    
    .modal-content {
        width: 100%;
        max-width: 100%;
        padding: 12px;
        max-height: 80vh;
        margin-top: 0;
    }
}

/* Tablet */
@media (min-width: 769px) and (max-width: 1024px) {
    .assignments-grid {
        grid-template-columns: repeat(2, 1fr);
    }
}

/* Desktop */
@media (min-width: 1025px) {
    .assignments-grid {
        grid-template-columns: repeat(3, 1fr);
        max-width: 1400px;
        margin: 0 auto;
    }
}
</style>

<div class="homework-container">
    <!-- Compact Header with Back Button -->
    <div class="page-header-section">
        <div class="page-header">
            <div class="page-header-left">
                <button class="back-button" onclick="window.location.href='teacher_dashboard.php'" title="Back to Dashboard">
                    <span class="material-icons">arrow_back</span>
                </button>
                <div class="page-header-title">
                    <h2>
                        <span class="material-icons">assignment</span>
                        Homework & Assignments
                    </h2>
                    <p>Create and manage assignments</p>
                </div>
            </div>
            <button onclick="openModal('createAssignmentModal')" class="btn btn-primary">
                <span class="material-icons">add</span>
                New
            </button>
        </div>
    </div>
    
    <?php if ($message): ?>
    <div class="alert alert-<?php echo $message_type; ?>">
        <?php echo htmlspecialchars($message); ?>
    </div>
    <?php endif; ?>
    
    <?php if (empty($assignments)): ?>
    <div class="empty-state">
        <span class="material-icons">assignment</span>
        <h3>No Assignments Yet</h3>
        <p>Create your first assignment</p>
    </div>
    <?php else: ?>
    <div class="assignments-grid">
        <?php foreach ($assignments as $assignment): 
            $due_date = strtotime($assignment['due_date']);
            $today = strtotime(date('Y-m-d'));
            $is_overdue = $due_date < $today;
        ?>
        <div class="assignment-card">
            <div class="assignment-header">
                <div style="flex: 1;">
                    <h3 class="assignment-title"><?php echo htmlspecialchars($assignment['title']); ?></h3>
                    <div style="display: flex; gap: 4px; flex-wrap: wrap; margin-top: 4px;">
                        <span class="badge badge-primary">
                            <?php echo htmlspecialchars($assignment['class_name']); ?>
                        </span>
                        <span class="badge badge-secondary">
                            <?php echo htmlspecialchars($assignment['subject_name']); ?>
                        </span>
                    </div>
                </div>
                <form method="POST" style="margin: 0;" onsubmit="return confirm('Delete this assignment?')">
                    <input type="hidden" name="action" value="delete_assignment">
                    <input type="hidden" name="assignment_id" value="<?php echo $assignment['id']; ?>">
                    <button type="submit" class="btn btn-danger" style="padding: 4px 8px;">
                        <span class="material-icons" style="font-size: 16px;">delete</span>
                    </button>
                </form>
            </div>
            
            <div class="assignment-meta">
                <div class="meta-item">
                    <span class="material-icons">event</span>
                    <span>Due: <?php echo date('M j, Y', strtotime($assignment['due_date'])); ?></span>
                    <?php if ($is_overdue): ?>
                    <span style="color: #d32f2f; font-weight: 500;">(Overdue)</span>
                    <?php endif; ?>
                </div>
                <div class="meta-item">
                    <span class="material-icons">grade</span>
                    <span><?php echo $assignment['total_marks']; ?> marks</span>
                </div>
                <div class="meta-item">
                    <span class="material-icons">calendar_today</span>
                    <span><?php echo date('M j', strtotime($assignment['created_at'])); ?></span>
                </div>
            </div>
            
            <?php if ($assignment['description']): ?>
            <div class="description-box">
                <?php echo nl2br(htmlspecialchars($assignment['description'])); ?>
            </div>
            <?php endif; ?>
            
            <?php if ($assignment['file_path']): ?>
            <div class="attachment-box">
                <span class="material-icons">attach_file</span>
                <div class="attachment-info">
                    <div class="attachment-title">Attachment</div>
                    <div class="attachment-filename"><?php echo basename($assignment['file_path']); ?></div>
                </div>
                <a href="<?php echo htmlspecialchars($assignment['file_path']); ?>" download class="btn btn-secondary" style="padding: 4px 8px;">
                    <span class="material-icons" style="font-size: 14px;">download</span>
                </a>
            </div>
            <?php endif; ?>
            
            <div class="assignment-stats">
                <div class="stat-box">
                    <div class="stat-value"><?php echo $assignment['submission_count']; ?></div>
                    <div class="stat-label">Submitted</div>
                </div>
                <div class="stat-box">
                    <div class="stat-value"><?php echo $assignment['graded_count']; ?></div>
                    <div class="stat-label">Graded</div>
                </div>
                <div class="stat-box">
                    <div class="stat-value"><?php echo $assignment['submission_count'] - $assignment['graded_count']; ?></div>
                    <div class="stat-label">Pending</div>
                </div>
            </div>
            
            <div class="assignment-actions">
                <a href="teacher_grade_assignment.php?assignment_id=<?php echo $assignment['id']; ?>" class="btn btn-primary">
                    <span class="material-icons">grade</span>
                    Grade
                </a>
                <?php if ($assignment['file_path']): ?>
                <a href="<?php echo htmlspecialchars($assignment['file_path']); ?>" download class="btn btn-secondary">
                    <span class="material-icons">download</span>
                    File
                </a>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

<!-- Create Assignment Modal -->
<div id="createAssignmentModal" class="modal">
    <div class="modal-content">
        <h3>Create Assignment</h3>
        
        <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="action" value="create_assignment">
            
            <div class="form-group">
                <label>Class *</label>
                <select name="class_id" id="class_select" class="form-control" required onchange="updateSubjects()">
                    <option value="">Select Class</option>
                    <?php 
                    $classes_added = [];
                    foreach ($teaching_assignments as $ta): 
                        if (!in_array($ta['class_id'], $classes_added)):
                            $classes_added[] = $ta['class_id'];
                    ?>
                    <option value="<?php echo $ta['class_id']; ?>">
                        <?php echo htmlspecialchars($ta['class_name']); ?>
                    </option>
                    <?php 
                        endif;
                    endforeach; 
                    ?>
                </select>
            </div>
            
            <div class="form-group">
                <label>Subject *</label>
                <select name="subject_id" id="subject_select" class="form-control" required>
                    <option value="">Select Subject</option>
                </select>
            </div>
            
            <div class="form-group">
                <label>Title *</label>
                <input type="text" name="title" class="form-control" placeholder="e.g., Chapter 5 Exercises" required>
            </div>
            
            <div class="form-group">
                <label>Instructions</label>
                <textarea name="description" class="form-control" placeholder="Assignment instructions..."></textarea>
            </div>
            
            <div class="form-group">
                <label>Due Date *</label>
                <input type="date" name="due_date" class="form-control" required min="<?php echo date('Y-m-d'); ?>">
            </div>
            
            <div class="form-group">
                <label>Total Marks *</label>
                <input type="number" name="total_marks" class="form-control" value="100" min="1" required>
            </div>
            
            <div class="form-group">
                <label>Attach File (Optional)</label>
                <div style="display: flex; gap: 8px; margin-bottom: 6px;">
                    <button type="button" onclick="document.getElementById('assignment_file').click()" class="btn btn-secondary" style="flex: 1;">
                        <span class="material-icons">attach_file</span>
                        File
                    </button>
                    <button type="button" onclick="document.getElementById('camera_input').click()" class="btn btn-secondary" style="flex: 1;">
                        <span class="material-icons">photo_camera</span>
                        Photo
                    </button>
                </div>
                <input type="file" id="assignment_file" name="assignment_file" class="form-control" accept=".pdf,.doc,.docx,.ppt,.pptx,.jpg,.jpeg,.png" style="display: none;" onchange="showFileName(this)">
                <input type="file" id="camera_input" name="assignment_file" class="form-control" accept="image/*" capture="environment" style="display: none;" onchange="showFileName(this)">
                <div id="file_name" style="font-size: 11px; color: #757575; margin-top: 4px;"></div>
                <small style="color: #757575; font-size: 10px;">PDF, Word, PowerPoint, Images</small>
            </div>
            
            <div style="display: flex; gap: 8px; justify-content: flex-end; margin-top: 16px;">
                <button type="button" onclick="closeModal('createAssignmentModal')" class="btn btn-secondary">Cancel</button>
                <button type="submit" class="btn btn-primary">
                    <span class="material-icons">save</span>
                    Create
                </button>
            </div>
        </form>
    </div>
</div>

<script>
const teachingAssignments = <?php echo json_encode($teaching_assignments); ?>;

function openModal(modalId) {
    document.getElementById(modalId).classList.add('show');
}

function closeModal(modalId) {
    document.getElementById(modalId).classList.remove('show');
}

window.onclick = function(event) {
    if (event.target.classList.contains('modal')) {
        event.target.classList.remove('show');
    }
}

function updateSubjects() {
    const classId = document.getElementById('class_select').value;
    const subjectSelect = document.getElementById('subject_select');
    
    subjectSelect.innerHTML = '<option value="">Select Subject</option>';
    
    if (!classId) return;
    
    const subjects = teachingAssignments.filter(ta => ta.class_id == classId);
    
    subjects.forEach(ta => {
        const option = document.createElement('option');
        option.value = ta.subject_id;
        option.textContent = ta.subject_name;
        subjectSelect.appendChild(option);
    });
}

function showFileName(input) {
    const fileNameDiv = document.getElementById('file_name');
    if (input.files && input.files[0]) {
        const fileName = input.files[0].name;
        const fileSize = (input.files[0].size / 1024 / 1024).toFixed(2);
        fileNameDiv.innerHTML = `<span class="material-icons" style="font-size: 12px; vertical-align: middle; color: #1976d2;">check_circle</span> ${fileName} (${fileSize} MB)`;
        fileNameDiv.style.color = '#1976d2';
        fileNameDiv.style.fontWeight = '500';
    } else {
        fileNameDiv.innerHTML = '';
    }
}
</script>

<?php include 'includes/teacher_bottom_nav.php'; ?>

</body>
</html>
