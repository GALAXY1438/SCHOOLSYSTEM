<?php
/**
 * Setup Balance Carry Forward System
 * Adds necessary columns and tables for tracking carried forward balances
 */

require_once 'config/database.php';

try {
    $db = (new Database())->connect();
    
    echo "<h2>Setting up Balance Carry Forward System...</h2>";
    echo "<pre>";
    
    // 1. Add previous_balance column to student_fee_balances table
    echo "\n1. Adding previous_balance column to student_fee_balances table...\n";
    try {
        $db->exec("ALTER TABLE student_fee_balances ADD COLUMN previous_balance DECIMAL(10,2) DEFAULT 0 AFTER balance");
        echo "✓ previous_balance column added successfully\n";
    } catch (PDOException $e) {
        if (strpos($e->getMessage(), 'Duplicate column') !== false) {
            echo "⚠ previous_balance column already exists\n";
        } else {
            throw $e;
        }
    }
    
    // 2. Create fee_balance_history table
    echo "\n2. Creating fee_balance_history table...\n";
    $create_history_table = "
        CREATE TABLE IF NOT EXISTS fee_balance_history (
            id INT AUTO_INCREMENT PRIMARY KEY,
            student_id INT NOT NULL,
            from_year VARCHAR(20) NOT NULL,
            from_term INT NOT NULL,
            to_year VARCHAR(20) NOT NULL,
            to_term INT NOT NULL,
            amount_carried DECIMAL(10,2) NOT NULL,
            carried_at DATETIME NOT NULL,
            carried_by INT NOT NULL,
            notes TEXT,
            FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
            FOREIGN KEY (carried_by) REFERENCES users(id),
            INDEX idx_student (student_id),
            INDEX idx_from (from_year, from_term),
            INDEX idx_to (to_year, to_term)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ";
    $db->exec($create_history_table);
    echo "✓ fee_balance_history table created successfully\n";
    
    // 3. Update existing balances to have previous_balance = 0
    echo "\n3. Initializing previous_balance for existing records...\n";
    $db->exec("UPDATE student_fee_balances SET previous_balance = 0 WHERE previous_balance IS NULL");
    echo "✓ Existing records initialized\n";
    
    echo "\n";
    echo "========================================\n";
    echo "✓ Setup completed successfully!\n";
    echo "========================================\n";
    echo "\nYou can now:\n";
    echo "1. Go to Finance page\n";
    echo "2. Click 'Carry Forward Balances' button\n";
    echo "3. Select previous term and carry forward unpaid balances\n";
    echo "\n";
    echo "</pre>";
    
    echo "<p><a href='finance.php' style='padding: 10px 20px; background: #1976d2; color: white; text-decoration: none; border-radius: 4px; display: inline-block; margin-top: 20px;'>Go to Finance Page</a></p>";
    
} catch (PDOException $e) {
    echo "<pre>";
    echo "❌ Error: " . $e->getMessage() . "\n";
    echo "</pre>";
}
?>
