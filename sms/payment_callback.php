<?php
// PayHero Payment Callback Handler
// This receives payment status from PayHero

// Log file for debugging
$logFile = 'payment_logs.txt';

// Get the raw POST data
$rawData = file_get_contents('php://input');
$data = json_decode($rawData, true);

// Log the callback
$logEntry = date('Y-m-d H:i:s') . " - Callback received:\n";
$logEntry .= print_r($data, true) . "\n";
$logEntry .= str_repeat('-', 50) . "\n";
file_put_contents($logFile, $logEntry, FILE_APPEND);

// Process the payment callback
if ($data && isset($data['response'])) {
    $response = $data['response'];
    
    $resultCode = $response['ResultCode'] ?? null;
    $status = $response['Status'] ?? 'Unknown';
    $amount = $response['Amount'] ?? 0;
    $phone = $response['Phone'] ?? '';
    $mpesaReceipt = $response['MpesaReceiptNumber'] ?? '';
    $externalRef = $response['ExternalReference'] ?? '';
    $checkoutRequestID = $response['CheckoutRequestID'] ?? '';
    
    // Success: ResultCode = 0
    if ($resultCode === 0) {
        // Payment successful - Update your database here
        $logEntry = "SUCCESS: Payment of KES {$amount} from {$phone}\n";
        $logEntry .= "MPESA Receipt: {$mpesaReceipt}\n";
        $logEntry .= "Reference: {$externalRef}\n";
        file_put_contents($logFile, $logEntry, FILE_APPEND);
        
        // TODO: Update your database with payment details
        // Example: updatePaymentStatus($externalRef, 'completed', $mpesaReceipt);
        
    } else {
        // Payment failed or cancelled
        $resultDesc = $response['ResultDesc'] ?? 'Unknown error';
        $logEntry = "FAILED: {$resultDesc}\n";
        $logEntry .= "Reference: {$externalRef}\n";
        file_put_contents($logFile, $logEntry, FILE_APPEND);
        
        // TODO: Update your database with failed status
        // Example: updatePaymentStatus($externalRef, 'failed', null);
    }
}

// Respond to PayHero
http_response_code(200);
echo json_encode(['status' => 'received']);
?>
