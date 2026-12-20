<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'config/license.php';
require_once 'config/modules.php';

requireSuperAdminLogin();

$db = (new SuperAdminDatabase())->connect();

// Ensure the per-school module override column exists (PostgreSQL/MySQL).
try {
    $db->exec("ALTER TABLE schools ADD COLUMN IF NOT EXISTS enabled_modules TEXT");
} catch (Throwable $e) {
    // Non-fatal — sa_school_modules() falls back to the plan default.
}

$message = '';
$message_type = '';

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    try {
        if ($_POST['action'] === 'toggle_activation') {
            $school_id = $_POST['school_id'];
            $new_status = $_POST['new_status'];
            
            $stmt = $db->prepare("UPDATE schools SET is_activated = ? WHERE id = ?");
            $stmt->execute([$new_status, $school_id]);
            
            $message = $new_status ? 'School activated successfully!' : 'School deactivated successfully!';
            $message_type = 'success';
        }
        
        if ($_POST['action'] === 'regenerate_key') {
            $school_id = (int)$_POST['school_id'];

            $stmt = $db->prepare("SELECT * FROM schools WHERE id = ?");
            $stmt->execute([$school_id]);
            $school = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$school) {
                throw new Exception('School not found.');
            }

            // Signed, school-bound offline license key (carries the module set).
            $modules = sa_school_modules($school);
            $license = generateLicenseKey($school['school_name'], null, 12, $modules);

            $stmt = $db->prepare("UPDATE schools SET activation_key = ?, activation_expiry = ?, is_activated = 0, activated_at = NULL WHERE id = ?");
            $stmt->execute([$license['key'], $license['expiry'], $school_id]);

            $message = "New license key generated for <strong>" . htmlspecialchars($school['school_name']) . "</strong>:"
                . "<br><br><code style='font-family:monospace; font-size:15px; letter-spacing:1px; word-break:break-all;'>"
                . htmlspecialchars($license['key']) . "</code>"
                . "<br><small>Valid until " . htmlspecialchars($license['expiry']) . " · Modules: "
                . htmlspecialchars(implode(', ', $modules)) . "</small>";
            $message_type = 'success';
        }

        if ($_POST['action'] === 'save_modules') {
            $school_id = (int)($_POST['school_id'] ?? 0);

            $stmt = $db->prepare("SELECT * FROM schools WHERE id = ?");
            $stmt->execute([$school_id]);
            $school = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$school) {
                throw new Exception('School not found.');
            }

            // Selected modules + the always-on ones. Stored as a CSV override.
            $modules = array_values(array_unique(array_merge(
                sa_parse_modules($_POST['modules'] ?? []),
                sa_always_modules()
            )));
            $csv = implode(',', $modules);

            $db->prepare("UPDATE schools SET enabled_modules = ? WHERE id = ?")->execute([$csv, $school_id]);

            // Re-issue the key so the school receives this module set too, but
            // keep it active (its database is updated directly below).
            $license = generateLicenseKey($school['school_name'], null, 12, $modules);
            $db->prepare("UPDATE schools SET activation_key = ?, activation_expiry = ? WHERE id = ?")
               ->execute([$license['key'], $license['expiry'], $school_id]);

            // Push to the school's own database so the change is instant.
            $synced = sa_sync_modules_to_school((string)($school['database_name'] ?? ''), $modules);

            $message = "Modules updated for <strong>" . htmlspecialchars($school['school_name']) . "</strong>: "
                . "<strong>" . htmlspecialchars(implode(', ', $modules)) . "</strong>."
                . "<br><br>Licence key: <code style='font-family:monospace; font-size:15px; letter-spacing:1px; word-break:break-all;'>"
                . htmlspecialchars($license['key']) . "</code>"
                . "<br><small>Valid until " . htmlspecialchars($license['expiry']) . ". "
                . ($synced
                    ? "The school was updated instantly — no re-activation needed."
                    : "The school database was not reachable; it will apply when the school activates with this key.")
                . "</small>";
            $message_type = 'success';
        }

    } catch (Exception $e) {
        $message = 'Error: ' . $e->getMessage();
        $message_type = 'error';
    }
}

