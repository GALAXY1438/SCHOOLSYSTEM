<?php
/**
 * Modules — owner (SuperAdmin) console.
 *
 * Lets the owner decide, per institution, which modules that school may use.
 * A selection is stored on schools.enabled_modules, signed into the school's
 * licence key and pushed into the school's own database (system_settings),
 * where the school menu is gated by app_feature_enabled('admin', <key>).
 */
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

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    try {
        $action = (string) $_POST['action'];

        if ($action === 'save_school_modules' || $action === 'reset_school_modules') {
            $school_id = (int) ($_POST['school_id'] ?? 0);

            $stmt = $db->prepare("SELECT * FROM schools WHERE id = ?");
            $stmt->execute([$school_id]);
            $school = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$school) {
                throw new Exception('School not found.');
            }

            if ($action === 'reset_school_modules') {
                // Drop the manual override so the subscription plan decides again.
                $db->prepare("UPDATE schools SET enabled_modules = NULL WHERE id = ?")->execute([$school_id]);
                $modules = sa_school_modules(array_merge($school, ['enabled_modules' => '']));
                $note = 'now follows its ' . htmlspecialchars(strtoupper((string) ($school['subscription_plan'] ?? 'basic'))) . ' plan';
            } else {
                // Selected modules + the always-on ones, stored as a CSV override.
                $modules = array_values(array_unique(array_merge(
                    sa_parse_modules($_POST['modules'] ?? []),
                    sa_always_modules()
                )));
                $db->prepare("UPDATE schools SET enabled_modules = ? WHERE id = ?")
                   ->execute([implode(',', $modules), $school_id]);
                $note = 'has a custom module selection';
            }

            // Re-issue the key so the school receives this module set too.
            $license = generateLicenseKey($school['school_name'], null, 12, $modules);
            $db->prepare("UPDATE schools SET activation_key = ?, activation_expiry = ? WHERE id = ?")
               ->execute([$license['key'], $license['expiry'], $school_id]);

            // Push to the school's own database so the change is instant.
            $synced = sa_sync_modules_to_school((string) ($school['database_name'] ?? ''), $modules);

            $message = "<strong>" . htmlspecialchars($school['school_name']) . "</strong> " . $note . "."
                . "<br><br>Enabled modules: <strong>" . htmlspecialchars(implode(', ', $modules)) . "</strong>"
                . "<br><br>Licence key: <code style='font-family:monospace; font-size:15px; letter-spacing:1px; word-break:break-all;'>"
                . htmlspecialchars($license['key']) . "</code>"
                . "<br><small>Valid until " . htmlspecialchars($license['expiry']) . ". "
                . ($synced
                    ? "The school database was updated instantly — no re-activation needed."
                    : "The school database was not reachable; the change applies when the school activates with this key.")
                . "</small>";
            $message_type = 'success';

            logSuperAdminActivity($db, $action, 'Modules for ' . $school['school_name'] . ': ' . implode(', ', $modules), $school_id);
        }
    } catch (Exception $e) {
        $message = 'Error: ' . $e->getMessage();
        $message_type = 'error';
    }
}

$schools = $db->query("SELECT * FROM schools ORDER BY school_name ASC")->fetchAll(PDO::FETCH_ASSOC);

$optional_modules    = sa_optional_modules();
$always_modules      = sa_always_modules();
$module_descriptions = sa_module_descriptions();

$page_title = "Modules";
include 'includes/header.php';
?>

