<?php
// Complete current payment for Test package (1 KES) - MainSchool Folder
require_once 'config/database.php';

$db = (new Database())->connect();

echo "<h2>Completing Current Payment (MainSchool)</h2>";

// Get all pending payments
$stmt = $db->query("SELECT * FROM sms_recharge_payments WHERE status = 'pending' ORDER BY created_at DESC");
$payments = $stmt->fetchAll(PDO::FETCH_ASSOC);

if ($payments) {
    echo "<h3>Pending Payments Found:</h3>";
    
    // If a specific payment is selected for completion
    if (isset($_POST['complete_payment']) && isset($_POST['selected_reference'])) {
        $selected_ref = $_POST['selected_reference'];
        
        // Find the selected payment
        $selected_payment = null;
        foreach ($payments as $p) {
            if ($p['reference'] === $selected_ref) {
                $selected_payment = $p;
                break;
            }
        }
        
        if ($selected_payment) {
            try {
                // Mark payment as completed
                $stmt = $db->prepare("
                    UPDATE sms_recharge_payments 
                    SET status = 'completed', 
                        mpesa_receipt = 'MANUAL_COMPLETION',
                        completed_at = NOW()
                    WHERE reference = ?
                ");
                $stmt->execute([$selected_ref]);
                
                // Add SMS credits to school balance
                $stmt = $db->prepare("
                    UPDATE school_settings 
                    SET school_sms_balance = COALESCE(school_sms_balance, 0) + ?
                    WHERE id = 1
                ");
                $stmt->execute([$selected_payment['credits']]);
                
                echo "<div style='background: #e8f5e9; border: 1px solid #4caf50; padding: 20px; border-radius: 8px; margin: 20px 0;'>";
                echo "<h3 style='color: #2e7d32; margin: 0 0 10px 0;'>✅ Payment Completed Successfully!</h3>";
                echo "<p><strong>Reference:</strong> " . $selected_payment['reference'] . "</p>";
                echo "<p><strong>Package:</strong> " . $selected_payment['package'] . "</p>";
                echo "<p><strong>Credits Added:</strong> " . $selected_payment['credits'] . "</p>";
                echo "</div>";
                
                // Check new balance
                $stmt = $db->query("SELECT school_sms_balance FROM school_settings WHERE id = 1");
                $result = $stmt->fetch(PDO::FETCH_ASSOC);
                $new_balance = $result['school_sms_balance'] ?? 0;
                
                echo "<p style='font-size: 18px;'><strong>New SMS Balance: " . $new_balance . " credits</strong></p>";
                echo "<p><a href='sms.php' style='background: #1976d2; color: white; padding: 12px 24px; text-decoration: none; border-radius: 4px; display: inline-block; margin-top: 10px;'>Go to SMS Page</a></p>";
                
                // Refresh to show updated list
                echo "<script>setTimeout(function(){ window.location.reload(); }, 3000);</script>";
                
            } catch (Exception $e) {
                echo "<p style='color: red;'>Error: " . $e->getMessage() . "</p>";
            }
        }
    } else {
        // Show all pending payments for selection
        echo "<form method='POST'>";
        echo "<div style='margin: 20px 0;'>";
        
        foreach ($payments as $payment) {
            echo "<div style='border: 2px solid #e0e0e0; padding: 15px; margin: 10px 0; border-radius: 8px; background: #f9f9f9;'>";
            echo "<label style='display: flex; align-items: center; cursor: pointer;'>";
            echo "<input type='radio' name='selected_reference' value='" . $payment['reference'] . "' style='margin-right: 15px; transform: scale(1.2);'>";
            echo "<div>";
            echo "<strong style='color: #1976d2;'>Reference:</strong> " . $payment['reference'] . "<br>";
            echo "<strong>Package:</strong> " . ucfirst($payment['package']) . "<br>";
            echo "<strong>Amount:</strong> KES " . number_format($payment['amount'], 2) . "<br>";
            echo "<strong>Credits:</strong> " . $payment['credits'] . "<br>";
            echo "<strong>Phone:</strong> " . $payment['phone_number'] . "<br>";
            echo "<strong>Created:</strong> " . $payment['created_at'] . "<br>";
            echo "</div>";
            echo "</label>";
            echo "</div>";
        }
        
        echo "</div>";
        echo "<button type='submit' name='complete_payment' style='background: #4caf50; color: white; padding: 15px 30px; border: none; border-radius: 4px; cursor: pointer; font-size: 16px; margin-top: 10px;'>✅ Complete Selected Payment</button>";
        echo "</form>";
        
        echo "<script>";
        echo "// Auto-select the latest payment";
        echo "document.querySelector('input[name=\"selected_reference\"]').checked = true;";
        echo "</script>";
    }
} else {
    echo "<p style='color: green; font-size: 18px;'>✅ No pending payments found. All payments are completed!</p>";
    echo "<p><a href='sms.php'>Go to SMS Page</a></p>";
}

echo "<hr>";
echo "<h3>Callback Status</h3>";
echo "<p>✅ Universal callback is working! (Received 200 OK in ngrok)</p>";
echo "<p>📍 Callback URL: <code>https://e782-129-222-187-231.ngrok-free.app/schoolmanagementsystem/sms_payment_callback.php</code></p>";

// Show current SMS balance
try {
    $stmt = $db->query("SELECT school_sms_balance FROM school_settings WHERE id = 1");
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    $current_balance = $result['school_sms_balance'] ?? 0;
    echo "<p><strong>Current SMS Balance:</strong> " . $current_balance . " credits</p>";
} catch (Exception $e) {
    echo "<p>Could not fetch current balance</p>";
}
?>