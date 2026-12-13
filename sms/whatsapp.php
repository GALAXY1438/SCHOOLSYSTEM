<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$message = '';
$message_type = '';

function wa_clean($value): string
{
    return trim(strip_tags((string)$value));
}

function wa_normalize_phone(string $phone): string
{
    $digits = preg_replace('/\D+/', '', $phone);
    if ($digits === '') {
        return '';
    }
    if (strlen($digits) === 10 && $digits[0] === '0') {
        $digits = '254' . substr($digits, 1);
    } elseif (strlen($digits) === 9 && ($digits[0] === '7' || $digits[0] === '1')) {
        $digits = '254' . $digits;
    }
    return $digits;
}

function wa_api_request(string $url, string $token, ?array $payload = null): array
{
    $ch = curl_init($url);
    $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 25,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/json',
        ],
    ];
    if ($payload !== null) {
        $options[CURLOPT_POST] = true;
        $options[CURLOPT_POSTFIELDS] = json_encode($payload);
    }
    curl_setopt_array($ch, $options);
    $response = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_error = curl_error($ch);
    curl_close($ch);

    if ($response === false) {
        return ['ok' => false, 'status' => 0, 'error' => $curl_error ?: 'Request failed'];
    }
    $json = json_decode($response, true);
    if ($status >= 200 && $status < 300) {
        return ['ok' => true, 'status' => $status, 'data' => $json];
    }
    $error = is_array($json) && isset($json['error']['message'])
        ? $json['error']['message']
        : ('HTTP ' . $status);
    return ['ok' => false, 'status' => $status, 'error' => $error];
}

