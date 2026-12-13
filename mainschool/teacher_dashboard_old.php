<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

// Check if user is logged in and is teacher
requireLogin();
requireRole('teacher');

$db = (new Database())->connect();

// Get teacher information
$teacher_query = "SELECT t.*, u.full_name, u.email FROM teachers t 
                  JOIN users u ON t.user_id = u.id 
                  WHERE t.user_id = :user_id";
$stmt = $db->prepare($teacher_query);
$stmt->execute([':user_id' => $_SESSION['user_id']]);
$teacher = $stmt->fetch();

// Get teacher's assigned subjects
$assigned_subjects = [];
if ($teacher) {
    $stmt = $db->prepare("
        SELECT DISTINCT s.subject_name, s.subject_code
        FROM teacher_subject_assignments tsa
        JOIN subjects s ON tsa.subject_id = s.id
        WHERE tsa.teacher_id = ? AND tsa.is_active = TRUE
        ORDER BY s.subject_name
    ");
    $stmt->execute([$teacher['id']]);
    $assigned_subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Get teacher's assigned classes
$assigned_classes = [];
if ($teacher) {
    $stmt = $db->prepare("
        SELECT DISTINCT c.class_name, c.grade_level
        FROM teacher_subject_assignments tsa
        JOIN classes c ON tsa.class_id = c.id
        WHERE tsa.teacher_id = ? AND tsa.is_active = TRUE
        ORDER BY c.class_name
    ");
    $stmt->execute([$teacher['id']]);
    $assigned_classes = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Get dashboard statistics for this teacher
$stats = [];

// Classes assigned to this teacher (from teacher_subject_assignments)
$stmt = $db->prepare("SELECT COUNT(DISTINCT class_id) as count FROM teacher_subject_assignments WHERE teacher_id = ? AND is_active = TRUE");
$stmt->execute([$teacher['id'] ?? 0]);
$stats['my_classes'] = $stmt->fetch()['count'];

// Students in teacher's assigned classes
$stmt = $db->prepare("
    SELECT COUNT(DISTINCT s.id) as count 
    FROM students s 
    JOIN teacher_subject_assignments tsa ON s.class_id = tsa.class_id 
    WHERE tsa.teacher_id = ? AND tsa.is_active = TRUE AND s.status = 'active'
");
$stmt->execute([$teacher['id'] ?? 0]);
$stats['my_students'] = $stmt->fetch()['count'];

// Subjects taught by this teacher (from teacher_subject_assignments)
$stmt = $db->prepare("SELECT COUNT(DISTINCT subject_id) as count FROM teacher_subject_assignments WHERE teacher_id = ? AND is_active = TRUE");
$stmt->execute([$teacher['id'] ?? 0]);
$stats['my_subjects'] = $stmt->fetch()['count'];

// Today's attendance marked
$stmt = $db->prepare("
    SELECT COUNT(*) as count 
    FROM attendance a
    JOIN students s ON a.student_id = s.id
    JOIN teacher_subject_assignments tsa ON s.class_id = tsa.class_id
    WHERE tsa.teacher_id = ? 
    AND tsa.is_active = TRUE
    AND DATE(a.attendance_date) = CURDATE()
");
$stmt->execute([$teacher['id'] ?? 0]);
$stats['today_attendance'] = $stmt->fetch()['count'];

$page_title = "Dashboard";

// Include header with navigation
include 'includes/header.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $page_title; ?> - SMS</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            -webkit-tap-highlight-color: transparent;
        }
        
        body {
            font-family: 'Roboto', sans-serif;
            background: #f5f7fa;
            color: #1a1a1a;
            padding-bottom: 80px;
        }
        
        /* App Header */
        .app-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 16px 20px 24px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            position: sticky;
            top: 0;
            z-index: 100;
        }
        
        .header-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 16px;
        }
        
        .header-title {
            font-size: 24px;
            font-weight: 600;
        }
        
        .header-actions {
            display: flex;
            gap: 8px;
        }
        
        .icon-btn {
            background: rgba(255,255,255,0.2);
            border: none;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.3s;
            color: white;
        }
        
        .icon-btn:active {
            background: rgba(255,255,255,0.3);
            transform: scale(0.95);
        }
        
        .welcome-text {
            font-size: 14px;
            opacity: 0.95;
            font-weight: 400;
        }
        
        /* Container */
        .container {
            max-width: 100%;
            padding: 20px;
        }
        
        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 16px;
            margin-bottom: 24px;
        }
        
        .stat-card {
            background: white;
            border-radius: 20px;
            padding: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.06);
            transition: all 0.3s;
            position: relative;
            overflow: hidden;
        }
        
        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 100px;
            height: 100px;
            border-radius: 50%;
            opacity: 0.1;
            transform: translate(30%, -30%);
        }
        
        .stat-card.classes::before { background: #f093fb; }
        .stat-card.students::before { background: #4facfe; }
        .stat-card.subjects::before { background: #43e97b; }
        .stat-card.attendance::before { background: #fa709a; }
        
        .stat-card:active {
            transform: scale(0.98);
        }
        
        .stat-icon {
            width: 48px;
            height: 48px;
            border-radius: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 12px;
            font-size: 24px;
            color: white;
        }
        
        .stat-card.classes .stat-icon { background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%); }
        .stat-card.students .stat-icon { background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%); }
        .stat-card.subjects .stat-icon { background: linear-gradient(135deg, #43e97b 0%, #38f9d7 100%); }
        .stat-card.attendance .stat-icon { background: linear-gradient(135deg, #fa709a 0%, #fee140 100%); }
        
        .stat-number {
            font-size: 28px;
            font-weight: 700;
            color: #1a1a1a;
            margin-bottom: 4px;
        }
        
        .stat-label {
            font-size: 13px;
            color: #6b7280;
            font-weight: 500;
        }
        
        /* Section */
        .section {
            background: white;
            border-radius: 20px;
            padding: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.06);
            margin-bottom: 20px;
        }
        
        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 16px;
        }
        
        .section h2 {
            font-size: 18px;
            font-weight: 600;
            color: #1a1a1a;
        }
        
        .see-all {
            color: #667eea;
            font-size: 14px;
            font-weight: 500;
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 4px;
        }
        
        /* Quick Actions */
        .quick-actions {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 12px;
        }
        
        .action-btn {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 8px;
            padding: 16px 12px;
            background: #f8f9fa;
            border: none;
            border-radius: 16px;
            text-decoration: none;
            color: #1a1a1a;
            transition: all 0.3s;
            font-size: 12px;
            font-weight: 500;
            text-align: center;
        }
        
        .action-btn:active {
            transform: scale(0.95);
            background: #e9ecef;
        }
        
        .action-btn .material-icons {
            font-size: 28px;
            color: #667eea;
        }
        
        /* Teacher Info Card */
        .teacher-info {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 20px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 4px 20px rgba(102, 126, 234, 0.3);
        }
        
        .teacher-info h3 {
            font-size: 16px;
            margin-bottom: 12px;
            font-weight: 600;
        }
        
        .info-row {
            display: flex;
            align-items: flex-start;
            gap: 8px;
            margin-bottom: 8px;
            font-size: 13px;
            opacity: 0.95;
        }
        
        .info-row .material-icons {
            font-size: 18px;
            margin-top: 1px;
        }
        
        .info-row strong {
            font-weight: 600;
        }
        
        /* Bottom Navigation */
        .bottom-nav {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            background: white;
            box-shadow: 0 -2px 10px rgba(0,0,0,0.1);
            display: flex;
            justify-content: space-around;
            padding: 8px 4px 12px;
            z-index: 1000;
            border-top: 1px solid #e8e8e8;
        }
        
        .nav-item {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 4px;
            padding: 6px 8px;
            text-decoration: none;
            color: #9ca3af;
            transition: all 0.3s;
            border-radius: 12px;
            flex: 1;
            max-width: 80px;
        }
        
        .nav-item.active {
            color: #667eea;
        }
        
        .nav-item:active {
            background: rgba(102, 126, 234, 0.1);
            transform: scale(0.95);
        }
        
        .nav-item .material-icons {
            font-size: 26px;
        }
        
        .nav-item span {
            font-size: 11px;
            font-weight: 500;
            white-space: nowrap;
        }
        
        /* Logout Button */
        .logout-btn {
            background: rgba(255,255,255,0.2);
            color: white;
            border: none;
            padding: 8px 16px;
            border-radius: 20px;
            cursor: pointer;
            font-size: 13px;
            display: flex;
            align-items: center;
            gap: 6px;
            transition: all 0.3s;
            font-weight: 500;
        }
        
        .logout-btn:active {
            background: rgba(255,255,255,0.3);
            transform: scale(0.95);
        }
        
        .logout-btn .material-icons {
            font-size: 18px;
        }
        
        /* Desktop View */
        @media (min-width: 769px) {
            body {
                padding-bottom: 0;
            }
            
            .container {
                max-width: 1200px;
                margin: 0 auto;
                padding: 32px 24px;
            }
            
            .stats-grid {
                grid-template-columns: repeat(4, 1fr);
                gap: 24px;
            }
            
            .quick-actions {
                grid-template-columns: repeat(4, 1fr);
                gap: 16px;
            }
            
            .bottom-nav {
                display: none;
            }
            
            .app-header {
                position: relative;
                padding: 24px;
            }
            
            .header-top {
                max-width: 1200px;
                margin: 0 auto;
            }
            
            .icon-btn:hover {
                background: rgba(255,255,255,0.3);
            }
            
            .stat-card:hover {
                transform: translateY(-4px);
                box-shadow: 0 8px 20px rgba(0,0,0,0.12);
            }
            
            .action-btn:hover {
                background: #e9ecef;
                transform: translateY(-2px);
            }
        }
        
        /* Mobile Optimizations */
        @media (max-width: 768px) {
            .app-header {
                padding: 12px 16px 20px;
            }
            
            .header-title {
                font-size: 20px;
            }
            
            .container {
                padding: 16px;
            }
            
            .stats-grid {
                gap: 12px;
            }
            
            .stat-card {
                padding: 16px;
            }
            
            .stat-number {
                font-size: 24px;
            }
            
            .section {
                padding: 16px;
            }
        }
    </style>
</head>
<body>
    <!-- App Header -->
    <div class="app-header">
        <div class="header-top">
            <div>
                <div class="header-title">Dashboard</div>
                <div class="welcome-text">Welcome, <?php echo htmlspecialchars($_SESSION['full_name']); ?></div>
            </div>
            <div class="header-actions">
                <button class="icon-btn" onclick="window.location.href='notifications.php'" title="Notifications">
                    <span class="material-icons">notifications</span>
                </button>
                <button class="icon-btn" onclick="if(confirm('Are you sure you want to logout?')) window.location.href='logout.php'" title="Logout">
                    <span class="material-icons">logout</span>
                </button>
            </div>
        </div>
    </div>
    
    <div class="container">
        <!-- Teacher Information -->
        <?php if ($teacher): ?>
        <div class="teacher-info">
            <h3>Teacher Information</h3>
            <div class="info-row">
                <span class="material-icons">badge</span>
                <div><strong>ID:</strong> <?php echo htmlspecialchars($teacher['teacher_id'] ?? 'Not assigned'); ?></div>
            </div>
            <div class="info-row">
                <span class="material-icons">book</span>
                <div><strong>Subjects:</strong> 
                    <?php 
                    if (!empty($assigned_subjects)) {
                        $subject_names = array_map(function($s) {
                            return htmlspecialchars($s['subject_name']);
                        }, $assigned_subjects);
                        echo implode(', ', $subject_names);
                    } else {
                        echo 'No subjects assigned yet';
                    }
                    ?>
                </div>
            </div>
            <div class="info-row">
                <span class="material-icons">class</span>
                <div><strong>Classes:</strong> 
                    <?php 
                    if (!empty($assigned_classes)) {
                        $class_names = array_map(function($c) {
                            return htmlspecialchars($c['class_name']);
                        }, $assigned_classes);
                        echo implode(', ', $class_names);
                    } else {
                        echo 'No classes assigned yet';
                    }
                    ?>
                </div>
            </div>
            <div class="info-row">
                <span class="material-icons">email</span>
                <div><?php echo htmlspecialchars($teacher['email']); ?></div>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- Statistics Cards -->
        <div class="stats-grid">
            <div class="stat-card classes">
                <div class="stat-icon">
                    <span class="material-icons">class</span>
                </div>
                <div class="stat-number"><?php echo number_format($stats['my_classes']); ?></div>
                <div class="stat-label">My Classes</div>
            </div>
            
            <div class="stat-card students">
                <div class="stat-icon">
                    <span class="material-icons">groups</span>
                </div>
                <div class="stat-number"><?php echo number_format($stats['my_students']); ?></div>
                <div class="stat-label">My Students</div>
            </div>
            
            <div class="stat-card subjects">
                <div class="stat-icon">
                    <span class="material-icons">book</span>
                </div>
                <div class="stat-number"><?php echo number_format($stats['my_subjects']); ?></div>
                <div class="stat-label">Subjects</div>
            </div>
            
            <div class="stat-card attendance">
                <div class="stat-icon">
                    <span class="material-icons">how_to_reg</span>
                </div>
                <div class="stat-number"><?php echo number_format($stats['today_attendance']); ?></div>
                <div class="stat-label">Today</div>
            </div>
        </div>
        
        <!-- Quick Actions -->
        <div class="section">
            <div class="section-header">
                <h2>Quick Actions</h2>
            </div>
            <div class="quick-actions">
                <a href="my_classes.php" class="action-btn">
                    <span class="material-icons">class</span>
                    <span>Classes</span>
                </a>
                <a href="teacher_assignments.php" class="action-btn">
                    <span class="material-icons">assignment</span>
                    <span>Assignments</span>
                </a>
                <a href="mark_attendance.php" class="action-btn">
                    <span class="material-icons">how_to_reg</span>
                    <span>Attendance</span>
                </a>
                <a href="enter_grades.php" class="action-btn">
                    <span class="material-icons">grade</span>
                    <span>Grades</span>
                </a>
                <a href="my_timetable.php" class="action-btn">
                    <span class="material-icons">schedule</span>
                    <span>Timetable</span>
                </a>
                <a href="student_reports.php" class="action-btn">
                    <span class="material-icons">assessment</span>
                    <span>Reports</span>
                </a>
            </div>
        </div>
        
        <!-- Announcements Widget -->
        <?php include 'includes/announcements_widget.php'; ?>
    </div>
    
    <!-- Bottom Navigation (Mobile) -->
    <div class="bottom-nav">
        <a href="teacher_dashboard.php" class="nav-item active">
            <span class="material-icons">home</span>
            <span>Home</span>
        </a>
        <a href="my_classes.php" class="nav-item">
            <span class="material-icons">class</span>
            <span>Classes</span>
        </a>
        <a href="mark_attendance.php" class="nav-item">
            <span class="material-icons">how_to_reg</span>
            <span>Attendance</span>
        </a>
        <a href="teacher_assignments.php" class="nav-item">
            <span class="material-icons">assignment</span>
            <span>Tasks</span>
        </a>
        <a href="my_account.php" class="nav-item">
            <span class="material-icons">person</span>
            <span>Profile</span>
        </a>
    </div>
</body>
</html>