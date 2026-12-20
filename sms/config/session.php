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

    // Store sessions in a dedicated directory instead of the shared system
    // temp folder. Sharing temp with other applications can leave truncated
    // session files, which triggers the "Failed to decode session object.
    // Session has been destroyed" warning on session_start().
    $session_path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sms_sessions';
    if (!is_dir($session_path)) {
        @mkdir($session_path, 0700, true);
    }
    if (is_dir($session_path) && is_writable($session_path)) {
        ini_set('session.save_path', $session_path);
    }

    // Reject unknown/invalid session IDs (e.g. a stale cookie) so PHP issues a
    // fresh ID instead of attempting to decode a missing/corrupt session file.
    ini_set('session.use_strict_mode', 1);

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