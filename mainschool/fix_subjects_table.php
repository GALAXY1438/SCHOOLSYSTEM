<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

// Check if user is logged in and is super admin
requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

if (!$db) {
    die("Database connection failed!");
}

echo "<h2>Fixing Subjects Table Structure</h2>";

try {
    // Check if subject_category column exists
    $stmt = $db->query("SHOW COLUMNS FROM subjects LIKE 'subject_category'");
    $column_exists = $stmt->fetch();
    
    if (!$column_exists) {
        echo "<p>Adding subject_category column to subjects table...</p>";
        $db->exec("ALTER TABLE subjects ADD COLUMN subject_category VARCHAR(50) DEFAULT 'General' AFTER description");
        echo "<p style='color: green;'>✓ Added subject_category column</p>";
    } else {
        echo "<p style='color: orange;'>⚠ subject_category column already exists</p>";
    }
    
    // Check if is_active column exists
    $stmt = $db->query("SHOW COLUMNS FROM subjects LIKE 'is_active'");
    $column_exists = $stmt->fetch();
    
    if (!$column_exists) {
        echo "<p>Adding is_active column to subjects table...</p>";
        $db->exec("ALTER TABLE subjects ADD COLUMN is_active BOOLEAN DEFAULT TRUE AFTER subject_category");
        echo "<p style='color: green;'>✓ Added is_active column</p>";
    } else {
        echo "<p style='color: orange;'>⚠ is_active column already exists</p>";
    }
    
    // Show current table structure
    echo "<h3>Current Subjects Table Structure:</h3>";
    $stmt = $db->query("DESCRIBE subjects");
    $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "<table border='1' style='border-collapse: collapse; width: 100%; margin: 20px 0;'>";
    echo "<tr style='background: #f0f0f0;'>";
    echo "<th style='padding: 10px;'>Column</th>";
    echo "<th style='padding: 10px;'>Type</th>";
    echo "<th style='padding: 10px;'>Null</th>";
    echo "<th style='padding: 10px;'>Key</th>";
    echo "<th style='padding: 10px;'>Default</th>";
    echo "</tr>";
    
    foreach ($columns as $column) {
        echo "<tr>";
        echo "<td style='padding: 10px; font-weight: bold;'>" . htmlspecialchars($column['Field']) . "</td>";
        echo "<td style='padding: 10px;'>" . htmlspecialchars($column['Type']) . "</td>";
        echo "<td style='padding: 10px;'>" . htmlspecialchars($column['Null']) . "</td>";
        echo "<td style='padding: 10px;'>" . htmlspecialchars($column['Key']) . "</td>";
        echo "<td style='padding: 10px;'>" . htmlspecialchars($column['Default'] ?? 'NULL') . "</td>";
        echo "</tr>";
    }
    
    echo "</table>";
    
    echo "<div style='background: #e8f5e8; padding: 20px; border-radius: 8px; margin: 20px 0;'>";
    echo "<h3 style='color: #2e7d32; margin: 0 0 10px 0;'>✅ Subjects Table Structure Fixed!</h3>";
    echo "<p>The subjects table now has the required columns for CBC curriculum setup.</p>";
    echo "</div>";
    
    echo "<p><a href='setup_cbc_curriculum.php' style='background: #1976d2; color: white; padding: 12px 24px; text-decoration: none; border-radius: 4px; display: inline-block; margin: 10px 5px;'>Setup CBC Curriculum</a>";
    echo "<a href='subjects.php' style='background: #388e3c; color: white; padding: 12px 24px; text-decoration: none; border-radius: 4px; display: inline-block; margin: 10px 5px;'>Go to Subjects Management</a></p>";
    
} catch (Exception $e) {
    echo "<div style='background: #ffebee; padding: 20px; border-radius: 8px; margin: 20px 0;'>";
    echo "<h3 style='color: #d32f2f; margin: 0 0 10px 0;'>❌ Error Fixing Subjects Table</h3>";
    echo "<p>Error: " . $e->getMessage() . "</p>";
    echo "</div>";
}
?>