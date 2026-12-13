<?php
/**
 * Setup Super Admin Database
 * Run this file once to create the database and tables
 */

// Database connection
$host = "localhost";
$username = "root";
$password = "";

try {
    // Connect without database first
    $conn = new PDO("mysql:host=$host", $username, $password);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "🔄 Setting up Super Admin Database...\n\n";
    
    // Read and execute SQL file
    $sql = file_get_contents(__DIR__ . '/database/setup.sql');
    
    // Split by semicolon and execute each statement
    $statements = array_filter(array_map('trim', explode(';', $sql)));
    
    foreach ($statements as $statement) {
        if (!empty($statement)) {
            $conn->exec($statement);
        }
    }
    
    echo "✅ Database created successfully!\n";
    echo "✅ Tables created successfully!\n";
    echo "✅ Default super admin user created!\n\n";
    echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
    echo "📝 LOGIN CREDENTIALS:\n";
    echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
    echo "URL: http://localhost/Humanresourse/superadmin/login.php\n";
    echo "Username: superadmin\n";
    echo "Password: admin123\n";
    echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";
    echo "⚠️  IMPORTANT: Change the default password after first login!\n\n";
    echo "✨ Setup completed successfully!\n";
    
} catch(PDOException $e) {
    echo "❌ Error: " . $e->getMessage() . "\n";
    exit(1);
}
