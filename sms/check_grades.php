<?php
require_once 'config/database.php';

try {
    $db = (new Database())->connect();
    
    echo "=== Checking CBC Grades ===\n\n";
    
    $stmt = $db->query("SELECT id, grade_name, grade_number FROM cbc_grades ORDER BY grade_number");
    $grades = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (empty($grades)) {
        echo "❌ No grades found in cbc_grades table!\n";
        echo "You need to add grades first.\n";
    } else {
        echo "✓ Found " . count($grades) . " grades:\n\n";
        foreach ($grades as $grade) {
            echo "  ID: {$grade['id']} - {$grade['grade_name']} (Grade {$grade['grade_number']})\n";
        }
    }
    
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
