<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

if (!$db) {
    die("Database connection failed!");
}

$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action'])) {
    switch ($_POST['action']) {
        case 'send_sms':
            $recipients = isset($_POST['recipients']) ? trim($_POST['recipients']) : '';
            $sms_message = isset($_POST['sms_message']) ? trim($_POST['sms_message']) : '';
            $recipient_type = isset($_POST['recipient_type']) ? sanitize($_POST['recipient_type']) : 'manual';
            $selected_grade = isset($_POST['selected_grade']) ? sanitize($_POST['selected_grade']) : '';
            $selected_stream = isset($_POST['selected_stream']) ? sanitize($_POST['selected_stream']) : '';

            if ($sms_message === '') {
                $message = "Please write a message.";
                $message_type = 'error';
                break;
            }

            if ($recipient_type === 'manual' && $recipients === '') {
                $message = "Please enter at least one phone number.";
                $message_type = 'error';
                break;
            }

            if ($recipient_type === 'students_by_grade' && $selected_grade === '') {
                $message = "Please select a grade.";
                $message_type = 'error';
                break;
            }

            if ($recipient_type === 'students_by_stream' && $selected_stream === '') {
                $message = "Please select a stream.";
                $message_type = 'error';
                break;
            }

            try {
                require_once 'includes/sms_helper.php';

                $phone_numbers = [];

                if ($recipient_type === 'manual') {
                    foreach (explode(',', $recipients) as $number) {
                        $formatted = BlessedTextsSMS::formatPhoneNumber(trim($number));
                        if ($formatted !== '') {
                            $phone_numbers[] = $formatted;
                        }
                    }
                } else {
                    switch ($recipient_type) {
                        case 'all_teachers':
                            $stmt = $db->query("SELECT t.phone FROM teachers t JOIN users u ON t.user_id = u.id WHERE u.status = 'active' AND t.phone IS NOT NULL AND t.phone != ''");
                            break;
                        case 'all_parents':
                            $stmt = $db->query("SELECT p.phone FROM parents p JOIN users u ON p.user_id = u.id WHERE u.status = 'active' AND p.phone IS NOT NULL AND p.phone != ''");
                            break;
                        case 'all_staff':
                            $stmt = $db->query("
                                SELECT u.phone FROM users u WHERE u.role IN ('teacher', 'admin', 'super_admin') AND u.status = 'active' AND u.phone IS NOT NULL AND u.phone != ''
                                UNION
                                SELECT t.phone FROM teachers t JOIN users u ON t.user_id = u.id WHERE u.status = 'active' AND t.phone IS NOT NULL AND t.phone != ''
                            ");
                            break;
                        case 'students_by_grade':
                            $query = "
                                SELECT DISTINCT p.phone
                                FROM students s
                                JOIN classes c ON s.class_id = c.id
                                JOIN student_parents sp ON s.id = sp.student_id
                                JOIN parents p ON sp.parent_id = p.id
                                JOIN users u ON p.user_id = u.id
                                WHERE s.status = 'active'
                                AND u.status = 'active'
                                AND p.phone IS NOT NULL
                                AND p.phone != ''
                                AND c.grade_level = ?
                            ";
                            $params = [$selected_grade];
                            if ($selected_stream !== '' && $selected_stream !== 'all') {
                                $query .= " AND c.stream_name = ?";
                                $params[] = $selected_stream;
                            }
                            $stmt = $db->prepare($query);
                            $stmt->execute($params);
                            break;
                        case 'students_by_stream':
                            $stmt = $db->prepare("
                                SELECT DISTINCT p.phone
                                FROM students s
                                JOIN classes c ON s.class_id = c.id
                                JOIN student_parents sp ON s.id = sp.student_id
                                JOIN parents p ON sp.parent_id = p.id
                                JOIN users u ON p.user_id = u.id
                                WHERE s.status = 'active'
                                AND u.status = 'active'
                                AND p.phone IS NOT NULL
                                AND p.phone != ''
                                AND c.stream_name = ?
                            ");
                            $stmt->execute([$selected_stream]);
                            break;
                        default:
                            $stmt = null;
                    }

                    if (!empty($stmt)) {
                        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $phone) {
                            $formatted = BlessedTextsSMS::formatPhoneNumber($phone);
                            if ($formatted !== '') {
                                $phone_numbers[] = $formatted;
                            }
                        }
                    }
                }

                $phone_numbers = array_values(array_unique($phone_numbers));

                if (empty($phone_numbers)) {
                    $message = "No valid phone numbers found for that selection.";
                    $message_type = 'error';
                    break;
                }

                require_once 'includes/sms_wrapper.php';
                $result = sendSMSWithBalance($db, $_SESSION['user_id'], $phone_numbers, $sms_message);

                if ($result['success']) {
                    $stmt = $db->prepare("INSERT INTO sms_logs (recipient_type, recipients_count, message, status, cost, sent_at) VALUES (?, ?, ?, 'sent', ?, NOW())");
                    $stmt->execute([$recipient_type, count($phone_numbers), $sms_message, $result['cost'] ?? 0]);

                    $message = $result['message'] . '.';
                    if (($result['mode'] ?? 'system') === 'system') {
                        $message .= ' Credits left: ' . $result['school_balance'] . '.';
                    }
                    $message_type = 'success';
                } else {
                    $message = $result['error'];
                    $message_type = 'error';
                }
            } catch (Exception $e) {
                $message = "Error sending SMS: " . $e->getMessage();
                $message_type = 'error';
            }
            break;
    }
}

