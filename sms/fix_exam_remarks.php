<?php
require_once 'config/database.php';

$db = (new Database())->connect();

echo "<h2>Fixing Exam Remarks</h2>";

try {
    // Update remarks based on percentage to match CBC grade scale
    $updates = [
        "UPDATE student_exam_results_new SET remarks = 'Exceeding Expectations', grade = 'EE1' WHERE percentage >= 90",
        "UPDATE student_exam_results_new SET remarks = 'Exceeding Expectations', grade = 'EE2' WHERE percentage >= 75 AND percentage < 90",
        "UPDATE student_exam_results_new SET remarks = 'Meeting Expectations', grade = 'ME1' WHERE percentage >= 58 AND percentage < 75",
        "UPDATE student_exam_results_new SET remarks = 'Meeting Expectations', grade = 'ME2' WHERE percentage >= 41 AND percentage < 58",
        "UPDATE student_exam_results_new SET remarks = 'Approaching Expectations', grade = 'AE1' WHERE percentage >= 31 AND percentage < 41",
        "UPDATE student_exam_results_new SET remarks = 'Approaching Expectations', grade = 'AE2' WHERE percentage >= 21 AND percentage < 31",
        "UPDATE student_exam_results_new SET remarks = 'Below Expectations', grade = 'BE1' WHERE percentage >= 11 AND percentage < 21",
        "UPDATE student_exam_results_new SET remarks = 'Below Expectations', grade = 'BE2' WHERE percentage < 11"
    ];
    
    $total_updated = 0;
    foreach ($updates as $sql) {
        $stmt = $db->prepare($sql);
        $stmt->execute();
        $total_updated += $stmt->rowCount();
    }
    
    echo "<p style='color: green;'>✅ Successfully updated $total_updated records</p>";
    
    // Show sample of corrected data
    echo "<h3>Sample Corrected Data:</h3>";
    $stmt = $db->query("SELECT subject_id, marks_obtained, percentage, grade, remarks FROM student_exam_results_new ORDER BY percentage DESC LIMIT 10");
    $samples = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo "<table border='1' cellpadding='5'>";
    echo "<tr><th>Subject ID</th><th>Marks</th><th>%</th><th>Grade</th><th>Remarks</th></tr>";
    foreach ($samples as $sample) {
        echo "<tr>";
        echo "<td>{$sample['subject_id']}</td>";
        echo "<td>{$sample['marks_obtained']}</td>";
        echo "<td>{$sample['percentage']}%</td>";
        echo "<td>{$sample['grade']}</td>";
        echo "<td>{$sample['remarks']}</td>";
        echo "</tr>";
    }
    echo "</table>";
    
} catch (Exception $e) {
    echo "<p style='color: red;'>❌ Error: " . $e->getMessage() . "</p>";
}
