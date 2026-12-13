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

    // Enforce role-based page access for staff (custom-role) users.
    // This is the single guard that stops URL/menu bypass.
    require_once __DIR__ . '/staff_access.php';
    if (!staffCanAccessCurrentPage()) {
        denyStaffAccess();
    }
}

/**
 * Require specific role
 */
function requireRole($role) {
    if (isLoggedIn() && $_SESSION['role'] === $role) {
        return;
    }
    // Staff (custom-role) users may open super-admin pages for which they hold
    // the mapped permission; the central page->permission map decides.
    if ($role === 'super_admin' && isLoggedIn() && ($_SESSION['role'] ?? '') === 'custom') {
        require_once __DIR__ . '/staff_access.php';
        if (staffCanAccessCurrentPage()) {
            return;
        }
    }
    redirect('index.php');
}

/**
 * Home/dashboard page for the current session (used for routing + menu link).
 */
function sms_home_for_session() {
    $role = $_SESSION['role'] ?? '';
    if ($role === 'super_admin') {
        return 'super_admin_dashboard.php';
    }
    if ($role === 'teacher') {
        return 'teacher_dashboard.php';
    }
    if ($role === 'parent') {
        return 'parent_dashboard.php';
    }
    if ($role === 'custom') {
        $portal = $_SESSION['portal'] ?? 'staff';
        if (in_array($portal, ['finance', 'hr', 'security'], true)) {
            return $portal . '_dashboard.php';
        }
        return 'custom_dashboard.php';
    }
    return 'index.php';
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

    // Cache the user's granted permission keys/names for this request.
    static $granted = null;
    if ($granted === null) {
        $granted = [];
        try {
            $db = (new Database())->connect();
            $stmt = $db->prepare("
                SELECT DISTINCT p.permission_name, p.permission_key
                FROM user_roles ur
                JOIN role_permissions rp ON ur.role_id = rp.role_id
                JOIN permissions p ON rp.permission_id = p.id
                WHERE ur.user_id = ?
            ");
            $stmt->execute([$_SESSION['user_id']]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $granted[strtolower((string)$row['permission_name'])] = true;
                $granted[strtolower((string)$row['permission_key'])] = true;
            }
        } catch (Throwable $e) {
            $granted = [];
        }
    }

    return isset($granted[strtolower((string)$permission_name)]);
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
 * Get the school settings row (id = 1), cached once per request.
 *
 * Header, footer and helper functions all need settings; loading the row a
 * single time avoids repeated identical queries on every page load.
 */
function getSchoolSettings() {
    static $settings = null;
    if ($settings !== null) {
        return $settings;
    }
    $settings = [];
    try {
        $conn = (new Database())->connect();
        $row = $conn->query("SELECT * FROM school_settings WHERE id = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        if (!empty($row)) {
            $settings = $row;
        }
    } catch (Throwable $e) {
        // leave empty — callers fall back to defaults
    }
    return $settings;
}

/**
 * Get current academic year
 */
function getCurrentAcademicYear() {
    static $year = null;
    if ($year !== null) {
        return $year;
    }
    $year = Env::get('ACADEMIC_YEAR', date('Y'));
    $settings = getSchoolSettings();
    if (!empty($settings['academic_year'])) {
        $year = $settings['academic_year'];
    }
    return $year;
}

/**
 * Get current term number (1–3) from Settings → Academic information
 */
function getCurrentTerm() {
    static $term = null;
    if ($term !== null) {
        return $term;
    }
    $term = (int)Env::get('CURRENT_TERM', 1);
    $settings = getSchoolSettings();
    if (!empty($settings['current_term']) && preg_match('/(\d+)/', $settings['current_term'], $m)) {
        $term = (int)$m[1];
    }
    return $term;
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
