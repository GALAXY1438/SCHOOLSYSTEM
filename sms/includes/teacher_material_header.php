<?php
// App Configuration: ensure app name/colour are available on every teacher page.
if (!isset($app_name) || !isset($app_color)) {
    $sms_teacher_cfg = app_config('teacher');
    $app_name  = $app_name  ?? ($sms_teacher_cfg['name']  ?? 'Teacher Portal');
    $app_color = $app_color ?? ($sms_teacher_cfg['color'] ?? '#667eea');
}

// Class teachers can review the mark sheets other teachers submitted for their
// class. Show the approval link (with a pending badge) only to them.
$sms_teacher_reviewer = false;
$sms_review_pending = 0;
if (($_SESSION['role'] ?? '') === 'teacher') {
    require_once __DIR__ . '/results_workflow.php';
    try {
        $sms_hdr_db = (new Database())->connect();
        $sms_teacher_reviewer = rw_is_reviewer($sms_hdr_db, (int)$_SESSION['user_id'], 'teacher');
        if ($sms_teacher_reviewer) {
            $sms_review_pending = rw_pending_count($sms_hdr_db, (int)$_SESSION['user_id'], 'teacher');
        }
    } catch (Throwable $e) {
        $sms_teacher_reviewer = false;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title><?php echo $page_title ?? $app_name; ?> - SMS</title>

    <!-- PWA Meta Tags -->
    <meta name="description" content="<?php echo htmlspecialchars($app_name); ?> - Manage classes, attendance, grades and communicate with parents">
    <meta name="theme-color" media="(prefers-color-scheme: light)" content="<?php echo htmlspecialchars($app_color); ?>">
    <meta name="theme-color" media="(prefers-color-scheme: dark)" content="#141414">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="<?php echo htmlspecialchars($app_name); ?>">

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

    <link href="assets/css/icons.css?v=3" rel="stylesheet">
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
        
        /* Sidebar - DESKTOP ONLY */
        .sidebar {
            display: none;
        }
        
        /* Material UI App Bar */
        .app-bar {
            background: #ffffff;
            color: #202124;
            padding: 16px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            position: sticky;
            top: 0;
            z-index: 100;
            width: 100%;
            border-bottom: 1px solid #e0e0e0;
        }
        
        .toolbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            max-width: 100%;
        }
        
        .app-title {
            font-size: 20px;
            font-weight: 600;
            letter-spacing: 0;
            color: #202124;
        }
        
        .welcome-text {
            font-size: 12px;
            font-weight: 400;
            margin-top: 2px;
            color: #5f6368;
        }
        
        .toolbar-actions {
            display: flex;
            gap: 4px;
        }
        
        .icon-button {
            background: #f8f9fa;
            border: 1px solid #e0e0e0;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.3s;
            color: #5f6368;
        }
        
        .icon-button:active {
            background: #e8eaf6;
            transform: scale(0.95);
            color: #673ab7;
        }
        
        .icon-button .mi {
            font-size: 20px;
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
        
        /* Desktop - IMPROVED SIDEBAR */
        @media (min-width: 769px) {
            body {
                padding-bottom: 0;
                margin: 0;
            }
            
            /* Hide Sidebar on Desktop */
            .sidebar {
                display: none !important;
            }
            
            /* Adjust main content for no sidebar */
            .app-bar {
                position: fixed;
                top: 0;
                left: 0;
                right: 0;
                width: 100%;
                padding: 20px 32px;
                z-index: 99;
                box-shadow: 0 2px 8px rgba(0,0,0,0.08);
                background: #ffffff;
            }
            
            .container {
                margin-left: 0;
                margin-top: 90px;
                max-width: 100%;
                padding: 32px;
                min-height: calc(100vh - 90px);
            }
            
            .toolbar {
                max-width: 100%;
                margin: 0;
            }
            
            .app-title {
                font-size: 28px;
                font-weight: 600;
                color: #202124;
            }
            
            .welcome-text {
                font-size: 15px;
                margin-top: 4px;
                color: #5f6368;
            }
            
            .card-content {
                padding: 20px;
            }
            
            .icon-button {
                width: 44px;
                height: 44px;
                background: #f8f9fa;
                border: 1px solid #e0e0e0;
                color: #5f6368;
            }
            
            .icon-button:hover {
                background: #e8eaf6;
                transform: scale(1.05);
                color: #673ab7;
                border-color: #673ab7;
            }
            
            .toolbar-actions {
                gap: 12px;
            }
        }

        /* ── App Configuration: portal theme accent ──────────────────────────
           The colour chosen for the Teacher app in App Config drives the
           portal chrome so every page reflects the configured theme. */
        :root { --app-accent: <?php echo htmlspecialchars($app_color); ?>; }

        /* Accent line along the top bar + accent fill on mobile/desktop so the
           teacher portal chrome matches the parent portal. */
        body .app-bar {
            background: var(--app-accent) !important;
            background-image: none !important;
            border-bottom-color: var(--app-accent) !important;
            box-shadow: none !important;
        }
        body .app-bar .app-title,
        body .app-bar .welcome-text { color: #ffffff !important; }
        body .app-bar .icon-button {
            background: rgba(255, 255, 255, .18) !important;
            color: #ffffff !important;
            border-color: rgba(255, 255, 255, .45) !important;
        }
        body .app-bar .icon-button .mi { color: #ffffff !important; }

        /* Toolbar buttons pick up the accent on hover */
        body .icon-button:hover {
            background: var(--mono-hover, #ededed) !important;
            border-color: var(--app-accent) !important;
            color: var(--app-accent) !important;
        }
        body .icon-button:hover .mi { color: var(--app-accent) !important; }

        /* Primary action buttons follow the configured theme colour */
        body .btn-primary,
        body .btn-submit,
        body .btn-filter,
        body .btn-save,
        body .save-btn,
        body .submit-btn {
            background: var(--app-accent) !important;
            background-image: none !important;
            border-color: var(--app-accent) !important;
            color: #ffffff !important;
        }
        body .btn-primary:hover,
        body .btn-submit:hover,
        body .btn-filter:hover,
        body .btn-save:hover,
        body .save-btn:hover,
        body .submit-btn:hover {
            background: var(--app-accent) !important;
            background-image: none !important;
            color: #ffffff !important;
            filter: brightness(0.92);
        }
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
    <!-- Sidebar Navigation - DESKTOP ONLY -->
    <nav class="sidebar">
        <div class="sidebar-header">
            <?php
            // Get school settings for logo and name
            try {
                $db_header = (new Database())->connect();
                $stmt_header = $db_header->query("SELECT school_name, school_logo FROM school_settings WHERE id = 1");
                $school_settings = $stmt_header->fetch(PDO::FETCH_ASSOC);
            } catch (Exception $e) {
                $school_settings = ['school_name' => 'School Management System', 'school_logo' => ''];
            }
            ?>
            
            <?php if (!empty($school_settings['school_logo']) && file_exists($school_settings['school_logo'])): ?>
            <div style="text-align: center;">
                <img src="<?php echo htmlspecialchars($school_settings['school_logo']); ?>" 
                     alt="School Logo" 
                     style="width: 50px; height: 50px; object-fit: contain; background: white; border-radius: 12px; padding: 8px; margin-bottom: 12px;">
                <h2 style="font-size: 16px; margin: 0; line-height: 1.3; font-weight: 600;"><?php echo htmlspecialchars($school_settings['school_name'] ?? 'SMS'); ?></h2>
                <p style="font-size: 12px; margin: 4px 0 0 0; opacity: 0.9;"><?php echo htmlspecialchars($app_name); ?></p>
            </div>
            <?php else: ?>
            <h2><?php echo htmlspecialchars($app_name); ?></h2>
            <p><?php echo htmlspecialchars($_SESSION['full_name']); ?></p>
            <?php endif; ?>
        </div>
        
        <div class="nav-menu">
            <a href="teacher_dashboard" class="nav-item <?php echo (basename($_SERVER['PHP_SELF']) == 'teacher_dashboard.php') ? 'active' : ''; ?>">
                <span class="mi mi-dashboard"></span>
                <span>Dashboard</span>
            </a>
            
            <?php if (app_feature_enabled('teacher', 'classes')): ?>
            <a href="my_classes" class="nav-item <?php echo (basename($_SERVER['PHP_SELF']) == 'my_classes.php') ? 'active' : ''; ?>">
                <span class="mi mi-school"></span>
                <span>My Classes</span>
            </a>
            <?php endif; ?>
            
            <?php if (app_feature_enabled('teacher', 'students')): ?>
            <a href="my_students" class="nav-item <?php echo (basename($_SERVER['PHP_SELF']) == 'my_students.php') ? 'active' : ''; ?>">
                <span class="mi mi-groups"></span>
                <span>My Students</span>
            </a>
            <?php endif; ?>
            
            <?php if (app_feature_enabled('teacher', 'assignments')): ?>
            <a href="teacher_homework" class="nav-item <?php echo (basename($_SERVER['PHP_SELF']) == 'teacher_homework.php') ? 'active' : ''; ?>">
                <span class="mi mi-assignment"></span>
                <span>Homework</span>
            </a>
            <?php endif; ?>
            
            <?php if (app_feature_enabled('teacher', 'chat')): ?>
            <a href="teacher_chat" class="nav-item <?php echo (basename($_SERVER['PHP_SELF']) == 'teacher_chat.php') ? 'active' : ''; ?>">
                <span class="mi mi-chat"></span>
                <span>Live Chat</span>
            </a>
            <?php endif; ?>
            
            <?php if (app_feature_enabled('teacher', 'attendance')): ?>
            <a href="mark_attendance" class="nav-item <?php echo (basename($_SERVER['PHP_SELF']) == 'mark_attendance.php' || basename($_SERVER['PHP_SELF']) == 'attendance.php') ? 'active' : ''; ?>">
                <span class="mi mi-how_to_reg"></span>
                <span>Attendance</span>
            </a>
            <?php endif; ?>
            
            <?php if (app_feature_enabled('teacher', 'grades')): ?>
            <a href="grades" class="nav-item <?php echo (basename($_SERVER['PHP_SELF']) == 'grades.php') ? 'active' : ''; ?>">
                <span class="mi mi-star"></span>
                <span>Grades</span>
            </a>
            <?php endif; ?>

            <?php if (!empty($sms_teacher_reviewer)): ?>
            <a href="result_approvals" class="nav-item <?php echo (basename($_SERVER['PHP_SELF']) == 'result_approvals.php') ? 'active' : ''; ?>">
                <span class="mi mi-assignment_turned_in"></span>
                <span>Result Approvals<?php echo $sms_review_pending > 0 ? ' (' . (int)$sms_review_pending . ')' : ''; ?></span>
            </a>
            <?php endif; ?>
            
            <?php if (app_feature_enabled('teacher', 'timetable')): ?>
            <a href="my_timetable" class="nav-item <?php echo (basename($_SERVER['PHP_SELF']) == 'my_timetable.php') ? 'active' : ''; ?>">
                <span class="mi mi-schedule"></span>
                <span>My Timetable</span>
            </a>
            <?php endif; ?>
            
            <div class="nav-section">
                <div class="nav-section-title">SETTINGS & TOOLS</div>
                
                <a href="my_account" class="nav-item <?php echo (basename($_SERVER['PHP_SELF']) == 'my_account.php') ? 'active' : ''; ?>">
                    <span class="mi mi-account_circle"></span>
                    <span>My Account</span>
                </a>
                
                <a href="teacher_tools" class="nav-item <?php echo (basename($_SERVER['PHP_SELF']) == 'teacher_tools.php') ? 'active' : ''; ?>">
                    <span class="mi mi-build"></span>
                    <span>Teacher Tools</span>
                </a>
                
                <a href="settings" class="nav-item <?php echo (basename($_SERVER['PHP_SELF']) == 'settings.php') ? 'active' : ''; ?>">
                    <span class="mi mi-settings"></span>
                    <span>Settings</span>
                </a>
            </div>
        </div>
    </nav>
    
    <!-- Material UI App Bar -->
    <div class="app-bar">
        <div class="toolbar">
            <div style="flex: 1; display: flex; align-items: center; gap: 16px;">
                <?php if (isset($show_back_button) && $show_back_button): ?>
                <button class="icon-button" onclick="window.location.href='<?php echo htmlspecialchars($back_url ?? 'teacher_dashboard.php'); ?>'" title="Back" style="background: #e8eaf6; border-color: #673ab7; color: #673ab7;">
                    <span class="mi mi-arrow_back"></span>
                </button>
                <?php endif; ?>
                <div style="flex: 1;">
                    <div class="app-title"><?php echo $page_title ?? 'Dashboard'; ?></div>
                    <div class="welcome-text"><?php echo $page_subtitle ?? 'Welcome, ' . htmlspecialchars($_SESSION['full_name']); ?></div>
                </div>
            </div>
            <div class="toolbar-actions">
                <button class="icon-button" onclick="window.location.href='notifications'" title="Notifications">
                    <span class="mi mi-notifications"></span>
                </button>
                <button class="icon-button" onclick="window.location.href='my_account'" title="My Account">
                    <span class="mi mi-account_circle"></span>
                </button>
                <button class="icon-button" onclick="if(confirm('Are you sure you want to logout?')) window.location.href='logout'" title="Logout" style="background: #ffebee; border-color: #ffcdd2; color: #d32f2f;">
                    <span class="mi mi-logout"></span>
                </button>
            </div>
        </div>
    </div>
