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
            case 'buy_sms_credits':
                $credits = (int)$_POST['credits'];
                $user_id = $_SESSION['user_id'];
                
                if ($credits > 0 && $credits <= 1000) {
                    try {
                        require_once 'includes/sms_credit_functions.php';
                        
                        if (addSchoolSMSCredits($db, $credits)) {
                            // Log the purchase
                            logSMSTransaction($db, $user_id, 'credit', $credits, "Purchased $credits SMS credits");
                            
                            $new_balance = getSchoolSMSBalance($db);
                            $message = "Successfully purchased $credits SMS credits. New balance: $new_balance";
                            $message_type = 'success';
                        } else {
                            $message = "Failed to add SMS credits. Please try again.";
                            $message_type = 'error';
                        }
                    } catch (Exception $e) {
                        $message = "Error purchasing SMS credits: " . $e->getMessage();
                        $message_type = 'error';
                    }
                } else {
                    $message = "Invalid credit amount. Please enter between 1 and 1000 credits.";
                    $message_type = 'error';
                }
                break;
                
            case 'send_sms':
                $recipients = isset($_POST['recipients']) ? sanitize($_POST['recipients']) : '';
                $sms_message = isset($_POST['sms_message']) ? sanitize($_POST['sms_message']) : '';
                $recipient_type = isset($_POST['recipient_type']) ? sanitize($_POST['recipient_type']) : 'manual';
                $selected_grade = isset($_POST['selected_grade']) ? sanitize($_POST['selected_grade']) : '';
                $selected_stream = isset($_POST['selected_stream']) ? sanitize($_POST['selected_stream']) : '';
                
                // Validation
                if (empty($sms_message)) {
                    $message = "Please provide a message.";
                    $message_type = 'error';
                    break;
                }
                
                // Only check recipients for manual type
                if ($recipient_type == 'manual' && empty($recipients)) {
                    $message = "Please provide phone numbers for manual recipients.";
                    $message_type = 'error';
                    break;
                }
                
                try {
                    // Get SMS API settings
                    $stmt = $db->prepare("SELECT * FROM api_settings WHERE api_type = 'sms' LIMIT 1");
                    $stmt->execute();
                    $sms_settings = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    if (!$sms_settings || empty($sms_settings['api_key'])) {
                        $message = "SMS API not configured. Please configure SMS settings first.";
                        $message_type = 'error';
                        break;
                    }
                    
                    // Include SMS helper
                    require_once 'includes/sms_helper.php';
                    $sms = new BlessedTextsSMS($sms_settings['api_key'], $sms_settings['sender_id']);
                    
                    // Process recipients based on type
                    $phone_numbers = [];
                    
                    if ($recipient_type == 'manual') {
                        // Manual phone numbers
                        $numbers = explode(',', $recipients);
                        foreach ($numbers as $number) {
                            $formatted = BlessedTextsSMS::formatPhoneNumber(trim($number));
                            if (!empty($formatted)) {
                                $phone_numbers[] = $formatted;
                            }
                        }
                    } else {
                        // Get phone numbers from database based on recipient type
                        switch ($recipient_type) {
                            case 'all_teachers':
                                $stmt = $db->query("SELECT t.phone FROM teachers t JOIN users u ON t.user_id = u.id WHERE u.status = 'active' AND t.phone IS NOT NULL AND t.phone != ''");
                                break;
                            case 'all_parents':
                                $stmt = $db->query("SELECT p.phone FROM parents p JOIN users u ON p.user_id = u.id WHERE u.status = 'active' AND p.phone IS NOT NULL AND p.phone != ''");
                                break;
                            case 'all_staff':
                                // Get phone numbers from users table and teachers table
                                $stmt = $db->query("
                                    SELECT u.phone FROM users u WHERE u.role IN ('teacher', 'admin', 'super_admin') AND u.status = 'active' AND u.phone IS NOT NULL AND u.phone != ''
                                    UNION
                                    SELECT t.phone FROM teachers t JOIN users u ON t.user_id = u.id WHERE u.status = 'active' AND t.phone IS NOT NULL AND t.phone != ''
                                ");
                                break;
                            case 'students_by_grade':
                                if (empty($selected_grade)) {
                                    $message = "Please select a grade for student SMS.";
                                    $message_type = 'error';
                                    break 2;
                                }
                                
                                // Build query based on grade and stream selection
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
                                
                                // Add stream filter if selected
                                if (!empty($selected_stream) && $selected_stream !== 'all') {
                                    $query .= " AND c.stream_name = ?";
                                    $params[] = $selected_stream;
                                }
                                
                                $stmt = $db->prepare($query);
                                $stmt->execute($params);
                                break;
                            case 'students_by_stream':
                                if (empty($selected_stream)) {
                                    $message = "Please select a stream for student SMS.";
                                    $message_type = 'error';
                                    break 2;
                                }
                                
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
                        }
                        
                        if (isset($stmt)) {
                            $results = $stmt->fetchAll(PDO::FETCH_COLUMN);
                            foreach ($results as $phone) {
                                $formatted = BlessedTextsSMS::formatPhoneNumber($phone);
                                if (!empty($formatted)) {
                                    $phone_numbers[] = $formatted;
                                }
                            }
                        }
                    }
                    
                    if (empty($phone_numbers)) {
                        $message = "No valid phone numbers found.";
                        $message_type = 'error';
                        break;
                    }
                    
                    // Include SMS wrapper with balance logic
                    require_once 'includes/sms_wrapper.php';
                    
                    // Use the new SMS wrapper function
                    $result = sendSMSWithBalance($db, $_SESSION['user_id'], $phone_numbers, $sms_message);
                    
                    if ($result['success']) {
                        // Log SMS in database
                        $stmt = $db->prepare("INSERT INTO sms_logs (recipient_type, recipients_count, message, status, cost, sent_at) VALUES (?, ?, ?, 'sent', ?, NOW())");
                        $stmt->execute([$recipient_type, count($phone_numbers), $sms_message, $result['cost'] ?? count($phone_numbers)]);
                        
                        $message = $result['message'] . ". School SMS Balance: " . $result['school_balance'];
                        $message_type = 'success';
                    } else {
                        $message = $result['error'] . " School SMS Balance: " . $result['school_balance'];
                        $message_type = 'error';
                    }
                    
                } catch (Exception $e) {
                    $message = "Error sending SMS: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
                
            case 'configure_sms':
                $api_key = isset($_POST['api_key']) ? sanitize($_POST['api_key']) : '';
                $sender_id = isset($_POST['sender_id']) ? sanitize($_POST['sender_id']) : '';
                $provider = isset($_POST['provider']) ? sanitize($_POST['provider']) : 'BlessedTexts';
                
                if (empty($api_key) || empty($sender_id)) {
                    $message = "Please provide API key and sender ID.";
                    $message_type = 'error';
                    break;
                }
                
                try {
                    // Check if SMS settings exist
                    $stmt = $db->prepare("SELECT COUNT(*) FROM api_settings WHERE api_type = 'sms'");
                    $stmt->execute();
                    $exists = $stmt->fetchColumn() > 0;
                    
                    if ($exists) {
                        // Update existing settings
                        $stmt = $db->prepare("UPDATE api_settings SET provider = ?, api_key = ?, sender_id = ? WHERE api_type = 'sms'");
                        $stmt->execute([$provider, $api_key, $sender_id]);
                    } else {
                        // Insert new settings
                        $stmt = $db->prepare("INSERT INTO api_settings (api_type, provider, api_key, sender_id) VALUES ('sms', ?, ?, ?)");
                        $stmt->execute([$provider, $api_key, $sender_id]);
                    }
                    
                    $message = "SMS API configured successfully!";
                    $message_type = 'success';
                } catch (PDOException $e) {
                    $message = "Error configuring SMS API: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
                
            case 'register_sender_id':
                $school_name = isset($_POST['school_name']) ? sanitize($_POST['school_name']) : '';
                $sender_id = isset($_POST['desired_sender_id']) ? sanitize($_POST['desired_sender_id']) : '';
                $contact_person = isset($_POST['contact_person']) ? sanitize($_POST['contact_person']) : '';
                $contact_phone = isset($_POST['contact_phone']) ? sanitize($_POST['contact_phone']) : '';
                $contact_email = isset($_POST['contact_email']) ? sanitize($_POST['contact_email']) : '';
                $business_type = isset($_POST['business_type']) ? sanitize($_POST['business_type']) : '';
                
                if (empty($school_name) || empty($sender_id) || empty($contact_person) || empty($contact_phone)) {
                    $message = "Please fill in all required fields.";
                    $message_type = 'error';
                    break;
                }
                
                try {
                    // Prepare SMS message with registration details
                    $sms_message = "NEW SMS SENDER ID REGISTRATION REQUEST\n\n";
                    $sms_message .= "School: " . $school_name . "\n";
                    $sms_message .= "Desired Sender ID: " . $sender_id . "\n";
                    $sms_message .= "Contact Person: " . $contact_person . "\n";
                    $sms_message .= "Phone: " . $contact_phone . "\n";
                    $sms_message .= "Email: " . $contact_email . "\n";
                    $sms_message .= "Business Type: " . $business_type . "\n\n";
                    $sms_message .= "Please call back to complete registration.";
                    
                    // Get SMS settings
                    $stmt = $db->prepare("SELECT * FROM api_settings WHERE api_type = 'sms' LIMIT 1");
                    $stmt->execute();
                    $sms_config = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    if ($sms_config && !empty($sms_config['api_key'])) {
                        require_once 'includes/sms_helper.php';
                        $sms = new BlessedTextsSMS($sms_config['api_key'], $sms_config['sender_id']);
                        
                        // Send SMS to 0790554926
                        $result = $sms->sendSMS('254790554926', $sms_message);
                        
                        if ($result['success']) {
                            // Log the registration request
                            $stmt = $db->prepare("INSERT INTO sms_logs (recipient_type, recipient_id, phone_number, message, status, sent_at) VALUES ('admin', ?, ?, ?, 'sent', NOW())");
                            $stmt->execute([0, '254790554926', $sms_message]);
                            
                            $message = "Sender ID registration request submitted successfully! We will call you back shortly to complete the registration.";
                            $message_type = 'success';
                        } else {
                            $message = "Failed to send registration request: " . ($result['message'] ?? 'Unknown error');
                            $message_type = 'error';
                        }
                    } else {
                        $message = "SMS API not configured. Please configure SMS settings first.";
                        $message_type = 'error';
                    }
                } catch (Exception $e) {
                    $message = "Error submitting registration: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
        }
    }
}

// Handle error messages from redirects
if (isset($_SESSION['error_message'])) {
    $message = $_SESSION['error_message'];
    $message_type = 'error';
    unset($_SESSION['error_message']);
}

// Handle URL error parameters
if (isset($_GET['error'])) {
    switch ($_GET['error']) {
        case 'network':
            $message = "Network error: Unable to connect to payment gateway. Please check your internet connection and try again.";
            break;
        case 'gateway_down':
            $message = "Payment gateway is temporarily unavailable. Please try again in a few minutes.";
            break;
        case 'api_error':
            $code = $_GET['code'] ?? 'unknown';
            $message = "Payment API error (HTTP {$code}). Please try again or contact support.";
            break;
        case 'payment_failed':
            $message = "Payment initiation failed. Please verify your details and try again.";
            break;
        default:
            $message = "An error occurred during payment processing. Please try again.";
    }
    $message_type = 'error';
}

// Get SMS settings
$sms_settings = null;
try {
    $stmt = $db->prepare("SELECT * FROM api_settings WHERE api_type = 'sms' LIMIT 1");
    $stmt->execute();
    $sms_settings = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    // SMS settings table might not exist, we'll handle this in the interface
}

// Get SMS balance from school settings (local credits)
// Get SMS balances
require_once 'includes/sms_credit_functions.php';
$school_sms_balance = getSchoolSMSBalance($db);
$user_sms_balance = getUserSMSBalance($db, $_SESSION['user_id']);
$local_sms_balance = $school_sms_balance; // For backward compatibility

// Get SMS balance from API if configured
$sms_balance = null;
if ($sms_settings && !empty($sms_settings['api_key'])) {
    try {
        require_once 'includes/sms_helper.php';
        $sms = new BlessedTextsSMS($sms_settings['api_key'], $sms_settings['sender_id']);
        $balance_result = $sms->getBalance();
        if ($balance_result['success']) {
            $sms_balance = $balance_result['balance'];
        }
    } catch (Exception $e) {
        // Balance check failed, continue without it
    }
}

// Get recent SMS logs
$sms_logs = [];
try {
    $stmt = $db->query("SELECT * FROM sms_logs ORDER BY sent_at DESC LIMIT 10");
    $sms_logs = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    // SMS logs table might not exist
}

// Get statistics
$stats = [];
try {
    $stmt = $db->query("SELECT COUNT(*) as count FROM users WHERE role = 'teacher' AND status = 'active'");
    $stats['teachers'] = $stmt->fetch()['count'];
    
    $stmt = $db->query("SELECT COUNT(*) as count FROM users WHERE role = 'parent' AND status = 'active'");
    $stats['parents'] = $stmt->fetch()['count'];
    
    $stmt = $db->query("SELECT COUNT(*) as count FROM students WHERE status = 'active'");
    $stats['students'] = $stmt->fetch()['count'];
} catch (Exception $e) {
    $stats = ['teachers' => 0, 'parents' => 0, 'students' => 0];
}

// Get grades and streams for SMS filtering
try {
    // Get all grades
    $stmt = $db->query("SELECT DISTINCT grade_name FROM cbc_grades ORDER BY grade_number");
    $grades = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    // Get all streams
    $stmt = $db->query("SELECT DISTINCT stream_name FROM classes WHERE stream_name IS NOT NULL AND stream_name != '' ORDER BY stream_name");
    $streams = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    // Get grade-stream combinations with student counts
    $stmt = $db->query("
        SELECT c.grade_level, c.stream_name, COUNT(s.id) as student_count
        FROM classes c 
        LEFT JOIN students s ON c.id = s.class_id AND s.status = 'active'
        LEFT JOIN student_parents sp ON s.id = sp.student_id
        LEFT JOIN parents p ON sp.parent_id = p.id
        WHERE p.phone IS NOT NULL AND p.phone != ''
        GROUP BY c.grade_level, c.stream_name
        ORDER BY c.grade_level, c.stream_name
    ");
    $grade_stream_stats = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $grades = [];
    $streams = [];
    $grade_stream_stats = [];
}

$page_title = "SMS Communication";
include 'includes/header.php';
?>
<style>
/* SMS Page Styles */
.sms-container {
    display: grid;
    grid-template-columns: 1fr 300px;
    gap: 24px;
    margin-bottom: 24px;
}

.sms-main {
    background: #ffffff;
    border-radius: 4px;
    padding: 24px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1), 0 1px 2px rgba(0,0,0,0.06);
}

.sms-sidebar {
    display: flex;
    flex-direction: column;
    gap: 16px;
}

.stats-card {
    background: #ffffff;
    border-radius: 4px;
    padding: 20px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1), 0 1px 2px rgba(0,0,0,0.06);
}

