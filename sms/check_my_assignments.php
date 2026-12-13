<?php
require_once 'config/database.php';
require_once 'config/session.php';

// Start session if not started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$db = (new Database())->connect();

echo "<h2>Your Teaching Assignments</h2>";
echo "<p>Logged in as: " . ($_SESSION['username'] ?? 'Not logged in') . "</p>";
echo "<p>Role: " . ($_SESSION['role'] ?? 'Not set') . "</p>";
echo "<p>User ID: " . ($_SESSION['user_id'] ?? 'Not set') . "</p>";
echo "<hr>";

if (!isset($_SESSION['user_id'])) {
    die("❌ You are not logged in. Please login first.");
}

if ($_SESSION['role'] !== 'teacher') {
    die("❌ You are not logged in as a teacher. Current role: " . $_SESSION['role']);
}

$teacher_id = $_SESSION['user_id'];

// Get teacher record
$stmt = $db->prepare("SELECT * FROM teachers WHERE user_id = ?");
$stmt->execute([$teacher_id]);
$teacher = $stmt->fetch();

if (!$teacher) {
    echo "❌ No teacher record found for your user account.<br>";
    echo "<br><strong>Debug Info:</strong><br>";
    echo "- Your user_id: $teacher_id<br>";
    
    // Check if you exist in users table
    $stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$teacher_id]);
    $user = $stmt->fetch();
    
    if ($user) {
        echo "- User found: {$user['full_name']}<br>";
        echo "- User role: {$user['role']}<br>";
        echo "<br>⚠️ You need a teacher record. Contact admin to create one.<br>";
    }
    exit;
}

echo "✅ Teacher record found: ID = {$teacher['id']}<br>";
echo "✅ Teacher ID: {$teacher['teacher_id']}<br><br>";

// Get assigned classes and subjects
$stmt = $db->prepare("
    SELECT 
        tsa.*,
        c.class_name,
        c.grade_level,
        c.stream_name,
        s.subject_name,
        s.subject_code
    FROM teacher_subject_assignments tsa
    JOIN classes c ON tsa.class_id = c.id
    JOIN subjects s ON tsa.subject_id = s.id
    WHERE tsa.teacher_id = ? AND tsa.is_active = TRUE
    ORDER BY c.class_name, s.subject_name
");
$stmt->execute([$teacher_id]);
$assignments = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (empty($assignments)) {
    echo "⚠️ <strong>You have NO class/subject assignments!</strong><br><br>";
    echo "<strong>To get assignments, the admin needs to:</strong><br>";
    echo "1. Go to Subjects page<br>";
    echo "2. Click on a subject<br>";
    echo "3. Click 'Assign Teachers'<br>";
    echo "4. Select your name, a class, and academic year<br>";
    echo "5. Click 'Assign'<br>";
} else {
    echo "✅ <strong>You are assigned to " . count($assignments) . " class/subject combinations:</strong><br><br>";
    
    echo "<table border='1' cellpadding='10' style='border-collapse: collapse;'>";
    echo "<tr style='background: #667eea; color: white;'>";
    echo "<th>Class</th><th>Subject</th><th>Academic Year</th><th>Status</th>";
    echo "</tr>";
    
    foreach ($assignments as $a) {
        echo "<tr>";
        echo "<td>{$a['class_name']}</td>";
        echo "<td>{$a['subject_name']} ({$a['subject_code']})</td>";
        echo "<td>{$a['academic_year']}</td>";
        echo "<td style='color: green;'>Active</td>";
        echo "</tr>";
    }
    
    echo "</table>";
    
    echo "<br><br>";
    echo "<a href='teacher_homework.php' style='padding: 12px 24px; background: #667eea; color: white; text-decoration: none; border-radius: 6px; display: inline-block;'>Go to Homework Page →</a>";
}
?>