// Reconcile activation status (offline-first schools report nowhere).
// A school can activate itself with a signed key entirely offline: it writes
// is_activated = 1 to its OWN database and never calls back here, so the owner
// portal would keep showing a live school as "Pending". Pull the real status in.
try {
    $pending = $db->query("SELECT id, database_name FROM schools WHERE is_activated = 0 AND is_active = 1");
    foreach ($pending->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $db_name = trim((string)($row['database_name'] ?? ''));
        if ($db_name === '' || !class_exists('SchoolDatabase')) {
            continue;
        }
        try {
            $school_db = (new SchoolDatabase($db_name))->connect();
            if (!$school_db) {
                continue;
            }
            $local = $school_db->query("SELECT is_activated FROM school_settings WHERE id = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
            if ($local && (int)$local['is_activated'] === 1) {
                $db->prepare("UPDATE schools SET is_activated = 1, activated_at = COALESCE(activated_at, NOW()) WHERE id = ?")
                   ->execute([$row['id']]);
                logSuperAdminActivity($db, 'school_activated', 'Activation status synced from the school database (offline activation)', $row['id']);
            }
        } catch (Throwable $e) {
            // School database unreachable — leave the status untouched.
        }
    }
} catch (Throwable $e) {
    // Non-fatal: the list still renders with the stored status.
}

// Get all schools
$stmt = $db->query("SELECT * FROM schools ORDER BY created_at DESC");
$schools = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get statistics
$total_schools = count($schools);
$active_schools = count(array_filter($schools, function($s) { return $s['is_activated']; }));
$inactive_schools = $total_schools - $active_schools;

$page_title = "Registered Schools";
include 'includes/header.php';
?>

<style>
.page-wrap { padding: 0; }

.page-head { margin-bottom: 24px; }
.page-head h1 { font-size: 22px; margin: 0 0 4px; }
.page-head p { color: var(--mono-muted); font-size: 13px; margin: 0; }

.stats-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 16px;
    margin-bottom: 24px;
}

.stat-card {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 18px 20px;
}

.stat-icon {
    width: 46px;
    height: 46px;
    flex: 0 0 auto;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: var(--mono-solid);
    color: var(--mono-on-solid);
}

.stat-icon .mi { font-size: 24px; color: var(--mono-on-solid); }

.stat-content h3 {
    font-size: 26px;
    font-weight: 700;
    line-height: 1;
    color: var(--mono-text);
    margin: 0 0 4px;
}

.stat-content p { font-size: 12px; color: var(--mono-muted); margin: 0; }

.schools-card { padding: 20px; }
.schools-card h2 { font-size: 17px; margin: 0 0 4px; }
.schools-card .card-sub { color: var(--mono-muted); font-size: 12.5px; margin: 0 0 16px; }

.quick-actions { display: flex; gap: 10px; margin-bottom: 24px; flex-wrap: wrap; }

table { width: 100%; border-collapse: collapse; }
th {
    text-align: left;
    padding: 10px 12px;
    font-size: 11px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: var(--mono-muted);
    border-bottom: 1px solid var(--mono-border);
    white-space: nowrap;
}
td {
    padding: 12px;
    border-bottom: 1px solid var(--mono-border);
    vertical-align: middle;
}

.cell-muted { color: var(--mono-muted); font-size: 12px; }
.code-chip {
    display: inline-block;
    font-family: 'Consolas', 'Courier New', monospace;
    font-size: 11.5px;
    background: var(--mono-surface-2);
    border: 1px solid var(--mono-border);
    border-radius: 6px;
    padding: 3px 8px;
    color: var(--mono-text);
}

.status-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 4px 10px;
    border-radius: 999px;
    font-size: 11px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.4px;
    border-left-width: 1px !important;
}
.status-badge .mi { font-size: 14px; }

.key-box {
    display: block;
    max-width: 260px;
    font-family: 'Consolas', 'Courier New', monospace;
    font-size: 10.5px;
    line-height: 1.5;
    background: var(--mono-surface-2);
    border: 1px solid var(--mono-border);
    border-radius: 6px;
    padding: 7px 9px;
    color: var(--mono-text);
    word-break: break-all;
}
.key-meta { display: flex; align-items: center; gap: 8px; margin-top: 6px; }

