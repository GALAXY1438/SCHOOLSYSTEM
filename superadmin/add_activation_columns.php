<?php
/**
 * Add Activation Key Columns to Schools Table
 */
require_once 'config/database.php';

echo "<h2>🔧 Adding Activation Key Columns to Schools Table</h2>";
echo "<hr>";

try {
    $db = (new SuperAdminDatabase())->connect();
    
    // Check if columns already exist
    $stmt = $db->query("DESCRIBE schools");
    $columns = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    $columns_to_add = [];
    
    if (!in_array('activation_key', $columns)) {
        $columns_to_add[] = "ADD COLUMN activation_key VARCHAR(512) NULL AFTER api_key";
    }
    
    if (!in_array('activation_expiry', $columns)) {
        $columns_to_add[] = "ADD COLUMN activation_expiry DATETIME NULL AFTER activation_key";
    }
    
    if (!in_array('is_activated', $columns)) {
        $columns_to_add[] = "ADD COLUMN is_activated TINYINT(1) DEFAULT 0 AFTER activation_expiry";
    }
    
    if (!in_array('activated_at', $columns)) {
        $columns_to_add[] = "ADD COLUMN activated_at DATETIME NULL AFTER is_activated";
    }
    
    if (empty($columns_to_add)) {
        echo "<p style='color: green;'>✅ All activation columns already exist!</p>";
    } else {
        $sql = "ALTER TABLE schools " . implode(", ", $columns_to_add);
        $db->exec($sql);
        echo "<p style='color: green;'>✅ Added " . count($columns_to_add) . " column(s) successfully!</p>";
        
        foreach ($columns_to_add as $col) {
            echo "<p>- " . htmlspecialchars($col) . "</p>";
        }
    }
    
    echo "<hr>";
    echo "<h3>Current Table Structure:</h3>";
    $stmt = $db->query("DESCRIBE schools");
    $columns = $stmt->fetchAll();
    
    echo "<table border='1' cellpadding='8' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr style='background: #f5f5f5;'><th>Field</th><th>Type</th><th>Null</th><th>Key</th><th>Default</th></tr>";
    foreach ($columns as $col) {
        echo "<tr>";
        echo "<td><strong>{$col['Field']}</strong></td>";
        echo "<td>{$col['Type']}</td>";
        echo "<td>{$col['Null']}</td>";
        echo "<td>{$col['Key']}</td>";
        echo "<td>{$col['Default']}</td>";
        echo "</tr>";
    }
    echo "</table>";
    
    echo "<br><br>";
    echo "<a href='schools_api.php' style='display: inline-block; padding: 12px 24px; background: #2196f3; color: white; text-decoration: none; border-radius: 4px;'>Go to Schools API</a>";
    
} catch (Exception $e) {
    echo "<p style='color: red;'>❌ Error: " . $e->getMessage() . "</p>";
}
?>

<style>
    body { font-family: Arial, sans-serif; padding: 20px; max-width: 1000px; margin: 0 auto; }
    h2, h3 { color: #2196f3; }
    hr { margin: 20px 0; border: none; border-top: 2px solid #e0e0e0; }
    table { margin-top: 16px; }
    th { text-align: left; }
</style>
