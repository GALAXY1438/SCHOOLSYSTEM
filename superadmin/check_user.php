<?php
require_once 'config/database.php';

$db = (new SuperAdminDatabase())->connect();

echo "<h2>🔍 Checking SuperAdmin User</h2>";

try {
    // Check if table exists
    $stmt = $db->query("SHOW TABLES LIKE 'superadmin_users'");
    if ($stmt->rowCount() == 0) {
        echo "<p style='color: red;'>❌ Table 'superadmin_users' does not exist!</p>";
        echo "<p>Please run: <a href='setup_superadmin_database.php'>setup_superadmin_database.php</a></p>";
        exit;
    }
    
    echo "✅ Table exists<br><br>";
    
    // Check table structure
    echo "<h3>Table Structure:</h3>";
    $stmt = $db->query("DESCRIBE superadmin_users");
    $columns = $stmt->fetchAll();
    echo "<table border='1' cellpadding='5' style='border-collapse: collapse;'>";
    echo "<tr><th>Field</th><th>Type</th><th>Null</th><th>Key</th><th>Default</th></tr>";
    foreach ($columns as $col) {
        echo "<tr>";
        echo "<td>{$col['Field']}</td>";
        echo "<td>{$col['Type']}</td>";
        echo "<td>{$col['Null']}</td>";
        echo "<td>{$col['Key']}</td>";
        echo "<td>{$col['Default']}</td>";
        echo "</tr>";
    }
    echo "</table><br><br>";
    
    // Check users
    echo "<h3>Users in Database:</h3>";
    $stmt = $db->query("SELECT id, username, full_name, email, created_at FROM superadmin_users");
    $users = $stmt->fetchAll();
    
    if (empty($users)) {
        echo "<p style='color: red;'>❌ No users found!</p>";
        echo "<p>Creating default user...</p>";
        
        $password = password_hash('admin123', PASSWORD_BCRYPT);
        $stmt = $db->prepare("INSERT INTO superadmin_users (username, password, full_name, email) VALUES (?, ?, ?, ?)");
        $stmt->execute(['superadmin', $password, 'Super Administrator', 'admin@schoolsms.com']);
        
        echo "<p style='color: green;'>✅ Default user created!</p>";
        echo "<p><strong>Username:</strong> superadmin</p>";
        echo "<p><strong>Password:</strong> admin123</p>";
    } else {
        echo "<table border='1' cellpadding='5' style='border-collapse: collapse;'>";
        echo "<tr><th>ID</th><th>Username</th><th>Full Name</th><th>Email</th><th>Created</th></tr>";
        foreach ($users as $user) {
            echo "<tr>";
            echo "<td>{$user['id']}</td>";
            echo "<td>{$user['username']}</td>";
            echo "<td>{$user['full_name']}</td>";
            echo "<td>{$user['email']}</td>";
            echo "<td>{$user['created_at']}</td>";
            echo "</tr>";
        }
        echo "</table>";
    }
    
    echo "<br><br>";
    echo "<h3>Test Password:</h3>";
    $test_password = 'admin123';
    $stmt = $db->prepare("SELECT password FROM superadmin_users WHERE username = 'superadmin'");
    $stmt->execute();
    $user = $stmt->fetch();
    
    if ($user) {
        $verify = password_verify($test_password, $user['password']);
        if ($verify) {
            echo "<p style='color: green;'>✅ Password 'admin123' is correct!</p>";
        } else {
            echo "<p style='color: red;'>❌ Password verification failed!</p>";
            echo "<p>Resetting password to 'admin123'...</p>";
            
            $new_password = password_hash('admin123', PASSWORD_BCRYPT);
            $stmt = $db->prepare("UPDATE superadmin_users SET password = ? WHERE username = 'superadmin'");
            $stmt->execute([$new_password]);
            
            echo "<p style='color: green;'>✅ Password reset complete!</p>";
        }
    }
    
    echo "<br><a href='login.php' style='display: inline-block; padding: 12px 24px; background: #1976d2; color: white; text-decoration: none; border-radius: 4px;'>Go to Login</a>";
    
} catch (Exception $e) {
    echo "<p style='color: red;'>❌ Error: " . $e->getMessage() . "</p>";
}
?>
