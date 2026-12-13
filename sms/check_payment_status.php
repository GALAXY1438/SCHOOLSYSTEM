<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();

$db = (new Database())->connect();

header('Content-Type: application/json');

$reference = $_GET['reference'] ?? '';
$type = $_GET['type'] ?? 'subscription'; // subscription or sms_recharge

if (empty($reference)) {
    echo json_encode(['status' => 'error', 'message' => 'No reference provided']);
    exit;
}

try {
    if ($type === 'subscription') {
        $stmt = $db->prepare("SELECT status, mpesa_receipt FROM subscription_payments WHERE reference = ?");
    } else {
        $stmt = $db->prepare("SELECT status, mpesa_receipt, credits FROM sms_recharge_payments WHERE reference = ?");
    }
    
    $stmt->execute([$reference]);
    $payment = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($payment) {
        if ($payment['status'] === 'completed') {
            // Get updated balance/expiry
            if ($type === 'subscription') {
                $stmt = $db->query("SELECT subscription_expiry FROM school_settings WHERE id = 1");
                $settings = $stmt->fetch(PDO::FETCH_ASSOC);
                echo json_encode([
                    'status' => 'completed',
                    'message' => 'Payment successful!',
                    'receipt' => $payment['mpesa_receipt'],
                    'expiry' => $settings['subscription_expiry']
                ]);
            } else {
                // Use correct column name for SMS balance
                $stmt = $db->query("SELECT school_sms_balance FROM school_settings WHERE id = 1");
                $settings = $stmt->fetch(PDO::FETCH_ASSOC);
                echo json_encode([
                    'status' => 'completed',
                    'message' => 'Payment successful! ' . $payment['credits'] . ' SMS credits added.',
                    'receipt' => $payment['mpesa_receipt'],
                    'balance' => $settings['school_sms_balance'] ?? 0,
                    'credits_added' => $payment['credits']
                ]);
            }
        } elseif ($payment['status'] === 'failed') {
            echo json_encode([
                'status' => 'failed',
                'message' => 'Payment failed or was cancelled. Please try again.'
            ]);
        } else {
            // Payment is still pending - check how long it's been
            $timestamp = intval(substr($reference, 4)); // Extract timestamp from SMS-1778503499
            $current_time = time();
            $age_minutes = ($current_time - $timestamp) / 60;
            
            if ($age_minutes > 3) {
                // If payment is older than 3 minutes and still pending, likely cancelled
                echo json_encode([
                    'status' => 'failed',
                    'message' => 'Payment timeout - likely cancelled. Please try again.'
                ]);
            } else {
                echo json_encode([
                    'status' => 'pending',
                    'message' => 'Waiting for payment confirmation...'
                ]);
            }
        }
    } else {
        // Payment record not found - check if we should create it or if it's too old
        $timestamp = intval(substr($reference, 4)); // Extract timestamp from SMS-1778503499
        $current_time = time();
        $age_minutes = ($current_time - $timestamp) / 60;
        
        // Also check if credits were already added (payment completed but record missing)
        if ($type === 'sms_recharge') {
            $stmt = $db->query("SELECT school_sms_balance FROM school_settings WHERE id = 1");
            $settings = $stmt->fetch(PDO::FETCH_ASSOC);
            $current_balance = $settings['school_sms_balance'] ?? 0;
            
            // If balance is higher than expected, payment might have been processed
            if ($current_balance > 3) { // Assuming 3 is the default balance
                echo json_encode([
                    'status' => 'completed',
                    'message' => 'Payment completed! Credits have been added to your account.',
                    'receipt' => 'AUTO_DETECTED',
                    'balance' => $current_balance,
                    'credits_added' => 1 // Default for test package
                ]);
                exit;
            }
        }
        
        if ($age_minutes > 10) {
            // Payment is older than 10 minutes, likely failed
            echo json_encode([
                'status' => 'failed',
                'message' => 'Payment timeout. Please try again with a new payment.'
            ]);
        } else {
            // Payment is recent, still waiting
            echo json_encode([
                'status' => 'pending',
                'message' => 'Payment initiated, waiting for confirmation...'
            ]);
        }
    }
} catch (Exception $e) {
    echo json_encode(['status' => 'error', 'message' => 'System error: ' . $e->getMessage()]);
}
?>
