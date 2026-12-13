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

// Handle form submissions
$message = '';
$message_type = '';
$current_tab = 'subjects'; // Default tab

// Get current tab from POST or GET parameters
if (isset($_POST['current_tab'])) {
    $current_tab = sanitize($_POST['current_tab']);
} elseif (isset($_GET['tab'])) {
    $current_tab = sanitize($_GET['tab']);
}

// Validate tab name
if (!in_array($current_tab, ['subjects', 'grade-subjects', 'teacher-assignments'])) {
    $current_tab = 'subjects';
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'add_subject':
                $subject_name = isset($_POST['subject_name']) ? sanitize($_POST['subject_name']) : '';
                $subject_code = isset($_POST['subject_code']) ? sanitize($_POST['subject_code']) : '';
                $description = isset($_POST['description']) ? sanitize($_POST['description']) : '';
                $is_core = isset($_POST['is_core']) ? 1 : 0;
                $parent_subject_id = isset($_POST['parent_subject_id']) && !empty($_POST['parent_subject_id']) ? (int)$_POST['parent_subject_id'] : null;
                $display_order = isset($_POST['display_order']) ? (int)$_POST['display_order'] : 0;
                $show_in_report_card = isset($_POST['show_in_report_card']) ? 1 : 1; // Default to true
                
                // Validation
                if (empty($subject_name) || empty($subject_code)) {
                    $message = "Please provide subject name and code.";
                    $message_type = 'error';
                    break;
                }
                
                try {
                    // Check if subject code already exists
                    $stmt = $db->prepare("SELECT COUNT(*) FROM subjects WHERE subject_code = ?");
                    $stmt->execute([$subject_code]);
                    if ($stmt->fetchColumn() > 0) {
                        $message = "Subject code already exists!";
                        $message_type = 'error';
                        break;
                    }
                    
                    $stmt = $db->prepare("INSERT INTO subjects (subject_name, subject_code, parent_subject_id, display_order, description, is_core, show_in_report_card) VALUES (?, ?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$subject_name, $subject_code, $parent_subject_id, $display_order, $description, $is_core, $show_in_report_card]);
                    
                    $component_text = $parent_subject_id ? " (component)" : "";
                    $message = "Subject '$subject_name'$component_text added successfully!";
                    $message_type = 'success';
                } catch (PDOException $e) {
                    $message = "Error adding subject: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
                
            case 'update_subject':
                $subject_id = isset($_POST['subject_id']) ? (int)$_POST['subject_id'] : 0;
                $subject_name = isset($_POST['subject_name']) ? sanitize($_POST['subject_name']) : '';
                $subject_code = isset($_POST['subject_code']) ? sanitize($_POST['subject_code']) : '';
                $description = isset($_POST['description']) ? sanitize($_POST['description']) : '';
                $is_core = isset($_POST['is_core']) ? 1 : 0;
                $parent_subject_id = isset($_POST['parent_subject_id']) && !empty($_POST['parent_subject_id']) ? (int)$_POST['parent_subject_id'] : null;
                $display_order = isset($_POST['display_order']) ? (int)$_POST['display_order'] : 0;
                $show_in_report_card = isset($_POST['show_in_report_card']) ? 1 : 1;
                
                // Validation
                if ($subject_id <= 0 || empty($subject_name) || empty($subject_code)) {
                    $message = "Please provide valid subject information.";
                    $message_type = 'error';
                    break;
                }
                
                try {
                    $stmt = $db->prepare("UPDATE subjects SET subject_name = ?, subject_code = ?, parent_subject_id = ?, display_order = ?, description = ?, is_core = ?, show_in_report_card = ? WHERE id = ?");
                    $stmt->execute([$subject_name, $subject_code, $parent_subject_id, $display_order, $description, $is_core, $show_in_report_card, $subject_id]);
                    
                    $message = "Subject updated successfully!";
                    $message_type = 'success';
                } catch (PDOException $e) {
                    $message = "Error updating subject: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
                
            case 'delete_subject':
                $subject_id = isset($_POST['subject_id']) ? (int)$_POST['subject_id'] : 0;
                
                if ($subject_id <= 0) {
                    $message = "Invalid subject ID provided.";
                    $message_type = 'error';
                    break;
                }
                
                try {
                    // Check if subject is assigned to any grades
                    $stmt = $db->prepare("SELECT COUNT(*) FROM grade_subjects WHERE subject_id = ?");
                    $stmt->execute([$subject_id]);
                    $grade_count = $stmt->fetchColumn();
                    
                    // Check if subject is assigned to any teachers
                    $stmt = $db->prepare("SELECT COUNT(*) FROM teacher_subject_assignments WHERE subject_id = ?");
                    $stmt->execute([$subject_id]);
                    $teacher_count = $stmt->fetchColumn();
                    
                    // Check if there are any exam results for this subject
                    $stmt = $db->prepare("SELECT COUNT(*) FROM student_exam_results WHERE subject_id = ?");
                    $stmt->execute([$subject_id]);
                    $exam_results_count = $stmt->fetchColumn();
                    
                    if ($exam_results_count > 0) {
                        $message = "Cannot delete subject. It has $exam_results_count exam results recorded. Please remove exam results first.";
                        $message_type = 'error';
                    } else {
                        // Begin transaction for safe deletion
                        $db->beginTransaction();
                        
                        // Remove grade assignments
                        if ($grade_count > 0) {
                            $stmt = $db->prepare("DELETE FROM grade_subjects WHERE subject_id = ?");
                            $stmt->execute([$subject_id]);
                        }
                        
                        // Remove teacher assignments
                        if ($teacher_count > 0) {
                            $stmt = $db->prepare("DELETE FROM teacher_subject_assignments WHERE subject_id = ?");
                            $stmt->execute([$subject_id]);
                        }
                        
                        // Remove exam subjects
                        $stmt = $db->prepare("DELETE FROM exam_subjects WHERE subject_id = ?");
                        $stmt->execute([$subject_id]);
                        
                        // Finally delete the subject
                        $stmt = $db->prepare("DELETE FROM subjects WHERE id = ?");
                        $stmt->execute([$subject_id]);
                        
                        $db->commit();
                        
                        $cleanup_message = "";
                        if ($grade_count > 0 || $teacher_count > 0) {
                            $cleanup_message = " (Removed $grade_count grade assignments and $teacher_count teacher assignments)";
                        }
                        
                        $message = "Subject deleted successfully!" . $cleanup_message;
                        $message_type = 'success';
                    }
                } catch (PDOException $e) {
                    $db->rollBack();
                    $message = "Error deleting subject: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
                
            case 'assign_grade_subjects':
                $grade_id = isset($_POST['grade_id']) ? (int)$_POST['grade_id'] : 0;
                $subject_ids = isset($_POST['subject_ids']) ? $_POST['subject_ids'] : [];
                
                if ($grade_id <= 0) {
                    $message = "Please select a grade.";
                    $message_type = 'error';
                    break;
                }
                
                try {
                    // Start transaction
                    $db->beginTransaction();
                    
                    // Remove existing assignments for this grade
                    $stmt = $db->prepare("DELETE FROM grade_subjects WHERE grade_id = ?");
                    $stmt->execute([$grade_id]);
                    
                    // Add new assignments
                    if (!empty($subject_ids)) {
                        $stmt = $db->prepare("INSERT INTO grade_subjects (grade_id, subject_id) VALUES (?, ?)");
                        foreach ($subject_ids as $subject_id) {
                            $stmt->execute([$grade_id, (int)$subject_id]);
                        }
                    }
                    
                    $db->commit();
                    
                    $message = "Grade subjects assigned successfully!";
                    $message_type = 'success';
                } catch (PDOException $e) {
                    $db->rollBack();
                    $message = "Error assigning subjects: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
                
            case 'delete_grade_subjects':
                $grade_id = isset($_POST['grade_id']) ? (int)$_POST['grade_id'] : 0;
                
                if ($grade_id <= 0) {
                    $message = "Invalid grade selected.";
                    $message_type = 'error';
                    break;
                }
                
                try {
                    // Delete all subject assignments for this grade
                    $stmt = $db->prepare("DELETE FROM grade_subjects WHERE grade_id = ?");
                    $stmt->execute([$grade_id]);
                    
                    $message = "All subject assignments for this grade have been deleted successfully!";
                    $message_type = 'success';
                } catch (PDOException $e) {
                    $message = "Error deleting assignments: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
                
            case 'assign_teacher_subject':
                $teacher_id = isset($_POST['teacher_id']) ? (int)$_POST['teacher_id'] : 0;
                $subject_id = isset($_POST['subject_id']) ? (int)$_POST['subject_id'] : 0;
                $class_id = isset($_POST['class_id']) ? (int)$_POST['class_id'] : 0;
                $academic_year = isset($_POST['academic_year']) ? sanitize($_POST['academic_year']) : date('Y');
                
                if ($teacher_id <= 0 || $subject_id <= 0 || $class_id <= 0) {
                    $message = "Please select teacher, subject, and class.";
                    $message_type = 'error';
                    break;
                }
                
                try {
                    $stmt = $db->prepare("INSERT INTO teacher_subject_assignments (teacher_id, subject_id, class_id, academic_year) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE is_active = TRUE");
                    $stmt->execute([$teacher_id, $subject_id, $class_id, $academic_year]);
                    
                    $message = "Teacher subject assignment created successfully!";
                    $message_type = 'success';
                } catch (PDOException $e) {
                    $message = "Error creating assignment: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
                
            case 'bulk_assign_teacher_subjects':
                $teacher_id = isset($_POST['teacher_id']) ? (int)$_POST['teacher_id'] : 0;
                $subject_ids = isset($_POST['subject_ids']) ? $_POST['subject_ids'] : [];
                $class_ids = isset($_POST['class_ids']) ? $_POST['class_ids'] : [];
                $academic_year = isset($_POST['academic_year']) ? sanitize($_POST['academic_year']) : date('Y');
                
                if ($teacher_id <= 0) {
                    $message = "Please select a teacher.";
                    $message_type = 'error';
                    break;
                }
                
                if (empty($subject_ids)) {
                    $message = "Please select at least one subject.";
                    $message_type = 'error';
                    break;
                }
                
                if (empty($class_ids)) {
                    $message = "Please select at least one class.";
                    $message_type = 'error';
                    break;
                }
                
                try {
                    $db->beginTransaction();
                    
                    $created_count = 0;
                    $duplicate_count = 0;
                    
                    $stmt = $db->prepare("INSERT INTO teacher_subject_assignments (teacher_id, subject_id, class_id, academic_year) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE is_active = TRUE");
                    
                    foreach ($subject_ids as $subject_id) {
                        foreach ($class_ids as $class_id) {
                            // Check if assignment already exists
                            $check_stmt = $db->prepare("SELECT COUNT(*) FROM teacher_subject_assignments WHERE teacher_id = ? AND subject_id = ? AND class_id = ? AND academic_year = ?");
                            $check_stmt->execute([$teacher_id, (int)$subject_id, (int)$class_id, $academic_year]);
                            
                            if ($check_stmt->fetchColumn() > 0) {
                                $duplicate_count++;
                            } else {
                                $stmt->execute([$teacher_id, (int)$subject_id, (int)$class_id, $academic_year]);
                                $created_count++;
                            }
                        }
                    }
                    
                    $db->commit();
                    
                    $message = "Bulk assignment completed! Created $created_count new assignments.";
                    if ($duplicate_count > 0) {
                        $message .= " ($duplicate_count assignments already existed)";
                    }
                    $message_type = 'success';
                    
                } catch (PDOException $e) {
                    $db->rollBack();
                    $message = "Error creating bulk assignments: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
                
            case 'delete_teacher_assignment':
                $assignment_id = isset($_POST['assignment_id']) ? (int)$_POST['assignment_id'] : 0;
                
                if ($assignment_id <= 0) {
                    $message = "Invalid assignment ID provided.";
                    $message_type = 'error';
                    break;
                }
                
                try {
                    $stmt = $db->prepare("DELETE FROM teacher_subject_assignments WHERE id = ?");
                    $stmt->execute([$assignment_id]);
                    
                    $message = "Teacher assignment deleted successfully!";
                    $message_type = 'success';
                } catch (PDOException $e) {
                    $message = "Error deleting assignment: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
        }
    }
}

// Redirect back to the same tab after form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST' && !empty($message)) {
    $redirect_url = $_SERVER['PHP_SELF'];
    if (!empty($current_tab)) {
        $redirect_url .= '?tab=' . urlencode($current_tab);
    }
    
    // Store message in session for display after redirect
    $_SESSION['temp_message'] = $message;
    $_SESSION['temp_message_type'] = $message_type;
    
    header("Location: $redirect_url");
    exit;
}

// Check for temporary message from redirect
if (isset($_SESSION['temp_message'])) {
    $message = $_SESSION['temp_message'];
    $message_type = $_SESSION['temp_message_type'];
    unset($_SESSION['temp_message']);
    unset($_SESSION['temp_message_type']);
}

// Get all subjects
try {
    $subjects_query = "SELECT s.*, 
                              ps.subject_name as parent_subject_name,
                              ps.subject_code as parent_subject_code,
                              COUNT(DISTINCT gs.grade_id) as assigned_grades,
                              COUNT(DISTINCT tsa.teacher_id) as assigned_teachers,
                              (SELECT COUNT(*) FROM subjects WHERE parent_subject_id = s.id) as component_count,
                              COALESCE(s.parent_subject_id, s.id) as sort_group,
                              CASE WHEN s.parent_subject_id IS NULL THEN 0 ELSE 1 END as is_component
                       FROM subjects s 
                       LEFT JOIN subjects ps ON s.parent_subject_id = ps.id
                       LEFT JOIN grade_subjects gs ON s.id = gs.subject_id
                       LEFT JOIN teacher_subject_assignments tsa ON s.id = tsa.subject_id AND tsa.is_active = TRUE
                       WHERE s.is_active = TRUE
                       GROUP BY s.id, ps.id
                       ORDER BY sort_group, is_component, s.display_order, s.subject_name";
    $subjects = $db->query($subjects_query)->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $subjects = [];
    if (empty($message)) {
        $message = "Error fetching subjects: " . $e->getMessage();
        $message_type = 'error';
    }
}

// Get all grades
try {
    $grades_query = "SELECT * FROM cbc_grades WHERE is_active = TRUE ORDER BY grade_number";
    $grades = $db->query($grades_query)->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $grades = [];
}

// Get all teachers
try {
    $teachers_query = "SELECT t.id, t.teacher_id, u.full_name 
                       FROM teachers t 
                       JOIN users u ON t.user_id = u.id 
                       WHERE u.status = 'active' 
                       ORDER BY u.full_name";
    $teachers = $db->query($teachers_query)->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $teachers = [];
}

// Get all classes
try {
    $classes_query = "SELECT id, class_name, grade_level, stream_name FROM classes ORDER BY grade_level, stream_name";
    $classes = $db->query($classes_query)->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $classes = [];
}

// Get grade subjects assignments
try {
    $grade_subjects_query = "SELECT gs.*, g.grade_name, s.subject_name, s.subject_code
                            FROM grade_subjects gs
                            JOIN cbc_grades g ON gs.grade_id = g.id
                            JOIN subjects s ON gs.subject_id = s.id
                            ORDER BY g.grade_number, s.subject_name";
    $grade_subjects = $db->query($grade_subjects_query)->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $grade_subjects = [];
}

// Get teacher assignments
try {
    $teacher_assignments_query = "SELECT tsa.*, 
                                         t.teacher_id, u.full_name as teacher_name,
                                         s.subject_name, s.subject_code,
                                         c.class_name
                                  FROM teacher_subject_assignments tsa
                                  JOIN teachers t ON tsa.teacher_id = t.id
                                  JOIN users u ON t.user_id = u.id
                                  JOIN subjects s ON tsa.subject_id = s.id
                                  JOIN classes c ON tsa.class_id = c.id
                                  WHERE tsa.is_active = TRUE
                                  ORDER BY u.full_name, s.subject_name, c.class_name";
    $teacher_assignments = $db->query($teacher_assignments_query)->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $teacher_assignments = [];
}

$page_title = "Subjects Management";
include 'includes/header.php';
?>
<style>
/* Page specific styles */
.tabs-container {
    background: #ffffff;
    border-radius: 12px;
    box-shadow: 0 4px 6px rgba(0,0,0,0.05);
    margin-bottom: 32px;
    border: 1px solid #e0e0e0;
    overflow: hidden;
}

.tabs-header {
    display: flex;
    border-bottom: 1px solid #e0e0e0;
}

.tab-button {
    padding: 16px 24px;
    background: none;
    border: none;
    cursor: pointer;
    font-size: 14px;
    font-weight: 500;
    color: #5f6368;
    border-bottom: 2px solid transparent;
    transition: all 0.2s;
}

.tab-button.active {
    color: #1976d2;
    border-bottom-color: #1976d2;
}

.tab-button:hover {
    background: #f8f9fa;
}

.tab-content {
    display: none;
    padding: 32px 24px;
    background: #fafafa;
}

.tab-content.active {
    display: block;
}

.subject-card {
    background: #ffffff;
    border-radius: 4px;
    padding: 20px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1), 0 1px 2px rgba(0,0,0,0.06);
    margin-bottom: 16px;
    transition: all 0.2s;
}

.subject-card:hover {
    box-shadow: 0 4px 8px rgba(0,0,0,0.15), 0 2px 4px rgba(0,0,0,0.1);
}

.subject-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 16px;
}

.subject-title {
    font-size: 18px;
    font-weight: 500;
    color: #202124;
    margin: 0;
}

.subject-badge {
    padding: 4px 12px;
    border-radius: 16px;
    font-size: 12px;
    font-weight: 500;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.subject-badge.core {
    background: #e8f5e9;
    color: #2e7d32;
}

.subject-badge.elective {
    background: #fff3e0;
    color: #f57c00;
}

.subject-info {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    gap: 16px;
    margin-bottom: 16px;
}

.info-item {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 14px;
    color: #5f6368;
}

.info-item .material-icons {
    font-size: 18px;
    color: #9aa0a6;
}

.subject-actions {
    display: flex;
    gap: 8px;
}

.btn-sm {
    padding: 6px 12px;
    font-size: 12px;
    border-radius: 4px;
    border: none;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 4px;
    text-decoration: none;
    transition: all 0.2s;
}

.btn-primary { background: #1976d2; color: white; }
.btn-primary:hover { background: #1565c0; }

.btn-danger { background: #d32f2f; color: white; }
.btn-danger:hover { background: #c62828; }

.btn-success { background: #388e3c; color: white; }
.btn-success:hover { background: #2e7d32; }

.modal {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0,0,0,0.5);
    z-index: 10000;
    align-items: center;
    justify-content: center;
}

.modal.show {
    display: flex;
}

.modal-content {
    background: white;
    border-radius: 8px;
    padding: 24px;
    max-width: 600px;
    width: 90%;
    max-height: 90vh;
    overflow-y: auto;
}
.modal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
    padding-bottom: 16px;
    border-bottom: 1px solid #e0e0e0;
}

.modal-title {
    font-size: 18px;
    font-weight: 500;
    color: #202124;
    margin: 0;
}

.close-btn {
    background: none;
    border: none;
    cursor: pointer;
    padding: 4px;
    color: #5f6368;
    border-radius: 50%;
    transition: background 0.2s;
}

.close-btn:hover {
    background: #f5f5f5;
}

.form-group {
    margin-bottom: 16px;
}

.form-group label {
    display: block;
    font-size: 14px;
    font-weight: 500;
    color: #202124;
    margin-bottom: 8px;
}

.form-control {
    width: 100%;
    padding: 12px;
    border: 1px solid #dadce0;
    border-radius: 4px;
    font-size: 14px;
    font-family: 'Roboto', sans-serif;
    transition: border-color 0.2s;
    box-sizing: border-box;
}

.form-control:focus {
    outline: none;
    border-color: #1976d2;
    box-shadow: 0 0 0 2px rgba(25, 118, 210, 0.2);
}

.form-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 16px;
}

.form-actions {
    display: flex;
    justify-content: flex-end;
    gap: 12px;
    margin-top: 24px;
}

.material-alert {
    display: flex;
    align-items: center;
    padding: 12px 16px;
    border-radius: 4px;
    margin-bottom: 20px;
    font-size: 14px;
}

.material-alert.success {
    background: #e8f5e9;
    color: #2e7d32;
    border-left: 4px solid #4caf50;
}

.material-alert.error {
    background: #ffebee;
    color: #c62828;
    border-left: 4px solid #f44336;
}

.material-alert .material-icons {
    margin-right: 12px;
    font-size: 20px;
}

.empty-state {
    text-align: center;
    padding: 60px 20px;
    color: #5f6368;
}

.empty-state .material-icons {
    font-size: 64px;
    color: #e0e0e0;
    margin-bottom: 16px;
}

.material-btn {
    padding: 8px 16px;
    border: none;
    border-radius: 4px;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.2s;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    text-decoration: none;
    font-family: 'Roboto', sans-serif;
}

.material-btn:hover {
    box-shadow: 0 2px 4px rgba(0,0,0,0.2);
}

.material-btn.outlined {
    background: transparent;
    color: #1976d2;
    border: 1px solid #dadce0;
}

.material-btn.outlined:hover {
    background: #f8f9fa;
    border-color: #1976d2;
}

.checkbox-group {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 12px;
    max-height: 300px;
    overflow-y: auto;
    border: 1px solid #dadce0;
    border-radius: 4px;
    padding: 16px;
}

.checkbox-item {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 8px;
    border-radius: 4px;
    transition: background 0.2s;
}

.checkbox-item:hover {
    background: #f5f5f5;
}

.checkbox-item input[type="checkbox"] {
    margin: 0;
}

.assignment-card {
    background: #ffffff;
    border-radius: 4px;
    padding: 16px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1), 0 1px 2px rgba(0,0,0,0.06);
    margin-bottom: 12px;
}

.assignment-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 12px;
}

.assignment-title {
    font-size: 16px;
    font-weight: 500;
    color: #202124;
    margin: 0;
}

.assignment-info {
    display: flex;
    gap: 16px;
    font-size: 14px;
    color: #5f6368;
}

/* Mobile Responsive */
@media (max-width: 768px) {
    .tabs-header {
        flex-direction: column;
    }
    
    .tab-button {
        text-align: left;
        border-bottom: 1px solid #e0e0e0;
        border-right: none;
    }
    
    .tab-button.active {
        border-bottom-color: #e0e0e0;
        border-left: 3px solid #1976d2;
    }
    
    .subject-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 12px;
    }
    
    .subject-info {
        grid-template-columns: 1fr;
        gap: 8px;
    }
    
    .subject-actions {
        width: 100%;
        justify-content: flex-start;
    }
    
    .modal-content {
        margin: 16px;
        width: calc(100% - 32px);
    }
    
    .form-row {
        grid-template-columns: 1fr;
    }
    
    .checkbox-group {
        grid-template-columns: 1fr;
    }
}

/* Material UI Table Styles */
.table-container {
    background: white;
    border-radius: 12px;
    box-shadow: 0 4px 6px rgba(0,0,0,0.05);
    overflow: hidden;
    border: 1px solid #e0e0e0;
}

.material-table {
    width: 100%;
    border-collapse: collapse;
    background: white;
}

.material-table thead {
    background: #f8f9fa;
}

.material-table th {
    padding: 16px;
    text-align: left;
    font-weight: 500;
    font-size: 14px;
    color: #202124;
    border-bottom: 1px solid #e0e0e0;
}

.material-table td {
    padding: 16px;
    border-bottom: 1px solid #f0f0f0;
    font-size: 14px;
    color: #202124;
    vertical-align: middle;
}

.material-table tbody tr:hover {
    background: #f8f9fa;
}

.material-table tbody tr:last-child td {
    border-bottom: none;
}

.table-actions {
    display: flex;
    gap: 8px;
    align-items: center;
}

.btn-sm {
    padding: 8px;
    border: none;
    border-radius: 4px;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    transition: all 0.2s;
    min-width: 36px;
    height: 36px;
}

.btn-sm .material-icons {
    font-size: 18px;
}

.btn-primary {
    background: #1976d2;
    color: white;
}

.btn-primary:hover {
    background: #1565c0;
}

.btn-danger {
    background: #d32f2f;
    color: white;
}

.btn-danger:hover {
    background: #c62828;
}

.subject-code-badge {
    background: #e3f2fd;
    color: #1976d2;
    padding: 4px 8px;
    border-radius: 12px;
    font-size: 12px;
    font-weight: 500;
    text-transform: uppercase;
}

.subject-type-badge {
    padding: 4px 8px;
    border-radius: 12px;
    font-size: 12px;
    font-weight: 500;
    text-transform: uppercase;
}

.subject-type-badge.core {
    background: #e8f5e8;
    color: #2e7d32;
}

/* Enhanced styles for multiple teacher assignments */
.teacher-assignment-row {
    border-left: 3px solid transparent;
    transition: all 0.3s ease;
    background: white;
}

.teacher-assignment-row:hover {
    border-left-color: #1976d2;
    background: #f8f9fa;
    transform: translateX(2px);
    box-shadow: 0 2px 8px rgba(25, 118, 210, 0.1);
}

.teacher-assignment-row.first-assignment {
    border-left-color: #1976d2;
    background: #fafafa;
}

.assignment-count-badge {
    background: linear-gradient(135deg, #1976d2, #1565c0);
    color: white;
    padding: 6px 12px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 600;
    text-align: center;
    box-shadow: 0 3px 6px rgba(25, 118, 210, 0.3);
    border: 2px solid white;
    display: inline-block;
    min-width: 80px;
}

.teacher-summary-card {
    border: 1px solid #e0e0e0;
    border-radius: 12px;
    padding: 20px;
    background: white;
    transition: all 0.3s ease;
    position: relative;
    overflow: hidden;
}

.teacher-summary-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 4px;
    background: linear-gradient(90deg, #1976d2, #42a5f5);
}

.teacher-summary-card:hover {
    box-shadow: 0 8px 25px rgba(0,0,0,0.1);
    border-color: #1976d2;
    transform: translateY(-2px);
}

.teacher-summary-card.multiple-assignments::before {
    background: linear-gradient(90deg, #ff9800, #ffb74d);
}

.teacher-summary-card.multiple-assignments:hover {
    border-color: #ff9800;
}

.assignment-item {
    background: linear-gradient(135deg, #f8f9fa, #ffffff);
    border-radius: 8px;
    padding: 16px;
    border-left: 4px solid #1976d2;
    transition: all 0.3s ease;
    margin-bottom: 12px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.05);
}

.assignment-item:hover {
    background: linear-gradient(135deg, #e3f2fd, #f8f9fa);
    transform: translateX(4px);
    box-shadow: 0 4px 12px rgba(25, 118, 210, 0.15);
    border-left-color: #1565c0;
}

.assignment-item:last-child {
    margin-bottom: 0;
}

.multiple-assignments-indicator {
    position: relative;
    display: inline-flex;
    align-items: center;
    gap: 4px;
}

.multiple-assignments-indicator .material-icons {
    color: #ff9800;
    animation: pulse 2s infinite;
}

@keyframes pulse {
    0% { transform: scale(1); }
    50% { transform: scale(1.1); }
    100% { transform: scale(1); }
}

/* Enhanced Statistics Cards */
.stats-card {
    background: white;
    border-radius: 12px;
    padding: 20px;
    text-align: center;
    position: relative;
    overflow: hidden;
    transition: all 0.3s ease;
    border: 1px solid #e0e0e0;
}

.stats-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 4px;
}

.stats-card.primary::before {
    background: linear-gradient(90deg, #1976d2, #42a5f5);
}

.stats-card.success::before {
    background: linear-gradient(90deg, #2e7d32, #66bb6a);
}

.stats-card.warning::before {
    background: linear-gradient(90deg, #f57c00, #ffb74d);
}

.stats-card.info::before {
    background: linear-gradient(90deg, #c2185b, #f06292);
}

.stats-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 8px 25px rgba(0,0,0,0.1);
}

.stats-number {
    font-size: 32px;
    font-weight: 700;
    margin-bottom: 8px;
    background: linear-gradient(135deg, #1976d2, #42a5f5);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
}

.stats-card.success .stats-number {
    background: linear-gradient(135deg, #2e7d32, #66bb6a);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
}

.stats-card.warning .stats-number {
    background: linear-gradient(135deg, #f57c00, #ffb74d);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
}

.stats-card.info .stats-number {
    background: linear-gradient(135deg, #c2185b, #f06292);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
}

.stats-label {
    font-size: 14px;
    font-weight: 500;
    color: #5f6368;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

/* Enhanced Table Styles */
.material-table {
    width: 100%;
    border-collapse: collapse;
    background: white;
    border-radius: 12px;
    overflow: hidden;
    box-shadow: 0 4px 6px rgba(0,0,0,0.05);
}

.material-table thead {
    background: linear-gradient(135deg, #1976d2, #1565c0);
    color: white;
}

.material-table th {
    padding: 20px 16px;
    text-align: left;
    font-weight: 600;
    font-size: 14px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    border: none;
}

.material-table td {
    padding: 20px 16px;
    border-bottom: 1px solid #f0f0f0;
    font-size: 14px;
    color: #202124;
    vertical-align: middle;
}

.material-table tbody tr {
    transition: all 0.2s ease;
}

.material-table tbody tr:hover {
    background: #f8f9fa;
}

.material-table tbody tr:last-child td {
    border-bottom: none;
}

/* Enhanced Action Buttons */
.table-actions {
    display: flex;
    gap: 8px;
    align-items: center;
}

.btn-sm {
    padding: 10px;
    border: none;
    border-radius: 8px;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    transition: all 0.3s ease;
    min-width: 40px;
    height: 40px;
    position: relative;
    overflow: hidden;
}

.btn-sm::before {
    content: '';
    position: absolute;
    top: 50%;
    left: 50%;
    width: 0;
    height: 0;
    border-radius: 50%;
    background: rgba(255,255,255,0.3);
    transition: all 0.3s ease;
    transform: translate(-50%, -50%);
}

.btn-sm:hover::before {
    width: 100px;
    height: 100px;
}

.btn-sm .material-icons {
    font-size: 18px;
    position: relative;
    z-index: 1;
}

.btn-primary {
    background: linear-gradient(135deg, #1976d2, #1565c0);
    color: white;
    box-shadow: 0 3px 6px rgba(25, 118, 210, 0.3);
}

.btn-primary:hover {
    background: linear-gradient(135deg, #1565c0, #0d47a1);
    transform: translateY(-2px);
    box-shadow: 0 6px 12px rgba(25, 118, 210, 0.4);
}

.btn-success {
    background: linear-gradient(135deg, #2e7d32, #388e3c);
    color: white;
    box-shadow: 0 3px 6px rgba(46, 125, 50, 0.3);
}

.btn-success:hover {
    background: linear-gradient(135deg, #1b5e20, #2e7d32);
    transform: translateY(-2px);
    box-shadow: 0 6px 12px rgba(46, 125, 50, 0.4);
}

.btn-danger {
    background: linear-gradient(135deg, #d32f2f, #c62828);
    color: white;
    box-shadow: 0 3px 6px rgba(211, 47, 47, 0.3);
}

.btn-danger:hover {
    background: linear-gradient(135deg, #c62828, #b71c1c);
    transform: translateY(-2px);
    box-shadow: 0 6px 12px rgba(211, 47, 47, 0.4);
}

/* Enhanced Subject and Class Badges */
.subject-code-badge {
    background: linear-gradient(135deg, #e3f2fd, #bbdefb);
    color: #1976d2;
    padding: 6px 12px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    border: 1px solid #90caf9;
    display: inline-block;
}

.subject-type-badge {
    padding: 6px 12px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    display: inline-block;
}

.subject-type-badge.core {
    background: linear-gradient(135deg, #e8f5e8, #c8e6c9);
    color: #2e7d32;
    border: 1px solid #a5d6a7;
}

.subject-type-badge.elective {
    background: linear-gradient(135deg, #fff3e0, #ffe0b2);
    color: #f57c00;
    border: 1px solid #ffcc02;
}

/* Enhanced Assignment Header */
.assignment-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 16px;
    padding-bottom: 12px;
    border-bottom: 2px solid #f0f0f0;
}

.assignment-header h5 {
    margin: 0;
    font-size: 18px;
    font-weight: 600;
    color: #202124;
    display: flex;
    align-items: center;
    gap: 8px;
}

/* Enhanced Tab Header */
.tabs-header {
    display: flex;
    border-bottom: 2px solid #e0e0e0;
    background: white;
    border-radius: 12px 12px 0 0;
    overflow: hidden;
}

.tab-button {
    padding: 20px 28px;
    background: none;
    border: none;
    cursor: pointer;
    font-size: 14px;
    font-weight: 600;
    color: #5f6368;
    border-bottom: 3px solid transparent;
    transition: all 0.3s ease;
    display: flex;
    align-items: center;
    gap: 8px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    position: relative;
}

.tab-button::before {
    content: '';
    position: absolute;
    bottom: 0;
    left: 0;
    right: 0;
    height: 0;
    background: linear-gradient(90deg, #1976d2, #42a5f5);
    transition: height 0.3s ease;
}

.tab-button.active {
    color: #1976d2;
    background: #f8f9fa;
}

.tab-button.active::before {
    height: 3px;
}

.tab-button:hover {
    background: #f8f9fa;
    color: #1976d2;
}

/* Page Header Enhancement */
.page-header {
    background: linear-gradient(135deg, #1976d2, #1565c0);
    color: white;
    padding: 32px 24px;
    border-radius: 12px;
    margin-bottom: 32px;
    box-shadow: 0 4px 12px rgba(25, 118, 210, 0.3);
}

.page-header h2 {
    font-size: 28px;
    font-weight: 700;
    margin: 0 0 8px 0;
    text-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

.page-header p {
    font-size: 16px;
    margin: 0;
    opacity: 0.9;
}

/* Responsive improvements */
@media (max-width: 768px) {
    .teacher-summary-card {
        margin-bottom: 16px;
    }
    
    .assignment-item {
        margin-bottom: 12px;
        padding: 12px;
    }
    
    .stats-card {
        margin-bottom: 16px;
    }
    
    .stats-number {
        font-size: 24px;
    }
    
    .tab-button {
        padding: 16px 20px;
        font-size: 12px;
    }
    
    .material-table th,
    .material-table td {
        padding: 12px 8px;
        font-size: 13px;
    }
}

/* ===== Compact mono overrides ===== */
.subj-head { display: flex; justify-content: space-between; align-items: flex-end; gap: 12px; flex-wrap: wrap; margin-bottom: 12px; }
.subj-head h2 { margin: 0 0 3px; font-size: 20px; font-weight: 600; color: var(--mono-text); }
.subj-head p { margin: 0; font-size: 12.5px; color: var(--mono-muted); }
.subj-stats { display: flex; gap: 8px; }
.subj-stat { min-width: 86px; padding: 6px 10px; text-align: center; background: var(--mono-surface); border: 1px solid var(--mono-border); border-radius: 8px; }
.subj-stat b { display: block; font-size: 18px; font-weight: 600; line-height: 1.2; color: var(--mono-text); }
.subj-stat span { font-size: 10.5px; font-weight: 600; letter-spacing: .5px; text-transform: uppercase; color: var(--mono-muted); }

.tabs-container { background: var(--mono-surface); border: 1px solid var(--mono-border); border-radius: 10px; box-shadow: none; margin-bottom: 12px; }
.tabs-header { display: flex; flex-direction: row; flex-wrap: wrap; gap: 2px; padding: 6px; background: var(--mono-surface-2); border-bottom: 1px solid var(--mono-border); overflow-x: auto; }
.tab-button { display: inline-flex; align-items: center; gap: 6px; height: 30px; padding: 0 12px; border: none; border-radius: 6px; background: transparent; font-family: inherit; font-size: 12px; font-weight: 500; color: var(--mono-text-2); white-space: nowrap; }
.tab-button .material-icons { font-size: 15px; margin-right: 0 !important; }
.tab-button:hover { background: var(--mono-hover); color: var(--mono-text); }
.tab-button.active { background: var(--mono-solid); color: var(--mono-on-solid); border: none; }
.tab-content { padding: 14px; background: var(--mono-surface); }
.tab-content h3 { font-size: 13px !important; font-weight: 600 !important; color: var(--mono-text) !important; }
.tab-content h4 { font-size: 13px !important; font-weight: 600 !important; color: var(--mono-text) !important; }
.tab-content > div[style*="justify-content: space-between"] { margin-bottom: 12px !important; }
.tab-content > div[style*="background: white"] { background: var(--mono-surface) !important; border: 1px solid var(--mono-border) !important; box-shadow: none !important; border-radius: 8px !important; padding: 12px !important; margin-bottom: 12px !important; }
.tab-content [style*="color: #5f6368"] { color: var(--mono-muted) !important; }
.tab-content [style*="color: #202124"] { color: var(--mono-text) !important; }
.tab-content [style*="color: #1976d2"] { color: var(--mono-text-2) !important; }

body .material-btn { height: 30px; padding: 0 12px; background: transparent !important; color: var(--mono-text) !important; border: 1px solid var(--mono-border-strong) !important; border-radius: 6px; box-shadow: none !important; font-family: inherit; font-size: 12px; font-weight: 500; text-transform: none; }
body .material-btn:hover { background: var(--mono-hover) !important; color: var(--mono-text) !important; }
body .material-btn .material-icons { font-size: 16px; }
body .material-btn.primary { background: var(--mono-solid) !important; color: var(--mono-on-solid) !important; border-color: var(--mono-solid) !important; }
body .material-btn.outlined { background: transparent !important; color: var(--mono-text) !important; border-color: var(--mono-border-strong) !important; }

.table-container { border: 1px solid var(--mono-border); border-radius: 8px; overflow: auto; }
.material-table { font-size: 12.5px; }
.material-table th { padding: 9px 12px !important; font-size: 10.5px !important; font-weight: 600 !important; letter-spacing: .6px; text-transform: uppercase; color: var(--mono-muted) !important; background: var(--mono-surface-2) !important; border-bottom: 1px solid var(--mono-border) !important; white-space: nowrap; }
.material-table td { padding: 8px 12px !important; font-size: 12.5px !important; border-bottom: 1px solid var(--mono-border) !important; }
.material-table tbody tr:hover { background: var(--mono-hover) !important; transform: none !important; box-shadow: none !important; }
.material-table tr[style] { background: transparent !important; }
.material-table td span[style*="color"], .material-table td div[style*="color"] { color: var(--mono-text-2) !important; }
.material-table .material-icons { color: var(--mono-muted) !important; }

.btn-sm { width: 28px; height: 28px; padding: 0 !important; border-radius: 6px; background: transparent !important; color: var(--mono-text) !important; border: 1px solid var(--mono-border) !important; box-shadow: none !important; }
.btn-sm:hover { background: var(--mono-hover) !important; border-color: var(--mono-border-strong) !important; }
.btn-sm::before { display: none !important; }
.btn-sm .material-icons { font-size: 16px; color: var(--mono-text) !important; }

body .subject-code-badge { display: inline-block; padding: 1px 8px; background: var(--mono-surface-2) !important; color: var(--mono-text-2) !important; border: 1px solid var(--mono-border) !important; border-radius: 999px; font-family: Consolas, monospace; font-size: 10.5px; font-weight: 600; letter-spacing: .4px; }
body .subject-type-badge { display: inline-block; padding: 1px 8px; background: transparent !important; border: 1px solid var(--mono-border-strong) !important; color: var(--mono-text) !important; border-radius: 999px; font-size: 10px; font-weight: 600; letter-spacing: .4px; text-transform: uppercase; }
body .subject-type-badge.core { background: transparent !important; color: var(--mono-text) !important; border-color: var(--mono-border-strong) !important; }
body .subject-type-badge.elective { background: transparent !important; color: var(--mono-muted) !important; border-color: var(--mono-border) !important; }
body .teacher-assignment-row { background: transparent !important; }

.assignment-card { background: var(--mono-surface); border: 1px solid var(--mono-border); border-left: 1px solid var(--mono-border); border-radius: 8px; box-shadow: none; padding: 12px; margin-bottom: 10px; }
.assignment-card:hover { transform: none; box-shadow: none; }
.assignment-header { padding-bottom: 8px; margin-bottom: 8px; border-bottom: 1px solid var(--mono-border); }
.assignment-title { font-size: 13px; font-weight: 600; color: var(--mono-text); }
.assignment-card [style*="e8f5e9"] { background: var(--mono-surface-2) !important; color: var(--mono-text-2) !important; }

.stats-card { background: var(--mono-surface) !important; border: 1px solid var(--mono-border); border-radius: 8px; box-shadow: none !important; padding: 12px; }
.stats-card::before { display: none !important; }
.stats-card:hover { transform: none; box-shadow: none !important; }
.stats-number { font-size: 20px !important; color: var(--mono-text) !important; }
.stats-label { font-size: 10.5px !important; font-weight: 600; letter-spacing: .5px; text-transform: uppercase; color: var(--mono-muted) !important; }

.teacher-summary-card { background: var(--mono-surface); border: 1px solid var(--mono-border); border-radius: 8px; box-shadow: none; }
.teacher-summary-card::before { display: none !important; }
.teacher-summary-card:hover { transform: none; box-shadow: none; }
.assignment-item { background: var(--mono-surface-2) !important; border: 1px solid var(--mono-border) !important; border-radius: 6px; padding: 8px 10px !important; }
.assignment-count-badge { background: transparent; border: 1px solid var(--mono-border); color: var(--mono-muted); }

.empty-state { padding: 48px 20px; color: var(--mono-muted); border: 1px dashed var(--mono-border-strong); border-radius: 10px; }
.empty-state .material-icons { font-size: 34px; color: var(--mono-muted) !important; }
.empty-state h3 { font-size: 14px !important; }
.empty-state p { font-size: 12px; }

.material-alert { padding: 9px 12px; margin-bottom: 12px; font-size: 12.5px; background: var(--mono-surface) !important; color: var(--mono-text) !important; border: 1px solid var(--mono-border-strong) !important; border-left-width: 3px; border-radius: 8px; box-shadow: none; }
.material-alert.success, .material-alert.error { background: var(--mono-surface) !important; color: var(--mono-text) !important; }
.material-alert .material-icons { color: var(--mono-text) !important; }

.modal { background: rgba(0, 0, 0, .45); backdrop-filter: none; padding: 16px; }
.modal-content { padding: 14px; border-radius: 10px; border: 1px solid var(--mono-border); background: var(--mono-surface); box-shadow: var(--mono-shadow); }
.modal-header { margin: 0 0 12px; padding: 0 0 10px; border-bottom: 1px solid var(--mono-border); }
.modal-title { font-size: 14px; font-weight: 600; color: var(--mono-text); }
.close-btn { width: 28px; height: 28px; border-radius: 6px; color: var(--mono-text-2); }
.close-btn:hover { background: var(--mono-hover); }
.form-group { margin-bottom: 10px; }
.form-group label { margin-bottom: 5px; font-size: 10.5px; font-weight: 600; letter-spacing: .5px; text-transform: uppercase; color: var(--mono-muted); }
.form-control { height: 34px; padding: 0 10px; font-size: 12.5px; background: var(--mono-surface-2) !important; border: 1px solid var(--mono-border) !important; border-radius: 6px; }
textarea.form-control { height: auto; padding: 8px 10px; }
.form-actions { margin-top: 14px; padding-top: 10px; border-top: 1px solid var(--mono-border); }
</style>
<?php if ($message): ?>
<div class="material-alert <?php echo $message_type; ?>">
    <span class="material-icons"><?php echo $message_type == 'success' ? 'check_circle' : 'error'; ?></span>
    <span><?php echo htmlspecialchars($message); ?></span>
</div>
<?php endif; ?>

<div class="subj-head">
    <div>
        <h2>Subjects</h2>
        <p>Manage subjects, grade assignments and teacher assignments.</p>
    </div>
    <div class="subj-stats">
        <div class="subj-stat"><b><?php echo count($subjects); ?></b><span>Subjects</span></div>
        <div class="subj-stat"><b><?php echo count($teachers); ?></b><span>Teachers</span></div>
    </div>
</div>

<!-- Tabs Container -->
<div class="tabs-container">
    <div class="tabs-header">
        <button class="tab-button active" onclick="switchTab('subjects')">
            <span class="material-icons" style="margin-right: 8px;">subject</span>
            All Subjects
        </button>
        <button class="tab-button" onclick="switchTab('grade-subjects')">
            <span class="material-icons" style="margin-right: 8px;">school</span>
            Grade Subjects
        </button>
        <button class="tab-button" onclick="switchTab('teacher-assignments')">
            <span class="material-icons" style="margin-right: 8px;">assignment_ind</span>
            Teacher Assignments
        </button>
    </div>
    
    <!-- Subjects Tab -->
    <div id="subjects-tab" class="tab-content active">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
            <h3 style="margin: 0; font-size: 18px; font-weight: 500;">All Subjects (<?php echo count($subjects); ?>)</h3>
            <div style="display: flex; gap: 8px;">
                <button onclick="printSubjects()" class="material-btn">
                    <span class="material-icons">print</span>
                    <span>Print PDF</span>
                </button>
                <button onclick="exportSubjects()" class="material-btn">
                    <span class="material-icons">download</span>
                    <span>Export to Excel</span>
                </button>
                <button onclick="openAddSubjectModal()" class="material-btn primary">
                    <span class="material-icons">add</span>
                    <span>Add Subject</span>
                </button>
            </div>
        </div>
        
        <?php if (empty($subjects)): ?>
        <div class="empty-state">
            <span class="material-icons">subject</span>
            <h3 style="margin: 0 0 8px 0; font-size: 18px; font-weight: 500;">No Subjects Found</h3>
            <p style="margin: 0 0 20px 0;">Start by adding your first subject to the system.</p>
            <button onclick="openAddSubjectModal()" class="material-btn primary">
                <span class="material-icons">add</span>
                <span>Add First Subject</span>
            </button>
        </div>
        <?php else: ?>
        <div class="table-container">
            <table class="material-table">
                <thead>
                    <tr>
                        <th style="width: 25%;">Subject Name</th>
                        <th style="width: 15%;">Subject Code</th>
                        <th style="width: 10%;">Type</th>
                        <th style="width: 25%;">Description</th>
                        <th style="width: 8%;">Components</th>
                        <th style="width: 8%;">Grades</th>
                        <th style="width: 8%;">Teachers</th>
                        <th style="width: 15%;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($subjects as $subject): ?>
                    <tr style="<?php echo $subject['parent_subject_id'] ? 'background: #f8f9fa;' : ''; ?>">
                        <td>
                            <?php if ($subject['parent_subject_id']): ?>
                                <div style="display: flex; align-items: center; gap: 8px; padding-left: 24px;">
                                    <span class="material-icons" style="font-size: 16px; color: #9aa0a6;">subdirectory_arrow_right</span>
                                    <strong><?php echo htmlspecialchars($subject['subject_name']); ?></strong>
                                </div>
                                <div style="padding-left: 48px; font-size: 11px; color: #5f6368;">
                                    Component of: <?php echo htmlspecialchars($subject['parent_subject_name']); ?>
                                </div>
                            <?php else: ?>
                                <strong><?php echo htmlspecialchars($subject['subject_name']); ?></strong>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="subject-code-badge">
                                <?php echo htmlspecialchars($subject['subject_code']); ?>
                            </span>
                        </td>
                        <td>
                            <span class="subject-type-badge <?php echo $subject['is_core'] ? 'core' : 'elective'; ?>">
                                <?php echo $subject['is_core'] ? 'Core' : 'Elective'; ?>
                            </span>
                        </td>
                        <td>
                            <span style="color: #5f6368; font-size: 13px;">
                                <?php echo $subject['description'] ? htmlspecialchars($subject['description']) : 'No description'; ?>
                            </span>
                        </td>
                        <td>
                            <?php if ($subject['component_count'] > 0): ?>
                                <div style="display: flex; align-items: center; gap: 4px;">
                                    <span class="material-icons" style="font-size: 16px; color: #1976d2;">account_tree</span>
                                    <span style="font-weight: 500; color: #1976d2;"><?php echo $subject['component_count']; ?></span>
                                </div>
                            <?php else: ?>
                                <span style="color: #9aa0a6;">-</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div style="display: flex; align-items: center; gap: 4px;">
                                <span class="material-icons" style="font-size: 16px; color: #5f6368;">school</span>
                                <span><?php echo $subject['assigned_grades']; ?></span>
                            </div>
                        </td>
                        <td>
                            <div style="display: flex; align-items: center; gap: 4px;">
                                <span class="material-icons" style="font-size: 16px; color: #5f6368;">person</span>
                                <span><?php echo $subject['assigned_teachers']; ?></span>
                            </div>
                        </td>
                        <td>
                            <div class="table-actions">
                                <button onclick="editSubject(<?php echo $subject['id']; ?>)" class="btn-sm btn-primary" title="Edit Subject">
                                    <span class="material-icons">edit</span>
                                </button>
                                <button onclick="deleteSubject(<?php echo $subject['id']; ?>, '<?php echo htmlspecialchars($subject['subject_name']); ?>')" class="btn-sm btn-danger" title="Delete Subject">
                                    <span class="material-icons">delete</span>
                                </button>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
    
    <!-- Grade Subjects Tab -->
    <div id="grade-subjects-tab" class="tab-content">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
            <h3 style="margin: 0; font-size: 18px; font-weight: 500;">Grade Subject Assignments</h3>
            <button onclick="openAssignGradeSubjectsModal()" class="material-btn primary">
                <span class="material-icons">add</span>
                <span>Assign Subjects to Grade</span>
            </button>
        </div>
        
        <?php if (empty($grade_subjects)): ?>
        <div class="empty-state">
            <span class="material-icons">school</span>
            <h3 style="margin: 0 0 8px 0; font-size: 18px; font-weight: 500;">No Grade Assignments Found</h3>
            <p style="margin: 0 0 20px 0;">Start by assigning subjects to grades.</p>
            <button onclick="openAssignGradeSubjectsModal()" class="material-btn primary">
                <span class="material-icons">add</span>
                <span>Assign First Subjects</span>
            </button>
        </div>
        <?php else: ?>
        <div class="grade-subjects-container">
            <?php 
            $current_grade = '';
            foreach ($grade_subjects as $assignment): 
                if ($current_grade != $assignment['grade_name']):
                    if ($current_grade != '') echo '</div></div>';
                    $current_grade = $assignment['grade_name'];
            ?>
            <div class="assignment-card">
                <div class="assignment-header">
                    <h4 class="assignment-title"><?php echo htmlspecialchars($assignment['grade_name']); ?> Subjects</h4>
                    <div style="display: flex; gap: 8px;">
                        <button onclick="editGradeSubjects(<?php echo $assignment['grade_id']; ?>, '<?php echo htmlspecialchars($assignment['grade_name']); ?>')" class="btn-sm btn-primary">
                            <span class="material-icons">edit</span>
                            <span>Edit</span>
                        </button>
                        <button onclick="deleteGradeSubjects(<?php echo $assignment['grade_id']; ?>, '<?php echo htmlspecialchars($assignment['grade_name']); ?>')" class="btn-sm" style="background: #d32f2f; color: white;">
                            <span class="material-icons">delete</span>
                            <span>Delete</span>
                        </button>
                    </div>
                </div>
                <div style="display: flex; flex-wrap: wrap; gap: 8px;">
            <?php endif; ?>
                    <span style="background: #e8f5e9; color: #2e7d32; padding: 4px 12px; border-radius: 16px; font-size: 12px; font-weight: 500;">
                        <?php echo htmlspecialchars($assignment['subject_name']); ?> (<?php echo htmlspecialchars($assignment['subject_code']); ?>)
                    </span>
            <?php endforeach; ?>
            <?php if ($current_grade != '') echo '</div></div>'; ?>
        </div>
        <?php endif; ?>
    </div>
    
    <!-- Teacher Assignments Tab -->
    <div id="teacher-assignments-tab" class="tab-content">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
            <h3 style="margin: 0; font-size: 18px; font-weight: 500;">Teacher Subject Assignments</h3>
            <button onclick="openAssignTeacherSubjectModal()" class="material-btn primary">
                <span class="material-icons">assignment_add</span>
                <span>Bulk Assign Teacher</span>
            </button>
        </div>
        
        <?php if (!empty($teacher_assignments)): ?>
        <!-- Assignment Statistics -->
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 20px; margin-bottom: 32px;">
            <?php 
            $total_assignments = count($teacher_assignments);
            $unique_teachers = count(array_unique(array_column($teacher_assignments, 'teacher_id')));
            $unique_subjects = count(array_unique(array_column($teacher_assignments, 'subject_id')));
            $unique_classes = count(array_unique(array_column($teacher_assignments, 'class_id')));
            
            // Calculate teachers with multiple assignments
            $teacher_assignment_counts = array_count_values(array_column($teacher_assignments, 'teacher_id'));
            $teachers_with_multiple = count(array_filter($teacher_assignment_counts, function($count) { return $count > 1; }));
            ?>
            <div class="stats-card primary">
                <div class="stats-number"><?php echo $total_assignments; ?></div>
                <div class="stats-label">Total Assignments</div>
                <div style="margin-top: 8px; font-size: 12px; color: #5f6368;">
                    <span class="material-icons" style="font-size: 14px; vertical-align: middle;">assignment</span>
                    Active teaching assignments
                </div>
            </div>
            <div class="stats-card success">
                <div class="stats-number"><?php echo $unique_teachers; ?></div>
                <div class="stats-label">Active Teachers</div>
                <div style="margin-top: 8px; font-size: 12px; color: #5f6368;">
                    <span class="material-icons" style="font-size: 14px; vertical-align: middle;">person</span>
                    Teachers with assignments
                </div>
            </div>
            <div class="stats-card warning">
                <div class="stats-number"><?php echo $unique_subjects; ?></div>
                <div class="stats-label">Subjects Taught</div>
                <div style="margin-top: 8px; font-size: 12px; color: #5f6368;">
                    <span class="material-icons" style="font-size: 14px; vertical-align: middle;">subject</span>
                    Different subjects covered
                </div>
            </div>
            <div class="stats-card info">
                <div class="stats-number"><?php echo $teachers_with_multiple; ?></div>
                <div class="stats-label">Multi-Subject Teachers</div>
                <div style="margin-top: 8px; font-size: 12px; color: #5f6368;">
                    <span class="material-icons" style="font-size: 14px; vertical-align: middle;">star</span>
                    Teachers with multiple subjects
                </div>
            </div>
        </div>
        <?php endif; ?>
        
        <?php if (empty($teacher_assignments)): ?>
        <div class="empty-state">
            <span class="material-icons">assignment_ind</span>
            <h3 style="margin: 0 0 8px 0; font-size: 18px; font-weight: 500;">No Teacher Assignments Found</h3>
            <p style="margin: 0 0 20px 0;">Start by assigning teachers to subjects and classes.</p>
            <button onclick="openAssignTeacherSubjectModal()" class="material-btn primary">
                <span class="material-icons">assignment_add</span>
                <span>Bulk Assign Teacher</span>
            </button>
        </div>
        <?php else: ?>
        
        <!-- Teacher Filter Dropdown -->
        <div style="background: white; padding: 20px; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.12); margin-bottom: 24px;">
            <div style="display: flex; align-items: center; gap: 16px; flex-wrap: wrap;">
                <div style="flex: 1; min-width: 250px;">
                    <label style="display: block; margin-bottom: 8px; font-weight: 500; color: #202124; font-size: 14px;">
                        <span class="material-icons" style="font-size: 18px; vertical-align: middle; margin-right: 4px;">person</span>
                        Filter by Teacher
                    </label>
                    <select id="teacherFilter" onchange="filterByTeacher()" style="width: 100%; padding: 10px 12px; border: 1px solid #dadce0; border-radius: 4px; font-size: 14px; background: white;">
                        <option value="">All Teachers</option>
                        <?php
                        $all_teachers = $db->query("
                            SELECT DISTINCT t.id, u.full_name 
                            FROM teachers t 
                            JOIN users u ON t.user_id = u.id 
                            WHERE t.id IN (SELECT DISTINCT teacher_id FROM teacher_subject_assignments WHERE is_active = TRUE)
                            ORDER BY u.full_name
                        ")->fetchAll(PDO::FETCH_ASSOC);
                        
                        foreach ($all_teachers as $teacher):
                        ?>
                        <option value="<?php echo $teacher['id']; ?>"><?php echo htmlspecialchars($teacher['full_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div style="display: flex; gap: 8px; align-items: flex-end;">
                    <button onclick="resetFilter()" class="material-btn">
                        <span class="material-icons" style="font-size: 16px;">refresh</span>
                        <span>Reset</span>
                    </button>
                </div>
            </div>
        </div>
        
        <div class="table-container">
            <table class="material-table">
                <thead>
                    <tr>
                        <th style="width: 25%;">Teacher</th>
                        <th style="width: 20%;">Subject</th>
                        <th style="width: 25%;">Class</th>
                        <th style="width: 15%;">Academic Year</th>
                        <th style="width: 15%;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    // Group assignments by teacher for better display
                    $grouped_assignments = [];
                    foreach ($teacher_assignments as $assignment) {
                        $teacher_key = $assignment['teacher_id'];
                        if (!isset($grouped_assignments[$teacher_key])) {
                            $grouped_assignments[$teacher_key] = [
                                'teacher_name' => $assignment['teacher_name'],
                                'teacher_id' => $assignment['teacher_id'],
                                'assignments' => []
                            ];
                        }
                        $grouped_assignments[$teacher_key]['assignments'][] = $assignment;
                    }
                    
                    foreach ($grouped_assignments as $teacher_data): 
                        $assignments = $teacher_data['assignments'];
                        $assignment_count = count($assignments);
                        
                        foreach ($assignments as $index => $assignment): ?>
                    <tr class="teacher-assignment-row <?php echo $index === 0 ? 'first-assignment' : ''; ?>" data-teacher-id="<?php echo $assignment['teacher_id']; ?>">
                        <?php if ($index === 0): ?>
                        <td rowspan="<?php echo $assignment_count; ?>" style="vertical-align: top; background: #f8f9fa;">
                            <div style="display: flex; flex-direction: column; gap: 4px;">
                                <strong><?php echo htmlspecialchars($assignment['teacher_name']); ?></strong>
                                <small style="color: #5f6368;">ID: <?php echo htmlspecialchars($assignment['teacher_id']); ?></small>
                                <?php if ($assignment_count > 1): ?>
                                <span class="assignment-count-badge">
                                    <?php echo $assignment_count; ?> Assignment<?php echo $assignment_count > 1 ? 's' : ''; ?>
                                </span>
                                <?php endif; ?>
                            </div>
                        </td>
                        <?php endif; ?>
                        <td>
                            <div style="display: flex; flex-direction: column; gap: 2px;">
                                <strong><?php echo htmlspecialchars($assignment['subject_name']); ?></strong>
                                <span class="subject-code-badge" style="align-self: flex-start;">
                                    <?php echo htmlspecialchars($assignment['subject_code']); ?>
                                </span>
                            </div>
                        </td>
                        <td>
                            <span style="color: #202124;"><?php echo htmlspecialchars($assignment['class_name']); ?></span>
                        </td>
                        <td>
                            <span style="color: #5f6368;"><?php echo htmlspecialchars($assignment['academic_year']); ?></span>
                        </td>
                        <td>
                            <div class="table-actions">
                                <button onclick="viewTeacherAssignment(<?php echo $assignment['id']; ?>)" class="btn-sm btn-success" title="View Assignment">
                                    <span class="material-icons">visibility</span>
                                </button>
                                <button onclick="deleteTeacherAssignment(<?php echo $assignment['id']; ?>, '<?php echo htmlspecialchars($assignment['teacher_name']); ?>', '<?php echo htmlspecialchars($assignment['subject_name']); ?>', '<?php echo htmlspecialchars($assignment['class_name']); ?>')" class="btn-sm btn-danger" title="Remove Assignment">
                                    <span class="material-icons">delete</span>
                                </button>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        
        <!-- Teacher Summary Cards -->
        <div style="margin-top: 32px;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px;">
                <h4 style="margin: 0; font-size: 20px; font-weight: 600; color: #202124; display: flex; align-items: center; gap: 8px;">
                    <span class="material-icons" style="color: #1976d2;">groups</span>
                    Teacher Assignment Overview
                </h4>
                <span style="color: #5f6368; font-weight: 400; font-size: 14px; background: #f8f9fa; padding: 8px 16px; border-radius: 20px; border: 1px solid #e0e0e0;">
                    <?php echo count($grouped_assignments); ?> teacher<?php echo count($grouped_assignments) > 1 ? 's' : ''; ?> with assignments
                </span>
            </div>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(350px, 1fr)); gap: 24px;">
                <?php foreach ($grouped_assignments as $teacher_data): ?>
                <div class="teacher-summary-card <?php echo count($teacher_data['assignments']) > 1 ? 'multiple-assignments' : ''; ?>">
                    <div class="assignment-header">
                        <h5>
                            <span class="material-icons" style="color: #1976d2; margin-right: 4px;">person</span>
                            <?php echo htmlspecialchars($teacher_data['teacher_name']); ?>
                            <?php if (count($teacher_data['assignments']) > 1): ?>
                            <span class="multiple-assignments-indicator" title="Multiple Assignments">
                                <span class="material-icons" style="font-size: 18px; color: #ff9800;">star</span>
                            </span>
                            <?php endif; ?>
                        </h5>
                        <span class="assignment-count-badge">
                            <?php echo count($teacher_data['assignments']); ?> Assignment<?php echo count($teacher_data['assignments']) > 1 ? 's' : ''; ?>
                        </span>
                    </div>
                    <div style="display: flex; flex-direction: column; gap: 12px;">
                        <?php foreach ($teacher_data['assignments'] as $assignment): ?>
                        <div class="assignment-item">
                            <div style="display: flex; justify-content: space-between; align-items: center;">
                                <div style="display: flex; flex-direction: column; gap: 6px; flex: 1;">
                                    <div style="display: flex; align-items: center; gap: 8px;">
                                        <span class="material-icons" style="font-size: 16px; color: #1976d2;">subject</span>
                                        <span style="font-size: 15px; font-weight: 600; color: #202124;">
                                            <?php echo htmlspecialchars($assignment['subject_name']); ?>
                                        </span>
                                        <span class="subject-code-badge">
                                            <?php echo htmlspecialchars($assignment['subject_code']); ?>
                                        </span>
                                    </div>
                                    <div style="display: flex; align-items: center; gap: 16px; font-size: 13px; color: #5f6368;">
                                        <span style="display: flex; align-items: center; gap: 4px;">
                                            <span class="material-icons" style="font-size: 14px;">class</span>
                                            <?php echo htmlspecialchars($assignment['class_name']); ?>
                                        </span>
                                        <span style="display: flex; align-items: center; gap: 4px;">
                                            <span class="material-icons" style="font-size: 14px;">calendar_today</span>
                                            <?php echo htmlspecialchars($assignment['academic_year']); ?>
                                        </span>
                                    </div>
                                </div>
                                <div style="display: flex; gap: 6px; margin-left: 12px;">
                                    <button onclick="viewTeacherAssignment(<?php echo $assignment['id']; ?>)" class="btn-sm btn-success" title="View Assignment">
                                        <span class="material-icons">visibility</span>
                                    </button>
                                    <button onclick="deleteTeacherAssignment(<?php echo $assignment['id']; ?>, '<?php echo htmlspecialchars($assignment['teacher_name']); ?>', '<?php echo htmlspecialchars($assignment['subject_name']); ?>', '<?php echo htmlspecialchars($assignment['class_name']); ?>')" class="btn-sm btn-danger" title="Remove Assignment">
                                        <span class="material-icons">delete</span>
                                    </button>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>
<!-- Add Subject Modal -->
<div id="addSubjectModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title">Add New Subject</h3>
            <button class="close-btn" onclick="closeModal('addSubjectModal')">
                <span class="material-icons">close</span>
            </button>
        </div>
        <form method="POST" action="">
            <input type="hidden" name="action" value="add_subject">
            <input type="hidden" name="current_tab" value="subjects">
            
            <div class="form-row">
                <div class="form-group">
                    <label for="subject_name">Subject Name *</label>
                    <input type="text" id="subject_name" name="subject_name" class="form-control" required>
                </div>
                <div class="form-group">
                    <label for="subject_code">Subject Code *</label>
                    <input type="text" id="subject_code" name="subject_code" class="form-control" required placeholder="e.g., MATH, ENG">
                </div>
            </div>
            
            <div class="form-row">
                <div class="form-group">
                    <label for="parent_subject_id">Parent Subject (Optional)</label>
                    <select id="parent_subject_id" name="parent_subject_id" class="form-control" onchange="toggleComponentFields(this.value)">
                        <option value="">None - This is a main subject</option>
                        <?php foreach ($subjects as $subj): ?>
                            <?php if (empty($subj['parent_subject_id'])): // Only show parent subjects ?>
                            <option value="<?php echo $subj['id']; ?>">
                                <?php echo htmlspecialchars($subj['subject_name'] . ' (' . $subj['subject_code'] . ')'); ?>
                            </option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </select>
                    <small style="color: #5f6368; font-size: 12px; display: block; margin-top: 4px;">
                        Select a parent if this is a component (e.g., English Composition is a component of English)
                    </small>
                </div>
                <div class="form-group" id="display_order_group" style="display: none;">
                    <label for="display_order">Display Order</label>
                    <input type="number" id="display_order" name="display_order" class="form-control" value="0" min="0">
                    <small style="color: #5f6368; font-size: 12px; display: block; margin-top: 4px;">
                        Order in which this component appears (0 = first)
                    </small>
                </div>
            </div>
            
            <div class="form-group">
                <label for="description">Description</label>
                <textarea id="description" name="description" class="form-control" rows="3" placeholder="Brief description of the subject"></textarea>
            </div>
            
            <div class="form-group">
                <label>
                    <input type="checkbox" name="is_core" id="is_core" checked>
                    Core Subject (mandatory for all students)
                </label>
            </div>
            
            <div class="form-group" id="show_in_report_group" style="display: none;">
                <label>
                    <input type="checkbox" name="show_in_report_card" id="show_in_report_card" checked>
                    Show separately in report cards and exam cards
                </label>
                <small style="color: #5f6368; font-size: 12px; display: block; margin-top: 4px;">
                    If unchecked, only the parent subject will appear in reports
                </small>
            </div>
            
            <div class="form-actions">
                <button type="button" onclick="closeModal('addSubjectModal')" class="material-btn outlined">Cancel</button>
                <button type="submit" class="material-btn primary">Add Subject</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Subject Modal -->
<div id="editSubjectModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title">Edit Subject</h3>
            <button class="close-btn" onclick="closeModal('editSubjectModal')">
                <span class="material-icons">close</span>
            </button>
        </div>
        <form method="POST" action="">
            <input type="hidden" name="action" value="update_subject">
            <input type="hidden" name="current_tab" value="subjects">
            <input type="hidden" id="edit_subject_id" name="subject_id">
            
            <div class="form-row">
                <div class="form-group">
                    <label for="edit_subject_name">Subject Name *</label>
                    <input type="text" id="edit_subject_name" name="subject_name" class="form-control" required>
                </div>
                <div class="form-group">
                    <label for="edit_subject_code">Subject Code *</label>
                    <input type="text" id="edit_subject_code" name="subject_code" class="form-control" required>
                </div>
            </div>
            
            <div class="form-row">
                <div class="form-group">
                    <label for="edit_parent_subject_id">Parent Subject (Optional)</label>
                    <select id="edit_parent_subject_id" name="parent_subject_id" class="form-control" onchange="toggleEditComponentFields(this.value)">
                        <option value="">None - This is a main subject</option>
                        <?php foreach ($subjects as $subj): ?>
                            <?php if (empty($subj['parent_subject_id'])): ?>
                            <option value="<?php echo $subj['id']; ?>">
                                <?php echo htmlspecialchars($subj['subject_name'] . ' (' . $subj['subject_code'] . ')'); ?>
                            </option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group" id="edit_display_order_group">
                    <label for="edit_display_order">Display Order</label>
                    <input type="number" id="edit_display_order" name="display_order" class="form-control" value="0" min="0">
                </div>
            </div>
            
            <div class="form-group">
                <label for="edit_description">Description</label>
                <textarea id="edit_description" name="description" class="form-control" rows="3"></textarea>
            </div>
            
            <div class="form-group">
                <label>
                    <input type="checkbox" name="is_core" id="edit_is_core">
                    Core Subject (mandatory for all students)
                </label>
            </div>
            
            <div class="form-group" id="edit_show_in_report_group">
                <label>
                    <input type="checkbox" name="show_in_report_card" id="edit_show_in_report_card">
                    Show separately in report cards and exam cards
                </label>
            </div>
            
            <div class="form-actions">
                <button type="button" onclick="closeModal('editSubjectModal')" class="material-btn outlined">Cancel</button>
                <button type="submit" class="material-btn primary">Update Subject</button>
            </div>
        </form>
    </div>
</div>
<!-- Assign Grade Subjects Modal -->
<div id="assignGradeSubjectsModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title">Assign Subjects to Grade</h3>
            <button class="close-btn" onclick="closeModal('assignGradeSubjectsModal')">
                <span class="material-icons">close</span>
            </button>
        </div>
        <form method="POST" action="">
            <input type="hidden" name="action" value="assign_grade_subjects">
            <input type="hidden" name="current_tab" value="grade-subjects">
            
            <div class="form-group">
                <label for="grade_id">Select Grade *</label>
                <select id="grade_id" name="grade_id" class="form-control" required>
                    <option value="">Choose a grade</option>
                    <?php foreach ($grades as $grade): ?>
                    <option value="<?php echo $grade['id']; ?>">
                        <?php echo htmlspecialchars($grade['grade_name']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="form-group">
                <label>Select Subjects *</label>
                <div class="checkbox-group">
                    <?php foreach ($subjects as $subject): ?>
                    <div class="checkbox-item">
                        <input type="checkbox" name="subject_ids[]" value="<?php echo $subject['id']; ?>" id="subject_<?php echo $subject['id']; ?>">
                        <label for="subject_<?php echo $subject['id']; ?>">
                            <?php echo htmlspecialchars($subject['subject_name']); ?> 
                            <span style="color: #5f6368; font-size: 12px;">(<?php echo htmlspecialchars($subject['subject_code']); ?>)</span>
                            <?php if ($subject['is_core']): ?>
                            <span style="background: #e8f5e9; color: #2e7d32; padding: 2px 6px; border-radius: 8px; font-size: 10px; margin-left: 4px;">CORE</span>
                            <?php endif; ?>
                        </label>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            
            <div class="form-actions">
                <button type="button" onclick="closeModal('assignGradeSubjectsModal')" class="material-btn outlined">Cancel</button>
                <button type="submit" class="material-btn primary">Assign Subjects</button>
            </div>
        </form>
    </div>
</div>

<!-- Assign Teacher Subject Modal -->
<div id="assignTeacherSubjectModal" class="modal">
    <div class="modal-content" style="max-width: 700px;">
        <div class="modal-header">
            <h3 class="modal-title">Assign Teacher to Subjects & Classes</h3>
            <button class="close-btn" onclick="closeModal('assignTeacherSubjectModal')">
                <span class="material-icons">close</span>
            </button>
        </div>
        <form method="POST" action="" id="bulkAssignmentForm">
            <input type="hidden" name="action" value="bulk_assign_teacher_subjects">
            <input type="hidden" name="current_tab" value="teacher-assignments">
            
            <div class="form-group">
                <label for="teacher_id_bulk">Select Teacher *</label>
                <select id="teacher_id_bulk" name="teacher_id" class="form-control" required>
                    <option value="">Choose a teacher</option>
                    <?php foreach ($teachers as $teacher): ?>
                    <option value="<?php echo $teacher['id']; ?>">
                        <?php echo htmlspecialchars($teacher['full_name'] . ' (' . $teacher['teacher_id'] . ')'); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="form-group">
                <label>Select Subjects * <small style="color: #5f6368;">(Check multiple subjects)</small></label>
                <div class="checkbox-group" style="max-height: 200px;">
                    <?php foreach ($subjects as $subject): ?>
                    <div class="checkbox-item">
                        <input type="checkbox" name="subject_ids[]" value="<?php echo $subject['id']; ?>" id="bulk_subject_<?php echo $subject['id']; ?>">
                        <label for="bulk_subject_<?php echo $subject['id']; ?>" style="cursor: pointer; display: flex; align-items: center; gap: 8px;">
                            <span style="font-weight: 500;"><?php echo htmlspecialchars($subject['subject_name']); ?></span>
                            <span class="subject-code-badge" style="font-size: 10px; padding: 2px 6px;">
                                <?php echo htmlspecialchars($subject['subject_code']); ?>
                            </span>
                            <?php if ($subject['is_core']): ?>
                            <span style="background: #e8f5e9; color: #2e7d32; padding: 1px 4px; border-radius: 6px; font-size: 9px; font-weight: 500;">CORE</span>
                            <?php endif; ?>
                        </label>
                    </div>
                    <?php endforeach; ?>
                </div>
                <div style="margin-top: 8px; display: flex; gap: 8px;">
                    <button type="button" onclick="selectAllSubjects()" class="material-btn outlined" style="font-size: 12px; padding: 4px 8px;">
                        Select All
                    </button>
                    <button type="button" onclick="clearAllSubjects()" class="material-btn outlined" style="font-size: 12px; padding: 4px 8px;">
                        Clear All
                    </button>
                    <button type="button" onclick="selectCoreSubjects()" class="material-btn outlined" style="font-size: 12px; padding: 4px 8px;">
                        Core Only
                    </button>
                </div>
            </div>
            
            <div class="form-group">
                <label>Select Classes * <small style="color: #5f6368;">(Check multiple classes)</small></label>
                <div class="checkbox-group" style="max-height: 200px;">
                    <?php 
                    // Group classes by grade for better organization
                    $classes_by_grade = [];
                    foreach ($classes as $class) {
                        $grade = $class['grade_level'];
                        if (!isset($classes_by_grade[$grade])) {
                            $classes_by_grade[$grade] = [];
                        }
                        $classes_by_grade[$grade][] = $class;
                    }
                    
                    foreach ($classes_by_grade as $grade => $grade_classes): ?>
                    <div style="margin-bottom: 12px;">
                        <div style="font-weight: 500; color: #1976d2; margin-bottom: 6px; padding: 4px 0; border-bottom: 1px solid #e0e0e0;">
                            <?php echo htmlspecialchars($grade); ?>
                            <button type="button" onclick="toggleGradeClasses('<?php echo $grade; ?>')" class="material-btn outlined" style="font-size: 10px; padding: 2px 6px; margin-left: 8px;">
                                Toggle All
                            </button>
                        </div>
                        <?php foreach ($grade_classes as $class): ?>
                        <div class="checkbox-item" style="margin-left: 16px;">
                            <input type="checkbox" name="class_ids[]" value="<?php echo $class['id']; ?>" id="bulk_class_<?php echo $class['id']; ?>" data-grade="<?php echo $grade; ?>">
                            <label for="bulk_class_<?php echo $class['id']; ?>" style="cursor: pointer;">
                                <?php echo htmlspecialchars($class['class_name']); ?>
                            </label>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
                <div style="margin-top: 8px; display: flex; gap: 8px;">
                    <button type="button" onclick="selectAllClasses()" class="material-btn outlined" style="font-size: 12px; padding: 4px 8px;">
                        Select All Classes
                    </button>
                    <button type="button" onclick="clearAllClasses()" class="material-btn outlined" style="font-size: 12px; padding: 4px 8px;">
                        Clear All Classes
                    </button>
                </div>
            </div>
            
            <div class="form-group">
                <label for="academic_year_bulk">Academic Year</label>
                <input type="text" id="academic_year_bulk" name="academic_year" class="form-control" value="<?php echo date('Y'); ?>" required>
            </div>
            
            <!-- Assignment Preview -->
            <div id="assignmentPreview" style="display: none; background: #f8f9fa; padding: 16px; border-radius: 8px; margin-top: 16px;">
                <h4 style="margin: 0 0 12px 0; font-size: 14px; font-weight: 500; color: #202124;">Assignment Preview</h4>
                <div id="previewContent" style="font-size: 13px; color: #5f6368;"></div>
            </div>
            
            <div class="form-actions">
                <button type="button" onclick="closeModal('assignTeacherSubjectModal')" class="material-btn outlined">Cancel</button>
                <button type="button" onclick="previewAssignments()" class="material-btn">
                    <span class="material-icons">preview</span>
                    <span>Preview Assignments</span>
                </button>
                <button type="submit" class="material-btn primary">
                    <span class="material-icons">assignment_add</span>
                    <span>Create Assignments</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- View Teacher Assignment Modal -->
<div id="viewTeacherAssignmentModal" class="modal">
    <div class="modal-content" style="max-width: 600px;">
        <div class="modal-header">
            <h3 class="modal-title">Teacher Assignment Details</h3>
            <button class="close-btn" onclick="closeModal('viewTeacherAssignmentModal')">
                <span class="material-icons">close</span>
            </button>
        </div>
        
        <div id="assignmentDetailsContent">
            <!-- Assignment details will be loaded here -->
        </div>
        
        <div class="form-actions">
            <button type="button" onclick="closeModal('viewTeacherAssignmentModal')" class="material-btn outlined">Close</button>
        </div>
    </div>
</div>
<script>
// Tab switching functionality
function switchTab(tabName) {
    // Remove active class from all tab buttons and contents
    document.querySelectorAll('.tab-button').forEach(btn => btn.classList.remove('active'));
    document.querySelectorAll('.tab-content').forEach(content => content.classList.remove('active'));
    
    // Add active class to clicked tab button and corresponding content
    event.target.closest('.tab-button').classList.add('active');
    document.getElementById(tabName + '-tab').classList.add('active');
    
    // Save current tab to localStorage for persistence
    localStorage.setItem('subjects_current_tab', tabName);
    
    // Update URL to remember current tab
    const url = new URL(window.location);
    url.searchParams.set('tab', tabName);
    window.history.replaceState({}, '', url);
}

// Restore tab from localStorage or URL on page load
document.addEventListener('DOMContentLoaded', function() {
    // Check URL parameters first
    const urlParams = new URLSearchParams(window.location.search);
    let activeTab = urlParams.get('tab');
    
    // If no URL parameter, check localStorage
    if (!activeTab) {
        activeTab = localStorage.getItem('subjects_current_tab');
    }
    
    // Default to 'subjects' tab if nothing found
    if (!activeTab || !['subjects', 'grade-subjects', 'teacher-assignments'].includes(activeTab)) {
        activeTab = 'subjects';
    }
    
    // Activate the determined tab
    switchTabProgrammatically(activeTab);
});

// Function to switch tab programmatically (without event)
function switchTabProgrammatically(tabName) {
    // Remove active class from all tab buttons and contents
    document.querySelectorAll('.tab-button').forEach(btn => btn.classList.remove('active'));
    document.querySelectorAll('.tab-content').forEach(content => content.classList.remove('active'));
    
    // Add active class to target tab button and content
    const targetButton = document.querySelector(`[onclick="switchTab('${tabName}')"]`);
    if (targetButton) {
        targetButton.classList.add('active');
    }
    
    const targetContent = document.getElementById(tabName + '-tab');
    if (targetContent) {
        targetContent.classList.add('active');
    }
    
    // Save to localStorage
    localStorage.setItem('subjects_current_tab', tabName);
    
    // Update URL
    const url = new URL(window.location);
    url.searchParams.set('tab', tabName);
    window.history.replaceState({}, '', url);
}

// Modal functions
// Toggle component fields in Add Subject modal
function toggleComponentFields(parentId) {
    const displayOrderGroup = document.getElementById('display_order_group');
    const showInReportGroup = document.getElementById('show_in_report_group');
    
    if (parentId && parentId !== '') {
        displayOrderGroup.style.display = 'block';
        showInReportGroup.style.display = 'block';
    } else {
        displayOrderGroup.style.display = 'none';
        showInReportGroup.style.display = 'none';
    }
}

// Toggle component fields in Edit Subject modal
function toggleEditComponentFields(parentId) {
    const displayOrderGroup = document.getElementById('edit_display_order_group');
    const showInReportGroup = document.getElementById('edit_show_in_report_group');
    
    if (parentId && parentId !== '') {
        displayOrderGroup.style.display = 'block';
        showInReportGroup.style.display = 'block';
    } else {
        displayOrderGroup.style.display = 'block'; // Always show for main subjects
        showInReportGroup.style.display = 'block';
    }
}

function closeModal(modalId) {
    document.getElementById(modalId).classList.remove('show');
}

// Delete subject function
function deleteSubject(subjectId, subjectName) {
    if (confirm(`Are you sure you want to delete subject "${subjectName}"?\n\nThis will also remove:\n• All grade assignments for this subject\n• All teacher assignments for this subject\n• All exam configurations for this subject\n\nNote: Subjects with existing exam results cannot be deleted.\n\nThis action cannot be undone. Continue?`)) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = '';
        
        const actionInput = document.createElement('input');
        actionInput.type = 'hidden';
        actionInput.name = 'action';
        actionInput.value = 'delete_subject';
        
        const idInput = document.createElement('input');
        idInput.type = 'hidden';
        idInput.name = 'subject_id';
        idInput.value = subjectId;
        
        const tabInput = document.createElement('input');
        tabInput.type = 'hidden';
        tabInput.name = 'current_tab';
        tabInput.value = getCurrentTab();
        
        form.appendChild(actionInput);
        form.appendChild(idInput);
        form.appendChild(tabInput);
        document.body.appendChild(form);
        form.submit();
    }
}



// Delete teacher assignment function
function deleteTeacherAssignment(assignmentId, teacherName, subjectName, className) {
    if (confirm(`Are you sure you want to remove the assignment?\n\nTeacher: ${teacherName}\nSubject: ${subjectName}\nClass: ${className}`)) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = '';
        
        const actionInput = document.createElement('input');
        actionInput.type = 'hidden';
        actionInput.name = 'action';
        actionInput.value = 'delete_teacher_assignment';
        
        const idInput = document.createElement('input');
        idInput.type = 'hidden';
        idInput.name = 'assignment_id';
        idInput.value = assignmentId;
        
        const tabInput = document.createElement('input');
        tabInput.type = 'hidden';
        tabInput.name = 'current_tab';
        tabInput.value = getCurrentTab();
        
        form.appendChild(actionInput);
        form.appendChild(idInput);
        form.appendChild(tabInput);
        document.body.appendChild(form);
        form.submit();
    }
}

// View teacher assignment function
function viewTeacherAssignment(assignmentId) {
    const assignmentData = <?php echo json_encode($teacher_assignments); ?>;
    const assignment = assignmentData.find(a => a.id == assignmentId);
    
    if (assignment) {
        const content = `
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px; margin-bottom: 20px;">
                <div class="info-item">
                    <span class="material-icons">person</span>
                    <div>
                        <strong>Teacher:</strong><br>
                        ${assignment.teacher_name}
                        <br><small style="color: #5f6368;">ID: ${assignment.teacher_id}</small>
                    </div>
                </div>
                <div class="info-item">
                    <span class="material-icons">subject</span>
                    <div>
                        <strong>Subject:</strong><br>
                        ${assignment.subject_name}
                        <br><small style="color: #5f6368;">(${assignment.subject_code})</small>
                    </div>
                </div>
                <div class="info-item">
                    <span class="material-icons">class</span>
                    <div>
                        <strong>Class:</strong><br>
                        ${assignment.class_name}
                    </div>
                </div>
                <div class="info-item">
                    <span class="material-icons">calendar_today</span>
                    <div>
                        <strong>Academic Year:</strong><br>
                        ${assignment.academic_year}
                    </div>
                </div>
            </div>
            
            <div style="background: #f8f9fa; padding: 16px; border-radius: 8px; margin-top: 16px;">
                <h4 style="margin: 0 0 12px 0; font-size: 14px; font-weight: 500; color: #202124;">Assignment Information</h4>
                <div style="display: flex; flex-direction: column; gap: 8px; font-size: 14px;">
                    <div style="display: flex; justify-content: space-between;">
                        <span style="color: #5f6368;">Assignment ID:</span>
                        <span style="color: #202124; font-weight: 500;">#${assignment.id}</span>
                    </div>
                    <div style="display: flex; justify-content: space-between;">
                        <span style="color: #5f6368;">Status:</span>
                        <span style="background: #e8f5e9; color: #2e7d32; padding: 2px 8px; border-radius: 12px; font-size: 12px; font-weight: 500;">Active</span>
                    </div>
                    <div style="display: flex; justify-content: space-between;">
                        <span style="color: #5f6368;">Created:</span>
                        <span style="color: #202124;">${assignment.created_at ? new Date(assignment.created_at).toLocaleDateString() : 'N/A'}</span>
                    </div>
                </div>
            </div>
        `;
        
        document.getElementById('assignmentDetailsContent').innerHTML = content;
        document.getElementById('viewTeacherAssignmentModal').classList.add('show');
    }
}

// Bulk assignment helper functions
function selectAllSubjects() {
    document.querySelectorAll('input[name="subject_ids[]"]').forEach(checkbox => {
        checkbox.checked = true;
    });
    updateAssignmentPreview();
}

function clearAllSubjects() {
    document.querySelectorAll('input[name="subject_ids[]"]').forEach(checkbox => {
        checkbox.checked = false;
    });
    updateAssignmentPreview();
}

function selectCoreSubjects() {
    const subjectData = <?php echo json_encode($subjects); ?>;
    document.querySelectorAll('input[name="subject_ids[]"]').forEach(checkbox => {
        const subjectId = checkbox.value;
        const subject = subjectData.find(s => s.id == subjectId);
        checkbox.checked = subject && subject.is_core == '1';
    });
    updateAssignmentPreview();
}

function selectAllClasses() {
    document.querySelectorAll('input[name="class_ids[]"]').forEach(checkbox => {
        checkbox.checked = true;
    });
    updateAssignmentPreview();
}

function clearAllClasses() {
    document.querySelectorAll('input[name="class_ids[]"]').forEach(checkbox => {
        checkbox.checked = false;
    });
    updateAssignmentPreview();
}

function toggleGradeClasses(grade) {
    const gradeCheckboxes = document.querySelectorAll(`input[name="class_ids[]"][data-grade="${grade}"]`);
    const allChecked = Array.from(gradeCheckboxes).every(cb => cb.checked);
    
    gradeCheckboxes.forEach(checkbox => {
        checkbox.checked = !allChecked;
    });
    updateAssignmentPreview();
}

function previewAssignments() {
    const teacherId = document.getElementById('teacher_id_bulk').value;
    const selectedSubjects = Array.from(document.querySelectorAll('input[name="subject_ids[]"]:checked'));
    const selectedClasses = Array.from(document.querySelectorAll('input[name="class_ids[]"]:checked'));
    const academicYear = document.getElementById('academic_year_bulk').value;
    
    if (!teacherId) {
        alert('Please select a teacher first.');
        return;
    }
    
    if (selectedSubjects.length === 0) {
        alert('Please select at least one subject.');
        return;
    }
    
    if (selectedClasses.length === 0) {
        alert('Please select at least one class.');
        return;
    }
    
    const teacherData = <?php echo json_encode($teachers); ?>;
    const subjectData = <?php echo json_encode($subjects); ?>;
    const classData = <?php echo json_encode($classes); ?>;
    
    const teacher = teacherData.find(t => t.id == teacherId);
    const totalAssignments = selectedSubjects.length * selectedClasses.length;
    
    let previewHtml = `
        <div style="margin-bottom: 12px;">
            <strong>Teacher:</strong> ${teacher.full_name} (${teacher.teacher_id})<br>
            <strong>Academic Year:</strong> ${academicYear}<br>
            <strong>Total Assignments:</strong> ${totalAssignments}
        </div>
        
        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
            <div>
                <strong>Selected Subjects (${selectedSubjects.length}):</strong>
                <ul style="margin: 4px 0; padding-left: 20px; font-size: 12px;">
    `;
    
    selectedSubjects.forEach(checkbox => {
        const subject = subjectData.find(s => s.id == checkbox.value);
        previewHtml += `<li>${subject.subject_name} (${subject.subject_code})</li>`;
    });
    
    previewHtml += `
                </ul>
            </div>
            <div>
                <strong>Selected Classes (${selectedClasses.length}):</strong>
                <ul style="margin: 4px 0; padding-left: 20px; font-size: 12px;">
    `;
    
    selectedClasses.forEach(checkbox => {
        const classInfo = classData.find(c => c.id == checkbox.value);
        previewHtml += `<li>${classInfo.class_name}</li>`;
    });
    
    previewHtml += `
                </ul>
            </div>
        </div>
        
        <div style="background: #fff3e0; padding: 8px; border-radius: 4px; margin-top: 8px; font-size: 12px; color: #f57c00;">
            <strong>Note:</strong> This will create ${totalAssignments} individual assignments (${selectedSubjects.length} subjects × ${selectedClasses.length} classes).
            Duplicate assignments will be skipped.
        </div>
    `;
    
    document.getElementById('previewContent').innerHTML = previewHtml;
    document.getElementById('assignmentPreview').style.display = 'block';
}

function updateAssignmentPreview() {
    // Auto-update preview when selections change
    const previewDiv = document.getElementById('assignmentPreview');
    if (previewDiv.style.display === 'block') {
        previewAssignments();
    }
}

// Add event listeners for real-time preview updates
document.addEventListener('DOMContentLoaded', function() {
    // Add change listeners to checkboxes
    document.addEventListener('change', function(e) {
        if (e.target.matches('input[name="subject_ids[]"]') || e.target.matches('input[name="class_ids[]"]')) {
            updateAssignmentPreview();
        }
    });
    
    // Add change listener to teacher selection
    document.addEventListener('change', function(e) {
        if (e.target.id === 'teacher_id_bulk') {
            updateAssignmentPreview();
        }
    });
});

// Helper function to get current active tab
function getCurrentTab() {
    const activeTab = document.querySelector('.tab-content.active');
    if (activeTab) {
        const tabId = activeTab.id;
        return tabId.replace('-tab', '');
    }
    return 'subjects'; // default
}

// Update form current_tab values when modals open
function openAddSubjectModal() {
    document.querySelector('input[name="current_tab"]').value = getCurrentTab();
    document.getElementById('addSubjectModal').classList.add('show');
}

function openAssignGradeSubjectsModal() {
    document.querySelector('form[action=""] input[name="current_tab"]').value = getCurrentTab();
    document.getElementById('assignGradeSubjectsModal').classList.add('show');
}

function openAssignTeacherSubjectModal() {
    document.querySelector('#bulkAssignmentForm input[name="current_tab"]').value = getCurrentTab();
    document.getElementById('assignTeacherSubjectModal').classList.add('show');
}

// Update edit subject modal to preserve tab
function editSubject(subjectId) {
    const subjectData = <?php echo json_encode($subjects); ?>;
    const subject = subjectData.find(s => s.id == subjectId);
    
    if (subject) {
        document.getElementById('edit_subject_id').value = subject.id;
        document.getElementById('edit_subject_name').value = subject.subject_name;
        document.getElementById('edit_subject_code').value = subject.subject_code;
        document.getElementById('edit_description').value = subject.description || '';
        document.getElementById('edit_is_core').checked = subject.is_core == 1;
        document.getElementById('edit_parent_subject_id').value = subject.parent_subject_id || '';
        document.getElementById('edit_display_order').value = subject.display_order || 0;
        document.getElementById('edit_show_in_report_card').checked = subject.show_in_report_card == 1;
        
        // Toggle component fields visibility
        toggleEditComponentFields(subject.parent_subject_id || '');
        
        // Set current tab
        document.querySelector('#editSubjectModal input[name="current_tab"]').value = getCurrentTab();
        
        document.getElementById('editSubjectModal').classList.add('show');
    }
}

// Update edit grade subjects to preserve tab
function editGradeSubjects(gradeId, gradeName) {
    // Get current assignments for this grade
    const gradeSubjectsData = <?php echo json_encode($grade_subjects); ?>;
    const assignedSubjects = gradeSubjectsData
        .filter(gs => gs.grade_id == gradeId)
        .map(gs => gs.subject_id);
    
    // Set grade selection
    document.getElementById('grade_id').value = gradeId;
    
    // Clear all checkboxes first
    document.querySelectorAll('input[name="subject_ids[]"]').forEach(checkbox => {
        checkbox.checked = false;
    });
    
    // Check assigned subjects
    assignedSubjects.forEach(subjectId => {
        const checkbox = document.querySelector(`input[name="subject_ids[]"][value="${subjectId}"]`);
        if (checkbox) {
            checkbox.checked = true;
        }
    });
    
    // Set current tab
    document.querySelector('#assignGradeSubjectsModal input[name="current_tab"]').value = getCurrentTab();
    
    document.getElementById('assignGradeSubjectsModal').classList.add('show');
}

// Delete all subject assignments for a grade
function deleteGradeSubjects(gradeId, gradeName) {
    if (!confirm(`Are you sure you want to delete ALL subject assignments for ${gradeName}?\n\nThis will remove all subjects assigned to this grade. This action cannot be undone.`)) {
        return;
    }
    
    // Create form and submit
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = 'subjects.php?tab=grade-subjects';
    
    const actionInput = document.createElement('input');
    actionInput.type = 'hidden';
    actionInput.name = 'action';
    actionInput.value = 'delete_grade_subjects';
    form.appendChild(actionInput);
    
    const gradeInput = document.createElement('input');
    gradeInput.type = 'hidden';
    gradeInput.name = 'grade_id';
    gradeInput.value = gradeId;
    form.appendChild(gradeInput);
    
    document.body.appendChild(form);
    form.submit();
}

// Close modal when clicking outside
document.addEventListener('click', function(event) {
    if (event.target.classList.contains('modal')) {
        event.target.classList.remove('show');
    }
});

// Close modal with Escape key
document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        document.querySelectorAll('.modal.show').forEach(modal => {
            modal.classList.remove('show');
        });
    }
});

// Export subjects to Excel (CSV)
function exportSubjects() {
    const subjects = <?php echo json_encode($subjects); ?>;
    
    // Build CSV content
    let csv = '\uFEFF'; // UTF-8 BOM for Excel
    
    // Header
    csv += '"Subjects List"\n';
    csv += '"Total Subjects: ' + subjects.length + '"\n';
    csv += '"Export Date: ' + new Date().toLocaleDateString() + '"\n\n';
    
    // Column headers
    csv += '"Subject Name","Subject Code","Type","Description","Components","Grades","Teachers"\n';
    
    // Data rows
    subjects.forEach(subject => {
        const type = subject.is_core == 1 ? 'Core' : 'Optional';
        const isComponent = subject.parent_subject_id ? 'Yes' : 'No';
        const description = (subject.description || '').replace(/"/g, '""');
        
        csv += `"${subject.subject_name}","${subject.subject_code}","${type}","${description}","${isComponent}","",""\n`;
    });
    
    // Download CSV
    const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    const link = document.createElement('a');
    const url = URL.createObjectURL(blob);
    const timestamp = new Date().toISOString().slice(0, 10);
    
    link.setAttribute('href', url);
    link.setAttribute('download', `Subjects_List_${timestamp}.csv`);
    link.style.visibility = 'hidden';
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
}

// Print subjects as PDF
function printSubjects() {
    window.open('print_subjects.php', '_blank');
}

// Filter teacher assignments by teacher
function filterByTeacher() {
    const teacherId = document.getElementById('teacherFilter').value;
    const rows = document.querySelectorAll('.teacher-assignment-row');
    
    rows.forEach(row => {
        if (!teacherId || row.dataset.teacherId == teacherId) {
            row.style.display = '';
        } else {
            row.style.display = 'none';
        }
    });
}

// Reset filter
function resetFilter() {
    document.getElementById('teacherFilter').value = '';
    filterByTeacher();
}
</script>

<?php include 'includes/footer.php'; ?>