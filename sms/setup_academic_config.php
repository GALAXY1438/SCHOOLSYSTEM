<?php
/**
 * Setup Academic Configuration Tables
 * Creates tables for grading system, grade scale, and academic settings
 */

require_once 'config/database.php';

try {
    $db = (new Database())->connect();
    
    echo "<h2>Setting up Academic Configuration Tables</h2>";
    echo "<hr>";
    
    // Create academic_config table
    $sql1 = "CREATE TABLE IF NOT EXISTS academic_config (
        id INT AUTO_INCREMENT PRIMARY KEY,
        config_key VARCHAR(100) NOT NULL UNIQUE,
        config_value TEXT,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_config_key (config_key)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    
    $db->exec($sql1);
    echo "✓ Created academic_config table<br>";
    
    // Create grade_scale table
    $sql2 = "CREATE TABLE IF NOT EXISTS grade_scale (
        id INT AUTO_INCREMENT PRIMARY KEY,
        grade_code VARCHAR(10) NOT NULL,
        grade_name VARCHAR(100) NOT NULL,
        min_percentage DECIMAL(5,2) NOT NULL,
        max_percentage DECIMAL(5,2) NOT NULL,
        grade_point DECIMAL(3,1) NOT NULL,
        description TEXT,
        display_order INT DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY unique_grade_code (grade_code),
        INDEX idx_percentage (min_percentage, max_percentage),
        INDEX idx_display_order (display_order)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    
    $db->exec($sql2);
    echo "✓ Created grade_scale table<br>";
    
    // Insert default configuration
    $stmt = $db->prepare("
        INSERT IGNORE INTO academic_config (config_key, config_value)
        VALUES 
            ('grading_system', 'cbc_indicator'),
            ('pass_mark', '40')
    ");
    $stmt->execute();
    echo "✓ Inserted default configuration<br>";
    
    // Insert default CBC Indicator grade scale
    $stmt = $db->prepare("
        INSERT IGNORE INTO grade_scale (grade_code, grade_name, min_percentage, max_percentage, grade_point, description, display_order)
        VALUES 
            ('EE1', 'Exceeding Expectations', 90.00, 100.00, 7.0, 'Exceptional mastery', 1),
            ('EE2', 'Exceeding Expectations', 75.00, 89.99, 6.5, 'Exceeding expectations', 2),
            ('ME1', 'Meeting Expectations', 58.00, 74.99, 6.0, 'Meeting expectations', 3),
            ('ME2', 'Meeting Expectations', 41.00, 57.99, 5.0, 'Meeting expectations', 4),
            ('AE1', 'Approaching Expectations', 31.00, 40.99, 4.0, 'Approaching expectations', 5),
            ('AE2', 'Approaching Expectations', 21.00, 30.99, 3.0, 'Approaching expectations', 6),
            ('BE1', 'Below Expectations', 11.00, 20.99, 2.0, 'Below expectations', 7),
            ('BE2', 'Below Expectations', 0.00, 10.99, 1.0, 'Needs support', 8)
    ");
    $stmt->execute();
    echo "✓ Inserted default CBC Indicator grade scale<br>";
    
    // Add pass_mark and total_marks columns to subjects table if they don't exist
    $stmt = $db->query("SHOW COLUMNS FROM subjects LIKE 'pass_mark'");
    if ($stmt->rowCount() == 0) {
        $db->exec("ALTER TABLE subjects ADD COLUMN pass_mark INT DEFAULT 40 AFTER subject_code");
        echo "✓ Added pass_mark column to subjects table<br>";
    } else {
        echo "✓ pass_mark column already exists in subjects table<br>";
    }
    
    $stmt = $db->query("SHOW COLUMNS FROM subjects LIKE 'total_marks'");
    if ($stmt->rowCount() == 0) {
        $db->exec("ALTER TABLE subjects ADD COLUMN total_marks INT DEFAULT 100 AFTER pass_mark");
        echo "✓ Added total_marks column to subjects table<br>";
    } else {
        echo "✓ total_marks column already exists in subjects table<br>";
    }
    
    echo "<br><hr>";
    echo "<h3>Setup Complete!</h3>";
    echo "<p>Academic configuration tables have been created successfully.</p>";
    echo "<br><a href='academic_configuration.php' style='display: inline-block; padding: 10px 20px; background: #2e7d32; color: white; text-decoration: none; border-radius: 4px;'>Go to Academic Configuration</a>";
    
} catch (PDOException $e) {
    echo "<div style='background: #ffebee; padding: 16px; border-left: 4px solid #f44336; margin: 16px 0;'>";
    echo "Error: " . $e->getMessage();
    echo "</div>";
}
?>

<style>
body {
    font-family: Arial, sans-serif;
    padding: 20px;
    background: #f5f5f5;
}
h2, h3 {
    color: #2e7d32;
}
</style>
