<?php
require_once 'config/database.php';

try {
    $db = (new Database())->connect();
    
    echo "=== Checking Finance Tables ===\n\n";
    
    $tables = $db->query("SHOW TABLES LIKE '%fee%'")->fetchAll(PDO::FETCH_COLUMN);
    
    if (empty($tables)) {
        echo "❌ No fee tables found!\n";
    } else {
        echo "Found tables:\n";
        foreach ($tables as $table) {
            echo "\n📋 Table: $table\n";
            $columns = $db->query("DESCRIBE $table")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($columns as $col) {
                echo "  - {$col['Field']} ({$col['Type']})\n";
            }
        }
    }
    
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
