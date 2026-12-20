<?php
/**
 * Portal landing page (site root).
 *
 * Lets staff, teachers and parents choose their own separate login.
 * The Super Administrator sign-in is also listed here, linking to its own
 * dedicated page at /super_admin_login.
 */
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

// Already signed in? Go straight to the right dashboard.
if (isLoggedIn()) {
    redirect(sms_home_for_session());
}

$db = (new Database())->connect();

// School branding (falls back gracefully if settings are unavailable).
$school_name = 'School Management System';
$school_logo = '';
try {
    $row = $db->query("SELECT school_name, school_logo FROM school_settings WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
    if ($row) {
        if (!empty($row['school_name'])) { $school_name = $row['school_name']; }
        if (!empty($row['school_logo'])) { $school_logo = $row['school_logo']; }
    }
} catch (Throwable $e) {
    // keep defaults
}

// The selectable portals.
$portals = [
    [
        'name'    => app_config('staff')['name'] ?? 'Staff Portal',
        'desc'    => 'School administration, finance, HR & staff',
        'color'   => app_config('staff')['color'] ?? '#0f9d58',
        'icon'    => 'badge',
        'url'     => 'admin_login',
        'enabled' => app_enabled('staff'),
    ],
    [
        'name'    => app_config('teacher')['name'] ?? 'Teacher Portal',
        'desc'    => 'Classes, students, attendance & grades',
        'color'   => app_config('teacher')['color'] ?? '#667eea',
        'icon'    => 'school',
        'url'     => 'teacher_login',
        'enabled' => app_enabled('teacher'),
    ],
    [
        'name'    => app_config('parent')['name'] ?? 'Parent Portal',
        'desc'    => 'Your child\'s progress, fees & reports',
        'color'   => app_config('parent')['color'] ?? '#ff9800',
        'icon'    => 'family_restroom',
        'url'     => 'parent_login',
        'enabled' => app_enabled('parent'),
    ],
    [
        'name'    => 'Super Admin',
        'desc'    => 'Full system control & advanced settings',
        'color'   => '#c62828',
        'icon'    => 'security',
        'url'     => 'super_admin_login',
        'enabled' => true,
    ],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($school_name); ?> - Portals</title>
    <meta name="description" content="Sign in to the school management system">

    <link rel="manifest" href="manifest.json">
    <link rel="icon" type="image/png" sizes="32x32" href="assets/images/favicon-32x32.png">
    <link rel="apple-touch-icon" href="assets/images/apple-touch-icon.png">

    <link href="assets/css/icons.css?v=3" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Roboto', 'Segoe UI', Arial, sans-serif;
        }

        body {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 32px 20px;
            background: #f1f4f9;
            background-image:
                radial-gradient(900px 500px at 12% -10%, rgba(25, 118, 210, 0.10), transparent 60%),
                radial-gradient(900px 500px at 100% 110%, rgba(102, 126, 234, 0.10), transparent 60%);
        }

        .wrap {
            width: 100%;
            max-width: 860px;
        }

        .brand {
            text-align: center;
            margin-bottom: 32px;
        }

        .brand-logo {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 76px;
            height: 76px;
            margin-bottom: 16px;
        }

        .brand-logo img {
            width: 76px;
            height: 76px;
            border-radius: 18px;
            display: block;
        }

        .brand-logo .mi {
            font-size: 46px;
            color: #1976d2;
        }

        h1 {
            font-size: 26px;
            font-weight: 600;
            color: #1f2937;
            margin-bottom: 6px;
        }

        .brand p {
            font-size: 14px;
            color: #6b7280;
        }

        .grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
        }

        .portal-card {
            position: relative;
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            gap: 14px;
            padding: 26px 22px;
            border-radius: 16px;
            background: #ffffff;
            border: 1px solid #e5e7eb;
            box-shadow: 0 2px 6px rgba(16, 24, 40, 0.05);
            text-decoration: none;
            transition: transform 0.18s ease, box-shadow 0.18s ease, border-color 0.18s ease;
        }

        a.portal-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 14px 30px rgba(16, 24, 40, 0.12);
            border-color: var(--accent);
        }

        .portal-card .icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 54px;
            height: 54px;
            border-radius: 14px;
            background: var(--accent);
            color: #ffffff;
        }

        .portal-card .icon .mi {
            font-size: 28px;
        }

        .portal-card h2 {
            font-size: 18px;
            font-weight: 600;
            color: #111827;
        }

        .portal-card p {
            font-size: 13.5px;
            line-height: 1.5;
            color: #6b7280;
        }

        .portal-card .go {
            margin-top: 4px;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 13px;
            font-weight: 600;
            color: var(--accent);
        }

        .portal-card .go .mi {
            font-size: 18px;
        }

        .portal-card.disabled {
            opacity: 0.6;
            cursor: not-allowed;
            filter: grayscale(0.6);
        }

        .portal-card.disabled .go {
            color: #9ca3af;
        }

        .foot {
            text-align: center;
            margin-top: 32px;
            font-size: 12.5px;
            color: #9ca3af;
        }

        @media (max-width: 720px) {
            .grid { grid-template-columns: 1fr; }
            h1 { font-size: 22px; }
        }
    </style>
</head>
<body>
    <div class="wrap">
        <div class="brand">
            <div class="brand-logo">
                <?php if ($school_logo): ?>
                    <img src="<?php echo htmlspecialchars($school_logo); ?>" alt="<?php echo htmlspecialchars($school_name); ?>">
                <?php else: ?>
                    <span class="mi mi-school"></span>
                <?php endif; ?>
            </div>
            <h1><?php echo htmlspecialchars($school_name); ?></h1>
            <p>Select a portal to sign in</p>
        </div>

        <div class="grid">
            <?php foreach ($portals as $portal): ?>
                <?php if (!empty($portal['enabled'])): ?>
                    <a class="portal-card" href="<?php echo htmlspecialchars($portal['url']); ?>" style="--accent: <?php echo htmlspecialchars($portal['color']); ?>;">
                        <span class="icon"><span class="mi mi-<?php echo htmlspecialchars($portal['icon']); ?>"></span></span>
                        <h2><?php echo htmlspecialchars($portal['name']); ?></h2>
                        <p><?php echo htmlspecialchars($portal['desc']); ?></p>
                        <span class="go">Sign in <span class="mi mi-arrow_forward"></span></span>
                    </a>
                <?php else: ?>
                    <div class="portal-card disabled" style="--accent: <?php echo htmlspecialchars($portal['color']); ?>;">
                        <span class="icon"><span class="mi mi-<?php echo htmlspecialchars($portal['icon']); ?>"></span></span>
                        <h2><?php echo htmlspecialchars($portal['name']); ?></h2>
                        <p><?php echo htmlspecialchars($portal['desc']); ?></p>
                        <span class="go">Currently unavailable</span>
                    </div>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>

        <div class="foot">&copy; <?php echo date('Y'); ?> <?php echo htmlspecialchars($school_name); ?></div>
    </div>
</body>
</html>
