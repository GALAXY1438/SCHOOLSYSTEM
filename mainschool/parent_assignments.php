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

// Get children
$stmt = $db->prepare("
    SELECT s.*, c.class_name
    FROM students s
    LEFT JOIN classes c ON s.class_id = c.id
    JOIN student_parents sp ON s.id = sp.student_id
    WHERE sp.parent_id = ? AND s.status = 'active'
    ORDER BY s.first_name
");
$stmt->execute([$parent['id']]);
$children = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get selected student
$selected_student_id = isset($_GET['student_id']) ? (int)$_GET['student_id'] : ($children[0]['id'] ?? 0);

// Verify student belongs to parent
$student = null;
foreach ($children as $child) {
    if ($child['id'] == $selected_student_id) {
        $student = $child;
        break;
    }
}

if (!$student) {
    die("Student not found or access denied");
}

// Get assignments for the student's class
$stmt = $db->prepare("
    SELECT a.*, s.subject_name, t.teacher_id, u.full_name as teacher_name,
           sub.status as submission_status, sub.marks_obtained, sub.feedback, sub.submitted_at
    FROM assignments a
    JOIN subjects s ON a.subject_id = s.id
    JOIN teachers t ON a.teacher_id = t.id
    JOIN users u ON t.user_id = u.id
    LEFT JOIN assignment_submissions sub ON a.id = sub.assignment_id AND sub.student_id = ?
    WHERE a.class_id = ? AND a.status = 'active'
    ORDER BY a.due_date DESC, a.created_at DESC
");
$stmt->execute([$student['id'], $student['class_id']]);
$assignments = $stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = "Assignments & Homework";
$page_subtitle = "View your children's assignments and homework";
include 'includes/parent_material_header.php';
?>

<style>
.assignments-container {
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
}

.page-header h2 {
    font-size: 26px;
    font-weight: 600;
    color: white;
    margin: 0 0 8px 0;
}

.page-header p {
    font-size: 14px;
    color: rgba(255, 255, 255, 0.9);
    margin: 0;
}

.content-wrapper {
    max-width: 1200px;
    margin: 0 auto;
    padding: 0 16px;
}

.back-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 10px 16px;
    background: white;
    border: 2px solid #ff9800;
    border-radius: 8px;
    text-decoration: none;
    color: #ff9800;
    font-size: 14px;
    font-weight: 500;
    margin-bottom: 20px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.08);
    transition: all 0.2s;
}

.back-btn:hover {
    background: #fff3e0;
    transform: translateY(-1px);
    box-shadow: 0 4px 12px rgba(255, 111, 0, 0.2);
}
}

.student-selector {
    background: white;
    padding: 20px;
    border-radius: 8px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.12);
    margin-bottom: 24px;
}

.student-selector label {
    display: block;
    margin-bottom: 8px;
    font-weight: 500;
    color: #202124;
}

.student-selector select {
    width: 100%;
    padding: 10px 12px;
    border: 1px solid #dadce0;
    border-radius: 4px;
    font-size: 14px;
}

.assignment-card {
    background: white;
    border-radius: 12px;
    padding: 20px;
    margin-bottom: 20px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
    transition: all 0.3s;
}

.assignment-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 16px rgba(0,0,0,0.15);
}

.assignment-header {
    display: flex;
    justify-content: space-between;
    align-items: start;
    margin-bottom: 16px;
    flex-wrap: wrap;
    gap: 12px;
}

.assignment-title {
    font-size: 20px;
    font-weight: 500;
    color: #202124;
    margin-bottom: 8px;
}

.assignment-meta {
    display: flex;
    flex-wrap: wrap;
    gap: 16px;
    margin-bottom: 16px;
}

.meta-item {
    display: flex;
    align-items: center;
    gap: 6px;
    font-size: 14px;
    color: #5f6368;
}

.meta-item .material-icons {
    font-size: 18px;
}

.assignment-description {
    color: #202124;
    font-size: 14px;
    line-height: 1.6;
    margin-bottom: 16px;
    padding: 12px;
    background: #f8f9fa;
    border-radius: 6px;
}

.assignment-footer {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding-top: 16px;
    border-top: 1px solid #e0e0e0;
    flex-wrap: wrap;
    gap: 12px;
}

