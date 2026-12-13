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
$exam_id = isset($_GET['exam_id']) ? (int)$_GET['exam_id'] : 0;

if ($exam_id <= 0) {
    die("Invalid exam ID");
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
        die("Exam not found");
    }
} catch (Exception $e) {
    die("Error loading exam: " . $e->getMessage());
}

// Get all students for this exam
try {
    $students_query = "
        SELECT s.id, s.first_name, s.last_name, s.admission_number, s.photo,
               CONCAT(s.first_name, ' ', s.last_name) as full_name
        FROM students s 
        WHERE s.class_id = ? AND s.status = 'active'
        ORDER BY s.first_name, s.last_name
    ";
    $stmt = $db->prepare($students_query);
    $stmt->execute([$exam['class_id']]);
    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    die("Error loading students: " . $e->getMessage());
}

// Get grade scales
try {
    $stmt = $db->prepare("
        SELECT * FROM grade_scales 
        WHERE exam_id = ? OR (exam_id IS NULL AND is_default = 1)
        ORDER BY exam_id DESC, min_percentage DESC
    ");
    $stmt->execute([$exam_id]);
    $all_grades = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $grade_scales = [];
    $has_exam_specific = false;
    
    foreach ($all_grades as $grade) {
        if ($grade['exam_id'] == $exam_id) {
            $grade_scales[] = $grade;
            $has_exam_specific = true;
        }
    }
    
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

function getGradeFromPercentage($percentage, $grade_scales) {
    foreach ($grade_scales as $grade) {
        if ($percentage >= $grade['min_percentage'] && $percentage <= $grade['max_percentage']) {
            return $grade['grade_letter'];
        }
    }
    return 'E';
}

function generateRemark($percentage, $pass_percentage) {
    if ($percentage >= 80) return "Excellent work! Keep it up.";
    if ($percentage >= 70) return "Very good performance.";
    if ($percentage >= 60) return "Good work. Can do better.";
    if ($percentage >= $pass_percentage) return "Satisfactory. More effort needed.";
    return "Below average. Needs improvement.";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Print All Reports - <?php echo htmlspecialchars($exam['exam_name']); ?></title>
    <link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Arial', sans-serif;
            font-size: 12px;
            line-height: 1.4;
            background: white;
        }

        .transcript-page {
            width: 210mm;
            min-height: 297mm;
            margin: 0 auto 20mm auto;
            padding: 20mm;
            background: white;
            page-break-after: always;
            position: relative;
        }

        .transcript-page:last-child {
            page-break-after: avoid;
        }

        /* Header Section */
        .transcript-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 2px solid #000;
        }

        .school-logo {
            width: 80px;
            height: 80px;
        }

        .logo-placeholder {
            width: 80px;
            height: 80px;
            border: 2px solid #000;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #f8f9fa;
        }

        .logo-placeholder .material-icons {
            font-size: 32px;
            color: #666;
        }

        .school-info {
            text-align: center;
            flex: 1;
            margin: 0 20px;
        }

        .transcript-title {
            font-size: 18px;
            font-weight: bold;
            color: #000;
            margin-bottom: 5px;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        .school-name {
            font-size: 16px;
            font-weight: bold;
            color: #000;
            margin-bottom: 3px;
        }

        .school-contact {
            font-size: 12px;
            color: #666;
        }

        .student-photo {
            width: 80px;
            height: 100px;
            border: 2px solid #000;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #f8f9fa;
        }

        .student-photo img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .photo-placeholder {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 100%;
            height: 100%;
        }

        .photo-placeholder .material-icons {
            font-size: 32px;
            color: #666;
        }

        /* Student Details Section */
        .student-details-section {
            margin-bottom: 20px;
            text-align: center;
        }

        .student-id {
            font-size: 14px;
            font-weight: bold;
            color: #000;
            margin-bottom: 5px;
        }

        .class-term {
            font-size: 12px;
            color: #666;
        }

        /* Results Table */
        .results-section {
            margin-bottom: 20px;
        }

        .results-table {
            width: 100%;
            border-collapse: collapse;
            border: 2px solid #000;
            font-size: 11px;
        }

        .results-table th {
            background: #f0f0f0;
            border: 1px solid #000;
            padding: 8px 4px;
            text-align: center;
            font-weight: bold;
            font-size: 10px;
        }

        .results-table td {
            border: 1px solid #000;
            padding: 6px 4px;
            text-align: center;
            vertical-align: middle;
        }

        .subject-col { width: 25%; }
        .marks-col { width: 15%; }
        .percent-col { width: 15%; }
        .rank-col { width: 10%; }
        .comment-col { width: 20%; }
        .teacher-col { width: 15%; }

        .subject-cell {
            text-align: left !important;
            padding-left: 8px !important;
        }

        .subject-code {
            font-weight: bold;
            margin-right: 8px;
        }

        .subject-name {
            font-weight: normal;
        }

        .percent-cell {
            font-weight: bold;
        }

        .percentage {
            margin-right: 5px;
        }

        .grade {
            font-weight: bold;
            color: #000;
        }

        .comment-cell {
            text-align: left !important;
            padding-left: 6px !important;
            font-size: 10px;
        }

        .teacher-cell {
            font-size: 10px;
        }

        /* Term Summary */
        .term-summary {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin: 15px 0;
            padding: 10px;
            background: #f8f9fa;
            border: 1px solid #000;
            font-size: 12px;
        }

        .summary-left, .summary-center, .summary-right {
            flex: 1;
            text-align: center;
        }

        /* Comments Section */
        .comments-section {
            margin: 20px 0;
            border: 1px solid #000;
            padding: 15px;
        }

        .comments-row {
            display: flex;
            margin-bottom: 15px;
        }

        .class-teacher-comment {
            flex: 2;
            margin-right: 20px;
        }

        .signature-box {
            flex: 1;
            display: flex;
            align-items: flex-end;
        }

        .signature-line {
            width: 100%;
            height: 1px;
            border-bottom: 1px solid #000;
            margin-bottom: 5px;
        }

        .comment-title {
            font-weight: bold;
            font-size: 11px;
            margin-bottom: 5px;
            text-decoration: underline;
        }

        .comment-text {
            font-size: 10px;
            line-height: 1.3;
            min-height: 30px;
        }

        .headteacher-comment {
            margin-bottom: 15px;
        }

        .parent-signature {
            font-size: 11px;
            font-weight: bold;
        }

        /* Footer */
        .transcript-footer {
            position: absolute;
            bottom: 15mm;
            left: 20mm;
            right: 20mm;
            text-align: center;
            font-size: 10px;
            font-style: italic;
            color: #666;
            border-top: 1px solid #ccc;
            padding-top: 10px;
        }

        @media print {
            body {
                margin: 0;
                padding: 0;
            }
            
            .transcript-page {
                margin: 0;
                page-break-after: always;
            }
            
            .transcript-page:last-child {
                page-break-after: avoid;
            }
        }

        @page {
            size: A4;
            margin: 0;
        }
    </style>
</head>
<body>

<?php foreach ($students as $index => $student): ?>
    <?php
    // Get student's exam results
    try {
        $stmt = $db->prepare("
            SELECT ser.*, s.subject_name, es.total_marks as subject_total_marks, es.pass_percentage,
                   t.first_name as teacher_first_name, t.last_name as teacher_last_name,
                   CONCAT(t.first_name, ' ', t.last_name) as teacher_name
            FROM student_exam_results ser
            JOIN subjects s ON ser.subject_id = s.id
            JOIN exam_subjects es ON ser.exam_id = es.exam_id AND ser.subject_id = es.subject_id
            LEFT JOIN teacher_subject_assignments tsa ON s.id = tsa.subject_id AND tsa.class_id = ?
            LEFT JOIN teachers t ON tsa.teacher_id = t.id
            WHERE ser.exam_id = ? AND ser.student_id = ?
            ORDER BY s.subject_name
        ");
        $stmt->execute([$exam['class_id'], $exam_id, $student['id']]);
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Get student's position
        $stmt = $db->prepare("
            SELECT ep.position, ep.total_marks, ep.average_percentage,
                   COUNT(DISTINCT ep2.student_id) as total_students
            FROM exam_positions ep
            LEFT JOIN exam_positions ep2 ON ep.exam_id = ep2.exam_id
            WHERE ep.exam_id = ? AND ep.student_id = ?
            GROUP BY ep.id
        ");
        $stmt->execute([$exam_id, $student['id']]);
        $position_data = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // Get stream position (position within the same stream)
        $stream_position = 'N/A';
        $total_in_stream = 0;
        if (!empty($student['stream_name'])) {
            $stmt = $db->prepare("
                SELECT COUNT(*) as total
                FROM students s
                WHERE s.class_id = ? AND s.stream_name = ? AND s.status = 'active'
            ");
            $stmt->execute([$student['class_id'], $student['stream_name']]);
            $total_in_stream = $stmt->fetchColumn() ?: 0;
            
            if ($total_in_stream > 0) {
                $stmt = $db->prepare("
                    SELECT COUNT(*) + 1 as position
                    FROM exam_positions ep
                    JOIN students s ON ep.student_id = s.id
                    WHERE ep.exam_id = ?
                    AND s.class_id = ?
                    AND s.stream_name = ?
                    AND ep.total_marks > (
                        SELECT total_marks 
                        FROM exam_positions 
                        WHERE exam_id = ? AND student_id = ?
                    )
                ");
                $stmt->execute([$exam_id, $student['class_id'], $student['stream_name'], $exam_id, $student['id']]);
                $stream_position = $stmt->fetchColumn() ?: 1;
            }
        }
        
    } catch (Exception $e) {
        $results = [];
        $position_data = null;
    }
    ?>

    <div class="transcript-page">
        <!-- Header Section -->
        <div class="transcript-header">
            <div class="school-logo">
                <div class="logo-placeholder">
                    <span class="material-icons">school</span>
                </div>
            </div>
            
            <div class="school-info">
                <div class="transcript-title">STUDENT TRANSCRIPT</div>
                <div class="school-name">School Management System</div>
                <div class="school-contact">Tel: 0700000000</div>
            </div>
            
            <div class="student-photo">
                <?php if ($student['photo']): ?>
                    <img src="<?php echo htmlspecialchars($student['photo']); ?>" alt="Student Photo">
                <?php else: ?>
                    <div class="photo-placeholder">
                        <span class="material-icons">person</span>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Student Details -->
        <div class="student-details-section">
            <div class="student-id"><?php echo htmlspecialchars($student['admission_number']); ?> <?php echo htmlspecialchars($student['full_name']); ?></div>
            <div class="class-term">Grade <?php echo htmlspecialchars($exam['grade_level']); ?> <?php echo htmlspecialchars($exam['stream_name']); ?> Term <?php echo htmlspecialchars($exam['term']); ?> <?php echo htmlspecialchars($exam['academic_year']); ?></div>
        </div>
        
        <!-- Position Info -->
        <div style="display: flex; justify-content: center; gap: 40px; margin: 15px 0; padding: 12px; background: #f8f9fa; border-radius: 4px;">
            <?php if (!empty($student['stream_name']) && $stream_position !== 'N/A'): ?>
            <div style="text-align: center;">
                <span style="font-weight: 500; color: #5f6368; font-size: 11px;">Stream Position:</span>
                <span style="font-weight: 700; color: #202124; font-size: 13px; margin-left: 6px;"><?php echo $position_data['position']; ?>/<?php echo $position_data['total_students']; ?></span>
            </div>
            <?php endif; ?>
            <div style="text-align: center;">
                <span style="font-weight: 500; color: #5f6368; font-size: 11px;">Class Position:</span>
                <span style="font-weight: 700; color: #202124; font-size: 13px; margin-left: 6px;"><?php echo $stream_position !== 'N/A' ? $stream_position . '/' . $total_in_stream : $position_data['position'] . '/' . $position_data['total_students']; ?></span>
            </div>
        </div>

        <!-- Results Table -->
        <div class="results-section">
            <table class="results-table">
                <thead>
                    <tr>
                        <th class="subject-col">Subject</th>
                        <th class="marks-col">Marks</th>
                        <th class="percent-col">Percent</th>
                        <th class="rank-col">Rank</th>
                        <th class="comment-col">Comment</th>
                        <th class="teacher-col">Teacher</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $subject_counter = 101;
                    foreach ($results as $result): 
                    ?>
                    <tr>
                        <td class="subject-cell">
                            <span class="subject-code"><?php echo $subject_counter; ?></span>
                            <span class="subject-name"><?php echo htmlspecialchars($result['subject_name']); ?></span>
                        </td>
                        <td class="marks-cell"><?php echo number_format($result['marks_obtained'], 0); ?>/<?php echo number_format($result['subject_total_marks'], 0); ?></td>
                        <td class="percent-cell">
                            <span class="percentage"><?php echo number_format($result['percentage'], 0); ?>%</span>
                            <span class="grade"><?php echo htmlspecialchars($result['grade']); ?></span>
                        </td>
                        <td class="rank-cell">
                            <?php 
                            $position = $position_data['position'] ?? 1;
                            $total = $position_data['total_students'] ?? 1;
                            echo $position . ' / ' . $total;
                            ?>
                        </td>
                        <td class="comment-cell"><?php echo htmlspecialchars($result['remarks']); ?></td>
                        <td class="teacher-cell">
                            <?php 
                            $teacher_name = $result['teacher_name'] ?? 'Teacher';
                            $teacher_parts = explode(' ', $teacher_name);
                            $teacher_initials = '';
                            foreach ($teacher_parts as $part) {
                                $teacher_initials .= strtoupper(substr($part, 0, 1)) . '. ';
                            }
                            echo trim($teacher_initials);
                            ?>
                        </td>
                    </tr>
                    <?php 
                    $subject_counter += 100;
                    endforeach; 
                    ?>
                </tbody>
            </table>
        </div>

        <!-- Term Summary -->
        <div class="term-summary">
            <div class="summary-left">
                <strong>This Term:</strong>
            </div>
            <div class="summary-center">
                <strong>Total Marks: <?php echo number_format($position_data['total_marks'] ?? 0, 0); ?>/<?php echo count($results) * 100; ?></strong>
            </div>
            <div class="summary-right">
                <strong>Average Marks: <?php echo number_format($position_data['average_percentage'] ?? 0, 0); ?>% <?php 
                $avg = $position_data['average_percentage'] ?? 0;
                echo getGradeFromPercentage($avg, $grade_scales);
                ?></strong>
            </div>
        </div>

        <!-- Comments Section -->
        <div class="comments-section">
            <div class="class-teacher-comment" style="width: 100%; margin-bottom: 20px;">
                <div class="comment-title">Class Teacher's Comment</div>
                <div class="comment-text" style="min-height: 60px; border: 1px solid #e0e0e0; padding: 10px; border-radius: 4px; background: white;">
                    <?php 
                    $avg = $position_data['average_percentage'] ?? 0;
                    if ($avg >= 80) {
                        echo "Excellent performance! Keep up the outstanding work.";
                    } elseif ($avg >= 70) {
                        echo "Very good work! Continue with this effort.";
                    } elseif ($avg >= 60) {
                        echo "Good performance. You can do even better.";
                    } elseif ($avg >= 50) {
                        echo "Satisfactory work. More effort needed.";
                    } else {
                        echo "Below average. Needs improvement.";
                    }
                    ?>
                </div>
                
                <div style="display: flex; justify-content: space-between; align-items: flex-end; margin-top: 30px;">
                    <div style="text-align: center; flex: 1;">
                        <div style="border-top: 1px solid #000; width: 180px; margin: 0 auto 5px;"></div>
                        <div style="font-size: 11px; color: #5f6368;">Class Teacher's Signature</div>
                    </div>
                    
                    <div style="text-align: center; flex: 1;">
                        <div style="border-top: 1px solid #000; width: 180px; margin: 0 auto 5px;"></div>
                        <div style="font-size: 11px; color: #5f6368;">Date</div>
                    </div>
                    
                    <div style="text-align: center; flex: 1;">
                        <div style="width: 100px; height: 100px; border: 1px dashed #ccc; margin: 0 auto 5px; display: flex; align-items: center; justify-content: center; border-radius: 4px;">
                            <span style="font-size: 10px; color: #9e9e9e;">School Stamp</span>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="parent-signature" style="margin-top: 20px;">
                <strong>Parent's Signature:</strong> ................................................
            </div>
        </div>

        <!-- Footer -->
        <div class="transcript-footer">
            <div class="footer-text">Happiness lies in the joy of achievement and the thrill of creative effort - Franklin D. Roosevelt</div>
        </div>
    </div>

<?php endforeach; ?>

</body>
</html>