$sms_settings = [];
try {
    $stmt = $db->prepare("SELECT * FROM api_settings WHERE api_type = 'sms' LIMIT 1");
    $stmt->execute();
    $sms_settings = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
} catch (Exception $e) {
}

$sms_mode = (($sms_settings['sms_mode'] ?? 'system') === 'own') ? 'own' : 'system';
$system_configured = !empty($sms_settings['api_key']);
$own_api_key_session = $_SESSION['own_sms_api_key'] ?? '';
if ($own_api_key_session === '') {
    $own_api_key_session = (string)($sms_settings['own_api_key'] ?? '');
}
$own_configured = $own_api_key_session !== '';
$sms_ready = ($sms_mode === 'own' && $own_configured) || ($sms_mode === 'system' && $system_configured);

require_once 'includes/sms_credit_functions.php';
$school_sms_balance = getSchoolSMSBalance($db);

$provider_shown = $sms_mode === 'own'
    ? ($sms_settings['own_provider'] ?: 'Own provider')
    : 'System credits';

$sms_logs = [];
try {
    $stmt = $db->query("SELECT * FROM sms_logs ORDER BY sent_at DESC LIMIT 10");
    $sms_logs = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
}

$stats = ['teachers' => 0, 'parents' => 0, 'students' => 0, 'staff' => 0];
try {
    $stats['teachers'] = (int)$db->query("SELECT COUNT(*) FROM users WHERE role = 'teacher' AND status = 'active'")->fetchColumn();
    $stats['parents'] = (int)$db->query("SELECT COUNT(*) FROM users WHERE role = 'parent' AND status = 'active'")->fetchColumn();
    $stats['students'] = (int)$db->query("SELECT COUNT(*) FROM students WHERE status = 'active'")->fetchColumn();
    $stats['staff'] = (int)$db->query("SELECT COUNT(*) FROM users WHERE status = 'active' AND role NOT IN ('parent', 'student')")->fetchColumn();
} catch (Exception $e) {
}

