<?php
require_once 'config/database.php';

try {
    $db = (new Database())->connect();
    
    echo "=== Testing Parent Phone Retrieval ===\n\n";
    
    // Test the query
    $result = $db->query("
        SELECT s.id, s.admission_number, s.first_name, s.last_name,
               p.phone as parent_phone,
               sp.relationship
        FROM students s
        LEFT JOIN student_parents sp ON s.id = sp.student_id AND sp.is_primary = 1
        LEFT JOIN parents p ON sp.parent_id = p.id
        WHERE s.status = 'active'
        LIMIT 10
    ")->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($result as $student) {
        echo "Student: " . $student['first_name'] . " " . $student['last_name'] . "\n";
        echo "Adm No: " . $student['admission_number'] . "\n";
        echo "Parent Phone: " . ($student['parent_phone'] ?? 'NOT SET') . "\n";
        echo "Relationship: " . ($student['relationship'] ?? 'N/A') . "\n";
        echo "---\n";
    }
    
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>
