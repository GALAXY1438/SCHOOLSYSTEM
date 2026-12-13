<?php
require_once 'config/database.php';

try {
    $db = (new Database())->connect();
    
    echo "=== Finding Settings Tables ===\n\n";
    
    // Find all tables with 'setting' in name
    $stmt = $db->query("SHOW TABLES LIKE '%setting%'");
    $tables = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    if (empty($tables)) {
        echo "No tables found with 'setting' in name\n\n";
    } else {
        echo "Found tables:\n";
        foreach ($tables as $table) {
            echo "  - $table\n";
        }
        echo "\n";
    }
    
    // Check for school-related tables
    echo "=== Finding School Tables ===\n\n";
    $stmt = $db->query("SHOW TABLES LIKE '%school%'");
    $tables = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    if (empty($tables)) {
        echo "No tables found with 'school' in name\n\n";
    } else {
        echo "Found tables:\n";
        foreach ($tables as $table) {
            echo "  - $table\n";
            
            // Show structure
            $stmt = $db->query("DESCRIBE $table");
            $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
            echo "    Columns: ";
            echo implode(', ', array_column($columns, 'Field')) . "\n";
            
            // Show sample data
            $stmt = $db->query("SELECT * FROM $table LIMIT 1");
            $sample = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($sample) {
                echo "    Sample data exists\n";
            }
            echo "\n";
        }
    }
    
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
