<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../includes/functions.php';

requireLogin();
requireRole('super_admin');

header('Content-Type: application/json');

$db = (new Database())->connect();

$payment_id = (int)($_GET['id'] ?? 0);

if (!$payment_id) {
    echo json_encode(['error' => 'Payment ID is required']);
    exit;
}

try {
    $stmt = $db->prepare("
        SELECT fp.*, s.first_name, s.last_name, s.admission_number
        FROM fee_payments fp
        JOIN students s ON fp.student_id = s.id
        WHERE fp.id = ?
    ");
    $stmt->execute([$payment_id]);
    $payment = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$payment) {
        echo json_encode(['error' => 'Payment not found']);
        exit;
    }
    
    echo json_encode($payment);
    
} catch (Exception $e) {
    echo json_encode(['error' => $e->getMessage()]);
}
?>
