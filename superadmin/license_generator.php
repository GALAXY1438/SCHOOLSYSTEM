<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'config/license.php';
require_once 'config/modules.php';

requireSuperAdminLogin();

$db = (new SuperAdminDatabase())->connect();

// Existing school names — offered as a quick pick for the school-name field.
$school_names = [];
try {
    $school_names = $db->query("SELECT school_name FROM schools ORDER BY school_name")->fetchAll(PDO::FETCH_COLUMN);
} catch (Throwable $e) {
    $school_names = [];
}

$message = '';
$message_type = '';
$generated = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'generate_license') {
    try {
        $school_name = trim($_POST['license_school_name'] ?? '');
        $months = (int)($_POST['license_months'] ?? 12);

        if ($school_name === '') {
            throw new Exception('Please enter the school name the license is bound to.');
        }
        if ($months < 1 || $months > 120) {
            $months = 12;
        }

        // Modules to bake into the key (defaults to every module).
        $modules = array_key_exists('gen_modules', $_POST)
            ? sa_parse_modules($_POST['gen_modules'])
            : array_keys(sa_optional_modules());
        $modules = array_values(array_unique(array_merge($modules, sa_always_modules())));

        $license = generateLicenseKey($school_name, null, $months, $modules);

        $generated = [
            'school_name' => $school_name,
            'key'         => $license['key'],
            'expiry'      => $license['expiry'],
            'modules'     => $modules,
        ];

        logSuperAdminActivity($db, 'license_generated', "Generated a license key for {$school_name} ({$months} months)");
    } catch (Exception $e) {
        $message = 'Error: ' . $e->getMessage();
        $message_type = 'error';
    }
}

$page_title = "License Key Generator";
include 'includes/header.php';
?>

<style>
.page-wrap { padding: 0; }

.page-head { margin-bottom: 24px; }
.page-head h1 { font-size: 22px; margin: 0 0 4px; }
.page-head p { color: var(--mono-muted); font-size: 13px; margin: 0; max-width: 760px; }

.gen-card { padding: 22px; margin-bottom: 24px; }
.gen-card h2 { font-size: 16px; margin: 0 0 4px; }
.gen-card .card-sub { color: var(--mono-muted); font-size: 12.5px; margin: 0 0 18px; }

.form-row { display: flex; gap: 16px; flex-wrap: wrap; margin-bottom: 18px; }
.form-group { display: flex; flex-direction: column; gap: 6px; }
.form-group.grow { flex: 1 1 320px; }
.form-group.months { flex: 0 0 170px; }
.form-group > label {
    font-size: 11px;
    font-weight: 600;
    letter-spacing: 0.4px;
    text-transform: uppercase;
    color: var(--mono-muted);
}
.form-control {
    width: 100%;
    height: 38px;
    padding: 0 12px;
    border: 1px solid var(--mono-border);
    border-radius: 8px;
    background: var(--mono-surface);
    color: var(--mono-text);
    font-size: 13.5px;
}
.form-control:focus {
    border-color: var(--mono-border-strong);
    box-shadow: 0 0 0 2px var(--mono-ring);
    outline: none;
}

.module-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(230px, 1fr)); gap: 8px; }
.module-item {
    display: flex;
    align-items: flex-start;
    gap: 9px;
    padding: 9px 11px;
    font-size: 12.5px;
    color: var(--mono-text);
    background: var(--mono-surface-2);
    border: 1px solid var(--mono-border);
    border-radius: 8px;
    cursor: pointer;
}
.module-item input { margin-top: 2px; }
.form-help { color: var(--mono-muted); font-size: 11.5px; }
.form-actions { margin-top: 20px; }

.result-card {
    padding: 20px;
    margin-bottom: 24px;
    border-left: 4px solid var(--mono-border-strong) !important;
}
.result-card h2 { font-size: 16px; margin: 0 0 4px; }
.result-card .card-sub { color: var(--mono-muted); font-size: 12.5px; margin: 0 0 14px; }
.key-display {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
    background: var(--mono-surface-2);
    border: 1px dashed var(--mono-border-strong);
    border-radius: 8px;
    padding: 12px 14px;
}
.key-display code {
    flex: 1 1 320px;
    font-family: 'Consolas', 'Courier New', monospace;
    font-size: 13px;
    letter-spacing: 1px;
    word-break: break-all;
    color: var(--mono-text);
}
.result-meta { margin-top: 12px; color: var(--mono-muted); font-size: 12px; line-height: 1.7; }
</style>

