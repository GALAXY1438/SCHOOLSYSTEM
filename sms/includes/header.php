<?php
require_once __DIR__ . '/functions.php';

// Ensure user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: index');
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
    <meta name="theme-color" media="(prefers-color-scheme: light)" content="#ffffff">
    <meta name="theme-color" media="(prefers-color-scheme: dark)" content="#141414">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="SMS">
    
    <!-- PWA Manifest -->
    <link rel="manifest" href="manifest.json">
    
    <!-- Favicon -->
    <link rel="icon" type="image/png" sizes="32x32" href="assets/images/favicon-32x32.png">
    <link rel="apple-touch-icon" href="assets/images/apple-touch-icon.png">
    
    <link href="assets/css/icons.css?v=3" rel="stylesheet">
    <script>(function(){try{var m=localStorage.getItem('sms_theme')||'system';var t=(m==='light'||m==='dark')?m:((window.matchMedia&&window.matchMedia('(prefers-color-scheme: dark)').matches)?'dark':'light');document.documentElement.classList.add('theme-booting');document.documentElement.setAttribute('data-theme-mode',m);document.documentElement.setAttribute('data-theme',t);}catch(e){}})();</script>
    
    <!-- Register Service Worker -->
    <script>
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', function () {
                navigator.serviceWorker.register('service-worker.js', { scope: './' })
                    .catch(function (err) { console.log('SW registration failed', err); });
            });
        }
    </script>
    
    <link rel="stylesheet" href="assets/css/app.css?v=2">

    <!-- Monochrome theme (black & white, light/dark) -->
    <link rel="stylesheet" href="assets/css/mono-theme.css?v=9">
    <link rel="stylesheet" href="assets/css/row-actions.css?v=1">
    <link rel="stylesheet" href="assets/css/data-io.css?v=1">
    <script src="assets/js/theme.js?v=2" defer></script>
    <script src="assets/js/row-actions.js?v=2" defer></script>
    <script src="assets/js/pwa.js?v=1" defer></script>
    <script src="assets/js/data-io.js?v=2" defer></script>
    <?php
    // Shared client config for the Data Import/Export module (school logo + details used by PDF reports)
    $sms_io_school = getSchoolSettings();
    $sms_io_base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    ?>
    <script>
        window.SMS_SCHOOL = <?php echo json_encode([
            'name'    => $sms_io_school['school_name'] ?? 'School',
            'motto'   => $sms_io_school['school_motto'] ?? '',
            'logo'    => $sms_io_school['school_logo'] ?? '',
            'address' => $sms_io_school['school_address'] ?? '',
            'email'   => $sms_io_school['school_email'] ?? '',
            'phone'   => $sms_io_school['school_phone'] ?? '',
            'website' => $sms_io_school['school_website'] ?? '',
            'year'    => $sms_io_school['academic_year'] ?? '',
            'term'    => $sms_io_school['current_term'] ?? '',
            'base'    => ($sms_io_base === '' ? '' : $sms_io_base . '/'),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>;
    </script>

    <script>
        /* Apply saved theme BEFORE paint to avoid flash */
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
<body class="<?php echo $_SESSION['role']; ?>-portal">
    <div class="app-container">
        <!-- Sidebar Navigation -->
        <nav class="sidebar" id="sidebar">
            <div class="sidebar-header">
                <?php
                // Get school settings for the school name (cached once per request)
                try {
                    $db_header = (new Database())->connect();
                } catch (Exception $e) {
                    $db_header = null;
                }
                $school_settings = getSchoolSettings();
                $s_name = htmlspecialchars($school_settings['school_name'] ?? 'SMS Dashboard');
                ?>
                <div class="sidebar-brand">
                    <img src="assets/images/icon-96x96.png" alt="" class="sidebar-brand-icon">
                    <div class="sidebar-brand-name">
                        <h2><?php echo $s_name; ?></h2>
                    </div>
                </div>
            </div>
            
            <div class="nav-menu">
                <!-- Main Navigation -->
                <?php $sms_home = sms_home_for_session(); ?>
                <a href="<?php echo $sms_home; ?>" class="nav-item <?php echo $current_page == basename($sms_home, '.php') ? 'active' : ''; ?>">
                    <span class="mi mi-dashboard"></span>
                    <span>Dashboard</span>
                </a>
                
                <?php if ($_SESSION['role'] == 'super_admin'): ?>
                <!-- Admin Menu Items (filtered by App Configuration) -->
                <?php if (app_feature_enabled('admin', 'calendar')): ?>
                <a href="calendar" class="nav-item <?php echo $current_page == 'calendar' ? 'active' : ''; ?>">
                    <span class="mi mi-event"></span>
                    <span>Calendar</span>
                </a>
                <?php endif; ?>
                
                <!-- Academics Section -->
                <?php if (app_feature_enabled('admin', 'academics')): ?>
                <?php $acad_active = in_array($current_page, ['classes', 'students', 'teachers', 'subjects', 'new_exams', 'exams', 'result_approvals'], true); ?>
                <div class="nav-group <?php echo $acad_active ? 'open has-active' : ''; ?>" id="academicsGroup">
                    <button type="button" class="nav-item nav-group-toggle" onclick="toggleNavGroup('academicsGroup')" aria-expanded="<?php echo $acad_active ? 'true' : 'false'; ?>" aria-controls="academicsSubmenu">
                        <span class="mi mi-school"></span>
                        <span>Academics</span>
                        <span class="mi nav-caret mi-expand_more"></span>
                    </button>

                    <div class="nav-submenu" id="academicsSubmenu">
                        <a href="classes" class="nav-item <?php echo $current_page == 'classes' ? 'active' : ''; ?>">
                            <span class="mi mi-school"></span>
                            <span>Classes</span>
                        </a>

                        <a href="students" class="nav-item <?php echo $current_page == 'students' ? 'active' : ''; ?>">
                            <span class="mi mi-groups"></span>
                            <span>Students</span>
                        </a>

                        <a href="teachers" class="nav-item <?php echo $current_page == 'teachers' ? 'active' : ''; ?>">
                            <span class="mi mi-people"></span>
                            <span>Teachers</span>
                        </a>

                        <a href="subjects" class="nav-item <?php echo $current_page == 'subjects' ? 'active' : ''; ?>">
                            <span class="mi mi-subject"></span>
                            <span>Subjects</span>
                        </a>

                        <a href="new_exams" class="nav-item <?php echo $current_page == 'new_exams' ? 'active' : ''; ?>">
                            <span class="mi mi-quiz"></span>
                            <span>Exams</span>
                        </a>

                        <?php if ($_SESSION['role'] === 'super_admin' || userHasPermission('exams.approve_results')): ?>
                        <a href="result_approvals" class="nav-item <?php echo $current_page == 'result_approvals' ? 'active' : ''; ?>">
                            <span class="mi mi-assignment_turned_in"></span>
                            <span>Result Approvals</span>
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>
                
                <?php if (app_feature_enabled('admin', 'parents')): ?>
                <a href="parents" class="nav-item <?php echo $current_page == 'parents' ? 'active' : ''; ?>">
                    <span class="mi mi-family_restroom"></span>
                    <span>Parents</span>
                </a>
                <?php endif; ?>
                
                <?php if (app_feature_enabled('admin', 'staff')): ?>
                <?php $hr_active = in_array($current_page, ['staff', 'payroll', 'departments'], true) || strpos($current_page, 'payroll_') === 0; ?>
                <div class="nav-group <?php echo $hr_active ? 'open has-active' : ''; ?>" id="humanResourceGroup">
                    <button type="button" class="nav-item nav-group-toggle" onclick="toggleNavGroup('humanResourceGroup')" aria-expanded="<?php echo $hr_active ? 'true' : 'false'; ?>" aria-controls="humanResourceSubmenu">
                        <span class="mi mi-badge"></span>
                        <span>Human Resource</span>
                        <span class="mi nav-caret mi-expand_more"></span>
                    </button>

                    <div class="nav-submenu" id="humanResourceSubmenu">
                        <a href="staff" class="nav-item <?php echo $current_page == 'staff' ? 'active' : ''; ?>">
                            <span class="mi mi-badge"></span>
                            <span>Staff</span>
                        </a>

                        <a href="departments" class="nav-item <?php echo $current_page == 'departments' ? 'active' : ''; ?>">
                            <span class="mi mi-account_tree"></span>
                            <span>Departments</span>
                        </a>

                        <a href="payroll" class="nav-item <?php echo ($current_page == 'payroll' || strpos($current_page, 'payroll_') === 0) ? 'active' : ''; ?>">
                            <span class="mi mi-payments"></span>
                            <span>Payroll</span>
                        </a>
                    </div>
                </div>
                <?php endif; ?>
                
                <?php if (app_feature_enabled('admin', 'printouts')): ?>
                <a href="printouts" class="nav-item <?php echo $current_page == 'printouts' ? 'active' : ''; ?>">
                    <span class="mi mi-print"></span>
                    <span>Printouts</span>
                </a>
                <?php endif; ?>
                
                <!-- School Management Section -->
                <?php if (app_feature_enabled('admin', 'school_management')): ?>
                <?php $sm_active = in_array($current_page, ['teacher_analytics', 'timetable', 'learning', 'shop'], true); ?>
                <div class="nav-group <?php echo $sm_active ? 'open has-active' : ''; ?>" id="schoolManagementGroup">
                    <button type="button" class="nav-item nav-group-toggle" onclick="toggleNavGroup('schoolManagementGroup')" aria-expanded="<?php echo $sm_active ? 'true' : 'false'; ?>" aria-controls="schoolManagementSubmenu">
                        <span class="mi mi-business"></span>
                        <span>School Management</span>
                        <span class="mi nav-caret mi-expand_more"></span>
                    </button>

                    <div class="nav-submenu" id="schoolManagementSubmenu">
                        <a href="teacher_analytics" class="nav-item <?php echo $current_page == 'teacher_analytics' ? 'active' : ''; ?>">
                            <span class="mi mi-analytics"></span>
                            <span>Teacher Analytics</span>
                        </a>

                        <a href="timetable" class="nav-item <?php echo $current_page == 'timetable' ? 'active' : ''; ?>">
                            <span class="mi mi-schedule"></span>
                            <span>Timetable</span>
                        </a>

                        <a href="learning" class="nav-item <?php echo $current_page == 'learning' ? 'active' : ''; ?>">
                            <span class="mi mi-menu_book"></span>
                            <span>Learning</span>
                        </a>

                        <a href="shop" class="nav-item <?php echo $current_page == 'shop' ? 'active' : ''; ?>">
                            <span class="mi mi-store"></span>
                            <span>Shop</span>
                        </a>
                    </div>
                </div>
                <?php endif; ?>
                
                <!-- Communication Section -->
                <?php if (app_feature_enabled('admin', 'communication')): ?>
                <?php $comm_active = in_array($current_page, ['announcements', 'sms', 'email', 'whatsapp'], true); ?>
                <div class="nav-group <?php echo $comm_active ? 'open has-active' : ''; ?>" id="communicationGroup">
                    <button type="button" class="nav-item nav-group-toggle" onclick="toggleNavGroup('communicationGroup')" aria-expanded="<?php echo $comm_active ? 'true' : 'false'; ?>" aria-controls="communicationSubmenu">
                        <span class="mi mi-forum"></span>
                        <span>Communication</span>
                        <span class="mi nav-caret mi-expand_more"></span>
                    </button>

                    <div class="nav-submenu" id="communicationSubmenu">
                        <a href="announcements" class="nav-item <?php echo $current_page == 'announcements' ? 'active' : ''; ?>">
                            <span class="mi mi-campaign"></span>
                            <span>Announcements</span>
                        </a>

                        <a href="sms" class="nav-item <?php echo $current_page == 'sms' ? 'active' : ''; ?>">
                            <span class="mi mi-sms"></span>
                            <span>SMS</span>
                        </a>

                        <a href="email" class="nav-item <?php echo $current_page == 'email' ? 'active' : ''; ?>">
                            <span class="mi mi-email"></span>
                            <span>Email</span>
                        </a>

                        <a href="whatsapp" class="nav-item <?php echo $current_page == 'whatsapp' ? 'active' : ''; ?>">
                            <span class="mi mi-chat"></span>
                            <span>WhatsApp</span>
                        </a>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Secretariat (front-office desk: visitors, meetings, reports & files) -->
                <?php if (app_feature_enabled('admin', 'secretarial')): ?>
                <?php
                $sec_pages  = ['secretariat', 'secretariat_meeting_reports', 'secretariat_attendance_register', 'file_organization', 'clearance'];
                $sec_active = in_array($current_page, $sec_pages, true);
                $sec_tab    = $_GET['tab'] ?? 'overview';
                ?>
                <div class="nav-group <?php echo $sec_active ? 'open has-active' : ''; ?>" id="secretariatGroup">
                    <button type="button" class="nav-item nav-group-toggle" onclick="toggleNavGroup('secretariatGroup')" aria-expanded="<?php echo $sec_active ? 'true' : 'false'; ?>" aria-controls="secretariatSubmenu">
                        <span class="mi mi-badge"></span>
                        <span>Secretarial</span>
                        <span class="mi nav-caret mi-expand_more"></span>
                    </button>

                    <div class="nav-submenu" id="secretariatSubmenu">
                        <a href="secretariat?tab=overview" class="nav-item <?php echo ($current_page === 'secretariat' && $sec_tab === 'overview') ? 'active' : ''; ?>">
                            <span class="mi mi-dashboard"></span>
                            <span>Overview</span>
                        </a>
                        <a href="secretariat?tab=visitors" class="nav-item <?php echo ($current_page === 'secretariat' && $sec_tab === 'visitors') ? 'active' : ''; ?>">
                            <span class="mi mi-how_to_reg"></span>
                            <span>Visitors</span>
                        </a>
                        <a href="secretariat?tab=meetings" class="nav-item <?php echo ($current_page === 'secretariat' && $sec_tab === 'meetings') ? 'active' : ''; ?>">
                            <span class="mi mi-event"></span>
                            <span>Meetings</span>
                        </a>
                        <a href="secretariat_meeting_reports" class="nav-item <?php echo $current_page === 'secretariat_meeting_reports' ? 'active' : ''; ?>">
                            <span class="mi mi-event_note"></span>
                            <span>Meeting Reports</span>
                        </a>
                        <a href="file_organization" class="nav-item <?php echo $current_page === 'file_organization' ? 'active' : ''; ?>">
                            <span class="mi mi-folder"></span>
                            <span>File Organization</span>
                        </a>
                        <a href="clearance" class="nav-item <?php echo $current_page === 'clearance' ? 'active' : ''; ?>">
                            <span class="mi mi-assignment_turned_in"></span>
                            <span>Clearance</span>
                        </a>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Library (book catalogue, borrowing/returns & late-return fines) -->
                <?php if (app_feature_enabled('admin', 'library')): ?>
                <?php
                $lib_active = in_array($current_page, ['library', 'library_register'], true);
                $lib_tab    = $_GET['tab'] ?? 'books';
                ?>
                <div class="nav-group <?php echo $lib_active ? 'open has-active' : ''; ?>" id="libraryGroup">
                    <button type="button" class="nav-item nav-group-toggle" onclick="toggleNavGroup('libraryGroup')" aria-expanded="<?php echo $lib_active ? 'true' : 'false'; ?>" aria-controls="librarySubmenu">
                        <span class="mi mi-library_books"></span>
                        <span>Library</span>
                        <span class="mi nav-caret mi-expand_more"></span>
                    </button>

                    <div class="nav-submenu" id="librarySubmenu">
                        <a href="library?tab=books" class="nav-item <?php echo ($lib_active && $lib_tab === 'books') ? 'active' : ''; ?>">
                            <span class="mi mi-library_books"></span>
                            <span>Catalogue</span>
                        </a>
                        <a href="library?tab=loans" class="nav-item <?php echo ($lib_active && $lib_tab === 'loans') ? 'active' : ''; ?>">
                            <span class="mi mi-swap_horiz"></span>
                            <span>Circulation</span>
                        </a>
                        <a href="library?tab=fines" class="nav-item <?php echo ($lib_active && $lib_tab === 'fines') ? 'active' : ''; ?>">
                            <span class="mi mi-payments"></span>
                            <span>Fines</span>
                        </a>
                        <a href="library?tab=settings" class="nav-item <?php echo ($lib_active && $lib_tab === 'settings') ? 'active' : ''; ?>">
                            <span class="mi mi-tune"></span>
                            <span>Settings</span>
                        </a>
                        <a href="library_register" class="nav-item <?php echo $current_page === 'library_register' ? 'active' : ''; ?>">
                            <span class="mi mi-print"></span>
                            <span>Registers</span>
                        </a>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Boarding (hostels, rooms & beds, wardens, boarders and assignments) -->
                <?php if (app_feature_enabled('admin', 'boarding')): ?>
                <?php $boarding_active = in_array($current_page, ['boarding_management', 'boarding_reports'], true); ?>
                <div class="nav-group <?php echo $boarding_active ? 'open has-active' : ''; ?>" id="boardingGroup">
                    <button type="button" class="nav-item nav-group-toggle" onclick="toggleNavGroup('boardingGroup')" aria-expanded="<?php echo $boarding_active ? 'true' : 'false'; ?>" aria-controls="boardingSubmenu">
                        <span class="mi mi-hotel"></span>
                        <span>Boarding</span>
                        <span class="mi nav-caret mi-expand_more"></span>
                    </button>

                    <div class="nav-submenu" id="boardingSubmenu">
                        <a href="boarding_management" class="nav-item <?php echo $current_page == 'boarding_management' ? 'active' : ''; ?>">
                            <span class="mi mi-hotel"></span>
                            <span>Boarding Management</span>
                        </a>
                        <a href="boarding_reports" class="nav-item <?php echo $current_page == 'boarding_reports' ? 'active' : ''; ?>">
                            <span class="mi mi-print"></span>
                            <span>Boarding Report</span>
                        </a>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Administration (App Config is always visible so access can be restored) -->
                <?php
                $admin_active = in_array($current_page, ['users', 'permissions', 'app_config', 'manage_credentials', 'superadmin_connect'], true);
                $admin_items_on = app_feature_enabled('admin', 'administration');
                ?>
                <div class="nav-group <?php echo $admin_active ? 'open has-active' : ''; ?>" id="administrationGroup">
                    <button type="button" class="nav-item nav-group-toggle" onclick="toggleNavGroup('administrationGroup')" aria-expanded="<?php echo $admin_active ? 'true' : 'false'; ?>" aria-controls="administrationSubmenu">
                        <span class="mi mi-admin_panel_settings"></span>
                        <span>Administration</span>
                        <span class="mi nav-caret mi-expand_more"></span>
                    </button>

                    <div class="nav-submenu" id="administrationSubmenu">
                        <?php if ($admin_items_on): ?>
                        <a href="users" class="nav-item <?php echo $current_page == 'users' ? 'active' : ''; ?>">
                            <span class="mi mi-manage_accounts"></span>
                            <span>Users</span>
                        </a>

                        <a href="manage_credentials" class="nav-item <?php echo $current_page == 'manage_credentials' ? 'active' : ''; ?>">
                            <span class="mi mi-vpn_key"></span>
                            <span>Login Credentials</span>
                        </a>

                        <a href="permissions" class="nav-item <?php echo $current_page == 'permissions' ? 'active' : ''; ?>">
                            <span class="mi mi-lock"></span>
                            <span>Permissions</span>
                        </a>
                        <?php endif; ?>

                        <a href="app_config" class="nav-item <?php echo $current_page == 'app_config' ? 'active' : ''; ?>">
                            <span class="mi mi-phone_android"></span>
                            <span>App Config</span>
                        </a>

                        <a href="superadmin_connect" class="nav-item <?php echo $current_page == 'superadmin_connect' ? 'active' : ''; ?>">
                            <span class="mi mi-link"></span>
                            <span>Connect to SuperAdmin</span>
                        </a>
                    </div>
                </div>

                <!-- Finance & Operations -->
                <?php if (app_feature_enabled('admin', 'finance')): ?>
                <?php
                // The finance workspace sections are surfaced here so the app has a
                // single navigation (mirrors the sections inside finance.php).
                $ops_active = ($current_page === 'finance');
                $ops_tab    = $ops_active ? (string)($_GET['tab'] ?? 'overview') : '';
                $ops_groups = [
                    'Fees' => [
                        ['components', 'Fee Structures',   'attach_money'],
                        ['balances',   'Student Balances', 'account_balance_wallet'],
                        ['discounts',  'Discounts',        'local_offer'],
                    ],
                    'Payments' => [
                        ['payments',   'Record Payment',   'payment'],
                        ['mpesa',      'M-Pesa',           'phone_android'],
                        ['settings',   'Payment Settings', 'settings'],
                        ['api_config', 'API Channels',     'api'],
                    ],
                    'Accounts' => [
                        ['expenses',   'Expenses',         'money_off'],
                        ['income',     'Income',           'trending_up'],
                        ['fines',      'Fines',            'payments'],
                        ['reports',    'Reports',          'assessment'],
                        ['analysis',   'Analysis',         'analytics'],
                    ],
                    'Communication' => [
                        ['sms',        'SMS Alerts',       'sms'],
                    ],
                ];
                ?>
                <div class="nav-group <?php echo $ops_active ? 'open has-active' : ''; ?>" id="operationsGroup">
                    <button type="button" class="nav-item nav-group-toggle" onclick="toggleNavGroup('operationsGroup')" aria-expanded="<?php echo $ops_active ? 'true' : 'false'; ?>" aria-controls="operationsSubmenu">
                        <span class="mi mi-account_balance"></span>
                        <span>Finance &amp; Operations</span>
                        <span class="mi nav-caret mi-expand_more"></span>
                    </button>

                    <div class="nav-submenu" id="operationsSubmenu">
                        <a href="finance?tab=overview" class="nav-item <?php echo $ops_tab === 'overview' ? 'active' : ''; ?>">
                            <span class="mi mi-dashboard"></span>
                            <span>Overview</span>
                        </a>
                        <?php foreach ($ops_groups as $ops_gname => $ops_items): ?>
                        <div class="nav-section-title"><?php echo htmlspecialchars($ops_gname, ENT_QUOTES, 'UTF-8'); ?></div>
                        <?php foreach ($ops_items as $ops_item): ?>
                        <a href="finance?tab=<?php echo htmlspecialchars($ops_item[0], ENT_QUOTES, 'UTF-8'); ?>" class="nav-item <?php echo $ops_tab === $ops_item[0] ? 'active' : ''; ?>">
                            <span class="mi <?php echo 'mi-' . $ops_item[2]; ?>"></span>
                            <span><?php echo htmlspecialchars($ops_item[1], ENT_QUOTES, 'UTF-8'); ?></span>
                        </a>
                        <?php endforeach; ?>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Settings -->
                <?php if (app_feature_enabled('admin', 'settings')): ?>
                <a href="settings" class="nav-item <?php echo $current_page == 'settings' ? 'active' : ''; ?>">
                    <span class="mi mi-settings"></span>
                    <span>Settings</span>
                </a>
                <?php endif; ?>

                <!-- System & Data -->
                <?php if (app_feature_enabled('admin', 'system')): ?>
                <?php $system_active = in_array($current_page, ['backup', 'backup_settings', 'documentation', 'school_resources', 'logs'], true); ?>
                <div class="nav-group <?php echo $system_active ? 'open has-active' : ''; ?>" id="systemGroup">
                    <button type="button" class="nav-item nav-group-toggle" onclick="toggleNavGroup('systemGroup')" aria-expanded="<?php echo $system_active ? 'true' : 'false'; ?>" aria-controls="systemSubmenu">
                        <span class="mi mi-storage"></span>
                        <span>System &amp; Data</span>
                        <span class="mi nav-caret mi-expand_more"></span>
                    </button>

                    <div class="nav-submenu" id="systemSubmenu">
                        <a href="backup_settings" class="nav-item <?php echo in_array($current_page, ['backup', 'backup_settings'], true) ? 'active' : ''; ?>">
                            <span class="mi mi-backup"></span>
                            <span>Backup</span>
                        </a>

                        <a href="school_resources" class="nav-item <?php echo $current_page == 'school_resources' ? 'active' : ''; ?>">
                            <span class="mi mi-library_books"></span>
                            <span>School Resources</span>
                        </a>

                        <a href="documentation" class="nav-item <?php echo $current_page == 'documentation' ? 'active' : ''; ?>">
                            <span class="mi mi-menu_book"></span>
                            <span>Documentation</span>
                        </a>

                        <a href="logs" class="nav-item <?php echo $current_page == 'logs' ? 'active' : ''; ?>">
                            <span class="mi mi-history"></span>
                            <span>Logs</span>
                        </a>
                    </div>
                </div>
                <?php endif; ?>
                
                <?php elseif ($_SESSION['role'] == 'custom' && ($_SESSION['portal'] ?? '') === 'finance' && userHasPermission('finance.view')): ?>
                <!-- Finance Portal: the finance menu IS the main menu (single navigation) -->
                <?php
                // Mirrors the sections inside finance.php so the sidebar is the one menu.
                $fin_groups = [
                    'Fees' => ['icon' => 'receipt_long', 'items' => [
                        ['components', 'Fee Structures',    'attach_money'],
                        ['balances',   'Student Balances',  'account_balance_wallet'],
                        ['discounts',  'Discounts',         'local_offer'],
                    ]],
                    'Payments' => ['icon' => 'payments', 'items' => [
                        ['payments',   'Record Payment',    'payment'],
                        ['mpesa',      'M-Pesa',            'phone_android'],
                        ['settings',   'Payment Settings',  'settings'],
                        ['api_config', 'API Channels',      'api'],
                    ]],
                    'Accounts' => ['icon' => 'account_balance', 'items' => [
                        ['expenses',   'Expenses',          'money_off'],
                        ['income',     'Income',            'trending_up'],
                        ['fines',      'Fines',             'payments'],
                        ['reports',    'Reports',           'assessment'],
                        ['analysis',   'Analysis',          'analytics'],
                    ]],
                    'Communication' => ['icon' => 'forum', 'items' => [
                        ['sms',        'SMS Alerts',        'sms'],
                    ]],
                ];
                $fin_active_tab = ($current_page === 'finance') ? (string)($_GET['tab'] ?? 'overview') : '';
                ?>
                <a href="finance?tab=overview" class="nav-item <?php echo $fin_active_tab === 'overview' ? 'active' : ''; ?>">
                    <span class="mi mi-dashboard"></span>
                    <span>Overview</span>
                </a>
                <?php foreach ($fin_groups as $fin_gname => $fin_g):
                    $fin_gid = 'fin' . preg_replace('/[^a-z]/', '', strtolower($fin_gname)) . 'Group';
                    $fin_g_active = in_array($fin_active_tab, array_column($fin_g['items'], 0), true);
                ?>
                <div class="nav-group <?php echo $fin_g_active ? 'open has-active' : ''; ?>" id="<?php echo $fin_gid; ?>">
                    <button type="button" class="nav-item nav-group-toggle" onclick="toggleNavGroup('<?php echo $fin_gid; ?>')" aria-expanded="<?php echo $fin_g_active ? 'true' : 'false'; ?>" aria-controls="<?php echo $fin_gid; ?>Submenu">
                        <span class="mi <?php echo 'mi-' . ($fin_g['icon']); ?>"></span>
                        <span><?php echo htmlspecialchars($fin_gname, ENT_QUOTES, 'UTF-8'); ?></span>
                        <span class="mi nav-caret mi-expand_more"></span>
                    </button>

                    <div class="nav-submenu" id="<?php echo $fin_gid; ?>Submenu">
                        <?php foreach ($fin_g['items'] as $fin_item): ?>
                        <a href="finance?tab=<?php echo htmlspecialchars($fin_item[0], ENT_QUOTES, 'UTF-8'); ?>" class="nav-item <?php echo $fin_active_tab === $fin_item[0] ? 'active' : ''; ?>">
                            <span class="mi <?php echo 'mi-' . ($fin_item[2]); ?>"></span>
                            <span><?php echo htmlspecialchars($fin_item[1], ENT_QUOTES, 'UTF-8'); ?></span>
                        </a>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endforeach; ?>

                <div class="nav-section">
                    <div class="nav-section-title">Settings &amp; Tools</div>
                    <a href="my_account" class="nav-item <?php echo $current_page == 'my_account' ? 'active' : ''; ?>">
                        <span class="mi mi-account_circle"></span>
                        <span>My Account</span>
                    </a>
                </div>

                <?php elseif ($_SESSION['role'] == 'custom'): ?>
                <!-- Custom Role Users - Permission-Driven Menu (matches the central page guard) -->
                <?php
                /**
                 * A menu link is only rendered when the user can actually open the
                 * page, using the exact same page->permission map as the central
                 * guard (includes/staff_access.php). This keeps the menu and the
                 * "no bypass" enforcement perfectly in sync.
                 */
                $sms_can = function (string $page): bool {
                    static $map = null;
                    if ($map === null) { $map = sms_staff_page_permissions(); }
                    if (!isset($map[$page])) { return false; }
                    return userHasPermission($map[$page]);
                };

                // Page => [ label, material icon ]; grouped for the sidebar.
                $sms_menu_groups = [
                    'Finance' => [
                        'icon' => 'account_balance',
                        'items' => [
                            'finance'             => ['Finance', 'account_balance'],
                            'manage_fee_components' => ['Fee Structures', 'receipt_long'],
                            'print_fee_balances'  => ['Fee Balances', 'balance'],
                            'payment_history'     => ['Payment History', 'history'],
                        ],
                    ],
                    'Students' => [
                        'icon' => 'groups',
                        'items' => [
                            'students'            => ['Students', 'groups'],
                            'parents'             => ['Parents', 'family_restroom'],
                            'classes'             => ['Classes', 'school'],
                        ],
                    ],
                    'Boarding' => [
                        'icon' => 'hotel',
                        'items' => [
                            'boarding_management' => ['Boarding Management', 'hotel'],
                            'boarding_reports'    => ['Boarding Report', 'print'],
                        ],
                    ],
                    'HR & Staff' => [
                        'icon' => 'badge',
                        'items' => [
                            'staff'              => ['Staff', 'badge'],
                            'departments'        => ['Departments', 'account_tree'],
                            'payroll'            => ['Payroll', 'payments'],
                            'teachers'           => ['Teachers', 'people'],
                            'teacher_analytics'  => ['Teacher Analytics', 'analytics'],
                            'student_attendance' => ['Student Attendance', 'how_to_reg'],
                        ],
                    ],
                    'Exams' => [
                        'icon' => 'quiz',
                        'items' => [
                            'new_exams'    => ['Exams', 'quiz'],
                            'exam_reports' => ['Exam Reports', 'assessment'],
                            'printouts'    => ['Printouts', 'print'],
                        ],
                    ],
                    'Academics' => [
                        'icon' => 'school',
                        'items' => [
                            'subjects'               => ['Subjects', 'subject'],
                            'academic_configuration' => ['Academic Settings', 'tune'],
                        ],
                    ],
                    'Secretarial' => [
                        'icon' => 'badge',
                        'items' => [
                            'secretariat'                 => ['Secretarial', 'how_to_reg'],
                            'secretariat_meeting_reports' => ['Meeting Reports', 'event_note'],
                            'file_organization'           => ['File Organization', 'folder'],
                            'clearance'                   => ['Clearance', 'assignment_turned_in'],
                        ],
                    ],
                    'Library' => [
                        'icon' => 'library_books',
                        'items' => [
                            'library' => ['Library', 'library_books'],
                            'library_register' => ['Book Registers', 'print'],
                        ],
                    ],
                    'Administration' => [
                        'icon' => 'admin_panel_settings',
                        'items' => [
                            'users'              => ['Users', 'manage_accounts'],
                            'manage_credentials' => ['Login Credentials', 'vpn_key'],
                            'permissions'        => ['Permissions', 'lock'],
                            'settings'           => ['Settings', 'settings'],
                            'app_config'         => ['App Config', 'phone_android'],
                            'backup_settings'    => ['Backup', 'backup'],
                        ],
                    ],
                ];

                // Pages that live outside the app root (reports/).
                $sms_page_urls = [
                    'payment_history'    => 'reports/payment_history.php',
                ];

                // Map sidebar groups to the Staff App feature toggles.
                $sms_group_features = [
                    'Finance'        => 'finance',
                    'Students'       => 'students',
                    'Boarding'       => 'boarding',
                    'HR & Staff'     => 'hr_staff',
                    'Exams'          => 'exams',
                    'Academics'      => 'academics',
                    'Administration' => 'administration',
                ];
                ?>
                <?php foreach ($sms_menu_groups as $sms_group_name => $sms_group):
                    $sms_group_feature = $sms_group_features[$sms_group_name] ?? null;
                    if ($sms_group_feature !== null && !app_feature_enabled('staff', $sms_group_feature)) { continue; }
                    $sms_visible_items = [];
                    foreach ($sms_group['items'] as $sms_page => $sms_meta) {
                        if ($sms_can($sms_page)) { $sms_visible_items[$sms_page] = $sms_meta; }
                    }
                    if (empty($sms_visible_items)) { continue; }
                    $sms_group_id = 'staff' . preg_replace('/[^a-z]/', '', strtolower($sms_group_name)) . 'Group';
                    $sms_group_active = isset($sms_visible_items[$current_page]);
                ?>
                <div class="nav-group <?php echo $sms_group_active ? 'open has-active' : ''; ?>" id="<?php echo $sms_group_id; ?>">
                    <button type="button" class="nav-item nav-group-toggle" onclick="toggleNavGroup('<?php echo $sms_group_id; ?>')" aria-expanded="<?php echo $sms_group_active ? 'true' : 'false'; ?>" aria-controls="<?php echo $sms_group_id; ?>Submenu">
                        <span class="mi <?php echo 'mi-' . ($sms_group['icon']); ?>"></span>
                        <span><?php echo htmlspecialchars($sms_group_name, ENT_QUOTES, 'UTF-8'); ?></span>
                        <span class="mi nav-caret mi-expand_more"></span>
                    </button>

                    <div class="nav-submenu" id="<?php echo $sms_group_id; ?>Submenu">
                        <?php foreach ($sms_visible_items as $sms_page => $sms_meta):
                            $sms_url = $sms_page_urls[$sms_page] ?? ($sms_page . '.php');
                        ?>
                        <a href="<?php echo $sms_url; ?>" class="nav-item <?php echo $current_page === $sms_page ? 'active' : ''; ?>">
                            <span class="mi <?php echo 'mi-' . ($sms_meta[1]); ?>"></span>
                            <span><?php echo htmlspecialchars($sms_meta[0], ENT_QUOTES, 'UTF-8'); ?></span>
                        </a>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endforeach; ?>

                <?php if (app_feature_enabled('staff', 'my_account')): ?>
                <div class="nav-section">
                    <div class="nav-section-title">Settings &amp; Tools</div>
                    <a href="my_account" class="nav-item <?php echo $current_page == 'my_account' ? 'active' : ''; ?>">
                        <span class="mi mi-account_circle"></span>
                        <span>My Account</span>
                    </a>
                </div>
                <?php endif; ?>
                
                <?php elseif ($_SESSION['role'] == 'teacher'): ?>
                <!-- Teacher Menu Items (filtered by App Configuration) -->
                <?php if (app_feature_enabled('teacher', 'classes')): ?>
                <a href="my_classes" class="nav-item <?php echo $current_page == 'my_classes' ? 'active' : ''; ?>">
                    <span class="mi mi-school"></span>
                    <span>My Classes</span>
                </a>
                <?php endif; ?>
                
                <?php if (app_feature_enabled('teacher', 'students')): ?>
                <a href="my_students" class="nav-item <?php echo $current_page == 'my_students' ? 'active' : ''; ?>">
                    <span class="mi mi-groups"></span>
                    <span>My Students</span>
                </a>
                <?php endif; ?>
                
                <?php if (app_feature_enabled('teacher', 'assignments')): ?>
                <a href="teacher_assignments" class="nav-item <?php echo $current_page == 'teacher_assignments' ? 'active' : ''; ?>">
                    <span class="mi mi-assignment"></span>
                    <span>Assignments</span>
                </a>
                <?php endif; ?>
                
                <?php if (app_feature_enabled('teacher', 'attendance')): ?>
                <a href="attendance" class="nav-item <?php echo $current_page == 'attendance' ? 'active' : ''; ?>">
                    <span class="mi mi-how_to_reg"></span>
                    <span>Attendance</span>
                </a>
                <?php endif; ?>
                
                <?php if (app_feature_enabled('teacher', 'grades')): ?>
                <a href="grades" class="nav-item <?php echo $current_page == 'grades' ? 'active' : ''; ?>">
                    <span class="mi mi-grade"></span>
                    <span>Grades</span>
                </a>
                <?php endif; ?>
                
                <?php if (app_feature_enabled('teacher', 'timetable')): ?>
                <a href="my_timetable" class="nav-item <?php echo $current_page == 'my_timetable' ? 'active' : ''; ?>">
                    <span class="mi mi-schedule"></span>
                    <span>My Timetable</span>
                </a>
                <?php endif; ?>
                
                <!-- Additional Menu Section -->
                <div class="nav-section">
                    <div class="nav-section-title">Settings & Tools</div>
                    
                    <a href="my_account" class="nav-item <?php echo $current_page == 'my_account' ? 'active' : ''; ?>">
                        <span class="mi mi-account_circle"></span>
                        <span>My Account</span>
                    </a>
                    
                    <a href="teacher_tools" class="nav-item <?php echo $current_page == 'teacher_tools' ? 'active' : ''; ?>">
                        <span class="mi mi-build"></span>
                        <span>Teacher Tools</span>
                    </a>
                    
                    <a href="settings" class="nav-item <?php echo $current_page == 'settings' ? 'active' : ''; ?>">
                        <span class="mi mi-settings"></span>
                        <span>Settings</span>
                    </a>
                </div>
                
                <?php elseif ($_SESSION['role'] == 'parent'): ?>
                <!-- Parent Menu Items (filtered by App Configuration) -->
                <?php if (app_feature_enabled('parent', 'children')): ?>
                <a href="my_children" class="nav-item <?php echo $current_page == 'my_children' ? 'active' : ''; ?>">
                    <span class="mi mi-groups"></span>
                    <span>My Children</span>
                </a>
                <?php endif; ?>
                
                <?php if (app_feature_enabled('parent', 'assignments')): ?>
                <a href="parent_assignments" class="nav-item <?php echo $current_page == 'parent_assignments' ? 'active' : ''; ?>">
                    <span class="mi mi-assignment"></span>
                    <span>Assignments</span>
                </a>
                <?php endif; ?>
                
                <?php if (app_feature_enabled('parent', 'attendance')): ?>
                <a href="attendance_reports" class="nav-item <?php echo $current_page == 'attendance_reports' ? 'active' : ''; ?>">
                    <span class="mi mi-how_to_reg"></span>
                    <span>Attendance</span>
                </a>
                <?php endif; ?>
                
                <?php if (app_feature_enabled('parent', 'results')): ?>
                <a href="grade_reports" class="nav-item <?php echo $current_page == 'grade_reports' ? 'active' : ''; ?>">
                    <span class="mi mi-grade"></span>
                    <span>Grades</span>
                </a>
                <?php endif; ?>
                
                <?php if (app_feature_enabled('parent', 'fees')): ?>
                <a href="fee_payments" class="nav-item <?php echo $current_page == 'fee_payments' ? 'active' : ''; ?>">
                    <span class="mi mi-account_balance_wallet"></span>
                    <span>Fee Payments</span>
                </a>
                <?php endif; ?>
                
                <?php if (app_feature_enabled('parent', 'reports')): ?>
                <a href="parent_reports" class="nav-item <?php echo $current_page == 'parent_reports' ? 'active' : ''; ?>">
                    <span class="mi mi-print"></span>
                    <span>Reports</span>
                </a>
                <?php endif; ?>
                
                <!-- Additional Menu Section -->
                <div class="nav-section">
                    <div class="nav-section-title">Settings & Tools</div>
                    
                    <a href="my_account" class="nav-item <?php echo $current_page == 'my_account' ? 'active' : ''; ?>">
                        <span class="mi mi-account_circle"></span>
                        <span>My Account</span>
                    </a>
                    
                    <a href="settings" class="nav-item <?php echo $current_page == 'settings' ? 'active' : ''; ?>">
                        <span class="mi mi-settings"></span>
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
                        <span class="mi mi-menu"></span>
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
                        <span class="mi mi-notifications_none"></span>
                        <?php if ($unread_count_header > 0): ?>
                        <span class="notification-badge"><?php echo $unread_count_header; ?></span>
                        <?php endif; ?>
                    </button>

                    <!-- Account menu -->
                    <div class="tb-account-wrap">
                        <button type="button" class="tb-account-btn" id="accountMenuBtn" onclick="toggleAccountMenu()" aria-haspopup="true" aria-expanded="false" title="Account menu">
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
                            <span class="mi tb-caret mi-expand_more"></span>
                        </button>

                        <div class="account-dropdown" id="accountDropdown">
                            <div class="account-menu-header">
                                <span class="account-menu-name"><?php echo htmlspecialchars($_SESSION['full_name']); ?></span>
                                <span class="account-menu-role"><?php echo ucfirst(str_replace('_', ' ', $_SESSION['role'])); ?></span>
                            </div>

                            <a href="my_account" class="account-menu-item">
                                <span class="mi mi-account_circle"></span>
                                <span>My Account</span>
                            </a>
                            <a href="settings" class="account-menu-item">
                                <span class="mi mi-settings"></span>
                                <span>Settings</span>
                            </a>
                            <a href="documentation" class="account-menu-item">
                                <span class="mi mi-menu_book"></span>
                                <span>Documentation</span>
                            </a>

                            <div class="account-menu-divider"></div>

                            <button type="button" class="account-menu-item" id="themeToggleBtn" onclick="toggleTheme()">
                                <span class="mi mi-dark_mode" id="themeIcon"></span>
                                <span>Theme</span>
                            </button>

                            <button type="button" class="account-menu-item" id="installAppBtn">
                                <span class="mi mi-install_mobile"></span>
                                <span>Install app</span>
                            </button>

                            <div class="account-menu-divider"></div>

                            <a href="logout" class="account-menu-item">
                                <span class="mi mi-logout"></span>
                                <span>Logout</span>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Notification Dropdown -->
            <div class="notification-dropdown" id="notificationDropdown">
                <div class="notification-header">
                    <h4 class="nd-title">Notifications</h4>
                    <?php if ($unread_count_header > 0): ?>
                    <a href="notifications?mark_all_read=1" class="nd-action">Mark all as read</a>
                    <?php endif; ?>
                </div>
                
                <!-- Upcoming Events Section -->
                <?php if (!empty($upcoming_events_header)): ?>
                <div class="nd-events">
                    <div class="nd-events-title">
                        <span class="mi mi-event"></span>
                        <span>Upcoming events</span>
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
                    <div class="nd-event">
                        <div class="nd-event-name"><?php echo htmlspecialchars($event['title']); ?></div>
                        <div class="nd-event-meta">
                            <span class="nd-event-when"><?php echo $time_text; ?></span>
                            <?php if ($event['event_time']): ?>
                                <span><?php echo date('g:i A', strtotime($event['event_time'])); ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
                
                <div class="notification-list">
                    <?php if (empty($recent_notifications)): ?>
                    <div class="nd-empty">
                        <span class="mi mi-notifications_none"></span>
                        <p>No notifications</p>
                    </div>
                    <?php else: ?>
                        <?php foreach ($recent_notifications as $notif): ?>
                        <?php
                        switch ($notif['type']) {
                            case 'success': $nd_icon = 'check_circle'; break;
                            case 'warning': $nd_icon = 'warning'; break;
                            case 'error':   $nd_icon = 'error'; break;
                            default:        $nd_icon = 'info'; break;
                        }
                        $nd_time = strtotime($notif['created_at']);
                        $nd_diff = time() - $nd_time;
                        if ($nd_diff < 60) {
                            $nd_when = 'Just now';
                        } elseif ($nd_diff < 3600) {
                            $nd_when = floor($nd_diff / 60) . ' min ago';
                        } elseif ($nd_diff < 86400) {
                            $nd_when = floor($nd_diff / 3600) . ' hours ago';
                        } elseif ($nd_diff < 604800) {
                            $nd_when = floor($nd_diff / 86400) . ' days ago';
                        } else {
                            $nd_when = date('M d', $nd_time);
                        }
                        ?>
                        <div class="notification-item <?php echo !$notif['is_read'] ? 'unread' : ''; ?>" onclick="window.location.href='notifications?mark_read=<?php echo (int)$notif['id']; ?>'">
                            <span class="nd-icon mi mi-<?php echo $nd_icon; ?>"></span>
                            <div class="nd-body">
                                <p class="nd-notif-title"><?php echo htmlspecialchars($notif['title']); ?></p>
                                <p class="nd-notif-msg"><?php echo htmlspecialchars(substr($notif['message'], 0, 60)) . (strlen($notif['message']) > 60 ? '...' : ''); ?></p>
                                <p class="nd-notif-time"><?php echo $nd_when; ?></p>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                <div class="notification-footer">
                    <a href="<?php echo ($_SESSION['role'] == 'super_admin') ? 'admin_notifications' : 'notifications'; ?>" class="nd-viewall">View all notifications</a>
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

// Close sidebar when clicking on nav items on mobile (except group toggles)
document.addEventListener('DOMContentLoaded', function() {
    const navItems = document.querySelectorAll('.nav-item:not(.nav-group-toggle)');
    navItems.forEach(item => {
        item.addEventListener('click', function() {
            if (window.innerWidth <= 768) {
                closeSidebar();
            }
        });
    });
});

// Collapsible sidebar menu groups
function toggleNavGroup(id) {
    const group = document.getElementById(id);
    if (!group) return;
    const isOpen = group.classList.toggle('open');
    const btn = group.querySelector('.nav-group-toggle');
    if (btn) btn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
}

// Account menu
function toggleAccountMenu() {
    const dropdown = document.getElementById('accountDropdown');
    const btn = document.getElementById('accountMenuBtn');
    if (!dropdown) return;
    const show = !dropdown.classList.contains('show');
    dropdown.classList.toggle('show', show);
    if (btn) btn.setAttribute('aria-expanded', show ? 'true' : 'false');
    const notif = document.getElementById('notificationDropdown');
    if (notif) notif.classList.remove('show');
}

// Notification functions
function toggleNotifications() {
    const dropdown = document.getElementById('notificationDropdown');
    dropdown.classList.toggle('show');
    const account = document.getElementById('accountDropdown');
    if (account) {
        account.classList.remove('show');
        const btn = document.getElementById('accountMenuBtn');
        if (btn) btn.setAttribute('aria-expanded', 'false');
    }
}

// Close notification dropdown when clicking outside
document.addEventListener('click', function(event) {
    const dropdown = document.getElementById('notificationDropdown');
    const notificationBtn = document.querySelector('.tb-btn[onclick="toggleNotifications()"], .tb-btn[title="Notifications"]');
    
    if (dropdown && !dropdown.contains(event.target) && notificationBtn && !notificationBtn.contains(event.target)) {
        dropdown.classList.remove('show');
    }
});

// Close account dropdown when clicking outside or pressing Escape
document.addEventListener('click', function(event) {
    const dropdown = document.getElementById('accountDropdown');
    const btn = document.getElementById('accountMenuBtn');
    if (dropdown && dropdown.classList.contains('show') && !dropdown.contains(event.target) && btn && !btn.contains(event.target)) {
        dropdown.classList.remove('show');
        btn.setAttribute('aria-expanded', 'false');
    }
});

document.addEventListener('keydown', function(event) {
    if (event.key !== 'Escape') return;
    const dropdown = document.getElementById('accountDropdown');
    const btn = document.getElementById('accountMenuBtn');
    if (dropdown && dropdown.classList.contains('show')) {
        dropdown.classList.remove('show');
        if (btn) btn.setAttribute('aria-expanded', 'false');
    }
});

/* ── Theme Toggle ─────────────────────────────────────────────────────── */
function applyTheme(theme) {
    if (window.monoTheme && typeof window.monoTheme.apply === 'function') {
        window.monoTheme.apply(theme);
        return;
    }
    var applied = (theme === 'light' || theme === 'dark') ? theme
        : ((window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) ? 'dark' : 'light');
    document.documentElement.setAttribute('data-theme-mode', theme);
    document.documentElement.setAttribute('data-theme', applied);
    localStorage.setItem('sms_theme', theme);
    const icon  = document.getElementById('themeIcon');
    const label = document.getElementById('themeLabel');
    const labelText = theme === 'system' ? 'System' : (theme === 'dark' ? 'Dark' : 'Light');
    if (icon)  icon.className    = 'mi ' + (applied === 'dark' ? 'mi-light_mode' : 'mi-dark_mode');
    if (label) label.textContent = labelText;
}

function toggleTheme() {
    if (window.monoTheme && typeof window.monoTheme.toggle === 'function') {
        window.monoTheme.toggle();
        return;
    }
    const current = document.documentElement.getAttribute('data-theme') || 'light';
    applyTheme(current === 'dark' ? 'light' : 'dark');
}

// Set correct icon on page load
document.addEventListener('DOMContentLoaded', function() {
    const saved = localStorage.getItem('sms_theme') || 'system';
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