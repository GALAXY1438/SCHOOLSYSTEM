<?php
require_once 'config/database.php';
require_once 'config/session.php';

requireSuperAdminLogin();

$db = (new SuperAdminDatabase())->connect();

// Ensure the settings table exists (self-healing, prevents fatal errors on a fresh DB)
try {
    $db->exec("CREATE TABLE IF NOT EXISTS sms_api_settings (
        id SERIAL PRIMARY KEY,
        provider_name VARCHAR(50) UNIQUE NOT NULL,
        api_key VARCHAR(255),
        sender_id VARCHAR(11),
        api_url VARCHAR(500),
        is_active SMALLINT DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
} catch (Exception $e) {}

// Canonical BlessedTexts endpoint (used for sending; the balance is read from the
// same provider base URL that the school app's BlessedTextsSMS client already uses).
$provider_key      = 'blessedtexts';
$default_api_url   = 'https://sms.blessedtexts.com/api/sms/v1';

$message = '';
$message_type = '';

// ── Handle form submission ────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_sms_api') {
    try {
        $provider  = strtolower(trim($_POST['provider'] ?? $provider_key));
        $api_key   = trim($_POST['api_key'] ?? '');
        $sender_id = trim($_POST['sender_id'] ?? '');
        $api_url   = trim($_POST['api_url'] ?? '');

        if ($api_key === '') {
            throw new Exception('The API key cannot be empty.');
        }
        if ($api_url === '') {
            $api_url = $default_api_url;
        }

        // Case-insensitive existence check so we never create a duplicate row.
        $stmt = $db->prepare("SELECT id FROM sms_api_settings WHERE lower(provider_name) = lower(?) LIMIT 1");
        $stmt->execute([$provider]);
        $exists = $stmt->fetch();

        if ($exists) {
            $stmt = $db->prepare("
                UPDATE sms_api_settings
                SET api_key = ?, sender_id = ?, api_url = ?, is_active = 1, updated_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$api_key, $sender_id, $api_url, $exists['id']]);
        } else {
            $stmt = $db->prepare("
                INSERT INTO sms_api_settings
                    (provider_name, api_key, sender_id, api_url, is_active, created_at, updated_at)
                VALUES (?, ?, ?, ?, 1, NOW(), NOW())
            ");
            $stmt->execute([$provider, $api_key, $sender_id, $api_url]);
        }

        $message = 'SMS API credentials saved successfully.';
        $message_type = 'success';

        logSuperAdminActivity($db, 'sms_api_update', "Updated {$provider} SMS API credentials");
    } catch (Exception $e) {
        $message = 'Error saving credentials: ' . $e->getMessage();
        $message_type = 'error';
    }
}

// ── Load the owner's SMS configuration (case-insensitive match) ────────────
$stmt = $db->prepare("SELECT * FROM sms_api_settings WHERE lower(provider_name) = lower(?) LIMIT 1");
$stmt->execute([$provider_key]);
$sms_config = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

$is_configured = $sms_config && trim((string)$sms_config['api_key']) !== '';

if (!$sms_config) {
    $sms_config = [
        'provider_name' => $provider_key,
        'api_key'       => '',
        'sender_id'     => '',
        'api_url'       => $default_api_url,
    ];
}

// ── Fetch the live balance using the OWNER's own API key ───────────────────
$sms_balance   = 0;
$balance_error = '';
$balance_ok    = false;

if ($is_configured) {
    try {
        require_once __DIR__ . '/../sms/includes/sms_helper.php';
        // Use the provider's canonical base URL; the helper reads
        // GET {base}/credit-balance with the supplied api_key.
        $sms = new BlessedTextsSMS($sms_config['api_key'], $sms_config['sender_id'] ?? '');
        $balance_result = $sms->getBalance();

        if (!empty($balance_result['success'])) {
            $sms_balance = (int)$balance_result['balance'];
            $balance_ok  = true;
        } else {
            $balance_error = $balance_result['error'] ?? 'Unable to fetch balance';
        }
    } catch (Throwable $e) {
        $balance_error = 'Error fetching balance: ' . $e->getMessage();
        error_log('sms_api.php balance fetch error: ' . $e->getMessage());
    }
} else {
    $balance_error = 'No API key configured';
}

