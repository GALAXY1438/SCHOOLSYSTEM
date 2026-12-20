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
                    require_once 'includes/sms_wrapper.php';

                    // ── 1. Resolve the configured provider (own vs system) ───
                    $stmt = $db->prepare("SELECT * FROM api_settings WHERE api_type = 'sms' LIMIT 1");
                    $stmt->execute();
                    $sms_settings = $stmt->fetch(PDO::FETCH_ASSOC);

                    $own_mode = $sms_settings ? (sms_delivery_mode($sms_settings) === 'own') : false;

                    if ($own_mode) {
                        $own_key = $_SESSION['own_sms_api_key'] ?? ($sms_settings['own_api_key'] ?? '');
                        if ($own_key === '') {
                            $message = "Your own SMS provider is not configured. Add your API key in SMS settings.";
                            $message_type = 'error';
                            break;
                        }
                    } elseif (!$sms_settings || empty($sms_settings['api_key'])) {
                        $message = "SMS API not configured. Please configure SMS settings first.";
                        $message_type = 'error';
                        break;
                    } elseif (getSchoolSMSBalance($db) <= 0) {
                        $message = "Insufficient SMS credits. Current balance is 0. Please recharge before sending.";
                        $message_type = 'error';
                        break;
                    }

                    $sent_count   = 0;
                    $failed_count = 0;
                    $no_phone     = 0;

                    foreach ($parent_ids as $parent_id) {
                        // Guard: still have credits? (system SMS only)
                        if (!$own_mode && getSchoolSMSBalance($db) <= 0) {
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

                        // ── 3. Send via the configured provider ──────────────
                        $result = sendSingleSMSWithBalance($db, $_SESSION['user_id'] ?? null, $parent['phone'], $message_text);

                        if ($result['success']) {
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

                    $message = "SMS sent to {$sent_count} parent(s).";
                    if ($own_mode) {
                        $message .= " Sent via your own provider.";
                    } else {
                        $message .= " Remaining credits: " . getSchoolSMSBalance($db) . ".";
                    }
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
                    require_once 'includes/sms_wrapper.php';

                    // ── Resolve the configured provider (own vs system) ────
                    $stmt = $db->prepare("SELECT * FROM api_settings WHERE api_type = 'sms' LIMIT 1");
                    $stmt->execute();
                    $sms_settings = $stmt->fetch(PDO::FETCH_ASSOC);

                    $own_mode = $sms_settings ? (sms_delivery_mode($sms_settings) === 'own') : false;

                    if ($own_mode) {
                        $own_key = $_SESSION['own_sms_api_key'] ?? ($sms_settings['own_api_key'] ?? '');
                        if ($own_key === '') {
                            $message = "Your own SMS provider is not configured. Add your API key in SMS settings.";
                            $message_type = 'error';
                            break;
                        }
                    } elseif (!$sms_settings || empty($sms_settings['api_key'])) {
                        $message = "SMS API not configured.";
                        $message_type = 'error';
                        break;
                    } elseif (getSchoolSMSBalance($db) <= 0) {
                        $message = "Insufficient SMS credits. Current balance is 0. Please recharge before sending.";
                        $message_type = 'error';
                        break;
                    }

                    $sent_count = 0;

                    foreach ($parent_ids as $parent_id) {
                        if (!$own_mode && getSchoolSMSBalance($db) <= 0) break;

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
                            GROUP BY p.id, s.id, u.id
                        ");
                        $stmt->execute([(int)$parent_id]);
                        $parent_data = $stmt->fetchAll(PDO::FETCH_ASSOC);

                        if (empty($parent_data) || empty($parent_data[0]['phone'])) continue;

                        $parent_info   = $parent_data[0];
                        $total_balance = array_sum(array_column($parent_data, 'balance'));
                        if ($total_balance <= 0) continue;

                        $fee_message = "Dear {$parent_info['parent_name']}, your child(ren) have an outstanding fee balance of KES " . number_format($total_balance, 2) . ". Please make payment at your earliest convenience. Thank you.";

                        $result = sendSingleSMSWithBalance($db, $_SESSION['user_id'] ?? null, $parent_info['phone'], $fee_message);

                        if ($result['success']) {
                            $db->prepare("
                                INSERT INTO sms_logs
                                    (recipient_type, recipient_id, phone_number, message, message_type, status, sent_at)
                                VALUES ('parent', ?, ?, ?, 'fee_reminder', 'sent', NOW())
                            ")->execute([(int)$parent_id, $parent_info['phone'], $fee_message]);
                            $sent_count++;
                        }
                    }

                    $message = "Fee reminders sent to {$sent_count} parent(s) with outstanding balances.";
                    $message .= $own_mode ? " Sent via your own provider." : " Remaining credits: " . getSchoolSMSBalance($db) . ".";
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
                    require_once 'includes/sms_wrapper.php';

                    // ── Resolve the configured provider (own vs system) ────
                    $stmt = $db->prepare("SELECT * FROM api_settings WHERE api_type = 'sms' LIMIT 1");
                    $stmt->execute();
                    $sms_settings = $stmt->fetch(PDO::FETCH_ASSOC);

                    $own_mode = $sms_settings ? (sms_delivery_mode($sms_settings) === 'own') : false;

                    if ($own_mode) {
                        $own_key = $_SESSION['own_sms_api_key'] ?? ($sms_settings['own_api_key'] ?? '');
                        if ($own_key === '') {
                            $message = "Your own SMS provider is not configured. Add your API key in SMS settings.";
                            $message_type = 'error';
                            break;
                        }
                    } elseif (!$sms_settings || empty($sms_settings['api_key'])) {
                        $message = "SMS API not configured.";
                        $message_type = 'error';
                        break;
                    } elseif (getSchoolSMSBalance($db) <= 0) {
                        $message = "Insufficient SMS credits. Current balance is 0. Please recharge before sending.";
                        $message_type = 'error';
                        break;
                    }

                    $sent_count = 0;

                    foreach ($parent_ids as $parent_id) {
                        if (!$own_mode && getSchoolSMSBalance($db) <= 0) break;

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
                            GROUP BY p.id, s.id, e.id, u.id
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

                        $result = sendSingleSMSWithBalance($db, $_SESSION['user_id'] ?? null, $parent_info['phone'], $exam_message);

                        if ($result['success']) {
                            $db->prepare("
                                INSERT INTO sms_logs
                                    (recipient_type, recipient_id, phone_number, message, message_type, status, sent_at)
                                VALUES ('parent', ?, ?, ?, 'exam_report', 'sent', NOW())
                            ")->execute([(int)$parent_id, $parent_info['phone'], $exam_message]);
                            $sent_count++;
                        }
                    }

                    $message = "Exam reports sent to {$sent_count} parent(s).";
                    $message .= $own_mode ? " Sent via your own provider." : " Remaining credits: " . getSchoolSMSBalance($db) . ".";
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
                             COALESCE(SUM(sf.amount_due - sf.amount_paid), 0) as total_fee_balance,
                             GROUP_CONCAT(DISTINCT c.class_name SEPARATOR '|') as child_classes,
                             GROUP_CONCAT(DISTINCT c.grade_level SEPARATOR '|') as child_grades
                      FROM parents p 
                      JOIN users u ON p.user_id = u.id 
                      LEFT JOIN student_parents sp ON p.id = sp.parent_id
                      LEFT JOIN students s ON sp.student_id = s.id AND s.status = 'active'
                      LEFT JOIN classes c ON s.class_id = c.id
                      LEFT JOIN student_fees sf ON s.id = sf.student_id AND sf.status != 'paid'
                      GROUP BY p.id, u.id
                      ORDER BY u.full_name";
    $parents = $db->query($parents_query)->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $parents = [];
    if (empty($message)) {
        $message = "Error fetching parents: " . $e->getMessage();
        $message_type = 'error';
    }
}

// Build the grade / class filter options from the parents' children data
$grade_options = [];
$class_options = [];
foreach ($parents as $p) {
    foreach (explode('|', (string) ($p['child_grades'] ?? '')) as $g) {
        $g = trim($g);
        if ($g !== '') { $grade_options[$g] = true; }
    }
    foreach (explode('|', (string) ($p['child_classes'] ?? '')) as $c) {
        $c = trim($c);
        if ($c !== '') { $class_options[$c] = true; }
    }
}
$grade_options = array_keys($grade_options);
$class_options = array_keys($class_options);
sort($grade_options, SORT_NATURAL | SORT_FLAG_CASE);
sort($class_options, SORT_NATURAL | SORT_FLAG_CASE);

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
    font-family: 'Roboto', sans-serif;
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
    font-family: 'Roboto', sans-serif;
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

<style>
/* ===== Parents page: compact mono layout ===== */
.parents-page { font-family: 'Roboto', 'Segoe UI', Arial, sans-serif; color: var(--mono-text); }

.pp-head { display: flex; justify-content: space-between; align-items: flex-end; gap: 12px; flex-wrap: wrap; margin-bottom: 14px; }
.pp-head h2 { margin: 0 0 3px; font-size: 20px; font-weight: 600; color: var(--mono-text); }
.pp-head p { margin: 0; font-size: 12.5px; color: var(--mono-muted); }
.pp-head-actions { display: flex; gap: 8px; flex-wrap: wrap; }

.pp-btn { display: inline-flex; align-items: center; justify-content: center; gap: 6px; height: 30px; padding: 0 12px; font-family: inherit; font-size: 12px; font-weight: 500; color: var(--mono-text); background: transparent; border: 1px solid var(--mono-border-strong); border-radius: 6px; cursor: pointer; text-decoration: none; }
.pp-btn:hover { background: var(--mono-hover); }
.pp-btn .mi { font-size: 16px; }
.pp-btn-sm { height: 28px; padding: 0 10px; }
.pp-btn-primary { background: var(--mono-solid); border-color: var(--mono-solid); color: var(--mono-on-solid); }
.pp-btn-primary:hover { background: var(--mono-solid); color: var(--mono-on-solid); opacity: .9; }

.pp-stats { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 10px; margin-bottom: 14px; }
.pp-stat { padding: 10px 12px; background: var(--mono-surface); border: 1px solid var(--mono-border); border-radius: 8px; }
.pp-stat-value { font-size: 18px; font-weight: 600; line-height: 1.2; }
.pp-stat-label { margin-top: 3px; font-size: 10.5px; font-weight: 600; letter-spacing: .5px; text-transform: uppercase; color: var(--mono-muted); }

.pp-panel { background: var(--mono-surface); border: 1px solid var(--mono-border); border-radius: 10px; overflow: hidden; }
.pp-toolbar { display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; padding: 12px 14px; border-bottom: 1px solid var(--mono-border); }
.pp-toolbar h3 { margin: 0; font-size: 14px; font-weight: 600; }
.pp-toolbar p { margin: 2px 0 0; font-size: 12px; color: var(--mono-muted); }
.pp-toolbar-actions { display: flex; gap: 6px; }

.pp-filters { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; padding: 10px 14px; background: var(--mono-surface-2); border-bottom: 1px solid var(--mono-border); }
.pp-search { display: flex; align-items: center; gap: 6px; flex: 1; min-width: 200px; height: 32px; padding: 0 10px; background: var(--mono-surface); border: 1px solid var(--mono-border); border-radius: 6px; }
.pp-search .mi { font-size: 16px; color: var(--mono-muted); }
.pp-search input { flex: 1; min-width: 0; border: none; outline: none; background: transparent; font-family: inherit; font-size: 12.5px; color: var(--mono-text); }
.pp-search-clear { display: none; padding: 2px; border: none; border-radius: 4px; background: none; color: var(--mono-muted); cursor: pointer; }
.pp-search-clear:hover { background: var(--mono-hover); color: var(--mono-text); }
.pp-search-clear .mi { font-size: 16px; }
.pp-select { height: 32px; padding: 0 8px; font-family: inherit; font-size: 12.5px; color: var(--mono-text); background: var(--mono-surface); border: 1px solid var(--mono-border); border-radius: 6px; cursor: pointer; }
.pp-no-results { display: none; align-items: center; gap: 4px; font-size: 12px; color: var(--mono-muted); }
.pp-no-results .mi { font-size: 15px; }

.pp-table-wrap { overflow-x: auto; }
.pp-table { width: 100%; border-collapse: collapse; font-size: 12.5px; }
.pp-table th { padding: 9px 12px; text-align: left; font-size: 10.5px; font-weight: 600; letter-spacing: .6px; text-transform: uppercase; color: var(--mono-muted); background: var(--mono-surface); border-bottom: 1px solid var(--mono-border); white-space: nowrap; }
.pp-table td { padding: 8px 12px; font-size: 12.5px; border-bottom: 1px solid var(--mono-border); vertical-align: middle; }
.pp-table tbody tr:last-child td { border-bottom: none; }
.pp-table tbody tr:hover { background: var(--mono-hover); }
.pp-check { width: 36px; text-align: center; }
.pp-check input { accent-color: var(--mono-solid); }
.pp-name { font-size: 12.5px; font-weight: 600; }
.pp-sub { margin-top: 1px; font-size: 11.5px; color: var(--mono-muted); }
.pp-line { display: flex; align-items: center; gap: 4px; font-size: 12px; color: var(--mono-text-2); }
.pp-line + .pp-line { margin-top: 2px; }
.pp-line .mi { font-size: 14px; color: var(--mono-muted); }
.pp-line-muted { color: var(--mono-muted); }
.pp-amount { font-size: 12.5px; font-weight: 600; }
.pp-muted { font-size: 12px; color: var(--mono-muted); }
.pp-chip { display: inline-flex; align-items: center; height: 20px; padding: 0 8px; font-size: 10px; font-weight: 600; letter-spacing: .4px; text-transform: uppercase; color: var(--mono-text); border: 1px solid var(--mono-border-strong); border-radius: 999px; }
.pp-chip.is-muted { color: var(--mono-muted); border-color: var(--mono-border); }
.pp-actions-col { width: 110px; text-align: right !important; }
.pp-footer { display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; padding: 10px 14px; font-size: 12px; color: var(--mono-muted); }
.parents-page .bulk-actions { display: flex; gap: 6px; }

.pp-alert { display: flex; align-items: center; gap: 8px; padding: 9px 12px; margin-bottom: 12px; font-size: 12.5px; background: var(--mono-surface); border: 1px solid var(--mono-border-strong); border-left-width: 3px; border-radius: 8px; }
.pp-alert .mi { font-size: 18px; }
.pp-empty { padding: 48px 20px; text-align: center; color: var(--mono-muted); background: var(--mono-surface); border: 1px dashed var(--mono-border-strong); border-radius: 10px; }
.pp-empty .mi { font-size: 34px; }
.pp-empty h3 { margin: 8px 0 4px; font-size: 14px; color: var(--mono-text); }
.pp-empty p { margin: 0; font-size: 12px; }

/* Row actions dropdown */
.parents-page .row-actions { position: relative; display: inline-block; }
.parents-page .row-actions-btn { display: inline-flex; align-items: center; gap: 4px; height: 28px; padding: 0 10px; font-family: inherit; font-size: 12px; font-weight: 500; color: var(--mono-text); background: transparent; border: 1px solid var(--mono-border); border-radius: 6px; cursor: pointer; }
.parents-page .row-actions-btn:hover { background: var(--mono-hover); border-color: var(--mono-border-strong); }
.parents-page .row-actions-btn .mi { font-size: 16px; }
.parents-page .row-actions.open .row-actions-btn { background: var(--mono-solid); color: var(--mono-on-solid); border-color: var(--mono-solid); }
.parents-page .row-actions-menu { position: fixed; top: 0; left: 0; z-index: 3000; display: none; min-width: 200px; padding: 6px; background: var(--mono-surface); border: 1px solid var(--mono-border); border-radius: 8px; box-shadow: var(--mono-shadow); }
.parents-page .row-actions.open .row-actions-menu { display: block; }
.parents-page .row-action-item { display: flex; align-items: center; gap: 8px; width: 100%; padding: 7px 10px; border: none; border-radius: 6px; background: transparent; color: var(--mono-text); font-family: inherit; font-size: 12.5px; text-align: left; cursor: pointer; }
.parents-page .row-action-item .mi { font-size: 16px; color: var(--mono-text-2); }
.parents-page .row-action-item:hover { background: var(--mono-hover); }
.parents-page .row-action-divider { height: 1px; margin: 4px 2px; background: var(--mono-border); }

/* Small basic modals */
.pp-modal { display: none; position: fixed; inset: 0; z-index: 9000; align-items: center; justify-content: center; padding: 16px; background: rgba(0, 0, 0, .45); }
.pp-modal.show { display: flex; }
.pp-dialog { width: 100%; max-width: 440px; max-height: 90vh; overflow-y: auto; background: var(--mono-surface); border: 1px solid var(--mono-border); border-radius: 10px; box-shadow: var(--mono-shadow); }
.pp-modal-head { display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 12px 14px; border-bottom: 1px solid var(--mono-border); }
.pp-modal-head h3 { margin: 0; font-size: 14px; font-weight: 600; color: var(--mono-text); }
.pp-close { display: flex; align-items: center; justify-content: center; width: 28px; height: 28px; border: none; border-radius: 6px; background: transparent; color: var(--mono-text-2); cursor: pointer; }
.pp-close:hover { background: var(--mono-hover); }
.pp-close .mi { font-size: 18px; }
.pp-modal-body { padding: 14px; }
.pp-field { margin-bottom: 12px; }
.pp-field label { display: block; margin-bottom: 5px; font-size: 10.5px; font-weight: 600; letter-spacing: .5px; text-transform: uppercase; color: var(--mono-muted); }
.pp-input { width: 100%; height: 34px; padding: 0 10px; box-sizing: border-box; font-family: inherit; font-size: 12.5px; color: var(--mono-text); background: var(--mono-surface-2); border: 1px solid var(--mono-border); border-radius: 6px; }
.pp-textarea { height: auto; min-height: 84px; padding: 8px 10px; resize: vertical; }
.pp-input:focus { outline: none; border-color: var(--mono-border-strong); box-shadow: 0 0 0 2px var(--mono-ring); }
.pp-counter { margin-top: 4px; text-align: right; font-size: 11px; color: var(--mono-muted); }
.pp-quick { display: flex; gap: 6px; margin-bottom: 8px; }
.pp-recipients { max-height: 170px; overflow-y: auto; padding: 4px; border: 1px solid var(--mono-border); border-radius: 6px; }
.pp-recipients .recipient-item { display: flex; align-items: center; gap: 8px; padding: 6px 8px; border-radius: 5px; cursor: pointer; }
.pp-recipients .recipient-item:hover { background: var(--mono-hover); }
.pp-recipients .recipient-item input { margin: 0; accent-color: var(--mono-solid); }
.pp-recipients .recipient-name { font-size: 12px; font-weight: 500; color: var(--mono-text); }
.pp-recipients .recipient-details { margin-top: 1px; font-size: 11px; color: var(--mono-muted); }
.pp-note { margin: 0 0 10px; font-size: 11.5px; color: var(--mono-muted); }
.pp-modal-actions { display: flex; justify-content: flex-end; gap: 8px; margin-top: 14px; }

@media (max-width: 900px) {
    .pp-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
@media (max-width: 560px) {
    .pp-head { align-items: flex-start; }
    .pp-actions-col { width: 92px; }
}
</style>

<div class="parents-page">
<?php if ($message): ?>
<div class="pp-alert <?php echo $message_type; ?>">
    <span class="mi <?php echo 'mi-' . ($message_type == 'success' ? 'check_circle' : 'error'); ?>"></span>
    <span><?php echo htmlspecialchars($message); ?></span>
</div>
<?php endif; ?>

<div class="pp-head">
    <div>
        <h2>Parents</h2>
        <p>Communication and fee records for <?php echo count($parents); ?> parents.</p>
    </div>
    <div class="pp-head-actions">
        <button onclick="openBulkSMSModal()" class="pp-btn pp-btn-primary">
            <span class="mi mi-sms"></span>
            <span>Send SMS</span>
        </button>
        <button onclick="openFeeReminderModal()" class="pp-btn">
            <span class="mi mi-account_balance_wallet"></span>
            <span>Fee reminders</span>
        </button>
        <button onclick="openExamReportModal()" class="pp-btn">
            <span class="mi mi-assessment"></span>
            <span>Exam reports</span>
        </button>
    </div>
</div>

<div class="pp-stats">
    <div class="pp-stat">
        <div class="pp-stat-value"><?php echo number_format($sms_stats['total_sent']); ?></div>
        <div class="pp-stat-label">Total SMS sent</div>
    </div>
    <div class="pp-stat">
        <div class="pp-stat-value"><?php echo number_format($sms_stats['fee_reminders']); ?></div>
        <div class="pp-stat-label">Fee reminders</div>
    </div>
    <div class="pp-stat">
        <div class="pp-stat-value"><?php echo number_format($sms_stats['exam_reports']); ?></div>
        <div class="pp-stat-label">Exam reports</div>
    </div>
    <div class="pp-stat">
        <div class="pp-stat-value"><?php echo number_format($sms_stats['sent_this_month']); ?></div>
        <div class="pp-stat-label">This month</div>
    </div>
</div>

<?php if (empty($parents)): ?>
<div class="pp-empty">
    <span class="mi mi-family_restroom"></span>
    <h3>No parents yet</h3>
    <p>Parents are added automatically when students are registered.</p>
</div>
<?php else: ?>
<div class="pp-panel">
    <div class="pp-toolbar">
        <div>
            <h3>Parents list</h3>
            <p><span id="visibleCount"><?php echo count($parents); ?></span> of <?php echo count($parents); ?> parents</p>
        </div>
        <div class="pp-toolbar-actions">
            <button class="pp-btn pp-btn-sm" onclick="selectAllParents()">
                <span class="mi mi-select_all"></span>
                <span>Select all</span>
            </button>
        </div>
    </div>

    <div class="pp-filters">
        <div class="pp-search" id="searchBox">
            <span class="mi mi-search"></span>
            <input type="text" id="parentSearch" placeholder="Search name, email or phone" oninput="filterParents()">
            <button type="button" onclick="clearSearch()" id="clearBtn" class="pp-search-clear" aria-label="Clear search">
                <span class="mi mi-close"></span>
            </button>
        </div>
        <select id="statusFilter" onchange="filterParents()" class="pp-select">
            <option value="">All status</option>
            <option value="active">Active</option>
            <option value="inactive">Inactive</option>
        </select>
        <select id="childrenFilter" onchange="filterParents()" class="pp-select">
            <option value="">All parents</option>
            <option value="with">With children</option>
            <option value="without">Without children</option>
        </select>
        <select id="gradeFilter" onchange="filterParents()" class="pp-select">
            <option value="">All grades</option>
            <?php foreach ($grade_options as $g): ?>
            <option value="<?php echo htmlspecialchars($g); ?>"><?php echo htmlspecialchars($g); ?></option>
            <?php endforeach; ?>
        </select>
        <select id="classFilter" onchange="filterParents()" class="pp-select">
            <option value="">All classes</option>
            <?php foreach ($class_options as $c): ?>
            <option value="<?php echo htmlspecialchars($c); ?>"><?php echo htmlspecialchars($c); ?></option>
            <?php endforeach; ?>
        </select>
        <span id="noResultsMsg" class="pp-no-results">
            <span class="mi mi-search_off"></span>
            No matches
        </span>
    </div>

    <div class="pp-table-wrap">
        <table class="pp-table" data-export data-export-visible data-import="parents" data-export-title="Parents" data-import-cols="Full Name, Phone, Email, National ID, Occupation, Address">
            <thead>
                <tr>
                    <th class="pp-check">
                        <input type="checkbox" id="selectAllCheckbox" onchange="toggleAllParents()">
                    </th>
                    <th>Parent</th>
                    <th>Contact</th>
                    <th>Children</th>
                    <th>Fee balance</th>
                    <th>Status</th>
                    <th class="pp-actions-col">Actions</th>
                </tr>
            </thead>
            <tbody id="parentsTableBody">
                <?php foreach ($parents as $parent): $row_name = $parent['full_name']; ?>
                <tr class="parent-row"
                    data-parent-name="<?php echo htmlspecialchars($row_name); ?>"
                    data-name="<?php echo strtolower(htmlspecialchars($parent['full_name'])); ?>"
                    data-email="<?php echo strtolower(htmlspecialchars($parent['email'])); ?>"
                    data-phone="<?php echo htmlspecialchars($parent['phone'] ?? ''); ?>"
                    data-status="<?php echo strtolower(htmlspecialchars($parent['status'] ?? 'active')); ?>"
                    data-children="<?php echo (int)$parent['children_count']; ?>"
                    data-classes="<?php echo strtolower(htmlspecialchars($parent['child_classes'] ?? '')); ?>"
                    data-grades="<?php echo strtolower(htmlspecialchars($parent['child_grades'] ?? '')); ?>"
                >
                    <td class="pp-check">
                        <input type="checkbox" class="parent-checkbox" value="<?php echo $parent['id']; ?>" onchange="updateSelectedCount()">
                    </td>
                    <td>
                        <div class="pp-name"><?php echo htmlspecialchars($parent['full_name']); ?></div>
                        <div class="pp-sub"><?php echo htmlspecialchars($parent['email']); ?></div>
                        <?php if ($parent['occupation']): ?>
                        <div class="pp-sub"><?php echo htmlspecialchars($parent['occupation']); ?></div>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($parent['phone']): ?>
                        <div class="pp-line">
                            <span class="mi mi-phone"></span>
                            <?php echo htmlspecialchars($parent['phone']); ?>
                        </div>
                        <?php endif; ?>
                        <?php if ($parent['emergency_contact']): ?>
                        <div class="pp-line pp-line-muted">
                            <span class="mi mi-emergency"></span>
                            <?php echo htmlspecialchars($parent['emergency_contact']); ?>
                        </div>
                        <?php endif; ?>
                    </td>
                    <td>
                        <div class="pp-name" style="font-weight:500;"><?php echo $parent['children_count']; ?> child(ren)</div>
                        <?php if ($parent['children']): ?>
                        <div class="pp-sub" title="<?php echo htmlspecialchars($parent['children']); ?>">
                            <?php
                            $childrenList = explode(', ', $parent['children']);
                            echo htmlspecialchars($childrenList[0]);
                            if (count($childrenList) > 1) echo ' +' . (count($childrenList) - 1);
                            ?>
                        </div>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($parent['total_fee_balance'] > 0): ?>
                        <span class="pp-amount">KES <?php echo number_format($parent['total_fee_balance'], 2); ?></span>
                        <?php else: ?>
                        <span class="pp-muted">No balance</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <span class="pp-chip <?php echo strtolower($parent['status']) === 'active' ? '' : 'is-muted'; ?>">
                            <?php echo ucfirst($parent['status']); ?>
                        </span>
                    </td>
                    <td class="pp-actions-col">
                        <div class="row-actions">
                            <button type="button" class="row-actions-btn" onclick="toggleParentActions(this, event)" aria-haspopup="true" aria-expanded="false" title="Parent actions">
                                <span>Actions</span>
                                <span class="mi mi-expand_more"></span>
                            </button>
                            <div class="row-actions-menu" role="menu">
                                <button type="button" class="row-action-item" role="menuitem" onclick="parentRowAction('view', <?php echo $parent['id']; ?>)">
                                    <span class="mi mi-visibility"></span>
                                    <span>View details</span>
                                </button>
                                <button type="button" class="row-action-item" role="menuitem" onclick="parentRowAction('edit', <?php echo $parent['id']; ?>)">
                                    <span class="mi mi-edit"></span>
                                    <span>Edit parent</span>
                                </button>
                                <button type="button" class="row-action-item" role="menuitem" onclick="parentRowAction('sms', <?php echo $parent['id']; ?>)">
                                    <span class="mi mi-sms"></span>
                                    <span>Send SMS</span>
                                </button>
                                <div class="row-action-divider"></div>
                                <button type="button" class="row-action-item is-danger" role="menuitem" onclick="parentRowAction('delete', <?php echo $parent['id']; ?>)">
                                    <span class="mi mi-delete"></span>
                                    <span>Delete parent</span>
                                </button>
                            </div>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="pp-footer">
        <div><span id="selectedCount">0</span> selected &middot; showing <?php echo count($parents); ?> of <?php echo count($parents); ?> parents</div>
        <div class="bulk-actions" id="bulkActions" style="display: none;">
            <button onclick="bulkSendSMS()" class="pp-btn pp-btn-sm pp-btn-primary">
                <span class="mi mi-sms"></span>
                <span>Send SMS</span>
            </button>
            <button onclick="bulkFeeReminder()" class="pp-btn pp-btn-sm">
                <span class="mi mi-account_balance_wallet"></span>
                <span>Fee reminder</span>
            </button>
        </div>
    </div>
</div>
<?php endif; ?>
<!-- Send SMS modal -->
<div id="bulkSMSModal" class="pp-modal">
    <div class="pp-dialog">
        <div class="pp-modal-head">
            <h3>Send SMS</h3>
            <button onclick="closeBulkSMSModal()" class="pp-close" aria-label="Close">
                <span class="mi mi-close"></span>
            </button>
        </div>
        <form id="bulkSMSForm" method="POST" class="pp-modal-body">
            <input type="hidden" name="action" value="send_sms">

            <div class="pp-field">
                <label>Message type</label>
                <select name="message_type" class="pp-input" required>
                    <option value="general">General</option>
                    <option value="announcement">Announcement</option>
                    <option value="reminder">Reminder</option>
                    <option value="emergency">Emergency</option>
                </select>
            </div>

            <div class="pp-field">
                <label for="message_text">Message</label>
                <textarea name="message_text" id="message_text" class="pp-input pp-textarea" rows="4"
                          placeholder="Write your message" required maxlength="160"></textarea>
                <div class="pp-counter"><span id="charCount">0</span>/160</div>
            </div>

            <div class="pp-field">
                <label>Recipients</label>
                <div class="pp-quick" id="smsQuickSelect">
                    <button type="button" onclick="selectAllParentsInModal()" class="pp-btn pp-btn-sm">Select all</button>
                    <button type="button" onclick="selectParentsWithBalance()" class="pp-btn pp-btn-sm">Reachable only</button>
                </div>
                <div class="pp-recipients" id="recipientsList">
                    <?php foreach ($parents as $parent): ?>
                    <label class="recipient-item">
                        <input type="checkbox" name="parent_ids[]" value="<?php echo $parent['id']; ?>" class="modal-parent-checkbox">
                        <div class="recipient-info">
                            <div class="recipient-name"><?php echo htmlspecialchars($parent['full_name']); ?></div>
                            <div class="recipient-details">
                                <?php echo htmlspecialchars($parent['phone'] ?: 'No phone'); ?> &middot;
                                <?php echo $parent['children_count']; ?> child(ren)
                            </div>
                        </div>
                    </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="pp-modal-actions">
                <button type="button" onclick="closeBulkSMSModal()" class="pp-btn">Cancel</button>
                <button type="submit" class="pp-btn pp-btn-primary">
                    <span class="mi mi-send"></span>
                    <span>Send</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Fee reminder modal -->
<div id="feeReminderModal" class="pp-modal">
    <div class="pp-dialog">
        <div class="pp-modal-head">
            <h3>Fee reminders</h3>
            <button onclick="closeFeeReminderModal()" class="pp-close" aria-label="Close">
                <span class="mi mi-close"></span>
            </button>
        </div>
        <form id="feeReminderForm" method="POST" class="pp-modal-body">
            <input type="hidden" name="action" value="send_fee_reminder">

            <p class="pp-note">Only parents with an outstanding balance will receive a message.</p>

            <div class="pp-field">
                <label>Recipients</label>
                <div class="pp-quick">
                    <button type="button" onclick="selectParentsWithBalanceOnly()" class="pp-btn pp-btn-sm">With balance</button>
                    <button type="button" onclick="selectAllParentsInFeeModal()" class="pp-btn pp-btn-sm">All listed</button>
                </div>
                <div class="pp-recipients" id="feeRecipientsList">
                    <?php foreach ($parents as $parent): ?>
                    <?php if ($parent['total_fee_balance'] > 0): ?>
                    <label class="recipient-item">
                        <input type="checkbox" name="parent_ids[]" value="<?php echo $parent['id']; ?>" class="fee-parent-checkbox" checked>
                        <div class="recipient-info">
                            <div class="recipient-name"><?php echo htmlspecialchars($parent['full_name']); ?></div>
                            <div class="recipient-details">
                                Balance: KES <?php echo number_format($parent['total_fee_balance'], 2); ?> &middot;
                                <?php echo $parent['children_count']; ?> child(ren)
                            </div>
                        </div>
                    </label>
                    <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="pp-modal-actions">
                <button type="button" onclick="closeFeeReminderModal()" class="pp-btn">Cancel</button>
                <button type="submit" class="pp-btn pp-btn-primary">
                    <span class="mi mi-send"></span>
                    <span>Send reminders</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Exam report modal -->
<div id="examReportModal" class="pp-modal">
    <div class="pp-dialog">
        <div class="pp-modal-head">
            <h3>Exam reports</h3>
            <button onclick="closeExamReportModal()" class="pp-close" aria-label="Close">
                <span class="mi mi-close"></span>
            </button>
        </div>
        <form id="examReportForm" method="POST" class="pp-modal-body">
            <input type="hidden" name="action" value="send_exam_report">

            <div class="pp-field">
                <label for="exam_id">Exam</label>
                <select name="exam_id" id="exam_id" class="pp-input" required>
                    <option value="">Choose an exam</option>
                    <?php foreach ($exams as $exam): ?>
                    <option value="<?php echo $exam['id']; ?>">
                        <?php echo htmlspecialchars($exam['exam_name']); ?> - <?php echo date('M Y', strtotime($exam['exam_date'])); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <p class="pp-note">Only parents whose children have results for this exam will receive a message.</p>

            <div class="pp-field">
                <label>Recipients</label>
                <div class="pp-quick">
                    <button type="button" onclick="selectAllParentsInExamModal()" class="pp-btn pp-btn-sm">Select all</button>
                </div>
                <div class="pp-recipients" id="examRecipientsList">
                    <?php foreach ($parents as $parent): ?>
                    <label class="recipient-item">
                        <input type="checkbox" name="parent_ids[]" value="<?php echo $parent['id']; ?>" class="exam-parent-checkbox">
                        <div class="recipient-info">
                            <div class="recipient-name"><?php echo htmlspecialchars($parent['full_name']); ?></div>
                            <div class="recipient-details">
                                <?php echo $parent['children_count']; ?> child(ren) &middot;
                                <?php echo htmlspecialchars($parent['phone'] ?: 'No phone'); ?>
                            </div>
                        </div>
                    </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="pp-modal-actions">
                <button type="button" onclick="closeExamReportModal()" class="pp-btn">Cancel</button>
                <button type="submit" class="pp-btn pp-btn-primary">
                    <span class="mi mi-send"></span>
                    <span>Send reports</span>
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
function openBulkSMSModal(isSingle = false) {
    const selectedCheckboxes = document.querySelectorAll('.parent-checkbox:checked');
    const modal = document.getElementById('bulkSMSModal');
    
    if (selectedCheckboxes.length === 0) {
        showNotification('Please select at least one parent', 'warning');
        return;
    }

    const selectedValues = new Set();
    selectedCheckboxes.forEach(cb => selectedValues.add(cb.value));

    // In single mode only the chosen parent is listed and selectable
    document.querySelectorAll('.modal-parent-checkbox').forEach(checkbox => {
        const match = selectedValues.has(checkbox.value);
        checkbox.checked = match;
        const item = checkbox.closest('.recipient-item');
        if (item) {
            item.style.display = (!isSingle || match) ? '' : 'none';
        }
    });

    const quick = document.getElementById('smsQuickSelect');
    if (quick) {
        quick.style.display = isSingle ? 'none' : '';
    }
    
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
            charCount.textContent = this.value.length;
        });
    }
});

// Parent management functions
function viewParent(parentId) {
    window.location.href = `parent_details.php?id=${parentId}`;
}

function editParent(parentId) {
    window.location.href = `edit_parent.php?id=${parentId}`;
}

function deleteParent(parentId, parentName) {
    if (confirm(`Delete parent "${parentName}"?\n\nThe parent account, login access and communication history are removed. Student records are kept. This cannot be undone.`)) {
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
    // Select the parent and open SMS modal in single-recipient mode
    const parentCheckbox = document.querySelector(`.parent-checkbox[value="${parentId}"]`);
    if (parentCheckbox) {
        // Clear all selections first
        document.querySelectorAll('.parent-checkbox').forEach(cb => cb.checked = false);
        parentCheckbox.checked = true;
        updateSelectedCount();
        openBulkSMSModal(true);
    }
}

// ── Row actions dropdown ─────────────────────────────────────────────────────
function parentRowAction(action, parentId) {
    closeParentActionMenus();

    switch (action) {
        case 'view':     viewParent(parentId); break;
        case 'edit':     editParent(parentId); break;
        case 'sms':      sendSMSToParent(parentId); break;
        case 'delete': {
            const checkbox = document.querySelector('.parent-checkbox[value="' + parentId + '"]');
            const row = checkbox ? checkbox.closest('tr') : null;
            deleteParent(parentId, row ? row.dataset.parentName : 'this parent');
            break;
        }
    }
}

function toggleParentActions(btn, event) {
    if (event) event.stopPropagation();
    const wrap = btn.closest('.row-actions');
    if (!wrap) return;

    const wasOpen = wrap.classList.contains('open');
    closeParentActionMenus();
    if (wasOpen) return;

    wrap.classList.add('open');
    btn.setAttribute('aria-expanded', 'true');
    positionParentActionsMenu(wrap);
}

function positionParentActionsMenu(wrap) {
    const btn = wrap.querySelector('.row-actions-btn');
    const menu = wrap.querySelector('.row-actions-menu');
    if (!btn || !menu) return;

    const rect = btn.getBoundingClientRect();
    const menuWidth = menu.offsetWidth;
    const menuHeight = menu.offsetHeight;

    let left = rect.right - menuWidth;
    left = Math.max(8, Math.min(left, window.innerWidth - menuWidth - 8));

    let top = rect.bottom + 6;
    if (top + menuHeight > window.innerHeight - 8) {
        top = Math.max(8, rect.top - menuHeight - 6);
    }

    menu.style.left = left + 'px';
    menu.style.top = top + 'px';
}

function closeParentActionMenus() {
    document.querySelectorAll('.row-actions.open').forEach(function (wrap) {
        wrap.classList.remove('open');
        const btn = wrap.querySelector('.row-actions-btn');
        if (btn) btn.setAttribute('aria-expanded', 'false');
    });
}

document.addEventListener('click', function (e) {
    if (!e.target.closest('.row-actions')) closeParentActionMenus();
});
document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') closeParentActionMenus();
});
window.addEventListener('scroll', closeParentActionMenus, true);
window.addEventListener('resize', closeParentActionMenus);