<div class="page-wrap">
    <div class="page-head">
        <h1>License Key Generator</h1>
        <p>
            Create a unique, signed license key bound to a school name. Paste it into that school's
            activation page — it validates offline and only works for the exact school name.
        </p>
    </div>

    <?php if ($message): ?>
        <div class="alert alert-<?php echo $message_type; ?>">
            <span class="mi <?php echo $message_type === 'success' ? 'mi-check_circle' : 'mi-error'; ?>"></span>
            <?php echo $message; ?>
        </div>
    <?php endif; ?>

    <?php if ($generated): ?>
    <div class="schools-card result-card">
        <h2>License key generated</h2>
        <p class="card-sub">For <strong><?php echo htmlspecialchars($generated['school_name']); ?></strong> — valid until
            <?php echo htmlspecialchars(date('M d, Y', strtotime($generated['expiry']))); ?>.</p>

        <div class="key-display">
            <code id="generatedKey"><?php echo htmlspecialchars($generated['key']); ?></code>
            <button type="button" class="btn btn-primary" onclick="copyGenerated(this)">
                <span class="mi mi-content_copy"></span> Copy key
            </button>
        </div>

        <div class="result-meta">
            <strong>Modules included:</strong> <?php echo htmlspecialchars(implode(', ', $generated['modules'])); ?><br>
            Enter this key on the school's activation page. It only validates for a school whose name matches exactly.
        </div>
    </div>
    <?php endif; ?>

    <div class="schools-card gen-card">
        <h2>Create a new license key</h2>
        <p class="card-sub">Choose the school and the modules it has purchased, then generate the key.</p>

        <form method="POST" action="">
            <input type="hidden" name="action" value="generate_license">

            <div class="form-row">
                <div class="form-group grow">
                    <label for="license_school_name">School name *</label>
                    <input type="text" id="license_school_name" name="license_school_name" class="form-control"
                           required list="schoolNames" autocomplete="off"
                           placeholder="e.g., Green Valley High School"
                           value="<?php echo htmlspecialchars($_POST['license_school_name'] ?? ''); ?>">
                    <datalist id="schoolNames">
                        <?php foreach ($school_names as $name): ?>
                        <option value="<?php echo htmlspecialchars($name); ?>"></option>
                        <?php endforeach; ?>
                    </datalist>
                    <div class="form-help">Must match the school's name exactly — the key is bound to it.</div>
                </div>

                <div class="form-group months">
                    <label for="license_months">Validity (months)</label>
                    <input type="number" id="license_months" name="license_months" class="form-control"
                           min="1" max="120" value="<?php echo htmlspecialchars($_POST['license_months'] ?? '12'); ?>">
                </div>
            </div>

            <div class="form-group">
                <label>Modules to include</label>
                <div class="module-grid">
                    <?php foreach (sa_optional_modules() as $mk => $mlabel): ?>
                    <label class="module-item">
                        <input type="checkbox" name="gen_modules[]" value="<?php echo htmlspecialchars($mk); ?>" checked>
                        <span><?php echo htmlspecialchars($mlabel); ?></span>
                    </label>
                    <?php endforeach; ?>
                </div>
                <div class="form-help">Administration, Settings and System are always included.</div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">
                    <span class="mi mi-vpn_key"></span>
                    Generate Key
                </button>
                <a href="schools.php" class="btn btn-outline">
                    <span class="mi mi-school"></span>
                    View Registered Schools
                </a>
            </div>
        </form>
    </div>
</div>

<script>
function copyGenerated(btn) {
    const el = document.getElementById('generatedKey');
    if (!el) return;
    const text = el.textContent.trim();
    const done = () => {
        const original = btn.innerHTML;
        btn.innerHTML = '<span class="mi mi-check"></span> Copied';
        setTimeout(() => { btn.innerHTML = original; }, 1500);
    };
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(done).catch(() => window.prompt('Copy the license key:', text));
    } else {
        window.prompt('Copy the license key:', text);
    }
}
</script>

<?php include 'includes/footer.php'; ?>
