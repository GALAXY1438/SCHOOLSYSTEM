<?php
// Diagnostic file to check reports access
require_once 'config/database.php';
require_once 'config/session.php';

echo "<h2>Reports Access Diagnostic</h2>";
echo "<hr>";

echo "<h3>Session Information:</h3>";
echo "Session Started: " . (session_status() === PHP_SESSION_ACTIVE ? "Yes" : "No") . "<br>";
echo "User ID: " . (isset($_SESSION['user_id']) ? $_SESSION['user_id'] : "NOT SET") . "<br>";
echo "User Role: " . (isset($_SESSION['role']) ? $_SESSION['role'] : "NOT SET") . "<br>";
echo "Full Name: " . (isset($_SESSION['full_name']) ? $_SESSION['full_name'] : "NOT SET") . "<br>";

echo "<h3>Access Check:</h3>";
if (!isset($_SESSION['user_id'])) {
    echo "<p style='color: red;'>❌ NOT LOGGED IN - You need to login first</p>";
    echo "<p><a href='index.php'>Go to Login Page</a></p>";
} elseif ($_SESSION['role'] !== 'super_admin') {
    echo "<p style='color: red;'>❌ INSUFFICIENT PERMISSIONS - Your role is '{$_SESSION['role']}' but 'super_admin' is required</p>";
} else {
    echo "<p style='color: green;'>✅ ACCESS GRANTED - You can access reports.php</p>";
    echo "<p><a href='reports.php'>Go to Reports Page</a></p>";
}

echo "<hr>";
echo "<h3>All Session Variables:</h3>";
echo "<pre>";
print_r($_SESSION);
echo "</pre>";
?>
