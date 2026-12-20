<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$admission_number = $_GET['admission_number'] ?? '';
$academic_year = $_GET['academic_year'] ?? '';

if (empty($admission_number) || empty($academic_year)) {
    die("Admission number and academic year are required");
}

// Get student
$stmt = $db->prepare("SELECT s.*, c.class_name FROM students s LEFT JOIN classes c ON s.class_id = c.id WHERE s.admission_number = ?");
$stmt->execute([$admission_number]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    die("Student not found");
}

// Get school settings
$stmt = $db->query("SELECT * FROM school_settings WHERE id = 1");
$school = $stmt->fetch(PDO::FETCH_ASSOC);

// Get all exams for this academic year with results
$stmt = $db->prepare("
    SELECT 
        e.id, e.exam_name, e.exam_date, t.term_name, t.term_number,
        ep.position, ep.total_marks, ep.average_percentage, ep.subjects_count,
        (SELECT COUNT(*) FROM exam_positions_new ep2 WHERE ep2.exam_id = e.id) AS total_ranked
    FROM exams_new e
    JOIN terms t ON e.term_id = t.id
    JOIN academic_years ay ON e.academic_year_id = ay.id
    LEFT JOIN exam_positions_new ep ON ep.exam_id = e.id AND ep.student_id = ?
    WHERE ay.year_name = ?
    ORDER BY t.term_number, e.exam_date
");
$stmt->execute([$student['id'], $academic_year]);
$exams = $stmt->fetchAll(PDO::FETCH_ASSOC);

// exam_positions_new may be empty (positions not yet calculated). Fall back to the
// student's actual results so the trend chart still reflects real performance.
$stmt = $db->prepare("
    SELECT exam_id,
           SUM(marks_obtained) AS obtained,
           SUM(total_marks) AS possible,
           COUNT(DISTINCT subject_id) AS subject_count
    FROM student_exam_results_new
    WHERE student_id = ?
    GROUP BY exam_id
");
$stmt->execute([$student['id']]);
$results_by_exam = [];
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $results_by_exam[$row['exam_id']] = $row;
}
foreach ($exams as &$exam) {
    $fallback = $results_by_exam[$exam['id']] ?? null;
    if (($exam['average_percentage'] === null || $exam['average_percentage'] === '') && $fallback && (float)$fallback['possible'] > 0) {
        $exam['average_percentage'] = round(($fallback['obtained'] / $fallback['possible']) * 100, 2);
    }
    if (empty($exam['total_marks']) && $fallback) {
        $exam['total_marks'] = $fallback['obtained'] . '/' . $fallback['possible'];
    }
    if (empty($exam['subjects_count']) && $fallback) {
        $exam['subjects_count'] = $fallback['subject_count'];
    }
}
unset($exam);

// Group by term
$terms_data = [];
foreach ($exams as $exam) {
    $term = $exam['term_name'];
    if (!isset($terms_data[$term])) {
        $terms_data[$term] = [];
    }
    $terms_data[$term][] = $exam;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Progress Report - <?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Roboto', Arial, sans-serif; font-size: 12px; padding: 20mm; }
        @media print { .no-print { display: none !important; } }
        .header { text-align: center; border-bottom: 3px solid #2e7d32; padding-bottom: 15px; margin-bottom: 20px; }
        .school-logo { width: 70px; height: 70px; object-fit: contain; }
        .school-name { font-size: 22px; font-weight: 700; color: #2e7d32; margin: 10px 0; }
        .document-title { font-size: 18px; font-weight: 600; text-align: center; margin: 20px 0; color: #2e7d32; }
        .student-info { padding: 15px; background: #f5f5f5; border-radius: 8px; margin: 20px 0; }
        .info-row { display: flex; margin-bottom: 8px; }
        .info-label { font-weight: 600; width: 150px; }
        .term-section { margin: 30px 0; }
        .term-header { background: #e8f5e9; padding: 12px; border-left: 4px solid #2e7d32; font-weight: 600; font-size: 14px; margin-bottom: 15px; }
        .progress-table { width: 100%; border-collapse: collapse; margin: 15px 0; }
        .progress-table th { background: #2e7d32; color: white; padding: 10px 8px; text-align: left; font-weight: 600; font-size: 11px; }
        .progress-table td { padding: 10px 8px; border-bottom: 1px solid #ddd; }
        .progress-table tr:hover { background: #f9f9f9; }
        .trend-up { color: #2e7d32; font-weight: 600; }
        .trend-down { color: #c62828; font-weight: 600; }
        .trend-stable { color: #f57f17; font-weight: 600; }
        .print-btn { position: fixed; top: 20px; right: 20px; padding: 12px 24px; background: #2e7d32; color: white; border: none; border-radius: 4px; cursor: pointer; font-weight: 500; }
        
        /* Graphical Analysis Styles */
        .analysis-section { margin: 30px 0; padding: 20px; background: white; border-radius: 8px; border: 1px solid #e0e0e0; }
        .analysis-title { font-size: 16px; font-weight: 600; color: #2e7d32; margin-bottom: 20px; text-align: center; }
        .charts-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 30px; margin-bottom: 30px; }
        .chart-container { background: #fafafa; padding: 20px; border-radius: 8px; }
        .chart-title { font-size: 13px; font-weight: 600; color: #424242; margin-bottom: 15px; text-align: center; }
        .bar-chart { display: flex; flex-direction: column; gap: 12px; }
        .bar-item { display: flex; align-items: center; gap: 10px; }
        .bar-label { width: 80px; font-size: 11px; font-weight: 500; color: #424242; }
        .bar-track { flex: 1; height: 24px; background: #e0e0e0; border-radius: 4px; position: relative; overflow: hidden; }
        .bar-fill { height: 100%; background: linear-gradient(90deg, #4caf50 0%, #2e7d32 100%); border-radius: 4px; display: flex; align-items: center; justify-content: flex-end; padding-right: 8px; color: white; font-size: 10px; font-weight: 600; transition: width 0.3s; }
        .bar-value { width: 50px; text-align: right; font-size: 11px; font-weight: 600; color: #2e7d32; }
        .line-chart { height: 200px; position: relative; border-left: 2px solid #424242; border-bottom: 2px solid #424242; padding: 10px 10px 30px 40px; }
        .line-chart-grid { position: absolute; top: 10px; left: 40px; right: 10px; bottom: 30px; }
        .grid-line { position: absolute; left: 0; right: 0; border-top: 1px dashed #ddd; }
        .y-label { position: absolute; left: -35px; font-size: 10px; color: #666; transform: translateY(-50%); }
        .line-path { stroke: #2e7d32; stroke-width: 3; fill: none; }
        .line-area { fill: url(#gradient); opacity: 0.2; }
        .data-point { fill: #2e7d32; stroke: white; stroke-width: 2; }
        .x-labels { display: flex; justify-content: space-between; margin-top: 10px; }
        .x-label { font-size: 10px; color: #666; text-align: center; flex: 1; }
        .performance-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 15px; margin: 20px 0; }
        .performance-card { background: #f8f9fa; padding: 15px; border-radius: 8px; text-align: center; border-top: 3px solid #2e7d32; }
        .performance-value { font-size: 28px; font-weight: 700; color: #2e7d32; margin-bottom: 5px; }
        .performance-label { font-size: 11px; color: #666; text-transform: uppercase; letter-spacing: 0.5px; }
    </style>
</head>
<body>
    <button class="print-btn no-print" onclick="window.print()">🖨️ Print Progress Report</button>
    
    <div class="header">
        <?php if (!empty($school['school_logo']) && file_exists($school['school_logo'])): ?>
            <img src="<?php echo htmlspecialchars($school['school_logo']); ?>" alt="Logo" class="school-logo">
        <?php endif; ?>
        <div class="school-name"><?php echo htmlspecialchars($school['school_name'] ?? 'School Name'); ?></div>
    </div>
    
    <div class="document-title">STUDENT PROGRESS REPORT</div>
    
    <div class="student-info">
        <div class="info-row">
            <div class="info-label">Student Name:</div>
            <div><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></div>
        </div>
        <div class="info-row">
            <div class="info-label">Admission Number:</div>
            <div><?php echo htmlspecialchars($student['admission_number']); ?></div>
        </div>
        <div class="info-row">
            <div class="info-label">Class:</div>
            <div><?php echo htmlspecialchars($student['class_name'] ?? 'N/A'); ?></div>
        </div>
        <div class="info-row">
            <div class="info-label">Academic Year:</div>
            <div><?php echo htmlspecialchars($academic_year); ?></div>
        </div>
    </div>
    
    <?php if (empty($exams)): ?>
        <div style="text-align: center; padding: 40px; color: #999;">
            <p>No exam results found for this academic year.</p>
        </div>
    <?php else: ?>
        <!-- Graphical Analysis Section -->
        <div class="analysis-section no-print">
            <div class="analysis-title">📊 PERFORMANCE ANALYSIS</div>
            
            <!-- Performance Summary Cards -->
            <div class="performance-grid">
                <?php
                $exams_with_results = array_filter($exams, function($e) { return !empty($e['average_percentage']); });
                $avg_performance = !empty($exams_with_results) ? array_sum(array_column($exams_with_results, 'average_percentage')) / count($exams_with_results) : 0;
                $best_performance = !empty($exams_with_results) ? max(array_column($exams_with_results, 'average_percentage')) : 0;
                $total_exams_taken = count($exams_with_results);
                $positions_only = array_filter(array_column($exams_with_results, 'position'));
                $avg_position = !empty($positions_only) ? round(array_sum($positions_only) / count($positions_only)) : 0;
                ?>
                <div class="performance-card">
                    <div class="performance-value"><?php echo number_format($avg_performance, 1); ?>%</div>
                    <div class="performance-label">Average Score</div>
                </div>
                <div class="performance-card">
                    <div class="performance-value"><?php echo number_format($best_performance, 1); ?>%</div>
                    <div class="performance-label">Best Score</div>
                </div>
                <div class="performance-card">
                    <div class="performance-value"><?php echo $total_exams_taken; ?></div>
                    <div class="performance-label">Exams Taken</div>
                </div>
                <div class="performance-card">
                    <div class="performance-value"><?php echo $avg_position ?: 'N/A'; ?></div>
                    <div class="performance-label">Avg Position</div>
                </div>
            </div>
            
            <!-- Charts Grid -->
            <div class="charts-grid">
                <!-- Performance Trend Chart -->
                <div class="chart-container">
                    <div class="chart-title">Performance Trend</div>
                    <svg width="100%" height="220" viewBox="0 0 420 220" preserveAspectRatio="xMidYMid meet" style="overflow: visible;">
                        <defs>
                            <linearGradient id="gradient" x1="0%" y1="0%" x2="0%" y2="100%">
                                <stop offset="0%" style="stop-color:#4caf50;stop-opacity:0.3" />
                                <stop offset="100%" style="stop-color:#4caf50;stop-opacity:0" />
                            </linearGradient>
                        </defs>
                        
                        <?php
                        // Plot area: x from 40 -> 400, y from 20 (100%) -> 180 (0%)
                        $axis_x   = 40;
                        $axis_right = 400;
                        $axis_top = 20;
                        $axis_bottom = 180;
                        $valid_exams = array_slice(array_values(array_filter($exams, function($e) { return $e['average_percentage'] !== null && $e['average_percentage'] !== ''; })), -6);
                        ?>
                        
                        <!-- Grid lines -->
                        <line x1="<?php echo $axis_x; ?>" y1="<?php echo $axis_top; ?>" x2="<?php echo $axis_x; ?>" y2="<?php echo $axis_bottom; ?>" stroke="#424242" stroke-width="2"/>
                        <line x1="<?php echo $axis_x; ?>" y1="<?php echo $axis_bottom; ?>" x2="<?php echo $axis_right; ?>" y2="<?php echo $axis_bottom; ?>" stroke="#424242" stroke-width="2"/>
                        
                        <?php for ($i = 0; $i <= 4; $i++): 
                            $y = $axis_top + ($i * 40);
                            $value = 100 - ($i * 25);
                        ?>
                        <line x1="35" y1="<?php echo $y; ?>" x2="<?php echo $axis_right; ?>" y2="<?php echo $y; ?>" stroke="#ddd" stroke-dasharray="4"/>
                        <text x="25" y="<?php echo $y + 4; ?>" font-size="10" fill="#666" text-anchor="end"><?php echo $value; ?>%</text>
                        <?php endfor; ?>
                        
                        <!-- Plot line -->
                        <?php
                        if (!empty($valid_exams)):
                            $points = [];
                            $area_points = $axis_x . "," . $axis_bottom . " ";
                            $chart_width = $axis_right - $axis_x;
                            $spacing = count($valid_exams) > 1 ? $chart_width / (count($valid_exams) - 1) : 0;
                            
                            foreach ($valid_exams as $index => $exam):
                                $x = $axis_x + ($index * $spacing);
                                $y = $axis_bottom - (($exam['average_percentage'] / 100) * ($axis_bottom - $axis_top));
                                $points[] = "$x,$y";
                                $area_points .= "$x,$y ";
                            endforeach;
                            $area_points .= ($axis_x + ((count($valid_exams) - 1) * $spacing)) . "," . $axis_bottom;
                        ?>
                        <polyline points="<?php echo implode(' ', $points); ?>" class="line-path"/>
                        <polygon points="<?php echo $area_points; ?>" class="line-area"/>
                        
                        <?php foreach ($valid_exams as $index => $exam):
                            $x = $axis_x + ($index * $spacing);
                            $y = $axis_bottom - (($exam['average_percentage'] / 100) * ($axis_bottom - $axis_top));
                        ?>
                        <circle cx="<?php echo $x; ?>" cy="<?php echo $y; ?>" r="4" class="data-point"/>
                        <text x="<?php echo $x; ?>" y="<?php echo $y - 10; ?>" font-size="9" fill="#2e7d32" font-weight="600" text-anchor="middle"><?php echo number_format($exam['average_percentage'], 0); ?>%</text>
                        <?php endforeach; ?>
                        
                        <!-- X-axis labels -->
                        <?php foreach ($valid_exams as $index => $exam):
                            $x = $axis_x + ($index * $spacing);
                        ?>
                        <text x="<?php echo $x; ?>" y="<?php echo $axis_bottom + 20; ?>" font-size="9" fill="#666" text-anchor="middle"><?php echo htmlspecialchars(substr($exam['exam_name'], 0, 8)); ?></text>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </svg>
                </div>
                
                <!-- Position Trend Chart -->
                <div class="chart-container">
                    <div class="chart-title">Position Trend</div>
                    <div class="bar-chart">
                        <?php 
                        $position_exams = array_values(array_filter($exams, function($e) { return !empty($e['position']); }));
                        $position_exams = array_slice($position_exams, -6);
                        ?>
                        <?php if (empty($position_exams)): ?>
                        <div style="text-align:center; color:#999; padding:30px 10px; font-size:11px;">No class position data available yet.</div>
                        <?php else: foreach ($position_exams as $exam): 
                            // Percentile-style bar: 1st place from N students = 100%, last place = the smallest bar.
                            $total_ranked = (int)($exam['total_ranked'] ?? 0);
                            $position_percent = ($total_ranked > 0)
                                ? min(100, (($total_ranked - $exam['position'] + 1) / $total_ranked) * 100)
                                : 0;
                        ?>
                        <div class="bar-item">
                            <div class="bar-label"><?php echo htmlspecialchars(substr($exam['exam_name'], 0, 10)); ?></div>
                            <div class="bar-track">
                                <div class="bar-fill" style="width: <?php echo max(2, $position_percent); ?>%;">
                                    <?php if ($position_percent > 20): ?>
                                    #<?php echo $exam['position']; ?>/<?php echo $total_ranked; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="bar-value">#<?php echo $exam['position']; ?><?php echo $total_ranked ? '/' . $total_ranked : ''; ?></div>
                        </div>
                        <?php endforeach; endif; ?>
                    </div>
                </div>
            </div>
            
            <!-- Subject Performance Breakdown -->
            <?php
            // Get subject performance across all exams
            $stmt = $db->prepare("
                SELECT 
                    COALESCE(ps.subject_name, s.subject_name) as subject_name,
                    AVG(ser.percentage) as avg_percentage,
                    COUNT(DISTINCT ser.exam_id) as exam_count
                FROM student_exam_results_new ser
                JOIN subjects s ON ser.subject_id = s.id
                LEFT JOIN subjects ps ON s.parent_subject_id = ps.id
                JOIN exams_new e ON ser.exam_id = e.id
                JOIN academic_years ay ON e.academic_year_id = ay.id
                WHERE ser.student_id = ? AND ay.year_name = ?
                GROUP BY COALESCE(s.parent_subject_id, s.id), COALESCE(ps.subject_name, s.subject_name)
                ORDER BY avg_percentage DESC
            ");
            $stmt->execute([$student['id'], $academic_year]);
            $subject_performance = $stmt->fetchAll(PDO::FETCH_ASSOC);
            ?>
            
            <?php if (!empty($subject_performance)): ?>
            <div class="chart-container" style="margin-top: 20px;">
                <div class="chart-title">Subject Performance Overview</div>
                <div class="bar-chart">
                    <?php foreach ($subject_performance as $subject): ?>
                    <div class="bar-item">
                        <div class="bar-label" style="width: 120px;"><?php echo htmlspecialchars($subject['subject_name']); ?></div>
                        <div class="bar-track">
                            <div class="bar-fill" style="width: <?php echo max(2, min(100, (float)$subject['avg_percentage'])); ?>%;">
                                <?php if ($subject['avg_percentage'] > 15): ?>
                                <?php echo number_format($subject['avg_percentage'], 1); ?>%
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="bar-value"><?php echo number_format($subject['avg_percentage'], 1); ?>%</div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>
        
        <?php foreach ($terms_data as $term_name => $term_exams): ?>
        <div class="term-section">
            <div class="term-header"><?php echo htmlspecialchars($term_name); ?></div>
            
            <table class="progress-table">
                <thead>
                    <tr>
                        <th>Exam</th>
                        <th>Date</th>
                        <th style="text-align: center;">Position</th>
                        <th style="text-align: center;">Total Marks</th>
                        <th style="text-align: center;">Average %</th>
                        <th style="text-align: center;">Subjects</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($term_exams as $exam): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($exam['exam_name']); ?></td>
                        <td><?php echo date('d M Y', strtotime($exam['exam_date'])); ?></td>
                        <td style="text-align: center; font-weight: 600; color: #2e7d32;"><?php echo $exam['position'] ?: 'N/A'; ?></td>
                        <td style="text-align: center;"><?php echo $exam['total_marks'] ?: '-'; ?></td>
                        <td style="text-align: center; font-weight: 600;"><?php echo $exam['average_percentage'] ? number_format($exam['average_percentage'], 1) . '%' : '-'; ?></td>
                        <td style="text-align: center;"><?php echo $exam['subjects_count'] ?: '-'; ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endforeach; ?>
        
        <!-- Overall Summary -->
        <div style="margin-top: 40px; padding: 20px; background: #e8f5e9; border-radius: 8px;">
            <h3 style="margin-bottom: 15px; color: #2e7d32;">Overall Performance Summary</h3>
            <?php
            $total_exams = count($exams);
            $exams_with_results = array_filter($exams, function($e) { return !empty($e['average_percentage']); });
            $avg_performance = 0;
            if (!empty($exams_with_results)) {
                $avg_performance = array_sum(array_column($exams_with_results, 'average_percentage')) / count($exams_with_results);
            }
            ?>
            <p><strong>Total Exams:</strong> <?php echo $total_exams; ?></p>
            <p><strong>Exams Completed:</strong> <?php echo count($exams_with_results); ?></p>
            <p><strong>Average Performance:</strong> <?php echo number_format($avg_performance, 1); ?>%</p>
        </div>
    <?php endif; ?>
    
    <div style="margin-top: 40px; padding: 20px; border: 1px solid #ddd; border-radius: 8px;">
        <h4 style="margin-bottom: 10px; color: #2e7d32;">Teacher's Remarks:</h4>
        <div style="min-height: 80px; color: #666; font-style: italic;">[To be filled by class teacher]</div>
    </div>
    
    <div style="margin-top: 30px; text-align: right; font-size: 10px; color: #666;">
        <p>Generated on: <?php echo date('d M Y, g:i A'); ?></p>
    </div>
</body>
</html>
