<?php
// App Configuration: branding + disabled-app guard for every parent page.
require_once __DIR__ . '/functions.php';
$sms_parent_cfg = app_config('parent');
if (empty($sms_parent_cfg['enabled']) && !headers_sent()) {
    redirect('parent_login.php');
}
if (!isset($app_name))  { $app_name  = $sms_parent_cfg['name']  ?? 'Parent Portal'; }
if (!isset($app_color)) { $app_color = $sms_parent_cfg['color'] ?? '#ff9800'; }
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title><?php echo $page_title ?? $app_name; ?> - SMS</title>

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
            font-family: 'Roboto', sans-serif;
            background: var(--mono-bg, #f4f4f4);
            color: var(--mono-text, #0f0f0f);
            overflow-x: hidden;
            max-width: 100vw;
            width: 100%;
        }
        
        body {
            padding-bottom: 80px;
        }
        
        /* App Bar */
        .app-bar {
            background: var(--mono-surface, #ffffff);
            color: var(--mono-text, #0f0f0f);
            padding: 16px;
            box-shadow: none;
            position: sticky;
            top: 0;
            z-index: 100;
            width: 100%;
            border-bottom: 1px solid var(--mono-border, #dedede);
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
            color: var(--mono-text, #0f0f0f);
        }
        
        .welcome-text {
            font-size: 12px;
            font-weight: 400;
            margin-top: 2px;
            color: var(--mono-muted, #7c7c7c);
        }
        
        .toolbar-actions {
            display: flex;
            gap: 8px;
        }
        
        .icon-button {
            background: var(--mono-surface-2, #f0f0f0);
            border: 1px solid var(--mono-border, #dedede);
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.3s;
            color: var(--mono-text-2, #4a4a4a);
        }
        
        .icon-button:active {
            background: var(--mono-hover, #ededed);
            transform: scale(0.95);
            color: var(--mono-text, #0f0f0f);
            border-color: var(--mono-border-strong, #111111);
        }
        
        .icon-button .mi {
            font-size: 20px;
        }
        
        /* Container */
        .container {
            max-width: 100%;
            padding: 16px;
            width: 100%;
            min-height: calc(100vh - 150px);
        }
        
        /* Desktop */
        @media (min-width: 769px) {
            body {
                padding-bottom: 0;
            }
            
            .app-bar {
                padding: 20px 32px;
            }
            
            .toolbar {
                max-width: 1200px;
                margin: 0 auto;
            }
            
            .app-title {
                font-size: 28px;
            }
            
            .welcome-text {
                font-size: 15px;
                margin-top: 4px;
            }
            
            .container {
                max-width: 1200px;
                margin: 0 auto;
                padding: 32px 24px;
                min-height: calc(100vh - 90px);
            }
            
            .icon-button {
                width: 44px;
                height: 44px;
            }
            
            .icon-button:hover {
                background: var(--mono-hover, #ededed);
                transform: scale(1.05);
                color: var(--mono-text, #0f0f0f);
                border-color: var(--mono-border-strong, #111111);
            }
            
            .toolbar-actions {
                gap: 12px;
            }
        }

        /* App Config → Parent App theme colour, applied to the app bar */
        :root { --app-accent: <?php echo htmlspecialchars($app_color ?? '#ff9800'); ?>; }
        body .app-bar {
            background: var(--app-accent) !important;
            background-image: none !important;
            border-bottom-color: var(--app-accent) !important;
        }
        body .app-bar .app-title,
        body .app-bar .welcome-text { color: #ffffff !important; }
        body .app-bar .icon-button {
            background: rgba(255, 255, 255, .18) !important;
            color: #ffffff !important;
            border-color: rgba(255, 255, 255, .45) !important;
        }
        body .app-bar .icon-button:hover,
        body .app-bar .icon-button:active {
            background: rgba(255, 255, 255, .3) !important;
            color: #ffffff !important;
        }
        body .app-bar .icon-button .mi { color: #ffffff !important; }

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
    <!-- Material UI App Bar -->
    <div class="app-bar">
        <div class="toolbar">
            <div style="flex: 1; display: flex; align-items: center; gap: 16px;">
                <?php if (isset($show_back_button) && $show_back_button): ?>
                <button class="icon-button" onclick="window.location.href='<?php echo htmlspecialchars($back_url ?? 'parent_dashboard.php'); ?>'" title="Back">
                    <span class="mi mi-arrow_back"></span>
                </button>
                <?php endif; ?>
                <div style="flex: 1;">
                    <div class="app-title"><?php echo $page_title ?? 'Dashboard'; ?></div>
                    <div class="welcome-text"><?php echo $page_subtitle ?? 'Welcome, ' . htmlspecialchars($_SESSION['full_name']); ?></div>
                </div>
            </div>
            <div class="toolbar-actions">
                <button class="icon-button" onclick="window.location.href='view_announcements'" title="Announcements">
                    <span class="mi mi-campaign"></span>
                </button>
                <button class="icon-button" onclick="window.location.href='profile'" title="My Profile">
                    <span class="mi mi-account_circle"></span>
                </button>
                <button class="icon-button" onclick="if(confirm('Are you sure you want to logout?')) window.location.href='logout'" title="Logout">
                    <span class="mi mi-logout"></span>
                </button>
            </div>
        </div>
    </div>
