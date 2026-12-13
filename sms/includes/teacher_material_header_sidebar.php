<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title><?php echo $page_title ?? 'Teacher Portal'; ?> - SMS</title>

    <!-- PWA Meta Tags -->
    <meta name="description" content="Teacher Portal - Manage classes, attendance, grades and communicate with parents">
    <meta name="theme-color" media="(prefers-color-scheme: light)" content="#ffffff">
    <meta name="theme-color" media="(prefers-color-scheme: dark)" content="#141414">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="Teacher Portal">

    <!-- PWA Manifest -->
    <link rel="manifest" href="manifest-teacher.json">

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
            font-family: 'Roboto', sans-serif;
            background: #f5f5f5;
            color: #212121;
            overflow-x: hidden;
            max-width: 100vw;
            width: 100%;
        }
        
        body {
            padding-bottom: 90px;
        }
        
        /* App Layout */
        .app-layout {
            display: flex;
            min-height: 100vh;
        }
        
        /* Sidebar - Desktop Only */
        .sidebar {
            width: 260px;
            background: white;
            box-shadow: 2px 0 4px rgba(0,0,0,0.1);
            position: fixed;
            left: 0;
            top: 0;
            bottom: 0;
            overflow-y: auto;
            z-index: 1000;
            display: none;
        }
        
        .sidebar-header {
            padding: 24px 20px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }
        
        .sidebar-header h2 {
            font-size: 18px;
            font-weight: 500;
            margin-bottom: 4px;
        }
        
        .sidebar-header p {
            font-size: 12px;
            opacity: 0.9;
        }
        
        .nav-menu {
            padding: 16px 0;
        }
        
        .nav-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 20px;
            color: #616161;
            text-decoration: none;
            transition: all 0.3s;
            font-size: 14px;
        }
        
        .nav-item:hover {
            background: #f5f5f5;
            color: #673ab7;
        }
        
        .nav-item.active {
            background: #f3e5f5;
            color: #673ab7;
            border-left: 4px solid #673ab7;
            padding-left: 16px;
        }
        
        .nav-item .material-icons {
            font-size: 20px;
        }
        
        /* Main Content Area */
        .main-content {
            flex: 1;
            width: 100%;
        }
        
        /* Material UI App Bar */
        .app-bar {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 16px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            position: sticky;
            top: 0;
            z-index: 100;
            width: 100%;
        }
        
        .toolbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            max-width: 100%;
        }
        
        .app-title {
            font-size: 20px;
            font-weight: 500;
            letter-spacing: 0.5px;
        }
        
        .welcome-text {
            font-size: 12px;
            opacity: 0.9;
            font-weight: 400;
            margin-top: 2px;
        }
        
        .toolbar-actions {
            display: flex;
            gap: 4px;
        }
        
        .icon-button {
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
        
        .icon-button:active {
            background: rgba(255,255,255,0.3);
            transform: scale(0.95);
        }
        
        /* Container */
        .container {
            max-width: 100%;
            padding: 16px 16px 24px 16px;
            width: 100%;
            min-height: calc(100vh - 150px);
        }
        
        /* Material Card */
        .card {
            background: white;
            border-radius: 4px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            margin-bottom: 16px;
            width: 100%;
        }
        
        .card-content {
            padding: 16px;
        }
        
        /* Desktop */
        @media (min-width: 769px) {
            body {
                padding-bottom: 0;
            }
            
            .sidebar {
                display: block;
            }
            
            .main-content {
                margin-left: 260px;
            }
            
            .container {
                max-width: 1200px;
                margin: 0 auto;
                padding: 24px;
            }
            
            .app-bar {
                padding: 20px 24px 28px;
            }
            
            .toolbar {
                max-width: 1200px;
                margin: 0 auto;
            }
            
            .app-title {
                font-size: 24px;
            }
            
            .welcome-text {
                font-size: 14px;
            }
            
            .card-content {
                padding: 20px;
            }
            
            .icon-button:hover {
                background: rgba(255,255,255,0.3);
            }
        }

        /* Compact monochrome chrome */
        .sidebar { background: var(--mono-surface) !important; box-shadow: 1px 0 0 var(--mono-border) !important; }
        .sidebar-header, .app-bar {
            background: var(--mono-solid) !important;
            background-image: none !important;
            color: var(--mono-on-solid) !important;
            box-shadow: none !important;
        }
        .app-bar { padding: 10px 16px !important; }
        .sidebar-header { padding: 16px 20px !important; }
        .sidebar-header h2, .app-title { color: var(--mono-on-solid) !important; }
        .sidebar-header p, .welcome-text { color: var(--mono-on-solid) !important; opacity: .75 !important; }
        .app-title { font-size: 15px !important; font-weight: 600 !important; }
        .welcome-text { font-size: 11.5px !important; }
        .nav-item { color: var(--mono-text-2) !important; font-size: 12.5px !important; padding: 9px 20px !important; }
        .nav-item:hover { background: var(--mono-hover) !important; color: var(--mono-text) !important; }
        .nav-item.active {
            background: var(--mono-solid) !important;
            color: var(--mono-on-solid) !important;
            border-left-color: var(--mono-border-strong) !important;
        }
        .nav-item.active .material-icons { color: var(--mono-on-solid) !important; }
        .icon-button { color: var(--mono-on-solid) !important; }
        .icon-button:hover { background: rgba(255,255,255,.14) !important; }
        .card-content { padding: 14px 16px !important; }
    </style>

    <script>
    /* ── PWA Protection: disable right-click, inspect, and dev shortcuts ── */
    (function() {
        const isPWA = window.matchMedia('(display-mode: standalone)').matches
                   || window.navigator.standalone === true;
        if (!isPWA) return;
        document.addEventListener('contextmenu', function(e) { e.preventDefault(); return false; }, true);
        document.addEventListener('keydown', function(e) {
            if (e.key === 'F12' ||
                (e.ctrlKey && e.shiftKey && ['I','i','J','j','C','c'].includes(e.key)) ||
                (e.ctrlKey && ['U','u'].includes(e.key))) {
                e.preventDefault(); e.stopPropagation(); return false;
            }
        }, true);
        document.addEventListener('selectstart', function(e) {
            if (e.target.tagName === 'INPUT' || e.target.tagName === 'TEXTAREA') return;
            e.preventDefault();
        });
    })();
    </script>
</head>
<body>
    <div class="app-layout">
        <!-- Sidebar Navigation (Desktop Only) -->
        <nav class="sidebar">
            <div class="sidebar-header">
                <h2>Teacher Portal</h2>
                <p><?php echo htmlspecialchars($_SESSION['full_name']); ?></p>
            </div>
            
            <div class="nav-menu">
                <a href="teacher_dashboard.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'teacher_dashboard.php' ? 'active' : ''; ?>">
                    <span class="material-icons">dashboard</span>
                    <span>Dashboard</span>
                </a>
                <a href="my_classes.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'my_classes.php' ? 'active' : ''; ?>">
                    <span class="material-icons">class</span>
                    <span>My Classes</span>
                </a>
                <a href="my_students.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'my_students.php' ? 'active' : ''; ?>">
                    <span class="material-icons">groups</span>
                    <span>My Students</span>
                </a>
                <a href="mark_attendance.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'mark_attendance.php' ? 'active' : ''; ?>">
                    <span class="material-icons">how_to_reg</span>
                    <span>Mark Attendance</span>
                </a>
                <a href="teacher_assignments.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'teacher_assignments.php' ? 'active' : ''; ?>">
                    <span class="material-icons">assignment</span>
                    <span>Assignments</span>
                </a>
                <a href="my_timetable.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'my_timetable.php' ? 'active' : ''; ?>">
                    <span class="material-icons">schedule</span>
                    <span>My Timetable</span>
                </a>
                <a href="student_reports.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'student_reports.php' ? 'active' : ''; ?>">
                    <span class="material-icons">assessment</span>
                    <span>Reports</span>
                </a>
                <a href="notifications.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'notifications.php' ? 'active' : ''; ?>">
                    <span class="material-icons">notifications</span>
                    <span>Notifications</span>
                </a>
                <a href="my_account.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'my_account.php' ? 'active' : ''; ?>">
                    <span class="material-icons">person</span>
                    <span>My Account</span>
                </a>
            </div>
        </nav>
        
        <!-- Main Content -->
        <div class="main-content">
            <!-- Material UI App Bar -->
            <div class="app-bar">
                <div class="toolbar">
                    <div>
                        <div class="app-title"><?php echo $page_title ?? 'Dashboard'; ?></div>
                        <div class="welcome-text"><?php echo $page_subtitle ?? 'Welcome, ' . htmlspecialchars($_SESSION['full_name']); ?></div>
                    </div>
                    <div class="toolbar-actions">
                        <button class="icon-button" onclick="window.location.href='notifications.php'" title="Notifications">
                            <span class="material-icons">notifications</span>
                        </button>
                        <button class="icon-button" onclick="if(confirm('Are you sure you want to logout?')) window.location.href='logout.php'" title="Logout">
                            <span class="material-icons">logout</span>
                        </button>
                    </div>
                </div>
            </div>