// Masked key for the summary panel
$key_raw = (string)($sms_config['api_key'] ?? '');
$key_masked = $key_raw === ''
    ? '—'
    : (strlen($key_raw) > 10 ? substr($key_raw, 0, 4) . '••••••' . substr($key_raw, -4) : $key_raw);

$page_title = "SMS API Configuration";
include 'includes/header.php';
?>

<style>
    .sms-page { width: 100%; }

    /* Card shell — the mono theme only supplies the surface/border, the
       padding + rounded corners live here so content is never flush against
       the edge (which made the cards look "cut"). */
    .api-card {
        background: var(--mono-surface);
        border: 1px solid var(--mono-border);
        border-radius: 10px;
        padding: 20px;
        box-shadow: var(--mono-shadow);
    }

    .page-head { margin-bottom: 16px; }
    .page-head h1 { font-size: 19px; font-weight: 600; margin: 0 0 3px; }
    .page-head p { margin: 0; font-size: 12.5px; color: var(--mono-muted); }

    /* Balance hero */
    .balance-card { display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; }
    .balance-left { display: flex; align-items: center; gap: 14px; }
    .balance-tile {
        width: 48px; height: 48px; border-radius: 11px; flex-shrink: 0;
        background: var(--mono-solid); color: var(--mono-on-solid);
        display: flex; align-items: center; justify-content: center;
    }
    .balance-tile .mi { font-size: 24px; }
    .balance-label { font-size: 10.5px; font-weight: 600; letter-spacing: .6px; text-transform: uppercase; color: var(--mono-muted); }
    .balance-num { font-size: 28px; font-weight: 700; line-height: 1.15; color: var(--mono-text); }
    .balance-sub { font-size: 11.5px; color: var(--mono-muted); margin-top: 2px; }
    .balance-sub.is-error { color: var(--mono-text); }
    .balance-actions { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }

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
        width: 100%; height: 32px; padding: 0 10px; font-size: 12.5px; font-family: inherit;
        border: 1px solid var(--mono-border); border-radius: 7px;
        background: var(--mono-surface); color: var(--mono-text);
    }
    .form-control:focus { border-color: var(--mono-border-strong); box-shadow: 0 0 0 2px var(--mono-ring); outline: none; }
    .form-help { font-size: 11px; color: var(--mono-muted); margin-top: 4px; }
    .key-wrap { position: relative; }
    .key-wrap .form-control { padding-right: 36px; }
    .key-toggle {
        position: absolute; right: 4px; top: 50%; transform: translateY(-50%);
        width: 26px; height: 26px; border: 0; border-radius: 6px; cursor: pointer;
        background: transparent; color: var(--mono-muted);
        display: flex; align-items: center; justify-content: center;
    }
    .key-toggle:hover { background: var(--mono-hover); color: var(--mono-text); }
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

    /* Usage list */
    .use-list { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 7px; }
    .use-list li { display: flex; align-items: flex-start; gap: 8px; font-size: 12.5px; color: var(--mono-text-2); }
    .use-list li .mi { font-size: 15px; color: var(--mono-text); flex-shrink: 0; margin-top: 1px; }

    /* Status pills — the theme injects a 4px left border on .status-* which
       bites into the rounded pill (the "cut circle" look); keep a hairline. */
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

    /* Alerts (save errors / confirmations) */
    .alert {
        display: flex; align-items: center; gap: 8px;
        padding: 11px 14px; border-radius: 8px; font-size: 12.5px;
    }
    .alert .mi { font-size: 16px; flex-shrink: 0; }

    /* Secondary action reads as an outline button, not a second primary */
    .btn.btn-outline {
        background: transparent !important;
        color: var(--mono-text) !important;
        border: 1px solid var(--mono-border-strong) !important;
    }
    .btn.btn-outline:hover { background: var(--mono-hover) !important; }

    /* ── Send-test-SMS modal ────────────────────────────────────────────── */
    .sms-modal-backdrop {
        position: fixed; inset: 0; z-index: 1000;
        background: rgba(0, 0, 0, .45);
        display: flex; align-items: center; justify-content: center;
        padding: 24px;
    }
    .sms-modal-backdrop[hidden] { display: none; }
    .sms-modal {
        width: 100%; max-width: 420px;
        background: var(--mono-surface);
        border: 1px solid var(--mono-border);
        border-radius: 12px;
        box-shadow: 0 18px 48px rgba(0, 0, 0, .28);
        overflow: hidden;
    }
    .sms-modal-head {
        display: flex; align-items: center; justify-content: space-between; gap: 12px;
        padding: 13px 18px; border-bottom: 1px solid var(--mono-border);
    }
    .sms-modal-head h3 { margin: 0; font-size: 13.5px; font-weight: 600; color: var(--mono-text); }
    .sms-modal-close {
        display: inline-flex; align-items: center; justify-content: center;
        width: 26px; height: 26px; padding: 0; font-family: inherit; cursor: pointer;
        background: none; border: 1px solid transparent; border-radius: 6px;
        color: var(--mono-muted);
    }
    .sms-modal-close:hover { background: var(--mono-hover); color: var(--mono-text); border-color: var(--mono-border); }
    .sms-modal-close .mi { font-size: 16px; }
    .sms-modal-body { padding: 16px 18px; }
    .sms-modal-body textarea.form-control { height: auto; padding: 8px 10px; resize: vertical; box-sizing: border-box; }
    .sms-modal-body .form-control { box-sizing: border-box; }
    .sms-modal-foot {
        display: flex; align-items: center; justify-content: flex-end; gap: 8px;
        padding: 13px 18px; border-top: 1px solid var(--mono-border); background: var(--mono-surface-2);
    }
    .sms-modal-foot .btn:disabled { opacity: .55; cursor: not-allowed; }
    .test-result {
        margin-top: 12px; padding: 10px 12px; border-radius: 8px;
        font-size: 12px; line-height: 1.5; word-break: break-word;
        background: var(--mono-surface-2); color: var(--mono-text-2);
        border: 1px solid var(--mono-border);
        border-left: 3px solid var(--mono-border-strong);
    }
    .test-result.error { border-left-style: dashed; }
