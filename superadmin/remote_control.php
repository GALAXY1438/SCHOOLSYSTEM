<?php
/**
 * Remote Control
 *
 * Central super-admin control plane for every school deployment:
 *   • Publish the update feed URL and minimum supported app version that
 *     offline installs read from the signed control manifest.
 *   • See each school's reported app version and last check-in.
 *   • Deactivate (revoke) or restore a school instantly — the signed control
 *     manifest is honoured by installs even when they are fully offline.
 */

require_once 'config/database.php';
require_once 'config/session.php';

requireSuperAdminLogin();

$conn = (new SuperAdminDatabase())->connect();
if (!$conn) {
    exit('Database connection failed.');
}

$success_message = '';
$error_message   = '';

// Ensure tables/columns exist (idempotent, safe on fresh installs).
try {
    $conn->exec("CREATE TABLE IF NOT EXISTS system_settings (
        id SERIAL PRIMARY KEY,
        setting_key VARCHAR(100) UNIQUE NOT NULL,
        setting_value TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
} catch (Exception $e) {}

try {
    $conn->exec("ALTER TABLE schools ADD COLUMN IF NOT EXISTS last_seen TIMESTAMP NULL");
    $conn->exec("ALTER TABLE schools ADD COLUMN IF NOT EXISTS app_version VARCHAR(20) NULL");
} catch (Throwable $e) {}

$upsert_setting = $conn->prepare(
    "INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?)
     ON CONFLICT (setting_key) DO UPDATE
     SET setting_value = EXCLUDED.setting_value, updated_at = CURRENT_TIMESTAMP"
);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    try {
        switch ($_POST['action']) {

            case 'save_remote_control':
                $update_feed_url = trim($_POST['update_feed_url'] ?? '');
                $min_app_version = trim($_POST['min_app_version'] ?? '');

                if ($update_feed_url !== '' && !filter_var($update_feed_url, FILTER_VALIDATE_URL)) {
                    throw new Exception('The update feed URL must be a valid URL (e.g. https://updates.example.com/sms).');
                }

                $upsert_setting->execute(['update_feed_url', $update_feed_url]);
                $upsert_setting->execute(['min_app_version', $min_app_version]);

                logSuperAdminActivity($conn, 'remote_control_updated', 'Updated update feed / minimum app version');
                $success_message = 'Remote control settings saved. Schools will pick these up on their next manifest refresh.';
                break;

            case 'toggle_activation':
                $school_id  = (int)($_POST['school_id'] ?? 0);
                $new_status = ((int)($_POST['new_status'] ?? 0)) ? 1 : 0;

                $stmt = $conn->prepare("UPDATE schools SET is_active = ? WHERE id = ?");
                $stmt->execute([$new_status, $school_id]);

                logSuperAdminActivity($conn, 'remote_control_toggle', $new_status ? 'Restored school toggled' : 'Revoked school toggled', $school_id);
                $success_message = $new_status
                    ? 'School restored. It will re-activate on its next control-manifest refresh.'
                    : 'School revoked. Offline installs will lock on their next control-manifest refresh.';
                break;
        }
    } catch (Exception $e) {
        $error_message = "Error: " . $e->getMessage();
    }
}

function getSetting($conn, $key, $default = '') {
    $stmt = $conn->prepare("SELECT setting_value FROM system_settings WHERE setting_key = ?");
    $stmt->execute([$key]);
    $r = $stmt->fetch(PDO::FETCH_ASSOC);
    return ($r && $r['setting_value'] !== null) ? $r['setting_value'] : $default;
}

/**
 * Human-friendly "time ago" for check-in timestamps.
 */
function rc_time_ago($ts) {
    if (empty($ts)) { return 'never'; }
    $diff = time() - strtotime($ts);
    if ($diff < 0) { $diff = 0; }
    if ($diff < 60)     { return 'just now'; }
    if ($diff < 3600)   { return floor($diff / 60) . 'm ago'; }
    if ($diff < 86400)  { return floor($diff / 3600) . 'h ago'; }
    return floor($diff / 86400) . 'd ago';
}

$update_feed_url = getSetting($conn, 'update_feed_url', '');
$min_app_version = getSetting($conn, 'min_app_version', '');

