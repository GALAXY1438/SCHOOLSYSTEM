<?php
require_once 'config/database.php';

$db = (new Database())->connect();

echo "<h2>🏗️ SETTING UP PROPER EXAM SYSTEM</h2>";

try {
    // Read and execute SQL file
    $sql = file_get_contents('create_proper_exam_system.sql');
    
    // Split into individual statements
    $statements = array_filter(array_map('trim', explode(';', $sql)));
    
    foreach ($statements as $statement) {
        if (!empty($statement) && !str_starts_with($statement, '--')) {
            $db->exec($statement);
        }
    }
    
    echo "<span style='color: green;'>✅ Database structure created successfully!</span><br><br>";
    
    // Verify the setup
    echo "<h3>📊 Verification</h3>";
    
    // Check academic years
    $stmt = $db->query("SELECT * FROM academic_years");
    $years = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo "Academic Years: " . count($years) . "<br>";
    foreach ($years as $year) {
        echo "- {$year['year_name']} (" . ($year['is_current'] ? 'Current' : 'Not Current') . ")<br>";
    }
    
    // Check terms
    $stmt = $db->query("SELECT t.*, ay.year_name FROM terms t JOIN academic_years ay ON t.academic_year_id = ay.id");
    $terms = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo "<br>Terms: " . count($terms) . "<br>";
    foreach ($terms as $term) {
        echo "- {$term['year_name']} {$term['term_name']} (" . ($term['is_current'] ? 'Current' : 'Not Current') . ")<br>";
    }
    
    // Check exam types
    $stmt = $db->query("SELECT * FROM exam_types ORDER BY sort_order");
    $types = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo "<br>Exam Types: " . count($types) . "<br>";
    foreach ($types as $type) {
        echo "- {$type['type_name']} ({$type['type_code']})<br>";
    }
    
    echo "<br><span style='color: green; font-size: 18px; font-weight: bold;'>🎉 PROPER EXAM SYSTEM READY!</span><br>";
    
} catch (Exception $e) {
    echo "<span style='color: red;'>❌ Error: " . $e->getMessage() . "</span><br>";
}
?>