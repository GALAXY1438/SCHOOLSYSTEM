<?php
require_once 'config/database.php';

$db = (new Database())->connect();

echo "<h3>Checking Teacher Assignments:</h3>";

// Check if table exists
try {
    $stmt = $db->query("SELECT COUNT(*) as count FROM teacher_subject_assignments");
    $count = $stmt->fetch()['count'];
    echo "✅ teacher_subject_assignments table exists<br>";
    echo "📊 Total assignments: $count<br><br>";
    
    if ($count > 0) {
        echo "<h4>Sample assignments:</h4>";
        $stmt = $db->query("
            SELECT tsa.*, u.full_name as teacher_name, c.class_name, s.subject_name
            FROM teacher_subject_assignments tsa
            JOIN users u ON tsa.teacher_id = u.id
            JOIN classes c ON tsa.class_id = c.id
            JOIN subjects s ON tsa.subject_id = s.id
            LIMIT 5
        ");
        $assignments = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($assignments as $a) {
            echo "- {$a['teacher_name']} teaches {$a['subject_name']} to {$a['class_name']}<br>";
        }
    } else {
        echo "⚠️ No teacher assignments found. You need to assign teachers to classes and subjects first.<br>";
        echo "<br><strong>To assign teachers:</strong><br>";
        echo "1. Go to Teachers page<br>";
        echo "2. Click on a teacher<br>";
        echo "3. Assign them to classes and subjects<br>";
    }
    
} catch (PDOException $e) {
    echo "❌ Error: " . $e->getMessage();
}
?>
