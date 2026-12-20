<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

// Check if user is logged in and is parent
requireLogin();
requireRole('parent');

// App Configuration guard: respect the Parent App settings.
$parent_app = app_config('parent');
if (empty($parent_app['enabled'])) {
    session_unset();
    session_destroy();
    redirect('parent_login.php');
}
$app_name  = $parent_app['name'] ?? 'Parent Portal';
$app_color = $parent_app['color'] ?? '#ff6f00';
$pf = function ($feature) { return app_feature_enabled('parent', $feature); };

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

$page_title = "Dashboard";

// Don't include the old header with sidebar
// include 'includes/header.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title><?php echo htmlspecialchars($app_name); ?> - <?php echo $page_title; ?></title>

    <!-- PWA Meta Tags -->
    <meta name="description" content="<?php echo htmlspecialchars($app_name); ?> - Monitor your children's progress, attendance, fees and more">
    <meta name="theme-color" media="(prefers-color-scheme: light)" content="<?php echo htmlspecialchars($app_color); ?>">
    <meta name="theme-color" media="(prefers-color-scheme: dark)" content="#141414">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="<?php echo htmlspecialchars($app_name); ?>">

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

    <link href="assets/css/icons.css?v=3" rel="stylesheet">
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
        
        .quick-shortcuts {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 10px;
            width: 100%;
            margin-bottom: 16px;
        }
        
        .shortcut-item {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 6px;
            padding: 14px 8px;
            background: var(--mono-surface, #fff);
            border: 1px solid var(--mono-border, #e0e0e0);
            border-radius: 10px;
            text-decoration: none;
            color: var(--mono-text, #202124);
            font-size: 12.5px;
            font-weight: 500;
            transition: all 0.2s;
        }
        
        .shortcut-item .mi {
            font-size: 22px;
            color: var(--mono-text, #202124);
        }
        
        .shortcut-item:active {
            transform: scale(0.96);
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
        
        .mobile-nav-item .mi {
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

    <link rel="stylesheet" href="assets/css/mono-theme.css?v=9">
    <style>
        /* App Config → Parent App theme colour, applied to the app header */
        :root { --app-accent: <?php echo htmlspecialchars($app_color); ?>; }
        body .header {
            background: var(--app-accent) !important;
            background-image: none !important;
            border-color: var(--app-accent) !important;
        }
        body .header h1,
        body .header .header-subtitle { color: #ffffff !important; }
        body .header .logout-btn {
            background: rgba(255, 255, 255, .18) !important;
            color: #ffffff !important;
            border-color: rgba(255, 255, 255, .55) !important;
        }
        body .header .mono-theme-toggle {
            background: rgba(255, 255, 255, .18) !important;
            color: #ffffff !important;
            border-color: rgba(255, 255, 255, .45) !important;
        }

        /* Profile entry moved out of the bottom nav → header top-right */
        body .header .profile-btn {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: rgba(255, 255, 255, .18) !important;
            color: #ffffff !important;
            border: 1px solid rgba(255, 255, 255, .45) !important;
            display: flex;
            align-items: center;
            justify-content: center;
            text-decoration: none;
            flex: 0 0 auto;
        }
        body .header .profile-btn:active { background: rgba(255, 255, 255, .3) !important; }
        body .header .profile-btn .mi { font-size: 22px; color: #ffffff !important; }

        /* App Config → Parent App theme colour, applied to buttons too (not
           just the header). Scoped with `html body` so it wins over the shared
           mono-theme button rules regardless of stylesheet order. */
        html body .btn,
        html body .material-btn,
        html body .btn-primary,
        html body .btn-success,
        html body .btn-info,
        html body .action-btn,
        html body .print-btn,
        html body .export-btn,
        html body .add-btn,
        html body .submit-btn,
        html body .save-btn,
        html body .btn-login,
        html body .btn-pay,
        html body input[type="submit"] {
            background: var(--app-accent) !important;
            color: #ffffff !important;
            border: 1px solid var(--app-accent) !important;
        }
        html body .btn:hover,
        html body .material-btn:hover,
        html body .btn-primary:hover,
        html body .btn-success:hover,
        html body .btn-info:hover,
        html body .action-btn:hover,
        html body .print-btn:hover,
        html body .export-btn:hover,
        html body .add-btn:hover,
        html body .submit-btn:hover,
        html body .save-btn:hover,
        html body .btn-login:hover,
        html body .btn-pay:hover,
        html body input[type="submit"]:hover {
            background: var(--app-accent) !important;
            color: #ffffff !important;
            filter: brightness(0.9);
        }
        html body .btn .mi,
        html body .material-btn .mi,
        html body .action-btn .mi,
        html body .btn-primary .mi,
        html body .save-btn .mi,
        html body .add-btn .mi { color: #ffffff !important; }

        /* Shortcut tiles reflect the app theme colour on their icons */
        html body .shortcut-item .mi { color: var(--app-accent) !important; }

        /* Initials avatars ("abbreviation") reflect the app theme colour too */
        body .child-avatar {
            background: var(--app-accent) !important;
            background-image: none !important;
            color: #ffffff !important;
        }
    </style>
    <script src="assets/js/theme.js?v=2" defer></script>
    <script>
        (function() {
            var m = localStorage.getItem('sms_theme') || 'system';
            var t = (m === 'light' || m === 'dark') ? m
                  : ((window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) ? 'dark' : 'light');
            document.documentElement.classList.add('theme-booting');
            document.documentElement.setAttribute('data-theme-mode', m);
            document.documentElement.setAttribute('data-theme', t);
        })();
    </script>
</head>
<body>
    <div class="header" style="background: <?php echo htmlspecialchars($app_color); ?>;">
        <div class="header-content">
            <div>
                <h1><?php echo htmlspecialchars($app_name); ?></h1>
                <div class="header-subtitle">Welcome, <?php echo htmlspecialchars($_SESSION['full_name']); ?></div>
            </div>
            <div class="user-info">
                <a href="profile" class="profile-btn" title="My Profile" aria-label="My Profile">
                    <span class="mi mi-account_circle"></span>
                </a>
                <button class="mono-theme-toggle" onclick="toggleTheme()" id="themeToggleBtn" title="Switch theme" aria-label="Switch theme"
                        style="position:static;box-shadow:none;margin-right:8px;">
                    <span class="mi mi-dark_mode" id="themeIcon"></span>
                </button>
                <a href="logout" class="logout-btn">
                    <span class="mi mi-logout"></span>
                    <span>Logout</span>
                </a>
            </div>
        </div>
    </div>
    
    <div class="container">
        <!-- Key Shortcuts -->
        <div class="quick-shortcuts">
            <?php if ($pf('results')): ?>
            <a href="parent_view_results?student_id=<?php echo $children[0]['id'] ?? 0; ?>" class="shortcut-item">
                <span class="mi mi-assessment"></span>
                <span>Results</span>
            </a>
            <?php endif; ?>
            <?php if ($pf('fees')): ?>
            <a href="fee_statements" class="shortcut-item">
                <span class="mi mi-receipt"></span>
                <span>Fees</span>
            </a>
            <?php endif; ?>
            <?php if ($pf('attendance')): ?>
            <a href="all_attendance" class="shortcut-item">
                <span class="mi mi-how_to_reg"></span>
                <span>Attendance</span>
            </a>
            <?php endif; ?>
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
                        <p><?php echo htmlspecialchars($child['relationship'] ?? ''); ?></p>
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
                        <div class="detail-value"><?php echo !empty($child['date_of_birth']) ? calculateAge($child['date_of_birth']) . ' years' : 'N/A'; ?></div>
                    </div>
                </div>
                
                <div class="child-actions">
                    <?php if ($pf('results')): ?>
                    <a href="parent_view_results?student_id=<?php echo $child['id']; ?>" class="action-btn" style="background: #e3f2fd; border-color: #2196f3; color: #1976d2; font-weight: 500;">
                        <span class="mi mi-assessment" style="font-size: 14px; vertical-align: middle;"></span>
                        Results
                    </a>
                    <?php endif; ?>
                    <?php if ($pf('attendance')): ?>
                    <a href="all_attendance?student_id=<?php echo $child['id']; ?>" class="action-btn">Attendance</a>
                    <?php endif; ?>
                    <?php if ($pf('fees')): ?>
                    <a href="fee_statements" class="action-btn">Fees</a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php else: ?>
        <div class="section">
            <p style="text-align: center; color: #5f6368; padding: 40px;">
                <span class="mi mi-family_restroom" style="font-size: 48px; display: block; margin-bottom: 16px;"></span>
                No children found. Please contact the school administrator to link your children to your account.
            </p>
        </div>
        <?php endif; ?>
        
        <!-- Announcements Widget -->
        <?php if ($pf('announcements')): ?>
        <?php include 'includes/announcements_widget.php'; ?>
        <?php endif; ?>
    </div>
    
    <!-- Mobile Bottom Navigation -->
    <?php include 'includes/parent_bottom_nav.php'; ?>
    <?php include 'includes/bottom_utility_bar.php'; ?>
</body>
</html>