.stats-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 16px;
}

.stats-title {
    font-size: 14px;
    font-weight: 500;
    color: #202124;
    margin: 0;
}

.stats-value {
    font-size: 24px;
    font-weight: 400;
    color: #1976d2;
    margin: 0;
}

.balance-card {
    background: linear-gradient(135deg, #1976d2, #1565c0);
    color: white;
    text-align: center;
}

.balance-card .stats-title {
    color: rgba(255,255,255,0.9);
}

.balance-card .stats-value {
    color: white;
    font-size: 28px;
    font-weight: 500;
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

.form-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 16px;
}

.recipient-type {
    display: flex;
    gap: 16px;
    margin-bottom: 16px;
}

.recipient-type label {
    display: flex;
    align-items: center;
    gap: 8px;
    cursor: pointer;
    font-size: 14px;
    color: #202124;
}

.recipient-type input[type="radio"] {
    margin: 0;
}

.message-counter {
    text-align: right;
    font-size: 12px;
    color: #5f6368;
    margin-top: 4px;
}

.material-btn {
    padding: 12px 24px;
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
    box-shadow: 0 2px 8px rgba(0,0,0,0.2);
    transform: translateY(-1px);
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

.material-btn[style*="background: #2e7d32"]:hover {
    background: #1b5e20 !important;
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

.material-alert .material-icons {
    margin-right: 12px;
    font-size: 20px;
}

.logs-table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 20px;
}

.logs-table th {
    padding: 12px;
    text-align: left;
    font-size: 12px;
    font-weight: 500;
    color: #5f6368;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    background: #fafafa;
    border-bottom: 1px solid #e0e0e0;
}

.logs-table td {
    padding: 12px;
    border-bottom: 1px solid #e0e0e0;
    font-size: 14px;
    color: #202124;
}

.status-chip {
    padding: 4px 12px;
    border-radius: 16px;
    font-size: 12px;
    font-weight: 500;
}

.status-chip.sent {
    background: #e8f5e9;
    color: #2e7d32;
}

.status-chip.failed {
    background: #ffebee;
    color: #c62828;
}

.config-section {
    background: #f8f9fa;
    border-radius: 4px;
    padding: 20px;
    margin-top: 24px;
}

.config-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 16px;
}

.config-title {
    font-size: 16px;
    font-weight: 500;
    color: #202124;
    margin: 0;
}

.toggle-btn {
    background: none;
    border: none;
    color: #1976d2;
    cursor: pointer;
    font-size: 14px;
    display: flex;
    align-items: center;
    gap: 4px;
}

.config-form {
    display: none;
}

.config-form.show {
    display: block;
}

/* Mobile Responsive */
@media (max-width: 768px) {
    .sms-container {
        grid-template-columns: 1fr;
    }
    
    .form-row {
        grid-template-columns: 1fr;
    }
    
    .recipient-type {
        flex-direction: column;
        gap: 8px;
    }
}
</style>

<?php if ($message): ?>
<div class="material-alert <?php echo $message_type; ?>">
    <span class="material-icons"><?php echo $message_type == 'success' ? 'check_circle' : 'error'; ?></span>
    <span><?php echo htmlspecialchars($message); ?></span>
</div>
<?php endif; ?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px;">
    <div>
        <h2 style="font-size: 24px; font-weight: 500; color: #202124; margin: 0 0 8px 0;">SMS Communication</h2>
        <p style="color: #5f6368; font-size: 14px; margin: 0;">Send SMS messages to teachers, parents, and students</p>
    </div>
    
    <button onclick="openRechargeModal()" style="display: flex; align-items: center; gap: 8px; padding: 10px 20px; background: linear-gradient(135deg, #f57c00 0%, #e65100 100%); color: white; border: none; border-radius: 4px; font-weight: 500; cursor: pointer; box-shadow: 0 2px 4px rgba(0,0,0,0.2); transition: all 0.2s;">
        <span class="material-icons" style="font-size: 20px;">add_card</span>
        <span>Recharge SMS Credits</span>
    </button>
    
</div>

<div class="sms-container">
    <!-- Main SMS Form -->
    <div class="sms-main">
        <h3 style="margin: 0 0 20px 0; font-size: 18px; font-weight: 500;">Send SMS Message</h3>
        
        <form method="POST" action="">
            <input type="hidden" name="action" value="send_sms">
            
            <div class="form-group">
                <label>Select Recipients</label>
                <div class="recipient-type">
                    <label>
                        <input type="radio" name="recipient_type" value="manual" checked onchange="toggleRecipientInput()">
                        Manual Phone Numbers
                    </label>
                    <label>
                        <input type="radio" name="recipient_type" value="all_teachers" onchange="toggleRecipientInput()">
                        All Teachers (<?php echo $stats['teachers']; ?>)
                    </label>
                    <label>
                        <input type="radio" name="recipient_type" value="all_parents" onchange="toggleRecipientInput()">
                        All Parents (<?php echo $stats['parents']; ?>)
                    </label>
                    <label>
                        <input type="radio" name="recipient_type" value="all_staff" onchange="toggleRecipientInput()">
                        All Staff
                    </label>
                    <label>
                        <input type="radio" name="recipient_type" value="students_by_grade" onchange="toggleRecipientInput()">
                        Students by Grade
                    </label>
                    <label>
                        <input type="radio" name="recipient_type" value="students_by_stream" onchange="toggleRecipientInput()">
                        Students by Stream
                    </label>
                </div>
            </div>
            
            <!-- Grade and Stream Selection -->
            <div class="form-group" id="grade-stream-selection" style="display: none;">
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                    <div>
                        <label for="selected_grade">Select Grade</label>
                        <select id="selected_grade" name="selected_grade" class="form-control" onchange="updateStreamOptions()">
                            <option value="">Choose Grade</option>
                            <?php foreach ($grades as $grade): ?>
                                <option value="<?php echo htmlspecialchars($grade); ?>"><?php echo htmlspecialchars($grade); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="selected_stream">Select Stream (Optional)</label>
                        <select id="selected_stream" name="selected_stream" class="form-control">
                            <option value="all">All Streams</option>
                            <?php foreach ($streams as $stream): ?>
                                <option value="<?php echo htmlspecialchars($stream); ?>"><?php echo htmlspecialchars($stream); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                
                <!-- Student Count Preview -->
                <div id="student-count-preview" style="margin-top: 12px; padding: 12px; background: #f8f9fa; border-radius: 4px; border-left: 4px solid #1976d2; display: none;">
                    <div style="display: flex; align-items: center; gap: 8px; color: #1976d2;">
                        <span class="material-icons" style="font-size: 18px;">info</span>
                        <span id="preview-text">Select grade to see student count</span>
                    </div>
                </div>
            </div>
            
            <div class="form-group" id="manual-recipients">
                <label for="recipients">Phone Numbers *</label>
                <input type="text" id="recipients" name="recipients" class="form-control" 
                       placeholder="254722000000, 254733000000, ..." required>
                <small style="color: #5f6368; font-size: 12px;">Enter phone numbers separated by commas. Use international format (254...)</small>
            </div>
            
            <div class="form-group">
                <label for="sms_message">Message *</label>
                <textarea id="sms_message" name="sms_message" class="form-control" rows="4" 
                          placeholder="Type your message here..." required maxlength="160" onkeyup="updateCounter()"></textarea>
                <div class="message-counter">
                    <span id="char-count">0</span>/160 characters
                </div>
            </div>
            
            <div style="display: flex; gap: 12px; margin-top: 24px;">
                <button type="submit" class="material-btn" style="background: #1976d2; color: white;" 
                        <?php echo (!$sms_settings || empty($sms_settings['api_key'])) ? 'disabled title="Configure SMS API first"' : ''; ?>>
                    <span class="material-icons">send</span>
                    <span>Send SMS</span>
                </button>
                <button type="button" onclick="clearForm()" class="material-btn outlined">
                    <span class="material-icons">clear</span>
                    <span>Clear</span>
                </button>
            </div>
        </form>
    </div>
    
    <!-- Sidebar -->
    <div class="sms-sidebar">
        <!-- SMS Credits and Recharge Button -->
        <div style="display: flex; gap: 12px; margin-bottom: 20px; align-items: center;">
            <!-- SMS Credits Display -->
            <div style="background: #2196f3; color: white; padding: 12px 16px; border-radius: 8px; display: flex; flex-direction: column; align-items: center; min-width: 120px;">
                <div style="font-size: 11px; font-weight: 500; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 4px;">SCHOOL SMS CREDITS</div>
                <div style="font-size: 32px; font-weight: bold; line-height: 1;"><?php echo number_format($local_sms_balance); ?></div>
                <div style="font-size: 11px; opacity: 0.9; margin-top: 2px;">Credits Available</div>
            </div>
            
            <!-- Recharge Button -->
            <button onclick="openRechargeModal()" style="background: #00bcd4; color: white; border: none; padding: 16px 24px; border-radius: 8px; font-weight: 500; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 8px; transition: all 0.2s; box-shadow: 0 2px 4px rgba(0,0,0,0.1); flex: 1;">
                <span class="material-icons" style="font-size: 20px;">account_balance_wallet</span>
                Recharge SMS Credits
            </button>
        </div>
        
        <!-- Quick Stats -->
        <div class="stats-card">
            <div class="stats-header">
                <h4 class="stats-title">Teachers</h4>
                <span class="material-icons" style="color: #388e3c;">people</span>
            </div>
            <div class="stats-value" style="color: #388e3c;"><?php echo number_format($stats['teachers']); ?></div>
        </div>
        
        <div class="stats-card">
            <div class="stats-header">
                <h4 class="stats-title">Parents</h4>
                <span class="material-icons" style="color: #f57c00;">family_restroom</span>
            </div>
            <div class="stats-value" style="color: #f57c00;"><?php echo number_format($stats['parents']); ?></div>
        </div>
        
        <div class="stats-card">
            <div class="stats-header">
                <h4 class="stats-title">Students</h4>
                <span class="material-icons" style="color: #9c27b0;">groups</span>
            </div>
            <div class="stats-value" style="color: #9c27b0;"><?php echo number_format($stats['students']); ?></div>
        </div>
    </div>
</div>
<!-- SMS Configuration Section -->
<div class="config-section">
    <div class="config-header">
        <h3 class="config-title">SMS API Configuration</h3>
        <div style="display: flex; gap: 12px;">
            <button type="button" class="material-btn" onclick="openRegisterModal()" style="background: #2e7d32; color: white;">
                <span class="material-icons">app_registration</span>
                <span>Register Sender ID</span>
            </button>
            <button type="button" class="material-btn outlined" onclick="toggleConfig()">
                <span class="material-icons">settings</span>
                <span><?php echo $sms_settings ? 'Update Settings' : 'Configure API'; ?></span>
            </button>
        </div>
    </div>
    
    <?php if ($sms_settings): ?>
    <div style="margin-bottom: 16px;">
        <p style="margin: 0; color: #388e3c; font-size: 14px;">
            <span class="material-icons" style="font-size: 16px; vertical-align: middle;">check_circle</span>
            SMS API is configured. Provider: <?php echo htmlspecialchars($sms_settings['provider']); ?>, 
            Sender ID: <?php echo htmlspecialchars($sms_settings['sender_id']); ?>
        </p>
    </div>
    <?php else: ?>
    <div style="margin-bottom: 16px;">
        <p style="margin: 0; color: #d32f2f; font-size: 14px;">
            <span class="material-icons" style="font-size: 16px; vertical-align: middle;">error</span>
            SMS API is not configured. Please configure to send SMS messages.
        </p>
    </div>
    <?php endif; ?>
    
    <div class="config-form" id="config-form">
        <form method="POST" action="">
            <input type="hidden" name="action" value="configure_sms">
            
            <div class="form-row">
                <div class="form-group">
                    <label for="provider">SMS Provider</label>
                    <select id="provider" name="provider" class="form-control">
                        <option value="BlessedTexts" <?php echo ($sms_settings && $sms_settings['provider'] == 'BlessedTexts') ? 'selected' : ''; ?>>BlessedTexts</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="sender_id">Sender ID *</label>
                    <input type="text" id="sender_id" name="sender_id" class="form-control" 
                           value="<?php echo $sms_settings ? htmlspecialchars($sms_settings['sender_id']) : 'BLESSEDTEXT'; ?>" 
                           required placeholder="e.g., BLESSEDTEXT">
                </div>
            </div>
            
            <div class="form-group">
                <label for="api_key">API Key *</label>
                <input type="text" id="api_key" name="api_key" class="form-control" 
                       value="<?php echo $sms_settings ? htmlspecialchars($sms_settings['api_key']) : ''; ?>" 
                       required placeholder="Your BlessedTexts API key">
                <small style="color: #5f6368; font-size: 12px;">
                    Get your API key from <a href="https://sms.blessedtexts.com" target="_blank">BlessedTexts Dashboard</a>
                </small>
            </div>
            
            <div style="display: flex; gap: 12px; margin-top: 16px;">
                <button type="submit" class="material-btn" style="background: #1976d2; color: white;">
                    <span class="material-icons">save</span>
                    <span>Save Configuration</span>
                </button>
                <button type="button" onclick="toggleConfig()" class="material-btn outlined">
                    <span class="material-icons">cancel</span>
                    <span>Cancel</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Recent SMS Logs -->
<?php if (!empty($sms_logs)): ?>
<div style="background: #ffffff; border-radius: 4px; padding: 24px; box-shadow: 0 2px 4px rgba(0,0,0,0.1), 0 1px 2px rgba(0,0,0,0.06); margin-top: 24px;">
    <h3 style="margin: 0 0 20px 0; font-size: 18px; font-weight: 500;">Recent SMS Messages</h3>
    
    <table class="logs-table">
        <thead>
            <tr>
                <th>Date</th>
                <th>Recipients</th>
                <th>Message</th>
                <th>Status</th>
                <th>Cost</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($sms_logs as $log): ?>
            <tr>
                <td><?php echo date('M j, Y H:i', strtotime($log['sent_at'])); ?></td>
                <td>
                    <span style="background: #e3f2fd; color: #1976d2; padding: 2px 8px; border-radius: 12px; font-size: 12px;">
                        <?php echo ucfirst(str_replace('_', ' ', $log['recipient_type'] ?? 'Unknown')); ?> (<?php echo $log['recipients_count'] ?? 0; ?>)
                    </span>
                </td>
                <td style="max-width: 200px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="<?php echo htmlspecialchars($log['message'] ?? ''); ?>">
                    <?php echo htmlspecialchars(substr($log['message'] ?? '', 0, 50)) . (strlen($log['message'] ?? '') > 50 ? '...' : ''); ?>
                </td>
                <td>
                    <span class="status-chip <?php echo $log['status'] ?? 'sent'; ?>">
                        <?php echo ucfirst($log['status'] ?? 'sent'); ?>
                    </span>
                </td>
                <td><?php echo $log['cost'] ?? '0'; ?> credits</td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>

<script>
function toggleRecipientInput() {
    const recipientType = document.querySelector('input[name="recipient_type"]:checked').value;
    const manualInput = document.getElementById('manual-recipients');
    const gradeStreamSelection = document.getElementById('grade-stream-selection');
    const recipientsField = document.getElementById('recipients');
    
    if (recipientType === 'manual') {
        manualInput.style.display = 'block';
        gradeStreamSelection.style.display = 'none';
        recipientsField.required = true;
    } else if (recipientType === 'students_by_grade' || recipientType === 'students_by_stream') {
        manualInput.style.display = 'none';
        gradeStreamSelection.style.display = 'block';
        recipientsField.required = false;
        recipientsField.value = '';
        
        // Show/hide grade selection based on type
        const gradeSelect = document.getElementById('selected_grade');
        const streamSelect = document.getElementById('selected_stream');
        
        if (recipientType === 'students_by_grade') {
            gradeSelect.parentElement.style.display = 'block';
            streamSelect.parentElement.style.display = 'block';
            gradeSelect.required = true;
            streamSelect.required = false;
        } else if (recipientType === 'students_by_stream') {
            gradeSelect.parentElement.style.display = 'none';
            streamSelect.parentElement.style.display = 'block';
            gradeSelect.required = false;
            streamSelect.required = true;
        }
        
        updateStudentCountPreview();
    } else {
        manualInput.style.display = 'none';
        gradeStreamSelection.style.display = 'none';
        recipientsField.required = false;
        recipientsField.value = '';
    }
}

// Grade-stream statistics from PHP
const gradeStreamStats = <?php echo json_encode($grade_stream_stats); ?>;

function updateStreamOptions() {
    const selectedGrade = document.getElementById('selected_grade').value;
    const streamSelect = document.getElementById('selected_stream');
    
    // Clear current options
    streamSelect.innerHTML = '<option value="all">All Streams</option>';
    
    if (selectedGrade) {
        // Filter streams for selected grade
        const gradeStreams = gradeStreamStats.filter(stat => stat.grade_level === selectedGrade);
        
        gradeStreams.forEach(stat => {
            if (stat.stream_name) {
                const option = document.createElement('option');
                option.value = stat.stream_name;
                option.textContent = `${stat.stream_name} (${stat.student_count} students)`;
                streamSelect.appendChild(option);
            }
        });
    }
    
    updateStudentCountPreview();
}

function updateStudentCountPreview() {
    const recipientType = document.querySelector('input[name="recipient_type"]:checked').value;
    const selectedGrade = document.getElementById('selected_grade').value;
    const selectedStream = document.getElementById('selected_stream').value;
    const preview = document.getElementById('student-count-preview');
    const previewText = document.getElementById('preview-text');
    
    if (recipientType === 'students_by_grade' || recipientType === 'students_by_stream') {
        let totalStudents = 0;
        let previewMessage = '';
        
        if (recipientType === 'students_by_grade' && selectedGrade) {
            if (selectedStream === 'all' || !selectedStream) {
                // Count all students in the grade
                totalStudents = gradeStreamStats
                    .filter(stat => stat.grade_level === selectedGrade)
                    .reduce((sum, stat) => sum + parseInt(stat.student_count), 0);
                previewMessage = `${totalStudents} students in ${selectedGrade} (all streams)`;
            } else {
                // Count students in specific grade and stream
                const stat = gradeStreamStats.find(s => s.grade_level === selectedGrade && s.stream_name === selectedStream);
                totalStudents = stat ? parseInt(stat.student_count) : 0;
                previewMessage = `${totalStudents} students in ${selectedGrade} ${selectedStream}`;
            }
        } else if (recipientType === 'students_by_stream' && selectedStream && selectedStream !== 'all') {
            // Count all students in the stream across all grades
            totalStudents = gradeStreamStats
                .filter(stat => stat.stream_name === selectedStream)
                .reduce((sum, stat) => sum + parseInt(stat.student_count), 0);
            previewMessage = `${totalStudents} students in ${selectedStream} stream (all grades)`;
        }
        
        if (totalStudents > 0) {
            previewText.textContent = `📱 SMS will be sent to parents of ${previewMessage}`;
            preview.style.display = 'block';
        } else if (selectedGrade || (selectedStream && selectedStream !== 'all')) {
            previewText.textContent = 'No students found for selected criteria';
            preview.style.display = 'block';
        } else {
            preview.style.display = 'none';
        }
    } else {
        preview.style.display = 'none';
    }
}

function updateCounter() {
    const message = document.getElementById('sms_message').value;
    const counter = document.getElementById('char-count');
    counter.textContent = message.length;
    
    if (message.length > 160) {
        counter.style.color = '#d32f2f';
    } else if (message.length > 140) {
        counter.style.color = '#f57c00';
    } else {
        counter.style.color = '#5f6368';
    }
}

function clearForm() {
    document.getElementById('sms_message').value = '';
    document.getElementById('recipients').value = '';
    document.getElementById('selected_grade').value = '';
    document.getElementById('selected_stream').value = 'all';
    document.querySelector('input[name="recipient_type"][value="manual"]').checked = true;
    toggleRecipientInput();
    updateCounter();
}

function toggleConfig() {
    const form = document.getElementById('config-form');
    form.classList.toggle('show');
}

// Initialize
document.addEventListener('DOMContentLoaded', function() {
    toggleRecipientInput();
    updateCounter();
});

// SMS Recharge Modal Functions - Define early so buttons can use them
let smsPaymentCheckInterval = null;

function openRechargeModal() {
    document.getElementById('rechargeModal').style.display = 'flex';
}

function closeRechargeModal() {
    document.getElementById('rechargeModal').style.display = 'none';
    
    // Stop checking payment status
    if (smsPaymentCheckInterval) {
        clearInterval(smsPaymentCheckInterval);
        smsPaymentCheckInterval = null;
    }
}

function selectPackage(packageName, amount, credits) {
    // Update hidden fields
    document.getElementById('selected_package').value = packageName;
    document.getElementById('selected_amount').value = amount;
    document.getElementById('selected_credits').value = credits;
    
    // Update display
    document.getElementById('package_display').textContent = packageName.charAt(0).toUpperCase() + packageName.slice(1) + ' - KES ' + amount;
    document.getElementById('credits_display').textContent = credits + ' Credits';
    
    // Enable buttons
    document.getElementById('rechargeBtn').disabled = false;
    document.getElementById('rechargeBtn').style.opacity = '1';
    document.getElementById('rechargeBtn').style.cursor = 'pointer';
    
    // Enable manual payment button
    document.getElementById('manualPayBtn').disabled = false;
    document.getElementById('manualPayBtn').style.opacity = '1';
    document.getElementById('manualPayBtn').style.cursor = 'pointer';
    
    // Update UI
    document.querySelectorAll('.sms-package-card').forEach(card => {
        card.classList.remove('selected');
    });
    event.currentTarget.classList.add('selected');
}

// Manual payment status checker
function checkPaymentStatusManually() {
    const checkBtn = document.getElementById('checkStatusBtn');
    const originalText = checkBtn.innerHTML;
    
    // Show loading state
    checkBtn.disabled = true;
    checkBtn.innerHTML = '<div style="width: 16px; height: 16px; border: 2px solid white; border-top-color: transparent; border-radius: 50%; animation: spin 0.6s linear infinite; margin-right: 8px;"></div>Checking...';
    
    // Get the current payment reference from URL or form
    const urlParams = new URLSearchParams(window.location.search);
    const paymentRef = urlParams.get('payment_ref');
    
    if (!paymentRef) {
        alert('No payment reference found. Please initiate a payment first.');
        checkBtn.disabled = false;
        checkBtn.innerHTML = originalText;
        return;
    }
    
    // Check payment status
    fetch('check_payment_status.php?reference=' + paymentRef + '&type=sms_recharge&_=' + Date.now())
        .then(response => response.json())
        .then(data => {
            checkBtn.disabled = false;
            checkBtn.innerHTML = originalText;
            
            if (data.status === 'completed') {
                // Update SMS balance on page immediately
                updateSMSBalanceOnPage(data.balance);
                
                // Show success message
                showStatusMessage('✅ Payment Completed! SMS balance updated to ' + data.balance + ' credits.', 'success');
                
                // Hide check status button
                checkBtn.style.display = 'none';
                
            } else if (data.status === 'failed') {
                showStatusMessage('❌ Payment Failed or Cancelled. Please try again.', 'error');
                
            } else if (data.status === 'pending') {
                showStatusMessage('⏳ Payment is still pending. Please complete the MPESA payment on your phone.', 'warning');
                
            } else {
                showStatusMessage('ℹ️ ' + (data.message || 'Payment status unknown. Please try again.'), 'info');
            }
        })
        .catch(error => {
            checkBtn.disabled = false;
            checkBtn.innerHTML = originalText;
            showStatusMessage('❌ Error checking payment status. Please try again.', 'error');
            console.error('Payment status check failed:', error);
        });
}

// Update SMS balance display on the page
function updateSMSBalanceOnPage(newBalance) {
    // Update the main balance display
    const balanceElements = document.querySelectorAll('.stats-value');
    balanceElements.forEach(function(element) {
        // Check if this element contains a number (SMS balance)
        if (element.textContent.match(/^\d{1,3}(,\d{3})*$/)) {
            element.textContent = new Intl.NumberFormat().format(newBalance);
        }
    });
    
    // Update any other balance displays
    const balanceTexts = document.querySelectorAll('[data-balance]');
    balanceTexts.forEach(function(element) {
        element.textContent = new Intl.NumberFormat().format(newBalance);
    });
    
    // Update modal balance display if it exists
    const modalBalance = document.querySelector('#rechargeModal .stats-value');
    if (modalBalance) {
        modalBalance.textContent = new Intl.NumberFormat().format(newBalance);
    }
}

// Show status message in modal
function showStatusMessage(message, type) {
    // Create or update status message area
    let statusArea = document.getElementById('manual-status-message');
    if (!statusArea) {
        statusArea = document.createElement('div');
        statusArea.id = 'manual-status-message';
        statusArea.style.cssText = 'margin-top: 16px; padding: 12px; border-radius: 6px; font-size: 14px; font-weight: 500;';
        
        const checkBtn = document.getElementById('checkStatusBtn');
        checkBtn.parentNode.insertBefore(statusArea, checkBtn.nextSibling);
    }
    
    // Set message and styling based on type
    const colors = {
        success: { bg: '#e8f5e9', color: '#2e7d32', border: '#4caf50' },
        error: { bg: '#ffebee', color: '#c62828', border: '#f44336' },
        warning: { bg: '#fff3e0', color: '#f57c00', border: '#ff9800' },
        info: { bg: '#e3f2fd', color: '#1976d2', border: '#2196f3' }
    };
    
    const style = colors[type] || colors.info;
    statusArea.style.background = style.bg;
    statusArea.style.color = style.color;
    statusArea.style.border = `1px solid ${style.border}`;
    statusArea.textContent = message;
    
    // Auto-hide after 5 seconds for non-error messages
    if (type !== 'error') {
        setTimeout(() => {
            if (statusArea && statusArea.parentNode) {
                statusArea.style.opacity = '0';
                setTimeout(() => {
                    if (statusArea && statusArea.parentNode) {
                        statusArea.parentNode.removeChild(statusArea);
                    }
                }, 300);
            }
        }, 5000);
    }
}

// Cancel payment manually
function cancelPaymentManually() {
    if (confirm('Are you sure you want to cancel this payment? You can try again later.')) {
        // Stop the payment checking interval
        if (smsPaymentCheckInterval) {
            clearInterval(smsPaymentCheckInterval);
            smsPaymentCheckInterval = null;
        }
        
        // Get the form and restore it
        const form = document.getElementById('rechargeForm');
        const formContent = `
            <h4 style="margin: 0 0 20px 0; font-size: 16px; font-weight: 500; color: #202124;">Select SMS Package</h4>
            
            <!-- SMS Packages -->
            <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 16px; margin-bottom: 32px;">
                <!-- Test Package -->
                <div class="sms-package-card" onclick="selectPackage('test', 1, 1)" style="border: 2px solid #e0e0e0; border-radius: 8px; padding: 20px; cursor: pointer; transition: all 0.2s; text-align: center;">
                    <div style="background: #e3f2fd; width: 60px; height: 60px; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 16px;">
                        <span class="material-icons" style="font-size: 32px; color: #1976d2;">science</span>
                    </div>
                    <h5 style="margin: 0 0 8px 0; font-size: 16px; font-weight: 500; color: #202124;">Test</h5>
                    <div style="font-size: 24px; font-weight: 700; color: #f57c00; margin-bottom: 8px;">KES 1</div>
                    <div style="font-size: 14px; color: #5f6368; margin-bottom: 12px;">1 SMS Credit</div>
                    <div style="background: #f5f5f5; padding: 12px; border-radius: 4px; font-size: 12px; color: #5f6368;">
                        Perfect for testing the SMS system
                    </div>
                </div>
                
                <!-- Standard Package -->
                <div class="sms-package-card" onclick="selectPackage('standard', 500, 500)" style="border: 2px solid #e0e0e0; border-radius: 8px; padding: 20px; cursor: pointer; transition: all 0.2s; text-align: center;">
                    <div style="background: #e8f5e9; width: 60px; height: 60px; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 16px;">
                        <span class="material-icons" style="font-size: 32px; color: #388e3c;">sms</span>
                    </div>
                    <h5 style="margin: 0 0 8px 0; font-size: 16px; font-weight: 500; color: #202124;">Standard</h5>
                    <div style="font-size: 24px; font-weight: 700; color: #f57c00; margin-bottom: 8px;">KES 500</div>
                    <div style="font-size: 14px; color: #5f6368; margin-bottom: 12px;">500 SMS Credits</div>
                    <div style="background: #f5f5f5; padding: 12px; border-radius: 4px; font-size: 12px; color: #5f6368;">
                        Great for regular school communication
                    </div>
                </div>
                
                <!-- Premium Package -->
                <div class="sms-package-card" onclick="selectPackage('premium', 1000, 1050)" style="border: 2px solid #e0e0e0; border-radius: 8px; padding: 20px; cursor: pointer; transition: all 0.2s; text-align: center; position: relative;">
                    <div style="position: absolute; top: -8px; right: -8px; background: #4caf50; color: white; padding: 4px 8px; border-radius: 12px; font-size: 10px; font-weight: 600;">+50 BONUS</div>
                    <div style="background: #fff3e0; width: 60px; height: 60px; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 16px;">
                        <span class="material-icons" style="font-size: 32px; color: #f57c00;">star</span>
                    </div>
                    <h5 style="margin: 0 0 8px 0; font-size: 16px; font-weight: 500; color: #202124;">Premium</h5>
                    <div style="font-size: 24px; font-weight: 700; color: #f57c00; margin-bottom: 8px;">KES 1,000</div>
                    <div style="font-size: 14px; color: #5f6368; margin-bottom: 12px;">1,050 SMS Credits</div>
                    <div style="background: #f5f5f5; padding: 12px; border-radius: 4px; font-size: 12px; color: #5f6368;">
                        Best value with 50 bonus credits
                    </div>
                </div>
                
                <!-- Enterprise Package -->
                <div class="sms-package-card" onclick="selectPackage('enterprise', 2500, 2600)" style="border: 2px solid #e0e0e0; border-radius: 8px; padding: 20px; cursor: pointer; transition: all 0.2s; text-align: center; position: relative;">
                    <div style="position: absolute; top: -8px; right: -8px; background: #ff5722; color: white; padding: 4px 8px; border-radius: 12px; font-size: 10px; font-weight: 600;">+100 BONUS</div>
                    <div style="background: #f3e5f5; width: 60px; height: 60px; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 16px;">
                        <span class="material-icons" style="font-size: 32px; color: #9c27b0;">diamond</span>
                    </div>
                    <h5 style="margin: 0 0 8px 0; font-size: 16px; font-weight: 500; color: #202124;">Enterprise</h5>
                    <div style="font-size: 24px; font-weight: 700; color: #f57c00; margin-bottom: 8px;">KES 2,500</div>
                    <div style="font-size: 14px; color: #5f6368; margin-bottom: 12px;">2,600 SMS Credits</div>
                    <div style="background: #f5f5f5; padding: 12px; border-radius: 4px; font-size: 12px; color: #5f6368;">
                        Maximum value with 100 bonus credits
                    </div>
                </div>
            </div>
            
            <!-- Package Selection Display -->
            <div style="background: #f8f9fa; padding: 16px; border-radius: 8px; margin-bottom: 20px; border-left: 4px solid #1976d2;">
                <div style="display: flex; justify-content: space-between; align-items: center;">
                    <div>
                        <strong style="color: #1976d2;">Selected Package:</strong>
                        <div id="package_display" style="font-size: 18px; font-weight: 500; color: #202124; margin-top: 4px;">None selected</div>
                    </div>
                    <div style="text-align: right;">
                        <strong style="color: #1976d2;">Credits:</strong>
                        <div id="credits_display" style="font-size: 18px; font-weight: 500; color: #202124; margin-top: 4px;">0</div>
                    </div>
                </div>
            </div>
            
            <div style="margin-bottom: 20px;">
                <label style="display: block; font-size: 12px; font-weight: 500; color: rgba(0,0,0,0.6); margin-bottom: 8px; text-transform: uppercase;">Phone Number (MPESA)</label>
                <div style="position: relative;">
                    <span class="material-icons" style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: rgba(0,0,0,0.54); font-size: 20px;">phone</span>
                    <input type="text" name="phone_number" placeholder="0712345678" required pattern="[0-9]{10}" 
                           style="width: 100%; padding: 16px 16px 16px 44px; border: 1px solid #e0e0e0; border-radius: 4px; font-size: 16px; background: #fafafa;">
                </div>
            </div>
            
            <input type="hidden" name="selected_package" id="selected_package" value="">
            <input type="hidden" name="selected_amount" id="selected_amount" value="">
            <input type="hidden" name="selected_credits" id="selected_credits" value="">
            
            <button type="submit" id="rechargeBtn" disabled style="width: 100%; padding: 16px; background: #f57c00; color: white; border: none; border-radius: 4px; font-size: 16px; font-weight: 500; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.2); opacity: 0.5;">
                <span class="material-icons">payment</span>
                Pay via MPESA
            </button>
        `;
        
        form.innerHTML = formContent;
        
        // Show cancellation message
        showStatusMessage('❌ Payment cancelled. You can select a package and try again.', 'error');
        
        // Remove payment reference from URL
        const url = new URL(window.location);
        url.searchParams.delete('payment_ref');
        url.searchParams.delete('payment_type');
        window.history.replaceState({}, document.title, url.pathname + url.search);
    }
}
</script>

<!-- Register Sender ID Modal -->
<div id="registerModal" class="modal" style="display: none;">
    <div class="modal-content" style="max-width: 600px;">
        <div class="modal-header">
            <h3 class="modal-title">Register SMS Sender ID</h3>
            <button onclick="closeRegisterModal()" class="close-btn">
                <span class="material-icons">close</span>
            </button>
        </div>
        
        <form method="POST" id="registerForm">
            <input type="hidden" name="action" value="register_sender_id">
            
            <div class="modal-body">
                <p style="margin: 0 0 20px 0; color: #5f6368; font-size: 14px;">
                    Register your custom SMS Sender ID to send messages with your school name. 
                    We'll call you back to complete the registration process.
                </p>
                
                <div class="form-group">
                    <label for="school_name">School Name *</label>
                    <input type="text" name="school_name" id="school_name" class="form-control" required placeholder="e.g., Greenfield Academy">
                </div>
                
                <div class="form-group">
                    <label for="desired_sender_id">Desired Sender ID *</label>
                    <input type="text" name="desired_sender_id" id="desired_sender_id" class="form-control" required placeholder="e.g., GREENFIELD" maxlength="11" style="text-transform: uppercase;">
                    <small style="color: #5f6368; font-size: 12px;">Maximum 11 characters, letters only</small>
                </div>
                
                <div class="form-group">
                    <label for="contact_person">Contact Person *</label>
                    <input type="text" name="contact_person" id="contact_person" class="form-control" required placeholder="Full name">
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="contact_phone">Phone Number *</label>
                        <input type="tel" name="contact_phone" id="contact_phone" class="form-control" required placeholder="e.g., 0712345678">
                    </div>
                    
                    <div class="form-group">
                        <label for="contact_email">Email Address</label>
                        <input type="email" name="contact_email" id="contact_email" class="form-control" placeholder="email@school.com">
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="business_type">Business Type *</label>
                    <select name="business_type" id="business_type" class="form-control" required>
                        <option value="">Select Type</option>
                        <option value="School">School</option>
                        <option value="College">College</option>
                        <option value="University">University</option>
                        <option value="Training Institute">Training Institute</option>
                        <option value="Other Educational">Other Educational</option>
                    </select>
                </div>
                
                <div style="background: #e3f2fd; padding: 12px; border-radius: 4px; border-left: 4px solid #1976d2; margin-top: 16px;">
                    <p style="margin: 0; font-size: 13px; color: #1565c0;">
                        <strong>Note:</strong> After submitting, we will receive your details via SMS and call you back within 24 hours to complete the registration process.
                    </p>
                </div>
            </div>
            
            <div class="modal-footer">
                <button type="button" onclick="closeRegisterModal()" class="btn-secondary">Cancel</button>
                <button type="submit" class="btn-primary">
                    <span class="material-icons">send</span>
                    Submit Registration
                </button>
            </div>
        </form>
    </div>
</div>

<style>
.modal {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0,0,0,0.5);
    z-index: 1000;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
}

