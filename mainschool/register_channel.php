<?php
// PayHero Payment Channel Registration
define('PAYHERO_API_URL', 'https://backend.payhero.co.ke/api/v2/payment_channels');
define('PAYHERO_AUTH_TOKEN', 'Basic dlVMVGo1UEpuUG9BVUZsekZ6R286enZZN3IzWUg1TlVFdWVYUzU2ZzBkSzhVa2l6Y09XQ0pvUzNrS3BRNA==');
define('PAYHERO_ACCOUNT_ID', 7092); // Your PayHero account ID

$message = '';
$error = '';
$newChannelId = null;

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

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['register_channel'])) {
    $channelType = $_POST['channel_type'];
    $shortCode = $_POST['short_code'];
    $accountNumber = $_POST['account_number'] ?? '';
    $description = $_POST['description'];
    
    // Prepare registration data
    $registrationData = [
        'channel_type' => $channelType,
        'account_id' => PAYHERO_ACCOUNT_ID,
        'short_code' => strval($shortCode), // Convert to string
        'account_number' => $accountNumber,
        'description' => $description
    ];
    
    // Initialize cURL
    $ch = curl_init(PAYHERO_API_URL);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($registrationData),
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
    
    // Debug log
    $debugLog = date('Y-m-d H:i:s') . " - Channel Registration:\n";
    $debugLog .= "HTTP Code: {$httpCode}\n";
    $debugLog .= "Response: {$response}\n";
    $debugLog .= str_repeat('-', 50) . "\n";
    file_put_contents('channel_registration_debug.txt', $debugLog, FILE_APPEND);
    
    if (($httpCode === 200 || $httpCode === 201) && isset($result['id'])) {
        $newChannelId = $result['id'];
        $message = "Payment channel registered successfully! Channel ID: {$newChannelId}";
    } else {
        if ($curlError) {
            $error = "Connection error: {$curlError}";
        } elseif (isset($result['error_message'])) {
            $error = "Registration failed: {$result['error_message']}";
        } else {
            $error = "Registration failed (HTTP {$httpCode}): " . ($response ?: 'No response');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register Payment Channel - PayHero</title>
    
    <!-- Material Icons -->
    <link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700&display=swap" rel="stylesheet">
    
    <style>
        * { 
            margin: 0; 
            padding: 0; 
            box-sizing: border-box; 
        }
        
        body {
            font-family: 'Roboto', sans-serif;
            background: #f5f5f5;
            min-height: 100vh;
            padding: 20px;
        }
        
        .app-bar {
            background: #00897b;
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
            max-width: 700px;
            margin: 40px auto;
            background: white;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        .card-header {
            background: linear-gradient(135deg, #00897b 0%, #00695c 100%);
            color: white;
            padding: 24px;
            display: flex;
            align-items: center;
            gap: 16px;
        }
        
        .card-header .material-icons {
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
        
        .alert .material-icons {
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
        
        .input-wrapper .material-icons {
            position: absolute;
            left: 12px;
            color: rgba(0,0,0,0.54);
            font-size: 20px;
            z-index: 1;
        }
        
        input, select {
            width: 100%;
            padding: 16px 16px 16px 44px;
            border: 1px solid #e0e0e0;
            border-radius: 4px;
            font-size: 16px;
            font-family: 'Roboto', sans-serif;
            transition: all 0.2s;
            background: #fafafa;
        }
        
        input:focus, select:focus {
            outline: none;
            border-color: #00897b;
            background: white;
            box-shadow: 0 0 0 2px rgba(0,137,123,0.1);
        }
        
        input:hover, select:hover {
            border-color: #bdbdbd;
        }
        
        select {
            appearance: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 12 12'%3E%3Cpath fill='%23333' d='M6 9L1 4h10z'/%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 12px center;
            cursor: pointer;
        }
        
        .btn {
            width: 100%;
            padding: 16px;
            background: #00897b;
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
            background: #00695c;
            box-shadow: 0 4px 8px rgba(0,0,0,0.3);
        }
        
        .btn:active {
            transform: scale(0.98);
        }
        
        .info-card {
            background: #e0f2f1;
            border-left: 4px solid #00897b;
            padding: 16px;
            border-radius: 4px;
            margin-top: 24px;
            font-size: 13px;
            color: #004d40;
        }
        
        .info-card strong {
            display: block;
            margin-bottom: 8px;
            font-size: 14px;
        }
        
        .divider {
            height: 1px;
            background: #e0e0e0;
            margin: 24px 0;
        }
        
        .channel-types {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 12px;
            margin-bottom: 24px;
        }
        
        .channel-type-card {
            padding: 16px;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            text-align: center;
            cursor: pointer;
            transition: all 0.2s;
        }
        
        .channel-type-card:hover {
            border-color: #00897b;
            background: #e0f2f1;
        }
        
        .channel-type-card.active {
            border-color: #00897b;
            background: #e0f2f1;
        }
        
        .channel-type-card .material-icons {
            font-size: 32px;
            color: #00897b;
            margin-bottom: 8px;
        }
        
        .channel-type-card span {
            display: block;
            font-size: 14px;
            font-weight: 500;
        }
        
        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            color: #00897b;
            text-decoration: none;
            font-weight: 500;
            margin-top: 16px;
            font-size: 14px;
        }
        
        .back-link:hover {
            text-decoration: underline;
        }
        
        small {
            color: rgba(0,0,0,0.6);
            font-size: 12px;
            margin-top: 4px;
            display: block;
        }
    </style>
    
    <script>
        function selectChannelType(type) {
            document.getElementById('channel_type').value = type;
            
            // Update UI
            document.querySelectorAll('.channel-type-card').forEach(card => {
                card.classList.remove('active');
            });
            event.currentTarget.classList.add('active');
            
            // Show/hide fields based on type
            const bankFields = document.getElementById('bank-fields');
            const accountField = document.getElementById('account-field');
            
            if (type === 'bank') {
                bankFields.style.display = 'block';
                accountField.querySelector('input').required = true;
            } else {
                bankFields.style.display = 'none';
                accountField.querySelector('input').required = false;
            }
            
            if (type === 'paybill') {
                accountField.style.display = 'block';
            } else if (type === 'till') {
                accountField.style.display = 'none';
            }
        }
    </script>
</head>
<body>
    <div class="app-bar">
        <span class="material-icons">add_business</span>
        <h1>Payment Channel Registration</h1>
    </div>
    
    <div class="container">
        <div class="card-header">
            <span class="material-icons">settings</span>
            <div class="card-header-content">
                <h2>Register New Channel</h2>
                <p>Add a payment channel to receive payments</p>
            </div>
        </div>
        
        <div class="card-body">
            <?php if ($message): ?>
                <div class="alert alert-success">
                    <span class="material-icons">check_circle</span>
                    <div>
                        <?php echo htmlspecialchars($message); ?>
                        <?php if ($newChannelId): ?>
                            <br><strong>Use this Channel ID in your payment integration: <?php echo $newChannelId; ?></strong>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
            
            <?php if ($error): ?>
                <div class="alert alert-error">
                    <span class="material-icons">error</span>
                    <div><?php echo htmlspecialchars($error); ?></div>
                </div>
            <?php endif; ?>
            
            <form method="POST">
                <div class="form-field">
                    <label>Select Channel Type</label>
                    <div class="channel-types">
                        <div class="channel-type-card" onclick="selectChannelType('till')">
                            <span class="material-icons">store</span>
                            <span>Till Number</span>
                        </div>
                        <div class="channel-type-card" onclick="selectChannelType('paybill')">
                            <span class="material-icons">receipt</span>
                            <span>Paybill</span>
                        </div>
                        <div class="channel-type-card" onclick="selectChannelType('bank')">
                            <span class="material-icons">account_balance</span>
                            <span>Bank</span>
                        </div>
                    </div>
                    <input type="hidden" id="channel_type" name="channel_type" required>
                </div>
                
                <div id="bank-fields" style="display: none;">
                    <div class="form-field">
                        <label for="bank_paybill">Select Bank</label>
                        <div class="input-wrapper">
                            <span class="material-icons">account_balance</span>
                            <select id="bank_paybill" name="bank_paybill" onchange="document.getElementById('short_code').value = this.value;">
                                <option value="">-- Select Bank --</option>
                                <?php foreach ($bankPaybills as $bank): ?>
                                    <option value="<?php echo htmlspecialchars($bank['paybill']); ?>">
                                        <?php echo htmlspecialchars($bank['name']); ?> (<?php echo $bank['paybill']; ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <small>Select the bank where you have an account</small>
                    </div>
                </div>
                
                <div class="form-field">
                    <label for="short_code">Short Code (Till/Paybill Number)</label>
                    <div class="input-wrapper">
                        <span class="material-icons">tag</span>
                        <input type="text" id="short_code" name="short_code" 
                               placeholder="e.g., 123456" required>
                    </div>
                    <small>Your MPESA Till number, Paybill number, or Bank Paybill (auto-filled for banks)</small>
                </div>
                
                <div class="form-field" id="account-field">
                    <label for="account_number">Account Number</label>
                    <div class="input-wrapper">
                        <span class="material-icons">credit_card</span>
                        <input type="text" id="account_number" name="account_number" 
                               placeholder="e.g., 1280006242">
                    </div>
                    <small>Your bank account number or paybill account number (if applicable)</small>
                </div>
                
                <div class="form-field">
                    <label for="description">Description</label>
                    <div class="input-wrapper">
                        <span class="material-icons">description</span>
                        <input type="text" id="description" name="description" 
                               placeholder="e.g., KCB Bank Account" required>
                    </div>
                    <small>A friendly name to identify this channel</small>
                </div>
                
                <button type="submit" name="register_channel" class="btn">
                    <span class="material-icons">add_circle</span>
                    Register Payment Channel
                </button>
            </form>
            
            <div class="divider"></div>
            
            <div class="info-card">
                <strong>Account Information</strong>
                <div>Account ID: <?php echo PAYHERO_ACCOUNT_ID; ?></div>
                <div style="margin-top: 8px; font-size: 11px;">
                    <span class="material-icons" style="font-size: 14px; vertical-align: middle;">info</span>
                    Check channel_registration_debug.txt for detailed API responses
                </div>
            </div>
            
            <a href="paymenttest.php" class="back-link">
                <span class="material-icons" style="font-size: 18px;">arrow_back</span>
                Back to Payment Test
            </a>
        </div>
    </div>
</body>
</html>
