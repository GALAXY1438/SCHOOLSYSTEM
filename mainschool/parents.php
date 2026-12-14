<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

// Check if user is logged in and is super admin
requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

if (!$db) {
    die("Database connection failed!");
}

// Handle form submissions
$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'send_sms':
                $parent_ids       = isset($_POST['parent_ids'])    ? $_POST['parent_ids']                         : [];
                $message_text     = isset($_POST['message_text'])  ? sanitize($_POST['message_text'])             : '';
                $message_type_sms = isset($_POST['message_type'])  ? sanitize($_POST['message_type'])             : 'general';

                if (empty($parent_ids) || empty($message_text)) {
                    $message = "Please select parents and enter a message.";
                    $message_type = 'error';
                    break;
                }

                try {
                    require_once 'includes/sms_helper.php';
                    require_once 'includes/sms_credit_functions.php';

                    // ── 1. Check balance FIRST ──────────────────────────────
                    $school_balance = getSchoolSMSBalance($db);
                    if ($school_balance <= 0) {
                        $message = "Insufficient SMS credits. Current balance is 0. Please recharge before sending.";
                        $message_type = 'error';
                        break;
                    }

                    // ── 2. Get API credentials ──────────────────────────────
                    $stmt = $db->prepare("SELECT * FROM api_settings WHERE api_type = 'sms' LIMIT 1");
                    $stmt->execute();
                    $sms_settings = $stmt->fetch(PDO::FETCH_ASSOC);

                    if (!$sms_settings || empty($sms_settings['api_key'])) {
                        $message = "SMS API not configured. Please configure SMS settings first.";
                        $message_type = 'error';
                        break;
                    }

                    $sms = new BlessedTextsSMS($sms_settings['api_key'], $sms_settings['sender_id']);
                    $sent_count   = 0;
                    $failed_count = 0;
                    $no_phone     = 0;

                    foreach ($parent_ids as $parent_id) {
                        // Guard: still have credits?
                        if (getSchoolSMSBalance($db) <= 0) {
                            $failed_count++;
                            continue;
                        }

                        $stmt = $db->prepare("
                            SELECT p.phone, u.full_name
                            FROM parents p
                            JOIN users u ON p.user_id = u.id
                            WHERE p.id = ?
                        ");
                        $stmt->execute([(int)$parent_id]);
                        $parent = $stmt->fetch(PDO::FETCH_ASSOC);

                        if (!$parent || empty($parent['phone'])) {
                            $no_phone++;
                            continue;
                        }

                        // ── 3. Send via API ───────────────────────────────
                        $result = $sms->sendSMS($parent['phone'], $message_text);

                        if ($result['success']) {
                            // ── 4. Deduct 1 credit ─────────────────────────
                            deductSchoolSMSCredit($db);

                            // Log with real status
                            $db->prepare("
                                INSERT INTO sms_logs
                                    (recipient_type, recipient_id, phone_number, message, message_type, status, sent_at)
                                VALUES ('parent', ?, ?, ?, ?, 'sent', NOW())
                            ")->execute([(int)$parent_id, $parent['phone'], $message_text, $message_type_sms]);

                            $sent_count++;
                        } else {
                            // Log failure
                            $db->prepare("
                                INSERT INTO sms_logs
                                    (recipient_type, recipient_id, phone_number, message, message_type, status, sent_at)
                                VALUES ('parent', ?, ?, ?, ?, 'failed', NOW())
                            ")->execute([(int)$parent_id, $parent['phone'], $message_text, $message_type_sms]);

                            $failed_count++;
                        }
                    }

                    $new_balance = getSchoolSMSBalance($db);
                    $message = "SMS sent to {$sent_count} parent(s). Remaining credits: {$new_balance}.";
                    if ($failed_count > 0) $message .= " {$failed_count} failed to send.";
                    if ($no_phone > 0)     $message .= " {$no_phone} had no phone number.";
                    $message_type = $sent_count > 0 ? 'success' : 'error';

                } catch (Exception $e) {
                    $message = "Error sending SMS: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;

            case 'send_fee_reminder':
                $parent_ids = isset($_POST['parent_ids']) ? $_POST['parent_ids'] : [];

                if (empty($parent_ids)) {
                    $message = "Please select parents to send fee reminders.";
                    $message_type = 'error';
                    break;
                }

                try {
                    require_once 'includes/sms_helper.php';
                    require_once 'includes/sms_credit_functions.php';

                    $school_balance = getSchoolSMSBalance($db);
                    if ($school_balance <= 0) {
                        $message = "Insufficient SMS credits. Current balance is 0. Please recharge before sending.";
                        $message_type = 'error';
                        break;
                    }

                    $stmt = $db->prepare("SELECT * FROM api_settings WHERE api_type = 'sms' LIMIT 1");
                    $stmt->execute();
                    $sms_settings = $stmt->fetch(PDO::FETCH_ASSOC);

                    if (!$sms_settings || empty($sms_settings['api_key'])) {
                        $message = "SMS API not configured.";
                        $message_type = 'error';
                        break;
                    }

                    $sms        = new BlessedTextsSMS($sms_settings['api_key'], $sms_settings['sender_id']);
                    $sent_count = 0;

                    foreach ($parent_ids as $parent_id) {
                        if (getSchoolSMSBalance($db) <= 0) break;

                        $stmt = $db->prepare("
                            SELECT p.phone, u.full_name AS parent_name,
                                   s.first_name, s.last_name,
                                   COALESCE(SUM(sf.amount_due - sf.amount_paid), 0) AS balance
                            FROM parents p
                            JOIN users u ON p.user_id = u.id
                            JOIN student_parents sp ON p.id = sp.parent_id
                            JOIN students s ON sp.student_id = s.id
                            LEFT JOIN student_fees sf ON s.id = sf.student_id AND sf.status != 'paid'
                            WHERE p.id = ?
                            GROUP BY p.id, s.id
                        ");
                        $stmt->execute([(int)$parent_id]);
                        $parent_data = $stmt->fetchAll(PDO::FETCH_ASSOC);

                        if (empty($parent_data) || empty($parent_data[0]['phone'])) continue;

                        $parent_info   = $parent_data[0];
                        $total_balance = array_sum(array_column($parent_data, 'balance'));
                        if ($total_balance <= 0) continue;

                        $fee_message = "Dear {$parent_info['parent_name']}, your child(ren) have an outstanding fee balance of KES " . number_format($total_balance, 2) . ". Please make payment at your earliest convenience. Thank you.";

                        $result = $sms->sendSMS($parent_info['phone'], $fee_message);

                        if ($result['success']) {
                            deductSchoolSMSCredit($db);
                            $db->prepare("
                                INSERT INTO sms_logs
                                    (recipient_type, recipient_id, phone_number, message, message_type, status, sent_at)
                                VALUES ('parent', ?, ?, ?, 'fee_reminder', 'sent', NOW())
                            ")->execute([(int)$parent_id, $parent_info['phone'], $fee_message]);
                            $sent_count++;
                        }
                    }

                    $new_balance = getSchoolSMSBalance($db);
                    $message = "Fee reminders sent to {$sent_count} parent(s) with outstanding balances. Remaining credits: {$new_balance}.";
                    $message_type = 'success';

                } catch (Exception $e) {
                    $message = "Error sending fee reminders: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;

            case 'send_exam_report':
                $parent_ids = isset($_POST['parent_ids']) ? $_POST['parent_ids'] : [];
                $exam_id    = isset($_POST['exam_id'])    ? (int)$_POST['exam_id'] : 0;

                if (empty($parent_ids) || $exam_id <= 0) {
                    $message = "Please select parents and an exam.";
                    $message_type = 'error';
                    break;
                }

                try {
                    require_once 'includes/sms_helper.php';
                    require_once 'includes/sms_credit_functions.php';

                    $school_balance = getSchoolSMSBalance($db);
                    if ($school_balance <= 0) {
                        $message = "Insufficient SMS credits. Current balance is 0. Please recharge before sending.";
                        $message_type = 'error';
                        break;
                    }

                    $stmt = $db->prepare("SELECT * FROM api_settings WHERE api_type = 'sms' LIMIT 1");
                    $stmt->execute();
                    $sms_settings = $stmt->fetch(PDO::FETCH_ASSOC);

                    if (!$sms_settings || empty($sms_settings['api_key'])) {
                        $message = "SMS API not configured.";
                        $message_type = 'error';
                        break;
                    }

                    $sms        = new BlessedTextsSMS($sms_settings['api_key'], $sms_settings['sender_id']);
                    $sent_count = 0;

                    foreach ($parent_ids as $parent_id) {
                        if (getSchoolSMSBalance($db) <= 0) break;

                        $stmt = $db->prepare("
                            SELECT p.phone, u.full_name AS parent_name,
                                   s.first_name, s.last_name,
                                   e.exam_name,
                                   AVG(ser.marks_obtained / ser.total_marks * 100) AS average_score
                            FROM parents p
                            JOIN users u ON p.user_id = u.id
                            JOIN student_parents sp ON p.id = sp.parent_id
                            JOIN students s ON sp.student_id = s.id
                            JOIN student_exam_results ser ON s.id = ser.student_id
                            JOIN exams e ON ser.exam_id = e.id
                            WHERE p.id = ? AND e.id = ?
                            GROUP BY p.id, s.id, e.id
                        ");
                        $stmt->execute([(int)$parent_id, $exam_id]);
                        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

                        if (empty($results) || empty($results[0]['phone'])) continue;

                        $parent_info  = $results[0];
                        $exam_message = "Dear {$parent_info['parent_name']}, {$results[0]['exam_name']} results: ";
                        foreach ($results as $r) {
                            $exam_message .= "{$r['first_name']} {$r['last_name']}: " . number_format($r['average_score'], 1) . "%. ";
                        }
                        $exam_message .= "Full report available on parent portal.";

                        $result = $sms->sendSMS($parent_info['phone'], $exam_message);

                        if ($result['success']) {
                            deductSchoolSMSCredit($db);
                            $db->prepare("
                                INSERT INTO sms_logs
                                    (recipient_type, recipient_id, phone_number, message, message_type, status, sent_at)
                                VALUES ('parent', ?, ?, ?, 'exam_report', 'sent', NOW())
                            ")->execute([(int)$parent_id, $parent_info['phone'], $exam_message]);
                            $sent_count++;
                        }
                    }

                    $new_balance = getSchoolSMSBalance($db);
                    $message = "Exam reports sent to {$sent_count} parent(s). Remaining credits: {$new_balance}.";
                    $message_type = 'success';

                } catch (Exception $e) {
                    $message = "Error sending exam reports: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
                
            case 'delete_parent':
                $parent_id = isset($_POST['parent_id']) ? (int)$_POST['parent_id'] : 0;
                
                if ($parent_id <= 0) {
                    $message = "Invalid parent ID.";
                    $message_type = 'error';
                    break;
                }
                
                try {
                    $db->beginTransaction();
                    
                    // Get parent name for confirmation message
                    $stmt = $db->prepare("SELECT u.full_name FROM parents p JOIN users u ON p.user_id = u.id WHERE p.id = ?");
                    $stmt->execute([$parent_id]);
                    $parent_name = $stmt->fetchColumn();
                    
                    if (!$parent_name) {
                        throw new Exception("Parent not found!");
                    }
                    
                    // Get user_id for the parent
                    $stmt = $db->prepare("SELECT user_id FROM parents WHERE id = ?");
                    $stmt->execute([$parent_id]);
                    $user_id = $stmt->fetchColumn();
                    
                    if (!$user_id) {
                        throw new Exception("Parent user account not found!");
                    }
                    
                    // Delete related records in order (foreign key constraints)
                    
                    // Delete SMS logs
                    $stmt = $db->prepare("DELETE FROM sms_logs WHERE recipient_type = 'parent' AND recipient_id = ?");
                    $stmt->execute([$parent_id]);
                    
                    // Delete communication preferences
                    $stmt = $db->prepare("DELETE FROM parent_communication_preferences WHERE parent_id = ?");
                    $stmt->execute([$parent_id]);
                    
                    // Delete communication logs
                    $stmt = $db->prepare("DELETE FROM parent_communication_log WHERE parent_id = ?");
                    $stmt->execute([$parent_id]);
                    
                    // Delete student-parent relationships
                    $stmt = $db->prepare("DELETE FROM student_parents WHERE parent_id = ?");
                    $stmt->execute([$parent_id]);
                    
                    // Delete the parent record
                    $stmt = $db->prepare("DELETE FROM parents WHERE id = ?");
                    $stmt->execute([$parent_id]);
                    
                    // Finally delete the user account
                    $stmt = $db->prepare("DELETE FROM users WHERE id = ?");
                    $stmt->execute([$user_id]);
                    
                    $db->commit();
                    
                    $message = "Parent '$parent_name' has been permanently deleted along with all related records.";
                    $message_type = 'success';
                    
                } catch (Exception $e) {
                    $db->rollBack();
                    $message = "Error deleting parent: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
        }
    }
}

// Get all parents with their children information
try {
    $parents_query = "SELECT p.id, p.user_id, p.national_id, p.occupation, p.phone, p.emergency_contact,
                             u.full_name, u.email, u.status, u.created_at,
                             GROUP_CONCAT(CONCAT(s.first_name, ' ', s.last_name, ' (', s.admission_number, ')') SEPARATOR ', ') as children,
                             COUNT(DISTINCT sp.student_id) as children_count,
                             COALESCE(SUM(sf.amount_due - sf.amount_paid), 0) as total_fee_balance
                      FROM parents p 
                      JOIN users u ON p.user_id = u.id 
                      LEFT JOIN student_parents sp ON p.id = sp.parent_id
                      LEFT JOIN students s ON sp.student_id = s.id AND s.status = 'active'
                      LEFT JOIN student_fees sf ON s.id = sf.student_id AND sf.status != 'paid'
                      GROUP BY p.id 
                      ORDER BY u.full_name";
    $parents = $db->query($parents_query)->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $parents = [];
    if (empty($message)) {
        $message = "Error fetching parents: " . $e->getMessage();
        $message_type = 'error';
    }
}

// Get available exams for reports
try {
    $exams_query = "SELECT id, exam_name, exam_date FROM exams WHERE status = 'completed' ORDER BY exam_date DESC";
    $exams = $db->query($exams_query)->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $exams = [];
}

// Get SMS statistics
try {
    $sms_stats_query = "SELECT 
                           COUNT(*) as total_sent,
                           COUNT(CASE WHEN message_type = 'fee_reminder' THEN 1 END) as fee_reminders,
                           COUNT(CASE WHEN message_type = 'exam_report' THEN 1 END) as exam_reports,
                           COUNT(CASE WHEN sent_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) THEN 1 END) as sent_this_month
                        FROM sms_logs 
                        WHERE recipient_type = 'parent' AND status = 'sent'";
    $sms_stats = $db->query($sms_stats_query)->fetch(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $sms_stats = ['total_sent' => 0, 'fee_reminders' => 0, 'exam_reports' => 0, 'sent_this_month' => 0];
}

$page_title = "Parents Management";
include 'includes/header.php';
?>
<!-- Success/Error Messages -->
<?php if ($message): ?>
<div class="material-alert <?php echo $message_type; ?>">
    <span class="mi <?php echo 'mi-' . ($message_type == 'success' ? 'check_circle' : 'error'); ?>"></span>
    <span><?php echo htmlspecialchars($message); ?></span>
</div>
<?php endif; ?>

<!-- Page Header -->
<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px;">
    <div>
        <h2 style="font-size: 24px; font-weight: 500; color: #202124; margin: 0 0 8px 0;">Parents Management</h2>
        <p style="color: #5f6368; font-size: 14px; margin: 0;">Manage parent communications, fee reminders, and exam reports</p>
    </div>
    <div style="display: flex; gap: 12px;">
        <button onclick="openBulkSMSModal()" class="material-btn" style="background: #1976d2; color: white;">
            <span class="mi mi-sms"></span>
            <span>Send SMS</span>
        </button>
        <button onclick="openFeeReminderModal()" class="material-btn" style="background: #f57c00; color: white;">
            <span class="mi mi-account_balance_wallet"></span>
            <span>Fee Reminders</span>
        </button>
        <button onclick="openExamReportModal()" class="material-btn" style="background: #388e3c; color: white;">
            <span class="mi mi-assessment"></span>
            <span>Exam Reports</span>
        </button>
    </div>
</div>

<!-- SMS Statistics Cards -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; margin-bottom: 24px;">
    <div class="stats-card">
        <div class="stats-icon" style="background: #e3f2fd; color: #1976d2;">
            <span class="mi mi-sms"></span>
        </div>
        <div class="stats-content">
            <div class="stats-number"><?php echo number_format($sms_stats['total_sent']); ?></div>
            <div class="stats-label">Total SMS Sent</div>
        </div>
    </div>
    
    <div class="stats-card">
        <div class="stats-icon" style="background: #fff3e0; color: #f57c00;">
            <span class="mi mi-account_balance_wallet"></span>
        </div>
        <div class="stats-content">
            <div class="stats-number"><?php echo number_format($sms_stats['fee_reminders']); ?></div>
            <div class="stats-label">Fee Reminders</div>
        </div>
    </div>
    
    <div class="stats-card">
        <div class="stats-icon" style="background: #e8f5e9; color: #388e3c;">
            <span class="mi mi-assessment"></span>
        </div>
        <div class="stats-content">
            <div class="stats-number"><?php echo number_format($sms_stats['exam_reports']); ?></div>
            <div class="stats-label">Exam Reports</div>
        </div>
    </div>
    
    <div class="stats-card">
        <div class="stats-icon" style="background: #f3e5f5; color: #7b1fa2;">
            <span class="mi mi-trending_up"></span>
        </div>
        <div class="stats-content">
            <div class="stats-number"><?php echo number_format($sms_stats['sent_this_month']); ?></div>
            <div class="stats-label">This Month</div>
        </div>
    </div>
</div>

<!-- Parents Table -->
<?php if (empty($parents)): ?>
<div class="empty-state">
    <span class="mi mi-family_restroom"></span>
    <h3 style="margin: 0 0 8px 0; font-size: 18px; font-weight: 500;">No Parents Found</h3>
    <p style="margin: 0 0 20px 0;">Parents will appear here automatically when you add students.</p>
</div>
<?php else: ?>
<div class="table-container">
    <div class="table-header">
        <div class="table-title">
            <h3 style="margin: 0; font-size: 16px; font-weight: 500; color: #202124;">Parents List</h3>
            <p style="margin: 4px 0 0 0; font-size: 14px; color: #5f6368;">
                <span id="visibleCount"><?php echo count($parents); ?></span> of <?php echo count($parents); ?> parents
            </p>
        </div>
        <div class="table-actions">
            <button class="material-btn outlined" onclick="selectAllParents()">
                <span class="mi mi-select_all"></span>
                <span>Select All</span>
            </button>
            <button class="material-btn outlined" onclick="exportParents()">
                <span class="mi mi-download"></span>
                <span>Export</span>
            </button>
        </div>
    </div>

    <!-- ── Search & Filter Bar ── -->
    <div style="
        display: flex;
        gap: 10px;
        padding: 14px 16px;
        background: #f8f9fa;
        border-bottom: 1px solid #e0e0e0;
        flex-wrap: wrap;
        align-items: center;
    ">
        <!-- Search input -->
        <div style="
            display: flex;
            align-items: center;
            background: white;
            border: 1px solid #dadce0;
            border-radius: 4px;
            padding: 0 12px;
            flex: 1;
            min-width: 200px;
            transition: border-color .2s;
        " id="searchBox">
            <span class="mi mi-search" style="color:#9e9e9e;font-size:20px;margin-right:8px;"></span>
            <input type="text"
                   id="parentSearch"
                   placeholder="Search by name, email, or phone…"
                   oninput="filterParents()"
                   style="
                       border: none;
                       outline: none;
                       font-size: 14px;
                       font-family: 'Segoe UI', 'Segoe UI Variable', system-ui, -apple-system, BlinkMacSystemFont, 'Inter', Roboto, 'Helvetica Neue', Arial, sans-serif;
                       width: 100%;
                       padding: 10px 0;
                       background: transparent;
                       color: #202124;
                   ">
            <button onclick="clearSearch()" id="clearBtn"
                    style="display:none;background:none;border:none;cursor:pointer;padding:4px;color:#9e9e9e;">
                <span class="mi mi-close" style="font-size:18px;"></span>
            </button>
        </div>

        <!-- Status filter -->
        <select id="statusFilter" onchange="filterParents()" style="
            padding: 10px 12px;
            border: 1px solid #dadce0;
            border-radius: 4px;
            font-size: 14px;
            font-family: 'Segoe UI', 'Segoe UI Variable', system-ui, -apple-system, BlinkMacSystemFont, 'Inter', Roboto, 'Helvetica Neue', Arial, sans-serif;
            background: white;
            color: #202124;
            cursor: pointer;
            min-width: 130px;
        ">
            <option value="">All Status</option>
            <option value="active">Active</option>
            <option value="inactive">Inactive</option>
        </select>

        <!-- Has children filter -->
        <select id="childrenFilter" onchange="filterParents()" style="
            padding: 10px 12px;
            border: 1px solid #dadce0;
            border-radius: 4px;
            font-size: 14px;
            font-family: 'Segoe UI', 'Segoe UI Variable', system-ui, -apple-system, BlinkMacSystemFont, 'Inter', Roboto, 'Helvetica Neue', Arial, sans-serif;
            background: white;
            color: #202124;
            cursor: pointer;
            min-width: 150px;
        ">
            <option value="">All Parents</option>
            <option value="with">With Children</option>
            <option value="without">Without Children</option>
        </select>

        <!-- No-results message -->
        <span id="noResultsMsg" style="display:none;font-size:13px;color:#f57c00;font-weight:500;">
            <span class="mi mi-search_off" style="font-size:15px;vertical-align:middle;"></span>
            No parents match your search
        </span>
    </div>
    
    <div class="material-table">
        <table>
            <thead>
                <tr>
                    <th class="checkbox-col">
                        <input type="checkbox" id="selectAllCheckbox" onchange="toggleAllParents()">
                    </th>
                    <th>Parent Details</th>
                    <th>Contact Info</th>
                    <th>Children</th>
                    <th>Fee Balance</th>
                    <th>Status</th>
                    <th class="actions-col">Actions</th>
                </tr>
            </thead>
            <tbody id="parentsTableBody">
                <?php foreach ($parents as $parent): ?>
                <tr class="parent-row"
                    data-name="<?php echo strtolower(htmlspecialchars($parent['full_name'])); ?>"
                    data-email="<?php echo strtolower(htmlspecialchars($parent['email'])); ?>"
                    data-phone="<?php echo htmlspecialchars($parent['phone'] ?? ''); ?>"
                    data-status="<?php echo strtolower(htmlspecialchars($parent['status'] ?? 'active')); ?>"
                    data-children="<?php echo (int)$parent['children_count']; ?>"
                >
                    <td class="checkbox-cell">
                        <input type="checkbox" class="parent-checkbox" value="<?php echo $parent['id']; ?>" onchange="updateSelectedCount()">
                    </td>
                    <td class="parent-details">
                        <div class="parent-name"><?php echo htmlspecialchars($parent['full_name']); ?></div>
                        <div class="parent-email"><?php echo htmlspecialchars($parent['email']); ?></div>
                        <?php if ($parent['occupation']): ?>
                        <div class="parent-occupation"><?php echo htmlspecialchars($parent['occupation']); ?></div>
                        <?php endif; ?>
                    </td>
                    <td class="contact-info">
                        <?php if ($parent['phone']): ?>
                        <div class="phone-number">
                            <span class="mi mi-phone"></span>
                            <?php echo htmlspecialchars($parent['phone']); ?>
                        </div>
                        <?php endif; ?>
                        <?php if ($parent['emergency_contact']): ?>
                        <div class="emergency-contact">
                            <span class="mi mi-emergency"></span>
                            <?php echo htmlspecialchars($parent['emergency_contact']); ?>
                        </div>
                        <?php endif; ?>
                    </td>
                    <td class="children-info">
                        <div class="children-count"><?php echo $parent['children_count']; ?> child(ren)</div>
                        <?php if ($parent['children']): ?>
                        <div class="children-names" title="<?php echo htmlspecialchars($parent['children']); ?>">
                            <?php 
                            $childrenList = explode(', ', $parent['children']);
                            echo htmlspecialchars($childrenList[0]);
                            if (count($childrenList) > 1) echo ' +' . (count($childrenList) - 1);
                            ?>
                        </div>
                        <?php endif; ?>
                    </td>
                    <td class="fee-balance">
                        <?php if ($parent['total_fee_balance'] > 0): ?>
                        <span class="balance-amount outstanding">KES <?php echo number_format($parent['total_fee_balance'], 2); ?></span>
                        <?php else: ?>
                        <span class="balance-amount paid">No Balance</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <span class="status-chip <?php echo strtolower($parent['status']); ?>">
                            <?php echo ucfirst($parent['status']); ?>
                        </span>
                    </td>
                    <td class="actions-cell">
                        <div class="table-actions-menu">
                            <button onclick="viewParent(<?php echo $parent['id']; ?>)" class="action-btn view-btn" title="View Details">
                                <span class="mi mi-visibility"></span>
                            </button>
                            <button onclick="editParent(<?php echo $parent['id']; ?>)" class="action-btn edit-btn" title="Edit Parent">
                                <span class="mi mi-edit"></span>
                            </button>
                            <button onclick="deleteParent(<?php echo $parent['id']; ?>, '<?php echo htmlspecialchars($parent['full_name']); ?>')" class="action-btn delete-btn" title="Delete Parent">
                                <span class="mi mi-delete"></span>
                            </button>
                            <button onclick="sendSMSToParent(<?php echo $parent['id']; ?>)" class="action-btn sms-btn" title="Send SMS">
                                <span class="mi mi-sms"></span>
                            </button>
                            <button onclick="viewChildren(<?php echo $parent['id']; ?>)" class="action-btn children-btn" title="View Children">
                                <span class="mi mi-groups"></span>
                            </button>
                            <button onclick="showParentActions(<?php echo $parent['id']; ?>)" class="action-btn more-btn" title="More Actions">
                                <span class="mi mi-more_vert"></span>
                            </button>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    
    <!-- Table Footer -->
    <div class="table-footer">
        <div class="table-info">
            <span id="selectedCount">0</span> parents selected | Showing <?php echo count($parents); ?> of <?php echo count($parents); ?> parents
        </div>
        <div class="bulk-actions" id="bulkActions" style="display: none;">
            <button onclick="bulkSendSMS()" class="material-btn" style="background: #1976d2; color: white;">
                <span class="mi mi-sms"></span>
                <span>Send SMS</span>
            </button>
            <button onclick="bulkFeeReminder()" class="material-btn" style="background: #f57c00; color: white;">
                <span class="mi mi-account_balance_wallet"></span>
                <span>Fee Reminder</span>
            </button>
        </div>
    </div>
</div>
<?php endif; ?>
<!-- Bulk SMS Modal -->
<div id="bulkSMSModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title">Send SMS to Parents</h3>
            <button onclick="closeBulkSMSModal()" class="close-btn">
                <span class="mi mi-close"></span>
            </button>
        </div>
        
        <form id="bulkSMSForm" method="POST">
            <input type="hidden" name="action" value="send_sms">
            
            <div class="form-group">
                <label>Message Type</label>
                <select name="message_type" class="form-control" required>
                    <option value="general">General Message</option>
                    <option value="announcement">School Announcement</option>
                    <option value="reminder">Reminder</option>
                    <option value="emergency">Emergency</option>
                </select>
            </div>
            
            <div class="form-group">
                <label for="message_text">Message *</label>
                <textarea name="message_text" id="message_text" class="form-control" rows="4" 
                          placeholder="Enter your message here..." required maxlength="160"></textarea>
                <div class="character-count">
                    <span id="charCount">0</span>/160 characters
                </div>
            </div>
            
            <div class="form-group">
                <label>Recipients</label>
                <div class="recipients-selection">
                    <button type="button" onclick="selectAllParentsInModal()" class="material-btn outlined">
                        <span class="mi mi-select_all"></span>
                        <span>Select All</span>
                    </button>
                    <button type="button" onclick="selectParentsWithBalance()" class="material-btn outlined">
                        <span class="mi mi-account_balance_wallet"></span>
                        <span>With Fee Balance</span>
                    </button>
                </div>
                <div class="recipients-list" id="recipientsList">
                    <?php foreach ($parents as $parent): ?>
                    <label class="recipient-item">
                        <input type="checkbox" name="parent_ids[]" value="<?php echo $parent['id']; ?>" class="modal-parent-checkbox">
                        <div class="recipient-info">
                            <div class="recipient-name"><?php echo htmlspecialchars($parent['full_name']); ?></div>
                            <div class="recipient-details">
                                <?php echo htmlspecialchars($parent['phone'] ?: 'No phone'); ?> | 
                                <?php echo $parent['children_count']; ?> child(ren)
                            </div>
                        </div>
                    </label>
                    <?php endforeach; ?>
                </div>
            </div>
            
            <div class="form-actions">
                <button type="button" onclick="closeBulkSMSModal()" class="material-btn outlined">
                    Cancel
                </button>
                <button type="submit" class="material-btn" style="background: #1976d2; color: white;">
                    <span class="mi mi-send"></span>
                    <span>Send SMS</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Fee Reminder Modal -->
<div id="feeReminderModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title">Send Fee Reminders</h3>
            <button onclick="closeFeeReminderModal()" class="close-btn">
                <span class="mi mi-close"></span>
            </button>
        </div>
        
        <form id="feeReminderForm" method="POST">
            <input type="hidden" name="action" value="send_fee_reminder">
            
            <div class="info-box">
                <span class="mi mi-info"></span>
                <div>
                    <strong>Automatic Fee Reminder</strong>
                    <p>This will send personalized fee balance messages to selected parents. Only parents with outstanding balances will receive messages.</p>
                </div>
            </div>
            
            <div class="form-group">
                <label>Select Parents</label>
                <div class="recipients-selection">
                    <button type="button" onclick="selectParentsWithBalanceOnly()" class="material-btn outlined">
                        <span class="mi mi-account_balance_wallet"></span>
                        <span>Only With Balance</span>
                    </button>
                    <button type="button" onclick="selectAllParentsInFeeModal()" class="material-btn outlined">
                        <span class="mi mi-select_all"></span>
                        <span>Select All</span>
                    </button>
                </div>
                <div class="recipients-list" id="feeRecipientsList">
                    <?php foreach ($parents as $parent): ?>
                    <?php if ($parent['total_fee_balance'] > 0): ?>
                    <label class="recipient-item">
                        <input type="checkbox" name="parent_ids[]" value="<?php echo $parent['id']; ?>" class="fee-parent-checkbox" checked>
                        <div class="recipient-info">
                            <div class="recipient-name"><?php echo htmlspecialchars($parent['full_name']); ?></div>
                            <div class="recipient-details">
                                Balance: KES <?php echo number_format($parent['total_fee_balance'], 2); ?> | 
                                <?php echo $parent['children_count']; ?> child(ren)
                            </div>
                        </div>
                    </label>
                    <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            </div>
            
            <div class="form-actions">
                <button type="button" onclick="closeFeeReminderModal()" class="material-btn outlined">
                    Cancel
                </button>
                <button type="submit" class="material-btn" style="background: #f57c00; color: white;">
                    <span class="mi mi-send"></span>
                    <span>Send Reminders</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Exam Report Modal -->
<div id="examReportModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title">Send Exam Reports</h3>
            <button onclick="closeExamReportModal()" class="close-btn">
                <span class="mi mi-close"></span>
            </button>
        </div>
        
        <form id="examReportForm" method="POST">
            <input type="hidden" name="action" value="send_exam_report">
            
            <div class="form-group">
                <label for="exam_id">Select Exam *</label>
                <select name="exam_id" id="exam_id" class="form-control" required>
                    <option value="">Choose an exam</option>
                    <?php foreach ($exams as $exam): ?>
                    <option value="<?php echo $exam['id']; ?>">
                        <?php echo htmlspecialchars($exam['exam_name']); ?> - <?php echo date('M Y', strtotime($exam['exam_date'])); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="info-box">
                <span class="mi mi-info"></span>
                <div>
                    <strong>Exam Report SMS</strong>
                    <p>This will send exam results summary to selected parents. Only parents whose children have results for the selected exam will receive messages.</p>
                </div>
            </div>
            
            <div class="form-group">
                <label>Select Parents</label>
                <div class="recipients-selection">
                    <button type="button" onclick="selectAllParentsInExamModal()" class="material-btn outlined">
                        <span class="mi mi-select_all"></span>
                        <span>Select All</span>
                    </button>
                </div>
                <div class="recipients-list" id="examRecipientsList">
                    <?php foreach ($parents as $parent): ?>
                    <label class="recipient-item">
                        <input type="checkbox" name="parent_ids[]" value="<?php echo $parent['id']; ?>" class="exam-parent-checkbox">
                        <div class="recipient-info">
                            <div class="recipient-name"><?php echo htmlspecialchars($parent['full_name']); ?></div>
                            <div class="recipient-details">
                                <?php echo $parent['children_count']; ?> child(ren) | 
                                <?php echo htmlspecialchars($parent['phone'] ?: 'No phone'); ?>
                            </div>
                        </div>
                    </label>
                    <?php endforeach; ?>
                </div>
            </div>
            
            <div class="form-actions">
                <button type="button" onclick="closeExamReportModal()" class="material-btn outlined">
                    Cancel
                </button>
                <button type="submit" class="material-btn" style="background: #388e3c; color: white;">
                    <span class="mi mi-send"></span>
                    <span>Send Reports</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Notification Snackbar -->
<div id="notificationSnackbar" class="snackbar">
    <div class="snackbar-content">
        <span class="snackbar-icon mi mi-info"></span>
        <span class="snackbar-message">Action completed successfully</span>
    </div>
    <button class="snackbar-close" onclick="closeNotification()">
        <span class="mi mi-close"></span>
    </button>
</div>
<style>
/* Parents Management Styles */
.stats-card {
    background: #ffffff;
    border-radius: 8px;
    padding: 20px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1), 0 1px 2px rgba(0,0,0,0.06);
    display: flex;
    align-items: center;
    gap: 16px;
}

.stats-icon {
    width: 48px;
    height: 48px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
}

.stats-icon .mi {
    font-size: 24px;
}

.stats-content {
    flex: 1;
}

.stats-number {
    font-size: 24px;
    font-weight: 600;
    color: #202124;
    margin-bottom: 4px;
}

.stats-label {
    font-size: 14px;
    color: #5f6368;
}

/* Table Styles */
.table-container {
    background: #ffffff;
    border-radius: 4px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1), 0 1px 2px rgba(0,0,0,0.06);
    overflow: hidden;
}

.table-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 16px 24px;
    border-bottom: 1px solid #e0e0e0;
    background: #fafafa;
}

.table-title h3 {
    margin: 0;
    font-size: 16px;
    font-weight: 500;
    color: #202124;
}

.table-title p {
    margin: 4px 0 0 0;
    font-size: 14px;
    color: #5f6368;
}

.table-actions {
    display: flex;
    gap: 8px;
}

.material-table {
    overflow-x: auto;
}

.material-table table {
    width: 100%;
    border-collapse: collapse;
    font-size: 14px;
}

.material-table th {
    background: #f8f9fa;
    color: #5f6368;
    font-weight: 500;
    font-size: 12px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    padding: 16px 12px;
    text-align: left;
    border-bottom: 1px solid #e0e0e0;
    white-space: nowrap;
}

.material-table td {
    padding: 12px;
    border-bottom: 1px solid #f0f0f0;
    vertical-align: middle;
}

.material-table tr:hover {
    background: #f8f9fa;
}

.checkbox-col {
    width: 40px;
    text-align: center;
}

.checkbox-cell {
    text-align: center;
}

.actions-col {
    width: 120px;
    text-align: center;
}

.parent-details {
    min-width: 200px;
}

.parent-name {
    font-weight: 500;
    color: #202124;
    margin-bottom: 2px;
}

.parent-email {
    font-size: 12px;
    color: #5f6368;
    margin-bottom: 2px;
}

.parent-occupation {
    font-size: 11px;
    color: #1976d2;
    background: #e3f2fd;
    padding: 2px 6px;
    border-radius: 8px;
    display: inline-block;
}

.contact-info {
    min-width: 150px;
}

.phone-number, .emergency-contact {
    display: flex;
    align-items: center;
    gap: 4px;
    font-size: 12px;
    color: #5f6368;
    margin-bottom: 4px;
}

.phone-number .mi, .emergency-contact .mi {
    font-size: 14px;
}

.children-info {
    min-width: 120px;
}

.children-count {
    font-weight: 500;
    color: #202124;
    font-size: 13px;
}

.children-names {
    font-size: 11px;
    color: #5f6368;
    margin-top: 2px;
    max-width: 120px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.fee-balance {
    min-width: 100px;
}

.balance-amount {
    padding: 4px 8px;
    border-radius: 12px;
    font-size: 11px;
    font-weight: 500;
}

.balance-amount.outstanding {
    background: #ffebee;
    color: #d32f2f;
}

.balance-amount.paid {
    background: #e8f5e9;
    color: #2e7d32;
}

.status-chip {
    padding: 4px 8px;
    border-radius: 12px;
    font-size: 11px;
    font-weight: 500;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.status-chip.active {
    background: #e8f5e9;
    color: #2e7d32;
}

.status-chip.inactive {
    background: #ffebee;
    color: #d32f2f;
}

.actions-cell {
    text-align: center;
}

.table-actions-menu {
    display: flex;
    justify-content: center;
    gap: 4px;
}

.action-btn {
    width: 32px;
    height: 32px;
    border: none;
    border-radius: 50%;
    background: transparent;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: all 0.2s;
    color: #5f6368;
}

.action-btn:hover {
    background: #f0f0f0;
}

.action-btn .mi {
    font-size: 18px;
}

.view-btn:hover {
    background: #e8f5e9;
    color: #2e7d32;
}

.edit-btn:hover {
    background: #e3f2fd;
    color: #1976d2;
}

.delete-btn:hover {
    background: #ffebee;
    color: #d32f2f;
}

.sms-btn:hover {
    background: #e3f2fd;
    color: #1976d2;
}

.children-btn:hover {
    background: #fff3e0;
    color: #f57c00;
}

.more-btn:hover {
    background: #f0f0f0;
    color: #202124;
}

.table-footer {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 12px 24px;
    border-top: 1px solid #e0e0e0;
    background: #fafafa;
}

.table-info {
    font-size: 14px;
    color: #5f6368;
}

.bulk-actions {
    display: flex;
    gap: 8px;
}

/* Modal Styles */
.modal {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0,0,0,0.5);
    z-index: 10000;
    align-items: center;
    justify-content: center;
}

.modal.show {
    display: flex;
}

.modal-content {
    background: white;
    border-radius: 8px;
    padding: 24px;
    max-width: 600px;
    width: 90%;
    max-height: 90vh;
    overflow-y: auto;
}

.modal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
    padding-bottom: 16px;
    border-bottom: 1px solid #e0e0e0;
}

.modal-title {
    font-size: 18px;
    font-weight: 500;
    color: #202124;
    margin: 0;
}

.close-btn {
    background: none;
    border: none;
    cursor: pointer;
    padding: 4px;
    color: #5f6368;
    border-radius: 50%;
    transition: background 0.2s;
}

.close-btn:hover {
    background: #f5f5f5;
}

.form-group {
    margin-bottom: 16px;
}

.form-group label {
    display: block;
    font-size: 14px;
    font-weight: 500;
    color: #202124;
    margin-bottom: 8px;
}

.form-control {
    width: 100%;
    padding: 12px;
    border: 1px solid #dadce0;
    border-radius: 4px;
    font-size: 14px;
    font-family: 'Segoe UI', 'Segoe UI Variable', system-ui, -apple-system, BlinkMacSystemFont, 'Inter', Roboto, 'Helvetica Neue', Arial, sans-serif;
    transition: border-color 0.2s;
    box-sizing: border-box;
}

.form-control:focus {
    outline: none;
    border-color: #1976d2;
    box-shadow: 0 0 0 2px rgba(25, 118, 210, 0.2);
}

.character-count {
    text-align: right;
    font-size: 12px;
    color: #5f6368;
    margin-top: 4px;
}

.recipients-selection {
    display: flex;
    gap: 8px;
    margin-bottom: 12px;
}

.recipients-list {
    max-height: 200px;
    overflow-y: auto;
    border: 1px solid #e0e0e0;
    border-radius: 4px;
    padding: 8px;
}

.recipient-item {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 8px;
    cursor: pointer;
    border-radius: 4px;
    transition: background 0.2s;
}

.recipient-item:hover {
    background: #f5f5f5;
}

.recipient-info {
    flex: 1;
}

.recipient-name {
    font-weight: 500;
    color: #202124;
    font-size: 14px;
}

.recipient-details {
    font-size: 12px;
    color: #5f6368;
    margin-top: 2px;
}

.info-box {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding: 16px;
    background: #e3f2fd;
    border-radius: 4px;
    margin-bottom: 16px;
}

.info-box .mi {
    color: #1976d2;
    font-size: 20px;
    margin-top: 2px;
}

.info-box strong {
    color: #1976d2;
    display: block;
    margin-bottom: 4px;
}

.info-box p {
    margin: 0;
    font-size: 14px;
    color: #5f6368;
}

.form-actions {
    display: flex;
    justify-content: flex-end;
    gap: 12px;
    margin-top: 24px;
}

.material-alert {
    display: flex;
    align-items: center;
    padding: 12px 16px;
    border-radius: 4px;
    margin-bottom: 20px;
    font-size: 14px;
}

.material-alert.success {
    background: #e8f5e9;
    color: #2e7d32;
    border-left: 4px solid #4caf50;
}

.material-alert.error {
    background: #ffebee;
    color: #c62828;
    border-left: 4px solid #f44336;
}

.material-alert .mi {
    margin-right: 12px;
    font-size: 20px;
}

.empty-state {
    text-align: center;
    padding: 60px 20px;
    color: #5f6368;
}

.empty-state .mi {
    font-size: 64px;
    color: #e0e0e0;
    margin-bottom: 16px;
}

.material-btn {
    padding: 8px 16px;
    border: none;
    border-radius: 4px;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.2s;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    text-decoration: none;
    font-family: 'Segoe UI', 'Segoe UI Variable', system-ui, -apple-system, BlinkMacSystemFont, 'Inter', Roboto, 'Helvetica Neue', Arial, sans-serif;
}

.material-btn:hover {
    box-shadow: 0 2px 4px rgba(0,0,0,0.2);
}

.material-btn.outlined {
    background: transparent;
    color: #1976d2;
    border: 1px solid #dadce0;
}

.material-btn.outlined:hover {
    background: #f8f9fa;
    border-color: #1976d2;
}

/* Snackbar Styles */
.snackbar {
    position: fixed;
    bottom: 24px;
    left: 50%;
    transform: translateX(-50%) translateY(100px);
    background: #323232;
    color: white;
    border-radius: 4px;
    box-shadow: 0 3px 5px -1px rgba(0,0,0,0.2), 0 6px 10px 0 rgba(0,0,0,0.14), 0 1px 18px 0 rgba(0,0,0,0.12);
    display: flex;
    align-items: center;
    min-width: 344px;
    max-width: 672px;
    padding: 6px 16px;
    z-index: 10001;
    transition: transform 0.3s ease;
    opacity: 0;
    visibility: hidden;
}

.snackbar.show {
    transform: translateX(-50%) translateY(0);
    opacity: 1;
    visibility: visible;
}

.snackbar.success {
    background: #2e7d32;
}

.snackbar.error {
    background: #d32f2f;
}

.snackbar.warning {
    background: #f57c00;
}

.snackbar-content {
    display: flex;
    align-items: center;
    gap: 12px;
    flex: 1;
    padding: 8px 0;
}

.snackbar-icon {
    font-size: 20px;
}

.snackbar-message {
    font-size: 14px;
    font-weight: 400;
}

.snackbar-close {
    background: none;
    border: none;
    color: white;
    cursor: pointer;
    padding: 4px;
    margin-left: 12px;
    border-radius: 50%;
    transition: background-color 0.2s;
}

.snackbar-close:hover {
    background: rgba(255, 255, 255, 0.1);
}

.snackbar-close .mi {
    font-size: 18px;
}

/* Mobile Responsive */
@media (max-width: 768px) {
    .table-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 12px;
    }
    
    .table-actions {
        width: 100%;
        justify-content: flex-end;
    }
    
    .material-table {
        font-size: 12px;
    }
    
    .material-table th,
    .material-table td {
        padding: 8px 6px;
    }
    
    .parent-details {
        min-width: 140px;
    }
    
    .children-names {
        max-width: 80px;
    }
    
    .table-actions-menu {
        flex-direction: column;
        gap: 2px;
    }
    
    .action-btn {
        width: 28px;
        height: 28px;
    }
    
    .action-btn .mi {
        font-size: 16px;
    }
    
    .modal-content {
        margin: 16px;
        width: calc(100% - 32px);
    }
    
    .recipients-selection {
        flex-direction: column;
    }
    
    .snackbar {
        left: 16px;
        right: 16px;
        transform: translateY(100px);
        min-width: auto;
        max-width: none;
    }
    
    .snackbar.show {
        transform: translateY(0);
    }
}

/* Hide some columns on very small screens */
@media (max-width: 480px) {
    .material-table th:nth-child(4),
    .material-table td:nth-child(4),
    .material-table th:nth-child(6),
    .material-table td:nth-child(6) {
        display: none;
    }
}
</style>
<script>
// Parent selection functionality
function toggleAllParents() {
    const selectAllCheckbox = document.getElementById('selectAllCheckbox');
    const parentCheckboxes = document.querySelectorAll('.parent-checkbox');
    
    parentCheckboxes.forEach(checkbox => {
        checkbox.checked = selectAllCheckbox.checked;
    });
    
    updateSelectedCount();
}

function updateSelectedCount() {
    const selectedCheckboxes = document.querySelectorAll('.parent-checkbox:checked');
    const count = selectedCheckboxes.length;
    
    document.getElementById('selectedCount').textContent = count;
    
    const bulkActions = document.getElementById('bulkActions');
    if (count > 0) {
        bulkActions.style.display = 'flex';
    } else {
        bulkActions.style.display = 'none';
    }
    
    // Update select all checkbox state
    const allCheckboxes = document.querySelectorAll('.parent-checkbox');
    const selectAllCheckbox = document.getElementById('selectAllCheckbox');
    
    if (count === 0) {
        selectAllCheckbox.indeterminate = false;
        selectAllCheckbox.checked = false;
    } else if (count === allCheckboxes.length) {
        selectAllCheckbox.indeterminate = false;
        selectAllCheckbox.checked = true;
    } else {
        selectAllCheckbox.indeterminate = true;
    }
}

function selectAllParents() {
    const parentCheckboxes = document.querySelectorAll('.parent-checkbox');
    parentCheckboxes.forEach(checkbox => {
        checkbox.checked = true;
    });
    updateSelectedCount();
}

// Modal functions
function openBulkSMSModal() {
    const selectedCheckboxes = document.querySelectorAll('.parent-checkbox:checked');
    const modal = document.getElementById('bulkSMSModal');
    
    if (selectedCheckboxes.length === 0) {
        showNotification('Please select at least one parent', 'warning');
        return;
    }
    
    // Pre-select parents in modal
    const modalCheckboxes = document.querySelectorAll('.modal-parent-checkbox');
    modalCheckboxes.forEach(checkbox => {
        checkbox.checked = false;
        selectedCheckboxes.forEach(selected => {
            if (checkbox.value === selected.value) {
                checkbox.checked = true;
            }
        });
    });
    
    modal.classList.add('show');
}

function closeBulkSMSModal() {
    document.getElementById('bulkSMSModal').classList.remove('show');
}

function openFeeReminderModal() {
    document.getElementById('feeReminderModal').classList.add('show');
}

function closeFeeReminderModal() {
    document.getElementById('feeReminderModal').classList.remove('show');
}

function openExamReportModal() {
    document.getElementById('examReportModal').classList.add('show');
}

function closeExamReportModal() {
    document.getElementById('examReportModal').classList.remove('show');
}

// Bulk actions
function bulkSendSMS() {
    openBulkSMSModal();
}

function bulkFeeReminder() {
    openFeeReminderModal();
}

// Modal selection functions
function selectAllParentsInModal() {
    const checkboxes = document.querySelectorAll('.modal-parent-checkbox');
    checkboxes.forEach(checkbox => {
        checkbox.checked = true;
    });
}

function selectParentsWithBalance() {
    const checkboxes = document.querySelectorAll('.modal-parent-checkbox');
    checkboxes.forEach(checkbox => {
        const parentItem = checkbox.closest('.recipient-item');
        const details = parentItem.querySelector('.recipient-details').textContent;
        checkbox.checked = !details.includes('No phone');
    });
}

function selectAllParentsInFeeModal() {
    const checkboxes = document.querySelectorAll('.fee-parent-checkbox');
    checkboxes.forEach(checkbox => {
        checkbox.checked = true;
    });
}

function selectParentsWithBalanceOnly() {
    const checkboxes = document.querySelectorAll('.fee-parent-checkbox');
    checkboxes.forEach(checkbox => {
        const parentItem = checkbox.closest('.recipient-item');
        const details = parentItem.querySelector('.recipient-details').textContent;
        checkbox.checked = details.includes('Balance: KES');
    });
}

function selectAllParentsInExamModal() {
    const checkboxes = document.querySelectorAll('.exam-parent-checkbox');
    checkboxes.forEach(checkbox => {
        checkbox.checked = true;
    });
}

// Character count for SMS
document.addEventListener('DOMContentLoaded', function() {
    const messageTextarea = document.getElementById('message_text');
    const charCount = document.getElementById('charCount');
    
    if (messageTextarea && charCount) {
        messageTextarea.addEventListener('input', function() {
            const count = this.value.length;
            charCount.textContent = count;
            
            if (count > 160) {
                charCount.style.color = '#d32f2f';
            } else if (count > 140) {
                charCount.style.color = '#f57c00';
            } else {
                charCount.style.color = '#5f6368';
            }
        });
    }
});

// Parent management functions
function viewParent(parentId) {
    showNotification('Redirecting to parent details...', 'info');
    setTimeout(() => {
        window.location.href = `parent_details.php?id=${parentId}`;
    }, 1000);
}

function editParent(parentId) {
    showNotification('Redirecting to edit parent...', 'info');
    setTimeout(() => {
        window.location.href = `edit_parent.php?id=${parentId}`;
    }, 1000);
}

function deleteParent(parentId, parentName) {
    if (confirm(`Are you sure you want to delete parent "${parentName}"?\n\nThis will permanently remove:\n• Parent account and login access\n• All communication history\n• Parent-student relationships\n• All related data\n\nNote: This will NOT delete the student records, only the parent association.\n\nThis action cannot be undone. Continue?`)) {
        // Create form to submit delete request
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = '';
        
        // Add action input
        const actionInput = document.createElement('input');
        actionInput.type = 'hidden';
        actionInput.name = 'action';
        actionInput.value = 'delete_parent';
        form.appendChild(actionInput);
        
        // Add parent ID input
        const idInput = document.createElement('input');
        idInput.type = 'hidden';
        idInput.name = 'parent_id';
        idInput.value = parentId;
        form.appendChild(idInput);
        
        // Submit form
        document.body.appendChild(form);
        form.submit();
    }
}

function sendSMSToParent(parentId) {
    // Select the parent and open SMS modal
    const parentCheckbox = document.querySelector(`.parent-checkbox[value="${parentId}"]`);
    if (parentCheckbox) {
        // Clear all selections first
        document.querySelectorAll('.parent-checkbox').forEach(cb => cb.checked = false);
        parentCheckbox.checked = true;
        updateSelectedCount();
        openBulkSMSModal();
    }
}

function viewChildren(parentId) {
    showNotification('Loading children information...', 'info');
    setTimeout(() => {
        window.location.href = `parent_children.php?parent_id=${parentId}`;
    }, 1000);
}

function showParentActions(parentId) {
    const actions = [
        'View Full Profile',
        'Edit Parent Information',
        'View Payment History',
        'Send Individual SMS',
        'View Communication Log',
        'Reset Parent Password'
    ];
    
    showNotification('Parent actions menu will be implemented soon', 'info');
}

function exportParents() {
    showNotification('Export functionality will be implemented soon', 'info');
}

// ── Live Search & Filter ──────────────────────────────────────────────────
function filterParents() {
    const query          = document.getElementById('parentSearch').value.toLowerCase().trim();
    const statusFilter   = document.getElementById('statusFilter').value.toLowerCase();
    const childrenFilter = document.getElementById('childrenFilter').value;
    const clearBtn       = document.getElementById('clearBtn');
    const noResults      = document.getElementById('noResultsMsg');
    const countEl        = document.getElementById('visibleCount');
    const rows           = document.querySelectorAll('#parentsTableBody .parent-row');

    clearBtn.style.display = query ? 'block' : 'none';

    let visible = 0;
    rows.forEach(row => {
        const name     = row.dataset.name     || '';
        const email    = row.dataset.email    || '';
        const phone    = row.dataset.phone    || '';
        const status   = row.dataset.status   || '';
        const children = parseInt(row.dataset.children) || 0;

        const matchesText   = !query || name.includes(query) || email.includes(query) || phone.includes(query);
        const matchesStatus = !statusFilter || status === statusFilter;
        const matchesChild  = !childrenFilter
            || (childrenFilter === 'with'    && children > 0)
            || (childrenFilter === 'without' && children === 0);

        const show = matchesText && matchesStatus && matchesChild;
        row.style.display = show ? '' : 'none';
        if (show) visible++;
    });

    countEl.textContent = visible;
    noResults.style.display = visible === 0 ? 'inline-flex' : 'none';
}

function clearSearch() {
    document.getElementById('parentSearch').value = '';
    filterParents();
    document.getElementById('parentSearch').focus();
}

// Notification system
function showNotification(message, type = 'info') {
    const snackbar = document.getElementById('notificationSnackbar');
    const messageElement = snackbar.querySelector('.snackbar-message');
    const iconElement = snackbar.querySelector('.snackbar-icon');
    
    messageElement.textContent = message;
    
    const icons = {
        'success': 'check_circle',
        'error': 'error',
        'warning': 'warning',
        'info': 'info'
    };
    
    iconElement.textContent = icons[type] || 'info';
    
    snackbar.classList.remove('success', 'error', 'warning');
    
    if (type !== 'info') {
        snackbar.classList.add(type);
    }
    
    snackbar.classList.add('show');
    
    setTimeout(() => {
        closeNotification();
    }, 4000);
}

function closeNotification() {
    document.getElementById('notificationSnackbar').classList.remove('show');
}

// Form validation and submission
document.addEventListener('DOMContentLoaded', function() {
    // SMS Form validation
    const smsForm = document.getElementById('bulkSMSForm');
    if (smsForm) {
        smsForm.addEventListener('submit', function(e) {
            const selectedParents = document.querySelectorAll('.modal-parent-checkbox:checked');
            const message = document.getElementById('message_text').value.trim();
            
            if (selectedParents.length === 0) {
                e.preventDefault();
                showNotification('Please select at least one parent', 'error');
                return false;
            }
            
            if (!message) {
                e.preventDefault();
                showNotification('Please enter a message', 'error');
                return false;
            }
            
            showNotification('Sending SMS messages...', 'info');
            return true;
        });
    }
    
    // Fee Reminder Form validation
    const feeForm = document.getElementById('feeReminderForm');
    if (feeForm) {
        feeForm.addEventListener('submit', function(e) {
            const selectedParents = document.querySelectorAll('.fee-parent-checkbox:checked');
            
            if (selectedParents.length === 0) {
                e.preventDefault();
                showNotification('Please select at least one parent', 'error');
                return false;
            }
            
            showNotification('Sending fee reminders...', 'info');
            return true;
        });
    }
    
    // Exam Report Form validation
    const examForm = document.getElementById('examReportForm');
    if (examForm) {
        examForm.addEventListener('submit', function(e) {
            const selectedParents = document.querySelectorAll('.exam-parent-checkbox:checked');
            const examId = document.getElementById('exam_id').value;
            
            if (selectedParents.length === 0) {
                e.preventDefault();
                showNotification('Please select at least one parent', 'error');
                return false;
            }
            
            if (!examId) {
                e.preventDefault();
                showNotification('Please select an exam', 'error');
                return false;
            }
            
            showNotification('Sending exam reports...', 'info');
            return true;
        });
    }
});

// Close modals when clicking outside
document.addEventListener('click', function(e) {
    if (e.target.classList.contains('modal')) {
        e.target.classList.remove('show');
    }
});

console.log('Parents Management JavaScript loaded successfully');
</script>

<?php include 'includes/footer.php'; ?>