.modal-content {
    background: white;
    border-radius: 8px;
    width: 100%;
    max-height: 90vh;
    overflow-y: auto;
    box-shadow: 0 8px 32px rgba(0,0,0,0.2);
}

.modal-header {
    padding: 20px 24px;
    border-bottom: 1px solid #e0e0e0;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.modal-title {
    margin: 0;
    font-size: 20px;
    font-weight: 600;
    color: #202124;
}

.close-btn {
    background: none;
    border: none;
    cursor: pointer;
    padding: 8px;
    border-radius: 50%;
    transition: all 0.2s;
}

.close-btn:hover {
    background: #f5f5f5;
}

.modal-body {
    padding: 24px;
}

.modal-footer {
    padding: 16px 24px;
    border-top: 1px solid #e0e0e0;
    display: flex;
    justify-content: flex-end;
    gap: 12px;
}

.btn-secondary {
    padding: 10px 20px;
    border: 1px solid #dadce0;
    background: white;
    color: #5f6368;
    border-radius: 4px;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.2s;
}

.btn-secondary:hover {
    background: #f8f9fa;
}

.btn-primary {
    padding: 10px 20px;
    border: none;
    background: #1976d2;
    color: white;
    border-radius: 4px;
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.2s;
    display: flex;
    align-items: center;
    gap: 8px;
}

