<?php
require_once 'config/database.php';

$db = (new Database())->connect();

echo "<h2>Existing Grades in Database</h2>";

$stmt = $db->query("SELECT DISTINCT grade FROM student_exam_results_new ORDER BY grade");
$grades = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "<h3>Unique Grades:</h3>";
echo "<pre>";
print_r($grades);
echo "</pre>";

echo "<h3>Sample Records:</h3>";
$stmt = $db->query("SELECT subject_id, marks_obtained, percentage, grade, remarks FROM student_exam_results_new ORDER BY percentage DESC LIMIT 20");
$samples = $stmt->fetchAll(PDO::FETCH_ASSOC);
echo "<pre>";
print_r($samples);
echo "</pre>";
