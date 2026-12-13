<?php
/**
 * Debug Login System
 * Check credentials and login process
 */

require_once 'config/database.php';

$db = (new Database())->connect();

echo "<h2>Login Debug Tool</h2>";
echo "<hr>";

// Test credentials
$test_username = 'TCH002';
$test_password = 'TCH002';

echo "<h3>Testing Login for: $test_username</h3>";
echo "<strong>Password:</strong> $test_password<br><br>";

// Check if user exists
$stmt = $db->prepare("SELECT * FROM users WHERE username = ?");
$stmt->execute([$test_username]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if ($user) {
    echo "✓ User found in database<br>";
    echo "<strong>User Details:</strong><br>";
    echo "ID: " . $user['id'] . "<br>";
    echo "Username: " . $user['username'] . "<br>";
    echo "Email: " . $user['email'] . "<br>";
    echo "Full Name: " . $user['full_name'] . "<br>";
    echo "Role: " . $user['role'] . "<br>";
    echo "Status: " . $user['status'] . "<br>";
    echo "Password Hash: " . substr($user['password'], 0, 20) . "...<br><br>";
    
    // Check if password matches
    if (password_verify($test_password, $user['password'])) {
        echo "<div style='background: #e8f5e9; padding: 16px; border-left: 4px solid #4caf50; margin: 16px 0;'>";
        echo "✓ <strong>Password is CORRECT!</strong><br>";
        echo "Login should work with these credentials.";
        echo "</div>";
    } else {
        echo "<div style='background: #ffebee; padding: 16px; border-left: 4px solid #f44336; margin: 16px 0;'>";
        echo "✗ <strong>Password is INCORRECT!</strong><br>";
        echo "The password hash doesn't match.<br><br>";
        echo "<strong>Solution:</strong> Use the 'Manage Credentials' page to reset the password.";
        echo "</div>";
        
        // Show what the hash should be
        $correct_hash = password_hash($test_password, PASSWORD_DEFAULT);
        echo "<br><strong>Testing password hash generation:</strong><br>";
        echo "New hash created: " . substr($correct_hash, 0, 20) . "...<br>";
        echo "Verification test: " . (password_verify($test_password, $correct_hash) ? "✓ Works" : "✗ Failed") . "<br>";
    }
    
    // Check teacher record
    if ($user['role'] == 'teacher') {
        $stmt = $db->prepare("SELECT * FROM teachers WHERE user_id = ?");
        $stmt->execute([$user['id']]);
        $teacher = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($teacher) {
            echo "<br><strong>Teacher Record:</strong><br>";
            echo "Teacher ID: " . $teacher['teacher_id'] . "<br>";
            echo "Phone: " . $teacher['phone'] . "<br>";
            echo "Subject: " . $teacher['subject_specialization'] . "<br>";
        }
    }
    
} else {
    echo "<div style='background: #ffebee; padding: 16px; border-left: 4px solid #f44336; margin: 16px 0;'>";
    echo "✗ <strong>User NOT found in database!</strong><br>";
    echo "Username '$test_username' does not exist.";
    echo "</div>";
}

echo "<hr>";
echo "<h3>All Teachers in System:</h3>";

$stmt = $db->query("
    SELECT u.id, u.username, u.email, u.full_name, u.role, u.status, t.teacher_id
    FROM users u
    LEFT JOIN teachers t ON u.id = t.user_id
    WHERE u.role = 'teacher'
    ORDER BY t.teacher_id
");
$teachers = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (empty($teachers)) {
    echo "No teachers found in system.<br>";
} else {
    echo "<table border='1' cellpadding='10' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr style='background: #f5f5f5;'>";
    echo "<th>Teacher ID</th><th>Username</th><th>Full Name</th><th>Email</th><th>Status</th><th>Action</th>";
    echo "</tr>";
    
    foreach ($teachers as $t) {
        echo "<tr>";
        echo "<td>" . htmlspecialchars($t['teacher_id']) . "</td>";
        echo "<td><strong>" . htmlspecialchars($t['username']) . "</strong></td>";
        echo "<td>" . htmlspecialchars($t['full_name']) . "</td>";
        echo "<td>" . htmlspecialchars($t['email']) . "</td>";
        echo "<td>" . htmlspecialchars($t['status']) . "</td>";
        echo "<td><a href='fix_teacher_password.php?user_id=" . $t['id'] . "&teacher_id=" . urlencode($t['teacher_id']) . "'>Fix Password</a></td>";
        echo "</tr>";
    }
    
    echo "</table>";
}

echo "<hr>";
echo "<h3>Quick Actions:</h3>";
echo "<a href='manage_credentials.php' style='display: inline-block; padding: 10px 20px; background: #2e7d32; color: white; text-decoration: none; border-radius: 4px; margin-right: 10px;'>Manage Credentials</a>";
echo "<a href='index.php' style='display: inline-block; padding: 10px 20px; background: #1976d2; color: white; text-decoration: none; border-radius: 4px;'>Try Login</a>";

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
table {
    background: white;
    margin: 20px 0;
}
</style>
