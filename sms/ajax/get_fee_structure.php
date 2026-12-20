<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../includes/functions.php';

requireLogin();
requireRole('super_admin');

header('Content-Type: application/json');

try {
    $db = (new Database())->connect();

    $structure_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
    if ($structure_id <= 0) {
        echo json_encode(['error' => 'Fee structure ID is required']);
        exit;
    }
    
    $stmt = $db->prepare("
        SELECT fs.*, g.grade_name 
        FROM fee_structures fs
        LEFT JOIN cbc_grades g ON fs.grade_id = g.id
        WHERE fs.id = ?
    ");
    $stmt->execute([$structure_id]);
    $structure = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($structure) {
        echo json_encode($structure);
    } else {
        echo json_encode(['error' => 'Fee structure not found']);
    }
    
} catch (Exception $e) {
    echo json_encode(['error' => $e->getMessage()]);
}
?>
