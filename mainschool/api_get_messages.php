<?php
require_once 'config/database.php';
require_once 'config/session.php';

header('Content-Type: application/json');

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => 'Not authenticated']);
    exit;
}

$db = (new Database())->connect();
$type = $_GET['type'] ?? '';

try {
    if ($type === 'parent') {
        // Parent checking for messages with a teacher
        $teacher_id = (int)($_GET['teacher_id'] ?? 0);
        
        // Get parent ID
        $stmt = $db->prepare("SELECT id FROM parents WHERE user_id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $parent = $stmt->fetch();
        
        if (!$parent || !$teacher_id) {
            echo json_encode(['success' => false, 'error' => 'Invalid request']);
            exit;
        }
        
        // Get messages
        $stmt = $db->prepare("
            SELECT m.*, 
                   CASE WHEN m.sender_type = 'parent' THEN pu.full_name ELSE tu.full_name END as sender_name
            FROM parent_teacher_messages m
            LEFT JOIN parents p ON m.parent_id = p.id
            LEFT JOIN users pu ON p.user_id = pu.id
            LEFT JOIN teachers t ON m.teacher_id = t.id
            LEFT JOIN users tu ON t.user_id = tu.id
            WHERE m.parent_id = ? AND m.teacher_id = ?
            ORDER BY m.created_at ASC
        ");
        $stmt->execute([$parent['id'], $teacher_id]);
        $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode(['success' => true, 'messages' => $messages]);
        
    } elseif ($type === 'teacher') {
        // Teacher checking for messages with a parent
        $parent_id = (int)($_GET['parent_id'] ?? 0);
        
        // Get teacher ID
        $stmt = $db->prepare("SELECT id FROM teachers WHERE user_id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $teacher = $stmt->fetch();
        
        if (!$teacher || !$parent_id) {
            echo json_encode(['success' => false, 'error' => 'Invalid request']);
            exit;
        }
        
        // Get messages
        $stmt = $db->prepare("
            SELECT m.*, 
                   CASE WHEN m.sender_type = 'parent' THEN pu.full_name ELSE tu.full_name END as sender_name
            FROM parent_teacher_messages m
            LEFT JOIN parents p ON m.parent_id = p.id
            LEFT JOIN users pu ON p.user_id = pu.id
            LEFT JOIN teachers t ON m.teacher_id = t.id
            LEFT JOIN users tu ON t.user_id = tu.id
            WHERE m.parent_id = ? AND m.teacher_id = ?
            ORDER BY m.created_at ASC
        ");
        $stmt->execute([$parent_id, $teacher['id']]);
        $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Mark messages as read
        $stmt = $db->prepare("
            UPDATE parent_teacher_messages 
            SET is_read = TRUE 
            WHERE parent_id = ? AND teacher_id = ? AND sender_type = 'parent' AND is_read = FALSE
        ");
        $stmt->execute([$parent_id, $teacher['id']]);
        
        echo json_encode(['success' => true, 'messages' => $messages]);
        
    } else {
        echo json_encode(['success' => false, 'error' => 'Invalid type']);
    }
    
} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
