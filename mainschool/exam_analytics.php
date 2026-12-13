<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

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

// Get overall statistics
$stats = [];

// Grade performance
$grade_performance = $db->query("
    SELECT 
        g.grade_name,
        COUNT(DISTINCT ser.student_id) as student_count,
        AVG(ser.percentage) as avg_percentage,
        AVG(ser.marks_obtained) as avg_marks
    FROM student_exam_results_new ser
    JOIN exams_new e ON ser.exam_id = e.id
    JOIN cbc_grades g ON e.grade_id = g.id
    GROUP BY g.grade_name
    ORDER BY g.grade_number
")->fetchAll(PDO::FETCH_ASSOC);

// Stream performance (by class)
$stream_performance = $db->query("
    SELECT 
        c.class_name,
        g.grade_name,
        COUNT(DISTINCT s.id) as student_count,
        AVG(ep.average_percentage) as avg_percentage
    FROM classes c
    JOIN cbc_grades g ON c.grade_level = g.grade_name
    LEFT JOIN students s ON s.class_id = c.id AND s.status = 'active'
    LEFT JOIN exam_positions_new ep ON ep.student_id = s.id
    GROUP BY c.id
    HAVING student_count > 0
    ORDER BY g.grade_number, c.class_name
")->fetchAll(PDO::FETCH_ASSOC);

// Subject performance
$subject_performance = $db->query("
    SELECT 
        s.subject_name,
        COUNT(DISTINCT ser.student_id) as student_count,
        AVG(ser.percentage) as avg_percentage,
        AVG(ser.marks_obtained) as avg_marks,
        MAX(ser.marks_obtained) as highest_mark,
        MIN(ser.marks_obtained) as lowest_mark
    FROM student_exam_results_new ser
    JOIN subjects s ON ser.subject_id = s.id
    GROUP BY s.id
    ORDER BY avg_percentage DESC
")->fetchAll(PDO::FETCH_ASSOC);

// Exam type comparison (Opener vs Mid Term vs End Term)
$exam_type_comparison = $db->query("
    SELECT 
        et.type_name,
        g.grade_name,
        AVG(ser.percentage) as avg_percentage,
        COUNT(DISTINCT ser.student_id) as student_count
    FROM student_exam_results_new ser
    JOIN exams_new e ON ser.exam_id = e.id
    JOIN exam_types et ON e.exam_type_id = et.id
    JOIN cbc_grades g ON e.grade_id = g.id
    GROUP BY et.id, g.id
    ORDER BY g.grade_number, et.sort_order
")->fetchAll(PDO::FETCH_ASSOC);

// Top performing students per subject
$top_students_per_subject = $db->query("
    SELECT 
        s.subject_name,
        st.first_name,
        st.last_name,
        st.admission_number,
        MAX(ser.marks_obtained) as highest_mark,
        MAX(ser.percentage) as percentage
    FROM student_exam_results_new ser
    JOIN subjects s ON ser.subject_id = s.id
    JOIN students st ON ser.student_id = st.id
    GROUP BY s.id
    ORDER BY s.subject_name
")->fetchAll(PDO::FETCH_ASSOC);

// Grade distribution
$grade_distribution = $db->query("
    SELECT 
        grade,
        COUNT(*) as count
    FROM student_exam_results_new
    GROUP BY grade
    ORDER BY grade DESC
")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Exam Analytics</title>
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
        
        .analytics-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .stat-card {
            background: white;
            border-radius: 8px;
            padding: 20px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        
        .stat-card h3 {
            font-size: 14px;
            color: #5f6368;
            margin-bottom: 12px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .stat-value {
            font-size: 32px;
            font-weight: 700;
            color: #1976d2;
            margin-bottom: 8px;
        }
        
        .stat-label {
            font-size: 13px;
            color: #9aa0a6;
        }
        
        .section {
            background: white;
            border-radius: 8px;
            padding: 24px;
            margin-bottom: 20px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        
        .section h2 {
            font-size: 20px;
            color: #202124;
            margin-bottom: 20px;
            padding-bottom: 12px;
            border-bottom: 2px solid #e0e0e0;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
        }
        
        th {
            background: #f8f9fa;
            padding: 12px;
            text-align: left;
            font-weight: 600;
            color: #202124;
            border-bottom: 2px solid #e0e0e0;
        }
        
        td {
            padding: 12px;
            border-bottom: 1px solid #e0e0e0;
        }
        
        tr:hover {
            background: #f8f9fa;
        }
        
        .progress-bar {
            height: 8px;
            background: #e0e0e0;
            border-radius: 4px;
            overflow: hidden;
            margin-top: 4px;
        }
        
        .progress-fill {
            height: 100%;
            background: #1976d2;
            transition: width 0.3s;
        }
        
        .grade-badge {
            padding: 4px 12px;
            border-radius: 12px;
            font-weight: 600;
            font-size: 12px;
            display: inline-block;
        }
        
        .grade-7 { background: #1b5e20; color: #ffffff; }
        .grade-6 { background: #2e7d32; color: #ffffff; }
        .grade-5 { background: #388e3c; color: #ffffff; }
        .grade-4 { background: #fbc02d; color: #000000; }
        .grade-3 { background: #f57c00; color: #ffffff; }
        .grade-2 { background: #e64a19; color: #ffffff; }
        .grade-1 { background: #d32f2f; color: #ffffff; }
        
        .chart-container {
            margin: 20px 0;
        }
        
        .bar-chart {
            display: flex;
            align-items: flex-end;
            height: 200px;
            gap: 12px;
            padding: 20px 0;
        }
        
        .bar {
            flex: 1;
            background: #1976d2;
            border-radius: 4px 4px 0 0;
            position: relative;
            min-height: 20px;
            display: flex;
            flex-direction: column;
            justify-content: flex-end;
            align-items: center;
        }
        
        .bar-label {
            position: absolute;
            bottom: -25px;
            font-size: 11px;
            color: #5f6368;
            text-align: center;
            width: 100%;
        }
        
        .bar-value {
            position: absolute;
            top: -25px;
            font-size: 12px;
            font-weight: 600;
            color: #202124;
        }
    </style>
</head>
<body>

<div class="analytics-grid">
    <div class="stat-card">
        <h3>Total Exams</h3>
        <div class="stat-value"><?php echo count($exams); ?></div>
        <div class="stat-label">With results entered</div>
    </div>
    
    <div class="stat-card">
        <h3>Total Students</h3>
        <div class="stat-value">
            <?php 
            $total_students = $db->query("SELECT COUNT(DISTINCT student_id) FROM student_exam_results_new")->fetchColumn();
            echo $total_students;
            ?>
        </div>
        <div class="stat-label">With exam results</div>
    </div>
    
    <div class="stat-card">
        <h3>Average Performance</h3>
        <div class="stat-value">
            <?php 
            $avg_perf = $db->query("SELECT AVG(percentage) FROM student_exam_results_new")->fetchColumn();
            echo number_format($avg_perf, 1) . '%';
            ?>
        </div>
        <div class="stat-label">Across all exams</div>
    </div>
    
    <div class="stat-card">
        <h3>Most Common Grade</h3>
        <div class="stat-value">
            <?php 
            $most_common = $db->query("SELECT grade, COUNT(*) as cnt FROM student_exam_results_new GROUP BY grade ORDER BY cnt DESC LIMIT 1")->fetch();
            echo $most_common ? $most_common['grade'] : '-';
            ?>
        </div>
        <div class="stat-label">CBC grading scale</div>
    </div>
</div>

<!-- Grade Performance -->
<div class="section">
    <h2>Performance by Grade</h2>
    <table>
        <thead>
            <tr>
                <th>Grade</th>
                <th>Students</th>
                <th>Average Marks</th>
                <th>Average %</th>
                <th>Performance</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($grade_performance as $gp): ?>
            <tr>
                <td><strong><?php echo $gp['grade_name']; ?></strong></td>
                <td><?php echo $gp['student_count']; ?></td>
                <td><?php echo number_format($gp['avg_marks'], 1); ?></td>
                <td><?php echo number_format($gp['avg_percentage'], 1); ?>%</td>
                <td>
                    <div class="progress-bar">
                        <div class="progress-fill" style="width: <?php echo $gp['avg_percentage']; ?>%;"></div>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<!-- Stream Performance -->
<div class="section">
    <h2>Performance by Stream/Class</h2>
    <table>
        <thead>
            <tr>
                <th>Class</th>
                <th>Grade</th>
                <th>Students</th>
                <th>Average %</th>
                <th>Performance</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($stream_performance as $sp): ?>
            <tr>
                <td><strong><?php echo $sp['class_name']; ?></strong></td>
                <td><?php echo $sp['grade_name']; ?></td>
                <td><?php echo $sp['student_count']; ?></td>
                <td><?php echo $sp['avg_percentage'] ? number_format($sp['avg_percentage'], 1) . '%' : '-'; ?></td>
                <td>
                    <?php if ($sp['avg_percentage']): ?>
                    <div class="progress-bar">
                        <div class="progress-fill" style="width: <?php echo $sp['avg_percentage']; ?>%;"></div>
                    </div>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<!-- Subject Performance -->
<div class="section">
    <h2>Most Performing Subjects</h2>
    <table>
        <thead>
            <tr>
                <th>Subject</th>
                <th>Students</th>
                <th>Average %</th>
                <th>Highest</th>
                <th>Lowest</th>
                <th>Performance</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($subject_performance as $subj): ?>
            <tr>
                <td><strong><?php echo $subj['subject_name']; ?></strong></td>
                <td><?php echo $subj['student_count']; ?></td>
                <td><?php echo number_format($subj['avg_percentage'], 1); ?>%</td>
                <td style="color: #2e7d32;"><?php echo number_format($subj['highest_mark'], 1); ?></td>
                <td style="color: #d32f2f;"><?php echo number_format($subj['lowest_mark'], 1); ?></td>
                <td>
                    <div class="progress-bar">
                        <div class="progress-fill" style="width: <?php echo $subj['avg_percentage']; ?>%; background: #2e7d32;"></div>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<!-- Top Students Per Subject -->
<div class="section">
    <h2>Top Performing Students Per Subject</h2>
    <table>
        <thead>
            <tr>
                <th>Subject</th>
                <th>Student</th>
                <th>Admission No</th>
                <th>Highest Mark</th>
                <th>Percentage</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($top_students_per_subject as $top): ?>
            <tr>
                <td><strong><?php echo $top['subject_name']; ?></strong></td>
                <td><?php echo $top['first_name'] . ' ' . $top['last_name']; ?></td>
                <td><?php echo $top['admission_number']; ?></td>
                <td style="color: #2e7d32; font-weight: 600;"><?php echo number_format($top['highest_mark'], 1); ?></td>
                <td><?php echo number_format($top['percentage'], 1); ?>%</td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<!-- Exam Type Comparison -->
<div class="section">
    <h2>Exam Type Analysis (Opener vs Mid Term vs End Term)</h2>
    <table>
        <thead>
            <tr>
                <th>Exam Type</th>
                <th>Grade</th>
                <th>Students</th>
                <th>Average %</th>
                <th>Performance</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($exam_type_comparison as $etc): ?>
            <tr>
                <td><strong><?php echo $etc['type_name']; ?></strong></td>
                <td><?php echo $etc['grade_name']; ?></td>
                <td><?php echo $etc['student_count']; ?></td>
                <td><?php echo number_format($etc['avg_percentage'], 1); ?>%</td>
                <td>
                    <div class="progress-bar">
                        <div class="progress-fill" style="width: <?php echo $etc['avg_percentage']; ?>%;"></div>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<!-- Grade Distribution -->
<div class="section">
    <h2>Grade Distribution (CBC Scale)</h2>
    <div class="chart-container">
        <div class="bar-chart">
            <?php 
            $max_count = max(array_column($grade_distribution, 'count'));
            foreach ($grade_distribution as $gd): 
                $height = ($gd['count'] / $max_count) * 100;
            ?>
            <div class="bar" style="height: <?php echo $height; ?>%;">
                <span class="bar-value"><?php echo $gd['count']; ?></span>
                <span class="bar-label">Grade <?php echo $gd['grade']; ?></span>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <table>
        <thead>
            <tr>
                <th>Grade</th>
                <th>Count</th>
                <th>Percentage</th>
                <th>Description</th>
            </tr>
        </thead>
        <tbody>
            <?php 
            $total_grades = array_sum(array_column($grade_distribution, 'count'));
            $grade_descriptions = [
                '7' => 'Exceeding Expectations',
                '6' => 'Above Expectations',
                '5' => 'Meeting Expectations',
                '4' => 'Approaching Expectations',
                '3' => 'Below Expectations',
                '2' => 'Emerging',
                '1' => 'Needs Support'
            ];
            foreach ($grade_distribution as $gd): 
                $percentage = ($gd['count'] / $total_grades) * 100;
            ?>
            <tr>
                <td><span class="grade-badge grade-<?php echo $gd['grade']; ?>"><?php echo $gd['grade']; ?></span></td>
                <td><?php echo $gd['count']; ?></td>
                <td><?php echo number_format($percentage, 1); ?>%</td>
                <td><?php echo $grade_descriptions[$gd['grade']] ?? '-'; ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

</body>
</html>