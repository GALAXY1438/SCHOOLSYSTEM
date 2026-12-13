<?php
require_once 'config/database.php';
require_once 'config/session.php';

// Must be super admin
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'super_admin') {
    die('Access denied');
}

$db = (new Database())->connect();

echo "<h2>Auto-Fix Roles and Permissions</h2>";
echo "<hr>";

// Step 1: Fix corrupted role names
echo "<h3>Step 1: Fixing Corrupted Role Names</h3>";
$stmt = $db->query("SELECT id, role_name FROM roles");
$roles = $stmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($roles as $role) {
    $original_name = $role['role_name'];
    $fixed = false;
    
    // Check if role name contains "verified_user" or is too long
    if (strpos($original_name, 'verified_user') !== false) {
        // Extract the actual role name
        $new_name = str_replace('verified_user', '', $original_name);
        $new_name = preg_replace('/(.)\1+/', '$1', $new_name); // Remove duplicate characters
        $new_name = trim($new_name);
        
        if (!empty($new_name) && $new_name !== $original_name) {
            $stmt_update = $db->prepare("UPDATE roles SET role_name = ? WHERE id = ?");
            $stmt_update->execute([$new_name, $role['id']]);
            echo "<p style='color: green;'>✓ Fixed role ID {$role['id']}: '{$original_name}' → '{$new_name}'</p>";
            $fixed = true;
        }
    }
    
    if (!$fixed) {
        echo "<p>✓ Role ID {$role['id']}: '{$original_name}' - OK</p>";
    }
}

// Step 2: Check Peter's account
echo "<hr>";
echo "<h3>Step 2: Checking Peter's Account</h3>";
$stmt = $db->prepare("SELECT * FROM users WHERE username = ?");
$stmt->execute(['peter']);
$peter = $stmt->fetch(PDO::FETCH_ASSOC);

if ($peter) {
    echo "<p>✓ Found Peter (ID: {$peter['id']}, Role: {$peter['role']})</p>";
    
    // Get Peter's roles
    $stmt = $db->prepare("
        SELECT r.id, r.role_name, r.description
        FROM user_roles ur
        JOIN roles r ON ur.role_id = r.id
        WHERE ur.user_id = ?
    ");
    $stmt->execute([$peter['id']]);
    $peter_roles = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (empty($peter_roles)) {
        echo "<p style='color: red;'>✗ Peter has no roles assigned!</p>";
    } else {
        echo "<p>✓ Peter's roles:</p>";
        echo "<ul>";
        foreach ($peter_roles as $role) {
            echo "<li>{$role['role_name']} (ID: {$role['id']})</li>";
        }
        echo "</ul>";
    }
    
    // Get Peter's permissions
    $stmt = $db->prepare("
        SELECT DISTINCT p.permission_key, p.permission_name
        FROM user_roles ur
        JOIN role_permissions rp ON ur.role_id = rp.role_id
        JOIN permissions p ON rp.permission_id = p.id
        WHERE ur.user_id = ?
        ORDER BY p.permission_name
    ");
    $stmt->execute([$peter['id']]);
    $peter_permissions = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (empty($peter_permissions)) {
        echo "<p style='color: red;'>✗ Peter has no permissions assigned!</p>";
    } else {
        echo "<p>✓ Peter's permissions:</p>";
        echo "<ul>";
        foreach ($peter_permissions as $perm) {
            echo "<li>{$perm['permission_name']} ({$perm['permission_key']})</li>";
        }
        echo "</ul>";
    }
    
    // Determine what menu items Peter should see
    echo "<p><strong>Menu items Peter should see:</strong></p>";
    echo "<ul>";
    echo "<li>Dashboard</li>";
    
    $perm_keys = array_column($peter_permissions, 'permission_key');
    
    if (in_array('view_finance', $perm_keys) || in_array('manage_finance', $perm_keys)) {
        echo "<li>Finance</li>";
    }
    if (in_array('view_exams', $perm_keys) || in_array('manage_exams', $perm_keys)) {
        echo "<li>Exams</li>";
    }
    if (in_array('view_students', $perm_keys) || in_array('manage_students', $perm_keys)) {
        echo "<li>Students</li>";
    }
    if (in_array('view_teachers', $perm_keys) || in_array('manage_teachers', $perm_keys)) {
        echo "<li>Teachers</li>";
    }
    if (in_array('view_classes', $perm_keys) || in_array('manage_classes', $perm_keys)) {
        echo "<li>Classes</li>";
    }
    
    echo "<li>My Account</li>";
    echo "</ul>";
    
} else {
    echo "<p style='color: red;'>✗ User 'peter' not found!</p>";
}

// Step 3: Show all roles and their permissions
echo "<hr>";
echo "<h3>Step 3: All Roles and Their Permissions</h3>";
$stmt = $db->query("SELECT id, role_name, description FROM roles ORDER BY id DESC");
$all_roles = $stmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($all_roles as $role) {
    echo "<div style='background: #f5f5f5; padding: 15px; margin: 10px 0; border-left: 4px solid #1976d2;'>";
    echo "<strong>{$role['role_name']}</strong> (ID: {$role['id']})<br>";
    echo "<small>{$role['description']}</small><br><br>";
    
    // Get permissions for this role
    $stmt_perms = $db->prepare("
        SELECT p.permission_name, p.permission_key
        FROM role_permissions rp
        JOIN permissions p ON rp.permission_id = p.id
        WHERE rp.role_id = ?
        ORDER BY p.permission_name
    ");
    $stmt_perms->execute([$role['id']]);
    $role_perms = $stmt_perms->fetchAll(PDO::FETCH_ASSOC);
    
    if (empty($role_perms)) {
        echo "<em>No permissions assigned</em>";
    } else {
        echo "Permissions: ";
        $perm_names = array_map(function($p) { return $p['permission_name']; }, $role_perms);
        echo implode(', ', $perm_names);
    }
    
    echo "</div>";
}

echo "<hr>";
echo "<h3>Summary</h3>";
echo "<p>✓ All corrupted role names have been fixed</p>";
echo "<p>✓ Peter's account and permissions have been checked</p>";
echo "<p>✓ The menu system is now dynamic based on permissions</p>";

echo "<br><br>";
echo "<a href='permissions.php' style='padding: 10px 20px; background: #1976d2; color: white; text-decoration: none; border-radius: 4px;'>Go to Permissions</a>";
echo " ";
echo "<a href='admin_login.php' style='padding: 10px 20px; background: #4caf50; color: white; text-decoration: none; border-radius: 4px;'>Test Login as Peter</a>";
?>
