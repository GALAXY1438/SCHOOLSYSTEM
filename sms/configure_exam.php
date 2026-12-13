<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

// Check if user is logged in and is super admin
requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

if (!$db) {
    die("Database connection failed!");
}

// Get exam ID from URL
$exam_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($exam_id <= 0) {
    header('Location: new_exams.php');
    exit;
}

// Handle form submissions
$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'update_exam_subject':
                $exam_subject_id = isset($_POST['exam_subject_id']) ? (int)$_POST['exam_subject_id'] : 0;
                $total_marks = isset($_POST['total_marks']) ? (float)$_POST['total_marks'] : 100;
                $pass_percentage = isset($_POST['pass_percentage']) ? (float)$_POST['pass_percentage'] : 50;
                $duration_minutes = isset($_POST['duration_minutes']) ? (int)$_POST['duration_minutes'] : 60;
                
                try {
                    $stmt = $db->prepare("UPDATE exam_subjects SET total_marks = ?, pass_percentage = ?, duration_minutes = ? WHERE id = ?");
                    $stmt->execute([$total_marks, $pass_percentage, $duration_minutes, $exam_subject_id]);
                    
                    $message = "Subject configuration updated successfully!";
                    $message_type = 'success';
                } catch (PDOException $e) {
                    $message = "Error updating subject: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
                
            case 'update_grade_scale':
                $grade_data = isset($_POST['grades']) ? $_POST['grades'] : [];
                
                if (empty($grade_data)) {
                    $message = "No grade data provided.";
                    $message_type = 'error';
                    break;
                }
                
                try {
                    $db->beginTransaction();
                    
                    // Delete existing grade scale for this exam
                    $stmt = $db->prepare("DELETE FROM grade_scales WHERE exam_id = ?");
                    $stmt->execute([$exam_id]);
                    
                    // Insert new grade scale
                    $stmt = $db->prepare("INSERT INTO grade_scales (exam_id, grade_letter, min_percentage, max_percentage, description) VALUES (?, ?, ?, ?, ?)");
                    
                    foreach ($grade_data as $grade) {
                        $stmt->execute([
                            $exam_id,
                            $grade['letter'],
                            $grade['min_percentage'],
                            $grade['max_percentage'],
                            $grade['description']
                        ]);
                    }
                    
                    $db->commit();
                    
                    $message = "Grade scale updated successfully!";
                    $message_type = 'success';
                } catch (Exception $e) {
                    $db->rollBack();
                    $message = "Error updating grade scale: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
        }
    }
}

// Get exam details
try {
    $stmt = $db->prepare("
        SELECT e.*, c.class_name, c.grade_level, c.stream_name 
        FROM exams e 
        LEFT JOIN classes c ON e.class_id = c.id 
        WHERE e.id = ?
    ");
    $stmt->execute([$exam_id]);
    $exam = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$exam) {
        header('Location: new_exams.php');
        exit;
    }
} catch (Exception $e) {
    header('Location: new_exams.php');
    exit;
}

// Get exam subjects
try {
    $stmt = $db->prepare("
        SELECT es.*, s.subject_name 
        FROM exam_subjects es 
        JOIN subjects s ON es.subject_id = s.id 
        WHERE es.exam_id = ? 
        ORDER BY s.subject_name
    ");
    $stmt->execute([$exam_id]);
    $exam_subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $exam_subjects = [];
}

// Get grade scales for this exam (or default if none exist)
try {
    $stmt = $db->prepare("
        SELECT * FROM grade_scales 
        WHERE exam_id = ? OR (exam_id IS NULL AND is_default = 1)
        ORDER BY exam_id DESC, min_percentage DESC
    ");
    $stmt->execute([$exam_id]);
    $all_grades = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Use exam-specific grades if they exist, otherwise use default
    $grade_scales = [];
    $has_exam_specific = false;
    
    foreach ($all_grades as $grade) {
        if ($grade['exam_id'] == $exam_id) {
            $grade_scales[] = $grade;
            $has_exam_specific = true;
        }
    }
    
    // If no exam-specific grades, use default grades
    if (!$has_exam_specific) {
        foreach ($all_grades as $grade) {
            if ($grade['is_default']) {
                $grade_scales[] = $grade;
            }
        }
    }
    
} catch (Exception $e) {
    $grade_scales = [];
}

$page_title = "Configure Exam - " . $exam['exam_name'];
include 'includes/header.php';
?>

<!-- Success/Error Messages -->
<?php if ($message): ?>
<div class="material-alert <?php echo $message_type; ?>">
    <span class="material-icons">
        <?php echo $message_type === 'success' ? 'check_circle' : 'error'; ?>
    </span>
    <span><?php echo htmlspecialchars($message); ?></span>
</div>
<?php endif; ?>

<style>
.exam-config-container {
    max-width: 1200px;
    margin: 0 auto;
    padding: 20px;
}

.config-card {
    background: white;
    border-radius: 8px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.1);
    margin-bottom: 24px;
}

.card-header {
    padding: 20px 24px;
    border-bottom: 1px solid #e0e0e0;
}

.card-header h3 {
    margin: 0 0 4px 0;
    font-size: 18px;
    font-weight: 500;
}

.card-header p {
    margin: 0;
    color: #5f6368;
    font-size: 14px;
}

.card-content {
    padding: 24px;
}

.info-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 20px;
}

