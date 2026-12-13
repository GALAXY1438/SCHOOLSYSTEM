<?php
/**
 * Fix All Parent Passwords
 * Reset all parent passwords to their phone numbers
 * Set usernames to student admission numbers
 */

require_once 'config/database.php';

$db = (new Database())->connect();

echo "<h2>Fix All Parent Passwords</h2>";
echo "<hr>";

// Get all parents with their linked students
$stmt = $db->query("
    SELECT u.id as user_id, u.username, u.full_name, u.email,
           p.id as parent_id, p.phone,
           s.admission_number, s.first_name, s.last_name,
           sp.is_primary
    FROM users u
    JOIN parents p ON u.id = p.user_id
    LEFT JOIN student_parents sp ON p.id = sp.parent_id
    LEFT JOIN students s ON sp.student_id = s.id
    WHERE u.role = 'parent'
    ORDER BY u.full_name, sp.is_primary DESC
");
$parent_records = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (empty($parent_records)) {
    echo "<div style='background: #fff3e0; padding: 16px; border-left: 4px solid #f57c00; margin: 16px 0;'>";
    echo "⚠ No parents found in system.<br>";
    echo "Parents are created when you register students with parent information.";
    echo "</div>";
} else {
    // Group by parent
    $parents = [];
    foreach ($parent_records as $record) {
        $user_id = $record['user_id'];
        if (!isset($parents[$user_id])) {
            $parents[$user_id] = [
                'user_id' => $record['user_id'],
                'full_name' => $record['full_name'],
                'email' => $record['email'],
                'phone' => $record['phone'],
                'current_username' => $record['username'],
                'children' => []
            ];
        }
        if ($record['admission_number']) {
            $parents[$user_id]['children'][] = [
                'admission_number' => $record['admission_number'],
                'name' => $record['first_name'] . ' ' . $record['last_name'],
                'is_primary' => $record['is_primary']
            ];
        }
    }
    
    echo "<p>Found " . count($parents) . " parent(s). Resetting passwords...</p>";
    echo "<hr>";
    
    $success_count = 0;
    $failed_count = 0;
    $skipped_count = 0;
    
    foreach ($parents as $parent) {
        $user_id = $parent['user_id'];
        $phone = $parent['phone'];
        
        // Determine username (use primary child's admission number or first child)
        $new_username = null;
        if (!empty($parent['children'])) {
            // Try to find primary child first
            foreach ($parent['children'] as $child) {
                if ($child['is_primary']) {
                    $new_username = $child['admission_number'];
                    break;
                }
            }
            // If no primary, use first child
            if (!$new_username) {
                $new_username = $parent['children'][0]['admission_number'];
            }
        }
        
        // Skip if no phone or no children
        if (empty($phone)) {
            echo "<div style='background: #fff3e0; padding: 12px; border-left: 4px solid #f57c00; margin: 8px 0;'>";
            echo "⚠ <strong>" . htmlspecialchars($parent['full_name']) . "</strong><br>";
            echo "Skipped: No phone number on record";
            echo "</div>";
            $skipped_count++;
            continue;
        }
        
        if (!$new_username) {
            echo "<div style='background: #fff3e0; padding: 12px; border-left: 4px solid #f57c00; margin: 8px 0;'>";
            echo "⚠ <strong>" . htmlspecialchars($parent['full_name']) . "</strong><br>";
            echo "Skipped: No children linked (Phone: " . htmlspecialchars($phone) . ")";
            echo "</div>";
            $skipped_count++;
            continue;
        }
        
        // Reset password to phone number
        $new_password = $phone;
        $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
        
        try {
            // Check if username already exists for another user
            $stmt = $db->prepare("SELECT COUNT(*) FROM users WHERE username = ? AND id != ?");
            $stmt->execute([$new_username, $user_id]);
            if ($stmt->fetchColumn() > 0) {
                // Username exists, append parent ID to make it unique
                $new_username = $new_username . '_P' . $parent['user_id'];
            }
            
            $stmt = $db->prepare("UPDATE users SET password = ?, username = ? WHERE id = ?");
            $stmt->execute([$hashed_password, $new_username, $user_id]);
            
            // Verify it worked
            $stmt = $db->prepare("SELECT password FROM users WHERE id = ?");
            $stmt->execute([$user_id]);
            $updated = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (password_verify($new_password, $updated['password'])) {
                echo "<div style='background: #e8f5e9; padding: 12px; border-left: 4px solid #4caf50; margin: 8px 0;'>";
                echo "✓ <strong>" . htmlspecialchars($parent['full_name']) . "</strong><br>";
                echo "Username: <code>" . htmlspecialchars($new_username) . "</code> | ";
                echo "Password: <code>" . htmlspecialchars($new_password) . "</code><br>";
                echo "<small style='color: #5f6368;'>Children: ";
                $child_names = array_map(function($c) { return $c['name']; }, $parent['children']);
                echo htmlspecialchars(implode(', ', $child_names));
                echo "</small>";
                echo "</div>";
                $success_count++;
            } else {
                echo "<div style='background: #ffebee; padding: 12px; border-left: 4px solid #f44336; margin: 8px 0;'>";
                echo "✗ Failed to verify: " . htmlspecialchars($parent['full_name']);
                echo "</div>";
                $failed_count++;
            }
        } catch (Exception $e) {
            echo "<div style='background: #ffebee; padding: 12px; border-left: 4px solid #f44336; margin: 8px 0;'>";
            echo "✗ Error: " . htmlspecialchars($parent['full_name']) . " - " . $e->getMessage();
            echo "</div>";
            $failed_count++;
        }
    }
    
    echo "<hr>";
    echo "<h3>Summary</h3>";
    echo "<div style='background: white; padding: 20px; border-radius: 8px;'>";
    echo "<strong>Total Parents:</strong> " . count($parents) . "<br>";
    echo "<strong style='color: #2e7d32;'>Successful:</strong> " . $success_count . "<br>";
    if ($skipped_count > 0) {
        echo "<strong style='color: #f57c00;'>Skipped:</strong> " . $skipped_count . " (no phone or no children)<br>";
    }
    if ($failed_count > 0) {
        echo "<strong style='color: #d32f2f;'>Failed:</strong> " . $failed_count . "<br>";
    }
    echo "</div>";
    
    if ($skipped_count > 0) {
        echo "<br><div style='background: #e3f2fd; padding: 16px; border-left: 4px solid #1976d2; margin: 16px 0;'>";
        echo "<strong>Note:</strong> Skipped parents need to have:<br>";
        echo "1. A phone number in their profile<br>";
        echo "2. At least one child linked to their account<br>";
        echo "Please update parent records in the Students page.";
        echo "</div>";
    }
}

echo "<hr>";
echo "<h3>Parent Login Information</h3>";
echo "<div style='background: white; padding: 20px; border-radius: 8px; margin: 16px 0;'>";
echo "<strong>Username:</strong> Student Admission Number (e.g., ADM001)<br>";
echo "<strong>Password:</strong> Parent Phone Number (e.g., 254712345678)<br><br>";
echo "<strong>Example:</strong><br>";
echo "If student admission number is <code>ADM001</code> and parent phone is <code>254712345678</code>:<br>";
echo "Username: <code>ADM001</code><br>";
echo "Password: <code>254712345678</code>";
echo "</div>";

echo "<hr>";
echo "<h3>Quick Actions:</h3>";
echo "<a href='debug_parent_login.php' style='display: inline-block; padding: 10px 20px; background: #2e7d32; color: white; text-decoration: none; border-radius: 4px; margin-right: 10px;'>Debug Parent Login</a>";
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
code {
    background: #f5f5f5;
    padding: 2px 6px;
    border-radius: 3px;
    font-family: monospace;
}
</style>
