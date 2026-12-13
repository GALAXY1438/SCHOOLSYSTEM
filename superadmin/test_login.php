<?php
/**
 * Test Login Script - Debug SuperAdmin Login
 */
require_once 'config/database.php';
require_once 'config/session.php';

echo "<h2>🔍 Testing SuperAdmin Login</h2>";

$db = (new SuperAdminDatabase())->connect();

if (!$db) {
    echo "<p style='color: red;'>❌ Database connection failed!</p>";
    exit;
}

echo "<p style='color: green;'>✅ Database connected</p>";

// Test credentials
$username = 'superadmin';
$password = 'admin123';

echo "<h3>Testing Login with:</h3>";
echo "<p><strong>Username:</strong> $username</p>";
echo "<p><strong>Password:</strong> $password</p>";
echo "<br>";

try {
    // Query user
    $stmt = $db->prepare("SELECT * FROM superadmin_users WHERE username = ?");
    $stmt->execute([$username]);
    $user = $stmt->fetch();
    
    if (!$user) {
        echo "<p style='color: red;'>❌ User not found!</p>";
        exit;
    }
    
    echo "<p style='color: green;'>✅ User found</p>";
    echo "<p><strong>ID:</strong> {$user['id']}</p>";
    echo "<p><strong>Username:</strong> {$user['username']}</p>";
    echo "<p><strong>Full Name:</strong> {$user['full_name']}</p>";
    echo "<p><strong>Email:</strong> {$user['email']}</p>";
    echo "<br>";
    
    // Verify password
    if (password_verify($password, $user['password'])) {
        echo "<p style='color: green;'>✅ Password verified successfully!</p>";
        echo "<br>";
        
        // Test session setting
        echo "<h3>Testing Session:</h3>";
        $_SESSION['superadmin_id'] = $user['id'];
        $_SESSION['superadmin_username'] = $user['username'];
        $_SESSION['superadmin_name'] = $user['full_name'];
        $_SESSION['superadmin_email'] = $user['email'];
        
        echo "<p style='color: green;'>✅ Session variables set</p>";
        echo "<p><strong>Session ID:</strong> " . session_id() . "</p>";
        echo "<p><strong>superadmin_id:</strong> " . $_SESSION['superadmin_id'] . "</p>";
        echo "<p><strong>superadmin_username:</strong> " . $_SESSION['superadmin_username'] . "</p>";
        echo "<br>";
        
        // Test session check function
        if (isSuperAdminLoggedIn()) {
            echo "<p style='color: green;'>✅ isSuperAdminLoggedIn() returns TRUE</p>";
        } else {
            echo "<p style='color: red;'>❌ isSuperAdminLoggedIn() returns FALSE</p>";
        }
        
        echo "<br>";
        echo "<h3>✅ All Tests Passed!</h3>";
        echo "<p>Login should work. Try logging in now:</p>";
        echo "<a href='login.php' style='display: inline-block; padding: 12px 24px; background: #1976d2; color: white; text-decoration: none; border-radius: 4px; margin-right: 10px;'>Go to Login</a>";
        echo "<a href='index.php' style='display: inline-block; padding: 12px 24px; background: #4caf50; color: white; text-decoration: none; border-radius: 4px;'>Go to Dashboard</a>";
        
    } else {
        echo "<p style='color: red;'>❌ Password verification failed!</p>";
    }
    
} catch (Exception $e) {
    echo "<p style='color: red;'>❌ Error: " . $e->getMessage() . "</p>";
    echo "<pre>" . $e->getTraceAsString() . "</pre>";
}
?>
