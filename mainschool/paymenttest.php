<?php
// PayHero Payment Integration
// Professional Payment Gateway

// PayHero API Configuration
define('PAYHERO_API_URL', 'https://backend.payhero.co.ke/api/v2/payments');
define('PAYHERO_AUTH_TOKEN', 'Basic dlVMVGo1UEpuUG9BVUZsekZ6R286enZZN3IzWUg1TlVFdWVYUzU2ZzBkSzhVa2l6Y09XQ0pvUzNrS3BRNA==');
define('PAYHERO_CHANNEL_ID', 6745); // Your actual channel ID from PayHero dashboard
define('CALLBACK_URL', 'https://6e67-129-222-187-247.ngrok-free.app/Humanresourse/sms/payment_callback.php');

// Fetch available bank paybills
function getBankPaybills() {
    $ch = curl_init('https://backend.payhero.co.ke/api/v2/bank_paybills');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Authorization: ' . PAYHERO_AUTH_TOKEN
        ]
    ]);
    $response = curl_exec($ch);
    curl_close($ch);
    $result = json_decode($response, true);
    return $result['bank_paybills'] ?? [];
}

$bankPaybills = getBankPaybills();

$message = '';
$error = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['initiate_payment'])) {
    $amount = intval($_POST['amount']);
    $phone = $_POST['phone_number'];
    $customer_name = $_POST['customer_name'];
    $bank_paybill = $_POST['bank_paybill'] ?? ''; // Bank paybill number
    $account_number = $_POST['account_number'] ?? ''; // Bank account number
    $reference = 'PAY-' . time();
    
    // Prepare payment data
    $paymentData = [
        'amount' => $amount,
        'phone_number' => $phone,
        'channel_id' => PAYHERO_CHANNEL_ID,
        'provider' => 'm-pesa',
        'external_reference' => $reference,
        'customer_name' => $customer_name,
        'callback_url' => CALLBACK_URL
    ];
    
    // Add bank paybill and account number if provided (required for bank payments)
    if (!empty($bank_paybill) && !empty($account_number)) {
        $paymentData['paybill'] = $bank_paybill;
        $paymentData['account_number'] = $account_number;
    }
    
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
    $curlError = curl_error($ch);
    curl_close($ch);
    
    $result = json_decode($response, true);
    
    // Debug: Log the full response
    $debugLog = date('Y-m-d H:i:s') . " - API Response:\n";
    $debugLog .= "HTTP Code: {$httpCode}\n";
    $debugLog .= "Response: {$response}\n";
    $debugLog .= "cURL Error: {$curlError}\n";
    $debugLog .= str_repeat('-', 50) . "\n";
    file_put_contents('payment_debug.txt', $debugLog, FILE_APPEND);
    
    if ($httpCode === 201 && isset($result['success']) && $result['success']) {
        $message = "STK Push sent successfully! Reference: {$result['reference']}";
    } else {
        // Better error messages
        if ($curlError) {
            $error = "Connection error: {$curlError}";
        } elseif (isset($result['error_message'])) {
            $error = "Payment failed: {$result['error_message']}";
        } elseif (isset($result['message'])) {
            $error = "Payment failed: {$result['message']}";
        } else {
            $error = "Payment failed (HTTP {$httpCode}): " . ($response ?: 'No response from server');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment Gateway - PayHero</title>
    
    <!-- Icons -->
    <link href="assets/css/icons.css?v=3" rel="stylesheet">
    <!-- Google Fonts -->
    
    <style>
        * { 
            margin: 0; 
            padding: 0; 
            box-sizing: border-box; 
        }
        
        body {
            font-family: 'Segoe UI', 'Segoe UI Variable', system-ui, -apple-system, BlinkMacSystemFont, 'Inter', Roboto, 'Helvetica Neue', Arial, sans-serif;
            background: #f5f5f5;
            min-height: 100vh;
            padding: 20px;
        }
        
        .app-bar {
            background: #1976d2;
            color: white;
            padding: 16px 24px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            margin: -20px -20px 20px -20px;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        .app-bar h1 {
            font-size: 20px;
            font-weight: 500;
            letter-spacing: 0.15px;
        }
        
        .container {
            max-width: 600px;
            margin: 40px auto;
            background: white;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        .card-header {
            background: linear-gradient(135deg, #1976d2 0%, #1565c0 100%);
            color: white;
            padding: 24px;
            display: flex;
            align-items: center;
            gap: 16px;
        }
        
        .card-header .mi {
            font-size: 48px;
        }
        
        .card-header-content h2 {
            font-size: 24px;
            font-weight: 500;
            margin-bottom: 4px;
        }
        
        .card-header-content p {
            font-size: 14px;
            opacity: 0.9;
        }
        
        .card-body {
            padding: 32px 24px;
        }
        
        .alert {
            padding: 16px;
            border-radius: 4px;
            margin-bottom: 24px;
            display: flex;
            align-items: center;
            gap: 12px;
            animation: slideIn 0.3s ease-out;
        }
        
        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .alert .mi {
            font-size: 24px;
        }
        
        .alert-success {
            background: #e8f5e9;
            color: #2e7d32;
            border-left: 4px solid #4caf50;
        }
        
        .alert-error {
            background: #ffebee;
            color: #c62828;
            border-left: 4px solid #f44336;
        }
        
        .form-field {
            margin-bottom: 24px;
        }
        
        .form-field label {
            display: block;
            font-size: 12px;
            font-weight: 500;
            color: rgba(0,0,0,0.6);
            margin-bottom: 8px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .input-wrapper {
            position: relative;
            display: flex;
            align-items: center;
        }
        
        .input-wrapper .mi {
            position: absolute;
            left: 12px;
            color: rgba(0,0,0,0.54);
            font-size: 20px;
        }
        
        input {
            width: 100%;
            padding: 16px 16px 16px 44px;
            border: 1px solid #e0e0e0;
            border-radius: 4px;
            font-size: 16px;
            font-family: 'Segoe UI', 'Segoe UI Variable', system-ui, -apple-system, BlinkMacSystemFont, 'Inter', Roboto, 'Helvetica Neue', Arial, sans-serif;
            transition: all 0.2s;
            background: #fafafa;
        }
        
        input:focus {
            outline: none;
            border-color: #1976d2;
            background: white;
            box-shadow: 0 0 0 2px rgba(25,118,210,0.1);
        }
        
        input:hover {
            border-color: #bdbdbd;
        }
        
        select {
            appearance: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 12 12'%3E%3Cpath fill='%23333' d='M6 9L1 4h10z'/%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 12px center;
        }
        
        select:focus {
            outline: none;
            border-color: #1976d2;
            background-color: white;
            box-shadow: 0 0 0 2px rgba(25,118,210,0.1);
        }
        
        select:hover {
            border-color: #bdbdbd;
        }
        
        .btn {
            width: 100%;
            padding: 16px;
            background: #1976d2;
            color: white;
            border: none;
            border-radius: 4px;
            font-size: 16px;
            font-weight: 500;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            cursor: pointer;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.2);
            margin-top: 32px;
        }
        
        .btn:hover {
            background: #1565c0;
            box-shadow: 0 4px 8px rgba(0,0,0,0.3);
        }
        
        .btn:active {
            transform: scale(0.98);
        }
        
        .info-card {
            background: #e3f2fd;
            border-left: 4px solid #1976d2;
            padding: 16px;
            border-radius: 4px;
            margin-top: 24px;
            font-size: 13px;
            color: #0d47a1;
        }
        
        .info-card strong {
            display: block;
            margin-bottom: 8px;
            font-size: 14px;
        }
        
        .info-card .config-item {
            margin: 4px 0;
            font-family: 'Courier New', monospace;
            font-size: 12px;
        }
        
        .divider {
            height: 1px;
            background: #e0e0e0;
            margin: 24px 0;
        }
        
        .mpesa-logo {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            margin-bottom: 24px;
            padding: 16px;
            background: #f5f5f5;
            border-radius: 4px;
        }
        
        .mpesa-logo span {
            font-size: 18px;
            font-weight: 500;
            color: #4caf50;
        }
    </style>
</head>
<body>
    <div class="app-bar">
        <span class="mi mi-payment"></span>
        <h1>Payment Gateway System</h1>
    </div>
    
    <div class="container">
        <div class="card-header">
            <span class="mi mi-account_balance_wallet"></span>
            <div class="card-header-content">
                <h2>MPESA Payment</h2>
                <p>Secure payment processing via PayHero</p>
            </div>
        </div>
        
        <div class="card-body">
            <div class="mpesa-logo">
                <span class="mi mi-phone_android" style="color: #4caf50; font-size: 32px;"></span>
                <span>M-PESA STK Push</span>
            </div>
        
            <?php if ($message): ?>
                <div class="alert alert-success">
                    <span class="mi mi-check_circle"></span>
                    <div><?php echo htmlspecialchars($message); ?></div>
                </div>
            <?php endif; ?>
            
            <?php if ($error): ?>
                <div class="alert alert-error">
                    <span class="mi mi-error"></span>
                    <div><?php echo htmlspecialchars($error); ?></div>
                </div>
            <?php endif; ?>
            
            <form method="POST">
                <div class="form-field">
                    <label for="phone_number">Phone Number</label>
                    <div class="input-wrapper">
                        <span class="mi mi-phone"></span>
                        <input type="text" id="phone_number" name="phone_number" 
                               placeholder="0712345678" required 
                               pattern="[0-9]{10}" 
                               title="Enter 10-digit phone number">
                    </div>
                </div>
                
                <div class="form-field">
                    <label for="amount">Amount (KES)</label>
                    <div class="input-wrapper">
                        <span class="mi mi-payments"></span>
                        <input type="number" id="amount" name="amount" 
                               placeholder="100" required min="1" value="10">
                    </div>
                </div>
                
                <div class="form-field">
                    <label for="customer_name">Customer Name</label>
                    <div class="input-wrapper">
                        <span class="mi mi-person"></span>
                        <input type="text" id="customer_name" name="customer_name" 
                               placeholder="John Doe" required>
                    </div>
                </div>
                
                <div class="divider"></div>
                
                <div style="background: #fff3cd; padding: 12px; border-radius: 4px; margin-bottom: 16px; font-size: 13px; color: #856404;">
                    <strong>For Bank Payments:</strong> Select bank and enter your account number
                </div>
                
                <div class="form-field">
                    <label for="bank_paybill">Select Bank (Optional - For Bank Payments)</label>
                    <div class="input-wrapper">
                        <span class="mi mi-account_balance"></span>
                        <select id="bank_paybill" name="bank_paybill" style="width: 100%; padding: 16px 16px 16px 44px; border: 1px solid #e0e0e0; border-radius: 4px; font-size: 16px; font-family: 'Segoe UI', 'Segoe UI Variable', system-ui, -apple-system, BlinkMacSystemFont, 'Inter', Roboto, 'Helvetica Neue', Arial, sans-serif; background: #fafafa; cursor: pointer;">
                            <option value="">-- Select Bank (Leave empty for Till) --</option>
                            <?php foreach ($bankPaybills as $bank): ?>
                                <option value="<?php echo htmlspecialchars($bank['paybill']); ?>">
                                    <?php echo htmlspecialchars($bank['name']); ?> (<?php echo $bank['paybill']; ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                
                <div class="form-field">
                    <label for="account_number">Bank Account Number (Required if bank selected)</label>
                    <div class="input-wrapper">
                        <span class="mi mi-credit_card"></span>
                        <input type="text" id="account_number" name="account_number" 
                               placeholder="Enter your bank account number">
                    </div>
                    <small style="color: rgba(0,0,0,0.6); font-size: 12px; margin-top: 4px; display: block;">
                        Only required when paying to a bank. Leave empty for Till payments.
                    </small>
                </div>
                
                <button type="submit" name="initiate_payment" class="btn">
                    <span class="mi mi-send"></span>
                    Send Payment Request
                </button>
            </form>
            
            <div class="divider"></div>
            
            <div class="info-card">
                <strong>System Configuration</strong>
                <div class="config-item">Channel ID: <?php echo PAYHERO_CHANNEL_ID; ?></div>
                <div class="config-item" style="word-break: break-all;">Callback: <?php echo CALLBACK_URL; ?></div>
                <div style="margin-top: 8px; font-size: 11px;">
                    <span class="mi mi-info" style="font-size: 14px; vertical-align: middle;"></span>
                    Check payment_debug.txt for detailed API responses
                </div>
            </div>
            
            <div style="margin-top: 16px; text-align: center;">
                <a href="register_channel.php" style="color: #1976d2; text-decoration: none; font-weight: 500; display: inline-flex; align-items: center; gap: 4px;">
                    <span class="mi mi-add_circle" style="font-size: 18px;"></span>
                    Register New Payment Channel
                </a>
                <span style="margin: 0 12px; color: #bdbdbd;">|</span>
                <a href="get_channels.php" style="color: #1976d2; text-decoration: none; font-weight: 500; display: inline-flex; align-items: center; gap: 4px;">
                    <span class="mi mi-list" style="font-size: 18px;"></span>
                    View All Channels
                </a>
            </div>
        </div>
    </div>
</body>
</html>