.plan-tag {
    display: inline-block;
    text-transform: uppercase;
    font-size: 11px;
    font-weight: 600;
    letter-spacing: 0.4px;
    color: var(--mono-text);
    border: 1px solid var(--mono-border);
    border-radius: 999px;
    padding: 3px 10px;
}

.actions-cell { white-space: nowrap; }
.action-group {
    display: inline-flex;
    align-items: stretch;
    border: 1px solid var(--mono-border-strong);
    border-radius: 8px;
    overflow: hidden;
    background: var(--mono-surface);
}
.action-group form { display: flex; margin: 0; }
.ag-btn {
    height: 30px;
    padding: 0 11px;
    border: 0;
    border-left: 1px solid var(--mono-border);
    background: transparent;
    color: var(--mono-text);
    font-size: 12px;
    font-weight: 500;
    line-height: 1;
    display: inline-flex;
    align-items: center;
    gap: 5px;
    cursor: pointer;
    transition: background-color .15s ease, color .15s ease;
}
.action-group > *:first-child .ag-btn { border-left: 0; }
.ag-btn .mi { font-size: 15px; }
.ag-btn:hover { background: var(--mono-hover); }
.ag-btn.primary { background: var(--mono-solid); color: var(--mono-on-solid); }
.ag-btn.primary:hover { background: var(--mono-text-2); color: var(--mono-surface); }
</style>

