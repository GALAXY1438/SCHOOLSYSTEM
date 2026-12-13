<?php
require_once 'config/database.php';
require_once 'config/session.php';

// Check if user is logged in as super admin
requireSuperAdminLogin();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

// Get JSON input
$input = json_decode(file_get_contents('php://input'), true);

if (!$input) {
    echo json_encode(['success' => false, 'message' => 'Invalid JSON input']);
    exit;
}

$api_url = $input['api_url'] ?? '';
$auth_token = $input['auth_token'] ?? '';
$channel_id = $input['channel_id'] ?? '';

// Validation
if (empty($api_url) || empty($auth_token) || empty($channel_id)) {
    echo json_encode(['success' => false, 'message' => 'All fields are required']);
    exit;
}

try {
    // Test PayHero API connection
    $test_data = [
        'amount' => 1,
        'phone_number' => '254700000000', // Test phone number
        'channel_id' => $channel_id,
        'provider' => 'mpesa',
        'external_reference' => 'TEST-' . time(),
        'callback_url' => 'https://example.com/test'
    ];
    
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL => $api_url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($test_data),
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Authorization: ' . $auth_token
        ],
        CURLOPT_TIMEOUT => 10,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_FOLLOWLOCATION => true
    ]);
    
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_error = curl_error($ch);
    curl_close($ch);
    
    if ($curl_error) {
        echo json_encode([
            'success' => false, 
            'message' => 'Network error: ' . $curl_error
        ]);
        exit;
    }
    
    if ($http_code === 0) {
        echo json_encode([
            'success' => false, 
            'message' => 'Unable to connect to PayHero API. Please check the API URL.'
        ]);
        exit;
    }
    
    // Parse response
    $response_data = json_decode($response, true);
    
    if ($http_code >= 200 && $http_code < 300) {
        // Success response
        echo json_encode([
            'success' => true, 
            'message' => 'PayHero API connection successful',
            'http_code' => $http_code,
            'response' => $response_data
        ]);
    } elseif ($http_code === 401) {
        echo json_encode([
            'success' => false, 
            'message' => 'Authentication failed. Please check your authorization token.'
        ]);
    } elseif ($http_code === 400) {
        // Bad request - but API is responding
        echo json_encode([
            'success' => true, 
            'message' => 'PayHero API is responding (test request was invalid as expected)',
            'http_code' => $http_code
        ]);
    } elseif ($http_code === 404) {
        echo json_encode([
            'success' => false, 
            'message' => 'API endpoint not found. Please check the API URL.'
        ]);
    } elseif ($http_code >= 500) {
        echo json_encode([
            'success' => false, 
            'message' => 'PayHero server error (HTTP ' . $http_code . '). Please try again later.'
        ]);
    } else {
        echo json_encode([
            'success' => false, 
            'message' => 'Unexpected response (HTTP ' . $http_code . '). Please check your settings.',
            'response' => $response_data
        ]);
    }
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false, 
        'message' => 'Error testing connection: ' . $e->getMessage()
    ]);
}
?>