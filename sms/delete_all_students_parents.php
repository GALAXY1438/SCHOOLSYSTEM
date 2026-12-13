<?php
require_once 'config/database.php';
require_once 'config/session.php';

$db = (new Database())->connect();

if (!$db) {
    die("Database connection failed!");
}

echo "<h2>Deleting All Students and Parents...</h2>";

try {
    $db->beginTransaction();
    
    // Get counts before deletion
    $student_count = $db->query("SELECT COUNT(*) FROM students")->fetchColumn();
    $parent_count = $db->query("SELECT COUNT(*) FROM parents")->fetchColumn();
    $parent_user_count = $db->query("SELECT COUNT(*) FROM users WHERE role = 'parent'")->fetchColumn();
    
    echo "<p><strong>Found:</strong></p>";
    echo "<ul>";
    echo "<li>Students: $student_count</li>";
    echo "<li>Parents: $parent_count</li>";
    echo "<li>Parent Users: $parent_user_count</li>";
    echo "</ul>";
    
    // Delete student_parents relationships
    $db->exec("DELETE FROM student_parents");
    echo "<p style='color: orange;'>🗑️ Deleted all student-parent relationships</p>";
    
    // Delete all students
    $db->exec("DELETE FROM students");
    echo "<p style='color: orange;'>🗑️ Deleted all students</p>";
    
    // Get parent user IDs
    $stmt = $db->query("SELECT user_id FROM parents");
    $parent_user_ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    // Delete all parents
    $db->exec("DELETE FROM parents");
    echo "<p style='color: orange;'>🗑️ Deleted all parent records</p>";
    
    // Delete parent users
    if (!empty($parent_user_ids)) {
        $placeholders = implode(',', array_fill(0, count($parent_user_ids), '?'));
        $stmt = $db->prepare("DELETE FROM users WHERE id IN ($placeholders)");
        $stmt->execute($parent_user_ids);
        echo "<p style='color: orange;'>🗑️ Deleted all parent user accounts</p>";
    }
    
    // Reset auto increment
    $db->exec("ALTER TABLE students AUTO_INCREMENT = 1");
    $db->exec("ALTER TABLE parents AUTO_INCREMENT = 1");
    $db->exec("ALTER TABLE student_parents AUTO_INCREMENT = 1");
    
    $db->commit();
    
    echo "<h3 style='color: green;'>✅ SUCCESS!</h3>";
    echo "<p><strong>Deleted:</strong></p>";
    echo "<ul>";
    echo "<li>$student_count students</li>";
    echo "<li>$parent_count parent records</li>";
    echo "<li>" . count($parent_user_ids) . " parent user accounts</li>";
    echo "</ul>";
    echo "<p>All student and parent data has been removed from the database.</p>";
    echo "<br><p><a href='students.php' style='padding: 10px 20px; background: #1976d2; color: white; text-decoration: none; border-radius: 4px;'>Go to Students Management</a></p>";
    
} catch (Exception $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    echo "<h3 style='color: red;'>❌ ERROR!</h3>";
    echo "<p style='color: red;'>" . $e->getMessage() . "</p>";
}
?>
