<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

// Check if user is logged in and is super admin
requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$message = '';
$message_type = '';

$app_defs = app_config_defaults();

// Handle form submissions — persist the real settings
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_app') {
    $app = (string) ($_POST['app'] ?? '');
    if (isset($app_defs[$app])) {
        // Validate the theme colour, fall back to the default when invalid.
        $color = trim((string) ($_POST['theme_color'] ?? ''));
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
            $color = $app_defs[$app]['color'];
        }

        $name = trim((string) ($_POST['app_name'] ?? ''));
        $cfg = [
            'enabled'  => !empty($_POST['enabled']),
            'name'     => $name !== '' ? sanitize($name) : $app_defs[$app]['name'],
            'color'    => $color,
            'features' => [],
        ];

        $posted_features = (array) ($_POST['features'] ?? []);
        foreach ($app_defs[$app]['features'] as $fk => $meta) {
            $cfg['features'][$fk] = !empty($posted_features[$fk]);
        }

        if (app_config_save($app, $cfg)) {
            $message = ucfirst($app) . ' app settings saved successfully.';
            $message_type = 'success';
        } else {
            $message = 'Could not save settings. Please try again.';
            $message_type = 'error';
        }
    } else {
        $message = 'Unknown application.';
        $message_type = 'error';
    }
}

// Merged (saved + defaults) configuration for every app
$config = app_config_all();

// Safe row counter
$count = function (string $sql) use ($db) {
    try {
        return (int) $db->query($sql)->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
};

// Small stat line per app
$app_stats = [
    'parent' => [
        ['Active Parents', $count("SELECT COUNT(*) FROM users WHERE role = 'parent' AND status = 'active'")],
        ['Active Students', $count("SELECT COUNT(*) FROM students WHERE status = 'active'")],
    ],
    'teacher' => [
        ['Active Teachers', $count("SELECT COUNT(*) FROM users WHERE role = 'teacher' AND status = 'active'")],
        ['Classes', $count("SELECT COUNT(*) FROM classes")],
    ],
    'staff' => [
        ['Staff Accounts', $count("SELECT COUNT(DISTINCT user_id) FROM user_roles")],
        ['System Roles', $count("SELECT COUNT(*) FROM roles")],
    ],
    'admin' => [
        ['Active Users', $count("SELECT COUNT(*) FROM users WHERE status = 'active'")],
        ['Super Admins', $count("SELECT COUNT(*) FROM users WHERE role = 'super_admin'")],
    ],
];

// Friendly titles/descriptions per app
$app_meta = [
    'parent'  => ['Parent App', 'Parent / guardian mobile app'],
    'teacher' => ['Teacher App', 'Teaching-staff mobile app'],
    'staff'   => ['Staff App', 'Custom-role staff portal'],
    'admin'   => ['Admin Console', 'Main web / desktop console'],
];

$page_title = "App Configuration";
include 'includes/header.php';
?>

<style>
.config-container {
    padding: 24px;
    max-width: 1200px;
    margin: 0 auto;
}

.page-header {
    margin-bottom: 24px;
}

.page-header h1 {
    font-size: 28px;
    font-weight: 500;
    color: #202124;
    margin-bottom: 8px;
}

.page-subtitle {
    font-size: 14px;
    color: #5f6368;
}

.alert {
    padding: 16px;
    border-radius: 8px;
    margin-bottom: 24px;
    display: flex;
    align-items: center;
    gap: 12px;
}

.alert-success {
    background: #e8f5e9;
    color: #2e7d32;
    border-left: 4px solid #4caf50;
}

.alert-error {
    background: #ffebee;
    color: #c62828;
    border-left: 4px solid #f44336;
}

.config-note {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    padding: 14px 16px;
    margin-bottom: 24px;
    border-radius: 8px;
    background: #e3f2fd;
    color: #1565c0;
    font-size: 13px;
    line-height: 1.5;
}

.app-cards-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(460px, 1fr));
    gap: 24px;
}

