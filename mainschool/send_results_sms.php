<?php
// Allow enough time for bulk SMS sending (1 SMS per student, large classes)
set_time_limit(0);   // 0 = no limit for this script
ignore_user_abort(true); // Keep running even if browser disconnects

require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$message = '';
$message_type = '';

// Handle AJAX requests
if (isset($_GET['ajax'])) {
    if ($_GET['ajax'] === 'get_students_with_results') {
        $exam_id = (int)$_GET['exam_id'];
        
        try {
            // Get exam details
            $stmt = $db->prepare("
                SELECT e.*, et.type_name, g.grade_name, t.term_name, ay.year_name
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
            
            // Get students with results and their parent information
            $stmt = $db->prepare("
                SELECT DISTINCT
                    s.id as student_id,
                    s.first_name,
                    s.last_name,
                    s.admission_number,
                    CONCAT(s.first_name, ' ', s.last_name) as full_name,
                    c.class_name,
                    ep.position,
                    ep.total_marks,
                    ep.average_percentage,
                    ep.subjects_count,
                    COALESCE(p.phone, u.phone) as parent_phone,
                    u.full_name as parent_name,
                    sp.relationship,
                    p.emergency_contact
                FROM students s
                JOIN classes c ON s.class_id = c.id
                JOIN exam_positions_new ep ON s.id = ep.student_id AND ep.exam_id = ?
                LEFT JOIN student_parents sp ON s.id = sp.student_id AND sp.is_primary = 1
                LEFT JOIN parents p ON sp.parent_id = p.id
                LEFT JOIN users u ON p.user_id = u.id
                WHERE c.grade_level = ? AND s.status = 'active'
                ORDER BY ep.position
            ");
            $stmt->execute([$exam_id, $exam['grade_name']]);
            $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Get subject results for each student — group sub-components under core subject
            foreach ($students as &$student) {
                $stmt = $db->prepare("
                    SELECT
                        COALESCE(ps.id,           s.id)            AS core_id,
                        COALESCE(ps.subject_name,  s.subject_name)  AS subject_name,
                        COALESCE(ps.subject_code,  s.subject_code)  AS subject_code,
                        MAX(CASE WHEN ser.remarks = 'ABS' OR ser.marks_obtained IS NULL THEN 1 ELSE 0 END) AS is_abs,
                        SUM(CASE WHEN ser.remarks != 'ABS' AND ser.marks_obtained IS NOT NULL
                                 THEN ser.marks_obtained ELSE 0 END)  AS marks_obtained,
                        SUM(esn.total_marks) AS total_marks,
                        AVG(CASE WHEN ser.remarks != 'ABS' AND ser.percentage IS NOT NULL
                                 THEN ser.percentage ELSE NULL END) AS percentage,
                        MAX(CASE WHEN ser.remarks != 'ABS' THEN ser.grade ELSE NULL END) AS grade,
                        MAX(ser.remarks) AS remarks
                    FROM student_exam_results_new ser
                    JOIN subjects s ON ser.subject_id = s.id
                    JOIN exam_subjects_new esn ON esn.exam_id = ser.exam_id AND esn.subject_id = s.id
                    LEFT JOIN subjects ps ON s.parent_subject_id = ps.id
                    WHERE ser.exam_id = ? AND ser.student_id = ?
                    GROUP BY core_id, subject_name, subject_code
                    ORDER BY subject_name
                ");
                $stmt->execute([$exam_id, $student['student_id']]);
                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

                // Mark ABS rows properly
                foreach ($rows as &$row) {
                    if ($row['is_abs']) {
                        $row['grade']   = 'ABS';
                        $row['remarks'] = 'ABS';
                        $row['marks_obtained'] = null;
                    }
                }
                unset($row);
                $student['subjects'] = $rows;
            }
            unset($student);
            
            // ── Calculate stream position for each student ──────────────────
            // Group students by class_name, rank by total_marks desc within each stream
            $stream_groups = [];
            foreach ($students as $s) {
                $stream_groups[$s['class_name']][] = $s;
            }
            // Build a lookup: student_id => [stream_position, stream_total]
            $stream_pos_map = [];
            foreach ($stream_groups as $class_name => $group) {
                usort($group, function($a, $b) {
                    return (float)$b['total_marks'] <=> (float)$a['total_marks'];
                });
                foreach ($group as $rank => $s) {
                    $stream_pos_map[$s['student_id']] = [
                        'stream_position' => $rank + 1,
                        'stream_total'    => count($group),
                    ];
                }
            }
            // Attach stream position to each student
            foreach ($students as &$student) {
                $sp = $stream_pos_map[$student['student_id']] ?? null;
                $student['stream_position'] = $sp ? $sp['stream_position'] : null;
                $student['stream_total']    = $sp ? $sp['stream_total']    : null;
            }
            unset($student);
            
            echo json_encode([
                'success' => true,
                'exam' => $exam,
                'students' => $students
            ]);
            exit;
            
        } catch (Exception $e) {
            echo json_encode(['error' => $e->getMessage()]);
            exit;
        }
    }
}

// Handle SMS sending
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] === 'send_sms') {
    $exam_id = (int)$_POST['exam_id'];
    $student_ids = isset($_POST['student_ids']) ? $_POST['student_ids'] : [];
    $send_to_all = isset($_POST['send_to_all']) && $_POST['send_to_all'] === '1';
    @ini_set('max_input_vars', 10000);
    
    try {
        // Get exam details
        $stmt = $db->prepare("
            SELECT e.*, et.type_name, g.grade_name, t.term_name, ay.year_name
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
            $message = "Exam not found";
            $message_type = 'error';
        } else {
            // Get students to send SMS to
            if ($send_to_all) {
                $stmt = $db->prepare("
                    SELECT DISTINCT s.id
                    FROM students s
                    JOIN classes c ON s.class_id = c.id
                    JOIN exam_positions_new ep ON s.id = ep.student_id AND ep.exam_id = ?
                    WHERE c.grade_level = ? AND s.status = 'active'
                ");
                $stmt->execute([$exam_id, $exam['grade_name']]);
                $student_ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
            }
            
            if (empty($student_ids)) {
                $message = "No students selected";
                $message_type = 'error';
            } else {
                $sent_count    = 0;
                $failed_count  = 0;
                $no_phone_count = 0;

                // Detailed per-student results for the status report
                $sms_results = [];   // [ ['name'=>..,'phone'=>..,'status'=>'sent'|'failed'|'no_phone','reason'=>..] ]

                foreach ($student_ids as $student_id) {
                    try {
                    $stmt = $db->prepare("
                        SELECT
                            s.id,
                            s.first_name, s.last_name,
                            CONCAT(s.first_name, ' ', s.last_name) as full_name,
                            s.admission_number,
                            c.class_name,
                            ep.position,
                            COALESCE(ep.total_marks, 0) as total_marks,
                            COALESCE(ep.average_percentage, 0) as average_percentage,
                            COALESCE(ep.subjects_count, 0) as subjects_count,
                            COALESCE(p.phone, u.phone) as parent_phone,
                            u.full_name as parent_name,
                            p.emergency_contact
                        FROM students s
                        JOIN classes c ON s.class_id = c.id
                        LEFT JOIN exam_positions_new ep ON s.id = ep.student_id AND ep.exam_id = ?
                        LEFT JOIN student_parents sp ON s.id = sp.student_id AND sp.is_primary = 1
                        LEFT JOIN parents p ON sp.parent_id = p.id
                        LEFT JOIN users u ON p.user_id = u.id
                        WHERE s.id = ?
                    ");
                    $stmt->execute([$exam_id, $student_id]);
                    $student = $stmt->fetch(PDO::FETCH_ASSOC);

                    if (!$student) continue;

                    // Stream position
                    $stmt = $db->prepare("
                        SELECT COUNT(*) + 1
                        FROM students s2
                        JOIN classes c2 ON s2.class_id = c2.id
                        JOIN exam_positions_new ep2 ON s2.id = ep2.student_id AND ep2.exam_id = ?
                        WHERE c2.class_name = (SELECT c3.class_name FROM students s3 JOIN classes c3 ON s3.class_id = c3.id WHERE s3.id = ?)
                        AND ep2.total_marks > (SELECT ep4.total_marks FROM exam_positions_new ep4 WHERE ep4.student_id = ? AND ep4.exam_id = ?)
                        AND s2.status = 'active'
                    ");
                    $stmt->execute([$exam_id, $student_id, $student_id, $exam_id]);
                    $student['stream_position'] = (int)$stmt->fetchColumn();

                    $stmt = $db->prepare("
                        SELECT COUNT(*)
                        FROM students s2
                        JOIN classes c2 ON s2.class_id = c2.id
                        JOIN exam_positions_new ep2 ON s2.id = ep2.student_id AND ep2.exam_id = ?
                        WHERE c2.class_name = (SELECT c3.class_name FROM students s3 JOIN classes c3 ON s3.class_id = c3.id WHERE s3.id = ?)
                        AND s2.status = 'active'
                    ");
                    $stmt->execute([$exam_id, $student_id]);
                    $student['stream_total'] = (int)$stmt->fetchColumn();

                    // No phone?
                    if (empty($student['parent_phone'])) {
                        $no_phone_count++;
                        $sms_results[] = [
                            'name'   => $student['full_name'],
                            'adm'    => $student['admission_number'],
                            'phone'  => '—',
                            'parent' => $student['parent_name'] ?? '—',
                            'status' => 'no_phone',
                            'reason' => 'No parent phone number registered',
                        ];
                        continue;
                    }

                    // Subject results
                    $stmt = $db->prepare("
                        SELECT
                            COALESCE(ps.id, s.id) AS core_id,
                            COALESCE(ps.subject_name, s.subject_name) AS subject_name,
                            COALESCE(ps.subject_code, s.subject_code) AS subject_code,
                            MAX(CASE WHEN ser.remarks = 'ABS' OR ser.marks_obtained IS NULL THEN 1 ELSE 0 END) AS is_abs,
                            SUM(CASE WHEN ser.remarks != 'ABS' AND ser.marks_obtained IS NOT NULL THEN ser.marks_obtained ELSE 0 END) AS marks_obtained,
                            SUM(esn.total_marks) AS total_marks,
                            MAX(CASE WHEN ser.remarks != 'ABS' THEN ser.grade ELSE NULL END) AS grade,
                            MAX(ser.remarks) AS remarks
                        FROM student_exam_results_new ser
                        JOIN subjects s ON ser.subject_id = s.id
                        JOIN exam_subjects_new esn ON esn.exam_id = ser.exam_id AND esn.subject_id = s.id
                        LEFT JOIN subjects ps ON s.parent_subject_id = ps.id
                        WHERE ser.exam_id = ? AND ser.student_id = ?
                        GROUP BY core_id, subject_name, subject_code
                        ORDER BY subject_name
                    ");
                    $stmt->execute([$exam_id, $student_id]);
                    $subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);


                    foreach ($subjects as &$row) {
                        if ($row['is_abs']) { $row['grade'] = 'ABS'; $row['remarks'] = 'ABS'; $row['marks_obtained'] = null; }
                    }
                    unset($row);

                    $sms_message = buildSMSMessage($exam, $student, $subjects);
                    $sms_sent    = sendSMS($student['parent_phone'], $sms_message);

                    if ($sms_sent) {
                        $sent_count++;
                        $sms_results[] = [
                            'name'   => $student['full_name'],
                            'adm'    => $student['admission_number'],
                            'phone'  => $student['parent_phone'],
                            'parent' => $student['parent_name'] ?? '—',
                            'status' => 'sent',
                            'reason' => '',
                        ];
                        try {
                            $db->prepare("INSERT INTO sms_log (exam_id, student_id, parent_phone, message, status, sent_by, sent_at) VALUES (?, ?, ?, ?, 'sent', ?, NOW())")
                               ->execute([$exam_id, $student_id, $student['parent_phone'], $sms_message, $_SESSION['user_id']]);
                        } catch (Exception $e) {}

                        // ── Also send to emergency contact if set ─────────────
                        $emergency = trim($student['emergency_contact'] ?? '');
                        if (!empty($emergency) && $emergency !== $student['parent_phone']) {
                            $ec_sent = sendSMS($emergency, $sms_message);
                            if ($ec_sent) {
                                $sent_count++;
                                $sms_results[] = [
                                    'name'   => $student['full_name'],
                                    'adm'    => $student['admission_number'],
                                    'phone'  => $emergency,
                                    'parent' => 'Emergency Contact',
                                    'status' => 'sent',
                                    'reason' => '',
                                ];
                                try {
                                    $db->prepare("INSERT INTO sms_log (exam_id, student_id, parent_phone, message, status, sent_by, sent_at) VALUES (?, ?, ?, ?, 'sent', ?, NOW())")
                                       ->execute([$exam_id, $student_id, $emergency, $sms_message, $_SESSION['user_id']]);
                                } catch (Exception $e) {}
                            } else {
                                $failed_count++;
                                $sms_results[] = [
                                    'name'   => $student['full_name'],
                                    'adm'    => $student['admission_number'],
                                    'phone'  => $emergency,
                                    'parent' => 'Emergency Contact',
                                    'status' => 'failed',
                                    'reason' => 'SMS gateway error on emergency contact',
                                ];
                            }
                        }
                    } else {
                        $failed_count++;
                        $sms_results[] = [
                            'name'   => $student['full_name'],
                            'adm'    => $student['admission_number'],
                            'phone'  => $student['parent_phone'],
                            'parent' => $student['parent_name'] ?? '—',
                            'status' => 'failed',
                            'reason' => 'SMS gateway error — check API credentials / balance',
                        ];
                    }
                    } catch (Exception $e) {
                        $failed_count++;
                        $sms_results[] = [
                            'name'   => 'Student ID: ' . $student_id,
                            'adm'    => '—',
                            'phone'  => '—',
                            'parent' => '—',
                            'status' => 'failed',
                            'reason' => 'Error: ' . $e->getMessage(),
                        ];
                    }
                }

                // Build summary message (stored in session for display)
                $message = "SMS Sending Complete — Sent: <strong>{$sent_count}</strong> &nbsp;|&nbsp; Failed: <strong>{$failed_count}</strong> &nbsp;|&nbsp; No Phone: <strong>{$no_phone_count}</strong>";
                $message_type = $failed_count > 0 ? 'warning' : 'success';

                // Store results for the status table
                $_SESSION['sms_send_results'] = $sms_results;
                $_SESSION['sms_send_summary'] = [
                    'sent'     => $sent_count,
                    'failed'   => $failed_count,
                    'no_phone' => $no_phone_count,
                    'exam'     => $exam['exam_name'],
                    'time'     => date('d M Y H:i'),
                ];
            }
        }
        
    } catch (Exception $e) {
        $message = "Error sending SMS: " . $e->getMessage();
        $message_type = 'error';
    }
}

// Get school name from settings for SMS footer
$school_stmt = $db->prepare("SELECT school_name FROM school_settings WHERE id = 1");
$school_stmt->execute();
$school_row = $school_stmt->fetch(PDO::FETCH_ASSOC);
$school_name_for_js = htmlspecialchars($school_row['school_name'] ?? 'School', ENT_QUOTES);

// Get all exams with results
$exams = $db->query("
    SELECT e.*, et.type_name, g.grade_name, t.term_name, ay.year_name,
           COUNT(DISTINCT ser.student_id) as results_count
    FROM exams_new e
    JOIN exam_types et ON e.exam_type_id = et.id
    JOIN cbc_grades g ON e.grade_id = g.id
    JOIN terms t ON e.term_id = t.id
    JOIN academic_years ay ON e.academic_year_id = ay.id
    LEFT JOIN student_exam_results_new ser ON e.id = ser.exam_id
    GROUP BY e.id
    HAVING results_count > 0
    ORDER BY e.created_at DESC
")->fetchAll(PDO::FETCH_ASSOC);

/**
 * Grade helper — lives outside buildSMSMessage so it's only declared once
 */
function calcSMSGrade($pct, $gs) {
    foreach ($gs as $s) {
        if ($pct >= (float)$s['min_percentage'] && $pct <= (float)$s['max_percentage']) {
            return $s['grade_code'];
        }
    }
    return !empty($gs) ? end($gs)['grade_code'] : 'BE2';
}

/**
 * Build SMS message for parent
 */
function buildSMSMessage($exam, $student, $subjects) {
    global $db;

    // Grade scale — cached statically, fetched once across all calls
    static $grade_scale_cache = null;
    if ($grade_scale_cache === null) {
        $gs_stmt = $db->query("SELECT * FROM grade_scale ORDER BY min_percentage DESC");
        $grade_scale_cache = $gs_stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Get school name from settings
    $school_stmt = $db->prepare("SELECT school_name FROM school_settings WHERE id = 1");
    $school_stmt->execute();
    $school_row = $school_stmt->fetch(PDO::FETCH_ASSOC);
    $school_name = $school_row['school_name'] ?? 'School';
    
    // Get total number of students in this exam
    $stmt = $db->prepare("
        SELECT COUNT(*) as total_students
        FROM exam_positions_new
        WHERE exam_id = (SELECT exam_id FROM exam_positions_new WHERE student_id = ? LIMIT 1)
    ");
    $stmt->execute([$student['id']]);
    $total_students = $stmt->fetchColumn();
    
    // Calculate total possible marks for this exam
    $total_possible_marks = 0;
    foreach ($subjects as $subject) {
        $total_possible_marks += $subject['total_marks'];
    }
    
    $message = "Dear Parent,\n\n";
    $message .= "Results for {$student['full_name']} (Adm: {$student['admission_number']})\n";
    $message .= "{$exam['exam_name']}\n\n";

    // Detect ABS subjects
    $has_abs = false;
    foreach ($subjects as $subject) {
        if ($subject['grade'] === 'ABS' || $subject['remarks'] === 'ABS' || $subject['marks_obtained'] === null) {
            $has_abs = true;
            break;
        }
    }

    // Position — ABS students are not ranked
    if ($has_abs) {
        $message .= "Class Position: ABS (absent from one or more subjects - not ranked)\n";
    } else {
        // Stream Position = rank within the student's own stream/class (small group)
        $stream_position = $student['stream_position'] ?? null;
        $stream_total    = $student['stream_total']    ?? null;
        if ($stream_position && $stream_total) {
            $message .= "Class Position: {$stream_position} out of {$stream_total}\n";
        }
        // Grade Position = rank across the entire grade (all streams combined)
        $message .= "Grade Position: {$student['position']} out of {$total_students}\n";
    }

    // Total — only subjects actually sat
    $sat_marks    = 0;
    $sat_possible = 0;
    foreach ($subjects as $subject) {
        $is_abs = ($subject['grade'] === 'ABS' || $subject['remarks'] === 'ABS' || $subject['marks_obtained'] === null);
        if (!$is_abs) {
            $sat_marks    += (float)$subject['marks_obtained'];
            $sat_possible += (int)$subject['total_marks'];
        }
    }
    $sat_display = (floor($sat_marks) == $sat_marks) ? (int)$sat_marks : $sat_marks;
    $message .= "Total: {$sat_display} marks out of {$sat_possible}" . ($has_abs ? " (subjects sat only)" : "") . "\n";
    $avg = $sat_possible > 0 ? number_format(($sat_marks / $sat_possible) * 100, 1) : '0.0';
    $message .= "Average: {$avg}%\n\n";

    // Get grade scale for recalculating grades based on grouped percentage
    // (loaded via static cache above)

    $message .= "Subjects:\n";
    foreach ($subjects as $subject) {
        $marks = $subject['marks_obtained'];
        if ($subject['grade'] === 'ABS' || $subject['remarks'] === 'ABS' || $marks === null) {
            $message .= "- {$subject['subject_name']}: ABS (Absent)\n";
        } else {
            $marks_display = (floor((float)$marks) == (float)$marks) ? (int)$marks : $marks;
            $total = (int)$subject['total_marks'];
            // Recalculate grade from the GROUPED percentage (marks/total*100)
            $pct   = $total > 0 ? ((float)$marks / $total * 100) : 0;
            $grade = calcSMSGrade($pct, $grade_scale_cache);
            $message .= "- {$subject['subject_name']}: {$marks_display} out of {$total} (Grade {$grade})\n";
        }
    }
    
    $message .= "\nThank you from {$school_name}.";
    
    return $message;
}

/**
 * Send SMS via BlessedTexts gateway
 */
function sendSMS($phone, $message) {
    global $db;
    
    try {
        // Get SMS API settings from database
        $stmt = $db->prepare("SELECT * FROM api_settings WHERE api_type = 'sms' LIMIT 1");
        $stmt->execute();
        $sms_settings = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$sms_settings || empty($sms_settings['api_key'])) {
            error_log("SMS Error: API not configured");
            return false;
        }
        
        // Include SMS helper
        require_once __DIR__ . '/includes/sms_helper.php';
        
        // Initialize BlessedTexts SMS
        $sms = new BlessedTextsSMS($sms_settings['api_key'], $sms_settings['sender_id']);
        
        // Format phone number
        $formatted_phone = BlessedTextsSMS::formatPhoneNumber($phone);
        
        // Send SMS
        $result = $sms->sendSMS($formatted_phone, $message);
        
        if ($result['success']) {
            return true;
        } else {
            error_log("SMS Error: " . ($result['error'] ?? 'Unknown error'));
            return false;
        }
        
    } catch (Exception $e) {
        error_log("SMS Exception: " . $e->getMessage());
        return false;
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Send SMS to Parents</title>
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Roboto', sans-serif;
        }
        
        body {
            background: #f5f5f5;
            padding: 20px;
        }
        
        .alert {
            padding: 12px 16px;
            border-radius: 4px;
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
        
        .alert-warning {
            background: #fff3e0;
            color: #f57c00;
            border-left: 4px solid #ff9800;
        }
        
        .alert-error {
            background: #ffebee;
            color: #c62828;
            border-left: 4px solid #f44336;
        }
        
        .form-section {
            background: white;
            border-radius: 8px;
            padding: 24px;
            margin-bottom: 20px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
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
            padding: 10px;
            border: 1px solid #dadce0;
            border-radius: 4px;
            font-size: 14px;
        }
        
        .form-control:focus {
            outline: none;
            border-color: #1976d2;
            box-shadow: 0 0 0 2px rgba(25, 118, 210, 0.2);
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
            background: #1976d2;
            color: white;
        }
        
        .btn-success {
            background: #2e7d32;
            color: white;
        }
        
        .btn:hover {
            opacity: 0.9;
            transform: translateY(-1px);
        }
        
        .btn:disabled {
            opacity: 0.5;
            cursor: not-allowed;
            transform: none;
        }
        
        .students-list {
            max-height: 500px;
            overflow-y: auto;
            border: 1px solid #e0e0e0;
            border-radius: 4px;
            padding: 12px;
        }
        
        .student-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px;
            border-bottom: 1px solid #f0f0f0;
            transition: background 0.2s;
        }
        
        .student-item:hover {
            background: #f8f9fa;
        }
        
        .student-item:last-child {
            border-bottom: none;
        }
        
        .student-checkbox {
            width: 18px;
            height: 18px;
            cursor: pointer;
        }
        
        .student-info {
            flex: 1;
        }
        
        .student-name {
            font-weight: 500;
            color: #202124;
        }
        
        .student-details {
            font-size: 12px;
            color: #5f6368;
            margin-top: 4px;
        }
        
        .student-phone {
            font-size: 13px;
            color: #1976d2;
        }
        
        .no-phone {
            color: #d32f2f;
            font-size: 12px;
        }
        
        .position-badge {
            padding: 4px 12px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 600;
        }
        
        .position-1 { background: #ffd700; color: #000; }
        .position-2 { background: #c0c0c0; color: #000; }
        .position-3 { background: #cd7f32; color: #fff; }
        .position-other { background: #e0e0e0; color: #5f6368; }
        
        .sms-preview {
            background: #f8f9fa;
            border: 1px solid #e0e0e0;
            border-radius: 4px;
            padding: 16px;
            font-family: monospace;
            font-size: 13px;
            white-space: pre-wrap;
            max-height: 300px;
            overflow-y: auto;
        }
        
        .select-all-section {
            background: #e3f2fd;
            padding: 12px;
            border-radius: 4px;
            margin-bottom: 16px;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        .stats {
            display: flex;
            gap: 20px;
            margin-top: 16px;
            padding-top: 16px;
            border-top: 1px solid #e0e0e0;
        }
        
        .stat-item {
            text-align: center;
        }
        
        .stat-value {
            font-size: 24px;
            font-weight: 600;
            color: #1976d2;
        }
        
        .stat-label {
            font-size: 12px;
            color: #5f6368;
            margin-top: 4px;
        }
        
        .loading {
            text-align: center;
            padding: 40px;
            color: #5f6368;
        }
        
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        
        .spinner {
            display: inline-block;
            width: 40px;
            height: 40px;
            border: 4px solid #f3f3f3;
            border-top: 4px solid #1976d2;
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }
    </style>
</head>
<body>

<?php if ($message): ?>
<div class="alert alert-<?php echo $message_type; ?>">
    <span class="material-icons">
        <?php
        if ($message_type == 'success') echo 'check_circle';
        elseif ($message_type == 'warning') echo 'warning';
        else echo 'error';
        ?>
    </span>
    <span><?php echo $message; ?></span>
</div>
<?php endif; ?>

<?php
// ── SMS Send Status Report ────────────────────────────────────────────────────
$sms_results = $_SESSION['sms_send_results'] ?? [];
$sms_summary = $_SESSION['sms_send_summary'] ?? null;
// Clear from session after reading
unset($_SESSION['sms_send_results'], $_SESSION['sms_send_summary']);

if (!empty($sms_results) && $sms_summary):
?>
<div style="background:white; border-radius:8px; box-shadow:0 2px 6px rgba(0,0,0,0.1); margin-bottom:24px; overflow:hidden;">

    <!-- Summary bar -->
    <div style="padding:16px 20px; border-bottom:1px solid #e0e0e0; display:flex; align-items:center; gap:16px; flex-wrap:wrap;">
        <span class="material-icons" style="color:#1976d2;">sms</span>
        <strong style="font-size:15px;"><?php echo htmlspecialchars($sms_summary['exam']); ?> — SMS Report</strong>
        <span style="font-size:13px; color:#757575;"><?php echo $sms_summary['time']; ?></span>
        <div style="margin-left:auto; display:flex; gap:12px; flex-wrap:wrap;">
            <span style="background:#e8f5e9; color:#2e7d32; padding:4px 14px; border-radius:16px; font-size:13px; font-weight:600;">
                ✅ Sent: <?php echo $sms_summary['sent']; ?>
            </span>
            <?php if ($sms_summary['failed'] > 0): ?>
            <span style="background:#ffebee; color:#c62828; padding:4px 14px; border-radius:16px; font-size:13px; font-weight:600;">
                ❌ Failed: <?php echo $sms_summary['failed']; ?>
            </span>
            <?php endif; ?>
            <?php if ($sms_summary['no_phone'] > 0): ?>
            <span style="background:#fff3e0; color:#e65100; padding:4px 14px; border-radius:16px; font-size:13px; font-weight:600;">
                📵 No Phone: <?php echo $sms_summary['no_phone']; ?>
            </span>
            <?php endif; ?>
        </div>
    </div>

    <!-- Filter tabs -->
    <div style="padding:10px 20px; border-bottom:1px solid #f0f0f0; display:flex; gap:8px; background:#fafafa;">
        <button onclick="filterSMSReport('all',this)" class="sms-report-tab active"
                style="padding:5px 14px; border-radius:14px; border:1px solid #1976d2; background:#e3f2fd; color:#1976d2; cursor:pointer; font-size:12px; font-weight:600;">
            All (<?php echo count($sms_results); ?>)
        </button>
        <button onclick="filterSMSReport('sent',this)" class="sms-report-tab"
                style="padding:5px 14px; border-radius:14px; border:1px solid #dadce0; background:white; color:#616161; cursor:pointer; font-size:12px;">
            ✅ Sent (<?php echo $sms_summary['sent']; ?>)
        </button>
        <?php if ($sms_summary['failed'] > 0): ?>
        <button onclick="filterSMSReport('failed',this)" class="sms-report-tab"
                style="padding:5px 14px; border-radius:14px; border:1px solid #dadce0; background:white; color:#616161; cursor:pointer; font-size:12px;">
            ❌ Failed (<?php echo $sms_summary['failed']; ?>)
        </button>
        <?php endif; ?>
        <?php if ($sms_summary['no_phone'] > 0): ?>
        <button onclick="filterSMSReport('no_phone',this)" class="sms-report-tab"
                style="padding:5px 14px; border-radius:14px; border:1px solid #dadce0; background:white; color:#616161; cursor:pointer; font-size:12px;">
            📵 No Phone (<?php echo $sms_summary['no_phone']; ?>)
        </button>
        <?php endif; ?>
    </div>

    <!-- Status table -->
    <div style="overflow-x:auto;">
        <table style="width:100%; border-collapse:collapse; font-size:13px;">
            <thead>
                <tr style="background:#f5f5f5; border-bottom:2px solid #e0e0e0;">
                    <th style="padding:10px 14px; text-align:left; font-weight:600; color:#424242;">#</th>
                    <th style="padding:10px 14px; text-align:left; font-weight:600; color:#424242;">Student</th>
                    <th style="padding:10px 14px; text-align:left; font-weight:600; color:#424242;">Parent Phone</th>
                    <th style="padding:10px 14px; text-align:left; font-weight:600; color:#424242;">Parent Name</th>
                    <th style="padding:10px 14px; text-align:center; font-weight:600; color:#424242;">Status</th>
                    <th style="padding:10px 14px; text-align:left; font-weight:600; color:#424242;">Note</th>
                </tr>
            </thead>
            <tbody id="smsReportBody">
                <?php foreach ($sms_results as $i => $r): ?>
                <tr class="sms-report-row" data-status="<?php echo $r['status']; ?>"
                    style="border-bottom:1px solid #f0f0f0;">
                    <td style="padding:10px 14px; color:#9e9e9e;"><?php echo $i + 1; ?></td>
                    <td style="padding:10px 14px;">
                        <div style="font-weight:600; color:#212121;"><?php echo htmlspecialchars($r['name']); ?></div>
                        <div style="font-size:11px; color:#9e9e9e;"><?php echo htmlspecialchars($r['adm']); ?></div>
                    </td>
                    <td style="padding:10px 14px; font-family:monospace; font-size:13px;"><?php echo htmlspecialchars($r['phone']); ?></td>
                    <td style="padding:10px 14px; color:#616161;"><?php echo htmlspecialchars($r['parent']); ?></td>
                    <td style="padding:10px 14px; text-align:center;">
                        <?php if ($r['status'] === 'sent'): ?>
                            <span style="background:#e8f5e9; color:#2e7d32; padding:3px 12px; border-radius:12px; font-size:11px; font-weight:600;">✅ SENT</span>
                        <?php elseif ($r['status'] === 'failed'): ?>
                            <span style="background:#ffebee; color:#c62828; padding:3px 12px; border-radius:12px; font-size:11px; font-weight:600;">❌ FAILED</span>
                        <?php else: ?>
                            <span style="background:#fff3e0; color:#e65100; padding:3px 12px; border-radius:12px; font-size:11px; font-weight:600;">📵 NO PHONE</span>
                        <?php endif; ?>
                    </td>
                    <td style="padding:10px 14px; color:#757575; font-size:12px;"><?php echo htmlspecialchars($r['reason']); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
function filterSMSReport(status, btn) {
    document.querySelectorAll('.sms-report-tab').forEach(b => {
        b.style.background = 'white'; b.style.borderColor = '#dadce0'; b.style.color = '#616161';
    });
    btn.style.background = '#e3f2fd'; btn.style.borderColor = '#1976d2'; btn.style.color = '#1976d2';

    document.querySelectorAll('.sms-report-row').forEach(row => {
        row.style.display = (status === 'all' || row.dataset.status === status) ? '' : 'none';
    });
}
</script>

<?php endif; ?>

<div class="form-section">
    <h3 style="margin: 0 0 20px 0;">Send Exam Results via SMS</h3>
    
    <div class="form-group">
        <label>Select Exam *</label>
        <select id="examSelector" class="form-control" onchange="loadStudents()">
            <option value="">-- Select an exam --</option>
            <?php foreach ($exams as $exam): ?>
            <option value="<?php echo $exam['id']; ?>">
                <?php echo htmlspecialchars($exam['exam_name']); ?> 
                (<?php echo $exam['results_count']; ?> students)
            </option>
            <?php endforeach; ?>
        </select>
    </div>
    
    <div id="studentsContainer" style="display: none;">
        <div class="select-all-section">
            <input type="checkbox" id="selectAll" class="student-checkbox" onchange="toggleSelectAll()">
            <label for="selectAll" style="margin: 0; cursor: pointer;">Select All Students</label>
        </div>

        <!-- Search bar -->
        <div style="position:relative; margin: 10px 0 8px;">
            <span class="material-icons" style="position:absolute;left:10px;top:50%;transform:translateY(-50%);color:#9e9e9e;font-size:20px;pointer-events:none;">search</span>
            <input type="text" id="smsStudentSearch" placeholder="Search student name or admission no..."
                   oninput="filterSMSStudents(this.value)"
                   style="width:100%;padding:9px 70px 9px 38px;border:1px solid #dadce0;border-radius:6px;font-size:13px;box-sizing:border-box;outline:none;"
                   onfocus="this.style.borderColor='#1976d2';this.style.boxShadow='0 0 0 2px rgba(25,118,210,0.15)';"
                   onblur="this.style.borderColor='#dadce0';this.style.boxShadow='none';">
            <span id="smsSearchCount" style="position:absolute;right:10px;top:50%;transform:translateY(-50%);font-size:12px;color:#9e9e9e;"></span>
        </div>
        
        <div id="studentsList" class="students-list"></div>
        
        <div class="stats">
            <div class="stat-item">
                <div class="stat-value" id="totalStudents">0</div>
                <div class="stat-label">Total Students</div>
            </div>
            <div class="stat-item">
                <div class="stat-value" id="selectedCount">0</div>
                <div class="stat-label">Selected</div>
            </div>
            <div class="stat-item">
                <div class="stat-value" id="withPhone">0</div>
                <div class="stat-label">With Phone</div>
            </div>
            <div class="stat-item">
                <div class="stat-value" id="noPhone">0</div>
                <div class="stat-label">No Phone</div>
            </div>
        </div>
        
        <div style="margin-top: 24px; display: flex; gap: 12px;">
            <button onclick="previewSMS()" class="btn btn-primary">
                <span class="material-icons">visibility</span>
                Preview SMS
            </button>
            <button onclick="sendSMS()" class="btn btn-success" id="sendBtn">
                <span class="material-icons">send</span>
                Send SMS to Selected
            </button>
        </div>
    </div>
</div>

<div id="previewSection" class="form-section" style="display: none;">
    <h3 style="margin: 0 0 16px 0;">SMS Preview</h3>
    <div id="smsPreview" class="sms-preview"></div>
</div>

<script>
let studentsData = [];
let currentExam = null;
const schoolName = '<?php echo $school_name_for_js; ?>';

// Grade scale for JS-side grade calculation
const gradeScale = <?php
    $gs = $db->query("SELECT grade_code, min_percentage, max_percentage FROM grade_scale ORDER BY min_percentage DESC")->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode($gs);
?>;

function calcGradeFromScale(pct) {
    for (const s of gradeScale) {
        if (pct >= parseFloat(s.min_percentage) && pct <= parseFloat(s.max_percentage)) {
            return s.grade_code;
        }
    }
    return gradeScale.length > 0 ? gradeScale[gradeScale.length - 1].grade_code : 'BE2';
}

function loadStudents() {
    const examId = document.getElementById('examSelector').value;
    
    if (!examId) {
        document.getElementById('studentsContainer').style.display = 'none';
        document.getElementById('previewSection').style.display = 'none';
        return;
    }
    
    const container = document.getElementById('studentsList');
    container.innerHTML = '<div class="loading"><div class="spinner"></div><p style="margin-top: 16px;">Loading students...</p></div>';
    document.getElementById('studentsContainer').style.display = 'block';
    
    fetch('send_results_sms.php?ajax=get_students_with_results&exam_id=' + examId)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                studentsData = data.students;
                currentExam = data.exam;
                renderStudents();
                updateStats();
            } else {
                container.innerHTML = `
                    <div class="loading" style="color: #d32f2f;">
                        <span class="material-icons" style="font-size: 48px;">error</span>
                        <p>${data.error || 'Failed to load students'}</p>
                    </div>
                `;
            }
        })
        .catch(error => {
            console.error('Error:', error);
            container.innerHTML = `
                <div class="loading" style="color: #d32f2f;">
                    <span class="material-icons" style="font-size: 48px;">error</span>
                    <p>Connection error. Please try again.</p>
                </div>
            `;
        });
}

function renderStudents() {
    // Clear search when new data loads
    const searchInput = document.getElementById('smsStudentSearch');
    if (searchInput) searchInput.value = '';
    const searchCount = document.getElementById('smsSearchCount');
    if (searchCount) searchCount.textContent = '';

    const container = document.getElementById('studentsList');
    
    if (studentsData.length === 0) {
        container.innerHTML = `
            <div class="loading">
                <span class="material-icons" style="font-size: 48px;">school</span>
                <p>No students with results found</p>
            </div>
        `;
        return;
    }
    
    container.innerHTML = studentsData.map(student => {
        const hasPhone = student.parent_phone && student.parent_phone.trim() !== '';
        const positionClass = student.position <= 3 ? `position-${student.position}` : 'position-other';
        
        return `
            <div class="student-item">
                <input type="checkbox" 
                       class="student-checkbox student-select" 
                       data-student-id="${student.student_id}"
                       ${!hasPhone ? 'disabled' : ''}
                       onchange="updateStats()">
                <div class="student-info">
                    <div class="student-name">${student.full_name}</div>
                    <div class="student-details">
                        ${student.admission_number} • ${student.class_name} • 
                        ${student.subjects_count} subjects • 
                        ${student.total_marks} marks (${parseFloat(student.average_percentage).toFixed(1)}%)
                    </div>
                    ${hasPhone ? 
                        `<div class="student-phone">📱 ${student.parent_phone} (${student.parent_name || 'Parent'})</div>` :
                        `<div class="no-phone">⚠️ No parent phone number</div>`
                    }
                </div>
                <span class="position-badge ${positionClass}">
                    Position ${student.position}
                </span>
            </div>
        `;
    }).join('');
}

function toggleSelectAll() {
    const selectAll = document.getElementById('selectAll');
    const checkboxes = document.querySelectorAll('.student-select:not(:disabled)');
    
    checkboxes.forEach(cb => {
        cb.checked = selectAll.checked;
    });
    
    updateStats();
}

function updateStats() {
    const total = studentsData.length;
    const withPhone = studentsData.filter(s => s.parent_phone && s.parent_phone.trim() !== '').length;
    const noPhone = total - withPhone;
    const selected = document.querySelectorAll('.student-select:checked').length;
    
    document.getElementById('totalStudents').textContent = total;
    document.getElementById('selectedCount').textContent = selected;
    document.getElementById('withPhone').textContent = withPhone;
    document.getElementById('noPhone').textContent = noPhone;
    
    // Update select all checkbox state
    const selectAll = document.getElementById('selectAll');
    const enabledCheckboxes = document.querySelectorAll('.student-select:not(:disabled)');
    const checkedCheckboxes = document.querySelectorAll('.student-select:checked');
    
    if (enabledCheckboxes.length > 0) {
        selectAll.checked = enabledCheckboxes.length === checkedCheckboxes.length;
        selectAll.indeterminate = checkedCheckboxes.length > 0 && checkedCheckboxes.length < enabledCheckboxes.length;
    }
}

// ── Search / filter student rows in the SMS list ──────────────────────────────
function filterSMSStudents(query) {
    const q = query.trim().toLowerCase();
    const items = document.querySelectorAll('#studentsList .student-item');
    let visible = 0;

    items.forEach(item => {
        // Match against the text in the item (name + admission number)
        const text = item.textContent.toLowerCase();
        const match = !q || text.includes(q);
        item.style.display = match ? '' : 'none';
        if (match) visible++;
    });

    const countEl = document.getElementById('smsSearchCount');
    if (countEl) countEl.textContent = q ? visible + ' found' : '';
}

function previewSMS() {
    const selected = document.querySelectorAll('.student-select:checked');
    
    if (selected.length === 0) {
        alert('Please select at least one student');
        return;
    }
    
    const firstStudentId = selected[0].dataset.studentId;
    const student = studentsData.find(s => s.student_id == firstStudentId);
    
    if (!student) return;
    
    // Get total students from the data
    const totalStudents = studentsData.length;

    // Check if this student has any ABS subjects
    const hasAbs = student.subjects.some(s => s.grade === 'ABS' || s.remarks === 'ABS' || s.marks_obtained === null);

    // Calculate total possible marks — only for subjects actually sat
    let totalPossibleMarks  = 0;
    let totalSatMarks       = 0;
    student.subjects.forEach(subject => {
        const isAbs = subject.grade === 'ABS' || subject.remarks === 'ABS' || subject.marks_obtained === null;
        if (!isAbs) {
            totalPossibleMarks += parseInt(subject.total_marks);
            totalSatMarks      += parseFloat(subject.marks_obtained) || 0;
        }
    });

    let preview = `Dear Parent,\n\n`;
    preview += `Results for ${student.full_name} (Adm: ${student.admission_number})\n`;
    preview += `${currentExam.exam_name}\n\n`;

    // Position — ABS students are not ranked
    if (hasAbs) {
        preview += `Class Position: ABS (absent from one or more subjects — not ranked)\n`;
    } else {
        // Class Position = within the student's own stream/class
        if (student.stream_position && student.stream_total) {
            preview += `Class Position: ${student.stream_position} out of ${student.stream_total}\n`;
        }
        // Grade Position = across the entire grade (all streams combined)
        preview += `Grade Position: ${student.position} out of ${totalStudents}\n`;
    }

    // Total — show out of subjects sat only
    const totalMarksDisplay = totalSatMarks % 1 === 0 ? totalSatMarks : totalSatMarks.toFixed(1);
    preview += `Total: ${totalMarksDisplay} marks out of ${totalPossibleMarks}${hasAbs ? ' (subjects sat only)' : ''}\n`;
    const avgDisplay = totalPossibleMarks > 0 ? ((totalSatMarks / totalPossibleMarks) * 100).toFixed(1) : '0.0';
    preview += `Average: ${avgDisplay}%\n\n`;
    preview += `Subjects:\n`;

    student.subjects.forEach(subject => {
        const isAbs = subject.grade === 'ABS' || subject.remarks === 'ABS' || subject.marks_obtained === null;
        if (isAbs) {
            preview += `- ${subject.subject_name}: ABS (Absent)\n`;
        } else {
            const marksDisplay = parseFloat(subject.marks_obtained) % 1 === 0
                ? parseInt(subject.marks_obtained)
                : parseFloat(subject.marks_obtained);
            const totalDisplay = parseInt(subject.total_marks);
            // Recalculate grade from grouped percentage (marks/total*100)
            const pct = totalDisplay > 0 ? (parseFloat(subject.marks_obtained) / totalDisplay * 100) : 0;
            const grade = calcGradeFromScale(pct);
            preview += `- ${subject.subject_name}: ${marksDisplay} out of ${totalDisplay} (Grade ${grade})\n`;
        }
    });
    
    preview += `\nThank you from ${schoolName}.`;
    
    document.getElementById('smsPreview').textContent = preview;
    document.getElementById('previewSection').style.display = 'block';
    document.getElementById('previewSection').scrollIntoView({ behavior: 'smooth' });
}

function sendSMS() {
    const selected = document.querySelectorAll('.student-select:checked');
    
    if (selected.length === 0) {
        alert('Please select at least one student');
        return;
    }
    
    const examId = document.getElementById('examSelector').value;
    const studentIds = Array.from(selected).map(cb => cb.dataset.studentId);
    const totalStudents = studentsData.length;
    const sendToAll = (studentIds.length === totalStudents);
    
    if (!confirm(`Send SMS to ${selected.length} parent(s)?`)) {
        return;
    }
    
    const sendBtn = document.getElementById('sendBtn');
    sendBtn.disabled = true;
    sendBtn.innerHTML = '<span class="material-icons">hourglass_empty</span> Sending...';
    
    // Create form and submit
    const form = document.createElement('form');
    form.method = 'POST';
    form.style.display = 'none';
    
    const actionInput = document.createElement('input');
    actionInput.type = 'hidden';
    actionInput.name = 'action';
    actionInput.value = 'send_sms';
    form.appendChild(actionInput);
    
    const examIdInput = document.createElement('input');
    examIdInput.type = 'hidden';
    examIdInput.name = 'exam_id';
    examIdInput.value = examId;
    form.appendChild(examIdInput);

    // Always pass individual IDs (more reliable than send_to_all)
    studentIds.forEach(id => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'student_ids[]';
        input.value = id;
        form.appendChild(input);
    });
    
    document.body.appendChild(form);
    form.submit();
}
</script>

</body>
</html>

