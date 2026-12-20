<?php
require_once 'config/session.php';
require_once 'config/database.php';
require_once 'includes/activity_log.php';

// Record the sign-out before the session (and its user) is cleared.
if (!empty($_SESSION['user_id'])) {
    try {
        $db = (new Database())->connect();
        if ($db instanceof PDO) {
            activity_log($db, 'auth.logout', 'Signed out');
        }
    } catch (Throwable $e) {
        // Never block logout on a logging failure.
    }
}

// Destroy all session data
session_unset();
session_destroy();

// Clear session cookie
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// Redirect to main page
header("Location: index");
exit;
?>