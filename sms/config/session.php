<?php
/**
 * Session Configuration
 */

require_once __DIR__ . '/theme_inject.php';

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    // Load environment variables
    require_once __DIR__ . '/env.php';
    
    // Configure session settings
    ini_set('session.cookie_httponly', 1);
    ini_set('session.use_only_cookies', 1);
    ini_set('session.cookie_secure', isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on');
    ini_set('session.cookie_samesite', 'Strict');
    
    // Set session lifetime from environment
    $session_lifetime = Env::get('SESSION_LIFETIME', 3600);
    ini_set('session.gc_maxlifetime', $session_lifetime);
    ini_set('session.cookie_lifetime', $session_lifetime);
    
    // Start the session
    session_start();
    
    // Regenerate session ID periodically for security
    if (!isset($_SESSION['last_regeneration'])) {
        $_SESSION['last_regeneration'] = time();
    } elseif (time() - $_SESSION['last_regeneration'] > 300) { // 5 minutes
        session_regenerate_id(true);
        $_SESSION['last_regeneration'] = time();
    }
}

// Session helper functions can be added here if needed
?>