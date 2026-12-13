<?php
/**
 * Import Existing School from SMS Folder
 * This script imports your existing school (sms folder) into the SuperAdmin database
 */
require_once 'config/database.php';

echo "<h2>📥 Importing Existing School</h2>";
echo "<hr>";

try {
    $db = (new SuperAdminDatabase())->connect();
    
    // Check if school already exists
    $stmt = $db->prepare("SELECT * FROM schools WHERE database_name = ?");
    $stmt->execute(['sms1']);
    $existing = $stmt->fetch();
    
    if ($existing) {
        echo "<p style='color: orange;'>⚠️ School with database 'sms1' already exists!</p>";
        echo "<h3>Existing School Details:</h3>";
        echo "<table border='1' cellpadding='10' style='border-collapse: collapse; width: 100%;'>";
        echo "<tr><th>Field</th><th>Value</th></tr>";
        foreach ($existing as $key => $value) {
            if (!is_numeric($key)) {
                echo "<tr><td><strong>{$key}</strong></td><td>" . htmlspecialchars($value ?? 'NULL') . "</td></tr>";
            }
        }
        echo "</table>";
        
        echo "<br><br>";
        echo "<form method='POST' style='display: inline;'>";
        echo "<input type='hidden' name='action' value='update'>";
        echo "<button type='submit' style='padding: 12px 24px; background: #ff9800; color: white; border: none; border-radius: 4px; cursor: pointer; font-size: 14px;'>Update Existing School</button>";
        echo "</form>";
        echo " ";
        echo "<form method='POST' style='display: inline;'>";
        echo "<input type='hidden' name='action' value='delete'>";
        echo "<button type='submit' style='padding: 12px 24px; background: #f44336; color: white; border: none; border-radius: 4px; cursor: pointer; font-size: 14px;' onclick='return confirm(\"Are you sure you want to delete and recreate?\")'>Delete & Recreate</button>";
        echo "</form>";
        
    } else {
        echo "<p style='color: green;'>✅ No existing school found. Ready to import!</p>";
        echo "<form method='POST'>";
        echo "<input type='hidden' name='action' value='import'>";
        echo "<button type='submit' style='padding: 12px 24px; background: #4caf50; color: white; border: none; border-radius: 4px; cursor: pointer; font-size: 14px;'>Import School Now</button>";
        echo "</form>";
    }
    
    // Handle form submission
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
        echo "<hr>";
        
        if ($_POST['action'] === 'delete') {
            $stmt = $db->prepare("DELETE FROM schools WHERE database_name = ?");
            $stmt->execute(['sms1']);
            echo "<p style='color: green;'>✅ Existing school deleted!</p>";
            echo "<p><a href='import_existing_school.php'>Click here to import fresh</a></p>";
            exit;
        }
        
        if ($_POST['action'] === 'import' || $_POST['action'] === 'update') {
            // Generate activation key
            $activation_key = strtoupper(sprintf(
                '%04X-%04X-%04X-%04X',
                mt_rand(0, 0xFFFF),
                mt_rand(0, 0xFFFF),
                mt_rand(0, 0xFFFF),
                mt_rand(0, 0xFFFF)
            ));
            
            // Set activation expiry (365 days from now)
            $activation_expiry = date('Y-m-d H:i:s', strtotime('+365 days'));
            
            // School details
            $school_data = [
                'school_name' => 'Main School',
                'school_code' => 'MAIN001',
                'activation_key' => $activation_key,
                'database_name' => 'sms1',
                'contact_person' => 'Administrator',
                'email' => 'admin@mainschool.com',
                'phone' => '0706039116',
                'address' => 'Main School Address',
                'subscription_plan' => 'premium',
                'subscription_status' => 'active',
                'subscription_start' => date('Y-m-d'),
                'subscription_end' => date('Y-m-d', strtotime('+365 days')),
                'activation_expiry' => $activation_expiry,
                'max_students' => 1000,
                'max_teachers' => 100,
                'max_classes' => 50,
                'is_active' => 1,
                'is_activated' => 0, // Not activated yet - needs activation key
                'activated_at' => null
            ];
            
            if ($_POST['action'] === 'update') {
                // Update existing school
                $stmt = $db->prepare("
                    UPDATE schools SET
                        school_name = ?,
                        school_code = ?,
                        activation_key = ?,
                        contact_person = ?,
                        email = ?,
                        phone = ?,
                        address = ?,
                        subscription_plan = ?,
                        subscription_status = ?,
                        subscription_start = ?,
                        subscription_end = ?,
                        activation_expiry = ?,
                        max_students = ?,
                        max_teachers = ?,
                        max_classes = ?,
                        is_active = ?
                    WHERE database_name = ?
                ");
                $stmt->execute([
                    $school_data['school_name'],
                    $school_data['school_code'],
                    $school_data['activation_key'],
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
                    $school_data['database_name']
                ]);
                echo "<h3 style='color: green;'>✅ School Updated Successfully!</h3>";
            } else {
                // Insert new school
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
                echo "<h3 style='color: green;'>✅ School Imported Successfully!</h3>";
            }
            
            echo "<div style='background: #e8f5e9; padding: 24px; border-radius: 8px; margin: 24px 0; border-left: 4px solid #4caf50;'>";
            echo "<h3 style='margin-top: 0;'>📋 School Details:</h3>";
            echo "<table style='width: 100%;'>";
            echo "<tr><td><strong>School Name:</strong></td><td>{$school_data['school_name']}</td></tr>";
            echo "<tr><td><strong>School Code:</strong></td><td>{$school_data['school_code']}</td></tr>";
            echo "<tr><td><strong>Database:</strong></td><td>{$school_data['database_name']}</td></tr>";
            echo "<tr><td><strong>Subscription Plan:</strong></td><td>" . strtoupper($school_data['subscription_plan']) . "</td></tr>";
            echo "<tr><td><strong>Max Students:</strong></td><td>{$school_data['max_students']}</td></tr>";
            echo "<tr><td><strong>Max Teachers:</strong></td><td>{$school_data['max_teachers']}</td></tr>";
            echo "<tr><td><strong>Max Classes:</strong></td><td>{$school_data['max_classes']}</td></tr>";
            echo "</table>";
            echo "</div>";
            
            echo "<div style='background: #fff3e0; padding: 24px; border-radius: 8px; margin: 24px 0; border-left: 4px solid #ff9800;'>";
            echo "<h3 style='margin-top: 0;'>🔑 Activation Key:</h3>";
            echo "<div style='background: white; padding: 16px; border-radius: 4px; font-size: 24px; font-weight: bold; text-align: center; letter-spacing: 4px; font-family: monospace; color: #ff9800;'>";
            echo $activation_key;
            echo "</div>";
            echo "<p style='margin: 16px 0 0 0; font-size: 14px; color: #5f6368;'>Copy this key and use it to activate the school at: <code>http://localhost/schoolmanagementsystem/sms/activate_school.php</code></p>";
            echo "<p style='margin: 8px 0 0 0; font-size: 14px; color: #5f6368;'><strong>Expires:</strong> {$activation_expiry}</p>";
            echo "</div>";
            
            echo "<div style='margin-top: 24px;'>";
            echo "<a href='schools.php' style='display: inline-block; padding: 12px 24px; background: #2196f3; color: white; text-decoration: none; border-radius: 4px; margin-right: 10px;'>View All Schools</a>";
            echo "<a href='../sms/activate_school.php' style='display: inline-block; padding: 12px 24px; background: #4caf50; color: white; text-decoration: none; border-radius: 4px;'>Activate School Now</a>";
            echo "</div>";
        }
    }
    
} catch (Exception $e) {
    echo "<p style='color: red;'>❌ Error: " . $e->getMessage() . "</p>";
    echo "<pre>" . $e->getTraceAsString() . "</pre>";
}
?>

<style>
    body { font-family: Arial, sans-serif; padding: 20px; max-width: 1000px; margin: 0 auto; }
    h2, h3 { color: #2196f3; }
    hr { margin: 20px 0; border: none; border-top: 2px solid #e0e0e0; }
    table { margin-top: 16px; }
    th, td { padding: 8px; text-align: left; }
    code { background: #f5f5f5; padding: 2px 6px; border-radius: 3px; font-family: monospace; }
</style>
