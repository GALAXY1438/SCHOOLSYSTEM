<?php
require_once 'config/database.php';

$db = (new Database())->connect();

echo "<h2>Student Phone Columns Check</h2>";

// Check columns in students table
$stmt = $db->query("SHOW COLUMNS FROM students");
$columns = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "<h3>All columns with 'phone' in name:</h3><ul>";
foreach ($columns as $col) {
    if (stripos($col['Field'], 'phone') !== false) {
        echo "<li><strong>" . $col['Field'] . "</strong> (" . $col['Type'] . ")</li>";
    }
}
echo "</ul>";

// Check if parent_phone exists and has data
$stmt = $db->query("SELECT COUNT(*) as count FROM students WHERE parent_phone IS NOT NULL AND parent_phone != ''");
$result = $stmt->fetch(PDO::FETCH_ASSOC);
echo "<p>Students with parent_phone: <strong>" . $result['count'] . "</strong></p>";

// Show sample data
$stmt = $db->query("
    SELECT id, first_name, last_name, admission_number, parent_phone
    FROM students 
    WHERE parent_phone IS NOT NULL AND parent_phone != ''
    LIMIT 5
");
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (!empty($students)) {
    echo "<h3>Sample Students with Parent Phone:</h3>";
    echo "<table border='1' cellpadding='5'>";
    echo "<tr><th>Adm No</th><th>Student Name</th><th>Parent Phone</th></tr>";
    foreach ($students as $s) {
        echo "<tr>";
        echo "<td>" . htmlspecialchars($s['admission_number']) . "</td>";
        echo "<td>" . htmlspecialchars($s['first_name'] . ' ' . $s['last_name']) . "</td>";
        echo "<td>" . htmlspecialchars($s['parent_phone']) . "</td>";
        echo "</tr>";
    }
    echo "</table>";
}
?>
