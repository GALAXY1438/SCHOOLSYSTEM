<?php
/**
 * Setup Schools Table
 * Run this once to create the schools table
 */

require_once 'config/database.php';

try {
    $db = (new SuperAdminDatabase())->connect();
    
    // Create schools table
    $sql = "CREATE TABLE IF NOT EXISTS schools (
        id INT AUTO_INCREMENT PRIMARY KEY,
        school_name VARCHAR(255) NOT NULL,
        subdomain VARCHAR(100) NOT NULL UNIQUE,
        db_name VARCHAR(100) NOT NULL,
        db_host VARCHAR(100) NOT NULL DEFAULT 'localhost',
        db_user VARCHAR(100) NOT NULL,
        db_password VARCHAR(255) DEFAULT NULL,
        contact_email VARCHAR(255) NOT NULL,
        contact_phone VARCHAR(20) NOT NULL,
        admin_username VARCHAR(100) NOT NULL,
        admin_password VARCHAR(255) NOT NULL,
        api_key VARCHAR(64) NOT NULL UNIQUE,
        is_active TINYINT(1) DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_subdomain (subdomain),
        INDEX idx_api_key (api_key),
        INDEX idx_is_active (is_active)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    
    $db->exec($sql);
    
    echo "✓ Schools table created successfully!\n";
    echo "\nTable Structure:\n";
    echo "- id: Primary key\n";
    echo "- school_name: Name of the school\n";
    echo "- subdomain: Subdomain for the school (e.g., 'greenvalley')\n";
    echo "- db_name: Database name for the school\n";
    echo "- db_host: Database host (default: localhost)\n";
    echo "- db_user: Database username\n";
    echo "- db_password: Database password\n";
    echo "- contact_email: School contact email\n";
    echo "- contact_phone: School contact phone\n";
    echo "- admin_username: School admin username\n";
    echo "- admin_password: School admin password (hashed)\n";
    echo "- api_key: Unique API key for the school\n";
    echo "- is_active: Whether the school is active (1) or deactivated (0)\n";
    echo "- created_at: Record creation timestamp\n";
    echo "- updated_at: Last update timestamp\n";
    
    echo "\n✓ Setup completed successfully!\n";
    echo "\nNext steps:\n";
    echo "1. Login to super admin portal\n";
    echo "2. Navigate to Schools API menu\n";
    echo "3. Register new schools\n";
    echo "4. Activate/Deactivate schools as needed\n";
    
} catch (PDOException $e) {
    echo "✗ Error creating table: " . $e->getMessage() . "\n";
    exit(1);
}
