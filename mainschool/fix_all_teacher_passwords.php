<?php
/**
 * Fix All Teacher Passwords
 * Reset all teacher passwords to their Teacher IDs
 */

require_once 'config/database.php';

$db = (new Database())->connect();

echo "<h2>Fix All Teacher Passwords</h2>";
echo "<hr>";

// Get all teachers
$stmt = $db->query("
    SELECT u.id, u.username, u.full_name, t.teacher_id
    FROM users u
    JOIN teachers t ON u.id = t.user_id
    WHERE u.role = 'teacher'
");
$teachers = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (empty($teachers)) {
    echo "No teachers found in system.<br>";
} else {
    echo "<p>Found " . count($teachers) . " teacher(s). Resetting passwords...</p>";
    echo "<hr>";
    
    $success_count = 0;
    $failed_count = 0;
    
    foreach ($teachers as $teacher) {
        $teacher_id = $teacher['teacher_id'];
        $user_id = $teacher['id'];
        
        // Reset password to teacher_id
        $new_password = $teacher_id;
        $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
        
        try {
            $stmt = $db->prepare("UPDATE users SET password = ?, username = ? WHERE id = ?");
            $stmt->execute([$hashed_password, $teacher_id, $user_id]);
            
            // Verify it worked
            $stmt = $db->prepare("SELECT password FROM users WHERE id = ?");
            $stmt->execute([$user_id]);
            $updated = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (password_verify($new_password, $updated['password'])) {
                echo "<div style='background: #e8f5e9; padding: 12px; border-left: 4px solid #4caf50; margin: 8px 0;'>";
                echo "✓ <strong>" . htmlspecialchars($teacher['full_name']) . "</strong><br>";
                echo "Username: <code>" . htmlspecialchars($teacher_id) . "</code> | ";
                echo "Password: <code>" . htmlspecialchars($new_password) . "</code>";
                echo "</div>";
                $success_count++;
            } else {
                echo "<div style='background: #ffebee; padding: 12px; border-left: 4px solid #f44336; margin: 8px 0;'>";
                echo "✗ Failed to verify: " . htmlspecialchars($teacher['full_name']);
                echo "</div>";
                $failed_count++;
            }
        } catch (Exception $e) {
            echo "<div style='background: #ffebee; padding: 12px; border-left: 4px solid #f44336; margin: 8px 0;'>";
            echo "✗ Error: " . htmlspecialchars($teacher['full_name']) . " - " . $e->getMessage();
            echo "</div>";
            $failed_count++;
        }
    }
    
    echo "<hr>";
    echo "<h3>Summary</h3>";
    echo "<div style='background: white; padding: 20px; border-radius: 8px;'>";
    echo "<strong>Total Teachers:</strong> " . count($teachers) . "<br>";
    echo "<strong style='color: #2e7d32;'>Successful:</strong> " . $success_count . "<br>";
    if ($failed_count > 0) {
        echo "<strong style='color: #d32f2f;'>Failed:</strong> " . $failed_count . "<br>";
    }
    echo "</div>";
}

echo "<hr>";
echo "<h3>Quick Actions:</h3>";
echo "<a href='debug_login.php' style='display: inline-block; padding: 10px 20px; background: #2e7d32; color: white; text-decoration: none; border-radius: 4px; margin-right: 10px;'>Debug Login</a>";
echo "<a href='manage_credentials.php' style='display: inline-block; padding: 10px 20px; background: #1976d2; color: white; text-decoration: none; border-radius: 4px; margin-right: 10px;'>Manage Credentials</a>";
echo "<a href='index.php' style='display: inline-block; padding: 10px 20px; background: #f57c00; color: white; text-decoration: none; border-radius: 4px;'>Try Login</a>";

?>

<style>
body {
    font-family: Arial, sans-serif;
    padding: 20px;
    background: #f5f5f5;
}
h2, h3 {
    color: #2e7d32;
}
code {
    background: #f5f5f5;
    padding: 2px 6px;
    border-radius: 3px;
    font-family: monospace;
}
</style>
