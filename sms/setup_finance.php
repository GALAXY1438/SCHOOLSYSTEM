<?php
require_once 'config/database.php';

try {
    $db = (new Database())->connect();
    
    echo "=== Setting up Finance Management System ===\n\n";
    
    // Read and execute SQL file
    $sql = file_get_contents(__DIR__ . '/database/create_finance_tables.sql');
    
    // Split by semicolon and execute each statement
    $statements = array_filter(array_map('trim', explode(';', $sql)));
    
    foreach ($statements as $statement) {
        if (!empty($statement)) {
            $db->exec($statement);
            echo "✓ Executed statement\n";
        }
    }
    
    echo "\n✓ Finance tables created successfully!\n";
    echo "\nYou can now access finance at: http://localhost/Humanresourse/sms/finance.php\n";
    
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage() . "\n";
    exit(1);
}
