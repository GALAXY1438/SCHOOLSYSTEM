<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../includes/functions.php';

requireLogin();
requireRole('super_admin');

header('Content-Type: application/json');

$db = (new Database())->connect();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'Invalid request method']);
    exit;
}

$payment_id = (int)($_POST['payment_id'] ?? 0);
$phone = sanitize($_POST['phone'] ?? '');

if (!$payment_id || empty($phone)) {
    echo json_encode(['success' => false, 'error' => 'Missing required parameters']);
    exit;
}

try {
    // Get payment details
    $stmt = $db->prepare("
        SELECT fp.*, s.first_name, s.last_name, s.student_type,
               p.phone as parent_phone,
               c.grade_level,
               (SELECT g.id FROM cbc_grades g WHERE g.grade_name = c.grade_level LIMIT 1) as grade_id
        FROM fee_payments fp
        JOIN students s ON fp.student_id = s.id
        LEFT JOIN classes c ON s.class_id = c.id
        LEFT JOIN student_parents sp ON s.id = sp.student_id AND sp.is_primary = 1
        LEFT JOIN parents p ON sp.parent_id = p.id
        WHERE fp.id = ?
    ");
    $stmt->execute([$payment_id]);
    $payment = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$payment) {
        echo json_encode(['success' => false, 'error' => 'Payment not found']);
        exit;
    }
    
    // Get expected fee
    $stmt = $db->prepare("
        SELECT COALESCE(SUM(total_amount), 0) as expected_fee
        FROM fee_structures
        WHERE grade_id = ?
        AND student_type = ?
        AND academic_year = ?
        AND term = ?
    ");
    $stmt->execute([$payment['grade_id'], $payment['student_type'], $payment['academic_year'], $payment['term']]);
    $fee_data = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // Get total paid
    $stmt = $db->prepare("
        SELECT COALESCE(SUM(amount_paid), 0) as total_paid
        FROM fee_payments
        WHERE student_id = ?
        AND academic_year = ?
        AND term = ?
    ");
    $stmt->execute([$payment['student_id'], $payment['academic_year'], $payment['term']]);
    $payment_data = $stmt->fetch(PDO::FETCH_ASSOC);
    
    $expected_fee = $fee_data['expected_fee'];
    $total_paid = $payment_data['total_paid'];
    
    // Get SMS settings (honour the configured provider mode)
    $stmt = $db->query("SELECT * FROM api_settings WHERE api_type = 'sms' LIMIT 1");
    $sms_settings = $stmt->fetch(PDO::FETCH_ASSOC);

    require_once __DIR__ . '/../includes/sms_wrapper.php';

    $own_mode = $sms_settings ? (sms_delivery_mode($sms_settings) === 'own') : false;
    $sms_ready = $sms_settings && ($own_mode
        ? (($_SESSION['own_sms_api_key'] ?? ($sms_settings['own_api_key'] ?? '')) !== '')
        : !empty($sms_settings['api_key']));

    if (!$sms_ready) {
        echo json_encode(['success' => false, 'error' => 'SMS API not configured']);
        exit;
    }

    // Calculate balance
    $new_balance = $expected_fee - $total_paid;
    $receipt_no = str_pad($payment_id, 6, '0', STR_PAD_LEFT);
    
    // Format phone number
    $phone = BlessedTextsSMS::formatPhoneNumber($phone);
    
    // Create SMS message
    $student_name = $payment['first_name'] . ' ' . $payment['last_name'];
    $message_text = "Payment received for $student_name. Amount: KES " . number_format($payment['amount_paid'], 2) . 
                   ". Receipt No: $receipt_no. New Balance: KES " . number_format($new_balance, 2) . 
                   ". Thank you!";
    
    // Send SMS via the configured provider
    $result = sendSingleSMSWithBalance($db, $_SESSION['user_id'] ?? null, $phone, $message_text);
    
    if ($result['success']) {
        // Log SMS
        try {
            $stmt = $db->prepare("
                INSERT INTO sms_logs 
                (recipient_type, recipient_id, phone_number, message, message_type, status, sent_at)
                VALUES ('parent', ?, ?, ?, 'fee_payment', 'sent', NOW())
            ");
            $stmt->execute([$payment['student_id'], $phone, $message_text]);
        } catch (Exception $e) {
            // Ignore logging errors
        }
        
        echo json_encode([
            'success' => true,
            'message' => 'SMS sent successfully to ' . $phone
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'error' => $result['error'] ?? 'Failed to send SMS'
        ]);
    }
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
?>
