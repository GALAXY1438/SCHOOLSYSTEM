<?php
require_once 'config/database.php';
$db = (new Database())->connect();

echo "<h2>SMS Recipients Test</h2>";

// Test query for parents with balance
$stmt = $db->query("
    SELECT DISTINCT
        s.id, s.first_name, s.last_name, s.admission_number,
        p.phone,
        COALESCE(sfb.balance, 0) as balance
    FROM students s
    JOIN student_parents sp ON s.id = sp.student_id
    JOIN parents p ON sp.parent_id = p.id
    LEFT JOIN student_fee_balances sfb ON s.id = sfb.student_id
    WHERE s.status = 'active' 
    AND p.phone IS NOT NULL 
    AND p.phone != ''
    AND COALESCE(sfb.balance, 0) > 0
");
$parents_with_balance = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "<h3>Parents with Fee Balance: " . count($parents_with_balance) . "</h3>";

if (!empty($parents_with_balance)) {
    echo "<table border='1' cellpadding='5'>";
    echo "<tr><th>Student</th><th>Adm No</th><th>Parent Phone</th><th>Balance</th></tr>";
    foreach ($parents_with_balance as $p) {
        echo "<tr>";
        echo "<td>" . htmlspecialchars($p['first_name'] . ' ' . $p['last_name']) . "</td>";
        echo "<td>" . htmlspecialchars($p['admission_number']) . "</td>";
        echo "<td>" . htmlspecialchars($p['phone']) . "</td>";
        echo "<td>KES " . number_format($p['balance'], 2) . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p style='color: orange;'>No students with fee balance found, or no parent phone numbers.</p>";
}

// Test query for all parents
$stmt = $db->query("
    SELECT DISTINCT
        s.id, s.first_name, s.last_name, s.admission_number,
        p.phone
    FROM students s
    JOIN student_parents sp ON s.id = sp.student_id
    JOIN parents p ON sp.parent_id = p.id
    WHERE s.status = 'active' 
    AND p.phone IS NOT NULL 
    AND p.phone != ''
");
$all_parents = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "<h3>All Parents with Phone: " . count($all_parents) . "</h3>";

if (!empty($all_parents)) {
    echo "<table border='1' cellpadding='5'>";
    echo "<tr><th>Student</th><th>Adm No</th><th>Parent Phone</th></tr>";
    foreach (array_slice($all_parents, 0, 10) as $p) {
        echo "<tr>";
        echo "<td>" . htmlspecialchars($p['first_name'] . ' ' . $p['last_name']) . "</td>";
        echo "<td>" . htmlspecialchars($p['admission_number']) . "</td>";
        echo "<td>" . htmlspecialchars($p['phone']) . "</td>";
        echo "</tr>";
    }
    echo "</table>";
}
?>
