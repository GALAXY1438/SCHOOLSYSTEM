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
            
            // Get students with results and their parent information.
            // Positions are derived from student_exam_results_new instead of the
            // stored exam_positions_new table (which is regenerated from results),
            // so a damaged positions table can't break this list.
            $stmt = $db->prepare("
                WITH pos AS (
                    SELECT student_id,
                           SUM(CASE WHEN remarks = 'ABS' OR marks_obtained IS NULL THEN 0 ELSE marks_obtained END) AS total_marks,
                           AVG(CASE WHEN remarks = 'ABS' OR marks_obtained IS NULL THEN NULL ELSE percentage END) AS average_percentage,
                           COUNT(*) AS subjects_count,
                           SUM(CASE WHEN remarks = 'ABS' OR marks_obtained IS NULL THEN 1 ELSE 0 END) AS abs_count
                    FROM student_exam_results_new
                    WHERE exam_id = ?
                    GROUP BY student_id
                ),
                ranked AS (
                    SELECT *,
                           ROW_NUMBER() OVER (
                               PARTITION BY (abs_count > 0)
                               ORDER BY total_marks DESC, average_percentage DESC NULLS LAST
                           ) AS rn
                    FROM pos
                ),
                final_pos AS (
                    SELECT student_id,
                           CASE WHEN abs_count > 0 THEN 0 ELSE rn END AS position,
                           COALESCE(total_marks, 0) AS total_marks,
                           COALESCE(average_percentage, 0) AS average_percentage,
                           subjects_count
                    FROM ranked
                )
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
                JOIN final_pos ep ON s.id = ep.student_id
                LEFT JOIN student_parents sp ON s.id = sp.student_id AND sp.is_primary = 1
                LEFT JOIN parents p ON sp.parent_id = p.id
                LEFT JOIN users u ON p.user_id = u.id
                WHERE c.grade_level = ? AND s.status = 'active'
                ORDER BY ep.position, ep.total_marks DESC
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
                    GROUP BY 1, 2, 3
                    ORDER BY 2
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
            error_log('send_results_sms get_students_with_results: ' . $e->getMessage());
            echo json_encode(['error' => 'Could not load the student list right now. Please try again in a moment.']);
            exit;
        }
    }
}

// Send the SMS for a SINGLE student (JSON response). The parent page calls this
// once per selected student so it can show live sent / failed progress.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'send_sms_one') {
    header('Content-Type: application/json');

    $exam_id    = (int)($_POST['exam_id'] ?? 0);
    $student_id = (int)($_POST['student_id'] ?? 0);
    $reset      = isset($_POST['reset']) && $_POST['reset'] === '1';

    // Start of a new run: clear any results left over from the previous run.
    if ($reset) {
        $_SESSION['sms_send_results'] = [];
        $_SESSION['sms_send_summary'] = null;
        unset($_SESSION['sms_rank_cache_' . $exam_id]);
    }
    if (!isset($_SESSION['sms_send_results']) || !is_array($_SESSION['sms_send_results'])) {
        $_SESSION['sms_send_results'] = [];
    }

    try {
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
            echo json_encode(['success' => false, 'error' => 'Exam not found']);
            exit;
        }

        // Rankings are computed once per run and cached in the session so the
        // per-message request stays fast.
        $cache_key = 'sms_rank_cache_' . $exam_id;
        if (empty($_SESSION[$cache_key])) {
            $_SESSION[$cache_key] = computeExamRankings($db, $exam_id, $exam['grade_name']);
        }

        $result = sendExamSMSForStudent($db, $exam, $_SESSION[$cache_key], $student_id, (int)($_SESSION['user_id'] ?? 0));

        // Persist the rows so a page reload still shows the full report.
        foreach ($result['rows'] as $row) {
            $_SESSION['sms_send_results'][] = $row;
        }

        $totals = ['sent' => 0, 'failed' => 0, 'no_phone' => 0];
        foreach ($_SESSION['sms_send_results'] as $row) {
            if (isset($totals[$row['status']])) {
                $totals[$row['status']]++;
            }
        }
        $_SESSION['sms_send_summary'] = [
            'sent'     => $totals['sent'],
            'failed'   => $totals['failed'],
            'no_phone' => $totals['no_phone'],
            'exam'     => $exam['exam_name'],
            'time'     => date('d M Y H:i'),
        ];

        echo json_encode([
            'success' => true,
            'student' => $result['name'],
            'adm'     => $result['adm'],
            'status'  => $result['status'],
            'rows'    => $result['rows'],
            'totals'  => $totals,
        ]);
    } catch (Throwable $e) {
        error_log('send_sms_one: ' . $e->getMessage());
        echo json_encode(['success' => false, 'error' => 'Could not send this message. Please try again.']);
    }
    exit;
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
    GROUP BY e.id, et.id, g.id, t.id, ay.id
    HAVING COUNT(DISTINCT ser.student_id) > 0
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
    
    // Get total number of students in this exam (derived from results)
    $stmt = $db->prepare("
        SELECT COUNT(*) FROM (
            SELECT 1 FROM student_exam_results_new WHERE exam_id = ? GROUP BY student_id
        ) t
    ");
    $stmt->execute([$exam['id']]);
    $total_students = (int)$stmt->fetchColumn();
    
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
        // Build the gateway from the configured provider (own vs system)
        require_once __DIR__ . '/includes/sms_wrapper.php';

        // Format phone number
        $formatted_phone = BlessedTextsSMS::formatPhoneNumber($phone);

        // Send via the configured provider, honouring the school's credits in system mode
        $result = sendSingleSMSWithBalance($db, $_SESSION['user_id'] ?? null, $formatted_phone, $message);

        if (!empty($result['success'])) {
            return true;
        }

        error_log("SMS Error: " . ($result['error'] ?? 'Unknown error'));
        return false;
        
    } catch (Exception $e) {
        error_log("SMS Exception: " . $e->getMessage());
        return false;
    }
}

