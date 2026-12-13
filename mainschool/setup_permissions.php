<?php
require_once 'config/database.php';

try {
    $db = (new Database())->connect();
    
    echo "=== Setting up Permissions System ===\n\n";
    
    // Read and execute SQL file
    $sql = file_get_contents(__DIR__ . '/database/create_permissions_tables.sql');
    
    // Split by semicolon and execute each statement
    $statements = array_filter(array_map('trim', explode(';', $sql)));
    
    foreach ($statements as $statement) {
        if (!empty($statement)) {
            try {
                $db->exec($statement);
                echo "✓ Executed statement\n";
            } catch (Exception $e) {
                echo "⚠ Warning: " . $e->getMessage() . "\n";
            }
        }
    }
    
    echo "\n✓✓✓ Permissions system setup complete! ✓✓✓\n";
    echo "\nYou can now access the permissions page at: http://localhost/Humanresourse/sms/permissions.php\n";
    
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>
