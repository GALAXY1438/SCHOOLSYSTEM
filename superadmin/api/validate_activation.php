<?php
/**
 * Activation Key Validation API
 * This endpoint is called by schools to validate their activation keys
 */
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');
header('Access-Control-Allow-Headers: Content-Type');

require_once '../config/database.php';

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// Only allow POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

try {
    // Get JSON input
    $input = json_decode(file_get_contents('php://input'), true);
    
    $activation_key = $input['activation_key'] ?? '';
    $db_name = $input['db_name'] ?? '';
    
    if (empty($activation_key) || empty($db_name)) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Activation key and database name are required'
        ]);
        exit;
    }
    
    // Connect to SuperAdmin database
    $db = (new SuperAdminDatabase())->connect();
    
    // Find school by activation key and database name
    $stmt = $db->prepare("
        SELECT id, school_name, activation_key, activation_expiry, is_activated, is_active
        FROM schools 
        WHERE activation_key = ? AND database_name = ?
    ");
    $stmt->execute([$activation_key, $db_name]);
    $school = $stmt->fetch();
    
    if (!$school) {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'message' => 'Invalid activation key or database name'
        ]);
        exit;
    }
    
    // Check if already activated
    if ($school['is_activated']) {
        echo json_encode([
            'success' => true,
            'message' => 'School is already activated',
            'data' => [
                'school_name' => $school['school_name'],
                'is_activated' => true,
                'is_active' => (bool)$school['is_active']
            ]
        ]);
        exit;
    }
    
    // Check if activation key has expired
    if (strtotime($school['activation_expiry']) < time()) {
        http_response_code(403);
        echo json_encode([
            'success' => false,
            'message' => 'Activation key has expired. Please contact support.',
            'data' => [
                'expired_at' => $school['activation_expiry']
            ]
        ]);
        exit;
    }
    
    // Activate the school
    $stmt = $db->prepare("
        UPDATE schools 
        SET is_activated = 1, 
            activated_at = NOW(),
            is_active = 1
        WHERE id = ?
    ");
    $stmt->execute([$school['id']]);
    
    // Log the activation
    try {
        $stmt = $db->prepare("
            INSERT INTO activity_logs (school_id, action, description, ip_address, user_agent)
            VALUES (?, 'school_activated', ?, ?, ?)
        ");
        $stmt->execute([
            $school['id'],
            "School activated with key: {$activation_key}",
            $_SERVER['REMOTE_ADDR'] ?? null,
            $_SERVER['HTTP_USER_AGENT'] ?? null
        ]);
    } catch (Exception $e) {
        // Log error but don't fail the activation
        error_log("Failed to log activation: " . $e->getMessage());
    }
    
    echo json_encode([
        'success' => true,
        'message' => 'School activated successfully!',
        'data' => [
            'school_name' => $school['school_name'],
            'is_activated' => true,
            'is_active' => true,
            'activated_at' => date('Y-m-d H:i:s')
        ]
    ]);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Server error: ' . $e->getMessage()
    ]);
    error_log("Activation API Error: " . $e->getMessage());
}
?>
