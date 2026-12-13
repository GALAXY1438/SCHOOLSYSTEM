<?php
require_once '../config/database.php';
require_once '../config/session.php';
require_once '../includes/functions.php';

requireLogin();
requireRole('super_admin');

header('Content-Type: application/json');

try {
    $db = (new Database())->connect();
    
    $structure_id = (int)$_GET['id'];
    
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