.btn-primary:hover {
    background: #1565c0;
    box-shadow: 0 2px 8px rgba(25, 118, 210, 0.3);
}

.form-row {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 16px;
}

@media (max-width: 768px) {
    .form-row {
        grid-template-columns: 1fr;
    }
}
</style>

<script>
function openRegisterModal() {
    document.getElementById('registerModal').style.display = 'flex';
}

function closeRegisterModal() {
    document.getElementById('registerModal').style.display = 'none';
    document.getElementById('registerForm').reset();
}

// Close modal when clicking outside
document.getElementById('registerModal')?.addEventListener('click', function(e) {
    if (e.target === this) {
        closeRegisterModal();
    }
});

// Auto-uppercase sender ID
document.getElementById('desired_sender_id')?.addEventListener('input', function(e) {
    this.value = this.value.toUpperCase().replace(/[^A-Z]/g, '');
});
</script>

<!-- SMS Recharge Modal -->
<div id="rechargeModal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 9999; align-items: center; justify-content: center;">
    <div style="background: white; border-radius: 8px; max-width: 700px; width: 90%; max-height: 90vh; overflow-y: auto; box-shadow: 0 8px 32px rgba(0,0,0,0.3);">
        <div style="background: linear-gradient(135deg, #f57c00 0%, #e65100 100%); color: white; padding: 24px; display: flex; justify-content: space-between; align-items: center;">
            <div style="display: flex; align-items: center; gap: 12px;">
                <span class="material-icons" style="font-size: 32px;">add_card</span>
                <div>
                    <h3 style="margin: 0; font-size: 20px; font-weight: 500;">Recharge SMS Credits</h3>
                    <p style="margin: 0; font-size: 13px; opacity: 0.9;">Choose a package and pay to add SMS credits</p>
                </div>
            </div>
            <button onclick="closeRechargeModal()" style="background: none; border: none; color: white; cursor: pointer; padding: 8px;">
                <span class="material-icons">close</span>
            </button>
        </div>
        
        <div style="padding: 32px 24px;">
            <h4 style="margin: 0 0 20px 0; font-size: 16px; font-weight: 500; color: #202124;">Select SMS Package</h4>
            
            <!-- SMS Packages -->
            <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 16px; margin-bottom: 32px;">
                <!-- Test Package -->
                <div class="sms-package-card" onclick="selectPackage('test', 1, 1)" style="border: 2px solid #e0e0e0; border-radius: 8px; padding: 20px; cursor: pointer; transition: all 0.2s; text-align: center;">
                    <div style="background: #e3f2fd; width: 60px; height: 60px; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 16px;">
                        <span class="material-icons" style="font-size: 32px; color: #1976d2;">science</span>
                    </div>
                    <h5 style="margin: 0 0 8px 0; font-size: 16px; font-weight: 500; color: #202124;">Test</h5>
                    <div style="font-size: 24px; font-weight: 700; color: #f57c00; margin-bottom: 8px;">KES 1</div>
                    <div style="font-size: 14px; color: #5f6368; margin-bottom: 12px;">1 SMS Credit</div>
                    <div style="background: #f5f5f5; padding: 12px; border-radius: 4px; font-size: 12px; color: #5f6368;">
                        Perfect for testing the SMS system
                    </div>
                </div>
                
                <!-- 500 Package -->
                <div class="sms-package-card" onclick="selectPackage('standard', 500, 500)" style="border: 2px solid #e0e0e0; border-radius: 8px; padding: 20px; cursor: pointer; transition: all 0.2s; text-align: center;">
                    <div style="background: #e8f5e9; width: 60px; height: 60px; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 16px;">
                        <span class="material-icons" style="font-size: 32px; color: #388e3c;">sms</span>
                    </div>
                    <h5 style="margin: 0 0 8px 0; font-size: 16px; font-weight: 500; color: #202124;">Standard</h5>
                    <div style="font-size: 24px; font-weight: 700; color: #f57c00; margin-bottom: 8px;">KES 500</div>
                    <div style="font-size: 14px; color: #5f6368; margin-bottom: 12px;">500 SMS Credits</div>
                    <div style="background: #f5f5f5; padding: 12px; border-radius: 4px; font-size: 12px; color: #5f6368;">
                        Great for regular school communication
                    </div>
                </div>
                
                <!-- 1000 Package -->
                <div class="sms-package-card" onclick="selectPackage('premium', 1000, 1050)" style="border: 2px solid #e0e0e0; border-radius: 8px; padding: 20px; cursor: pointer; transition: all 0.2s; text-align: center; position: relative;">
                    <div style="position: absolute; top: -8px; right: -8px; background: #4caf50; color: white; padding: 4px 8px; border-radius: 12px; font-size: 10px; font-weight: 600;">+50 BONUS</div>
                    <div style="background: #fff3e0; width: 60px; height: 60px; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 16px;">
                        <span class="material-icons" style="font-size: 32px; color: #f57c00;">star</span>
                    </div>
                    <h5 style="margin: 0 0 8px 0; font-size: 16px; font-weight: 500; color: #202124;">Premium</h5>
                    <div style="font-size: 24px; font-weight: 700; color: #f57c00; margin-bottom: 8px;">KES 1,000</div>
                    <div style="font-size: 14px; color: #5f6368; margin-bottom: 12px;">1,050 SMS Credits</div>
                    <div style="background: #f5f5f5; padding: 12px; border-radius: 4px; font-size: 12px; color: #5f6368;">
                        Best value with 50 bonus credits
                    </div>
                </div>
                
                <!-- 2500 Package -->
                <div class="sms-package-card" onclick="selectPackage('enterprise', 2500, 2600)" style="border: 2px solid #e0e0e0; border-radius: 8px; padding: 20px; cursor: pointer; transition: all 0.2s; text-align: center; position: relative;">
                    <div style="position: absolute; top: -8px; right: -8px; background: #ff5722; color: white; padding: 4px 8px; border-radius: 12px; font-size: 10px; font-weight: 600;">+100 BONUS</div>
                    <div style="background: #f3e5f5; width: 60px; height: 60px; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 16px;">
                        <span class="material-icons" style="font-size: 32px; color: #9c27b0;">diamond</span>
                    </div>
                    <h5 style="margin: 0 0 8px 0; font-size: 16px; font-weight: 500; color: #202124;">Enterprise</h5>
                    <div style="font-size: 24px; font-weight: 700; color: #f57c00; margin-bottom: 8px;">KES 2,500</div>
                    <div style="font-size: 14px; color: #5f6368; margin-bottom: 12px;">2,600 SMS Credits</div>
                    <div style="background: #f5f5f5; padding: 12px; border-radius: 4px; font-size: 12px; color: #5f6368;">
                        Maximum value with 100 bonus credits
                    </div>
                </div>
            </div>
            
            <form method="POST" action="sms_recharge_payment.php" id="rechargeForm">
                <input type="hidden" name="package" id="selected_package" required>
                <input type="hidden" name="amount" id="selected_amount" required>
                <input type="hidden" name="credits" id="selected_credits" required>
                
                <div style="background: #e3f2fd; padding: 16px; border-radius: 8px; margin-bottom: 24px; border-left: 4px solid #1976d2;">
                    <div style="display: flex; justify-content: space-between; align-items: center;">
                        <div>
                            <strong style="color: #1976d2;">Selected Package:</strong>
                            <div id="package_display" style="font-size: 18px; font-weight: 500; color: #202124; margin-top: 4px;">None selected</div>
                        </div>
                        <div style="text-align: right;">
                            <strong style="color: #1976d2;">Credits:</strong>
                            <div id="credits_display" style="font-size: 18px; font-weight: 500; color: #202124; margin-top: 4px;">0</div>
                        </div>
                    </div>
                </div>
                
                <div style="margin-bottom: 20px;">
                    <label style="display: block; font-size: 12px; font-weight: 500; color: rgba(0,0,0,0.6); margin-bottom: 8px; text-transform: uppercase;">Phone Number (MPESA)</label>
                    <div style="position: relative;">
                        <span class="material-icons" style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: rgba(0,0,0,0.54); font-size: 20px;">phone</span>
                        <input type="text" name="phone_number" placeholder="0712345678" required pattern="[0-9]{10}" 
                               style="width: 100%; padding: 16px 16px 16px 44px; border: 1px solid #e0e0e0; border-radius: 4px; font-size: 16px; background: #fafafa;">
                    </div>
                </div>
                
                <button type="submit" id="rechargeBtn" disabled style="width: 100%; padding: 16px; background: #f57c00; color: white; border: none; border-radius: 4px; font-size: 16px; font-weight: 500; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.2); opacity: 0.5; margin-bottom: 12px;">
                    <span class="material-icons">payment</span>
                    Pay via MPESA
                </button>
                
                <!-- Manual Payment Option -->
                <div style="text-align: center; margin: 16px 0;">
                    <p style="margin: 0 0 8px 0; color: #666; font-size: 14px;">OR</p>
                </div>
                
                <button type="button" id="manualPayBtn" onclick="showManualPaymentInstructions()" disabled style="width: 100%; padding: 16px; background: #1976d2; color: white; border: none; border-radius: 4px; font-size: 16px; font-weight: 500; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.2); opacity: 0.5;">
                    <span class="material-icons">account_balance</span>
                    Pay Manually via Till
                </button>
                
                <!-- Check Status Button -->
                <button type="button" id="checkStatusBtn" onclick="checkPaymentStatusManually()" style="width: 100%; padding: 12px; background: #1976d2; color: white; border: none; border-radius: 4px; font-size: 14px; font-weight: 500; cursor: pointer; display: none; align-items: center; justify-content: center; gap: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.2); margin-top: 12px;">
                    <span class="material-icons">refresh</span>
                    Check Payment Status
                </button>
            </form>
        </div>
    </div>
