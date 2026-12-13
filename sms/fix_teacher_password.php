<?php
/**
 * Fix Teacher Password
 * Reset password to Teacher ID
 */

require_once 'config/database.php';

$db = (new Database())->connect();

$user_id = isset($_GET['user_id']) ? (int)$_GET['user_id'] : 0;
$teacher_id = isset($_GET['teacher_id']) ? $_GET['teacher_id'] : '';

if ($user_id > 0 && !empty($teacher_id)) {
    // Get user details
    $stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($user) {
        // Reset password to teacher_id
        $new_password = $teacher_id;
        $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
        
        $stmt = $db->prepare("UPDATE users SET password = ? WHERE id = ?");
        $stmt->execute([$hashed_password, $user_id]);
        
        echo "<h2>Password Reset Successful!</h2>";
        echo "<div style='background: #e8f5e9; padding: 20px; border-left: 4px solid #4caf50; margin: 20px 0;'>";
        echo "<strong>Teacher:</strong> " . htmlspecialchars($user['full_name']) . "<br>";
        echo "<strong>Username:</strong> " . htmlspecialchars($user['username']) . "<br>";
        echo "<strong>New Password:</strong> " . htmlspecialchars($new_password) . "<br>";
        echo "</div>";
        
        echo "<p>You can now login with these credentials.</p>";
        
        // Verify the password works
        $stmt = $db->prepare("SELECT password FROM users WHERE id = ?");
        $stmt->execute([$user_id]);
        $updated_user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (password_verify($new_password, $updated_user['password'])) {
            echo "<div style='background: #e8f5e9; padding: 16px; border-radius: 4px; margin: 16px 0;'>";
            echo "✓ Password verification successful!";
            echo "</div>";
        } else {
            echo "<div style='background: #ffebee; padding: 16px; border-radius: 4px; margin: 16px 0;'>";
            echo "✗ Password verification failed! Please try again.";
            echo "</div>";
        }
        
        echo "<br><a href='debug_login.php' style='display: inline-block; padding: 10px 20px; background: #2e7d32; color: white; text-decoration: none; border-radius: 4px; margin-right: 10px;'>Back to Debug</a>";
        echo "<a href='index.php' style='display: inline-block; padding: 10px 20px; background: #1976d2; color: white; text-decoration: none; border-radius: 4px;'>Try Login</a>";
    } else {
        echo "User not found!";
    }
} else {
    echo "Invalid parameters!";
}
?>

<style>
body {
    font-family: Arial, sans-serif;
    padding: 20px;
    background: #f5f5f5;
}
h2 {
    color: #2e7d32;
}
</style>
