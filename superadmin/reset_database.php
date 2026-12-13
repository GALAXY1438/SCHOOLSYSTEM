<?php
// Database configuration
$host = 'localhost';
$username = 'root';
$password = '';
$database = 'superadminapi';

echo "<h2>🔄 Resetting SuperAdmin Database</h2>";
echo "<p style='color: #f57c00;'><strong>⚠️ WARNING:</strong> This will delete all existing data!</p>";

try {
    // Connect to MySQL server (without database)
    $pdo = new PDO("mysql:host=$host", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Drop database if exists
    echo "Dropping existing database...<br>";
    $pdo->exec("DROP DATABASE IF EXISTS `$database`");
    echo "✅ Database dropped<br><br>";
    
    echo "<p style='color: green;'>Database reset complete! Now run the setup script.</p>";
    echo "<br><a href='setup_superadmin_database.php' style='display: inline-block; padding: 12px 24px; background: #1976d2; color: white; text-decoration: none; border-radius: 4px; font-weight: 500;'>Run Setup Script</a>";
    
} catch (PDOException $e) {
    echo "<div style='background: #ffebee; padding: 20px; border-radius: 8px; border-left: 4px solid #f44336;'>";
    echo "<h3 style='color: #c62828; margin: 0 0 8px 0;'>❌ Error</h3>";
    echo "<p style='margin: 0;'>" . $e->getMessage() . "</p>";
    echo "</div>";
}
?>