</div>

<style>
.sms-package-card:hover {
    border-color: #f57c00;
    background: #fff3e0;
    transform: translateY(-2px);
    box-shadow: 0 4px 8px rgba(0,0,0,0.1);
}

.sms-package-card.selected {
    border-color: #f57c00;
    background: #fff3e0;
    box-shadow: 0 4px 12px rgba(245,124,0,0.3);
}
</style>

<script>
// smsPaymentCheckInterval and selectPackage already declared in first script tag

// Check if payment was just initiated
<?php if (isset($_GET['payment_ref']) && $_GET['payment_type'] === 'sms_recharge'): ?>
document.addEventListener('DOMContentLoaded', function() {
    openRechargeModal();
    showSMSPaymentStatus('<?php echo $_GET['payment_ref']; ?>');
});
<?php endif; ?>

function showSMSPaymentStatus(reference) {
    const form = document.getElementById('rechargeForm');
    const formContent = form.innerHTML;
    
    // Show loading state with animated spinner
    form.innerHTML = `
        <div style="text-align: center; padding: 40px 20px;">
            <div style="width: 80px; height: 80px; border: 5px solid #ffe0b2; border-top-color: #f57c00; border-radius: 50%; margin: 0 auto 24px; animation: spin 0.8s linear infinite;"></div>
            <h4 style="margin: 0 0 12px 0; font-size: 20px; color: #202124; font-weight: 500;">Processing Payment...</h4>
            <p style="margin: 0 0 8px 0; color: #5f6368; font-size: 15px;">Please complete the payment on your phone</p>
            <p style="margin: 0; color: #9e9e9e; font-size: 13px; font-family: monospace;">Ref: ${reference}</p>
            <div id="sms-status-message" style="margin-top: 24px; padding: 16px; background: #e3f2fd; border-radius: 8px; color: #1976d2; font-size: 14px; font-weight: 500;">
                <div style="display: flex; align-items: center; justify-content: center; gap: 8px;">
                    <div style="width: 16px; height: 16px; border: 2px solid #1976d2; border-top-color: transparent; border-radius: 50%; animation: spin 0.6s linear infinite;"></div>
                    <span>Checking payment status...</span>
                </div>
            </div>
            <button type="button" onclick="checkPaymentStatusManually()" style="margin-top: 16px; padding: 12px 24px; background: #1976d2; color: white; border: none; border-radius: 4px; font-size: 14px; font-weight: 500; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.2);">
                <span class="material-icons" style="font-size: 18px;">refresh</span>
                Check Status Manually
            </button>
            <button type="button" onclick="cancelPaymentManually()" style="margin-top: 8px; padding: 10px 20px; background: #f44336; color: white; border: none; border-radius: 4px; font-size: 13px; font-weight: 500; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 6px;">
                <span class="material-icons" style="font-size: 16px;">cancel</span>
                Cancel Payment
            </button>
        </div>
    `;
    
    // Add spinner animation if not exists
    if (!document.getElementById('spinner-style')) {
        const style = document.createElement('style');
        style.id = 'spinner-style';
        style.textContent = '@keyframes spin { 0% { transform: rotate(0deg); } 100% { transform: rotate(360deg); } }';
        document.head.appendChild(style);
    }
    
    // Start real-time payment monitoring - check every 500ms for instant updates
    let attempts = 0;
    smsPaymentCheckInterval = setInterval(function() {
        attempts++;
        
        // Check payment status with cache-busting timestamp
        fetch('check_payment_status.php?reference=' + reference + '&type=sms_recharge&_=' + Date.now())
            .then(response => response.json())
            .then(data => {
                const statusMsg = document.getElementById('sms-status-message');
                
                if (data.status === 'completed') {
                    clearInterval(smsPaymentCheckInterval);
                    statusMsg.style.background = '#e8f5e9';
                    statusMsg.style.color = '#2e7d32';
                    statusMsg.innerHTML = '<div style="display: flex; align-items: center; justify-content: center; gap: 8px;"><span class="material-icons">check_circle</span><span>✓ Payment Completed! SMS balance updated to ' + data.balance + ' credits</span></div>';
                    
                    // Immediately update the SMS balance display on the page
                    updateSMSBalanceDisplay(data.balance);
                    
                    // Show close button after successful payment
                    setTimeout(function() {
                        statusMsg.innerHTML += '<div style="margin-top: 16px;"><button onclick="closeRechargeModal(); location.reload();" style="padding: 10px 20px; background: #4caf50; color: white; border: none; border-radius: 4px; cursor: pointer; font-weight: 500;">Close & Refresh Page</button></div>';
                    }, 1000);
                    
                } else if (data.status === 'failed') {
                    clearInterval(smsPaymentCheckInterval);
                    statusMsg.style.background = '#ffebee';
                    statusMsg.style.color = '#c62828';
                    statusMsg.innerHTML = '<div style="display: flex; align-items: center; justify-content: center; gap: 8px;"><span class="material-icons">cancel</span><span>✗ Payment Failed or Cancelled</span></div>';
                    
                    // Show retry button after failed payment
                    setTimeout(function() {
                        statusMsg.innerHTML += '<div style="margin-top: 16px;"><button onclick="form.innerHTML = formContent; attachPackageListeners();" style="padding: 10px 20px; background: #f57c00; color: white; border: none; border-radius: 4px; cursor: pointer; font-weight: 500;">Try Again</button></div>';
                    }, 1000);
                    
                } else if (attempts > 600) {
                    // Stop after 5 minutes (600 * 500ms = 5 minutes) - Extended timeout for callback processing
                    clearInterval(smsPaymentCheckInterval);
                    clearInterval(smsPaymentCheckInterval);
                    statusMsg.style.background = '#fff3e0';
                    statusMsg.style.color = '#f57c00';
                    statusMsg.innerHTML = '<div style="display: flex; align-items: center; justify-content: center; gap: 8px;"><span class="material-icons">warning</span><span>Payment taking longer than expected. Still checking callback status...</span></div>';
                    
                    // Show manual check button after timeout
                    setTimeout(function() {
                        statusMsg.innerHTML += '<div style="margin-top: 16px;"><button onclick="checkPaymentStatusManually()" style="padding: 10px 20px; background: #1976d2; color: white; border: none; border-radius: 4px; cursor: pointer; font-weight: 500;">Check Status Manually</button></div>';
                    }, 1000);
                    
                } else {
                    // Show real-time status with faster updates
                    const seconds = Math.floor(attempts * 0.5);
                    statusMsg.innerHTML = '<div style="display: flex; align-items: center; justify-content: center; gap: 8px;"><div style="width: 16px; height: 16px; border: 2px solid #1976d2; border-top-color: transparent; border-radius: 50%; animation: spin 0.6s linear infinite;"></div><span>Waiting for callback confirmation... (' + seconds + 's)</span></div>';
                }
            })
            .catch(error => {
                console.error('Payment status check failed:', error);
                // Continue checking even if one request fails
            });
    }, 500); // Check every 500ms for instant detection
    function updateSMSBalanceDisplay(newBalance) {
        // Update the balance card on the page
        const balanceElements = document.querySelectorAll('.stats-value');
        balanceElements.forEach(function(element) {
            if (element.textContent.match(/^\d+$/)) {
                element.textContent = new Intl.NumberFormat().format(newBalance);
            }
        });
        
        // Update any other balance displays
        const balanceTexts = document.querySelectorAll('[data-balance]');
        balanceTexts.forEach(function(element) {
            element.textContent = new Intl.NumberFormat().format(newBalance);
        });
    }
}

