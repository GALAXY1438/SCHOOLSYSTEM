<?php
/**
 * Subscription Expiry Check
 * Included by requireLogin() in functions.php — runs on every protected page.
 * Redirects to the subscription expired page if the subscription has expired.
 */

// Pages that must be accessible even when subscription is expired
// (payment flow, login/logout, API callbacks, etc.)
$exempt_pages = [
    'index.php',
    'admin_login.php',
    'super_admin_login.php',
    'parent_login.php',
    'teacher_login.php',
    'logout.php',
    'activate_school.php',
    'subscription_payment.php',
    'manual_subscription_payment.php',
    'manual_complete_payment.php',
    'check_payment_status.php',
    'subscription_callback.php',
    'payment_callback.php',
    'sms_recharge_callback.php',
    'sms_recharge_payment.php',
    'subscription_expired.php',
    // API endpoints
    'api_get_messages.php',
    'api_get_unread_counts.php',
    'api_timetable.php',
];

$current_page = basename($_SERVER['PHP_SELF']);

// Skip check for exempt pages
if (in_array($current_page, $exempt_pages)) {
    return;
}

// Only enforce for logged-in users
if (!isset($_SESSION['user_id'])) {
    return;
}

// Use a session cache to avoid a DB hit on every single page load
// Cache is valid for 5 minutes
if (
    isset($_SESSION['_sub_checked_at']) &&
    (time() - $_SESSION['_sub_checked_at']) < 300 &&
    isset($_SESSION['_sub_is_expired'])
) {
    $sub_is_expired    = $_SESSION['_sub_is_expired'];
    $sub_expiry_date   = $_SESSION['_sub_expiry_date'] ?? null;
    $sub_days_overdue  = $_SESSION['_sub_days_overdue'] ?? 0;
} else {
    // Fresh DB check
    $sub_is_expired   = false;
    $sub_expiry_date  = null;
    $sub_days_overdue = 0;

    try {
        // Database class is already loaded by the page that called requireLogin()
        $sub_db   = (new Database())->connect();
        $sub_stmt = $sub_db->query("SELECT subscription_expiry, subscription_active FROM school_settings WHERE id = 1 LIMIT 1");
        $sub_row  = $sub_stmt->fetch(PDO::FETCH_ASSOC);

        if ($sub_row && !empty($sub_row['subscription_expiry'])) {
            $sub_expiry_date = $sub_row['subscription_expiry'];
            $expiry_dt = new DateTime($sub_expiry_date);
            $today_dt  = new DateTime();

            if ($today_dt > $expiry_dt) {
                $sub_is_expired   = true;
                $sub_days_overdue = (int)$today_dt->diff($expiry_dt)->days;
            }
        }
    } catch (Exception $e) {
        // On DB error, fail open — don't block the user
        $sub_is_expired = false;
    }

    // Cache result in session
    $_SESSION['_sub_checked_at']  = time();
    $_SESSION['_sub_is_expired']  = $sub_is_expired;
    $_SESSION['_sub_expiry_date'] = $sub_expiry_date;
    $_SESSION['_sub_days_overdue'] = $sub_days_overdue;
}

// If expired, stop execution and show the expiry page
if ($sub_is_expired) {
    // Store details for the expired page to display
    $_SESSION['_sub_expiry_date']  = $sub_expiry_date;
    $_SESSION['_sub_days_overdue'] = $sub_days_overdue;

    // For AJAX / JSON requests return a JSON error instead of a redirect
    $is_ajax = (
        !empty($_SERVER['HTTP_X_REQUESTED_WITH']) &&
        strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest'
    ) || (
        isset($_SERVER['HTTP_ACCEPT']) &&
        strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false
    );

    if ($is_ajax) {
        header('Content-Type: application/json');
        http_response_code(403);
        echo json_encode([
            'success'  => false,
            'error'    => 'subscription_expired',
            'message'  => 'Your subscription has expired. Please renew to continue.',
            'redirect' => 'subscription_expired.php',
        ]);
        exit;
    }

    // Regular page request — redirect to the expired page
    header('Location: subscription_expired');
    exit;
}