// ── Live Search & Filter ──────────────────────────────────────────────────
function filterParents() {
    const query          = document.getElementById('parentSearch').value.toLowerCase().trim();
    const statusFilter   = document.getElementById('statusFilter').value.toLowerCase();
    const childrenFilter = document.getElementById('childrenFilter').value;
    const gradeFilter    = (document.getElementById('gradeFilter').value || '').toLowerCase();
    const classFilter    = (document.getElementById('classFilter').value || '').toLowerCase();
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
        const grades   = (row.dataset.grades  || '').split('|').filter(Boolean);
        const classes  = (row.dataset.classes || '').split('|').filter(Boolean);

        const matchesText   = !query || name.includes(query) || email.includes(query) || phone.includes(query);
        const matchesStatus = !statusFilter || status === statusFilter;
        const matchesChild  = !childrenFilter
            || (childrenFilter === 'with'    && children > 0)
            || (childrenFilter === 'without' && children === 0);
        const matchesGrade  = !gradeFilter || grades.includes(gradeFilter);
        const matchesClass  = !classFilter || classes.includes(classFilter);

        const show = matchesText && matchesStatus && matchesChild && matchesGrade && matchesClass;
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
    // Deep link from parent details: message one specific parent
    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.get('action') === 'sms' && urlParams.get('id')) {
        const parentId = urlParams.get('id');
        history.replaceState(null, '', 'parents.php');
        sendSMSToParent(parentId);
    }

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
    if (e.target.classList.contains('pp-modal')) {
        e.target.classList.remove('show');
    }
});

document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        document.querySelectorAll('.pp-modal.show').forEach(function(modal) {
            modal.classList.remove('show');
        });
    }
});
</script>
</div>

<?php include 'includes/footer.php'; ?>
