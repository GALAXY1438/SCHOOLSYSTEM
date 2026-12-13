<?php
require_once 'config/database.php';

$db = (new Database())->connect();

try {
    // Add profile_image column if it doesn't exist
    $db->exec("ALTER TABLE users ADD COLUMN IF NOT EXISTS profile_image VARCHAR(255) DEFAULT NULL");
    echo "✅ Added profile_image column<br>";
    
    // Add two_factor_enabled column if it doesn't exist
    $db->exec("ALTER TABLE users ADD COLUMN IF NOT EXISTS two_factor_enabled TINYINT(1) DEFAULT 0");
    echo "✅ Added two_factor_enabled column<br>";
    
    // Create uploads/profiles directory
    if (!file_exists('uploads/profiles')) {
        mkdir('uploads/profiles', 0777, true);
        echo "✅ Created uploads/profiles directory<br>";
    }
    
    echo "<br>✅ Setup complete! You can now use the My Account page.<br>";
    echo "<a href='my_account.php' style='display: inline-block; margin-top: 10px; padding: 10px 20px; background: #1976d2; color: white; text-decoration: none; border-radius: 4px;'>Go to My Account</a>";
    
} catch (PDOException $e) {
    echo "❌ Error: " . $e->getMessage();
}
?>
