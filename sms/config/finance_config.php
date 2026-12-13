<?php
/**
 * Finance Access Configuration
 * This file controls access to the finance module
 */

// Finance access settings
define('FINANCE_ACCESS_ENABLED', true);
define('FINANCE_ACCESS_KEY', 'FINANCE2026'); // Default access key
define('FINANCE_SESSION_TIMEOUT', 3600); // 1 hour in seconds

// Finance access roles (users with these roles can access finance without key)
$finance_admin_roles = []; // Empty array means NO ONE bypasses the access control

// Check if user has finance admin privileges
function hasFinanceAdminAccess() {
    global $finance_admin_roles;
    return isset($_SESSION['role']) && in_array($_SESSION['role'], $finance_admin_roles);
}

// Check if finance access is granted
function isFinanceAccessGranted() {
    if (!FINANCE_ACCESS_ENABLED) {
        return true; // If access control is disabled, allow access
    }
    
    // Check if user has admin privileges
    if (hasFinanceAdminAccess()) {
        return true;
    }
    
    // Check if access key was provided and is valid
    if (isset($_SESSION['finance_access_granted']) && 
        isset($_SESSION['finance_access_time']) &&
        (time() - $_SESSION['finance_access_time']) < FINANCE_SESSION_TIMEOUT) {
        return true;
    }
    
    return false;
}

// Grant finance access
function grantFinanceAccess() {
    $_SESSION['finance_access_granted'] = true;
    $_SESSION['finance_access_time'] = time();
}

// Revoke finance access
function revokeFinanceAccess() {
    unset($_SESSION['finance_access_granted']);
    unset($_SESSION['finance_access_time']);
}

// Validate access key
function validateFinanceAccessKey($key) {
    return $key === FINANCE_ACCESS_KEY;
}
?>