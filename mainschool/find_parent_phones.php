<?php
require_once 'config/database.php';

$db = (new Database())->connect();

echo "<h2>Finding Parent Phone Numbers</h2>";

// Check if there's a parent_contact or similar field in students
$stmt = $db->query("SHOW COLUMNS FROM students WHERE Field LIKE '%parent%' OR Field LIKE '%contact%' OR Field LIKE '%phone%' OR Field LIKE '%guardian%'");
$columns = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (!empty($columns)) {
    echo "<h3>Relevant columns in students table:</h3><ul>";
    foreach ($columns as $col) {
        echo "<li><strong>" . $col['Field'] . "</strong> (" . $col['Type'] . ")</li>";
    }
    echo "</ul>";
}

// Check parents table columns
echo "<h3>Parents table columns:</h3>";
$stmt = $db->query("SHOW COLUMNS FROM parents");
$columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
echo "<ul>";
foreach ($columns as $col) {
    echo "<li><strong>" . $col['Field'] . "</strong> (" . $col['Type'] . ")</li>";
}
echo "</ul>";

// Check users table for parent role
echo "<h3>Sample parent users:</h3>";
$stmt = $db->query("
    SELECT u.*, p.id as parent_id
    FROM users u
    JOIN parents p ON u.id = p.user_id
    LIMIT 3
");
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "<table border='1' cellpadding='5'>";
echo "<tr><th>Parent ID</th><th>User ID</th><th>Full Name</th><th>Email</th><th>Phone</th></tr>";
foreach ($users as $u) {
    echo "<tr>";
    echo "<td>" . $u['parent_id'] . "</td>";
    echo "<td>" . $u['id'] . "</td>";
    echo "<td>" . htmlspecialchars($u['full_name']) . "</td>";
    echo "<td>" . htmlspecialchars($u['email']) . "</td>";
    echo "<td>" . htmlspecialchars($u['phone'] ?? 'NULL') . "</td>";
    echo "</tr>";
}
echo "</table>";

// Check student_parents relationship
echo "<h3>Student-Parent relationships with contact info:</h3>";
$stmt = $db->query("
    SELECT 
        s.admission_number,
        s.first_name,
        s.last_name,
        u.full_name as parent_name,
        u.email as parent_email,
        u.phone as parent_phone,
        sp.relationship
    FROM students s
    JOIN student_parents sp ON s.id = sp.student_id
    JOIN parents p ON sp.parent_id = p.id
    JOIN users u ON p.user_id = u.id
    LIMIT 5
");
$relationships = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "<table border='1' cellpadding='5'>";
echo "<tr><th>Student</th><th>Adm No</th><th>Parent Name</th><th>Relationship</th><th>Email</th><th>Phone</th></tr>";
foreach ($relationships as $r) {
    echo "<tr>";
    echo "<td>" . htmlspecialchars($r['first_name'] . ' ' . $r['last_name']) . "</td>";
    echo "<td>" . htmlspecialchars($r['admission_number']) . "</td>";
    echo "<td>" . htmlspecialchars($r['parent_name']) . "</td>";
    echo "<td>" . htmlspecialchars($r['relationship']) . "</td>";
    echo "<td>" . htmlspecialchars($r['parent_email']) . "</td>";
    echo "<td style='background: " . (empty($r['parent_phone']) ? '#ffcccc' : '#ccffcc') . "'>" . htmlspecialchars($r['parent_phone'] ?? 'NO PHONE') . "</td>";
    echo "</tr>";
}
echo "</table>";
?>
