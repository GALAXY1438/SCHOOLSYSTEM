<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

try {
    $db->beginTransaction();
    
    // Get all exams
    $stmt = $db->query("
        SELECT e.id as exam_id, e.exam_name, e.grade_id, g.grade_name
        FROM exams_new e
        JOIN cbc_grades g ON e.grade_id = g.id
        ORDER BY e.id
    ");
    $exams = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $updated_count = 0;
    $skipped_count = 0;
    
    echo "<h2>Updating Exam Subjects with Grade-Specific Settings</h2>";
    echo "<table border='1' cellpadding='5' style='border-collapse: collapse;'>";
    echo "<tr><th>Exam</th><th>Grade</th><th>Subject</th><th>Old Marks</th><th>New Marks</th><th>Status</th></tr>";
    
    foreach ($exams as $exam) {
        // Get exam subjects
        $stmt = $db->prepare("
            SELECT es.id, es.subject_id, es.total_marks as current_marks, s.subject_name
            FROM exam_subjects_new es
            JOIN subjects s ON es.subject_id = s.id
            WHERE es.exam_id = ?
        ");
        $stmt->execute([$exam['exam_id']]);
        $exam_subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($exam_subjects as $es) {
            // Get grade-specific settings
            $stmt = $db->prepare("
                SELECT total_marks, pass_mark
                FROM grade_subject_settings
                WHERE grade_id = ? AND subject_id = ?
            ");
            $stmt->execute([$exam['grade_id'], $es['subject_id']]);
            $settings = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($settings) {
                // Update exam subject with grade-specific settings
                $stmt = $db->prepare("
                    UPDATE exam_subjects_new 
                    SET total_marks = ?, pass_percentage = ?
                    WHERE id = ?
                ");
                $stmt->execute([$settings['total_marks'], $settings['pass_mark'], $es['id']]);
                
                echo "<tr>";
                echo "<td>{$exam['exam_name']}</td>";
                echo "<td>{$exam['grade_name']}</td>";
                echo "<td>{$es['subject_name']}</td>";
                echo "<td>{$es['current_marks']}</td>";
                echo "<td>{$settings['total_marks']}</td>";
                echo "<td style='color: green;'>✓ Updated</td>";
                echo "</tr>";
                
                $updated_count++;
            } else {
                echo "<tr>";
                echo "<td>{$exam['exam_name']}</td>";
                echo "<td>{$exam['grade_name']}</td>";
                echo "<td>{$es['subject_name']}</td>";
                echo "<td>{$es['current_marks']}</td>";
                echo "<td>-</td>";
                echo "<td style='color: orange;'>⚠ No settings found</td>";
                echo "</tr>";
                
                $skipped_count++;
            }
        }
    }
    
    echo "</table>";
    
    $db->commit();
    
    echo "<br><h3>Summary:</h3>";
    echo "<p>✓ Updated: $updated_count exam subjects</p>";
    echo "<p>⚠ Skipped: $skipped_count exam subjects (no grade-specific settings configured)</p>";
    echo "<br><p><a href='new_exams.php'>← Back to Exam Management</a></p>";
    
} catch (Exception $e) {
    $db->rollBack();
    echo "<p style='color: red;'>Error: " . $e->getMessage() . "</p>";
}
