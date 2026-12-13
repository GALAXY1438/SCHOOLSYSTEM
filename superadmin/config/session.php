<?php
/**
 * Super Admin Session Management
 */

// Configure session settings only if session is not active
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', 1);
    ini_set('session.use_only_cookies', 1);
    ini_set('session.cookie_lifetime', 0);
    session_start();
}

function requireSuperAdminLogin() {
    if (!isset($_SESSION['superadmin_id'])) {
        header('Location: login.php');
        exit;
    }
}

function isSuperAdminLoggedIn() {
    return isset($_SESSION['superadmin_id']);
}

function getSuperAdminId() {
    return $_SESSION['superadmin_id'] ?? null;
}

function getSuperAdminUsername() {
    return $_SESSION['superadmin_username'] ?? null;
}

function getSuperAdminName() {
    return $_SESSION['superadmin_name'] ?? null;
}

function logSuperAdminActivity($db, $action, $description = '', $school_id = null) {
    try {
        $stmt = $db->prepare("
            INSERT INTO activity_logs (school_id, admin_id, action, description, ip_address, user_agent)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $school_id,
            getSuperAdminId(),
            $action,
            $description,
            $_SERVER['REMOTE_ADDR'] ?? null,
            $_SERVER['HTTP_USER_AGENT'] ?? null
        ]);
    } catch (Exception $e) {
        error_log("Failed to log activity: " . $e->getMessage());
    }
}
