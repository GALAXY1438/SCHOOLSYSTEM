<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

// Check if user is logged in and is parent
requireLogin();
requireRole('parent');

$db = (new Database())->connect();

// Get parent information
$parent_query = "SELECT p.*, u.full_name, u.email FROM parents p 
                 JOIN users u ON p.user_id = u.id 
                 WHERE p.user_id = :user_id";
$stmt = $db->prepare($parent_query);
$stmt->execute([':user_id' => $_SESSION['user_id']]);
$parent = $stmt->fetch();

// Get children information
$children_query = "SELECT s.*, sp.relationship, c.class_name 
                   FROM students s 
                   JOIN student_parents sp ON s.id = sp.student_id 
                   LEFT JOIN classes c ON s.class_id = c.id
                   WHERE sp.parent_id = :parent_id AND s.status = 'active'";
$stmt = $db->prepare($children_query);
$stmt->execute([':parent_id' => $parent['id'] ?? 0]);
$children = $stmt->fetchAll();

// Get dashboard statistics
$stats = [];
$stats['total_children'] = count($children);

// Get recent attendance for all children
$recent_attendance = [];
if (!empty($children)) {
    $child_ids = array_column($children, 'id');
    $placeholders = str_repeat('?,', count($child_ids) - 1) . '?';
    
    $attendance_query = "SELECT a.*, s.first_name, s.last_name 
                        FROM attendance a 
                        JOIN students s ON a.student_id = s.id 
                        WHERE a.student_id IN ($placeholders) 
                        ORDER BY a.attendance_date DESC LIMIT 10";
    $stmt = $db->prepare($attendance_query);
    $stmt->execute($child_ids);
    $recent_attendance = $stmt->fetchAll();
}

$page_title = "Dashboard";

