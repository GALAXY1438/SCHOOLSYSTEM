<?php
require_once 'config/database.php';

try {
    $db = (new Database())->connect();
    
    echo "=== Checking and Fixing fee_payments table ===\n\n";
    
    // Check if amount_paid column exists
    $result = $db->query("SHOW COLUMNS FROM fee_payments LIKE 'amount_paid'")->fetch();
    
    if (!$result) {
        echo "Adding amount_paid column...\n";
        $db->exec("ALTER TABLE fee_payments ADD COLUMN amount_paid DECIMAL(10,2) NOT NULL AFTER student_id");
        echo "✓ amount_paid column added\n";
        
        // Migrate data from 'amount' column if it exists
        $amountCol = $db->query("SHOW COLUMNS FROM fee_payments LIKE 'amount'")->fetch();
        if ($amountCol) {
            $db->exec("UPDATE fee_payments SET amount_paid = amount WHERE amount_paid = 0");
            echo "✓ Migrated data from 'amount' to 'amount_paid'\n";
        }
    } else {
        echo "✓ amount_paid column already exists\n";
    }
    
    // Check if transaction_ref column exists
    $result = $db->query("SHOW COLUMNS FROM fee_payments LIKE 'transaction_ref'")->fetch();
    
    if (!$result) {
        echo "Adding transaction_ref column...\n";
        $db->exec("ALTER TABLE fee_payments ADD COLUMN transaction_ref VARCHAR(100) AFTER payment_method");
        echo "✓ transaction_ref column added\n";
    } else {
        echo "✓ transaction_ref column already exists\n";
    }
    
    // Check if notes column exists
    $result = $db->query("SHOW COLUMNS FROM fee_payments LIKE 'notes'")->fetch();
    
    if (!$result) {
        echo "Adding notes column...\n";
        $db->exec("ALTER TABLE fee_payments ADD COLUMN notes TEXT AFTER received_by");
        echo "✓ notes column added\n";
    } else {
        echo "✓ notes column already exists\n";
    }
    
    // Update payment_method to ENUM if needed
    try {
        $db->exec("ALTER TABLE fee_payments MODIFY COLUMN payment_method ENUM('Cash', 'M-Pesa', 'Bank Transfer', 'Cheque') NOT NULL");
        echo "✓ payment_method column updated\n";
    } catch (Exception $e) {
        echo "⚠ payment_method column update skipped (might already be correct)\n";
    }
    
    echo "\n✓✓✓ fee_payments table is now fixed! ✓✓✓\n";
    echo "\nYou can now use the finance module at: http://localhost/Humanresourse/sms/finance.php\n";
    
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>
