<?php
require_once 'config/database.php';

try {
    $db = (new Database())->connect();
    
    echo "Updating to CBC Grading System (1-7 scale)...\n\n";
    
    // Clear existing default grades
    $db->exec("DELETE FROM grade_scales WHERE is_default = 1");
    echo "✓ Cleared old grading system\n";
    
    // Insert CBC grade scales
    $cbc_grades = [
        ['7', 80.00, 100.00, 'Exceeding Expectations', 'Learner demonstrates exceptional mastery and applies knowledge in new situations.'],
        ['6', 70.00, 79.99, 'Above Expectations', 'Learner performs tasks with minimal guidance and shows deep understanding.'],
        ['5', 60.00, 69.99, 'Meeting Expectations', 'Learner meets the expected level of competency independently.'],
        ['4', 50.00, 59.99, 'Approaching Expectations', 'Learner shows progress but requires some support to meet expectations.'],
        ['3', 40.00, 49.99, 'Below Expectations', 'Learner is beginning to grasp concepts but needs significant support.'],
        ['2', 30.00, 39.99, 'Emerging', 'Learner shows minimal understanding; requires close guidance.'],
        ['1', 0.00, 29.99, 'Needs Support', 'Learner has major difficulties understanding and applying concepts.']
    ];
    
    $stmt = $db->prepare("INSERT INTO grade_scales (exam_id, grade_letter, min_percentage, max_percentage, description, is_default) VALUES (NULL, ?, ?, ?, ?, TRUE)");
    
    foreach ($cbc_grades as $grade) {
        $stmt->execute([$grade[0], $grade[1], $grade[2], $grade[3]]);
        echo "✓ Added CBC Grade {$grade[0]}: {$grade[1]}% - {$grade[2]}% ({$grade[3]})\n";
    }
    
    echo "\n✅ CBC Grading System implemented successfully!\n";
    echo "\nCBC Grade Scale:\n";
    echo "7 - Exceeding Expectations (80-100%)\n";
    echo "6 - Above Expectations (70-79.99%)\n";
    echo "5 - Meeting Expectations (60-69.99%)\n";
    echo "4 - Approaching Expectations (50-59.99%)\n";
    echo "3 - Below Expectations (40-49.99%)\n";
    echo "2 - Emerging (30-39.99%)\n";
    echo "1 - Needs Support (0-29.99%)\n";
    
} catch (Exception $e) {
    echo "❌ Error: " . $e->getMessage() . "\n";
}
?>