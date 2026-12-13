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
    if (isset($_POST['action']) && $_POST['action'] === 'submit_manual_sms_payment') {
        $mpesa_reference = isset($_POST['mpesa_reference']) ? sanitize($_POST['mpesa_reference']) : '';
        $package = isset($_POST['package']) ? sanitize($_POST['package']) : '';
        $amount = isset($_POST['amount']) ? (float)$_POST['amount'] : 0;
        $credits = isset($_POST['credits']) ? (int)$_POST['credits'] : 0;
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
        
        if (empty($package) || $amount <= 0 || $credits <= 0) {
            echo json_encode(['success' => false, 'message' => 'Invalid package details']);
            exit;
        }
        
        // Check if reference already exists
        $stmt = $db->prepare("SELECT COUNT(*) FROM manual_payments WHERE mpesa_reference = ? AND payment_type = 'sms_credits'");
        $stmt->execute([$mpesa_reference]);
        
        if ($stmt->fetchColumn() > 0) {
            echo json_encode(['success' => false, 'message' => 'This M-PESA reference has already been submitted']);
            exit;
        }
        
        // Generate unique reference
        $reference = 'MANUAL-SMS-' . time() . rand(1000, 9999);
        
        // Insert manual payment record
        $stmt = $db->prepare("
            INSERT INTO manual_payments (
                reference, mpesa_reference, payment_type, package_name, 
                amount, credits, user_id, status, created_at
            ) VALUES (?, ?, 'sms_credits', ?, ?, ?, ?, 'pending', NOW())
        ");
        
        $stmt->execute([
            $reference,
            $mpesa_reference,
            $package,
            $amount,
            $credits,
            $user_id
        ]);
        
        // Log the submission
        $stmt = $db->prepare("
            INSERT INTO sms_logs (
                recipient_type, recipients_count, message, status, cost, sent_at
            ) VALUES ('manual_payment', 1, ?, 'pending_verification', ?, NOW())
        ");
        
        $message = "Manual SMS payment submitted - Ref: {$mpesa_reference}, Package: {$package}, Amount: KES {$amount}";
        $stmt->execute([$message, $amount]);
        
        echo json_encode([
            'success' => true, 
            'message' => 'Manual payment submitted successfully',
            'reference' => $reference
        ]);
        
    } else {
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
    }
    
} catch (Exception $e) {
    error_log("Manual SMS Payment Error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'An error occurred while processing your request']);
}
?>