<div class="page-wrap">
    <div class="page-head">
        <h1>Registered Schools</h1>
        <p>Every school connected to the system, with its activation status, plan and license key.</p>
    </div>

    <?php if ($message): ?>
        <div class="alert alert-<?php echo $message_type; ?>">
            <span class="mi <?php echo $message_type === 'success' ? 'mi-check_circle' : 'mi-error'; ?>"></span>
            <?php echo $message; ?>
        </div>
    <?php endif; ?>

    <!-- Statistics -->
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-icon total">
                <span class="mi mi-school"></span>
            </div>
            <div class="stat-content">
                <h3><?php echo $total_schools; ?></h3>
                <p>Total Schools</p>
            </div>
        </div>
        
        <div class="stat-card">
            <div class="stat-icon active">
                <span class="mi mi-check_circle"></span>
            </div>
            <div class="stat-content">
                <h3><?php echo $active_schools; ?></h3>
                <p>Activated Schools</p>
            </div>
        </div>
        
        <div class="stat-card">
            <div class="stat-icon inactive">
                <span class="mi mi-cancel"></span>
            </div>
            <div class="stat-content">
                <h3><?php echo $inactive_schools; ?></h3>
                <p>Pending Activation</p>
            </div>
        </div>
    </div>

    <!-- Quick Actions -->
    <div class="quick-actions">
        <a href="schools_api.php" class="btn btn-primary">
            <span class="mi mi-add_circle"></span>
            Register New School
        </a>
        <a href="import_existing_school.php" class="btn btn-outline">
            <span class="mi mi-cloud_upload"></span>
            Import Existing School
        </a>
        <a href="license_generator.php" class="btn btn-outline">
            <span class="mi mi-vpn_key"></span>
            License Key Generator
        </a>
    </div>

    <!-- Schools List -->
    <div class="schools-card">
        <h2>Registered Schools</h2>
        <p class="card-sub">
            <?php echo $total_schools; ?> school<?php echo $total_schools == 1 ? '' : 's'; ?> registered
        </p>

        <?php if (count($schools) > 0): ?>
        <div style="overflow-x: auto;">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>School Name</th>
                        <th>Code</th>
                        <th>Database</th>
                        <th>Contact</th>
                        <th>Activation Key</th>
                        <th>Status</th>
                        <th>Plan</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($schools as $school): ?>
                    <tr>
                        <td><strong><?php echo (int)$school['id']; ?></strong></td>
                        <td><strong><?php echo htmlspecialchars($school['school_name']); ?></strong></td>
                        <td><span class="code-chip"><?php echo htmlspecialchars($school['school_code']); ?></span></td>
                        <td><span class="code-chip"><?php echo htmlspecialchars($school['database_name']); ?></span></td>
                        <td>
                            <div><?php echo htmlspecialchars($school['email']); ?></div>
                            <div class="cell-muted"><?php echo htmlspecialchars($school['phone']); ?></div>
                        </td>
                        <td>
                            <code id="key-<?php echo $school['id']; ?>" class="key-box"><?php echo htmlspecialchars($school['activation_key']); ?></code>
                            <div class="key-meta">
                                <button type="button" class="btn btn-outline btn-sm" onclick="copyKey('key-<?php echo $school['id']; ?>', this)">
                                    <span class="mi mi-content_copy"></span> Copy
                                </button>
                                <span class="cell-muted">Expires <?php echo !empty($school['activation_expiry']) ? date('M d, Y', strtotime($school['activation_expiry'])) : '—'; ?></span>
                            </div>
                        </td>
                        <td>
                            <span class="status-badge <?php echo $school['is_activated'] ? 'status-active' : 'status-inactive'; ?>">
                                <span class="mi <?php echo $school['is_activated'] ? 'mi-check_circle' : 'mi-cancel'; ?>"></span>
                                <?php echo $school['is_activated'] ? 'Activated' : 'Pending'; ?>
                            </span>
                            <?php if ($school['is_activated'] && !empty($school['activated_at'])): ?>
                            <div class="cell-muted" style="margin-top: 6px;"><?php echo date('M d, Y', strtotime($school['activated_at'])); ?></div>
                            <?php endif; ?>
                        </td>
                        <td><span class="plan-tag"><?php echo htmlspecialchars($school['subscription_plan']); ?></span></td>
                        <td class="actions-cell">
                            <div class="action-group">
                                <form method="POST">
                                    <input type="hidden" name="action" value="toggle_activation">
                                    <input type="hidden" name="school_id" value="<?php echo $school['id']; ?>">
                                    <input type="hidden" name="new_status" value="<?php echo $school['is_activated'] ? 0 : 1; ?>">
                                    <button type="submit" class="ag-btn" title="<?php echo $school['is_activated'] ? 'Deactivate this school' : 'Activate this school'; ?>">
                                        <span class="mi <?php echo $school['is_activated'] ? 'mi-block' : 'mi-check_circle'; ?>"></span>
                                        <?php echo $school['is_activated'] ? 'Deactivate' : 'Activate'; ?>
                                    </button>
                                </form>
                                <form method="POST">
                                    <input type="hidden" name="action" value="regenerate_key">
                                    <input type="hidden" name="school_id" value="<?php echo $school['id']; ?>">
                                    <button type="submit" class="ag-btn" title="Generate a new activation key (deactivates the school)"
                                            onclick="return confirm('Generate a new activation key? This will deactivate the school until it re-activates.')">
                                        <span class="mi mi-refresh"></span>
                                        New Key
                                    </button>
                                </form>
                                <?php $row_modules = sa_school_modules($school); ?>
                                <button type="button" class="ag-btn" title="Choose the modules this school has purchased"
                                        onclick='openModules(<?php echo (int)$school['id']; ?>, <?php echo json_encode($school['school_name'], JSON_HEX_APOS | JSON_HEX_QUOT); ?>, <?php echo json_encode(implode(',', $row_modules), JSON_HEX_APOS | JSON_HEX_QUOT); ?>)'>
                                    <span class="mi mi-dashboard"></span>
                                    Modules
                                </button>
                                <button type="button" class="ag-btn primary" title="View school details"
                                        onclick='viewDetails(<?php echo json_encode($school); ?>)'>
                                    <span class="mi mi-visibility"></span>
                                    View
                                </button>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
        <div style="text-align: center; padding: 48px;">
            <span class="mi mi-school" style="font-size: 64px; opacity: 0.3;"></span>
            <p style="font-size: 16px; margin-top: 16px; color: var(--mono-text);">No schools registered yet</p>
            <p style="margin-top: 8px; color: var(--mono-muted); font-size: 13px;">Click "Register New School" or "Import Existing School" to get started</p>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- View Details Modal -->
<div id="detailsModal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 9999; align-items: center; justify-content: center;">
    <div style="background: white; border-radius: 8px; width: 90%; max-width: 800px; max-height: 90vh; overflow-y: auto; box-shadow: 0 4px 20px rgba(0,0,0,0.3);">
        <div style="padding: 24px; border-bottom: 1px solid #e0e0e0; display: flex; justify-content: space-between; align-items: center;">
            <h3 style="margin: 0; font-size: 20px; font-weight: 500; color: #202124;">School Details</h3>
            <button onclick="closeDetailsModal()" style="background: none; border: none; cursor: pointer; padding: 8px;">
                <span class="mi mi-close" style="color: #5f6368;"></span>
            </button>
        </div>
        
        <div id="detailsContent" style="padding: 24px;">
            <!-- Content will be populated by JavaScript -->
        </div>
    </div>
