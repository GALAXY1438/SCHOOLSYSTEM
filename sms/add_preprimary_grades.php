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

echo "<h2>Setting up Complete CBC Grade Structure</h2>";

try {
    // Clear existing grades first
    echo "<p>Clearing existing grades...</p>";
    $db->exec("DELETE FROM grade_subjects");
    $db->exec("DELETE FROM cbc_grades WHERE id > 0");
    
    // Add complete CBC grade structure
    $grades_to_add = [
        // Pre-Primary Education (2 Years)
        ['PP1', -1, 'Pre-Primary 1 - Early childhood development (Age 4-5)'],
        ['PP2', 0, 'Pre-Primary 2 - Kindergarten preparation (Age 5-6)'],
        
        // Lower Primary (Grade 1 to Grade 3) - 3 Years
        ['Grade 1', 1, 'Lower Primary - Grade 1 (Age 6-7)'],
        ['Grade 2', 2, 'Lower Primary - Grade 2 (Age 7-8)'],
        ['Grade 3', 3, 'Lower Primary - Grade 3 (Age 8-9)'],
        
        // Upper Primary (Grade 4 to Grade 6) - 3 Years
        ['Grade 4', 4, 'Upper Primary - Grade 4 (Age 9-10)'],
        ['Grade 5', 5, 'Upper Primary - Grade 5 (Age 10-11)'],
        ['Grade 6', 6, 'Upper Primary - Grade 6 (Age 11-12)'],
        
        // Lower Secondary (Grade 7 to Grade 9) - 3 Years
        ['Grade 7', 7, 'Lower Secondary - Grade 7 (Age 12-13)'],
        ['Grade 8', 8, 'Lower Secondary - Grade 8 (Age 13-14)'],
        ['Grade 9', 9, 'Lower Secondary - Grade 9 (Age 14-15)'],
        
        // Senior School (Grade 10 to Grade 12) - 3 Years
        ['Grade 10', 10, 'Senior School - Grade 10 (Age 15-16)'],
        ['Grade 11', 11, 'Senior School - Grade 11 (Age 16-17)'],
        ['Grade 12', 12, 'Senior School - Grade 12 (Age 17-18)']
    ];
    
    foreach ($grades_to_add as $grade_data) {
        list($grade_name, $grade_number, $description) = $grade_data;
        
        // Insert new grade
        $stmt = $db->prepare("INSERT INTO cbc_grades (grade_name, grade_number, description) VALUES (?, ?, ?)");
        $stmt->execute([$grade_name, $grade_number, $description]);
        echo "<p style='color: green;'>✓ Added $grade_name - $description</p>";
    }
    
    echo "<h3>Complete CBC Grade Structure:</h3>";
    
    // Display all grades in order
    $stmt = $db->prepare("SELECT * FROM cbc_grades ORDER BY grade_number ASC");
    $stmt->execute();
    $grades = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "<table border='1' style='border-collapse: collapse; width: 100%; margin: 20px 0;'>";
    echo "<tr style='background: #f0f0f0;'>";
    echo "<th style='padding: 10px;'>Level</th>";
    echo "<th style='padding: 10px;'>Grade</th>";
    echo "<th style='padding: 10px;'>Description</th>";
    echo "<th style='padding: 10px;'>Duration</th>";
    echo "</tr>";
    
    $current_level = '';
    foreach ($grades as $grade) {
        $level = '';
        $duration = '';
        
        if ($grade['grade_number'] <= 0) {
            $level = 'Pre-Primary Education';
            $duration = '2 Years Total';
        } elseif ($grade['grade_number'] <= 3) {
            $level = 'Lower Primary';
            $duration = '3 Years Total';
        } elseif ($grade['grade_number'] <= 6) {
            $level = 'Upper Primary';
            $duration = '3 Years Total';
        } elseif ($grade['grade_number'] <= 9) {
            $level = 'Lower Secondary';
            $duration = '3 Years Total';
        } else {
            $level = 'Senior School';
            $duration = '3 Years Total';
        }
        
        $level_display = ($level != $current_level) ? $level : '';
        $current_level = $level;
        
        echo "<tr>";
        echo "<td style='padding: 10px; font-weight: bold; background: #f8f9fa;'>" . $level_display . "</td>";
        echo "<td style='padding: 10px; text-align: center; font-weight: bold;'>" . htmlspecialchars($grade['grade_name']) . "</td>";
        echo "<td style='padding: 10px;'>" . htmlspecialchars($grade['description']) . "</td>";
        echo "<td style='padding: 10px; text-align: center;'>" . $duration . "</td>";
        echo "</tr>";
    }
    
    echo "</table>";
    
    echo "<div style='background: #e8f5e8; padding: 20px; border-radius: 8px; margin: 20px 0;'>";
    echo "<h3 style='color: #2e7d32; margin: 0 0 10px 0;'>✅ Complete CBC Grade Structure Setup Complete!</h3>";
    echo "<p><strong>The Kenyan CBC system has been properly configured with:</strong></p>";
    echo "<ul>";
    echo "<li><strong>Pre-Primary Education (2 Years):</strong> PP1 and PP2</li>";
    echo "<li><strong>Lower Primary (3 Years):</strong> Grade 1 to Grade 3</li>";
    echo "<li><strong>Upper Primary (3 Years):</strong> Grade 4 to Grade 6</li>";
    echo "<li><strong>Lower Secondary (3 Years):</strong> Grade 7 to Grade 9</li>";
    echo "<li><strong>Senior School (3 Years):</strong> Grade 10 to Grade 12</li>";
    echo "</ul>";
    echo "<p>Total: <strong>14 grade levels</strong> covering the complete CBC structure from age 4 to 18.</p>";
    echo "</div>";
    
    echo "<p><a href='classes.php' style='background: #1976d2; color: white; padding: 12px 24px; text-decoration: none; border-radius: 4px; display: inline-block; margin: 10px 5px;'>Go to Classes Management</a>";
    echo "<a href='setup_cbc_curriculum.php' style='background: #388e3c; color: white; padding: 12px 24px; text-decoration: none; border-radius: 4px; display: inline-block; margin: 10px 5px;'>Setup Complete CBC Subjects</a></p>";
    
} catch (Exception $e) {
    echo "<p style='color: red;'>Error: " . $e->getMessage() . "</p>";
}
?>