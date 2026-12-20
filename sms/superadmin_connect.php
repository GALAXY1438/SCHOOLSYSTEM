<?php
/**
 * Connect to SuperAdmin / Modules
 *
 * Lets the school owner point this installation at the SuperAdmin control
 * centre (replacing the old hard-coded SUPERADMIN_API_URL constant) and shows
 * which modules the current licence entitles this school to.
 */
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';
require_once 'config/activation_config.php';

requireLogin();
requireRole('super_admin');

$message = '';
$message_type = '';

$test = null;

// Test the control-centre endpoint the school actually calls on activation.
function sms_ping_superadmin(string $base, string $dbName): array {
    $url = rtrim($base, '/') . '/check_activation.php?db_name=' . urlencode($dbName);

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 8);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);

    return [
        'url'      => $url,
        'http'     => $code,
        'error'    => $err,
        'body'     => is_string($body) ? $body : '',
        'ok'       => $err === '' && $code === 200 && is_string($body) && $body !== '',
    ];
}

$action = $_POST['action'] ?? '';

// Save the base URL (empty clears the override and falls back to the default).
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'save_url') {
    $url = rtrim(trim((string) ($_POST['superadmin_api_url'] ?? '')), '/');

    if ($url !== '' && !preg_match('#^https?://#i', $url)) {
        $message = 'Enter a full URL beginning with http:// or https://';
        $message_type = 'error';
    } elseif (sys_setting_set('superadmin_api_url', $url)) {
        $message = $url === ''
            ? 'URL cleared — the built-in default will be used.'
            : 'SuperAdmin API URL saved.';
        $message_type = 'success';
    } else {
        $message = 'Could not save the URL. Please try again.';
        $message_type = 'error';
    }
}

// Test the URL currently typed in the form (falls back to the saved/default).
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'test_connection') {
    $typed = rtrim(trim((string) ($_POST['superadmin_api_url'] ?? '')), '/');
    $base  = $typed !== '' ? $typed : superadmin_api_base_url();
    $test  = sms_ping_superadmin($base, SCHOOL_DB_NAME);
}

// The value stored for this school (empty = the built-in default is in force).
$stored_url   = (string) sys_setting_get('superadmin_api_url', '');
$effective_url = superadmin_api_base_url();
$using_default = trim($stored_url) === '';

$admin_features = app_config_defaults()['admin']['features'];
$always_modules = sms_always_modules();
$licensed       = licensed_modules();   // empty = unrestricted (legacy installs)

$activation   = checkSchoolActivation();
$is_activated = !empty($activation['is_activated']);
$expiry       = $activation['activation_expiry'] ?? null;

$page_title = 'Connect to SuperAdmin';
include 'includes/header.php';
?>

<style>
.connect-container { padding: 24px; max-width: 1000px; margin: 0 auto; }

.page-header { margin-bottom: 20px; }
.page-header h1 { font-size: 19px; font-weight: 600; color: var(--mono-text); margin-bottom: 4px; }
.page-subtitle { font-size: 13px; color: var(--mono-muted); }

.alert {
    padding: 12px 16px; border-radius: 6px; margin-bottom: 20px;
    display: flex; align-items: center; gap: 12px; font-size: 13px;
    background: var(--mono-surface-2); color: var(--mono-text);
    border: 1px solid var(--mono-border); border-left: 4px solid var(--mono-border-strong);
}
.alert-error { border-left-style: dashed; }
.alert .mi { font-size: 18px; }

.api-card {
    background: var(--mono-surface); border: 1px solid var(--mono-border);
    border-radius: 10px; margin-bottom: 20px; overflow: hidden;
}
.api-header {
    padding: 12px 16px; border-bottom: 1px solid var(--mono-border);
    background: var(--mono-surface-2);
    display: flex; align-items: center; gap: 10px;
}
.api-header .mi { font-size: 20px; color: var(--mono-text); }
.api-header h2 { font-size: 14px; font-weight: 600; color: var(--mono-text); }
.api-header .status-pill { margin-left: auto; }
.api-body { padding: 16px; }

.status-pill {
    display: inline-flex; align-items: center; gap: 5px;
    padding: 3px 10px; border-radius: 999px;
    font-size: 10.5px; font-weight: 600; letter-spacing: .4px; text-transform: uppercase;
    background: var(--mono-surface-3, var(--mono-border)); color: var(--mono-text);
    border: 1px solid var(--mono-border);
}
.status-pill.pill-solid { background: var(--mono-solid); color: var(--mono-on-solid); border-color: var(--mono-border-strong); }
.status-pill.pill-muted { background: transparent; color: var(--mono-muted); border-style: dashed; }
.status-pill .mi { font-size: 13px; }

