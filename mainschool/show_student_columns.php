<?php
require_once 'config/database.php';

$db = (new Database())->connect();

echo "<h2>Students Table Columns</h2>";

$stmt = $db->query("SHOW COLUMNS FROM students");
$columns = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "<table border='1' cellpadding='5'>";
echo "<tr><th>Column Name</th><th>Type</th><th>Null</th><th>Key</th><th>Default</th></tr>";
foreach ($columns as $col) {
    echo "<tr>";
    echo "<td><strong>" . $col['Field'] . "</strong></td>";
    echo "<td>" . $col['Type'] . "</td>";
    echo "<td>" . $col['Null'] . "</td>";
    echo "<td>" . $col['Key'] . "</td>";
    echo "<td>" . ($col['Default'] ?? 'NULL') . "</td>";
    echo "</tr>";
}
echo "</table>";

// Show sample student data with all columns
echo "<h3>Sample Student Data (first 2 students):</h3>";
$stmt = $db->query("SELECT * FROM students LIMIT 2");
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (!empty($students)) {
    foreach ($students as $student) {
        echo "<h4>Student: " . htmlspecialchars($student['first_name'] . ' ' . $student['last_name']) . "</h4>";
        echo "<table border='1' cellpadding='5'>";
        foreach ($student as $key => $value) {
            if (stripos($key, 'phone') !== false || stripos($key, 'parent') !== false || stripos($key, 'contact') !== false) {
                echo "<tr style='background: #ffffcc;'>";
            } else {
                echo "<tr>";
            }
            echo "<td><strong>" . htmlspecialchars($key) . "</strong></td>";
            echo "<td>" . htmlspecialchars($value ?? 'NULL') . "</td>";
            echo "</tr>";
        }
        echo "</table><br>";
    }
}
?>
