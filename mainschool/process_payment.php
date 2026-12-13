<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('parent');

$db = (new Database())->connect();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $student_id = (int)$_POST['student_id'];
    $academic_year = sanitize($_POST['academic_year']);
    $term = (int)$_POST['term'];
    $amount = (float)$_POST['amount'];
    $payment_method = sanitize($_POST['payment_method']);
    $transaction_ref = sanitize($_POST['transaction_ref']);
    
    // Verify parent has access to this student
    $stmt = $db->prepare("
        SELECT s.id, p.id as parent_id
        FROM students s
        JOIN student_parents sp ON s.id = sp.student_id
        JOIN parents p ON sp.parent_id = p.id
        WHERE s.id = ? AND p.user_id = ?
    ");
    $stmt->execute([$student_id, $_SESSION['user_id']]);
    $access = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$access) {
        $_SESSION['error'] = "Access denied";
        header("Location: fee_statements.php");
        exit;
    }
    
    try {
        // Insert payment record
        $stmt = $db->prepare("
            INSERT INTO fee_payments 
            (student_id, academic_year, term, amount_paid, payment_date, payment_method, transaction_ref, recorded_by, status)
            VALUES (?, ?, ?, ?, NOW(), ?, ?, ?, 'pending')
        ");
        
        $stmt->execute([
            $student_id,
            $academic_year,
            $term,
            $amount,
            ucfirst($payment_method),
            $transaction_ref,
            $_SESSION['user_id']
        ]);
        
        // Update student fee balance
        $stmt = $db->prepare("
            INSERT INTO student_fee_balances (student_id, academic_year, term, amount_paid, balance)
            VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                amount_paid = amount_paid + VALUES(amount_paid),
                balance = total_fees - (amount_paid + VALUES(amount_paid))
        ");
        
        $stmt->execute([
            $student_id,
            $academic_year,
            $term,
            $amount,
            -$amount
        ]);
        
        $_SESSION['success'] = "Payment submitted successfully! Your payment is pending verification.";
        header("Location: fee_statements.php");
        exit;
        
    } catch (Exception $e) {
        $_SESSION['error'] = "Error processing payment: " . $e->getMessage();
        header("Location: pay_fees.php?student_id=" . $student_id);
        exit;
    }
} else {
    header("Location: fee_statements.php");
    exit;
}
?>
