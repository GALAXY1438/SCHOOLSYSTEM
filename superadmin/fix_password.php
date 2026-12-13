<?php
$host = 'localhost';
$username = 'root';
$password = '';

try {
    $db = new PDO('mysql:host=localhost;dbname=sms_superadmin', $username, $password);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    $hash = password_hash('admin123', PASSWORD_DEFAULT);
    $stmt = $db->prepare("UPDATE superadmin_users SET password = ? WHERE username = 'superadmin'");
    $stmt->execute([$hash]);
    
    echo "✅ Password updated successfully!\n";
    echo "Username: superadmin\n";
    echo "Password: admin123\n";
} catch (Exception $e) {
    echo "❌ Error: " . $e->getMessage() . "\n";
}
