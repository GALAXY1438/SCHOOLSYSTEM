<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $page_title ?? 'Super Admin Dashboard'; ?> - School Management System</title>

    <!-- PWA Meta Tags -->
    <meta name="description" content="Super Admin - Manage schools, API integrations and system settings">
    <meta name="theme-color" content="#ffffff">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="Super Admin">

    <!-- PWA Manifest -->
    <link rel="manifest" href="manifest.json">

    <!-- Icons -->
    <link rel="icon" type="image/png" sizes="32x32" href="assets/images/icon-96x96.png">
    <link rel="apple-touch-icon" href="assets/images/icon-192x192.png">

    <!-- Service Worker Registration -->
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
                        .then(reg => console.log('SuperAdmin SW registered', reg.scope))
                        .catch(err => console.log('SuperAdmin SW registration failed', err));
                });
            });
        }
    </script>

    <!-- Mono theme boot (apply saved light/dark before paint) -->
    <script>
        (function() {
            var t = localStorage.getItem('sms_theme') || 'light';
            document.documentElement.classList.add('theme-booting');
            document.documentElement.setAttribute('data-theme', t);
        })();
    </script>

    <link rel="stylesheet" href="assets/css/icons.css?v=1">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', 'Segoe UI Variable', system-ui, -apple-system, BlinkMacSystemFont, 'Inter', Roboto, 'Helvetica Neue', Arial, sans-serif;
            background: #f4f4f4;
            color: #0f0f0f;
        }
        
        .topbar {
            background: #111111;
            height: 64px;
            box-shadow: 0 1px 0 rgba(0,0,0,0.12);
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 24px;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            z-index: 1000;
        }
        
        .topbar-left {
            display: flex;
            align-items: center;
            gap: 24px;
        }
        
        .menu-toggle {
            display: none;
            background: none;
            border: none;
            color: white;
            cursor: pointer;
            padding: 8px;
        }
        
        .menu-toggle .mi {
            font-size: 28px;
        }
        
        .logo {
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 20px;
            font-weight: 500;
            color: white;
            text-decoration: none;
            letter-spacing: 0.5px;
        }
        
        .logo .mi {
            font-size: 32px;
        }
        
        .topbar-right {
            display: flex;
            align-items: center;
            gap: 16px;
        }
        
        .user-info {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 6px 16px 6px 6px;
            border-radius: 24px;
            background: rgba(255,255,255,0.15);
            transition: all 0.2s ease;
        }
        
        .user-info:hover {
            background: rgba(255,255,255,0.25);
        }
        
        .user-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: white;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #111111;
            font-weight: 600;
            font-size: 16px;
        }
        
        .user-name {
            font-size: 14px;
            font-weight: 500;
            color: white;
        }
        
        .btn-logout {
            padding: 8px 16px;
            background: rgba(255,255,255,0.2);
            color: white;
            border: 1px solid rgba(255,255,255,0.3);
            border-radius: 4px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 6px;
            text-decoration: none;
            transition: all 0.2s ease;
        }
        
        .btn-logout:hover {
            background: rgba(255,255,255,0.3);
        }
        
        .sidebar {
            position: fixed;
            left: 0;
            top: 64px;
            width: 260px;
            height: calc(100vh - 64px);
            background: white;
            box-shadow: 2px 0 8px rgba(0,0,0,0.1);
            overflow-y: auto;
            padding: 16px 0;
            z-index: 100;
        }
        
        .nav-item {
            display: flex;
            align-items: center;
            gap: 16px;
            padding: 12px 24px;
            color: #4a4a4a;
            text-decoration: none;
            transition: all 0.2s ease;
            font-size: 14px;
            font-weight: 500;
        }
        
        .nav-item:hover {
            background: #ededed;
            color: #0f0f0f;
        }
        
        .nav-item.active {
            background: #111111;
            color: #ffffff;
            border-right: 3px solid #111111;
        }
        
        .nav-item .mi {
            font-size: 24px;
        }
        
        .main-content {
            margin-left: 260px;
            margin-top: 64px;
            min-height: calc(100vh - 64px);
            padding: 24px;
        }
        
        .nav-section {
            padding: 16px 24px 8px 24px;
            font-size: 11px;
            font-weight: 600;
            color: #7c7c7c;
            text-transform: uppercase;
            letter-spacing: 1px;
        }
        
        /* Responsive */
        @media (max-width: 768px) {
            .menu-toggle {
                display: block;
            }
            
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
        }
    </style>

    <!-- Mono theme (black & white UI, matches the school app) -->
    <link rel="stylesheet" href="assets/css/mono-theme.css?v=1">