$grades = [];
$streams = [];
$grade_stream_stats = [];
try {
    // NOTE: PostgreSQL rejects "SELECT DISTINCT grade_name ... ORDER BY grade_number"
    // because the ORDER BY expression is not in the select list. Group by both so the
    // query is valid on PostgreSQL *and* MySQL.
    $grades = $db->query("SELECT grade_name FROM cbc_grades GROUP BY grade_name, grade_number ORDER BY grade_number")->fetchAll(PDO::FETCH_COLUMN);
    $streams = $db->query("SELECT stream_name FROM classes WHERE stream_name IS NOT NULL AND stream_name != '' GROUP BY stream_name ORDER BY stream_name")->fetchAll(PDO::FETCH_COLUMN);
    $grade_stream_stats = $db->query("
        SELECT c.grade_level, c.stream_name, COUNT(s.id) as student_count
        FROM classes c
        LEFT JOIN students s ON c.id = s.class_id AND s.status = 'active'
        LEFT JOIN student_parents sp ON s.id = sp.student_id
        LEFT JOIN parents p ON sp.parent_id = p.id
        WHERE p.phone IS NOT NULL AND p.phone != ''
        GROUP BY c.grade_level, c.stream_name
        ORDER BY c.grade_level, c.stream_name
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
}

$recipient_labels = [
    'all_parents' => 'Parents',
    'all_teachers' => 'Teachers',
    'all_staff' => 'Staff',
    'students_by_grade' => 'Grade',
    'students_by_stream' => 'Stream',
    'manual' => 'Manual',
];

$page_title = "SMS";
include 'includes/header.php';
?>
<style>
.sms-head { display: flex; justify-content: space-between; align-items: flex-end; gap: 16px; flex-wrap: wrap; margin-bottom: 12px; }
.sms-head h2 { margin: 0 0 3px; font-size: 20px; font-weight: 600; color: var(--mono-text); }
.sms-head p { margin: 0; font-size: 12.5px; color: var(--mono-muted); }
.sms-pills { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
.sms-pill { min-width: 70px; padding: 6px 10px; background: var(--mono-surface); border: 1px solid var(--mono-border); border-radius: 8px; }
.sms-pill b { display: block; font-size: 15px; font-weight: 600; color: var(--mono-text); line-height: 1.2; }
.sms-pill span { font-size: 9.5px; font-weight: 600; letter-spacing: .4px; text-transform: uppercase; color: var(--mono-muted); }

body .card { background: var(--mono-surface) !important; border: 1px solid var(--mono-border) !important; border-radius: 10px !important; box-shadow: none !important; margin-bottom: 12px !important; }
.card-header { padding: 12px 14px; border-bottom: 1px solid var(--mono-border); display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; }
.card-title { font-size: 14px; font-weight: 600; color: var(--mono-text); margin: 0; }
.card-sub { font-size: 11.5px; color: var(--mono-muted); }
.card-footer { padding: 10px 14px; border-top: 1px solid var(--mono-border); display: flex; justify-content: space-between; align-items: center; gap: 8px; }
.sms-pad { padding: 14px; }

.sms-grid { display: grid; grid-template-columns: minmax(0, 1fr); gap: 12px; align-items: start; }

.field { margin-bottom: 12px; }
.field > label { display: block; margin-bottom: 5px; font-weight: 600; font-size: 10.5px; letter-spacing: .4px; text-transform: uppercase; color: var(--mono-muted); }
.field select, .field input[type="text"], .field input[type="tel"], .field input[type="password"], .field input[type="url"], .field textarea {
    width: 100%; height: 34px; padding: 0 10px; border: 1px solid var(--mono-border); border-radius: 6px;
    font-family: inherit; font-size: 12.5px; background: var(--mono-surface); color: var(--mono-text); box-sizing: border-box;
}
.field textarea { height: auto; min-height: 96px; padding: 9px 10px; resize: vertical; line-height: 1.5; }
.field select:focus, .field input:focus, .field textarea:focus { outline: none; border-color: var(--mono-border-strong); box-shadow: 0 0 0 2px var(--mono-ring); }

.recipient-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 6px; }
.recipient-option { display: flex; align-items: center; gap: 8px; padding: 8px 10px; border: 1px solid var(--mono-border); border-radius: 8px; cursor: pointer; font-size: 12px; color: var(--mono-text); }
.recipient-option:hover { background: var(--mono-hover); }
.recipient-option input { accent-color: var(--mono-solid); margin: 0; }
.recipient-option small { margin-left: auto; font-size: 11px; color: var(--mono-muted); }
.recipient-option:has(input:checked) { border-color: var(--mono-border-strong); background: var(--mono-surface-2); }

.context { border: 1px dashed var(--mono-border); border-radius: 8px; padding: 10px; margin-top: 8px; }
.context[hidden] { display: none; }
.context-row { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
.context select { width: 100%; height: 32px; padding: 0 8px; border: 1px solid var(--mono-border); border-radius: 6px; background: var(--mono-surface); color: var(--mono-text); font-family: inherit; font-size: 12px; box-sizing: border-box; }
.preview { margin-top: 7px; font-size: 11.5px; color: var(--mono-muted); }
.preview strong { color: var(--mono-text); }

.recipient-list-wrap { margin-top: 8px; border: 1px solid var(--mono-border); border-radius: 8px; overflow: hidden; }
.recipient-list-head { display: flex; justify-content: space-between; align-items: center; gap: 8px; padding: 7px 10px; background: var(--mono-surface-2); font-size: 11.5px; color: var(--mono-muted); }
.recipient-list-head strong { color: var(--mono-text); font-weight: 600; }
.recipient-list { max-height: 220px; overflow-y: auto; }
.recipient-list[hidden] { display: none; }
.recipient-item { display: grid; grid-template-columns: minmax(0, 1fr) auto auto; align-items: center; gap: 10px; padding: 7px 10px; border-top: 1px solid var(--mono-border); font-size: 12.5px; color: var(--mono-text); }
.recipient-item:hover { background: var(--mono-hover); }
.recipient-item:first-child { border-top: none; }
.recipient-name { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.recipient-meta { font-size: 10px; font-weight: 600; letter-spacing: .4px; text-transform: uppercase; color: var(--mono-muted); border: 1px solid var(--mono-border); border-radius: 999px; padding: 1px 7px; }
.recipient-phone { font-variant-numeric: tabular-nums; color: var(--mono-text-2); }
.recipient-empty { padding: 14px 10px; font-size: 12px; color: var(--mono-muted); text-align: center; }

.counter { display: flex; justify-content: space-between; margin-top: 5px; font-size: 11px; color: var(--mono-muted); }
.counter strong { color: var(--mono-text); font-weight: 600; }

body .material-btn, body .mbtn { height: 30px; padding: 0 12px; display: inline-flex; align-items: center; justify-content: center; gap: 6px; font-family: inherit; font-size: 12px; font-weight: 500; border-radius: 6px; background: transparent; color: var(--mono-text); border: 1px solid var(--mono-border-strong); cursor: pointer; text-decoration: none; }
body .material-btn:hover, body .mbtn:hover { background: var(--mono-hover); }
body .material-btn .mi, body .mbtn .mi { font-size: 16px; }
body .material-btn.primary, body .mbtn.primary { background: var(--mono-solid) !important; color: var(--mono-on-solid) !important; border-color: var(--mono-solid) !important; }
body .mbtn.ghost { border-color: var(--mono-border) !important; }

.deliver-row { display: flex; justify-content: space-between; align-items: center; gap: 10px; padding: 8px 0; border-bottom: 1px solid var(--mono-border); font-size: 12.5px; color: var(--mono-text); }
.deliver-row:last-child { border-bottom: none; }
.deliver-row span:first-child { font-size: 10.5px; font-weight: 600; letter-spacing: .4px; text-transform: uppercase; color: var(--mono-muted); }
.hint { margin: 10px 0 0; font-size: 11.5px; line-height: 1.5; color: var(--mono-muted); }
.dot { display: inline-block; width: 6px; height: 6px; border-radius: 50%; background: var(--mono-border-strong); margin-right: 5px; vertical-align: middle; }

body .sms-table { width: 100%; border-collapse: collapse; }
body .sms-table th { background: var(--mono-surface-2) !important; padding: 8px 12px; text-align: left; font-weight: 600; font-size: 10.5px; letter-spacing: .4px; text-transform: uppercase; color: var(--mono-muted) !important; border-bottom: 1px solid var(--mono-border) !important; }
body .sms-table td { padding: 8px 12px; border-bottom: 1px solid var(--mono-border) !important; font-size: 12.5px; color: var(--mono-text); vertical-align: middle; }
body .sms-table tbody tr:hover { background: var(--mono-hover) !important; }
body .sms-table td[colspan] { text-align: center; color: var(--mono-muted) !important; padding: 22px 12px; }
.table-container { overflow-x: auto; }

body .badge { display: inline-block; padding: 1px 8px; border-radius: 999px; font-size: 10px; font-weight: 600; letter-spacing: .4px; text-transform: uppercase; background: transparent !important; color: var(--mono-text-2) !important; border: 1px solid var(--mono-border) !important; }
body .badge.sent { color: var(--mono-text) !important; border-color: var(--mono-border-strong) !important; }
body .badge.failed { border-style: dashed !important; }

.alert { padding: 10px 12px; border-radius: 8px; margin-bottom: 12px; display: flex; align-items: center; gap: 8px; font-size: 12.5px; background: var(--mono-surface-2) !important; color: var(--mono-text) !important; border: 1px solid var(--mono-border) !important; border-left: 3px solid var(--mono-border-strong) !important; }
.alert .mi { font-size: 16px; }

.modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0, 0, 0, .45); z-index: 1000; align-items: center; justify-content: center; padding: 16px; }
.modal.show { display: flex; }
body .modal-content { background: var(--mono-surface) !important; border: 1px solid var(--mono-border) !important; border-radius: 10px !important; box-shadow: var(--mono-shadow); width: 90%; max-width: 480px; max-height: 90vh; overflow-y: auto; padding: 0 !important; }
.modal-header { padding: 12px 14px; border-bottom: 1px solid var(--mono-border); display: flex; justify-content: space-between; align-items: center; }
.modal-title { font-size: 14px; font-weight: 600; color: var(--mono-text); margin: 0; }
.modal-body { padding: 14px; }
.modal-footer { padding: 10px 14px; border-top: 1px solid var(--mono-border); display: flex; justify-content: flex-end; gap: 8px; }
.close-btn { display: flex; align-items: center; justify-content: center; width: 26px; height: 26px; padding: 0; background: none; border: none; border-radius: 6px; color: var(--mono-text-2); cursor: pointer; }
.close-btn:hover { background: var(--mono-hover); }
.close-btn .mi { font-size: 17px; }

.mode-tabs { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-bottom: 12px; }
.mode-card { display: flex; gap: 8px; align-items: flex-start; padding: 10px; border: 1px solid var(--mono-border); border-radius: 8px; cursor: pointer; }
.mode-card:has(input:checked) { border-color: var(--mono-border-strong); background: var(--mono-surface-2); }
.mode-card input { accent-color: var(--mono-solid); margin-top: 2px; }
.mode-card strong { display: block; font-size: 12px; font-weight: 600; color: var(--mono-text); }
.mode-card small { display: block; margin-top: 2px; font-size: 11px; line-height: 1.35; color: var(--mono-muted); }
.mode-panel[hidden] { display: none; }
.test-sms { margin-top: 16px; padding-top: 14px; border-top: 1px solid var(--mono-border); }

@media (max-width: 900px) {
    .sms-grid { grid-template-columns: 1fr; }
}
@media (max-width: 560px) {
    .recipient-grid, .context-row, .mode-tabs { grid-template-columns: 1fr; }
}
</style>

<?php if ($message): ?>
<div class="alert">
    <span class="mi <?php echo 'mi-' . ($message_type === 'success' ? 'check_circle' : 'error'); ?>"></span>
    <span><?php echo htmlspecialchars($message); ?></span>
</div>
<?php endif; ?>

<div class="sms-head">
    <div>
        <h2>SMS</h2>
        <p>Send messages to parents, teachers and staff</p>
    </div>
    <div class="sms-pills">
        <div class="sms-pill"><b><?php echo $stats['teachers']; ?></b><span>Teachers</span></div>
        <div class="sms-pill"><b><?php echo $stats['parents']; ?></b><span>Parents</span></div>
        <div class="sms-pill"><b><?php echo $stats['students']; ?></b><span>Students</span></div>
    </div>
</div>

<div class="sms-grid">
    <div>
        <form method="POST" class="card">
            <input type="hidden" name="action" value="send_sms">
            <div class="card-header">
                <h3 class="card-title">New Message</h3>
                <span class="card-sub"><span id="previewCount">0</span> recipients</span>
            </div>
            <div class="sms-pad">
                <div class="field">
                    <label>Send to</label>
                    <div class="recipient-grid">
                        <label class="recipient-option"><input type="radio" name="recipient_type" value="all_parents" checked onchange="refreshRecipients()"> Parents <small><?php echo $stats['parents']; ?></small></label>
                        <label class="recipient-option"><input type="radio" name="recipient_type" value="all_teachers" onchange="refreshRecipients()"> Teachers <small><?php echo $stats['teachers']; ?></small></label>
                        <label class="recipient-option"><input type="radio" name="recipient_type" value="all_staff" onchange="refreshRecipients()"> All staff <small><?php echo $stats['staff']; ?></small></label>
                        <label class="recipient-option"><input type="radio" name="recipient_type" value="students_by_grade" onchange="refreshRecipients()"> By grade</label>
                        <label class="recipient-option"><input type="radio" name="recipient_type" value="students_by_stream" onchange="refreshRecipients()"> By stream</label>
                        <label class="recipient-option"><input type="radio" name="recipient_type" value="manual" onchange="refreshRecipients()"> Manual</label>
                    </div>
                </div>

                <div id="gradeContext" class="context" hidden>
                    <div class="context-row">
                        <select name="selected_grade" id="gradeSelect" onchange="refreshRecipients()">
                            <option value="">Select grade</option>
                            <?php foreach ($grades as $grade): ?>
                            <option value="<?php echo htmlspecialchars($grade); ?>"><?php echo htmlspecialchars($grade); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <select id="gradeStreamSelect" onchange="refreshRecipients()">
                            <option value="all">All streams</option>
                            <?php foreach ($streams as $stream): ?>
                            <option value="<?php echo htmlspecialchars($stream); ?>"><?php echo htmlspecialchars($stream); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="preview" id="gradePreview">Parents with a phone number in the selected grade.</div>
                </div>

                <div id="streamContext" class="context" hidden>
                    <select id="streamSelect">
                        <option value="">Select stream</option>
                        <?php foreach ($streams as $stream): ?>
                        <option value="<?php echo htmlspecialchars($stream); ?>"><?php echo htmlspecialchars($stream); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="preview" id="streamPreview">Parents with a phone number in the selected stream.</div>
                </div>

                <div id="manualContext" class="context" hidden>
                    <input type="text" name="recipients" id="manualRecipients" placeholder="0712345678, 0723456789" style="width:100%;height:32px;padding:0 10px;border:1px solid var(--mono-border);border-radius:6px;background:var(--mono-surface);color:var(--mono-text);font-family:inherit;font-size:12.5px;box-sizing:border-box;">
                    <div class="preview">Separate numbers with commas.</div>
                </div>

                <input type="hidden" name="selected_stream" id="selectedStreamField" value="">

                <div class="recipient-list-wrap">
                    <div class="recipient-list-head">
                        <span><strong id="recipientListCount">0</strong> recipient(s) will receive this message</span>
                        <button type="button" class="mbtn ghost" id="recipientToggle" onclick="toggleRecipientList()">Hide list</button>
                    </div>
                    <div class="recipient-list" id="recipientList">
                        <div class="recipient-empty">Loading recipients...</div>
                    </div>
                </div>

                <div class="field" style="margin-top: 12px;">
                    <label>Message</label>
                    <textarea name="sms_message" id="smsMessage" maxlength="160" placeholder="Type your message..." oninput="updateCounter()" required></textarea>
                    <div class="counter"><span><strong id="charCount">0</strong>/160 characters</span><span><strong id="smsParts">1</strong> SMS per recipient</span></div>
                </div>
            </div>
            <div class="card-footer">
                <span class="card-sub">
                    <?php if (!$sms_ready): ?>
                        SMS gateway not active — configure in <a href="settings?tab=sms" style="color:inherit;font-weight:600;">Settings</a>
                    <?php elseif ($sms_mode === 'own'): ?>
                        Sending through <?php echo htmlspecialchars($provider_shown); ?>
                    <?php else: ?>
                        <?php echo (int)$school_sms_balance; ?> credit(s) available
                    <?php endif; ?>
                </span>
                <button type="submit" class="material-btn primary">
                    <span class="mi mi-send"></span> Send Message
                </button>
            </div>
        </form>

        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Recent Messages</h3>
                <span class="card-sub">Last 10</span>
            </div>
            <div class="table-container">
                <table class="sms-table">
                    <thead>
                        <tr>
                            <th>Sent</th>
                            <th>To</th>
                            <th>Message</th>
                            <th>Recipients</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($sms_logs)): ?>
                        <tr><td colspan="5">No messages sent yet.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($sms_logs as $log): ?>
                        <tr>
                            <td><?php echo !empty($log['sent_at']) ? date('d M H:i', strtotime($log['sent_at'])) : '-'; ?></td>
                            <td><?php echo htmlspecialchars($recipient_labels[$log['recipient_type']] ?? ucfirst(str_replace('_', ' ', (string)$log['recipient_type']))); ?></td>
                            <td><?php echo htmlspecialchars(mb_strimwidth((string)$log['message'], 0, 70, '...')); ?></td>
                            <td><?php echo (int)($log['recipients_count'] ?? 0); ?></td>
                            <td><span class="badge <?php echo htmlspecialchars((string)$log['status']); ?>"><?php echo htmlspecialchars(ucfirst((string)$log['status'])); ?></span></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
