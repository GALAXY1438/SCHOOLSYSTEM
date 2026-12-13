<?php
require_once 'config/database.php';

$db = (new Database())->connect();

// Log file
$logFile = 'subscription_payment_logs.txt';

// Get callback data
$rawData = file_get_contents('php://input');
$data = json_decode($rawData, true);

// Log the callback
$logEntry = date('Y-m-d H:i:s') . " - Subscription Callback:\n";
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
        // Find the pending subscription payment
        $stmt = $db->prepare("SELECT * FROM subscription_payments WHERE reference = ? AND status = 'pending'");
        $stmt->execute([$externalRef]);
        $payment = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($payment) {
            // Update payment status
            $stmt = $db->prepare("
                UPDATE subscription_payments 
                SET status = 'completed', 
                    mpesa_receipt = ?,
                    completed_at = NOW()
                WHERE reference = ?
            ");
            $stmt->execute([$mpesaReceipt, $externalRef]);
            
            // Calculate new expiry date
            $stmt = $db->query("SELECT subscription_expiry FROM school_settings WHERE id = 1");
            $settings = $stmt->fetch(PDO::FETCH_ASSOC);
            $current_expiry = $settings['subscription_expiry'] ?? null;
            
            // If expired or no expiry, start from today, otherwise extend from current expiry
            if (!$current_expiry || strtotime($current_expiry) < time()) {
                $new_expiry = date('Y-m-d', strtotime("+{$payment['period_months']} months"));
            } else {
                $new_expiry = date('Y-m-d', strtotime($current_expiry . " +{$payment['period_months']} months"));
            }
            
            // Update school subscription
            $stmt = $db->prepare("
                UPDATE school_settings 
                SET subscription_active = 1,
                    subscription_expiry = ?,
                    updated_at = NOW()
                WHERE id = 1
            ");
            $stmt->execute([$new_expiry]);
            
            $logEntry = "SUCCESS: Subscription activated until {$new_expiry}\n";
            file_put_contents($logFile, $logEntry, FILE_APPEND);
        }
    } else {
        // Payment failed
        $stmt = $db->prepare("
            UPDATE subscription_payments 
            SET status = 'failed'
            WHERE reference = ?
        ");
        $stmt->execute([$externalRef]);
    }
}

http_response_code(200);
echo json_encode(['status' => 'received']);
?>
