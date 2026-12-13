<?php
/**
 * Register MainSchool Template in SuperAdmin
 */
require_once 'config/database.php';

echo "<h2>📝 Registering MainSchool Template</h2>";
echo "<hr>";

try {
    $db = (new SuperAdminDatabase())->connect();
    
    // Check if mainschool already exists
    $stmt = $db->prepare("SELECT * FROM schools WHERE database_name = ?");
    $stmt->execute(['mainschool']);
    $existing = $stmt->fetch();
    
    if ($existing) {
        echo "<p style='color: orange;'>⚠️ MainSchool already registered!</p>";
        echo "<h3>Existing MainSchool:</h3>";
        echo "<table border='1' cellpadding='10' style='border-collapse: collapse; width: 100%;'>";
        echo "<tr><th>Field</th><th>Value</th></tr>";
        echo "<tr><td><strong>School Name</strong></td><td>{$existing['school_name']}</td></tr>";
        echo "<tr><td><strong>Database</strong></td><td><code>{$existing['database_name']}</code></td></tr>";
        echo "<tr><td><strong>Activation Key</strong></td><td><code style='background: #fff3e0; padding: 8px; color: #ff9800; font-weight: bold; font-size: 16px;'>{$existing['activation_key']}</code></td></tr>";
        echo "<tr><td><strong>Status</strong></td><td>" . ($existing['is_activated'] ? '✅ Activated' : '❌ Not Activated') . "</td></tr>";
        echo "</table>";
        
        echo "<hr>";
        echo "<form method='POST'>";
        echo "<input type='hidden' name='action' value='regenerate'>";
        echo "<button type='submit' style='padding: 12px 24px; background: #ff9800; color: white; border: none; border-radius: 4px; cursor: pointer; margin-right: 10px;'>Regenerate Activation Key</button>";
        echo "</form>";
        
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && $_POST['action'] === 'regenerate') {
            // Generate new key
            $activation_key = strtoupper(sprintf(
                '%04X-%04X-%04X-%04X',
                mt_rand(0, 0xFFFF),
                mt_rand(0, 0xFFFF),
                mt_rand(0, 0xFFFF),
                mt_rand(0, 0xFFFF)
            ));
            
            $activation_expiry = date('Y-m-d H:i:s', strtotime('+365 days'));
            
            $stmt = $db->prepare("UPDATE schools SET activation_key = ?, activation_expiry = ?, is_activated = 0, activated_at = NULL WHERE id = ?");
            $stmt->execute([$activation_key, $activation_expiry, $existing['id']]);
            
            echo "<hr>";
            echo "<div style='background: #e8f5e9; padding: 24px; border-radius: 8px; border-left: 4px solid #4caf50;'>";
            echo "<h3 style='margin-top: 0;'>✅ New Activation Key Generated!</h3>";
            echo "<div style='background: #fff3e0; padding: 16px; border-radius: 8px; text-align: center; font-size: 24px; font-weight: bold; color: #ff9800; letter-spacing: 4px; font-family: monospace; margin: 16px 0;'>";
            echo $activation_key;
            echo "</div>";
            echo "<p>Expires: {$activation_expiry}</p>";
            echo "</div>";
        }
        
    } else {
        // Generate activation key
        $activation_key = strtoupper(sprintf(
            '%04X-%04X-%04X-%04X',
            mt_rand(0, 0xFFFF),
            mt_rand(0, 0xFFFF),
            mt_rand(0, 0xFFFF),
            mt_rand(0, 0xFFFF)
        ));
        
        $activation_expiry = date('Y-m-d H:i:s', strtotime('+365 days'));
        
        // Register mainschool
        $school_data = [
            'school_name' => 'MainSchool Template',
            'school_code' => 'TEMPLATE',
            'activation_key' => $activation_key,
            'database_name' => 'mainschool',
            'contact_person' => 'Administrator',
            'email' => 'admin@mainschool.com',
            'phone' => '0706039116',
            'address' => 'Template School - Copy to create new schools',
            'subscription_plan' => 'premium',
            'subscription_status' => 'active',
            'subscription_start' => date('Y-m-d'),
            'subscription_end' => date('Y-m-d', strtotime('+365 days')),
            'activation_expiry' => $activation_expiry,
            'max_students' => 1000,
            'max_teachers' => 100,
            'max_classes' => 50,
            'is_active' => 1,
            'is_activated' => 0,
            'activated_at' => null
        ];
        
        $stmt = $db->prepare("
            INSERT INTO schools (
                school_name, school_code, activation_key, database_name,
                contact_person, email, phone, address,
                subscription_plan, subscription_status, subscription_start, subscription_end,
                activation_expiry, max_students, max_teachers, max_classes,
                is_active, is_activated, activated_at, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        
        $stmt->execute([
            $school_data['school_name'],
            $school_data['school_code'],
            $school_data['activation_key'],
            $school_data['database_name'],
            $school_data['contact_person'],
            $school_data['email'],
            $school_data['phone'],
            $school_data['address'],
            $school_data['subscription_plan'],
            $school_data['subscription_status'],
            $school_data['subscription_start'],
            $school_data['subscription_end'],
            $school_data['activation_expiry'],
            $school_data['max_students'],
            $school_data['max_teachers'],
            $school_data['max_classes'],
            $school_data['is_active'],
            $school_data['is_activated'],
            $school_data['activated_at']
        ]);
        
        echo "<h3 style='color: green;'>✅ MainSchool Template Registered!</h3>";
        
        echo "<div style='background: #e8f5e9; padding: 24px; border-radius: 8px; margin: 24px 0; border-left: 4px solid #4caf50;'>";
        echo "<h3 style='margin-top: 0;'>📋 School Details:</h3>";
        echo "<table style='width: 100%;'>";
        echo "<tr><td><strong>School Name:</strong></td><td>{$school_data['school_name']}</td></tr>";
        echo "<tr><td><strong>School Code:</strong></td><td>{$school_data['school_code']}</td></tr>";
        echo "<tr><td><strong>Database:</strong></td><td><code>{$school_data['database_name']}</code></td></tr>";
        echo "<tr><td><strong>Subscription Plan:</strong></td><td>" . strtoupper($school_data['subscription_plan']) . "</td></tr>";
        echo "</table>";
        echo "</div>";
        
        echo "<div style='background: #fff3e0; padding: 24px; border-radius: 8px; margin: 24px 0; border-left: 4px solid #ff9800;'>";
        echo "<h3 style='margin-top: 0;'>🔑 Activation Key:</h3>";
        echo "<div style='background: white; padding: 16px; border-radius: 4px; font-size: 24px; font-weight: bold; text-align: center; letter-spacing: 4px; font-family: monospace; color: #ff9800;'>";
        echo $activation_key;
        echo "</div>";
        echo "<p style='margin: 16px 0 0 0; font-size: 14px; color: #5f6368;'>Use this key to activate MainSchool at: <code>http://localhost/schoolmanagementsystem/mainschool/activate_school.php</code></p>";
        echo "<p style='margin: 8px 0 0 0; font-size: 14px; color: #5f6368;'><strong>Expires:</strong> {$activation_expiry}</p>";
        echo "</div>";
    }
    
    echo "<hr>";
    echo "<h3>📊 All Registered Schools:</h3>";
    $stmt = $db->query("SELECT * FROM schools ORDER BY created_at ASC");
    $schools = $stmt->fetchAll();
    
    echo "<table border='1' cellpadding='10' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr style='background: #f5f5f5;'><th>ID</th><th>School Name</th><th>Code</th><th>Database</th><th>Activation Key</th><th>Status</th></tr>";
    foreach ($schools as $school) {
        echo "<tr>";
        echo "<td>{$school['id']}</td>";
        echo "<td>{$school['school_name']}</td>";
        echo "<td><code>{$school['school_code']}</code></td>";
        echo "<td><code>{$school['database_name']}</code></td>";
        echo "<td><code style='background: #fff3e0; padding: 6px; color: #ff9800; font-weight: bold;'>{$school['activation_key']}</code></td>";
        echo "<td>" . ($school['is_activated'] ? '✅ Activated' : '❌ Pending') . "</td>";
        echo "</tr>";
    }
    echo "</table>";
    
    echo "<hr>";
    echo "<div style='margin-top: 24px;'>";
    echo "<a href='schools.php' style='display: inline-block; padding: 12px 24px; background: #2196f3; color: white; text-decoration: none; border-radius: 4px; margin-right: 10px;'>View All Schools</a>";
    echo "<a href='../mainschool/super_admin_dashboard.php' style='display: inline-block; padding: 12px 24px; background: #4caf50; color: white; text-decoration: none; border-radius: 4px; margin-right: 10px;'>Test MainSchool</a>";
    echo "<a href='../sms/super_admin_dashboard.php' style='display: inline-block; padding: 12px 24px; background: #ff9800; color: white; text-decoration: none; border-radius: 4px;'>Test SMS</a>";
    echo "</div>";
    
} catch (Exception $e) {
    echo "<p style='color: red;'>❌ Error: " . $e->getMessage() . "</p>";
}
?>

<style>
    body { font-family: Arial, sans-serif; padding: 20px; max-width: 1200px; margin: 0 auto; }
    h2, h3 { color: #2196f3; }
    hr { margin: 20px 0; border: none; border-top: 2px solid #e0e0e0; }
    table { margin-top: 16px; }
    code { background: #f5f5f5; padding: 4px 8px; border-radius: 3px; font-family: monospace; }
</style>
