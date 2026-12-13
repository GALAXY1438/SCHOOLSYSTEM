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

$assignment_id = (int)($_GET['id'] ?? 0);

// Get assignment details
$stmt = $db->prepare("
    SELECT a.*, s.subject_name, c.class_name
    FROM assignments a
    JOIN subjects s ON a.subject_id = s.id
    JOIN classes c ON a.class_id = c.id
    WHERE a.id = ? AND a.teacher_id = ?
");
$stmt->execute([$assignment_id, $teacher['id']]);
$assignment = $stmt->fetch();

if (!$assignment) {
    die("Assignment not found");
}

$message = '';
$message_type = '';

// Handle status update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    
    if ($action === 'update_status') {
        $student_id = (int)$_POST['student_id'];
        $status = sanitize($_POST['status']);
        
        try {
            // Check if submission exists
            $stmt = $db->prepare("SELECT id FROM assignment_submissions WHERE assignment_id = ? AND student_id = ?");
            $stmt->execute([$assignment_id, $student_id]);
            $submission = $stmt->fetch();
            
            if ($submission) {
                // Update existing submission
                $stmt = $db->prepare("UPDATE assignment_submissions SET status = ? WHERE id = ?");
                $stmt->execute([$status, $submission['id']]);
            } else {
                // Create new submission record
                $stmt = $db->prepare("
                    INSERT INTO assignment_submissions (assignment_id, student_id, status, submitted_at)
                    VALUES (?, ?, ?, NOW())
                ");
                $stmt->execute([$assignment_id, $student_id, $status]);
            }
            
            $message = "Status updated successfully!";
            $message_type = 'success';
        } catch (Exception $e) {
            $message = "Error updating status: " . $e->getMessage();
            $message_type = 'error';
        }
    }
    
    if ($action === 'grade_submission') {
        $student_id = (int)$_POST['student_id'];
        $marks = (int)$_POST['marks'];
        $feedback = sanitize($_POST['feedback']);
        
        try {
            $stmt = $db->prepare("
                UPDATE assignment_submissions 
                SET marks_obtained = ?, feedback = ?, graded_at = NOW(), status = 'graded'
                WHERE assignment_id = ? AND student_id = ?
            ");
            $stmt->execute([$marks, $feedback, $assignment_id, $student_id]);
            
            $message = "Assignment graded successfully!";
            $message_type = 'success';
        } catch (Exception $e) {
            $message = "Error grading assignment: " . $e->getMessage();
            $message_type = 'error';
        }
    }
}

// Get all students in the class with their submission status
$stmt = $db->prepare("
    SELECT 
        st.id,
        st.first_name,
        st.last_name,
        st.admission_number,
        asub.status,
        asub.marks_obtained,
        asub.feedback,
        asub.submitted_at,
        asub.graded_at,
        asub.submission_file
    FROM students st
    LEFT JOIN assignment_submissions asub ON asub.student_id = st.id AND asub.assignment_id = ?
    WHERE st.class_id = ? AND st.status = 'active'
    ORDER BY st.first_name, st.last_name
");
$stmt->execute([$assignment_id, $assignment['class_id']]);
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = "Assignment Students";
include 'includes/header.php';
?>

<style>
.students-container {
    padding: 24px;
    max-width: 1400px;
    margin: 0 auto;
}

.page-header {
    margin-bottom: 24px;
}

.back-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    color: #2e7d32;
    text-decoration: none;
    font-size: 14px;
    margin-bottom: 16px;
    transition: all 0.2s;
}

.back-btn:hover {
    gap: 12px;
}

.assignment-info {
    background: white;
    border-radius: 8px;
    padding: 20px;
    margin-bottom: 24px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.12);
}

.assignment-info h1 {
    font-size: 24px;
    font-weight: 500;
    color: #202124;
    margin-bottom: 12px;
}

.info-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 16px;
    margin-top: 16px;
}

.info-item {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 14px;
    color: #5f6368;
}

.info-item .material-icons {
    font-size: 20px;
    color: #2e7d32;
}

.students-table-container {
    background: white;
    border-radius: 8px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.12);
    overflow: hidden;
}

