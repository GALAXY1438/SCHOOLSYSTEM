<?php
require_once 'config/database.php';

$db = (new Database())->connect();

// Log file
$logFile = 'sms_recharge_logs.txt';

// Get callback data
$rawData = file_get_contents('php://input');
$data = json_decode($rawData, true);

// Log the callback
$logEntry = date('Y-m-d H:i:s') . " - SMS Recharge Callback:\n";
$logEntry .= print_r($data, true) . "\n";
$logEntry .= str_repeat('-', 50) . "\n";
file_put_contents($logFile, $logEntry, FILE_APPEND);

if ($data && isset($data['response'])) {
    $response = $data['response'];
    
    $resultCode = $response['ResultCode'] ?? null;
    $externalRef = $response['ExternalReference'] ?? '';
    $amount = $response['Amount'] ?? 0;
    $mpesaReceipt = $response['MpesaReceiptNumber'] ?? '';
    
    // Success: ResultCode = 0
    if ($resultCode === 0) {
        // Find the pending recharge payment
        $stmt = $db->prepare("SELECT * FROM sms_recharge_payments WHERE reference = ? AND status = 'pending'");
        $stmt->execute([$externalRef]);
        $payment = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($payment) {
            // Update payment status
            $stmt = $db->prepare("
                UPDATE sms_recharge_payments 
                SET status = 'completed', 
                    mpesa_receipt = ?,
                    completed_at = NOW()
                WHERE reference = ?
            ");
            $stmt->execute([$mpesaReceipt, $externalRef]);
            
            // Add SMS credits to school account
            $stmt = $db->prepare("
                UPDATE school_settings 
                SET school_sms_balance = COALESCE(school_sms_balance, 0) + ?,
                    updated_at = NOW()
                WHERE id = 1
            ");
            $stmt->execute([$payment['credits']]);
            
            $logEntry = "SUCCESS: Added {$payment['credits']} SMS credits\n";
            $logEntry .= "MPESA Receipt: {$mpesaReceipt}\n";
            file_put_contents($logFile, $logEntry, FILE_APPEND);
        }
    } else {
        // Payment failed
        $stmt = $db->prepare("
            UPDATE sms_recharge_payments 
            SET status = 'failed'
            WHERE reference = ?
        ");
        $stmt->execute([$externalRef]);
    }
}

http_response_code(200);
echo json_encode(['status' => 'received']);
?>