function attachPackageListeners() {
    document.querySelectorAll('.sms-package-card').forEach(card => {
        card.addEventListener('click', function() {
            const pkg = this.getAttribute('data-package');
            const amt = this.getAttribute('data-amount');
            const crd = this.getAttribute('data-credits');
            selectPackage(pkg, amt, crd);
        });
    });
}

// Ensure openRechargeModal function is available globally
function openRechargeModal() {
    document.getElementById('rechargeModal').style.display = 'flex';
}

function closeRechargeModal() {
    document.getElementById('rechargeModal').style.display = 'none';
    
    // Stop checking payment status
    if (smsPaymentCheckInterval) {
        clearInterval(smsPaymentCheckInterval);
        smsPaymentCheckInterval = null;
    }
}

function showManualPaymentInstructions() {
    const form = document.getElementById('rechargeForm');
    const packageName = document.getElementById('package_display').textContent;
    const credits = document.getElementById('credits_display').textContent;
    const amount = document.getElementById('selected_amount').value;
    
    if (!packageName || packageName === 'None selected') {
        alert('Please select a package first');
        return;
    }
    
    // Show manual payment instructions
    form.innerHTML = `
        <div style="text-align: center; padding: 20px;">
            <div style="background: #e3f2fd; width: 80px; height: 80px; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 24px;">
                <span class="material-icons" style="font-size: 40px; color: #1976d2;">account_balance</span>
            </div>
            <h4 style="margin: 0 0 16px 0; font-size: 20px; color: #202124; font-weight: 500;">Manual Payment Instructions</h4>
            
            <div style="background: #f8f9fa; border-radius: 8px; padding: 24px; margin-bottom: 24px; text-align: left;">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; padding-bottom: 16px; border-bottom: 1px solid #e0e0e0;">
                    <div>
                        <strong style="color: #1976d2;">Package:</strong>
                        <div style="font-size: 16px; font-weight: 500; color: #202124;">${packageName}</div>
                    </div>
                    <div style="text-align: right;">
                        <strong style="color: #1976d2;">Amount:</strong>
                        <div style="font-size: 20px; font-weight: 700; color: #f57c00;">KES ${amount}</div>
                    </div>
                </div>
                
                <div style="margin-bottom: 20px;">
                    <h5 style="margin: 0 0 12px 0; font-size: 16px; font-weight: 500; color: #202124; display: flex; align-items: center; gap: 8px;">
                        <span class="material-icons" style="color: #4caf50;">payment</span>
                        Payment Instructions
                    </h5>
                    <ol style="margin: 0; padding-left: 20px; color: #5f6368; line-height: 1.6;">
                        <li>Go to M-PESA on your phone</li>
                        <li>Select "Lipa na M-PESA"</li>
                        <li>Select "Buy Goods and Services"</li>
                        <li>Enter Till Number: <strong style="color: #202124; background: #fff3e0; padding: 2px 6px; border-radius: 4px; font-family: monospace;">4086450</strong></li>
                        <li>Enter Amount: <strong style="color: #202124;">KES ${amount}</strong></li>
                        <li>Enter your M-PESA PIN</li>
                        <li>Confirm the payment</li>
                    </ol>
                </div>
                
                <div style="background: #fff3e0; border-left: 4px solid #f57c00; padding: 16px; border-radius: 4px; margin-bottom: 20px;">
                    <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 8px;">
                        <span class="material-icons" style="color: #f57c00; font-size: 20px;">info</span>
                        <strong style="color: #f57c00;">Important</strong>
                    </div>
                    <p style="margin: 0; color: #5f6368; font-size: 14px; line-height: 1.5;">
                        After making the payment, please contact us with your M-PESA confirmation message to activate your SMS credits.
                    </p>
                </div>
                
                <div style="background: #e8f5e9; border-left: 4px solid #4caf50; padding: 16px; border-radius: 4px;">
                    <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 8px;">
                        <span class="material-icons" style="color: #4caf50; font-size: 20px;">contact_phone</span>
                        <strong style="color: #4caf50;">Contact Information</strong>
                    </div>
                    <div style="color: #5f6368; font-size: 14px; line-height: 1.6;">
                        <div style="margin-bottom: 4px;">
                            <strong>Phone:</strong> <a href="tel:0706039116" style="color: #1976d2; text-decoration: none;">0706039116</a>
                        </div>
                        <div>
                            <strong>Email:</strong> <a href="mailto:dantech1438@gmail.com" style="color: #1976d2; text-decoration: none;">dantech1438@gmail.com</a>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- M-PESA Reference Code Input -->
            <div style="margin-bottom: 24px;">
                <label style="display: block; font-size: 14px; font-weight: 500; color: #202124; margin-bottom: 8px;">
                    <span class="material-icons" style="font-size: 18px; vertical-align: middle; margin-right: 8px; color: #4caf50;">receipt</span>
                    M-PESA Reference Code (Optional)
                </label>
                <div style="position: relative;">
                    <input type="text" id="mpesa_reference" placeholder="e.g. QHJ7K8L9M0" 
                           style="width: 100%; padding: 12px 16px 12px 44px; border: 1px solid #e0e0e0; border-radius: 4px; font-size: 14px; background: #fafafa; font-family: monospace;">
                    <span class="material-icons" style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: rgba(0,0,0,0.54); font-size: 20px;">confirmation_number</span>
                </div>
                <p style="margin: 8px 0 0 0; font-size: 12px; color: #5f6368;">
                    Paste your M-PESA confirmation code here after making the payment
                </p>
            </div>
            
            <div style="display: flex; gap: 12px; justify-content: center;">
                <button type="button" onclick="closeRechargeModal()" style="padding: 12px 24px; background: #f5f5f5; color: #202124; border: none; border-radius: 4px; font-size: 14px; font-weight: 500; cursor: pointer; display: flex; align-items: center; gap: 8px;">
                    <span class="material-icons">close</span>
                    Close
                </button>
                <button type="button" onclick="copyTillNumber()" style="padding: 12px 24px; background: #1976d2; color: white; border: none; border-radius: 4px; font-size: 14px; font-weight: 500; cursor: pointer; display: flex; align-items: center; gap: 8px;">
                    <span class="material-icons">content_copy</span>
                    Copy Till Number
                </button>
                <button type="button" onclick="submitManualSMSPayment()" style="padding: 12px 24px; background: #4caf50; color: white; border: none; border-radius: 4px; font-size: 14px; font-weight: 500; cursor: pointer; display: flex; align-items: center; gap: 8px;">
                    <span class="material-icons">send</span>
                    Submit Payment
                </button>
            </div>
        </div>
    `;
}

