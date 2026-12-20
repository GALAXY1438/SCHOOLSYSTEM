<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';
require_once 'includes/notification_helper.php';
require_once 'includes/results_workflow.php';

requireLogin();

// Allow super_admin or custom role users with exam permissions
if ($_SESSION['role'] !== 'super_admin') {
    if ($_SESSION['role'] !== 'custom' || !userHasPermission('exams.view')) {
        header('Location: index');
        exit;
    }
}

$db = (new Database())->connect();

// Auto-migrate (once per day; these ALTERs must not run on every page load)
$exam_schema_stamp = __DIR__ . '/uploads/.exam_schema_checked';
if (!(is_file($exam_schema_stamp) && trim((string)@file_get_contents($exam_schema_stamp)) === date('Y-m-d'))) {
    try { $db->exec("ALTER TABLE exam_subjects_new ADD COLUMN IF NOT EXISTS sort_order INT NOT NULL DEFAULT 0"); } catch (PDOException $ignored) {}
    // Allow NULL in marks_obtained and percentage for ABS entries
    try { $db->exec("ALTER TABLE student_exam_results_new MODIFY COLUMN marks_obtained DECIMAL(5,2) NULL DEFAULT NULL"); } catch (PDOException $ignored) {}
    try { $db->exec("ALTER TABLE student_exam_results_new MODIFY COLUMN percentage DECIMAL(5,2) NULL DEFAULT NULL"); } catch (PDOException $ignored) {}
    // Allow NULL in exam_positions_new for ABS students (no average/position)
    try { $db->exec("ALTER TABLE exam_positions_new MODIFY COLUMN average_percentage DECIMAL(5,2) NULL DEFAULT NULL"); } catch (PDOException $ignored) {}
    try { $db->exec("ALTER TABLE exam_positions_new MODIFY COLUMN total_marks DECIMAL(7,2) NULL DEFAULT NULL"); } catch (PDOException $ignored) {}
    // Back-fill sort_order using PHP loop
    try {
        $needs_fill = $db->query("SELECT DISTINCT exam_id FROM exam_subjects_new WHERE exam_id NOT IN (SELECT exam_id FROM exam_subjects_new WHERE sort_order > 0)")->fetchAll(PDO::FETCH_COLUMN);
        if (!empty($needs_fill)) {
            $gstmt = $db->prepare("SELECT es.id FROM exam_subjects_new es JOIN subjects s ON es.subject_id = s.id WHERE es.exam_id = ? ORDER BY s.subject_name");
            $ustmt = $db->prepare("UPDATE exam_subjects_new SET sort_order = ? WHERE id = ?");
            foreach ($needs_fill as $eid) { $gstmt->execute([$eid]); foreach ($gstmt->fetchAll(PDO::FETCH_COLUMN) as $pos => $rid) { $ustmt->execute([$pos, $rid]); } }
        }
    } catch (PDOException $ignored) {}
    @file_put_contents($exam_schema_stamp, date('Y-m-d'));
}

$message = '';
$message_type = '';

