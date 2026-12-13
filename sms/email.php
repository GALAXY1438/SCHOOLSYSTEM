<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';
require_once 'includes/email_helper.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$message = '';
$message_type = '';

function email_text($value): string
{
    return trim(strip_tags((string)$value));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'send_email') {
        $recipient_type = $_POST['recipient_type'] ?? '';
        $subject = email_text($_POST['subject'] ?? '');
        $message_text = trim((string)($_POST['message'] ?? ''));
        $recipient_ids = array_values(array_filter(array_map('intval', $_POST['recipient_ids'] ?? [])));

        try {
            if (!in_array($recipient_type, ['all_parents', 'all_teachers', 'specific'], true)) {
                throw new Exception("Choose who should receive the email.");
            }
            if ($subject === '' || $message_text === '') {
                throw new Exception("Subject and message are required.");
            }

            $stmt = $db->query("SELECT api_key FROM api_settings WHERE api_type = 'email' LIMIT 1");
            $config = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$config || !json_decode($config['api_key'], true)) {
                throw new Exception("Configure SMTP before sending email.");
            }

            $recipients = [];
            if ($recipient_type === 'specific') {
                if (!$recipient_ids) {
                    throw new Exception("Select at least one recipient.");
                }
                $placeholders = implode(',', array_fill(0, count($recipient_ids), '?'));
                $stmt = $db->prepare("SELECT DISTINCT email FROM users WHERE id IN ($placeholders) AND email IS NOT NULL AND email != ''");
                $stmt->execute($recipient_ids);
                $recipients = $stmt->fetchAll(PDO::FETCH_COLUMN);
            } else {
                $role = $recipient_type === 'all_parents' ? 'parent' : 'teacher';
                $stmt = $db->prepare("SELECT DISTINCT email FROM users WHERE role = ? AND status = 'active' AND email IS NOT NULL AND email != ''");
                $stmt->execute([$role]);
                $recipients = $stmt->fetchAll(PDO::FETCH_COLUMN);
            }

            $recipients = array_values(array_unique(array_filter($recipients, function ($email) {
                return (bool)filter_var($email, FILTER_VALIDATE_EMAIL);
            })));
            if (!$recipients) {
                throw new Exception("No email addresses found for that selection.");
            }

            $body = '<div style="font-family:Arial,sans-serif;font-size:14px;line-height:1.6;color:#111">'
                  . nl2br(htmlspecialchars($message_text, ENT_QUOTES, 'UTF-8'))
                  . '</div>';

            $result = sendEmail($db, $recipients, $subject, $body);
            if (!$result['success']) {
                throw new Exception($result['message']);
            }

            $message = "Email sent to " . count($recipients) . " recipient(s).";
            $message_type = 'success';
        } catch (Exception $e) {
            $message = $e->getMessage();
            $message_type = 'error';
        }
    }
}