var gradeStreamStats = <?php echo json_encode($grade_stream_stats); ?>;
var recipientCounts = {
    all_parents: <?php echo (int)$stats['parents']; ?>,
    all_teachers: <?php echo (int)$stats['teachers']; ?>,
    all_staff: <?php echo (int)$stats['staff']; ?>
};

function currentType() {
    var checked = document.querySelector('input[name="recipient_type"]:checked');
    return checked ? checked.value : 'manual';
}

function sumForGrade(grade, stream) {
    var total = 0;
    gradeStreamStats.forEach(function (row) {
        if (String(row.grade_level) !== String(grade)) return;
        if (stream && stream !== 'all' && row.stream_name !== stream) return;
        total += parseInt(row.student_count, 10) || 0;
    });
    return total;
}

function sumForStream(stream) {
    var total = 0;
    gradeStreamStats.forEach(function (row) {
        if (row.stream_name === stream) total += parseInt(row.student_count, 10) || 0;
    });
    return total;
}

function refreshRecipients() {
    var type = currentType();
    var gradeContext = document.getElementById('gradeContext');
    var streamContext = document.getElementById('streamContext');
    var manualContext = document.getElementById('manualContext');
    gradeContext.hidden = type !== 'students_by_grade';
    streamContext.hidden = type !== 'students_by_stream';
    manualContext.hidden = type !== 'manual';
    syncStreamField();

    var count = recipientCounts[type] || 0;
    var preview = document.getElementById('previewCount');

    if (type === 'students_by_grade') {
        var grade = document.getElementById('gradeSelect').value;
        var stream = document.getElementById('gradeStreamSelect').value;
        count = grade ? sumForGrade(grade, stream) : 0;
        document.getElementById('gradePreview').innerHTML = grade
            ? 'Parents with a phone number: <strong>' + count + '</strong>'
            : 'Select a grade to see the number of parents.';
    } else if (type === 'students_by_stream') {
        var chosen = document.getElementById('streamSelect').value;
        count = chosen ? sumForStream(chosen) : 0;
        document.getElementById('streamPreview').innerHTML = chosen
            ? 'Parents with a phone number: <strong>' + count + '</strong>'
            : 'Select a stream to see the number of parents.';
    } else if (type === 'manual') {
        var raw = document.getElementById('manualRecipients').value;
        count = raw.split(',').filter(function (part) { return part.trim() !== ''; }).length;
    }

    preview.textContent = count;
    loadRecipients();
}

