<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title><?php echo $page_title ?? 'Parent Portal'; ?> - SMS</title>

    <!-- PWA Meta Tags -->
    <meta name="description" content="Parent Portal - Monitor your children's progress, attendance, fees and more">
    <meta name="theme-color" content="#ff9800">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="Parent Portal">

    <!-- PWA Manifest -->
    <link rel="manifest" href="manifest-parent.json">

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
                    navigator.serviceWorker.register('service-worker-parent.js', { scope: './' })
                        .then(reg => console.log('Parent SW registered', reg.scope))
                        .catch(err => console.log('Parent SW registration failed', err));
                });
            });
        }
    </script>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet">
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
            padding-bottom: 80px;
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
            gap: 8px;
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
            background: #fff3e0;
            transform: scale(0.95);
            color: #ff9800;
            border-color: #ff9800;
        }
        
        .icon-button .material-icons {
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
                background: #fff3e0;
                transform: scale(1.05);
                color: #ff9800;
                border-color: #ff9800;
            }
            
            .toolbar-actions {
                gap: 12px;
            }
        }
    </style>
</head>
<body>
    <!-- Material UI App Bar -->
    <div class="app-bar">
        <div class="toolbar">
            <div style="flex: 1; display: flex; align-items: center; gap: 16px;">
                <?php if (isset($show_back_button) && $show_back_button): ?>
                <button class="icon-button" onclick="window.location.href='<?php echo htmlspecialchars($back_url ?? 'parent_dashboard.php'); ?>'" title="Back" style="background: #f3e5f5; border-color: #9c27b0; color: #9c27b0;">
                    <span class="material-icons">arrow_back</span>
                </button>
                <?php endif; ?>
                <div style="flex: 1;">
                    <div class="app-title"><?php echo $page_title ?? 'Dashboard'; ?></div>
                    <div class="welcome-text"><?php echo $page_subtitle ?? 'Welcome, ' . htmlspecialchars($_SESSION['full_name']); ?></div>
                </div>
            </div>
            <div class="toolbar-actions">
                <button class="icon-button" onclick="window.location.href='view_announcements.php'" title="Announcements">
                    <span class="material-icons">campaign</span>
                </button>
                <button class="icon-button" onclick="window.location.href='profile.php'" title="My Profile">
                    <span class="material-icons">account_circle</span>
                </button>
                <button class="icon-button" onclick="if(confirm('Are you sure you want to logout?')) window.location.href='logout.php'" title="Logout" style="background: #ffebee; border-color: #ffcdd2; color: #d32f2f;">
                    <span class="material-icons">logout</span>
                </button>
            </div>
        </div>
    </div>
