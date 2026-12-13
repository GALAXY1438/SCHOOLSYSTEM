<?php
require_once 'config/database.php';

try {
    $db = (new Database())->connect();
    
    echo "Clearing all subjects test data...\n";
    
    // Clear all data from subjects-related tables
    $db->exec("DELETE FROM teacher_subject_assignments");
    echo "✓ Cleared teacher subject assignments\n";
    
    $db->exec("DELETE FROM grade_subjects");
    echo "✓ Cleared grade subject assignments\n";
    
    $db->exec("DELETE FROM subjects");
    echo "✓ Cleared all subjects\n";
    
    // Reset auto increment
    $db->exec("ALTER TABLE subjects AUTO_INCREMENT = 1");
    $db->exec("ALTER TABLE grade_subjects AUTO_INCREMENT = 1");
    $db->exec("ALTER TABLE teacher_subject_assignments AUTO_INCREMENT = 1");
    echo "✓ Reset auto increment counters\n";
    
    // Verify tables are empty
    $result = $db->query("SELECT COUNT(*) as count FROM subjects");
    $count = $result->fetch()['count'];
    echo "\n✅ Subjects table is now empty ($count records)\n";
    
    echo "\nYou can now add your own subjects from the subjects management page!\n";
    
} catch (Exception $e) {
    echo "❌ Error: " . $e->getMessage() . "\n";
}
?>