<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

// Check if user is logged in and is super admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'super_admin') {
    http_response_code(403);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Access denied']);
    exit;
}

$db = (new Database())->connect();

$role_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if (!$role_id) {
    http_response_code(400);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Invalid role ID']);
    exit;
}

// Fetch role data
$stmt = $db->prepare("SELECT * FROM roles WHERE id = ?");
$stmt->execute([$role_id]);
$role = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$role) {
    http_response_code(404);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Role not found']);
    exit;
}

// Fetch role permissions
$stmt = $db->prepare("SELECT permission_id FROM role_permissions WHERE role_id = ?");
$stmt->execute([$role_id]);
$permissions = $stmt->fetchAll(PDO::FETCH_COLUMN);

$role['permissions'] = $permissions;

header('Content-Type: application/json');
echo json_encode($role);
exit;
