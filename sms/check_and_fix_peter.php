<?php
require_once 'config/database.php';
require_once 'config/session.php';

// Must be super admin
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'super_admin') {
    die('Access denied');
}

$db = (new Database())->connect();

// Get Peter's user details
$stmt = $db->prepare("SELECT * FROM users WHERE username = ?");
$stmt->execute(['peter']);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    die("User 'peter' not found");
}

echo "<h2>Peter's Account Details</h2>";
echo "<table border='1' cellpadding='10'>";
echo "<tr><th>Field</th><th>Value</th></tr>";
echo "<tr><td>ID</td><td>" . $user['id'] . "</td></tr>";
echo "<tr><td>Username</td><td>" . htmlspecialchars($user['username']) . "</td></tr>";
echo "<tr><td>Email</td><td>" . htmlspecialchars($user['email'] ?? 'N/A') . "</td></tr>";
echo "<tr><td>Role</td><td>" . htmlspecialchars($user['role']) . "</td></tr>";
echo "</table>";

// Get Peter's assigned roles
echo "<h3>Assigned Roles:</h3>";
$stmt = $db->prepare("
    SELECT r.id, r.role_name, r.description
    FROM user_roles ur
    JOIN roles r ON ur.role_id = r.id
    WHERE ur.user_id = ?
");
$stmt->execute([$user['id']]);
$user_roles = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (empty($user_roles)) {
    echo "<p style='color: red;'>No roles assigned!</p>";
} else {
    echo "<table border='1' cellpadding='10'>";
    echo "<tr><th>Role ID</th><th>Role Name</th><th>Description</th></tr>";
    foreach ($user_roles as $role) {
        echo "<tr>";
        echo "<td>" . $role['id'] . "</td>";
        echo "<td>" . htmlspecialchars($role['role_name']) . "</td>";
        echo "<td>" . htmlspecialchars($role['description']) . "</td>";
        echo "</tr>";
    }
    echo "</table>";
}

// Get Peter's permissions
echo "<h3>Permissions (through roles):</h3>";
$stmt = $db->prepare("
    SELECT DISTINCT p.permission_key, p.permission_name, p.description
    FROM user_roles ur
    JOIN role_permissions rp ON ur.role_id = rp.role_id
    JOIN permissions p ON rp.permission_id = p.id
    WHERE ur.user_id = ?
    ORDER BY p.permission_name
");
$stmt->execute([$user['id']]);
$permissions = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (empty($permissions)) {
    echo "<p style='color: red;'>No permissions assigned!</p>";
} else {
    echo "<table border='1' cellpadding='10'>";
    echo "<tr><th>Permission Key</th><th>Permission Name</th><th>Description</th></tr>";
    foreach ($permissions as $perm) {
        echo "<tr>";
        echo "<td>" . htmlspecialchars($perm['permission_key']) . "</td>";
        echo "<td>" . htmlspecialchars($perm['permission_name']) . "</td>";
        echo "<td>" . htmlspecialchars($perm['description']) . "</td>";
        echo "</tr>";
    }
    echo "</table>";
}

// Show what menu items Peter should see
echo "<h3>Menu Items Peter Should See:</h3>";
echo "<ul>";
echo "<li>Dashboard (always visible)</li>";

$permission_keys = array_column($permissions, 'permission_key');

if (in_array('view_finance', $permission_keys) || in_array('manage_finance', $permission_keys)) {
    echo "<li>Finance</li>";
}
if (in_array('view_exams', $permission_keys) || in_array('manage_exams', $permission_keys)) {
    echo "<li>Exams</li>";
}
if (in_array('view_students', $permission_keys) || in_array('manage_students', $permission_keys)) {
    echo "<li>Students</li>";
}
if (in_array('view_teachers', $permission_keys) || in_array('manage_teachers', $permission_keys)) {
    echo "<li>Teachers</li>";
}
if (in_array('view_classes', $permission_keys) || in_array('manage_classes', $permission_keys)) {
    echo "<li>Classes</li>";
}

echo "<li>My Account (always visible)</li>";
echo "</ul>";

// Check for corrupted role names
echo "<h3>All Roles in Database:</h3>";
$stmt = $db->query("SELECT id, role_name, description FROM roles ORDER BY id DESC LIMIT 10");
$all_roles = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "<table border='1' cellpadding='10'>";
echo "<tr><th>ID</th><th>Role Name</th><th>Description</th><th>Action</th></tr>";
foreach ($all_roles as $role) {
    echo "<tr>";
    echo "<td>" . $role['id'] . "</td>";
    echo "<td>" . htmlspecialchars($role['role_name']) . "</td>";
    echo "<td>" . htmlspecialchars($role['description']) . "</td>";
    echo "<td>";
    
    // Check if role name looks corrupted
    if (strlen($role['role_name']) > 20 || strpos($role['role_name'], 'verified_user') !== false) {
        echo "<form method='POST' style='display:inline;'>";
        echo "<input type='hidden' name='fix_role_id' value='" . $role['id'] . "'>";
        echo "<input type='text' name='new_role_name' placeholder='New name' value='EXAMS' style='width: 100px;'>";
        echo "<button type='submit' name='fix_role' style='background: #1976d2; color: white; padding: 5px 10px; border: none; cursor: pointer;'>Fix</button>";
        echo "</form>";
    } else {
        echo "OK";
    }
    
    echo "</td>";
    echo "</tr>";
}
echo "</table>";

// Handle role name fix
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['fix_role'])) {
    $fix_role_id = (int)$_POST['fix_role_id'];
    $new_role_name = trim($_POST['new_role_name']);
    
    if (!empty($new_role_name)) {
        $stmt = $db->prepare("UPDATE roles SET role_name = ? WHERE id = ?");
        $stmt->execute([$new_role_name, $fix_role_id]);
        
        echo "<script>alert('Role name updated to: " . htmlspecialchars($new_role_name) . "'); window.location.href='check_and_fix_peter.php';</script>";
    }
}

echo "<br><br>";
echo "<a href='permissions.php' style='padding: 10px 20px; background: #1976d2; color: white; text-decoration: none; border-radius: 4px;'>Back to Permissions</a>";
echo " ";
echo "<a href='custom_dashboard.php' style='padding: 10px 20px; background: #4caf50; color: white; text-decoration: none; border-radius: 4px;'>View as Custom User</a>";
?>
