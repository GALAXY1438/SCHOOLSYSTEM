<?php
require_once 'config/database.php';

try {
    $db = (new Database())->connect();
    
    echo "Checking teacher phone numbers...\n\n";
    
    // Check teachers table structure
    $result = $db->query("DESCRIBE teachers");
    echo "Teachers table structure:\n";
    while ($row = $result->fetch(PDO::FETCH_ASSOC)) {
        echo "- " . $row['Field'] . " (" . $row['Type'] . ")\n";
    }
    
    echo "\nChecking teachers with phone numbers:\n";
    $stmt = $db->query("SELECT t.id, t.teacher_id, t.phone, u.full_name, u.email FROM teachers t JOIN users u ON t.user_id = u.id WHERE u.status = 'active'");
    $teachers = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (empty($teachers)) {
        echo "No teachers found in the system.\n";
    } else {
        echo "Found " . count($teachers) . " teachers:\n";
        foreach ($teachers as $teacher) {
            echo "- " . $teacher['full_name'] . " (" . $teacher['teacher_id'] . ") - Phone: " . ($teacher['phone'] ?: 'Not set') . "\n";
        }
        
        $with_phones = array_filter($teachers, function($t) { return !empty($t['phone']); });
        echo "\nTeachers with phone numbers: " . count($with_phones) . "\n";
        
        if (empty($with_phones)) {
            echo "\n⚠️ No teachers have phone numbers set!\n";
            echo "To test SMS, you need to:\n";
            echo "1. Add phone numbers to teachers in the Teachers management page\n";
            echo "2. Or use manual phone numbers for testing\n";
        }
    }
    
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>