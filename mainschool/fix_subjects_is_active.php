<?php
require_once 'config/database.php';

try {
    $db = (new Database())->connect();
    
    // Add missing is_active column
    try {
        $db->exec("ALTER TABLE subjects ADD COLUMN is_active BOOLEAN DEFAULT TRUE AFTER is_core");
        echo "✓ Added is_active column to subjects table\n";
    } catch (Exception $e) {
        echo "is_active column: " . $e->getMessage() . "\n";
    }
    
    // Check final structure
    $result = $db->query("DESCRIBE subjects");
    echo "\nSubjects table structure:\n";
    while ($row = $result->fetch(PDO::FETCH_ASSOC)) {
        echo "- " . $row['Field'] . " (" . $row['Type'] . ")\n";
    }
    
    echo "\n✅ Subjects table fixed!\n";
    
} catch (Exception $e) {
    echo "❌ Error: " . $e->getMessage() . "\n";
}
?>