.info-item label {
    display: block;
    font-size: 12px;
    font-weight: 500;
    color: #5f6368;
    text-transform: uppercase;
    margin-bottom: 4px;
}

.info-item span {
    font-size: 14px;
    color: #202124;
}

.status-badge {
    padding: 4px 8px;
    border-radius: 12px;
    font-size: 12px;
    font-weight: 500;
    text-transform: uppercase;
}

.status-badge.scheduled {
    background: #e3f2fd;
    color: #1976d2;
}

.status-badge.ongoing {
    background: #fff3e0;
    color: #f57c00;
}

.status-badge.completed {
    background: #e8f5e8;
    color: #388e3c;
}

.subjects-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
    gap: 20px;
}

.subject-card {
    border: 1px solid #e0e0e0;
    border-radius: 8px;
    padding: 16px;
}

.subject-header h4 {
    margin: 0 0 16px 0;
    font-size: 16px;
    font-weight: 500;
    color: #1976d2;
}

.subject-form .form-row {
    display: grid;
    grid-template-columns: 1fr 1fr 1fr;
    gap: 12px;
    margin-bottom: 16px;
}

.subject-form .form-group {
    margin-bottom: 0;
}

.subject-form label {
    font-size: 12px;
    font-weight: 500;
    color: #5f6368;
    margin-bottom: 4px;
    display: block;
}

.subject-form .form-control {
    width: 100%;
    padding: 8px 12px;
    border: 1px solid #dadce0;
    border-radius: 4px;
    font-size: 14px;
}

.material-btn.small {
    padding: 8px 16px;
    font-size: 14px;
}

.back-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 40px;
    height: 40px;
    border-radius: 50%;
    background: #f8f9fa;
    color: #5f6368;
    text-decoration: none;
    margin-right: 16px;
    transition: background-color 0.2s;
}

.back-btn:hover {
    background: #e8eaed;
}

.empty-state {
    text-align: center;
    padding: 40px 20px;
    color: #5f6368;
}

.empty-state .material-icons {
    font-size: 64px;
    color: #e0e0e0;
    margin-bottom: 16px;
}

.empty-state h4 {
    margin: 0 0 8px 0;
    font-size: 18px;
    font-weight: 500;
}

.empty-state p {
    margin: 0;
    font-size: 14px;
}

/* Grade Configuration Styles */
.grades-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 16px;
}

.grade-card {
    border: 2px solid #e0e0e0;
    border-radius: 12px;
    padding: 16px;
    background: #fafafa;
    transition: all 0.2s;
}

.grade-card:hover {
    border-color: #1976d2;
    background: #f8f9ff;
}

.grade-header {
    text-align: center;
    margin-bottom: 16px;
    padding-bottom: 12px;
    border-bottom: 1px solid #e0e0e0;
}

.grade-letter {
    font-size: 32px;
    font-weight: bold;
    margin: 0;
    color: #1976d2;
    text-shadow: 0 1px 2px rgba(0,0,0,0.1);
}

.grade-desc {
    font-size: 12px;
    color: #5f6368;
    font-weight: 500;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.grade-card .form-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 8px;
    margin-bottom: 12px;
}

