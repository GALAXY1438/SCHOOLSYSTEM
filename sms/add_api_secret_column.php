<?php
/**
 * Add api_secret column to api_settings table
 * This is needed for SMS balance checking
 */

require_once 'config/database.php';

try {
    $db = (new Database())->connect();
    
    // Check if column already exists
    $stmt = $db->query("SHOW COLUMNS FROM api_settings LIKE 'api_secret'");
    $column_exists = $stmt->fetch();
    
    if (!$column_exists) {
        // Add api_secret column
        $db->exec("ALTER TABLE api_settings ADD COLUMN api_secret TEXT NULL AFTER api_key");
        echo "✓ Added api_secret column to api_settings table<br>";
    } else {
        echo "✓ api_secret column already exists<br>";
    }
    
    echo "<br><a href='notifications.php'>Go to Notifications Page</a>";
    
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage();
}
?>
