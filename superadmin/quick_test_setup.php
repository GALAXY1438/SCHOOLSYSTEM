<?php
/**
 * Quick Test Setup
 * Automatically creates a test school for testing
 */

require_once 'config/database.php';

try {
    $db = (new SuperAdminDatabase())->connect();
    
    echo "<h2>Quick Test Setup</h2>";
    echo "<hr>";
    
    // Check if test school already exists
    $stmt = $db->query("SELECT * FROM schools WHERE subdomain = 'testschool' LIMIT 1");
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($existing) {
        echo "<div style='background: #fff3cd; padding: 20px; border-radius: 8px; border-left: 4px solid #ff9800; margin-bottom: 20px;'>";
        echo "<h3 style='margin: 0 0 10px 0; color: #e65100;'>⚠️ Test School Already Exists</h3>";
        echo "<p style='margin: 0; color: #e65100;'>A test school is already registered. Here are the details:</p>";
        echo "</div>";
        
        echo "<div style='background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.1);'>";
        echo "<h3>Test School Details:</h3>";
        echo "<table style='width: 100%; border-collapse: collapse;'>";
        echo "<tr><td style='padding: 10px; border-bottom: 1px solid #e0e0e0;'><strong>School Name:</strong></td><td style='padding: 10px; border-bottom: 1px solid #e0e0e0;'>{$existing['school_name']}</td></tr>";
        echo "<tr><td style='padding: 10px; border-bottom: 1px solid #e0e0e0;'><strong>Subdomain:</strong></td><td style='padding: 10px; border-bottom: 1px solid #e0e0e0;'>{$existing['subdomain']}.yourdomain.com</td></tr>";
        echo "<tr><td style='padding: 10px; border-bottom: 1px solid #e0e0e0;'><strong>Database:</strong></td><td style='padding: 10px; border-bottom: 1px solid #e0e0e0;'>{$existing['db_name']}</td></tr>";
        echo "<tr><td style='padding: 10px; border-bottom: 1px solid #e0e0e0;'><strong>Admin Username:</strong></td><td style='padding: 10px; border-bottom: 1px solid #e0e0e0;'>{$existing['admin_username']}</td></tr>";
        echo "<tr><td style='padding: 10px; border-bottom: 1px solid #e0e0e0;'><strong>API Key:</strong></td><td style='padding: 10px; border-bottom: 1px solid #e0e0e0;'><code style='background: #f5f5f5; padding: 8px; border-radius: 4px; display: block; word-break: break-all;'>{$existing['api_key']}</code></td></tr>";
        echo "<tr><td style='padding: 10px; border-bottom: 1px solid #e0e0e0;'><strong>Status:</strong></td><td style='padding: 10px; border-bottom: 1px solid #e0e0e0;'>" . ($existing['is_active'] ? '<span style="color: #4caf50;">✓ Active</span>' : '<span style="color: #f44336;">✗ Inactive</span>') . "</td></tr>";
        echo "</table>";
        echo "</div>";
        
        $api_key = $existing['api_key'];
        
    } else {
        // Create test school
        $school_name = 'Test High School';
        $subdomain = 'testschool';
        $db_name = 'test_sms';
        $db_host = 'localhost';
        $db_user = 'root';
        $db_password = '';
        $contact_email = 'admin@testschool.com';
        $contact_phone = '0712345678';
        $admin_username = 'admin';
        $admin_password = password_hash('test123', PASSWORD_DEFAULT);
        $api_key = bin2hex(random_bytes(32));
        
        $stmt = $db->prepare("
            INSERT INTO schools 
            (school_name, subdomain, db_name, db_host, db_user, db_password, 
             contact_email, contact_phone, admin_username, admin_password, 
             api_key, is_active, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, NOW())
        ");
        $stmt->execute([
            $school_name, $subdomain, $db_name, $db_host, $db_user, $db_password,
            $contact_email, $contact_phone, $admin_username, $admin_password, $api_key
        ]);
        
        echo "<div style='background: #e8f5e9; padding: 20px; border-radius: 8px; border-left: 4px solid #4caf50; margin-bottom: 20px;'>";
        echo "<h3 style='margin: 0 0 10px 0; color: #2e7d32;'>✓ Test School Created Successfully!</h3>";
        echo "<p style='margin: 0; color: #2e7d32;'>A test school has been registered with the following details:</p>";
        echo "</div>";
        
        echo "<div style='background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.1);'>";
        echo "<h3>Test School Details:</h3>";
        echo "<table style='width: 100%; border-collapse: collapse;'>";
        echo "<tr><td style='padding: 10px; border-bottom: 1px solid #e0e0e0;'><strong>School Name:</strong></td><td style='padding: 10px; border-bottom: 1px solid #e0e0e0;'>{$school_name}</td></tr>";
        echo "<tr><td style='padding: 10px; border-bottom: 1px solid #e0e0e0;'><strong>Subdomain:</strong></td><td style='padding: 10px; border-bottom: 1px solid #e0e0e0;'>{$subdomain}.yourdomain.com</td></tr>";
        echo "<tr><td style='padding: 10px; border-bottom: 1px solid #e0e0e0;'><strong>Database:</strong></td><td style='padding: 10px; border-bottom: 1px solid #e0e0e0;'>{$db_name}</td></tr>";
        echo "<tr><td style='padding: 10px; border-bottom: 1px solid #e0e0e0;'><strong>Admin Username:</strong></td><td style='padding: 10px; border-bottom: 1px solid #e0e0e0;'>{$admin_username}</td></tr>";
        echo "<tr><td style='padding: 10px; border-bottom: 1px solid #e0e0e0;'><strong>Admin Password:</strong></td><td style='padding: 10px; border-bottom: 1px solid #e0e0e0;'>test123</td></tr>";
        echo "<tr><td style='padding: 10px; border-bottom: 1px solid #e0e0e0;'><strong>API Key:</strong></td><td style='padding: 10px; border-bottom: 1px solid #e0e0e0;'><code style='background: #f5f5f5; padding: 8px; border-radius: 4px; display: block; word-break: break-all;'>{$api_key}</code></td></tr>";
        echo "<tr><td style='padding: 10px; border-bottom: 1px solid #e0e0e0;'><strong>Status:</strong></td><td style='padding: 10px; border-bottom: 1px solid #e0e0e0;'><span style='color: #4caf50;'>✓ Active</span></td></tr>";
        echo "</table>";
        echo "</div>";
    }
    
    // Testing links
    echo "<div style='background: #e3f2fd; padding: 20px; border-radius: 8px; margin-top: 20px; border-left: 4px solid #2196f3;'>";
    echo "<h3 style='margin: 0 0 15px 0; color: #1976d2;'>🧪 Quick Testing Links</h3>";
    echo "<div style='display: grid; gap: 10px;'>";
    
    $test_api_url = "http://localhost/Humanresourse/superadmin/api/test_activation_locally.php?api_key={$api_key}";
    $test_portal_url = "http://localhost/Humanresourse/test_school/index.php?api_key={$api_key}";
    $schools_api_url = "http://localhost/Humanresourse/superadmin/schools_api.php";
    
    echo "<a href='{$test_api_url}' target='_blank' style='display: block; padding: 12px 16px; background: white; color: #1976d2; text-decoration: none; border-radius: 4px; font-weight: 500;'>1. Test Activation API →</a>";
    echo "<a href='{$test_portal_url}' target='_blank' style='display: block; padding: 12px 16px; background: white; color: #1976d2; text-decoration: none; border-radius: 4px; font-weight: 500;'>2. Test School Portal →</a>";
    echo "<a href='{$schools_api_url}' target='_blank' style='display: block; padding: 12px 16px; background: white; color: #1976d2; text-decoration: none; border-radius: 4px; font-weight: 500;'>3. Manage Schools →</a>";
    echo "</div>";
    echo "</div>";
    
    echo "<div style='background: #fff3cd; padding: 20px; border-radius: 8px; margin-top: 20px; border-left: 4px solid #ff9800;'>";
    echo "<h3 style='margin: 0 0 15px 0; color: #e65100;'>📋 Testing Steps</h3>";
    echo "<ol style='color: #e65100; line-height: 1.8; margin: 0;'>";
    echo "<li>Click 'Test School Portal' above - you should see an active portal</li>";
    echo "<li>Go to 'Manage Schools' and click 'Deactivate' for Test High School</li>";
    echo "<li>Refresh the Test School Portal - you should see a blocking screen</li>";
    echo "<li>Go back and click 'Activate' again</li>";
    echo "<li>Refresh the portal - it should be active again</li>";
    echo "</ol>";
    echo "</div>";
    
} catch (Exception $e) {
    echo "<div style='background: #ffebee; padding: 20px; border-radius: 8px; border-left: 4px solid #f44336;'>";
    echo "<h3 style='margin: 0 0 10px 0; color: #c62828;'>✗ Error</h3>";
    echo "<p style='margin: 0; color: #c62828;'>" . htmlspecialchars($e->getMessage()) . "</p>";
    echo "</div>";
}
?>
