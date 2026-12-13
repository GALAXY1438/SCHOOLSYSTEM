<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();
if (!$db) die("Database connection failed!");

$student_id = (int)($_GET['student_id'] ?? 0);
$message_text = '';
$message_type = '';

// ── Load student + parent phone ──────────────────────────────────────────────
$student = null;
$parent_phone = '';
$parent_name  = '';

if ($student_id > 0) {
    $stmt = $db->prepare("
        SELECT s.id, s.first_name, s.last_name, s.admission_number,
               c.class_name,
               u.phone AS parent_phone, u.full_name AS parent_name
        FROM students s
        LEFT JOIN classes c ON s.class_id = c.id
        LEFT JOIN student_parents sp ON s.id = sp.student_id
        LEFT JOIN parents p ON sp.parent_id = p.id
        LEFT JOIN users u ON p.user_id = u.id
        WHERE s.id = ?
        LIMIT 1
    ");
    $stmt->execute([$student_id]);
    $student = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($student) {
        $parent_phone = $student['parent_phone'] ?? '';
        $parent_name  = $student['parent_name']  ?? '';
    }
}

// ── Handle SMS send ──────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'send_sms') {

    $recipients  = trim($_POST['recipients']   ?? '');
    $sms_message = trim($_POST['sms_message']  ?? '');

    if (empty($recipients) || empty($sms_message)) {
        $message_text = "Phone number and message are required.";
        $message_type = 'error';
    } else {
        try {
            require_once 'includes/sms_wrapper.php';

            // Get API settings
            $stmt = $db->prepare("SELECT * FROM api_settings WHERE api_type = 'sms' LIMIT 1");
            $stmt->execute();
            $sms_settings = $stmt->fetch(PDO::FETCH_ASSOC);

            $own_mode = $sms_settings ? (sms_delivery_mode($sms_settings) === 'own') : false;

            if ($own_mode) {
                $own_key = $_SESSION['own_sms_api_key'] ?? ($sms_settings['own_api_key'] ?? '');
                if ($own_key === '') {
                    $message_text = "Your own SMS provider is not configured. Add your API key in SMS settings.";
                    $message_type = 'error';
                }
            } elseif (!$sms_settings || empty($sms_settings['api_key'])) {
                $message_text = "SMS API not configured. Please configure SMS settings first.";
                $message_type = 'error';
            } elseif (getSchoolSMSBalance($db) <= 0) {
                $message_text = "Insufficient SMS credits. Please recharge your balance.";
                $message_type = 'error';
            } else {
                $phones = array_filter(array_map('trim', explode(',', $recipients)));
                $sent   = 0;
                $failed = 0;

                foreach ($phones as $phone) {
                    $result = sendSingleSMSWithBalance($db, $_SESSION['user_id'] ?? null, $phone, $sms_message);
                    if ($result['success']) {
                        $sent++;
                    } else {
                        $failed++;
                    }
                }

                // Log
                if ($sent > 0) {
                    $db->prepare("
                        INSERT INTO sms_logs (recipient_type, recipients_count, message, status, cost, sent_at)
                        VALUES ('individual', ?, ?, 'sent', ?, NOW())
                    ")->execute([$sent, $sms_message, $sent]);
                }

                $message_text = "SMS sent to {$sent} recipient(s).";
                if ($own_mode) {
                    $message_text .= " Sent via your own provider.";
                } else {
                    $message_text .= " Remaining balance: " . getSchoolSMSBalance($db);
                }
                if ($failed > 0) $message_text .= " {$failed} failed.";
                $message_type = $sent > 0 ? 'success' : 'error';
            }
        } catch (Exception $e) {
            $message_text = "Error sending SMS: " . $e->getMessage();
            $message_type = 'error';
        }
    }
}

// SMS balance
require_once 'includes/sms_credit_functions.php';
$sms_balance = getSchoolSMSBalance($db);

$page_title    = "Send Message" . ($student ? " — " . htmlspecialchars($student['first_name'] . ' ' . $student['last_name']) : "");
$show_back_button = true;
$back_url         = 'students.php';
include 'includes/header.php';
?>

<style>
.composer-wrap {
    max-width: 680px;
    margin: 32px auto;
    padding: 0 16px;
}

.composer-card {
    background: white;
    border-radius: 8px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
    overflow: hidden;
}

.composer-header {
    background: linear-gradient(135deg, #1976d2 0%, #1565c0 100%);
    padding: 24px 28px;
    color: white;
    display: flex;
    align-items: center;
    gap: 16px;
}

.composer-header .material-icons { font-size: 36px; opacity: .9; }

.composer-header h2 { margin: 0; font-size: 20px; font-weight: 500; }
.composer-header p  { margin: 4px 0 0; font-size: 13px; opacity: .85; }

.student-info-bar {
    background: #e3f2fd;
    border-bottom: 1px solid #bbdefb;
    padding: 14px 28px;
    display: flex;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
}

.student-avatar {
    width: 42px; height: 42px;
    border-radius: 50%;
    background: #1976d2;
    color: white;
    display: flex; align-items: center; justify-content: center;
    font-weight: 700; font-size: 17px;
    flex-shrink: 0;
}

.student-meta strong { font-size: 15px; color: #202124; }
.student-meta span   { font-size: 12px; color: #5f6368; display: block; margin-top: 2px; }

.balance-pill {
    margin-left: auto;
    background: white;
    border: 1px solid #90caf9;
    border-radius: 20px;
    padding: 6px 14px;
    font-size: 13px;
    font-weight: 500;
    color: #1976d2;
    display: flex; align-items: center; gap: 5px;
}

.composer-body { padding: 28px; }

.form-group { margin-bottom: 20px; }

.form-group label {
    display: block;
    font-size: 12px;
    font-weight: 600;
    color: #5f6368;
    text-transform: uppercase;
    letter-spacing: .5px;
    margin-bottom: 7px;
}

.form-control {
    width: 100%;
    padding: 12px 14px;
    border: 1px solid #dadce0;
    border-radius: 4px;
    font-size: 14px;
    font-family: 'Roboto', sans-serif;
    background: #fafafa;
    box-sizing: border-box;
    transition: border-color .2s, box-shadow .2s;
}

.form-control:focus {
    outline: none;
    border-color: #1976d2;
    background: white;
    box-shadow: 0 0 0 3px rgba(25,118,210,.12);
}

textarea.form-control { resize: vertical; min-height: 120px; line-height: 1.6; }

.char-counter {
    text-align: right;
    font-size: 12px;
    color: #9e9e9e;
    margin-top: 4px;
}
.char-counter.warn  { color: #f57c00; }
.char-counter.over  { color: #d32f2f; }

.quick-templates {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-bottom: 6px;
}

.tpl-btn {
    padding: 5px 12px;
    border: 1px solid #dadce0;
    border-radius: 16px;
    background: white;
    font-size: 12px;
    cursor: pointer;
    color: #5f6368;
    font-family: 'Roboto', sans-serif;
    transition: all .2s;
}
.tpl-btn:hover { background: #e3f2fd; border-color: #90caf9; color: #1976d2; }

.btn {
    padding: 12px 28px;
    border: none;
    border-radius: 4px;
    font-size: 14px;
    font-weight: 500;
    font-family: 'Roboto', sans-serif;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    transition: all .2s;
    text-decoration: none;
}
.btn-primary { background: #1976d2; color: white; }
.btn-primary:hover { background: #1565c0; box-shadow: 0 2px 8px rgba(0,0,0,.2); }
.btn-back { background: #f5f5f5; color: #5f6368; border: 1px solid #dadce0; }
.btn-back:hover { background: #e0e0e0; }

.alert {
    padding: 14px 18px;
    border-radius: 4px;
    margin-bottom: 20px;
    font-size: 14px;
    display: flex;
    align-items: flex-start;
    gap: 10px;
    line-height: 1.5;
}
.alert.success { background: #e8f5e9; color: #1b5e20; border-left: 4px solid #4caf50; }
.alert.error   { background: #ffebee; color: #b71c1c; border-left: 4px solid #f44336; }

/* Compact monochrome layout */
.composer-card {
    border: 1px solid var(--mono-border) !important;
    border-radius: 10px !important;
    background: var(--mono-surface) !important;
    box-shadow: none !important;
}
.composer-header {
    background: var(--mono-surface) !important;
    background-image: none !important;
    border-bottom: 1px solid var(--mono-border) !important;
    padding: 14px 16px !important;
    gap: 12px !important;
    color: var(--mono-text) !important;
}
.composer-header .material-icons { font-size: 20px !important; color: var(--mono-muted) !important; opacity: 1 !important; }
.composer-header h2 { font-size: 14px !important; font-weight: 600 !important; color: var(--mono-text) !important; }
.composer-header p { font-size: 12.5px !important; color: var(--mono-muted) !important; opacity: 1 !important; }
.student-info-bar {
    background: var(--mono-surface-2) !important;
    border-bottom: 1px solid var(--mono-border) !important;
    padding: 10px 16px !important;
    gap: 10px !important;
}
.student-avatar {
    width: 34px !important; height: 34px !important;
    background: var(--mono-solid) !important;
    color: var(--mono-on-solid) !important;
    font-size: 13px !important;
}
.student-meta strong { font-size: 13px !important; color: var(--mono-text) !important; }
.student-meta span { font-size: 11.5px !important; color: var(--mono-muted) !important; }
.balance-pill {
    background: var(--mono-surface) !important;
    border: 1px solid var(--mono-border) !important;
    border-radius: 999px !important;
    padding: 3px 10px !important;
    font-size: 11.5px !important;
    color: var(--mono-text) !important;
}
.composer-body { padding: 16px !important; }
.form-group { margin-bottom: 12px !important; }
.form-group label { font-size: 10.5px !important; color: var(--mono-muted) !important; }
.form-control {
    height: 34px !important;
    padding: 0 10px !important;
    border: 1px solid var(--mono-border) !important;
    border-radius: 6px !important;
    font-size: 12.5px !important;
    background: var(--mono-surface) !important;
    color: var(--mono-text) !important;
}
.form-control:focus {
    border-color: var(--mono-border-strong) !important;
    background: var(--mono-surface) !important;
    box-shadow: 0 0 0 3px var(--mono-ring) !important;
}
textarea.form-control { min-height: 96px !important; padding: 8px 10px !important; height: auto !important; line-height: 1.5 !important; }
.char-counter { font-size: 11px !important; color: var(--mono-muted) !important; }
.tpl-btn {
    padding: 3px 10px !important;
    border: 1px solid var(--mono-border) !important;
    border-radius: 999px !important;
    background: var(--mono-surface) !important;
    color: var(--mono-text-2) !important;
    font-size: 11px !important;
}
.tpl-btn:hover { background: var(--mono-hover) !important; border-color: var(--mono-border-strong) !important; color: var(--mono-text) !important; }
.alert { padding: 10px 12px !important; border-radius: 6px !important; font-size: 12.5px !important; border-left-width: 3px !important; }
.alert.success, .alert.error {
    background: var(--mono-surface-2) !important;
    color: var(--mono-text) !important;
    border-left-color: var(--mono-border-strong) !important;
}
</style>

<div class="composer-wrap">

    <?php if ($message_text): ?>
    <div class="alert <?php echo $message_type; ?>">
        <span class="material-icons" style="font-size:20px;flex-shrink:0;">
            <?php echo $message_type === 'success' ? 'check_circle' : 'error'; ?>
        </span>
        <span><?php echo htmlspecialchars($message_text); ?></span>
    </div>
    <?php endif; ?>

    <?php if (!$student && $student_id > 0): ?>
    <div class="alert error">
        <span class="material-icons" style="font-size:20px;flex-shrink:0;">error</span>
        <span>Student not found. <a href="students.php">Go back to students</a>.</span>
    </div>
    <?php endif; ?>

    <div class="composer-card">

        <!-- Header -->
        <div class="composer-header">
            <span class="material-icons">sms</span>
            <div>
                <h2>Send SMS Message</h2>
                <p>Send a direct SMS to a student's parent / guardian</p>
            </div>
        </div>

        <!-- Student Info Bar -->
        <?php if ($student): ?>
        <div class="student-info-bar">
            <div class="student-avatar">
                <?php echo strtoupper(substr($student['first_name'], 0, 1)); ?>
            </div>
            <div class="student-meta">
                <strong><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></strong>
                <span>
                    <?php echo htmlspecialchars($student['admission_number'] ?? ''); ?>
                    &nbsp;·&nbsp;
                    <?php echo htmlspecialchars($student['class_name'] ?? 'No class'); ?>
                    <?php if ($parent_name): ?>
                        &nbsp;·&nbsp; Parent: <?php echo htmlspecialchars($parent_name); ?>
                    <?php endif; ?>
                </span>
            </div>
            <div class="balance-pill">
                <span class="material-icons" style="font-size:16px;">account_balance_wallet</span>
                <?php echo number_format($sms_balance); ?> credits
            </div>
        </div>
        <?php endif; ?>

        <!-- Form -->
        <div class="composer-body">
            <form method="POST" action="">
                <input type="hidden" name="action" value="send_sms">

                <!-- Phone -->
                <div class="form-group">
                    <label>Recipient Phone Number(s)</label>
                    <input type="text" name="recipients" id="recipients" class="form-control"
                           value="<?php echo htmlspecialchars($parent_phone); ?>"
                           placeholder="e.g. 0712345678 — separate multiple with commas"
                           required>
                    <small style="color:#9e9e9e;font-size:12px;display:block;margin-top:5px;">
                        Format: 07XXXXXXXX or 2547XXXXXXXX — comma-separate multiple numbers
                    </small>
                </div>

                <!-- Quick templates -->
                <div class="form-group">
                    <label>Quick Templates</label>
                    <div class="quick-templates">
                        <?php
                        $student_name = $student ? htmlspecialchars($student['first_name'] . ' ' . $student['last_name']) : 'your child';
                        $templates = [
                            'Fee reminder'     => "Dear parent, this is a reminder that {$student_name}'s school fees are due. Please pay at your earliest convenience.",
                            'Attendance alert' => "Dear parent, {$student_name} was absent from school today. Please contact us for clarification.",
                            'Meeting notice'   => "Dear parent, you are invited for a parents meeting at school. Please check the notice board for details.",
                            'Exam results'     => "Dear parent, {$student_name}'s exam results are now available. Please visit the school to collect the report.",
                        ];
                        foreach ($templates as $label => $tpl):
                        ?>
                        <button type="button" class="tpl-btn"
                                onclick="useTemplate(<?php echo json_encode($tpl); ?>)">
                            <?php echo htmlspecialchars($label); ?>
                        </button>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Message -->
                <div class="form-group">
                    <label>Message</label>
                    <textarea name="sms_message" id="sms_message" class="form-control"
                              placeholder="Type your message here…"
                              oninput="updateCounter(this)"
                              required></textarea>
                    <div class="char-counter" id="char_counter">0 / 160 characters</div>
                </div>

                <!-- Actions -->
                <div style="display:flex;gap:12px;flex-wrap:wrap;margin-top:8px;">
                    <button type="submit" class="btn btn-primary"
                            <?php echo $sms_balance <= 0 ? 'disabled style="opacity:.5;cursor:not-allowed;"' : ''; ?>>
                        <span class="material-icons">send</span>
                        Send SMS
                    </button>
                    <a href="students.php" class="btn btn-back">
                        <span class="material-icons">arrow_back</span>
                        Back to Students
                    </a>
                </div>

                <?php if ($sms_balance <= 0): ?>
                <p style="color:#d32f2f;font-size:13px;margin-top:12px;display:flex;align-items:center;gap:6px;">
                    <span class="material-icons" style="font-size:16px;">warning</span>
                    No SMS credits. Ask your super admin to recharge the balance.
                </p>
                <?php endif; ?>

            </form>
        </div>
    </div>
</div>

<script>
function updateCounter(textarea) {
    const len     = textarea.value.length;
    const counter = document.getElementById('char_counter');
    const msgs    = Math.ceil(len / 160) || 1;
    counter.textContent = `${len} / 160 characters${len > 160 ? ' (' + msgs + ' SMS parts)' : ''}`;
    counter.className   = 'char-counter' + (len > 320 ? ' over' : len > 160 ? ' warn' : '');
}

function useTemplate(text) {
    const ta = document.getElementById('sms_message');
    ta.value = text;
    updateCounter(ta);
    ta.focus();
}
</script>

<?php include 'includes/footer.php'; ?>
