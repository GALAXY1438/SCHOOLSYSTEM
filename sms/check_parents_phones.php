<?php
require_once 'config/database.php';

$db = (new Database())->connect();

echo "<h2>Parent Phone Numbers Check</h2>";

// Check total parents
$stmt = $db->query("SELECT COUNT(*) as count FROM parents");
$result = $stmt->fetch(PDO::FETCH_ASSOC);
echo "<p>Total parents in database: " . $result['count'] . "</p>";

// Check parents with user accounts
$stmt = $db->query("
    SELECT COUNT(*) as count 
    FROM parents p
    JOIN users u ON p.user_id = u.id
");
$result = $stmt->fetch(PDO::FETCH_ASSOC);
echo "<p>Parents with user accounts: " . $result['count'] . "</p>";

// Check users with phone numbers
$stmt = $db->query("
    SELECT COUNT(*) as count 
    FROM parents p
    JOIN users u ON p.user_id = u.id
    WHERE u.phone IS NOT NULL AND u.phone != ''
");
$result = $stmt->fetch(PDO::FETCH_ASSOC);
echo "<p>Parents with phone numbers: " . $result['count'] . "</p>";

// Show sample parent data
$stmt = $db->query("
    SELECT p.id, u.full_name, u.phone, u.email
    FROM parents p
    JOIN users u ON p.user_id = u.id
    LIMIT 5
");
$parents = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "<h3>Sample Parent Data:</h3>";
if (empty($parents)) {
    echo "<p style='color: red;'>No parents found!</p>";
} else {
    echo "<table border='1' cellpadding='5'>";
    echo "<tr><th>ID</th><th>Name</th><th>Phone</th><th>Email</th></tr>";
    foreach ($parents as $p) {
        echo "<tr>";
        echo "<td>" . $p['id'] . "</td>";
        echo "<td>" . htmlspecialchars($p['full_name']) . "</td>";
        echo "<td>" . (empty($p['phone']) ? '<span style="color: red;">NO PHONE</span>' : htmlspecialchars($p['phone'])) . "</td>";
        echo "<td>" . htmlspecialchars($p['email']) . "</td>";
        echo "</tr>";
    }
    echo "</table>";
}

// Check students table for phone numbers
echo "<h3>Checking Students Table:</h3>";
$stmt = $db->query("SHOW COLUMNS FROM students LIKE 'phone%'");
$columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
if (!empty($columns)) {
    echo "<p>Phone columns in students table:</p><ul>";
    foreach ($columns as $col) {
        echo "<li>" . $col['Field'] . "</li>";
    }
    echo "</ul>";
    
    // Check if students have phone numbers
    $stmt = $db->query("SELECT COUNT(*) as count FROM students WHERE parent_phone IS NOT NULL AND parent_phone != ''");
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    echo "<p>Students with parent_phone: " . $result['count'] . "</p>";
}
?>
