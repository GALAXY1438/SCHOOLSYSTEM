<?php
require_once 'config/database.php';

$db = (new Database())->connect();

echo "<h2>Fixing SMS Logs Table</h2>";

try {
    // Check if sms_logs table exists
    $stmt = $db->query("SHOW TABLES LIKE 'sms_logs'");
    $table_exists = $stmt->rowCount() > 0;
    
    if (!$table_exists) {
        echo "<p style='color: #f57c00;'>⚠️ sms_logs table doesn't exist. Creating it...</p>";
        
        // Create sms_logs table
        $db->exec("
            CREATE TABLE sms_logs (
                id INT AUTO_INCREMENT PRIMARY KEY,
                recipient_type VARCHAR(50),
                recipients_count INT DEFAULT 0,
                message TEXT,
                status VARCHAR(20) DEFAULT 'sent',
                cost VARCHAR(20) DEFAULT '0',
                sent_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_sent_at (sent_at),
                INDEX idx_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        
        echo "<p style='color: #2e7d32;'>✅ sms_logs table created successfully!</p>";
    } else {
        echo "<p style='color: #1976d2;'>ℹ️ sms_logs table exists. Checking columns...</p>";
        
        // Get current columns
        $stmt = $db->query("DESCRIBE sms_logs");
        $columns = $stmt->fetchAll(PDO::FETCH_COLUMN);
        
        echo "<p>Current columns: " . implode(', ', $columns) . "</p>";
        
        // Check and add missing columns
        $columns_to_add = [];
        
        if (!in_array('recipients_count', $columns)) {
            $columns_to_add[] = "ADD COLUMN recipients_count INT DEFAULT 0 AFTER recipient_type";
        }
        
        if (!in_array('cost', $columns)) {
            $columns_to_add[] = "ADD COLUMN cost VARCHAR(20) DEFAULT '0' AFTER status";
        }
        
        if (!empty($columns_to_add)) {
            $alter_sql = "ALTER TABLE sms_logs " . implode(', ', $columns_to_add);
            $db->exec($alter_sql);
            echo "<p style='color: #2e7d32;'>✅ Added missing columns: " . implode(', ', $columns_to_add) . "</p>";
        } else {
            echo "<p style='color: #2e7d32;'>✅ All required columns exist!</p>";
        }
    }
    
    // Show final structure
    echo "<hr>";
    echo "<h3>Final Table Structure</h3>";
    $stmt = $db->query("DESCRIBE sms_logs");
    echo "<table border='1' cellpadding='5' style='border-collapse: collapse;'>";
    echo "<tr><th>Field</th><th>Type</th><th>Null</th><th>Key</th><th>Default</th></tr>";
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        echo "<tr>";
        echo "<td><strong>{$row['Field']}</strong></td>";
        echo "<td>{$row['Type']}</td>";
        echo "<td>{$row['Null']}</td>";
        echo "<td>{$row['Key']}</td>";
        echo "<td>{$row['Default']}</td>";
        echo "</tr>";
    }
    echo "</table>";
    
    echo "<hr>";
    echo "<div style='background: #e8f5e9; padding: 20px; border-radius: 8px; margin-top: 20px;'>";
    echo "<h3 style='color: #2e7d32; margin: 0 0 10px 0;'>✅ SMS Logs Table Fixed!</h3>";
    echo "<p style='color: #5f6368; margin: 0;'>The sms_logs table now has all required columns. You can now send SMS messages.</p>";
    echo "</div>";
    
    echo "<div style='margin-top: 20px;'>";
    echo "<a href='sms_status.php' style='display: inline-block; padding: 12px 24px; background: #1976d2; color: white; text-decoration: none; border-radius: 4px; font-weight: 500;'>Check SMS Status →</a> ";
    echo "<a href='new_exams.php' style='display: inline-block; padding: 12px 24px; background: #2e7d32; color: white; text-decoration: none; border-radius: 4px; font-weight: 500;'>Send Exam Results SMS →</a>";
    echo "</div>";
    
} catch (Exception $e) {
    echo "<div style='background: #ffebee; padding: 20px; border-radius: 8px; margin-top: 20px;'>";
    echo "<h3 style='color: #d32f2f; margin: 0 0 10px 0;'>❌ Error</h3>";
    echo "<p style='color: #5f6368; margin: 0;'>" . htmlspecialchars($e->getMessage()) . "</p>";
    echo "</div>";
}
?>