.kv { display: flex; justify-content: space-between; align-items: center; gap: 12px; padding: 8px 0; font-size: 13px; }
.kv:not(:last-child) { border-bottom: 1px solid var(--mono-border); }
.kv .k { color: var(--mono-muted); flex-shrink: 0; }
.kv .v { color: var(--mono-text); font-weight: 500; text-align: right; word-break: break-all; }

.field-label {
    display: block; font-size: 10.5px; font-weight: 600; letter-spacing: .5px;
    text-transform: uppercase; color: var(--mono-muted); margin-bottom: 6px;
}
.form-control {
    width: 100%; height: 32px; padding: 0 10px;
    border: 1px solid var(--mono-border); border-radius: 6px;
    background: var(--mono-surface); color: var(--mono-text);
    font-size: 12.5px; font-family: 'Roboto', monospace;
}
.form-control:focus { outline: none; border-color: var(--mono-border-strong); box-shadow: 0 0 0 2px var(--mono-ring); }

.field-hint { font-size: 12px; color: var(--mono-muted); margin-top: 6px; }

.form-actions { display: flex; gap: 10px; margin-top: 14px; flex-wrap: wrap; }
.btn-mono {
    display: inline-flex; align-items: center; gap: 8px;
    height: 34px; padding: 0 16px; border-radius: 6px; cursor: pointer;
    font-size: 12.5px; font-weight: 600; letter-spacing: .3px;
    background: var(--mono-solid); color: var(--mono-on-solid);
    border: 1px solid var(--mono-border-strong);
}
.btn-mono .mi { font-size: 16px; }
.btn-mono:hover { background: var(--mono-text-2); color: var(--mono-surface); }
.btn-mono.ghost { background: transparent; color: var(--mono-text); border-color: var(--mono-border-strong); }
.btn-mono.ghost:hover { background: var(--mono-surface-2); color: var(--mono-text); }

.result-box {
    margin-top: 14px; padding: 12px 14px; border-radius: 6px;
    background: var(--mono-surface-2); border: 1px solid var(--mono-border);
    font-size: 12.5px; color: var(--mono-text);
}
.result-box pre {
    margin: 8px 0 0; padding: 10px; border-radius: 6px; overflow-x: auto;
    background: var(--mono-surface); border: 1px solid var(--mono-border);
    font-size: 12px; color: var(--mono-muted);
}

.modules-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 10px; }
.module-item {
    display: flex; align-items: center; gap: 10px; padding: 10px 12px;
    border: 1px solid var(--mono-border); border-radius: 8px; background: var(--mono-surface-2);
}
.module-item .mi { font-size: 18px; color: var(--mono-text); flex-shrink: 0; }
.module-item .m-name { font-size: 12.5px; color: var(--mono-text); flex: 1; min-width: 0; }
.module-item .status-pill { flex-shrink: 0; }
.module-item.off { opacity: .65; }

@media (max-width: 640px) { .connect-container { padding: 16px; } }
</style>

