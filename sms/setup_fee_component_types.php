<?php
/**
 * Setup Fee Component Types Table
 * Creates table to manage custom fee component types
 */

require_once 'config/database.php';

try {
    $db = (new Database())->connect();
    
    echo "<h2>Setting up Fee Component Types System...</h2>";
    echo "<pre>";
    
    // Create fee_component_types table
    echo "\n1. Creating fee_component_types table...\n";
    $create_table = "
        CREATE TABLE IF NOT EXISTS fee_component_types (
            id INT AUTO_INCREMENT PRIMARY KEY,
            component_name VARCHAR(100) NOT NULL,
            component_key VARCHAR(100) NOT NULL UNIQUE,
            description TEXT,
            is_required TINYINT(1) DEFAULT 0,
            is_active TINYINT(1) DEFAULT 1,
            display_order INT DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_active (is_active),
            INDEX idx_order (display_order)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ";
    $db->exec($create_table);
    echo "✓ fee_component_types table created successfully\n";
    
    // Insert default fee components
    echo "\n2. Adding default fee component types...\n";
    
    $default_components = [
        ['Tuition Fee', 'tuition_fee', 'Main academic instruction fees', 1, 1],
        ['Boarding Fee', 'boarding_fee', 'Accommodation and meals for boarding students', 0, 2],
        ['Transport Fee', 'transport_fee', 'School bus and transportation services', 0, 3],
        ['Lunch Fee', 'lunch_fee', 'Midday meal for day scholars', 0, 4],
        ['Activity Fee', 'activity_fee', 'Co-curricular activities and sports', 0, 5],
        ['Exam Fee', 'exam_fee', 'Examination and assessment costs', 0, 6],
        ['Library Fee', 'library_fee', 'Library resources and services', 0, 7],
        ['Other Fees', 'other_fees', 'Miscellaneous fees', 0, 8]
    ];
    
    $stmt = $db->prepare("
        INSERT INTO fee_component_types 
        (component_name, component_key, description, is_required, display_order)
        VALUES (?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE component_name = VALUES(component_name)
    ");
    
    $inserted = 0;
    foreach ($default_components as $component) {
        $stmt->execute($component);
        $inserted++;
        echo "  ✓ Added: {$component[0]}\n";
    }
    
    echo "\n✓ Added $inserted default component types\n";
    
    echo "\n";
    echo "========================================\n";
    echo "✓ Setup completed successfully!\n";
    echo "========================================\n";
    echo "\nYou can now:\n";
    echo "1. Go to Manage Fee Components page\n";
    echo "2. Add custom fee component types\n";
    echo "3. Edit or delete existing types\n";
    echo "4. Set display order and requirements\n";
    echo "\n";
    echo "</pre>";
    
    echo "<p><a href='manage_fee_components.php' style='padding: 10px 20px; background: #1976d2; color: white; text-decoration: none; border-radius: 4px; display: inline-block; margin-top: 20px;'>Manage Fee Components</a></p>";
    echo "<p><a href='finance.php?tab=components' style='padding: 10px 20px; background: #2e7d32; color: white; text-decoration: none; border-radius: 4px; display: inline-block; margin-top: 10px;'>Go to Finance Page</a></p>";
    
} catch (PDOException $e) {
    echo "<pre>";
    echo "❌ Error: " . $e->getMessage() . "\n";
    echo "\nStack trace:\n";
    echo $e->getTraceAsString();
    echo "</pre>";
}
?>