.table-header {
    padding: 16px 20px;
    background: linear-gradient(135deg, #2e7d32 0%, #4caf50 100%);
    color: white;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.table-header h2 {
    font-size: 18px;
    font-weight: 500;
}

.students-table {
    width: 100%;
    border-collapse: collapse;
}

.students-table thead {
    background: #f8f9fa;
}

.students-table th {
    padding: 12px 16px;
    text-align: left;
    font-size: 13px;
    font-weight: 600;
    color: #202124;
    border-bottom: 2px solid #e0e0e0;
}

.students-table td {
    padding: 16px;
    border-bottom: 1px solid #e0e0e0;
    font-size: 14px;
    color: #5f6368;
}

.students-table tbody tr:hover {
    background: #f8f9fa;
}

.student-name {
    font-weight: 500;
    color: #202124;
}

.status-select {
    padding: 6px 12px;
    border: 1px solid #dadce0;
    border-radius: 4px;
    font-size: 13px;
    cursor: pointer;
    background: white;
}

.status-select:focus {
    outline: none;
    border-color: #2e7d32;
}

.status-badge {
    padding: 4px 12px;
    border-radius: 12px;
    font-size: 12px;
    font-weight: 500;
    display: inline-block;
}

.status-pending {
    background: #fff3e0;
    color: #e65100;
}

.status-submitted {
    background: #e3f2fd;
    color: #1565c0;
}

.status-graded {
    background: #c8e6c9;
    color: #1b5e20;
}

.status-completed {
    background: #c8e6c9;
    color: #1b5e20;
}

.btn-grade {
    background: #2e7d32;
    color: white;
    border: none;
    padding: 6px 16px;
    border-radius: 4px;
    font-size: 13px;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 4px;
    transition: all 0.2s;
}

.btn-grade:hover {
    background: #1b5e20;
}

.btn-grade .material-icons {
    font-size: 16px;
}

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
    border-radius: 12px;
    padding: 24px;
    max-width: 500px;
    width: 90%;
}

.modal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
}

.modal-header h2 {
    font-size: 20px;
    font-weight: 500;
    color: #202124;
}

.close-btn {
    background: none;
    border: none;
    font-size: 24px;
    cursor: pointer;
    color: #5f6368;
}

.form-group {
    margin-bottom: 20px;
}

.form-group label {
    display: block;
    margin-bottom: 8px;
    font-weight: 500;
    color: #202124;
    font-size: 14px;
}

.form-control {
    width: 100%;
    padding: 10px 12px;
    border: 1px solid #dadce0;
    border-radius: 4px;
    font-size: 14px;
}

.form-control:focus {
    outline: none;
    border-color: #2e7d32;
    box-shadow: 0 0 0 2px rgba(46, 125, 50, 0.1);
}

textarea.form-control {
    min-height: 100px;
    resize: vertical;
}