.app-card {
    background: white;
    border-radius: 12px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
    overflow: hidden;
}

.app-card-header {
    padding: 18px 20px;
    background: linear-gradient(135deg, #1976d2 0%, #2196f3 100%);
    color: white;
    display: flex;
    align-items: center;
    gap: 14px;
}

.app-icon {
    width: 52px;
    height: 52px;
    background: rgba(255,255,255,0.2);
    border-radius: 14px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.app-icon .mi {
    font-size: 28px;
}

.app-info {
    min-width: 0;
}

.app-info h2 {
    font-size: 20px;
    font-weight: 500;
    margin-bottom: 2px;
}

.app-info p {
    font-size: 13px;
    opacity: 0.9;
}

.app-status {
    margin-left: auto;
    padding: 4px 12px;
    border-radius: 999px;
    font-size: 12px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.4px;
    background: rgba(255,255,255,0.25);
    color: #ffffff;
    white-space: nowrap;
}

.app-card-body {
    padding: 20px;
}

.form-group {
    margin-bottom: 20px;
}

.form-group > label {
    display: block;
    font-weight: 600;
    margin-bottom: 8px;
    color: #202124;
    font-size: 13px;
}

.form-control {
    width: 100%;
    padding: 10px 12px;
    border: 1px solid #dadce0;
    border-radius: 6px;
    font-size: 14px;
    font-family: 'Roboto', sans-serif;
}

.form-control:focus {
    outline: none;
    border-color: #1976d2;
    box-shadow: 0 0 0 3px rgba(25, 118, 210, 0.1);
}

.form-check {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 12px 14px;
    background: #f8f9fa;
    border-radius: 8px;
}

.form-check input[type="checkbox"] {
    width: 20px;
    height: 20px;
    cursor: pointer;
}

.form-check label {
    margin: 0;
    cursor: pointer;
    font-weight: 500;
}

.color-picker-group {
    display: flex;
    gap: 12px;
    align-items: center;
}

.color-picker {
    width: 56px;
    height: 40px;
    padding: 2px;
    border: 2px solid #dadce0;
    border-radius: 6px;
    cursor: pointer;
    background: #fff;
}

.color-preview {
    flex: 1;
    padding: 10px 12px;
    border: 1px solid #dadce0;
    border-radius: 6px;
    font-size: 14px;
    font-family: monospace;
    background: #f8f9fa;
}

/* Feature toggles */
.feature-toggles {
    border: 1px solid #e0e0e0;
    border-radius: 8px;
    overflow: hidden;
}

.feature-toggle {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 10px 14px;
    border-bottom: 1px solid #eee;
    cursor: pointer;
    font-size: 13px;
    color: #202124;
    margin: 0;
}

.feature-toggle:last-child {
    border-bottom: none;
}

.feature-toggle:hover {
    background: #f8f9fa;
}

.feature-toggle-label {
    font-weight: 400;
}

.switch {
    position: relative;
    display: inline-block;
    width: 40px;
    height: 22px;
    flex-shrink: 0;
}

.switch input {
    opacity: 0;
    width: 0;
    height: 0;
    position: absolute;
}

.switch .slider {
    position: absolute;
    inset: 0;
    cursor: pointer;
    background: #ccc;
    border-radius: 999px;
    transition: background .2s;
}

.switch .slider:before {
    content: "";
    position: absolute;
    height: 16px;
    width: 16px;
    left: 3px;
    top: 3px;
    background: #fff;
    border-radius: 50%;
    transition: transform .2s;
}

.switch input:checked + .slider {
    background: #4caf50;
}

.switch input:checked + .slider:before {
    transform: translateX(18px);
}

.btn {
    padding: 11px 20px;
    border: none;
    border-radius: 6px;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.2s;
    display: inline-flex;
    align-items: center;
    gap: 8px;
}

.btn-primary {
    background: #1976d2;
    color: white;
}

.btn-primary:hover {
    background: #1565c0;
}

.stats-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 12px;
    margin-bottom: 20px;
}

.stat-box {
    padding: 12px;
    background: #f8f9fa;
    border-radius: 8px;
    text-align: center;
}

.stat-value {
    font-size: 26px;
    font-weight: 600;
    color: #1976d2;
    margin-bottom: 4px;
}

.stat-label {
    font-size: 11px;
    color: #5f6368;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

/* Compact monochrome layout */
.app-card {
    border: 1px solid var(--mono-border) !important;
    border-radius: 10px !important;
    background: var(--mono-surface) !important;
    box-shadow: none !important;
}
.app-card-header {
    background: var(--mono-surface-2) !important;
    background-image: none !important;
    color: var(--mono-text) !important;
    padding: 12px 14px !important;
    gap: 12px !important;
    border-bottom: 1px solid var(--mono-border) !important;
}
.app-icon {
    width: 36px !important;
    height: 36px !important;
    background: var(--mono-solid) !important;
    color: var(--mono-on-solid) !important;
    border-radius: 8px !important;
}
.app-icon .mi { font-size: 20px !important; color: var(--mono-on-solid) !important; }
.app-info h2 { font-size: 14px !important; font-weight: 600 !important; color: var(--mono-text) !important; margin-bottom: 1px !important; }
.app-info p { font-size: 12px !important; color: var(--mono-muted) !important; opacity: 1 !important; }
.app-status { background: var(--mono-surface-3, var(--mono-border)) !important; color: var(--mono-text) !important; }
.app-card-body { padding: 14px 16px !important; }
.config-note {
    background: var(--mono-surface-2) !important;
    color: var(--mono-muted) !important;
    border: 1px solid var(--mono-border) !important;
}
.app-card-body .form-group { margin-bottom: 12px !important; }
.app-card-body .form-group > label { font-size: 10.5px !important; color: var(--mono-muted) !important; margin-bottom: 6px !important; }
.app-card-body .form-control,
.app-card-body .color-preview {
    height: 34px !important;
    padding: 0 10px !important;
    font-size: 12.5px !important;
    border: 1px solid var(--mono-border) !important;
    border-radius: 6px !important;
    background: var(--mono-surface) !important;
    color: var(--mono-text) !important;
}
.color-picker { border-color: var(--mono-border) !important; }
.feature-toggles { border-color: var(--mono-border) !important; }
.feature-toggle { border-bottom-color: var(--mono-border) !important; color: var(--mono-text) !important; }
.feature-toggle:hover { background: var(--mono-surface-2) !important; }

@media (max-width: 760px) {
    .app-cards-grid { grid-template-columns: 1fr; }
}
</style>

<div class="config-container">
    <div class="page-header">
        <h1>App Configuration</h1>
        <p class="page-subtitle">Control which apps are available and which features appear inside each one.</p>
    </div>

    <?php if ($message): ?>
        <div class="alert alert-<?php echo $message_type; ?>">
            <span class="mi <?php echo 'mi-' . ($message_type === 'success' ? 'check_circle' : 'error'); ?>"></span>
            <span><?php echo htmlspecialchars($message); ?></span>
        </div>
    <?php endif; ?>

    <div class="config-note">
        <span class="mi mi-info"></span>
        <span>Disabling an app blocks its sign-in and hides its features. The admin console sign-in is never blocked (to avoid lock-out) &mdash; use the Admin Console feature toggles below to control what appears there.</span>
    </div>

    <div class="app-cards-grid">
        <?php foreach ($app_defs as $app_key => $def):
            $cfg = $config[$app_key];
            $is_enabled = !empty($cfg['enabled']);
            $title = $app_meta[$app_key][0];
            $subtitle = $app_meta[$app_key][1];
        ?>
        <div class="app-card">
            <div class="app-card-header">
                <div class="app-icon">
                    <span class="mi mi-<?php echo htmlspecialchars($cfg['icon']); ?>"></span>
                </div>
                <div class="app-info">
                    <h2><?php echo htmlspecialchars($title); ?></h2>
                    <p><?php echo htmlspecialchars($subtitle); ?></p>
                </div>
                <span class="app-status"><?php echo $is_enabled ? 'Enabled' : 'Disabled'; ?></span>
            </div>

            <div class="app-card-body">
                <div class="stats-grid">
                    <?php foreach ($app_stats[$app_key] as $s): ?>
                    <div class="stat-box">
                        <div class="stat-value"><?php echo number_format($s[1]); ?></div>
                        <div class="stat-label"><?php echo htmlspecialchars($s[0]); ?></div>
                    </div>
                    <?php endforeach; ?>
                    <div class="stat-box">
                        <div class="stat-value" style="color: <?php echo $is_enabled ? '#2e7d32' : '#c62828'; ?>;">
                            <?php echo $is_enabled ? 'On' : 'Off'; ?>
                        </div>
                        <div class="stat-label">Status</div>
                    </div>
                </div>

                <form method="POST">
                    <input type="hidden" name="action" value="save_app">
                    <input type="hidden" name="app" value="<?php echo htmlspecialchars($app_key); ?>">

                    <div class="form-group">
                        <div class="form-check">
                            <input type="checkbox" id="<?php echo $app_key; ?>_enabled" name="enabled" value="1" <?php echo $is_enabled ? 'checked' : ''; ?>>
                            <label for="<?php echo $app_key; ?>_enabled">Enable <?php echo htmlspecialchars($title); ?></label>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="<?php echo $app_key; ?>_name">App Name</label>
                        <input type="text" id="<?php echo $app_key; ?>_name" name="app_name" class="form-control"
                               value="<?php echo htmlspecialchars($cfg['name']); ?>" placeholder="Enter app name">
                    </div>

                    <div class="form-group">
                        <label for="<?php echo $app_key; ?>_picker">Theme Colour</label>
                        <div class="color-picker-group">
                            <input type="color" id="<?php echo $app_key; ?>_picker" class="color-picker"
                                   value="<?php echo htmlspecialchars($cfg['color']); ?>"
                                   oninput="smsSyncColor('<?php echo $app_key; ?>', this.value)">
                            <input type="text" id="<?php echo $app_key; ?>_color" name="theme_color" class="color-preview"
                                   value="<?php echo htmlspecialchars($cfg['color']); ?>"
                                   oninput="smsSyncPicker('<?php echo $app_key; ?>', this.value)">
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Features shown in this app</label>
                        <div class="feature-toggles">
                            <?php foreach ($cfg['features'] as $fk => $fmeta):
                                $f_on = !empty($fmeta[1]);
                                $f_id = $app_key . '_f_' . $fk;
                            ?>
                            <label class="feature-toggle" for="<?php echo $f_id; ?>">
                                <span class="feature-toggle-label"><?php echo htmlspecialchars($fmeta[0]); ?></span>
                                <span class="switch">
                                    <input type="checkbox" id="<?php echo $f_id; ?>" name="features[<?php echo $fk; ?>]" value="1" <?php echo $f_on ? 'checked' : ''; ?>>
                                    <span class="slider"></span>
                                </span>
                            </label>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary">
                        <span class="mi mi-save"></span>
                        <span>Save <?php echo htmlspecialchars($title); ?> Settings</span>
                    </button>
                </form>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>

<script>
function smsSyncColor(app, val) {
    var t = document.getElementById(app + '_color');
    if (t) t.value = val;
}
function smsSyncPicker(app, val) {
    if (!/^#[0-9a-fA-F]{6}$/.test(val)) return;
    var p = document.getElementById(app + '_picker');
    if (p) p.value = val;
}
</script>

<?php include 'includes/footer.php'; ?>