<div class="connect-container">
    <div class="page-header">
        <h1>Connect to SuperAdmin</h1>
        <p class="page-subtitle">Point this school at the owner's control centre and review the modules your licence covers.</p>
    </div>

    <?php if ($message): ?>
        <div class="alert alert-<?php echo $message_type; ?>">
            <span class="mi <?php echo 'mi-' . ($message_type === 'success' ? 'check_circle' : 'error'); ?>"></span>
            <span><?php echo htmlspecialchars($message); ?></span>
        </div>
    <?php endif; ?>

    <!-- Connection -->
    <div class="api-card">
        <div class="api-header">
            <span class="mi mi-cloud"></span>
            <h2>Control-Centre API</h2>
            <span class="status-pill <?php echo $using_default ? 'pill-muted' : 'pill-solid'; ?>">
                <?php echo $using_default ? 'Default' : 'Custom'; ?>
            </span>
        </div>
        <div class="api-body">
            <form method="POST" autocomplete="off">
                <label class="field-label" for="superadmin_api_url">SuperAdmin API base URL</label>
                <input type="url" id="superadmin_api_url" name="superadmin_api_url" class="form-control"
                       value="<?php echo htmlspecialchars($stored_url); ?>"
                       placeholder="<?php echo htmlspecialchars(SUPERADMIN_API_URL_DEFAULT); ?>"
                       spellcheck="false">

                <p class="field-hint">
                    Leave blank to use the built-in default. The school calls
                    <code>/check_activation.php</code> and <code>/validate_activation.php</code> beneath this base URL.
                </p>

                <div class="form-actions">
                    <button type="submit" name="action" value="save_url" class="btn-mono">
                        <span class="mi mi-save"></span><span>Save URL</span>
                    </button>
                    <button type="submit" name="action" value="test_connection" class="btn-mono ghost">
                        <span class="mi mi-sync"></span><span>Test Connection</span>
                    </button>
                </div>
            </form>

            <div style="margin-top:16px;">
                <div class="kv">
                    <span class="k">Effective URL</span>
                    <span class="v"><?php echo htmlspecialchars($effective_url); ?></span>
                </div>
                <div class="kv">
                    <span class="k">School database</span>
                    <span class="v"><?php echo htmlspecialchars(SCHOOL_DB_NAME); ?></span>
                </div>
            </div>

            <?php if ($test !== null): ?>
            <div class="result-box">
                <span class="status-pill <?php echo $test['ok'] ? 'pill-solid' : 'pill-muted'; ?>">
                    <span class="mi <?php echo 'mi-' . ($test['ok'] ? 'check_circle' : 'error'); ?>"></span>
                    <?php echo $test['ok'] ? 'Connected' : 'No response'; ?>
                </span>
                <div class="kv" style="margin-top:8px;">
                    <span class="k">Requested</span>
                    <span class="v"><?php echo htmlspecialchars($test['url']); ?></span>
                </div>
                <div class="kv">
                    <span class="k">HTTP status</span>
                    <span class="v"><?php echo $test['http'] > 0 ? (int) $test['http'] : '—'; ?></span>
                </div>
                <?php if ($test['error'] !== ''): ?>
                <div class="kv">
                    <span class="k">Error</span>
                    <span class="v"><?php echo htmlspecialchars($test['error']); ?></span>
                </div>
                <?php endif; ?>
                <?php if ($test['body'] !== ''): ?>
                <pre><?php echo htmlspecialchars(substr($test['body'], 0, 1200)); ?></pre>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Licence -->
    <div class="api-card">
        <div class="api-header">
            <span class="mi mi-vpn_key"></span>
            <h2>Licence Status</h2>
            <span class="status-pill <?php echo $is_activated ? 'pill-solid' : 'pill-muted'; ?>">
                <span class="mi <?php echo 'mi-' . ($is_activated ? 'check_circle' : 'cancel'); ?>"></span>
                <?php echo $is_activated ? 'Activated' : 'Not activated'; ?>
            </span>
        </div>
        <div class="api-body">
            <div class="kv">
                <span class="k">School name</span>
                <span class="v"><?php echo htmlspecialchars($activation['school_name'] ?? 'Unknown'); ?></span>
            </div>
            <div class="kv">
                <span class="k">Licence expires</span>
                <span class="v"><?php echo $expiry ? htmlspecialchars(date('M d, Y', strtotime($expiry))) : '—'; ?></span>
            </div>
            <div class="kv">
                <span class="k">Module list source</span>
                <span class="v"><?php echo $licensed ? 'Set by your licence' : 'Unrestricted (no module list)'; ?></span>
            </div>
        </div>
    </div>

    <!-- Modules -->
    <div class="api-card">
        <div class="api-header">
            <span class="mi mi-dns"></span>
            <h2>Licensed Modules</h2>
            <span class="status-pill <?php echo $licensed ? 'pill-solid' : 'pill-muted'; ?>">
                <?php echo $licensed ? (count($licensed) . ' licensed') : 'Unrestricted'; ?>
            </span>
        </div>
        <div class="api-body">
            <div class="modules-grid">
                <?php foreach ($admin_features as $key => $meta):
                    $label     = $meta[0];
                    $is_always = in_array($key, $always_modules, true);
                    $is_on     = $is_always || !$licensed || in_array($key, $licensed, true);

                    if ($is_always) {
                        $pill_text = 'Always on';
                        $pill_cls  = 'pill-muted';
                        $pill_icon = 'mi-lock';
                    } elseif ($is_on) {
                        $pill_text = 'Included';
                        $pill_cls  = 'pill-solid';
                        $pill_icon = 'mi-check_circle';
                    } else {
                        $pill_text = 'Not licensed';
                        $pill_cls  = 'pill-muted';
                        $pill_icon = 'mi-block';
                    }
                ?>
                <div class="module-item <?php echo $is_on ? '' : 'off'; ?>">
                    <span class="mi <?php echo 'mi-' . ($is_on ? 'verified_user' : 'lock'); ?>"></span>
                    <span class="m-name"><?php echo htmlspecialchars($label); ?></span>
                    <span class="status-pill <?php echo $pill_cls; ?>">
                        <span class="mi <?php echo $pill_icon; ?>"></span><?php echo $pill_text; ?>
                    </span>
                </div>
                <?php endforeach; ?>
            </div>
            <p class="field-hint" style="margin-top:14px;">
                Modules are unlocked by the activation key issued by the owner.
                Administration, Settings and System are always available so the app can never be locked out.
            </p>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