<style>
.m-page { padding: 24px; }
.m-header { margin-bottom: 28px; }
.m-header h1 { font-size: 28px; font-weight: 600; color: #202124; margin-bottom: 8px; }
.m-header p { color: #5f6368; font-size: 15px; max-width: 780px; }

.m-card {
    background: white;
    border-radius: 8px;
    padding: 24px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    margin-bottom: 28px;
}
.m-card > h2 { font-size: 20px; font-weight: 500; color: #202124; margin-bottom: 6px; }
.m-card > p.m-hint { color: #5f6368; font-size: 14px; margin-bottom: 20px; }

/* Module catalogue */
.m-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 12px; }
.m-tile {
    border: 1px solid #e0e0e0;
    border-radius: 6px;
    padding: 14px 16px;
    background: #fafafa;
}
.m-tile.locked { background: #f4f4f4; border-style: dashed; }
.m-tile-title { display: flex; align-items: center; gap: 8px; font-size: 14px; font-weight: 600; color: #202124; }
.m-tile-title .mi { font-size: 20px; color: #5f6368; }
.m-tile-desc { font-size: 12.5px; color: #5f6368; margin-top: 6px; line-height: 1.45; }
.m-tag {
    display: inline-block;
    margin-top: 8px;
    font-size: 10.5px;
    font-weight: 600;
    letter-spacing: 0.6px;
    text-transform: uppercase;
    padding: 3px 8px;
    border-radius: 10px;
    background: #e8f0fe;
    color: #1a73e8;
}
.m-tag.locked { background: #e0e0e0; color: #5f6368; }

/* School rows */
.m-toolbar { display: flex; gap: 12px; align-items: center; flex-wrap: wrap; margin-bottom: 16px; }
.m-toolbar input[type=search] {
    flex: 1;
    min-width: 240px;
    padding: 12px 14px;
    border: 1px solid #dadce0;
    border-radius: 4px;
    font-size: 14px;
    background: #fafafa;
}
.m-toolbar .m-count { font-size: 13px; color: #5f6368; }

.school-module-card { border: 1px solid #e0e0e0; border-radius: 8px; padding: 18px 20px; margin-bottom: 16px; }
.school-module-card:last-child { margin-bottom: 0; }
.smc-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap; }
.smc-name { font-size: 16px; font-weight: 600; color: #202124; }
.smc-name code { background: #f5f5f5; padding: 2px 6px; border-radius: 4px; font-size: 12px; font-weight: 500; color: #5f6368; }
.smc-meta { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-top: 8px; font-size: 12px; color: #5f6368; }
.smc-plan { text-transform: uppercase; font-weight: 600; color: #1a73e8; }
.smc-state { font-weight: 500; }
.smc-state.custom { color: #f57c00; }
.smc-total { font-size: 13px; font-weight: 600; color: #202124; white-space: nowrap; }

.mod-list { display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 8px; margin: 16px 0; }
.mod-item {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 13px;
    color: #3c4043;
    background: #fafafa;
    border: 1px solid #e0e0e0;
    border-radius: 4px;
    padding: 9px 11px;
    cursor: pointer;
}
.mod-item.locked { background: #f4f4f4; color: #80868b; cursor: default; }
.smc-foot { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; border-top: 1px solid #f0f0f0; padding-top: 14px; }
.smc-foot small { color: #5f6368; font-size: 12px; }
.smc-actions { display: flex; gap: 8px; flex-wrap: wrap; }

.btn {
    padding: 8px 16px;
    border: none;
    border-radius: 4px;
    font-size: 13px;
    font-weight: 500;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    text-decoration: none;
    transition: all 0.2s ease;
}
.btn:hover { opacity: 0.9; }
.btn-ghost { background: #f5f5f5; color: #5f6368; }
.btn-primary { background: #1976d2; color: white; }
.btn-success { background: #0f9d58; color: white; }
.btn-warning { background: #f57c00; color: white; }
.m-empty { text-align: center; padding: 40px; color: #5f6368; }
</style>

<div class="m-page">
    <div class="m-header">
        <h1>Modules</h1>
        <p>
            Decide which modules each institution is allowed to use. Tick the modules a school has
            purchased, save, and the choice is signed into that school's licence key and pushed into its
            database straight away — the school's menu shows only what it is entitled to.
        </p>
    </div>

    <?php if ($message): ?>
        <div class="alert alert-<?php echo htmlspecialchars($message_type); ?>" style="padding:16px 20px; border-radius:4px; margin-bottom:24px; display:flex; align-items:flex-start; gap:12px; background:<?php echo $message_type === 'success' ? '#e8f5e9' : '#ffebee'; ?>; color:<?php echo $message_type === 'success' ? '#2e7d32' : '#c62828'; ?>;">
            <span class="mi <?php echo $message_type === 'success' ? 'mi-check_circle' : 'mi-error'; ?>"></span>
            <div><?php echo $message; ?></div>
        </div>
    <?php endif; ?>

    <!-- Module catalogue -->
    <div class="m-card">
        <h2>Module catalogue</h2>
        <p class="m-hint">These are the modules the suite is built from. Each school sees only the modules it is entitled to.</p>

        <div class="m-grid">
            <?php foreach ($optional_modules as $key => $label): ?>
                <div class="m-tile">
                    <div class="m-tile-title">
                        <span class="mi mi-check_circle"></span>
                        <span><?php echo htmlspecialchars($label); ?></span>
                    </div>
                    <div class="m-tile-desc"><?php echo htmlspecialchars($module_descriptions[$key] ?? ''); ?></div>
                    <span class="m-tag">Optional</span>
                </div>
            <?php endforeach; ?>

            <?php foreach ($always_modules as $key): ?>
                <div class="m-tile locked">
                    <div class="m-tile-title">
                        <span class="mi mi-lock"></span>
                        <span><?php echo htmlspecialchars(sa_module_label($key)); ?></span>
                    </div>
                    <div class="m-tile-desc"><?php echo htmlspecialchars($module_descriptions[$key] ?? ''); ?></div>
                    <span class="m-tag locked">Always on</span>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Per-school entitlements -->
    <div class="m-card">
        <h2>School entitlements</h2>
        <p class="m-hint">
            Pick a school and tick the modules it has purchased. "Use plan default" removes the custom
            selection so the school falls back to its subscription plan.
        </p>

        <?php if (!$schools): ?>
            <div class="m-empty">
                <span class="mi mi-school" style="font-size:56px; opacity:0.3;"></span>
                <p style="font-size:17px; margin-top:14px;">No schools registered yet</p>
                <p>Register a school first, then come back to choose its modules.</p>
            </div>
        <?php else: ?>
            <div class="m-toolbar">
                <input type="search" id="schoolFilter" placeholder="Search a school by name, code or plan…"
                       oninput="filterSchools(this.value)">
                <span class="m-count"><span id="schoolVisible"><?php echo count($schools); ?></span> of <?php echo count($schools); ?> schools</span>
            </div>

            <?php foreach ($schools as $school): ?>
                <?php
                    $effective  = sa_school_modules($school);
                    $has_custom = sa_parse_modules($school['enabled_modules'] ?? '') !== [];
                    $enabled_n  = count(array_intersect($effective, array_keys($optional_modules)));
                    $plan       = strtoupper((string) ($school['subscription_plan'] ?? 'basic'));
                ?>
                <div class="school-module-card"
                     data-search="<?php echo htmlspecialchars(strtolower($school['school_name'] . ' ' . $school['school_code'] . ' ' . $plan)); ?>">

                    <form method="POST">
                        <input type="hidden" name="action" value="save_school_modules">
                        <input type="hidden" name="school_id" value="<?php echo (int) $school['id']; ?>">

                        <div class="smc-head">
                            <div>
                                <div class="smc-name">
                                    <?php echo htmlspecialchars($school['school_name']); ?>
                                    <code><?php echo htmlspecialchars($school['school_code']); ?></code>
                                </div>
                                <div class="smc-meta">
                                    <span>Plan: <span class="smc-plan"><?php echo htmlspecialchars($plan); ?></span></span>
                                    <span class="smc-state <?php echo $has_custom ? 'custom' : ''; ?>">
                                        <?php echo $has_custom ? 'Custom selection' : 'Plan default'; ?>
                                    </span>
                                    <span><?php echo $school['is_activated'] ? 'Activated' : 'Pending activation'; ?></span>
                                </div>
                            </div>
                            <div class="smc-total">
                                <?php echo $enabled_n; ?> / <?php echo count($optional_modules); ?> modules
                            </div>
                        </div>

                        <div class="mod-list">
                            <?php foreach ($optional_modules as $key => $label): ?>
                                <label class="mod-item" title="<?php echo htmlspecialchars($module_descriptions[$key] ?? ''); ?>">
                                    <input type="checkbox" name="modules[]" value="<?php echo htmlspecialchars($key); ?>"
                                        <?php echo in_array($key, $effective, true) ? 'checked' : ''; ?>>
                                    <span><?php echo htmlspecialchars($label); ?></span>
                                </label>
                            <?php endforeach; ?>

                            <?php foreach ($always_modules as $key): ?>
                                <label class="mod-item locked" title="Always available — cannot be switched off">
                                    <input type="checkbox" checked disabled>
                                    <span><?php echo htmlspecialchars(sa_module_label($key)); ?></span>
                                    <span class="mi mi-lock" style="font-size:16px; margin-left:auto;"></span>
                                </label>
                            <?php endforeach; ?>
                        </div>

                        <div class="smc-foot">
                            <small>Administration, Settings and System are always included, so a school can never be locked out.</small>
                            <div class="smc-actions">
                                <button type="submit" form="reset-form-<?php echo (int) $school['id']; ?>" class="btn m-btn btn-warning"
                                        onclick="return confirm('Remove the custom selection and use the <?php echo htmlspecialchars($plan); ?> plan default?')">
                                    <span class="mi mi-refresh" style="font-size:16px;"></span>
                                    Use plan default
                                </button>
                                <button type="submit" class="btn m-btn btn-primary">
                                    <span class="mi mi-save" style="font-size:16px;"></span>
                                    Save modules
                                </button>
                            </div>
                        </div>
                    </form>

                    <form id="reset-form-<?php echo (int) $school['id']; ?>" method="POST" style="display:none;">
                        <input type="hidden" name="action" value="reset_school_modules">
                        <input type="hidden" name="school_id" value="<?php echo (int) $school['id']; ?>">
                    </form>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<script>
function filterSchools(term) {
    term = (term || '').toLowerCase().trim();
    var shown = 0;
    document.querySelectorAll('.school-module-card').forEach(function (card) {
        var match = term === '' || (card.dataset.search || '').indexOf(term) !== -1;
        card.style.display = match ? '' : 'none';
        if (match) shown++;
    });
    document.getElementById('schoolVisible').textContent = shown;
}
</script>

<?php include 'includes/footer.php'; ?>
