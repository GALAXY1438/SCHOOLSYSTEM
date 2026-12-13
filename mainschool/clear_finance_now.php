<?php
require_once 'config/database.php';

$db = (new Database())->connect();

try {
    // Truncate all finance tables
    $db->exec("TRUNCATE TABLE fee_payments");
    echo "✓ Cleared fee_payments\n";
    
    $db->exec("TRUNCATE TABLE fee_discounts");
    echo "✓ Cleared fee_discounts\n";
    
    $db->exec("TRUNCATE TABLE fee_structures");
    echo "✓ Cleared fee_structures\n";
    
    echo "\n✅ All finance data cleared successfully!\n";
    
} catch (Exception $e) {
    echo "❌ Error: " . $e->getMessage() . "\n";
}
?>
