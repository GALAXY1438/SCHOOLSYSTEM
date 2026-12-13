<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();

$db = (new Database())->connect();

echo "<h2>Menu Debug Information</h2>";
echo "<hr>";

echo "<h3>Current Session:</h3>";
echo "<table border='1' cellpadding='10'>";
echo "<tr><th>Key</th><th>Value</th></tr>";
echo "<tr><td>user_id</td><td>" . ($_SESSION['user_id'] ?? 'NOT SET') . "</td></tr>";
echo "<tr><td>username</td><td>" . ($_SESSION['username'] ?? 'NOT SET') . "</td></tr>";
echo "<tr><td>role</td><td>" . ($_SESSION['role'] ?? 'NOT SET') . "</td></tr>";
echo "<tr><td>full_name</td><td>" . ($_SESSION['full_name'] ?? 'NOT SET') . "</td></tr>";
echo "</table>";

if ($_SESSION['role'] === 'custom') {
    echo "<h3>Your Permissions:</h3>";
    
    $stmt = $db->prepare("
        SELECT DISTINCT p.permission_name, p.module, p.description
        FROM user_roles ur
        JOIN role_permissions rp ON ur.role_id = rp.role_id
        JOIN permissions p ON rp.permission_id = p.id
        WHERE ur.user_id = ?
        ORDER BY p.module, p.permission_name
    ");
    $stmt->execute([$_SESSION['user_id']]);
    $permissions = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (empty($permissions)) {
        echo "<p style='color: red;'>NO PERMISSIONS FOUND!</p>";
    } else {
        echo "<table border='1' cellpadding='10'>";
        echo "<tr><th>Permission Name</th><th>Module</th><th>Description</th></tr>";
        foreach ($permissions as $perm) {
            echo "<tr>";
            echo "<td>" . htmlspecialchars($perm['permission_name']) . "</td>";
            echo "<td>" . htmlspecialchars($perm['module']) . "</td>";
            echo "<td>" . htmlspecialchars($perm['description']) . "</td>";
            echo "</tr>";
        }
        echo "</table>";
        
        echo "<h3>Menu Items You Should See:</h3>";
        echo "<ul>";
        echo "<li>Dashboard (always)</li>";
        
        $perm_names = array_column($permissions, 'permission_name');
        
        // Check each menu item
        $menu_items = [
            'Finance' => ['view_finance', 'manage_finance'],
            'Exams' => ['view_exams', 'manage_exams'],
            'Students' => ['view_students', 'manage_students'],
            'Teachers' => ['view_teachers', 'manage_teachers'],
            'Classes' => ['view_classes', 'manage_classes']
        ];
        
        foreach ($menu_items as $menu => $required_perms) {
            $has_perm = false;
            foreach ($required_perms as $perm) {
                if (in_array($perm, $perm_names)) {
                    $has_perm = true;
                    break;
                }
            }
            
            if ($has_perm) {
                echo "<li style='color: green;'>✓ {$menu}</li>";
            } else {
                echo "<li style='color: red;'>✗ {$menu} (missing permissions: " . implode(' or ', $required_perms) . ")</li>";
            }
        }
        
        echo "<li>My Account (always)</li>";
        echo "</ul>";
    }
    
    echo "<h3>Your Roles:</h3>";
    $stmt = $db->prepare("
        SELECT r.role_name, r.description
        FROM user_roles ur
        JOIN roles r ON ur.role_id = r.id
        WHERE ur.user_id = ?
    ");
    $stmt->execute([$_SESSION['user_id']]);
    $roles = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (empty($roles)) {
        echo "<p style='color: red;'>NO ROLES ASSIGNED!</p>";
    } else {
        echo "<ul>";
        foreach ($roles as $role) {
            echo "<li><strong>" . htmlspecialchars($role['role_name']) . "</strong> - " . htmlspecialchars($role['description']) . "</li>";
        }
        echo "</ul>";
    }
    
} else {
    echo "<h3>Note:</h3>";
    echo "<p>You are logged in as <strong>" . $_SESSION['role'] . "</strong>. This debug page is mainly for custom role users.</p>";
    echo "<p>Super admins see all menu items by default.</p>";
}

echo "<h3>All Available Permissions in System:</h3>";
$stmt = $db->query("SELECT permission_name, module, description FROM permissions ORDER BY module, permission_name");
$all_perms = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "<table border='1' cellpadding='10'>";
echo "<tr><th>Permission Name</th><th>Module</th><th>Description</th></tr>";
foreach ($all_perms as $perm) {
    echo "<tr>";
    echo "<td>" . htmlspecialchars($perm['permission_name']) . "</td>";
    echo "<td>" . htmlspecialchars($perm['module']) . "</td>";
    echo "<td>" . htmlspecialchars($perm['description']) . "</td>";
    echo "</tr>";
}
echo "</table>";

echo "<br><br>";
echo "<a href='custom_dashboard.php' style='padding: 10px 20px; background: #1976d2; color: white; text-decoration: none; border-radius: 4px;'>Back to Dashboard</a>";
?>