</style>

<div class="sms-page">

    <div class="page-head">
        <h1>SMS API Configuration</h1>
        <p>Manage the Blessed Texts SMS gateway used across the system</p>
    </div>

    <?php if ($message): ?>
        <div class="alert alert-<?php echo $message_type === 'success' ? 'success' : 'error'; ?>" style="margin-bottom: 20px;">
            <span class="mi <?php echo $message_type === 'success' ? 'mi-check_circle' : 'mi-error'; ?>"></span>
            <span><?php echo htmlspecialchars($message); ?></span>
        </div>
    <?php endif; ?>

    <!-- Live balance -->
    <div class="api-card balance-card" style="margin-bottom: 20px;">
        <div class="balance-left">
            <div class="balance-tile"><span class="mi mi-cloud"></span></div>
            <div>
                <div class="balance-label">Live SMS Balance</div>
                <div class="balance-num"><?php echo number_format($sms_balance); ?></div>
                <?php if ($balance_error): ?>
                    <div class="balance-sub is-error"><span class="mi mi-error" style="font-size:14px;vertical-align:-2px;"></span> <?php echo htmlspecialchars($balance_error); ?></div>
                <?php elseif ($balance_ok): ?>
                    <div class="balance-sub">Credits available on your Blessed Texts account</div>
                <?php else: ?>
                    <div class="balance-sub">Save your API key to load the balance</div>
                <?php endif; ?>
            </div>
        </div>
        <div class="balance-actions">
            <?php if ($is_configured): ?>
                <span class="status-badge status-active"><span class="mi mi-check_circle"></span> Active</span>
            <?php else: ?>
                <span class="status-badge status-inactive"><span class="mi mi-warning"></span> Not configured</span>
            <?php endif; ?>
            <a class="btn" href="https://sms.blessedtexts.com" target="_blank" rel="noopener">
                <span class="mi mi-open_in_new"></span> Buy Credits
            </a>
        </div>
    </div>

    <div class="sa-grid">

        <!-- Configuration form -->
        <div class="api-card">
            <div class="api-header">
                <div class="api-icon"><span class="mi mi-sms"></span></div>
                <div class="api-title">
                    <h2>Blessed Texts SMS API</h2>
                    <p>Credentials used for all outgoing SMS</p>
                </div>
            </div>

            <form method="POST" action="">
                <input type="hidden" name="action" value="save_sms_api">
                <input type="hidden" name="provider" value="<?php echo htmlspecialchars($provider_key); ?>">

                <div class="form-group">
                    <label for="sms_api_key">API Key *</label>
                    <div class="key-wrap">
                        <input type="password" id="sms_api_key" name="api_key" class="form-control"
                               value="<?php echo htmlspecialchars($sms_config['api_key'] ?? ''); ?>"
                               placeholder="Enter your Blessed Texts API key" required autocomplete="off">
                        <button type="button" class="key-toggle" onclick="toggleSMSApiKey()" aria-label="Show or hide API key">
                            <span class="mi mi-visibility" id="sms_api_key_icon"></span>
                        </button>
                    </div>
                    <div class="form-help">The secret key from your Blessed Texts account</div>
                </div>

                <div class="form-grid">
                    <div class="form-group">
                        <label for="sender_id">Sender ID *</label>
                        <input type="text" id="sender_id" name="sender_id" class="form-control"
                               value="<?php echo htmlspecialchars($sms_config['sender_id'] ?? ''); ?>"
                               placeholder="e.g. SCHOOLSMS" required maxlength="11">
                        <div class="form-help">Up to 11 characters</div>
                    </div>

                    <div class="form-group">
                        <label for="api_url">API URL *</label>
                        <input type="url" id="api_url" name="api_url" class="form-control"
                               value="<?php echo htmlspecialchars($sms_config['api_url'] ?? $default_api_url); ?>"
                               placeholder="<?php echo htmlspecialchars($default_api_url); ?>" required>
                        <div class="form-help">Blessed Texts API base endpoint</div>
                    </div>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">
                        <span class="mi mi-save"></span> Save Configuration
                    </button>
                    <?php if ($is_configured): ?>
                        <button type="button" class="btn btn-outline" onclick="openTestSms()">
                            <span class="mi mi-send"></span> Send Test SMS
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
                    <span class="k">Provider</span>
                    <span class="v"><code><?php echo htmlspecialchars($sms_config['provider_name'] ?? $sms_config['provider'] ?? 'Not configured'); ?></code></span>
                </div>
                <div class="kv">
                    <span class="k">API Key</span>
                    <span class="v"><code><?php echo htmlspecialchars($key_masked); ?></code></span>
                </div>
                <div class="kv">
                    <span class="k">Sender ID</span>
                    <span class="v"><code><?php echo htmlspecialchars($sms_config['sender_id'] ?: '—'); ?></code></span>
                </div>
                <div class="kv">
                    <span class="k">API URL</span>
                    <span class="v"><?php echo htmlspecialchars($sms_config['api_url'] ?: '—'); ?></span>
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
                <h3 style="font-size: 13px; font-weight: 600; margin: 0 0 10px;">Where these credentials are used</h3>
                <ul class="use-list">
                    <li><span class="mi mi-check_circle"></span><span>Parent SMS notifications</span></li>
                    <li><span class="mi mi-check_circle"></span><span>Bulk messaging to guardians</span></li>
                    <li><span class="mi mi-check_circle"></span><span>Attendance alerts</span></li>
                    <li><span class="mi mi-check_circle"></span><span>Fee payment reminders</span></li>
                    <li><span class="mi mi-check_circle"></span><span>All system SMS communications</span></li>
                </ul>
            </div>
        </div>
    </div>
