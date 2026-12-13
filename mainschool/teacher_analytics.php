<?php
session_start();
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';
require_once 'includes/activation_check.php';

requireLogin();

$db = (new Database())->connect();

$page_title = "Teacher Performance Analytics";
include 'includes/header.php';
?>

<style>
.analytics-container {
    padding: 24px;
}

.analytics-header {
    margin-bottom: 32px;
}

.analytics-header h1 {
    font-size: 28px;
    font-weight: 600;
    color: #202124;
    margin-bottom: 8px;
}

.analytics-header p {
    color: #5f6368;
    font-size: 15px;
}

.card {
    background: white;
    border-radius: 8px;
    padding: 24px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    margin-bottom: 24px;
}

.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 20px;
    margin-bottom: 32px;
}

.stat-card {
    background: white;
    border-radius: 8px;
    padding: 24px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    display: flex;
    align-items: center;
    gap: 16px;
}

.stat-icon {
    width: 60px;
    height: 60px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: linear-gradient(135deg, #2196f3 0%, #1976d2 100%);
}

.stat-icon .material-icons {
    font-size: 32px;
    color: white;
}

.stat-content h3 {
    font-size: 28px;
    font-weight: 700;
    color: #202124;
    margin: 0 0 4px 0;
}

.stat-content p {
    font-size: 14px;
    color: #5f6368;
    margin: 0;
}

table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 16px;
}

th, td {
    padding: 12px;
    text-align: left;
    border-bottom: 1px solid #e0e0e0;
}

th {
    background: #f8f9fa;
    font-weight: 500;
    color: #5f6368;
}

.no-data {
    text-align: center;
    padding: 40px;
    color: #5f6368;
}
</style>

