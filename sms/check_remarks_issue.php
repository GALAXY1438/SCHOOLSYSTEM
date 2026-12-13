<?php
require_once 'config/database.php';

$db = (new Database())->connect();

echo "<h2>Checking Remarks Issue</h2>";

$stmt = $db->query("SELECT student_id, subject_id, marks_obtained, percentage, grade, remarks FROM student_exam_results_new WHERE percentage = 55 LIMIT 5");
$results = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "<h3>Results with 55%:</h3>";
echo "<pre>";
print_r($results);
echo "</pre>";

echo "<h3>All unique remarks:</h3>";
$stmt = $db->query("SELECT DISTINCT remarks FROM student_exam_results_new ORDER BY remarks");
$remarks = $stmt->fetchAll(PDO::FETCH_ASSOC);
echo "<pre>";
print_r($remarks);
echo "</pre>";
