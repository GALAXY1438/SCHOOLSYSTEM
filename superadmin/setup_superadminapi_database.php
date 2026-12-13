<?php
/**
 * Setup SuperAdminAPI Database
 * Creates the superadminapi database and schools table
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);

$host = 'localhost';
$user = 'root';
$pass = '';
$source_db = 'sms1'; // Source database
$target_db = 'superadminapi'; // New database name

echo "<!DOCTYPE html>
<html>
<head>
    <title>SuperAdmin Database Setup</title>
    <style>
        body { font-family: Arial, sans-serif; padding: 40px; background: #f5f5f5; }
        .container { max-width: 800px; margin: 0 auto; background: white; padding: 30px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
        h1 { color: #333; }
        .success { color: #4caf50; padding: 10px; background: #e8f5e9; border-radius: 4px; margin: 10px 0; }
        .error { color: #f44336; padding: 10px; background: #ffebee; border-radius: 4px; margin: 10px 0; }
        .info { color: #2196f3; padding: 10px; background: #e3f2fd; border-radius: 4px; margin: 10px 0; }
        .step { margin: 20px 0; padding: 15px; background: #f9f9f9; border-left: 4px solid #2196f3; }
        code { background: #e0e0e0; padding: 2px 6px; border-radius: 3px; }
    </style>
</head>
<body>
<div class='container'>
<h1>🔧 SuperAdmin Database Setup</h1>";

try {
    // Connect to MySQL
    echo "<div class='step'><strong>Step 1:</strong> Connecting to MySQL...</div>";
    $conn = new mysqli($host, $user, $pass);
    
    if ($conn->connect_error) {
        throw new Exception("Connection failed: " . $conn->connect_error);
    }
    echo "<div class='success'>✓ Connected to MySQL successfully</div>";
    
    // Create superadminapi database
    echo "<div class='step'><strong>Step 2:</strong> Creating database 'superadminapi'...</div>";
    $conn->query("CREATE DATABASE IF NOT EXISTS `$target_db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    echo "<div class='success'>✓ Database 'superadminapi' created/verified</div>";
    
    // Select the new database
    $conn->select_db($target_db);
    
    // Create schools table
    echo "<div class='step'><strong>Step 3:</strong> Creating schools table...</div>";
    
    $createSchoolsTable = "
    CREATE TABLE IF NOT EXISTS `schools` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `school_name` varchar(255) NOT NULL,
        `subdomain` varchar(100) NOT NULL,
        `database_name` varchar(100) NOT NULL,
        `database_host` varchar(100) DEFAULT 'localhost',
        `database_user` varchar(100) DEFAULT 'root',
        `database_password` varchar(255) DEFAULT '',
        `contact_email` varchar(255) NOT NULL,
        `contact_phone` varchar(20) DEFAULT NULL,
        `admin_username` varchar(100) NOT NULL,
        `admin_password` varchar(255) DEFAULT NULL,
        `api_key` varchar(255) NOT NULL,
        `api_secret` varchar(255) DEFAULT NULL,
        `is_active` tinyint(1) DEFAULT 1,
        `registered_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `subdomain` (`subdomain`),
        UNIQUE KEY `api_key` (`api_key`),
        UNIQUE KEY `database_name` (`database_name`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";
    
    $conn->query($createSchoolsTable);
    echo "<div class='success'>✓ Schools table created</div>";
    
    // Check if sms1 database exists and has schools table
    echo "<div class='step'><strong>Step 4:</strong> Checking for existing schools data...</div>";
    
    $dbCheck = $conn->query("SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = '$source_db'");
    
    if ($dbCheck && $dbCheck->num_rows > 0) {
        // Check if schools table exists in sms1
        $tableCheck = $conn->query("SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = '$source_db' AND TABLE_NAME = 'schools'");
        
        if ($tableCheck && $tableCheck->num_rows > 0) {
            echo "<div class='info'>Found schools table in sms1, copying data...</div>";
            
            // Copy data from sms1.schools to superadminapi.schools
            $conn->query("INSERT IGNORE INTO `$target_db`.`schools` SELECT * FROM `$source_db`.`schools`");
            
            // Count schools
            $result = $conn->query("SELECT COUNT(*) as count FROM `$target_db`.`schools`");
            $row = $result->fetch_assoc();
            
            echo "<div class='success'>✓ Copied " . $row['count'] . " school(s) from sms1</div>";
        } else {
            echo "<div class='info'>No schools table found in sms1 - starting fresh</div>";
        }
    } else {
        echo "<div class='info'>sms1 database not found - starting fresh</div>";
    }
    
    // Show current schools
    echo "<div class='step'><strong>Step 5:</strong> Current registered schools...</div>";
    
    $result = $conn->query("SELECT school_name, subdomain, database_name, is_active, registered_at FROM schools ORDER BY id DESC");
    
    if ($result && $result->num_rows > 0) {
        echo "<table style='width: 100%; border-collapse: collapse; margin-top: 10px;'>";
        echo "<tr style='background: #f5f5f5;'>
                <th style='padding: 10px; border: 1px solid #ddd; text-align: left;'>School Name</th>
                <th style='padding: 10px; border: 1px solid #ddd; text-align: left;'>Subdomain</th>
                <th style='padding: 10px; border: 1px solid #ddd; text-align: left;'>Database</th>
                <th style='padding: 10px; border: 1px solid #ddd; text-align: center;'>Status</th>
                <th style='padding: 10px; border: 1px solid #ddd; text-align: left;'>Registered</th>
              </tr>";
        
        while ($row = $result->fetch_assoc()) {
            $status = $row['is_active'] ? "<span style='color: #4caf50;'>✓ Active</span>" : "<span style='color: #f44336;'>✗ Inactive</span>";
            echo "<tr>
                    <td style='padding: 10px; border: 1px solid #ddd;'>{$row['school_name']}</td>
                    <td style='padding: 10px; border: 1px solid #ddd;'>{$row['subdomain']}</td>
                    <td style='padding: 10px; border: 1px solid #ddd;'>{$row['database_name']}</td>
                    <td style='padding: 10px; border: 1px solid #ddd; text-align: center;'>$status</td>
                    <td style='padding: 10px; border: 1px solid #ddd;'>{$row['registered_at']}</td>
                  </tr>";
        }
        
        echo "</table>";
    } else {
        echo "<div class='info'>No schools registered yet</div>";
    }
    
    $conn->close();
    
    echo "<div class='success' style='font-size: 18px; margin-top: 30px;'>
        <strong>🎉 SuperAdmin database setup completed successfully!</strong>
    </div>";
    
    echo "<div class='info' style='margin-top: 20px;'>
        <strong>Next Steps:</strong><br>
        1. Go to <a href='schools_api.php'>Super Admin Portal</a> to manage schools<br>
        2. All school registrations will now use the 'superadminapi' database<br>
        3. Test the activation check at <a href='../test_school/test_api_connection.php'>Test API Connection</a>
    </div>";
    
} catch (Exception $e) {
    echo "<div class='error'><strong>Error:</strong> " . $e->getMessage() . "</div>";
}

echo "</div></body></html>";
?>
