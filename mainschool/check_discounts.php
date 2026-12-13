<?php
require_once 'config/database.php';
$db = (new Database())->connect();

echo "<h2>Fee Discounts Check</h2>";

$stmt = $db->query("
    SELECT fd.*, 
           s.admission_number, s.first_name, s.last_name,
           u.username as approved_by_name
    FROM fee_discounts fd
    JOIN students s ON fd.student_id = s.id
    LEFT JOIN users u ON fd.approved_by = u.id
    ORDER BY fd.created_at DESC
");
$discounts = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "<h3>Total Discounts: " . count($discounts) . "</h3>";

if (!empty($discounts)) {
    echo "<table border='1' cellpadding='5'>";
    echo "<tr><th>ID</th><th>Student</th><th>Type</th><th>Value</th><th>Reason</th><th>Year</th><th>Term</th><th>Active</th><th>Approved By</th><th>Created</th></tr>";
    foreach ($discounts as $d) {
        echo "<tr style='background: " . ($d['is_active'] ? '#e8f5e9' : '#ffebee') . "'>";
        echo "<td>" . $d['id'] . "</td>";
        echo "<td>" . htmlspecialchars($d['first_name'] . ' ' . $d['last_name']) . " (" . $d['admission_number'] . ")</td>";
        echo "<td>" . htmlspecialchars($d['discount_type']) . "</td>";
        echo "<td>" . number_format($d['discount_value'], 2) . "</td>";
        echo "<td>" . htmlspecialchars($d['reason']) . "</td>";
        echo "<td>" . htmlspecialchars($d['academic_year']) . "</td>";
        echo "<td>" . $d['term'] . "</td>";
        echo "<td>" . ($d['is_active'] ? 'YES' : 'NO') . "</td>";
        echo "<td>" . htmlspecialchars($d['approved_by_name']) . "</td>";
        echo "<td>" . $d['created_at'] . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p>No discounts found in database.</p>";
}
?>