</div>

<!-- Send test SMS modal -->
<div class="sms-modal-backdrop" id="testSmsModal" hidden>
    <div class="sms-modal" role="dialog" aria-modal="true" aria-labelledby="testSmsTitle">
        <div class="sms-modal-head">
            <h3 id="testSmsTitle">Send a test SMS</h3>
            <button type="button" class="sms-modal-close" onclick="closeTestSms()" aria-label="Close">
                <span class="mi mi-close"></span>
            </button>
        </div>
        <div class="sms-modal-body">
            <div class="form-group">
                <label for="test_phone">Phone number *</label>
                <input type="tel" id="test_phone" class="form-control" placeholder="0712 345 678"
                       inputmode="tel" autocomplete="off">
                <div class="form-help">Local format is normalised automatically (07… becomes 2547…)</div>
            </div>
            <div class="form-group" style="margin-bottom: 0;">
                <label for="test_message">Message</label>
                <textarea id="test_message" class="form-control" rows="3"></textarea>
                <div class="form-help"><span id="test_msg_count">0</span> / 160 characters</div>
            </div>
            <div class="test-result" id="test_sms_result" hidden></div>
        </div>
        <div class="sms-modal-foot">
            <button type="button" class="btn btn-outline" onclick="closeTestSms()">Cancel</button>
            <button type="button" class="btn btn-primary" id="test_sms_send" onclick="sendTestSms()">
                <span class="mi mi-send"></span> <span id="test_sms_send_label">Send</span>
            </button>
        </div>
    </div>
