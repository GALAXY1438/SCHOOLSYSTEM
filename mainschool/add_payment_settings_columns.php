<?php
require_once 'config/database.php';

$db = (new Database())->connect();

try {
    // Add payment settings columns to school_settings table
    $columns_to_add = [
        "ADD COLUMN payment_paybill VARCHAR(50) DEFAULT NULL AFTER currency",
        "ADD COLUMN payment_account_number VARCHAR(100) DEFAULT NULL AFTER payment_paybill",
        "ADD COLUMN payment_till_number VARCHAR(50) DEFAULT NULL AFTER payment_account_number",
        "ADD COLUMN payment_instructions TEXT DEFAULT NULL AFTER payment_till_number"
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
    
    echo "<br>✅ Payment settings columns added successfully!<br>";
    echo "<a href='payment_settings.php' style='display: inline-block; margin-top: 10px; padding: 10px 20px; background: #1976d2; color: white; text-decoration: none; border-radius: 4px;'>Go to Payment Settings</a>";
    
} catch (PDOException $e) {
    echo "❌ Error: " . $e->getMessage();
}
?>