// Don't include the old header with sidebar
// include 'includes/header.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title><?php echo $page_title; ?> - SMS</title>

    <!-- PWA Meta Tags -->
    <meta name="description" content="Parent Portal - Monitor your children's progress, attendance, fees and more">
    <meta name="theme-color" media="(prefers-color-scheme: light)" content="#ffffff">
    <meta name="theme-color" media="(prefers-color-scheme: dark)" content="#141414">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="Parent Portal">

    <!-- PWA Manifest -->
    <link rel="manifest" href="manifest-parent.json">

    <!-- Icons -->
    <link rel="icon" type="image/png" sizes="32x32" href="assets/images/favicon-32x32.png">
    <link rel="apple-touch-icon" href="assets/images/apple-touch-icon.png">

    <!-- Service Worker Registration -->
    <script>
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', function () {
                navigator.serviceWorker.register('service-worker.js', { scope: './' })
                    .catch(function (err) { console.log('SW registration failed', err); });
            });
        }
    </script>

    <link href="assets/css/material-icons.css?v=1" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            -webkit-tap-highlight-color: transparent;
        }
        
        html, body {
            max-width: 100vw;
            overflow-x: hidden;
            font-family: 'Roboto', sans-serif;
            background: #f5f5f5;
            color: #202124;
        }
        
        body {
            padding-bottom: 80px;
        }
        
        .header {
            background: linear-gradient(135deg, #ff6f00 0%, #ff9800 100%);
            color: white;
            padding: 20px 16px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }
        
        .header-content {
            max-width: 1200px;
            margin: 0 auto;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .header h1 {
            font-size: 24px;
            font-weight: 600;
        }
        
        .header-subtitle {
            font-size: 14px;
            opacity: 0.9;
            margin-top: 4px;
        }
        
        .user-info {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        .user-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.2);
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
            font-size: 16px;
        }
        
        .logout-btn {
            background: rgba(255,255,255,0.2);
            color: white;
            border: none;
            padding: 10px 16px;
            border-radius: 24px;
            cursor: pointer;
            font-size: 14px;
            display: flex;
            align-items: center;
            gap: 6px;
            transition: all 0.2s;
            font-weight: 500;
        }
        
        .logout-btn:hover {
            background: rgba(255,255,255,0.3);
            transform: translateY(-1px);
        }
        
        .container {
            max-width: 100%;
            margin: 0 auto;
            padding: 20px 16px;
            width: 100%;
            overflow-x: hidden;
        }
        
        .children-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 16px;
            margin-bottom: 24px;
            width: 100%;
        }
        
        .child-card {
            background: white;
            border-radius: 16px;
            padding: 20px;
            box-shadow: 0 2px 12px rgba(0,0,0,0.08);
            transition: all 0.3s;
            border: 1px solid #f0f0f0;
        }
        
        .child-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 24px rgba(255, 111, 0, 0.15);
            border-color: #ff9800;
        }
        
        .child-header {
            display: flex;
            align-items: center;
            gap: 16px;
            margin-bottom: 16px;
        }
        
        .child-avatar {
            width: 56px;
            height: 56px;
            border-radius: 16px;
            background: linear-gradient(135deg, #ff6f00 0%, #ff9800 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 22px;
            font-weight: 600;
            box-shadow: 0 4px 12px rgba(255, 111, 0, 0.3);
        }
        
        .child-info h3 {
            font-size: 18px;
            font-weight: 600;
            margin-bottom: 4px;
            color: #202124;
        }
        
        .child-info p {
            font-size: 13px;
            color: #5f6368;
        }
        
        .child-details {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
            margin-bottom: 16px;
        }
        
        .detail-item {
            font-size: 14px;
        }
        
        .detail-label {
            color: #5f6368;
            margin-bottom: 2px;
        }
        
        .detail-value {
            font-weight: 500;
            color: #202124;
        }
        
        .child-actions {
            display: flex;
            gap: 8px;
        }
        
        .action-btn {
            flex: 1;
            padding: 12px 14px;
            background: #f8f9fa;
            border: 1px solid #e0e0e0;
            border-radius: 8px;
            text-decoration: none;
            color: #202124;
            font-size: 13px;
            font-weight: 500;
            text-align: center;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
        }
        
        .action-btn:hover {
            background: #fff3e0;
            border-color: #ff9800;
            transform: translateY(-1px);
        }
        
        .action-btn:active {
            transform: scale(0.98);
        }
        
        .section {
            background: white;
            border-radius: 16px;
            padding: 24px;
            box-shadow: 0 2px 12px rgba(0,0,0,0.08);
            margin-bottom: 24px;
            border: 1px solid #f0f0f0;
        }
        
        .section h2 {
            font-size: 20px;
            font-weight: 600;
            margin-bottom: 20px;
            color: #202124;
        }
        
        .attendance-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 0;
            border-bottom: 1px solid #e0e0e0;
        }
        
        .attendance-item:last-child {
            border-bottom: none;
        }
        
        .attendance-status {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 16px;
            color: white;
        }
        
        .attendance-status.present { background: #4caf50; }
        .attendance-status.absent { background: #f44336; }
        .attendance-status.late { background: #ff9800; }
        .attendance-status.excused { background: #2196f3; }
        
        .attendance-content {
            flex: 1;
        }
        
        .attendance-student {
            font-size: 14px;
            font-weight: 500;
            color: #202124;
            margin-bottom: 2px;
        }
        
        .attendance-date {
            font-size: 12px;
            color: #5f6368;
        }
        
        .quick-actions {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 16px;
            width: 100%;
        }
        
        .quick-action-btn {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 16px;
            background: white;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            text-decoration: none;
            color: #202124;
            transition: all 0.3s;
            font-size: 14px;
            font-weight: 500;
        }
        
        .quick-action-btn:hover {
            border-color: #ff9800;
            background: #fff3e0;
        }
        
        .quick-action-btn .material-icons {
            color: #ff9800;
        }
        
        /* Mobile Quick Actions */
        .mobile-quick-actions {
            display: none;
            background: white;
            border-radius: 16px;
            padding: 20px 12px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            margin-bottom: 20px;
            width: 100%;
            max-width: 100%;
            overflow: hidden;
            box-sizing: border-box;
        }
        
        .mobile-quick-actions h3 {
            font-size: 16px;
            font-weight: 600;
            margin-bottom: 20px;
            color: #202124;
            text-align: left;
            padding-left: 4px;
        }
        
        .mobile-actions-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(70px, 80px));
            gap: 20px 8px;
            width: 100%;
            padding: 0;
            margin: 0;
            justify-content: start;
        }
        
        .mobile-action-item {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 8px;
            text-decoration: none;
            color: #202124;
            padding: 0;
            border-radius: 12px;
            transition: all 0.2s;
        }
        
        .mobile-action-item:active {
            transform: scale(0.9);
        }
        
        .mobile-action-icon {
            width: 64px;
            height: 64px;
            border-radius: 18px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, #ff6f00 0%, #ff9800 100%);
            color: white;
            flex-shrink: 0;
            box-shadow: 0 4px 12px rgba(255, 111, 0, 0.3);
            transition: all 0.2s;
        }
        
        .mobile-action-item:active .mobile-action-icon {
            transform: scale(0.9);
            box-shadow: 0 2px 8px rgba(255, 111, 0, 0.3);
        }
        
        .mobile-action-icon .material-icons {
            font-size: 30px;
        }
        
        .mobile-action-label {
            font-size: 12px;
            font-weight: 500;
            text-align: center;
            line-height: 1.3;
            color: #5f6368;
            width: 100%;
        }
        
        /* Mobile Bottom Navigation */
        .mobile-bottom-nav {
            display: none;
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            background: white;
            box-shadow: 0 -2px 8px rgba(0,0,0,0.1);
            z-index: 1000;
        }
        
        .mobile-nav-items {
            display: flex;
            justify-content: space-around;
            align-items: center;
            padding: 8px 0;
        }
        
        .mobile-nav-item {
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 4px;
            padding: 8px;
            text-decoration: none;
            color: #5f6368;
            font-size: 12px;
            transition: all 0.2s;
        }
        
        .mobile-nav-item.active {
            color: #ff9800;
        }
        
        .mobile-nav-item .material-icons {
            font-size: 24px;
        }
        
        /* Mobile Responsive */
        @media (max-width: 768px) {
            .header h1 {
                font-size: 22px;
            }
            
            .header-subtitle {
                font-size: 13px;
            }
            
            .container {
                padding: 16px;
            }
            
            .mobile-quick-actions {
                display: block;
                margin-bottom: 20px;
            }
            
            .children-grid {
                grid-template-columns: 1fr;
            }
            
            .child-details {
                grid-template-columns: 1fr;
            }
            
            .child-actions {
                flex-direction: column;
            }
            
            .action-btn {
                width: 100%;
            }
            
            /* Hide desktop quick actions section on mobile */
            .section .quick-actions {
                display: none;
            }
        }
        
        /* Desktop */
        @media (min-width: 769px) {
            body {
                padding-bottom: 0;
            }
            
            .container {
                max-width: 1200px;
                padding: 32px 24px;
            }
            
            .children-grid {
                grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
                gap: 24px;
            }
            
            .mobile-quick-actions {
                display: none;
            }
        }

        /* Compact monochrome layout */
        .header {
            background: var(--mono-solid) !important;
            background-image: none !important;
            color: var(--mono-on-solid) !important;
            padding: 14px 16px !important;
            box-shadow: none !important;
        }
        .header h1 { font-size: 20px !important; font-weight: 600 !important; color: var(--mono-on-solid) !important; }
        .header-subtitle { font-size: 12.5px !important; color: var(--mono-on-solid) !important; opacity: .8 !important; margin-top: 1px !important; }
        .user-avatar { width: 34px !important; height: 34px !important; background: rgba(255,255,255,.16) !important; }
        .section {
            background: var(--mono-surface) !important;
            border: 1px solid var(--mono-border) !important;
            border-radius: 10px !important;
            padding: 14px 16px !important;
            box-shadow: none !important;
            margin-bottom: 12px !important;
        }
        .section h2 { font-size: 14px !important; font-weight: 600 !important; color: var(--mono-text) !important; margin-bottom: 8px !important; }
        .attendance-item { padding: 8px 0 !important; border-color: var(--mono-border) !important; }
        .children-grid { gap: 10px !important; }
    </style>

    <script>
    /* PWA Protection */
    (function() {
        const isPWA = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
        if (!isPWA) return;
        document.addEventListener('contextmenu', function(e) { e.preventDefault(); return false; }, true);
        document.addEventListener('keydown', function(e) {
            if (e.key === 'F12' || (e.ctrlKey && e.shiftKey && ['I','i','J','j','C','c'].includes(e.key)) || (e.ctrlKey && ['U','u'].includes(e.key))) {
                e.preventDefault(); e.stopPropagation(); return false;
            }
        }, true);
        document.addEventListener('selectstart', function(e) {
            if (e.target.tagName === 'INPUT' || e.target.tagName === 'TEXTAREA') return;
            e.preventDefault();
        });
    })();
    </script>

    <link rel="stylesheet" href="assets/css/mono-theme.css?v=7">
    <script src="assets/js/theme.js?v=1" defer></script>
    <script>
        (function() {
            var t = localStorage.getItem('sms_theme') || 'light';
            document.documentElement.classList.add('theme-booting');
            document.documentElement.setAttribute('data-theme', t);
        })();
    </script>
</head>
<body>
    <div class="header">
        <div class="header-content">
            <div>
                <h1>Dashboard</h1>
                <div class="header-subtitle">Welcome, <?php echo htmlspecialchars($_SESSION['full_name']); ?></div>
            </div>
            <div class="user-info">
                <button class="mono-theme-toggle" onclick="toggleTheme()" id="themeToggleBtn" title="Switch theme" aria-label="Switch theme"
                        style="position:static;box-shadow:none;margin-right:8px;">
                    <span class="material-icons" id="themeIcon">dark_mode</span>
                </button>
                <a href="logout.php" class="logout-btn">
                    <span class="material-icons">logout</span>
                    <span>Logout</span>
                </a>
            </div>
        </div>
    </div>
    
    <div class="container">
        <!-- Mobile Quick Actions (Mobile Only) -->
        <div class="mobile-quick-actions">
            <h3>Quick Actions</h3>
            <div class="mobile-actions-grid">
                <a href="my_children.php" class="mobile-action-item">
                    <div class="mobile-action-icon">
                        <span class="material-icons">groups</span>
                    </div>
                    <span class="mobile-action-label">My Children</span>
                </a>
                <a href="parent_view_results.php?student_id=<?php echo $children[0]['id'] ?? 0; ?>" class="mobile-action-item">
                    <div class="mobile-action-icon">
                        <span class="material-icons">assessment</span>
                    </div>
                    <span class="mobile-action-label">Results</span>
                </a>
                <a href="parent_assignments.php" class="mobile-action-item">
                    <div class="mobile-action-icon">
                        <span class="material-icons">assignment</span>
                    </div>
                    <span class="mobile-action-label">Homework</span>
                </a>
                <a href="parent_notifications.php" class="mobile-action-item">
                    <div class="mobile-action-icon">
                        <span class="material-icons">notifications</span>
                    </div>
                    <span class="mobile-action-label">Notifications</span>
                </a>
                <a href="all_attendance.php" class="mobile-action-item">
                    <div class="mobile-action-icon">
                        <span class="material-icons">how_to_reg</span>
                    </div>
                    <span class="mobile-action-label">Attendance</span>
                </a>
                <a href="fee_statements.php" class="mobile-action-item">
                    <div class="mobile-action-icon">
                        <span class="material-icons">receipt</span>
                    </div>
                    <span class="mobile-action-label">Fees</span>
                </a>
                <a href="view_announcements.php" class="mobile-action-item">
                    <div class="mobile-action-icon">
                        <span class="material-icons">campaign</span>
                    </div>
                    <span class="mobile-action-label">Announcements</span>
                </a>
                <a href="parent_chat.php" class="mobile-action-item">
                    <div class="mobile-action-icon" style="background: linear-gradient(135deg, #9c27b0 0%, #7b1fa2 100%);">
                        <span class="material-icons">chat</span>
                    </div>
                    <span class="mobile-action-label">Chat</span>
                </a>
                <a href="school_resources_view.php" class="mobile-action-item">
                    <div class="mobile-action-icon" style="background: linear-gradient(135deg, #1976d2 0%, #1565c0 100%);">
                        <span class="material-icons">library_books</span>
                    </div>
                    <span class="mobile-action-label">School Resources</span>
                </a>
                <a href="contact_teachers.php" class="mobile-action-item">
                    <div class="mobile-action-icon">
                        <span class="material-icons">mail</span>
                    </div>
                    <span class="mobile-action-label">Contact</span>
                </a>
                <a href="profile.php" class="mobile-action-item">
                    <div class="mobile-action-icon">
                        <span class="material-icons">person</span>
                    </div>
                    <span class="mobile-action-label">Profile</span>
                </a>
            </div>
        </div>
        
        <!-- Children Cards -->
        <?php if (!empty($children)): ?>
        <div class="children-grid">
            <?php foreach ($children as $child): ?>
            <div class="child-card">
                <div class="child-header">
                    <div class="child-avatar">
                        <?php echo strtoupper(substr($child['first_name'], 0, 1) . substr($child['last_name'], 0, 1)); ?>
                    </div>
                    <div class="child-info">
                        <h3><?php echo htmlspecialchars($child['first_name'] . ' ' . $child['last_name']); ?></h3>
                        <p><?php echo htmlspecialchars($child['relationship']); ?></p>
                    </div>
                </div>
                
                <div class="child-details">
                    <div class="detail-item">
                        <div class="detail-label">Admission Number</div>
                        <div class="detail-value"><?php echo htmlspecialchars($child['admission_number']); ?></div>
                    </div>
                    <div class="detail-item">
                        <div class="detail-label">Class</div>
                        <div class="detail-value"><?php echo htmlspecialchars($child['class_name'] ?? 'Not assigned'); ?></div>
                    </div>
                    <div class="detail-item">
                        <div class="detail-label">Status</div>
                        <div class="detail-value"><?php echo ucfirst(htmlspecialchars($child['status'])); ?></div>
                    </div>
                    <div class="detail-item">
                        <div class="detail-label">Age</div>
                        <div class="detail-value"><?php echo $child['date_of_birth'] ? calculateAge($child['date_of_birth']) . ' years' : 'N/A'; ?></div>
                    </div>
                </div>
                
                <div class="child-actions">
                    <a href="parent_view_results.php?student_id=<?php echo $child['id']; ?>" class="action-btn" style="background: #e3f2fd; border-color: #2196f3; color: #1976d2; font-weight: 500;">
                        <span class="material-icons" style="font-size: 14px; vertical-align: middle;">assessment</span>
                        Results
                    </a>
                    <a href="child_attendance.php?id=<?php echo $child['id']; ?>" class="action-btn">Attendance</a>
                    <a href="fee_statements.php" class="action-btn">Fees</a>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php else: ?>
        <div class="section">
            <p style="text-align: center; color: #5f6368; padding: 40px;">
                <span class="material-icons" style="font-size: 48px; display: block; margin-bottom: 16px;">family_restroom</span>
                No children found. Please contact the school administrator to link your children to your account.
            </p>
        </div>
        <?php endif; ?>
        
        <!-- Quick Actions -->
        <div class="section">
            <h2>Quick Actions</h2>
            <div class="quick-actions">
                <a href="parent_view_results.php?student_id=<?php echo $children[0]['id'] ?? 0; ?>" class="quick-action-btn" style="border-color: #2196f3; background: #e3f2fd;">
                    <span class="material-icons" style="color: #1976d2;">assessment</span>
                    <span>View Exam Results</span>
                </a>
                <a href="parent_assignments.php" class="quick-action-btn" style="border-color: #ff9800; background: #fff3e0;">
                    <span class="material-icons" style="color: #f57c00;">assignment</span>
                    <span>View Assignments</span>
                </a>
                <a href="all_attendance.php" class="quick-action-btn">
                    <span class="material-icons">how_to_reg</span>
                    <span>View All Attendance</span>
                </a>
                <a href="fee_statements.php" class="quick-action-btn">
                    <span class="material-icons">receipt</span>
                    <span>Fee Statements</span>
                </a>
                <a href="view_announcements.php" class="quick-action-btn">
                    <span class="material-icons">campaign</span>
                    <span>School Announcements</span>
                </a>
                <a href="parent_chat.php" class="quick-action-btn" style="border-color: #9c27b0; background: #f3e5f5;">
                    <span class="material-icons" style="color: #7b1fa2;">chat</span>
                    <span>Chat with Teachers</span>
                </a>
                <a href="contact_teachers.php" class="quick-action-btn">
                    <span class="material-icons">contact_mail</span>
                    <span>Contact Teachers</span>
                </a>
                <a href="profile.php" class="quick-action-btn">
                    <span class="material-icons">person</span>
                    <span>My Profile</span>
                </a>
            </div>
        </div>
        
        <!-- Announcements Widget -->
        <?php include 'includes/announcements_widget.php'; ?>
        
        <!-- Recent Attendance -->
        <?php if (!empty($recent_attendance)): ?>
        <div class="section">
            <h2>Recent Attendance</h2>
            <?php foreach ($recent_attendance as $attendance): ?>
            <div class="attendance-item">
                <div class="attendance-status <?php echo strtolower($attendance['status']); ?>">
                    <?php
                    $icons = [
                        'Present' => 'check',
                        'Absent' => 'close',
                        'Late' => 'schedule',
                        'Excused' => 'info'
                    ];
                    echo '<span class="material-icons">' . ($icons[$attendance['status']] ?? 'help') . '</span>';
                    ?>
                </div>
                <div class="attendance-content">
                    <div class="attendance-student"><?php echo htmlspecialchars($attendance['first_name'] . ' ' . $attendance['last_name']); ?></div>
                    <div class="attendance-date"><?php echo date('M j, Y', strtotime($attendance['attendance_date'])); ?> - <?php echo htmlspecialchars($attendance['status']); ?></div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
    
    <!-- Mobile Bottom Navigation -->
    <?php include 'includes/parent_bottom_nav.php'; ?>
    <?php include 'includes/bottom_utility_bar.php'; ?>
</body>
</html>