$parents = $db->query("
    SELECT u.id, u.username, u.email,
           GROUP_CONCAT(CONCAT(s.first_name, ' ', s.last_name) SEPARATOR ', ') as children
    FROM users u
    LEFT JOIN parents p ON p.user_id = u.id
    LEFT JOIN student_parents sp ON sp.parent_id = p.id
    LEFT JOIN students s ON sp.student_id = s.id
    WHERE u.role = 'parent'
    GROUP BY u.id
    ORDER BY u.username
")->fetchAll(PDO::FETCH_ASSOC);

$teachers = $db->query("
    SELECT u.id, u.username, u.email
    FROM users u
    WHERE u.role = 'teacher'
    ORDER BY u.username
")->fetchAll(PDO::FETCH_ASSOC);

$smtp_config = $db->query("SELECT * FROM api_settings WHERE api_type = 'email' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$smtp_data = $smtp_config ? (json_decode($smtp_config['api_key'], true) ?: []) : [];
$smtp_configured = !empty($smtp_data['smtp_host']) && !empty($smtp_data['smtp_password']);

$page_title = "Email";
include 'includes/header.php';
?>
<style>
.mail-head { display: flex; justify-content: space-between; align-items: flex-end; gap: 16px; flex-wrap: wrap; margin-bottom: 12px; }
.mail-head h2 { margin: 0 0 3px; font-size: 20px; font-weight: 600; color: var(--mono-text); }
.mail-head p { margin: 0; font-size: 12.5px; color: var(--mono-muted); }

body .card { background: var(--mono-surface) !important; border: 1px solid var(--mono-border) !important; border-radius: 10px !important; box-shadow: none !important; margin-bottom: 12px !important; }
.card-header { padding: 12px 14px; border-bottom: 1px solid var(--mono-border); display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; }
.card-title { font-size: 14px; font-weight: 600; color: var(--mono-text); margin: 0; }
.card-sub { font-size: 11.5px; color: var(--mono-muted); }
.card-body { padding: 14px; }
.card-footer { padding: 10px 14px; border-top: 1px solid var(--mono-border); display: flex; justify-content: flex-end; gap: 8px; }

.mail-tabs { display: flex; gap: 6px; margin-bottom: 12px; flex-wrap: wrap; }
.mail-tab { height: 30px; padding: 0 12px; display: inline-flex; align-items: center; gap: 6px; border: 1px solid var(--mono-border); border-radius: 6px; background: var(--mono-surface); color: var(--mono-text-2); font-family: inherit; font-size: 12px; font-weight: 500; cursor: pointer; }
.mail-tab .material-icons { font-size: 16px; }
.mail-tab:hover { background: var(--mono-hover); }
.mail-tab.active { background: var(--mono-solid); border-color: var(--mono-solid); color: var(--mono-on-solid); }
.tab-content { display: none; }
.tab-content.active { display: block; }

body .badge { display: inline-block; padding: 1px 8px; border-radius: 999px; font-size: 10px; font-weight: 600; letter-spacing: .4px; text-transform: uppercase; background: transparent !important; color: var(--mono-text-2) !important; border: 1px solid var(--mono-border) !important; }
body .badge.ok { color: var(--mono-text) !important; border-color: var(--mono-border-strong) !important; }
body .badge.off { border-style: dashed !important; }

.form-group { margin-bottom: 10px; }
.form-group label { display: block; margin-bottom: 4px; font-weight: 600; font-size: 10.5px; letter-spacing: .4px; text-transform: uppercase; color: var(--mono-muted); }
.form-group input, .form-group select, .form-group textarea { width: 100%; height: 34px; padding: 0 10px; border: 1px solid var(--mono-border); border-radius: 6px; font-family: inherit; font-size: 12.5px; background: var(--mono-surface); color: var(--mono-text); box-sizing: border-box; }
.form-group textarea { height: auto; min-height: 120px; padding: 9px 10px; resize: vertical; line-height: 1.5; }
.form-group input:focus, .form-group select:focus, .form-group textarea:focus { outline: none; border-color: var(--mono-border-strong); box-shadow: 0 0 0 2px var(--mono-ring); }
.form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 0 12px; }
.form-row-3 { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 0 12px; }
.field-hint { display: block; margin-top: 3px; font-size: 10.5px; color: var(--mono-muted); }
.counter { display: flex; justify-content: space-between; margin-top: 4px; font-size: 11px; color: var(--mono-muted); }

body .material-btn, body .mbtn { height: 30px; padding: 0 12px; display: inline-flex; align-items: center; justify-content: center; gap: 6px; font-family: inherit; font-size: 12px; font-weight: 500; border-radius: 6px; background: transparent; color: var(--mono-text); border: 1px solid var(--mono-border-strong); cursor: pointer; text-decoration: none; }
body .material-btn:hover, body .mbtn:hover { background: var(--mono-hover); }
body .material-btn .material-icons, body .mbtn .material-icons { font-size: 16px; }
body .material-btn.primary, body .mbtn.primary { background: var(--mono-solid) !important; color: var(--mono-on-solid) !important; border-color: var(--mono-solid) !important; }
body .mbtn.ghost { border-color: var(--mono-border) !important; }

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
    .form-row, .form-row-3 { grid-template-columns: 1fr; }
}
</style>

<?php if ($message): ?>
<div class="alert">
    <span class="material-icons"><?php echo $message_type === 'success' ? 'check_circle' : 'error'; ?></span>
    <span><?php echo htmlspecialchars($message); ?></span>
</div>
<?php endif; ?>

<div class="mail-head">
    <div>
        <h2>Email</h2>
        <p>Send email to parents and teachers</p>
    </div>
    <?php if (!$smtp_configured): ?>
        <a href="settings.php?tab=email" class="badge off" style="text-decoration:none;">
            SMTP not configured · Open Settings
        </a>
    <?php endif; ?>
</div>

<div>
    <form method="POST" class="card">
        <input type="hidden" name="action" value="send_email">
        <div class="card-header">
            <h3 class="card-title">New Email</h3>
            <span class="card-sub"><?php echo htmlspecialchars($smtp_data['from_email'] ?? 'No sender set'); ?></span>
        </div>
        <div class="card-body">
            <div class="form-row">
                <div class="form-group">
                    <label>Recipients *</label>
                    <select name="recipient_type" id="recipient_type" required onchange="toggleRecipientList()">
                        <option value="">Select recipients</option>
                        <option value="all_parents">All parents (<?php echo count($parents); ?>)</option>
                        <option value="all_teachers">All teachers (<?php echo count($teachers); ?>)</option>
                        <option value="specific">Specific people</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Subject *</label>
                    <input type="text" name="subject" required maxlength="150" placeholder="Email subject">
                </div>
            </div>

            <div id="specificRecipients" hidden>
                <div class="list-actions">
                    <button type="button" class="mbtn ghost" onclick="selectAllRecipients(true)">Select all</button>
                    <button type="button" class="mbtn ghost" onclick="selectAllRecipients(false)">Clear</button>
                </div>
                <div class="recipient-list">
                    <?php foreach ($parents as $parent): ?>
                    <label class="recipient-item">
                        <input type="checkbox" name="recipient_ids[]" value="<?php echo (int)$parent['id']; ?>">
                        <span>
                            <strong><?php echo htmlspecialchars($parent['username']); ?></strong>
                            <small><?php echo htmlspecialchars($parent['email'] ?: 'No email'); ?><?php echo $parent['children'] ? ' · ' . htmlspecialchars($parent['children']) : ''; ?></small>
                        </span>
                    </label>
                    <?php endforeach; ?>
                    <?php foreach ($teachers as $teacher): ?>
                    <label class="recipient-item">
                        <input type="checkbox" name="recipient_ids[]" value="<?php echo (int)$teacher['id']; ?>">
                        <span>
                            <strong><?php echo htmlspecialchars($teacher['username']); ?></strong>
                            <small><?php echo htmlspecialchars($teacher['email'] ?: 'No email'); ?></small>
                        </span>
                    </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="form-group" style="margin-top: 10px;">
                <label>Message *</label>
                <textarea name="message" id="mailMessage" required placeholder="Write the email message..." oninput="updateCounter()"></textarea>
                <div class="counter"><span><strong id="charCount">0</strong> characters</span><span>Plain text, line breaks are kept</span></div>
            </div>
        </div>
        <div class="card-footer">
            <button type="submit" class="material-btn primary">
                <span class="material-icons">send</span> Send Email
            </button>
        </div>
    </form>
</div>

<script>
function toggleRecipientList() {
    var type = document.getElementById('recipient_type').value;
    document.getElementById('specificRecipients').hidden = type !== 'specific';
}

function selectAllRecipients(checked) {
    document.querySelectorAll('#specificRecipients input[type="checkbox"]').forEach(function (cb) {
        cb.checked = checked;
    });
}

function updateCounter() {
    document.getElementById('charCount').textContent = document.getElementById('mailMessage').value.length;
}
</script>

<?php include 'includes/footer.php'; ?>
