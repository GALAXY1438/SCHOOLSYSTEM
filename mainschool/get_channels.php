<?php
// Fetch your PayHero payment channels
define('PAYHERO_AUTH_TOKEN', 'Basic dlVMVGo1UEpuUG9BVUZsekZ6R286enZZN3IzWUg1TlVFdWVYUzU2ZzBkSzhVa2l6Y09XQ0pvUzNrS3BRNA==');

$ch = curl_init('https://backend.payhero.co.ke/api/v2/payment_channels');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => [
        'Content-Type: application/json',
        'Authorization: ' . PAYHERO_AUTH_TOKEN
    ]
]);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

$result = json_decode($response, true);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PayHero Channels</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', 'Segoe UI Variable', system-ui, -apple-system, BlinkMacSystemFont, 'Inter', Roboto, 'Helvetica Neue', Arial, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 20px;
        }
        .container {
            background: white;
            border-radius: 12px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            max-width: 900px;
            margin: 0 auto;
            padding: 40px;
        }
        h1 {
            color: #333;
            margin-bottom: 20px;
        }
        .channel {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 15px;
            border-left: 4px solid #667eea;
        }
        .channel-id {
            font-size: 24px;
            font-weight: bold;
            color: #667eea;
            margin-bottom: 10px;
        }
        .channel-info {
            color: #666;
            margin: 5px 0;
        }
        .active {
            color: #28a745;
            font-weight: bold;
        }
        .inactive {
            color: #dc3545;
            font-weight: bold;
        }
        .error {
            background: #f8d7da;
            color: #721c24;
            padding: 15px;
            border-radius: 8px;
            border: 1px solid #f5c6cb;
        }
        .back-link {
            display: inline-block;
            margin-top: 20px;
            color: #667eea;
            text-decoration: none;
            font-weight: 500;
        }
        .back-link:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>Your PayHero Payment Channels</h1>
        
        <?php if ($httpCode === 200 && isset($result['payment_channels'])): ?>
            <?php if (empty($result['payment_channels'])): ?>
                <div class="error">
                    <strong>No payment channels found!</strong><br>
                    You need to register a payment channel first in your PayHero dashboard.
                </div>
            <?php else: ?>
                <?php foreach ($result['payment_channels'] as $channel): ?>
                    <div class="channel">
                        <div class="channel-id">Channel ID: <?php echo $channel['id']; ?></div>
                        <div class="channel-info"><strong>Description:</strong> <?php echo htmlspecialchars($channel['description']); ?></div>
                        <div class="channel-info"><strong>Type:</strong> <?php echo $channel['channel_type']; ?></div>
                        <div class="channel-info"><strong>Short Code:</strong> <?php echo $channel['short_code']; ?></div>
                        <div class="channel-info"><strong>Account:</strong> <?php echo htmlspecialchars($channel['account_number']); ?></div>
                        <div class="channel-info">
                            <strong>Status:</strong> 
                            <span class="<?php echo $channel['is_active'] ? 'active' : 'inactive'; ?>">
                                <?php echo $channel['is_active'] ? 'Active' : 'Inactive'; ?>
                            </span>
                        </div>
                    </div>
                <?php endforeach; ?>
                
                <div style="background: #d4edda; padding: 15px; border-radius: 8px; margin-top: 20px; color: #155724;">
                    <strong>Next Step:</strong> Copy one of the Channel IDs above and update PAYHERO_CHANNEL_ID in paymenttest.php
                </div>
            <?php endif; ?>
        <?php else: ?>
            <div class="error">
                <strong>Error fetching channels (HTTP <?php echo $httpCode; ?>):</strong><br>
                <?php echo htmlspecialchars($response); ?>
            </div>
        <?php endif; ?>
        
        <a href="paymenttest.php" class="back-link">← Back to Payment Test</a>
    </div>
</body>
</html>
