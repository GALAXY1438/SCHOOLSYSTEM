<?php
/**
 * SMS Wrapper with Balance Logic
 * Wraps existing SMS API with credit system
 */

require_once 'sms_credit_functions.php';

function sendSMSWithBalance($db, $user_id, $phone_numbers, $message) {
    // Ensure phone_numbers is an array
    if (!is_array($phone_numbers)) {
        $phone_numbers = [$phone_numbers];
    }
    
    $total_recipients = count($phone_numbers);
    $school_balance = getSchoolSMSBalance($db);
    
    // Check if school has enough SMS balance
    if ($school_balance < $total_recipients) {
        return [
            'success' => false,
            'error' => "Insufficient school SMS balance. Need $total_recipients credits, have $school_balance credits.",
            'school_balance' => $school_balance,
            'user_balance' => getUserSMSBalance($db, $user_id)
        ];
    }
    
    // Try to send SMS using existing API
    try {
        // Get SMS API settings
        $stmt = $db->prepare("SELECT * FROM api_settings WHERE api_type = 'sms' LIMIT 1");
        $stmt->execute();
        $sms_settings = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$sms_settings || empty($sms_settings['api_key'])) {
            return [
                'success' => false,
                'error' => 'SMS API not configured. Please configure SMS settings first.',
                'school_balance' => $school_balance,
                'user_balance' => getUserSMSBalance($db, $user_id)
            ];
        }
        
        // Include existing SMS helper
        require_once 'sms_helper.php';
        $sms = new BlessedTextsSMS($sms_settings['api_key'], $sms_settings['sender_id']);
        
        // Send SMS using existing API
        $sms_result = $sms->sendSMS($phone_numbers, $message);
        
        if ($sms_result['success']) {
            // Deduct credits from school balance (one per recipient)
            for ($i = 0; $i < $total_recipients; $i++) {
                deductSchoolSMSCredit($db);
            }
            
            // Log transaction
            logSMSTransaction($db, $user_id, 'debit', $total_recipients, "SMS sent to $total_recipients recipients: " . substr($message, 0, 50) . "...");
            
            return [
                'success' => true,
                'message' => "SMS sent successfully to $total_recipients recipients",
                'school_balance' => getSchoolSMSBalance($db),
                'user_balance' => getUserSMSBalance($db, $user_id),
                'cost' => $sms_result['cost'] ?? $total_recipients
            ];
        } else {
            return [
                'success' => false,
                'error' => 'SMS sending failed: ' . ($sms_result['error'] ?? 'Unknown error'),
                'school_balance' => $school_balance,
                'user_balance' => getUserSMSBalance($db, $user_id)
            ];
        }
        
    } catch (Exception $e) {
        return [
            'success' => false,
            'error' => 'SMS system error: ' . $e->getMessage(),
            'school_balance' => $school_balance,
            'user_balance' => getUserSMSBalance($db, $user_id)
        ];
    }
}

function sendSingleSMSWithBalance($db, $user_id, $phone, $message) {
    return sendSMSWithBalance($db, $user_id, [$phone], $message);
}

function checkSMSBalanceBeforeSend($db, $user_id, $recipient_count = 1) {
    $school_balance = getSchoolSMSBalance($db);
    $user_balance = getUserSMSBalance($db, $user_id);
    
    return [
        'can_send' => $school_balance >= $recipient_count,
        'school_balance' => $school_balance,
        'user_balance' => $user_balance,
        'needed' => $recipient_count,
        'message' => $school_balance >= $recipient_count ? 
            "Ready to send $recipient_count SMS" : 
            "Need $recipient_count credits, have $school_balance"
    ];
}
?>