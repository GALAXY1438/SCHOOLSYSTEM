<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

// Check if user is logged in and is teacher
requireLogin();
requireRole('teacher');

// App Configuration guard: respect the Teacher App settings.
$teacher_app = app_config('teacher');
if (empty($teacher_app['enabled'])) {
    session_unset();
    session_destroy();
    redirect('teacher_login.php');
}
$app_name  = $teacher_app['name'] ?? 'Teacher Portal';
$app_color = $teacher_app['color'] ?? '#667eea';
$tf = function ($feature) { return app_feature_enabled('teacher', $feature); };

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
$page_subtitle = "Welcome, " . htmlspecialchars($_SESSION['full_name']);

include 'includes/teacher_material_header.php';
?>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            background: #f5f7fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        /* Header Section */
        .dashboard-header {
            background: linear-gradient(135deg, <?php echo htmlspecialchars($app_color); ?> 0%, #764ba2 100%);
            border-radius: 16px;
            padding: 40px;
            margin-bottom: 32px;
            color: white;
            box-shadow: 0 8px 24px rgba(102, 126, 234, 0.3);
            position: relative;
            z-index: 1;
        }
        
        .dashboard-header h1 {
            font-size: 32px;
            font-weight: 600;
            margin-bottom: 8px;
        }
        
        .dashboard-header p {
            font-size: 16px;
            opacity: 0.9;
        }
        
        /* Teacher Info Card */
        .teacher-info {
            background: white;
            border-radius: 12px;
            padding: 32px;
            margin-bottom: 32px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            border: 1px solid #e0e0e0;
        }
        
        .teacher-info h3 {
            font-size: 20px;
            font-weight: 600;
            color: #202124;
            margin-bottom: 24px;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        .teacher-info h3 .mi {
            color: #673ab7;
            font-size: 28px;
        }
        
        .info-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 24px;
        }
        
        .info-item {
            display: flex;
            align-items: flex-start;
            gap: 16px;
            padding: 20px;
            background: linear-gradient(135deg, #f8f9fa 0%, #ffffff 100%);
            border-radius: 12px;
            border-left: 4px solid #673ab7;
            box-shadow: 0 2px 4px rgba(0,0,0,0.05);
            transition: all 0.3s;
        }
        
        .info-item:hover {
            box-shadow: 0 4px 12px rgba(103, 58, 183, 0.15);
            transform: translateY(-2px);
        }
        
        .info-item .mi {
            font-size: 32px;
            color: #673ab7;
            flex-shrink: 0;
            background: #e8eaf6;
            padding: 12px;
            border-radius: 12px;
        }
        
        .info-item-content {
            flex: 1;
            min-width: 0;
        }
        
        .info-item-label {
            font-size: 12px;
            color: #5f6368;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 6px;
        }
        
        .info-item-value {
            font-size: 15px;
            color: #202124;
            font-weight: 500;
            word-wrap: break-word;
            line-height: 1.5;
        }
        
        /* Statistics Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 24px;
            margin-bottom: 32px;
        }
        
        .stat-card {
            background: white;
            border-radius: 16px;
            padding: 28px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.08);
            transition: all 0.3s;
            border: 1px solid #e0e0e0;
            position: relative;
            overflow: hidden;
        }
        
        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, #667eea 0%, #764ba2 100%);
        }
        
        .stat-card:hover {
            box-shadow: 0 8px 24px rgba(0,0,0,0.15);
            transform: translateY(-4px);
        }
        
        .stat-card.classes::before { background: linear-gradient(90deg, #2196f3 0%, #1976d2 100%); }
        .stat-card.students::before { background: linear-gradient(90deg, #4caf50 0%, #2e7d32 100%); }
        .stat-card.subjects::before { background: linear-gradient(90deg, #ff9800 0%, #f57c00 100%); }
        .stat-card.attendance::before { background: linear-gradient(90deg, #f44336 0%, #d32f2f 100%); }
        
        .stat-icon {
            width: 64px;
            height: 64px;
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 20px;
            color: white;
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        }
        
        .stat-card.classes .stat-icon { background: linear-gradient(135deg, #2196f3 0%, #1976d2 100%); }
        .stat-card.students .stat-icon { background: linear-gradient(135deg, #4caf50 0%, #2e7d32 100%); }
        .stat-card.subjects .stat-icon { background: linear-gradient(135deg, #ff9800 0%, #f57c00 100%); }
        .stat-card.attendance .stat-icon { background: linear-gradient(135deg, #f44336 0%, #d32f2f 100%); }
        
        .stat-icon .mi {
            font-size: 36px;
        }
        
        .stat-number {
            font-size: 40px;
            font-weight: 700;
            color: #202124;
            margin-bottom: 8px;
            line-height: 1;
        }
        
        .stat-label {
            font-size: 15px;
            color: #5f6368;
            font-weight: 500;
        }
        
        /* Quick Actions Section */
        .actions-section {
            background: white;
            border-radius: 16px;
            padding: 32px;
            margin-bottom: 32px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.08);
            border: 1px solid #e0e0e0;
        }
        
        .section-title {
            font-size: 22px;
            font-weight: 600;
            color: #202124;
            margin-bottom: 28px;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        .section-title .mi {
            color: #673ab7;
            font-size: 32px;
        }
        
        .actions-grid {
            display: grid;
            grid-template-columns: repeat(7, 1fr);
            gap: 20px;
        }
        
        .action-item {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 14px;
            padding: 28px 16px;
            background: linear-gradient(135deg, #ffffff 0%, #f8f9fa 100%);
            border-radius: 16px;
            text-decoration: none;
            color: #202124;
            transition: all 0.3s;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            border: 2px solid #e0e0e0;
            position: relative;
            overflow: hidden;
        }
        
        .action-item::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: #673ab7;
            transform: scaleX(0);
            transition: transform 0.3s;
        }
        
        .action-item:hover {
            box-shadow: 0 8px 20px rgba(103, 58, 183, 0.25);
            transform: translateY(-6px);
            border-color: #673ab7;
            background: linear-gradient(135deg, #f8f9fa 0%, #e8eaf6 100%);
        }
        
        .action-item:hover::before {
            transform: scaleX(1);
        }
        
        .action-item .mi {
            font-size: 44px;
            color: #673ab7;
            transition: all 0.3s;
        }
        
        .action-item:hover .mi {
            transform: scale(1.15);
            color: #5e35b1;
        }
        
        .action-item span {
            font-size: 14px;
            text-align: center;
            font-weight: 600;
            color: #202124;
        }
        
        /* Bottom Navigation - Mobile Only */
        .bottom-nav {
            display: none;
        }
        
        /* Mobile Responsive */
        @media (max-width: 768px) {
            .dashboard-header {
                padding: 24px;
                margin-bottom: 16px;
            }
            
            .dashboard-header h1 {
                font-size: 24px;
            }
            
            .dashboard-header p {
                font-size: 14px;
            }
            
            .teacher-info {
                display: none;
            }
            
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
                gap: 12px;
                margin-bottom: 16px;
            }
            
            .stat-card {
                padding: 16px;
            }
            
            .stat-icon {
                width: 40px;
                height: 40px;
            }
            
            .stat-icon .mi {
                font-size: 24px;
            }
            
            .stat-number {
                font-size: 24px;
            }
            
            .stat-label {
                font-size: 12px;
            }
            
            .actions-section {
                padding: 16px;
                margin-bottom: 16px;
            }
            
            .section-title {
                font-size: 16px;
                margin-bottom: 16px;
            }
            
            .actions-grid {
                grid-template-columns: repeat(3, 1fr);
                gap: 12px;
            }
            
            .action-item {
                padding: 16px 8px;
            }
            
            .action-item .mi {
                font-size: 28px;
            }
            
            .action-item span {
                font-size: 12px;
            }
            
            .bottom-nav {
                display: flex;
                position: fixed;
                bottom: 0;
                left: 0;
                right: 0;
                background: white;
                box-shadow: 0 -2px 8px rgba(0,0,0,0.1);
                justify-content: space-around;
                padding: 10px 0 14px 0;
                z-index: 1000;
            }
            
            .nav-item {
                display: flex;
                flex-direction: column;
                align-items: center;
                gap: 4px;
                padding: 4px 8px;
                text-decoration: none;
                color: #757575;
                transition: color 0.3s;
                flex: 1;
                max-width: 80px;
            }
            
            .nav-item.active {
                color: #673ab7;
            }
            
            .nav-item .mi {
                font-size: 24px;
            }
            
            .nav-item span {
                font-size: 10px;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Dashboard Header -->
        <div class="dashboard-header">
            <h1>Welcome, <?php echo htmlspecialchars($_SESSION['full_name']); ?></h1>
            <p>Your teaching dashboard - Manage classes, students, and assignments</p>
        </div>
        
        <!-- Teacher Information Card -->
        <?php if ($teacher): ?>
        <div class="teacher-info">
            <h3>
                <span class="mi mi-person"></span>
                Teacher Profile
            </h3>
            <div class="info-grid">
                <div class="info-item">
                    <span class="mi mi-badge"></span>
                    <div class="info-item-content">
                        <div class="info-item-label">Teacher ID</div>
                        <div class="info-item-value"><?php echo htmlspecialchars($teacher['teacher_id'] ?? 'Not assigned'); ?></div>
                    </div>
                </div>
                <div class="info-item">
                    <span class="mi mi-book"></span>
                    <div class="info-item-content">
                        <div class="info-item-label">Subjects Teaching</div>
                        <div class="info-item-value">
                            <?php 
                            if (!empty($assigned_subjects)) {
                                $subject_names = array_map(function($s) {
                                    return htmlspecialchars($s['subject_name']);
                                }, $assigned_subjects);
                                echo implode(', ', $subject_names);
                            } else {
                                echo 'No subjects assigned';
                            }
                            ?>
                        </div>
                    </div>
                </div>
                <div class="info-item">
                    <span class="mi mi-class"></span>
                    <div class="info-item-content">
                        <div class="info-item-label">Classes Assigned</div>
                        <div class="info-item-value">
                            <?php 
                            if (!empty($assigned_classes)) {
                                $class_names = array_map(function($c) {
                                    return htmlspecialchars($c['class_name']);
                                }, $assigned_classes);
                                echo implode(', ', $class_names);
                            } else {
                                echo 'No classes assigned';
                            }
                            ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- Statistics Cards -->
        <div class="stats-grid">
            <div class="stat-card classes">
                <div class="stat-icon">
                    <span class="mi mi-class"></span>
                </div>
                <div class="stat-number"><?php echo number_format($stats['my_classes']); ?></div>
                <div class="stat-label">My Classes</div>
            </div>
            
            <div class="stat-card students">
                <div class="stat-icon">
                    <span class="mi mi-groups"></span>
                </div>
                <div class="stat-number"><?php echo number_format($stats['my_students']); ?></div>
                <div class="stat-label">Students</div>
            </div>
            
            <div class="stat-card subjects">
                <div class="stat-icon">
                    <span class="mi mi-book"></span>
                </div>
                <div class="stat-number"><?php echo number_format($stats['my_subjects']); ?></div>
                <div class="stat-label">Subjects</div>
            </div>
            
            <div class="stat-card attendance">
                <div class="stat-icon">
                    <span class="mi mi-how_to_reg"></span>
                </div>
                <div class="stat-number"><?php echo number_format($stats['today_attendance']); ?></div>
                <div class="stat-label">Today</div>
            </div>
        </div>
        
        <!-- Quick Actions Section -->
        <div class="actions-section">
            <div class="section-title">
                <span class="mi mi-bolt"></span>
                Quick Actions
            </div>
            <div class="actions-grid">
                <?php if ($tf('classes')): ?>
                <a href="my_classes" class="action-item">
                    <span class="mi mi-class"></span>
                    <span>My Classes</span>
                </a>
                <?php endif; ?>
                <?php if ($tf('attendance')): ?>
                <a href="mark_attendance" class="action-item">
                    <span class="mi mi-how_to_reg"></span>
                    <span>Attendance</span>
                </a>
                <?php endif; ?>
                <?php if ($tf('assignments')): ?>
                <a href="teacher_homework" class="action-item">
                    <span class="mi mi-assignment"></span>
                    <span>Homework</span>
                </a>
                <?php endif; ?>
                <?php if ($tf('grades')): ?>
                <a href="grades" class="action-item">
                    <span class="mi mi-grade"></span>
                    <span>Exams &amp; Grades</span>
                </a>
                <?php endif; ?>
                <?php if ($tf('notifications')): ?>
                <a href="teacher_post_notification" class="action-item">
                    <span class="mi mi-notifications_active"></span>
                    <span>Post Notification</span>
                </a>
                <?php endif; ?>
                <?php if ($tf('timetable')): ?>
                <a href="my_timetable" class="action-item">
                    <span class="mi mi-schedule"></span>
                    <span>Timetable</span>
                </a>
                <?php endif; ?>
                <?php if ($tf('chat')): ?>
                <a href="teacher_parent_chat" class="action-item">
                    <span class="mi mi-chat"></span>
                    <span>Parent Chat</span>
                </a>
                <?php endif; ?>
                <?php if ($tf('reports')): ?>
                <a href="teacher_reports" class="action-item">
                    <span class="mi mi-assessment"></span>
                    <span>Reports</span>
                </a>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Announcements Widget -->
        <?php if ($tf('notifications')): ?>
        <?php include 'includes/announcements_widget.php'; ?>
        <?php endif; ?>
    </div>
    
    <!-- Material Bottom Navigation -->
    <?php include 'includes/teacher_bottom_nav.php'; ?>
</body>
</html>
