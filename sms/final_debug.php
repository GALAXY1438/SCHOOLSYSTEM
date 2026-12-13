<?php
require_once 'config/database.php';

$db = (new Database())->connect();

// Enable error reporting
ini_set('display_errors', 1);
error_reporting(E_ALL);

echo "<h2>🔍 FINAL DEBUG - CAPTURE ACTUAL FORM SUBMISSION</h2>";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    echo "<h3>✅ POST REQUEST RECEIVED</h3>";
    echo "<strong>Raw POST Data:</strong><br>";
    echo "<pre style='background: #f5f5f5; padding: 10px; border-radius: 4px;'>";
    print_r($_POST);
    echo "</pre>";
    
    echo "<strong>Raw Input Stream:</strong><br>";
    $raw_input = file_get_contents('php://input');
    echo "<textarea style='width: 100%; height: 100px;'>$raw_input</textarea><br>";
    
    if (isset($_POST['action']) && $_POST['action'] === 'save_results') {
        $exam_id = $_POST['exam_id'] ?? 'NOT SET';
        $results = $_POST['results'] ?? 'NOT SET';
        
        echo "<h4>Form Data Analysis:</h4>";
        echo "Action: " . ($_POST['action'] ?? 'NOT SET') . "<br>";
        echo "Exam ID: $exam_id<br>";
        echo "Results Length: " . (is_string($results) ? strlen($results) : 'NOT STRING') . "<br>";
        echo "Results Content:<br>";
        echo "<textarea style='width: 100%; height: 200px; font-family: monospace;'>$results</textarea><br>";
        
        if ($results !== 'NOT SET' && !empty($results)) {
            $decoded = json_decode($results, true);
            if ($decoded) {
                echo "<h4>✅ JSON Decoded Successfully</h4>";
                echo "Students: " . count($decoded) . "<br>";
                $total = 0;
                foreach ($decoded as $student_id => $subjects) {
                    echo "Student $student_id: " . count($subjects) . " subjects<br>";
                    $total += count($subjects);
                }
                echo "Total entries: $total<br>";
            } else {
                echo "<h4>❌ JSON Decode Failed</h4>";
                echo "JSON Error: " . json_last_error_msg() . "<br>";
            }
        } else {
            echo "<h4>❌ No Results Data</h4>";
        }
    }
} else {
    echo "<h3>Waiting for Form Submission...</h3>";
    echo "<p>This page will capture the actual form data when you submit from the exams page.</p>";
    echo "<ol>";
    echo "<li>Keep this page open in a new tab</li>";
    echo "<li>Go back to the exams page</li>";
    echo "<li>Enter some marks</li>";
    echo "<li>Change the form action to point to this debug page</li>";
    echo "<li>Click save to see what data is actually being sent</li>";
    echo "</ol>";
    
    echo "<h4>JavaScript to Run in Browser Console:</h4>";
    echo "<code style='background: #f5f5f5; padding: 10px; display: block;'>";
    echo "// Run this in the browser console on the exams page:<br>";
    echo "// This will redirect the next form submission to this debug page<br>";
    echo "window.debugNextSubmission = true;<br>";
    echo "console.log('Debug mode enabled - next save will show debug info');";
    echo "</code>";
}
?>