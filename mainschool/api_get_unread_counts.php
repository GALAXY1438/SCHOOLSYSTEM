<?php
require_once 'config/database.php';
require_once 'config/session.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => 'Not authenticated']);
    exit;
}

$db = (new Database())->connect();
$type = $_GET['type'] ?? '';

try {
    if ($type === 'teacher') {
        // Get teacher ID
        $stmt = $db->prepare("SELECT id FROM teachers WHERE user_id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $teacher = $stmt->fetch();
        
        if (!$teacher) {
            echo json_encode(['success' => false, 'error' => 'Teacher not found']);
            exit;
        }
        
        // Get unread counts for each parent
        $stmt = $db->prepare("
            SELECT parent_id, COUNT(*) as unread_count
            FROM parent_teacher_messages
            WHERE teacher_id = ? AND sender_type = 'parent' AND is_read = FALSE
            GROUP BY parent_id
        ");
        $stmt->execute([$teacher['id']]);
        $unread_counts = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode([
            'success' => true,
            'unread_counts' => $unread_counts
        ]);
    } else {
        echo json_encode(['success' => false, 'error' => 'Invalid type']);
    }
} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
