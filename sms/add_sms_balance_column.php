<?php
require_once 'config/database.php';

$db = (new Database())->connect();

echo "<!DOCTYPE html>
<html>
<head>
    <title>Add SMS Balance Column</title>
    <style>
        body { font-family: Arial, sans-serif; padding: 20px; }
        .success { color: green; }
        .error { color: red; }
        .info { color: blue; }
    </style>
</head>
<body>";

echo "<h2>Adding SMS Balance Column to Database</h2>";

try {
    // Check if column already exists
    $stmt = $db->query("SHOW COLUMNS FROM users LIKE 'sms_balance'");
    if ($stmt->rowCount() > 0) {
        echo "<p class='info'>✓ SMS balance column already exists in users table</p>";
    } else {
        // Add sms_balance column to users table
        $db->exec("ALTER TABLE users ADD COLUMN sms_balance INT DEFAULT 0 AFTER phone");
        echo "<p class='success'>✓ SMS balance column added successfully to users table</p>";
    }
    
    // Check if school_settings has sms_balance
    $stmt = $db->query("SHOW COLUMNS FROM school_settings LIKE 'school_sms_balance'");
    if ($stmt->rowCount() > 0) {
        echo "<p class='info'>✓ School SMS balance column already exists</p>";
    } else {
        // Add school SMS balance
        $db->exec("ALTER TABLE school_settings ADD COLUMN school_sms_balance INT DEFAULT 0");
        echo "<p class='success'>✓ School SMS balance column added successfully</p>";
    }
    
    // Set initial balance for existing users (optional)
    $stmt = $db->prepare("UPDATE users SET sms_balance = 3 WHERE sms_balance = 0 AND role = 'super_admin'");
    $stmt->execute();
    $updated = $stmt->rowCount();
    
    if ($updated > 0) {
        echo "<p class='success'>✓ Gave 3 free SMS credits to $updated super admin users</p>";
    }
    
    // Set initial school balance
    $stmt = $db->prepare("UPDATE school_settings SET school_sms_balance = 3 WHERE school_sms_balance = 0");
    $stmt->execute();
    $updated_school = $stmt->rowCount();
    
    if ($updated_school > 0) {
        echo "<p class='success'>✓ Set initial school SMS balance to 3 credits</p>";
    }
    
    echo "<br><p class='success'><strong>SMS Credit System Setup Complete!</strong></p>";
    echo "<p><a href='sms.php'>Go to SMS Communication</a></p>";
    
} catch (Exception $e) {
    echo "<p class='error'>Error: " . $e->getMessage() . "</p>";
}

echo "</body></html>";
?>