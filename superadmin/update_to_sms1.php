<?php
/**
 * Update Database Name to sms1
 */
require_once 'config/database.php';

echo "<h2>🔧 Updating Database Name to sms1</h2>";
echo "<hr>";

try {
    $db = (new SuperAdminDatabase())->connect();
    
    // Show current schools
    echo "<h3>Current Schools:</h3>";
    $stmt = $db->query("SELECT id, school_name, database_name, activation_key, is_activated FROM schools");
    $schools = $stmt->fetchAll();
    
    if (empty($schools)) {
        echo "<p style='color: orange;'>⚠️ No schools found</p>";
        echo "<p><a href='import_existing_school.php'>Import School</a></p>";
        exit;
    }
    
    echo "<table border='1' cellpadding='10' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr style='background: #f5f5f5;'><th>ID</th><th>School Name</th><th>Database</th><th>Activation Key</th><th>Status</th></tr>";
    foreach ($schools as $school) {
        echo "<tr>";
        echo "<td>{$school['id']}</td>";
        echo "<td>{$school['school_name']}</td>";
        echo "<td><code>{$school['database_name']}</code></td>";
        echo "<td><code style='background: #fff3e0; padding: 6px; color: #ff9800;'>{$school['activation_key']}</code></td>";
        echo "<td>" . ($school['is_activated'] ? '✅ Activated' : '❌ Pending') . "</td>";
        echo "</tr>";
    }
    echo "</table>";
    
    echo "<hr>";
    
    // Update all schools to use sms1
    echo "<h3>Updating to sms1...</h3>";
    $stmt = $db->prepare("UPDATE schools SET database_name = 'sms1' WHERE database_name != 'sms1'");
    $stmt->execute();
    $affected = $stmt->rowCount();
    
    if ($affected > 0) {
        echo "<p style='color: green;'>✅ Updated {$affected} school(s) to use database 'sms1'</p>";
    } else {
        echo "<p style='color: green;'>✅ All schools already using 'sms1'</p>";
    }
    
    // Show updated schools
    echo "<h3>Updated Schools:</h3>";
    $stmt = $db->query("SELECT id, school_name, database_name, activation_key, is_activated FROM schools");
    $schools = $stmt->fetchAll();
    
    echo "<table border='1' cellpadding='10' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr style='background: #f5f5f5;'><th>ID</th><th>School Name</th><th>Database</th><th>Activation Key</th><th>Status</th></tr>";
    foreach ($schools as $school) {
        echo "<tr>";
        echo "<td>{$school['id']}</td>";
        echo "<td>{$school['school_name']}</td>";
        echo "<td><code style='background: #e8f5e9; padding: 6px; font-weight: bold;'>{$school['database_name']}</code></td>";
        echo "<td><code style='background: #fff3e0; padding: 8px; color: #ff9800; font-weight: bold; font-size: 14px;'>{$school['activation_key']}</code></td>";
        echo "<td>" . ($school['is_activated'] ? '✅ Activated' : '❌ Pending') . "</td>";
        echo "</tr>";
    }
    echo "</table>";
    
    echo "<hr>";
    echo "<div style='background: #e3f2fd; padding: 24px; border-radius: 8px; border-left: 4px solid #2196f3; margin: 24px 0;'>";
    echo "<h3 style='margin-top: 0;'>✅ All Set! Now Test:</h3>";
    echo "<ol style='line-height: 2;'>";
    echo "<li><strong>Test Activation:</strong> <a href='../sms/test_activation.php' target='_blank'>sms/test_activation.php</a></li>";
    echo "<li><strong>View Dashboard:</strong> <a href='../sms/super_admin_dashboard.php' target='_blank'>sms/super_admin_dashboard.php</a></li>";
    echo "<li><strong>You should see the activation overlay</strong></li>";
    echo "<li><strong>Copy the activation key above and use it to activate</strong></li>";
    echo "</ol>";
    echo "</div>";
    
    echo "<a href='schools.php' style='display: inline-block; padding: 12px 24px; background: #2196f3; color: white; text-decoration: none; border-radius: 4px; margin-right: 10px;'>View All Schools</a>";
    echo "<a href='../sms/test_activation.php' style='display: inline-block; padding: 12px 24px; background: #4caf50; color: white; text-decoration: none; border-radius: 4px; margin-right: 10px;'>Test Activation</a>";
    echo "<a href='../sms/super_admin_dashboard.php' style='display: inline-block; padding: 12px 24px; background: #ff9800; color: white; text-decoration: none; border-radius: 4px;'>Go to Dashboard</a>";
    
} catch (Exception $e) {
    echo "<p style='color: red;'>❌ Error: " . $e->getMessage() . "</p>";
}
?>

<style>
    body { font-family: Arial, sans-serif; padding: 20px; max-width: 1200px; margin: 0 auto; }
    h2, h3 { color: #2196f3; }
    hr { margin: 20px 0; border: none; border-top: 2px solid #e0e0e0; }
    table { margin-top: 16px; width: 100%; }
    code { background: #f5f5f5; padding: 4px 8px; border-radius: 3px; font-family: monospace; }
    ol { padding-left: 24px; }
</style>