// Handle AJAX requests
if (isset($_GET['ajax'])) {
    if ($_GET['ajax'] === 'get_grade_subjects') {
        $grade_id = (int)$_GET['grade_id'];
        
        try {
            // Get subjects for this grade
            $stmt = $db->prepare("
                SELECT DISTINCT s.id, s.subject_name, s.subject_code,
                       gss.total_marks as default_total_marks,
                       gss.pass_mark as default_pass_mark
                FROM subjects s 
                JOIN grade_subjects gs ON s.id = gs.subject_id 
                LEFT JOIN grade_subject_settings gss ON s.id = gss.subject_id AND gss.grade_id = ?
                WHERE gs.grade_id = ? AND s.is_active = 1
                ORDER BY s.subject_name
            ");
            $stmt->execute([$grade_id, $grade_id]);
            $subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Set defaults if no grade-specific settings
            foreach ($subjects as &$subject) {
                if (!$subject['default_total_marks']) {
                    $subject['default_total_marks'] = 100;
                }
                if (!$subject['default_pass_mark']) {
                    $subject['default_pass_mark'] = 50;
                }
            }
            
            header('Content-Type: application/json');
            echo json_encode(['success' => true, 'subjects' => $subjects]);
            exit;
            
        } catch (Exception $e) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            exit;
        }
    }
    
    if ($_GET['ajax'] === 'export_exam_results') {
        header('Content-Type: application/json');
        $exam_id = (int)$_GET['exam_id'];
        $stream_filter = isset($_GET['stream']) ? trim($_GET['stream']) : '';
        
        try {
            // Get school settings
            $stmt = $db->prepare("SELECT school_name, school_address, school_phone, school_email FROM school_settings WHERE id = 1");
            $stmt->execute();
            $school_settings = $stmt->fetch(PDO::FETCH_ASSOC);
            
            // Get exam details
            $stmt = $db->prepare("
                SELECT e.*, et.type_name, g.grade_name, g.id as grade_id, t.term_name, ay.year_name
                FROM exams_new e
                JOIN exam_types et ON e.exam_type_id = et.id
                JOIN cbc_grades g ON e.grade_id = g.id
                JOIN terms t ON e.term_id = t.id
                JOIN academic_years ay ON e.academic_year_id = ay.id
                WHERE e.id = ?
            ");
            $stmt->execute([$exam_id]);
            $exam = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$exam) {
                echo json_encode(['error' => 'Exam not found']);
                exit;
            }
            
            // Get exam subjects
            $stmt = $db->prepare("
                SELECT es.subject_id as id, es.subject_id, es.total_marks, es.pass_percentage, 
                       s.subject_name, s.subject_code
                FROM exam_subjects_new es
                JOIN subjects s ON es.subject_id = s.id
                WHERE es.exam_id = ?
                ORDER BY es.sort_order, s.subject_name
            ");
            $stmt->execute([$exam_id]);
            $subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Get students â€” filter by stream if one is selected, otherwise all streams in the grade
            if ($stream_filter !== '') {
                $stmt = $db->prepare("
                    SELECT s.id, s.first_name, s.last_name, s.admission_number, s.photo,
                           CONCAT(s.first_name, ' ', s.last_name) as full_name,
                           c.class_name
                    FROM students s
                    JOIN classes c ON s.class_id = c.id
                    WHERE c.grade_level = ? AND c.class_name = ? AND s.status = 'active'
                    ORDER BY s.first_name, s.last_name
                ");
                $stmt->execute([$exam['grade_name'], $stream_filter]);
            } else {
                $stmt = $db->prepare("
                    SELECT s.id, s.first_name, s.last_name, s.admission_number, s.photo,
                           CONCAT(s.first_name, ' ', s.last_name) as full_name,
                           c.class_name
                    FROM students s
                    JOIN classes c ON s.class_id = c.id
                    WHERE c.grade_level = ? AND s.status = 'active'
                    ORDER BY c.class_name, s.first_name, s.last_name
                ");
                $stmt->execute([$exam['grade_name']]);
            }
            $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Get existing results
            $existing_results = [];
            if (!empty($students)) {
                $student_ids = array_column($students, 'id');
                $placeholders = str_repeat('?,', count($student_ids) - 1) . '?';
                
                $stmt = $db->prepare("
                    SELECT student_id, subject_id, marks_obtained, percentage, grade, remarks
                    FROM student_exam_results_new
                    WHERE exam_id = ? AND student_id IN ($placeholders)
                ");
                $stmt->execute(array_merge([$exam_id], $student_ids));
                $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                foreach ($results as $result) {
                    $existing_results[$result['student_id']][$result['subject_id']] = $result;
                }
            }
            
            // Get positions
            $stmt = $db->prepare("
                SELECT student_id, position, total_marks, average_percentage
                FROM exam_positions_new
                WHERE exam_id = ?
                ORDER BY position
            ");
            $stmt->execute([$exam_id]);
            $positions = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $position_map = [];
            foreach ($positions as $pos) {
                $position_map[$pos['student_id']] = $pos;
            }
            
            echo json_encode([
                'success' => true,
                'school_settings' => $school_settings,
                'exam' => $exam,
                'subjects' => $subjects,
                'students' => $students,
                'existing_results' => $existing_results,
                'positions' => $position_map,
                'stream_filter' => $stream_filter
            ]);
            exit;
            
        } catch (Exception $e) {
            echo json_encode(['error' => $e->getMessage()]);
            exit;
        }
    }
    
    if ($_GET['ajax'] === 'get_grade_streams') {
        $grade_name = $_GET['grade_name'] ?? '';
        try {
            $stmt = $db->prepare("
                SELECT class_name, stream_name 
                FROM classes 
                WHERE grade_level = ?
                ORDER BY class_name
            ");
            $stmt->execute([$grade_name]);
            $streams = $stmt->fetchAll(PDO::FETCH_ASSOC);
            header('Content-Type: application/json');
            echo json_encode(['success' => true, 'streams' => $streams]);
            exit;
        } catch (Exception $e) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            exit;
        }
    }

    // â”€â”€ Save subject column order for an exam â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
    if ($_GET['ajax'] === 'save_subject_order') {
        header('Content-Type: application/json');
        $exam_id  = (int)($_POST['exam_id'] ?? 0);
        $order    = $_POST['order'] ?? [];   // array of subject_ids in desired order

        if (!$exam_id || empty($order)) {
            echo json_encode(['success' => false, 'error' => 'Missing data']);
            exit;
        }
        try {
            $stmt = $db->prepare("
                UPDATE exam_subjects_new
                SET sort_order = ?
                WHERE exam_id = ? AND subject_id = ?
            ");
            foreach ($order as $position => $subject_id) {
                $stmt->execute([(int)$position, $exam_id, (int)$subject_id]);
            }
            echo json_encode(['success' => true]);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    if ($_GET['ajax'] === 'load_exam_results') {
    header('Content-Type: application/json');
    $exam_id = (int)$_GET['exam_id'];
    $stream_filter = isset($_GET['stream']) ? trim($_GET['stream']) : '';
    
    try {
        // Get exam details
        $stmt = $db->prepare("
            SELECT e.*, et.type_name, g.grade_name, g.id as grade_id, t.term_name, ay.year_name
            FROM exams_new e
            JOIN exam_types et ON e.exam_type_id = et.id
            JOIN cbc_grades g ON e.grade_id = g.id
            JOIN terms t ON e.term_id = t.id
            JOIN academic_years ay ON e.academic_year_id = ay.id
            WHERE e.id = ?
        ");
        $stmt->execute([$exam_id]);
        $exam = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$exam) {
            echo json_encode(['error' => 'Exam not found']);
            exit;
        }
        
        // Get exam subjects - IMPORTANT: Use subject_id not es.id!
        $stmt = $db->prepare("
            SELECT es.subject_id as id, es.subject_id, es.total_marks, es.pass_percentage, 
                   s.subject_name, s.subject_code
            FROM exam_subjects_new es
                JOIN subjects s ON es.subject_id = s.id
                WHERE es.exam_id = ?
                ORDER BY es.sort_order, s.subject_name
        ");
        $stmt->execute([$exam_id]);
        $subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Get available streams for this grade
        $stmt_streams = $db->prepare("
            SELECT class_name, stream_name 
            FROM classes 
            WHERE grade_level = ?
            ORDER BY class_name
        ");
        $stmt_streams->execute([$exam['grade_name']]);
        $available_streams = $stmt_streams->fetchAll(PDO::FETCH_ASSOC);
        
        // Get students for this grade, optionally filtered by stream
        if ($stream_filter !== '') {
            $stmt = $db->prepare("
                SELECT s.id, s.first_name, s.last_name, s.admission_number, s.photo,
                       CONCAT(s.first_name, ' ', s.last_name) as full_name,
                       c.class_name
                FROM students s
                JOIN classes c ON s.class_id = c.id
                WHERE c.grade_level = ? AND c.class_name = ? AND s.status = 'active'
                ORDER BY s.first_name, s.last_name
            ");
            $stmt->execute([$exam['grade_name'], $stream_filter]);
        } else {
            $stmt = $db->prepare("
                SELECT s.id, s.first_name, s.last_name, s.admission_number, s.photo,
                       CONCAT(s.first_name, ' ', s.last_name) as full_name,
                       c.class_name
                FROM students s
                JOIN classes c ON s.class_id = c.id
                WHERE c.grade_level = ? AND s.status = 'active'
                ORDER BY s.first_name, s.last_name
            ");
            $stmt->execute([$exam['grade_name']]);
        }
        $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Get existing results
        $existing_results = [];
        if (!empty($students)) {
            $student_ids = array_column($students, 'id');
            $placeholders = str_repeat('?,', count($student_ids) - 1) . '?';
            
            $stmt = $db->prepare("
                SELECT student_id, subject_id, marks_obtained, percentage, grade, remarks
                FROM student_exam_results_new
                WHERE exam_id = ? AND student_id IN ($placeholders)
            ");
            $stmt->execute(array_merge([$exam_id], $student_ids));
            $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            foreach ($results as $result) {
                $existing_results[$result['student_id']][$result['subject_id']] = $result;
            }
        }
        
        echo json_encode([
            'success' => true,
            'exam' => $exam,
            'subjects' => $subjects,
            'students' => $students,
            'existing_results' => $existing_results,
            'available_streams' => $available_streams,
            'active_stream' => $stream_filter
        ]);
        exit;
        
    } catch (Exception $e) {
        echo json_encode(['error' => $e->getMessage()]);
        exit;
    }
} elseif ($_GET['ajax'] === 'load_exam_details') {
    header('Content-Type: application/json');
    $exam_id = (int)$_GET['exam_id'];
    
    try {
        // Get exam details
        $stmt = $db->prepare("
            SELECT e.*, et.type_name, g.grade_name, g.id as grade_id, t.term_name, ay.year_name
            FROM exams_new e
            JOIN exam_types et ON e.exam_type_id = et.id
            JOIN cbc_grades g ON e.grade_id = g.id
            JOIN terms t ON e.term_id = t.id
            JOIN academic_years ay ON e.academic_year_id = ay.id
            WHERE e.id = ?
        ");
        $stmt->execute([$exam_id]);
        $exam = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$exam) {
            echo json_encode(['error' => 'Exam not found']);
            exit;
        }
        
        // Get streams (classes) for this grade
        $stmt = $db->prepare("
            SELECT class_name, stream_name 
            FROM classes 
            WHERE grade_level = ? 
            ORDER BY class_name
        ");
        $stmt->execute([$exam['grade_name']]);
        $streams = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Get exam subjects
        $stmt = $db->prepare("
            SELECT es.*, s.subject_name, s.subject_code
            FROM exam_subjects_new es
                JOIN subjects s ON es.subject_id = s.id
                WHERE es.exam_id = ?
                ORDER BY es.sort_order, s.subject_name
        ");
        $stmt->execute([$exam_id]);
        $subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Get results count
        $stmt = $db->prepare("SELECT COUNT(DISTINCT student_id) as results_count FROM student_exam_results_new WHERE exam_id = ?");
        $stmt->execute([$exam_id]);
        $results_count = $stmt->fetchColumn();
        
        echo json_encode([
            'success' => true,
            'exam' => $exam,
            'streams' => $streams,
            'subjects' => $subjects,
            'results' => ['count' => $results_count]
        ]);
        exit;
        
    } catch (Exception $e) {
        echo json_encode(['error' => $e->getMessage()]);
        exit;
    }
}
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'create_exam':
                $exam_type_id = (int)$_POST['exam_type_id'];
                $grade_id = $_POST['grade_id']; // Can be 'all' or specific grade ID
                $term_id = (int)$_POST['term_id'];
                $exam_date = $_POST['exam_date'];
                $instructions = $_POST['instructions'] ?? '';
                $create_for_all = ($grade_id === 'all');
                
                try {
                    $db->beginTransaction();
                    
                    // Get exam type name
                    $stmt = $db->prepare("SELECT type_name FROM exam_types WHERE id = ?");
                    $stmt->execute([$exam_type_id]);
                    $exam_type_name = $stmt->fetchColumn();
                    
                    // Get term info
                    $stmt = $db->prepare("SELECT academic_year_id, term_name FROM terms WHERE id = ?");
                    $stmt->execute([$term_id]);
                    $term_info = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    $created_exams = 0;
                    $skipped_exams = 0;
                    
                    if ($create_for_all) {
                        // Create exams for ALL grades
                        $all_grades = $db->query("SELECT id, grade_name FROM cbc_grades ORDER BY grade_number")->fetchAll(PDO::FETCH_ASSOC);
                        
                        foreach ($all_grades as $grade) {
                            $exam_name = "$exam_type_name - {$grade['grade_name']} - {$term_info['term_name']}";
                            
                            // Check if exam already exists for this grade and term
                            $check_stmt = $db->prepare("SELECT COUNT(*) FROM exams_new WHERE exam_type_id = ? AND grade_id = ? AND term_id = ?");
                            $check_stmt->execute([$exam_type_id, $grade['id'], $term_id]);
                            
                            if ($check_stmt->fetchColumn() == 0) {
                                // Create exam
                                $stmt = $db->prepare("
                                    INSERT INTO exams_new (exam_name, exam_type_id, grade_id, academic_year_id, term_id, exam_date, instructions, status) 
                                    VALUES (?, ?, ?, ?, ?, ?, ?, 'scheduled')
                                ");
                                $stmt->execute([$exam_name, $exam_type_id, $grade['id'], $term_info['academic_year_id'], $term_id, $exam_date, $instructions]);
                                
                                $exam_id = $db->lastInsertId();
                                
                                // Get subjects for this grade from grade_subjects
                                $stmt = $db->prepare("
                                    SELECT DISTINCT s.id, s.subject_name 
                                    FROM subjects s 
                                    JOIN grade_subjects gs ON s.id = gs.subject_id 
                                    WHERE gs.grade_id = ? AND s.is_active = 1
                                    ORDER BY s.subject_name
                                ");
                                $stmt->execute([$grade['id']]);
                                $subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);
                                
                                // Add subjects to exam with grade-specific settings
                                foreach ($subjects as $subject) {
                                    // Get grade-specific settings if available
                                    $stmt_settings = $db->prepare("
                                        SELECT pass_mark, total_marks 
                                        FROM grade_subject_settings 
                                        WHERE grade_id = ? AND subject_id = ?
                                    ");
                                    $stmt_settings->execute([$grade['id'], $subject['id']]);
                                    $settings = $stmt_settings->fetch(PDO::FETCH_ASSOC);
                                    
                                    // Use grade-specific settings or defaults
                                    $total_marks = $settings ? $settings['total_marks'] : 100;
                                    $pass_percentage = $settings ? $settings['pass_mark'] : 50;
                                    
                                    $stmt = $db->prepare("INSERT INTO exam_subjects_new (exam_id, subject_id, total_marks, pass_percentage) VALUES (?, ?, ?, ?)");
                                    $stmt->execute([$exam_id, $subject['id'], $total_marks, $pass_percentage]);
                                }
                                
                                $created_exams++;
                            } else {
                                $skipped_exams++;
                            }
                        }
                        
                        $message = "Exams created for all grades! Created: $created_exams, Skipped: $skipped_exams (already exist)";
                        $message_type = 'success';
                        
                    } else {
                        // Create exam for specific grade
                        $grade_id = (int)$grade_id;
                        $stmt = $db->prepare("SELECT grade_name FROM cbc_grades WHERE id = ?");
                        $stmt->execute([$grade_id]);
                        $grade_name = $stmt->fetchColumn();
                        
                        $exam_name = "$exam_type_name - $grade_name - {$term_info['term_name']}";
                        
                        // Create exam
                        $stmt = $db->prepare("
                            INSERT INTO exams_new (exam_name, exam_type_id, grade_id, academic_year_id, term_id, exam_date, instructions, status) 
                            VALUES (?, ?, ?, ?, ?, ?, ?, 'scheduled')
                        ");
                        $stmt->execute([$exam_name, $exam_type_id, $grade_id, $term_info['academic_year_id'], $term_id, $exam_date, $instructions]);
                        
                        $exam_id = $db->lastInsertId();
                        
                        // Get subjects for this grade from grade_subjects
                        $stmt = $db->prepare("
                            SELECT DISTINCT s.id, s.subject_name 
                            FROM subjects s 
                            JOIN grade_subjects gs ON s.id = gs.subject_id 
                            WHERE gs.grade_id = ? AND s.is_active = 1
                            ORDER BY s.subject_name
                        ");
                        $stmt->execute([$grade_id]);
                        $subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);
                        
                        // Add subjects to exam with custom or default settings
                        $custom_marks = $_POST['subject_marks'] ?? [];
                        
                        foreach ($subjects as $subject) {
                            $subject_id = $subject['id'];
                            
                            // Check if custom marks were provided for this subject
                            if (isset($custom_marks[$subject_id])) {
                                $total_marks = (int)$custom_marks[$subject_id]['total_marks'];
                                $pass_percentage = (int)$custom_marks[$subject_id]['pass_mark'];
                            } else {
                                // Get grade-specific settings if available
                                $stmt_settings = $db->prepare("
                                    SELECT pass_mark, total_marks 
                                    FROM grade_subject_settings 
                                    WHERE grade_id = ? AND subject_id = ?
                                ");
                                $stmt_settings->execute([$grade_id, $subject['id']]);
                                $settings = $stmt_settings->fetch(PDO::FETCH_ASSOC);
                                
                                // Use grade-specific settings or defaults
                                $total_marks = $settings ? $settings['total_marks'] : 100;
                                $pass_percentage = $settings ? $settings['pass_mark'] : 50;
                            }
                            
                            $stmt = $db->prepare("INSERT INTO exam_subjects_new (exam_id, subject_id, total_marks, pass_percentage) VALUES (?, ?, ?, ?)");
                            $stmt->execute([$exam_id, $subject_id, $total_marks, $pass_percentage]);
                        }
                        
                        $message = "Exam created successfully with " . count($subjects) . " subjects!";
                        $message_type = 'success';
                    }
                    
                    $db->commit();
                    
                } catch (Exception $e) {
                    if ($db->inTransaction()) {
                        $db->rollBack();
                    }
                    $message = "Error creating exam: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
                
            case 'edit_exam':
                $exam_id = (int)$_POST['exam_id'];
                $exam_date = $_POST['exam_date'];
                $instructions = $_POST['instructions'] ?? '';
                $subject_marks = $_POST['subject_marks'] ?? [];
                
                try {
                    $db->beginTransaction();
                    
                    // Update basic exam info
                    $stmt = $db->prepare("UPDATE exams_new SET exam_date = ?, instructions = ? WHERE id = ?");
                    $stmt->execute([$exam_date, $instructions, $exam_id]);
                    
                    // Update subject marks if provided
                    if (!empty($subject_marks)) {
                        foreach ($subject_marks as $subject_id => $marks) {
                            $subject_id = (int)$subject_id;
                            $total_marks = (int)$marks['total_marks'];
                            $pass_mark = (int)$marks['pass_mark'];
                            
                            // Update exam subject marks
                            $stmt = $db->prepare("
                                UPDATE exam_subjects_new 
                                SET total_marks = ?, pass_percentage = ? 
                                WHERE exam_id = ? AND subject_id = ?
                            ");
                            $stmt->execute([$total_marks, $pass_mark, $exam_id, $subject_id]);
                        }
                    }
                    
                    $db->commit();
                    
                    $message = "Exam updated successfully!";
                    $message_type = 'success';
                    
                } catch (Exception $e) {
                    if ($db->inTransaction()) {
                        $db->rollBack();
                    }
                    $message = "Error updating exam: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
                
            case 'delete_exam':
                $exam_id = (int)$_POST['exam_id'];
                
                try {
                    $db->beginTransaction();
                    
                    // Delete exam positions
                    $stmt = $db->prepare("DELETE FROM exam_positions_new WHERE exam_id = ?");
                    $stmt->execute([$exam_id]);
                    
                    // Delete exam results
                    $stmt = $db->prepare("DELETE FROM student_exam_results_new WHERE exam_id = ?");
                    $stmt->execute([$exam_id]);
                    
                    // Delete exam subjects
                    $stmt = $db->prepare("DELETE FROM exam_subjects_new WHERE exam_id = ?");
                    $stmt->execute([$exam_id]);
                    
                    // Delete exam
                    $stmt = $db->prepare("DELETE FROM exams_new WHERE id = ?");
                    $stmt->execute([$exam_id]);
                    
                    $db->commit();
                    
                    $message = "Exam deleted successfully!";
                    $message_type = 'success';
                    
                } catch (Exception $e) {
                    if ($db->inTransaction()) {
                        $db->rollBack();
                    }
                    $message = "Error deleting exam: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
                
            case 'save_results':
                $exam_id = (int)$_POST['exam_id'];
                $results_json = $_POST['results'] ?? '';
                
                // Create a debug file to see what's being received
                $debug_file = 'debug_save_' . date('Y-m-d_H-i-s') . '.txt';
                file_put_contents($debug_file, "SAVE RESULTS DEBUG\n");
                file_put_contents($debug_file, "==================\n", FILE_APPEND);
                file_put_contents($debug_file, "Exam ID: $exam_id\n", FILE_APPEND);
                file_put_contents($debug_file, "Results JSON: $results_json\n\n", FILE_APPEND);
                
                if ($exam_id > 0 && !empty($results_json)) {
                    $results = json_decode($results_json, true);
                    
                    file_put_contents($debug_file, "JSON Decode: " . ($results ? 'SUCCESS' : 'FAILED') . "\n", FILE_APPEND);
                    
                    if ($results && is_array($results)) {
                        try {
                            $db->beginTransaction();
                            
                            $saved_count = 0;
                            
                            foreach ($results as $student_id => $subjects) {
                                file_put_contents($debug_file, "\nStudent ID: $student_id\n", FILE_APPEND);
                                
                                foreach ($subjects as $subject_id => $marks) {
                                    file_put_contents($debug_file, "  Subject ID: $subject_id, Marks: $marks\n", FILE_APPEND);

                                    $subject_id_int  = (int)$subject_id;
                                    $student_id_int  = (int)$student_id;
                                    $exam_id_int     = (int)$exam_id;

                                    // ── ABS handling ──────────────────────────────────────────────
                                    if ($marks === 'ABS') {
                                        $stmt = $db->prepare("
                                            INSERT INTO student_exam_results_new
                                            (student_id, exam_id, subject_id, marks_obtained, total_marks, percentage, grade, remarks, teacher_id)
                                            VALUES (?, ?, ?, NULL, ?, NULL, 'ABS', 'ABS', ?)
                                            ON DUPLICATE KEY UPDATE
                                                marks_obtained = NULL,
                                                percentage     = NULL,
                                                grade          = 'ABS',
                                                remarks        = 'ABS',
                                                updated_at     = CURRENT_TIMESTAMP
                                        ");
                                        $stmt_tm = $db->prepare("SELECT total_marks FROM exam_subjects_new WHERE exam_id = ? AND subject_id = ?");
                                        $stmt_tm->execute([$exam_id_int, $subject_id_int]);
                                        $tm_row = $stmt_tm->fetch(PDO::FETCH_ASSOC);
                                        $abs_total = $tm_row ? $tm_row['total_marks'] : 100;
                                        $stmt->execute([$student_id_int, $exam_id_int, $subject_id_int, $abs_total, $_SESSION['user_id']]);
                                        $saved_count++;
                                        file_put_contents($debug_file, "  ✅ SAVED ABS\n", FILE_APPEND);
                                        continue;
                                    }

                                    if (is_numeric($marks)) {
                                        // Get exam subject info - cast subject_id to int
                                        $subject_id_int = (int)$subject_id;
                                        
                                        file_put_contents($debug_file, "  Looking for: exam_id=$exam_id, subject_id=$subject_id_int\n", FILE_APPEND);
                                        
                                        $stmt = $db->prepare("SELECT total_marks, pass_percentage FROM exam_subjects_new WHERE exam_id = ? AND subject_id = ?");
                                        $stmt->execute([$exam_id, $subject_id_int]);
                                        $exam_subject = $stmt->fetch(PDO::FETCH_ASSOC);
                                        
                                        if ($exam_subject) {
                                            file_put_contents($debug_file, "  Found exam_subject! total_marks=" . $exam_subject['total_marks'] . "\n", FILE_APPEND);
                                            
                                            $total_marks = $exam_subject['total_marks'];
                                            $percentage = ($marks / $total_marks) * 100;
                                            $grade = calculateGrade($percentage);
                                            
                                            // Generate remark
                                            if ($percentage >= 90) $remark = 'Exceeding Expectations';
                                            elseif ($percentage >= 80) $remark = 'Above Expectations';
                                            elseif ($percentage >= 70) $remark = 'Meeting Expectations';
                                            elseif ($percentage >= 60) $remark = 'Approaching Expectations';
                                            elseif ($percentage >= 50) $remark = 'Below Expectations';
                                            elseif ($percentage >= 40) $remark = 'Emerging';
                                            else $remark = 'Needs Support';
                                            
                                            // Cast to integers for database
                                            $student_id_int = (int)$student_id;
                                            $subject_id_int = (int)$subject_id;
                                            $exam_id_int = (int)$exam_id;
                                            $marks_float = (float)$marks;
                                            $total_marks_float = (float)$total_marks;
                                            $percentage_float = (float)$percentage;
                                            
                                            // Save result
                                            $stmt = $db->prepare("
                                                INSERT INTO student_exam_results_new 
                                                (student_id, exam_id, subject_id, marks_obtained, total_marks, percentage, grade, remarks, teacher_id) 
                                                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                                                ON DUPLICATE KEY UPDATE 
                                                marks_obtained = VALUES(marks_obtained),
                                                total_marks = VALUES(total_marks),
                                                percentage = VALUES(percentage),
                                                grade = VALUES(grade),
                                                remarks = VALUES(remarks),
                                                updated_at = CURRENT_TIMESTAMP
                                            ");
                                            
                                            try {
                                                $stmt->execute([$student_id_int, $exam_id_int, $subject_id_int, $marks_float, $total_marks_float, $percentage_float, $grade, $remark, $_SESSION['user_id']]);
                                                $saved_count++;
                                                file_put_contents($debug_file, "  âœ… SAVED! Count: $saved_count\n", FILE_APPEND);
                                            } catch (Exception $e) {
                                                file_put_contents($debug_file, "  âŒ INSERT FAILED: " . $e->getMessage() . "\n", FILE_APPEND);
                                            }
                                        } else {
                                            file_put_contents($debug_file, "  âŒ NO exam_subject found!\n", FILE_APPEND);
                                            
                                            // Check what subjects exist
                                            $check_stmt = $db->prepare("SELECT subject_id FROM exam_subjects_new WHERE exam_id = ?");
                                            $check_stmt->execute([$exam_id]);
                                            $all_subjects = $check_stmt->fetchAll(PDO::FETCH_COLUMN);
                                            file_put_contents($debug_file, "  Available subjects: " . implode(', ', $all_subjects) . "\n", FILE_APPEND);
                                        }
                                    } else {
                                        file_put_contents($debug_file, "  âŒ Marks not numeric: '$marks'\n", FILE_APPEND);
                                    }
                                }
                            }
                            
                            file_put_contents($debug_file, "\nTotal saved: $saved_count\n", FILE_APPEND);
                            file_put_contents($debug_file, "Debug file created: $debug_file\n", FILE_APPEND);
                                        
                            
                            // Calculate positions — exclude students with any ABS subject
                            $stmt = $db->prepare("
                                SELECT student_id,
                                       SUM(CASE WHEN remarks = 'ABS' OR marks_obtained IS NULL THEN 0 ELSE marks_obtained END) as total,
                                       AVG(CASE WHEN remarks = 'ABS' OR marks_obtained IS NULL THEN NULL ELSE percentage END) as avg_pct,
                                       COUNT(*) as subj_count,
                                       SUM(CASE WHEN remarks = 'ABS' OR marks_obtained IS NULL THEN 1 ELSE 0 END) as abs_count
                                FROM student_exam_results_new
                                WHERE exam_id = ?
                                GROUP BY student_id
                                ORDER BY total DESC, avg_pct DESC
                            ");
                            $stmt->execute([$exam_id]);
                            $positions = $stmt->fetchAll(PDO::FETCH_ASSOC);

                            $position = 1;
                            foreach ($positions as $pos) {
                                // Students with any ABS subject get position = 0 (meaning no rank)
                                $actual_position = ($pos['abs_count'] > 0) ? 0 : $position;

                                $stmt = $db->prepare("
                                    INSERT INTO exam_positions_new (exam_id, student_id, position, total_marks, average_percentage, subjects_count)
                                    VALUES (?, ?, ?, ?, ?, ?)
                                    ON DUPLICATE KEY UPDATE
                                    position           = VALUES(position),
                                    total_marks        = VALUES(total_marks),
                                    average_percentage = VALUES(average_percentage),
                                    subjects_count     = VALUES(subjects_count)
                                ");
                                $stmt->execute([$exam_id, $pos['student_id'], $actual_position, $pos['total'], $pos['avg_pct'] ?? 0, $pos['subj_count']]);

                                if ($actual_position > 0) $position++;
                            }
                            
                            // Update exam status
                            $stmt = $db->prepare("UPDATE exams_new SET status = 'completed' WHERE id = ?");
                            $stmt->execute([$exam_id]);
                            
                            $db->commit();
                            
                            file_put_contents($debug_file, "\nâœ… TRANSACTION COMMITTED\n", FILE_APPEND);
                            file_put_contents($debug_file, "Positions calculated for " . count($positions) . " students\n", FILE_APPEND);
                            
                            // Get exam details for notification
                            $stmt = $db->prepare("
                                SELECT e.exam_name, g.grade_name 
                                FROM exams_new e
                                JOIN cbc_grades g ON e.grade_id = g.id
                                WHERE e.id = ?
                            ");
                            $stmt->execute([$exam_id]);
                            $exam_details = $stmt->fetch(PDO::FETCH_ASSOC);
                            
                            // Create notification for admin
                            if ($exam_details) {
                                notifyRole($db, 'super_admin', 
                                    'Exam Marks Entered', 
                                    "Marks for '{$exam_details['exam_name']}' ({$exam_details['grade_name']}) have been entered. {$saved_count} results saved.",
                                    'success'
                                );
                            }
                            
                            header("Location: new_exams?tab=results&success=" . urlencode("âœ… Successfully saved $saved_count results! Check debug file: $debug_file"));
                            exit;
                            
                        } catch (Exception $e) {
                            // Only rollback if transaction is active
                            if ($db->inTransaction()) {
                                $db->rollBack();
                            }
                            file_put_contents($debug_file, "\nâŒ EXCEPTION: " . $e->getMessage() . "\n", FILE_APPEND);
                            $message = "Error saving results: " . $e->getMessage() . " (Check $debug_file)";
                            $message_type = 'error';
                        }
                    } else {
                        file_put_contents($debug_file, "âŒ Results not an array\n", FILE_APPEND);
                        $message = "Invalid results data";
                        $message_type = 'error';
                    }
                } else {
                    $message = "Missing exam ID or results data";
                    $message_type = 'error';
                }
                break;
                
            case 'update_grade_scale':
                try {
                    $grades = $_POST['grades'] ?? [];
                    
                    $db->beginTransaction();
                    $db->exec("DELETE FROM grade_scale");
                    
                    $stmt = $db->prepare("
                        INSERT INTO grade_scale (grade_code, grade_name, min_percentage, max_percentage, grade_point, description, display_order)
                        VALUES (?, ?, ?, ?, ?, ?, ?)
                    ");
                    
                    foreach ($grades as $index => $grade) {
                        $stmt->execute([
                            sanitize($grade['code']),
                            sanitize($grade['name']),
                            (float)$grade['min'],
                            (float)$grade['max'],
                            (float)$grade['point'],
                            sanitize($grade['description']),
                            $index + 1
                        ]);
                    }
                    
                    $db->commit();
                    $message = "Grade scale updated successfully!";
                    $message_type = 'success';
                } catch (Exception $e) {
                    if ($db->inTransaction()) {
                        $db->rollBack();
                    }
                    $message = "Error: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
                
            case 'update_subject_settings':
                try {
                    $db->beginTransaction();
                    
                    $grade_id = (int)$_POST['grade_id'];
                    
                    // Validate grade_id exists
                    if ($grade_id <= 0) {
                        throw new Exception("Please select a grade first");
                    }
                    
                    $stmt = $db->prepare("SELECT id FROM cbc_grades WHERE id = ?");
                    $stmt->execute([$grade_id]);
                    if (!$stmt->fetch()) {
                        throw new Exception("Invalid grade selected");
                    }
                    
                    // Loop through all subjects and update grade-specific settings
                    if (isset($_POST['subjects']) && is_array($_POST['subjects'])) {
                        foreach ($_POST['subjects'] as $subject_id => $data) {
                            $pass_mark = (int)$data['pass_mark'];
                            $total_marks = (int)$data['total_marks'];
                            
                            // Validate subject exists
                            $stmt = $db->prepare("SELECT id FROM subjects WHERE id = ?");
                            $stmt->execute([$subject_id]);
                            if (!$stmt->fetch()) {
                                continue; // Skip invalid subjects
                            }
                            
                            // Insert or update grade-specific subject settings
                            $stmt = $db->prepare("
                                INSERT INTO grade_subject_settings (grade_id, subject_id, pass_mark, total_marks)
                                VALUES (?, ?, ?, ?)
                                ON DUPLICATE KEY UPDATE 
                                    pass_mark = VALUES(pass_mark),
                                    total_marks = VALUES(total_marks)
                            ");
                            $stmt->execute([$grade_id, $subject_id, $pass_mark, $total_marks]);
                        }
                    }
                    
                    // AUTO-SYNC: Update all exams for this grade with new settings
                    $sync_count = 0;
                    
                    // Get all exams for this grade
                    $stmt = $db->prepare("SELECT id FROM exams_new WHERE grade_id = ?");
                    $stmt->execute([$grade_id]);
                    $exam_ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
                    
                    foreach ($exam_ids as $exam_id) {
                        // Get all exam subjects for this exam
                        $stmt = $db->prepare("
                            SELECT es.id, es.subject_id
                            FROM exam_subjects_new es
                            WHERE es.exam_id = ?
                        ");
                        $stmt->execute([$exam_id]);
                        $exam_subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);
                        
                        foreach ($exam_subjects as $exam_subject) {
                            // Get the updated settings for this subject
                            $stmt = $db->prepare("
                                SELECT total_marks, pass_mark 
                                FROM grade_subject_settings 
                                WHERE grade_id = ? AND subject_id = ?
                            ");
                            $stmt->execute([$grade_id, $exam_subject['subject_id']]);
                            $settings = $stmt->fetch(PDO::FETCH_ASSOC);
                            
                            if ($settings) {
                                // Update exam subject with new settings
                                $stmt = $db->prepare("
                                    UPDATE exam_subjects_new 
                                    SET total_marks = ?, pass_percentage = ?
                                    WHERE id = ?
                                ");
                                $stmt->execute([
                                    $settings['total_marks'],
                                    $settings['pass_mark'],
                                    $exam_subject['id']
                                ]);
                                $sync_count++;
                            }
                        }
                    }
                    
                    $db->commit();
                    
                    $message = "âœ… Subject settings updated successfully! " . count($exam_ids) . " exam(s) automatically synced with $sync_count subject updates.";
                    $message_type = 'success';
                    
                    // Redirect back to subjects tab with grade selected
                    header("Location: new_exams?tab=subjects&grade_id=$grade_id&success=" . urlencode($message));
                    exit;
                } catch (Exception $e) {
                    if ($db->inTransaction()) {
                        $db->rollBack();
                    }
                    $message = "Error: " . $e->getMessage();
                    $message_type = 'error';
                    
                    // Redirect back to subjects tab with error
                    header("Location: new_exams?tab=subjects&error=" . urlencode($message));
                    exit;
                }
                break;
                
            case 'import_excel_results':
                header('Content-Type: application/json');
                
                try {
                    $exam_id = (int)$_POST['exam_id'];
                    
                    if (!isset($_FILES['excel_file']) || $_FILES['excel_file']['error'] !== UPLOAD_ERR_OK) {
                        echo json_encode(['success' => false, 'error' => 'No file uploaded or upload error']);
                        exit;
                    }
                    
                    $file = $_FILES['excel_file'];
                    $file_content = file_get_contents($file['tmp_name']);
                    
                    if (!$file_content) {
                        echo json_encode(['success' => false, 'error' => 'Could not read file content']);
                        exit;
                    }
                    
                    // Parse CSV content
                    $lines = explode("\n", $file_content);
                    
                    // Find data start (after empty line)
                    $data_start_index = -1;
                    for ($i = 0; $i < count($lines); $i++) {
                        if (trim($lines[$i]) === '') {
                            $data_start_index = $i + 1;
                            break;
                        }
                    }
                    
                    if ($data_start_index === -1) {
                        echo json_encode(['success' => false, 'error' => 'Invalid file format. Could not find data section.']);
                        exit;
                    }
                    
                    // Get exam subjects to map columns
                    $stmt = $db->prepare("
                        SELECT es.subject_id, es.total_marks, es.pass_percentage, s.subject_name
                        FROM exam_subjects_new es
                JOIN subjects s ON es.subject_id = s.id
                WHERE es.exam_id = ?
                ORDER BY es.sort_order, s.subject_name
                    ");
                    $stmt->execute([$exam_id]);
                    $exam_subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);
                    
                    if (empty($exam_subjects)) {
                        echo json_encode(['success' => false, 'error' => 'No subjects found for this exam']);
                        exit;
                    }
                    
                    // Get students for this exam
                    $stmt = $db->prepare("
                        SELECT s.id, s.first_name, s.last_name, 
                               CONCAT(s.first_name, ' ', s.last_name) as full_name
                        FROM students s
                        JOIN classes c ON s.class_id = c.id
                        JOIN exams_new e ON c.grade_level = (SELECT grade_name FROM cbc_grades WHERE id = e.grade_id)
                        WHERE e.id = ? AND s.status = 'active'
                        ORDER BY s.first_name, s.last_name
                    ");
                    $stmt->execute([$exam_id]);
                    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
                    
                    // Create student name lookup
                    $student_lookup = [];
                    foreach ($students as $student) {
                        $student_lookup[strtoupper($student['full_name'])] = $student['id'];
                    }
                    
                    $db->beginTransaction();
                    
                    $imported_count = 0;
                    $updated_count = 0;
                    
                    // Process data lines
                    for ($i = $data_start_index; $i < count($lines); $i++) {
                        $line = trim($lines[$i]);
                        if (empty($line)) continue;
                        
                        // Parse CSV line
                        $cells = str_getcsv($line);
                        if (count($cells) < 2) continue;
                        
                        $student_name = strtoupper(trim($cells[0], '"'));
                        if (empty($student_name)) continue;
                        
                        // Find student ID
                        $student_id = $student_lookup[$student_name] ?? null;
                        if (!$student_id) continue;
                        
                        // Process subject marks
                        for ($j = 1; $j < count($cells) - 2; $j++) { // Skip total and position columns
                            $subject_index = $j - 1;
                            if (!isset($exam_subjects[$subject_index])) continue;
                            
                            $subject = $exam_subjects[$subject_index];
                            $marks = trim($cells[$j], '"');
                            
                            if ($marks === '' || !is_numeric($marks)) continue;
                            
                            $marks = (float)$marks;
                            $total_marks = $subject['total_marks'];
                            $percentage = ($marks / $total_marks) * 100;
                            $grade = calculateGrade($percentage);
                            
                            // Generate remark
                            if ($percentage >= 90) $remark = 'Exceeding Expectations';
                            elseif ($percentage >= 80) $remark = 'Above Expectations';
                            elseif ($percentage >= 70) $remark = 'Meeting Expectations';
                            elseif ($percentage >= 60) $remark = 'Approaching Expectations';
                            elseif ($percentage >= 50) $remark = 'Below Expectations';
                            elseif ($percentage >= 40) $remark = 'Emerging';
                            else $remark = 'Needs Support';
                            
                            // Check if result exists
                            $stmt = $db->prepare("
                                SELECT id FROM student_exam_results_new 
                                WHERE exam_id = ? AND student_id = ? AND subject_id = ?
                            ");
                            $stmt->execute([$exam_id, $student_id, $subject['subject_id']]);
                            $existing = $stmt->fetch();
                            
                            if ($existing) {
                                // Update existing result
                                $stmt = $db->prepare("
                                    UPDATE student_exam_results_new 
                                    SET marks_obtained = ?, total_marks = ?, percentage = ?, grade = ?, remarks = ?, updated_at = CURRENT_TIMESTAMP
                                    WHERE id = ?
                                ");
                                $stmt->execute([$marks, $total_marks, $percentage, $grade, $remark, $existing['id']]);
                                $updated_count++;
                            } else {
                                // Insert new result
                                $stmt = $db->prepare("
                                    INSERT INTO student_exam_results_new 
                                    (student_id, exam_id, subject_id, marks_obtained, total_marks, percentage, grade, remarks, teacher_id) 
                                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                                ");
                                $stmt->execute([$student_id, $exam_id, $subject['subject_id'], $marks, $total_marks, $percentage, $grade, $remark, $_SESSION['user_id']]);
                                $imported_count++;
                            }
                        }
                    }
                    
                    // Recalculate positions
                    $stmt = $db->prepare("
                        SELECT student_id, SUM(marks_obtained) as total, AVG(percentage) as avg_pct, COUNT(*) as subj_count
                        FROM student_exam_results_new 
                        WHERE exam_id = ? 
                        GROUP BY student_id 
                        ORDER BY total DESC, avg_pct DESC
                    ");
                    $stmt->execute([$exam_id]);
                    $positions = $stmt->fetchAll(PDO::FETCH_ASSOC);
                    
                    // Delete old positions
                    $stmt = $db->prepare("DELETE FROM exam_positions_new WHERE exam_id = ?");
                    $stmt->execute([$exam_id]);
                    
                    // Insert new positions
                    $position = 1;
                    foreach ($positions as $pos) {
                        $stmt = $db->prepare("
                            INSERT INTO exam_positions_new (exam_id, student_id, position, total_marks, average_percentage, subjects_count)
                            VALUES (?, ?, ?, ?, ?, ?)
                        ");
                        $stmt->execute([$exam_id, $pos['student_id'], $position, $pos['total'], $pos['avg_pct'], $pos['subj_count']]);
                        $position++;
                    }
                    
                    // Update exam status
                    $stmt = $db->prepare("UPDATE exams_new SET status = 'completed' WHERE id = ?");
                    $stmt->execute([$exam_id]);
                    
                    $db->commit();
                    
                    echo json_encode([
                        'success' => true, 
                        'imported_count' => $imported_count,
                        'updated_count' => $updated_count
                    ]);
                    exit;
                    
                } catch (Exception $e) {
                    if ($db->inTransaction()) {
                        $db->rollBack();
                    }
                    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
                    exit;
                }
                break;

            case 'allow_result_edit':
            case 'lock_result_edit':
            case 'allow_all_result_edit':
            case 'lock_all_result_edit':
                // Results already on record are locked for teachers; the admin
                // unlocks a class + subject — or every sheet of an exam — here
                // so the teacher may revise the marks.
                $perm_action     = (string)($_POST['action'] ?? '');
                $perm_exam_id    = (int)($_POST['exam_id'] ?? 0);
                $perm_class_id   = (int)($_POST['class_id'] ?? 0);
                $perm_subject_id = (int)($_POST['subject_id'] ?? 0);
                $admin_id        = (int)$_SESSION['user_id'];
                $admin_name      = (string)($_SESSION['full_name'] ?? 'Administrator');

                $ok    = false;
                $flash = 'Could not update the editing permission.';

                if ($perm_exam_id <= 0) {
                    $flash = 'Choose an exam first.';
                } elseif ($perm_action === 'allow_all_result_edit' || $perm_action === 'lock_all_result_edit') {
                    $ok = true;
                    if ($perm_action === 'allow_all_result_edit') {
                        $count = 0;
                        foreach (rw_result_sheets_for_exam($db, $perm_exam_id) as $sheet) {
                            if (rw_edit_grant_set($db, $perm_exam_id, (int)$sheet['class_id'], (int)$sheet['subject_id'], $admin_id, $admin_name)) {
                                $count++;
                            }
                        }
                        $flash = $count > 0
                            ? 'Editing allowed for ' . $count . ' mark sheet' . ($count === 1 ? '' : 's') . '.'
                            : 'There are no results on record for this exam yet.';
                    } else {
                        rw_edit_grant_clear_all($db, $perm_exam_id);
                        $flash = 'Editing locked again for every mark sheet in this exam.';
                    }
                } elseif ($perm_class_id > 0 && $perm_subject_id > 0) {
                    $ok = ($perm_action === 'allow_result_edit')
                        ? rw_edit_grant_set($db, $perm_exam_id, $perm_class_id, $perm_subject_id, $admin_id, $admin_name)
                        : rw_edit_grant_clear($db, $perm_exam_id, $perm_class_id, $perm_subject_id);
                    $flash = $ok
                        ? ($perm_action === 'allow_result_edit' ? 'Editing allowed for that mark sheet.' : 'Editing locked again for that mark sheet.')
                        : 'Could not update the editing permission.';
                }

                header('Location: new_exams?' . http_build_query([
                    'tab' => 'results',
                    'perm_exam_id' => $perm_exam_id,
                    ($ok ? 'success' : 'error') => $flash,
                ]));
                exit;
        }
    }
}

// Check for success message
if (isset($_GET['success'])) {
    $message = $_GET['success'];
    $message_type = 'success';
}

// Check for error message
if (isset($_GET['error'])) {
    $message = $_GET['error'];
    $message_type = 'error';
}

// Get active tab from URL parameter
$active_tab = isset($_GET['tab']) ? $_GET['tab'] : 'exams';

// Check if we should auto-load results for editing
$auto_load_exam_id = isset($_GET['edit_results']) ? (int)$_GET['edit_results'] : 0;

// Get configuration data
$stmt = $db->query("SELECT config_key, config_value FROM academic_config");
$config_rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
$config = [];
foreach ($config_rows as $row) {
    $config[$row['config_key']] = $row['config_value'];
}
$grading_system = $config['grading_system'] ?? 'cbc_numeric';
$pass_mark = $config['pass_mark'] ?? 40;

// Get grade scale
$grade_scale = $db->query("SELECT * FROM grade_scale ORDER BY display_order")->fetchAll(PDO::FETCH_ASSOC);

// Get all subjects for configuration
$all_subjects = $db->query("SELECT * FROM subjects WHERE is_active = TRUE ORDER BY subject_name")->fetchAll(PDO::FETCH_ASSOC);

// Get grade-subject assignments for filtering
$stmt = $db->query("SELECT grade_id, subject_id FROM grade_subjects");
$grade_subjects_raw = $stmt->fetchAll(PDO::FETCH_ASSOC);
$grade_subjects_map = [];
foreach ($grade_subjects_raw as $gs) {
    if (!isset($grade_subjects_map[$gs['grade_id']])) {
        $grade_subjects_map[$gs['grade_id']] = [];
    }
    $grade_subjects_map[$gs['grade_id']][] = $gs['subject_id'];
}

// Get selected grade from URL (for maintaining state after save)
$selected_grade_id = isset($_GET['grade_id']) ? (int)$_GET['grade_id'] : 0;

// Get all exams
$exams = $db->query("
    SELECT e.*, et.type_name, g.grade_name, t.term_name, ay.year_name,
           COUNT(DISTINCT ser.student_id) as results_count
    FROM exams_new e
    JOIN exam_types et ON e.exam_type_id = et.id
    JOIN cbc_grades g ON e.grade_id = g.id
    JOIN terms t ON e.term_id = t.id
    JOIN academic_years ay ON e.academic_year_id = ay.id
    LEFT JOIN student_exam_results_new ser ON e.id = ser.exam_id
    GROUP BY e.id, et.id, g.id, t.id, ay.id
    ORDER BY e.created_at DESC
")->fetchAll(PDO::FETCH_ASSOC);

// Get data for dropdowns
$exam_types = $db->query("SELECT * FROM exam_types ORDER BY sort_order")->fetchAll(PDO::FETCH_ASSOC);
$grades = $db->query("SELECT * FROM cbc_grades ORDER BY grade_number")->fetchAll(PDO::FETCH_ASSOC);
$terms = $db->query("SELECT t.*, ay.year_name FROM terms t JOIN academic_years ay ON t.academic_year_id = ay.id ORDER BY t.id DESC")->fetchAll(PDO::FETCH_ASSOC);

$page_title = "Exam Management System";
include 'includes/header.php';
?>

<style>
/* Material UI Styling */
.exam-card {
    background: white;
    border-radius: 8px;
    padding: 24px;
    margin-bottom: 20px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.12), 0 1px 2px rgba(0,0,0,0.24);
    transition: all 0.3s cubic-bezier(.25,.8,.25,1);
    border-left: 4px solid #2e7d32;
}

.exam-card:hover {
    box-shadow: 0 4px 8px rgba(0,0,0,0.16), 0 3px 6px rgba(0,0,0,0.23);
    transform: translateY(-2px);
}

.exam-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    margin-bottom: 16px;
}

.exam-title {
    font-size: 18px;
    font-weight: 500;
    color: #202124;
    margin: 0 0 8px 0;
    line-height: 1.4;
}

.exam-meta {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
    margin-top: 12px;
}

.meta-badge {
    padding: 6px 12px;
    border-radius: 16px;
    font-size: 12px;
    font-weight: 500;
    display: inline-flex;
    align-items: center;
    gap: 4px;
}

.badge-type { background: #e8f5e9; color: #2e7d32; }
.badge-grade { background: #e3f2fd; color: #1976d2; }
.badge-term { background: #fff3e0; color: #f57c00; }
.badge-year { background: #f3e5f5; color: #7b1fa2; }

.status-chip {
    padding: 6px 16px;
    border-radius: 16px;
    font-size: 12px;
    font-weight: 500;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.status-scheduled { background: #e3f2fd; color: #1976d2; }
.status-completed { background: #e8f5e9; color: #2e7d32; }

.exam-actions {
    display: flex;
    gap: 8px;
    margin-top: 16px;
    flex-wrap: wrap;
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
    text-decoration: none;
    transition: all 0.2s ease;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

.btn:hover {
    box-shadow: 0 4px 8px rgba(0,0,0,0.15);
    transform: translateY(-1px);
}

.btn:active {
    transform: translateY(0);
    box-shadow: 0 1px 2px rgba(0,0,0,0.1);
}

.btn-primary { 
    background: #1976d2; 
    color: white; 
}

.btn-primary:hover { 
    background: #1565c0; 
}

.btn-success { 
    background: #2e7d32; 
    color: white; 
}

.btn-success:hover { 
    background: #1b5e20; 
}

.btn-warning { 
    background: #f57c00; 
    color: white; 
}

.btn-warning:hover { 
    background: #e65100; 
}

.btn-danger { 
    background: #d32f2f; 
    color: white; 
}

.btn-danger:hover { 
    background: #c62828; 
}

.btn .mi {
    font-size: 18px;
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
    animation: fadeIn 0.3s ease;
}

@keyframes fadeIn {
    from { opacity: 0; }
    to { opacity: 1; }
}

.modal-content {
    background: white;
    border-radius: 8px;
    padding: 24px;
    max-width: 600px;
    width: 90%;
    max-height: 90vh;
    overflow-y: auto;
    box-shadow: 0 11px 15px -7px rgba(0,0,0,0.2), 0 24px 38px 3px rgba(0,0,0,0.14), 0 9px 46px 8px rgba(0,0,0,0.12);
    animation: slideUp 0.3s ease;
}

@keyframes slideUp {
    from { 
        opacity: 0;
        transform: translateY(20px); 
    }
    to { 
        opacity: 1;
        transform: translateY(0); 
    }
}

.form-group {
    margin-bottom: 20px;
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
    border-radius: 4px;
    font-size: 14px;
    box-sizing: border-box;
    transition: all 0.2s ease;
    font-family: 'Roboto', sans-serif;
}

.form-control:focus {
    outline: none;
    border-color: #2e7d32;
    box-shadow: 0 0 0 2px rgba(46, 125, 50, 0.2);
}

.form-control:hover {
    border-color: #9aa0a6;
}

.alert {
    padding: 16px;
    border-radius: 4px;
    margin-bottom: 20px;
    display: flex;
    align-items: center;
    gap: 12px;
    animation: slideIn 0.3s ease;
}

@keyframes slideIn {
    from { 
        opacity: 0;
        transform: translateX(-20px); 
    }
    to { 
        opacity: 1;
        transform: translateX(0); 
    }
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

.alert .mi {
    font-size: 20px;
}

.tabs {
    display: flex;
    border-bottom: 2px solid #e0e0e0;
    margin-bottom: 24px;
    background: white;
    border-radius: 8px 8px 0 0;
    padding: 0 16px;
}

.tab {
    padding: 16px 24px;
    background: none;
    border: none;
    cursor: pointer;
    font-size: 14px;
    font-weight: 500;
    color: #5f6368;
    border-bottom: 3px solid transparent;
    transition: all 0.2s ease;
    display: flex;
    align-items: center;
    gap: 8px;
}

.tab:hover {
    background: #f8f9fa;
    color: #2e7d32;
}

.tab.active {
    color: #2e7d32;
    border-bottom-color: #1976d2;
}

.tab-content {
    display: none;
}

.tab-content.active {
    display: block;
}

/* ===== Compact mono overrides ===== */
.ex-head { display: flex; justify-content: space-between; align-items: flex-end; gap: 12px; flex-wrap: wrap; margin-bottom: 12px; }
.ex-head h2 { margin: 0 0 3px; font-size: 20px; font-weight: 600; color: var(--mono-text); }
.ex-head p { margin: 0; font-size: 12.5px; color: var(--mono-muted); }

.tabs { display: flex; flex-direction: row; flex-wrap: wrap; gap: 2px; padding: 6px; margin-bottom: 12px; background: var(--mono-surface-2) !important; border: 1px solid var(--mono-border) !important; border-radius: 10px !important; overflow-x: auto; }
.tab { display: inline-flex; align-items: center; height: 30px; padding: 0 12px; border: none !important; border-radius: 6px; background: transparent; font-family: inherit; font-size: 12px; font-weight: 500; color: var(--mono-text-2); white-space: nowrap; }
.tab:hover { background: var(--mono-hover) !important; color: var(--mono-text); }
.tab.active { background: var(--mono-solid) !important; color: var(--mono-on-solid) !important; border: none !important; }
.tab-content { padding: 0; background: transparent; }

body .btn { height: 30px; padding: 0 12px; font-family: inherit; font-size: 12px; font-weight: 500; text-transform: none; border-radius: 6px; background: transparent !important; color: var(--mono-text) !important; border: 1px solid var(--mono-border-strong) !important; box-shadow: none !important; }
body .btn:hover { background: var(--mono-hover) !important; color: var(--mono-text) !important; transform: none !important; box-shadow: none !important; }
body .btn .mi { font-size: 16px; }
body .btn-primary { background: var(--mono-solid) !important; color: var(--mono-on-solid) !important; border-color: var(--mono-solid) !important; }
body .btn-success, body .btn-warning { background: transparent !important; color: var(--mono-text) !important; border-color: var(--mono-border-strong) !important; }
body .btn-secondary { background: transparent !important; color: var(--mono-text) !important; border: 1px solid var(--mono-border) !important; }

.exam-card { background: var(--mono-surface); border: 1px solid var(--mono-border) !important; border-left: 1px solid var(--mono-border) !important; border-radius: 10px; box-shadow: none !important; padding: 14px; margin-bottom: 10px; }
.exam-card:hover { transform: none !important; box-shadow: none !important; }
.exam-header { flex-wrap: wrap; gap: 8px; margin-bottom: 4px; }
.exam-header > div { flex: 1 1 200px; min-width: 0; }
.exam-title { font-size: 14px !important; font-weight: 600 !important; color: var(--mono-text) !important; line-height: 1.3; margin: 0 0 6px; }
.exam-meta { gap: 6px; margin-top: 8px; align-items: center; }
.meta-badge, .status-chip { height: auto !important; line-height: 1.5; white-space: nowrap; }
.meta-badge { padding: 1px 8px !important; font-size: 10px !important; font-weight: 600; letter-spacing: .4px; text-transform: uppercase; border: 1px solid var(--mono-border) !important; border-radius: 999px; background: transparent !important; color: var(--mono-muted) !important; }
.status-chip { padding: 1px 8px !important; font-size: 10px !important; font-weight: 600; letter-spacing: .4px; border: 1px solid var(--mono-border-strong) !important; border-radius: 999px; background: transparent !important; color: var(--mono-text) !important; }
.exam-actions { display: flex; flex-wrap: wrap; gap: 6px; padding-top: 10px; border-top: 1px solid var(--mono-border); }
.exam-actions .btn { height: 28px; font-size: 12px; }

.tab-content > div[style*="background: white"] { background: var(--mono-surface) !important; border: 1px solid var(--mono-border) !important; border-radius: 10px !important; box-shadow: none !important; padding: 14px !important; margin-bottom: 12px !important; }
.tab-content div[style*="background: #e3f2fd"] { background: var(--mono-surface-2) !important; border-left: 3px solid var(--mono-border-strong) !important; color: var(--mono-text) !important; }
.tab-content div[style*="background: #f8f9fa"] { background: var(--mono-surface-2) !important; border: 1px solid var(--mono-border) !important; }
.tab-content h3 { font-size: 14px !important; font-weight: 600 !important; color: var(--mono-text) !important; }
.tab-content p { color: var(--mono-muted); }

.modal { background: rgba(0, 0, 0, .45); padding: 16px; }
.modal-content { padding: 14px; border-radius: 10px; border: 1px solid var(--mono-border); background: var(--mono-surface); box-shadow: var(--mono-shadow); }
.form-group { margin-bottom: 10px; }
.form-group label { margin-bottom: 5px; font-size: 10.5px; font-weight: 600; letter-spacing: .5px; text-transform: uppercase; color: var(--mono-muted); }
.form-control { height: 34px; padding: 0 10px; font-size: 12.5px; background: var(--mono-surface-2) !important; border: 1px solid var(--mono-border) !important; border-radius: 6px; }

.alert { padding: 9px 12px; margin-bottom: 12px; font-size: 12.5px; border-radius: 8px; background: var(--mono-surface) !important; color: var(--mono-text) !important; border: 1px solid var(--mono-border-strong) !important; border-left-width: 3px; }
.alert-success, .alert-error { background: var(--mono-surface) !important; color: var(--mono-text) !important; }

/* Exam list filters (All Exams tab) */
.exam-filters { display: grid; grid-template-columns: 2fr 1fr 1fr 1fr; gap: 10px; margin-bottom: 14px; }
.exam-search { position: relative; display: flex; align-items: center; }
.exam-search .mi { position: absolute; left: 10px; font-size: 18px; color: var(--mono-muted); pointer-events: none; }
.exam-search input { width: 100%; height: 34px; padding: 0 10px 0 36px; font-size: 12.5px; background: var(--mono-surface-2); border: 1px solid var(--mono-border); border-radius: 6px; color: var(--mono-text); }
.exam-search input:focus { outline: none; border-color: var(--mono-border-strong); }
.exam-no-match { display: flex; align-items: center; justify-content: center; gap: 8px; padding: 40px 20px; color: var(--mono-muted); border: 1px dashed var(--mono-border); border-radius: 10px; }
.exam-no-match .mi { font-size: 32px; }
@media (max-width: 900px) { .exam-filters { grid-template-columns: 1fr 1fr; } }
@media (max-width: 560px) { .exam-filters { grid-template-columns: 1fr; } }
</style>

<?php if ($message): ?>
<div class="alert alert-<?php echo $message_type; ?>">
    <span class="mi <?php echo 'mi-' . ($message_type == 'success' ? 'check_circle' : 'error'); ?>"></span>
    <span><?php echo htmlspecialchars($message); ?></span>
</div>
<?php endif; ?>

<div class="ex-head">
    <div>
        <h2>Exams</h2>
        <p>Manage exams by academic year, term and type.</p>
    </div>
    <button onclick="openCreateModal()" class="btn btn-primary">
        <span class="mi mi-add"></span>
        Create Exam
    </button>
</div>

<div class="tabs">
    <button class="tab <?php echo $active_tab == 'exams' ? 'active' : ''; ?>" onclick="switchTab('exams')">All Exams</button>
    <button class="tab <?php echo $active_tab == 'results' ? 'active' : ''; ?>" onclick="switchTab('results')">Key Results</button>
    <button class="tab <?php echo $active_tab == 'reports' ? 'active' : ''; ?>" onclick="switchTab('reports')">Reports</button>
    <button class="tab <?php echo $active_tab == 'sms' ? 'active' : ''; ?>" onclick="switchTab('sms')">Send SMS</button>
    <button class="tab <?php echo $active_tab == 'grade_scale' ? 'active' : ''; ?>" onclick="switchTab('grade_scale')">Grade Scale</button>
</div>

<div id="exams-tab" class="tab-content <?php echo $active_tab == 'exams' ? 'active' : ''; ?>">
    <?php if (empty($exams)): ?>
        <div style="text-align: center; padding: 60px 20px; color: #5f6368;">
            <span class="mi mi-quiz" style="font-size: 64px; color: #e0e0e0;"></span>
            <h3>No Exams Created</h3>
            <p>Create your first exam to get started</p>
            <button onclick="openCreateModal()" class="btn btn-primary">Create Exam</button>
        </div>
    <?php else: ?>
        <?php
        // Distinct filter options for the exam list
        $list_grades = $list_terms = $list_types = [];
        foreach ($exams as $e) {
            $list_grades[$e['grade_name']] = $e['grade_name'];
            $list_terms[$e['term_name']]   = $e['term_name'];
            $list_types[$e['type_name']]   = $e['type_name'];
        }
        ksort($list_grades); ksort($list_terms); ksort($list_types);
        ?>
        <div class="exam-filters">
            <div class="exam-search">
                <span class="mi mi-search"></span>
                <input type="text" id="examSearch" placeholder="Search exams by name, grade, term..." oninput="filterExams()">
            </div>
            <select id="examGradeFilter" class="form-control" onchange="filterExams()">
                <option value="">All Grades</option>
                <?php foreach ($list_grades as $g): ?>
                <option value="<?php echo htmlspecialchars($g); ?>"><?php echo htmlspecialchars($g); ?></option>
                <?php endforeach; ?>
            </select>
            <select id="examTermFilter" class="form-control" onchange="filterExams()">
                <option value="">All Terms</option>
                <?php foreach ($list_terms as $t): ?>
                <option value="<?php echo htmlspecialchars($t); ?>"><?php echo htmlspecialchars($t); ?></option>
                <?php endforeach; ?>
            </select>
            <select id="examTypeFilter" class="form-control" onchange="filterExams()">
                <option value="">All Exam Types</option>
                <?php foreach ($list_types as $ty): ?>
                <option value="<?php echo htmlspecialchars($ty); ?>"><?php echo htmlspecialchars($ty); ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div id="examNoMatch" class="exam-no-match" style="display:none;">
            <span class="mi mi-search_off"></span>
            No exams match your filters.
        </div>

        <?php foreach ($exams as $exam): ?>
        <div class="exam-card"
             data-name="<?php echo htmlspecialchars(strtolower($exam['exam_name'] . ' ' . $exam['grade_name'] . ' ' . $exam['term_name'] . ' ' . $exam['type_name'] . ' ' . $exam['year_name'])); ?>"
             data-grade="<?php echo htmlspecialchars($exam['grade_name']); ?>"
             data-term="<?php echo htmlspecialchars($exam['term_name']); ?>"
             data-type="<?php echo htmlspecialchars($exam['type_name']); ?>">
            <div class="exam-header">
                <div style="flex: 1;">
                    <h3 class="exam-title"><?php echo htmlspecialchars($exam['exam_name']); ?></h3>
                    <div class="exam-meta">
                        <span class="meta-badge badge-type"><?php echo $exam['type_name']; ?></span>
                        <span class="meta-badge badge-grade"><?php echo $exam['grade_name']; ?></span>
                        <span class="meta-badge badge-term"><?php echo $exam['term_name']; ?></span>
                        <span class="meta-badge badge-year"><?php echo $exam['year_name']; ?></span>
                    </div>
                </div>
                <span class="status-chip status-<?php echo $exam['status']; ?>">
                    <?php echo ucfirst($exam['status']); ?>
                </span>
            </div>
            
            <div style="color: #5f6368; font-size: 14px; margin-bottom: 12px;">
                <strong><?php echo $exam['results_count']; ?></strong> students have results entered
            </div>
            
            <div class="exam-actions">
                <button onclick="viewResults(<?php echo $exam['id']; ?>)" class="btn">
                    <span class="mi mi-assessment"></span>
                    View Results
                </button>
                <button onclick="keyResults(<?php echo $exam['id']; ?>)" class="btn btn-success">
                    <span class="mi mi-edit"></span>
                    Key Results
                </button>
                <button onclick="editExam(<?php echo $exam['id']; ?>)" class="btn btn-warning">
                    <span class="mi mi-edit_note"></span>
                    Edit
                </button>
                <button onclick="deleteExam(<?php echo $exam['id']; ?>)" class="btn">
                    <span class="mi mi-delete"></span>
                    Delete
                </button>
            </div>
        </div>
        <?php endforeach; ?>
        <script>
        // Filter the exam cards by search text + Grade / Term / Exam Type
        function filterExams() {
            const q  = (document.getElementById('examSearch').value || '').toLowerCase().trim();
            const g  = document.getElementById('examGradeFilter').value;
            const t  = document.getElementById('examTermFilter').value;
            const ty = document.getElementById('examTypeFilter').value;
            const cards = document.querySelectorAll('#exams-tab .exam-card');
            let shown = 0;
            cards.forEach(function (card) {
                const name = card.getAttribute('data-name') || '';
                const ok = (!q  || name.indexOf(q) !== -1)
                        && (!g  || card.getAttribute('data-grade') === g)
                        && (!t  || card.getAttribute('data-term') === t)
                        && (!ty || card.getAttribute('data-type') === ty);
                card.style.display = ok ? '' : 'none';
                if (ok) shown++;
            });
            const noMatch = document.getElementById('examNoMatch');
            if (noMatch) noMatch.style.display = (shown === 0 && cards.length > 0) ? 'flex' : 'none';
        }
        </script>
    <?php endif; ?>
</div>

<div id="results-tab" class="tab-content <?php echo $active_tab == 'results' ? 'active' : ''; ?>">
    <div style="background: white; border-radius: 8px; padding: 24px; margin-bottom: 20px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
        <h3 style="margin: 0 0 16px 0;">Select Exam to Key Results</h3>

        <!-- Step 1: Grade Filter -->
        <div style="display: grid; grid-template-columns: 1fr 1fr 2fr; gap: 16px; align-items: end; margin-bottom: 8px;">
            <div class="form-group" style="margin-bottom: 0;">
                <label style="font-size: 13px; font-weight: 600; color: #5f6368; margin-bottom: 6px; display: block;">
                    <span class="mi mi-school" style="font-size: 16px; vertical-align: middle; color: #1976d2;"></span>
                    Filter by Grade
                </label>
                <select id="gradeFilter" class="form-control" onchange="onGradeFilterChange()">
                    <option value="">-- All Grades --</option>
                    <?php foreach ($grades as $grade): ?>
                    <option value="<?php echo htmlspecialchars($grade['grade_name']); ?>" data-grade-id="<?php echo $grade['id']; ?>">
                        <?php echo htmlspecialchars($grade['grade_name']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group" style="margin-bottom: 0;">
                <label style="font-size: 13px; font-weight: 600; color: #5f6368; margin-bottom: 6px; display: block;">
                    <span class="mi mi-group_work" style="font-size: 16px; vertical-align: middle; color: #7b1fa2;"></span>
                    Filter by Stream
                </label>
                <select id="streamFilter" class="form-control" onchange="onStreamFilterChange()" disabled>
                    <option value="">-- All Streams --</option>
                </select>
            </div>

            <div class="form-group" style="margin-bottom: 0;">
                <label style="font-size: 13px; font-weight: 600; color: #5f6368; margin-bottom: 6px; display: block;">
                    <span class="mi mi-quiz" style="font-size: 16px; vertical-align: middle; color: #2e7d32;"></span>
                    Choose Exam *
                </label>
                <select id="examSelector" class="form-control" onchange="loadSelectedExam()">
                    <option value="">-- Select an exam to enter results --</option>
                    <?php foreach ($exams as $exam): ?>
                    <option value="<?php echo $exam['id']; ?>" 
                            data-grade="<?php echo htmlspecialchars($exam['grade_name']); ?>">
                        <?php echo htmlspecialchars($exam['exam_name']); ?> 
                        (<?php echo $exam['results_count']; ?> students with results)
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div id="streamInfo" style="display:none; padding: 8px 12px; background: #e8f5e9; border-radius: 4px; font-size: 13px; color: #2e7d32; margin-top: 8px;">
            <span class="mi mi-filter_alt" style="font-size: 15px; vertical-align: middle;"></span>
            Showing results filtered by stream â€” only students in the selected stream will be displayed.
        </div>
    </div>

    <?php
    /* ------------------------------------------------------------------
       Result editing permissions
       Results already on record are locked for teachers. Allow editing for
       a class & subject here so the teacher may revise the marks and
       resubmit them for approval.
       ------------------------------------------------------------------ */
    rw_ensure_tables($db);
    $perm_exam_id = isset($_GET['perm_exam_id']) ? (int)$_GET['perm_exam_id'] : 0;
    $perm_sheets  = $perm_exam_id > 0 ? rw_result_sheets_for_exam($db, $perm_exam_id) : [];
    $perm_grants  = $perm_exam_id > 0 ? rw_edit_grants_for_exam($db, $perm_exam_id) : [];
    ?>
    <div style="background: white; border-radius: 8px; padding: 24px; margin-bottom: 20px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
        <h3 style="margin: 0 0 6px 0;">Result Editing Permissions</h3>
        <p style="color: #5f6368; font-size: 13px; margin: 0 0 16px 0;">
            Results that have already been entered are locked for teachers. Allow editing for a class &amp; subject so the teacher can revise the marks and resubmit them for approval.
        </p>

        <form method="GET" style="margin-bottom: 16px;">
            <input type="hidden" name="tab" value="results">
            <div class="form-group" style="margin-bottom: 0; max-width: 420px;">
                <label style="font-size: 13px; font-weight: 600; color: #5f6368; margin-bottom: 6px; display: block;">
                    <span class="mi mi-quiz" style="font-size: 16px; vertical-align: middle; color: #1976d2;"></span>
                    Choose Exam
                </label>
                <select name="perm_exam_id" class="form-control" onchange="this.form.submit()">
                    <option value="">-- Select an exam --</option>
                    <?php foreach ($exams as $exam): ?>
                    <option value="<?php echo (int)$exam['id']; ?>" <?php echo $perm_exam_id == $exam['id'] ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($exam['exam_name'] . ' - ' . $exam['grade_name']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </form>

        <?php if ($perm_exam_id > 0 && !empty($perm_sheets)): ?>
        <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap; margin-bottom:14px;">
            <span style="font-size:12.5px; color:#5f6368;">
                <?php echo count($perm_sheets); ?> mark sheet<?php echo count($perm_sheets) === 1 ? '' : 's'; ?>
                &middot; <?php echo count($perm_grants); ?> allowed to edit
            </span>
            <span style="flex:1 1 20px;"></span>
            <form method="POST" style="display:inline;" onsubmit="return confirm('Allow teachers to edit ALL mark sheets for this exam?');">
                <input type="hidden" name="action" value="allow_all_result_edit">
                <input type="hidden" name="exam_id" value="<?php echo $perm_exam_id; ?>">
                <button type="submit" class="btn btn-success" style="padding:6px 12px; font-size:12.5px;">
                    <span class="mi mi-done_all"></span> Allow all
                </button>
            </form>
            <form method="POST" style="display:inline;" onsubmit="return confirm('Lock editing again for ALL mark sheets in this exam?');">
                <input type="hidden" name="action" value="lock_all_result_edit">
                <input type="hidden" name="exam_id" value="<?php echo $perm_exam_id; ?>">
                <button type="submit" class="btn" style="padding:6px 12px; font-size:12.5px;">
                    <span class="mi mi-lock"></span> Lock all
                </button>
            </form>
        </div>
        <?php endif; ?>

        <?php if ($perm_exam_id > 0): ?>
            <?php if (empty($perm_sheets)): ?>
            <p style="color: #5f6368; font-size: 13px; margin: 0;">No results have been entered for this exam yet.</p>
            <?php else: ?>
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse;">
                    <thead>
                        <tr>
                            <th style="text-align: left; padding: 10px 12px; font-size: 12px; color: #5f6368; border-bottom: 1px solid #e6e8eb; text-transform: uppercase; letter-spacing: .3px;">Class</th>
                            <th style="text-align: left; padding: 10px 12px; font-size: 12px; color: #5f6368; border-bottom: 1px solid #e6e8eb; text-transform: uppercase; letter-spacing: .3px;">Subject</th>
                            <th style="text-align: center; padding: 10px 12px; font-size: 12px; color: #5f6368; border-bottom: 1px solid #e6e8eb; text-transform: uppercase; letter-spacing: .3px;">Marks</th>
                            <th style="text-align: left; padding: 10px 12px; font-size: 12px; color: #5f6368; border-bottom: 1px solid #e6e8eb; text-transform: uppercase; letter-spacing: .3px;">Editing</th>
                            <th style="text-align: right; padding: 10px 12px; font-size: 12px; color: #5f6368; border-bottom: 1px solid #e6e8eb; text-transform: uppercase; letter-spacing: .3px;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($perm_sheets as $sheet):
                            $grant = $perm_grants[(int)$sheet['class_id'] . ':' . (int)$sheet['subject_id']] ?? null;
                        ?>
                        <tr>
                            <td style="padding: 10px 12px; font-size: 13.5px;"><?php echo htmlspecialchars($sheet['class_name']); ?></td>
                            <td style="padding: 10px 12px; font-size: 13.5px;"><?php echo htmlspecialchars($sheet['subject_name']); ?></td>
                            <td style="padding: 10px 12px; font-size: 13.5px; text-align: center;"><?php echo (int)$sheet['marks_count']; ?></td>
                            <td style="padding: 10px 12px; font-size: 13px;">
                                <?php if ($grant): ?>
                                    <span style="color: #1b7f3b; font-weight: 600;">Allowed</span>
                                    <div style="font-size: 11.5px; color: #80868b;">by <?php echo htmlspecialchars((string)($grant['granted_by_name'] ?: 'administrator')); ?></div>
                                <?php else: ?>
                                    <span style="color: #5f6368; font-weight: 600;">Locked</span>
                                <?php endif; ?>
                            </td>
                            <td style="padding: 10px 12px; text-align: right;">
                                <?php if ($grant): ?>
                                <form method="POST" style="display: inline;" onsubmit="return confirm('Lock editing again for this class & subject?');">
                                    <input type="hidden" name="action" value="lock_result_edit">
                                    <input type="hidden" name="exam_id" value="<?php echo $perm_exam_id; ?>">
                                    <input type="hidden" name="class_id" value="<?php echo (int)$sheet['class_id']; ?>">
                                    <input type="hidden" name="subject_id" value="<?php echo (int)$sheet['subject_id']; ?>">
                                    <button type="submit" class="btn" style="padding: 6px 12px; font-size: 12.5px;">
                                        <span class="mi mi-lock"></span> Lock
                                    </button>
                                </form>
                                <?php else: ?>
                                <form method="POST" style="display: inline;">
                                    <input type="hidden" name="action" value="allow_result_edit">
                                    <input type="hidden" name="exam_id" value="<?php echo $perm_exam_id; ?>">
                                    <input type="hidden" name="class_id" value="<?php echo (int)$sheet['class_id']; ?>">
                                    <input type="hidden" name="subject_id" value="<?php echo (int)$sheet['subject_id']; ?>">
                                    <button type="submit" class="btn btn-success" style="padding: 6px 12px; font-size: 12.5px;">
                                        <span class="mi mi-edit"></span> Allow editing
                                    </button>
                                </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <!-- Student search bar for results entry -->
    <div id="resultsSearchBar" style="display:none; padding: 10px 0 4px 0;">
        <div style="position:relative; max-width:360px;">
            <span class="mi mi-search" style="position:absolute;left:10px;top:50%;transform:translateY(-50%);color:#9e9e9e;font-size:20px;pointer-events:none;"></span>
            <input type="text" id="resultsSearchInput" placeholder="Search student name or admission no..."
                   oninput="filterResultsTable(this.value)"
                   style="width:100%;padding:9px 70px 9px 38px;border:1px solid #dadce0;border-radius:6px;font-size:13px;box-sizing:border-box;outline:none;"
                   onfocus="this.style.borderColor='#1976d2';this.style.boxShadow='0 0 0 2px rgba(25,118,210,0.15);'"
                   onblur="this.style.borderColor='#dadce0';this.style.boxShadow='none';"/>
            <span id="resultsSearchCount" style="position:absolute;right:10px;top:50%;transform:translateY(-50%);font-size:12px;color:#9e9e9e;"></span>
        </div>
    </div>

    <!-- Student search bar for results entry -->
    <div id="resultsSearchBar" style="display:none; padding: 10px 0 4px 0;">
        <div style="position:relative; max-width:360px;">
            <span class="mi mi-search" style="position:absolute;left:10px;top:50%;transform:translateY(-50%);color:#9e9e9e;font-size:20px;pointer-events:none;"></span>
            <input type="text" id="resultsSearchInput" placeholder="Search student name or admission no..."
                   oninput="filterResultsTable(this.value)"
                   style="width:100%;padding:9px 70px 9px 38px;border:1px solid #dadce0;border-radius:6px;font-size:13px;box-sizing:border-box;outline:none;">
            <span id="resultsSearchCount" style="position:absolute;right:10px;top:50%;transform:translateY(-50%);font-size:12px;color:#9e9e9e;"></span>
        </div>
    </div>
    <div id="resultsContainer"></div>
</div>

<div id="reports-tab" class="tab-content <?php echo $active_tab == 'reports' ? 'active' : ''; ?>">
    <div style="background: white; border-radius: 8px; padding: 24px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
        <h3 style="margin: 0 0 20px 0;">Exam Reports & Analytics</h3>
        <iframe id="reportsFrame" src="exam_analytics.php" style="width: 100%; height: 900px; border: none; border-radius: 8px;"></iframe>
    </div>
</div>

<div id="sms-tab" class="tab-content <?php echo $active_tab == 'sms' ? 'active' : ''; ?>">
    <div style="background: white; border-radius: 8px; padding: 24px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
        <h3 style="margin: 0 0 20px 0;">Send SMS to Parents</h3>
        <iframe src="send_results_sms.php" style="width: 100%; height: 800px; border: none; border-radius: 8px;"></iframe>
    </div>
</div>

<!-- Grade Scale Tab -->
<div id="grade_scale-tab" class="tab-content <?php echo $active_tab == 'grade_scale' ? 'active' : ''; ?>">
    <div style="background: white; border-radius: 8px; padding: 24px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
        <h3 style="margin: 0 0 20px 0;">CBC Grade Scale Configuration</h3>
        
        <div style="background: #e3f2fd; border-left: 4px solid #1976d2; padding: 16px; border-radius: 4px; margin-bottom: 24px;">
            <strong>Note:</strong> Configure the grade scale based on Kenya's CBC system. The system supports both numeric (1-7) and indicator (EE1, EE2, etc.) grading.
        </div>
        
        <form method="POST" id="gradeScaleForm">
            <input type="hidden" name="action" value="update_grade_scale">
            
            <div style="display: grid; grid-template-columns: 100px 200px 100px 100px 100px 1fr 50px; gap: 12px; font-weight: 500; background: #f5f5f5; padding: 12px; border-radius: 4px; margin-bottom: 12px;">
                <div>Code</div>
                <div>Name</div>
                <div>Min %</div>
                <div>Max %</div>
                <div>Point</div>
                <div>Description</div>
                <div></div>
            </div>
            
            <div id="gradeRows">
                <?php if (empty($grade_scale)): ?>
                <!-- Default CBC Indicator Grades -->
                <?php
                $default_grades = [
                    ['code' => 'EE1', 'name' => 'Exceeding Expectations', 'min' => 90, 'max' => 100, 'point' => 7, 'desc' => 'Exceptional mastery'],
                    ['code' => 'EE2', 'name' => 'Exceeding Expectations', 'min' => 75, 'max' => 89, 'point' => 6.5, 'desc' => 'Exceeding expectations'],
                    ['code' => 'ME1', 'name' => 'Meeting Expectations', 'min' => 58, 'max' => 74, 'point' => 6, 'desc' => 'Meeting expectations'],
                    ['code' => 'ME2', 'name' => 'Meeting Expectations', 'min' => 41, 'max' => 57, 'point' => 5, 'desc' => 'Meeting expectations'],
                    ['code' => 'AE1', 'name' => 'Approaching Expectations', 'min' => 31, 'max' => 40, 'point' => 4, 'desc' => 'Approaching expectations'],
                    ['code' => 'AE2', 'name' => 'Approaching Expectations', 'min' => 21, 'max' => 30, 'point' => 3, 'desc' => 'Approaching expectations'],
                    ['code' => 'BE1', 'name' => 'Below Expectations', 'min' => 11, 'max' => 20, 'point' => 2, 'desc' => 'Below expectations'],
                    ['code' => 'BE2', 'name' => 'Below Expectations', 'min' => 0, 'max' => 10, 'point' => 1, 'desc' => 'Needs support']
                ];
                foreach ($default_grades as $index => $grade):
                ?>
                <div class="grade-row" style="display: grid; grid-template-columns: 100px 200px 100px 100px 100px 1fr 50px; gap: 12px; margin-bottom: 12px; align-items: center;">
                    <input type="text" name="grades[<?php echo $index; ?>][code]" value="<?php echo $grade['code']; ?>" required style="padding: 8px; border: 1px solid #dadce0; border-radius: 4px;">
                    <input type="text" name="grades[<?php echo $index; ?>][name]" value="<?php echo $grade['name']; ?>" required style="padding: 8px; border: 1px solid #dadce0; border-radius: 4px;">
                    <input type="number" name="grades[<?php echo $index; ?>][min]" value="<?php echo $grade['min']; ?>" step="0.01" required style="padding: 8px; border: 1px solid #dadce0; border-radius: 4px;">
                    <input type="number" name="grades[<?php echo $index; ?>][max]" value="<?php echo $grade['max']; ?>" step="0.01" required style="padding: 8px; border: 1px solid #dadce0; border-radius: 4px;">
                    <input type="number" name="grades[<?php echo $index; ?>][point]" value="<?php echo $grade['point']; ?>" step="0.1" required style="padding: 8px; border: 1px solid #dadce0; border-radius: 4px;">
                    <input type="text" name="grades[<?php echo $index; ?>][description]" value="<?php echo $grade['desc']; ?>" style="padding: 8px; border: 1px solid #dadce0; border-radius: 4px;">
                    <button type="button" onclick="removeGrade(this)" class="btn" style="padding: 8px; background: #f44336; color: white;">
                        <span class="mi mi-delete"></span>
                    </button>
                </div>
                <?php endforeach; ?>
                <?php else: ?>
                <?php foreach ($grade_scale as $index => $grade): ?>
                <div class="grade-row" style="display: grid; grid-template-columns: 100px 200px 100px 100px 100px 1fr 50px; gap: 12px; margin-bottom: 12px; align-items: center;">
                    <input type="text" name="grades[<?php echo $index; ?>][code]" value="<?php echo htmlspecialchars($grade['grade_code']); ?>" required style="padding: 8px; border: 1px solid #dadce0; border-radius: 4px;">
                    <input type="text" name="grades[<?php echo $index; ?>][name]" value="<?php echo htmlspecialchars($grade['grade_name']); ?>" required style="padding: 8px; border: 1px solid #dadce0; border-radius: 4px;">
                    <input type="number" name="grades[<?php echo $index; ?>][min]" value="<?php echo $grade['min_percentage']; ?>" step="0.01" required style="padding: 8px; border: 1px solid #dadce0; border-radius: 4px;">
                    <input type="number" name="grades[<?php echo $index; ?>][max]" value="<?php echo $grade['max_percentage']; ?>" step="0.01" required style="padding: 8px; border: 1px solid #dadce0; border-radius: 4px;">
                    <input type="number" name="grades[<?php echo $index; ?>][point]" value="<?php echo $grade['grade_point']; ?>" step="0.1" required style="padding: 8px; border: 1px solid #dadce0; border-radius: 4px;">
                    <input type="text" name="grades[<?php echo $index; ?>][description]" value="<?php echo htmlspecialchars($grade['description']); ?>" style="padding: 8px; border: 1px solid #dadce0; border-radius: 4px;">
                    <button type="button" onclick="removeGrade(this)" class="btn" style="padding: 8px; background: #f44336; color: white;">
                        <span class="mi mi-delete"></span>
                    </button>
                </div>
                <?php endforeach; ?>
                <?php endif; ?>
            </div>
            
            <div style="margin: 20px 0;">
                <button type="button" onclick="addGrade()" class="btn btn-secondary">
                    <span class="mi mi-add"></span>
                    Add Grade
                </button>
            </div>
            
            <button type="submit" class="btn btn-primary">
                <span class="mi mi-save"></span>
                Save Grade Scale
            </button>
        </form>
    </div>
</div>

<!-- Create Exam Modal -->
<div id="createModal" class="modal">
    <div class="modal-content">
        <h3 style="margin: 0 0 20px 0;">Create New Exam</h3>
        
        <form method="POST">
            <input type="hidden" name="action" value="create_exam">
            
            <div class="form-group">
                <label>Exam Type *</label>
                <select name="exam_type_id" class="form-control" required>
                    <option value="">Select Exam Type</option>
                    <?php foreach ($exam_types as $type): ?>
                    <option value="<?php echo $type['id']; ?>"><?php echo $type['type_name']; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="form-group">
                <label>Grade *</label>
                <select name="grade_id" class="form-control" required onchange="loadGradeSubjects(this.value)">
                    <option value="">Select Grade</option>
                    <option value="all">ðŸ“š All Grades (Bulk Create)</option>
                    <?php foreach ($grades as $grade): ?>
                    <option value="<?php echo $grade['id']; ?>"><?php echo $grade['grade_name']; ?></option>
                    <?php endforeach; ?>
                </select>
                <small style="color: #5f6368; font-size: 12px; margin-top: 4px; display: block;">
                    Select "All Grades" to create exams for all grades at once
                </small>
            </div>
            
            <div class="form-group">
                <label>Term *</label>
                <select name="term_id" class="form-control" required>
                    <option value="">Select Term</option>
                    <?php foreach ($terms as $term): ?>
                    <option value="<?php echo $term['id']; ?>"><?php echo $term['year_name']; ?> - <?php echo $term['term_name']; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="form-group">
                <label>Exam Date *</label>
                <input type="date" name="exam_date" class="form-control" required>
            </div>
            
            <div class="form-group">
                <label>Instructions (Optional)</label>
                <textarea name="instructions" class="form-control" rows="3"></textarea>
            </div>
            
            <!-- Subject Marks Configuration -->
            <div id="subjectMarksSection" style="display: none;">
                <div class="form-group">
                    <label style="display: flex; align-items: center; gap: 8px; margin-bottom: 16px;">
                        <span class="mi mi-subject" style="color: #1976d2;"></span>
                        Subject Marks Configuration
                    </label>
                    <div style="background: #f8f9fa; padding: 16px; border-radius: 6px; margin-bottom: 16px;">
                        <p style="margin: 0; font-size: 13px; color: #5f6368;">
                            ðŸ“ Set the "out of" marks and pass marks for each subject in this exam. 
                            These settings are specific to this exam and won't affect other exams.
                        </p>
                    </div>
                    <div id="subjectMarksList">
                        <!-- Subject marks will be loaded here -->
                    </div>
                </div>
            </div>
            
            <div style="display: flex; gap: 12px; justify-content: flex-end; margin-top: 24px;">
                <button type="button" onclick="closeCreateModal()" class="btn" style="background: #f5f5f5; color: #202124;">Cancel</button>
                <button type="submit" class="btn btn-primary">Create Exam</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Exam Modal -->
<div id="editModal" class="modal">
    <div class="modal-content" style="max-width: 800px;">
        <h3 style="margin: 0 0 20px 0;">Edit Exam</h3>
        
        <form method="POST" id="editExamForm">
            <input type="hidden" name="action" value="edit_exam">
            <input type="hidden" name="exam_id" id="edit_exam_id">
            
            <!-- Basic Exam Info -->
            <div style="background: #f8f9fa; padding: 16px; border-radius: 6px; margin-bottom: 20px;">
                <h4 style="margin: 0 0 12px 0; color: #1976d2; display: flex; align-items: center; gap: 8px;">
                    <span class="mi mi-info"></span>
                    Exam Information
                </h4>
                <div id="edit_exam_info">
                    <!-- Exam info will be loaded here -->
                </div>
            </div>
            
            <div class="form-group">
                <label>Exam Date *</label>
                <input type="date" name="exam_date" id="edit_exam_date" class="form-control" required>
            </div>
            
            <div class="form-group">
                <label>Instructions (Optional)</label>
                <textarea name="instructions" id="edit_instructions" class="form-control" rows="3"></textarea>
            </div>
            
            <!-- Subject Marks Configuration -->
            <div class="form-group">
                <label style="display: flex; align-items: center; gap: 8px; margin-bottom: 16px;">
                    <span class="mi mi-subject" style="color: #1976d2;"></span>
                    Subject Marks Configuration
                </label>
                <div style="background: #f8f9fa; padding: 16px; border-radius: 6px; margin-bottom: 16px;">
                    <p style="margin: 0; font-size: 13px; color: #5f6368;">
                        ðŸ“ Modify the "out of" marks and pass marks for each subject in this exam. 
                        These changes will only affect this specific exam.
                    </p>
                </div>
                <div id="edit_subject_marks_list">
                    <!-- Subject marks will be loaded here -->
                </div>
            </div>
            
            <div style="display: flex; gap: 12px; justify-content: flex-end; margin-top: 24px;">
                <button type="button" onclick="closeEditModal()" class="btn" style="background: #f5f5f5; color: #202124;">Cancel</button>
                <button type="submit" class="btn btn-primary">Update Exam</button>
            </div>
        </form>
    </div>
</div>

<!-- Delete Exam Modal -->
<div id="deleteModal" class="modal">
    <div class="modal-content">
        <h3 style="margin: 0 0 20px 0; color: #d32f2f;">Delete Exam</h3>
        
        <div style="margin-bottom: 20px;">
            <p style="color: #5f6368;">Are you sure you want to delete this exam?</p>
            <p style="color: #d32f2f; font-weight: 500;" id="delete_exam_name"></p>
            <p style="color: #9aa0a6; font-size: 14px;">This will delete all results, subjects, and positions associated with this exam.</p>
        </div>
        
        <form method="POST" id="deleteExamForm">
            <input type="hidden" name="action" value="delete_exam">
            <input type="hidden" name="exam_id" id="delete_exam_id">
            
            <div style="display: flex; gap: 12px; justify-content: flex-end;">
                <button type="button" onclick="closeDeleteModal()" class="btn" style="background: #f5f5f5; color: #202124;">Cancel</button>
                <button type="submit" class="btn" style="background: #d32f2f; color: white;">Delete Exam</button>
            </div>
        </form>
    </div>
</div>

<!-- Import Excel Modal -->
<div id="importModal" class="modal">
    <div class="modal-content" style="max-width: 600px;">
        <h3 style="margin: 0 0 20px 0; color: #1976d2;">Import Excel Results</h3>
        
        <div style="background: #e3f2fd; border-left: 4px solid #1976d2; padding: 16px; border-radius: 4px; margin-bottom: 24px;">
            <h4 style="margin: 0 0 8px 0; color: #1976d2;">ðŸ“‹ How to Import:</h4>
            <ol style="margin: 8px 0 0 20px; color: #5f6368;">
                <li>Download the template using "Download Template" button</li>
                <li>Fill in the marks in the Excel file</li>
                <li>Save the file and upload it here</li>
                <li>Click "Process Import" to save all results</li>
            </ol>
        </div>
        
        <form id="importForm" enctype="multipart/form-data">
            <input type="hidden" id="import_exam_id" name="exam_id">
            
            <div class="form-group">
                <label style="display: block; font-weight: 500; margin-bottom: 8px;">
                    <span class="mi mi-file_upload" style="vertical-align: middle;"></span>
                    Select Excel File *
                </label>
                <input type="file" id="excel_file" name="excel_file" accept=".csv,.xlsx,.xls" class="form-control" required
                       style="padding: 12px; border: 2px dashed #dadce0; border-radius: 8px; background: #f8f9fa;">
                <small style="color: #5f6368; font-size: 12px; margin-top: 4px; display: block;">
                    Supported formats: CSV, Excel (.xlsx, .xls)
                </small>
            </div>
            
            <div id="import_preview" style="display: none; margin: 20px 0;">
                <h4 style="color: #1976d2; margin: 0 0 12px 0;">Preview:</h4>
                <div id="import_preview_content" style="background: #f8f9fa; padding: 16px; border-radius: 8px; max-height: 300px; overflow-y: auto;">
                    <!-- Preview content will be loaded here -->
                </div>
            </div>
            
            <div style="display: flex; gap: 12px; justify-content: flex-end; margin-top: 24px;">
                <button type="button" onclick="closeImportModal()" class="btn" style="background: #f5f5f5; color: #202124;">Cancel</button>
                <button type="button" onclick="previewImport()" class="btn" style="background: #1976d2; color: white;">
                    <span class="mi mi-preview" style="font-size: 16px;"></span>
                    Preview Import
                </button>
                <button type="button" onclick="processImport()" class="btn btn-success" id="process_import_btn" style="display: none;">
                    <span class="mi mi-check" style="font-size: 16px;"></span>
                    Process Import
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function switchTab(tabName) {
    document.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
    document.querySelectorAll('.tab-content').forEach(t => t.classList.remove('active'));
    
    event.target.classList.add('active');
    document.getElementById(tabName + '-tab').classList.add('active');
}

// Print the report held in an iframe (called from the report page itself, so
// only the report is printed — not the surrounding Exams page chrome).
function smsPrintFrame(frame) {
    if (!frame) { window.print(); return; }
    const prevHeight = frame.style.height;
    const prevWidth = frame.style.width;
    try {
        const doc = frame.contentDocument;
        if (doc && doc.body) {
            // Expand the frame to its full content height so nothing is clipped.
            frame.style.height = (doc.body.scrollHeight + 40) + 'px';
            frame.style.width = '100%';
        }
        frame.contentWindow.focus();
        frame.contentWindow.print();
    } catch (e) {
        try { frame.contentWindow.print(); } catch (e2) { window.print(); }
    }
    setTimeout(function () {
        frame.style.height = prevHeight;
        frame.style.width = prevWidth;
    }, 800);
}

function openCreateModal() {
    document.getElementById('createModal').classList.add('show');
}

function closeCreateModal() {
    document.getElementById('createModal').classList.remove('show');
}

function keyResults(examId) {
    document.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
    document.querySelectorAll('.tab-content').forEach(t => t.classList.remove('active'));
    
    document.querySelector('[onclick="switchTab(\'results\')"]').classList.add('active');
    document.getElementById('results-tab').classList.add('active');
    
    // Set the dropdown value
    const selector = document.getElementById('examSelector');
    if (selector) {
        selector.value = examId;
        // Auto-sync the grade filter with this exam's grade
        const selectedOption = selector.querySelector(`option[value="${examId}"]`);
        if (selectedOption && selectedOption.dataset.grade) {
            const gradeFilter = document.getElementById('gradeFilter');
            if (gradeFilter) {
                gradeFilter.value = selectedOption.dataset.grade;
                // Load streams then render results
                loadStreamsForGrade(selectedOption.dataset.grade, function() {
                    loadExamResults(parseInt(examId));
                });
                return;
            }
        }
    }
    
    loadExamResults(parseInt(examId));
}

// â”€â”€ Grade filter changed â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
function onGradeFilterChange() {
    const gradeName = document.getElementById('gradeFilter').value;
    const examSelector = document.getElementById('examSelector');
    const streamFilter = document.getElementById('streamFilter');

    // Reset stream dropdown
    streamFilter.innerHTML = '<option value="">-- All Streams (Combined) --</option>';
    streamFilter.disabled = true;
    document.getElementById('streamInfo').style.display = 'none';

    // Show / hide exam options based on grade
    Array.from(examSelector.options).forEach(opt => {
        if (!opt.value) return; // keep placeholder
        opt.hidden = (gradeName !== '' && opt.dataset.grade !== gradeName);
    });

    // If the currently selected exam no longer matches, reset it
    const current = examSelector.options[examSelector.selectedIndex];
    if (current && current.value && gradeName && current.dataset.grade !== gradeName) {
        examSelector.value = '';
        document.getElementById('resultsContainer').innerHTML = '';
    }

    // Load streams for the chosen grade
    if (gradeName) {
        loadStreamsForGrade(gradeName);
    }
}

// â”€â”€ Fetch streams for a grade name, then populate the stream dropdown â”€â”€â”€â”€â”€â”€â”€â”€â”€
function loadStreamsForGrade(gradeName, callback) {
    const streamFilter = document.getElementById('streamFilter');
    streamFilter.disabled = true;
    streamFilter.innerHTML = '<option value="">Loading streamsâ€¦</option>';

    fetch('new_exams.php?ajax=get_grade_streams&grade_name=' + encodeURIComponent(gradeName))
        .then(examJson)
        .then(data => {
            streamFilter.innerHTML = '<option value="">-- All Streams (Combined) --</option>';
            if (data.success && data.streams && data.streams.length > 0) {
                data.streams.forEach(stream => {
                    const opt = document.createElement('option');
                    opt.value = stream.class_name;
                    opt.textContent = stream.stream_name
                        ? stream.class_name + '  (' + stream.stream_name + ')'
                        : stream.class_name;
                    streamFilter.appendChild(opt);
                });
                streamFilter.disabled = false;
            } else {
                const opt = document.createElement('option');
                opt.value = '';
                opt.textContent = '-- No streams found --';
                streamFilter.appendChild(opt);
            }
            if (typeof callback === 'function') callback();
        })
        .catch(error => {
            if (error && error.sessionExpired) {
                handleExamAjaxError(error, null);
                return;
            }
            streamFilter.innerHTML = '<option value="">-- Error loading streams --</option>';
            if (typeof callback === 'function') callback();
        });
}

// â”€â”€ Stream filter changed â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
function onStreamFilterChange() {
    const stream = document.getElementById('streamFilter').value;
    document.getElementById('streamInfo').style.display = stream ? 'block' : 'none';

    const examId = document.getElementById('examSelector').value;
    if (examId) {
        loadExamResults(parseInt(examId));
    }
}

// â”€â”€ Exam selector changed â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
function loadSelectedExam() {
    const examId = document.getElementById('examSelector').value;
    if (!examId) {
        document.getElementById('resultsContainer').innerHTML = '';
        return;
    }

    // Auto-sync grade filter with the chosen exam
    const selectedOption = document.querySelector(`#examSelector option[value="${examId}"]`);
    if (selectedOption && selectedOption.dataset.grade) {
        const gradeFilter = document.getElementById('gradeFilter');
        if (gradeFilter && gradeFilter.value !== selectedOption.dataset.grade) {
            gradeFilter.value = selectedOption.dataset.grade;
            // Reset stream, load fresh streams, then load results
            const streamFilter = document.getElementById('streamFilter');
            streamFilter.innerHTML = '<option value="">-- All Streams (Combined) --</option>';
            streamFilter.disabled = true;
            document.getElementById('streamInfo').style.display = 'none';
            loadStreamsForGrade(selectedOption.dataset.grade, function() {
                loadExamResults(parseInt(examId));
            });
            return;
        }
    }
    loadExamResults(parseInt(examId));
}

function viewReports(examId) {
    window.location.href = 'exam_reports?exam_id=' + examId;
}

function viewResults(examId) {
    window.location.href = 'view_exam_results?exam_id=' + examId;
}

// New functions for Edit, Delete

// Protected AJAX endpoints answer with JSON. When the session has expired the
// server replies with 401 JSON (or an HTML login page), so response.json()
// throws and the user would only see a misleading "failed to load" message.
// Detect that case and return the user to the login screen instead.
function examJson(response) {
    const ctype = (response.headers.get('content-type') || '').toLowerCase();
    if (response.status === 401 || ctype.indexOf('application/json') === -1) {
        const err = new Error('session_expired');
        err.sessionExpired = true;
        return Promise.reject(err);
    }
    return response.json();
}

function handleExamAjaxError(error, fallbackMessage) {
    console.error('Error:', error);
    if (error && error.sessionExpired) {
        alert('Your session has expired. Please log in again.');
        window.location.href = 'index';
        return;
    }
    if (fallbackMessage) {
        alert(fallbackMessage);
    }
}

function editExam(examId) {
    // Load complete exam data including subject marks
    fetch('new_exams.php?ajax=load_exam_details&exam_id=' + examId)
        .then(examJson)
        .then(data => {
            if (data.success) {
                // Populate basic exam info
                document.getElementById('edit_exam_id').value = examId;
                document.getElementById('edit_exam_date').value = data.exam.exam_date;
                document.getElementById('edit_instructions').value = data.exam.instructions || '';
                
                // Populate exam information section with comprehensive details
                const examInfoDiv = document.getElementById('edit_exam_info');
                examInfoDiv.innerHTML = `
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px;">
                        <div>
                            <strong style="color: #5f6368; font-size: 13px;">Exam Name:</strong>
                            <div style="color: #202124; font-size: 14px; font-weight: 500;">${data.exam.exam_name}</div>
                        </div>
                        <div>
                            <strong style="color: #5f6368; font-size: 13px;">Type:</strong>
                            <div style="color: #202124; font-size: 14px;">${data.exam.type_name}</div>
                        </div>
                        <div>
                            <strong style="color: #5f6368; font-size: 13px;">Grade:</strong>
                            <div style="color: #202124; font-size: 14px;">${data.exam.grade_name}</div>
                        </div>
                        <div>
                            <strong style="color: #5f6368; font-size: 13px;">Term:</strong>
                            <div style="color: #202124; font-size: 14px;">${data.exam.term_name}</div>
                        </div>
                        <div>
                            <strong style="color: #5f6368; font-size: 13px;">Academic Year:</strong>
                            <div style="color: #202124; font-size: 14px;">${data.exam.year_name}</div>
                        </div>
                        <div>
                            <strong style="color: #5f6368; font-size: 13px;">Status:</strong>
                            <div style="color: #202124; font-size: 14px;">
                                <span style="background: ${data.exam.status === 'completed' ? '#e8f5e9' : '#fff3e0'}; 
                                           color: ${data.exam.status === 'completed' ? '#2e7d32' : '#f57c00'}; 
                                           padding: 4px 8px; border-radius: 12px; font-size: 12px; font-weight: 500;">
                                    ${data.exam.status.charAt(0).toUpperCase() + data.exam.status.slice(1)}
                                </span>
                            </div>
                        </div>
                        <div>
                            <strong style="color: #5f6368; font-size: 13px;">Results Count:</strong>
                            <div style="color: #202124; font-size: 14px;">
                                <span style="background: #e3f2fd; color: #1976d2; padding: 4px 8px; border-radius: 12px; font-size: 12px; font-weight: 500;">
                                    ${data.results ? data.results.count : 0} students
                                </span>
                            </div>
                        </div>
                        <div>
                            <strong style="color: #5f6368; font-size: 13px;">Subjects Count:</strong>
                            <div style="color: #202124; font-size: 14px;">
                                <span style="background: #e8f5e9; color: #2e7d32; padding: 4px 8px; border-radius: 12px; font-size: 12px; font-weight: 500;">
                                    ${data.subjects ? data.subjects.length : 0} subjects
                                </span>
                            </div>
                        </div>
                    </div>
                `;
                
                // Populate subject marks section with actual exam subject data
                const subjectMarksList = document.getElementById('edit_subject_marks_list');
                if (data.subjects && data.subjects.length > 0) {
                    let html = '';
                    data.subjects.forEach(subject => {
                        html += `
                            <div style="border: 1px solid #e0e0e0; border-radius: 6px; padding: 16px; margin-bottom: 12px; background: white; box-shadow: 0 1px 3px rgba(0,0,0,0.1);">
                                <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 12px;">
                                    <span class="mi mi-book" style="color: #1976d2; font-size: 20px;"></span>
                                    <h4 style="margin: 0; color: #202124; font-size: 16px; font-weight: 500;">${subject.subject_name}</h4>
                                    <span style="background: #f0f0f0; color: #666; padding: 2px 8px; border-radius: 12px; font-size: 12px;">
                                        ${subject.subject_code || 'N/A'}
                                    </span>
                                </div>
                                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                                    <div>
                                        <label style="display: block; font-size: 13px; font-weight: 500; color: #5f6368; margin-bottom: 6px;">
                                            Out of Marks *
                                        </label>
                                        <input type="number" 
                                               name="subject_marks[${subject.subject_id}][total_marks]" 
                                               value="${subject.total_marks || 100}" 
                                               min="1" 
                                               max="1000" 
                                               class="form-control" 
                                               required
                                               style="font-size: 14px; padding: 10px; border: 1px solid #dadce0; border-radius: 4px;">
                                    </div>
                                    <div>
                                        <label style="display: block; font-size: 13px; font-weight: 500; color: #5f6368; margin-bottom: 6px;">
                                            Pass Mark *
                                        </label>
                                        <input type="number" 
                                               name="subject_marks[${subject.subject_id}][pass_mark]" 
                                               value="${subject.pass_percentage || 50}" 
                                               min="1" 
                                               max="100" 
                                               class="form-control" 
                                               required
                                               style="font-size: 14px; padding: 10px; border: 1px solid #dadce0; border-radius: 4px;">
                                    </div>
                                </div>
                                <div style="margin-top: 12px; padding: 8px; background: #f8f9fa; border-radius: 4px; font-size: 12px; color: #5f6368;">
                                    <strong>Current Settings:</strong> Out of ${subject.total_marks || 100} marks, Pass at ${subject.pass_percentage || 50}%
                                </div>
                            </div>
                        `;
                    });
                    subjectMarksList.innerHTML = html;
                } else {
                    subjectMarksList.innerHTML = `
                        <div style="text-align: center; padding: 40px; color: #666; background: #f8f9fa; border-radius: 8px;">
                            <span class="mi mi-subject" style="font-size: 48px; color: #ccc; margin-bottom: 16px;"></span>
                            <div style="font-size: 16px; margin-bottom: 8px;">No subjects found for this exam</div>
                            <div style="font-size: 14px; color: #999;">Please check the exam configuration</div>
                        </div>
                    `;
                }
                
                // Show the modal
                document.getElementById('editModal').classList.add('show');
            } else {
                alert('Error loading exam data: ' + (data.error || 'Unknown error'));
            }
        })
        .catch(error => {
            handleExamAjaxError(error, 'Failed to load exam data. Please try again.');
        });
}

function deleteExam(examId) {
    // Get exam name for confirmation
    fetch('new_exams.php?ajax=load_exam_details&exam_id=' + examId)
        .then(examJson)
        .then(data => {
            if (data.success) {
                document.getElementById('delete_exam_id').value = examId;
                document.getElementById('delete_exam_name').textContent = data.exam.exam_name;
                document.getElementById('deleteModal').classList.add('show');
            } else {
                alert('Error loading exam data: ' + (data.error || 'Unknown error'));
            }
        })
        .catch(error => {
            handleExamAjaxError(error, 'Failed to load exam data');
        });
}

function closeEditModal() {
    document.getElementById('editModal').classList.remove('show');
}

function loadGradeSubjects(gradeId) {
    const subjectSection = document.getElementById('subjectMarksSection');
    const subjectsList = document.getElementById('subjectMarksList');
    
    if (!gradeId || gradeId === 'all') {
        subjectSection.style.display = 'none';
        return;
    }
    
    // Show loading
    subjectsList.innerHTML = '<div style="text-align: center; padding: 20px; color: #666;">Loading subjects...</div>';
    subjectSection.style.display = 'block';
    
    // Fetch subjects for the selected grade
    fetch('new_exams.php?ajax=get_grade_subjects&grade_id=' + gradeId)
        .then(examJson)
        .then(data => {
            if (data.success) {
                let html = '';
                data.subjects.forEach(subject => {
                    html += `
                        <div style="border: 1px solid #e0e0e0; border-radius: 6px; padding: 16px; margin-bottom: 12px; background: white;">
                            <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 12px;">
                                <span class="mi mi-book" style="color: #1976d2; font-size: 20px;"></span>
                                <h4 style="margin: 0; color: #202124; font-size: 16px;">${subject.subject_name}</h4>
                            </div>
                            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                                <div>
                                    <label style="display: block; font-size: 13px; font-weight: 500; color: #5f6368; margin-bottom: 6px;">
                                        Out of Marks *
                                    </label>
                                    <input type="number" 
                                           name="subject_marks[${subject.id}][total_marks]" 
                                           value="${subject.default_total_marks || 100}" 
                                           min="1" 
                                           max="1000" 
                                           class="form-control" 
                                           required
                                           style="font-size: 14px;">
                                </div>
                                <div>
                                    <label style="display: block; font-size: 13px; font-weight: 500; color: #5f6368; margin-bottom: 6px;">
                                        Pass Mark *
                                    </label>
                                    <input type="number" 
                                           name="subject_marks[${subject.id}][pass_mark]" 
                                           value="${subject.default_pass_mark || 50}" 
                                           min="1" 
                                           max="100" 
                                           class="form-control" 
                                           required
                                           style="font-size: 14px;">
                                </div>
                            </div>
                        </div>
                    `;
                });
                subjectsList.innerHTML = html;
            } else {
                subjectsList.innerHTML = '<div style="text-align: center; padding: 20px; color: #d32f2f;">Error loading subjects</div>';
            }
        })
        .catch(error => {
            handleExamAjaxError(error, null);
            subjectsList.innerHTML = '<div style="text-align: center; padding: 20px; color: #d32f2f;">Error loading subjects</div>';
        });
}

function closeDeleteModal() {
    document.getElementById('deleteModal').classList.remove('show');
}

function loadExamDetails(examId) {
    const container = document.getElementById('viewExamContent');
    
    fetch('new_exams.php?ajax=load_exam_details&exam_id=' + examId)
        .then(examJson)
        .then(data => {
            if (data.success) {
                const exam = data.exam;
                const streams = data.streams || [];
                const subjects = data.subjects || [];
                const results = data.results || [];
                
                let streamsHtml = '';
                if (streams.length > 0) {
                    streamsHtml = `
                        <div style="margin-bottom: 16px;">
                            <h4 style="margin: 0 0 8px 0; font-size: 16px; color: #202124;">Streams in ${exam.grade_name}:</h4>
                            <div style="display: flex; flex-wrap: wrap; gap: 8px;">
                                ${streams.map(stream => `
                                    <span style="padding: 6px 12px; background: #e3f2fd; color: #1976d2; border-radius: 4px; font-size: 14px;">
                                        ${stream.class_name}
                                    </span>
                                `).join('')}
                            </div>
                        </div>
                    `;
                }
                
                let subjectsHtml = '';
                if (subjects.length > 0) {
                    subjectsHtml = `
                        <div style="margin-bottom: 16px;">
                            <h4 style="margin: 0 0 8px 0; font-size: 16px; color: #202124;">Subjects (${subjects.length}):</h4>
                            <div style="display: flex; flex-wrap: wrap; gap: 8px;">
                                ${subjects.map(subject => `
                                    <span style="padding: 6px 12px; background: #e8f5e9; color: #2e7d32; border-radius: 4px; font-size: 14px;">
                                        ${subject.subject_name}
                                    </span>
                                `).join('')}
                            </div>
                        </div>
                    `;
                }
                
                container.innerHTML = `
                    <div style="background: #f8f9fa; border-radius: 8px; padding: 20px; margin-bottom: 20px;">
                        <div style="display: flex; justify-content: space-between; align-items: start; margin-bottom: 16px;">
                            <div>
                                <h4 style="margin: 0 0 8px 0; font-size: 18px; color: #202124;">${exam.exam_name}</h4>
                                <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                                    <span style="padding: 4px 12px; background: #e3f2fd; color: #1976d2; border-radius: 12px; font-size: 12px;">${exam.type_name}</span>
                                    <span style="padding: 4px 12px; background: #e8f5e9; color: #2e7d32; border-radius: 12px; font-size: 12px;">${exam.grade_name}</span>
                                    <span style="padding: 4px 12px; background: #fff3e0; color: #f57c00; border-radius: 12px; font-size: 12px;">${exam.term_name}</span>
                                    <span style="padding: 4px 12px; background: #f3e5f5; color: #7b1fa2; border-radius: 12px; font-size: 12px;">${exam.year_name}</span>
                                </div>
                            </div>
                            <span style="padding: 6px 12px; background: ${exam.status === 'completed' ? '#e8f5e9' : '#e3f2fd'}; color: ${exam.status === 'completed' ? '#2e7d32' : '#1976d2'}; border-radius: 16px; font-size: 12px; text-transform: uppercase;">
                                ${exam.status}
                            </span>
                        </div>
                        
                        <div style="color: #5f6368; font-size: 14px; margin-bottom: 16px;">
                            <div><strong>Exam Date:</strong> ${exam.exam_date}</div>
                            ${exam.instructions ? `<div style="margin-top: 8px;"><strong>Instructions:</strong> ${exam.instructions}</div>` : ''}
                        </div>
                        
                        ${streamsHtml}
                        ${subjectsHtml}
                        
                        <div style="margin-top: 16px; padding-top: 16px; border-top: 1px solid #e0e0e0;">
                            <div style="display: flex; gap: 16px;">
                                <div style="text-align: center;">
                                    <div style="font-size: 24px; font-weight: 600; color: #1976d2;">${results.length}</div>
                                    <div style="font-size: 12px; color: #5f6368;">Students with Results</div>
                                </div>
                                <div style="text-align: center;">
                                    <div style="font-size: 24px; font-weight: 600; color: #2e7d32;">${subjects.length}</div>
                                    <div style="font-size: 12px; color: #5f6368;">Subjects</div>
                                </div>
                            </div>
                        </div>
                    </div>
                `;
            } else {
                container.innerHTML = `
                    <div style="text-align: center; padding: 40px; color: #d32f2f;">
                        <span class="mi mi-error" style="font-size: 48px;"></span>
                        <h4>Error Loading Exam</h4>
                        <p>${data.error || 'Failed to load exam details'}</p>
                    </div>
                `;
            }
        })
        .catch(error => {
            handleExamAjaxError(error, null);
            container.innerHTML = `
                <div style="text-align: center; padding: 40px; color: #d32f2f;">
                    <span class="mi mi-error" style="font-size: 48px;"></span>
                    <h4>Connection Error</h4>
                    <p>Failed to load exam details. Please try again.</p>
                </div>
            `;
        });
}


// Show search bar when results load, hide when no exam selected
function showResultsSearch(show) {
    const bar = document.getElementById('resultsSearchBar');
    if (bar) bar.style.display = show ? 'block' : 'none';
    if (!show) {
        const inp = document.getElementById('resultsSearchInput');
        if (inp) inp.value = '';
    }
}

// Filter results table rows by student name or admission number
function filterResultsTable(query) {
    const tbody = document.querySelector('#resultsContainer table tbody');
    if (!tbody) return;

    const q = query.trim().toLowerCase();
    const rows = tbody.querySelectorAll('tr[data-student-id]');
    let visible = 0;

    rows.forEach(row => {
        const text = row.querySelector('td:first-child')?.textContent.toLowerCase() || '';
        const match = !q || text.includes(q);
        row.style.display = match ? '' : 'none';
        if (match) visible++;
    });

    const countEl = document.getElementById('resultsSearchCount');
    if (countEl) countEl.textContent = q ? visible + ' found' : '';
}
function loadExamResults(examId) {
    const container = document.getElementById('resultsContainer');
    const stream = document.getElementById('streamFilter') ? document.getElementById('streamFilter').value : '';
    
    container.innerHTML = `
        <div style="text-align: center; padding: 40px;">
            <div style="display: inline-block; width: 40px; height: 40px; border: 4px solid #f3f3f3; border-top: 4px solid #1976d2; border-radius: 50%; animation: spin 1s linear infinite;"></div>
            <p style="margin-top: 16px; color: #5f6368;">Loading exam resultsâ€¦</p>
        </div>
        <style>
            @keyframes spin {
                0% { transform: rotate(0deg); }
                100% { transform: rotate(360deg); }
            }
        </style>
    `;
    
    let url = 'new_exams.php?ajax=load_exam_results&exam_id=' + examId;
    if (stream) url += '&stream=' + encodeURIComponent(stream);

    fetch(url)
        .then(examJson)
        .then(data => {
            if (data.success) {
                renderResultsForm(data);
                showResultsSearch(true);
                const _si = document.getElementById('resultsSearchInput'); if (_si) { _si.value = ''; }
                const _sc = document.getElementById('resultsSearchCount'); if (_sc) { _sc.textContent = ''; }
            } else {
                container.innerHTML = `
                    <div style="text-align: center; padding: 40px; color: #d32f2f;">
                        <span class="mi mi-error" style="font-size: 48px;"></span>
                        <h4>Error Loading Exam</h4>
                        <p>${data.error || 'Failed to load exam data'}</p>
                    </div>
                `;
            }
        })
        .catch(error => {
            handleExamAjaxError(error, null);
            container.innerHTML = `
                <div style="text-align: center; padding: 40px; color: #d32f2f;">
                    <span class="mi mi-error" style="font-size: 48px;"></span>
                    <h4>Connection Error</h4>
                    <p>Failed to load exam data. Please try again.</p>
                </div>
            `;
        });
}

// â”€â”€ Quick stream switcher (buttons rendered inside the results table header) â”€â”€
function switchStream(examId, streamName) {
    const streamFilter = document.getElementById('streamFilter');
    if (streamFilter) {
        streamFilter.value = streamName;
        document.getElementById('streamInfo').style.display = streamName ? 'block' : 'none';
    }
    loadExamResults(parseInt(examId));
}

function renderResultsForm(data) {
    const { exam, subjects, students, existing_results, available_streams, active_stream } = data;
    const container = document.getElementById('resultsContainer');
    
    if (students.length === 0) {
        const streamMsg = active_stream ? ` in stream <strong>${active_stream}</strong>` : '';
        container.innerHTML = `
            <div style="text-align: center; padding: 40px; color: #5f6368;">
                <span class="mi mi-school" style="font-size: 48px;"></span>
                <h4>No Students Found</h4>
                <p>No active students found for ${exam.grade_name}${streamMsg}.</p>
                ${active_stream ? `<button onclick="document.getElementById('streamFilter').value='';onStreamFilterChange();" class="btn btn-primary" style="margin-top:12px;">Show All Streams</button>` : ''}
            </div>
        `;
        return;
    }
    
    if (subjects.length === 0) {
        container.innerHTML = `
            <div style="text-align: center; padding: 40px; color: #5f6368;">
                <span class="mi mi-subject" style="font-size: 48px;"></span>
                <h4>No Subjects Configured</h4>
                <p>No subjects are linked to this exam yet. This usually happens when an exam was created before subjects were assigned to the grade.</p>
                <a href="sync_exam_subjects" target="_blank"
                   style="display:inline-block;margin-top:12px;padding:10px 20px;background:#1a73e8;color:#fff;border-radius:6px;text-decoration:none;font-weight:500;">
                   <span class="mi mi-sync" style="vertical-align:middle;font-size:18px;"></span>
                   Fix: Sync Exam Subjects
                </a>
                <p style="margin-top:10px;font-size:.82rem;color:#9aa0a6;">The sync tool will automatically link existing subjects to affected exams.</p>
            </div>
        `;
        return;
    }
    
    // Generate subject headers — show Subject Code, full name as tooltip
    const subjectHeaders = subjects.map(s => 
        `<th style="min-width: 110px; text-align: center; padding: 10px 8px; white-space: nowrap;"
             title="${s.subject_name}">
            <span style="font-size:13px; font-weight:600; letter-spacing:0.3px;">${s.subject_code || s.subject_name}</span><br>
            <small style="font-weight: normal; color: #5f6368; font-size: 11px;">(out of ${s.total_marks})</small>
        </th>`
    ).join('');
    
    // Generate student rows
    const studentRows = students.map(student => {
        const subjectInputs = subjects.map(subject => {
            const existingResult = existing_results[student.id] && existing_results[student.id][subject.id];
            // Check if marked ABS: NULL marks_obtained or remarks = 'ABS'
            const isAbs = existingResult && (existingResult.marks_obtained === null || existingResult.remarks === 'ABS');
            const marks = (!existingResult || isAbs) ? '' : existingResult.marks_obtained;

            return `
                <td style="text-align: center; padding: 6px 4px;">
                    <input type="text"
                           class="marks-input"
                           data-student-id="${student.id}"
                           data-subject-id="${subject.id}"
                           data-total-marks="${subject.total_marks}"
                           value="${isAbs ? 'ABS' : marks}"
                           placeholder=""
                           style="width: 90px; padding: 8px 6px; text-align: center; border: 1px solid ${isAbs ? '#f57c00' : '#dadce0'}; border-radius: 4px; font-size: 14px; font-weight: 500; ${isAbs ? 'background:#fff3e0; color:#e65100; font-weight:700;' : ''}"
                           oninput="onMarksInput(this, ${student.id})"
                           onfocus="this.style.borderColor='#1976d2'; this.style.boxShadow='0 0 0 2px rgba(25,118,210,0.2)';"
                           onblur="formatMarksInput(this, ${student.id})">
                </td>
            `;
        }).join('');

        // Calculate existing totals — exclude ABS subjects
        let totalMarks   = 0;
        let totalPossible = 0;
        let hasAbs = false;

        subjects.forEach(subject => {
            const result = existing_results[student.id] && existing_results[student.id][subject.id];
            const absResult = result && (result.marks_obtained === null || result.remarks === 'ABS');
            if (absResult) {
                hasAbs = true;
            } else if (result) {
                totalMarks    += parseFloat(result.marks_obtained);
                totalPossible += parseFloat(subject.total_marks);
            } else {
                totalPossible += parseFloat(subject.total_marks);
            }
        });

        const average = totalPossible > 0 ? (totalMarks / totalPossible * 100) : 0;
        const grade   = hasAbs ? 'ABS' : calculateGrade(average);
        
        return `
            <tr data-student-id="${student.id}" style="border-bottom: 1px solid #f0f0f0;">
                <td style="padding: 10px 12px; min-width: 200px;">
                    <div style="display: flex; align-items: center; gap: 10px;">
                        <div style="width: 36px; height: 36px; border-radius: 50%; background: #e3f2fd; display: flex; align-items: center; justify-content: center; overflow: hidden; flex-shrink: 0;">
                            ${student.photo ? 
                                `<img src="${student.photo}" style="width: 100%; height: 100%; object-fit: cover;">` :
                                `<span class="mi mi-person" style="font-size: 18px; color: #1976d2;"></span>`
                            }
                        </div>
                        <div>
                            <div style="font-weight: 600; font-size: 14px; color: #212121;">${student.full_name}</div>
                            <div style="font-size: 11px; color: #757575; margin-top: 1px;">${student.admission_number}${student.class_name ? ' &nbsp;Â·&nbsp; <span style="color:#7b1fa2; font-weight:500;">' + student.class_name + '</span>' : ''}</div>
                        </div>
                    </div>
                </td>
                ${subjectInputs}
                <td style="text-align: center; font-weight: 700; color: #1976d2; white-space: nowrap; padding: 6px 10px;">
                    <span class="total-marks">${totalMarks.toFixed(1)}</span>/<span class="total-possible" style="font-size:12px; color:#757575;">${hasAbs ? totalPossible + '*' : totalPossible}</span>
                </td>
                <td style="text-align: center; font-weight: 500; padding: 6px 10px;">
                    <span class="average-pct">${hasAbs ? average.toFixed(1) + '%*' : average.toFixed(1) + '%'}</span>
                </td>
                <td style="text-align: center; padding: 6px 10px;">
                    <span class="grade-display" style="padding: 4px 12px; border-radius: 12px; font-weight: 600; font-size: 13px; ${hasAbs ? 'background:#fff3e0; color:#e65100;' : getGradeStyle(grade)}">${grade}</span>
                </td>
            </tr>

        `;
    }).join('');
    
    // Calculate total possible marks for all subjects
    const totalPossibleMarks = subjects.reduce((sum, s) => sum + parseFloat(s.total_marks), 0);
    
    container.innerHTML = `
        <div style="background: white; border-radius: 8px; overflow: hidden; box-shadow: 0 2px 6px rgba(0,0,0,0.1);">

            <!-- Context bar: grade + stream info -->
            <div style="background: #1976d2; color: white; padding: 12px 20px; display:flex; align-items:center; gap:12px; flex-wrap:wrap;">
                <span class="mi mi-school"></span>
                <strong style="font-size:15px;">${exam.exam_name}</strong>
                <span style="opacity:.7; font-size:13px;">|</span>
                <span style="font-size:13px;">${exam.grade_name}</span>
                ${active_stream ? `
                <span style="opacity:.7; font-size:13px;">|</span>
                <span style="background:rgba(255,255,255,0.25); padding:2px 10px; border-radius:12px; font-size:12px; font-weight:600;">${active_stream}</span>` : ''}
                <span style="margin-left:auto; font-size:12px; opacity:.85;">${students.length} student${students.length !== 1 ? 's' : ''} &nbsp;Â·&nbsp; ${subjects.length} subject${subjects.length !== 1 ? 's' : ''}</span>
            </div>

            <!-- Stream tabs -->
            ${available_streams && available_streams.length > 1 ? `
            <div style="background:#f8f9fa; padding:10px 20px; border-bottom:1px solid #e0e0e0; display:flex; gap:6px; flex-wrap:wrap; align-items:center;">
                <span style="font-size:12px; color:#757575; font-weight:600; margin-right:4px;">Stream:</span>
                <button onclick="switchStream('${exam.id}','')" 
                        style="padding:5px 14px; border-radius:16px; border:1px solid ${!active_stream ? '#1976d2' : '#dadce0'}; 
                               background:${!active_stream ? '#e3f2fd' : 'white'}; color:${!active_stream ? '#1976d2' : '#616161'}; 
                               cursor:pointer; font-size:12px; font-weight:${!active_stream ? '600' : '400'}; transition:all .15s;">
                    All
                </button>
                ${available_streams.map(s => `
                <button onclick="switchStream('${exam.id}','${s.class_name}')" 
                        style="padding:5px 14px; border-radius:16px; border:1px solid ${active_stream === s.class_name ? '#1976d2' : '#dadce0'}; 
                               background:${active_stream === s.class_name ? '#e3f2fd' : 'white'}; 
                               color:${active_stream === s.class_name ? '#1976d2' : '#616161'}; 
                               cursor:pointer; font-size:12px; font-weight:${active_stream === s.class_name ? '600' : '400'}; transition:all .15s;">
                    ${s.stream_name ? s.class_name + ' (' + s.stream_name + ')' : s.class_name}
                </button>`).join('')}
            </div>` : ''}

            <!-- Action buttons -->
            <div style="padding:12px 20px; border-bottom:1px solid #e0e0e0; display:flex; gap:8px; flex-wrap:wrap; background:#fff;">
                <button onclick="printResults(${exam.id})" class="btn" style="background:#d32f2f; color:white; padding:8px 16px;">
                    <span class="mi mi-print" style="font-size:16px;"></span> Print PDF
                </button>
                <button onclick="exportResults(${exam.id}, '${exam.exam_name}')" class="btn" style="background:#2e7d32; color:white; padding:8px 16px;">
                    <span class="mi mi-download" style="font-size:16px;"></span>
                    Export${active_stream ? ' ' + active_stream : ' All'}
                </button>
                <button onclick="downloadTemplate(${exam.id}, '${exam.exam_name}')" class="btn" style="background:#1976d2; color:white; padding:8px 16px;">
                    <span class="mi mi-file_download" style="font-size:16px;"></span> Download Template
                </button>
                <button onclick="showImportModal(${exam.id})" class="btn" style="background:#f57c00; color:white; padding:8px 16px;">
                    <span class="mi mi-file_upload" style="font-size:16px;"></span> Import Excel
                </button>
                <button onclick="saveResults(${exam.id})" class="btn btn-success" style="padding:8px 16px;">
                    <span class="mi mi-save" style="font-size:16px;"></span> Save All Results
                </button>
                <button onclick="toggleArrangePanel(${exam.id})" class="btn" style="background:#7b1fa2; color:white; padding:8px 16px;" id="arrangeBtn_${exam.id}">
                    <span class="mi mi-swap_horiz" style="font-size:16px;"></span> Arrange Subjects
                </button>
            </div>

            <!-- ── Subject order panel ── -->
            <div id="arrangePanel_${exam.id}" style="display:none; padding:16px 20px; background:#f3e5f5; border-bottom:1px solid #ce93d8;">
                <div style="display:flex; align-items:center; gap:10px; margin-bottom:12px;">
                    <span class="mi mi-reorder" style="color:#7b1fa2;"></span>
                    <strong style="color:#4a148c; font-size:14px;">Drag or use arrows to arrange subject columns — then click Save Order</strong>
                    <button onclick="saveSubjectOrder(${exam.id})" class="btn" style="margin-left:auto; background:#7b1fa2; color:white; padding:7px 18px; font-size:13px;">
                        <span class="mi mi-save" style="font-size:15px;"></span> Save Order
                    </button>
                    <button onclick="toggleArrangePanel(${exam.id})" class="btn" style="background:#e0e0e0; color:#424242; padding:7px 14px; font-size:13px;">
                        Close
                    </button>
                </div>
                <div id="subjectOrderList_${exam.id}" style="display:flex; flex-wrap:wrap; gap:8px;">
                    ${subjects.map((s, i) => `
                    <div class="subject-order-item" data-subject-id="${s.id}" data-exam-id="${exam.id}"
                         draggable="true"
                         title="${s.subject_name}"
                         style="background:white; border:2px solid #ce93d8; border-radius:6px; padding:8px 14px;
                                display:flex; align-items:center; gap:8px; cursor:grab; user-select:none; font-size:13px; font-weight:500; color:#4a148c;">
                        <span class="mi mi-drag_indicator" style="font-size:16px; color:#9c27b0; cursor:grab;"></span>
                        <span>${s.subject_code || s.subject_name}</span>
                        <span style="display:flex; flex-direction:column; gap:1px; margin-left:4px;">
                            <button onclick="moveSubject(${exam.id}, ${i}, -1)" title="Move left"
                                    style="background:none; border:none; cursor:pointer; padding:0; line-height:1; color:#9c27b0;">
                                <span class="mi mi-chevron_left" style="font-size:14px;"></span>
                            </button>
                            <button onclick="moveSubject(${exam.id}, ${i}, 1)" title="Move right"
                                    style="background:none; border:none; cursor:pointer; padding:0; line-height:1; color:#9c27b0;">
                                <span class="mi mi-chevron_right" style="font-size:14px;"></span>
                            </button>
                        </span>
                    </div>`).join('')}
                </div>
                <p style="font-size:11px; color:#9c27b0; margin-top:8px;">
                    💡 Drag items left/right, or use the arrow buttons. Click <strong>Save Order</strong> to apply permanently.
                </p>
            </div>
            
            <!-- Results table -->
            <div style="overflow-x: auto; max-height: calc(100vh - 320px); overflow-y: auto;">
                <table style="width: 100%; border-collapse: collapse; background: white; min-width: 600px;">
                    <thead style="position: sticky; top: 0; z-index: 10;">
                        <tr style="background: #f5f5f5; border-bottom: 2px solid #e0e0e0;">
                            <th style="padding: 12px 14px; text-align: left; min-width: 210px; font-size:13px; color:#424242;">Student</th>
                            ${subjectHeaders}
                            <th style="padding: 12px 8px; text-align: center; min-width: 90px; font-size:13px; color:#424242; white-space:nowrap;">
                                Total<br>
                                <small style="font-weight: normal; color: #9e9e9e; font-size:10px;">(out of ${totalPossibleMarks})</small>
                            </th>
                            <th style="padding: 12px 8px; text-align: center; min-width: 80px; font-size:13px; color:#424242;">Average</th>
                            <th style="padding: 12px 8px; text-align: center; min-width: 80px; font-size:13px; color:#424242;">Grade</th>
                        </tr>
                    </thead>
                    <tbody>
                        ${studentRows}
                    </tbody>
                </table>
            </div>
        </div>
    `;
}

function onMarksInput(input, studentId) {
    // Normalise: upper-case ABS as user types
    const v = input.value.trim().toUpperCase();
    if (v === 'A' || v === 'AB' || v === 'ABS') {
        input.style.background   = '#fff3e0';
        input.style.color        = '#e65100';
        input.style.fontWeight   = '700';
        input.style.borderColor  = '#f57c00';
    } else {
        input.style.background   = 'white';
        input.style.color        = '#212121';
        input.style.fontWeight   = '500';
    }
    calculateTotals(studentId);
}

function formatMarksInput(input, studentId) {
    const v = input.value.trim().toUpperCase();
    if (v === 'ABS' || v === 'A' || v === 'AB') {
        input.value              = 'ABS';
        input.style.background   = '#fff3e0';
        input.style.color        = '#e65100';
        input.style.fontWeight   = '700';
        input.style.borderColor  = '#f57c00';
        input.style.boxShadow    = 'none';
    } else {
        input.style.borderColor  = '#dadce0';
        input.style.boxShadow    = 'none';
    }
    calculateTotals(studentId);
}

function calculateTotals(studentId) {
    const row = document.querySelector(`tr[data-student-id="${studentId}"]`);
    if (!row) return;

    const inputs      = row.querySelectorAll('.marks-input');
    let totalMarks    = 0;
    let totalPossible = 0;  // only subjects actually sat
    let allPossible   = 0;  // grand total of all subjects
    let hasAbs        = false;

    inputs.forEach(input => {
        const maxMarks = parseFloat(input.dataset.totalMarks) || 100;
        allPossible   += maxMarks;

        const v = input.value.trim().toUpperCase();
        if (v === 'ABS') {
            hasAbs = true;
            // Don't add to totalPossible — excluded from average
        } else if (input.value !== '') {
            const marks = parseFloat(input.value) || 0;
            totalMarks    += marks;
            totalPossible += maxMarks;
        } else {
            totalPossible += maxMarks;  // blank = not yet entered, still counts toward possible
        }
    });

    const average = totalPossible > 0 ? (totalMarks / totalPossible * 100) : 0;
    const grade   = hasAbs ? 'ABS' : calculateGrade(average);

    row.querySelector('.total-marks').textContent    = totalMarks.toFixed(1);
    row.querySelector('.total-possible').textContent = hasAbs ? allPossible + '*' : allPossible;
    row.querySelector('.average-pct').textContent    = hasAbs ? average.toFixed(1) + '%*' : average.toFixed(1) + '%';

    const gradeDisplay = row.querySelector('.grade-display');
    gradeDisplay.textContent = grade;
    if (hasAbs) {
        gradeDisplay.style.cssText = 'padding: 4px 12px; border-radius: 12px; font-weight: 600; background:#fff3e0; color:#e65100;';
    } else {
        gradeDisplay.style.cssText = `padding: 4px 12px; border-radius: 12px; font-weight: 600; ${getGradeStyle(grade)}`;
    }
}

// Vertical TAB navigation - Move DOWN instead of RIGHT
// Full keyboard navigation for marks entry grid
// Tab / Enter  -> move DOWN  (next student, same subject)
// Shift+Tab    -> move UP    (prev student, same subject)
// ArrowDown    -> move DOWN  (next student, same subject)
// ArrowUp      -> move UP    (prev student, same subject)
// ArrowRight   -> move RIGHT (same student, next subject)
// ArrowLeft    -> move LEFT  (same student, prev subject)
function setupVerticalTabNavigation() {
    document.addEventListener('keydown', function(e) {
        if (!e.target.classList.contains('marks-input')) return;

        const key = e.key;
        const isNavKey = key === 'Tab' || key === 'Enter' ||
                         key === 'ArrowDown' || key === 'ArrowUp' ||
                         key === 'ArrowRight' || key === 'ArrowLeft';
        if (!isNavKey) return;

        // For ArrowLeft/Right only intercept when cursor is at the boundary
        if (key === 'ArrowLeft' || key === 'ArrowRight') {
            const input = e.target;
            const atStart = input.selectionStart === 0;
            const atEnd   = input.selectionStart === input.value.length;
            if (key === 'ArrowLeft'  && !atStart) return;
            if (key === 'ArrowRight' && !atEnd)   return;
        }

        e.preventDefault();

        const currentRow  = e.target.closest('tr');
        const currentCell = e.target.closest('td');
        const colIdx      = Array.from(currentRow.cells).indexOf(currentCell);
        const tbody       = currentRow.parentElement;
        const allRows     = Array.from(tbody.querySelectorAll('tr[data-student-id]'));
        const rowIdx      = allRows.indexOf(currentRow);
        const lastInputCol = currentRow.cells.length - 4; // last subject col (before Total/Avg/Grade)

        function focusCell(rIdx, cIdx) {
            if (rIdx < 0 || cIdx < 1) return false;
            const row = allRows[rIdx];
            if (!row) return false;
            const cell  = row.cells[cIdx];
            if (!cell)  return false;
            const input = cell.querySelector('.marks-input');
            if (!input) return false;
            input.focus();
            input.select();
            input.scrollIntoView({ block: 'nearest', inline: 'nearest' });
            return true;
        }

        if (key === 'ArrowDown' || key === 'Enter' || (key === 'Tab' && !e.shiftKey)) {
            if (!focusCell(rowIdx + 1, colIdx)) {
                focusCell(0, colIdx + 1); // wrap to first student of next subject
            }
        } else if (key === 'ArrowUp' || (key === 'Tab' && e.shiftKey)) {
            if (!focusCell(rowIdx - 1, colIdx)) {
                focusCell(allRows.length - 1, colIdx - 1); // wrap to last student of prev subject
            }
        } else if (key === 'ArrowRight') {
            if (!focusCell(rowIdx, colIdx + 1)) {
                focusCell(rowIdx + 1, 1); // next student first subject
            }
        } else if (key === 'ArrowLeft') {
            if (!focusCell(rowIdx, colIdx - 1)) {
                if (rowIdx > 0) focusCell(rowIdx - 1, lastInputCol); // prev student last subject
            }
        }
    });
}

// Initialize vertical tab navigation when results are loaded
document.addEventListener('DOMContentLoaded', function() {
    setupVerticalTabNavigation();
});

// ── Subject Arrange Panel ─────────────────────────────────────────────────────
function toggleArrangePanel(examId) {
    const panel = document.getElementById('arrangePanel_' + examId);
    if (!panel) return;
    const visible = panel.style.display !== 'none';
    panel.style.display = visible ? 'none' : 'block';
    if (!visible) initDragDrop(examId);
}

function moveSubject(examId, fromIndex, direction) {
    const list   = document.getElementById('subjectOrderList_' + examId);
    if (!list) return;
    const items  = Array.from(list.querySelectorAll('.subject-order-item'));
    const toIndex = fromIndex + direction;
    if (toIndex < 0 || toIndex >= items.length) return;

    // Swap in DOM
    if (direction === -1) {
        list.insertBefore(items[fromIndex], items[toIndex]);
    } else {
        list.insertBefore(items[toIndex], items[fromIndex]);
    }

    // Refresh onclick indices so the arrow buttons stay accurate
    refreshMoveButtons(examId);
}

function refreshMoveButtons(examId) {
    const list  = document.getElementById('subjectOrderList_' + examId);
    if (!list) return;
    const items = Array.from(list.querySelectorAll('.subject-order-item'));
    items.forEach((item, i) => {
        const btns = item.querySelectorAll('button');
        if (btns[0]) btns[0].setAttribute('onclick', `moveSubject(${examId}, ${i}, -1)`);
        if (btns[1]) btns[1].setAttribute('onclick', `moveSubject(${examId}, ${i},  1)`);
    });
}

function initDragDrop(examId) {
    const list  = document.getElementById('subjectOrderList_' + examId);
    if (!list) return;
    let dragSrc = null;

    list.querySelectorAll('.subject-order-item').forEach(item => {
        item.addEventListener('dragstart', function(e) {
            dragSrc = this;
            e.dataTransfer.effectAllowed = 'move';
            this.style.opacity = '0.5';
        });
        item.addEventListener('dragend', function() {
            this.style.opacity = '1';
            refreshMoveButtons(examId);
        });
        item.addEventListener('dragover', function(e) {
            e.preventDefault();
            e.dataTransfer.dropEffect = 'move';
            this.style.borderColor = '#7b1fa2';
        });
        item.addEventListener('dragleave', function() {
            this.style.borderColor = '#ce93d8';
        });
        item.addEventListener('drop', function(e) {
            e.preventDefault();
            this.style.borderColor = '#ce93d8';
            if (dragSrc !== this) {
                // Insert dragSrc before this element
                list.insertBefore(dragSrc, this);
                refreshMoveButtons(examId);
            }
        });
    });
}

function saveSubjectOrder(examId) {
    const list  = document.getElementById('subjectOrderList_' + examId);
    if (!list) return;
    const order = Array.from(list.querySelectorAll('.subject-order-item'))
                       .map(el => el.dataset.subjectId);

    const formData = new FormData();
    formData.append('exam_id', examId);
    order.forEach((id, i) => formData.append('order[' + i + ']', id));

    fetch('new_exams.php?ajax=save_subject_order', { method: 'POST', body: formData })
        .then(examJson)
        .then(data => {
            if (data.success) {
                // Flash success on the panel header
                const panel = document.getElementById('arrangePanel_' + examId);
                const orig  = panel.style.background;
                panel.style.background = '#e8f5e9';
                setTimeout(() => panel.style.background = orig, 800);
                // Reload the results table with the new column order
                loadExamResults(parseInt(examId));
                // Close panel after reload
                setTimeout(() => {
                    const p = document.getElementById('arrangePanel_' + examId);
                    if (p) p.style.display = 'none';
                }, 600);
            } else {
                alert('Error saving order: ' + (data.error || 'Unknown error'));
            }
        })
        .catch(() => alert('Network error saving order.'));
}

function calculateGrade(percentage) {
    // Use grade scale from database
    const gradeScale = <?php echo json_encode($grade_scale); ?>;
    
    // Find the appropriate grade based on percentage
    for (let i = 0; i < gradeScale.length; i++) {
        const scale = gradeScale[i];
        if (percentage >= parseFloat(scale.min_percentage) && percentage <= parseFloat(scale.max_percentage)) {
            return scale.grade_code;
        }
    }
    
    // Fallback to lowest grade if no match
    return gradeScale.length > 0 ? gradeScale[gradeScale.length - 1].grade_code : 'BE2';
}

function getGradeStyle(grade) {
    // Color coding based on grade quality
    const gradeColors = {
        'EE1': 'background: #1b5e20; color: #ffffff;',
        'EE2': 'background: #2e7d32; color: #ffffff;',
        'ME1': 'background: #388e3c; color: #ffffff;',
        'ME2': 'background: #66bb6a; color: #000000;',
        'AE1': 'background: #fbc02d; color: #000000;',
        'AE2': 'background: #f57c00; color: #ffffff;',
        'BE1': 'background: #e64a19; color: #ffffff;',
        'BE2': 'background: #d32f2f; color: #ffffff;',
        // Fallback for numeric grades
        '7': 'background: #1b5e20; color: #ffffff;',
        '6': 'background: #2e7d32; color: #ffffff;',
        '5': 'background: #388e3c; color: #ffffff;',
        '4': 'background: #fbc02d; color: #000000;',
        '3': 'background: #f57c00; color: #ffffff;',
        '2': 'background: #e64a19; color: #ffffff;',
        '1': 'background: #d32f2f; color: #ffffff;'
    };
    return gradeColors[grade] || gradeColors['BE2'] || 'background: #d32f2f; color: #ffffff;';
}

function saveResults(examId) {
    console.log('Saving results for exam:', examId);
    
    const rows = document.querySelectorAll('tr[data-student-id]');
    const resultsData = {};
    let totalEntries = 0;
    
    console.log('Found ' + rows.length + ' student rows');
    
    rows.forEach((row, rowIndex) => {
        const studentId = row.dataset.studentId;
        const inputs = row.querySelectorAll('.marks-input');
        
        console.log('Row ' + rowIndex + ': studentId=' + studentId + ', inputs=' + inputs.length);
        
        resultsData[studentId] = {};
        
        inputs.forEach((input, inputIndex) => {
            const subjectId = input.dataset.subjectId;
            const marks     = input.value.trim();
            const totalMarks = input.dataset.totalMarks || 100;

            if (marks.toUpperCase() === 'ABS') {
                // Save ABS marker
                resultsData[studentId][subjectId] = 'ABS';
                totalEntries++;
            } else if (marks !== '' && !isNaN(marks) && parseFloat(marks) >= 0 && parseFloat(marks) <= parseFloat(totalMarks)) {
                resultsData[studentId][subjectId] = parseFloat(marks);
                totalEntries++;
            }
        });
    });
    
    console.log('Results to save:', JSON.stringify(resultsData, null, 2));
    console.log('Total entries:', totalEntries);
    
    if (totalEntries === 0) {
        alert('No valid marks entered! Please enter some marks (0-100) before saving.');
        return;
    }
    
    if (!confirm(`Save ${totalEntries} results for this exam?`)) {
        return;
    }
    
    // Create form and submit
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = ''; // Submit to same page
    form.style.display = 'none';
    
    const actionInput = document.createElement('input');
    actionInput.type = 'hidden';
    actionInput.name = 'action';
    actionInput.value = 'save_results';
    
    const examIdInput = document.createElement('input');
    examIdInput.type = 'hidden';
    examIdInput.name = 'exam_id';
    examIdInput.value = examId;
    
    const resultsInput = document.createElement('input');
    resultsInput.type = 'hidden';
    resultsInput.name = 'results';
    resultsInput.value = JSON.stringify(resultsData);
    
    form.appendChild(actionInput);
    form.appendChild(examIdInput);
    form.appendChild(resultsInput);
    document.body.appendChild(form);
    
    console.log('Submitting form with data:', {
        exam_id: examId,
        results: resultsData
    });
    
    // Add a small delay to ensure form is in DOM
    setTimeout(() => {
        form.submit();
    }, 100);
}

// Close modal when clicking outside
document.addEventListener('click', function(e) {
    if (e.target.classList.contains('modal')) {
        e.target.classList.remove('show');
    }
});

// Auto-load results for editing if edit_results parameter is present
<?php if ($auto_load_exam_id > 0): ?>
document.addEventListener('DOMContentLoaded', function() {
    console.log('Auto-loading results for editing: exam ID <?php echo $auto_load_exam_id; ?>');
    keyResults(<?php echo $auto_load_exam_id; ?>);
});
<?php endif; ?>

console.log('Exam Management System loaded successfully');

// Grade scale management functions
let gradeIndex = <?php echo empty($grade_scale) ? 8 : count($grade_scale); ?>;

function addGrade() {
    const container = document.getElementById('gradeRows');
    const newRow = document.createElement('div');
    newRow.className = 'grade-row';
    newRow.style.cssText = 'display: grid; grid-template-columns: 100px 200px 100px 100px 100px 1fr 50px; gap: 12px; margin-bottom: 12px; align-items: center;';
    newRow.innerHTML = `
        <input type="text" name="grades[${gradeIndex}][code]" required style="padding: 8px; border: 1px solid #dadce0; border-radius: 4px;">
        <input type="text" name="grades[${gradeIndex}][name]" required style="padding: 8px; border: 1px solid #dadce0; border-radius: 4px;">
        <input type="number" name="grades[${gradeIndex}][min]" step="0.01" required style="padding: 8px; border: 1px solid #dadce0; border-radius: 4px;">
        <input type="number" name="grades[${gradeIndex}][max]" step="0.01" required style="padding: 8px; border: 1px solid #dadce0; border-radius: 4px;">
        <input type="number" name="grades[${gradeIndex}][point]" step="0.1" required style="padding: 8px; border: 1px solid #dadce0; border-radius: 4px;">
        <input type="text" name="grades[${gradeIndex}][description]" style="padding: 8px; border: 1px solid #dadce0; border-radius: 4px;">
        <button type="button" onclick="removeGrade(this)" class="btn" style="padding: 8px; background: #f44336; color: white;">
            <span class="mi mi-delete"></span>
        </button>
    `;
    container.appendChild(newRow);
    gradeIndex++;
}

function removeGrade(button) {
    if (confirm('Remove this grade?')) {
        button.closest('.grade-row').remove();
    }
}

// Store subjects and grade-subject mappings for filtering
const allSubjectsData = <?php echo json_encode($all_subjects); ?>;
const gradeSubjectsMapData = <?php echo json_encode($grade_subjects_map); ?>;
const passMarkDefault = <?php echo $pass_mark; ?>;
const selectedGradeId = <?php echo $selected_grade_id; ?>;

// Download blank template for importing results
function downloadTemplate(examId, examName) {
    // Pass the currently active stream â€” same as export
    const streamFilterEl = document.getElementById('streamFilter');
    const activeStream = streamFilterEl ? streamFilterEl.value : '';

    let url = 'new_exams.php?ajax=export_exam_results&exam_id=' + examId;
    if (activeStream) url += '&stream=' + encodeURIComponent(activeStream);

    fetch(url)
        .then(examJson)
        .then(data => {
            if (!data.success) {
                alert('Error loading exam data: ' + (data.error || 'Unknown error'));
                return;
            }
            
            const { school_settings, exam, subjects, students, stream_filter } = data;

            // Build template CSV content
            let csv = '\uFEFF'; // UTF-8 BOM for Excel

            // Header rows
            const schoolName = school_settings?.school_name || 'SCHOOL NAME';
            const streamLabel = stream_filter ? ` - ${stream_filter}` : ' - All Streams';
            csv += `"${schoolName.toUpperCase()} - ${exam.exam_name.toUpperCase()}${streamLabel.toUpperCase()}"\n`;
            csv += `"Grade: ${exam.grade_name}${stream_filter ? '  |  Stream: ' + stream_filter : ''}  |  Term: ${exam.term_name}  |  Year: ${exam.year_name}"\n`;

            // Column headers: Name + one column per subject + G.TOTAL + POS
            csv += '"NAMES"';
            subjects.forEach(s => {
                csv += `,"${s.subject_name.toUpperCase()}"`;
            });
            csv += ',"G.TOTAL","POS"\n';

            // "OUT OF" row â€” ALL blank, teachers don't need to see max marks
            csv += '"OUT OF"';
            subjects.forEach(() => {
                csv += ',""';   // blank for every subject
            });
            csv += ',"",""\n';

            // Blank separator row
            csv += '\n';

            // Student rows â€” marks columns are ALL BLANK for teachers to fill in
            const totalPossibleMarks = subjects.reduce((sum, s) => sum + parseFloat(s.total_marks), 0);
            students.forEach(student => {
                csv += `"${student.full_name.toUpperCase()}"`;
                // Empty mark cell for every subject
                subjects.forEach(() => {
                    csv += ',""';
                });
                // Empty total and position â€” calculated on import
                csv += ',"",""\n';
            });

            // Download
            const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
            const link = document.createElement('a');
            const blobUrl = URL.createObjectURL(blob);
            const timestamp = new Date().toISOString().slice(0, 10);
            const streamSuffix = stream_filter
                ? '_' + stream_filter.replace(/[^a-z0-9]/gi, '_')
                : '_All_Streams';
            const fileName = `${examName.replace(/[^a-z0-9]/gi, '_')}${streamSuffix}_Template_${timestamp}.csv`;

            link.setAttribute('href', blobUrl);
            link.setAttribute('download', fileName);
            link.style.visibility = 'hidden';
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);

            const studentCount = students.length;
            const streamMsg = stream_filter ? ` (${stream_filter})` : ' (all streams)';
            alert(`Template downloaded: "${fileName}"\n\n${studentCount} students${streamMsg} Â· ${subjects.length} subjects\n\nFill in the marks and import it back using "Import Excel".`);
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Failed to download template. Please try again.');
        });
}

// Show import modal
function showImportModal(examId) {
    document.getElementById('import_exam_id').value = examId;
    document.getElementById('excel_file').value = '';
    document.getElementById('import_preview').style.display = 'none';
    document.getElementById('process_import_btn').style.display = 'none';
    document.getElementById('importModal').classList.add('show');
}

// Close import modal
function closeImportModal() {
    document.getElementById('importModal').classList.remove('show');
}

// Preview import data
function previewImport() {
    const fileInput = document.getElementById('excel_file');
    const file = fileInput.files[0];
    
    if (!file) {
        alert('Please select a file first');
        return;
    }
    
    const reader = new FileReader();
    reader.onload = function(e) {
        const csv = e.target.result;
        const lines = csv.split('\n');
        
        console.log('Total lines in file:', lines.length);
        console.log('First 5 lines:', lines.slice(0, 5));
        
        // Find data start - look for empty line or line starting with student names
        let dataStartIndex = -1;
        
        // Method 1: Look for empty line (original method)
        for (let i = 0; i < lines.length; i++) {
            if (lines[i].trim() === '') {
                dataStartIndex = i + 1;
                console.log('Found empty line at index:', i, 'Data starts at:', dataStartIndex);
                break;
            }
        }
        
        // Method 2: If no empty line found, look for data after "OUT OF" row
        if (dataStartIndex === -1) {
            for (let i = 0; i < lines.length; i++) {
                if (lines[i].toUpperCase().includes('OUT OF')) {
                    dataStartIndex = i + 1;
                    console.log('Found OUT OF at index:', i, 'Data starts at:', dataStartIndex);
                    break;
                }
            }
        }
        
        // Method 3: If still not found, assume data starts after header rows (skip first 3 lines)
        if (dataStartIndex === -1) {
            dataStartIndex = 3;
            console.log('Using default data start index:', dataStartIndex);
        }
        
        console.log('Final data start index:', dataStartIndex);
        
        // Parse and preview data
        let previewHtml = '<table style="width: 100%; border-collapse: collapse; font-size: 12px;">';
        previewHtml += '<tr style="background: #f0f0f0; font-weight: bold;"><td>Row</td><td>Student Name</td><td>Subject 1</td><td>Subject 2</td><td>Subject 3</td><td>Total</td><td>Position</td></tr>';
        
        // Show lines around data start for debugging
        const debugLines = lines.slice(Math.max(0, dataStartIndex - 2), Math.min(lines.length, dataStartIndex + 8));
        let validRows = 0;
        
        debugLines.forEach((line, index) => {
            const actualIndex = Math.max(0, dataStartIndex - 2) + index;
            const isDataRow = actualIndex >= dataStartIndex;
            
            if (line.trim()) {
                const cells = parseCSVLine(line);
                console.log(`Line ${actualIndex}:`, cells);
                
                previewHtml += `<tr style="border-bottom: 1px solid #e0e0e0; ${isDataRow ? 'background: #f9f9f9;' : 'background: #fff3e0;'}">`;
                previewHtml += `<td style="padding: 4px 8px; border-right: 1px solid #e0e0e0;">${actualIndex} ${isDataRow ? '(DATA)' : '(HEADER)'}</td>`;
                
                // Show first 6 cells
                for (let i = 0; i < 6; i++) {
                    const cell = cells[i] || '';
                    previewHtml += `<td style="padding: 4px 8px; border-right: 1px solid #e0e0e0;">${cell}</td>`;
                }
                previewHtml += '</tr>';
                
                // Count valid data rows (rows with student names)
                if (isDataRow && cells.length > 1 && cells[0].trim()) {
                    // Check if this looks like a student name (not "OUT OF" and has some letters)
                    const firstCell = cells[0].trim().toUpperCase();
                    if (!firstCell.includes('OUT OF') && 
                        !firstCell.includes('NAMES') && 
                        firstCell.length > 2 &&
                        /[A-Z]/.test(firstCell)) { // Contains at least one letter
                        validRows++;
                    }
                }
            }
        });
        
        previewHtml += '</table>';
        previewHtml += `<div style="margin-top: 10px; padding: 10px; background: #e3f2fd; border-radius: 4px;">`;
        previewHtml += `<strong>Debug Info:</strong><br>`;
        previewHtml += `Total lines: ${lines.length}<br>`;
        previewHtml += `Data starts at line: ${dataStartIndex}<br>`;
        previewHtml += `Valid student rows found: ${validRows}<br>`;
        previewHtml += `</div>`;
        
        document.getElementById('import_preview_content').innerHTML = previewHtml;
        document.getElementById('import_preview').style.display = 'block';
        
        if (validRows > 0) {
            document.getElementById('process_import_btn').style.display = 'inline-block';
        } else {
            alert(`No valid student data found. Debug info:\n- Total lines: ${lines.length}\n- Data should start at line: ${dataStartIndex}\n- Check the console for more details.`);
        }
    };
    
    reader.readAsText(file);
}

// Process import and save results
function processImport() {
    const examId = document.getElementById('import_exam_id').value;
    const fileInput = document.getElementById('excel_file');
    const file = fileInput.files[0];
    
    if (!file || !examId) {
        alert('Missing file or exam information');
        return;
    }
    
    const formData = new FormData();
    formData.append('action', 'import_excel_results');
    formData.append('exam_id', examId);
    formData.append('excel_file', file);
    
    // Show loading
    const processBtn = document.getElementById('process_import_btn');
    const originalText = processBtn.innerHTML;
    processBtn.innerHTML = '<span class="mi mi-hourglass_empty"></span> Processing...';
    processBtn.disabled = true;
    
    fetch('new_exams.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        processBtn.innerHTML = originalText;
        processBtn.disabled = false;
        
        if (data.success) {
            alert(`Import successful! ${data.imported_count} results imported, ${data.updated_count} results updated.`);
            closeImportModal();
            // Refresh the results view
            location.reload();
        } else {
            alert('Import failed: ' + (data.error || 'Unknown error'));
        }
    })
    .catch(error => {
        processBtn.innerHTML = originalText;
        processBtn.disabled = false;
        console.error('Error:', error);
        alert('Import failed. Please try again.');
    });
}

// Helper function to parse CSV line
function parseCSVLine(line) {
    const result = [];
    let current = '';
    let inQuotes = false;
    
    for (let i = 0; i < line.length; i++) {
        const char = line[i];
        
        if (char === '"') {
            inQuotes = !inQuotes;
        } else if (char === ',' && !inQuotes) {
            result.push(current.trim());
            current = '';
        } else {
            current += char;
        }
    }
    
    result.push(current.trim());
    return result;
}

// Export exam results to Excel
function exportResults(examId, examName) {
    // Pass the currently active stream so we only export the selected grade/stream
    const streamFilterEl = document.getElementById('streamFilter');
    const activeStream = streamFilterEl ? streamFilterEl.value : '';

    let exportUrl = 'new_exams.php?ajax=export_exam_results&exam_id=' + examId;
    if (activeStream) exportUrl += '&stream=' + encodeURIComponent(activeStream);

    // Fetch exam results data with school settings
    fetch(exportUrl)
        .then(examJson)
        .then(data => {
            if (!data.success) {
                alert('Error loading exam data: ' + (data.error || 'Unknown error'));
                return;
            }
            
            const { school_settings, exam, subjects, students, existing_results, positions, stream_filter } = data;
            
            // Calculate total possible marks
            const totalPossibleMarks = subjects.reduce((sum, s) => sum + parseFloat(s.total_marks), 0);
            
            // Build simple Excel-compatible CSV content
            let csv = '\uFEFF'; // UTF-8 BOM for Excel
            
            // Header: school name + exam title
            const schoolName = school_settings?.school_name || 'SCHOOL NAME';
            const streamLabel = stream_filter ? ` - ${stream_filter}` : ' - All Streams';
            csv += `"${schoolName.toUpperCase()} ${exam.exam_name.toUpperCase()}${streamLabel.toUpperCase()}"\n`;
            csv += `"Grade: ${exam.grade_name}${stream_filter ? '  |  Stream: ' + stream_filter : ''}  |  Term: ${exam.term_name}  |  Year: ${exam.year_name}"\n`;
            
            // Column headers - simple format
            csv += '"NAMES"';
            subjects.forEach(s => {
                csv += `,"${s.subject_name.toUpperCase()}"`;
            });
            csv += ',"G.TOTAL","POS"\n';
            
            // "OUT OF" row
            csv += '"OUT OF"';
            subjects.forEach(s => {
                csv += `,"${s.total_marks}"`;
            });
            csv += `,"${totalPossibleMarks}",""\n`;
            
            // Empty row for spacing
            csv += '\n';
            
            // Data rows - sorted by position
            const studentsWithResults = students.map(student => {
                const studentPosition = positions[student.id];
                const studentResults  = existing_results[student.id] || {};

                let totalMarks    = 0;
                let totalPossible = 0;   // only subjects actually sat
                let hasAbs        = false;

                const subjectMarks = subjects.map(subject => {
                    const result = studentResults[subject.id];
                    if (!result) return '';   // no entry yet
                    const isAbs = result.remarks === 'ABS' || result.marks_obtained === null;
                    if (isAbs) {
                        hasAbs = true;
                        return 'ABS';
                    }
                    const m = parseFloat(result.marks_obtained);
                    totalMarks    += m;
                    totalPossible += parseFloat(subject.total_marks);
                    return m;
                });

                // Students with ABS get position 0 → shown as 'ABS'
                const rawPos = studentPosition ? studentPosition.position : '';

                return {
                    student,
                    subjectMarks,
                    totalMarks,
                    totalPossible,
                    hasAbs,
                    position: (rawPos === 0 || hasAbs) ? 'ABS' : (rawPos || 999)
                };
            });

            // Sort: ranked students by position first, ABS students at end
            studentsWithResults.sort((a, b) => {
                if (a.position === 'ABS' && b.position === 'ABS') return 0;
                if (a.position === 'ABS') return 1;
                if (b.position === 'ABS') return -1;
                return a.position - b.position;
            });

            // ── Student data rows ──────────────────────────────────────────────
            studentsWithResults.forEach(item => {
                const { student, subjectMarks, totalMarks, totalPossible, hasAbs, position } = item;

                csv += `"${student.full_name.toUpperCase()}"`;

                subjectMarks.forEach(marks => {
                    csv += `,"${marks === '' ? '' : marks}"`;
                });

                // Total: show as "195/300" for ABS students, normal otherwise
                const totalDisplay = hasAbs
                    ? `${totalMarks % 1 === 0 ? totalMarks : totalMarks.toFixed(1)}/${totalPossible}`
                    : (totalMarks % 1 === 0 ? totalMarks : totalMarks.toFixed(1));

                const displayPosition = position === 999 ? '' : position;
                csv += `,"${totalDisplay}","${displayPosition}"\n`;
            });

            // ── TOTAL row: sum per subject (excluding ABS for that subject) ────
            csv += '"TOTAL"';
            let subjectTotals   = [];
            let subjectSitters  = [];  // how many students sat each subject

            subjects.forEach((s, colIdx) => {
                let colSum    = 0;
                let sitters   = 0;
                studentsWithResults.forEach(item => {
                    const m = item.subjectMarks[colIdx];
                    if (m !== '' && m !== 'ABS' && !isNaN(parseFloat(m))) {
                        colSum += parseFloat(m);
                        sitters++;
                    }
                });
                subjectTotals.push(colSum);
                subjectSitters.push(sitters);
                const display = colSum % 1 === 0 ? colSum : colSum.toFixed(2);
                csv += `,"${display}"`;
            });
            const grandTotal   = subjectTotals.reduce((a, b) => a + b, 0);
            const grandDisplay = grandTotal % 1 === 0 ? grandTotal : grandTotal.toFixed(2);
            csv += `,"${grandDisplay}",""\n`;

            // ── M.S row: mean per subject (÷ sitters only, not ABS students) ───
            csv += '"M.S"';
            subjectTotals.forEach((colSum, idx) => {
                const sitters = subjectSitters[idx];
                const mean    = sitters > 0 ? colSum / sitters : 0;
                csv += `,"${mean.toFixed(2)}"`;
            });
            const rankedCount   = studentsWithResults.filter(i => i.position !== 'ABS' && i.position !== 999).length;
            const overallMean   = rankedCount > 0
                ? studentsWithResults
                    .filter(i => i.position !== 'ABS' && i.position !== 999)
                    .reduce((sum, i) => sum + i.totalMarks, 0) / rankedCount
                : 0;
            csv += `,"${overallMean.toFixed(2)}",""\n`;

            // ── ABS note row ───────────────────────────────────────────────────
            const absCount = studentsWithResults.filter(i => i.hasAbs).length;
            if (absCount > 0) {
                csv += `\n"NOTE: ${absCount} student(s) marked ABS for one or more subjects and are not ranked. Their averages are calculated only on subjects sat."\n`;
                // Per-subject ABS counts
                csv += '"ABS COUNT"';
                subjects.forEach((s, idx) => {
                    const absForSubject = studentsWithResults.filter(i => i.subjectMarks[idx] === 'ABS').length;
                    csv += `,"${absForSubject > 0 ? absForSubject : ''}"`;
                });
                csv += ',"",""\n';
            }
            
            // Download as Excel file
            const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
            const link = document.createElement('a');
            const url = URL.createObjectURL(blob);
            const timestamp = new Date().toISOString().slice(0, 10);
            const streamSuffix = stream_filter ? '_' + stream_filter.replace(/[^a-z0-9]/gi, '_') : '_All_Streams';
            const fileName = `${examName.replace(/[^a-z0-9]/gi, '_')}${streamSuffix}_Results_${timestamp}.csv`;
            
            link.setAttribute('href', url);
            link.setAttribute('download', fileName);
            link.style.visibility = 'hidden';
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
            
            // Show success message
            alert(`Excel file "${fileName}" has been downloaded successfully!`);
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Failed to export results. Please try again.');
        });
}

// Print exam results as PDF
function printResults(examId) {
    // Open print page in new window
        const stream = document.getElementById('streamFilter') ? document.getElementById('streamFilter').value : '';
    let printUrl = 'print_exam_results.php?exam_id=' + examId;
    if (stream) printUrl += '&stream=' + encodeURIComponent(stream);
    window.open(printUrl, '_blank');
}

// Helper function to escape HTML
function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

</script>

<?php include 'includes/footer.php'; ?>






