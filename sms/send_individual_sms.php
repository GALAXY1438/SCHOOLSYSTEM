<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';
require_once 'includes/sms_helper.php';

requireLogin();
requireRole('super_admin');

header('Content-Type: application/json');

$db = (new Database())->connect();

try {
    $student_id = $_POST['student_id'] ?? null;
    $message = $_POST['message'] ?? null;
    
    if (!$student_id || !$message) {
        echo json_encode(['success' => false, 'error' => 'Missing required fields']);
        exit;
    }
    
    // Get student and parent information
    $stmt = $db->prepare("
        SELECT s.first_name, s.last_name, s.admission_number,
               p.phone as parent_phone
        FROM students s
        LEFT JOIN student_parents sp ON s.id = sp.student_id AND sp.is_primary = 1
        LEFT JOIN parents p ON sp.parent_id = p.id
        WHERE s.id = ?
    ");
    $stmt->execute([$student_id]);
    $student = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$student) {
        echo json_encode(['success' => false, 'error' => 'Student not found']);
        exit;
    }
    
    if (empty($student['parent_phone'])) {
        echo json_encode(['success' => false, 'error' => 'Parent phone number not found']);
        exit;
    }
    
    // Send SMS via the configured provider (own vs system)
    require_once 'includes/sms_wrapper.php';
    $result = sendSingleSMSWithBalance($db, $_SESSION['user_id'] ?? null, $student['parent_phone'], $message);
    
    if ($result['success']) {
        // Log SMS
        $stmt = $db->prepare("
            INSERT INTO sms_logs (recipient_type, recipient_id, phone_number, message, status, message_id, sent_at)
            VALUES ('parent', ?, ?, ?, 'sent', ?, NOW())
        ");
        $stmt->execute([
            $student_id,
            $student['parent_phone'],
            $message,
            $result['message_id'] ?? null
        ]);
        
        echo json_encode([
            'success' => true,
            'message' => 'SMS sent successfully',
            'message_id' => $result['message_id'] ?? null
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'error' => $result['error'] ?? 'Failed to send SMS'
        ]);
    }
    
} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