.grade-card .form-group {
    margin-bottom: 0;
}

.grade-card label {
    font-size: 11px;
    font-weight: 600;
    color: #5f6368;
    margin-bottom: 4px;
    display: block;
    text-transform: uppercase;
}

.grade-card .form-control {
    padding: 6px 8px;
    font-size: 13px;
    border: 1px solid #dadce0;
    border-radius: 6px;
}

.grade-card .form-control:focus {
    border-color: #1976d2;
    box-shadow: 0 0 0 2px rgba(25, 118, 210, 0.1);
}

.form-actions {
    display: flex;
    justify-content: center;
    align-items: center;
    gap: 12px;
    padding: 20px;
    background: #f8f9fa;
    border-radius: 8px;
    margin-top: 20px;
}
</style>

<div class="dashboard-container">
    <div class="page-header">
        <div class="header-content">
            <div class="header-left">
                <a href="new_exams.php" class="back-btn">
                    <span class="material-icons">arrow_back</span>
                </a>
                <div>
                    <h1><?php echo htmlspecialchars($exam['exam_name']); ?></h1>
                    <p style="color: #5f6368; margin: 4px 0 0 0;">
                        <?php echo htmlspecialchars($exam['exam_type']); ?> • 
                        <?php echo htmlspecialchars($exam['class_name'] ?? 'All Classes'); ?> • 
                        <?php echo date('M j, Y', strtotime($exam['exam_date'])); ?>
                    </p>
                </div>
            </div>
        </div>
    </div>

    <div class="content-area">
        <div class="exam-config-container">
            <!-- Exam Info Card -->
            <div class="config-card">
                <div class="card-header">
                    <h3>Exam Information</h3>
                </div>
                <div class="card-content">
                    <div class="info-grid">
                        <div class="info-item">
                            <label>Exam Name</label>
                            <span><?php echo htmlspecialchars($exam['exam_name']); ?></span>
                        </div>
                        <div class="info-item">
                            <label>Type</label>
                            <span><?php echo htmlspecialchars($exam['exam_type']); ?></span>
                        </div>
                        <div class="info-item">
                            <label>Class</label>
                            <span><?php echo htmlspecialchars($exam['class_name'] ?? 'All Classes'); ?></span>
                        </div>
                        <div class="info-item">
                            <label>Date</label>
                            <span><?php echo date('F j, Y', strtotime($exam['exam_date'])); ?></span>
                        </div>
                        <div class="info-item">
                            <label>Academic Year</label>
                            <span><?php echo htmlspecialchars($exam['academic_year']); ?></span>
                        </div>
                        <div class="info-item">
                            <label>Term</label>
                            <span><?php echo htmlspecialchars($exam['term']); ?></span>
                        </div>
                        <div class="info-item">
                            <label>Status</label>
                            <span class="status-badge <?php echo $exam['status']; ?>">
                                <?php echo ucfirst($exam['status']); ?>
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Subjects Configuration -->
            <div class="config-card">
                <div class="card-header">
                    <h3>Subject Configuration</h3>
                    <p>Configure marks, pass percentage, and duration for each subject</p>
                </div>
                <div class="card-content">
                    <?php if (empty($exam_subjects)): ?>
                        <div class="empty-state">
                            <span class="material-icons">subject</span>
                            <h4>No Subjects Found</h4>
                            <p>No subjects are configured for this exam.</p>
                        </div>
                    <?php else: ?>
                        <div class="subjects-grid">
                            <?php foreach ($exam_subjects as $subject): ?>
                            <div class="subject-card">
                                <div class="subject-header">
                                    <h4><?php echo htmlspecialchars($subject['subject_name']); ?></h4>
                                </div>
                                <form method="POST" class="subject-form">
                                    <input type="hidden" name="action" value="update_exam_subject">
                                    <input type="hidden" name="exam_subject_id" value="<?php echo $subject['id']; ?>">
                                    
                                    <div class="form-row">
                                        <div class="form-group">
                                            <label>Total Marks</label>
                                            <input type="number" name="total_marks" value="<?php echo $subject['total_marks']; ?>" 
                                                   min="1" max="1000" step="0.01" class="form-control" required>
                                        </div>
                                        <div class="form-group">
                                            <label>Pass %</label>
                                            <input type="number" name="pass_percentage" value="<?php echo $subject['pass_percentage']; ?>" 
                                                   min="0" max="100" step="0.01" class="form-control" required>
                                        </div>
                                        <div class="form-group">
                                            <label>Duration (min)</label>
                                            <input type="number" name="duration_minutes" value="<?php echo $subject['duration_minutes']; ?>" 
                                                   min="1" max="480" class="form-control" required>
                                        </div>
                                    </div>
                                    
                                    <button type="submit" class="material-btn small">
                                        <span class="material-icons">save</span>
                                        Update
                                    </button>
                                </form>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Grade Scale Configuration -->
            <div class="config-card">
                <div class="card-header">
                    <h3>Grade Scale Configuration</h3>
                    <p>Configure the grading scale (A-E) with custom percentage ranges</p>
                </div>
                <div class="card-content">
                    <form method="POST" id="gradeScaleForm">
                        <input type="hidden" name="action" value="update_grade_scale">
                        
                        <div class="grades-grid">
                            <?php foreach ($grade_scales as $index => $grade): ?>
                            <div class="grade-card">
                                <div class="grade-header">
                                    <h4 class="grade-letter"><?php echo htmlspecialchars($grade['grade_letter']); ?></h4>
                                    <span class="grade-desc"><?php echo htmlspecialchars($grade['description']); ?></span>
                                </div>
                                
                                <input type="hidden" name="grades[<?php echo $index; ?>][letter]" value="<?php echo htmlspecialchars($grade['grade_letter']); ?>">
                                
                                <div class="form-row">
                                    <div class="form-group">
                                        <label>Min %</label>
                                        <input type="number" name="grades[<?php echo $index; ?>][min_percentage]" 
                                               value="<?php echo $grade['min_percentage']; ?>" 
                                               min="0" max="100" step="0.01" class="form-control" required>
                                    </div>
                                    <div class="form-group">
                                        <label>Max %</label>
                                        <input type="number" name="grades[<?php echo $index; ?>][max_percentage]" 
                                               value="<?php echo $grade['max_percentage']; ?>" 
                                               min="0" max="100" step="0.01" class="form-control" required>
                                    </div>
                                </div>
                                
                                <div class="form-group">
                                    <label>Description</label>
                                    <input type="text" name="grades[<?php echo $index; ?>][description]" 
                                           value="<?php echo htmlspecialchars($grade['description']); ?>" 
                                           class="form-control" placeholder="e.g., Excellent, Good, etc.">
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        
                        <div class="form-actions" style="margin-top: 20px; text-align: center;">
                            <button type="submit" class="material-btn" style="background: #1976d2; color: white;">
                                <span class="material-icons">save</span>
                                Update Grade Scale
                            </button>
                            <button type="button" onclick="resetToDefault()" class="material-btn outlined" style="margin-left: 12px;">
                                <span class="material-icons">refresh</span>
                                Reset to Default
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>


