<?php
/**
 * Common Functions
 */

/**
 * Check if user is logged in
 */
function isLoggedIn() {
    return isset($_SESSION['user_id']) && isset($_SESSION['role']);
}

/**
 * Redirect to a page
 */
function redirect($page) {
    header("Location: $page");
    exit;
}

/**
 * Require login
 * Also enforces subscription expiry on every protected page.
 */
function requireLogin() {
    if (!isLoggedIn()) {
        redirect('index.php');
    }
    // Block access system-wide when subscription has expired
    require_once __DIR__ . '/subscription_check.php';
}

/**
 * Require specific role
 */
function requireRole($role) {
    if (!isLoggedIn() || $_SESSION['role'] !== $role) {
        redirect('index.php');
    }
}

/**
 * Check if user has a specific permission
 */
function userHasPermission($permission_name) {
    // Super admin has all permissions
    if (isset($_SESSION['role']) && $_SESSION['role'] === 'super_admin') {
        return true;
    }
    
    // Check if user has the permission through their roles
    if (!isset($_SESSION['user_id'])) {
        return false;
    }
    
    try {
        $db = (new Database())->connect();
        $stmt = $db->prepare("
            SELECT COUNT(*) as has_permission
            FROM user_roles ur
            JOIN role_permissions rp ON ur.role_id = rp.role_id
            JOIN permissions p ON rp.permission_id = p.id
            WHERE ur.user_id = ? AND p.permission_name = ?
        ");
        $stmt->execute([$_SESSION['user_id'], $permission_name]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result['has_permission'] > 0;
    } catch (Exception $e) {
        return false;
    }
}

/**
 * Require specific permission (for custom role users)
 */
function requirePermission($permission_name) {
    if (!userHasPermission($permission_name)) {
        redirect('index.php');
    }
}

/**
 * Sanitize input
 */
function sanitize($input) {
    return htmlspecialchars(strip_tags(trim($input)), ENT_QUOTES, 'UTF-8');
}

/**
 * Format date
 */
function formatDate($date, $format = 'Y-m-d') {
    return date($format, strtotime($date));
}

/**
 * Calculate age from date of birth
 */
function calculateAge($dob) {
    $birthDate = new DateTime($dob);
    $today = new DateTime('today');
    return $birthDate->diff($today)->y;
}

/**
 * Generate random password
 */
function generatePassword($length = 8) {
    $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#$%';
    return substr(str_shuffle($chars), 0, $length);
}

/**
 * Calculate CBC grade from percentage using grade_scale table
 */
function calculateGrade($percentage) {
    global $db;
    
    // If no database connection, use fallback
    if (!isset($db)) {
        try {
            require_once __DIR__ . '/../config/database.php';
            $db = (new Database())->connect();
        } catch (Exception $e) {
            // Fallback to default CBC indicator grades
            if ($percentage >= 90) return 'EE1';
            if ($percentage >= 75) return 'EE2';
            if ($percentage >= 58) return 'ME1';
            if ($percentage >= 41) return 'ME2';
            if ($percentage >= 31) return 'AE1';
            if ($percentage >= 21) return 'AE2';
            if ($percentage >= 11) return 'BE1';
            return 'BE2';
        }
    }
    
    try {
        // Fetch grade scale from database
        $stmt = $db->query("SELECT * FROM grade_scale ORDER BY min_percentage DESC");
        $grade_scale = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Find the appropriate grade based on percentage
        foreach ($grade_scale as $scale) {
            if ($percentage >= $scale['min_percentage'] && $percentage <= $scale['max_percentage']) {
                return $scale['grade_code'];
            }
        }
        
        // Fallback to lowest grade if no match
        return !empty($grade_scale) ? end($grade_scale)['grade_code'] : 'BE2';
        
    } catch (Exception $e) {
        // Fallback to default CBC indicator grades
        if ($percentage >= 90) return 'EE1';
        if ($percentage >= 75) return 'EE2';
        if ($percentage >= 58) return 'ME1';
        if ($percentage >= 41) return 'ME2';
        if ($percentage >= 31) return 'AE1';
        if ($percentage >= 21) return 'AE2';
        if ($percentage >= 11) return 'BE1';
        return 'BE2';
    }
}

/**
 * Get current academic year
 */
function getCurrentAcademicYear() {
    return Env::get('ACADEMIC_YEAR', date('Y'));
}

/**
 * Get current term
 */
function getCurrentTerm() {
    return Env::get('CURRENT_TERM', 1);
}

/**
 * Format currency
 */
function formatCurrency($amount) {
    return 'KSH ' . number_format($amount, 2);
}

/**
 * Show alert message
 */
function showAlert($message, $type = 'success') {
    $_SESSION['alert_message'] = $message;
    $_SESSION['alert_type'] = $type;
}

/**
 * Get and clear alert
 */
function getAlert() {
    if (isset($_SESSION['alert_message'])) {
        $message = $_SESSION['alert_message'];
        $type = $_SESSION['alert_type'] ?? 'success';
        unset($_SESSION['alert_message']);
        unset($_SESSION['alert_type']);
        return ['message' => $message, 'type' => $type];
    }
    return null;
}
