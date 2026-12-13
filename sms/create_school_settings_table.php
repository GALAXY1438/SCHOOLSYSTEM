<?php
require_once 'config/database.php';

$db = (new Database())->connect();

try {
    // Create school_settings table
    $sql = "CREATE TABLE IF NOT EXISTS school_settings (
        id INT AUTO_INCREMENT PRIMARY KEY,
        school_name VARCHAR(255) NOT NULL,
        school_motto VARCHAR(255),
        school_email VARCHAR(100),
        school_phone VARCHAR(50),
        school_mobile VARCHAR(50),
        school_address TEXT,
        school_website VARCHAR(255),
        school_logo VARCHAR(255),
        school_signature VARCHAR(255),
        principal_name VARCHAR(255),
        principal_signature VARCHAR(255),
        deputy_principal_name VARCHAR(255),
        academic_year VARCHAR(50),
        current_term VARCHAR(50),
        currency VARCHAR(10) DEFAULT 'KES',
        timezone VARCHAR(50) DEFAULT 'Africa/Nairobi',
        date_format VARCHAR(20) DEFAULT 'Y-m-d',
        time_format VARCHAR(20) DEFAULT 'H:i:s',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    
    $db->exec($sql);
    
    // Check if settings exist, if not insert default
    $stmt = $db->query("SELECT COUNT(*) FROM school_settings");
    $count = $stmt->fetchColumn();
    
    if ($count == 0) {
        $insert = "INSERT INTO school_settings (
            school_name, 
            school_motto, 
            school_email, 
            school_phone,
            school_address,
            academic_year,
            current_term,
            currency,
            timezone
        ) VALUES (
            'Your School Name',
            'Excellence in Education',
            'info@yourschool.ac.ke',
            '+254700000000',
            'P.O. Box 1234, Nairobi, Kenya',
            '2026',
            'Term 1',
            'KES',
            'Africa/Nairobi'
        )";
        $db->exec($insert);
        echo "✅ School settings table created and initialized with default values!<br>";
    } else {
        echo "✅ School settings table created successfully!<br>";
    }
    
    echo "You can now configure your school settings.<br>";
    echo "<a href='school_settings.php' style='display: inline-block; margin-top: 10px; padding: 10px 20px; background: #1976d2; color: white; text-decoration: none; border-radius: 4px;'>Go to School Settings</a>";
    
} catch (PDOException $e) {
    echo "❌ Error creating school settings table: " . $e->getMessage();
}
?>
