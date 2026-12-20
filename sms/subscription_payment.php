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
        header('Location: super_admin_dashboard?payment_ref=' . $reference . '&payment_type=subscription');
        exit;
    } else {
        $_SESSION['error_message'] = "Payment initiation failed. Please try again.";
        header('Location: super_admin_dashboard');
        exit;
    }
}

// GET: render the M-PESA subscription payment form
$error_message = $_SESSION['error_message'] ?? '';
unset($_SESSION['error_message']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Renew Subscription</title>
    <link href="assets/css/icons.css?v=3" rel="stylesheet">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Roboto', sans-serif;
            background: #f5f5f5;
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
        }
        .card {
            background: white;
            border-radius: 8px;
            box-shadow: 0 8px 32px rgba(0,0,0,0.15);
            max-width: 480px;
            width: 90%;
            overflow: hidden;
        }
        .card-header {
            background: linear-gradient(135deg, #00897b 0%, #00695c 100%);
            color: white;
            padding: 32px 24px;
            text-align: center;
        }
        .card-header .mi { font-size: 56px; display: block; margin-bottom: 12px; }
        .card-header h1 { font-size: 24px; font-weight: 500; }
        .card-body { padding: 32px 24px; }
        .sub-field { margin-bottom: 18px; text-align: left; }
        .sub-field label { display: block; font-size: 13px; color: #5f6368; margin-bottom: 6px; }
        .sub-input {
            width: 100%;
            padding: 12px 14px;
            border: 1px solid #dadce0;
            border-radius: 4px;
            font-size: 15px;
            font-family: inherit;
        }
        .sub-input:focus { outline: none; border-color: #00897b; }
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            width: 100%;
            padding: 14px 24px;
            border: none;
            border-radius: 4px;
            font-size: 15px;
            font-weight: 500;
            cursor: pointer;
            text-decoration: none;
            background: #00897b;
            color: white;
        }
        .btn:hover { opacity: 0.9; }
        .error-box {
            background: #ffebee;
            border-left: 4px solid #d32f2f;
            border-radius: 4px;
            padding: 12px 16px;
            margin-bottom: 18px;
            font-size: 14px;
            color: #c62828;
            text-align: left;
        }
    </style>
</head>
<body>
    <div class="card">
        <div class="card-header">
            <span class="mi mi-payment"></span>
            <h1>Renew Subscription</h1>
        </div>
        <div class="card-body">
            <?php if ($error_message): ?>
            <div class="error-box"><?php echo htmlspecialchars($error_message); ?></div>
            <?php endif; ?>

            <form method="POST" action="subscription_payment">
                <div class="sub-field">
                    <label for="phone_number">Phone number</label>
                    <input type="text" id="phone_number" name="phone_number" placeholder="0712345678" required pattern="[0-9]{10}" class="sub-input">
                </div>

                <div class="sub-field">
                    <label for="subscription_period">Period</label>
                    <select name="subscription_period" id="subscription_period" required onchange="updateAmount(this.value)" class="sub-input">
                        <option value="1">1 term &mdash; KES 1</option>
                        <option value="3">3 terms &mdash; KES 3</option>
                    </select>
                </div>

                <input type="hidden" name="amount" id="subscription_amount" value="1">

                <button type="submit" class="btn">
                    <span class="mi mi-send"></span>
                    Pay via M-PESA
                </button>
            </form>
        </div>
    </div>

    <script>
        function updateAmount(period) {
            document.getElementById('subscription_amount').value = period === '3' ? 3 : 1;
        }
    </script>
</body>
</html>
