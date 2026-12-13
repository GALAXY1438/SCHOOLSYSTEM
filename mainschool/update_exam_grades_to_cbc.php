<?php
require_once 'config/database.php';
require_once 'includes/functions.php';

$db = (new Database())->connect();

echo "=== Updating Exam Grades to CBC Indicator System ===\n\n";

try {
    // Get all exam results
    $stmt = $db->query("SELECT id, percentage, grade FROM student_exam_results_new");
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "Found " . count($results) . " exam results to update\n\n";
    
    $updated = 0;
    $stmt = $db->prepare("UPDATE student_exam_results_new SET grade = ? WHERE id = ?");
    
    foreach ($results as $result) {
        $old_grade = $result['grade'];
        $new_grade = calculateGrade($result['percentage']);
        
        if ($old_grade != $new_grade) {
            $stmt->execute([$new_grade, $result['id']]);
            echo "Updated result ID {$result['id']}: {$result['percentage']}% from '$old_grade' to '$new_grade'\n";
            $updated++;
        }
    }
    
    echo "\n✓ Updated $updated exam results to CBC indicator grades!\n";
    echo "\nYou can now view the exam results with the correct CBC grades (EE1, EE2, ME1, ME2, etc.)\n";
    
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>