.btn-primary {
    background: linear-gradient(135deg, #2e7d32 0%, #4caf50 100%);
    color: white;
    border: none;
    padding: 10px 20px;
    border-radius: 6px;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 8px;
}

.btn-primary:hover {
    transform: translateY(-1px);
    box-shadow: 0 4px 8px rgba(0,0,0,0.15);
}

.alert {
    padding: 12px 16px;
    border-radius: 6px;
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

.marks-display {
    font-weight: 600;
    color: #2e7d32;
}
</style>

<div class="students-container">
    <?php if ($message): ?>
    <div class="alert alert-<?php echo $message_type; ?>">
        <span class="material-icons"><?php echo $message_type === 'success' ? 'check_circle' : 'error'; ?></span>
        <span><?php echo htmlspecialchars($message); ?></span>
    </div>
    <?php endif; ?>
    
    <div class="page-header">
        <a href="teacher_assignments.php" class="back-btn">
            <span class="material-icons">arrow_back</span>
            Back to Assignments
        </a>
        
        <div class="assignment-info">
            <h1><?php echo htmlspecialchars($assignment['title']); ?></h1>
            <div class="info-grid">
                <div class="info-item">
                    <span class="material-icons">book</span>
                    <span><?php echo htmlspecialchars($assignment['subject_name']); ?></span>
                </div>
                <div class="info-item">
                    <span class="material-icons">class</span>
                    <span><?php echo htmlspecialchars($assignment['class_name']); ?></span>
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
    </div>
    
    <div class="students-table-container">
        <div class="table-header">
            <h2>Students (<?php echo count($students); ?>)</h2>
        </div>
        
        <table class="students-table">
            <thead>
                <tr>
                    <th>Admission No.</th>
                    <th>Student Name</th>
                    <th>Status</th>
                    <th>Marks</th>
                    <th>Submitted</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($students as $student): ?>
                <tr>
                    <td><?php echo htmlspecialchars($student['admission_number']); ?></td>
                    <td class="student-name">
                        <?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?>
                    </td>
                    <td>
                        <form method="POST" style="display: inline;">
                            <input type="hidden" name="action" value="update_status">
                            <input type="hidden" name="student_id" value="<?php echo $student['id']; ?>">
                            <select name="status" class="status-select" onchange="this.form.submit()">
                                <option value="pending" <?php echo ($student['status'] ?? 'pending') === 'pending' ? 'selected' : ''; ?>>Pending</option>
                                <option value="submitted" <?php echo ($student['status'] ?? '') === 'submitted' ? 'selected' : ''; ?>>Submitted</option>
                                <option value="graded" <?php echo ($student['status'] ?? '') === 'graded' ? 'selected' : ''; ?>>Graded</option>
                            </select>
                        </form>
                    </td>
                    <td>
                        <?php if ($student['marks_obtained'] !== null): ?>
                            <span class="marks-display"><?php echo $student['marks_obtained']; ?> / <?php echo $assignment['total_marks']; ?></span>
                        <?php else: ?>
                            <span style="color: #9e9e9e;">Not graded</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($student['submitted_at']): ?>
                            <?php echo date('M j, Y', strtotime($student['submitted_at'])); ?>
                        <?php else: ?>
                            <span style="color: #9e9e9e;">-</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <button class="btn-grade" onclick="openGradeModal(<?php echo $student['id']; ?>, '<?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?>', <?php echo $student['marks_obtained'] ?? 0; ?>, '<?php echo htmlspecialchars($student['feedback'] ?? ''); ?>')">
                            <span class="material-icons">grade</span>
                            Grade
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Grade Modal -->
<div id="gradeModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2>Grade Assignment</h2>
            <button onclick="closeGradeModal()" class="close-btn">
                <span class="material-icons">close</span>
            </button>
        </div>
        
        <form method="POST">
            <input type="hidden" name="action" value="grade_submission">
            <input type="hidden" name="student_id" id="grade_student_id">
            
            <div class="form-group">
                <label>Student</label>
                <input type="text" id="grade_student_name" class="form-control" readonly>
            </div>
            
            <div class="form-group">
                <label>Marks (out of <?php echo $assignment['total_marks']; ?>)</label>
                <input type="number" name="marks" id="grade_marks" class="form-control" min="0" max="<?php echo $assignment['total_marks']; ?>" step="0.5" required>
            </div>
            
            <div class="form-group">
                <label>Feedback</label>
                <textarea name="feedback" id="grade_feedback" class="form-control" placeholder="Provide feedback to the student..."></textarea>
            </div>
            
            <div style="display: flex; gap: 12px; justify-content: flex-end;">
                <button type="button" onclick="closeGradeModal()" class="btn-primary" style="background: #5f6368;">
                    Cancel
                </button>
                <button type="submit" class="btn-primary">
                    <span class="material-icons">save</span>
                    Save Grade
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function openGradeModal(studentId, studentName, marks, feedback) {
    document.getElementById('grade_student_id').value = studentId;
    document.getElementById('grade_student_name').value = studentName;
    document.getElementById('grade_marks').value = marks || '';
    document.getElementById('grade_feedback').value = feedback || '';
    document.getElementById('gradeModal').classList.add('show');
}

function closeGradeModal() {
    document.getElementById('gradeModal').classList.remove('show');
}

document.getElementById('gradeModal').addEventListener('click', function(e) {
    if (e.target === this) {
        closeGradeModal();
    }
});
</script>

<?php include 'includes/footer.php'; ?>
