<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

header('Content-Type: application/json');

$db = (new Database())->connect();
$fee_id = $_GET['id'] ?? '';

if (empty($fee_id)) {
    echo json_encode(['error' => 'Fee structure ID is required']);
    exit;
}

$stmt = $db->prepare("
    SELECT fs.*, g.grade_name 
    FROM fee_structures fs
    JOIN cbc_grades g ON fs.grade_id = g.id
    WHERE fs.id = ?
");
$stmt->execute([$fee_id]);
$fee = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$fee) {
    echo json_encode(['error' => 'Fee structure not found']);
    exit;
}

echo json_encode($fee);