<div class="analytics-container">
    <div class="analytics-header">
        <h1>Teacher Performance Analytics</h1>
        <p>Overview of teacher data and system statistics</p>
    </div>

    <!-- Statistics Overview -->
    <div class="stats-grid">
        <?php
        try {
            // Get basic counts
            $stmt = $db->query("SELECT COUNT(*) as count FROM teachers");
            $teacher_count = $stmt->fetchColumn();
            
            $stmt = $db->query("SELECT COUNT(*) as count FROM users WHERE role = 'teacher' AND status = 'active'");
            $active_teacher_count = $stmt->fetchColumn();
            
            $stmt = $db->query("SELECT COUNT(*) as count FROM students");
            $student_count = $stmt->fetchColumn();
            
            $stmt = $db->query("SELECT COUNT(*) as count FROM classes");
            $class_count = $stmt->fetchColumn();
        } catch (Exception $e) {
            $teacher_count = 0;
            $active_teacher_count = 0;
            $student_count = 0;
            $class_count = 0;
        }
        ?>
        
        <div class="stat-card">
            <div class="stat-icon">
                <span class="material-icons">people</span>
            </div>
            <div class="stat-content">
                <h3><?php echo $teacher_count; ?></h3>
                <p>Total Teachers</p>
            </div>
        </div>
        
        <div class="stat-card">
            <div class="stat-icon">
                <span class="material-icons">person_check</span>
            </div>
            <div class="stat-content">
                <h3><?php echo $active_teacher_count; ?></h3>
                <p>Active Teachers</p>
            </div>
        </div>
        
        <div class="stat-card">
            <div class="stat-icon">
                <span class="material-icons">groups</span>
            </div>
            <div class="stat-content">
                <h3><?php echo $student_count; ?></h3>
                <p>Total Students</p>
            </div>
        </div>
        
        <div class="stat-card">
            <div class="stat-icon">
                <span class="material-icons">school</span>
            </div>
            <div class="stat-content">
                <h3><?php echo $class_count; ?></h3>
                <p>Total Classes</p>
            </div>
        </div>
    </div>

    <!-- Teachers List -->
    <div class="card">
        <h3>Teachers Overview</h3>
        <?php
        try {
            // Get teachers with user information
            $stmt = $db->query("
                SELECT t.*, u.full_name, u.email, u.phone, u.status 
                FROM teachers t 
                LEFT JOIN users u ON t.user_id = u.id 
                ORDER BY u.full_name 
                LIMIT 20
            ");
            $teachers = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            if ($teachers) {
                echo "<table>";
                echo "<tr>";
                echo "<th>Name</th>";
                echo "<th>Email</th>";
                echo "<th>Phone</th>";
                echo "<th>Teacher ID</th>";
                echo "<th>Status</th>";
                echo "</tr>";
                
                foreach ($teachers as $teacher) {
                    echo "<tr>";
                    echo "<td>" . htmlspecialchars($teacher['full_name'] ?? 'N/A') . "</td>";
                    echo "<td>" . htmlspecialchars($teacher['email'] ?? 'N/A') . "</td>";
                    echo "<td>" . htmlspecialchars($teacher['phone'] ?? 'N/A') . "</td>";
                    echo "<td>" . htmlspecialchars($teacher['teacher_id'] ?? 'N/A') . "</td>";
                    echo "<td>" . htmlspecialchars($teacher['status'] ?? 'N/A') . "</td>";
                    echo "</tr>";
                }
                echo "</table>";
            } else {
                echo "<div class='no-data'>";
                echo "<span class='material-icons' style='font-size: 64px; opacity: 0.3;'>people</span>";
                echo "<h3>No Teachers Found</h3>";
                echo "<p>No teacher records found in the database.</p>";
                echo "</div>";
            }
            
        } catch (Exception $e) {
            echo "<div class='no-data'>";
            echo "<h3>Database Error</h3>";
            echo "<p>Error loading teacher data: " . htmlspecialchars($e->getMessage()) . "</p>";
            echo "</div>";
        }
        ?>
    </div>

    <!-- Class Overview with Exam Performance -->
    <div class="card">
        <h3>Class Performance Overview</h3>
        <?php
        try {
            // Get class performance data
            $stmt = $db->query("
                SELECT 
                    c.class_name,
                    COUNT(DISTINCT s.id) as total_students,
                    COUNT(DISTINCT e.id) as total_exams,
                    AVG(CASE WHEN er.marks IS NOT NULL AND e.total_marks > 0 THEN (er.marks / e.total_marks) * 100 END) as avg_performance,
                    COUNT(DISTINCT CASE WHEN (er.marks / e.total_marks) * 100 >= 75 THEN s.id END) as excellent_students,
                    COUNT(DISTINCT CASE WHEN (er.marks / e.total_marks) * 100 >= 50 AND (er.marks / e.total_marks) * 100 < 75 THEN s.id END) as good_students,
                    COUNT(DISTINCT CASE WHEN (er.marks / e.total_marks) * 100 < 50 THEN s.id END) as needs_improvement
                FROM classes c
                LEFT JOIN students s ON c.id = s.class_id
                LEFT JOIN exams e ON c.id = e.class_id
                LEFT JOIN exam_results er ON e.id = er.exam_id AND s.id = er.student_id
                GROUP BY c.id, c.class_name
                ORDER BY c.class_name
            ");
            $class_performance = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            if ($class_performance) {
                echo "<div style='display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 20px; margin-top: 20px;'>";
                
                foreach ($class_performance as $class) {
                    $performance = $class['avg_performance'] ? number_format($class['avg_performance'], 1) : 'N/A';
                    $performance_color = $class['avg_performance'] >= 75 ? '#4caf50' : ($class['avg_performance'] >= 50 ? '#ff9800' : '#f44336');
                    
                    echo "<div style='border: 1px solid #e0e0e0; border-radius: 8px; padding: 16px;'>";
                    echo "<h4 style='margin: 0 0 12px 0; color: #1976d2;'>" . htmlspecialchars($class['class_name']) . "</h4>";
                    
                    echo "<div style='display: grid; grid-template-columns: repeat(2, 1fr); gap: 12px; margin-bottom: 16px;'>";
                    echo "<div style='text-align: center; padding: 8px; background: #f8f9fa; border-radius: 4px;'>";
                    echo "<div style='font-size: 20px; font-weight: bold; color: #1976d2;'>" . $class['total_students'] . "</div>";
                    echo "<div style='font-size: 12px; color: #666;'>Students</div>";
                    echo "</div>";
                    
                    echo "<div style='text-align: center; padding: 8px; background: #f8f9fa; border-radius: 4px;'>";
                    echo "<div style='font-size: 20px; font-weight: bold; color: #1976d2;'>" . $class['total_exams'] . "</div>";
                    echo "<div style='font-size: 12px; color: #666;'>Exams</div>";
                    echo "</div>";
                    echo "</div>";
                    
                    if ($class['avg_performance']) {
                        echo "<div style='text-align: center; margin-bottom: 16px;'>";
                        echo "<div style='font-size: 24px; font-weight: bold; color: $performance_color;'>$performance%</div>";
                        echo "<div style='font-size: 12px; color: #666;'>Average Performance</div>";
                        echo "</div>";
                        
                        // Performance breakdown
                        $total_with_results = $class['excellent_students'] + $class['good_students'] + $class['needs_improvement'];
                        if ($total_with_results > 0) {
                            echo "<div style='margin-top: 12px;'>";
                            echo "<div style='font-size: 13px; font-weight: 500; margin-bottom: 8px;'>Performance Distribution:</div>";
                            
                            $excellent_pct = ($class['excellent_students'] / $total_with_results) * 100;
                            $good_pct = ($class['good_students'] / $total_with_results) * 100;
                            $needs_pct = ($class['needs_improvement'] / $total_with_results) * 100;
                            
                            echo "<div style='display: flex; height: 20px; border-radius: 10px; overflow: hidden; margin-bottom: 8px;'>";
                            echo "<div style='background: #4caf50; width: {$excellent_pct}%; min-width: 2px;'></div>";
                            echo "<div style='background: #ff9800; width: {$good_pct}%; min-width: 2px;'></div>";
                            echo "<div style='background: #f44336; width: {$needs_pct}%; min-width: 2px;'></div>";
                            echo "</div>";
                            
                            echo "<div style='display: flex; justify-content: space-between; font-size: 11px;'>";
                            echo "<span style='color: #4caf50;'>Excellent: " . $class['excellent_students'] . "</span>";
                            echo "<span style='color: #ff9800;'>Good: " . $class['good_students'] . "</span>";
                            echo "<span style='color: #f44336;'>Needs Help: " . $class['needs_improvement'] . "</span>";
                            echo "</div>";
                            echo "</div>";
                        }
                    } else {
                        echo "<div style='text-align: center; color: #666; font-style: italic;'>No exam results available</div>";
                    }
                    
                    echo "</div>";
                }
                
                echo "</div>";
            } else {
                echo "<div class='no-data'>";
                echo "<span class='material-icons' style='font-size: 64px; opacity: 0.3;'>school</span>";
                echo "<h3>No Class Data Found</h3>";
                echo "<p>No class performance data available.</p>";
                echo "</div>";
            }
            
        } catch (Exception $e) {
            echo "<div class='no-data'>";
            echo "<h3>Database Error</h3>";
            echo "<p>Error loading class performance data: " . htmlspecialchars($e->getMessage()) . "</p>";
            echo "</div>";
        }
        ?>
    </div>

    <!-- Term-wise Performance Analysis -->
    <div class="card">
        <h3>Term-wise Performance Analysis</h3>
        <?php
        try {
            // Get term-wise performance data
            $stmt = $db->query("
                SELECT 
                    COALESCE(t.term_name, 'No Term') as term_name,
                    COUNT(DISTINCT e.id) as total_exams,
                    COUNT(DISTINCT er.student_id) as students_examined,
                    AVG(CASE WHEN er.marks IS NOT NULL AND e.total_marks > 0 THEN (er.marks / e.total_marks) * 100 END) as avg_performance,
                    MIN(e.exam_date) as first_exam_date,
                    MAX(e.exam_date) as last_exam_date
                FROM exams e
                LEFT JOIN terms t ON e.term_id = t.id
                LEFT JOIN exam_results er ON e.id = er.exam_id
                GROUP BY t.id, t.term_name
                ORDER BY t.id
            ");
            $term_performance = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            if ($term_performance && count($term_performance) > 0) {
                echo "<div style='display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 16px; margin-top: 20px;'>";
                
                foreach ($term_performance as $term) {
                    if ($term['total_exams'] > 0) {
                        $performance = $term['avg_performance'] ? number_format($term['avg_performance'], 1) : 'N/A';
                        $performance_color = $term['avg_performance'] >= 75 ? '#4caf50' : ($term['avg_performance'] >= 50 ? '#ff9800' : '#f44336');
                        
                        echo "<div style='border: 1px solid #e0e0e0; border-radius: 8px; padding: 16px; background: linear-gradient(135deg, #f8f9fa 0%, #ffffff 100%);'>";
                        echo "<h4 style='margin: 0 0 12px 0; color: #1976d2;'>" . htmlspecialchars($term['term_name']) . "</h4>";
                        
                        echo "<div style='text-align: center; margin-bottom: 16px;'>";
                        echo "<div style='font-size: 28px; font-weight: bold; color: $performance_color;'>$performance%</div>";
                        echo "<div style='font-size: 12px; color: #666;'>Average Performance</div>";
                        echo "</div>";
                        
                        echo "<div style='display: grid; grid-template-columns: repeat(2, 1fr); gap: 8px; margin-bottom: 12px;'>";
                        echo "<div style='text-align: center; padding: 8px; background: rgba(25, 118, 210, 0.1); border-radius: 4px;'>";
                        echo "<div style='font-size: 16px; font-weight: bold; color: #1976d2;'>" . $term['total_exams'] . "</div>";
                        echo "<div style='font-size: 11px; color: #666;'>Exams</div>";
                        echo "</div>";
                        
                        echo "<div style='text-align: center; padding: 8px; background: rgba(25, 118, 210, 0.1); border-radius: 4px;'>";
                        echo "<div style='font-size: 16px; font-weight: bold; color: #1976d2;'>" . $term['students_examined'] . "</div>";
                        echo "<div style='font-size: 11px; color: #666;'>Students</div>";
                        echo "</div>";
                        echo "</div>";
                        
                        if ($term['first_exam_date'] && $term['last_exam_date']) {
                            echo "<div style='font-size: 11px; color: #666; text-align: center;'>";
                            echo "Period: " . date('M d', strtotime($term['first_exam_date'])) . " - " . date('M d, Y', strtotime($term['last_exam_date']));
                            echo "</div>";
                        }
                        
                        echo "</div>";
                    }
                }
                
                echo "</div>";
            } else {
                echo "<div style='text-align: center; padding: 20px; color: #666;'>";
                echo "<span class='material-icons' style='font-size: 48px; opacity: 0.3;'>timeline</span>";
                echo "<p>No term-wise exam data available yet.</p>";
                echo "</div>";
            }
            
        } catch (Exception $e) {
            echo "<div style='text-align: center; padding: 20px; color: #666;'>";
            echo "<p>Error loading term data: " . htmlspecialchars($e->getMessage()) . "</p>";
            echo "</div>";
        }
        ?>
    </div>

    <!-- Recent Exam Records -->
    <div class="card">
        <h3>Recent Exam Records</h3>
        <?php
        try {
            // Get recent exam records
            $stmt = $db->query("
                SELECT 
                    e.exam_name,
                    e.exam_date,
                    c.class_name,
                    sub.subject_name,
                    e.total_marks,
                    COUNT(er.id) as students_attempted,
                    AVG(CASE WHEN er.marks IS NOT NULL THEN (er.marks / e.total_marks) * 100 END) as avg_percentage,
                    MAX(CASE WHEN er.marks IS NOT NULL THEN (er.marks / e.total_marks) * 100 END) as highest_percentage,
                    MIN(CASE WHEN er.marks IS NOT NULL THEN (er.marks / e.total_marks) * 100 END) as lowest_percentage
                FROM exams e
                LEFT JOIN classes c ON e.class_id = c.id
                LEFT JOIN subjects sub ON e.subject_id = sub.id
                LEFT JOIN exam_results er ON e.id = er.exam_id
                GROUP BY e.id
                ORDER BY e.exam_date DESC
                LIMIT 10
            ");
            $recent_exams = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            if ($recent_exams) {
                echo "<div style='overflow-x: auto;'>";
                echo "<table>";
                echo "<tr>";
                echo "<th>Exam Name</th>";
                echo "<th>Date</th>";
                echo "<th>Class</th>";
                echo "<th>Subject</th>";
                echo "<th>Students</th>";
                echo "<th>Avg %</th>";
                echo "<th>Highest %</th>";
                echo "<th>Lowest %</th>";
                echo "<th>Performance</th>";
                echo "</tr>";
                
                foreach ($recent_exams as $exam) {
                    $avg_pct = $exam['avg_percentage'] ? number_format($exam['avg_percentage'], 1) : 'N/A';
                    $high_pct = $exam['highest_percentage'] ? number_format($exam['highest_percentage'], 1) : 'N/A';
                    $low_pct = $exam['lowest_percentage'] ? number_format($exam['lowest_percentage'], 1) : 'N/A';
                    
                    $performance_badge = '';
                    if ($exam['avg_percentage']) {
                        if ($exam['avg_percentage'] >= 75) {
                            $performance_badge = "<span style='background: #4caf50; color: white; padding: 4px 8px; border-radius: 12px; font-size: 11px;'>Excellent</span>";
                        } elseif ($exam['avg_percentage'] >= 50) {
                            $performance_badge = "<span style='background: #ff9800; color: white; padding: 4px 8px; border-radius: 12px; font-size: 11px;'>Good</span>";
                        } else {
                            $performance_badge = "<span style='background: #f44336; color: white; padding: 4px 8px; border-radius: 12px; font-size: 11px;'>Needs Help</span>";
                        }
                    }
                    
                    echo "<tr>";
                    echo "<td>" . htmlspecialchars($exam['exam_name']) . "</td>";
                    echo "<td>" . date('M d, Y', strtotime($exam['exam_date'])) . "</td>";
                    echo "<td>" . htmlspecialchars($exam['class_name'] ?? 'N/A') . "</td>";
                    echo "<td>" . htmlspecialchars($exam['subject_name'] ?? 'N/A') . "</td>";
                    echo "<td>" . $exam['students_attempted'] . "</td>";
                    echo "<td>$avg_pct</td>";
                    echo "<td>$high_pct</td>";
                    echo "<td>$low_pct</td>";
                    echo "<td>$performance_badge</td>";
                    echo "</tr>";
                }
                
                echo "</table>";
                echo "</div>";
            } else {
                echo "<div class='no-data'>";
                echo "<span class='material-icons' style='font-size: 64px; opacity: 0.3;'>assignment</span>";
                echo "<h3>No Exam Records Found</h3>";
                echo "<p>No exam records available in the database.</p>";
                echo "</div>";
            }
            
        } catch (Exception $e) {
            echo "<div class='no-data'>";
            echo "<h3>Database Error</h3>";
            echo "<p>Error loading exam records: " . htmlspecialchars($e->getMessage()) . "</p>";
            echo "</div>";
        }
        ?>
    </div>

    <!-- Performance Trends Chart -->
    <div class="card">
        <h3>Performance Trends</h3>
        <div id="performanceChart" style="height: 300px; margin-top: 20px;"></div>
        
        <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
        <script>
        // Get chart data
        <?php
        try {
            // Get monthly performance data for chart
            $stmt = $db->query("
                SELECT 
                    DATE_FORMAT(e.exam_date, '%Y-%m') as month,
                    AVG(CASE WHEN er.marks IS NOT NULL AND e.total_marks > 0 THEN (er.marks / e.total_marks) * 100 END) as avg_performance,
                    COUNT(DISTINCT e.id) as exam_count
                FROM exams e
                LEFT JOIN exam_results er ON e.id = er.exam_id
                WHERE e.exam_date >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
                GROUP BY DATE_FORMAT(e.exam_date, '%Y-%m')
                ORDER BY month
            ");
            $chart_data = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            $months = [];
            $performances = [];
            $exam_counts = [];
            
            foreach ($chart_data as $data) {
                $months[] = date('M Y', strtotime($data['month'] . '-01'));
                $performances[] = $data['avg_performance'] ? round($data['avg_performance'], 1) : 0;
                $exam_counts[] = $data['exam_count'];
            }
            
            echo "const chartMonths = " . json_encode($months) . ";";
            echo "const chartPerformances = " . json_encode($performances) . ";";
            echo "const chartExamCounts = " . json_encode($exam_counts) . ";";
            
        } catch (Exception $e) {
            echo "const chartMonths = [];";
            echo "const chartPerformances = [];";
            echo "const chartExamCounts = [];";
        }
        ?>
        
        if (chartMonths.length > 0) {
            const ctx = document.createElement('canvas');
            document.getElementById('performanceChart').appendChild(ctx);
            
            new Chart(ctx, {
                type: 'line',
                data: {
                    labels: chartMonths,
                    datasets: [{
                        label: 'Average Performance (%)',
                        data: chartPerformances,
                        borderColor: '#1976d2',
                        backgroundColor: 'rgba(25, 118, 210, 0.1)',
                        tension: 0.4,
                        fill: true
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        y: {
                            beginAtZero: true,
                            max: 100,
                            title: {
                                display: true,
                                text: 'Performance (%)'
                            }
                        },
                        x: {
                            title: {
                                display: true,
                                text: 'Month'
                            }
                        }
                    },
                    plugins: {
                        legend: {
                            display: true,
                            position: 'top'
                        },
                        tooltip: {
                            callbacks: {
                                afterLabel: function(context) {
                                    const index = context.dataIndex;
                                    return `Exams conducted: ${chartExamCounts[index]}`;
                                }
                            }
                        }
                    }
                }
            });
        } else {
            document.getElementById('performanceChart').innerHTML = '<div style="text-align: center; padding: 60px; color: #666;"><span class="material-icons" style="font-size: 48px; opacity: 0.3;">show_chart</span><p>No performance trend data available</p></div>';
        }
        </script>
    </div>
</div>

<?php include 'includes/footer.php'; ?>