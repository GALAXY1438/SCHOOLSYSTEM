<?php
/**
 * Debug Login - Shows detailed login process
 */
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<h2>🔍 Debug Login Process</h2>";
echo "<hr>";

// Step 1: Start session
echo "<h3>Step 1: Session</h3>";
if (session_status() === PHP_SESSION_NONE) {
    session_start();
    echo "✅ Session started<br>";
} else {
    echo "✅ Session already active<br>";
}
echo "Session ID: " . session_id() . "<br>";
echo "Session Status: " . session_status() . "<br>";
echo "<hr>";

// Step 2: Load config
echo "<h3>Step 2: Load Configuration</h3>";
require_once 'config/database.php';
require_once 'config/session.php';
echo "✅ Config files loaded<br>";
echo "<hr>";

// Step 3: Connect to database
echo "<h3>Step 3: Database Connection</h3>";
try {
    $db = (new SuperAdminDatabase())->connect();
    echo "✅ Database connected<br>";
} catch (Exception $e) {
    echo "❌ Database error: " . $e->getMessage() . "<br>";
    exit;
}
echo "<hr>";

// Step 4: Process login
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    echo "<h3>Step 4: Processing Login</h3>";
    
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    
    echo "Username: $username<br>";
    echo "Password: " . str_repeat('*', strlen($password)) . "<br>";
    echo "<br>";
    
    if (empty($username) || empty($password)) {
        echo "❌ Username or password is empty<br>";
    } else {
        try {
            echo "Querying database...<br>";
            $stmt = $db->prepare("SELECT * FROM superadmin_users WHERE username = ?");
            $stmt->execute([$username]);
            $user = $stmt->fetch();
            
            if (!$user) {
                echo "❌ User not found<br>";
            } else {
                echo "✅ User found: {$user['username']}<br>";
                echo "Verifying password...<br>";
                
                if (password_verify($password, $user['password'])) {
                    echo "✅ Password verified<br>";
                    echo "<br>";
                    
                    echo "Setting session variables...<br>";
                    $_SESSION['superadmin_id'] = $user['id'];
                    $_SESSION['superadmin_username'] = $user['username'];
                    $_SESSION['superadmin_name'] = $user['full_name'];
                    $_SESSION['superadmin_email'] = $user['email'];
                    
                    echo "✅ Session variables set:<br>";
                    echo "- superadmin_id: {$_SESSION['superadmin_id']}<br>";
                    echo "- superadmin_username: {$_SESSION['superadmin_username']}<br>";
                    echo "- superadmin_name: {$_SESSION['superadmin_name']}<br>";
                    echo "- superadmin_email: {$_SESSION['superadmin_email']}<br>";
                    echo "<br>";
                    
                    echo "Updating last login...<br>";
                    $stmt = $db->prepare("UPDATE superadmin_users SET last_login = NOW() WHERE id = ?");
                    $stmt->execute([$user['id']]);
                    echo "✅ Last login updated<br>";
                    echo "<br>";
                    
                    echo "Checking if logged in...<br>";
                    if (isSuperAdminLoggedIn()) {
                        echo "✅ isSuperAdminLoggedIn() = TRUE<br>";
                    } else {
                        echo "❌ isSuperAdminLoggedIn() = FALSE<br>";
                    }
                    echo "<br>";
                    
                    echo "<h3>✅ Login Successful!</h3>";
                    echo "<p><a href='index.php' style='display: inline-block; padding: 12px 24px; background: #1976d2; color: white; text-decoration: none; border-radius: 4px;'>Go to Dashboard</a></p>";
                    echo "<hr>";
                    
                } else {
                    echo "❌ Password verification failed<br>";
                }
            }
        } catch (Exception $e) {
            echo "❌ Error: " . $e->getMessage() . "<br>";
            echo "<pre>" . $e->getTraceAsString() . "</pre>";
        }
    }
    echo "<hr>";
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Debug Login</title>
    <style>
        body { font-family: Arial, sans-serif; padding: 20px; max-width: 800px; margin: 0 auto; }
        h2, h3 { color: #1976d2; }
        form { background: #f5f5f5; padding: 20px; border-radius: 8px; margin-top: 20px; }
        input { width: 100%; padding: 10px; margin: 10px 0; border: 1px solid #ddd; border-radius: 4px; }
        button { width: 100%; padding: 12px; background: #1976d2; color: white; border: none; border-radius: 4px; cursor: pointer; font-size: 16px; }
        button:hover { background: #1565c0; }
        hr { margin: 20px 0; border: none; border-top: 2px solid #e0e0e0; }
    </style>
</head>
<body>
    <form method="POST">
        <h3>Login Form</h3>
        <input type="text" name="username" placeholder="Username" value="superadmin" required>
        <input type="password" name="password" placeholder="Password" value="admin123" required>
        <button type="submit">Login</button>
    </form>
    
    <p style="margin-top: 20px;">
        <a href="login.php">← Back to Normal Login</a>
    </p>
</body>
</html>
