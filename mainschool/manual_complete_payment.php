<?php
require_once 'config/database.php';

$db = (new Database())->connect();

$reference = $_GET['ref'] ?? '';
$type = $_GET['type'] ?? 'sms_recharge';

if (empty($reference)) {
    die('No reference provided');
}

try {
    if ($type === 'sms_recharge') {
        // Get payment details
        $stmt = $db->prepare("SELECT * FROM sms_recharge_payments WHERE reference = ?");
        $stmt->execute([$reference]);
        $payment = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($payment && $payment['status'] === 'pending') {
            // Mark as completed
            $stmt = $db->prepare("
                UPDATE sms_recharge_payments 
                SET status = 'completed', 
                    mpesa_receipt = 'MANUAL',
                    completed_at = NOW()
                WHERE reference = ?
            ");
            $stmt->execute([$reference]);
            
            // Add credits
            $stmt = $db->prepare("
                UPDATE school_settings 
                SET sms_balance = COALESCE(sms_balance, 0) + ?
                WHERE id = 1
            ");
            $stmt->execute([$payment['credits']]);
            
            echo "✓ Payment marked as completed. {$payment['credits']} credits added.";
            echo "<br><a href='sms.php'>Go to SMS</a>";
        } else {
            echo "Payment not found or already processed.";
        }
    } else {
        // Subscription payment
        $stmt = $db->prepare("SELECT * FROM subscription_payments WHERE reference = ?");
        $stmt->execute([$reference]);
        $payment = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($payment && $payment['status'] === 'pending') {
            // Mark as completed
            $stmt = $db->prepare("
                UPDATE subscription_payments 
                SET status = 'completed', 
                    mpesa_receipt = 'MANUAL',
                    completed_at = NOW()
                WHERE reference = ?
            ");
            $stmt->execute([$reference]);
            
            // Activate subscription
            $new_expiry = date('Y-m-d', strtotime("+{$payment['period_months']} months"));
            $stmt = $db->prepare("
                UPDATE school_settings 
                SET subscription_active = 1,
                    subscription_expiry = ?
                WHERE id = 1
            ");
            $stmt->execute([$new_expiry]);
            
            echo "✓ Subscription activated until {$new_expiry}";
            echo "<br><a href='super_admin_dashboard.php'>Go to Dashboard</a>";
        } else {
            echo "Payment not found or already processed.";
        }
    }
} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
?>
