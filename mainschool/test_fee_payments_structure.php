<?php
require_once 'config/database.php';

try {
    $db = (new Database())->connect();
    
    echo "=== fee_payments table structure ===\n\n";
    
    $result = $db->query("DESCRIBE fee_payments")->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($result as $col) {
        echo $col['Field'] . " - " . $col['Type'] . "\n";
    }
    
    echo "\n=== Testing query ===\n\n";
    
    // Test the problematic query
    $test = $db->query("SELECT fp.amount_paid FROM fee_payments fp LIMIT 1")->fetch();
    echo "✓ Query works! Column exists.\n";
    
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>