/* --- recipient list preview --- */
var recipientFetchToken = 0;

function escapeHtml(value) {
    return String(value == null ? '' : value)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
}

function toggleRecipientList() {
    var list = document.getElementById('recipientList');
    list.hidden = !list.hidden;
    document.getElementById('recipientToggle').textContent = list.hidden ? 'Show list' : 'Hide list';
}

function recipientListUrl() {
    var type = currentType();
    var params = new URLSearchParams();
    params.set('recipient_type', type);
    if (type === 'students_by_grade') {
        params.set('grade', document.getElementById('gradeSelect').value);
        params.set('stream', document.getElementById('gradeStreamSelect').value);
    } else if (type === 'students_by_stream') {
        params.set('stream', document.getElementById('streamSelect').value);
    }
    return 'ajax/get_sms_recipients.php?' + params.toString();
}

function renderRecipientList(count, recipients) {
    var box = document.getElementById('recipientList');
    document.getElementById('recipientListCount').textContent = count;
    document.getElementById('previewCount').textContent = count;

    if (!recipients || !recipients.length) {
        box.innerHTML = '<div class="recipient-empty">No recipients with a phone number for this selection.</div>';
        return;
    }

    var html = '';
    recipients.forEach(function (r) {
        html += '<div class="recipient-item">'
             +  '<span class="recipient-name">' + escapeHtml(r.name) + '</span>'
             +  '<span class="recipient-meta">' + escapeHtml(r.label || '') + '</span>'
             +  '<span class="recipient-phone">' + escapeHtml(r.phone) + '</span>'
             +  '</div>';
    });
    box.innerHTML = html;
}

