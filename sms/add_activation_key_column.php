<?php
require_once 'config/database.php';

$db = (new Database())->connect();

echo "<h2>Adding Activation Key Column to School Settings</h2>";

try {
    // Add activation_key column
    $db->exec("ALTER TABLE school_settings ADD COLUMN IF NOT EXISTS activation_key VARCHAR(255) DEFAULT NULL");
    echo "✅ Added activation_key column<br>";
    
    // Add activation_expiry column
    $db->exec("ALTER TABLE school_settings ADD COLUMN IF NOT EXISTS activation_expiry DATE DEFAULT NULL");
    echo "✅ Added activation_expiry column<br>";
    
    // Add is_activated column
    $db->exec("ALTER TABLE school_settings ADD COLUMN IF NOT EXISTS is_activated BOOLEAN DEFAULT 0");
    echo "✅ Added is_activated column<br>";
    
    // Add activated_at column
    $db->exec("ALTER TABLE school_settings ADD COLUMN IF NOT EXISTS activated_at TIMESTAMP NULL");
    echo "✅ Added activated_at column<br>";
    
    echo "<br><span style='color: green; font-size: 18px; font-weight: bold;'>✅ Activation key columns added successfully!</span><br>";
    echo "<br><a href='super_admin_dashboard.php' style='padding: 10px 20px; background: #1976d2; color: white; text-decoration: none; border-radius: 4px;'>Go to Dashboard</a>";
    
} catch (Exception $e) {
    echo "<span style='color: red;'>❌ Error: " . $e->getMessage() . "</span><br>";
}
?>
