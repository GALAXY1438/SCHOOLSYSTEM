<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'config/license.php';

requireSuperAdminLogin();

$db = (new SuperAdminDatabase())->connect();

$message = '';
$message_type = '';
$issued_key = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'register_school') {
        try {
            $school_name   = trim($_POST['school_name'] ?? '');
            $school_code   = trim($_POST['school_code'] ?? '');
            $database_name = trim($_POST['database_name'] ?? '');
            $contact_person = trim($_POST['contact_person'] ?? '');
            $email         = trim($_POST['email'] ?? '');
            $phone         = trim($_POST['phone'] ?? '');
            $address       = trim($_POST['address'] ?? '');

            // Required fields
            if ($school_name === '' || $school_code === '' || $database_name === '') {
                throw new Exception('School name, school code and database name are required.');
            }
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new Exception('Please enter a valid contact email address.');
            }

            // Guard against duplicates (school code / database name)
            $chk = $db->prepare("SELECT school_code, database_name FROM schools WHERE lower(school_code) = lower(?) OR lower(database_name) = lower(?) LIMIT 1");
            $chk->execute([$school_code, $database_name]);
            if ($dup = $chk->fetch(PDO::FETCH_ASSOC)) {
                if (strcasecmp((string)$dup['school_code'], $school_code) === 0) {
                    throw new Exception("School code \"{$school_code}\" is already in use.");
                }
                throw new Exception("Database \"{$database_name}\" is already linked to another school.");
            }

            // Generate a signed, school-bound license key (offline validation).
            $license = generateLicenseKey($school_name, null, 12);
            $activation_key = $license['key'];
            $activation_expiry = $license['expiry'];

            // Insert school
            $stmt = $db->prepare("
                INSERT INTO schools
                (school_name, school_code, database_name, contact_person, email, phone, address,
                 activation_key, activation_expiry, is_active, is_activated, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, 0, NOW())
            ");
            $stmt->execute([
                $school_name, $school_code, $database_name, $contact_person, $email, $phone, $address,
                $activation_key, $activation_expiry
            ]);

            $issued_key = $activation_key;
            $message = "School registered successfully. Share the activation key below with the school.";
            $message_type = 'success';

            logSuperAdminActivity($db, 'school_registered', "Registered school: {$school_name}");

            // Allocate the default SMS credit grant (System Settings → SMS Settings).
            $grant = (int)$db->query("SELECT setting_value FROM system_settings WHERE setting_key = 'default_sms_credits'")->fetchColumn();
            if ($grant > 0) {
                try {
                    $school_db = (new SchoolDatabase($database_name))->connect();
                    if ($school_db) {
                        $upd = $school_db->prepare("UPDATE school_settings SET school_sms_balance = ? WHERE id = 1");
                        $upd->execute([$grant]);
                        if ($upd->rowCount() === 0) {
                            $school_db->prepare("INSERT INTO school_settings (school_sms_balance) VALUES (?)")->execute([$grant]);
                        }
                        logSuperAdminActivity($db, 'sms_credits_allocated', "Allocated {$grant} default SMS credits to {$school_name}", null);
                        $message .= " {$grant} SMS credits allocated.";
                    }
                } catch (Throwable $e) {
                    // School database unreachable — registration still succeeds.
                }
            }
        } catch (Exception $e) {
            $message = 'Error registering school: ' . $e->getMessage();
            $message_type = 'error';
        }
    } elseif ($_POST['action'] === 'toggle_status') {
        try {
            $school_id = (int)($_POST['school_id'] ?? 0);
            $new_status = (int)($_POST['new_status'] ?? 0);

            if ($school_id <= 0) {
                throw new Exception('Invalid school selected.');
            }

            $stmt = $db->prepare("UPDATE schools SET is_active = ? WHERE id = ?");
            $stmt->execute([$new_status, $school_id]);

            $status_text = $new_status ? 'activated' : 'deactivated';
            $message = "School {$status_text} successfully.";
            $message_type = 'success';

            logSuperAdminActivity($db, 'school_status_changed', "School ID {$school_id} {$status_text}");
        } catch (Exception $e) {
            $message = 'Error updating status: ' . $e->getMessage();
            $message_type = 'error';
        }
    } elseif ($_POST['action'] === 'update_school') {
        try {
            $school_id = (int)($_POST['school_id'] ?? 0);
            $school_name = trim($_POST['school_name'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $phone = trim($_POST['phone'] ?? '');

            if ($school_id <= 0 || $school_name === '') {
                throw new Exception('School name is required.');
            }

            $stmt = $db->prepare("
                UPDATE schools
                SET school_name = ?, email = ?, phone = ?
                WHERE id = ?
            ");
            $stmt->execute([$school_name, $email, $phone, $school_id]);

            $message = "School updated successfully.";
            $message_type = 'success';

            logSuperAdminActivity($db, 'school_updated', "Updated school ID: {$school_id}");
        } catch (Exception $e) {
            $message = 'Error updating school: ' . $e->getMessage();
            $message_type = 'error';
        }
    }
}

// Get all schools
$stmt = $db->query("SELECT * FROM schools ORDER BY created_at DESC");
$schools = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get statistics
$total_schools = count($schools);
$active_schools = count(array_filter($schools, fn($s) => (int)$s['is_active'] === 1));
$inactive_schools = $total_schools - $active_schools;
$recent_schools = array_slice($schools, 0, 5);

$page_title = "Register School";
include 'includes/header.php';
?>

<style>
    .page-wrap { width: 100%; }

    .page-head { margin-bottom: 16px; }
    .page-head h1 { font-size: 19px; font-weight: 600; margin: 0 0 3px; }
    .page-head p { margin: 0; font-size: 12.5px; color: var(--mono-muted); }

    /* Card shell — matches the SMS API page so the two read as one system. */
    .api-card {
        background: var(--mono-surface);
        border: 1px solid var(--mono-border);
        border-radius: 10px;
        padding: 20px;
        box-shadow: var(--mono-shadow);
    }

    /* Hero summary */
    .hero-card { display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; }
    .hero-left { display: flex; align-items: center; gap: 14px; }
    .hero-tile {
        width: 48px; height: 48px; border-radius: 11px; flex-shrink: 0;
        background: var(--mono-solid); color: var(--mono-on-solid);
        display: flex; align-items: center; justify-content: center;
    }
    .hero-tile .mi { font-size: 24px; }
    .hero-label { font-size: 10.5px; font-weight: 600; letter-spacing: .6px; text-transform: uppercase; color: var(--mono-muted); }
    .hero-num { font-size: 28px; font-weight: 700; line-height: 1.15; color: var(--mono-text); }
    .hero-sub { font-size: 11.5px; color: var(--mono-muted); margin-top: 2px; }
    .hero-actions { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }

    /* Two-column body */
    .sa-grid { display: grid; grid-template-columns: minmax(0, 1.7fr) minmax(0, 1fr); gap: 16px; align-items: start; }
    @media (max-width: 900px) { .sa-grid { grid-template-columns: 1fr; } }

    /* Card header */
    .api-header { display: flex; align-items: center; gap: 12px; padding-bottom: 12px; margin-bottom: 14px; border-bottom: 1px solid var(--mono-border); }
    .api-icon {
        width: 38px; height: 38px; border-radius: 9px; flex-shrink: 0;
        background: var(--mono-solid); color: var(--mono-on-solid);
        display: flex; align-items: center; justify-content: center;
    }
    .api-icon .mi { font-size: 19px; }
    .api-title h2 { font-size: 14px; font-weight: 600; margin: 0 0 1px; }
    .api-title p { margin: 0; font-size: 11.5px; color: var(--mono-muted); }

    /* Form */
    .form-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
    @media (max-width: 640px) { .form-grid { grid-template-columns: 1fr; } }
    .form-group { margin-bottom: 12px; }
    .form-group label { display: block; font-size: 10.5px; font-weight: 600; letter-spacing: .5px; text-transform: uppercase; color: var(--mono-muted); margin-bottom: 4px; }
    .form-control {
        width: 100%; height: 32px; padding: 0 10px; font-size: 12.5px; font-family: inherit; box-sizing: border-box;
        border: 1px solid var(--mono-border); border-radius: 7px;
        background: var(--mono-surface); color: var(--mono-text);
    }
    .form-control:focus { border-color: var(--mono-border-strong); box-shadow: 0 0 0 2px var(--mono-ring); outline: none; }
    .form-help { font-size: 11px; color: var(--mono-muted); margin-top: 4px; }
    .form-actions { display: flex; gap: 8px; align-items: center; margin-top: 4px; flex-wrap: wrap; }

    /* Summary key/value rows */
    .kv { display: flex; flex-direction: column; gap: 2px; padding: 9px 0; border-bottom: 1px solid var(--mono-border); }
    .kv:last-child { border-bottom: 0; }
    .kv .k { font-size: 10.5px; font-weight: 600; letter-spacing: .5px; text-transform: uppercase; color: var(--mono-muted); }
    .kv .v { font-size: 12.5px; color: var(--mono-text); word-break: break-all; }
    .kv .v code {
        display: inline-block; background: var(--mono-surface-2); border: 1px solid var(--mono-border);
        border-radius: 5px; padding: 1px 7px; font-size: 12px;
    }

    /* Checklist / list */
    .use-list { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 7px; }
    .use-list li { display: flex; align-items: flex-start; gap: 8px; font-size: 12.5px; color: var(--mono-text-2); }
    .use-list li .mi { font-size: 15px; color: var(--mono-text); flex-shrink: 0; margin-top: 1px; }

    /* Status pills */
    .status-badge {
        display: inline-flex; align-items: center; gap: 5px; padding: 4px 10px;
        border-radius: 999px; font-size: 11px; font-weight: 600; white-space: nowrap;
        border: 1px solid var(--mono-border) !important;
        border-left-width: 1px !important;
    }
    .status-badge .mi { font-size: 14px; }
    .status-badge.status-active {
        background: var(--mono-solid) !important;
        color: var(--mono-on-solid) !important;
        border-color: var(--mono-border-strong) !important;
    }
    .status-badge.status-inactive {
        background: transparent !important;
        border-style: dashed !important;
        border-color: var(--mono-border-strong) !important;
    }

    /* Alerts */
    .alert {
        display: flex; align-items: flex-start; gap: 8px;
        padding: 11px 14px; border-radius: 8px; font-size: 12.5px;
    }
    .alert .mi { font-size: 16px; flex-shrink: 0; margin-top: 1px; }
    .alert code {
        display: inline-block; background: var(--mono-surface-2); border: 1px solid var(--mono-border);
        border-radius: 5px; padding: 1px 7px; font-size: 12px; word-break: break-all;
    }

    .btn.btn-outline {
        background: transparent !important;
        color: var(--mono-text) !important;
        border: 1px solid var(--mono-border-strong) !important;
    }
    .btn.btn-outline:hover { background: var(--mono-hover) !important; }

    /* Table */
    .table-scroll { overflow-x: auto; }
    table { width: 100%; border-collapse: collapse; }
    th {
        text-align: left; padding: 9px 10px; font-size: 10.5px; font-weight: 600;
        text-transform: uppercase; letter-spacing: .5px; color: var(--mono-muted);
        border-bottom: 1px solid var(--mono-border); white-space: nowrap;
    }
    td { padding: 10px; font-size: 12.5px; border-bottom: 1px solid var(--mono-border); vertical-align: middle; }
    .cell-muted { color: var(--mono-muted); font-size: 11.5px; }
    .code-chip {
        display: inline-block; font-family: 'Consolas', 'Courier New', monospace; font-size: 11.5px;
        background: var(--mono-surface-2); border: 1px solid var(--mono-border); border-radius: 6px;
        padding: 2px 7px; color: var(--mono-text);
    }
    .key-box {
        display: block; max-width: 240px; font-family: 'Consolas', 'Courier New', monospace; font-size: 10.5px;
        line-height: 1.5; background: var(--mono-surface-2); border: 1px solid var(--mono-border);
        border-radius: 6px; padding: 6px 8px; color: var(--mono-text); word-break: break-all;
    }

    /* Segmented actions */
    .actions-cell { white-space: nowrap; }
    .action-group {
        display: inline-flex; align-items: stretch;
        border: 1px solid var(--mono-border-strong); border-radius: 8px; overflow: hidden; background: var(--mono-surface);
    }
    .action-group form { display: flex; margin: 0; }
    .ag-btn {
        height: 30px; padding: 0 11px; border: 0; border-left: 1px solid var(--mono-border);
        background: transparent; color: var(--mono-text); font-size: 12px; font-weight: 500; line-height: 1;
        display: inline-flex; align-items: center; gap: 5px; cursor: pointer; font-family: inherit;
        transition: background-color .15s ease, color .15s ease;
    }
    .action-group > *:first-child .ag-btn { border-left: 0; }
    .ag-btn .mi { font-size: 15px; }
    .ag-btn:hover { background: var(--mono-hover); }
    .ag-btn.primary { background: var(--mono-solid); color: var(--mono-on-solid); }
    .ag-btn.primary:hover { background: var(--mono-text-2); color: var(--mono-surface); }

    /* Details modal */
    .modal-backdrop {
        display: none; position: fixed; inset: 0; z-index: 1000;
        background: rgba(0, 0, 0, .45);
        align-items: center; justify-content: center; padding: 24px;
    }
    .modal-backdrop.open { display: flex; }
    .modal-card {
        width: 100%; max-width: 560px; max-height: 90vh; overflow-y: auto;
        background: var(--mono-surface); border: 1px solid var(--mono-border);
        border-radius: 12px; box-shadow: 0 18px 48px rgba(0, 0, 0, .28);
    }
    .modal-head {
        display: flex; align-items: center; justify-content: space-between; gap: 12px;
        padding: 13px 18px; border-bottom: 1px solid var(--mono-border);
    }
    .modal-head h3 { margin: 0; font-size: 13.5px; font-weight: 600; color: var(--mono-text); }
    .modal-close {
        display: inline-flex; align-items: center; justify-content: center;
        width: 26px; height: 26px; padding: 0; font-family: inherit; cursor: pointer;
        background: none; border: 1px solid transparent; border-radius: 6px; color: var(--mono-muted);
    }
    .modal-close:hover { background: var(--mono-hover); color: var(--mono-text); border-color: var(--mono-border); }
    .modal-close .mi { font-size: 16px; }
    .modal-body { padding: 16px 18px; }
    .detail-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
    .detail-item.full { grid-column: 1 / -1; }
    .detail-label { font-size: 10.5px; font-weight: 600; text-transform: uppercase; letter-spacing: .5px; color: var(--mono-muted); }
    .detail-value { font-size: 12.5px; color: var(--mono-text); margin-top: 4px; word-break: break-word; }
</style>

<div class="page-wrap">

    <div class="page-head">
        <h1>Register School</h1>
        <p>Add a new school, provision its database and issue its activation key</p>
    </div>

    <?php if ($message): ?>
        <div class="alert alert-<?php echo $message_type === 'success' ? 'success' : 'error'; ?>" style="margin-bottom: 20px;">
            <span class="mi <?php echo $message_type === 'success' ? 'mi-check_circle' : 'mi-error'; ?>"></span>
            <div>
                <div><?php echo htmlspecialchars($message); ?></div>
                <?php if ($issued_key): ?>
                    <div style="margin-top: 6px;">Activation Key: <code><?php echo htmlspecialchars($issued_key); ?></code></div>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <!-- Overview -->
    <div class="api-card hero-card" style="margin-bottom: 20px;">
        <div class="hero-left">
            <div class="hero-tile"><span class="mi mi-school"></span></div>
            <div>
                <div class="hero-label">Schools Registered</div>
                <div class="hero-num"><?php echo number_format($total_schools); ?></div>
                <div class="hero-sub"><?php echo (int)$active_schools; ?> active &middot; <?php echo (int)$inactive_schools; ?> inactive</div>
            </div>
        </div>
        <div class="hero-actions">
            <?php if ($active_schools > 0): ?>
                <span class="status-badge status-active"><span class="mi mi-check_circle"></span> <?php echo (int)$active_schools; ?> Active</span>
            <?php else: ?>
                <span class="status-badge status-inactive"><span class="mi mi-warning"></span> No active schools</span>
            <?php endif; ?>
            <a class="btn" href="license_generator.php">
                <span class="mi mi-vpn_key"></span> License Key Generator
            </a>
        </div>
    </div>

    <div class="sa-grid">

        <!-- Register form -->
        <div class="api-card">
            <div class="api-header">
                <div class="api-icon"><span class="mi mi-add_circle"></span></div>
                <div class="api-title">
                    <h2>Register New School</h2>
                    <p>An activation key is issued automatically, valid for 12 months</p>
                </div>
            </div>

            <form method="POST" action="">
                <input type="hidden" name="action" value="register_school">

                <div class="form-grid">
                    <div class="form-group">
                        <label for="school_name">School Name *</label>
                        <input type="text" id="school_name" name="school_name" class="form-control"
                               placeholder="e.g., Green Valley High School" required>
                    </div>
                    <div class="form-group">
                        <label for="school_code">School Code *</label>
                        <input type="text" id="school_code" name="school_code" class="form-control"
                               placeholder="e.g., GVS001" required>
                        <div class="form-help">Unique short code for the school</div>
                    </div>
                </div>

                <div class="form-group">
                    <label for="database_name">Database Name *</label>
                    <input type="text" id="database_name" name="database_name" class="form-control"
                           placeholder="e.g., greenvalley_sms" required>
                    <div class="form-help">The PostgreSQL database for this school (must already exist)</div>
                </div>

                <div class="form-grid">
                    <div class="form-group">
                        <label for="contact_person">Contact Person *</label>
                        <input type="text" id="contact_person" name="contact_person" class="form-control"
                               placeholder="e.g., John Doe" required>
                    </div>
                    <div class="form-group">
                        <label for="email">Contact Email *</label>
                        <input type="email" id="email" name="email" class="form-control"
                               placeholder="admin@school.com" required>
                    </div>
                </div>

                <div class="form-grid">
                    <div class="form-group">
                        <label for="phone">Contact Phone *</label>
                        <input type="text" id="phone" name="phone" class="form-control"
                               placeholder="0712345678" required>
                    </div>
                    <div class="form-group">
                        <label for="address">Address</label>
                        <input type="text" id="address" name="address" class="form-control"
                               placeholder="School physical address">
                    </div>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">
                        <span class="mi mi-add_circle"></span> Register School
                    </button>
                </div>
            </form>
        </div>

        <!-- Side panels -->
        <div>
            <div class="api-card" style="margin-bottom: 20px;">
                <h3 style="font-size: 13px; font-weight: 600; margin: 0 0 10px;">Registration Checklist</h3>
                <ul class="use-list">
                    <li><span class="mi mi-check_circle"></span><span>The school's database must already exist on the server</span></li>
                    <li><span class="mi mi-check_circle"></span><span>School code and database name must be unique</span></li>
                    <li><span class="mi mi-check_circle"></span><span>An activation key is generated automatically (12 months)</span></li>
                    <li><span class="mi mi-check_circle"></span><span>The school activates on first login, then shows as Activated</span></li>
                </ul>
            </div>

            <div class="api-card">
                <h3 style="font-size: 13px; font-weight: 600; margin: 0 0 4px;">Recently Registered</h3>
                <?php if (count($recent_schools) > 0): ?>
                    <?php foreach ($recent_schools as $rs): ?>
                        <div class="kv">
                            <span class="k"><?php echo htmlspecialchars($rs['school_name']); ?></span>
                            <span class="v">
                                <code><?php echo htmlspecialchars($rs['school_code'] ?? 'N/A'); ?></code>
                                <span class="cell-muted">&middot; <?php echo date('M d, Y', strtotime($rs['created_at'])); ?></span>
                            </span>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="kv">
                        <span class="v cell-muted">No schools registered yet.</span>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Registered Schools -->
    <?php if (count($schools) > 0): ?>
    <div class="api-card" style="margin-top: 20px;">
        <h3 style="font-size: 13px; font-weight: 600; margin: 0 0 10px;">Registered Schools</h3>

        <div class="table-scroll">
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
                        <th>Registered</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($schools as $school): ?>
                    <tr>
                        <td><strong><?php echo (int)$school['id']; ?></strong></td>
                        <td><strong><?php echo htmlspecialchars($school['school_name']); ?></strong></td>
                        <td><span class="code-chip"><?php echo htmlspecialchars($school['school_code'] ?? 'N/A'); ?></span></td>
                        <td><span class="code-chip"><?php echo htmlspecialchars($school['database_name'] ?? 'N/A'); ?></span></td>
                        <td>
                            <div><?php echo htmlspecialchars($school['email'] ?? 'N/A'); ?></div>
                            <div class="cell-muted"><?php echo htmlspecialchars($school['phone'] ?? 'N/A'); ?></div>
                        </td>
                        <td>
                            <code class="key-box"><?php echo htmlspecialchars($school['activation_key'] ?? 'N/A'); ?></code>
                        </td>
                        <td>
                            <span class="status-badge <?php echo ($school['is_activated'] ?? 0) ? 'status-active' : 'status-inactive'; ?>">
                                <span class="mi <?php echo ($school['is_activated'] ?? 0) ? 'mi-check_circle' : 'mi-cancel'; ?>"></span>
                                <?php echo ($school['is_activated'] ?? 0) ? 'Activated' : 'Pending'; ?>
                            </span>
                        </td>
                        <td class="cell-muted">
                            <?php echo date('M d, Y', strtotime($school['created_at'])); ?>
                        </td>
                        <td class="actions-cell">
                            <div class="action-group">
                                <form method="POST">
                                    <input type="hidden" name="action" value="toggle_status">
                                    <input type="hidden" name="school_id" value="<?php echo (int)$school['id']; ?>">
                                    <input type="hidden" name="new_status" value="<?php echo $school['is_active'] ? 0 : 1; ?>">
                                    <button type="submit" class="ag-btn" title="<?php echo $school['is_active'] ? 'Deactivate this school' : 'Activate this school'; ?>">
                                        <span class="mi <?php echo $school['is_active'] ? 'mi-block' : 'mi-check_circle'; ?>"></span>
                                        <?php echo $school['is_active'] ? 'Deactivate' : 'Activate'; ?>
                                    </button>
                                </form>
                                <button type="button" class="ag-btn primary" title="View school details"
                                        onclick="viewDetails(<?php echo htmlspecialchars(json_encode($school), ENT_QUOTES); ?>)">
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
    </div>
    <?php endif; ?>
</div>

<!-- View Details Modal -->
<div id="detailsModal" class="modal-backdrop">
    <div class="modal-card" role="dialog" aria-modal="true" aria-labelledby="detailsTitle">
        <div class="modal-head">
            <h3 id="detailsTitle">School Details</h3>
            <button type="button" class="modal-close" onclick="closeDetailsModal()" aria-label="Close">
                <span class="mi mi-close"></span>
            </button>
        </div>
        <div id="detailsContent" class="modal-body">
            <!-- Populated by JavaScript -->
        </div>
    </div>
</div>

<script>
function esc(v) {
    if (v === null || v === undefined || v === '') { return 'N/A'; }
    return String(v).replace(/[&<>"']/g, function (c) {
        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
}

function viewDetails(school) {
    var activated = Number(school.is_activated) === 1;
    var created = school.created_at ? new Date(String(school.created_at).replace(' ', 'T')).toLocaleDateString() : 'N/A';

    var content = `
        <div class="detail-grid">
            <div class="detail-item full">
                <div class="detail-label">School Name</div>
                <div class="detail-value">${esc(school.school_name)}</div>
            </div>

            <div class="detail-item">
                <div class="detail-label">School Code</div>
                <div class="detail-value"><span class="code-chip">${esc(school.school_code)}</span></div>
            </div>

            <div class="detail-item">
                <div class="detail-label">Database Name</div>
                <div class="detail-value"><span class="code-chip">${esc(school.database_name)}</span></div>
            </div>

            <div class="detail-item full">
                <div class="detail-label">Activation Key</div>
                <div class="detail-value"><code class="key-box" style="max-width: none;">${esc(school.activation_key)}</code></div>
            </div>

            <div class="detail-item">
                <div class="detail-label">Contact Email</div>
                <div class="detail-value">${esc(school.email)}</div>
            </div>

            <div class="detail-item">
                <div class="detail-label">Contact Phone</div>
                <div class="detail-value">${esc(school.phone)}</div>
            </div>

            <div class="detail-item">
                <div class="detail-label">Activation Status</div>
                <div class="detail-value">
                    <span class="status-badge ${activated ? 'status-active' : 'status-inactive'}">
                        <span class="mi ${activated ? 'mi-check_circle' : 'mi-cancel'}"></span>
                        ${activated ? 'Activated' : 'Pending'}
                    </span>
                </div>
            </div>

            <div class="detail-item">
                <div class="detail-label">Registered</div>
                <div class="detail-value">${esc(created)}</div>
            </div>
        </div>
    `;

    document.getElementById('detailsContent').innerHTML = content;
    document.getElementById('detailsModal').classList.add('open');
}

function closeDetailsModal() {
    document.getElementById('detailsModal').classList.remove('open');
}

document.getElementById('detailsModal').addEventListener('click', function (e) {
    if (e.target === this) { closeDetailsModal(); }
});
document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') { closeDetailsModal(); }
});
</script>

<?php include 'includes/footer.php'; ?>
