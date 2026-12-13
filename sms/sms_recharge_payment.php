<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();

$db = (new Database())->connect();

// Get payment settings from database
function getPaymentSettings($db) {
    try {
        $stmt = $db->query("SELECT * FROM sms_payment_settings WHERE id = 1");
        $settings = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($settings) {
            return $settings;
        }
    } catch (Exception $e) {
        // Table might not exist, use defaults
    }
    
    // Default settings
    return [
        'callback_url' => 'https://yourdomain.com/sms_payment_callback.php',
        'api_url' => 'https://backend.payhero.co.ke/api/v2/payments',
        'auth_token' => 'Basic dlVMVGo1UEpuUG9BVUZsekZ6R286enZZN3IzWUg1TlVFdWVYUzU2ZzBkSzhVa2l6Y09XQ0pvUzNrS3BRNA==',
        'channel_id' => 6745
    ];
}

$payment_settings = getPaymentSettings($db);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $phone = sanitize($_POST['phone_number']);
    $package = sanitize($_POST['package']);
    $amount = intval($_POST['amount']);
    $credits = intval($_POST['credits']);
    
    $reference = 'SMS-' . time();
    
    // Prepare payment data
    $paymentData = [
        'amount' => $amount,
        'phone_number' => $phone,
        'channel_id' => $payment_settings['channel_id'],
        'provider' => 'm-pesa',
        'external_reference' => $reference,
        'customer_name' => $_SESSION['full_name'],
        'callback_url' => $payment_settings['callback_url']
    ];
    
    // Initialize cURL
    $ch = curl_init($payment_settings['api_url']);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($paymentData),
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Authorization: ' . $payment_settings['auth_token']
        ]
    ]);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);
    
    // Log the API response for debugging
    $logEntry = date('Y-m-d H:i:s') . " - Payment API Call:\n";
    $logEntry .= "Request Data: " . json_encode($paymentData) . "\n";
    $logEntry .= "HTTP Code: {$httpCode}\n";
    $logEntry .= "Response: {$response}\n";
    $logEntry .= "cURL Error: {$curlError}\n";
    $logEntry .= str_repeat('-', 50) . "\n";
    file_put_contents('payment_api_logs.txt', $logEntry, FILE_APPEND);
    
    $result = json_decode($response, true);
    
    // Check for API errors
    if ($curlError) {
        $_SESSION['error_message'] = "Network error: Unable to connect to payment gateway. Please try again.";
        header('Location: sms.php?error=network');
        exit;
    }
    
    if ($httpCode === 502) {
        $_SESSION['error_message'] = "Payment gateway is temporarily unavailable (502 error). Please try again in a few minutes.";
        header('Location: sms.php?error=gateway_down');
        exit;
    }
    
    if ($httpCode !== 201) {
        $_SESSION['error_message'] = "Payment initiation failed (HTTP {$httpCode}). Please try again.";
        header('Location: sms.php?error=api_error&code=' . $httpCode);
        exit;
    }
    
    if (!isset($result['success']) || !$result['success']) {
        $errorMsg = isset($result['message']) ? $result['message'] : 'Unknown API error';
        $_SESSION['error_message'] = "Payment failed: {$errorMsg}";
        header('Location: sms.php?error=payment_failed');
        exit;
    }
    
    // Only proceed if payment was actually successful
    if ($httpCode === 201 && isset($result['success']) && $result['success']) {
        // Store pending SMS recharge
        $stmt = $db->prepare("
            INSERT INTO sms_recharge_payments 
            (reference, phone_number, package, amount, credits, status, created_at)
            VALUES (?, ?, ?, ?, ?, 'pending', NOW())
        ");
        $stmt->execute([$reference, $phone, $package, $amount, $credits]);
        
        // Return to SMS page with reference to track payment
        header('Location: sms.php?payment_ref=' . $reference . '&payment_type=sms_recharge');
        exit;
    } else {
        $_SESSION['error_message'] = "Payment initiation failed. Please try again.";
        header('Location: sms.php');
        exit;
    }
}
?>