<script>
function resetToDefault() {
    if (confirm('Are you sure you want to reset the grade scale to default values?\n\nThis will:\n• Set A: 80-100%\n• Set B: 70-79.99%\n• Set C: 60-69.99%\n• Set D: 50-59.99%\n• Set E: 0-49.99%')) {
        // Reset form values to default
        const form = document.getElementById('gradeScaleForm');
        const grades = [
            {letter: 'A', min: 80, max: 100, desc: 'Excellent'},
            {letter: 'B', min: 70, max: 79.99, desc: 'Very Good'},
            {letter: 'C', min: 60, max: 69.99, desc: 'Good'},
            {letter: 'D', min: 50, max: 59.99, desc: 'Satisfactory'},
            {letter: 'E', min: 0, max: 49.99, desc: 'Needs Improvement'}
        ];
        
        grades.forEach((grade, index) => {
            const minInput = form.querySelector(`input[name="grades[${index}][min_percentage]"]`);
            const maxInput = form.querySelector(`input[name="grades[${index}][max_percentage]"]`);
            const descInput = form.querySelector(`input[name="grades[${index}][description]"]`);
            
            if (minInput) minInput.value = grade.min;
            if (maxInput) maxInput.value = grade.max;
            if (descInput) descInput.value = grade.desc;
        });
    }
}
</script>

<?php include 'includes/footer.php'; ?>
