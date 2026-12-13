<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

// Check if user is logged in and is super admin
requireLogin();
requireRole('super_admin');

try {
    $db = (new Database())->connect();
    
    // Read and execute SQL file
    $sql = file_get_contents(__DIR__ . '/database/create_grade_subject_settings.sql');
    
    // Split by semicolon and execute each statement
    $statements = array_filter(array_map('trim', explode(';', $sql)));
    
    foreach ($statements as $statement) {
        if (!empty($statement)) {
            $db->exec($statement);
        }
    }
    
    echo "✓ Grade-specific subject settings table created successfully!\n";
    echo "\nThis table allows you to configure different pass marks and total marks for the same subject across different grades.\n";
    echo "Example: Kiswahili can have 20 marks in Grade 4 but 50 marks in Grade 9.\n";
    
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage() . "\n";
    exit(1);
}
