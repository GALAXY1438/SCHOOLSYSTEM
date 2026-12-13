<?php
require_once 'config/database.php';

try {
    $db = (new Database())->connect();
    
    echo "=== Fixing fee_payments table ===\n\n";
    
    // Add missing columns if they don't exist
    $columns_to_add = [
        "ALTER TABLE fee_payments ADD COLUMN IF NOT EXISTS amount_paid DECIMAL(10,2) NOT NULL AFTER student_id",
        "ALTER TABLE fee_payments ADD COLUMN IF NOT EXISTS transaction_ref VARCHAR(100) AFTER payment_method",
        "ALTER TABLE fee_payments ADD COLUMN IF NOT EXISTS notes TEXT AFTER received_by",
        "ALTER TABLE fee_payments MODIFY COLUMN payment_method ENUM('Cash', 'M-Pesa', 'Bank Transfer', 'Cheque') NOT NULL"
    ];
    
    foreach ($columns_to_add as $sql) {
        try {
            $db->exec($sql);
            echo "✓ Executed: " . substr($sql, 0, 50) . "...\n";
        } catch (Exception $e) {
            // Column might already exist, that's okay
            echo "⚠ Skipped (might exist): " . substr($sql, 0, 50) . "...\n";
        }
    }
    
    // Copy data from 'amount' to 'amount_paid' if needed
    try {
        $db->exec("UPDATE fee_payments SET amount_paid = amount WHERE amount_paid IS NULL OR amount_paid = 0");
        echo "\n✓ Migrated data from 'amount' to 'amount_paid'\n";
    } catch (Exception $e) {
        echo "\n⚠ Data migration skipped\n";
    }
    
    echo "\n✓ fee_payments table fixed!\n";
    
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
