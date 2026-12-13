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

/**
 * Resolve the grade that follows $grade by grade_number.
 * Returns null when this is the final grade (graduation).
 */
function cbc_next_grade(PDO $db, array $grade): ?array
{
    $stmt = $db->prepare("SELECT * FROM cbc_grades WHERE grade_number = ? LIMIT 1");
    $stmt->execute([(int) $grade['grade_number'] + 1]);
    $next = $stmt->fetch(PDO::FETCH_ASSOC);
    return $next ?: null;
}

// Handle AJAX requests
if (isset($_GET['ajax'])) {
    header('Content-Type: application/json');
    
    if ($_GET['ajax'] === 'get_promotion_preview') {
        $grade_id = (int)($_GET['grade_id'] ?? 0);
        
        try {
            $stmt = $db->prepare("SELECT * FROM cbc_grades WHERE id = ?");
            $stmt->execute([$grade_id]);
            $grade = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$grade) {
                echo json_encode(['success' => false, 'error' => 'Grade not found']);
                exit;
            }
            
            $stmt = $db->prepare("
                SELECT COUNT(*) as student_count
                FROM students s
                JOIN classes c ON s.class_id = c.id
                WHERE c.grade_level = ? AND s.status = 'active'
            ");
            $stmt->execute([$grade['grade_name']]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            
            $next_grade = cbc_next_grade($db, $grade);
            $missing_streams = [];
            
            if ($next_grade) {
                $stmt = $db->prepare("
                    SELECT DISTINCT c.stream_name
                    FROM students s
                    JOIN classes c ON s.class_id = c.id
                    WHERE c.grade_level = ? AND s.status = 'active'
                      AND c.stream_name IS NOT NULL AND c.stream_name <> ''
                      AND NOT EXISTS (
                          SELECT 1 FROM classes nc
                          WHERE nc.grade_level = ? AND nc.stream_name = c.stream_name
                      )
                    ORDER BY c.stream_name
                ");
                $stmt->execute([$grade['grade_name'], $next_grade['grade_name']]);
                $missing_streams = array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
            }
            
            echo json_encode([
                'success' => true,
                'student_count' => (int) $result['student_count'],
                'current_grade' => $grade['grade_name'],
                'next_grade' => $next_grade['grade_name'] ?? null,
                'is_graduation' => $next_grade === null,
                'missing_streams' => $missing_streams,
            ]);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }
    
    if ($_GET['ajax'] === 'get_class_students') {
        $class_id = (int)$_GET['class_id'];
        
        try {
            // Get class info
            $stmt = $db->prepare("
                SELECT c.*, 
                       COUNT(s.id) as student_count,
                       u.full_name as teacher_name
                FROM classes c
                LEFT JOIN students s ON c.id = s.class_id AND s.status = 'active'
                LEFT JOIN users u ON c.class_teacher_id = u.id
                WHERE c.id = ?
                GROUP BY c.id, u.id
            ");
            $stmt->execute([$class_id]);
            $class_info = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($class_info) {
                // Add academic year (default to current year if not in table)
                $class_info['academic_year'] = date('Y');
                
                // Get students in this class
                $stmt = $db->prepare("
                    SELECT id, admission_number, first_name, last_name, gender, student_type
                    FROM students
                    WHERE class_id = ? AND status = 'active'
                    ORDER BY first_name, last_name
                ");
                $stmt->execute([$class_id]);
                $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                echo json_encode([
                    'success' => true,
                    'class_info' => $class_info,
                    'students' => $students
                ]);
            } else {
                echo json_encode(['success' => false, 'error' => 'Class not found']);
            }
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }
}

// Handle form submissions
$message = '';
$message_type = '';
$debug_info = '';
$current_tab = 'grades'; // Default tab

// Get current tab from POST or GET parameters
if (isset($_POST['current_tab'])) {
    $current_tab = sanitize($_POST['current_tab']);
} elseif (isset($_GET['tab'])) {
    $current_tab = sanitize($_GET['tab']);
}

// Validate tab name
if (!in_array($current_tab, ['grades', 'streams', 'classes'])) {
    $current_tab = 'grades';
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'add_grade':
                $grade_type = isset($_POST['grade_type']) ? sanitize($_POST['grade_type']) : 'regular';
                $grade_name = '';
                $grade_number = 0;
                $description = isset($_POST['description']) ? sanitize($_POST['description']) : '';
                
                if ($grade_type === 'preprimary') {
                    // Handle Pre-Primary grades
                    $pp_level = isset($_POST['pp_level']) ? sanitize($_POST['pp_level']) : '';
                    
                    if (empty($pp_level)) {
                        $message = "Please select a Pre-Primary level.";
                        $message_type = 'error';
                        break;
                    }
                    
                    $grade_name = $pp_level;
                    $grade_number = ($pp_level === 'PP1') ? -1 : 0; // PP1 = -1, PP2 = 0
                    
                } else {
                    // Handle Regular grades
                    $grade_name = isset($_POST['grade_name']) ? sanitize($_POST['grade_name']) : '';
                    $grade_number = isset($_POST['grade_number']) ? (int)$_POST['grade_number'] : 0;
                    
                    if (empty($grade_name) || $grade_number <= 0 || $grade_number > 12) {
                        $message = "Please provide valid grade name and number (1-12).";
                        $message_type = 'error';
                        break;
                    }
                }
                
                try {
                    // Check if grade already exists
                    $stmt = $db->prepare("SELECT COUNT(*) FROM cbc_grades WHERE grade_name = ? OR grade_number = ?");
                    $stmt->execute([$grade_name, $grade_number]);
                    
                    if ($stmt->fetchColumn() > 0) {
                        $message = "Grade already exists!";
                        $message_type = 'error';
                    } else {
                        $stmt = $db->prepare("INSERT INTO cbc_grades (grade_name, grade_number, description) VALUES (?, ?, ?)");
                        $stmt->execute([$grade_name, $grade_number, $description]);
                        
                        $message = "Grade '$grade_name' added successfully!";
                        $message_type = 'success';
                    }
                } catch (PDOException $e) {
                    $message = "Error adding grade: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
                
            case 'update_grade':
                $grade_id = isset($_POST['grade_id']) ? (int)$_POST['grade_id'] : 0;
                $grade_type = isset($_POST['grade_type']) ? sanitize($_POST['grade_type']) : 'regular';
                $grade_name = '';
                $grade_number = 0;
                $description = isset($_POST['description']) ? sanitize($_POST['description']) : '';
                
                if ($grade_id <= 0) {
                    $message = "Invalid grade ID provided.";
                    $message_type = 'error';
                    break;
                }
                
                if ($grade_type === 'preprimary') {
                    // Handle Pre-Primary grades
                    $pp_level = isset($_POST['pp_level']) ? sanitize($_POST['pp_level']) : '';
                    
                    if (empty($pp_level)) {
                        $message = "Please select a Pre-Primary level.";
                        $message_type = 'error';
                        break;
                    }
                    
                    $grade_name = $pp_level;
                    $grade_number = ($pp_level === 'PP1') ? -1 : 0; // PP1 = -1, PP2 = 0
                    
                } else {
                    // Handle Regular grades
                    $grade_name = isset($_POST['grade_name']) ? sanitize($_POST['grade_name']) : '';
                    $grade_number = isset($_POST['grade_number']) ? (int)$_POST['grade_number'] : 0;
                    
                    if (empty($grade_name) || $grade_number <= 0 || $grade_number > 12) {
                        $message = "Please provide valid grade name and number (1-12).";
                        $message_type = 'error';
                        break;
                    }
                }
                
                try {
                    $stmt = $db->prepare("UPDATE cbc_grades SET grade_name = ?, grade_number = ?, description = ? WHERE id = ?");
                    $stmt->execute([$grade_name, $grade_number, $description, $grade_id]);
                    
                    $message = "Grade updated successfully!";
                    $message_type = 'success';
                } catch (PDOException $e) {
                    $message = "Error updating grade: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
                
            case 'delete_grade':
                $grade_id = isset($_POST['grade_id']) ? (int)$_POST['grade_id'] : 0;
                
                if ($grade_id <= 0) {
                    $message = "Invalid grade ID provided.";
                    $message_type = 'error';
                    break;
                }
                
                try {
                    // Check if there are classes using this grade
                    $stmt = $db->prepare("SELECT COUNT(*) FROM classes WHERE grade_level = (SELECT grade_name FROM cbc_grades WHERE id = ?)");
                    $stmt->execute([$grade_id]);
                    $class_count = $stmt->fetchColumn();
                    
                    if ($class_count > 0) {
                        $message = "Cannot delete grade. There are $class_count classes using this grade.";
                        $message_type = 'error';
                    } else {
                        $stmt = $db->prepare("DELETE FROM cbc_grades WHERE id = ?");
                        $stmt->execute([$grade_id]);
                        
                        $message = "Grade deleted successfully!";
                        $message_type = 'success';
                    }
                } catch (PDOException $e) {
                    $message = "Error deleting grade: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
                
            case 'add_stream':
                $stream_name = isset($_POST['stream_name']) ? sanitize($_POST['stream_name']) : '';
                $stream_color = isset($_POST['stream_color']) ? sanitize($_POST['stream_color']) : '#1976d2';
                $description = isset($_POST['description']) ? sanitize($_POST['description']) : '';
                
                // Validation
                if (empty($stream_name)) {
                    $message = "Please provide a stream name.";
                    $message_type = 'error';
                    break;
                }
                
                try {
                    // Check if stream already exists
                    $stmt = $db->prepare("SELECT COUNT(*) FROM cbc_streams WHERE stream_name = ?");
                    $stmt->execute([$stream_name]);
                    
                    if ($stmt->fetchColumn() > 0) {
                        $message = "Stream already exists!";
                        $message_type = 'error';
                    } else {
                        $stmt = $db->prepare("INSERT INTO cbc_streams (stream_name, stream_color, description) VALUES (?, ?, ?)");
                        $stmt->execute([$stream_name, $stream_color, $description]);
                        
                        $message = "Stream '$stream_name' added successfully!";
                        $message_type = 'success';
                    }
                } catch (PDOException $e) {
                    $message = "Error adding stream: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
                
            case 'update_stream':
                $stream_id = isset($_POST['stream_id']) ? (int)$_POST['stream_id'] : 0;
                $stream_name = isset($_POST['stream_name']) ? sanitize($_POST['stream_name']) : '';
                $stream_color = isset($_POST['stream_color']) ? sanitize($_POST['stream_color']) : '#1976d2';
                $description = isset($_POST['description']) ? sanitize($_POST['description']) : '';
                
                // Validation
                if ($stream_id <= 0 || empty($stream_name)) {
                    $message = "Please provide valid stream information.";
                    $message_type = 'error';
                    break;
                }
                
                try {
                    $stmt = $db->prepare("UPDATE cbc_streams SET stream_name = ?, stream_color = ?, description = ? WHERE id = ?");
                    $stmt->execute([$stream_name, $stream_color, $description, $stream_id]);
                    
                    $message = "Stream updated successfully!";
                    $message_type = 'success';
                } catch (PDOException $e) {
                    $message = "Error updating stream: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
                
            case 'delete_stream':
                $stream_id = isset($_POST['stream_id']) ? (int)$_POST['stream_id'] : 0;
                
                if ($stream_id <= 0) {
                    $message = "Invalid stream ID provided.";
                    $message_type = 'error';
                    break;
                }
                
                try {
                    // Check if there are classes using this stream
                    $stmt = $db->prepare("SELECT COUNT(*) FROM classes WHERE stream_name = (SELECT stream_name FROM cbc_streams WHERE id = ?)");
                    $stmt->execute([$stream_id]);
                    $class_count = $stmt->fetchColumn();
                    
                    if ($class_count > 0) {
                        $message = "Cannot delete stream. There are $class_count classes using this stream.";
                        $message_type = 'error';
                    } else {
                        $stmt = $db->prepare("DELETE FROM cbc_streams WHERE id = ?");
                        $stmt->execute([$stream_id]);
                        
                        $message = "Stream deleted successfully!";
                        $message_type = 'success';
                    }
                } catch (PDOException $e) {
                    $message = "Error deleting stream: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
                
            case 'add_class':
                $grade_id = isset($_POST['grade_id']) ? (int)$_POST['grade_id'] : 0;
                $stream_id = isset($_POST['stream_id']) ? (int)$_POST['stream_id'] : 0;
                $capacity = isset($_POST['capacity']) ? (int)$_POST['capacity'] : 35;
                $academic_year = isset($_POST['academic_year']) ? sanitize($_POST['academic_year']) : date('Y');
                $class_teacher_id = !empty($_POST['class_teacher_id']) ? (int)$_POST['class_teacher_id'] : null;
                
                if ($grade_id <= 0 || $stream_id <= 0) {
                    $message = "Please select both grade and stream.";
                    $message_type = 'error';
                    break;
                }
                
                try {
                    // Get grade and stream names
                    $stmt = $db->prepare("SELECT grade_name FROM cbc_grades WHERE id = ?");
                    $stmt->execute([$grade_id]);
                    $grade_name = $stmt->fetchColumn();
                    
                    $stmt = $db->prepare("SELECT stream_name FROM cbc_streams WHERE id = ?");
                    $stmt->execute([$stream_id]);
                    $stream_name = $stmt->fetchColumn();
                    
                    if (!$grade_name || !$stream_name) {
                        $message = "Invalid grade or stream selected!";
                        $message_type = 'error';
                    } else {
                        // Check if class already exists
                        $stmt = $db->prepare("SELECT COUNT(*) FROM classes WHERE grade_level = ? AND stream_name = ? AND academic_year = ?");
                        $stmt->execute([$grade_name, $stream_name, $academic_year]);
                        
                        if ($stmt->fetchColumn() > 0) {
                            $message = "Class already exists for $grade_name - $stream_name Stream in $academic_year!";
                            $message_type = 'error';
                        } else {
                            $class_name = $grade_name . ' - ' . $stream_name . ' Stream';
                            
                            $stmt = $db->prepare("INSERT INTO classes (class_name, grade_level, stream_name, capacity, academic_year, class_teacher_id, is_cbc) VALUES (?, ?, ?, ?, ?, ?, TRUE)");
                            $stmt->execute([$class_name, $grade_name, $stream_name, $capacity, $academic_year, $class_teacher_id]);
                            
                            $message = "Class '$class_name' created successfully!";
                            $message_type = 'success';
                        }
                    }
                } catch (PDOException $e) {
                    $message = "Error creating class: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
                
            case 'delete_class':
                $class_id = isset($_POST['class_id']) ? (int)$_POST['class_id'] : 0;
                
                if ($class_id <= 0) {
                    $message = "Invalid class ID provided.";
                    $message_type = 'error';
                    break;
                }
                
                try {
                    // Check if there are students in this class
                    $stmt = $db->prepare("SELECT COUNT(*) FROM students WHERE class_id = ?");
                    $stmt->execute([$class_id]);
                    $student_count = $stmt->fetchColumn();
                    
                    if ($student_count > 0) {
                        $message = "Cannot delete class. There are $student_count students enrolled in this class.";
                        $message_type = 'error';
                    } else {
                        $stmt = $db->prepare("DELETE FROM classes WHERE id = ?");
                        $stmt->execute([$class_id]);
                        
                        $message = "Class deleted successfully!";
                        $message_type = 'success';
                    }
                } catch (PDOException $e) {
                    $message = "Error deleting class: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
                
            case 'bulk_delete_classes':
                $class_ids = isset($_POST['class_ids']) ? $_POST['class_ids'] : [];
                
                if (empty($class_ids)) {
                    $message = "No classes selected for deletion.";
                    $message_type = 'error';
                    break;
                }
                
                try {
                    $deleted_count = 0;
                    $skipped_count = 0;
                    $skipped_classes = [];
                    
                    foreach ($class_ids as $class_id) {
                        $class_id = (int)$class_id;
                        
                        // Check if there are students in this class
                        $stmt = $db->prepare("SELECT COUNT(*) FROM students WHERE class_id = ?");
                        $stmt->execute([$class_id]);
                        $student_count = $stmt->fetchColumn();
                        
                        if ($student_count > 0) {
                            // Get class name for error message
                            $stmt = $db->prepare("SELECT class_name FROM classes WHERE id = ?");
                            $stmt->execute([$class_id]);
                            $class_name = $stmt->fetchColumn();
                            
                            $skipped_classes[] = "$class_name ($student_count students)";
                            $skipped_count++;
                        } else {
                            $stmt = $db->prepare("DELETE FROM classes WHERE id = ?");
                            $stmt->execute([$class_id]);
                            $deleted_count++;
                        }
                    }
                    
                    if ($deleted_count > 0 && $skipped_count == 0) {
                        $message = "$deleted_count class(es) deleted successfully!";
                        $message_type = 'success';
                    } elseif ($deleted_count > 0 && $skipped_count > 0) {
                        $message = "$deleted_count class(es) deleted. $skipped_count class(es) skipped (have students): " . implode(', ', $skipped_classes);
                        $message_type = 'warning';
                    } else {
                        $message = "No classes deleted. All selected classes have students enrolled: " . implode(', ', $skipped_classes);
                        $message_type = 'error';
                    }
                } catch (PDOException $e) {
                    $message = "Error deleting classes: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
                
            case 'update_class':
                $class_id = isset($_POST['class_id']) ? (int)$_POST['class_id'] : 0;
                $capacity = isset($_POST['capacity']) ? (int)$_POST['capacity'] : 35;
                $academic_year = isset($_POST['academic_year']) ? sanitize($_POST['academic_year']) : date('Y');
                $class_teacher_id = !empty($_POST['class_teacher_id']) ? (int)$_POST['class_teacher_id'] : null;
                
                if ($class_id <= 0) {
                    $message = "Invalid class ID provided.";
                    $message_type = 'error';
                    break;
                }
                
                try {
                    $stmt = $db->prepare("UPDATE classes SET capacity = ?, academic_year = ?, class_teacher_id = ? WHERE id = ?");
                    $stmt->execute([$capacity, $academic_year, $class_teacher_id, $class_id]);
                    
                    $message = "Class updated successfully!";
                    $message_type = 'success';
                } catch (PDOException $e) {
                    $message = "Error updating class: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
                
            case 'promote_students':
                $from_grade_id = (int)($_POST['from_grade_id'] ?? 0);
                $academic_year_id = (int)($_POST['academic_year_id'] ?? 0);
                
                if ($from_grade_id <= 0 || $academic_year_id <= 0) {
                    $message = "Please select both grade and academic year.";
                    $message_type = 'error';
                    break;
                }
                
                try {
                    $db->beginTransaction();
                    
                    // Get current grade info
                    $stmt = $db->prepare("SELECT * FROM cbc_grades WHERE id = ?");
                    $stmt->execute([$from_grade_id]);
                    $current_grade = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    if (!$current_grade) {
                        throw new Exception("Grade not found");
                    }
                    
                    $stmt = $db->prepare("SELECT * FROM academic_years WHERE id = ?");
                    $stmt->execute([$academic_year_id]);
                    $academic_year = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    if (!$academic_year) {
                        throw new Exception("Academic year not found");
                    }
                    
                    // Graduation happens only when no higher grade exists in the database.
                    $next_grade = cbc_next_grade($db, $current_grade);
                    $is_graduation = ($next_grade === null);
                    
                    // Get students in current grade
                    $stmt = $db->prepare("
                        SELECT s.id, s.admission_number, s.first_name, s.last_name,
                               c.id AS class_id, c.stream_name, c.capacity, c.class_teacher_id
                        FROM students s
                        JOIN classes c ON s.class_id = c.id
                        WHERE c.grade_level = ? AND s.status = 'active'
                    ");
                    $stmt->execute([$current_grade['grade_name']]);
                    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
                    
                    if (empty($students)) {
                        throw new Exception("No active students found in {$current_grade['grade_name']}.");
                    }
                    
                    $promoted_count = 0;
                    $graduated_count = 0;
                    $skipped_count = 0;
                    $created_streams = [];
                    
                    if ($is_graduation) {
                        // Mark students as graduated (alumni) — only when no next grade exists
                        $stmt = $db->prepare("UPDATE students SET status = 'graduated' WHERE id = ?");
                        foreach ($students as $student) {
                            $stmt->execute([$student['id']]);
                            $graduated_count++;
                        }
                        $message = "$graduated_count students graduated from {$current_grade['grade_name']}! They now appear under Students → Alumni (Graduated).";
                    } else {
                        $class_cache = [];
                        
                        foreach ($students as $student) {
                            $stream = trim((string) $student['stream_name']);
                            if ($stream === '') {
                                $skipped_count++;
                                continue;
                            }
                            
                            if (!isset($class_cache[$stream])) {
                                $stmt = $db->prepare("
                                    SELECT id FROM classes
                                    WHERE grade_level = ? AND stream_name = ?
                                    ORDER BY id
                                    LIMIT 1
                                ");
                                $stmt->execute([$next_grade['grade_name'], $stream]);
                                $next_class = $stmt->fetch(PDO::FETCH_ASSOC);
                                
                                if ($next_class) {
                                    $class_cache[$stream] = (int) $next_class['id'];
                                } else {
                                    // Keep every student on their stream by creating the missing class
                                    $stmt = $db->prepare("
                                        INSERT INTO classes (class_name, grade_level, stream_name, capacity, academic_year, class_teacher_id)
                                        VALUES (?, ?, ?, ?, ?, ?)
                                    ");
                                    $stmt->execute([
                                        $next_grade['grade_name'] . ' - ' . $stream . ' Stream',
                                        $next_grade['grade_name'],
                                        $stream,
                                        (int) ($student['capacity'] ?: 40),
                                        $academic_year['year_name'],
                                        $student['class_teacher_id'] ?: null,
                                    ]);
                                    $class_cache[$stream] = (int) $db->lastInsertId();
                                    if ($class_cache[$stream] <= 0) {
                                        throw new Exception("Could not create the {$next_grade['grade_name']} {$stream} class.");
                                    }
                                    $created_streams[] = $stream;
                                }
                            }
                            
                            $stmt = $db->prepare("UPDATE students SET class_id = ? WHERE id = ?");
                            $stmt->execute([$class_cache[$stream], $student['id']]);
                            $promoted_count++;
                        }
                        
                        $message = "$promoted_count students promoted from {$current_grade['grade_name']} to {$next_grade['grade_name']}!";
                        if ($created_streams) {
                            $message .= " Created " . count($created_streams) . " new {$next_grade['grade_name']} class(es) for stream(s): " . implode(', ', $created_streams) . ".";
                        }
                        if ($skipped_count > 0) {
                            $message .= " $skipped_count student(s) without a stream were skipped.";
                        }
                    }
                    
                    $db->commit();
                    $message_type = 'success';
                    
                } catch (Exception $e) {
                    if ($db->inTransaction()) {
                        $db->rollBack();
                    }
                    $message = "Error promoting students: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
        }
    } else {
        $message = "No action specified.";
        $message_type = 'error';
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

// Get all grades
try {
    $grades_query = "SELECT * FROM cbc_grades WHERE is_active = TRUE ORDER BY grade_number";
    $grades = $db->query($grades_query)->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $grades = [];
    $message = "Error fetching grades: " . $e->getMessage();
    $message_type = 'error';
}

// Get all streams
try {
    $streams_query = "SELECT * FROM cbc_streams WHERE is_active = TRUE ORDER BY stream_name";
    $streams = $db->query($streams_query)->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $streams = [];
    if (empty($message)) {
        $message = "Error fetching streams: " . $e->getMessage();
        $message_type = 'error';
    }
}

// Get all classes
try {
    $classes_query = "SELECT c.*, 
                             t.teacher_id, 
                             u.full_name as teacher_name,
                             COUNT(s.id) as student_count
                      FROM classes c 
                      LEFT JOIN teachers t ON c.class_teacher_id = t.id 
                      LEFT JOIN users u ON t.user_id = u.id 
                      LEFT JOIN students s ON c.id = s.class_id AND s.status = 'active'
                      GROUP BY c.id, t.id, u.id
                      ORDER BY 
                        CASE c.grade_level
                            WHEN 'Grade 1' THEN 1
                            WHEN 'Grade 2' THEN 2
                            WHEN 'Grade 3' THEN 3
                            WHEN 'Grade 4' THEN 4
                            WHEN 'Grade 5' THEN 5
                            WHEN 'Grade 6' THEN 6
                            WHEN 'Grade 7' THEN 7
                            WHEN 'Grade 8' THEN 8
                            WHEN 'Grade 9' THEN 9
                            WHEN 'Grade 10' THEN 10
                            WHEN 'Grade 11' THEN 11
                            WHEN 'Grade 12' THEN 12
                            ELSE 99
                        END, c.stream_name";
    $classes = $db->query($classes_query)->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $classes = [];
    if (empty($message)) {
        $message = "Error fetching classes: " . $e->getMessage();
        $message_type = 'error';
    }
}

// Get available teachers
try {
    $teachers_query = "SELECT t.id, t.teacher_id, u.full_name 
                       FROM teachers t 
                       JOIN users u ON t.user_id = u.id 
                       WHERE u.status = 'active' 
                       ORDER BY u.full_name";
    $teachers = $db->query($teachers_query)->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $teachers = [];
    if (empty($message)) {
        $message = "Error fetching teachers: " . $e->getMessage();
        $message_type = 'error';
    }
}

$page_title = "CBC Grades & Streams Management";
include 'includes/header.php';
?>

<?php
$cbc_total_students = 0;
foreach ($classes as $cbc_class_row) {
    $cbc_total_students += (int) ($cbc_class_row['student_count'] ?? 0);
}
?>
<style>
/* Page specific styles */
.tabs-container {
    background: #ffffff;
    border-radius: 4px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1), 0 1px 2px rgba(0,0,0,0.06);
    margin-bottom: 24px;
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
    padding: 24px;
}

.tab-content.active {
    display: block;
}

.item-card {
    background: #ffffff;
    border-radius: 4px;
    padding: 20px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1), 0 1px 2px rgba(0,0,0,0.06);
    margin-bottom: 16px;
    transition: all 0.2s;
}

.item-card:hover {
    box-shadow: 0 4px 8px rgba(0,0,0,0.15), 0 2px 4px rgba(0,0,0,0.1);
}

.item-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 16px;
}

.item-title {
    font-size: 18px;
    font-weight: 500;
    color: #202124;
    margin: 0;
}

.grade-badge {
    padding: 4px 12px;
    border-radius: 16px;
    font-size: 12px;
    font-weight: 500;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    background: #e3f2fd;
    color: #1976d2;
}

.stream-badge {
    padding: 4px 12px;
    border-radius: 16px;
    font-size: 12px;
    font-weight: 500;
    color: white;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.item-info {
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

.item-actions {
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
    max-width: 500px;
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
}

.form-control:focus {
    outline: none;
    border-color: #1976d2;
    box-shadow: 0 0 0 2px rgba(25, 118, 210, 0.2);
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

.color-picker {
    width: 50px;
    height: 40px;
    border: 1px solid #dadce0;
    border-radius: 4px;
    cursor: pointer;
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
    
    .item-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 12px;
    }
    
    .item-info {
        grid-template-columns: 1fr;
        gap: 8px;
    }
    
    .item-actions {
        width: 100%;
        justify-content: flex-start;
    }
    
    .modal-content {
        margin: 16px;
        width: calc(100% - 32px);
    }
}

/* Material UI Table Styles */
.table-container {
    background: white;
    border-radius: 8px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.1);
    overflow: hidden;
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

.grade-badge {
    background: #e3f2fd;
    color: #1976d2;
    padding: 4px 8px;
    border-radius: 12px;
    font-size: 12px;
    font-weight: 500;
    text-transform: uppercase;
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

.btn-success {
    background: #388e3c;
    color: white;
}

.btn-success:hover {
    background: #2e7d32;
}

.stream-badge {
    padding: 4px 8px;
    border-radius: 12px;
    font-size: 12px;
    font-weight: 500;
    text-transform: uppercase;
    display: inline-block;
}

/* Radio Button Styles */
.radio-group {
    display: flex;
    flex-direction: column;
    gap: 12px;
    margin-top: 8px;
}

.radio-option {
    position: relative;
}

.radio-option input[type="radio"] {
    position: absolute;
    opacity: 0;
    cursor: pointer;
}

.radio-option label {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    cursor: pointer;
    padding: 12px;
    border: 2px solid #e0e0e0;
    border-radius: 8px;
    transition: all 0.2s;
    background: #fafafa;
}

.radio-option label:hover {
    border-color: #1976d2;
    background: #f8f9fa;
}

.radio-option input[type="radio"]:checked + label {
    border-color: #1976d2;
    background: #e3f2fd;
}

.radio-button {
    width: 20px;
    height: 20px;
    border: 2px solid #e0e0e0;
    border-radius: 50%;
    position: relative;
    flex-shrink: 0;
    margin-top: 2px;
    transition: all 0.2s;
}

.radio-option input[type="radio"]:checked + label .radio-button {
    border-color: #1976d2;
    background: #1976d2;
}

.radio-option input[type="radio"]:checked + label .radio-button::after {
    content: '';
    position: absolute;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%);
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: white;
}

.radio-label {
    display: flex;
    flex-direction: column;
    gap: 4px;
}

.radio-label strong {
    font-size: 14px;
    font-weight: 500;
    color: #202124;
}

.radio-label small {
    font-size: 12px;
    color: #5f6368;
    line-height: 1.3;
}

.radio-option input[type="radio"]:checked + label .radio-label strong {
    color: #1976d2;
}
</style>

<style>
/* Page specific styles */
.tabs-container {
    background: #ffffff;
    border-radius: 4px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1), 0 1px 2px rgba(0,0,0,0.06);
    margin-bottom: 24px;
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
    padding: 24px;
}

.tab-content.active {
    display: block;
}

.item-card {
    background: #ffffff;
    border-radius: 4px;
    padding: 20px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1), 0 1px 2px rgba(0,0,0,0.06);
    margin-bottom: 16px;
    transition: all 0.2s;
}

.item-card:hover {
    box-shadow: 0 4px 8px rgba(0,0,0,0.15), 0 2px 4px rgba(0,0,0,0.1);
}

.item-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 16px;
}

.item-title {
    font-size: 18px;
    font-weight: 500;
    color: #202124;
    margin: 0;
}

.grade-badge {
    padding: 4px 12px;
    border-radius: 16px;
    font-size: 12px;
    font-weight: 500;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    background: #e3f2fd;
    color: #1976d2;
}

.stream-badge {
    padding: 4px 12px;
    border-radius: 16px;
    font-size: 12px;
    font-weight: 500;
    color: white;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.item-info {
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

.item-actions {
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
    max-width: 500px;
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
}

.form-control:focus {
    outline: none;
    border-color: #1976d2;
    box-shadow: 0 0 0 2px rgba(25, 118, 210, 0.2);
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

.color-picker {
    width: 50px;
    height: 40px;
    border: 1px solid #dadce0;
    border-radius: 4px;
    cursor: pointer;
}
</style>

<style>
/* ===== CBC page polish (monochrome tokens) ===== */
.cbc-page { font-family: 'Roboto', 'Segoe UI', Arial, sans-serif; }

.cbc-head { margin: 0 0 18px; }
.cbc-breadcrumb {
    display: flex; align-items: center; flex-wrap: wrap; gap: 6px;
    margin-bottom: 10px; font-size: 12px; color: var(--mono-muted);
}
.cbc-breadcrumb a {
    display: inline-flex; align-items: center; gap: 4px;
    color: var(--mono-text-2); text-decoration: none;
}
.cbc-breadcrumb a:hover { color: var(--mono-text); text-decoration: underline; }
.cbc-breadcrumb .material-icons { font-size: 16px; }
.cbc-sep { color: var(--mono-muted); }
.cbc-current {
    display: inline-flex; align-items: center; gap: 4px;
    color: var(--mono-text); font-weight: 500;
}
.cbc-head-row {
    display: flex; align-items: flex-end; justify-content: space-between;
    gap: 16px; flex-wrap: wrap;
}
.cbc-title { margin: 0; font-size: 18px; font-weight: 600; line-height: 1.3; }
.cbc-sub { margin: 2px 0 0; font-size: 13px; color: var(--mono-muted); }
.cbc-summary { display: flex; flex-wrap: wrap; gap: 8px; }
.cbc-summary-item {
    display: flex; flex-direction: column; gap: 2px; min-width: 78px;
    padding: 8px 12px; background: var(--mono-surface);
    border: 1px solid var(--mono-border); border-radius: 8px;
}
.cbc-summary-item strong {
    font-size: 16px; font-weight: 600; line-height: 1.1; color: var(--mono-text);
}
.cbc-summary-item span {
    font-size: 11px; font-weight: 500; letter-spacing: 0.6px;
    text-transform: uppercase; color: var(--mono-muted);
}

/* Tabs */
.cbc-page .tabs-container {
    border: 1px solid var(--mono-border); border-radius: 10px; overflow: hidden;
}
.cbc-page .tabs-header {
    display: flex; gap: 4px; padding: 6px;
    border-bottom: 1px solid var(--mono-border);
}
.cbc-page .tab-button {
    display: inline-flex; align-items: center; gap: 6px;
    padding: 10px 16px; border-radius: 7px;
    font-size: 13px; font-weight: 500;
}
.cbc-page .tab-button .material-icons { font-size: 18px; margin-right: 0 !important; }
.cbc-page .tab-button:hover { background: var(--mono-hover) !important; color: var(--mono-text) !important; }
.cbc-page .tab-button.active:hover { background: var(--mono-solid) !important; color: var(--mono-on-solid) !important; }
.cbc-page .tab-content { padding: 20px; }
.cbc-page .tab-content h3 { font-size: 16px !important; font-weight: 600 !important; }
.modal .modal-title { font-size: 16px !important; font-weight: 600 !important; }
.cbc-page .tab-content > div:first-child p { font-size: 13px; }

/* Inline legacy colours inside the page */
.cbc-page [style*="#5f6368"], .cbc-page [style*="#202124"], .cbc-page [style*="#666"],
.modal [style*="#5f6368"], .modal [style*="#202124"], .modal [style*="#666"] { color: var(--mono-text-2) !important; }
.cbc-page [style*="#9aa0a6"], .modal [style*="#9aa0a6"] { color: var(--mono-muted) !important; }
.cbc-page [style*="border: 1px solid #e0e0e0"],
.modal [style*="border: 1px solid #e0e0e0"] { border-color: var(--mono-border) !important; }

/* Tables */
.cbc-page .table-container { border: 1px solid var(--mono-border); border-radius: 8px; overflow: auto; }
.cbc-page .material-table th {
    font-size: 11px; font-weight: 600; letter-spacing: 0.6px; text-transform: uppercase;
    padding: 10px 14px; white-space: nowrap;
}
.cbc-page .material-table td { padding: 10px 14px; font-size: 13px; vertical-align: middle; }
.cbc-page .grade-badge, .cbc-page .stream-badge {
    padding: 2px 8px; font-size: 11px; font-weight: 500; letter-spacing: 0.4px;
    background: var(--mono-surface-2) !important; color: var(--mono-text) !important;
    border: 1px solid var(--mono-border) !important; border-radius: 999px;
}
.cbc-page .table-actions .btn-sm {
    display: inline-flex; align-items: center; justify-content: center;
    width: 30px; height: 30px; padding: 0; border-radius: 6px;
}
.cbc-page .table-actions .btn-sm .material-icons { font-size: 16px; margin: 0; }
.cbc-page .table-actions .btn-primary {
    background: transparent !important; color: var(--mono-text) !important;
    border: 1px solid var(--mono-border-strong) !important;
}
.cbc-page .table-actions .btn-primary:hover {
    background: var(--mono-solid) !important; color: var(--mono-on-solid) !important;
}

/* Buttons */
.cbc-page .material-btn, .cbc-page .btn-sm { font-size: 13px; }
.cbc-page .material-btn .material-icons { font-size: 18px; }
.cbc-page .material-btn.outlined,
.modal .material-btn.outlined {
    background: transparent !important; color: var(--mono-text) !important;
    border: 1px solid var(--mono-border-strong) !important;
}
.cbc-page .material-btn.outlined:hover,
.modal .material-btn.outlined:hover {
    background: var(--mono-hover) !important; color: var(--mono-text) !important;
}

/* Notes, panels and promotion preview */
.cbc-note {
    display: flex; align-items: flex-start; gap: 12px;
    margin: 0 0 20px; padding: 14px 16px;
    background: var(--mono-surface-2); color: var(--mono-text-2);
    border: 1px solid var(--mono-border); border-left: 3px solid var(--mono-border-strong);
    border-radius: 8px; font-size: 13px;
}
.cbc-note .material-icons { font-size: 20px; color: var(--mono-text); }
.cbc-note strong { color: var(--mono-text); }
.cbc-note p { margin: 6px 0 0; font-size: 13px; line-height: 1.55; }
.cbc-panel {
    padding: 20px; background: var(--mono-surface);
    border: 1px solid var(--mono-border); border-radius: 10px;
}
.cbc-preview {
    margin-top: 20px; padding: 16px; background: var(--mono-surface-2);
    border: 1px solid var(--mono-border); border-left: 3px solid var(--mono-border-strong);
    border-radius: 8px;
}

@media (max-width: 900px) {
    .cbc-head-row { align-items: flex-start; }
    .cbc-summary { width: 100%; }
    .cbc-page .tabs-header { flex-wrap: nowrap; overflow-x: auto; }
    .cbc-page .tab-button { flex: 0 0 auto; white-space: nowrap; }
}
</style>

<div class="cbc-page">
<header class="cbc-head">
    <nav class="cbc-breadcrumb" aria-label="Breadcrumb">
        <a href="super_admin_dashboard.php">
            <span class="material-icons">home</span>
            <span>Dashboard</span>
        </a>
        <span class="material-icons cbc-sep">chevron_right</span>
        <span class="cbc-current">
            <span class="material-icons">school</span>
            <span>CBC Grades &amp; Streams</span>
        </span>
    </nav>
    <div class="cbc-head-row">
        <div class="cbc-head-text">
            <h2 class="cbc-title">CBC Grades &amp; Streams</h2>
            <p class="cbc-sub">Define competency-based grades, organise class streams and promote learners at year end.</p>
        </div>
        <div class="cbc-summary">
            <div class="cbc-summary-item"><strong><?php echo count($grades); ?></strong><span>Grades</span></div>
            <div class="cbc-summary-item"><strong><?php echo count($streams); ?></strong><span>Streams</span></div>
            <div class="cbc-summary-item"><strong><?php echo count($classes); ?></strong><span>Classes</span></div>
            <div class="cbc-summary-item"><strong><?php echo $cbc_total_students; ?></strong><span>Students</span></div>
        </div>
    </div>
</header>




<!-- Success/Error Messages -->
<?php if ($message): ?>
<div class="material-alert <?php echo $message_type; ?>">
    <span class="material-icons"><?php echo $message_type == 'success' ? 'check_circle' : 'error'; ?></span>
    <span><?php echo htmlspecialchars($message); ?></span>
</div>
<?php endif; ?>

<!-- Tabs Container -->
<div class="tabs-container">
    <div class="tabs-header">
        <button class="tab-button active" onclick="switchTab('grades')">
            <span class="material-icons" style="margin-right: 8px;">school</span>
            Grades Management
        </button>
        <button class="tab-button" onclick="switchTab('streams')">
            <span class="material-icons" style="margin-right: 8px;">stream</span>
            Streams Management
        </button>
        <button class="tab-button" onclick="switchTab('classes')">
            <span class="material-icons" style="margin-right: 8px;">class</span>
            Create Classes
        </button>
        <button class="tab-button" onclick="switchTab('promotion')">
            <span class="material-icons" style="margin-right: 8px;">trending_up</span>
            Student Promotion
        </button>
    </div>
    
    <!-- Grades Tab -->
    <div id="grades-tab" class="tab-content active">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
            <h3 style="margin: 0; font-size: 18px; font-weight: 500;">CBC Grades (PP1, PP2, 1-12)</h3>
            <div style="display: flex; gap: 12px;">
                <button onclick="exportGradesToExcel()" class="material-btn outlined">
                    <span class="material-icons">download</span>
                    <span>Export to Excel</span>
                </button>
                <button onclick="openAddGradeModal()" class="material-btn" style="background: #1976d2; color: white;">
                    <span class="material-icons">add</span>
                    <span>Add Grade</span>
                </button>
            </div>
        </div>
        
        <?php if (empty($grades)): ?>
        <div class="empty-state">
            <span class="material-icons">school</span>
            <h3 style="margin: 0 0 8px 0; font-size: 18px; font-weight: 500;">No Grades Found</h3>
            <p style="margin: 0 0 20px 0;">Start by adding your first CBC grade.</p>
            <button onclick="openAddGradeModal()" class="material-btn" style="background: #1976d2; color: white; padding: 8px 16px; font-size: 14px;">
                <span class="material-icons" style="font-size: 18px;">add</span>
                <span>Add First Grade</span>
            </button>
        </div>
        <?php else: ?>
        <div class="table-container">
            <table class="material-table">
                <thead>
                    <tr>
                        <th style="width: 15%;">Grade Number</th>
                        <th style="width: 25%;">Grade Name</th>
                        <th style="width: 40%;">Description</th>
                        <th style="width: 20%;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($grades as $grade): ?>
                    <tr>
                        <td>
                            <span class="grade-badge">
                                <?php 
                                if ($grade['grade_number'] == -1) {
                                    echo 'PP1';
                                } elseif ($grade['grade_number'] == 0) {
                                    echo 'PP2';
                                } else {
                                    echo 'Grade ' . $grade['grade_number'];
                                }
                                ?>
                            </span>
                        </td>
                        <td>
                            <strong><?php echo htmlspecialchars($grade['grade_name']); ?></strong>
                        </td>
                        <td>
                            <span style="color: #5f6368;">
                                <?php echo $grade['description'] ? htmlspecialchars($grade['description']) : 'No description'; ?>
                            </span>
                        </td>
                        <td>
                            <div class="table-actions">
                                <button onclick="viewGrade(<?php echo $grade['id']; ?>)" class="btn-sm btn-success" title="View Grade">
                                    <span class="material-icons">visibility</span>
                                </button>
                                <button onclick="editGrade(<?php echo $grade['id']; ?>)" class="btn-sm btn-primary" title="Edit Grade">
                                    <span class="material-icons">edit</span>
                                </button>
                                <button onclick="deleteGrade(<?php echo $grade['id']; ?>, '<?php echo htmlspecialchars($grade['grade_name']); ?>')" class="btn-sm btn-danger" title="Delete Grade">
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
    
    <!-- Streams Tab -->
    <div id="streams-tab" class="tab-content">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
            <h3 style="margin: 0; font-size: 18px; font-weight: 500;">Class Streams</h3>
            <div style="display: flex; gap: 12px;">
                <button onclick="exportStreamsToExcel()" class="material-btn outlined">
                    <span class="material-icons">download</span>
                    <span>Export to Excel</span>
                </button>
                <button onclick="openAddStreamModal()" class="material-btn" style="background: #1976d2; color: white;">
                    <span class="material-icons">add</span>
                    <span>Add Stream</span>
                </button>
            </div>
        </div>
        
        <?php if (empty($streams)): ?>
        <div class="empty-state">
            <span class="material-icons">stream</span>
            <h3 style="margin: 0 0 8px 0; font-size: 18px; font-weight: 500;">No Streams Found</h3>
            <p style="margin: 0 0 20px 0;">Start by adding your first class stream.</p>
            <button onclick="openAddStreamModal()" class="material-btn" style="background: #1976d2; color: white;">
                <span class="material-icons">add</span>
                <span>Add First Stream</span>
            </button>
        </div>
        <?php else: ?>
        <div class="table-container">
            <table class="material-table">
                <thead>
                    <tr>
                        <th style="width: 25%;">Stream Name</th>
                        <th style="width: 15%;">Color</th>
                        <th style="width: 45%;">Description</th>
                        <th style="width: 15%;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($streams as $stream): ?>
                    <tr>
                        <td>
                            <strong><?php echo htmlspecialchars($stream['stream_name']); ?> Stream</strong>
                        </td>
                        <td>
                            <div style="display: flex; align-items: center; gap: 8px;">
                                <div style="width: 20px; height: 20px; border-radius: 4px; background-color: <?php echo htmlspecialchars($stream['stream_color']); ?>; border: 1px solid #e0e0e0;"></div>
                                <span class="stream-badge" style="background-color: <?php echo htmlspecialchars($stream['stream_color']); ?>20; color: <?php echo htmlspecialchars($stream['stream_color']); ?>; border: 1px solid <?php echo htmlspecialchars($stream['stream_color']); ?>40;">
                                    <?php echo htmlspecialchars($stream['stream_name']); ?>
                                </span>
                            </div>
                        </td>
                        <td>
                            <span style="color: #5f6368;">
                                <?php echo $stream['description'] ? htmlspecialchars($stream['description']) : 'No description'; ?>
                            </span>
                        </td>
                        <td>
                            <div class="table-actions">
                                <button onclick="viewStream(<?php echo $stream['id']; ?>)" class="btn-sm btn-success" title="View Stream">
                                    <span class="material-icons">visibility</span>
                                </button>
                                <button onclick="editStream(<?php echo $stream['id']; ?>)" class="btn-sm btn-primary" title="Edit Stream">
                                    <span class="material-icons">edit</span>
                                </button>
                                <button onclick="deleteStream(<?php echo $stream['id']; ?>, '<?php echo htmlspecialchars($stream['stream_name']); ?>')" class="btn-sm btn-danger" title="Delete Stream">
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
    
    <!-- Classes Tab -->
    <div id="classes-tab" class="tab-content">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
            <div style="display: flex; align-items: center; gap: 16px;">
                <h3 style="margin: 0; font-size: 18px; font-weight: 500;">Created Classes</h3>
                <div id="bulkActionsBar" style="display: none; align-items: center; gap: 12px;">
                    <span id="selectedCount" style="color: #5f6368; font-size: 14px;">0 selected</span>
                    <button onclick="bulkDeleteClasses()" class="material-btn" style="background: #d32f2f; color: white;">
                        <span class="material-icons">delete</span>
                        <span>Delete Selected</span>
                    </button>
                    <button onclick="clearSelection()" class="material-btn outlined" style="border-color: #5f6368; color: #5f6368;">
                        <span class="material-icons">close</span>
                        <span>Clear</span>
                    </button>
                </div>
            </div>
            <div style="display: flex; gap: 12px;">
                <button onclick="exportClassesToExcel()" class="material-btn outlined">
                    <span class="material-icons">download</span>
                    <span>Export to Excel</span>
                </button>
                <button onclick="openAddClassModal()" class="material-btn" style="background: #1976d2; color: white;">
                    <span class="material-icons">add</span>
                    <span>Create Class</span>
                </button>
            </div>
        </div>
        
        <?php if (empty($classes)): ?>
        <div class="empty-state">
            <span class="material-icons">class</span>
            <h3 style="margin: 0 0 8px 0; font-size: 18px; font-weight: 500;">No Classes Found</h3>
            <p style="margin: 0 0 20px 0;">Create classes by combining grades and streams.</p>
            <button onclick="openAddClassModal()" class="material-btn" style="background: #1976d2; color: white;">
                <span class="material-icons">add</span>
                <span>Create First Class</span>
            </button>
        </div>
        <?php else: ?>
        <div class="table-container">
            <table class="material-table">
                <thead>
                    <tr>
                        <th style="width: 50px;">
                            <input type="checkbox" id="selectAll" onchange="toggleSelectAll(this)" style="cursor: pointer; width: 18px; height: 18px;">
                        </th>
                        <th style="width: 25%;">Class Name</th>
                        <th style="width: 12%;">Grade</th>
                        <th style="width: 12%;">Stream</th>
                        <th style="width: 12%;">Students</th>
                        <th style="width: 20%;">Class Teacher</th>
                        <th style="width: 10%;">Year</th>
                        <th style="width: 15%;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($classes as $class): ?>
                    <tr>
                        <td>
                            <input type="checkbox" class="class-checkbox" value="<?php echo $class['id']; ?>" 
                                   data-class-name="<?php echo htmlspecialchars($class['class_name']); ?>"
                                   data-student-count="<?php echo $class['student_count']; ?>"
                                   onchange="updateBulkActions()" 
                                   style="cursor: pointer; width: 18px; height: 18px;">
                        </td>
                        <td>
                            <strong><?php echo htmlspecialchars($class['class_name']); ?></strong>
                        </td>
                        <td>
                            <span class="grade-badge">
                                <?php 
                                $grade_level = $class['grade_level'];
                                if ($grade_level == 'PP1' || $grade_level == 'PP2') {
                                    echo $grade_level;
                                } else {
                                    echo htmlspecialchars($grade_level);
                                }
                                ?>
                            </span>
                        </td>
                        <td>
                            <span style="color: #5f6368;"><?php echo htmlspecialchars($class['stream_name']); ?></span>
                        </td>
                        <td>
                            <div style="display: flex; align-items: center; gap: 4px;">
                                <span class="material-icons" style="font-size: 16px; color: #5f6368;">groups</span>
                                <span><?php echo $class['student_count']; ?>/<?php echo $class['capacity']; ?></span>
                            </div>
                        </td>
                        <td>
                            <div style="display: flex; align-items: center; gap: 4px;">
                                <span class="material-icons" style="font-size: 16px; color: #5f6368;">person</span>
                                <span style="color: <?php echo $class['teacher_name'] ? '#202124' : '#9aa0a6'; ?>;">
                                    <?php echo $class['teacher_name'] ? htmlspecialchars($class['teacher_name']) : 'Not assigned'; ?>
                                </span>
                            </div>
                        </td>
                        <td>
                            <span style="color: #5f6368;"><?php echo htmlspecialchars($class['academic_year']); ?></span>
                        </td>
                        <td>
                            <div class="table-actions">
                                <button onclick="viewClass(<?php echo $class['id']; ?>)" class="btn-sm btn-success" title="View Class">
                                    <span class="material-icons">visibility</span>
                                </button>
                                <button onclick="editClass(<?php echo $class['id']; ?>)" class="btn-sm btn-primary" title="Edit Class">
                                    <span class="material-icons">edit</span>
                                </button>
                                <button onclick="deleteClass(<?php echo $class['id']; ?>, '<?php echo htmlspecialchars($class['class_name']); ?>')" class="btn-sm btn-danger" title="Delete Class">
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
    
    <!-- Student Promotion Tab -->
    <div id="promotion-tab" class="tab-content">
        <div style="margin-bottom: 30px;">
            <h3 style="margin: 0 0 8px 0; font-size: 18px; font-weight: 500;">Student Promotion & Graduation</h3>
            <p style="margin: 0; color: #5f6368; font-size: 14px;">Promote students to the next grade level at the end of academic year</p>
        </div>
        
        <div class="cbc-note">
            <span class="material-icons">info</span>
            <div>
                <strong>Important:</strong>
                <p>
                    This action will move students from their current grade to the next grade.
                    <strong>Students in the final grade will be marked as graduated (Alumni)</strong> when there is no higher grade to promote to.
                    This action cannot be undone easily.
                </p>
            </div>
        </div>
        
        <form method="POST" id="promotionForm" onsubmit="return confirmPromotion()">
            <input type="hidden" name="action" value="promote_students">
            
            <div class="cbc-panel" style="margin-bottom: 24px;">
                <h4 style="margin: 0 0 20px 0; font-size: 16px; font-weight: 600;">Promotion Settings</h4>
                
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 20px;">
                    <div class="form-group">
                        <label style="display: block; font-weight: 500; margin-bottom: 8px; color: #202124;">Select Grade to Promote *</label>
                        <select name="from_grade_id" id="fromGradeSelect" class="form-control" required onchange="loadPromotionPreview()">
                            <option value="">Select Grade</option>
                            <?php
                            $grades_list = $db->query("SELECT * FROM cbc_grades ORDER BY grade_number")->fetchAll(PDO::FETCH_ASSOC);
                            foreach ($grades_list as $grade):
                            ?>
                            <option value="<?php echo $grade['id']; ?>" data-grade-name="<?php echo htmlspecialchars($grade['grade_name']); ?>">
                                <?php echo htmlspecialchars($grade['grade_name']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                        <small style="color: #5f6368; font-size: 12px;">Students from this grade will be promoted</small>
                    </div>
                    
                    <div class="form-group">
                        <label style="display: block; font-weight: 500; margin-bottom: 8px; color: #202124;">Academic Year *</label>
                        <select name="academic_year_id" class="form-control" required>
                            <option value="">Select Academic Year</option>
                            <?php
                            $years = $db->query("SELECT * FROM academic_years ORDER BY year_name DESC")->fetchAll(PDO::FETCH_ASSOC);
                            foreach ($years as $year):
                            ?>
                            <option value="<?php echo $year['id']; ?>"><?php echo htmlspecialchars($year['year_name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <small style="color: #5f6368; font-size: 12px;">Academic year being completed</small>
                    </div>
                </div>
                
                <div id="promotionPreview" style="margin-top: 24px; display: none;">
                    <div class="cbc-preview" style="margin-top: 0;">
                        <h5 style="margin: 0 0 12px 0; font-size: 14px; font-weight: 600;">Promotion Preview</h5>
                        <div id="previewContent"></div>
                    </div>
                </div>
            </div>
            
            <div style="display: flex; gap: 12px; justify-content: flex-end;">
                <button type="button" onclick="resetPromotionForm()" class="material-btn outlined">
                    <span class="material-icons">refresh</span>
                    Reset
                </button>
                <button type="submit" class="material-btn" style="background: #2e7d32; color: white;">
                    <span class="material-icons">trending_up</span>
                    Promote Students
                </button>
            </div>
        </form>
        
        <!-- Promotion History -->
        <div style="margin-top: 40px;">
            <h4 style="margin: 0 0 16px 0; font-size: 16px; font-weight: 600;">Recent Promotions</h4>
            <div class="cbc-panel">
                <p style="text-align: center; color: #9aa0a6; padding: 20px; margin: 0;">
                    <span class="material-icons" style="font-size: 48px; display: block; margin-bottom: 8px;">history</span>
                    Promotion history will appear here
                </p>
            </div>
        </div>
    </div>
</div>
</div><!-- /cbc-page -->

<!-- Add/Edit Grade Modal -->
<div id="gradeModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title" id="gradeModalTitle">Add New Grade</h3>
            <button onclick="closeGradeModal()" class="close-btn">
                <span class="material-icons">close</span>
            </button>
        </div>
        
        <form id="gradeForm" method="POST">
            <input type="hidden" name="action" id="gradeFormAction" value="add_grade">
            <input type="hidden" name="grade_id" id="gradeId">
            <input type="hidden" name="current_tab" value="grades">
            
            <!-- Grade Type Selection -->
            <div class="form-group">
                <label>Grade Type</label>
                <div class="radio-group">
                    <div class="radio-option">
                        <input type="radio" name="grade_type" id="grade_type_regular" value="regular" checked onchange="toggleGradeType()">
                        <label for="grade_type_regular">
                            <span class="radio-button"></span>
                            <span class="radio-label">
                                <strong>Regular Grades (1-12)</strong>
                                <small>Primary and Secondary education grades</small>
                            </span>
                        </label>
                    </div>
                    <div class="radio-option">
                        <input type="radio" name="grade_type" id="grade_type_preprimary" value="preprimary" onchange="toggleGradeType()">
                        <label for="grade_type_preprimary">
                            <span class="radio-button"></span>
                            <span class="radio-label">
                                <strong>Pre-Primary (PP1, PP2)</strong>
                                <small>Early childhood development levels</small>
                            </span>
                        </label>
                    </div>
                </div>
            </div>
            
            <!-- Regular Grades Section -->
            <div id="regularGradeSection">
                <div class="form-group">
                    <label for="grade_name">Grade Name</label>
                    <input type="text" name="grade_name" id="grade_name" class="form-control" 
                           placeholder="e.g., Grade 1, Grade 2" required>
                </div>
                
                <div class="form-group">
                    <label for="grade_number">Grade Number</label>
                    <input type="number" name="grade_number" id="grade_number" class="form-control" 
                           min="1" max="12" placeholder="1-12" required>
                </div>
            </div>
            
            <!-- Pre-Primary Section -->
            <div id="preprimarySection" style="display: none;">
                <div class="form-group">
                    <label for="pp_level">Pre-Primary Level</label>
                    <select name="pp_level" id="pp_level" class="form-control">
                        <option value="">Select Pre-Primary Level</option>
                        <option value="PP1">PP1 - Pre-Primary 1 (Age 4-5)</option>
                        <option value="PP2">PP2 - Pre-Primary 2 (Age 5-6)</option>
                    </select>
                </div>
            </div>
            
            <div class="form-group">
                <label for="grade_description">Description (Optional)</label>
                <textarea name="description" id="grade_description" class="form-control" 
                          rows="3" placeholder="Brief description of this grade level"></textarea>
            </div>
            
            <div class="form-actions">
                <button type="button" onclick="closeGradeModal()" class="material-btn outlined">
                    Cancel
                </button>
                <button type="submit" class="material-btn" style="background: #1976d2; color: white;">
                    <span class="material-icons">save</span>
                    <span id="gradeSubmitText">Add Grade</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Add/Edit Stream Modal -->
<div id="streamModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title" id="streamModalTitle">Add New Stream</h3>
            <button onclick="closeStreamModal()" class="close-btn">
                <span class="material-icons">close</span>
            </button>
        </div>
        
        <form id="streamForm" method="POST">
            <input type="hidden" name="action" id="streamFormAction" value="add_stream">
            <input type="hidden" name="stream_id" id="streamId">
            <input type="hidden" name="current_tab" value="streams">
            
            <div class="form-group">
                <label for="stream_name">Stream Name</label>
                <input type="text" name="stream_name" id="stream_name" class="form-control" 
                       placeholder="e.g., Red, Blue, Green, East, West" required>
            </div>
            
            <div class="form-group">
                <label for="stream_color">Stream Color</label>
                <input type="color" name="stream_color" id="stream_color" class="color-picker" 
                       value="#1976d2" required>
            </div>
            
            <div class="form-group">
                <label for="stream_description">Description (Optional)</label>
                <textarea name="description" id="stream_description" class="form-control" 
                          rows="3" placeholder="Brief description of this stream"></textarea>
            </div>
            
            <div class="form-actions">
                <button type="button" onclick="closeStreamModal()" class="material-btn outlined">
                    Cancel
                </button>
                <button type="submit" class="material-btn" style="background: #1976d2; color: white;">
                    <span class="material-icons">save</span>
                    <span id="streamSubmitText">Add Stream</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Add Class Modal -->
<div id="classModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title">Create New Class</h3>
            <button onclick="closeClassModal()" class="close-btn">
                <span class="material-icons">close</span>
            </button>
        </div>
        
        <form id="classForm" method="POST">
            <input type="hidden" name="action" value="add_class">
            <input type="hidden" name="current_tab" value="classes">
            
            <div class="form-group">
                <label for="grade_id">Select Grade</label>
                <select name="grade_id" id="grade_id" class="form-control" required>
                    <option value="">Choose a grade</option>
                    <?php foreach ($grades as $grade): ?>
                    <option value="<?php echo $grade['id']; ?>">
                        <?php echo htmlspecialchars($grade['grade_name']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="form-group">
                <label for="stream_id">Select Stream</label>
                <select name="stream_id" id="stream_id" class="form-control" required>
                    <option value="">Choose a stream</option>
                    <?php foreach ($streams as $stream): ?>
                    <option value="<?php echo $stream['id']; ?>">
                        <?php echo htmlspecialchars($stream['stream_name']); ?> Stream
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="form-group">
                <label for="class_capacity">Class Capacity</label>
                <input type="number" name="capacity" id="class_capacity" class="form-control" 
                       min="1" max="50" value="35" required>
            </div>
            
            <div class="form-group">
                <label for="class_academic_year">Academic Year</label>
                <input type="text" name="academic_year" id="class_academic_year" class="form-control" 
                       value="<?php echo date('Y'); ?>" required>
            </div>
            
            <div class="form-group">
                <label for="class_teacher_id">Class Teacher (Optional)</label>
                <select name="class_teacher_id" id="class_teacher_id" class="form-control">
                    <option value="">Select Class Teacher</option>
                    <?php foreach ($teachers as $teacher): ?>
                    <option value="<?php echo $teacher['id']; ?>">
                        <?php echo htmlspecialchars($teacher['full_name'] . ' (' . $teacher['teacher_id'] . ')'); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="form-actions">
                <button type="button" onclick="closeClassModal()" class="material-btn outlined">
                    Cancel
                </button>
                <button type="submit" class="material-btn" style="background: #1976d2; color: white;">
                    <span class="material-icons">save</span>
                    <span>Create Class</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Class Modal -->
<div id="editClassModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title">Edit Class</h3>
            <button onclick="closeEditClassModal()" class="close-btn">
                <span class="material-icons">close</span>
            </button>
        </div>
        
        <form id="editClassForm" method="POST">
            <input type="hidden" name="action" value="update_class">
            <input type="hidden" name="class_id" id="edit_class_id">
            <input type="hidden" name="current_tab" value="classes">
            
            <div class="form-group">
                <label>Class Name</label>
                <input type="text" id="edit_class_name" class="form-control" readonly style="background: #f5f5f5;">
            </div>
            
            <div class="form-group">
                <label for="edit_class_capacity">Class Capacity</label>
                <input type="number" name="capacity" id="edit_class_capacity" class="form-control" 
                       min="1" max="50" required>
            </div>
            
            <div class="form-group">
                <label for="edit_class_academic_year">Academic Year</label>
                <input type="text" name="academic_year" id="edit_class_academic_year" class="form-control" required>
            </div>
            
            <div class="form-group">
                <label for="edit_class_teacher_id">Class Teacher</label>
                <select name="class_teacher_id" id="edit_class_teacher_id" class="form-control">
                    <option value="">Select Class Teacher</option>
                    <?php foreach ($teachers as $teacher): ?>
                    <option value="<?php echo $teacher['id']; ?>">
                        <?php echo htmlspecialchars($teacher['full_name'] . ' (' . $teacher['teacher_id'] . ')'); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="form-actions">
                <button type="button" onclick="closeEditClassModal()" class="material-btn outlined">
                    Cancel
                </button>
                <button type="submit" class="material-btn" style="background: #1976d2; color: white;">
                    <span class="material-icons">save</span>
                    <span>Update Class</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- View Class Modal -->
<div id="viewClassModal" class="modal">
    <div class="modal-content" style="max-width: 700px;">
        <div class="modal-header">
            <h3 class="modal-title">Class Details</h3>
            <button onclick="closeViewClassModal()" class="close-btn">
                <span class="material-icons">close</span>
            </button>
        </div>
        
        <div id="classDetailsContent">
            <!-- Class details will be loaded here -->
        </div>
        
        <div class="form-actions">
            <button type="button" onclick="closeViewClassModal()" class="material-btn outlined">
                Close
            </button>
        </div>
    </div>
</div>

<!-- View Grade Modal -->
<div id="viewGradeModal" class="modal">
    <div class="modal-content" style="max-width: 600px;">
        <div class="modal-header">
            <h3 class="modal-title">Grade Details</h3>
            <button onclick="closeViewGradeModal()" class="close-btn">
                <span class="material-icons">close</span>
            </button>
        </div>
        
        <div id="gradeDetailsContent">
            <!-- Grade details will be loaded here -->
        </div>
        
        <div class="form-actions">
            <button type="button" onclick="closeViewGradeModal()" class="material-btn outlined">
                Close
            </button>
        </div>
    </div>
</div>

<!-- View Stream Modal -->
<div id="viewStreamModal" class="modal">
    <div class="modal-content" style="max-width: 600px;">
        <div class="modal-header">
            <h3 class="modal-title">Stream Details</h3>
            <button onclick="closeViewStreamModal()" class="close-btn">
                <span class="material-icons">close</span>
            </button>
        </div>
        
        <div id="streamDetailsContent">
            <!-- Stream details will be loaded here -->
        </div>
        
        <div class="form-actions">
            <button type="button" onclick="closeViewStreamModal()" class="material-btn outlined">
                Close
            </button>
        </div>
    </div>
</div>

<!-- Delete Confirmation Modal -->
<div id="deleteModal" class="modal">
    <div class="modal-content" style="max-width: 400px;">
        <div class="modal-header">
            <h3 class="modal-title">Confirm Delete</h3>
            <button onclick="closeDeleteModal()" class="close-btn">
                <span class="material-icons">close</span>
            </button>
        </div>
        
        <p style="margin-bottom: 20px; color: #5f6368;">
            Are you sure you want to delete <strong id="deleteItemName"></strong>? 
            This action cannot be undone.
        </p>
        
        <form id="deleteForm" method="POST">
            <input type="hidden" name="action" id="deleteAction">
            <input type="hidden" name="grade_id" id="deleteGradeId">
            <input type="hidden" name="stream_id" id="deleteStreamId">
            <input type="hidden" name="class_id" id="deleteClassId">
            
            <div class="form-actions">
                <button type="button" onclick="closeDeleteModal()" class="material-btn outlined">
                    Cancel
                </button>
                <button type="submit" class="material-btn" style="background: #d32f2f; color: white;">
                    <span class="material-icons">delete</span>
                    <span>Delete</span>
                </button>
            </div>
        </form>
    </div>
</div>

<script>
// Test if JavaScript is working
console.log('JavaScript loaded successfully');

// Wait for DOM to be ready
document.addEventListener('DOMContentLoaded', function() {
    console.log('DOM loaded, checking tabs...');
    
    // Check if tab elements exist
    const tabButtons = document.querySelectorAll('.tab-button');
    const tabContents = document.querySelectorAll('.tab-content');
    
    console.log('Found', tabButtons.length, 'tab buttons');
    console.log('Found', tabContents.length, 'tab contents');
    
    // Add click event listeners as backup
    tabButtons.forEach((button, index) => {
        button.addEventListener('click', function(e) {
            console.log('Tab button clicked:', this);
            e.preventDefault();
            const onclick = this.getAttribute('onclick');
            console.log('Onclick attribute:', onclick);
            if (onclick) {
                const match = onclick.match(/switchTab\('(.+?)'\)/);
                if (match) {
                    console.log('Calling switchTab with:', match[1]);
                    switchTab(match[1]);
                } else {
                    console.error('Could not parse onclick:', onclick);
                }
            } else {
                console.error('No onclick attribute found');
            }
        });
    });
});

// Tab switching functionality
function switchTab(tabName) {
    console.log('Switching to tab:', tabName);
    
    // Hide all tab contents
    document.querySelectorAll('.tab-content').forEach(tab => {
        tab.classList.remove('active');
    });
    
    // Remove active class from all tab buttons
    document.querySelectorAll('.tab-button').forEach(btn => {
        btn.classList.remove('active');
    });
    
    // Show selected tab content
    const targetTab = document.getElementById(tabName + '-tab');
    if (targetTab) {
        targetTab.classList.add('active');
        console.log('Activated tab:', tabName + '-tab');
    } else {
        console.error('Tab not found:', tabName + '-tab');
    }
    
    // Add active class to clicked tab button
    const targetButton = document.querySelector(`[onclick="switchTab('${tabName}')"]`);
    if (targetButton) {
        targetButton.classList.add('active');
        console.log('Activated button for:', tabName);
    } else {
        console.error('Button not found for:', tabName);
    }
    
    // Save current tab to localStorage for persistence
    localStorage.setItem('classes_current_tab', tabName);
    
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
        activeTab = localStorage.getItem('classes_current_tab');
    }
    
    // Default to 'grades' tab if nothing found
    if (!activeTab || !['grades', 'streams', 'classes', 'promotion'].includes(activeTab)) {
        activeTab = 'grades';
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
    localStorage.setItem('classes_current_tab', tabName);
    
    // Update URL
    const url = new URL(window.location);
    url.searchParams.set('tab', tabName);
    window.history.replaceState({}, '', url);
}

// Grade modal functions
function openAddGradeModal() {
    console.log('Opening add grade modal');
    const modal = document.getElementById('gradeModal');
    if (modal) {
        document.getElementById('gradeModalTitle').textContent = 'Add New Grade';
        document.getElementById('gradeFormAction').value = 'add_grade';
        document.getElementById('gradeSubmitText').textContent = 'Add Grade';
        document.getElementById('gradeForm').reset();
        
        // Reset to regular grades by default
        document.getElementById('grade_type_regular').checked = true;
        toggleGradeType();
        
        modal.classList.add('show');
    } else {
        console.error('Grade modal not found');
    }
}

function toggleGradeType() {
    const regularSection = document.getElementById('regularGradeSection');
    const preprimarySection = document.getElementById('preprimarySection');
    const gradeNameInput = document.getElementById('grade_name');
    const gradeNumberInput = document.getElementById('grade_number');
    const ppLevelSelect = document.getElementById('pp_level');
    
    if (document.getElementById('grade_type_regular').checked) {
        // Show regular grades section
        regularSection.style.display = 'block';
        preprimarySection.style.display = 'none';
        
        // Make regular fields required
        gradeNameInput.required = true;
        gradeNumberInput.required = true;
        ppLevelSelect.required = false;
        
        // Clear pre-primary selection
        ppLevelSelect.value = '';
        
    } else if (document.getElementById('grade_type_preprimary').checked) {
        // Show pre-primary section
        regularSection.style.display = 'none';
        preprimarySection.style.display = 'block';
        
        // Make pre-primary fields required
        gradeNameInput.required = false;
        gradeNumberInput.required = false;
        ppLevelSelect.required = true;
        
        // Clear regular fields
        gradeNameInput.value = '';
        gradeNumberInput.value = '';
    }
}

// Add form validation before submission
document.getElementById('gradeForm').addEventListener('submit', function(e) {
    const gradeType = document.querySelector('input[name="grade_type"]:checked').value;
    
    if (gradeType === 'preprimary') {
        const ppLevel = document.getElementById('pp_level').value;
        if (!ppLevel) {
            e.preventDefault();
            alert('Please select a Pre-Primary level.');
            return false;
        }
    } else {
        const gradeName = document.getElementById('grade_name').value.trim();
        const gradeNumber = document.getElementById('grade_number').value;
        
        if (!gradeName || !gradeNumber || gradeNumber < 1 || gradeNumber > 12) {
            e.preventDefault();
            alert('Please provide valid grade name and number (1-12).');
            return false;
        }
    }
});

function editGrade(gradeId) {
    const grades = <?php echo json_encode($grades); ?>;
    const grade = grades.find(g => g.id == gradeId);
    
    if (grade) {
        document.getElementById('gradeModalTitle').textContent = 'Edit Grade';
        document.getElementById('gradeFormAction').value = 'update_grade';
        document.getElementById('gradeSubmitText').textContent = 'Update Grade';
        document.getElementById('gradeId').value = gradeId;
        document.getElementById('grade_description').value = grade.description || '';
        
        // Determine if this is a pre-primary or regular grade
        if (grade.grade_number <= 0) {
            // Pre-primary grade
            document.getElementById('grade_type_preprimary').checked = true;
            document.getElementById('pp_level').value = grade.grade_name;
        } else {
            // Regular grade
            document.getElementById('grade_type_regular').checked = true;
            document.getElementById('grade_name').value = grade.grade_name;
            document.getElementById('grade_number').value = grade.grade_number;
        }
        
        // Update form sections visibility
        toggleGradeType();
        
        document.getElementById('gradeModal').classList.add('show');
    }
}

function deleteGrade(gradeId, gradeName) {
    document.getElementById('deleteItemName').textContent = gradeName;
    document.getElementById('deleteAction').value = 'delete_grade';
    document.getElementById('deleteGradeId').value = gradeId;
    document.getElementById('deleteStreamId').value = '';
    
    // Add current tab to delete form
    let tabInput = document.getElementById('deleteCurrentTab');
    if (!tabInput) {
        tabInput = document.createElement('input');
        tabInput.type = 'hidden';
        tabInput.name = 'current_tab';
        tabInput.id = 'deleteCurrentTab';
        document.getElementById('deleteForm').appendChild(tabInput);
    }
    tabInput.value = getCurrentTab();
    
    document.getElementById('deleteModal').classList.add('show');
}

function closeGradeModal() {
    document.getElementById('gradeModal').classList.remove('show');
}

// Stream modal functions
function openAddStreamModal() {
    console.log('Opening add stream modal');
    const modal = document.getElementById('streamModal');
    if (modal) {
        document.getElementById('streamModalTitle').textContent = 'Add New Stream';
        document.getElementById('streamFormAction').value = 'add_stream';
        document.getElementById('streamSubmitText').textContent = 'Add Stream';
        document.getElementById('streamForm').reset();
        document.getElementById('stream_color').value = '#1976d2';
        modal.classList.add('show');
        console.log('Stream modal opened');
    } else {
        console.error('Stream modal not found');
    }
}

function editStream(streamId) {
    const streams = <?php echo json_encode($streams); ?>;
    const stream = streams.find(s => s.id == streamId);
    
    if (stream) {
        document.getElementById('streamModalTitle').textContent = 'Edit Stream';
        document.getElementById('streamFormAction').value = 'update_stream';
        document.getElementById('streamSubmitText').textContent = 'Update Stream';
        document.getElementById('streamId').value = streamId;
        document.getElementById('stream_name').value = stream.stream_name;
        document.getElementById('stream_color').value = stream.stream_color;
        document.getElementById('stream_description').value = stream.description || '';
        document.getElementById('streamModal').classList.add('show');
    }
}

function deleteStream(streamId, streamName) {
    document.getElementById('deleteItemName').textContent = streamName + ' Stream';
    document.getElementById('deleteAction').value = 'delete_stream';
    document.getElementById('deleteStreamId').value = streamId;
    document.getElementById('deleteGradeId').value = '';
    
    // Add current tab to delete form
    let tabInput = document.getElementById('deleteCurrentTab');
    if (!tabInput) {
        tabInput = document.createElement('input');
        tabInput.type = 'hidden';
        tabInput.name = 'current_tab';
        tabInput.id = 'deleteCurrentTab';
        document.getElementById('deleteForm').appendChild(tabInput);
    }
    tabInput.value = getCurrentTab();
    
    document.getElementById('deleteModal').classList.add('show');
}

function closeStreamModal() {
    document.getElementById('streamModal').classList.remove('show');
}

// Class modal functions
function openAddClassModal() {
    console.log('Opening add class modal');
    const modal = document.getElementById('classModal');
    if (modal) {
        document.getElementById('classForm').reset();
        document.getElementById('class_academic_year').value = '<?php echo date('Y'); ?>';
        modal.classList.add('show');
        console.log('Class modal opened');
    } else {
        console.error('Class modal not found');
    }
}

function viewClass(classId) {
    // Fetch class details and students via AJAX
    fetch(`classes.php?ajax=get_class_students&class_id=${classId}`)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                const classInfo = data.class_info;
                const students = data.students;
                
                let studentsHtml = '';
                if (students.length > 0) {
                    studentsHtml = `
                        <div style="margin-top: 24px;">
                            <h4 style="margin: 0 0 16px 0; font-size: 16px; font-weight: 600; color: #2e7d32; display: flex; align-items: center; gap: 8px;">
                                <span class="material-icons">groups</span>
                                Students in this Class (${students.length})
                            </h4>
                            <div style="max-height: 300px; overflow-y: auto; border: 1px solid #e0e0e0; border-radius: 8px;">
                                <table style="width: 100%; border-collapse: collapse;">
                                    <thead style="position: sticky; top: 0; background: #f5f5f5; z-index: 1;">
                                        <tr>
                                            <th style="padding: 12px; text-align: left; font-size: 12px; font-weight: 600; border-bottom: 2px solid #e0e0e0;">#</th>
                                            <th style="padding: 12px; text-align: left; font-size: 12px; font-weight: 600; border-bottom: 2px solid #e0e0e0;">Admission No</th>
                                            <th style="padding: 12px; text-align: left; font-size: 12px; font-weight: 600; border-bottom: 2px solid #e0e0e0;">Student Name</th>
                                            <th style="padding: 12px; text-align: left; font-size: 12px; font-weight: 600; border-bottom: 2px solid #e0e0e0;">Gender</th>
                                            <th style="padding: 12px; text-align: left; font-size: 12px; font-weight: 600; border-bottom: 2px solid #e0e0e0;">Type</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                    `;
                    
                    students.forEach((student, index) => {
                        studentsHtml += `
                            <tr style="border-bottom: 1px solid #f0f0f0;">
                                <td style="padding: 10px; font-size: 13px;">${index + 1}</td>
                                <td style="padding: 10px; font-size: 13px; font-weight: 600; color: #2e7d32;">${student.admission_number}</td>
                                <td style="padding: 10px; font-size: 13px;">${student.first_name} ${student.last_name}</td>
                                <td style="padding: 10px; font-size: 13px;">${student.gender}</td>
                                <td style="padding: 10px; font-size: 13px;">
                                    <span style="padding: 4px 8px; background: ${student.student_type === 'Boarding' ? '#e3f2fd' : '#f1f8e9'}; color: ${student.student_type === 'Boarding' ? '#1976d2' : '#558b2f'}; border-radius: 12px; font-size: 11px; font-weight: 500;">
                                        ${student.student_type}
                                    </span>
                                </td>
                            </tr>
                        `;
                    });
                    
                    studentsHtml += `
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    `;
                } else {
                    studentsHtml = `
                        <div style="margin-top: 24px; text-align: center; padding: 40px; background: #f5f5f5; border-radius: 8px;">
                            <span class="material-icons" style="font-size: 48px; color: #e0e0e0; display: block; margin-bottom: 12px;">groups</span>
                            <p style="color: #9aa0a6; margin: 0;">No students enrolled in this class yet</p>
                        </div>
                    `;
                }
                
                const content = `
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px; margin-bottom: 20px;">
                        <div class="info-item">
                            <span class="material-icons">class</span>
                            <div>
                                <strong>Class Name:</strong><br>
                                ${classInfo.class_name}
                            </div>
                        </div>
                        <div class="info-item">
                            <span class="material-icons">school</span>
                            <div>
                                <strong>Grade Level:</strong><br>
                                ${classInfo.grade_level}
                            </div>
                        </div>
                        <div class="info-item">
                            <span class="material-icons">stream</span>
                            <div>
                                <strong>Stream:</strong><br>
                                ${classInfo.stream_name}
                            </div>
                        </div>
                        <div class="info-item">
                            <span class="material-icons">groups</span>
                            <div>
                                <strong>Capacity:</strong><br>
                                ${classInfo.student_count}/${classInfo.capacity}
                            </div>
                        </div>
                        <div class="info-item">
                            <span class="material-icons">person</span>
                            <div>
                                <strong>Class Teacher:</strong><br>
                                ${classInfo.teacher_name || 'Not assigned'}
                            </div>
                        </div>
                        <div class="info-item">
                            <span class="material-icons">calendar_today</span>
                            <div>
                                <strong>Academic Year:</strong><br>
                                ${classInfo.academic_year}
                            </div>
                        </div>
                    </div>
                    ${studentsHtml}
                `;
                
                document.getElementById('classDetailsContent').innerHTML = content;
                document.getElementById('viewClassModal').classList.add('show');
            } else {
                alert('Error loading class details: ' + data.error);
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Error loading class details');
        });
}

function closeClassModal() {
    document.getElementById('classModal').classList.remove('show');
}

// Delete modal functions
function closeDeleteModal() {
    document.getElementById('deleteModal').classList.remove('show');
}

// Close modals when clicking outside
document.addEventListener('click', function(e) {
    if (e.target.classList.contains('modal')) {
        e.target.classList.remove('show');
    }
});

// Class management functions

function editClass(classId) {
    // Find class data
    const classData = <?php echo json_encode($classes); ?>;
    const classInfo = classData.find(c => c.id == classId);
    
    if (classInfo) {
        // Populate edit form
        document.getElementById('edit_class_id').value = classInfo.id;
        document.getElementById('edit_class_name').value = classInfo.class_name;
        document.getElementById('edit_class_capacity').value = classInfo.capacity;
        document.getElementById('edit_class_academic_year').value = classInfo.academic_year;
        
        // Set teacher selection
        const teacherSelect = document.getElementById('edit_class_teacher_id');
        teacherSelect.value = classInfo.class_teacher_id || '';
        
        // Show modal
        document.getElementById('editClassModal').classList.add('show');
    }
}

function deleteClass(classId, className) {
    document.getElementById('deleteItemName').textContent = className;
    document.getElementById('deleteAction').value = 'delete_class';
    document.getElementById('deleteClassId').value = classId;
    
    // Clear other delete IDs
    document.getElementById('deleteGradeId').value = '';
    document.getElementById('deleteStreamId').value = '';
    
    // Add current tab to delete form
    let tabInput = document.getElementById('deleteCurrentTab');
    if (!tabInput) {
        tabInput = document.createElement('input');
        tabInput.type = 'hidden';
        tabInput.name = 'current_tab';
        tabInput.id = 'deleteCurrentTab';
        document.getElementById('deleteForm').appendChild(tabInput);
    }
    tabInput.value = getCurrentTab();
    
    document.getElementById('deleteModal').classList.add('show');
}

function closeViewClassModal() {
    document.getElementById('viewClassModal').classList.remove('show');
}

function closeEditClassModal() {
    document.getElementById('editClassModal').classList.remove('show');
}

function openAddClassModal() {
    document.getElementById('classModal').classList.add('show');
}

function closeClassModal() {
    document.getElementById('classModal').classList.remove('show');
}

// View functions for grades and streams
function viewGrade(gradeId) {
    const grades = <?php echo json_encode($grades); ?>;
    const grade = grades.find(g => g.id == gradeId);
    
    if (grade) {
        let gradeDisplay = '';
        if (grade.grade_number == -1) {
            gradeDisplay = 'PP1 (Pre-Primary 1)';
        } else if (grade.grade_number == 0) {
            gradeDisplay = 'PP2 (Pre-Primary 2)';
        } else {
            gradeDisplay = `Grade ${grade.grade_number}`;
        }
        
        const content = `
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px; margin-bottom: 20px;">
                <div class="info-item">
                    <span class="material-icons">school</span>
                    <div>
                        <strong>Grade Name:</strong><br>
                        ${grade.grade_name}
                    </div>
                </div>
                <div class="info-item">
                    <span class="material-icons">format_list_numbered</span>
                    <div>
                        <strong>Grade Level:</strong><br>
                        ${gradeDisplay}
                    </div>
                </div>
                <div class="info-item">
                    <span class="material-icons">description</span>
                    <div>
                        <strong>Description:</strong><br>
                        ${grade.description || 'No description provided'}
                    </div>
                </div>
                <div class="info-item">
                    <span class="material-icons">calendar_today</span>
                    <div>
                        <strong>Created:</strong><br>
                        ${grade.created_at ? new Date(grade.created_at).toLocaleDateString() : 'N/A'}
                    </div>
                </div>
            </div>
        `;
        
        document.getElementById('gradeDetailsContent').innerHTML = content;
        document.getElementById('viewGradeModal').classList.add('show');
    }
}

function viewStream(streamId) {
    const streams = <?php echo json_encode($streams); ?>;
    const stream = streams.find(s => s.id == streamId);
    
    if (stream) {
        const content = `
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px; margin-bottom: 20px;">
                <div class="info-item">
                    <span class="material-icons">stream</span>
                    <div>
                        <strong>Stream Name:</strong><br>
                        ${stream.stream_name} Stream
                    </div>
                </div>
                <div class="info-item">
                    <span class="material-icons">palette</span>
                    <div>
                        <strong>Stream Color:</strong><br>
                        <div style="display: flex; align-items: center; gap: 8px; margin-top: 4px;">
                            <div style="width: 24px; height: 24px; border-radius: 4px; background-color: ${stream.stream_color}; border: 1px solid #e0e0e0;"></div>
                            <span style="font-family: monospace; font-size: 12px; color: #5f6368;">${stream.stream_color}</span>
                        </div>
                    </div>
                </div>
                <div class="info-item">
                    <span class="material-icons">description</span>
                    <div>
                        <strong>Description:</strong><br>
                        ${stream.description || 'No description provided'}
                    </div>
                </div>
                <div class="info-item">
                    <span class="material-icons">calendar_today</span>
                    <div>
                        <strong>Created:</strong><br>
                        ${stream.created_at ? new Date(stream.created_at).toLocaleDateString() : 'N/A'}
                    </div>
                </div>
            </div>
        `;
        
        document.getElementById('streamDetailsContent').innerHTML = content;
        document.getElementById('viewStreamModal').classList.add('show');
    }
}

function closeViewGradeModal() {
    document.getElementById('viewGradeModal').classList.remove('show');
}

function closeViewStreamModal() {
    document.getElementById('viewStreamModal').classList.remove('show');
}

// Helper function to get current active tab
function getCurrentTab() {
    const activeTab = document.querySelector('.tab-content.active');
    if (activeTab) {
        const tabId = activeTab.id;
        return tabId.replace('-tab', '');
    }
    return 'grades'; // default
}

// Student Promotion Functions
function loadPromotionPreview() {
    const fromGradeSelect = document.getElementById('fromGradeSelect');
    const fromGradeId = fromGradeSelect.value;
    
    if (!fromGradeId) {
        document.getElementById('promotionPreview').style.display = 'none';
        return;
    }
    
    // Fetch counts, next grade and stream readiness via AJAX
    fetch(`classes.php?ajax=get_promotion_preview&grade_id=${fromGradeId}`)
        .then(response => response.json())
        .then(data => {
            if (!data.success) {
                console.error('Promotion preview failed:', data.error);
                return;
            }
            
            const isGraduation = !!data.is_graduation;
            const nextLabel = isGraduation ? 'Graduated (Alumni)' : data.next_grade;
            const missing = Array.isArray(data.missing_streams) ? data.missing_streams : [];
            const missingNote = (!isGraduation && missing.length)
                ? `<p style="margin: 12px 0 0 0; font-size: 12px; color: #666;">
                       Missing ${nextLabel} class for stream(s) ${missing.join(', ')} — the class will be created during promotion.
                   </p>`
                : '';
            
            fromGradeSelect.dataset.isGraduation = isGraduation ? '1' : '0';
            fromGradeSelect.dataset.nextGrade = isGraduation ? '' : (data.next_grade || '');
            
            const previewContent = document.getElementById('previewContent');
            previewContent.innerHTML = `
                <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 16px;">
                    <div>
                        <div style="font-size: 12px; color: #666; margin-bottom: 4px;">Current Grade</div>
                        <div style="font-size: 16px; font-weight: 600;">${data.current_grade}</div>
                    </div>
                    <div>
                        <div style="font-size: 12px; color: #666; margin-bottom: 4px;">Students to ${isGraduation ? 'Graduate' : 'Promote'}</div>
                        <div style="font-size: 16px; font-weight: 600;">${data.student_count}</div>
                    </div>
                    <div>
                        <div style="font-size: 12px; color: #666; margin-bottom: 4px;">${isGraduation ? 'Status' : 'Next Grade'}</div>
                        <div style="font-size: 16px; font-weight: 600;">${nextLabel}</div>
                    </div>
                </div>
                ${missingNote}
            `;
            document.getElementById('promotionPreview').style.display = 'block';
        })
        .catch(error => console.error('Error:', error));
}

function confirmPromotion() {
    const fromGradeSelect = document.getElementById('fromGradeSelect');
    const fromGradeName = fromGradeSelect.options[fromGradeSelect.selectedIndex].getAttribute('data-grade-name');
    
    // Server-computed target when the preview has loaded; otherwise fall back to the last grade in the list
    const allOptions = Array.from(fromGradeSelect.options).filter(o => o.value !== '');
    const isLastGrade = fromGradeSelect.value === allOptions[allOptions.length - 1]?.value;
    const isGraduation = fromGradeSelect.dataset.isGraduation
        ? fromGradeSelect.dataset.isGraduation === '1'
        : isLastGrade;
    const nextGradeName = fromGradeSelect.dataset.nextGrade || 'the next grade';
    
    if (isGraduation) {
        return confirm(`Are you sure you want to graduate all students from ${fromGradeName}?\n\nThis action will:\n- Mark students as GRADUATED (Alumni)\n- They will no longer be active students\n\nThis cannot be easily undone.`);
    } else {
        return confirm(`Are you sure you want to promote all students from ${fromGradeName} to ${nextGradeName}?\n\nThis action will:\n- Move students to the next grade level\n- Update their class assignments\n\nThis cannot be easily undone.`);
    }
}

function resetPromotionForm() {
    document.getElementById('promotionForm').reset();
    document.getElementById('promotionPreview').style.display = 'none';
}
</script>

<script>
// Export Grades to Excel
function exportGradesToExcel() {
    const grades = <?php echo json_encode($grades); ?>;
    
    if (grades.length === 0) {
        alert('No grades to export');
        return;
    }
    
    // Create CSV content
    let csv = 'Grade Number,Grade Name,Description\n';
    
    grades.forEach(grade => {
        const gradeNumber = (grade.grade_number || '').replace(/"/g, '""');
        const gradeName = (grade.grade_name || '').replace(/"/g, '""');
        const description = (grade.description || 'No description').replace(/"/g, '""');
        
        csv += `"${gradeNumber}","${gradeName}","${description}"\n`;
    });
    
    // Create download link
    const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    const link = document.createElement('a');
    const url = URL.createObjectURL(blob);
    
    link.setAttribute('href', url);
    link.setAttribute('download', 'cbc_grades_' + new Date().toISOString().slice(0,10) + '.csv');
    link.style.visibility = 'hidden';
    
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
}

// Export Streams to Excel
function exportStreamsToExcel() {
    const streams = <?php echo json_encode($streams); ?>;
    
    if (streams.length === 0) {
        alert('No streams to export');
        return;
    }
    
    // Create CSV content
    let csv = 'Stream Name,Color,Description\n';
    
    streams.forEach(stream => {
        const name = (stream.stream_name || '').replace(/"/g, '""');
        const color = stream.stream_color || '';
        const description = (stream.description || 'No description').replace(/"/g, '""');
        
        csv += `"${name}","${color}","${description}"\n`;
    });
    
    // Create download link
    const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    const link = document.createElement('a');
    const url = URL.createObjectURL(blob);
    
    link.setAttribute('href', url);
    link.setAttribute('download', 'streams_' + new Date().toISOString().slice(0,10) + '.csv');
    link.style.visibility = 'hidden';
    
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
}

// Export Classes to Excel
function exportClassesToExcel() {
    const classes = <?php echo json_encode($classes); ?>;
    
    if (classes.length === 0) {
        alert('No classes to export');
        return;
    }
    
    // Create CSV content
    let csv = 'Class Name,Grade,Stream,Students,Class Teacher,Year,Status\n';
    
    classes.forEach(cls => {
        const className = (cls.class_name || '').replace(/"/g, '""');
        const grade = (cls.grade_name || '').replace(/"/g, '""');
        const stream = (cls.stream_name || '').replace(/"/g, '""');
        const students = cls.student_count || 0;
        const teacher = (cls.teacher_name || 'Not assigned').replace(/"/g, '""');
        const year = cls.academic_year || '';
        const status = cls.status || 'active';
        
        csv += `"${className}","${grade}","${stream}",${students},"${teacher}","${year}","${status}"\n`;
    });
    
    // Create download link
    const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    const link = document.createElement('a');
    const url = URL.createObjectURL(blob);
    
    link.setAttribute('href', url);
    link.setAttribute('download', 'classes_' + new Date().toISOString().slice(0,10) + '.csv');
    link.style.visibility = 'hidden';
    
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
}

// Bulk Selection Functions
function toggleSelectAll(checkbox) {
    const checkboxes = document.querySelectorAll('.class-checkbox');
    checkboxes.forEach(cb => {
        cb.checked = checkbox.checked;
    });
    updateBulkActions();
}

function updateBulkActions() {
    const checkboxes = document.querySelectorAll('.class-checkbox:checked');
    const count = checkboxes.length;
    const bulkBar = document.getElementById('bulkActionsBar');
    const selectedCount = document.getElementById('selectedCount');
    
    if (count > 0) {
        bulkBar.style.display = 'flex';
        selectedCount.textContent = count + ' selected';
    } else {
        bulkBar.style.display = 'none';
        document.getElementById('selectAll').checked = false;
    }
}

function clearSelection() {
    const checkboxes = document.querySelectorAll('.class-checkbox');
    checkboxes.forEach(cb => {
        cb.checked = false;
    });
    document.getElementById('selectAll').checked = false;
    updateBulkActions();
}

function bulkDeleteClasses() {
    const checkboxes = document.querySelectorAll('.class-checkbox:checked');
    
    if (checkboxes.length === 0) {
        alert('Please select at least one class to delete');
        return;
    }
    
    // Check if any selected class has students
    let hasStudents = false;
    let classesWithStudents = [];
    
    checkboxes.forEach(cb => {
        const studentCount = parseInt(cb.dataset.studentCount);
        if (studentCount > 0) {
            hasStudents = true;
            classesWithStudents.push(cb.dataset.className + ' (' + studentCount + ' students)');
        }
    });
    
    if (hasStudents) {
        alert('Cannot delete the following classes because they have students enrolled:\n\n' + classesWithStudents.join('\n') + '\n\nPlease remove or transfer students first.');
        return;
    }
    
    const classIds = Array.from(checkboxes).map(cb => cb.value);
    const classNames = Array.from(checkboxes).map(cb => cb.dataset.className);
    
    if (confirm(`Are you sure you want to delete ${classIds.length} class(es)?\n\n${classNames.join('\n')}\n\nThis action cannot be undone!`)) {
        // Create a form to submit the bulk delete
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = '';
        
        // Add action
        const actionInput = document.createElement('input');
        actionInput.type = 'hidden';
        actionInput.name = 'action';
        actionInput.value = 'bulk_delete_classes';
        form.appendChild(actionInput);
        
        // Add class IDs
        classIds.forEach(id => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'class_ids[]';
            input.value = id;
            form.appendChild(input);
        });
        
        // Add current tab
        const tabInput = document.createElement('input');
        tabInput.type = 'hidden';
        tabInput.name = 'current_tab';
        tabInput.value = 'classes';
        form.appendChild(tabInput);
        
        document.body.appendChild(form);
        form.submit();
    }
}
</script>

<?php include 'includes/footer.php'; ?>
