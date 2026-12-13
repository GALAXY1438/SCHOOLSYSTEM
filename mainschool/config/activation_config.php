<?php
/**
 * Activation System Configuration
 * This file contains settings for connecting to the SuperAdmin API
 */

// SuperAdmin API Configuration
define('SUPERADMIN_API_URL', 'http://localhost/schoolmanagementsystem/superadmin/api');
define('SUPERADMIN_CHECK_ACTIVATION_URL', SUPERADMIN_API_URL . '/check_activation.php');
define('SUPERADMIN_VALIDATE_ACTIVATION_URL', SUPERADMIN_API_URL . '/validate_activation.php');

// School Database Name - CHANGE THIS FOR EACH SCHOOL
// When you copy mainschool to create a new school, update this to the new database name
define('SCHOOL_DB_NAME', 'mainschool'); // Default for mainschool template

/**
 * Check if school is activated
 * @return array Activation status
 */
function checkSchoolActivation() {
    $url = SUPERADMIN_CHECK_ACTIVATION_URL . '?db_name=' . urlencode(SCHOOL_DB_NAME);
    
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($http_code === 200 && $response) {
        $data = json_decode($response, true);
        if ($data && $data['success']) {
            return $data['data'];
        }
    }
    
    // If API call fails, assume not activated (fail-safe)
    return [
        'is_activated' => false,
        'is_active' => false,
        'requires_activation' => true,
        'error' => 'Unable to verify activation status'
    ];
}

/**
 * Validate activation key
 * @param string $activation_key The activation key to validate
 * @return array Validation result
 */
function validateActivationKey($activation_key) {
    $url = SUPERADMIN_VALIDATE_ACTIVATION_URL;
    
    $data = json_encode([
        'activation_key' => $activation_key,
        'db_name' => SCHOOL_DB_NAME
    ]);
    
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json',
        'Content-Length: ' . strlen($data)
    ]);
    
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($response) {
        $result = json_decode($response, true);
        if ($result) {
            return $result;
        }
    }
    
    return [
        'success' => false,
        'message' => 'Unable to connect to activation server'
    ];
}

/**
 * Store activation status in session
 * @param array $status Activation status data
 */
function storeActivationStatus($status) {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $_SESSION['activation_status'] = $status;
    $_SESSION['activation_checked_at'] = time();
}

/**
 * Get cached activation status from session
 * @param int $cache_duration Cache duration in seconds (default: 300 = 5 minutes)
 * @return array|null Cached status or null if expired
 */
function getCachedActivationStatus($cache_duration = 300) {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    
    if (isset($_SESSION['activation_status']) && isset($_SESSION['activation_checked_at'])) {
        $age = time() - $_SESSION['activation_checked_at'];
        if ($age < $cache_duration) {
            return $_SESSION['activation_status'];
        }
    }
    
    return null;
}

/**
 * Check if school requires activation (with caching)
 * @return bool True if activation is required
 */
function requiresActivation() {
    // Check cache first
    $cached = getCachedActivationStatus();
    if ($cached !== null) {
        return $cached['requires_activation'] ?? true;
    }
    
    // Check with API
    $status = checkSchoolActivation();
    storeActivationStatus($status);
    
    return $status['requires_activation'] ?? true;
}
?>
