<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

// PayHero Configuration
define('PAYHERO_API_URL', 'https://backend.payhero.co.ke/api/v2/payments');
define('PAYHERO_AUTH_TOKEN', 'Basic dlVMVGo1UEpuUG9BVUZsekZ6R286enZZN3IzWUg1TlVFdWVYUzU2ZzBkSzhVa2l6Y09XQ0pvUzNrS3BRNA==');
define('PAYHERO_CHANNEL_ID', 6745);
define('CALLBACK_URL', 'https://6e67-129-222-187-247.ngrok-free.app/Humanresourse/sms/subscription_callback.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $phone = sanitize($_POST['phone_number']);
    $period = intval($_POST['subscription_period']);
    $amount = intval($_POST['amount']);
    
    $reference = 'SUB-' . time();
    
    // Prepare payment data
    $paymentData = [
        'amount' => $amount,
        'phone_number' => $phone,
        'channel_id' => PAYHERO_CHANNEL_ID,
        'provider' => 'm-pesa',
        'external_reference' => $reference,
        'customer_name' => $_SESSION['full_name'],
        'callback_url' => CALLBACK_URL
    ];
    
    // Initialize cURL
    $ch = curl_init(PAYHERO_API_URL);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($paymentData),
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Authorization: ' . PAYHERO_AUTH_TOKEN
        ]
    ]);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    $result = json_decode($response, true);
    
    if ($httpCode === 201 && isset($result['success']) && $result['success']) {
        // Store pending subscription payment
        $stmt = $db->prepare("
            INSERT INTO subscription_payments 
            (reference, phone_number, amount, period_months, status, created_at)
            VALUES (?, ?, ?, ?, 'pending', NOW())
        ");
        $stmt->execute([$reference, $phone, $amount, $period * 3]);
        
        // Return to dashboard with reference to track payment
        header('Location: super_admin_dashboard.php?payment_ref=' . $reference . '&payment_type=subscription');
        exit;
    } else {
        $_SESSION['error_message'] = "Payment initiation failed. Please try again.";
        header('Location: super_admin_dashboard.php');
        exit;
    }
}
?>
