<?php
require_once 'config/database.php';

$db = (new Database())->connect();

try {
    // Add bank payment columns to school_settings table
    $columns_to_add = [
        "ADD COLUMN bank_name VARCHAR(255) DEFAULT NULL AFTER payment_instructions",
        "ADD COLUMN bank_account_number VARCHAR(100) DEFAULT NULL AFTER bank_name",
        "ADD COLUMN bank_account_name VARCHAR(255) DEFAULT NULL AFTER bank_account_number",
        "ADD COLUMN bank_branch VARCHAR(255) DEFAULT NULL AFTER bank_account_name",
        "ADD COLUMN bank_swift_code VARCHAR(50) DEFAULT NULL AFTER bank_branch",
        "ADD COLUMN bank_instructions TEXT DEFAULT NULL AFTER bank_swift_code"
    ];
    
    foreach ($columns_to_add as $column_sql) {
        try {
            $sql = "ALTER TABLE school_settings $column_sql";
            $db->exec($sql);
            echo "✅ Added column successfully<br>";
        } catch (PDOException $e) {
            // Column might already exist
            if (strpos($e->getMessage(), 'Duplicate column name') === false) {
                echo "⚠️ Error: " . $e->getMessage() . "<br>";
            } else {
                echo "ℹ️ Column already exists<br>";
            }
        }
    }
    
    echo "<br>✅ Bank payment columns added successfully!<br>";
    echo "<a href='finance.php?tab=settings' style='display: inline-block; margin-top: 10px; padding: 10px 20px; background: #1976d2; color: white; text-decoration: none; border-radius: 4px;'>Go to Payment Settings</a>";
    
} catch (PDOException $e) {
    echo "❌ Error: " . $e->getMessage();
}
?>