</div>

<script>
function viewDetails(school) {
    const content = `
        <div style="display: grid; gap: 20px;">
            <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
                <div>
                    <strong style="color: #5f6368; font-size: 13px; text-transform: uppercase;">School Name</strong>
                    <div style="font-size: 16px; margin-top: 4px;">${school.school_name}</div>
                </div>
                
                <div>
                    <strong style="color: #5f6368; font-size: 13px; text-transform: uppercase;">School Code</strong>
                    <div style="font-size: 16px; margin-top: 4px;">
                        <code style="background: #f5f5f5; padding: 8px 12px; border-radius: 4px;">${school.school_code}</code>
                    </div>
                </div>
            </div>
            
            <div>
                <strong style="color: #5f6368; font-size: 13px; text-transform: uppercase;">Activation Key</strong>
                <div style="font-size: 20px; margin-top: 4px; font-weight: bold; color: #ff9800;">
                    <code style="background: #fff3e0; padding: 12px 16px; border-radius: 4px; display: block; text-align: center; letter-spacing: 2px;">${school.activation_key}</code>
                </div>
                <small style="color: #5f6368;">Expires: ${new Date(school.activation_expiry).toLocaleDateString()}</small>
            </div>
            
            <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
                <div>
                    <strong style="color: #5f6368; font-size: 13px; text-transform: uppercase;">Database Name</strong>
                    <div style="font-size: 16px; margin-top: 4px;">
                        <code style="background: #f5f5f5; padding: 8px 12px; border-radius: 4px;">${school.database_name}</code>
                    </div>
                </div>
                
                <div>
                    <strong style="color: #5f6368; font-size: 13px; text-transform: uppercase;">Contact Person</strong>
                    <div style="font-size: 16px; margin-top: 4px;">${school.contact_person}</div>
                </div>
            </div>
            
            <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
                <div>
                    <strong style="color: #5f6368; font-size: 13px; text-transform: uppercase;">Email</strong>
                    <div style="font-size: 16px; margin-top: 4px;">${school.email}</div>
                </div>
                
                <div>
                    <strong style="color: #5f6368; font-size: 13px; text-transform: uppercase;">Phone</strong>
                    <div style="font-size: 16px; margin-top: 4px;">${school.phone}</div>
                </div>
            </div>
            
            <div>
                <strong style="color: #5f6368; font-size: 13px; text-transform: uppercase;">Address</strong>
                <div style="font-size: 16px; margin-top: 4px;">${school.address || 'N/A'}</div>
            </div>
            
            <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px;">
                <div>
                    <strong style="color: #5f6368; font-size: 13px; text-transform: uppercase;">Subscription Plan</strong>
                    <div style="font-size: 16px; margin-top: 4px; text-transform: uppercase; font-weight: 500; color: #2196f3;">${school.subscription_plan}</div>
                </div>
                
                <div>
                    <strong style="color: #5f6368; font-size: 13px; text-transform: uppercase;">Max Students</strong>
                    <div style="font-size: 16px; margin-top: 4px;">${school.max_students}</div>
                </div>
                
                <div>
                    <strong style="color: #5f6368; font-size: 13px; text-transform: uppercase;">Max Teachers</strong>
                    <div style="font-size: 16px; margin-top: 4px;">${school.max_teachers}</div>
                </div>
            </div>
            
            <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
                <div>
                    <strong style="color: #5f6368; font-size: 13px; text-transform: uppercase;">Activation Status</strong>
                    <div style="margin-top: 4px;">
                        <span style="display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; border-radius: 16px; font-size: 12px; font-weight: 500; background: ${school.is_activated ? '#e8f5e9' : '#ffebee'}; color: ${school.is_activated ? '#2e7d32' : '#c62828'};">
                            ${school.is_activated ? 'ACTIVATED' : 'PENDING'}
                        </span>
                    </div>
                </div>
                
                <div>
                    <strong style="color: #5f6368; font-size: 13px; text-transform: uppercase;">Registered</strong>
                    <div style="font-size: 16px; margin-top: 4px;">${new Date(school.created_at).toLocaleDateString()}</div>
                </div>
            </div>
        </div>
    `;
    
    document.getElementById('detailsContent').innerHTML = content;
    document.getElementById('detailsModal').style.display = 'flex';
}