</head>
<body>
    <!-- Mono theme toggle -->
    <button class="mono-theme-toggle" onclick="toggleTheme()" id="themeToggleBtn" title="Switch theme" aria-label="Switch theme">
        <span class="mi mi-dark_mode" id="themeIcon"></span>
    </button>

    <!-- Top Bar -->
    <div class="topbar">
        <div class="topbar-left">
            <button class="menu-toggle" onclick="toggleSidebar()">
                <span class="mi mi-menu"></span>
            </button>
            <a href="index.php" class="logo">
                <span class="mi mi-admin_panel_settings"></span>
                <span>Super Admin</span>
            </a>
        </div>
        
        <div class="topbar-right">
            <div class="user-info">
                <div class="user-avatar">
                    <?php echo strtoupper(substr(getSuperAdminName(), 0, 1)); ?>
                </div>
                <div class="user-name"><?php echo htmlspecialchars(getSuperAdminName()); ?></div>
            </div>
            
            <a href="logout.php" class="btn-logout">
                <span class="mi mi-logout" style="font-size: 18px;"></span>
                Logout
            </a>
        </div>
    </div>
    
    <!-- Sidebar -->
    <div class="sidebar" id="sidebar">
        <a href="index.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'index.php' ? 'active' : ''; ?>">
            <span class="mi mi-dashboard"></span>
            <span>Dashboard</span>
        </a>
        
        <div class="nav-section">School Management</div>
        
        <a href="schools.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'schools.php' ? 'active' : ''; ?>">
            <span class="mi mi-school"></span>
            <span>All Schools</span>
        </a>
        
        <a href="schools_api.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'schools_api.php' ? 'active' : ''; ?>">
            <span class="mi mi-add_circle"></span>
            <span>Register School</span>
        </a>
        
        <div class="nav-section">API Management</div>
        
        <a href="payment_api.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'payment_api.php' ? 'active' : ''; ?>">
            <span class="mi mi-payment"></span>
            <span>Payment API</span>
        </a>
        
        <a href="sms_api.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'sms_api.php' ? 'active' : ''; ?>">
            <span class="mi mi-sms"></span>
            <span>SMS API</span>
        </a>
        
        <a href="sms_management.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'sms_management.php' ? 'active' : ''; ?>">
            <span class="mi mi-account_balance_wallet"></span>
            <span>SMS Management</span>
        </a>
        
        <a href="sms_payment_settings.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'sms_payment_settings.php' ? 'active' : ''; ?>">
            <span class="mi mi-settings"></span>
            <span>SMS Payment Settings</span>
        </a>
        
        <a href="schools_api.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'schools_api.php' ? 'active' : ''; ?>">
            <span class="mi mi-api"></span>
            <span>Schools API</span>
        </a>
        
        <div class="nav-section">Settings</div>
        
        <a href="settings.php" class="nav-item <?php echo basename($_SERVER['PHP_SELF']) == 'settings.php' ? 'active' : ''; ?>">
            <span class="mi mi-settings"></span>
            <span>System Settings</span>
        </a>
    </div>
    
    <script>
        function toggleSidebar() {
            document.getElementById('sidebar').classList.toggle('open');
        }
    </script>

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

    <!-- Main Content -->
    <div class="main-content">
