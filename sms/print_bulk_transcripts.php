<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

// Get parameters
$exam_id = $_GET['exam_id'] ?? '';
$print_type = $_GET['print_type'] ?? '';
$student_id = $_GET['student_id'] ?? '';
$stream = $_GET['stream'] ?? '';

if (empty($exam_id) || empty($print_type)) {
    die("Exam ID and print type are required");
}

// Get exam details
$stmt = $db->prepare("
    SELECT e.*, et.type_name, g.grade_name, t.term_name, t.term_number, ay.year_name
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
    die("Exam not found");
}

// Get students based on print type
$students = [];
if ($print_type === 'single') {
    if (empty($student_id)) {
        die("Student ID is required for single print");
    }
    $stmt = $db->prepare("
        SELECT s.*, c.class_name, c.grade_level, c.stream_name
        FROM students s
        LEFT JOIN classes c ON s.class_id = c.id
        WHERE s.id = ?
    ");
    $stmt->execute([$student_id]);
    $students = [$stmt->fetch(PDO::FETCH_ASSOC)];
} elseif ($print_type === 'grade') {
    $stmt = $db->prepare("
        SELECT s.*, c.class_name, c.grade_level, c.stream_name
        FROM students s
        LEFT JOIN classes c ON s.class_id = c.id
        WHERE c.grade_level = ?
        ORDER BY s.first_name, s.last_name
    ");
    $stmt->execute([$exam['grade_name']]);
    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
} elseif ($print_type === 'stream') {
    if (empty($stream)) {
        die("Stream is required for stream print");
    }
    $stmt = $db->prepare("
        SELECT s.*, c.class_name, c.grade_level, c.stream_name
        FROM students s
        LEFT JOIN classes c ON s.class_id = c.id
        WHERE c.grade_level = ? AND c.stream_name = ?
        ORDER BY s.first_name, s.last_name
    ");
    $stmt->execute([$exam['grade_name'], $stream]);
    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

if (empty($students)) {
    die("No students found");
}

// Get school settings
$stmt = $db->query("SELECT * FROM school_settings WHERE id = 1");
$school = $stmt->fetch(PDO::FETCH_ASSOC);

// Get grade scale
$stmt = $db->query("SELECT * FROM grade_scale ORDER BY display_order");
$grade_scale = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bulk Transcripts - <?php echo htmlspecialchars($exam['exam_name']); ?></title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: Arial, sans-serif;
            font-size: 10px;
            line-height: 1.4;
            color: #000;
            background: #fff;
            position: relative;
        }
        
        @media print {
            body { margin: 0; padding: 0; }
            .no-print { display: none !important; }
            .page-break { page-break-after: always; }
            .watermark { display: block; }
        }
        
        .transcript-container {
            max-width: 210mm;
            margin: 0 auto;
            padding: 8mm;
            position: relative;
        }
        
        .transcript-container::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-image: repeating-linear-gradient(
                45deg,
                transparent,
                transparent 200px,
                rgba(46, 125, 50, 0.02) 200px,
                rgba(46, 125, 50, 0.02) 400px
            );
            z-index: -1;
            pointer-events: none;
        }
        
        .watermark {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            z-index: -1;
            pointer-events: none;
            overflow: hidden;
        }
        
        .watermark-text {
            position: absolute;
            font-size: 60px;
            font-weight: 700;
            color: rgba(46, 125, 50, 0.04);
            transform: rotate(-45deg);
            white-space: nowrap;
            user-select: none;
        }
        
        .header {
            text-align: center;
            margin-bottom: 8px;
            border-bottom: 2px solid #2e7d32;
            padding-bottom: 6px;
            position: relative;
        }
        
        .serial-number {
            position: absolute;
            top: 0;
            right: 0;
            font-size: 10px;
            font-weight: normal;
            color: #666;
        }
        
        .school-logo {
            width: 70px;
            height: 70px;
            object-fit: contain;
            margin: 0 auto 6px auto;
            display: block;
        }
        
        .school-name {
            font-size: 18px;
            font-weight: 700;
            color: #2e7d32;
            text-transform: uppercase;
            letter-spacing: 1px;
            margin-bottom: 4px;
        }
        
        .document-title {
            font-size: 14px;
            font-weight: 600;
            color: #333;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .content-layout {
            display: block;
        }
        
        .student-section {
            margin-bottom: 5px;
        }
        
        .student-info-line {
            display: flex;
            gap: 20px;
            padding: 3px 0;
            border: none;
            background: transparent;
            font-size: 10px;
            margin-bottom: 3px;
        }
        
        .info-item {
            display: flex;
            gap: 5px;
        }
        
        .info-item-label {
            font-weight: normal;
            color: #333;
        }
        
        .info-item-value {
            color: #000;
            font-weight: normal;
        }
        
        .results-section {
            margin-top: 5px;
        }
        
        .exam-header {
            background: transparent;
            padding: 3px 6px;
            margin: 4px 0 2px 0;
            border-left: 3px solid #2e7d32;
            font-weight: normal;
            font-size: 10px;
        }
        
        .results-table {
            width: 100%;
            border-collapse: collapse;
            margin: 3px 0;
            font-size: 9px;
            border: 1px solid #333;
        }
        
        .results-table th {
            background: transparent;
            color: #000;
            padding: 4px 6px;
            text-align: left;
            font-weight: normal;
            font-size: 9px;
            border: 1px solid #333;
        }
        
        .results-table td {
            padding: 3px 6px;
            border: 1px solid #ccc;
        }
        
        .results-table tr:nth-child(even) {
            background: transparent;
        }
        
        .grade-badge {
            display: inline-block;
            padding: 2px 6px;
            border-radius: 3px;
            font-weight: normal;
            font-size: 8px;
        }
        
        .grade-EE1, .grade-EE2 { background: #c8e6c9; color: #1b5e20; }
        .grade-ME1, .grade-ME2 { background: #fff9c4; color: #f57f17; }
        .grade-AE1, .grade-AE2 { background: #ffe0b2; color: #e65100; }
        .grade-BE1, .grade-BE2 { background: #ffcdd2; color: #c62828; }
        
        .summary-table {
            width: 100%;
            border-collapse: collapse;
            margin: 3px 0;
            font-size: 8px;
            border: 1px solid #333;
        }
        
        .summary-table td {
            padding: 3px 5px;
            border: 1px solid #ccc;
            text-align: center;
        }
        
        .summary-label {
            color: #666;
            font-weight: normal;
            font-size: 8px;
        }
        
        .summary-value {
            font-size: 14px;
            font-weight: normal;
            color: #000;
        }
        
        .remarks-section {
            margin: 5px 0;
            padding: 5px;
            border: 1px solid #ccc;
        }
        
        .remarks-row {
            display: flex;
            gap: 8px;
            align-items: flex-start;
            font-size: 8px;
        }
        
        .remarks-box {
            flex: 2;
        }
        
        .remarks-label {
            font-weight: normal;
            margin-bottom: 2px;
        }
        
        .remarks-line {
            border-bottom: 1px dotted #333;
            min-height: 15px;
        }
        
        .signature-box {
            flex: 1;
            text-align: center;
        }
        
        .signature-label {
            font-weight: normal;
            margin-bottom: 2px;
        }
        
        .signature-line {
            border-bottom: 1px dotted #333;
            margin: 18px 0 1px 0;
        }
        
        .stamp-box {
            flex: 1;
            text-align: right;
        }
        
        .date-line {
            font-size: 8px;
            color: #333;
            margin-top: 8px;
        }
        
        .grade-scale {
            margin: 5px 0;
            padding: 5px;
            background: transparent;
            border-radius: 3px;
        }
        
        .grade-scale-title {
            font-weight: normal;
            margin-bottom: 4px;
            color: #2e7d32;
            font-size: 9px;
        }
        
        .performance-graph {
            margin: 5px 0;
            padding: 5px;
            background: transparent;
            border-radius: 3px;
            border: 1px solid #e0e0e0;
        }
        
        .graph-title {
            font-weight: normal;
            margin-bottom: 5px;
            color: #2e7d32;
            text-align: center;
            font-size: 9px;
        }
        
        /* Top margin leaves headroom so the value label above a 100% bar is never clipped */
        .graph-container {
            position: relative;
            margin: 18px 12px 2px 26px;
        }
        
        /* The y-axis (left) and x-axis (bottom) frame the plotting area */
        .plot-area {
            position: relative;
            height: 80px;
            border-left: 1px solid #333;
            border-bottom: 1px solid #333;
            background: white;
            background-image: 
                linear-gradient(to top, #f0f0f0 0, #f0f0f0 1px, transparent 1px),
                linear-gradient(to top, transparent 0, transparent 74%, #e6e6e6 75%, #e6e6e6 76%, transparent 76%);
            background-size: 100% 25%;
        }
        
        .y-axis {
            position: absolute;
            left: -26px;
            top: 0;
            height: 80px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            font-size: 6px;
            font-weight: 600;
            color: #333;
            text-align: right;
        }
        
        /* One flex column per exam so bars and their labels can never drift apart */
        .bars {
            display: flex;
            align-items: flex-end;
            justify-content: space-around;
            height: 100%;
            padding: 0 6px;
        }
        
        .bar-col {
            position: relative;
            flex: 1 1 0;
            height: 100%;
            display: flex;
            align-items: flex-end;
            justify-content: center;
        }
        
        .bar {
            position: relative;
            width: 22px;
            min-height: 2px;
            border-radius: 2px 2px 0 0;
            box-shadow: 0 1px 2px rgba(0,0,0,0.15);
            border: 1px solid rgba(0,0,0,0.08);
        }
        
        .bar-value {
            position: absolute;
            bottom: 100%;
            left: 50%;
            transform: translateX(-50%);
            margin-bottom: 2px;
            font-size: 6px;
            font-weight: 700;
            color: #333;
            white-space: nowrap;
        }
        
        .bar-labels {
            display: flex;
            justify-content: space-around;
            padding: 0 6px;
            margin-top: 3px;
        }
        
        .bar-label {
            flex: 1 1 0;
            text-align: center;
        }
        
        .footer {
            text-align: center;
            margin-top: 6px;
            padding-top: 5px;
            border-top: 2px solid #2e7d32;
        }
        
        .footer-text {
            font-size: 8px;
            color: #666;
        }
        
        .print-btn {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 10px 20px;
            background: #2e7d32;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.2);
            z-index: 1000;
        }
        
        .print-btn:hover {
            background: #1b5e20;
        }
    </style>
</head>
<body>
    <!-- Watermark Background -->
    <div class="watermark">
        <?php 
        $school_name = strtoupper(htmlspecialchars($school['school_name'] ?? 'SCHOOL'));
        for ($i = 0; $i < 20; $i++): 
            $top = ($i % 4) * 250 - 100;
            $left = floor($i / 4) * 400 - 200;
        ?>
        <div class="watermark-text" style="top: <?php echo $top; ?>px; left: <?php echo $left; ?>px;">
            <?php echo $school_name; ?>
        </div>
        <?php endfor; ?>
    </div>
    
    <button class="print-btn no-print" onclick="window.print()">🖨️ Print All</button>
    
    <?php 
    $student_count = count($students);
    foreach ($students as $student_index => $student): 
        
        // Get results ONLY for the selected exam
        $stmt = $db->prepare("
            SELECT 
                e.id as exam_id, e.exam_name, e.exam_date,
                t.term_name, ay.year_name, et.type_name as exam_type,
                COALESCE(s.parent_subject_id, s.id) as main_subject_id,
                MAX(COALESCE(ps.subject_name, s.subject_name)) as subject_name,
                MAX(COALESCE(ps.subject_code, s.subject_code)) as subject_code,
                SUM(ser.marks_obtained) as marks_obtained, 
                SUM(ser.total_marks) as total_marks, 
                ROUND(AVG(ser.percentage), 2) as percentage, 
                (array_agg(ser.grade ORDER BY CASE ser.grade WHEN 'EE' THEN 5 WHEN 'ME' THEN 4 WHEN 'AE' THEN 3 WHEN 'BE' THEN 2 ELSE 1 END DESC))[1] as grade, 
                GROUP_CONCAT(DISTINCT ser.remarks SEPARATOR '; ') as remarks
            FROM student_exam_results_new ser
            JOIN exams_new e ON ser.exam_id = e.id
            JOIN subjects s ON ser.subject_id = s.id
            LEFT JOIN subjects ps ON s.parent_subject_id = ps.id
            JOIN terms t ON e.term_id = t.id
            JOIN academic_years ay ON e.academic_year_id = ay.id
            JOIN exam_types et ON e.exam_type_id = et.id
            WHERE ser.student_id = ? AND e.id = ?
            GROUP BY e.id, t.id, ay.id, et.id, COALESCE(s.parent_subject_id, s.id)
            ORDER BY subject_name
        ");
        $stmt->execute([$student['id'], $exam_id]);
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Group results by exam
        $exams_data = [];
        foreach ($results as $result) {
            $result_exam_id = $result['exam_id'];
            if (!isset($exams_data[$result_exam_id])) {
                $exams_data[$result_exam_id] = [
                    'exam_name' => $result['exam_name'],
                    'exam_date' => $result['exam_date'],
                    'term_name' => $result['term_name'],
                    'year_name' => $result['year_name'],
                    'exam_type' => $result['exam_type'],
                    'subjects' => []
                ];
            }
            $exams_data[$result_exam_id]['subjects'][] = $result;
        }
        
        // Calculate totals and averages for each exam
        foreach ($exams_data as $result_exam_id => &$exam_data) {
            $total_marks = 0;
            $total_possible = 0;
            foreach ($exam_data['subjects'] as $subject) {
                $total_marks += $subject['marks_obtained'];
                $total_possible += $subject['total_marks'];
            }
            $exam_data['total_marks'] = $total_marks;
            $exam_data['total_possible'] = $total_possible;
            $exam_data['average'] = $total_possible > 0 ? round(($total_marks / $total_possible) * 100, 2) : 0;
            $exam_data['subject_count'] = count($exam_data['subjects']);
            
            // Get overall position
            $stmt = $db->prepare("
                SELECT position, 
                       (SELECT COUNT(*) FROM exam_positions_new WHERE exam_id = ?) as total_students
                FROM exam_positions_new 
                WHERE exam_id = ? AND student_id = ?
            ");
            $stmt->execute([$result_exam_id, $result_exam_id, $student['id']]);
            $position_data = $stmt->fetch(PDO::FETCH_ASSOC);
            $exam_data['position'] = $position_data['position'] ?? 'N/A';
            $exam_data['total_students'] = $position_data['total_students'] ?? 0;
            
            // Get stream position (position within the same stream)
            $exam_data['stream_position'] = 'N/A';
            $exam_data['total_in_stream'] = 0;
            if (!empty($student['stream_name'])) {
                // Get total students in stream for this exam
                $stmt = $db->prepare("
                    SELECT COUNT(*) as total
                    FROM exam_positions_new ep
                    JOIN students s ON ep.student_id = s.id
                    JOIN classes c ON s.class_id = c.id
                    WHERE ep.exam_id = ? AND c.stream_name = ?
                ");
                $stmt->execute([$result_exam_id, $student['stream_name']]);
                $exam_data['total_in_stream'] = $stmt->fetchColumn() ?: 0;
                
                if ($exam_data['total_in_stream'] > 0) {
                    $stmt = $db->prepare("
                        SELECT COUNT(*) + 1 as position
                        FROM exam_positions_new ep
                        JOIN students s ON ep.student_id = s.id
                        JOIN classes c ON s.class_id = c.id
                        WHERE ep.exam_id = ?
                        AND c.stream_name = ?
                        AND ep.total_marks > (
                            SELECT total_marks 
                            FROM exam_positions_new 
                            WHERE exam_id = ? AND student_id = ?
                        )
                    ");
                    $stmt->execute([$result_exam_id, $student['stream_name'], $result_exam_id, $student['id']]);
                    $exam_data['stream_position'] = $stmt->fetchColumn() ?: 1;
                }
            }
        }
        
        // Get historical exam data for performance graph (last 6 exams in chronological order)
        $stmt = $db->prepare("
            SELECT 
                e.id as exam_id, e.exam_name, e.exam_date,
                t.term_name, t.term_number, ay.year_name, et.type_name as exam_type,
                COALESCE(s.parent_subject_id, s.id) as main_subject_id,
                SUM(ser.marks_obtained) as marks_obtained, 
                SUM(ser.total_marks) as total_marks
            FROM student_exam_results_new ser
            JOIN exams_new e ON ser.exam_id = e.id
            JOIN subjects s ON ser.subject_id = s.id
            LEFT JOIN subjects ps ON s.parent_subject_id = ps.id
            JOIN terms t ON e.term_id = t.id
            JOIN academic_years ay ON e.academic_year_id = ay.id
            JOIN exam_types et ON e.exam_type_id = et.id
            WHERE ser.student_id = ?
            GROUP BY e.id, t.id, ay.id, et.id, COALESCE(s.parent_subject_id, s.id)
            ORDER BY e.exam_date ASC, t.term_number ASC
        ");
        $stmt->execute([$student['id']]);
        $all_results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Calculate averages for each exam for the graph
        $graph_data = [];
        foreach ($all_results as $result) {
            $result_exam_id = $result['exam_id'];
            if (!isset($graph_data[$result_exam_id])) {
                $graph_data[$result_exam_id] = [
                    'exam_name' => $result['exam_name'],
                    'exam_date' => $result['exam_date'],
                    'term_name' => $result['term_name'],
                    'term_number' => $result['term_number'],
                    'year_name' => $result['year_name'],
                    'exam_type' => $result['exam_type'],
                    'total_marks' => 0,
                    'total_possible' => 0
                ];
            }
            $graph_data[$result_exam_id]['total_marks'] += $result['marks_obtained'];
            $graph_data[$result_exam_id]['total_possible'] += $result['total_marks'];
        }
        
        // Calculate averages and get last 6 exams (most recent)
        $graph_exams = [];
        foreach ($graph_data as $result_exam_id => $data) {
            $data['average'] = $data['total_possible'] > 0 ? round(($data['total_marks'] / $data['total_possible']) * 100, 2) : 0;
            $graph_exams[] = $data;
        }
        // Take last 6 exams (most recent) and keep chronological order
        $graph_exams = array_slice($graph_exams, -6);
    ?>
    
    <div class="transcript-container">
        <!-- Header -->
        <div class="header">
            <div class="serial-number">
                <?php echo str_pad($student['id'], 6, '0', STR_PAD_LEFT); ?>
            </div>
            <?php if (!empty($school['school_logo']) && file_exists($school['school_logo'])): ?>
                <img src="<?php echo htmlspecialchars($school['school_logo']); ?>" alt="Logo" class="school-logo">
            <?php endif; ?>
            <div class="school-name"><?php echo strtoupper(htmlspecialchars($school['school_name'] ?? 'School Name')); ?></div>
            <div class="document-title">Academic Transcript</div>
        </div>
        
        <!-- Main Content Layout -->
        <div class="content-layout">
            <!-- Student Info -->
            <div class="student-section">
                <?php 
                $first_exam = !empty($exams_data) ? reset($exams_data) : null;
                ?>
                <div class="student-info-line">
                    <div class="info-item">
                        <span class="info-item-label">Name:</span>
                        <span class="info-item-value" style="font-weight: 700; text-transform: uppercase;"><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-item-label">Admission No:</span>
                        <span class="info-item-value" style="font-weight: 700; text-transform: uppercase;"><?php echo htmlspecialchars($student['admission_number']); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-item-label">Class:</span>
                        <span class="info-item-value"><?php echo htmlspecialchars($student['class_name'] ?? 'N/A'); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-item-label">Gender:</span>
                        <span class="info-item-value"><?php echo htmlspecialchars($student['gender']); ?></span>
                    </div>
                </div>
                
                <div class="student-info-line">
                    <div class="info-item">
                        <span class="info-item-label">Grade:</span>
                        <span class="info-item-value" style="font-weight: 700; text-transform: uppercase;"><?php echo htmlspecialchars($student['grade_level'] ?? 'N/A'); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-item-label">Academic Year:</span>
                        <span class="info-item-value" style="font-weight: 700; text-transform: uppercase;"><?php echo $first_exam ? htmlspecialchars($first_exam['year_name']) : 'N/A'; ?></span>
                    </div>
                    <?php if ($first_exam): ?>
                    <div class="info-item">
                        <span class="info-item-label">Average:</span>
                        <span class="info-item-value" style="font-weight: 700;"><?php echo number_format($first_exam['average'], 1); ?>%</span>
                    </div>
                    <?php if (!empty($student['stream_name']) && $first_exam['stream_position'] !== 'N/A'): ?>
                    <div class="info-item">
                        <span class="info-item-label">Stream Position:</span>
                        <span class="info-item-value" style="font-weight: 700;"><?php echo $first_exam['position']; ?>/<?php echo $first_exam['total_students']; ?></span>
                    </div>
                    <?php endif; ?>
                    <div class="info-item">
                        <span class="info-item-label">Class Position:</span>
                        <span class="info-item-value" style="font-weight: 700;"><?php echo $first_exam['stream_position'] !== 'N/A' ? $first_exam['stream_position'] . '/' . $first_exam['total_in_stream'] : $first_exam['position'] . '/' . $first_exam['total_students']; ?></span>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Results -->
            <div class="results-section">
        <?php if (empty($exams_data)): ?>
            <div style="text-align: center; padding: 30px; color: #999; font-size: 10px;">
                No exam results found for this student.
            </div>
        <?php else: ?>
            <?php foreach ($exams_data as $exam_id => $exam_item): ?>
                <div class="exam-header">
                    <?php echo htmlspecialchars($exam_item['exam_name']); ?> - <?php echo htmlspecialchars($exam_item['term_name']); ?> (<?php echo htmlspecialchars($exam_item['year_name']); ?>)
                </div>
                
                <table class="results-table">
                    <thead>
                        <tr>
                            <th>Subject</th>
                            <th style="width: 60px; text-align: center;">Marks</th>
                            <th style="width: 50px; text-align: center;">%</th>
                            <th style="width: 50px; text-align: center;">Grade</th>
                            <th>Remarks</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($exam_item['subjects'] as $subject): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($subject['subject_name']); ?></td>
                            <td style="text-align: center;"><?php echo round($subject['marks_obtained']); ?>/<?php echo round($subject['total_marks']); ?></td>
                            <td style="text-align: center;"><?php echo number_format($subject['percentage'], 1); ?>%</td>
                            <td style="text-align: center;">
                                <span class="grade-badge grade-<?php echo htmlspecialchars($subject['grade']); ?>">
                                    <?php echo htmlspecialchars($subject['grade']); ?>
                                </span>
                            </td>
                            <td><?php echo htmlspecialchars($subject['remarks']); ?></td>
                        </tr>
                        <?php endforeach; ?>
                        <tr style="background: #f0f0f0; font-weight: 600;">
                            <td style="text-align: right;">TOTAL:</td>
                            <td style="text-align: center;"><?php echo round($exam_item['total_marks']); ?>/<?php echo round($exam_item['total_possible']); ?></td>
                            <td style="text-align: center;"><?php echo number_format($exam_item['average'], 1); ?>%</td>
                            <td colspan="2"></td>
                        </tr>
                    </tbody>
                </table>
                
                <table class="summary-table">
                    <tr>
                        <td>
                            <div class="summary-label">Total</div>
                            <div class="summary-value"><?php echo round($exam_item['total_marks']); ?>/<?php echo round($exam_item['total_possible']); ?></div>
                        </td>
                        <td>
                            <div class="summary-label">Avg</div>
                            <div class="summary-value"><?php echo number_format($exam_item['average'], 1); ?>%</div>
                        </td>
                        <td>
                            <div class="summary-label">Subjects</div>
                            <div class="summary-value"><?php echo $exam_item['subject_count']; ?></div>
                        </td>
                        <?php if (!empty($student['stream_name']) && $exam_item['stream_position'] !== 'N/A'): ?>
                        <td>
                            <div class="summary-label">Stream Position</div>
                            <div class="summary-value"><?php echo $exam_item['position']; ?>/<?php echo $exam_item['total_students']; ?></div>
                        </td>
                        <?php endif; ?>
                        <td>
                            <div class="summary-label">Class Position</div>
                            <div class="summary-value"><?php echo $exam_item['stream_position'] !== 'N/A' ? $exam_item['stream_position'] . '/' . $exam_item['total_in_stream'] : $exam_item['position'] . '/' . $exam_item['total_students']; ?></div>
                        </td>
                    </tr>
                </table>
                
            <?php endforeach; ?>
            </div>
        </div>
            
            <!-- Performance Graph -->
            <?php if (count($graph_exams) >= 1): ?>
            <div style="page-break-before: avoid;">
                <div class="performance-graph">
                    <div class="graph-title">Performance Trend Across Exams</div>
                    <div class="graph-container">
                        <div class="plot-area">
                            <div class="y-axis">
                                <div>100%</div>
                                <div>75%</div>
                                <div>50%</div>
                                <div>25%</div>
                                <div>0%</div>
                            </div>
                            <div class="bars">
                                <?php 
                                $colors = ['#4285f4', '#ea4335', '#34a853', '#fbbc04', '#9c27b0', '#00bcd4', '#ff9800'];
                                $color_index = 0;
                                foreach ($graph_exams as $exam_item): 
                                ?>
                                <div class="bar-col">
                                    <div class="bar" style="height: <?php echo min(100, max(0, (float)$exam_item['average'])); ?>%; background: <?php echo $colors[$color_index % count($colors)]; ?>;">
                                        <div class="bar-value"><?php echo number_format($exam_item['average'], 1); ?>%</div>
                                    </div>
                                </div>
                                <?php 
                                $color_index++;
                                endforeach; 
                                ?>
                            </div>
                        </div>
                        <div class="bar-labels">
                            <?php foreach ($graph_exams as $exam_item): ?>
                            <div class="bar-label">
                                <div style="font-weight: 600; font-size: 6px;"><?php echo htmlspecialchars($exam_item['exam_type']); ?></div>
                                <div style="font-size: 6px; color: #666;"><?php echo htmlspecialchars($exam_item['term_name']); ?></div>
                                <div style="font-size: 5px; color: #999;"><?php echo date('M Y', strtotime($exam_item['exam_date'])); ?></div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>
            
            <!-- Grade Scale Legend -->
            <div class="grade-scale">
                <div class="grade-scale-title">CBC Grade Scale</div>
                <table class="results-table" style="margin-top: 4px;">
                    <thead>
                        <tr>
                            <th>Performance Level</th>
                            <th style="text-align: center;">Grade</th>
                            <th style="text-align: center;">Marks (%)</th>
                            <th style="text-align: center;">Points</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $performance_levels = [
                            'Exceeding Expectations' => [],
                            'Meeting Expectations' => [],
                            'Approaching Expectations' => [],
                            'Below Expectations' => []
                        ];
                        
                        foreach ($grade_scale as $scale) {
                            $level = $scale['grade_name'];
                            if (!isset($performance_levels[$level])) {
                                $performance_levels[$level] = [];
                            }
                            $performance_levels[$level][] = $scale;
                        }
                        
                        foreach ($performance_levels as $level => $grades):
                            if (empty($grades)) continue;
                            $rowspan = count($grades);
                            $first = true;
                            foreach ($grades as $scale):
                        ?>
                        <tr>
                            <?php if ($first): ?>
                            <td rowspan="<?php echo $rowspan; ?>" style="font-weight: 600; vertical-align: middle;">
                                <?php echo strtoupper(htmlspecialchars($level)); ?>
                            </td>
                            <?php $first = false; endif; ?>
                            <td style="text-align: center; font-weight: 600;">
                                <?php echo htmlspecialchars($scale['grade_code']); ?>
                            </td>
                            <td style="text-align: center;">
                                <?php echo number_format($scale['min_percentage'], 0); ?> - <?php echo number_format($scale['max_percentage'], 0); ?>
                            </td>
                            <td style="text-align: center; font-weight: 600;">
                                <?php echo htmlspecialchars($scale['grade_point'] ?? '-'); ?>
                            </td>
                        </tr>
                        <?php 
                            endforeach;
                        endforeach; 
                        ?>
                    </tbody>
                </table>
            </div>
            
            <!-- Teacher Remarks and Signatures -->
            <div class="remarks-section">
                <div class="remarks-row" style="display: flex; align-items: center; gap: 12px;">
                    <div class="remarks-box" style="flex: 2.5;">
                        <span style="font-weight: 500; font-size: 10px;">Comments:</span>
                        <span style="border-bottom: 1px dotted #333; display: inline-block; width: calc(100% - 80px); margin-left: 5px;"></span>
                    </div>
                    
                    <div class="signature-box" style="flex: 1.2;">
                        <span style="font-weight: 500; font-size: 10px;">Signature:</span>
                        <span style="border-bottom: 1px dotted #333; display: inline-block; width: calc(100% - 70px); margin-left: 5px;"></span>
                    </div>
                    
                    <div class="signature-box" style="flex: 1;">
                        <span style="font-weight: 500; font-size: 10px;">Date:</span>
                        <span style="border-bottom: 1px dotted #333; display: inline-block; width: calc(100% - 40px); margin-left: 5px;"></span>
                    </div>
                    
                    <div class="stamp-box" style="flex: 0.6; text-align: center;">
                        <div style="width: 50px; height: 50px; border: 1px dashed #999; margin: 0 auto; display: flex; align-items: center; justify-content: center; border-radius: 4px;">
                            <span style="font-size: 7px; color: #9e9e9e;">Stamp</span>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
        
        <!-- Footer -->
        <div class="footer">
            <div class="footer-text">
                <p><?php echo htmlspecialchars($school['school_name'] ?? 'School'); ?></p>
            </div>
        </div>
    </div>
    
    <?php 
    // Add page break between students (except for last student)
    if ($student_index < $student_count - 1): 
    ?>
    <div class="page-break"></div>
    <?php endif; ?>
    
    <?php endforeach; ?>
    
</body>
</html>