function closeDetailsModal() {
    document.getElementById('detailsModal').style.display = 'none';
}

// Close modal when clicking outside
document.getElementById('detailsModal').addEventListener('click', function(e) {
    if (e.target === this) {
        closeDetailsModal();
    }
});

function copyKey(id, btn) {
    const el = document.getElementById(id);
    if (!el) return;
    const text = el.textContent.trim();
    const done = () => {
        const original = btn.innerHTML;
        btn.innerHTML = '<span class="mi mi-check" style="font-size:14px;"></span> Copied';
        setTimeout(() => { btn.innerHTML = original; }, 1500);
    };
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(done).catch(() => {
            window.prompt('Copy the license key:', text);
        });
    } else {
        window.prompt('Copy the license key:', text);
    }
}
</script>

<!-- Modules Modal -->
<div id="modulesModal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 9999; align-items: center; justify-content: center;">
    <div style="background: white; border-radius: 8px; width: 90%; max-width: 760px; max-height: 90vh; overflow-y: auto; box-shadow: 0 4px 20px rgba(0,0,0,0.3);">
        <div style="padding: 24px; border-bottom: 1px solid #e0e0e0; display: flex; justify-content: space-between; align-items: center;">
            <h3 style="margin: 0; font-size: 20px; font-weight: 500; color: #202124;">
                Modules &mdash; <span id="modulesSchoolName"></span>
            </h3>
            <button onclick="closeModulesModal()" style="background: none; border: none; cursor: pointer; padding: 8px;">
                <span class="mi mi-close" style="color: #5f6368;"></span>
            </button>
        </div>
        <form method="POST" id="modulesForm">
            <input type="hidden" name="action" value="save_modules">
            <input type="hidden" name="school_id" id="modulesSchoolId" value="">
            <div style="padding: 24px;">
                <p style="color: #5f6368; font-size: 14px; margin-top: 0;">
                    Tick the modules this school has purchased. Its licence key is re-issued and the
                    change is pushed to the school database straight away.
                </p>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 10px;">
                    <?php foreach (sa_optional_modules() as $mk => $mlabel): ?>
                    <label style="display: flex; align-items: flex-start; gap: 8px; font-size: 13px; color: #3c4043; background: #fafafa; border: 1px solid #e0e0e0; border-radius: 4px; padding: 10px;">
                        <input type="checkbox" class="module-check" name="modules[]" value="<?php echo htmlspecialchars($mk); ?>">
                        <span><?php echo htmlspecialchars($mlabel); ?></span>
                    </label>
                    <?php endforeach; ?>
                </div>
                <p style="color: #5f6368; font-size: 12px; margin-bottom: 0;">
                    Administration, Settings and System are always available and cannot be switched off.
                </p>
            </div>
            <div style="padding: 16px 24px; border-top: 1px solid #e0e0e0; display: flex; justify-content: flex-end; gap: 12px;">
                <button type="button" class="btn" style="background: #f5f5f5; color: #5f6368;" onclick="closeModulesModal()">Cancel</button>
                <button type="submit" class="btn btn-primary">
                    <span class="mi mi-check" style="font-size: 16px;"></span> Save Modules
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function openModules(schoolId, schoolName, modulesCsv) {
    document.getElementById('modulesSchoolId').value = schoolId;
    document.getElementById('modulesSchoolName').textContent = schoolName;
    var enabled = (modulesCsv || '').split(',').map(function (s) { return s.trim(); }).filter(Boolean);
    document.querySelectorAll('#modulesForm .module-check').forEach(function (cb) {
        cb.checked = enabled.indexOf(cb.value) !== -1;
    });
    document.getElementById('modulesModal').style.display = 'flex';
}

function closeModulesModal() {
    document.getElementById('modulesModal').style.display = 'none';
}

document.getElementById('modulesModal').addEventListener('click', function (e) {
    if (e.target === this) { closeModulesModal(); }
});
</script>

<?php include 'includes/footer.php'; ?>
