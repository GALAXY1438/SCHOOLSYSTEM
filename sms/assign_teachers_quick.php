<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$message = '';
$message_type = '';

// Handle assignment
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $teacher_id = $_POST['teacher_id'] ?? '';
    $class_id = $_POST['class_id'] ?? '';
    $subject_ids = $_POST['subject_ids'] ?? [];
    $academic_year = $_POST['academic_year'] ?? date('Y');
    
    if (empty($teacher_id) || empty($class_id) || empty($subject_ids)) {
        $message = "Please select teacher, class, and at least one subject";
        $message_type = "error";
    } else {
        try {
            $success_count = 0;
            foreach ($subject_ids as $subject_id) {
                $stmt = $db->prepare("
                    INSERT INTO teacher_subject_assignments (teacher_id, subject_id, class_id, academic_year, is_active)
                    VALUES (?, ?, ?, ?, TRUE)
                    ON DUPLICATE KEY UPDATE is_active = TRUE
                ");
                $stmt->execute([$teacher_id, $subject_id, $class_id, $academic_year]);
                $success_count++;
            }
            
            $message = "Successfully assigned $success_count subject(s) to teacher!";
            $message_type = "success";
        } catch (PDOException $e) {
            $message = "Error: " . $e->getMessage();
            $message_type = "error";
        }
    }
}

// Get all teachers
$teachers = $db->query("
    SELECT u.id, u.full_name, t.teacher_id
    FROM users u
    JOIN teachers t ON u.id = t.user_id
    WHERE u.role = 'teacher'
    ORDER BY u.full_name
")->fetchAll(PDO::FETCH_ASSOC);

// Get all classes
$classes = $db->query("SELECT * FROM classes ORDER BY grade_level, stream_name")->fetchAll(PDO::FETCH_ASSOC);

// Get all subjects
$subjects = $db->query("SELECT * FROM subjects WHERE parent_subject_id IS NULL ORDER BY subject_name")->fetchAll(PDO::FETCH_ASSOC);

// Get current assignments
$current_assignments = $db->query("
    SELECT tsa.*, u.full_name as teacher_name, c.class_name, s.subject_name
    FROM teacher_subject_assignments tsa
    JOIN users u ON tsa.teacher_id = u.id
    JOIN classes c ON tsa.class_id = c.id
    JOIN subjects s ON tsa.subject_id = s.id
    WHERE tsa.is_active = TRUE
    ORDER BY u.full_name, c.class_name, s.subject_name
")->fetchAll(PDO::FETCH_ASSOC);

$page_title = "Assign Teachers";
include 'includes/header.php';
?>

<style>
.assign-container {
    max-width: 1200px;
    margin: 0 auto;
    padding: 24px;
}

.assign-form {
    background: white;
    border-radius: 8px;
    padding: 24px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    margin-bottom: 24px;
}

.form-group {
    margin-bottom: 20px;
}

.form-group label {
    display: block;
    font-weight: 500;
    margin-bottom: 8px;
    color: #202124;
}

.form-control {
    width: 100%;
    padding: 12px;
    border: 1px solid #dadce0;
    border-radius: 4px;
    font-size: 14px;
    box-sizing: border-box;
}

.subject-checkboxes {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
    gap: 12px;
    padding: 12px;
    background: #f8f9fa;
    border-radius: 4px;
}

.checkbox-item {
    display: flex;
    align-items: center;
    gap: 8px;
}

.checkbox-item input {
    width: 18px;
    height: 18px;
}

.btn-primary {
    padding: 12px 24px;
    background: #1976d2;
    color: white;
    border: none;
    border-radius: 4px;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
}

.btn-primary:hover {
    background: #1565c0;
}

.assignments-table {
    background: white;
    border-radius: 8px;
    padding: 24px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

table {
    width: 100%;
    border-collapse: collapse;
}

th {
    background: #f5f5f5;
    padding: 12px;
    text-align: left;
    font-weight: 500;
    border-bottom: 2px solid #e0e0e0;
}

td {
    padding: 12px;
    border-bottom: 1px solid #e0e0e0;
}

.alert {
    padding: 12px 16px;
    margin-bottom: 20px;
    border-radius: 4px;
}

.alert-success {
    background: #d4edda;
    color: #155724;
}

.alert-error {
    background: #f8d7da;
    color: #721c24;
}
</style>

<div class="assign-container">
    <h2 style="margin-bottom: 24px;">Assign Teachers to Classes & Subjects</h2>
    
    <?php if ($message): ?>
    <div class="alert alert-<?php echo $message_type; ?>">
        <?php echo htmlspecialchars($message); ?>
    </div>
    <?php endif; ?>
    
    <div class="assign-form">
        <h3 style="margin-bottom: 20px;">Create New Assignment</h3>
        
        <form method="POST">
            <div class="form-group">
                <label>Select Teacher *</label>
                <select name="teacher_id" class="form-control" required>
                    <option value="">Choose a teacher</option>
                    <?php foreach ($teachers as $teacher): ?>
                    <option value="<?php echo $teacher['id']; ?>">
                        <?php echo htmlspecialchars($teacher['full_name']); ?> (<?php echo htmlspecialchars($teacher['teacher_id']); ?>)
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="form-group">
                <label>Select Class *</label>
                <select name="class_id" class="form-control" required>
                    <option value="">Choose a class</option>
                    <?php foreach ($classes as $class): ?>
                    <option value="<?php echo $class['id']; ?>">
                        <?php echo htmlspecialchars($class['class_name']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="form-group">
                <label>Select Subjects * (Choose one or more)</label>
                <div class="subject-checkboxes">
                    <?php foreach ($subjects as $subject): ?>
                    <div class="checkbox-item">
                        <input type="checkbox" name="subject_ids[]" value="<?php echo $subject['id']; ?>" id="subject_<?php echo $subject['id']; ?>">
                        <label for="subject_<?php echo $subject['id']; ?>" style="margin: 0; font-weight: normal;">
                            <?php echo htmlspecialchars($subject['subject_name']); ?>
                        </label>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            
            <div class="form-group">
                <label>Academic Year *</label>
                <input type="text" name="academic_year" class="form-control" value="<?php echo date('Y'); ?>" required>
            </div>
            
            <button type="submit" class="btn-primary">
                Assign Teacher
            </button>
        </form>
    </div>
    
    <div class="assignments-table">
        <h3 style="margin-bottom: 20px;">Current Assignments (<?php echo count($current_assignments); ?>)</h3>
        
        <?php if (empty($current_assignments)): ?>
        <p style="text-align: center; color: #5f6368; padding: 40px;">No teacher assignments yet</p>
        <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>Teacher</th>
                    <th>Class</th>
                    <th>Subject</th>
                    <th>Academic Year</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($current_assignments as $assignment): ?>
                <tr>
                    <td><?php echo htmlspecialchars($assignment['teacher_name']); ?></td>
                    <td><?php echo htmlspecialchars($assignment['class_name']); ?></td>
                    <td><?php echo htmlspecialchars($assignment['subject_name']); ?></td>
                    <td><?php echo htmlspecialchars($assignment['academic_year']); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
