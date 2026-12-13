<?php
// Ensure user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$current_page = basename($_SERVER['PHP_SELF'], '.php');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $page_title ?? 'SMS'; ?> - School Management System</title>
    
    <!-- PWA Meta Tags -->
    <meta name="description" content="Complete School Management System for managing students, teachers, classes, exams, and more">
    <meta name="theme-color" content="#1976d2">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="SMS">
    
    <!-- PWA Manifest -->
    <link rel="manifest" href="manifest.json">
    
    <!-- Favicon -->
    <link rel="icon" type="image/png" sizes="32x32" href="assets/images/icon-96x96.png">
    <link rel="apple-touch-icon" href="assets/images/icon-192x192.png">
    
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet">
    
    <!-- Register Service Worker -->
    <script>
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', () => {
                navigator.serviceWorker.getRegistrations().then(registrations => {
                    const stale = registrations.filter(r =>
                        r.active && r.active.scriptURL &&
                        (r.active.scriptURL.includes('-v1') || r.active.scriptURL.includes('-v2') ||
                         r.active.scriptURL.includes('cache-v'))
                    );
                    return Promise.all(stale.map(r => r.unregister()));
                }).then(() => {
                    navigator.serviceWorker.register('service-worker.js', { scope: './' })
                        .then(reg => console.log('Admin SW registered', reg.scope))
                        .catch(err => console.log('Admin SW failed', err));
                });
            });
        }
    </script>
    
    <style>
        /* ═══════════════════════════════════════════════════
           CSS VARIABLES — Light theme (default)
           ═══════════════════════════════════════════════════ */
        :root {
            --bg-page:          #f5f5f5;
            --bg-sidebar:       #ffffff;
            --bg-topbar:        #ffffff;
            --bg-card:          #ffffff;
            --bg-hover:         #f8f9fa;
            --bg-active-nav:    #e3f2fd;
            --bg-notif-unread:  #e8f5e9;
            --bg-notif-unread-hover: #c8e6c9;
            --bg-notif-btn-hover: #f5f5f5;
            --bg-input:         #ffffff;

            --text-primary:     #202124;
            --text-secondary:   #5f6368;
            --text-muted:       #9aa0a6;
            --text-active-nav:  #1976d2;

            --border-color:     #e0e0e0;
            --border-light:     #f0f0f0;
            --border-input:     #dadce0;

            --shadow-sidebar:   2px 0 4px rgba(0,0,0,0.10);
            --shadow-topbar:    0 1px 3px rgba(0,0,0,0.10);
            --shadow-dropdown:  0 4px 12px rgba(0,0,0,0.15);
            --shadow-card:      0 2px 4px rgba(0,0,0,0.10), 0 1px 2px rgba(0,0,0,0.06);

            --color-primary:    #1976d2;
            --color-success:    #2e7d32;
            --color-danger:     #d32f2f;
        }

        /* ═══════════════════════════════════════════════════
           CSS VARIABLES — Dark theme overrides
           ═══════════════════════════════════════════════════ */
        [data-theme="dark"] {
            --bg-page:          #121212;
            --bg-sidebar:       #1e1e1e;
            --bg-topbar:        #1e1e1e;
            --bg-card:          #2d2d2d;
            --bg-hover:         #333333;
            --bg-active-nav:    #1a3a5c;
            --bg-notif-unread:  #1a2e1a;
            --bg-notif-unread-hover: #1f3b1f;
            --bg-notif-btn-hover: #2a2a2a;
            --bg-input:         #2d2d2d;

            --text-primary:     #e8eaed;
            --text-secondary:   #9aa0a6;
            --text-muted:       #6b737a;
            --text-active-nav:  #64b5f6;

            --border-color:     #3a3a3a;
            --border-light:     #2a2a2a;
            --border-input:     #484848;

            --shadow-sidebar:   2px 0 4px rgba(0,0,0,0.40);
            --shadow-topbar:    0 1px 3px rgba(0,0,0,0.40);
            --shadow-dropdown:  0 4px 12px rgba(0,0,0,0.50);
            --shadow-card:      0 2px 4px rgba(0,0,0,0.40), 0 1px 2px rgba(0,0,0,0.30);

            --color-primary:    #64b5f6;
            --color-success:    #66bb6a;
            --color-danger:     #ef5350;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Roboto', sans-serif;
        }

        /* Smooth transition when switching themes */
        body, .sidebar, .top-bar, .notification-dropdown,
        .nav-item, .material-btn, .content-area, .notification-item {
            transition: background-color 0.25s ease, color 0.25s ease,
                        border-color 0.25s ease, box-shadow 0.25s ease;
        }
        
        body {
            background: var(--bg-page);
            color: var(--text-primary);
        }
        
        .app-container {
            display: flex;
            min-height: 100vh;
        }
        
        /* Sidebar Navigation - SUPER ADMIN AND CUSTOM ROLES */
        .super_admin-portal .sidebar,
        .custom-portal .sidebar {
            width: 280px;
            background: var(--bg-sidebar);
            box-shadow: var(--shadow-sidebar);
            position: fixed;
            height: 100vh;
            overflow-y: auto;
            z-index: 1000;
        }
        
        /* Ensure teacher portal doesn't get admin sidebar */
        .teacher-portal .sidebar {
            display: none;
        }
        
        .sidebar-header {
            padding: 20px 20px 16px;
            border-bottom: 1px solid var(--border-color);
            background: var(--bg-sidebar);
        }

        .sidebar-brand {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .sidebar-logo-wrap {
            width: 40px;
            height: 40px;
            border-radius: 10px;
            background: var(--color-primary);
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            overflow: hidden;
        }

        .sidebar-logo-wrap img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .sidebar-logo-wrap .sidebar-logo-initial {
            color: white;
            font-size: 20px;
            font-weight: 700;
            line-height: 1;
        }

        .sidebar-brand-name {
            flex: 1;
            min-width: 0;
        }

        .sidebar-brand-name h2 {
            font-size: 14px;
            font-weight: 600;
            color: var(--text-primary);
            margin: 0 0 2px 0;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            line-height: 1.3;
        }

        .sidebar-brand-name .sidebar-role {
            font-size: 11px;
            color: var(--color-primary);
            font-weight: 500;
            text-transform: uppercase;
            letter-spacing: 0.6px;
        }
        
        .nav-menu {
            padding: 16px 0;
        }
        
        .nav-item {
            display: flex;
            align-items: center;
            padding: 12px 20px;
            color: var(--text-secondary);
            text-decoration: none;
            transition: all 0.2s;
            border-left: 3px solid transparent;
        }
        
        .nav-item:hover {
            background: var(--bg-hover);
            color: var(--text-primary);
        }
        
        .nav-item.active {
            background: var(--bg-active-nav);
            color: var(--text-active-nav);
            border-left-color: var(--color-primary);
        }
        
        .nav-item .material-icons {
            font-size: 20px;
            margin-right: 16px;
            width: 20px;
        }
        
        .nav-item span {
            font-size: 14px;
            font-weight: 500;
        }
        
        .nav-section {
            margin: 16px 0;
        }
        
        .nav-section-title {
            padding: 8px 20px;
            font-size: 11px;
            font-weight: 500;
            color: var(--text-muted);
            text-transform: uppercase;
            letter-spacing: 0.8px;
        }
        
        /* Main Content - SUPER ADMIN AND CUSTOM ROLES */
        .super_admin-portal .main-content,
        .custom-portal .main-content {
            flex: 1;
            margin-left: 280px;
            min-height: 100vh;
        }
        
        /* Main Content - OTHER ROLES */
        .teacher-portal .main-content,
        .parent-portal .main-content {
            flex: 1;
            margin-left: 0;
            min-height: 100vh;
        }
        
        .top-bar {
            background: var(--bg-topbar);
            padding: 0 24px;
            height: 56px;
            box-shadow: var(--shadow-topbar);
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            z-index: 100;
        }
        
        .page-title {
            font-size: 16px;
            font-weight: 600;
            color: var(--text-primary);
            margin: 0;
            display: none;
        }
        
        .user-menu {
            display: flex;
            align-items: center;
            gap: 4px;
        }

        /* Generic icon button used throughout the top bar */
        .tb-btn {
            position: relative;
            width: 36px;
            height: 36px;
            border-radius: 8px;
            background: none;
            border: none;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--text-secondary);
            text-decoration: none;
            transition: background 0.15s, color 0.15s;
        }
        .tb-btn:hover {
            background: var(--bg-hover);
            color: var(--text-primary);
        }
        .tb-btn .material-icons {
            font-size: 20px;
        }

        .tb-avatar-chip {
            display: flex;
            align-items: center;
            gap: 0;
            padding: 4px;
            border-radius: 50%;
            border: none;
            cursor: default;
            margin: 0 4px;
        }

        .tb-avatar-chip .tb-name {
            display: none;
        }

        .user-avatar {
            width: 28px;
            height: 28px;
            border-radius: 50%;
            background: var(--color-primary);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 600;
            font-size: 12px;
            flex-shrink: 0;
        }
            width: 1px;
            height: 20px;
            background: var(--border-color);
            margin: 0 6px;
        }

        .notification-badge {
            position: absolute;
            top: 4px;
            right: 4px;
            background: var(--color-danger);
            color: white;
            border-radius: 10px;
            padding: 1px 5px;
            font-size: 10px;
            font-weight: 600;
            min-width: 16px;
            text-align: center;
            line-height: 14px;
        }

        /* Theme toggle — icon only in top bar */
        .theme-toggle {
            position: relative;
            width: 36px;
            height: 36px;
            border-radius: 8px;
            background: none;
            border: none;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--text-secondary);
            transition: background 0.15s, color 0.15s;
        }
        .theme-toggle:hover {
            background: var(--bg-hover);
            color: var(--text-primary);
        }
        .theme-toggle .material-icons { font-size: 20px; }
        .theme-toggle .theme-label { display: none; }

        /* Divider between icon groups */
        .tb-divider {
        
        .notification-dropdown {
            position: absolute;
            top: 60px;
            right: 24px;
            width: 380px;
            background: var(--bg-card);
            border-radius: 8px;
            box-shadow: var(--shadow-dropdown);
            border: 1px solid var(--border-color);
            display: none;
            z-index: 1001;
            animation: slideDown 0.3s ease;
        }
        
        @keyframes slideDown {
            from { opacity: 0; transform: translateY(-10px); }
            to   { opacity: 1; transform: translateY(0); }
        }
        
        .notification-dropdown.show {
            display: block;
        }
        
        .notification-header {
            padding: 16px 20px;
            border-bottom: 1px solid var(--border-color);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .notification-list {
            max-height: 400px;
            overflow-y: auto;
        }
        
        .notification-item {
            padding: 16px 20px;
            border-bottom: 1px solid var(--border-light);
            display: flex;
            gap: 12px;
            transition: background 0.2s;
            cursor: pointer;
        }
        
        .notification-item:hover {
            background: var(--bg-hover);
        }
        
        .notification-item.unread {
            background: var(--bg-notif-unread);
        }
        
        .notification-item.unread:hover {
            background: var(--bg-notif-unread-hover);
        }
        
        .notification-footer {
            padding: 12px 20px;
            text-align: center;
            border-top: 1px solid var(--border-color);
        }
        
        .material-btn {
            padding: 8px 16px;
            border: none;
            border-radius: 4px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
        }
        
        .material-btn.outlined {
            background: transparent;
            color: var(--color-primary);
            border: 1px solid var(--border-input);
        }
        
        .material-btn.outlined:hover {
            background: var(--bg-hover);
            border-color: var(--color-primary);
        }
        
        .content-area {
            padding: 24px;
        }

        /* ── Theme Toggle Button ── */
        .theme-toggle {
            position: relative;
            background: none;
            border: 1px solid var(--border-input);
            border-radius: 20px;
            cursor: pointer;
            padding: 5px 10px;
            display: flex;
            align-items: center;
            gap: 6px;
            color: var(--text-secondary);
            font-size: 13px;
            font-weight: 500;
            transition: all 0.2s;
            white-space: nowrap;
        }
        .theme-toggle:hover {
            background: var(--bg-hover);
            border-color: var(--color-primary);
            color: var(--color-primary);
        }
        .theme-toggle .material-icons {
            font-size: 18px;
        }
        /* Hide text label on small screens */
        @media (max-width: 600px) {
            .theme-toggle .theme-label { display: none; }
        }
        
        /* Mobile Responsive */
        .mobile-menu-toggle {
            display: none;
            background: none;
            border: none;
            cursor: pointer;
            padding: 8px;
            color: var(--text-secondary);
        }
        
        @media (max-width: 768px) {
            .sidebar {
                transform: translateX(-100%);
                transition: transform 0.3s ease;
            }
            
            .sidebar.open {
                transform: translateX(0);
            }
            
            .main-content {
                margin-left: 0;
            }
            
            .mobile-menu-toggle {
                display: block;
            }
            
            .top-bar {
                padding: 12px 16px;
            }
            
            .content-area {
                padding: 16px;
            }
        }
        
        /* Overlay for mobile */
        .sidebar-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0,0,0,0.5);
            z-index: 999;
        }
        
        @media (max-width: 768px) {
            .sidebar-overlay.show {
                display: block;
            }
        }

        /* ── Dark mode overrides for common per-page card patterns ── */
        [data-theme="dark"] .stat-card,
        [data-theme="dark"] .action-card,
        [data-theme="dark"] .card,
        [data-theme="dark"] .chart-card,
        [data-theme="dark"] .data-table-container,
        [data-theme="dark"] .form-card,
        [data-theme="dark"] .modal-content,
        [data-theme="dark"] .dialog,
        [data-theme="dark"] .white-card {
            background: var(--bg-card) !important;
            color: var(--text-primary) !important;
            box-shadow: var(--shadow-card) !important;
        }

        [data-theme="dark"] table th {
            background: #2a2a2a !important;
            color: var(--text-primary) !important;
            border-color: var(--border-color) !important;
        }

        [data-theme="dark"] table td {
            color: var(--text-primary) !important;
            border-color: var(--border-light) !important;
        }

        [data-theme="dark"] table tr:nth-child(even) td {
            background: #272727 !important;
        }

        [data-theme="dark"] table tr:hover td {
            background: var(--bg-hover) !important;
        }

        [data-theme="dark"] input,
        [data-theme="dark"] select,
        [data-theme="dark"] textarea {
            background: var(--bg-input) !important;
            color: var(--text-primary) !important;
            border-color: var(--border-input) !important;
        }

        [data-theme="dark"] input::placeholder,
        [data-theme="dark"] textarea::placeholder {
            color: var(--text-muted) !important;
        }

        [data-theme="dark"] .btn,
        [data-theme="dark"] button:not(.theme-toggle):not(.tb-btn):not(.mobile-menu-toggle) {
            border-color: var(--border-input);
        }

        [data-theme="dark"] hr,
        [data-theme="dark"] .divider {
            border-color: var(--border-color) !important;
        }

        [data-theme="dark"] a:not(.nav-item):not(.material-btn):not(.btn) {
            color: var(--color-primary);
        }

        /* scrollbar for dark mode */
        [data-theme="dark"] ::-webkit-scrollbar { width: 8px; height: 8px; }
        [data-theme="dark"] ::-webkit-scrollbar-track { background: #1e1e1e; }
        [data-theme="dark"] ::-webkit-scrollbar-thumb { background: #444; border-radius: 4px; }
        [data-theme="dark"] ::-webkit-scrollbar-thumb:hover { background: #555; }
    </style>

    <script>
        /* Apply saved theme BEFORE paint to avoid flash */
        (function() {
            var t = localStorage.getItem('sms_theme') || 'light';
            document.documentElement.setAttribute('data-theme', t);
        })();
    </script>
</head>
<body class="<?php echo $_SESSION['role']; ?>-portal">
    <div class="app-container">
        <!-- Sidebar Navigation -->
        <nav class="sidebar" id="sidebar">
            <div class="sidebar-header">
                <?php
                // Get school settings for logo and name
                try {
                    $db_header = (new Database())->connect();
                    $stmt_header = $db_header->query("SELECT school_name, school_logo FROM school_settings WHERE id = 1");
                    $school_settings = $stmt_header->fetch(PDO::FETCH_ASSOC);
                } catch (Exception $e) {
                    $school_settings = ['school_name' => 'SMS Dashboard', 'school_logo' => ''];
                }
                $s_name = htmlspecialchars($school_settings['school_name'] ?? 'SMS');
                $s_logo = $school_settings['school_logo'] ?? '';
                $s_role = ucfirst(str_replace('_', ' ', $_SESSION['role']));
                $s_initial = strtoupper(substr($school_settings['school_name'] ?? 'S', 0, 1));
                ?>
                <div class="sidebar-brand">
                    <div class="sidebar-logo-wrap">
                        <?php if (!empty($s_logo) && file_exists($s_logo)): ?>
                            <img src="<?php echo htmlspecialchars($s_logo); ?>" alt="Logo">
                        <?php else: ?>
                            <span class="sidebar-logo-initial"><?php echo $s_initial; ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="sidebar-brand-name">
                        <h2><?php echo $s_name; ?></h2>
                        <span class="sidebar-role"><?php echo $s_role; ?></span>
                    </div>
                </div>
            </div>
            
            <div class="nav-menu">
                <!-- Main Navigation -->
                <a href="<?php echo $_SESSION['role']; ?>_dashboard.php" class="nav-item <?php echo $current_page == $_SESSION['role'].'_dashboard' ? 'active' : ''; ?>">
                    <span class="material-icons">dashboard</span>
                    <span>Dashboard</span>
                </a>
                
                <?php if ($_SESSION['role'] == 'super_admin'): ?>
                <!-- Admin Menu Items -->
                <a href="calendar.php" class="nav-item <?php echo $current_page == 'calendar' ? 'active' : ''; ?>">
                    <span class="material-icons">event</span>
                    <span>Calendar</span>
                </a>
                
                <a href="classes.php" class="nav-item <?php echo $current_page == 'classes' ? 'active' : ''; ?>">
                    <span class="material-icons">school</span>
                    <span>Classes</span>
                </a>
                
                <a href="students.php" class="nav-item <?php echo $current_page == 'students' ? 'active' : ''; ?>">
                    <span class="material-icons">groups</span>
                    <span>Students</span>
                </a>
                
                <a href="teachers.php" class="nav-item <?php echo $current_page == 'teachers' ? 'active' : ''; ?>">
                    <span class="material-icons">people</span>
                    <span>Teachers</span>
                </a>
                
                <a href="subjects.php" class="nav-item <?php echo $current_page == 'subjects' ? 'active' : ''; ?>">
                    <span class="material-icons">subject</span>
                    <span>Subjects</span>
                </a>
                
                <a href="parents.php" class="nav-item <?php echo $current_page == 'parents' ? 'active' : ''; ?>">
                    <span class="material-icons">family_restroom</span>
                    <span>Parents</span>
                </a>
                
                <a href="staff.php" class="nav-item <?php echo $current_page == 'staff' ? 'active' : ''; ?>">
                    <span class="material-icons">badge</span>
                    <span>Staff</span>
                </a>
                
                <a href="manage_credentials.php" class="nav-item <?php echo $current_page == 'manage_credentials' ? 'active' : ''; ?>">
                    <span class="material-icons">vpn_key</span>
                    <span>Login Credentials</span>
                </a>
                
                <a href="new_exams.php" class="nav-item <?php echo $current_page == 'new_exams' ? 'active' : ''; ?>">
                    <span class="material-icons">quiz</span>
                    <span>Exams</span>
                </a>
                
                <a href="printouts.php" class="nav-item <?php echo $current_page == 'printouts' ? 'active' : ''; ?>">
                    <span class="material-icons">print</span>
                    <span>Printouts</span>
                </a>
                
                <!-- Section Divider -->
                <div class="nav-section">
                    <div class="nav-section-title">School Management</div>
                    
                    <a href="teacher_analytics.php" class="nav-item <?php echo $current_page == 'teacher_analytics' ? 'active' : ''; ?>">
                        <span class="material-icons">analytics</span>
                        <span>Teacher Analytics</span>
                    </a>
                    
                    <a href="timetable.php" class="nav-item <?php echo $current_page == 'timetable' ? 'active' : ''; ?>">
                        <span class="material-icons">schedule</span>
                        <span>Timetable</span>
                    </a>
                    
                    <a href="learning.php" class="nav-item <?php echo $current_page == 'learning' ? 'active' : ''; ?>">
                        <span class="material-icons">menu_book</span>
                        <span>Learning</span>
                    </a>
                    
                    <a href="shop.php" class="nav-item <?php echo $current_page == 'shop' ? 'active' : ''; ?>">
                        <span class="material-icons">store</span>
                        <span>Shop</span>
                    </a>
                </div>
                
                <!-- Communication Section -->
                <div class="nav-section">
                    <div class="nav-section-title">Communication</div>
                    
                    <a href="announcements.php" class="nav-item <?php echo $current_page == 'announcements' ? 'active' : ''; ?>">
                        <span class="material-icons">campaign</span>
                        <span>Announcements</span>
                    </a>
                    
                    <a href="sms.php" class="nav-item <?php echo $current_page == 'sms' ? 'active' : ''; ?>">
                        <span class="material-icons">sms</span>
                        <span>SMS</span>
                    </a>
                    
                    <a href="email.php" class="nav-item <?php echo $current_page == 'email' ? 'active' : ''; ?>">
                        <span class="material-icons">email</span>
                        <span>Email</span>
                    </a>
                    
                    <a href="whatsapp.php" class="nav-item <?php echo $current_page == 'whatsapp' ? 'active' : ''; ?>">
                        <span class="material-icons">chat</span>
                        <span>WhatsApp</span>
                    </a>
                </div>
                
                <!-- Additional Menu Section -->
                <div class="nav-section">
                    <div class="nav-section-title">Settings & Tools</div>
                    
                    <a href="my_account.php" class="nav-item <?php echo $current_page == 'my_account' ? 'active' : ''; ?>">
                        <span class="material-icons">account_circle</span>
                        <span>My Account</span>
                    </a>
                    
                    <a href="users.php" class="nav-item <?php echo $current_page == 'users' ? 'active' : ''; ?>">
                        <span class="material-icons">manage_accounts</span>
                        <span>Users</span>
                    </a>
                    
                    <a href="finance.php" class="nav-item <?php echo $current_page == 'finance' ? 'active' : ''; ?>">
                        <span class="material-icons">account_balance</span>
                        <span>Finance</span>
                    </a>
                    
                    <a href="permissions.php" class="nav-item <?php echo $current_page == 'permissions' ? 'active' : ''; ?>">
                        <span class="material-icons">lock</span>
                        <span>Permissions</span>
                    </a>
                    
                    <a href="boarding_management.php" class="nav-item <?php echo $current_page == 'boarding_management' ? 'active' : ''; ?>">
                        <span class="material-icons">hotel</span>
                        <span>Boarding Management</span>
                    </a>
                    
                    <a href="app_config.php" class="nav-item <?php echo $current_page == 'app_config' ? 'active' : ''; ?>">
                        <span class="material-icons">phone_android</span>
                        <span>App Config</span>
                    </a>
                    
                    <a href="settings.php" class="nav-item <?php echo $current_page == 'settings' ? 'active' : ''; ?>">
                        <span class="material-icons">settings</span>
                        <span>Settings</span>
                    </a>
                    
                    <a href="backup.php" class="nav-item <?php echo $current_page == 'backup' ? 'active' : ''; ?>">
                        <span class="material-icons">backup</span>
                        <span>Backup</span>
                    </a>
                    <a href="backup_settings.php" class="nav-item <?php echo $current_page == 'backup_settings' ? 'active' : ''; ?>">
                        <span class="material-icons">backup_table</span>
                        <span>Backup Settings</span>
                    </a>
                    <a href="documentation.php" class="nav-item <?php echo $current_page == 'documentation' ? 'active' : ''; ?>">
                        <span class="material-icons">menu_book</span>
                        <span>Documentation</span>
                    </a>
                </div>
                
                <?php elseif ($_SESSION['role'] == 'custom'): ?>
                <!-- Custom Role Users - Dynamic Menu Based on Permissions -->
                <?php
                // Get user's permissions
                $user_permissions = [];
                try {
                    $stmt_perms = $db_header->prepare("
                        SELECT DISTINCT p.permission_name
                        FROM user_roles ur
                        JOIN role_permissions rp ON ur.role_id = rp.role_id
                        JOIN permissions p ON rp.permission_id = p.id
                        WHERE ur.user_id = ?
                    ");
                    $stmt_perms->execute([$_SESSION['user_id']]);
                    while ($perm = $stmt_perms->fetch(PDO::FETCH_ASSOC)) {
                        $user_permissions[] = $perm['permission_name'];
                    }
                } catch (Exception $e) {
                    $user_permissions = [];
                }
                
                // Helper function to check if user has permission
                $hasPermission = function($name) use ($user_permissions) {
                    return in_array($name, $user_permissions);
                };
                ?>
                
                <?php if ($hasPermission('view_finance') || $hasPermission('manage_finance')): ?>
                <a href="finance.php" class="nav-item <?php echo $current_page == 'finance' ? 'active' : ''; ?>">
                    <span class="material-icons">account_balance</span>
                    <span>Finance</span>
                </a>
                <?php endif; ?>
                
                <?php if ($hasPermission('view_exams') || $hasPermission('manage_exams')): ?>
                <a href="new_exams.php" class="nav-item <?php echo $current_page == 'new_exams' ? 'active' : ''; ?>">
                    <span class="material-icons">quiz</span>
                    <span>Exams</span>
                </a>
                <?php endif; ?>
                
                <?php if ($hasPermission('view_students') || $hasPermission('manage_students')): ?>
                <a href="students.php" class="nav-item <?php echo $current_page == 'students' ? 'active' : ''; ?>">
                    <span class="material-icons">groups</span>
                    <span>Students</span>
                </a>
                <?php endif; ?>
                
                <?php if ($hasPermission('view_teachers') || $hasPermission('manage_teachers')): ?>
                <a href="teachers.php" class="nav-item <?php echo $current_page == 'teachers' ? 'active' : ''; ?>">
                    <span class="material-icons">people</span>
                    <span>Teachers</span>
                </a>
                
                <a href="teacher_analytics.php" class="nav-item <?php echo $current_page == 'teacher_analytics' ? 'active' : ''; ?>">
                    <span class="material-icons">analytics</span>
                    <span>Teacher Analytics</span>
                </a>
                <?php endif; ?>
                
                <?php if ($hasPermission('view_classes') || $hasPermission('manage_classes')): ?>
                <a href="classes.php" class="nav-item <?php echo $current_page == 'classes' ? 'active' : ''; ?>">
                    <span class="material-icons">school</span>
                    <span>Classes</span>
                </a>
                <?php endif; ?>
                
                <a href="my_account.php" class="nav-item <?php echo $current_page == 'my_account' ? 'active' : ''; ?>">
                    <span class="material-icons">account_circle</span>
                    <span>My Account</span>
                </a>
                
                <?php elseif ($_SESSION['role'] == 'teacher'): ?>
                <!-- Teacher Menu Items -->
                <a href="my_classes.php" class="nav-item <?php echo $current_page == 'my_classes' ? 'active' : ''; ?>">
                    <span class="material-icons">school</span>
                    <span>My Classes</span>
                </a>
                
                <a href="my_students.php" class="nav-item <?php echo $current_page == 'my_students' ? 'active' : ''; ?>">
                    <span class="material-icons">groups</span>
                    <span>My Students</span>
                </a>
                
                <a href="teacher_assignments.php" class="nav-item <?php echo $current_page == 'teacher_assignments' ? 'active' : ''; ?>">
                    <span class="material-icons">assignment</span>
                    <span>Assignments</span>
                </a>
                
                <a href="attendance.php" class="nav-item <?php echo $current_page == 'attendance' ? 'active' : ''; ?>">
                    <span class="material-icons">how_to_reg</span>
                    <span>Attendance</span>
                </a>
                
                <a href="grades.php" class="nav-item <?php echo $current_page == 'grades' ? 'active' : ''; ?>">
                    <span class="material-icons">grade</span>
                    <span>Grades</span>
                </a>
                
                <a href="my_timetable.php" class="nav-item <?php echo $current_page == 'my_timetable' ? 'active' : ''; ?>">
                    <span class="material-icons">schedule</span>
                    <span>My Timetable</span>
                </a>
                
                <!-- Additional Menu Section -->
                <div class="nav-section">
                    <div class="nav-section-title">Settings & Tools</div>
                    
                    <a href="my_account.php" class="nav-item <?php echo $current_page == 'my_account' ? 'active' : ''; ?>">
                        <span class="material-icons">account_circle</span>
                        <span>My Account</span>
                    </a>
                    
                    <a href="teacher_tools.php" class="nav-item <?php echo $current_page == 'teacher_tools' ? 'active' : ''; ?>">
                        <span class="material-icons">build</span>
                        <span>Teacher Tools</span>
                    </a>
                    
                    <a href="settings.php" class="nav-item <?php echo $current_page == 'settings' ? 'active' : ''; ?>">
                        <span class="material-icons">settings</span>
                        <span>Settings</span>
                    </a>
                </div>
                
                <?php elseif ($_SESSION['role'] == 'parent'): ?>
                <!-- Parent Menu Items -->
                <a href="my_children.php" class="nav-item <?php echo $current_page == 'my_children' ? 'active' : ''; ?>">
                    <span class="material-icons">groups</span>
                    <span>My Children</span>
                </a>
                
                <a href="parent_assignments.php" class="nav-item <?php echo $current_page == 'parent_assignments' ? 'active' : ''; ?>">
                    <span class="material-icons">assignment</span>
                    <span>Assignments</span>
                </a>
                
                <a href="attendance_reports.php" class="nav-item <?php echo $current_page == 'attendance_reports' ? 'active' : ''; ?>">
                    <span class="material-icons">how_to_reg</span>
                    <span>Attendance</span>
                </a>
                
                <a href="grade_reports.php" class="nav-item <?php echo $current_page == 'grade_reports' ? 'active' : ''; ?>">
                    <span class="material-icons">grade</span>
                    <span>Grades</span>
                </a>
                
                <a href="fee_payments.php" class="nav-item <?php echo $current_page == 'fee_payments' ? 'active' : ''; ?>">
                    <span class="material-icons">account_balance_wallet</span>
                    <span>Fee Payments</span>
                </a>
                
                <a href="parent_reports.php" class="nav-item <?php echo $current_page == 'parent_reports' ? 'active' : ''; ?>">
                    <span class="material-icons">print</span>
                    <span>Reports</span>
                </a>
                
                <!-- Additional Menu Section -->
                <div class="nav-section">
                    <div class="nav-section-title">Settings & Tools</div>
                    
                    <a href="my_account.php" class="nav-item <?php echo $current_page == 'my_account' ? 'active' : ''; ?>">
                        <span class="material-icons">account_circle</span>
                        <span>My Account</span>
                    </a>
                    
                    <a href="settings.php" class="nav-item <?php echo $current_page == 'settings' ? 'active' : ''; ?>">
                        <span class="material-icons">settings</span>
                        <span>Settings</span>
                    </a>
                </div>
                <?php endif; ?>
            </div>
        </nav>
        
        <!-- Sidebar Overlay for Mobile -->
        <div class="sidebar-overlay" id="sidebarOverlay" onclick="closeSidebar()"></div>
        
        <!-- Main Content Area -->
        <main class="main-content">
            <!-- Top Bar -->
            <div class="top-bar">
                <div style="display: flex; align-items: center; gap: 12px;">
                    <button class="mobile-menu-toggle tb-btn" onclick="toggleSidebar()">
                        <span class="material-icons">menu</span>
                    </button>
                    <h1 class="page-title"><?php echo $page_title ?? 'Dashboard'; ?></h1>
                </div>
                
                <div class="user-menu">
                    <?php
                    // Get unread notification count
                    try {
                        require_once __DIR__ . '/notification_helper.php';
                        $unread_count_header = getUnreadCount($db, $_SESSION['user_id']);
                        $recent_notifications = getRecentNotifications($db, $_SESSION['user_id'], 3);
                        
                        // Get upcoming events (next 7 days)
                        $today = date('Y-m-d');
                        $stmt_events = $db->prepare("
                            SELECT * FROM calendar_events 
                            WHERE event_date >= ? 
                            AND event_date <= DATE_ADD(?, INTERVAL 7 DAY)
                            ORDER BY event_date ASC, event_time ASC
                            LIMIT 2
                        ");
                        $stmt_events->execute([$today, $today]);
                        $upcoming_events_header = $stmt_events->fetchAll(PDO::FETCH_ASSOC);
                    } catch (Exception $e) {
                        $unread_count_header = 0;
                        $recent_notifications = [];
                        $upcoming_events_header = [];
                    }

                    // Get user profile image
                    try {
                        $stmt_user = $db->prepare("SELECT profile_image FROM users WHERE id = ?");
                        $stmt_user->execute([$_SESSION['user_id']]);
                        $user_data = $stmt_user->fetch(PDO::FETCH_ASSOC);
                    } catch (Exception $e) {
                        $user_data = ['profile_image' => ''];
                    }
                    ?>

                    <!-- Notifications -->
                    <button class="tb-btn" onclick="toggleNotifications()" title="Notifications">
                        <span class="material-icons">notifications_none</span>
                        <?php if ($unread_count_header > 0): ?>
                        <span class="notification-badge"><?php echo $unread_count_header; ?></span>
                        <?php endif; ?>
                    </button>

                    <!-- Settings / My Account -->
                    <a href="my_account.php" class="tb-btn" title="My Account & Settings">
                        <span class="material-icons">manage_accounts</span>
                    </a>

                    <div class="tb-divider"></div>

                    <!-- Avatar + Name chip -->
                    <div class="tb-avatar-chip">
                        <?php if (!empty($user_data['profile_image']) && file_exists($user_data['profile_image'])): ?>
                            <img src="<?php echo htmlspecialchars($user_data['profile_image']); ?>"
                                 alt="Avatar"
                                 style="width:28px;height:28px;border-radius:50%;object-fit:cover;">
                        <?php else: ?>
                            <div class="user-avatar">
                                <?php echo strtoupper(substr($_SESSION['full_name'], 0, 1)); ?>
                            </div>
                        <?php endif; ?>
                        <span class="tb-name"><?php echo htmlspecialchars($_SESSION['full_name']); ?></span>
                    </div>

                    <div class="tb-divider"></div>

                    <!-- Theme toggle -->
                    <button class="theme-toggle" onclick="toggleTheme()" id="themeToggleBtn" title="Switch theme">
                        <span class="material-icons" id="themeIcon">dark_mode</span>
                    </button>

                    <!-- Logout -->
                    <a href="logout.php" class="tb-btn" title="Logout">
                        <span class="material-icons">logout</span>
                    </a>
                </div>
            </div>
            
            <!-- Notification Dropdown -->
            <div class="notification-dropdown" id="notificationDropdown">
                <div class="notification-header">
                    <h4 style="margin: 0; font-size: 16px;">Notifications</h4>
                    <?php if ($unread_count_header > 0): ?>
                    <a href="notifications.php?mark_all_read=1" style="background: none; border: none; color: #2e7d32; cursor: pointer; font-size: 13px; font-weight: 500; text-decoration: none;">Mark all as read</a>
                    <?php endif; ?>
                </div>
                
                <!-- Upcoming Events Section -->
                <?php if (!empty($upcoming_events_header)): ?>
                <div style="padding: 12px 20px; background: #e8f5e9; border-bottom: 1px solid #c8e6c9;">
                    <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 8px;">
                        <span class="material-icons" style="font-size: 18px; color: #2e7d32;">event</span>
                        <span style="font-weight: 500; font-size: 13px; color: #2e7d32;">Upcoming Events</span>
                    </div>
                    <?php foreach ($upcoming_events_header as $event): ?>
                    <?php
                    $event_date = strtotime($event['event_date']);
                    $days_until = floor(($event_date - strtotime(date('Y-m-d'))) / 86400);
                    
                    if ($days_until == 0) {
                        $time_text = "Today";
                    } elseif ($days_until == 1) {
                        $time_text = "Tomorrow";
                    } else {
                        $time_text = "In {$days_until} days";
                    }
                    ?>
                    <div style="padding: 8px; background: white; border-radius: 4px; margin-bottom: 6px;">
                        <div style="font-weight: 500; font-size: 13px; color: #202124; margin-bottom: 2px;">
                            <?php echo htmlspecialchars($event['title']); ?>
                        </div>
                        <div style="font-size: 11px; color: #5f6368;">
                            <span style="color: #2e7d32; font-weight: 500;"><?php echo $time_text; ?></span>
                            <?php if ($event['event_time']): ?>
                                • <?php echo date('g:i A', strtotime($event['event_time'])); ?>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
                
                <div class="notification-list">
                    <?php if (empty($recent_notifications)): ?>
                    <div style="padding: 40px 20px; text-align: center; color: #9aa0a6;">
                        <span class="material-icons" style="font-size: 48px; display: block; margin-bottom: 8px;">notifications_none</span>
                        <p style="margin: 0; font-size: 14px;">No notifications</p>
                    </div>
                    <?php else: ?>
                        <?php foreach ($recent_notifications as $notif): ?>
                        <div class="notification-item <?php echo !$notif['is_read'] ? 'unread' : ''; ?>" onclick="window.location.href='notifications.php?mark_read=<?php echo $notif['id']; ?>'">
                            <span class="material-icons" style="color: <?php 
                                echo $notif['type'] == 'success' ? '#2e7d32' : 
                                    ($notif['type'] == 'warning' ? '#f57c00' : 
                                    ($notif['type'] == 'error' ? '#d32f2f' : '#1976d2')); 
                            ?>;">
                                <?php
                                switch ($notif['type']) {
                                    case 'success': echo 'check_circle'; break;
                                    case 'warning': echo 'warning'; break;
                                    case 'error': echo 'error'; break;
                                    default: echo 'info'; break;
                                }
                                ?>
                            </span>
                            <div>
                                <p style="margin: 0 0 4px 0; font-weight: 500; font-size: 14px;"><?php echo htmlspecialchars($notif['title']); ?></p>
                                <p style="margin: 0; font-size: 12px; color: #5f6368;"><?php echo htmlspecialchars(substr($notif['message'], 0, 60)) . (strlen($notif['message']) > 60 ? '...' : ''); ?></p>
                                <p style="margin: 4px 0 0 0; font-size: 11px; color: #9aa0a6;">
                                    <?php
                                    $time = strtotime($notif['created_at']);
                                    $diff = time() - $time;
                                    
                                    if ($diff < 60) {
                                        echo 'Just now';
                                    } elseif ($diff < 3600) {
                                        echo floor($diff / 60) . ' min ago';
                                    } elseif ($diff < 86400) {
                                        echo floor($diff / 3600) . ' hours ago';
                                    } elseif ($diff < 604800) {
                                        echo floor($diff / 86400) . ' days ago';
                                    } else {
                                        echo date('M d', $time);
                                    }
                                    ?>
                                </p>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                <div class="notification-footer">
                    <a href="<?php echo ($_SESSION['role'] == 'super_admin') ? 'admin_notifications.php' : 'notifications.php'; ?>" style="color: #2e7d32; text-decoration: none; font-weight: 500; font-size: 14px;">View All Notifications</a>
                </div>
            </div>
            
            <!-- Page Content -->
            <div class="content-area">

<script>
function toggleSidebar() {
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('sidebarOverlay');
    
    sidebar.classList.toggle('open');
    overlay.classList.toggle('show');
}

function closeSidebar() {
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('sidebarOverlay');
    
    sidebar.classList.remove('open');
    overlay.classList.remove('show');
}

// Close sidebar when clicking on nav items on mobile
document.addEventListener('DOMContentLoaded', function() {
    const navItems = document.querySelectorAll('.nav-item');
    navItems.forEach(item => {
        item.addEventListener('click', function() {
            if (window.innerWidth <= 768) {
                closeSidebar();
            }
        });
    });
});

// Notification functions
function toggleNotifications() {
    const dropdown = document.getElementById('notificationDropdown');
    dropdown.classList.toggle('show');
}

// Close notification dropdown when clicking outside
document.addEventListener('click', function(event) {
    const dropdown = document.getElementById('notificationDropdown');
    const notificationBtn = document.querySelector('.tb-btn[onclick="toggleNotifications()"], .tb-btn[title="Notifications"]');
    
    if (dropdown && !dropdown.contains(event.target) && !notificationBtn.contains(event.target)) {
        dropdown.classList.remove('show');
    }
});

/* ── Theme Toggle ─────────────────────────────────────────────────────── */
function applyTheme(theme) {
    document.documentElement.setAttribute('data-theme', theme);
    localStorage.setItem('sms_theme', theme);
    const icon  = document.getElementById('themeIcon');
    const label = document.getElementById('themeLabel');
    if (theme === 'dark') {
        if (icon)  icon.textContent  = 'light_mode';
        if (label) label.textContent = 'Light';
    } else {
        if (icon)  icon.textContent  = 'dark_mode';
        if (label) label.textContent = 'Dark';
    }
}

function toggleTheme() {
    const current = document.documentElement.getAttribute('data-theme') || 'light';
    applyTheme(current === 'dark' ? 'light' : 'dark');
}

// Set correct icon on page load
document.addEventListener('DOMContentLoaded', function() {
    const saved = localStorage.getItem('sms_theme') || 'light';
    applyTheme(saved);
});
</script>

<script>
/* ── PWA Protection: disable right-click, inspect, and dev shortcuts ── */
(function() {
    // Only apply in standalone PWA mode
    const isPWA = window.matchMedia('(display-mode: standalone)').matches
               || window.navigator.standalone === true;
    if (!isPWA) return;

    // Disable right-click context menu
    document.addEventListener('contextmenu', function(e) {
        e.preventDefault();
        return false;
    }, true);

    // Block F12, Ctrl+Shift+I, Ctrl+Shift+J, Ctrl+Shift+C, Ctrl+U (view source)
    document.addEventListener('keydown', function(e) {
        if (
            e.key === 'F12' ||
            (e.ctrlKey && e.shiftKey && ['I','i','J','j','C','c'].includes(e.key)) ||
            (e.ctrlKey && ['U','u'].includes(e.key))
        ) {
            e.preventDefault();
            e.stopPropagation();
            return false;
        }
    }, true);

    // Disable text selection on UI elements (optional UX hardening)
    document.addEventListener('selectstart', function(e) {
        if (e.target.tagName === 'INPUT' || e.target.tagName === 'TEXTAREA') return;
        e.preventDefault();
    });
})();
</script>