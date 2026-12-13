<?php
/**
 * Debug Parent Login System
 * Check parent credentials and login process
 */

require_once 'config/database.php';

$db = (new Database())->connect();

echo "<h2>Parent Login Debug Tool</h2>";
echo "<hr>";

// Get test credentials from URL or use default
$test_username = isset($_GET['username']) ? $_GET['username'] : 'ADM001';
$test_password = isset($_GET['password']) ? $_GET['password'] : '';

echo "<form method='GET' style='background: white; padding: 20px; border-radius: 8px; margin-bottom: 20px;'>";
echo "<h3>Test Parent Login</h3>";
echo "<div style='margin-bottom: 12px;'>";
echo "<label style='display: block; margin-bottom: 4px;'>Username (Student Admission Number):</label>";
echo "<input type='text' name='username' value='" . htmlspecialchars($test_username) . "' style='padding: 8px; width: 300px; border: 1px solid #dadce0; border-radius: 4px;'>";
echo "</div>";
echo "<div style='margin-bottom: 12px;'>";
echo "<label style='display: block; margin-bottom: 4px;'>Password (Parent Phone):</label>";
echo "<input type='text' name='password' value='" . htmlspecialchars($test_password) . "' style='padding: 8px; width: 300px; border: 1px solid #dadce0; border-radius: 4px;'>";
echo "</div>";
echo "<button type='submit' style='padding: 10px 20px; background: #2e7d32; color: white; border: none; border-radius: 4px; cursor: pointer;'>Test Login</button>";
echo "</form>";

if (!empty($test_password)) {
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
            echo "<strong>Solution:</strong> Use the 'Fix All Parent Passwords' tool to reset.";
            echo "</div>";
        }
        
        // Check parent record
        if ($user['role'] == 'parent') {
            $stmt = $db->prepare("
                SELECT p.*, 
                       GROUP_CONCAT(CONCAT(s.first_name, ' ', s.last_name, ' (', s.admission_number, ')') SEPARATOR ', ') as children
                FROM parents p
                LEFT JOIN student_parents sp ON p.id = sp.parent_id
                LEFT JOIN students s ON sp.student_id = s.id
                WHERE p.user_id = ?
                GROUP BY p.id
            ");
            $stmt->execute([$user['id']]);
            $parent = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($parent) {
                echo "<br><strong>Parent Record:</strong><br>";
                echo "Phone: " . htmlspecialchars($parent['phone']) . "<br>";
                echo "Children: " . htmlspecialchars($parent['children'] ?? 'None') . "<br>";
                
                if (empty($parent['children'])) {
                    echo "<div style='background: #fff3e0; padding: 16px; border-left: 4px solid #f57c00; margin: 16px 0;'>";
                    echo "⚠ <strong>Warning:</strong> This parent has no children linked!<br>";
                    echo "Link a student to this parent in the Students page.";
                    echo "</div>";
                }
            }
        }
        
    } else {
        echo "<div style='background: #ffebee; padding: 16px; border-left: 4px solid #f44336; margin: 16px 0;'>";
        echo "✗ <strong>User NOT found in database!</strong><br>";
        echo "Username '$test_username' does not exist.";
        echo "</div>";
    }
}

echo "<hr>";
echo "<h3>All Parents in System:</h3>";

$stmt = $db->query("
    SELECT u.id, u.username, u.email, u.full_name, u.role, u.status,
           p.phone, p.id as parent_id,
           GROUP_CONCAT(CONCAT(s.first_name, ' ', s.last_name, ' (', s.admission_number, ')') SEPARATOR ', ') as children
    FROM users u
    JOIN parents p ON u.id = p.user_id
    LEFT JOIN student_parents sp ON p.id = sp.parent_id
    LEFT JOIN students s ON sp.student_id = s.id
    WHERE u.role = 'parent'
    GROUP BY u.id, u.username, u.email, u.full_name, u.role, u.status, p.phone, p.id
    ORDER BY u.full_name
");
$parents = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (empty($parents)) {
    echo "<div style='background: #fff3e0; padding: 16px; border-left: 4px solid #f57c00; margin: 16px 0;'>";
    echo "No parents found in system.<br>";
    echo "Parents are created when you register students with parent information.";
    echo "</div>";
} else {
    echo "<table border='1' cellpadding='10' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr style='background: #f5f5f5;'>";
    echo "<th>Username</th><th>Full Name</th><th>Phone</th><th>Children</th><th>Status</th><th>Action</th>";
    echo "</tr>";
    
    foreach ($parents as $p) {
        echo "<tr>";
        echo "<td><strong>" . htmlspecialchars($p['username']) . "</strong></td>";
        echo "<td>" . htmlspecialchars($p['full_name']) . "</td>";
        echo "<td>" . htmlspecialchars($p['phone']) . "</td>";
        echo "<td>" . htmlspecialchars($p['children'] ?? 'None') . "</td>";
        echo "<td>" . htmlspecialchars($p['status']) . "</td>";
        echo "<td>";
        if (!empty($p['phone'])) {
            echo "<a href='?username=" . urlencode($p['username']) . "&password=" . urlencode($p['phone']) . "'>Test Login</a>";
        } else {
            echo "<span style='color: #999;'>No phone</span>";
        }
        echo "</td>";
        echo "</tr>";
    }
    
    echo "</table>";
}

echo "<hr>";
echo "<h3>Quick Actions:</h3>";
echo "<a href='fix_all_parent_passwords.php' style='display: inline-block; padding: 10px 20px; background: #2e7d32; color: white; text-decoration: none; border-radius: 4px; margin-right: 10px;'>Fix All Parent Passwords</a>";
echo "<a href='manage_credentials.php?tab=parents' style='display: inline-block; padding: 10px 20px; background: #1976d2; color: white; text-decoration: none; border-radius: 4px; margin-right: 10px;'>Manage Credentials</a>";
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
table {
    background: white;
    margin: 20px 0;
}
code {
    background: #f5f5f5;
    padding: 2px 6px;
    border-radius: 3px;
    font-family: monospace;
}
</style>
