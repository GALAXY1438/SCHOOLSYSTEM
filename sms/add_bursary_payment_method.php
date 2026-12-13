<?php
/**
 * Add Bursary to payment methods
 * This script updates the fee_payments table to include 'Bursary' as a payment method option
 */

require_once 'config/database.php';

try {
    $db = (new Database())->connect();
    
    echo "Starting payment method update...\n\n";
    
    // Update the payment_method column to include Bursary
    echo "Updating payment_method column to include Bursary...\n";
    $db->exec("ALTER TABLE fee_payments MODIFY COLUMN payment_method ENUM('Cash', 'M-Pesa', 'Bank Transfer', 'Cheque', 'Bursary') NOT NULL");
    echo "✓ Payment method column updated successfully!\n\n";
    
    echo "Update completed successfully!\n";
    echo "You can now use 'Bursary' as a payment method when recording fee payments.\n";
    
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage() . "\n";
    echo "\nIf you see an error about the column already being correct, that's okay - it means Bursary is already added.\n";
}
?>
