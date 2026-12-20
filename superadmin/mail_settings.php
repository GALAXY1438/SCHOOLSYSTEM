<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'config/mailer.php';

requireSuperAdminLogin();

$db = (new SuperAdminDatabase())->connect();
if (!$db) {
    exit('Database connection failed.');
}

$message = '';
$message_type = '';

// Make sure the settings table exists before reading/writing.
try {
    $db->exec("CREATE TABLE IF NOT EXISTS system_settings (
        id SERIAL PRIMARY KEY,
        setting_key VARCHAR(100) UNIQUE NOT NULL,
        setting_value TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
} catch (Exception $e) {}

$upsert_setting = $db->prepare(
    "INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?)
     ON CONFLICT (setting_key) DO UPDATE
     SET setting_value = EXCLUDED.setting_value, updated_at = CURRENT_TIMESTAMP"
);

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'save_mail_settings') {
        try {
            $smtp_host       = trim($_POST['smtp_host'] ?? '');
            $smtp_port       = (int)($_POST['smtp_port'] ?? 587);
            $smtp_encryption = strtolower(trim($_POST['smtp_encryption'] ?? 'tls'));
            $smtp_username   = trim($_POST['smtp_username'] ?? '');
            $smtp_password   = (string)($_POST['smtp_password'] ?? '');
            $from_email      = trim($_POST['from_email'] ?? '');
            $from_name       = trim($_POST['from_name'] ?? '');

            if ($smtp_host === '') {
                throw new Exception('SMTP host is required.');
            }
            if ($smtp_port <= 0 || $smtp_port > 65535) {
                throw new Exception('Enter a valid SMTP port (1–65535).');
            }
            if (!in_array($smtp_encryption, ['tls', 'ssl', 'none'], true)) {
                $smtp_encryption = 'tls';
            }
            if ($from_email === '' || !filter_var($from_email, FILTER_VALIDATE_EMAIL)) {
                throw new Exception('Enter a valid From email address.');
            }

            $settings = [
                'mail_smtp_host'       => $smtp_host,
                'mail_smtp_port'       => (string)$smtp_port,
                'mail_smtp_encryption' => $smtp_encryption,
                'mail_smtp_username'   => $smtp_username,
                'mail_smtp_password'   => $smtp_password,
                'mail_from_email'      => $from_email,
                'mail_from_name'       => $from_name,
            ];
            foreach ($settings as $k => $v) { $upsert_setting->execute([$k, $v]); }

            logSuperAdminActivity($db, 'mail_settings_update', 'Updated SMTP mail settings');
            $message = 'Mail settings saved successfully.';
            $message_type = 'success';
        } catch (Exception $e) {
            $message = 'Error saving mail settings: ' . $e->getMessage();
            $message_type = 'error';
        }
    }
}

$mail = sa_mail_config($db);
$is_configured = ($mail['host'] !== '' && $mail['from_email'] !== '');
$password_saved = $mail['password'] !== '';

$page_title = "Mail Settings";
include 'includes/header.php';
?>

