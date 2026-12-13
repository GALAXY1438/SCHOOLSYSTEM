<?php
/**
 * Fix Database Name in Schools Table
 * Updates sms1 to kutus
 */
require_once 'config/database.php';

echo "<h2>🔧 Fixing Database Name</h2>";
echo "<hr>";

try {
    $db = (new SuperAdminDatabase())->connect();
    
    // Check current schools
    echo "<h3>Current Schools:</h3>";
    $stmt = $db->query("SELECT id, school_name, database_name, is_activated FROM schools");
    $schools = $stmt->fetchAll();
    
    if (empty($schools)) {
        echo "<p style='color: orange;'>⚠️ No schools found in database</p>";
        echo "<p>Please run: <a href='import_existing_school.php'>import_existing_school.php</a></p>";
        exit;
    }
    
    echo "<table border='1' cellpadding='10' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr style='background: #f5f5f5;'><th>ID</th><th>School Name</th><th>Database Name</th><th>Activated</th></tr>";
    foreach ($schools as $school) {
        echo "<tr>";
        echo "<td>{$school['id']}</td>";
        echo "<td>{$school['school_name']}</td>";
        echo "<td><code>{$school['database_name']}</code></td>";
        echo "<td>" . ($school['is_activated'] ? '✅ Yes' : '❌ No') . "</td>";
        echo "</tr>";
    }
    echo "</table>";
    
    echo "<hr>";
    
    // Check if we need to update
    $needs_update = false;
    foreach ($schools as $school) {
        if ($school['database_name'] === 'kutus') {
            $needs_update = true;
            break;
        }
    }
    
    if (!$needs_update) {
        echo "<p style='color: green;'>✅ All database names are correct!</p>";
        echo "<p>If you still don't see the activation overlay, check:</p>";
        echo "<ol>";
        echo "<li>Database name in <code>sms/config/database.php</code></li>";
        echo "<li>Run <code>sms/test_activation.php</code> to diagnose</li>";
        echo "</ol>";
        exit;
    }
    
    // Update database name
    echo "<h3>Updating Database Names:</h3>";
    $stmt = $db->prepare("UPDATE schools SET database_name = 'sms1' WHERE database_name = 'kutus'");
    $stmt->execute();
    $affected = $stmt->rowCount();
    
    echo "<p style='color: green;'>✅ Updated {$affected} school(s)</p>";
    
    // Show updated schools
    echo "<h3>Updated Schools:</h3>";
    $stmt = $db->query("SELECT id, school_name, database_name, activation_key, is_activated FROM schools");
    $schools = $stmt->fetchAll();
    
    echo "<table border='1' cellpadding='10' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr style='background: #f5f5f5;'><th>ID</th><th>School Name</th><th>Database Name</th><th>Activation Key</th><th>Activated</th></tr>";
    foreach ($schools as $school) {
        echo "<tr>";
        echo "<td>{$school['id']}</td>";
        echo "<td>{$school['school_name']}</td>";
        echo "<td><code>{$school['database_name']}</code></td>";
        echo "<td><code style='background: #fff3e0; padding: 6px; color: #ff9800; font-weight: bold;'>{$school['activation_key']}</code></td>";
        echo "<td>" . ($school['is_activated'] ? '✅ Yes' : '❌ No') . "</td>";
        echo "</tr>";
    }
    echo "</table>";
    
    echo "<hr>";
    echo "<div style='background: #e3f2fd; padding: 24px; border-radius: 8px; border-left: 4px solid #2196f3;'>";
    echo "<h3 style='margin-top: 0;'>✅ Database Name Fixed!</h3>";
    echo "<p>Now test the activation system:</p>";
    echo "<ol>";
    echo "<li>Go to: <a href='../sms/test_activation.php' target='_blank'>Test Activation</a></li>";
    echo "<li>Then go to: <a href='../sms/super_admin_dashboard.php' target='_blank'>School Dashboard</a></li>";
    echo "<li>You should see the activation overlay</li>";
    echo "<li>Use the activation key shown above to activate</li>";
    echo "</ol>";
    echo "</div>";
    
    echo "<br>";
    echo "<a href='schools.php' style='display: inline-block; padding: 12px 24px; background: #2196f3; color: white; text-decoration: none; border-radius: 4px;'>View All Schools</a>";
    
} catch (Exception $e) {
    echo "<p style='color: red;'>❌ Error: " . $e->getMessage() . "</p>";
}
?>

<style>
    body { font-family: Arial, sans-serif; padding: 20px; max-width: 1000px; margin: 0 auto; }
    h2, h3 { color: #2196f3; }
    hr { margin: 20px 0; border: none; border-top: 2px solid #e0e0e0; }
    table { margin-top: 16px; }
    code { background: #f5f5f5; padding: 4px 8px; border-radius: 3px; font-family: monospace; font-size: 13px; }
    ol { line-height: 2; }
</style>
