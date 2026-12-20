<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/session.php';

header('Content-Type: application/json');

requireLogin();

$db = (new Database())->connect();

$search = isset($_GET['q']) ? trim($_GET['q']) : '';

if (strlen($search) < 2) {
    echo json_encode(['students' => []]);
    exit;
}

try {
    $stmt = $db->prepare("
        SELECT 
            s.id,
            s.admission_number,
            CONCAT(s.first_name, ' ', s.last_name) as name,
            c.class_name
        FROM students s
        LEFT JOIN classes c ON s.class_id = c.id
        WHERE s.status = 'active'
        AND (
            s.admission_number LIKE ? 
            OR s.first_name LIKE ? 
            OR s.last_name LIKE ?
            OR CONCAT(s.first_name, ' ', s.last_name) LIKE ?
        )
        ORDER BY s.first_name, s.last_name
        LIMIT 10
    ");
    
    $searchTerm = "%$search%";
    $stmt->execute([$searchTerm, $searchTerm, $searchTerm, $searchTerm]);
    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode(['students' => $students]);
    
} catch (Exception $e) {
    echo json_encode(['error' => $e->getMessage(), 'students' => []]);
}
?>
