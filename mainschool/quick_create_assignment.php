<?php
require_once 'config/database.php';

$db = (new Database())->connect();

echo "<h2>Quick Assignment Creator (For Testing)</h2>";

// Get a teacher
$stmt = $db->query("SELECT t.id, u.full_name FROM teachers t JOIN users u ON t.user_id = u.id LIMIT 1");
$teacher = $stmt->fetch();

if (!$teacher) {
    die("❌ No teachers found. Please create a teacher first.");
}

echo "✅ Using teacher: {$teacher['full_name']}<br><br>";

// Get a class
$stmt = $db->query("SELECT * FROM classes LIMIT 1");
$class = $stmt->fetch();

if (!$class) {
    die("❌ No classes found. Please create a class first.");
}

echo "✅ Using class: {$class['class_name']}<br><br>";

// Get a subject
$stmt = $db->query("SELECT * FROM subjects WHERE parent_subject_id IS NULL LIMIT 1");
$subject = $stmt->fetch();

if (!$subject) {
    die("❌ No subjects found. Please create a subject first.");
}

echo "✅ Using subject: {$subject['subject_name']}<br><br>";

// Create test assignment
try {
    $stmt = $db->prepare("
        INSERT INTO assignments (class_id, subject_id, teacher_id, title, description, due_date, total_marks, status, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, 'active', NOW())
    ");
    
    $title = "Test Assignment - " . date('Y-m-d H:i:s');
    $description = "This is a test assignment created automatically.";
    $due_date = date('Y-m-d', strtotime('+7 days'));
    $total_marks = 100;
    
    $stmt->execute([
        $class['id'],
        $subject['id'],
        $teacher['id'],
        $title,
        $description,
        $due_date,
        $total_marks
    ]);
    
    echo "✅ Test assignment created successfully!<br>";
    echo "<br><strong>Assignment Details:</strong><br>";
    echo "- Title: $title<br>";
    echo "- Class: {$class['class_name']}<br>";
    echo "- Subject: {$subject['subject_name']}<br>";
    echo "- Teacher: {$teacher['full_name']}<br>";
    echo "- Due Date: $due_date<br>";
    echo "- Total Marks: $total_marks<br>";
    
    echo "<br><a href='teacher_homework.php' style='padding: 10px 20px; background: #667eea; color: white; text-decoration: none; border-radius: 6px; display: inline-block;'>View in Teacher Homework Page</a>";
    
} catch (PDOException $e) {
    echo "❌ Error creating assignment: " . $e->getMessage();
}
?>
