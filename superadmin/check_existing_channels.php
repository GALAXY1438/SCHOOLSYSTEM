<?php
/**
 * Check for existing payment channels in database
 */

require_once 'config/database.php';

try {
    $db = (new SuperAdminDatabase())->connect();
    
    echo "Checking for existing payment channels...\n\n";
    
    // List all tables
    echo "Available tables:\n";
    $stmt = $db->query("SHOW TABLES");
    $tables = $stmt->fetchAll(PDO::FETCH_NUM);
    foreach ($tables as $table) {
        echo "- " . $table[0] . "\n";
    }
    echo "\n";
    
    // Check if payment_channels table exists
    $stmt = $db->query("SHOW TABLES LIKE 'payment_channels'");
    if ($stmt->rowCount() === 0) {
        echo "✗ Table 'payment_channels' does not exist!\n";
        echo "This is the new table for the super admin portal.\n\n";
    } else {
        echo "✓ Table 'payment_channels' exists\n";
        $stmt = $db->query("SELECT COUNT(*) as count FROM payment_channels");
        $count = $stmt->fetch(PDO::FETCH_ASSOC);
        echo "Records in payment_channels: {$count['count']}\n\n";
    }
    
    // Check for other possible channel tables
    $possibleTables = ['channels', 'payment_channel', 'payhero_channels', 'registered_channels'];
    foreach ($possibleTables as $tableName) {
        $stmt = $db->query("SHOW TABLES LIKE '{$tableName}'");
        if ($stmt->rowCount() > 0) {
            echo "✓ Found table: {$tableName}\n";
            $stmt = $db->query("SELECT COUNT(*) as count FROM {$tableName}");
            $count = $stmt->fetch(PDO::FETCH_ASSOC);
            echo "Records in {$tableName}: {$count['count']}\n";
            
            // Show sample data
            $stmt = $db->query("SELECT * FROM {$tableName} LIMIT 5");
            $records = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if (count($records) > 0) {
                echo "Sample data:\n";
                print_r($records);
            }
            echo "\n";
        }
    }
    
} catch (PDOException $e) {
    echo "✗ Error: " . $e->getMessage() . "\n";
    exit(1);
}
