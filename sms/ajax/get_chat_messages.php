<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/session.php';

header('Content-Type: application/json');

requireLogin();
requireRole('teacher');

$db = (new Database())->connect();
$student_id = $_GET['student_id'] ?? '';

if (empty($student_id)) {
    echo json_encode(['success' => false, 'message' => 'Student ID required']);
    exit;
}

try {
    // Get student info
    $stmt = $db->prepare("SELECT id, first_name, last_name FROM students WHERE id = ?");
    $stmt->execute([$student_id]);
    $student = $stmt->fetch();
    
    if (!$student) {
        echo json_encode(['success' => false, 'message' => 'Student not found']);
        exit;
    }
    
    // Get teacher info
    $stmt = $db->prepare("SELECT id FROM teachers WHERE user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $teacher = $stmt->fetch();
    
    if (!$teacher) {
        echo json_encode(['success' => false, 'message' => 'Teacher not found']);
        exit;
    }
    
    // Get messages between teacher and student
    $stmt = $db->prepare("
        SELECT 
            cm.*,
            CASE 
                WHEN cm.sender_type = 'teacher' AND cm.sender_id = ? THEN 'You'
                ELSE CONCAT(s.first_name, ' ', s.last_name)
            END as sender_name
        FROM chat_messages cm
        LEFT JOIN students s ON s.id = cm.sender_id AND cm.sender_type = 'student'
        WHERE (cm.sender_type = 'teacher' AND cm.sender_id = ? AND cm.receiver_type = 'student' AND cm.receiver_id = ?)
           OR (cm.sender_type = 'student' AND cm.sender_id = ? AND cm.receiver_type = 'teacher' AND cm.receiver_id = ?)
        ORDER BY cm.created_at ASC
    ");
    $stmt->execute([
        $teacher['id'],
        $teacher['id'], 
        $student_id,
        $student_id,
        $teacher['id']
    ]);
    $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Mark messages as read
    $stmt = $db->prepare("
        UPDATE chat_messages 
        SET is_read = TRUE 
        WHERE sender_type = 'student' 
        AND sender_id = ? 
        AND receiver_type = 'teacher' 
        AND receiver_id = ? 
        AND is_read = FALSE
    ");
    $stmt->execute([$student_id, $teacher['id']]);
    
    echo json_encode([
        'success' => true,
        'messages' => $messages
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
