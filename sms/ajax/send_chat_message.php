<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/session.php';

header('Content-Type: application/json');

requireLogin();
requireRole('teacher');

$db = (new Database())->connect();
$student_id = $_POST['student_id'] ?? '';
$message = trim($_POST['message'] ?? '');

if (empty($student_id) || empty($message)) {
    echo json_encode(['success' => false, 'message' => 'Student ID and message required']);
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
    
    // Insert message
    $stmt = $db->prepare("
        INSERT INTO chat_messages (sender_type, sender_id, receiver_type, receiver_id, message, is_read, created_at)
        VALUES ('teacher', ?, 'student', ?, ?, FALSE, NOW())
    ");
    $stmt->execute([$teacher['id'], $student_id, $message]);
    
    echo json_encode([
        'success' => true,
        'message' => 'Message sent successfully'
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
