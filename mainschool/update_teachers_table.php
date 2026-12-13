<?php
require_once 'config/database.php';

echo "<h2>Updating Teachers Table Structure</h2>\n";

try {
    $db = (new Database())->connect();
    
    if (!$db) {
        throw new Exception("Database connection failed!");
    }
    
    echo "<p>Connected to database successfully.</p>\n";
    
    // Read and execute the SQL update script
    $sql = file_get_contents('database/update_teachers_table.sql');
    
    // Split SQL into individual statements
    $statements = array_filter(array_map('trim', explode(';', $sql)));
    
    foreach ($statements as $statement) {
        if (empty($statement) || strpos($statement, '--') === 0) {
            continue; // Skip empty statements and comments
        }
        
        try {
            $db->exec($statement);
            echo "<p>✓ Executed: " . substr($statement, 0, 50) . "...</p>\n";
        } catch (PDOException $e) {
            // Some statements might fail if column doesn't exist, that's okay
            echo "<p>⚠ Warning: " . $e->getMessage() . "</p>\n";
        }
    }
    
    // Verify the final table structure
    echo "<h3>Final Teachers Table Structure:</h3>\n";
    $result = $db->query("DESCRIBE teachers");
    echo "<table border='1' style='border-collapse: collapse; margin: 10px 0;'>\n";
    echo "<tr><th>Field</th><th>Type</th><th>Null</th><th>Key</th><th>Default</th></tr>\n";
    
    while ($row = $result->fetch(PDO::FETCH_ASSOC)) {
        echo "<tr>";
        echo "<td>" . htmlspecialchars($row['Field']) . "</td>";
        echo "<td>" . htmlspecialchars($row['Type']) . "</td>";
        echo "<td>" . htmlspecialchars($row['Null']) . "</td>";
        echo "<td>" . htmlspecialchars($row['Key']) . "</td>";
        echo "<td>" . htmlspecialchars($row['Default'] ?? '') . "</td>";
        echo "</tr>\n";
    }
    echo "</table>\n";
    
    echo "<h3>✅ Teachers table updated successfully!</h3>\n";
    echo "<p><a href='teachers.php'>Go to Teachers Management</a></p>\n";
    
} catch (Exception $e) {
    echo "<h3>❌ Error updating teachers table:</h3>\n";
    echo "<p style='color: red;'>" . htmlspecialchars($e->getMessage()) . "</p>\n";
}
?>

<style>
body { font-family: Arial, sans-serif; margin: 20px; }
table { border-collapse: collapse; }
th, td { padding: 8px 12px; border: 1px solid #ddd; text-align: left; }
th { background-color: #f5f5f5; }
</style>