<?php
require_once 'config/database.php';
require_once 'config/session.php';

// Must be super admin
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'super_admin') {
    die('Access denied');
}

$db = (new Database())->connect();

// Get all roles
$stmt = $db->query("SELECT id, role_name, description FROM roles ORDER BY id DESC LIMIT 10");
$roles = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "<h2>Recent Roles in Database:</h2>";
echo "<table border='1' cellpadding='10'>";
echo "<tr><th>ID</th><th>Role Name</th><th>Description</th><th>Action</th></tr>";

foreach ($roles as $role) {
    echo "<tr>";
    echo "<td>" . htmlspecialchars($role['id']) . "</td>";
    echo "<td>" . htmlspecialchars($role['role_name']) . "</td>";
    echo "<td>" . htmlspecialchars($role['description']) . "</td>";
    echo "<td>";
    
    // If role name looks corrupted, show fix button
    if (strlen($role['role_name']) > 20 || strpos($role['role_name'], 'verified_user') !== false) {
        echo "<form method='POST' style='display:inline;'>";
        echo "<input type='hidden' name='role_id' value='" . $role['id'] . "'>";
        echo "<input type='text' name='new_name' placeholder='New role name' required>";
        echo "<button type='submit' name='fix_role'>Fix</button>";
        echo "</form>";
    }
    
    echo "</td>";
    echo "</tr>";
}

echo "</table>";

// Handle fix request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['fix_role'])) {
    $role_id = (int)$_POST['role_id'];
    $new_name = trim($_POST['new_name']);
    
    $stmt = $db->prepare("UPDATE roles SET role_name = ? WHERE id = ?");
    $stmt->execute([$new_name, $role_id]);
    
    echo "<p style='color: green; font-weight: bold;'>Role name updated successfully! <a href='fix_role_name.php'>Refresh</a></p>";
}

echo "<br><br><a href='permissions.php'>Back to Permissions</a>";
?>