$schools = [];
try {
    $schools = $conn->query("
        SELECT id, school_name, database_name, is_active, is_activated, last_seen, app_version, activation_expiry
        FROM schools
        ORDER BY school_name ASC
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $schools = [];
}

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
$dir    = rtrim(str_replace('\\', '/', dirname($_SERVER['PHP_SELF'] ?? '/superadmin')), '/');
$manifest_url = $scheme . '://' . $host . $dir . '/api/control_manifest.php';

$page_title = "Remote Control";
include 'includes/header.php';
?>

<style>
    .page-head { margin-bottom: 20px; }
    .page-head h1 { font-size: 19px; font-weight: 600; margin: 0 0 3px; }
    .page-head p { margin: 0; font-size: 12.5px; color: var(--mono-muted); }

    .api-card {
        background: var(--mono-surface);
        border: 1px solid var(--mono-border);
        border-radius: 10px;
        padding: 20px;
        box-shadow: var(--mono-shadow);
        margin-bottom: 20px;
    }
    .api-header { display: flex; align-items: center; gap: 12px; padding-bottom: 12px; margin-bottom: 14px; border-bottom: 1px solid var(--mono-border); }
    .api-icon {
        width: 38px; height: 38px; border-radius: 9px; flex-shrink: 0;
        background: var(--mono-solid); color: var(--mono-on-solid);
        display: flex; align-items: center; justify-content: center;
    }
    .api-icon .mi { font-size: 19px; }
    .api-title h2 { font-size: 14px; font-weight: 600; margin: 0 0 1px; }
    .api-title p { margin: 0; font-size: 11.5px; color: var(--mono-muted); }

    .form-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
    @media (max-width: 768px) { .form-grid { grid-template-columns: 1fr; } }
    .form-group { margin-bottom: 12px; }
    .form-group label { display: block; font-size: 10.5px; font-weight: 600; letter-spacing: .5px; text-transform: uppercase; color: var(--mono-muted); margin-bottom: 4px; }
    .form-control {
        width: 100%; height: 34px; padding: 0 10px; font-size: 12.5px; font-family: inherit; box-sizing: border-box;
        border: 1px solid var(--mono-border); border-radius: 7px;
        background: var(--mono-surface); color: var(--mono-text);
    }
    .form-control:focus { border-color: var(--mono-border-strong); box-shadow: 0 0 0 2px var(--mono-ring); outline: none; }
    .form-help { font-size: 11px; color: var(--mono-muted); margin-top: 4px; }
    .form-actions { display: flex; align-items: center; justify-content: flex-end; gap: 8px; margin-top: 6px; }

    .btn {
        display: inline-flex; align-items: center; gap: 7px;
        padding: 9px 14px; border-radius: 7px; border: 1px solid var(--mono-border-strong);
        background: var(--mono-solid); color: var(--mono-on-solid);
        font-family: inherit; font-size: 12.5px; font-weight: 600; cursor: pointer;
    }
    .btn:hover { opacity: .9; }
    .btn .mi { font-size: 17px; }
    .btn-sm { padding: 6px 11px; font-size: 12px; }
    .btn-outline { background: transparent; color: var(--mono-text); }
    .btn-outline:hover { background: var(--mono-hover); }

    .alert {
        display: flex; align-items: center; gap: 8px;
        padding: 11px 14px; border-radius: 8px; font-size: 12.5px;
        border: 1px solid var(--mono-border); background: var(--mono-surface); color: var(--mono-text);
        margin-bottom: 20px;
    }
    .alert .mi { font-size: 16px; flex-shrink: 0; }
    .alert.error { border-style: dashed; border-color: var(--mono-border-strong); }

    .endpoint {
        display: flex; align-items: center; gap: 10px; flex-wrap: wrap;
        padding: 12px 14px; border: 1px dashed var(--mono-border-strong); border-radius: 8px;
        background: var(--mono-surface-2); font-size: 12.5px; word-break: break-all;
    }
    .endpoint code { font-family: 'Consolas', 'Courier New', monospace; }

    .data-table { width: 100%; border-collapse: collapse; }
    .data-table th {
        text-align: left; font-size: 11px; text-transform: uppercase; letter-spacing: .5px;
        color: var(--mono-muted); padding: 8px 10px; border-bottom: 1px solid var(--mono-border);
    }
    .data-table td { font-size: 13px; padding: 10px; border-bottom: 1px solid var(--mono-border); vertical-align: middle; }
    .data-table tr:last-child td { border-bottom: 0; }

    .chip {
        display: inline-flex; align-items: center; gap: 5px;
        padding: 3px 9px; border-radius: 20px; font-size: 11px; font-weight: 600;
        border: 1px solid var(--mono-border); background: var(--mono-surface-2); color: var(--mono-text);
    }
    .chip .mi { font-size: 13px; }
    .muted { color: var(--mono-muted); }
    .empty { font-size: 13px; color: var(--mono-muted); padding: 8px 0; }
</style>

<div class="page-head">
    <h1>Remote Control</h1>
    <p>Push update information and revoke or restore school installations — even offline ones</p>
</div>

<?php if ($success_message): ?>
    <div class="alert"><span class="mi mi-check_circle"></span><span><?php echo htmlspecialchars($success_message); ?></span></div>
<?php endif; ?>
<?php if ($error_message): ?>
    <div class="alert error"><span class="mi mi-error"></span><span><?php echo htmlspecialchars($error_message); ?></span></div>
<?php endif; ?>

<!-- ── Update feed / policy ── -->
<div class="api-card">
    <div class="api-header">
        <div class="api-icon"><span class="mi mi-bolt"></span></div>
        <div class="api-title">
            <h2>Update Feed &amp; Policy</h2>
            <p>Published to every install through the signed control manifest</p>
        </div>
    </div>

    <form method="POST">
        <input type="hidden" name="action" value="save_remote_control">

        <div class="form-grid">
            <div class="form-group">
                <label for="update_feed_url">Update Feed URL</label>
                <input type="text" id="update_feed_url" name="update_feed_url" class="form-control"
                       value="<?php echo htmlspecialchars($update_feed_url); ?>"
                       placeholder="https://updates.example.com/sms">
                <div class="form-help">Where installs look for new application versions (electron-updater feed)</div>
            </div>
            <div class="form-group">
                <label for="min_app_version">Minimum Supported App Version</label>
                <input type="text" id="min_app_version" name="min_app_version" class="form-control"
                       value="<?php echo htmlspecialchars($min_app_version); ?>"
                       placeholder="1.2.2">
                <div class="form-help">Installs older than this are prompted to update before continuing</div>
            </div>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn"><span class="mi mi-save"></span> Save Remote Control Settings</button>
        </div>
    </form>

    <hr style="border:0; border-top:1px solid var(--mono-border); margin:18px 0;">

    <div class="endpoint">
        <span class="mi mi-cloud"></span>
        <span class="muted">Signed control manifest endpoint:</span>
        <code><?php echo htmlspecialchars($manifest_url); ?></code>
        <a class="btn btn-outline btn-sm" href="<?php echo htmlspecialchars($manifest_url); ?>" target="_blank" rel="noopener"><span class="mi mi-verified"></span> Open</a>
    </div>
    <div class="form-help" style="margin-top:8px;">
        This endpoint returns an Ed25519-signed document (revocations, update feed, minimum version).
        Installs verify the signature with their embedded public key, so revocation works entirely offline once cached.
    </div>
</div>

<!-- ── Schools ── -->
<div class="api-card">
    <div class="api-header">
        <div class="api-icon"><span class="mi mi-devices"></span></div>
        <div class="api-title">
            <h2>Deployment Status</h2>
            <p>Reported version and last check-in for each school</p>
        </div>
    </div>

    <?php if (empty($schools)): ?>
        <div class="empty">No schools registered yet. <a href="add_school.php">Add a school</a> to begin.</div>
    <?php else: ?>
        <div style="overflow-x:auto;">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>School</th>
                        <th>Database</th>
                        <th>Status</th>
                        <th>App Version</th>
                        <th>Last Check-in</th>
                        <th style="text-align:right;">Action</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($schools as $s):
                    $isRevoked = ((int)$s['is_active'] === 0);
                    $isActive  = ((int)$s['is_activated'] === 1);
                ?>
                    <tr>
                        <td><?php echo htmlspecialchars($s['school_name']); ?></td>
                        <td><code style="font-size:12px;"><?php echo htmlspecialchars($s['database_name'] ?? '—'); ?></code></td>
                        <td>
                            <?php if ($isRevoked): ?>
                                <span class="chip"><span class="mi mi-error"></span>Revoked</span>
                            <?php elseif ($isActive): ?>
                                <span class="chip"><span class="mi mi-check_circle"></span>Active</span>
                            <?php else: ?>
                                <span class="chip"><span class="mi mi-key"></span>Pending</span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo htmlspecialchars($s['app_version'] ?? '—'); ?></td>
                        <td class="muted"><?php echo htmlspecialchars(rc_time_ago($s['last_seen'] ?? null)); ?></td>
                        <td style="text-align:right;">
                            <form method="POST" style="display:inline;" onsubmit="return confirm('<?php echo $isRevoked ? 'Restore this school?' : 'Revoke this school?'; ?>');">
                                <input type="hidden" name="action" value="toggle_activation">
                                <input type="hidden" name="school_id" value="<?php echo (int)$s['id']; ?>">
                                <input type="hidden" name="new_status" value="<?php echo $isRevoked ? 1 : 0; ?>">
                                <?php if ($isRevoked): ?>
                                    <button type="submit" class="btn btn-sm"><span class="mi mi-refresh"></span> Restore</button>
                                <?php else: ?>
                                    <button type="submit" class="btn btn-sm btn-outline"><span class="mi mi-shield"></span> Revoke</button>
                                <?php endif; ?>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php include 'includes/footer.php'; ?>
