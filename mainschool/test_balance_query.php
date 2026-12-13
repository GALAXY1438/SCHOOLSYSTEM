<?php
require_once 'config/database.php';
$db = (new Database())->connect();

$current_year = date('Y');
$current_term = 1;

echo "<h2>Testing Balance Query</h2>";
echo "<p>Current Year: $current_year, Term: $current_term</p>";

// Test the new query
$stmt = $db->query("
    SELECT DISTINCT
        s.id, s.first_name, s.last_name, s.admission_number,
        p.phone,
        (COALESCE(fs.total_amount, 0) - COALESCE(SUM(fp.amount_paid), 0) - COALESCE(SUM(fd.discount_value), 0)) as balance
    FROM students s
    LEFT JOIN classes c ON s.class_id = c.id
    LEFT JOIN fee_structures fs ON c.grade_level = (SELECT grade_name FROM cbc_grades WHERE id = fs.grade_id) 
                                 AND s.student_type = fs.student_type
                                 AND fs.academic_year = '$current_year'
                                 AND fs.term = $current_term
    LEFT JOIN fee_payments fp ON s.id = fp.student_id 
                               AND fp.academic_year = '$current_year'
                               AND fp.term = $current_term
    LEFT JOIN fee_discounts fd ON s.id = fd.student_id 
                                AND fd.academic_year = '$current_year'
                                AND fd.term = $current_term
                                AND fd.is_active = 1
    JOIN student_parents sp ON s.id = sp.student_id
    JOIN parents p ON sp.parent_id = p.id
    WHERE s.status = 'active' 
    AND p.phone IS NOT NULL 
    AND p.phone != ''
    GROUP BY s.id, s.first_name, s.last_name, s.admission_number, p.phone, fs.total_amount
    HAVING balance > 0
");
$parents = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "<h3>Students with Balance: " . count($parents) . "</h3>";

if (!empty($parents)) {
    echo "<table border='1' cellpadding='5'>";
    echo "<tr><th>Student</th><th>Adm No</th><th>Parent Phone</th><th>Balance</th></tr>";
    foreach ($parents as $p) {
        echo "<tr>";
        echo "<td>" . htmlspecialchars($p['first_name'] . ' ' . $p['last_name']) . "</td>";
        echo "<td>" . htmlspecialchars($p['admission_number']) . "</td>";
        echo "<td>" . htmlspecialchars($p['phone']) . "</td>";
        echo "<td style='color: red; font-weight: bold;'>KES " . number_format($p['balance'], 2) . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p style='color: orange;'>No students with balance found.</p>";
    
    // Debug: Check if fee structures exist
    $stmt = $db->query("SELECT COUNT(*) as count FROM fee_structures WHERE academic_year = '$current_year' AND term = $current_term");
    $fs_count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
    echo "<p>Fee structures for $current_year Term $current_term: $fs_count</p>";
    
    // Check if students have classes
    $stmt = $db->query("SELECT COUNT(*) as count FROM students WHERE class_id IS NOT NULL AND status = 'active'");
    $class_count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
    echo "<p>Students with classes: $class_count</p>";
}
?>
