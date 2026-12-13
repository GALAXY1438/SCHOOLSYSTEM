<?php
require_once 'config/database.php';
require_once 'config/session.php';

$db = (new Database())->connect();

echo "<h2>Debug Teacher Session & Assignments</h2>";
echo "<hr>";

echo "<h3>Session Information:</h3>";
echo "Logged in: " . (isset($_SESSION['user_id']) ? 'Yes' : 'No') . "<br>";
echo "Username: " . ($_SESSION['username'] ?? 'Not set') . "<br>";
echo "Role: " . ($_SESSION['role'] ?? 'Not set') . "<br>";
echo "User ID: " . ($_SESSION['user_id'] ?? 'Not set') . "<br>";
echo "<hr>";

if (!isset($_SESSION['user_id'])) {
    die("Please login first");
}

$user_id = $_SESSION['user_id'];

// Check user record
$stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

echo "<h3>User Record:</h3>";
if ($user) {
    echo "✅ User found<br>";
    echo "- ID: {$user['id']}<br>";
    echo "- Username: {$user['username']}<br>";
    echo "- Full Name: {$user['full_name']}<br>";
    echo "- Role: {$user['role']}<br>";
} else {
    echo "❌ User not found<br>";
}
echo "<hr>";

// Check teacher record
$stmt = $db->prepare("SELECT * FROM teachers WHERE user_id = ?");
$stmt->execute([$user_id]);
$teacher = $stmt->fetch();

echo "<h3>Teacher Record:</h3>";
if ($teacher) {
    echo "✅ Teacher record found<br>";
    echo "- Teacher DB ID: {$teacher['id']}<br>";
    echo "- Teacher ID: {$teacher['teacher_id']}<br>";
    echo "- User ID: {$teacher['user_id']}<br>";
} else {
    echo "❌ No teacher record found<br>";
}
echo "<hr>";

// Check teacher_subject_assignments
echo "<h3>Teacher Subject Assignments:</h3>";
echo "<p><strong>Looking for assignments where teacher_id = $user_id</strong></p>";

$stmt = $db->prepare("
    SELECT 
        tsa.*,
        c.class_name,
        s.subject_name
    FROM teacher_subject_assignments tsa
    JOIN classes c ON tsa.class_id = c.id
    JOIN subjects s ON tsa.subject_id = s.id
    WHERE tsa.teacher_id = ? AND tsa.is_active = TRUE
");
$stmt->execute([$user_id]);
$assignments = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (empty($assignments)) {
    echo "❌ No assignments found for teacher_id = $user_id<br><br>";
    
    // Check what teacher_ids exist
    echo "<strong>Checking all teacher_ids in the table:</strong><br>";
    $stmt = $db->query("SELECT DISTINCT teacher_id FROM teacher_subject_assignments");
    $teacher_ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
    echo "Teacher IDs in database: " . implode(', ', $teacher_ids) . "<br><br>";
    
    // Check if assignments exist for this user with different ID
    echo "<strong>Checking if assignments exist with your username:</strong><br>";
    $stmt = $db->prepare("
        SELECT tsa.*, u.full_name, c.class_name, s.subject_name
        FROM teacher_subject_assignments tsa
        JOIN users u ON tsa.teacher_id = u.id
        JOIN classes c ON tsa.class_id = c.id
        JOIN subjects s ON tsa.subject_id = s.id
        WHERE u.username = ?
    ");
    $stmt->execute([$_SESSION['username']]);
    $alt_assignments = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (!empty($alt_assignments)) {
        echo "✅ Found " . count($alt_assignments) . " assignments!<br>";
        foreach ($alt_assignments as $a) {
            echo "- {$a['full_name']} teaches {$a['subject_name']} to {$a['class_name']}<br>";
        }
    } else {
        echo "❌ No assignments found<br>";
    }
    
} else {
    echo "✅ Found " . count($assignments) . " assignments:<br><br>";
    
    echo "<table border='1' cellpadding='10' style='border-collapse: collapse;'>";
    echo "<tr style='background: #667eea; color: white;'>";
    echo "<th>Class</th><th>Subject</th><th>Academic Year</th>";
    echo "</tr>";
    
    foreach ($assignments as $a) {
        echo "<tr>";
        echo "<td>{$a['class_name']}</td>";
        echo "<td>{$a['subject_name']}</td>";
        echo "<td>{$a['academic_year']}</td>";
        echo "</tr>";
    }
    
    echo "</table>";
    
    echo "<br><a href='teacher_homework.php' style='padding: 12px 24px; background: #667eea; color: white; text-decoration: none; border-radius: 6px; display: inline-block;'>Go to Homework Page →</a>";
}
?>