function wa_send_meta_message(string $token, string $phone_number_id, string $to, string $text): array
{
    $result = wa_api_request(
        'https://graph.facebook.com/v21.0/' . rawurlencode($phone_number_id) . '/messages',
        $token,
        [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $to,
            'type' => 'text',
            'text' => ['body' => $text, 'preview_url' => false],
        ]
    );
    if ($result['ok'] && isset($result['data']['error'])) {
        return ['ok' => false, 'error' => $result['data']['error']['message'] ?? 'Provider error'];
    }
    return $result;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save_config') {
        $provider = wa_clean($_POST['provider'] ?? '');
        $api_key = wa_clean($_POST['api_key'] ?? '');
        $api_secret = wa_clean($_POST['api_secret'] ?? '');
        $phone_number_id = wa_clean($_POST['phone_number_id'] ?? '');
        $business_account_id = wa_clean($_POST['business_account_id'] ?? '');
        $webhook_verify_token = wa_clean($_POST['webhook_verify_token'] ?? '');

        $existing = $db->query("SELECT * FROM api_settings WHERE api_type = 'whatsapp' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        $stored = $existing && $existing['api_key'] ? (json_decode($existing['api_key'], true) ?: []) : [];

        if (!in_array($provider, ['meta', 'twilio', '360dialog', 'other'], true)) {
            $message = 'Choose a provider.';
            $message_type = 'error';
        } elseif ($api_key === '') {
            $api_key = (string)($stored['api_key'] ?? '');
        }
        if ($message === '' && $api_secret === '') {
            $api_secret = (string)($stored['api_secret'] ?? '');
        }
        if ($message === '' && $api_key === '') {
            $message = 'API key / access token is required.';
            $message_type = 'error';
        }
        if ($message === '' && $provider === 'meta' && $phone_number_id === '') {
            $message = 'Phone number ID is required for the Meta Cloud API.';
            $message_type = 'error';
        }

        if ($message === '') {
            $config_data = json_encode([
                'api_key' => $api_key,
                'api_secret' => $api_secret,
                'phone_number_id' => $phone_number_id,
                'business_account_id' => $business_account_id,
                'webhook_verify_token' => $webhook_verify_token,
            ]);

            if ($existing) {
                $stmt = $db->prepare("UPDATE api_settings SET provider = ?, api_key = ?, sender_id = ?, is_active = 1 WHERE api_type = 'whatsapp'");
                $stmt->execute([$provider, $config_data, $phone_number_id]);
            } else {
                $stmt = $db->prepare("INSERT INTO api_settings (api_type, provider, api_key, sender_id, is_active) VALUES ('whatsapp', ?, ?, ?, 1)");
                $stmt->execute([$provider, $config_data, $phone_number_id]);
            }

            $message = 'WhatsApp configuration saved.';
            $message_type = 'success';
        }
    }

    if ($action === 'test_connection') {
        $row = $db->query("SELECT provider, api_key FROM api_settings WHERE api_type = 'whatsapp' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        $data = $row && $row['api_key'] ? (json_decode($row['api_key'], true) ?: []) : [];

        if (($row['provider'] ?? '') === 'meta' && !empty($data['api_key']) && !empty($data['phone_number_id'])) {
            $result = wa_api_request(
                'https://graph.facebook.com/v21.0/' . rawurlencode($data['phone_number_id']) . '?fields=display_phone_number,verified_name',
                $data['api_key']
            );
            if ($result['ok'] && !isset($result['data']['error'])) {
                $name = $result['data']['verified_name'] ?? 'WhatsApp account';
                $number = $result['data']['display_phone_number'] ?? $data['phone_number_id'];
                $message = 'Connection OK: ' . $name . ' (' . $number . ').';
                $message_type = 'success';
            } else {
                $message = 'Connection failed: ' . ($result['error'] ?? ($result['data']['error']['message'] ?? 'Unknown error'));
                $message_type = 'error';
            }
        } else {
            $message = 'Save Meta Cloud API credentials before testing.';
            $message_type = 'error';
        }
    }

    if ($action === 'send_whatsapp') {
        $recipient_type = $_POST['recipient_type'] ?? '';
        $message_text = trim((string)($_POST['message'] ?? ''));
        $recipient_ids = array_map('intval', (array)($_POST['recipient_ids'] ?? []));

        $row = $db->query("SELECT provider, api_key FROM api_settings WHERE api_type = 'whatsapp' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        $data = $row && $row['api_key'] ? (json_decode($row['api_key'], true) ?: []) : [];

        if ($message_text === '') {
            $message = 'Message is required.';
            $message_type = 'error';
        } elseif (mb_strlen($message_text) > 4096) {
            $message = 'Message is too long (max 4096 characters).';
            $message_type = 'error';
        } elseif (!$row || empty($data['api_key'])) {
            $message = 'WhatsApp is not configured yet.';
            $message_type = 'error';
        } elseif ($row['provider'] !== 'meta') {
            $message = 'Automatic sending requires the Meta Cloud API provider.';
            $message_type = 'error';
        } elseif (empty($data['phone_number_id'])) {
            $message = 'Phone number ID is missing in the configuration.';
            $message_type = 'error';
        }

        $phones = [];
        if ($message === '') {
            if ($recipient_type === 'all_parents') {
                $phones = $db->query("SELECT phone FROM users WHERE role = 'parent' AND phone IS NOT NULL AND phone <> ''")->fetchAll(PDO::FETCH_COLUMN);
            } elseif ($recipient_type === 'all_teachers') {
                $phones = $db->query("SELECT phone FROM users WHERE role = 'teacher' AND phone IS NOT NULL AND phone <> ''")->fetchAll(PDO::FETCH_COLUMN);
            } elseif ($recipient_type === 'specific' && $recipient_ids) {
                $placeholders = implode(',', array_fill(0, count($recipient_ids), '?'));
                $stmt = $db->prepare("SELECT phone FROM users WHERE id IN ($placeholders) AND phone IS NOT NULL AND phone <> ''");
                $stmt->execute($recipient_ids);
                $phones = $stmt->fetchAll(PDO::FETCH_COLUMN);
            } else {
                $message = 'Choose at least one recipient.';
                $message_type = 'error';
            }
        }

        if ($message === '') {
            $normalized = [];
            foreach ($phones as $phone) {
                $n = wa_normalize_phone((string)$phone);
                if ($n !== '') {
                    $normalized[$n] = $n;
                }
            }

            if (!$normalized) {
                $message = 'No valid phone numbers for the selected recipients.';
                $message_type = 'error';
            } else {
                $sent = 0;
                $errors = [];
                foreach ($normalized as $to) {
                    $result = wa_send_meta_message($data['api_key'], $data['phone_number_id'], $to, $message_text);
                    if ($result['ok']) {
                        $sent++;
                    } else {
                        $errors[] = $to . ': ' . $result['error'];
                    }
                }

                $failed = count($errors);
                if ($sent > 0) {
                    $message = "Sent to $sent recipient(s)";
                    $message .= $failed > 0 ? ", $failed failed. " . implode(' | ', array_slice($errors, 0, 3)) : '.';
                    $message_type = $failed > 0 ? 'warning' : 'success';
                } else {
                    $message = 'No messages were sent. ' . implode(' | ', array_slice($errors, 0, 3));
                    $message_type = 'error';
                }
            }
        }
    }
}

$parents = $db->query("
    SELECT u.id, u.username, u.phone,
           GROUP_CONCAT(CONCAT(s.first_name, ' ', s.last_name) SEPARATOR ', ') AS children
    FROM users u
    LEFT JOIN parents p ON p.user_id = u.id
    LEFT JOIN student_parents sp ON sp.parent_id = p.id
    LEFT JOIN students s ON sp.student_id = s.id
    WHERE u.role = 'parent'
    GROUP BY u.id, u.username, u.phone
    ORDER BY u.username
")->fetchAll(PDO::FETCH_ASSOC);

$teachers = $db->query("
    SELECT u.id, u.username, u.phone
    FROM users u
    WHERE u.role = 'teacher'
    ORDER BY u.username
")->fetchAll(PDO::FETCH_ASSOC);

$wa_config = $db->query("SELECT * FROM api_settings WHERE api_type = 'whatsapp' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$wa_data = $wa_config && $wa_config['api_key'] ? (json_decode($wa_config['api_key'], true) ?: []) : [];
$wa_provider = $wa_config['provider'] ?? '';
$wa_configured = !empty($wa_data['api_key']) && ($wa_provider !== 'meta' || !empty($wa_data['phone_number_id']));
$wa_can_send = $wa_configured && $wa_provider === 'meta';
$parent_count = count(array_filter(array_column($parents, 'phone')));
$teacher_count = count(array_filter(array_column($teachers, 'phone')));

$page_title = "WhatsApp";
include 'includes/header.php';
?>
<style>
.wa-head { display: flex; justify-content: space-between; align-items: flex-end; gap: 16px; flex-wrap: wrap; margin-bottom: 12px; }
.wa-head h2 { margin: 0 0 3px; font-size: 20px; font-weight: 600; color: var(--mono-text); }
.wa-head p { margin: 0; font-size: 12.5px; color: var(--mono-muted); }

body .card { background: var(--mono-surface) !important; border: 1px solid var(--mono-border) !important; border-radius: 10px !important; box-shadow: none !important; margin-bottom: 12px !important; }
.card-header { padding: 12px 14px; border-bottom: 1px solid var(--mono-border); display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; }
.card-title { font-size: 14px; font-weight: 600; color: var(--mono-text); margin: 0; }
.card-sub { font-size: 11.5px; color: var(--mono-muted); }
.card-body { padding: 14px; }
.card-footer { padding: 10px 14px; border-top: 1px solid var(--mono-border); display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap; }

.wa-tabs { display: flex; gap: 6px; margin-bottom: 12px; flex-wrap: wrap; }
.wa-tab { height: 30px; padding: 0 12px; display: inline-flex; align-items: center; gap: 6px; border: 1px solid var(--mono-border); border-radius: 6px; background: var(--mono-surface); color: var(--mono-text-2); font-family: inherit; font-size: 12px; font-weight: 500; cursor: pointer; }
.wa-tab .material-icons { font-size: 16px; }
.wa-tab:hover { background: var(--mono-hover); }
.wa-tab.active { background: var(--mono-solid); border-color: var(--mono-solid); color: var(--mono-on-solid); }
.tab-content { display: none; }
.tab-content.active { display: block; }

body .badge { display: inline-block; padding: 1px 8px; border-radius: 999px; font-size: 10px; font-weight: 600; letter-spacing: .4px; text-transform: uppercase; background: transparent !important; color: var(--mono-text-2) !important; border: 1px solid var(--mono-border) !important; }
body .badge.ok { color: var(--mono-text) !important; border-color: var(--mono-border-strong) !important; }
body .badge.off { border-style: dashed !important; }

.form-group { margin-bottom: 10px; }
.form-group label { display: block; margin-bottom: 4px; font-weight: 600; font-size: 10.5px; letter-spacing: .4px; text-transform: uppercase; color: var(--mono-muted); }
.form-group input, .form-group select, .form-group textarea { width: 100%; height: 34px; padding: 0 10px; border: 1px solid var(--mono-border); border-radius: 6px; font-family: inherit; font-size: 12.5px; background: var(--mono-surface); color: var(--mono-text); box-sizing: border-box; }
.form-group textarea { height: auto; min-height: 130px; padding: 9px 10px; resize: vertical; line-height: 1.5; }
.form-group input:focus, .form-group select:focus, .form-group textarea:focus { outline: none; border-color: var(--mono-border-strong); box-shadow: 0 0 0 2px var(--mono-ring); }
.form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 0 12px; }
.field-hint { display: block; margin-top: 3px; font-size: 10.5px; color: var(--mono-muted); }
.counter { display: flex; justify-content: space-between; margin-top: 4px; font-size: 11px; color: var(--mono-muted); }

body .material-btn, body .mbtn { height: 30px; padding: 0 12px; display: inline-flex; align-items: center; justify-content: center; gap: 6px; font-family: inherit; font-size: 12px; font-weight: 500; border-radius: 6px; background: transparent; color: var(--mono-text); border: 1px solid var(--mono-border-strong); cursor: pointer; text-decoration: none; }
body .material-btn:hover, body .mbtn:hover { background: var(--mono-hover); }
body .material-btn .material-icons, body .mbtn .material-icons { font-size: 16px; }
body .material-btn.primary, body .mbtn.primary { background: var(--mono-solid) !important; color: var(--mono-on-solid) !important; border-color: var(--mono-solid) !important; }
body .mbtn.ghost { border-color: var(--mono-border) !important; }
body .mbtn:disabled { opacity: .5; cursor: not-allowed; }

.recipient-list { max-height: 260px; overflow-y: auto; border: 1px solid var(--mono-border); border-radius: 8px; }
.recipient-item { display: flex; align-items: flex-start; gap: 8px; padding: 7px 10px; border-bottom: 1px solid var(--mono-border); cursor: pointer; font-size: 12px; }
.recipient-item:last-child { border-bottom: none; }
.recipient-item:hover { background: var(--mono-hover); }
.recipient-item input { margin-top: 2px; accent-color: var(--mono-solid); }
.recipient-item strong { display: block; font-weight: 500; color: var(--mono-text); }
.recipient-item small { display: block; font-size: 10.5px; color: var(--mono-muted); }
.list-actions { display: flex; gap: 6px; margin-bottom: 8px; }

.alert { padding: 10px 12px; border-radius: 8px; margin-bottom: 12px; display: flex; align-items: center; gap: 8px; font-size: 12.5px; background: var(--mono-surface-2) !important; color: var(--mono-text) !important; border: 1px solid var(--mono-border) !important; border-left: 3px solid var(--mono-border-strong) !important; }
.alert .material-icons { font-size: 16px; }

@media (max-width: 620px) {
    .form-row { grid-template-columns: 1fr; }
}
</style>

<?php if ($message): ?>
<div class="alert">
    <span class="material-icons"><?php echo $message_type === 'error' ? 'error' : 'check_circle'; ?></span>
    <span><?php echo htmlspecialchars($message); ?></span>
</div>
<?php endif; ?>

<div class="wa-head">
    <div>
        <h2>WhatsApp</h2>
        <p>Send WhatsApp messages to parents and teachers</p>
    </div>
    <span class="badge <?php echo $wa_configured ? 'ok' : 'off'; ?>">
        <?php echo $wa_configured ? ucfirst($wa_provider) . ' configured' : 'Not configured'; ?>
    </span>
</div>

<div class="wa-tabs">
    <button class="wa-tab active" onclick="switchTab('compose', this)">
        <span class="material-icons">send</span> Compose
    </button>
    <button class="wa-tab" onclick="switchTab('config', this)">
        <span class="material-icons">settings</span> Provider settings
    </button>
</div>

<div id="compose" class="tab-content active">
    <form method="POST" class="card" onsubmit="return confirmSend();">
        <input type="hidden" name="action" value="send_whatsapp">
        <div class="card-header">
            <h3 class="card-title">New message</h3>
            <span class="card-sub"><?php echo $wa_can_send ? 'Meta Cloud API' : 'Sending unavailable'; ?></span>
        </div>
        <div class="card-body">
            <?php if (!$wa_can_send): ?>
            <div class="alert" style="margin-bottom:12px;">
                <span class="material-icons">info</span>
                <span>Configure the Meta Cloud API in Provider settings to enable sending.</span>
            </div>
            <?php endif; ?>

            <div class="form-group">
                <label for="recipient_type">Recipients</label>
                <select name="recipient_type" id="recipient_type" onchange="toggleRecipientList()">
                    <option value="all_parents">All parents (<?php echo $parent_count; ?>)</option>
                    <option value="all_teachers">All teachers (<?php echo $teacher_count; ?>)</option>
                    <option value="specific">Select specific people</option>
                </select>
            </div>

            <div id="specificRecipients" style="display:none;">
                <div class="form-group">
                    <label>Choose people</label>
                    <div class="list-actions">
                        <button type="button" class="mbtn ghost" onclick="setAll(true)">Select all</button>
                        <button type="button" class="mbtn ghost" onclick="setAll(false)">Clear</button>
                    </div>
                    <div class="recipient-list" id="waRecipientList">
                        <?php foreach ($parents as $parent): ?>
                            <label class="recipient-item">
                                <input type="checkbox" name="recipient_ids[]" value="<?php echo (int)$parent['id']; ?>">
                                <span>
                                    <strong><?php echo htmlspecialchars($parent['username']); ?></strong>
                                    <small><?php echo htmlspecialchars($parent['phone'] ?: 'No phone'); ?><?php echo $parent['children'] ? ' · ' . htmlspecialchars($parent['children']) : ''; ?></small>
                                </span>
                            </label>
                        <?php endforeach; ?>
                        <?php foreach ($teachers as $teacher): ?>
                            <label class="recipient-item">
                                <input type="checkbox" name="recipient_ids[]" value="<?php echo (int)$teacher['id']; ?>">
                                <span>
                                    <strong><?php echo htmlspecialchars($teacher['username']); ?> <small style="display:inline;">(teacher)</small></strong>
                                    <small><?php echo htmlspecialchars($teacher['phone'] ?: 'No phone'); ?></small>
                                </span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="form-group">
                <label for="wa_message">Message</label>
                <textarea name="message" id="wa_message" maxlength="4096" placeholder="Type your message"></textarea>
                <div class="counter"><span>Text only</span><span><span id="charCount">0</span>/4096</span></div>
            </div>
        </div>
        <div class="card-footer">
            <span class="card-sub">Messages are sent immediately to real phone numbers.</span>
            <button type="submit" class="mbtn primary" <?php echo $wa_can_send ? '' : 'disabled'; ?>>
                <span class="material-icons">send</span> Send
            </button>
        </div>
    </form>
</div>

<div id="config" class="tab-content">
    <form method="POST" class="card">
        <input type="hidden" name="action" value="save_config">
        <div class="card-header">
            <h3 class="card-title">Provider settings</h3>
            <span class="card-sub">Credentials are stored masked</span>
        </div>
        <div class="card-body">
            <div class="form-row">
                <div class="form-group">
                    <label for="provider">Provider</label>
                    <select name="provider" id="provider">
                        <option value="meta" <?php echo $wa_provider === 'meta' ? 'selected' : ''; ?>>Meta Cloud API</option>
                        <option value="twilio" <?php echo $wa_provider === 'twilio' ? 'selected' : ''; ?>>Twilio</option>
                        <option value="360dialog" <?php echo $wa_provider === '360dialog' ? 'selected' : ''; ?>>360Dialog</option>
                        <option value="other" <?php echo $wa_provider === 'other' ? 'selected' : ''; ?>>Other</option>
                    </select>
                    <span class="field-hint">Only Meta Cloud API supports sending from this page.</span>
                </div>
                <div class="form-group">
                    <label for="phone_number_id">Phone number ID</label>
                    <input type="text" name="phone_number_id" id="phone_number_id" value="<?php echo htmlspecialchars($wa_data['phone_number_id'] ?? ''); ?>" placeholder="e.g. 1234567890">
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label for="business_account_id">Business account ID</label>
                    <input type="text" name="business_account_id" id="business_account_id" value="<?php echo htmlspecialchars($wa_data['business_account_id'] ?? ''); ?>" placeholder="Optional">
                </div>
                <div class="form-group">
                    <label for="webhook_verify_token">Webhook verify token</label>
                    <input type="text" name="webhook_verify_token" id="webhook_verify_token" value="<?php echo htmlspecialchars($wa_data['webhook_verify_token'] ?? ''); ?>" placeholder="Optional">
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label for="api_key">Access token / API key</label>
                    <input type="password" name="api_key" id="api_key" value="" placeholder="<?php echo !empty($wa_data['api_key']) ? 'Stored - leave blank to keep' : 'Enter access token'; ?>" autocomplete="new-password">
                </div>
                <div class="form-group">
                    <label for="api_secret">API secret</label>
                    <input type="password" name="api_secret" id="api_secret" value="" placeholder="<?php echo !empty($wa_data['api_secret']) ? 'Stored - leave blank to keep' : 'Optional'; ?>" autocomplete="new-password">
                </div>
            </div>
        </div>
        <div class="card-footer">
            <button type="submit" class="mbtn primary">
                <span class="material-icons">save</span> Save
            </button>
            <button type="submit" name="action" value="test_connection" class="mbtn ghost">
                <span class="material-icons">wifi_tethering</span> Test connection
            </button>
        </div>
    </form>
</div>

<script>
function switchTab(name, btn) {
    document.querySelectorAll('.tab-content').forEach(function (el) { el.classList.remove('active'); });
    document.querySelectorAll('.wa-tab').forEach(function (el) { el.classList.remove('active'); });
    document.getElementById(name).classList.add('active');
    if (btn) btn.classList.add('active');
}

function toggleRecipientList() {
    var isSpecific = document.getElementById('recipient_type').value === 'specific';
    document.getElementById('specificRecipients').style.display = isSpecific ? 'block' : 'none';
}

function setAll(state) {
    document.querySelectorAll('#waRecipientList input[type="checkbox"]').forEach(function (cb) { cb.checked = state; });
}

function confirmSend() {
    var text = document.getElementById('wa_message').value.trim();
    if (!text) { return false; }
    var type = document.getElementById('recipient_type');
    var where = type.options[type.selectedIndex].text;
    return confirm('Send this WhatsApp message to ' + where + '?');
}

document.addEventListener('DOMContentLoaded', function () {
    var field = document.getElementById('wa_message');
    var count = document.getElementById('charCount');
    field.addEventListener('input', function () { count.textContent = this.value.length; });
});
</script>

<?php include 'includes/footer.php'; ?>