.status-badge {
    padding: 6px 12px;
    border-radius: 12px;
    font-size: 13px;
    font-weight: 500;
    display: inline-flex;
    align-items: center;
    gap: 4px;
}

.status-pending {
    background: #fff3e0;
    color: #f57c00;
}

.status-submitted {
    background: #e3f2fd;
    color: #1976d2;
}

.status-graded {
    background: #c8e6c9;
    color: #2e7d32;
}

.due-badge {
    padding: 6px 12px;
    border-radius: 12px;
    font-size: 13px;
    font-weight: 500;
}

.due-upcoming {
    background: #e8f5e9;
    color: #2e7d32;
}

.due-soon {
    background: #fff3e0;
    color: #f57c00;
}

.due-overdue {
    background: #ffebee;
    color: #c62828;
}

.download-btn {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 8px 16px;
    background: linear-gradient(135deg, #ff6f00 0%, #ff9800 100%);
    color: white;
    border: none;
    border-radius: 6px;
    text-decoration: none;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.3s;
}

.download-btn:hover {
    transform: translateY(-1px);
    box-shadow: 0 4px 8px rgba(255, 111, 0, 0.3);
}

.grade-display {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 12px;
    background: #e8f5e9;
    border-radius: 8px;
    margin-top: 12px;
}

.grade-score {
    font-size: 24px;
    font-weight: 600;
    color: #2e7d32;
}

.feedback-box {
    margin-top: 12px;
    padding: 12px;
    background: #f8f9fa;
    border-left: 3px solid #ff9800;
    border-radius: 4px;
}

.feedback-box strong {
    color: #202124;
    display: block;
    margin-bottom: 4px;
}

.empty-state {
    text-align: center;
    padding: 60px 20px;
    color: #5f6368;
}

.empty-state .material-icons {
    font-size: 64px;
    color: #dadce0;
    margin-bottom: 16px;
}



@media (max-width: 768px) {
    html, body {
        max-width: 100vw;
        overflow-x: hidden;
        position: relative;
    }
    
    .assignments-container {
        padding: 16px;
        width: 100%;
        max-width: 100vw;
    }
    
    .assignment-header {
        flex-direction: column;
        width: 100%;
    }
    
    .assignment-meta {
        flex-direction: column;
        gap: 8px;
        width: 100%;
    }
    
    .assignment-card {
        width: 100%;
        max-width: 100%;
    }
    
    .assignment-footer {
        width: 100%;
    }
}
</style>

<div class="assignments-container">
    <!-- Gradient Header Section -->
    <div class="page-header-section">
        <div class="page-header">
            <h2>Assignments & Homework</h2>
            <p>View your children's assignments and homework</p>
        </div>
    </div>
    
    <div class="content-wrapper">
        <a href="parent_dashboard.php" class="back-btn">
            <span class="material-icons">arrow_back</span>
            Back to Dashboard
        </a>
        
        <?php if (count($children) > 1): ?>
        <div class="student-selector">
            <label>
                <span class="material-icons" style="vertical-align: middle; margin-right: 4px;">person</span>
                Select Child
            </label>
            <select onchange="window.location.href='parent_assignments.php?student_id=' + this.value">
                <?php foreach ($children as $child): ?>
                <option value="<?php echo $child['id']; ?>" <?php echo $child['id'] == $selected_student_id ? 'selected' : ''; ?>>
                    <?php echo htmlspecialchars($child['first_name'] . ' ' . $child['last_name'] . ' - ' . $child['class_name']); ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php endif; ?>
        
        <h3 style="font-size: 20px; font-weight: 600; margin: 20px 0; color: #202124;">
            <?php echo htmlspecialchars($student['first_name']); ?>'s Assignments
        
        <?php if (empty($assignments)): ?>
        <div class="empty-state">
            <span class="material-icons">assignment</span>
        <h3>No Assignments Yet</h3>
        <p>Assignments will appear here when teachers post them</p>
    </div>
    <?php else: ?>
        <?php foreach ($assignments as $assignment): 
            $due_date = strtotime($assignment['due_date']);
            $today = strtotime(date('Y-m-d'));
            $days_until_due = ($due_date - $today) / 86400;
            
            if ($days_until_due < 0) {
                $due_class = 'due-overdue';
                $due_text = 'Overdue';
            } elseif ($days_until_due <= 2) {
                $due_class = 'due-soon';
                $due_text = 'Due Soon';
            } else {
                $due_class = 'due-upcoming';
                $due_text = 'Upcoming';
            }
            
            $submission_status = $assignment['submission_status'] ?? 'pending';
        ?>
        <div class="assignment-card">
            <div class="assignment-header">
                <div>
                    <h2 class="assignment-title"><?php echo htmlspecialchars($assignment['title']); ?></h2>
                    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                        <span class="status-badge status-<?php echo $submission_status; ?>">
                            <span class="material-icons" style="font-size: 16px;">
                                <?php 
                                echo $submission_status === 'graded' ? 'check_circle' : 
                                     ($submission_status === 'submitted' ? 'upload' : 'pending'); 
                                ?>
                            </span>
                            <?php echo ucfirst($submission_status); ?>
                        </span>
                        <span class="due-badge <?php echo $due_class; ?>">
                            <?php echo $due_text; ?>
                        </span>
                    </div>
                </div>
            </div>
            
            <div class="assignment-meta">
                <div class="meta-item">
                    <span class="material-icons">book</span>
                    <span><?php echo htmlspecialchars($assignment['subject_name']); ?></span>
                </div>
                <div class="meta-item">
                    <span class="material-icons">person</span>
                    <span><?php echo htmlspecialchars($assignment['teacher_name']); ?></span>
                </div>
                <div class="meta-item">
                    <span class="material-icons">event</span>
                    <span>Due: <?php echo date('M j, Y', strtotime($assignment['due_date'])); ?></span>
                </div>
                <div class="meta-item">
                    <span class="material-icons">grade</span>
                    <span>Total Marks: <?php echo $assignment['total_marks']; ?></span>
                </div>
            </div>
            
            <?php if ($assignment['description']): ?>
            <div class="assignment-description">
                <strong style="display: block; margin-bottom: 8px; color: #202124;">Instructions:</strong>
                <?php echo nl2br(htmlspecialchars($assignment['description'])); ?>
            </div>
            <?php endif; ?>
            
            <?php if ($assignment['file_path']): ?>
            <div style="padding: 12px; background: #e8f5e9; border-radius: 6px; margin: 12px 0; display: flex; align-items: center; gap: 12px; border-left: 3px solid #4caf50;">
                <span class="material-icons" style="color: #4caf50; font-size: 24px;">attach_file</span>
                <div style="flex: 1;">
                    <div style="font-weight: 500; color: #2e7d32; font-size: 14px;">Attachment Available</div>
                    <div style="font-size: 12px; color: #5f6368;"><?php echo basename($assignment['file_path']); ?></div>
                </div>
                <a href="<?php echo htmlspecialchars($assignment['file_path']); ?>" download class="download-btn">
                    <span class="material-icons">download</span>
                    Download
                </a>
            </div>
            <?php endif; ?>
            
            <?php if ($submission_status === 'graded'): ?>
            <div class="grade-display">
                <div>
                    <div class="grade-score"><?php echo $assignment['marks_obtained']; ?>/<?php echo $assignment['total_marks']; ?></div>
                    <div style="font-size: 12px; color: #5f6368;">Score</div>
                </div>
                <div style="flex: 1;">
                    <div style="font-weight: 500; color: #2e7d32;">Graded</div>
                    <div style="font-size: 13px; color: #5f6368;">
                        Submitted: <?php echo date('M j, Y', strtotime($assignment['submitted_at'])); ?>
                    </div>
                </div>
            </div>
            
            <?php if ($assignment['feedback']): ?>
            <div class="feedback-box">
                <strong>Teacher's Feedback:</strong>
                <p style="margin: 0; color: #5f6368;"><?php echo nl2br(htmlspecialchars($assignment['feedback'])); ?></p>
            </div>
            <?php endif; ?>
            <?php endif; ?>
            
            <div class="assignment-footer">
                <div style="font-size: 12px; color: #5f6368;">
                    Posted: <?php echo date('M j, Y', strtotime($assignment['created_at'])); ?>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    <?php endif; ?>
    </div>
</div>

<!-- Mobile Bottom Navigation -->
<?php include 'includes/parent_bottom_nav.php'; ?>

</body>
</html>
</html>
