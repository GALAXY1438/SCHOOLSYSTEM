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

$assignment_id = $_GET['assignment_id'] ?? 0;

// Verify assignment belongs to this teacher
$stmt = $db->prepare("
    SELECT a.*, c.class_name, c.stream_name, s.subject_name
    FROM assignments a
    JOIN classes c ON a.class_id = c.id
    JOIN subjects s ON a.subject_id = s.id
    WHERE a.id = ? AND a.teacher_id = ?
");
$stmt->execute([$assignment_id, $teacher['id']]);
$assignment = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$assignment) {
    die("Assignment not found or access denied");
}

$message = '';
$message_type = '';

// Handle grading submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'grade_student') {
        $student_id = (int)$_POST['student_id'];
        $marks_obtained = (float)$_POST['marks_obtained'];
        $feedback = sanitize($_POST['feedback'] ?? '');
        
        try {
            // Determine pass/fail based on 50% threshold
            $pass_mark = $assignment['total_marks'] * 0.5;
            $result = $marks_obtained >= $pass_mark ? 'passed' : 'failed';
            
            // Check if submission exists
            $stmt = $db->prepare("SELECT id FROM assignment_submissions WHERE assignment_id = ? AND student_id = ?");
            $stmt->execute([$assignment_id, $student_id]);
            $existing = $stmt->fetch();
            
            if ($existing) {
                // Update existing submission
                $stmt = $db->prepare("
                    UPDATE assignment_submissions 
                    SET marks_obtained = ?, feedback = ?, status = 'graded', graded_at = NOW(), result = ?
                    WHERE assignment_id = ? AND student_id = ?
                ");
                $stmt->execute([$marks_obtained, $feedback, $result, $assignment_id, $student_id]);
            } else {
                // Create new submission record
                $stmt = $db->prepare("
                    INSERT INTO assignment_submissions (assignment_id, student_id, marks_obtained, feedback, status, result, submitted_at, graded_at)
                    VALUES (?, ?, ?, ?, 'graded', ?, NOW(), NOW())
                ");
                $stmt->execute([$assignment_id, $student_id, $marks_obtained, $feedback, $result]);
            }
            
            $message = "Student graded successfully!";
            $message_type = 'success';
        } catch (Exception $e) {
            $message = "Error: " . $e->getMessage();
            $message_type = 'error';
        }
    } elseif ($action === 'bulk_grade') {
        $student_ids = $_POST['student_ids'] ?? [];
        $bulk_marks = (float)$_POST['bulk_marks'];
        $bulk_feedback = sanitize($_POST['bulk_feedback'] ?? '');
        
        if (empty($student_ids)) {
            $message = "Please select at least one student";
            $message_type = 'error';
        } else {
            try {
                $pass_mark = $assignment['total_marks'] * 0.5;
                $result = $bulk_marks >= $pass_mark ? 'passed' : 'failed';
                $graded_count = 0;
                
                foreach ($student_ids as $student_id) {
                    $student_id = (int)$student_id;
                    
                    // Check if submission exists
                    $stmt = $db->prepare("SELECT id FROM assignment_submissions WHERE assignment_id = ? AND student_id = ?");
                    $stmt->execute([$assignment_id, $student_id]);
                    $existing = $stmt->fetch();
                    
                    if ($existing) {
                        $stmt = $db->prepare("
                            UPDATE assignment_submissions 
                            SET marks_obtained = ?, feedback = ?, status = 'graded', graded_at = NOW(), result = ?
                            WHERE assignment_id = ? AND student_id = ?
                        ");
                        $stmt->execute([$bulk_marks, $bulk_feedback, $result, $assignment_id, $student_id]);
                    } else {
                        $stmt = $db->prepare("
                            INSERT INTO assignment_submissions (assignment_id, student_id, marks_obtained, feedback, status, result, submitted_at, graded_at)
                            VALUES (?, ?, ?, ?, 'graded', ?, NOW(), NOW())
                        ");
                        $stmt->execute([$assignment_id, $student_id, $bulk_marks, $bulk_feedback, $result]);
                    }
                    $graded_count++;
                }
                
                $message = "$graded_count student(s) graded successfully!";
                $message_type = 'success';
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $message_type = 'error';
            }
        }
    }
}

// Get all students in the assignment's class with their submission status
$stmt = $db->prepare("
    SELECT s.id, s.admission_number, s.first_name, s.last_name,
           sub.id as submission_id, sub.marks_obtained, sub.feedback, sub.status, sub.result, sub.submitted_at
    FROM students s
    LEFT JOIN assignment_submissions sub ON s.id = sub.student_id AND sub.assignment_id = ?
    WHERE s.class_id = ? AND s.status = 'active'
    ORDER BY s.first_name, s.last_name
");
$stmt->execute([$assignment_id, $assignment['class_id']]);
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = "Grade Assignment";
include 'includes/teacher_material_header.php';
?>

<style>
.grading-container {
    max-width: 1200px;
    margin: 0 auto;
    padding: 24px;
    margin-top: 100px;
}

.assignment-info {
    background: white;
    padding: 24px;
    border-radius: 8px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    margin-bottom: 24px;
}

.assignment-info h2 {
    font-size: 24px;
    color: #202124;
    margin-bottom: 16px;
}

.info-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 16px;
}

.info-item {
    display: flex;
    align-items: center;
    gap: 8px;
    color: #5f6368;
    font-size: 14px;
}

.submission-card {
    background: white;
    padding: 20px;
    border-radius: 8px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    margin-bottom: 16px;
}

.submission-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 16px;
    padding-bottom: 12px;
    border-bottom: 1px solid #e0e0e0;
}

.student-name {
    font-size: 18px;
    font-weight: 500;
    color: #202124;
}

.status-badge {
    padding: 6px 12px;
    border-radius: 12px;
    font-size: 12px;
    font-weight: 500;
}

.status-submitted {
    background: #e3f2fd;
    color: #1976d2;
}

.status-graded {
    background: #c8e6c9;
    color: #2e7d32;
}

.result-passed {
    background: #c8e6c9;
    color: #2e7d32;
}

.result-failed {
    background: #ffcdd2;
    color: #c62828;
}

.grading-form {
    display: grid;
    gap: 16px;
    margin-top: 16px;
}

.form-group {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.form-group label {
    font-weight: 500;
    color: #202124;
    font-size: 14px;
}

.form-control {
    padding: 10px 12px;
    border: 1px solid #dadce0;
    border-radius: 4px;
    font-size: 14px;
    font-family: inherit;
}

.form-control:focus {
    outline: none;
    border-color: #1976d2;
    box-shadow: 0 0 0 3px rgba(25, 118, 210, 0.1);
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
    transition: all 0.2s;
}

.btn-primary {
    background: #2e7d32;
    color: white;
}

.btn-primary:hover {
    background: #1b5e20;
}

.btn-secondary {
    background: #757575;
    color: white;
}

.back-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 10px 16px;
    background: white;
    border: 2px solid #2e7d32;
    border-radius: 8px;
    text-decoration: none;
    color: #2e7d32;
    font-size: 14px;
    font-weight: 500;
    margin-bottom: 20px;
}

.back-btn:hover {
    background: #e8f5e9;
}

.alert {
    padding: 16px;
    border-radius: 8px;
    margin-bottom: 20px;
    display: flex;
    align-items: center;
    gap: 12px;
}

.alert-success {
    background: #c8e6c9;
    color: #2e7d32;
    border-left: 4px solid #4caf50;
}

.alert-error {
    background: #ffcdd2;
    color: #c62828;
    border-left: 4px solid #f44336;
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

/* Mobile Responsive */
@media (max-width: 768px) {
    .grading-container {
        padding: 16px;
        margin-top: 0;
    }
    
    .assignment-info h2 {
        font-size: 18px;
    }
    
    .info-grid {
        grid-template-columns: 1fr;
        gap: 12px;
    }
    
    .submission-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 12px;
    }
    
    .grading-form > div {
        grid-template-columns: 1fr !important;
    }
}
</style>

<div class="grading-container">
    <a href="teacher_homework.php" class="back-btn">
        <span class="material-icons">arrow_back</span>
        Back to Assignments
    </a>
    
    <?php if ($message): ?>
    <div class="alert alert-<?php echo $message_type; ?>">
        <span class="material-icons"><?php echo $message_type === 'success' ? 'check_circle' : 'error'; ?></span>
        <?php echo htmlspecialchars($message); ?>
    </div>
    <?php endif; ?>
    
    <div class="assignment-info">
        <h2><?php echo htmlspecialchars($assignment['title']); ?></h2>
        <div class="info-grid">
            <div class="info-item">
                <span class="material-icons">class</span>
                <span><?php echo htmlspecialchars($assignment['class_name']); ?></span>
            </div>
            <div class="info-item">
                <span class="material-icons">book</span>
                <span><?php echo htmlspecialchars($assignment['subject_name']); ?></span>
            </div>
            <div class="info-item">
                <span class="material-icons">event</span>
                <span>Due: <?php echo date('M j, Y', strtotime($assignment['due_date'])); ?></span>
            </div>
            <div class="info-item">
                <span class="material-icons">grade</span>
                <span>Total Marks: <?php echo $assignment['total_marks']; ?></span>
            </div>
        </div>
    </div>
    
    <!-- Bulk Grading Section -->
    <div style="background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); margin-bottom: 24px;">
        <h3 style="font-size: 18px; margin-bottom: 16px; color: #202124;">Bulk Grade Selected Students</h3>
        <form method="POST" id="bulkGradeForm">
            <input type="hidden" name="action" value="bulk_grade">
            <div style="display: grid; grid-template-columns: 1fr 1fr 2fr auto; gap: 12px; align-items: end;">
                <div class="form-group" style="margin: 0;">
                    <label>Marks</label>
                    <input type="number" name="bulk_marks" class="form-control" min="0" max="<?php echo $assignment['total_marks']; ?>" step="0.5" required>
                </div>
                <div class="form-group" style="margin: 0;">
                    <label>Status</label>
                    <select class="form-control" disabled>
                        <option>Auto (Pass/Fail)</option>
                    </select>
                </div>
                <div class="form-group" style="margin: 0;">
                    <label>Feedback (Optional)</label>
                    <input type="text" name="bulk_feedback" class="form-control" placeholder="Same feedback for all selected">
                </div>
                <button type="submit" class="btn btn-primary">
                    <span class="material-icons">done_all</span>
                    Grade Selected
                </button>
            </div>
        </form>
    </div>
    
    <h3 style="font-size: 20px; margin-bottom: 16px; color: #202124;">
        Students in <?php echo htmlspecialchars($assignment['class_name']); ?>
        <button onclick="selectAll()" class="btn btn-secondary" style="margin-left: 12px; font-size: 14px;">
            <span class="material-icons">select_all</span>
            Select All
        </button>
        <button onclick="deselectAll()" class="btn btn-secondary" style="font-size: 14px;">
            <span class="material-icons">deselect</span>
            Deselect All
        </button>
    </h3>
    
    <?php if (empty($students)): ?>
    <div class="empty-state">
        <span class="material-icons">people</span>
        <h3>No Students Found</h3>
        <p>No students in this class</p>
    </div>
    <?php else: ?>
        <?php foreach ($students as $student): ?>
        <div class="submission-card">
            <div class="submission-header">
                <div style="display: flex; align-items: center; gap: 12px;">
                    <input type="checkbox" class="student-checkbox" value="<?php echo $student['id']; ?>" 
                           form="bulkGradeForm" name="student_ids[]" 
                           style="width: 20px; height: 20px; cursor: pointer;">
                    <div>
                        <div class="student-name">
                            <?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?>
                        </div>
                        <div style="font-size: 13px; color: #5f6368;">
                            Admission No: <?php echo htmlspecialchars($student['admission_number']); ?>
                        </div>
                    </div>
                </div>
                <div style="display: flex; gap: 8px; align-items: center;">
                    <?php if ($student['status'] === 'graded'): ?>
                    <span class="status-badge status-graded">Graded</span>
                    <span class="status-badge result-<?php echo $student['result']; ?>">
                        <?php echo strtoupper($student['result']); ?>
                    </span>
                    <?php else: ?>
                    <span class="status-badge" style="background: #fff3e0; color: #f57c00;">Not Graded</span>
                    <?php endif; ?>
                </div>
            </div>
            
            <?php if ($student['status'] === 'graded'): ?>
            <div style="padding: 16px; background: #e8f5e9; border-radius: 6px; border-left: 3px solid #4caf50; margin-bottom: 12px;">
                <div style="display: flex; justify-content: space-between; align-items: center;">
                    <div>
                        <div style="font-size: 24px; font-weight: 600; color: #2e7d32;">
                            <?php echo $student['marks_obtained']; ?>/<?php echo $assignment['total_marks']; ?>
                        </div>
                        <div style="font-size: 12px; color: #5f6368;">Score</div>
                    </div>
                </div>
                <?php if ($student['feedback']): ?>
                <div style="margin-top: 12px;">
                    <strong style="display: block; margin-bottom: 4px; color: #2e7d32;">Feedback:</strong>
                    <div style="color: #5f6368; font-size: 14px;"><?php echo nl2br(htmlspecialchars($student['feedback'])); ?></div>
                </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>
            
            <form method="POST" class="grading-form">
                <input type="hidden" name="action" value="grade_student">
                <input type="hidden" name="student_id" value="<?php echo $student['id']; ?>">
                
                <div style="display: grid; grid-template-columns: 1fr 2fr auto; gap: 12px; align-items: end;">
                    <div class="form-group" style="margin: 0;">
                        <label>Marks *</label>
                        <input type="number" name="marks_obtained" class="form-control" 
                               value="<?php echo $student['marks_obtained'] ?? ''; ?>"
                               min="0" max="<?php echo $assignment['total_marks']; ?>" 
                               step="0.5" required placeholder="Enter marks">
                        <small style="color: #5f6368;">Out of <?php echo $assignment['total_marks']; ?></small>
                    </div>
                    
                    <div class="form-group" style="margin: 0;">
                        <label>Feedback (Optional)</label>
                        <input type="text" name="feedback" class="form-control" 
                               value="<?php echo htmlspecialchars($student['feedback'] ?? ''); ?>"
                               placeholder="Feedback for student">
                    </div>
                    
                    <button type="submit" class="btn btn-primary">
                        <span class="material-icons">check_circle</span>
                        <?php echo $student['status'] === 'graded' ? 'Update' : 'Grade'; ?>
                    </button>
                </div>
            </form>
        </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<script>
function selectAll() {
    document.querySelectorAll('.student-checkbox').forEach(cb => cb.checked = true);
}

function deselectAll() {
    document.querySelectorAll('.student-checkbox').forEach(cb => cb.checked = false);
}
</script>

<?php include 'includes/teacher_bottom_nav.php'; ?>

</body>
</html>
