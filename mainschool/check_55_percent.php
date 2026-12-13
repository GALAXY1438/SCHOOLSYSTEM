<?php
require_once 'config/database.php';

$db = (new Database())->connect();

echo "<h2>Checking 55% Records</h2>";

$stmt = $db->query("SELECT * FROM student_exam_results_new WHERE percentage = 55");
$results = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "<pre>";
print_r($results);
echo "</pre>";

echo "<h3>Checking 77% Records</h3>";
$stmt = $db->query("SELECT * FROM student_exam_results_new WHERE percentage = 77");
$results = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "<pre>";
print_r($results);
echo "</pre>";