function copyTillNumber() {
    const tillNumber = '4086450';
    
    // Try to copy to clipboard
    if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(tillNumber).then(function() {
            showCopySuccess();
        }).catch(function() {
            fallbackCopyTextToClipboard(tillNumber);
        });
    } else {
        fallbackCopyTextToClipboard(tillNumber);
    }
}

function fallbackCopyTextToClipboard(text) {
    const textArea = document.createElement("textarea");
    textArea.value = text;
    textArea.style.top = "0";
    textArea.style.left = "0";
    textArea.style.position = "fixed";
    document.body.appendChild(textArea);
    textArea.focus();
    textArea.select();
    
    try {
        document.execCommand('copy');
        showCopySuccess();
    } catch (err) {
        console.error('Fallback: Oops, unable to copy', err);
        alert('Till Number: 4086450\n\nPlease copy this manually.');
    }
    
    document.body.removeChild(textArea);
}

function showCopySuccess() {
    const button = event.target.closest('button');
    const originalContent = button.innerHTML;
    
    button.innerHTML = '<span class="material-icons">check</span>Copied!';
    button.style.background = '#4caf50';
    
    setTimeout(function() {
        button.innerHTML = originalContent;
        button.style.background = '#1976d2';
    }, 2000);
}

function submitManualSMSPayment() {
    const referenceCode = document.getElementById('mpesa_reference').value.trim();
    const packageName = document.getElementById('package_display').textContent;
    const credits = document.getElementById('credits_display').textContent;
    const amount = document.getElementById('selected_amount').value;
    
    if (!referenceCode) {
        alert('Please enter your M-PESA reference code');
        document.getElementById('mpesa_reference').focus();
        return;
    }
    
    if (referenceCode.length < 8) {
        alert('Please enter a valid M-PESA reference code (at least 8 characters)');
        document.getElementById('mpesa_reference').focus();
        return;
    }
    
    // Show loading state
    const submitBtn = event.target;
    const originalContent = submitBtn.innerHTML;
    submitBtn.disabled = true;
    submitBtn.innerHTML = '<div style="width: 16px; height: 16px; border: 2px solid white; border-top-color: transparent; border-radius: 50%; animation: spin 0.6s linear infinite; margin-right: 8px;"></div>Submitting...';
    
    // Submit manual payment
    const formData = new FormData();
    formData.append('action', 'submit_manual_sms_payment');
    formData.append('mpesa_reference', referenceCode);
    formData.append('package', document.getElementById('selected_package').value);
    formData.append('amount', amount);
    formData.append('credits', document.getElementById('selected_credits').value);
    
    fetch('manual_sms_payment.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        submitBtn.disabled = false;
        submitBtn.innerHTML = originalContent;
        
        if (data.success) {
            // Show success message
            const form = document.getElementById('rechargeForm');
            form.innerHTML = `
                <div style="text-align: center; padding: 40px 20px;">
                    <div style="background: #e8f5e9; width: 80px; height: 80px; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 24px;">
                        <span class="material-icons" style="font-size: 40px; color: #4caf50;">check_circle</span>
                    </div>
                    <h4 style="margin: 0 0 16px 0; font-size: 20px; color: #202124; font-weight: 500;">Payment Submitted Successfully!</h4>
                    <p style="margin: 0 0 24px 0; color: #5f6368; font-size: 14px; line-height: 1.5;">
                        Your manual payment has been submitted for verification. You will be contacted shortly to confirm and activate your SMS credits.
                    </p>
                    <div style="background: #e3f2fd; padding: 16px; border-radius: 8px; margin-bottom: 24px;">
                        <p style="margin: 0; font-size: 14px; color: #1976d2;">
                            <strong>Reference:</strong> ${referenceCode}<br>
                            <strong>Package:</strong> ${packageName}<br>
                            <strong>Amount:</strong> KES ${amount}
                        </p>
                    </div>
                    <button type="button" onclick="closeRechargeModal(); location.reload();" style="padding: 12px 24px; background: #4caf50; color: white; border: none; border-radius: 4px; font-size: 14px; font-weight: 500; cursor: pointer;">
                        Close & Refresh
                    </button>
                </div>
            `;
        } else {
            alert('Error: ' + (data.message || 'Failed to submit payment. Please try again.'));
        }
    })
    .catch(error => {
        submitBtn.disabled = false;
        submitBtn.innerHTML = originalContent;
        alert('Network error. Please check your connection and try again.');
        console.error('Error:', error);
    });
}

</script>

</body>
</html>
            
            <div class="modal-footer">
                <button type="button" onclick="closeRechargeModal()" class="btn" style="background: #f5f5f5; color: #202124;">Cancel</button>
                <button type="submit" class="btn btn-primary">
                    <span class="material-icons">add_shopping_cart</span>
                    Purchase Credits
                </button>
            </div>
        </form>
    </div>
</div>

<?php include 'includes/footer.php'; ?>