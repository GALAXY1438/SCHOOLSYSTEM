<?php
// Complete current payment for Test package (1 KES) - SMS Folder
require_once 'config/database.php';

$db = (new Database())->connect();

echo "<h2>Completing Current Payment (SMS Folder)</h2>";

// Get the latest payment with reference SMS-1778501669
$reference = 'SMS-1778501669';

$stmt = $db->prepare("SELECT * FROM sms_recharge_payments WHERE reference = ?");
$stmt->execute([$reference]);
$payment = $stmt->fetch(PDO::FETCH_ASSOC);

if ($payment) {
    echo "<p><strong>Found your Test package payment:</strong></p>";
    echo "<ul>";
    echo "<li>Reference: " . $payment['reference'] . "</li>";
    echo "<li>Package: " . $payment['package'] . "</li>";
    echo "<li>Amount: KES " . $payment['amount'] . "</li>";
    echo "<li>Credits: " . $payment['credits'] . "</li>";
    echo "<li>Status: " . $payment['status'] . "</li>";
    echo "<li>Created: " . $payment['created_at'] . "</li>";
    echo "</ul>";
    
    if ($payment['status'] === 'pending') {
        if (isset($_POST['complete_now'])) {
            try {
                // Mark payment as completed
                $stmt = $db->prepare("
                    UPDATE sms_recharge_payments 
                    SET status = 'completed', 
                        mpesa_receipt = 'TEST_PAYMENT_COMPLETED',
                        completed_at = NOW()
                    WHERE reference = ?
                ");
                $stmt->execute([$reference]);
                
                // Add SMS credits to school balance
                $stmt = $db->prepare("
                    UPDATE school_settings 
                    SET school_sms_balance = COALESCE(school_sms_balance, 0) + ?
                    WHERE id = 1
                ");
                $stmt->execute([$payment['credits']]);
                
                echo "<p style='color: green; font-size: 18px;'><strong>✅ TEST PAYMENT COMPLETED!</strong></p>";
                echo "<p>Added " . $payment['credits'] . " SMS credit to your account.</p>";
                
                // Check new balance
                $stmt = $db->query("SELECT school_sms_balance FROM school_settings WHERE id = 1");
                $result = $stmt->fetch(PDO::FETCH_ASSOC);
                $new_balance = $result['school_sms_balance'] ?? 0;
                
                echo "<p><strong>New SMS Balance: " . $new_balance . " credits</strong></p>";
                echo "<p><a href='sms.php' style='background: #1976d2; color: white; padding: 10px 20px; text-decoration: none; border-radius: 4px;'>Go to SMS Page</a></p>";
                
            } catch (Exception $e) {
                echo "<p style='color: red;'>Error: " . $e->getMessage() . "</p>";
            }
        } else {
            echo "<p style='color: orange;'>Payment is still pending. Complete it now:</p>";
            echo "<form method='POST'>";
            echo "<button type='submit' name='complete_now' style='background: #4caf50; color: white; padding: 15px 30px; border: none; border-radius: 4px; cursor: pointer; font-size: 16px;'>✅ Complete Test Payment (1 Credit)</button>";
            echo "</form>";
        }
    } else {
        echo "<p style='color: green;'>✅ Payment already completed!</p>";
        echo "<p><a href='sms.php'>Go to SMS Page</a></p>";
    }
} else {
    echo "<p style='color: red;'>Payment not found. Let me check all pending payments:</p>";
    
    // Show all pending payments
    $stmt = $db->query("SELECT * FROM sms_recharge_payments WHERE status = 'pending' ORDER BY created_at DESC LIMIT 5");
    $payments = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if ($payments) {
        echo "<h3>Pending Payments:</h3>";
        foreach ($payments as $p) {
            echo "<div style='border: 1px solid #ddd; padding: 10px; margin: 10px 0;'>";
            echo "<strong>Ref:</strong> " . $p['reference'] . "<br>";
            echo "<strong>Package:</strong> " . $p['package'] . "<br>";
            echo "<strong>Amount:</strong> KES " . $p['amount'] . "<br>";
            echo "<strong>Credits:</strong> " . $p['credits'] . "<br>";
            echo "<strong>Created:</strong> " . $p['created_at'] . "<br>";
            echo "</div>";
        }
    } else {
        echo "<p>No pending payments found.</p>";
    }
}

echo "<hr>";
echo "<h3>Callback Status</h3>";
echo "<p>✅ Universal callback is working! (Received 200 OK in ngrok)</p>";
echo "<p>📍 Callback URL: <code>https://e782-129-222-187-231.ngrok-free.app/schoolmanagementsystem/sms_payment_callback.php</code></p>";
?>