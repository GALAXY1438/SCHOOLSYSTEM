<?php
// Database configuration
$host = 'localhost';
$username = 'root';
$password = '';
$database = 'superadminapi';

echo "<h2>🔧 Setting Up SuperAdmin Database</h2>";

try {
    // Connect to MySQL server (without database)
    $pdo = new PDO("mysql:host=$host", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Create database if not exists
    echo "Creating database 'superadminapi'...<br>";
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `$database` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    echo "✅ Database created/verified<br><br>";
    
    // Connect to the database
    $pdo->exec("USE `$database`");
    
    // Create superadmin_users table
    echo "Creating superadmin_users table...<br>";
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS superadmin_users (
            id INT PRIMARY KEY AUTO_INCREMENT,
            username VARCHAR(50) UNIQUE NOT NULL,
            password VARCHAR(255) NOT NULL,
            full_name VARCHAR(100) NOT NULL,
            email VARCHAR(100) UNIQUE NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            last_login TIMESTAMP NULL
        )
    ");
    echo "✅ superadmin_users table created<br>";
    
    // Create schools table
    echo "Creating schools table...<br>";
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS schools (
            id INT PRIMARY KEY AUTO_INCREMENT,
            school_name VARCHAR(200) NOT NULL,
            school_code VARCHAR(50) UNIQUE NOT NULL,
            activation_key VARCHAR(50) UNIQUE NOT NULL,
            database_name VARCHAR(100) NOT NULL,
            contact_person VARCHAR(100) NOT NULL,
            email VARCHAR(100) NOT NULL,
            phone VARCHAR(20) NOT NULL,
            address TEXT,
            subscription_plan ENUM('basic', 'standard', 'premium', 'enterprise') DEFAULT 'basic',
            subscription_status ENUM('active', 'trial', 'suspended', 'expired') DEFAULT 'trial',
            subscription_start DATE NULL,
            subscription_end DATE NULL,
            activation_expiry DATE NULL,
            max_students INT DEFAULT 100,
            max_teachers INT DEFAULT 10,
            max_classes INT DEFAULT 10,
            is_active BOOLEAN DEFAULT 1,
            is_activated BOOLEAN DEFAULT 0,
            activated_at TIMESTAMP NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            created_by INT NULL,
            FOREIGN KEY (created_by) REFERENCES superadmin_users(id)
        )
    ");
    echo "✅ schools table created<br>";
    
    // Create subscription_plans table
    echo "Creating subscription_plans table...<br>";
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS subscription_plans (
            id INT PRIMARY KEY AUTO_INCREMENT,
            plan_name VARCHAR(50) NOT NULL,
            plan_code VARCHAR(20) UNIQUE NOT NULL,
            monthly_price DECIMAL(10,2) NOT NULL,
            max_students INT NOT NULL,
            max_teachers INT NOT NULL,
            max_classes INT NOT NULL,
            features VARCHAR(500) NULL,
            is_active BOOLEAN DEFAULT 1,
            display_order INT DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )
    ");
    echo "✅ subscription_plans table created<br>";
    
    // Create activity_logs table
    echo "Creating activity_logs table...<br>";
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS activity_logs (
            id INT PRIMARY KEY AUTO_INCREMENT,
            user_id INT NULL,
            school_id INT NULL,
            action VARCHAR(100) NOT NULL,
            description TEXT,
            ip_address VARCHAR(45),
            user_agent TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES superadmin_users(id),
            FOREIGN KEY (school_id) REFERENCES schools(id)
        )
    ");
    echo "✅ activity_logs table created<br><br>";
    
    // Insert default superadmin user
    echo "Creating default superadmin user...<br>";
    $default_password = password_hash('admin123', PASSWORD_BCRYPT);
    $stmt = $pdo->prepare("
        INSERT IGNORE INTO superadmin_users (username, password, full_name, email) 
        VALUES ('superadmin', ?, 'Super Administrator', 'admin@schoolsms.com')
    ");
    $stmt->execute([$default_password]);
    echo "✅ Default superadmin created (username: superadmin, password: admin123)<br><br>";
    
    // Insert subscription plans
    echo "Creating subscription plans...<br>";
    $plans = [
        ['Basic', 'BASIC', 2000, 100, 10, 10, 'Basic features for small schools', 1],
        ['Standard', 'STANDARD', 5000, 500, 50, 30, 'Standard features for medium schools', 2],
        ['Premium', 'PREMIUM', 10000, 1000, 100, 50, 'Premium features for large schools', 3],
        ['Enterprise', 'ENTERPRISE', 20000, 999999, 999999, 999999, 'Unlimited access for enterprise schools', 4]
    ];
    
    $stmt = $pdo->prepare("
        INSERT IGNORE INTO subscription_plans 
        (plan_name, plan_code, monthly_price, max_students, max_teachers, max_classes, features, display_order) 
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ");
    
    foreach ($plans as $plan) {
        $stmt->execute($plan);
    }
    echo "✅ Subscription plans created<br><br>";
    
    echo "<div style='background: #e8f5e9; padding: 20px; border-radius: 8px; border-left: 4px solid #4caf50;'>";
    echo "<h3 style='color: #2e7d32; margin: 0 0 16px 0;'>🎉 SuperAdmin Database Setup Complete!</h3>";
    echo "<p style='margin: 0 0 8px 0;'><strong>Database:</strong> superadminapi</p>";
    echo "<p style='margin: 0 0 8px 0;'><strong>Login URL:</strong> <a href='login.php'>superadmin/login.php</a></p>";
    echo "<p style='margin: 0 0 8px 0;'><strong>Username:</strong> superadmin</p>";
    echo "<p style='margin: 0 0 8px 0;'><strong>Password:</strong> admin123</p>";
    echo "<p style='margin: 16px 0 0 0; color: #d32f2f;'><strong>⚠️ IMPORTANT:</strong> Change the default password after first login!</p>";
    echo "</div>";
    
    echo "<br><a href='login.php' style='display: inline-block; padding: 12px 24px; background: #1976d2; color: white; text-decoration: none; border-radius: 4px; font-weight: 500;'>Go to SuperAdmin Login</a>";
    
} catch (PDOException $e) {
    echo "<div style='background: #ffebee; padding: 20px; border-radius: 8px; border-left: 4px solid #f44336;'>";
    echo "<h3 style='color: #c62828; margin: 0 0 8px 0;'>❌ Error</h3>";
    echo "<p style='margin: 0;'>" . $e->getMessage() . "</p>";
    echo "</div>";
}
?>
