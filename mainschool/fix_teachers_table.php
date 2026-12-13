<?php
require_once 'config/database.php';

try {
    $db = (new Database())->connect();
    
    echo "Updating teachers table structure...\n";
    
    // Add phone column
    try {
        $db->exec("ALTER TABLE teachers ADD COLUMN phone VARCHAR(20) AFTER teacher_id");
        echo "✓ Added phone column\n";
    } catch (Exception $e) {
        echo "Phone column: " . $e->getMessage() . "\n";
    }
    
    // Rename subject to subject_specialization
    try {
        $db->exec("ALTER TABLE teachers CHANGE COLUMN subject subject_specialization VARCHAR(100)");
        echo "✓ Renamed subject to subject_specialization\n";
    } catch (Exception $e) {
        echo "Rename subject: " . $e->getMessage() . "\n";
    }
    
    // Remove HR columns
    $hrColumns = ['experience_years', 'joining_date', 'salary', 'address', 'emergency_contact', 'national_id'];
    foreach ($hrColumns as $column) {
        try {
            $db->exec("ALTER TABLE teachers DROP COLUMN $column");
            echo "✓ Dropped column: $column\n";
        } catch (Exception $e) {
            echo "Drop $column: " . $e->getMessage() . "\n";
        }
    }
    
    echo "\nFinal teachers table structure:\n";
    $result = $db->query("DESCRIBE teachers");
    while ($row = $result->fetch(PDO::FETCH_ASSOC)) {
        echo "- " . $row['Field'] . " (" . $row['Type'] . ")\n";
    }
    
    echo "\n✅ Teachers table updated successfully!\n";
    
} catch (Exception $e) {
    echo "❌ Error: " . $e->getMessage() . "\n";
}
?>