/**
 * Build the grade-wide and stream-wide rank map for one exam.
 * Derived from student_exam_results_new (not exam_positions_new).
 */
function computeExamRankings($db, $exam_id, $grade_name) {
    $rankings = [];
    $stmt = $db->prepare("
        WITH pos AS (
            SELECT student_id,
                   SUM(CASE WHEN remarks = 'ABS' OR marks_obtained IS NULL THEN 0 ELSE marks_obtained END) AS total_marks,
                   AVG(CASE WHEN remarks = 'ABS' OR marks_obtained IS NULL THEN NULL ELSE percentage END) AS average_percentage,
                   COUNT(*) AS subjects_count,
                   SUM(CASE WHEN remarks = 'ABS' OR marks_obtained IS NULL THEN 1 ELSE 0 END) AS abs_count
            FROM student_exam_results_new
            WHERE exam_id = ?
            GROUP BY student_id
        ),
        ranked AS (
            SELECT *,
                   ROW_NUMBER() OVER (
                       PARTITION BY (abs_count > 0)
                       ORDER BY total_marks DESC, average_percentage DESC NULLS LAST
                   ) AS rn
            FROM pos
        )
        SELECT s.id AS student_id, c.class_name,
               CASE WHEN ranked.abs_count > 0 THEN 0 ELSE ranked.rn END AS position,
               COALESCE(ranked.total_marks, 0) AS total_marks,
               COALESCE(ranked.average_percentage, 0) AS average_percentage,
               ranked.subjects_count
        FROM students s
        JOIN classes c ON s.class_id = c.id
        JOIN ranked ON s.id = ranked.student_id
        WHERE c.grade_level = ? AND s.status = 'active'
    ");
    $stmt->execute([$exam_id, $grade_name]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $rankings[(int)$r['student_id']] = $r;
    }

    // Stream rank within each class
    $by_class = [];
    foreach ($rankings as $sid => $r) {
        $by_class[$r['class_name']][] = $sid;
    }
    foreach ($by_class as $ids) {
        usort($ids, fn($a, $b) => (float)$rankings[$b]['total_marks'] <=> (float)$rankings[$a]['total_marks']);
        foreach ($ids as $i => $sid) {
            $rankings[$sid]['stream_position'] = $i + 1;
            $rankings[$sid]['stream_total']    = count($ids);
        }
    }
    return $rankings;
}

/**
 * Send the result SMS for one student and return the report rows.
 * Returns: ['name'=>, 'adm'=>, 'status'=>'sent'|'failed'|'no_phone', 'rows'=>[...]]
 */
function sendExamSMSForStudent($db, $exam, $rankings, $student_id, $user_id) {
    $student_id = (int)$student_id;

    try {
        $stmt = $db->prepare("
            SELECT
                s.id,
                s.first_name, s.last_name,
                CONCAT(s.first_name, ' ', s.last_name) as full_name,
                s.admission_number,
                c.class_name,
                COALESCE(p.phone, u.phone) as parent_phone,
                u.full_name as parent_name,
                p.emergency_contact
            FROM students s
            JOIN classes c ON s.class_id = c.id
            LEFT JOIN student_parents sp ON s.id = sp.student_id AND sp.is_primary = 1
            LEFT JOIN parents p ON sp.parent_id = p.id
            LEFT JOIN users u ON p.user_id = u.id
            WHERE s.id = ?
        ");
        $stmt->execute([$student_id]);
        $student = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$student) {
            return smsStudentFailedRow('Student ID: ' . $student_id, 'Student record not found');
        }

        // Rank data derived from results
        $rank = $rankings[$student_id] ?? [];
        $student['position']           = $rank['position'] ?? 0;
        $student['total_marks']        = $rank['total_marks'] ?? 0;
        $student['average_percentage'] = $rank['average_percentage'] ?? 0;
        $student['subjects_count']     = $rank['subjects_count'] ?? 0;
        $student['stream_position']    = $rank['stream_position'] ?? null;
        $student['stream_total']       = $rank['stream_total'] ?? null;

        $name = $student['full_name'];
        $adm  = $student['admission_number'];

        // No parent phone number
        if (empty($student['parent_phone'])) {
            return [
                'name'   => $name,
                'adm'    => $adm,
                'status' => 'no_phone',
                'rows'   => [[
                    'name' => $name, 'adm' => $adm, 'phone' => '—',
                    'parent' => $student['parent_name'] ?? '—', 'status' => 'no_phone',
                    'reason' => 'No parent phone number registered',
                ]],
            ];
        }

        // Subject results (sub-components grouped under the core subject)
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
            GROUP BY 1, 2, 3
            ORDER BY 2
        ");
        $stmt->execute([$exam['id'], $student_id]);
        $subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($subjects as &$row) {
            if ($row['is_abs']) { $row['grade'] = 'ABS'; $row['remarks'] = 'ABS'; $row['marks_obtained'] = null; }
        }
        unset($row);

        $sms_message = buildSMSMessage($exam, $student, $subjects);
        $rows        = [];
        $any_failed  = false;

        // Primary parent number
        $primary_phone = $student['parent_phone'];
        if (sendSMS($primary_phone, $sms_message)) {
            $rows[] = [
                'name' => $name, 'adm' => $adm, 'phone' => $primary_phone,
                'parent' => $student['parent_name'] ?? '—', 'status' => 'sent', 'reason' => '',
            ];
            logExamSMS($db, $exam['id'], $student_id, $primary_phone, $sms_message, $user_id);
        } else {
            $any_failed = true;
            $rows[] = [
                'name' => $name, 'adm' => $adm, 'phone' => $primary_phone,
                'parent' => $student['parent_name'] ?? '—', 'status' => 'failed',
                'reason' => 'SMS gateway error — check API credentials / balance',
            ];
        }

        // Emergency contact (only when it differs from the parent number)
        $emergency = trim($student['emergency_contact'] ?? '');
        if ($emergency !== '' && $emergency !== $primary_phone) {
            if (sendSMS($emergency, $sms_message)) {
                $rows[] = [
                    'name' => $name, 'adm' => $adm, 'phone' => $emergency,
                    'parent' => 'Emergency Contact', 'status' => 'sent', 'reason' => '',
                ];
                logExamSMS($db, $exam['id'], $student_id, $emergency, $sms_message, $user_id);
            } else {
                $any_failed = true;
                $rows[] = [
                    'name' => $name, 'adm' => $adm, 'phone' => $emergency,
                    'parent' => 'Emergency Contact', 'status' => 'failed',
                    'reason' => 'SMS gateway error on emergency contact',
                ];
            }
        }

        return [
            'name'   => $name,
            'adm'    => $adm,
            'status' => $any_failed ? 'failed' : 'sent',
            'rows'   => $rows,
        ];

    } catch (Throwable $e) {
        error_log('sendExamSMSForStudent: ' . $e->getMessage());
        return smsStudentFailedRow('Student ID: ' . $student_id, 'Error: ' . $e->getMessage());
    }
}

/**
 * Build a single failed report row for a student that could not be processed.
 */
function smsStudentFailedRow($name, $reason) {
    return [
        'name'   => $name,
        'adm'    => '—',
        'status' => 'failed',
        'rows'   => [[
            'name' => $name, 'adm' => '—', 'phone' => '—',
            'parent' => '—', 'status' => 'failed', 'reason' => $reason,
        ]],
    ];
}

/**
 * Record a sent SMS in sms_logs (best effort — never blocks the send).
 */
function logExamSMS($db, $exam_id, $student_id, $phone, $message, $user_id) {
    try {
        $db->prepare("
            INSERT INTO sms_logs
                (recipient_type, recipients_count, recipient_id, phone_number, message,
                 message_type, status, sent_at, created_at)
            VALUES ('parent', 1, ?, ?, ?, 'exam_report', 'sent', NOW(), NOW())
        ")->execute([$student_id, $phone, $message]);
    } catch (Exception $e) {}
}
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Send SMS to Parents</title>
    <link href="assets/css/icons.css?v=3" rel="stylesheet">
    <style>
        :root {
            color-scheme: light;
        }
        [data-theme="dark"] {
            color-scheme: dark;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Roboto', sans-serif;
        }

        body {
            padding: 16px;
        }

        .alert {
            padding: 12px 16px;
            border-radius: 8px;
            margin-bottom: 16px;
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 13px;
        }

        .form-section {
            background: var(--mono-surface);
            border: 1px solid var(--mono-border);
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 16px;
        }

        .form-group {
            margin-bottom: 18px;
        }

        .form-group label {
            display: block;
            font-weight: 500;
            font-size: 13px;
            margin-bottom: 8px;
        }

        .form-control {
            width: 100%;
            padding: 9px 12px;
            border: 1px solid var(--mono-border);
            border-radius: 6px;
            font-size: 13px;
        }

        .students-list {
            max-height: 480px;
            overflow-y: auto;
            border: 1px solid var(--mono-border);
            border-radius: 8px;
            padding: 4px 14px;
        }

        .student-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 4px;
            border-bottom: 1px solid var(--mono-border);
        }

        .student-item:hover {
            background: var(--mono-hover);
        }

        .student-item:last-child {
            border-bottom: none;
        }

        .student-checkbox {
            width: 16px;
            height: 16px;
            cursor: pointer;
            accent-color: var(--mono-solid);
            flex: 0 0 auto;
        }

        .student-info {
            flex: 1;
            min-width: 0;
        }

        .student-name {
            font-weight: 500;
            font-size: 13px;
            color: var(--mono-text);
        }

        .student-details {
            font-size: 12px;
            color: var(--mono-muted);
            margin-top: 3px;
        }

        .student-phone {
            font-size: 12px;
            color: var(--mono-text-2);
            margin-top: 3px;
        }

        .no-phone {
            color: var(--mono-text);
            font-size: 12px;
            margin-top: 3px;
            font-weight: 500;
        }

        .position-badge {
            padding: 3px 10px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 600;
            white-space: nowrap;
            flex: 0 0 auto;
            border: 1px solid var(--mono-border);
        }

        .position-1 { background: var(--mono-solid); color: var(--mono-on-solid); border-color: var(--mono-solid); }
        .position-2 { background: var(--mono-text-2); color: var(--mono-surface); border-color: var(--mono-text-2); }
        .position-3 { background: var(--mono-muted); color: var(--mono-surface); border-color: var(--mono-muted); }
        .position-other { background: var(--mono-surface-2); color: var(--mono-muted); }

        .sms-preview {
            background: var(--mono-surface-2);
            border: 1px solid var(--mono-border);
            border-radius: 8px;
            padding: 16px;
            font-family: monospace;
            font-size: 13px;
            white-space: pre-wrap;
            max-height: 300px;
            overflow-y: auto;
            color: var(--mono-text);
        }

        .select-all-section {
            background: var(--mono-surface-2);
            border: 1px solid var(--mono-border);
            padding: 10px 12px;
            border-radius: 8px;
            margin-bottom: 12px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .select-all-section label { font-size: 13px; }

        .stats {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 14px;
        }

        .stat-item {
            flex: 1 1 0;
            min-width: 96px;
            text-align: center;
            border: 1px solid var(--mono-border);
            border-radius: 8px;
            padding: 10px 6px;
            background: var(--mono-surface-2);
        }

        .stat-value { font-size: 20px; font-weight: 600; }
        .stat-label { font-size: 11px; margin-top: 3px; }

        .loading {
            text-align: center;
            padding: 36px 16px;
            color: var(--mono-muted);
            font-size: 13px;
        }

        /* Parent page owns the theme toggle; hide the duplicate inside the embedded panel */
        .mono-theme-toggle { display: none !important; }

        .sms-report-tab {
            padding: 5px 14px;
            border-radius: 999px;
            border: 1px solid var(--mono-border);
            background: var(--mono-surface);
            color: var(--mono-text-2);
            cursor: pointer;
            font-size: 12px;
            font-weight: 500;
        }
        .sms-report-tab.active {
            background: var(--mono-solid);
            border-color: var(--mono-solid);
            color: var(--mono-on-solid);
        }
        [data-theme="dark"] .sms-report th,
        [data-theme="dark"] .sms-report td,
        [data-theme="dark"] .sms-report td div {
            color: var(--mono-text-2) !important;
        }

        /* Theme-neutral action button for preview (send stays solid) */
        .sms-ghost-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            height: 30px;
            padding: 0 12px;
            border-radius: 6px;
            border: 1px solid var(--mono-border-strong);
            background: transparent;
            color: var(--mono-text);
            font-size: 12px;
            font-weight: 500;
            cursor: pointer;
            font-family: 'Roboto', sans-serif;
        }
        .sms-ghost-btn:hover { background: var(--mono-hover); }
        .sms-ghost-btn .mi { font-size: 16px; }
        .btn:disabled { opacity: 0.45; cursor: not-allowed; }

        /* ── Live send progress panel ─────────────────────────────── */
        .live-panel {
            background: var(--mono-surface);
            border: 1px solid var(--mono-border);
            border-radius: 10px;
            padding: 16px;
            margin-bottom: 16px;
        }
        .live-head { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 12px; }
        .live-head .mi { font-size: 20px; }
        .live-head strong { font-size: 15px; }
        .live-sub { font-size: 12px; color: var(--mono-muted); }
        .live-stop {
            margin-left: auto; padding: 6px 14px; border-radius: 6px;
            border: 1px solid var(--mono-border-strong); background: transparent;
            color: var(--mono-text); font-size: 12px; font-weight: 500;
            cursor: pointer; font-family: 'Roboto', sans-serif;
        }
        .live-stop:hover { background: var(--mono-hover); }
        .live-progress { display: flex; align-items: center; gap: 12px; margin-bottom: 14px; }
        .live-bar {
            flex: 1; height: 8px; border-radius: 999px;
            background: var(--mono-surface-2); border: 1px solid var(--mono-border); overflow: hidden;
        }
        .live-bar > i { display: block; height: 100%; width: 0; background: var(--mono-solid); transition: width .25s ease; }
        .live-bar-label { font-size: 12px; color: var(--mono-text-2); white-space: nowrap; font-variant-numeric: tabular-nums; }
        .live-counters { display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; margin-bottom: 14px; }
        .live-counter {
            border: 1px solid var(--mono-border); border-radius: 8px;
            padding: 10px 6px; text-align: center; background: var(--mono-surface-2);
        }
        .live-counter .n { font-size: 22px; font-weight: 700; font-variant-numeric: tabular-nums; }
        .live-counter .l { font-size: 11px; color: var(--mono-muted); margin-top: 2px; }
        .live-counter.ok .n { color: #1b7f37; }
        .live-counter.err .n { color: #b3261e; }
        .live-counter.warn .n { color: #8a6d00; }
        .live-log {
            max-height: 220px; overflow-y: auto;
            border: 1px solid var(--mono-border); border-radius: 8px;
            padding: 8px 10px; background: var(--mono-surface-2); font-size: 12px;
        }
        .live-line { display: flex; align-items: baseline; gap: 8px; padding: 3px 0; border-bottom: 1px dashed var(--mono-border); }
        .live-line:last-child { border-bottom: none; }
        .live-line .live-ico { flex: 0 0 auto; font-weight: 700; }
        .live-line.ok .live-ico { color: #1b7f37; }
        .live-line.err .live-ico { color: #b3261e; }
        .live-line.warn .live-ico { color: #8a6d00; }
        .live-line .live-who { font-weight: 600; white-space: nowrap; }
        .live-line .live-det { color: var(--mono-muted); overflow: hidden; text-overflow: ellipsis; }
        .live-final {
            display: flex; align-items: center; gap: 14px; flex-wrap: wrap;
            padding: 12px 14px; border-radius: 8px; border: 1px solid var(--mono-border);
            border-left: 3px solid var(--mono-border-strong); margin-bottom: 12px; font-size: 13px;
        }
        .live-final strong { font-size: 14px; }
        .live-final.ok { border-left-color: #1b7f37; }
        .live-final.warn { border-left-color: #b3261e; }
        .live-table-wrap { overflow-x: auto; border: 1px solid var(--mono-border); border-radius: 8px; }
        .live-table { width: 100%; border-collapse: collapse; font-size: 12.5px; }
        .live-table th, .live-table td { padding: 8px 12px; text-align: left; border-bottom: 1px solid var(--mono-border); }
        .live-table th { font-size: 10px; text-transform: uppercase; letter-spacing: .05em; color: var(--mono-muted); background: var(--mono-surface-2); font-weight: 600; }
        .live-table tr:last-child td { border-bottom: none; }
        .live-name { font-weight: 600; }
        .live-adm { font-size: 11px; color: var(--mono-muted); }
        .live-note { color: var(--mono-muted); }
        .live-table td.mono { font-family: monospace; }
        .live-badge { padding: 3px 10px; border-radius: 12px; font-size: 11px; font-weight: 600; border: 1px solid var(--mono-border); white-space: nowrap; }
        .live-badge.ok { color: #1b7f37; }
        .live-badge.err { color: #b3261e; }
        .live-badge.warn { color: #8a6d00; }
        [data-theme="dark"] .live-counter.ok .n,
        [data-theme="dark"] .live-line.ok .live-ico,
        [data-theme="dark"] .live-badge.ok { color: #6ec97e; }
        [data-theme="dark"] .live-counter.err .n,
        [data-theme="dark"] .live-line.err .live-ico,
        [data-theme="dark"] .live-badge.err { color: #ff8f86; }
        [data-theme="dark"] .live-counter.warn .n,
        [data-theme="dark"] .live-line.warn .live-ico,
        [data-theme="dark"] .live-badge.warn { color: #e0c26a; }
        [data-theme="dark"] .live-final.ok { border-left-color: #6ec97e; }
        [data-theme="dark"] .live-final.warn { border-left-color: #ff8f86; }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        .spinner {
            display: inline-block;
            width: 32px;
            height: 32px;
            border: 3px solid var(--mono-border);
            border-top: 3px solid var(--mono-text);
            border-radius: 50%;
            animation: spin 0.9s linear infinite;
        }

        @media (max-width: 600px) {
            body { padding: 10px; }
            .form-section { padding: 14px; }
            .student-item { flex-wrap: wrap; }
            .student-info { flex-basis: 100%; order: 2; }
            .position-badge { order: 1; margin-left: auto; }
            .student-checkbox { order: 0; }
        }
    </style>
</head>
<body>

<?php if ($message): ?>
<div class="alert alert-<?php echo $message_type; ?>">
    <span class="mi mi-<?php echo $message_type == 'success' ? 'check_circle' : ($message_type == 'warning' ? 'warning' : 'error'); ?>"></span>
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
<div class="sms-report" style="background:white; border-radius:8px; box-shadow:0 2px 6px rgba(0,0,0,0.1); margin-bottom:24px; overflow:hidden;">

    <!-- Summary bar -->
    <div style="padding:16px 20px; border-bottom:1px solid #e0e0e0; display:flex; align-items:center; gap:16px; flex-wrap:wrap;">
        <span class="mi mi-sms" style="color:#1976d2;"></span>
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
        <button onclick="filterSMSReport('all',this)" class="sms-report-tab active">
            All (<?php echo count($sms_results); ?>)
        </button>
        <button onclick="filterSMSReport('sent',this)" class="sms-report-tab">
            ✅ Sent (<?php echo $sms_summary['sent']; ?>)
        </button>
        <?php if ($sms_summary['failed'] > 0): ?>
        <button onclick="filterSMSReport('failed',this)" class="sms-report-tab">
            ❌ Failed (<?php echo $sms_summary['failed']; ?>)
        </button>
        <?php endif; ?>
        <?php if ($sms_summary['no_phone'] > 0): ?>
        <button onclick="filterSMSReport('no_phone',this)" class="sms-report-tab">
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
    document.querySelectorAll('.sms-report-tab').forEach(b => b.classList.remove('active'));
    btn.classList.add('active');

    document.querySelectorAll('.sms-report-row').forEach(row => {
        row.style.display = (status === 'all' || row.dataset.status === status) ? '' : 'none';
    });
}
</script>

<?php endif; ?>

<!-- Live SMS send progress -->
<div id="liveSendPanel" class="live-panel" style="display:none;">
    <div class="live-head">
        <span class="mi mi-sms"></span>
        <strong id="liveTitle">Sending SMS…</strong>
        <span id="liveExam" class="live-sub"></span>
        <button type="button" id="liveStopBtn" class="live-stop" onclick="stopLiveSend()">Stop</button>
    </div>
    <div class="live-progress">
        <div class="live-bar"><i id="liveBarFill"></i></div>
        <span id="liveBarLabel" class="live-bar-label">0 / 0</span>
    </div>
    <div class="live-counters">
        <div class="live-counter ok"><div class="n" id="liveSent">0</div><div class="l">Sent</div></div>
        <div class="live-counter err"><div class="n" id="liveFailed">0</div><div class="l">Failed</div></div>
        <div class="live-counter warn"><div class="n" id="liveNoPhone">0</div><div class="l">No Phone</div></div>
        <div class="live-counter"><div class="n" id="liveRemaining">0</div><div class="l">Remaining</div></div>
    </div>
    <div id="liveLog" class="live-log" style="display:none;"></div>
    <div id="liveReport" style="display:none; margin-top:12px;"></div>
</div>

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
            <span class="mi mi-search" style="position:absolute;left:10px;top:50%;transform:translateY(-50%);color:#9e9e9e;font-size:20px;pointer-events:none;"></span>
            <input type="text" id="smsStudentSearch" placeholder="Search student name or admission no..."
                   oninput="filterSMSStudents(this.value)"
                   style="width:100%;padding:9px 70px 9px 38px;border-radius:6px;font-size:13px;box-sizing:border-box;">
            <span id="smsSearchCount" style="position:absolute;right:10px;top:50%;transform:translateY(-50%);font-size:12px;color:var(--mono-muted);"></span>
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
            <button onclick="previewSMS()" class="sms-ghost-btn">
                <span class="mi mi-visibility"></span>
                Preview SMS
            </button>
            <button onclick="sendSMS()" class="btn btn-success" id="sendBtn">
                <span class="mi mi-send"></span>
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
                        <span class="mi mi-error" style="font-size: 48px;"></span>
                        <p>${data.error || 'Failed to load students'}</p>
                    </div>
                `;
            }
        })
        .catch(error => {
            console.error('Error:', error);
            container.innerHTML = `
                <div class="loading" style="color: #d32f2f;">
                    <span class="mi mi-error" style="font-size: 48px;"></span>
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
                <span class="mi mi-school" style="font-size: 48px;"></span>
                <p>No students with results found</p>
            </div>
        `;
        return;
    }
    
    container.innerHTML = studentsData.map(student => {
        const hasPhone = student.parent_phone && student.parent_phone.trim() !== '';
        const pos = parseInt(student.position, 10) || 0;
        const positionClass = pos >= 1 && pos <= 3 ? `position-${pos}` : 'position-other';
        const positionLabel = pos >= 1 ? `Position ${pos}` : 'Not ranked';
        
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
                    ${positionLabel}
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

// ── Live SMS sending with real-time sent / failed progress ───────────────────
let liveAbort   = false;
let liveRows    = [];
let liveTotals  = { sent: 0, failed: 0, no_phone: 0 };

function escapeHtml(value) {
    return String(value == null ? '' : value)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
}

function updateLiveProgress(done, total) {
    document.getElementById('liveSent').textContent      = liveTotals.sent;
    document.getElementById('liveFailed').textContent    = liveTotals.failed;
    document.getElementById('liveNoPhone').textContent   = liveTotals.no_phone;
    document.getElementById('liveRemaining').textContent = Math.max(0, total - done);

    const pct = total > 0 ? Math.round((done / total) * 100) : 0;
    document.getElementById('liveBarFill').style.width = pct + '%';
    document.getElementById('liveBarLabel').textContent = done + ' / ' + total + ' (' + pct + '%)';
}

function appendLiveLog(name, status, rows) {
    const log = document.getElementById('liveLog');
    log.style.display = 'block';

    let detail = '';
    if (rows && rows.length) {
        detail = rows.map(r => (r.phone || '—') + (r.reason ? ' — ' + r.reason : '')).join('  |  ');
    }

    const cls  = status === 'sent' ? 'ok' : (status === 'failed' ? 'err' : 'warn');
    const icon = status === 'sent' ? '✓' : (status === 'failed' ? '✕' : '⚠');

    const line = document.createElement('div');
    line.className = 'live-line ' + cls;
    line.innerHTML =
        '<span class="live-ico">' + icon + '</span>' +
        '<span class="live-who">' + escapeHtml(name) + '</span>' +
        '<span class="live-det">' + escapeHtml(detail) + '</span>';
    log.appendChild(line);
    log.scrollTop = log.scrollHeight;
}

function stopLiveSend() {
    liveAbort = true;
    document.getElementById('liveStopBtn').disabled = true;
}

function renderFinalReport(stopped) {
    const processed = liveTotals.sent + liveTotals.failed + liveTotals.no_phone;

    const badge = (status) => {
        if (status === 'sent')   return '<span class="live-badge ok">SENT</span>';
        if (status === 'failed') return '<span class="live-badge err">FAILED</span>';
        return '<span class="live-badge warn">NO PHONE</span>';
    };

    let html = '<div class="live-final ' + (liveTotals.failed > 0 ? 'warn' : 'ok') + '">' +
        '<strong>' + (stopped ? 'Sending stopped' : 'Sending complete') + '</strong>' +
        '<span>Sent: ' + liveTotals.sent + '</span>' +
        '<span>Failed: ' + liveTotals.failed + '</span>' +
        '<span>No Phone: ' + liveTotals.no_phone + '</span>' +
        '<span>Processed: ' + processed + '</span>' +
        '</div>';

    html += '<div class="live-table-wrap"><table class="live-table"><thead><tr>' +
        '<th>#</th><th>Student</th><th>Parent Phone</th><th>Parent</th><th>Status</th><th>Note</th>' +
        '</tr></thead><tbody>';

    liveRows.forEach((r, i) => {
        html += '<tr>' +
            '<td>' + (i + 1) + '</td>' +
            '<td><div class="live-name">' + escapeHtml(r.name) + '</div>' +
                '<div class="live-adm">' + escapeHtml(r.adm) + '</div></td>' +
            '<td class="mono">' + escapeHtml(r.phone) + '</td>' +
            '<td>' + escapeHtml(r.parent) + '</td>' +
            '<td>' + badge(r.status) + '</td>' +
            '<td class="live-note">' + escapeHtml(r.reason || '') + '</td>' +
            '</tr>';
    });

    html += '</tbody></table></div>';

    const report = document.getElementById('liveReport');
    report.innerHTML = html;
    report.style.display = 'block';
}

async function sendStudentSMS(examId, studentId, reset) {
    const body = new URLSearchParams();
    body.append('action', 'send_sms_one');
    body.append('exam_id', examId);
    body.append('student_id', studentId);
    if (reset) body.append('reset', '1');

    const resp = await fetch('send_results_sms.php', { method: 'POST', body: body });
    return await resp.json();
}

async function sendSMS() {
    const selected = document.querySelectorAll('.student-select:checked');

    if (selected.length === 0) {
        alert('Please select at least one student');
        return;
    }

    const examId     = document.getElementById('examSelector').value;
    const studentIds = Array.from(selected).map(cb => cb.dataset.studentId);
    const total      = studentIds.length;

    if (!confirm(`Send SMS to ${total} parent(s)?`)) {
        return;
    }

    // Reset live state
    liveAbort  = false;
    liveRows   = [];
    liveTotals = { sent: 0, failed: 0, no_phone: 0 };
    let resetPending = true;   // clear the server-side report on the first call

    const sendBtn = document.getElementById('sendBtn');
    sendBtn.disabled = true;
    sendBtn.innerHTML = '<span class="mi mi-hourglass_empty"></span> Sending...';

    const panel = document.getElementById('liveSendPanel');
    panel.style.display = 'block';
    document.getElementById('liveTitle').textContent = 'Sending SMS…';
    document.getElementById('liveExam').textContent  = currentExam ? currentExam.exam_name : '';
    const logEl = document.getElementById('liveLog');
    logEl.innerHTML = '';
    logEl.style.display = 'none';
    const reportEl = document.getElementById('liveReport');
    reportEl.innerHTML = '';
    reportEl.style.display = 'none';

    const stopBtn = document.getElementById('liveStopBtn');
    stopBtn.disabled = false;
    stopBtn.style.display = '';

    updateLiveProgress(0, total);
    panel.scrollIntoView({ behavior: 'smooth', block: 'start' });

    for (let i = 0; i < total; i++) {
        if (liveAbort) break;

        let res = null;
        try {
            res = await sendStudentSMS(examId, studentIds[i], resetPending);
            if (res && res.success) resetPending = false;
        } catch (e) {
            res = null;
        }

        if (res && res.success) {
            if (res.status === 'sent')        liveTotals.sent++;
            else if (res.status === 'failed') liveTotals.failed++;
            else                              liveTotals.no_phone++;

            (res.rows || []).forEach(r => liveRows.push(r));
            appendLiveLog(res.student || 'Student', res.status, res.rows);
        } else {
            const reason = (res && res.error) ? res.error : 'Connection error';
            liveTotals.failed++;
            liveRows.push({ name: 'Student ID: ' + studentIds[i], adm: '—', phone: '—', parent: '—', status: 'failed', reason: reason });
            appendLiveLog('Student ID: ' + studentIds[i], 'failed', [{ phone: '—', reason: reason }]);
        }

        updateLiveProgress(i + 1, total);
    }

    const stopped = liveAbort;
    document.getElementById('liveTitle').textContent = stopped ? 'Sending stopped' : 'Sending complete';
    stopBtn.style.display = 'none';
    sendBtn.disabled = false;
    sendBtn.innerHTML = '<span class="mi mi-send"></span> Send SMS to Selected';
    renderFinalReport(stopped);
}
</script>

</body>
</html>

