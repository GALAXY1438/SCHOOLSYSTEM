<?php
require_once __DIR__ . '/functions.php';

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
    
    <link rel="preload" href="assets/fonts/MaterialIcons-Regular.woff2" as="font" type="font/woff2" crossorigin>
    <link href="assets/css/material-icons.css?v=1" rel="stylesheet">
    <script>(function(){try{var t=localStorage.getItem('sms_theme')||'light';document.documentElement.classList.add('theme-booting');document.documentElement.setAttribute('data-theme',t);}catch(e){}})();</script>
    
    <!-- Register Service Worker -->
    <script>
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', function () {
                navigator.serviceWorker.register('service-worker.js', { scope: './' })
                    .catch(function (err) { console.log('SW registration failed', err); });
            });
        }
    </script>
    
    <link rel="stylesheet" href="assets/css/app.css?v=1">

    <!-- Monochrome theme (black & white, light/dark) -->
    <link rel="stylesheet" href="assets/css/mono-theme.css?v=7">
    <link rel="stylesheet" href="assets/css/row-actions.css?v=1">
    <script src="assets/js/theme.js?v=1" defer></script>
    <script src="assets/js/row-actions.js?v=1" defer></script>
    <script src="assets/js/pwa.js?v=1" defer></script>

    <script>
        /* Apply saved theme BEFORE paint to avoid flash */
        (function() {
            var t = localStorage.getItem('sms_theme') || 'light';
            document.documentElement.classList.add('theme-booting');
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
                    <span class="material-icons">dashboard</span>
                    <span>Dashboard</span>
                </a>
                
                <?php if ($_SESSION['role'] == 'super_admin'): ?>
                <!-- Admin Menu Items -->
                <a href="calendar.php" class="nav-item <?php echo $current_page == 'calendar' ? 'active' : ''; ?>">
                    <span class="material-icons">event</span>
                    <span>Calendar</span>
                </a>
                
                <!-- Academics Section -->
                <?php $acad_active = in_array($current_page, ['classes', 'students', 'teachers', 'subjects', 'new_exams', 'exams'], true); ?>
                <div class="nav-group <?php echo $acad_active ? 'open has-active' : ''; ?>" id="academicsGroup">
                    <button type="button" class="nav-item nav-group-toggle" onclick="toggleNavGroup('academicsGroup')" aria-expanded="<?php echo $acad_active ? 'true' : 'false'; ?>" aria-controls="academicsSubmenu">
                        <span class="material-icons">school</span>
                        <span>Academics</span>
                        <span class="material-icons nav-caret">expand_more</span>
                    </button>

                    <div class="nav-submenu" id="academicsSubmenu">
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

                        <a href="new_exams.php" class="nav-item <?php echo $current_page == 'new_exams' ? 'active' : ''; ?>">
                            <span class="material-icons">quiz</span>
                            <span>Exams</span>
                        </a>
                    </div>
                </div>
                
                <a href="parents.php" class="nav-item <?php echo $current_page == 'parents' ? 'active' : ''; ?>">
                    <span class="material-icons">family_restroom</span>
                    <span>Parents</span>
                </a>
                
                <a href="staff.php" class="nav-item <?php echo $current_page == 'staff' ? 'active' : ''; ?>">
                    <span class="material-icons">badge</span>
                    <span>Staff</span>
                </a>
                
                <a href="printouts.php" class="nav-item <?php echo $current_page == 'printouts' ? 'active' : ''; ?>">
                    <span class="material-icons">print</span>
                    <span>Printouts</span>
                </a>
                
                <!-- School Management Section -->
                <?php $sm_active = in_array($current_page, ['teacher_analytics', 'timetable', 'learning', 'shop'], true); ?>
                <div class="nav-group <?php echo $sm_active ? 'open has-active' : ''; ?>" id="schoolManagementGroup">
                    <button type="button" class="nav-item nav-group-toggle" onclick="toggleNavGroup('schoolManagementGroup')" aria-expanded="<?php echo $sm_active ? 'true' : 'false'; ?>" aria-controls="schoolManagementSubmenu">
                        <span class="material-icons">business</span>
                        <span>School Management</span>
                        <span class="material-icons nav-caret">expand_more</span>
                    </button>

                    <div class="nav-submenu" id="schoolManagementSubmenu">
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
                </div>
                
                <!-- Communication Section -->
                <?php $comm_active = in_array($current_page, ['announcements', 'sms', 'email', 'whatsapp'], true); ?>
                <div class="nav-group <?php echo $comm_active ? 'open has-active' : ''; ?>" id="communicationGroup">
                    <button type="button" class="nav-item nav-group-toggle" onclick="toggleNavGroup('communicationGroup')" aria-expanded="<?php echo $comm_active ? 'true' : 'false'; ?>" aria-controls="communicationSubmenu">
                        <span class="material-icons">forum</span>
                        <span>Communication</span>
                        <span class="material-icons nav-caret">expand_more</span>
                    </button>

                    <div class="nav-submenu" id="communicationSubmenu">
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
                </div>
                
                <!-- Administration -->
                <?php $admin_active = in_array($current_page, ['users', 'permissions', 'app_config', 'settings', 'manage_credentials'], true); ?>
                <div class="nav-group <?php echo $admin_active ? 'open has-active' : ''; ?>" id="administrationGroup">
                    <button type="button" class="nav-item nav-group-toggle" onclick="toggleNavGroup('administrationGroup')" aria-expanded="<?php echo $admin_active ? 'true' : 'false'; ?>" aria-controls="administrationSubmenu">
                        <span class="material-icons">admin_panel_settings</span>
                        <span>Administration</span>
                        <span class="material-icons nav-caret">expand_more</span>
                    </button>

                    <div class="nav-submenu" id="administrationSubmenu">
                        <a href="users.php" class="nav-item <?php echo $current_page == 'users' ? 'active' : ''; ?>">
                            <span class="material-icons">manage_accounts</span>
                            <span>Users</span>
                        </a>

                        <a href="manage_credentials.php" class="nav-item <?php echo $current_page == 'manage_credentials' ? 'active' : ''; ?>">
                            <span class="material-icons">vpn_key</span>
                            <span>Login Credentials</span>
                        </a>

                        <a href="permissions.php" class="nav-item <?php echo $current_page == 'permissions' ? 'active' : ''; ?>">
                            <span class="material-icons">lock</span>
                            <span>Permissions</span>
                        </a>

                        <a href="app_config.php" class="nav-item <?php echo $current_page == 'app_config' ? 'active' : ''; ?>">
                            <span class="material-icons">phone_android</span>
                            <span>App Config</span>
                        </a>

                        <a href="settings.php" class="nav-item <?php echo $current_page == 'settings' ? 'active' : ''; ?>">
                            <span class="material-icons">settings</span>
                            <span>Settings</span>
                        </a>
                    </div>
                </div>

                <!-- Finance & Operations -->
                <?php $ops_active = in_array($current_page, ['finance', 'boarding_management'], true); ?>
                <div class="nav-group <?php echo $ops_active ? 'open has-active' : ''; ?>" id="operationsGroup">
                    <button type="button" class="nav-item nav-group-toggle" onclick="toggleNavGroup('operationsGroup')" aria-expanded="<?php echo $ops_active ? 'true' : 'false'; ?>" aria-controls="operationsSubmenu">
                        <span class="material-icons">account_balance</span>
                        <span>Finance &amp; Operations</span>
                        <span class="material-icons nav-caret">expand_more</span>
                    </button>

                    <div class="nav-submenu" id="operationsSubmenu">
                        <a href="finance.php" class="nav-item <?php echo $current_page == 'finance' ? 'active' : ''; ?>">
                            <span class="material-icons">account_balance</span>
                            <span>Finance</span>
                        </a>

                        <a href="boarding_management.php" class="nav-item <?php echo $current_page == 'boarding_management' ? 'active' : ''; ?>">
                            <span class="material-icons">hotel</span>
                            <span>Boarding Management</span>
                        </a>
                    </div>
                </div>

                <!-- System & Data -->
                <?php $system_active = in_array($current_page, ['backup', 'backup_settings', 'documentation', 'school_resources'], true); ?>
                <div class="nav-group <?php echo $system_active ? 'open has-active' : ''; ?>" id="systemGroup">
                    <button type="button" class="nav-item nav-group-toggle" onclick="toggleNavGroup('systemGroup')" aria-expanded="<?php echo $system_active ? 'true' : 'false'; ?>" aria-controls="systemSubmenu">
                        <span class="material-icons">storage</span>
                        <span>System &amp; Data</span>
                        <span class="material-icons nav-caret">expand_more</span>
                    </button>

                    <div class="nav-submenu" id="systemSubmenu">
                        <a href="backup_settings.php" class="nav-item <?php echo in_array($current_page, ['backup', 'backup_settings'], true) ? 'active' : ''; ?>">
                            <span class="material-icons">backup</span>
                            <span>Backup</span>
                        </a>

                        <a href="school_resources.php" class="nav-item <?php echo $current_page == 'school_resources' ? 'active' : ''; ?>">
                            <span class="material-icons">library_books</span>
                            <span>School Resources</span>
                        </a>

                        <a href="documentation.php" class="nav-item <?php echo $current_page == 'documentation' ? 'active' : ''; ?>">
                            <span class="material-icons">menu_book</span>
                            <span>Documentation</span>
                        </a>
                    </div>
                </div>
                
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
                        ['reports',    'Reports',           'assessment'],
                        ['analysis',   'Analysis',          'analytics'],
                    ]],
                    'Communication' => ['icon' => 'forum', 'items' => [
                        ['sms',        'SMS Alerts',        'sms'],
                    ]],
                ];
                $fin_active_tab = ($current_page === 'finance') ? (string)($_GET['tab'] ?? 'overview') : '';
                ?>
                <a href="finance.php?tab=overview" class="nav-item <?php echo $fin_active_tab === 'overview' ? 'active' : ''; ?>">
                    <span class="material-icons">dashboard</span>
                    <span>Overview</span>
                </a>
                <?php foreach ($fin_groups as $fin_gname => $fin_g):
                    $fin_gid = 'fin' . preg_replace('/[^a-z]/', '', strtolower($fin_gname)) . 'Group';
                    $fin_g_active = in_array($fin_active_tab, array_column($fin_g['items'], 0), true);
                ?>
                <div class="nav-group <?php echo $fin_g_active ? 'open has-active' : ''; ?>" id="<?php echo $fin_gid; ?>">
                    <button type="button" class="nav-item nav-group-toggle" onclick="toggleNavGroup('<?php echo $fin_gid; ?>')" aria-expanded="<?php echo $fin_g_active ? 'true' : 'false'; ?>" aria-controls="<?php echo $fin_gid; ?>Submenu">
                        <span class="material-icons"><?php echo $fin_g['icon']; ?></span>
                        <span><?php echo htmlspecialchars($fin_gname, ENT_QUOTES, 'UTF-8'); ?></span>
                        <span class="material-icons nav-caret">expand_more</span>
                    </button>

                    <div class="nav-submenu" id="<?php echo $fin_gid; ?>Submenu">
                        <?php foreach ($fin_g['items'] as $fin_item): ?>
                        <a href="finance.php?tab=<?php echo htmlspecialchars($fin_item[0], ENT_QUOTES, 'UTF-8'); ?>" class="nav-item <?php echo $fin_active_tab === $fin_item[0] ? 'active' : ''; ?>">
                            <span class="material-icons"><?php echo $fin_item[2]; ?></span>
                            <span><?php echo htmlspecialchars($fin_item[1], ENT_QUOTES, 'UTF-8'); ?></span>
                        </a>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endforeach; ?>

                <div class="nav-section">
                    <div class="nav-section-title">Settings &amp; Tools</div>
                    <a href="my_account.php" class="nav-item <?php echo $current_page == 'my_account' ? 'active' : ''; ?>">
                        <span class="material-icons">account_circle</span>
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
                            'boarding_management' => ['Boarding', 'hotel'],
                        ],
                    ],
                    'HR & Staff' => [
                        'icon' => 'badge',
                        'items' => [
                            'staff'              => ['Staff', 'badge'],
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
                    'print_fee_balances' => 'reports/print_fee_balances.php',
                ];
                ?>
                <?php foreach ($sms_menu_groups as $sms_group_name => $sms_group):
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
                        <span class="material-icons"><?php echo $sms_group['icon']; ?></span>
                        <span><?php echo htmlspecialchars($sms_group_name, ENT_QUOTES, 'UTF-8'); ?></span>
                        <span class="material-icons nav-caret">expand_more</span>
                    </button>

                    <div class="nav-submenu" id="<?php echo $sms_group_id; ?>Submenu">
                        <?php foreach ($sms_visible_items as $sms_page => $sms_meta):
                            $sms_url = $sms_page_urls[$sms_page] ?? ($sms_page . '.php');
                        ?>
                        <a href="<?php echo $sms_url; ?>" class="nav-item <?php echo $current_page === $sms_page ? 'active' : ''; ?>">
                            <span class="material-icons"><?php echo $sms_meta[1]; ?></span>
                            <span><?php echo htmlspecialchars($sms_meta[0], ENT_QUOTES, 'UTF-8'); ?></span>
                        </a>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endforeach; ?>

                <div class="nav-section">
                    <div class="nav-section-title">Settings &amp; Tools</div>
                    <a href="my_account.php" class="nav-item <?php echo $current_page == 'my_account' ? 'active' : ''; ?>">
                        <span class="material-icons">account_circle</span>
                        <span>My Account</span>
                    </a>
                </div>
                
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
                            <span class="material-icons tb-caret">expand_more</span>
                        </button>

                        <div class="account-dropdown" id="accountDropdown">
                            <div class="account-menu-header">
                                <span class="account-menu-name"><?php echo htmlspecialchars($_SESSION['full_name']); ?></span>
                                <span class="account-menu-role"><?php echo ucfirst(str_replace('_', ' ', $_SESSION['role'])); ?></span>
                            </div>

                            <a href="my_account.php" class="account-menu-item">
                                <span class="material-icons">account_circle</span>
                                <span>My Account</span>
                            </a>
                            <a href="settings.php" class="account-menu-item">
                                <span class="material-icons">settings</span>
                                <span>Settings</span>
                            </a>
                            <a href="documentation.php" class="account-menu-item">
                                <span class="material-icons">menu_book</span>
                                <span>Documentation</span>
                            </a>

                            <div class="account-menu-divider"></div>

                            <button type="button" class="account-menu-item" id="themeToggleBtn" onclick="toggleTheme()">
                                <span class="material-icons" id="themeIcon">dark_mode</span>
                                <span>Theme</span>
                            </button>

                            <button type="button" class="account-menu-item" id="installAppBtn">
                                <span class="material-icons">install_mobile</span>
                                <span>Install app</span>
                            </button>

                            <div class="account-menu-divider"></div>

                            <a href="logout.php" class="account-menu-item">
                                <span class="material-icons">logout</span>
                                <span>Logout</span>
                            </a>
                        </div>
                    </div>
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
    if (window.monoTheme && typeof window.monoTheme.toggle === 'function') {
        window.monoTheme.toggle();
        return;
    }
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