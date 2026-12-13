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

$message = '';
$message_type = '';

// Get filter parameters
$exam_filter = isset($_GET['exam_id']) ? (int)$_GET['exam_id'] : 0;
$class_filter = isset($_GET['class_id']) ? (int)$_GET['class_id'] : 0;

// Handle marks submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_marks') {
    $exam_id = (int)$_POST['exam_id'];
    $class_id = (int)$_POST['class_id'];
    $marks_data = $_POST['marks'] ?? [];
    
    try {
        $db->beginTransaction();
        
        // Get max marks for the exam
        $stmt = $db->prepare("SELECT max_marks FROM exams_new WHERE id = ?");
        $stmt->execute([$exam_id]);
        $exam_info = $stmt->fetch();
        $max_marks = $exam_info['max_marks'] ?? 100;
        
        $stmt = $db->prepare("
            INSERT INTO student_exam_results_new (exam_id, student_id, subject_id, marks_obtained, percentage, grade, remarks)
            VALUES (?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE 
                marks_obtained = VALUES(marks_obtained), 
                percentage = VALUES(percentage),
                grade = VALUES(grade),
                remarks = VALUES(remarks)
        ");
        
        foreach ($marks_data as $student_id => $subjects) {
            foreach ($subjects as $subject_id => $mark) {
                if (!empty($mark)) {
                    $marks = (float)$mark;
                    $percentage = ($marks / $max_marks) * 100;
                    
                    // Calculate grade based on CBC grade scale
                    if ($percentage >= 90) {
                        $grade = 'EE1';
                        $remarks = 'Exceeding Expectations';
                    } elseif ($percentage >= 75) {
                        $grade = 'EE2';
                        $remarks = 'Exceeding Expectations';
                    } elseif ($percentage >= 58) {
                        $grade = 'ME1';
                        $remarks = 'Meeting Expectations';
                    } elseif ($percentage >= 41) {
                        $grade = 'ME2';
                        $remarks = 'Meeting Expectations';
                    } elseif ($percentage >= 31) {
                        $grade = 'AE1';
                        $remarks = 'Approaching Expectations';
                    } elseif ($percentage >= 21) {
                        $grade = 'AE2';
                        $remarks = 'Approaching Expectations';
                    } elseif ($percentage >= 11) {
                        $grade = 'BE1';
                        $remarks = 'Below Expectations';
                    } else {
                        $grade = 'BE2';
                        $remarks = 'Below Expectations';
                    }
                    
                    $stmt->execute([$exam_id, $student_id, $subject_id, $marks, $percentage, $grade, $remarks]);
                }
            }
        }
        
        $db->commit();
        $message = "Exam marks saved successfully!";
        $message_type = 'success';
    } catch (Exception $e) {
        $db->rollBack();
        $message = "Error saving marks: " . $e->getMessage();
        $message_type = 'error';
    }
}

// Get available exams - only for grades/classes the teacher teaches
$stmt = $db->prepare("
    SELECT DISTINCT
        e.id,
        e.exam_name,
        et.type_name as exam_type,
        ay.year_name as academic_year,
        t.term_name as term,
        e.grade_id,
        g.grade_name
    FROM exams_new e
    JOIN exam_types et ON e.exam_type_id = et.id
    JOIN cbc_grades g ON e.grade_id = g.id
    JOIN terms t ON e.term_id = t.id
    JOIN academic_years ay ON e.academic_year_id = ay.id
    WHERE EXISTS (
        SELECT 1 
        FROM teacher_subject_assignments tsa
        JOIN classes c ON tsa.class_id = c.id
        JOIN cbc_grades cg ON c.grade_level = cg.grade_name
        WHERE tsa.teacher_id = ? 
        AND tsa.is_active = TRUE
        AND cg.id = e.grade_id
    )
    ORDER BY e.created_at DESC
");
$stmt->execute([$teacher['id']]);
$exams = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get classes where teacher teaches (from teacher_subject_assignments)
$stmt = $db->prepare("
    SELECT DISTINCT c.id, c.class_name, c.grade_level, c.class_teacher_id
    FROM teacher_subject_assignments tsa
    JOIN classes c ON tsa.class_id = c.id
    WHERE tsa.teacher_id = ? AND tsa.is_active = TRUE
    ORDER BY c.class_name
");
$stmt->execute([$teacher['id']]);
$teacher_classes = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get subjects for the selected class
$subjects = [];
$exam_grade_id = 0;
if ($class_filter > 0 && $exam_filter > 0) {
    // Get the grade_id for the selected exam
    $stmt = $db->prepare("
        SELECT e.grade_id, g.grade_name 
        FROM exams_new e
        JOIN cbc_grades g ON e.grade_id = g.id
        WHERE e.id = ?
    ");
    $stmt->execute([$exam_filter]);
    $exam_data = $stmt->fetch();
    $exam_grade_id = $exam_data['grade_id'] ?? 0;
    $exam_grade_name = $exam_data['grade_name'] ?? '';
    
    // Get the class grade_level
    $stmt = $db->prepare("SELECT grade_level FROM classes WHERE id = ?");
    $stmt->execute([$class_filter]);
    $class_data = $stmt->fetch();
    $class_grade_level = $class_data['grade_level'] ?? '';
    
    // Check if exam grade matches class grade
    if ($exam_grade_name === $class_grade_level) {
        // Get subjects for this class from teacher_subject_assignments
        $stmt = $db->prepare("
            SELECT DISTINCT s.id, s.subject_name, s.subject_code
            FROM teacher_subject_assignments tsa
            JOIN subjects s ON tsa.subject_id = s.id
            WHERE tsa.class_id = ? AND tsa.teacher_id = ? AND tsa.is_active = TRUE
            ORDER BY s.subject_name
        ");
        $stmt->execute([$class_filter, $teacher['id']]);
        $subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

// Get students with their marks
$students = [];
if ($exam_filter > 0 && $class_filter > 0 && !empty($subjects)) {
    $stmt = $db->prepare("
        SELECT 
            s.id,
            s.admission_number,
            s.first_name,
            s.last_name
        FROM students s
        WHERE s.class_id = ? AND s.status = 'active'
        ORDER BY s.first_name, s.last_name
    ");
    $stmt->execute([$class_filter]);
    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get existing marks for each student
    if (!empty($students)) {
        $student_ids = array_column($students, 'id');
        $placeholders = str_repeat('?,', count($student_ids) - 1) . '?';
        
        $stmt = $db->prepare("
            SELECT student_id, subject_id, marks_obtained, grade
            FROM student_exam_results_new
            WHERE exam_id = ? AND student_id IN ($placeholders)
        ");
        $stmt->execute(array_merge([$exam_filter], $student_ids));
        $existing_marks = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Organize marks by student and subject
        $marks_map = [];
        foreach ($existing_marks as $mark) {
            $marks_map[$mark['student_id']][$mark['subject_id']] = [
                'marks' => $mark['marks_obtained'],
                'grade' => $mark['grade']
            ];
        }
        
        // Add marks to students array
        foreach ($students as &$student) {
            $student['marks'] = $marks_map[$student['id']] ?? [];
        }
    }
}

$page_title = "Enter Exam Marks";
$page_subtitle = "Enter exam marks for students in your classes";
include 'includes/teacher_material_header.php';
?>

<style>
.grades-container {
    padding: 0;
    max-width: 100%;
    margin: 0;
    padding-bottom: 80px;
}

/* Gradient Header Section */
.page-header-section {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    padding: 32px 24px;
    margin: -32px -32px 32px -32px;
    border-radius: 0;
    box-shadow: 0 4px 12px rgba(102, 126, 234, 0.2);
}

.page-header {
    max-width: 1400px;
    margin: 0 auto;
}

.page-header h1 {
    font-size: 28px;
    font-weight: 600;
    color: white;
    margin: 0 0 8px 0;
}

.page-subtitle {
    font-size: 15px;
    color: rgba(255, 255, 255, 0.9);
    margin: 0;
}

.filters-card {
    background: white;
    border-radius: 16px;
    padding: 28px;
    margin: 0 24px 24px 24px;
    box-shadow: 0 2px 12px rgba(0,0,0,0.08);
    border: 1px solid #f0f0f0;
}

.filters-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 20px;
    margin-bottom: 20px;
}

.filter-group {
    display: flex;
    flex-direction: column;
}

.filter-group label {
    font-size: 13px;
    font-weight: 500;
    color: #5f6368;
    margin-bottom: 8px;
}

.filter-control {
    padding: 10px 12px;
    border: 1px solid #dadce0;
    border-radius: 6px;
    font-size: 14px;
}

.filter-control:focus {
    outline: none;
    border-color: #667eea;
    box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
}

.btn-filter {
    background: white;
    color: #667eea;
    border: 2px solid #667eea;
    padding: 10px 24px;
    border-radius: 8px;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    transition: all 0.2s;
}

.btn-filter:hover {
    background: #667eea;
    color: white;
    transform: translateY(-1px);
    box-shadow: 0 4px 12px rgba(102, 126, 234, 0.3);
}

.grades-card {
    background: white;
    border-radius: 16px;
    box-shadow: 0 2px 12px rgba(0,0,0,0.08);
    overflow: hidden;
    margin: 0 24px;
    border: 1px solid #f0f0f0;
}

.card-header {
    padding: 24px 28px;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.card-header h2 {
    font-size: 20px;
    font-weight: 600;
}

.grades-table {
    width: 100%;
    border-collapse: collapse;
}

.grades-table thead {
    background: #f8f9fa;
}

.grades-table th {
    padding: 12px 16px;
    text-align: left;
    font-size: 13px;
    font-weight: 600;
    color: #202124;
    border-bottom: 2px solid #e0e0e0;
}

.grades-table td {
    padding: 16px;
    border-bottom: 1px solid #e0e0e0;
}

.student-info {
    display: flex;
    align-items: center;
    gap: 12px;
}

.student-avatar {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-weight: 600;
    font-size: 14px;
}

.student-name {
    font-weight: 500;
    color: #202124;
}

.grade-input {
    width: 80px;
    padding: 8px 10px;
    border: 1px solid #dadce0;
    border-radius: 4px;
    font-size: 14px;
}

.grade-input:focus {
    outline: none;
    border-color: #667eea;
    box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
}

.grade-select {
    width: 100px;
    padding: 8px 10px;
    border: 1px solid #dadce0;
    border-radius: 4px;
    font-size: 14px;
}

.remarks-input {
    width: 100%;
    padding: 8px 10px;
    border: 1px solid #dadce0;
    border-radius: 4px;
    font-size: 13px;
}

.form-actions {
    padding: 20px 24px;
    background: #f8f9fa;
    display: flex;
    justify-content: flex-end;
}

.btn-submit {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    border: none;
    padding: 12px 32px;
    border-radius: 8px;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    display: flex;
    align-items: center;
    gap: 8px;
    transition: all 0.2s;
}

.btn-submit:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 16px rgba(102, 126, 234, 0.3);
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
</style>

<div class="grades-container">
    <!-- Gradient Header Section -->
    <div class="page-header-section">
        <div class="page-header">
            <h1>Enter Exam Marks</h1>
            <p class="page-subtitle">Enter exam marks for students in your classes</p>
        </div>
    </div>
    
    <?php if ($message): ?>
    <div class="alert alert-<?php echo $message_type; ?>" style="margin: 0 24px 24px 24px;">
        <span class="material-icons"><?php echo $message_type === 'success' ? 'check_circle' : 'error'; ?></span>
        <span><?php echo htmlspecialchars($message); ?></span>
    </div>
    <?php endif; ?>
    
    <?php if (empty($teacher_classes)): ?>
    <div class="grades-card">
        <div class="empty-state">
            <span class="material-icons">school</span>
            <h3>No Classes Assigned</h3>
            <p>You don't have any classes assigned yet. Contact the administrator.</p>
        </div>
    </div>
    <?php else: ?>
    
    <div class="filters-card">
        <form method="GET">
            <div class="filters-grid">
                <div class="filter-group">
                    <label>Select Exam</label>
                    <select name="exam_id" class="filter-control" required onchange="this.form.submit()">
                        <option value="">Choose Exam</option>
                        <?php if (empty($exams)): ?>
                        <option value="" disabled>No exams available - Contact admin</option>
                        <?php else: ?>
                        <?php foreach ($exams as $exam): ?>
                        <option value="<?php echo $exam['id']; ?>" <?php echo $exam_filter == $exam['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($exam['exam_name'] . ' - ' . $exam['exam_type'] . ' - ' . $exam['grade_name'] . ' (' . $exam['academic_year'] . ' Term ' . $exam['term'] . ')'); ?>
                        </option>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </div>
                
                <div class="filter-group">
                    <label>Select Class</label>
                    <select name="class_id" class="filter-control" required>
                        <option value="">Choose Class</option>
                        <?php foreach ($teacher_classes as $class): ?>
                        <option value="<?php echo $class['id']; ?>" <?php echo $class_filter == $class['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($class['class_name']); ?>
                            <?php if ($class['class_teacher_id'] == $teacher['id']): ?>
                                (Class Teacher)
                            <?php endif; ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="filter-group" style="align-self: flex-end;">
                    <button type="submit" class="btn-filter">
                        <span class="material-icons">search</span>
                        Load Students
                    </button>
                </div>
            </div>
        </form>
    </div>
    
    <?php if (empty($students)): ?>
    <div class="grades-card">
        <div class="empty-state">
            <span class="material-icons">grade</span>
            <h3>No Students Found</h3>
            <p>Select exam and class to enter marks</p>
        </div>
    </div>
    <?php else: ?>
    <form method="POST">
        <input type="hidden" name="action" value="save_marks">
        <input type="hidden" name="exam_id" value="<?php echo $exam_filter; ?>">
        <input type="hidden" name="class_id" value="<?php echo $class_filter; ?>">
        
        <div class="grades-card">
            <div class="card-header">
                <h2>Enter Marks for All Subjects</h2>
                <span>Students: <?php echo count($students); ?> | Subjects: <?php echo count($subjects); ?></span>
            </div>
            
            <div style="overflow-x: auto;">
                <table class="grades-table">
                    <thead>
                        <tr>
                            <th style="position: sticky; left: 0; background: #f8f9fa; z-index: 10;">Adm. No.</th>
                            <th style="position: sticky; left: 100px; background: #f8f9fa; z-index: 10;">Student Name</th>
                            <?php foreach ($subjects as $subject): ?>
                            <th style="text-align: center;">
                                <?php echo htmlspecialchars($subject['subject_code']); ?><br>
                                <span style="font-size: 11px; font-weight: normal; color: #5f6368;">
                                    <?php echo htmlspecialchars($subject['subject_name']); ?>
                                </span>
                            </th>
                            <?php endforeach; ?>
                            <th style="text-align: center;">Total</th>
                            <th style="text-align: center;">Average</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($students as $student): 
                            $initials = strtoupper(substr($student['first_name'], 0, 1) . substr($student['last_name'], 0, 1));
                            $total = 0;
                            $count = 0;
                        ?>
                        <tr>
                            <td style="position: sticky; left: 0; background: white; font-weight: 500;">
                                <?php echo htmlspecialchars($student['admission_number']); ?>
                            </td>
                            <td style="position: sticky; left: 100px; background: white;">
                                <div class="student-info">
                                    <div class="student-avatar"><?php echo $initials; ?></div>
                                    <span class="student-name"><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></span>
                                </div>
                            </td>
                            <?php foreach ($subjects as $subject): 
                                $existing_mark = $student['marks'][$subject['id']]['marks'] ?? '';
                                if ($existing_mark !== '') {
                                    $total += $existing_mark;
                                    $count++;
                                }
                            ?>
                            <td style="text-align: center;">
                                <input type="number" 
                                       name="marks[<?php echo $student['id']; ?>][<?php echo $subject['id']; ?>]" 
                                       class="grade-input mark-input" 
                                       data-student="<?php echo $student['id']; ?>"
                                       min="0" 
                                       max="100" 
                                       step="0.5"
                                       value="<?php echo $existing_mark; ?>"
                                       placeholder="0"
                                       style="width: 70px; text-align: center;">
                            </td>
                            <?php endforeach; ?>
                            <td style="text-align: center; font-weight: 600; color: #667eea;" id="total-<?php echo $student['id']; ?>">
                                <?php echo $total > 0 ? number_format($total, 1) : '-'; ?>
                            </td>
                            <td style="text-align: center; font-weight: 600; color: #764ba2;" id="avg-<?php echo $student['id']; ?>">
                                <?php echo $count > 0 ? number_format($total / $count, 1) . '%' : '-'; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            
            <div class="form-actions">
                <div style="color: #5f6368; font-size: 13px;">
                    <span class="material-icons" style="font-size: 16px; vertical-align: middle;">info</span>
                    Grades: 90-100=EE1, 75-89=EE2, 58-74=ME1, 41-57=ME2, 31-40=AE1, 21-30=AE2, 11-20=BE1, 0-10=BE2
                </div>
                <button type="submit" class="btn-submit">
                    <span class="material-icons">save</span>
                    Save All Marks
                </button>
            </div>
        </div>
    </form>
    <?php endif; ?>
    <?php endif; ?>
</div>

<script>
// Auto-calculate totals and averages
document.addEventListener('DOMContentLoaded', function() {
    const inputs = document.querySelectorAll('.mark-input');
    
    inputs.forEach(input => {
        input.addEventListener('input', function() {
            const studentId = this.dataset.student;
            const studentInputs = document.querySelectorAll(`input[data-student="${studentId}"]`);
            
            let total = 0;
            let count = 0;
            
            studentInputs.forEach(inp => {
                const value = parseFloat(inp.value);
                if (!isNaN(value) && value > 0) {
                    total += value;
                    count++;
                }
            });
            
            const totalCell = document.getElementById(`total-${studentId}`);
            const avgCell = document.getElementById(`avg-${studentId}`);
            
            if (count > 0) {
                totalCell.textContent = total.toFixed(1);
                avgCell.textContent = (total / count).toFixed(1) + '%';
            } else {
                totalCell.textContent = '-';
                avgCell.textContent = '-';
            }
        });
    });
});
</script>

<?php include 'includes/teacher_bottom_nav.php'; ?>