</div>

<script>
function toggleSMSApiKey() {
    var input = document.getElementById('sms_api_key');
    var icon  = document.getElementById('sms_api_key_icon');
    if (input.type === 'password') {
        input.type = 'text';
        icon.className = 'mi mi-visibility_off';
    } else {
        input.type = 'password';
        icon.className = 'mi mi-visibility';
    }
}

/* ── Send test SMS ─────────────────────────────────────────────────────── */
(function () {
    var modal  = document.getElementById('testSmsModal');
    if (!modal) { return; }

    var phone  = document.getElementById('test_phone');
    var msg    = document.getElementById('test_message');
    var result = document.getElementById('test_sms_result');
    var btn    = document.getElementById('test_sms_send');
    var label  = document.getElementById('test_sms_send_label');
    var count  = document.getElementById('test_msg_count');

    var DEFAULT_MSG = <?php echo json_encode('Test message from the Super Admin portal — ' . ($sms_config['sender_id'] ?? 'SMS') . ' is configured correctly.'); ?>;

    function setResult(kind, text) {
        result.hidden = false;
        result.className = 'test-result ' + kind;
        result.textContent = text;
    }

    window.openTestSms = function () {
        result.hidden = true;
        if (!msg.value) { msg.value = DEFAULT_MSG; }
        count.textContent = msg.value.length;
        modal.hidden = false;
        setTimeout(function () { phone.focus(); }, 30);
    };

    window.closeTestSms = function () { modal.hidden = true; };

    msg.addEventListener('input', function () { count.textContent = msg.value.length; });

    modal.addEventListener('click', function (e) { if (e.target === modal) { window.closeTestSms(); } });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !modal.hidden) { window.closeTestSms(); }
    });

    window.sendTestSms = function () {
        var number = phone.value.trim();
        if (!number) {
            setResult('error', 'Enter a phone number first.');
            phone.focus();
            return;
        }

        btn.disabled = true;
        label.textContent = 'Sending…';
        result.hidden = true;

        var body = new FormData();
        body.append('phone', number);
        body.append('message', msg.value.trim() || DEFAULT_MSG);

        fetch('api/send_test_sms.php', { method: 'POST', body: body, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (d && d.success) {
                    setResult('ok', d.message || 'Test message sent.');
                } else {
                    setResult('error', (d && d.message) || 'Could not send the test message.');
                }
            })
            .catch(function () {
                setResult('error', 'Network error — could not reach the server.');
            })
            .then(function () {
                btn.disabled = false;
                label.textContent = 'Send';
            });
    };
})();
</script>

<?php include 'includes/footer.php'; ?>
