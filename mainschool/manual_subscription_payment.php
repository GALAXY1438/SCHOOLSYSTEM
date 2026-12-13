<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

// Check if user is logged in
requireLogin();
requireRole('super_admin');

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

$db = (new Database())->connect();

if (!$db) {
    echo json_encode(['success' => false, 'message' => 'Database connection failed']);
    exit;
}

try {
    if (isset($_POST['action']) && $_POST['action'] === 'submit_manual_subscription_payment') {
        $mpesa_reference = isset($_POST['mpesa_reference']) ? sanitize($_POST['mpesa_reference']) : '';
        $subscription_period = isset($_POST['subscription_period']) ? (int)$_POST['subscription_period'] : 0;
        $amount = isset($_POST['amount']) ? (float)$_POST['amount'] : 0;
        $user_id = $_SESSION['user_id'];
        
        // Validation
        if (empty($mpesa_reference)) {
            echo json_encode(['success' => false, 'message' => 'M-PESA reference code is required']);
            exit;
        }
        
        if (strlen($mpesa_reference) < 8) {
            echo json_encode(['success' => false, 'message' => 'Invalid M-PESA reference code']);
            exit;
        }
        
        if (!in_array($subscription_period, [1, 3]) || $amount <= 0) {
            echo json_encode(['success' => false, 'message' => 'Invalid subscription details']);
            exit;
        }
        
        // Check if reference already exists
        $stmt = $db->prepare("SELECT COUNT(*) FROM manual_payments WHERE mpesa_reference = ? AND payment_type = 'subscription'");
        $stmt->execute([$mpesa_reference]);
        
        if ($stmt->fetchColumn() > 0) {
            echo json_encode(['success' => false, 'message' => 'This M-PESA reference has already been submitted']);
            exit;
        }
        
        // Generate unique reference
        $reference = 'MANUAL-SUB-' . time() . rand(1000, 9999);
        
        // Determine package name
        $package_name = $subscription_period == 1 ? '1 Term (3 Months)' : '3 Terms (1 Year)';
        
        // Insert manual payment record
        $stmt = $db->prepare("
            INSERT INTO manual_payments (
                reference, mpesa_reference, payment_type, package_name, 
                amount, period_months, user_id, status, created_at
            ) VALUES (?, ?, 'subscription', ?, ?, ?, ?, 'pending', NOW())
        ");
        
        $period_months = $subscription_period * 3; // Convert terms to months
        
        $stmt->execute([
            $reference,
            $mpesa_reference,
            $package_name,
            $amount,
            $period_months,
            $user_id
        ]);
        
        echo json_encode([
            'success' => true, 
            'message' => 'Manual subscription payment submitted successfully',
            'reference' => $reference
        ]);
        
    } else {
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
    }
    
} catch (Exception $e) {
    error_log("Manual Subscription Payment Error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'An error occurred while processing your request']);
}
?>