<style>
    .page-wrap { width: 100%; }

    .page-head { margin-bottom: 16px; }
    .page-head h1 { font-size: 19px; font-weight: 600; margin: 0 0 3px; }
    .page-head p { margin: 0; font-size: 12.5px; color: var(--mono-muted); }

    .api-card {
        background: var(--mono-surface);
        border: 1px solid var(--mono-border);
        border-radius: 10px;
        padding: 20px;
        box-shadow: var(--mono-shadow);
    }

    .sa-grid { display: grid; grid-template-columns: minmax(0, 1.7fr) minmax(0, 1fr); gap: 16px; align-items: start; }
    @media (max-width: 900px) { .sa-grid { grid-template-columns: 1fr; } }

    .api-header { display: flex; align-items: center; gap: 12px; padding-bottom: 12px; margin-bottom: 14px; border-bottom: 1px solid var(--mono-border); }
    .api-header .status-badge { margin-left: auto; }
    .api-icon {
        width: 38px; height: 38px; border-radius: 9px; flex-shrink: 0;
        background: var(--mono-solid); color: var(--mono-on-solid);
        display: flex; align-items: center; justify-content: center;
    }
    .api-icon .mi { font-size: 19px; }
    .api-title h2 { font-size: 14px; font-weight: 600; margin: 0 0 1px; }
    .api-title p { margin: 0; font-size: 11.5px; color: var(--mono-muted); }

    .form-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
    .form-grid.three { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    @media (max-width: 640px) { .form-grid, .form-grid.three { grid-template-columns: 1fr; } }
    .form-group { margin-bottom: 12px; }
    .form-group label { display: block; font-size: 10.5px; font-weight: 600; letter-spacing: .5px; text-transform: uppercase; color: var(--mono-muted); margin-bottom: 4px; }
    .form-control {
        width: 100%; height: 32px; padding: 0 10px; font-size: 12.5px; font-family: inherit; box-sizing: border-box;
        border: 1px solid var(--mono-border); border-radius: 7px;
        background: var(--mono-surface); color: var(--mono-text);
    }
    .form-control:focus { border-color: var(--mono-border-strong); box-shadow: 0 0 0 2px var(--mono-ring); outline: none; }
    select.form-control { cursor: pointer; }
    .form-help { font-size: 11px; color: var(--mono-muted); margin-top: 4px; }
    .form-actions { display: flex; align-items: center; gap: 8px; margin-top: 4px; flex-wrap: wrap; }
    .key-wrap { position: relative; }
    .key-wrap .form-control { padding-right: 36px; }
    .key-toggle {
        position: absolute; right: 4px; top: 50%; transform: translateY(-50%);
        width: 26px; height: 26px; border: 0; border-radius: 6px; cursor: pointer;
        background: transparent; color: var(--mono-muted);
        display: flex; align-items: center; justify-content: center;
    }
    .key-toggle:hover { background: var(--mono-hover); color: var(--mono-text); }

    .kv { display: flex; flex-direction: column; gap: 2px; padding: 9px 0; border-bottom: 1px solid var(--mono-border); }
    .kv:last-child { border-bottom: 0; }
    .kv .k { font-size: 10.5px; font-weight: 600; letter-spacing: .5px; text-transform: uppercase; color: var(--mono-muted); }
    .kv .v { font-size: 12.5px; color: var(--mono-text); word-break: break-all; }
    .kv .v code {
        display: inline-block; background: var(--mono-surface-2); border: 1px solid var(--mono-border);
        border-radius: 5px; padding: 1px 7px; font-size: 12px;
    }

    .use-list { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 7px; }
    .use-list li { display: flex; align-items: flex-start; gap: 8px; font-size: 12.5px; color: var(--mono-text-2); }
    .use-list li .mi { font-size: 15px; color: var(--mono-text); flex-shrink: 0; margin-top: 1px; }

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

    .alert {
        display: flex; align-items: center; gap: 8px;
        padding: 11px 14px; border-radius: 8px; font-size: 12.5px;
        border: 1px solid var(--mono-border); background: var(--mono-surface); color: var(--mono-text);
        margin-bottom: 20px;
    }
    .alert .mi { font-size: 16px; flex-shrink: 0; }
    .alert.error { border-style: dashed; border-color: var(--mono-border-strong); }

    .btn.btn-outline {
        background: transparent !important;
        color: var(--mono-text) !important;
        border: 1px solid var(--mono-border-strong) !important;
    }
    .btn.btn-outline:hover { background: var(--mono-hover) !important; }

    /* Test email modal */
    .modal-backdrop {
        display: none; position: fixed; inset: 0; z-index: 1000;
        background: rgba(0, 0, 0, .45);
        align-items: center; justify-content: center; padding: 24px;
    }
    .modal-backdrop.open { display: flex; }
    .modal-card {
        width: 100%; max-width: 480px;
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
    .modal-foot {
        display: flex; align-items: center; justify-content: flex-end; gap: 8px;
        padding: 13px 18px; border-top: 1px solid var(--mono-border); background: var(--mono-surface-2);
    }
    .test-result {
        margin-top: 12px; padding: 10px 12px; border-radius: 8px;
        font-size: 12px; line-height: 1.5; word-break: break-word;
        background: var(--mono-surface-2); color: var(--mono-text-2);
        border: 1px solid var(--mono-border);
        border-left: 3px solid var(--mono-border-strong);
    }
    .test-result.error { border-left-style: dashed; }
</style>

<div class="page-wrap">

    <div class="page-head">
        <h1>Mail Settings</h1>
        <p>Configure the SMTP server used for outgoing email</p>
    </div>

    <?php if ($message): ?>
        <div class="alert <?php echo $message_type === 'error' ? 'error' : ''; ?>">
            <span class="mi <?php echo $message_type === 'success' ? 'mi-check_circle' : 'mi-error'; ?>"></span>
            <span><?php echo htmlspecialchars($message); ?></span>
        </div>
    <?php endif; ?>

    <div class="sa-grid">

        <!-- SMTP form -->
        <div class="api-card">
            <div class="api-header">
                <div class="api-icon"><span class="mi mi-mail"></span></div>
                <div class="api-title">
                    <h2>SMTP Configuration</h2>
                    <p>Credentials used for all outgoing email</p>
                </div>
                <?php if ($is_configured): ?>
                    <span class="status-badge status-active"><span class="mi mi-check_circle"></span> Configured</span>
                <?php else: ?>
                    <span class="status-badge status-inactive"><span class="mi mi-warning"></span> Not configured</span>
                <?php endif; ?>
            </div>

            <form method="POST" action="">
                <input type="hidden" name="action" value="save_mail_settings">

                <div class="form-grid three">
                    <div class="form-group" style="grid-column: span 2;">
                        <label for="smtp_host">SMTP Host *</label>
                        <input type="text" id="smtp_host" name="smtp_host" class="form-control"
                               value="<?php echo htmlspecialchars($mail['host']); ?>"
                               placeholder="e.g. smtp.gmail.com" required>
                        <div class="form-help">Your mail server hostname</div>
                    </div>
                    <div class="form-group">
                        <label for="smtp_port">Port *</label>
                        <input type="number" id="smtp_port" name="smtp_port" class="form-control"
                               value="<?php echo (int)$mail['port']; ?>" min="1" max="65535" required>
                        <div class="form-help">587 / 465 / 25</div>
                    </div>
                </div>

                <div class="form-group">
                    <label for="smtp_encryption">Encryption</label>
                    <select id="smtp_encryption" name="smtp_encryption" class="form-control">
                        <option value="tls"  <?php echo $mail['encryption'] === 'tls' ? 'selected' : ''; ?>>TLS / STARTTLS (port 587)</option>
                        <option value="ssl"  <?php echo $mail['encryption'] === 'ssl' ? 'selected' : ''; ?>>SSL (port 465)</option>
                        <option value="none" <?php echo $mail['encryption'] === 'none' ? 'selected' : ''; ?>>None (not recommended)</option>
                    </select>
                    <div class="form-help">Encryption method used to secure the connection</div>
                </div>

                <div class="form-grid">
                    <div class="form-group">
                        <label for="smtp_username">SMTP Username</label>
                        <input type="text" id="smtp_username" name="smtp_username" class="form-control"
                               value="<?php echo htmlspecialchars($mail['username']); ?>"
                               placeholder="e.g. you@yourdomain.com" autocomplete="off">
                        <div class="form-help">Leave blank if the server needs no authentication</div>
                    </div>
                    <div class="form-group">
                        <label for="smtp_password">SMTP Password</label>
                        <div class="key-wrap">
                            <input type="password" id="smtp_password" name="smtp_password" class="form-control"
                                   value="<?php echo htmlspecialchars($mail['password']); ?>"
                                   placeholder="<?php echo $password_saved ? 'Leave blank to keep current password' : 'Enter SMTP password'; ?>"
                                   autocomplete="new-password">
                            <button type="button" class="key-toggle" onclick="toggleMailPassword()" aria-label="Show or hide password">
                                <span class="mi mi-visibility" id="smtp_password_icon"></span>
                            </button>
                        </div>
                        <div class="form-help">Stored with the rest of your system settings</div>
                    </div>
                </div>

                <div class="form-grid">
                    <div class="form-group">
                        <label for="from_email">From Email *</label>
                        <input type="email" id="from_email" name="from_email" class="form-control"
                               value="<?php echo htmlspecialchars($mail['from_email']); ?>"
                               placeholder="no-reply@yourdomain.com" required>
                        <div class="form-help">Address emails are sent from</div>
                    </div>
                    <div class="form-group">
                        <label for="from_name">From Name</label>
                        <input type="text" id="from_name" name="from_name" class="form-control"
                               value="<?php echo htmlspecialchars($mail['from_name']); ?>"
                               placeholder="School Management System">
                        <div class="form-help">Display name shown to recipients</div>
                    </div>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">
                        <span class="mi mi-save"></span> Save Configuration
                    </button>
                    <?php if ($is_configured): ?>
                        <button type="button" class="btn btn-outline" onclick="openTestEmail()">
                            <span class="mi mi-send"></span> Send Test Email
                        </button>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <!-- Side panels -->
        <div>
            <div class="api-card" style="margin-bottom: 20px;">
                <h3 style="font-size: 13px; font-weight: 600; margin: 0 0 4px;">Current Configuration</h3>

                <div class="kv">
                    <span class="k">SMTP Host</span>
                    <span class="v"><code><?php echo htmlspecialchars($mail['host'] ?: 'Not configured'); ?></code></span>
                </div>
                <div class="kv">
                    <span class="k">Port / Encryption</span>
                    <span class="v"><code><?php echo (int)$mail['port'] . ' / ' . htmlspecialchars(strtoupper($mail['encryption'])); ?></code></span>
                </div>
                <div class="kv">
                    <span class="k">Username</span>
                    <span class="v"><code><?php echo htmlspecialchars($mail['username'] ?: '—'); ?></code></span>
                </div>
                <div class="kv">
                    <span class="k">From</span>
                    <span class="v"><?php echo htmlspecialchars(trim(($mail['from_name'] !== '' ? $mail['from_name'] . ' ' : '') . '<' . $mail['from_email'] . '>', ' ')); ?></span>
                </div>
                <div class="kv">
                    <span class="k">Status</span>
                    <span class="v">
                        <?php if ($is_configured): ?>
                            <span class="status-badge status-active"><span class="mi mi-check_circle"></span> Configured</span>
                        <?php else: ?>
                            <span class="status-badge status-inactive"><span class="mi mi-warning"></span> Not configured</span>
                        <?php endif; ?>
                    </span>
                </div>
            </div>

            <div class="api-card">
                <h3 style="font-size: 13px; font-weight: 600; margin: 0 0 10px;">Common providers</h3>
                <ul class="use-list">
                    <li><span class="mi mi-check_circle"></span><span>Gmail — smtp.gmail.com (587 TLS)</span></li>
                    <li><span class="mi mi-check_circle"></span><span>Outlook — smtp.office365.com (587 TLS)</span></li>
                    <li><span class="mi mi-check_circle"></span><span>SendGrid — smtp.sendgrid.net (587 TLS)</span></li>
                    <li><span class="mi mi-check_circle"></span><span>Mailgun — smtp.mailgun.org (587 TLS)</span></li>
                    <li><span class="mi mi-check_circle"></span><span>Your hosting provider's SMTP server</span></li>
                </ul>
            </div>
        </div>
    </div>
</div>

<!-- Send test email modal -->
<div class="modal-backdrop" id="testEmailModal">
    <div class="modal-card" role="dialog" aria-modal="true" aria-labelledby="testEmailTitle">
        <div class="modal-head">
            <h3 id="testEmailTitle">Send a test email</h3>
            <button type="button" class="modal-close" onclick="closeTestEmail()" aria-label="Close">
                <span class="mi mi-close"></span>
            </button>
        </div>
        <div class="modal-body">
            <div class="form-group" style="margin-bottom: 0;">
                <label for="test_email">Recipient email *</label>
                <input type="email" id="test_email" class="form-control" placeholder="you@yourdomain.com" autocomplete="off">
                <div class="form-help">A test message is sent using the saved SMTP settings</div>
            </div>
            <div class="test-result" id="test_email_result" hidden></div>
        </div>
        <div class="modal-foot">
            <button type="button" class="btn btn-outline" onclick="closeTestEmail()">Cancel</button>
            <button type="button" class="btn btn-primary" id="test_email_send" onclick="sendTestEmail()">
                <span class="mi mi-send"></span> <span id="test_email_send_label">Send</span>
            </button>
        </div>
    </div>
</div>

<script>
function toggleMailPassword() {
    var input = document.getElementById('smtp_password');
    var icon  = document.getElementById('smtp_password_icon');
    if (input.type === 'password') {
        input.type = 'text';
        icon.className = 'mi mi-visibility_off';
    } else {
        input.type = 'password';
        icon.className = 'mi mi-visibility';
    }
}

(function () {
    var modal  = document.getElementById('testEmailModal');
    var input  = document.getElementById('test_email');
    var result = document.getElementById('test_email_result');
    var btn    = document.getElementById('test_email_send');
    var label  = document.getElementById('test_email_send_label');
    var defaultTo = <?php echo json_encode($mail['from_email']); ?>;

    function setResult(kind, text) {
        result.hidden = false;
        result.className = 'test-result ' + kind;
        result.textContent = text;
    }

    window.openTestEmail = function () {
        result.hidden = true;
        if (!input.value && defaultTo) { input.value = defaultTo; }
        modal.classList.add('open');
        setTimeout(function () { input.focus(); }, 30);
    };

    window.closeTestEmail = function () { modal.classList.remove('open'); };

    modal.addEventListener('click', function (e) { if (e.target === modal) { window.closeTestEmail(); } });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && modal.classList.contains('open')) { window.closeTestEmail(); }
    });

    window.sendTestEmail = function () {
        var to = input.value.trim();
        if (!to) {
            setResult('error', 'Enter a recipient email address first.');
            input.focus();
            return;
        }

        btn.disabled = true;
        label.textContent = 'Sending…';
        result.hidden = true;

        var body = new FormData();
        body.append('to', to);

        fetch('api/send_test_email.php', { method: 'POST', body: body, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (d.success) {
                    setResult('success', d.message || 'Test email sent successfully.');
                } else {
                    setResult('error', d.message || 'The test email could not be sent.');
                }
            })
            .catch(function () {
                setResult('error', 'Network error — could not reach the server.');
            })
            .finally(function () {
                btn.disabled = false;
                label.textContent = 'Send';
            });
    };
})();
</script>

<?php include 'includes/footer.php'; ?>