function loadRecipients() {
    var type = currentType();
    var box = document.getElementById('recipientList');

    if (type === 'manual') {
        var raw = document.getElementById('manualRecipients').value;
        var numbers = raw.split(',').map(function (part) { return part.trim(); }).filter(function (part) { return part !== ''; });
        renderRecipientList(numbers.length, numbers.map(function (number) {
            return { name: number, phone: 'Manual entry', label: 'Manual' };
        }));
        return;
    }

    if ((type === 'students_by_grade' && !document.getElementById('gradeSelect').value) ||
        (type === 'students_by_stream' && !document.getElementById('streamSelect').value)) {
        renderRecipientList(0, []);
        return;
    }

    var token = ++recipientFetchToken;
    box.innerHTML = '<div class="recipient-empty">Loading recipients...</div>';
    fetch(recipientListUrl(), { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function (res) { return res.json(); })
        .then(function (data) {
            if (token !== recipientFetchToken) return;
            if (data.error) {
                box.innerHTML = '<div class="recipient-empty">' + escapeHtml(data.error) + '</div>';
                return;
            }
            renderRecipientList(data.count || 0, data.recipients || []);
        })
        .catch(function () {
            if (token !== recipientFetchToken) return;
            box.innerHTML = '<div class="recipient-empty">Could not load recipients.</div>';
        });
}

function syncStreamField() {
    var type = currentType();
    var field = document.getElementById('selectedStreamField');
    if (type === 'students_by_stream') {
        field.value = document.getElementById('streamSelect').value;
    } else if (type === 'students_by_grade') {
        var value = document.getElementById('gradeStreamSelect').value;
        field.value = value === 'all' ? '' : value;
    } else {
        field.value = '';
    }
}

function updateCounter() {
    var value = document.getElementById('smsMessage').value;
    document.getElementById('charCount').textContent = value.length;
    document.getElementById('smsParts').textContent = Math.max(1, Math.ceil(value.length / 160));
}

document.getElementById('manualRecipients').addEventListener('input', refreshRecipients);
document.getElementById('streamSelect').addEventListener('change', refreshRecipients);
document.addEventListener('DOMContentLoaded', function () {
    refreshRecipients();
});
</script>

<?php include 'includes/footer.php'; ?>
