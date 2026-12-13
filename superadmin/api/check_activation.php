<?php
/**
 * Check Activation Status API
 * This endpoint is called by schools to check if they are activated
 */
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET');
header('Access-Control-Allow-Headers: Content-Type');

require_once '../config/database.php';

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

try {
    // Get input (support both GET and POST)
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true);
        $db_name = $input['db_name'] ?? '';
    } else {
        $db_name = $_GET['db_name'] ?? '';
    }
    
    if (empty($db_name)) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Database name is required'
        ]);
        exit;
    }
    
    // Connect to SuperAdmin database
    $db = (new SuperAdminDatabase())->connect();
    
    // Find school by database name
    $stmt = $db->prepare("
        SELECT id, school_name, is_activated, is_active, activation_expiry, activated_at
        FROM schools 
        WHERE database_name = ?
    ");
    $stmt->execute([$db_name]);
    $school = $stmt->fetch();
    
    if (!$school) {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'message' => 'School not found in system'
        ]);
        exit;
    }
    
    // Return activation status
    echo json_encode([
        'success' => true,
        'data' => [
            'school_name' => $school['school_name'],
            'is_activated' => (bool)$school['is_activated'],
            'is_active' => (bool)$school['is_active'],
            'activation_expiry' => $school['activation_expiry'],
            'activated_at' => $school['activated_at'],
            'requires_activation' => !$school['is_activated']
        ]
    ]);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Server error: ' . $e->getMessage()
    ]);
    error_log("Check Activation API Error: " . $e->getMessage());
}
?>
