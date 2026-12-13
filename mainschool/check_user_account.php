<?php
require_once 'config/database.php';
require_once 'config/session.php';

// Must be super admin
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'super_admin') {
    die('Access denied');
}

$db = (new Database())->connect();

// Get username from query string
$search_username = $_GET['username'] ?? 'peter';

// Get user details
$stmt = $db->prepare("SELECT * FROM users WHERE username = ?");
$stmt->execute([$search_username]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    echo "<h2>User '$search_username' not found</h2>";
    echo "<br><a href='permissions.php'>Back to Permissions</a>";
    exit;
}

echo "<h2>User Account Details: " . htmlspecialchars($user['username']) . "</h2>";
echo "<table border='1' cellpadding='10' style='margin-bottom: 20px;'>";
echo "<tr><th>Field</th><th>Value</th></tr>";
echo "<tr><td>ID</td><td>" . htmlspecialchars($user['id']) . "</td></tr>";
echo "<tr><td>Username</td><td>" . htmlspecialchars($user['username']) . "</td></tr>";
echo "<tr><td>Email</td><td>" . htmlspecialchars($user['email'] ?? 'N/A') . "</td></tr>";
echo "<tr><td>Full Name</td><td>" . htmlspecialchars($user['full_name'] ?? 'N/A') . "</td></tr>";
echo "<tr><td>Role</td><td>" . htmlspecialchars($user['role'] ?? 'N/A') . "</td></tr>";
echo "<tr><td>Created At</td><td>" . htmlspecialchars($user['created_at'] ?? 'N/A') . "</td></tr>";
echo "</table>";

// Get user's assigned roles
echo "<h3>Assigned Roles:</h3>";
$stmt = $db->prepare("
    SELECT r.id, r.role_name, r.description, ur.assigned_at
    FROM user_roles ur
    JOIN roles r ON ur.role_id = r.id
    WHERE ur.user_id = ?
");
$stmt->execute([$user['id']]);
$user_roles = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (empty($user_roles)) {
    echo "<p>No roles assigned</p>";
} else {
    echo "<table border='1' cellpadding='10' style='margin-bottom: 20px;'>";
    echo "<tr><th>Role ID</th><th>Role Name</th><th>Description</th><th>Assigned At</th></tr>";
    foreach ($user_roles as $role) {
        echo "<tr>";
        echo "<td>" . htmlspecialchars($role['id']) . "</td>";
        echo "<td>" . htmlspecialchars($role['role_name']) . "</td>";
        echo "<td>" . htmlspecialchars($role['description']) . "</td>";
        echo "<td>" . htmlspecialchars($role['assigned_at'] ?? 'N/A') . "</td>";
        echo "</tr>";
    }
    echo "</table>";
}

// Get permissions through roles
echo "<h3>Permissions (through roles):</h3>";
$stmt = $db->prepare("
    SELECT DISTINCT p.id, p.permission_name, p.permission_key, p.description
    FROM user_roles ur
    JOIN role_permissions rp ON ur.role_id = rp.role_id
    JOIN permissions p ON rp.permission_id = p.id
    WHERE ur.user_id = ?
    ORDER BY p.permission_name
");
$stmt->execute([$user['id']]);
$permissions = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (empty($permissions)) {
    echo "<p>No permissions assigned</p>";
} else {
    echo "<table border='1' cellpadding='10'>";
    echo "<tr><th>Permission Name</th><th>Key</th><th>Description</th></tr>";
    foreach ($permissions as $perm) {
        echo "<tr>";
        echo "<td>" . htmlspecialchars($perm['permission_name']) . "</td>";
        echo "<td>" . htmlspecialchars($perm['permission_key']) . "</td>";
        echo "<td>" . htmlspecialchars($perm['description']) . "</td>";
        echo "</tr>";
    }
    echo "</table>";
}

// Check all roles in database
echo "<br><h3>All Roles in Database:</h3>";
$stmt = $db->query("SELECT id, role_name, description FROM roles ORDER BY id DESC");
$all_roles = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "<table border='1' cellpadding='10'>";
echo "<tr><th>ID</th><th>Role Name</th><th>Description</th></tr>";
foreach ($all_roles as $role) {
    echo "<tr>";
    echo "<td>" . htmlspecialchars($role['id']) . "</td>";
    echo "<td>" . htmlspecialchars($role['role_name']) . "</td>";
    echo "<td>" . htmlspecialchars($role['description']) . "</td>";
    echo "</tr>";
}
echo "</table>";

echo "<br><br><a href='permissions.php'>Back to Permissions</a>";
?>
