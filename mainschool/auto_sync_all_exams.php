<?php
/**
 * AUTO SYNC ALL EXAMS WITH SUBJECT SETTINGS
 * Run this once to fix all exams
 */

require_once 'config/database.php';

try {
    $db = (new Database())->connect();
    
    echo "🔄 Starting automatic sync of all exams...\n\n";
    
    // Get all exams
    $stmt = $db->query("
        SELECT e.id, e.exam_name, e.grade_id, g.grade_name
        FROM exams_new e
        JOIN cbc_grades g ON e.grade_id = g.id
        ORDER BY e.id
    ");
    $exams = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (empty($exams)) {
        echo "❌ No exams found.\n";
        exit;
    }
    
    echo "Found " . count($exams) . " exams to sync.\n\n";
    
    $db->beginTransaction();
    
    $total_updated = 0;
    $total_skipped = 0;
    
    foreach ($exams as $exam) {
        echo "📝 Processing: {$exam['exam_name']} ({$exam['grade_name']})\n";
        
        // Get all exam subjects for this exam
        $stmt = $db->prepare("
            SELECT es.id, es.subject_id, es.total_marks as current_marks, 
                   es.pass_percentage as current_pass, s.subject_name
            FROM exam_subjects_new es
            JOIN subjects s ON es.subject_id = s.id
            WHERE es.exam_id = ?
        ");
        $stmt->execute([$exam['id']]);
        $exam_subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $exam_updated = 0;
        $exam_skipped = 0;
        
        foreach ($exam_subjects as $exam_subject) {
            // Check if there's a grade-specific setting for this subject
            $stmt = $db->prepare("
                SELECT total_marks, pass_mark 
                FROM grade_subject_settings 
                WHERE grade_id = ? AND subject_id = ?
            ");
            $stmt->execute([$exam['grade_id'], $exam_subject['subject_id']]);
            $settings = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($settings) {
                // Update exam subject with grade-specific settings
                $stmt = $db->prepare("
                    UPDATE exam_subjects_new 
                    SET total_marks = ?, pass_percentage = ?
                    WHERE id = ?
                ");
                $stmt->execute([
                    $settings['total_marks'],
                    $settings['pass_mark'],
                    $exam_subject['id']
                ]);
                
                echo "   ✅ {$exam_subject['subject_name']}: {$exam_subject['current_marks']} → {$settings['total_marks']} marks\n";
                $exam_updated++;
                $total_updated++;
            } else {
                echo "   ⚠️  {$exam_subject['subject_name']}: No custom settings (keeping {$exam_subject['current_marks']})\n";
                $exam_skipped++;
                $total_skipped++;
            }
        }
        
        echo "   Updated: $exam_updated, Skipped: $exam_skipped\n\n";
    }
    
    $db->commit();
    
    echo "✅ SYNC COMPLETED!\n";
    echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
    echo "Total subjects updated: $total_updated\n";
    echo "Total subjects skipped: $total_skipped (no custom settings)\n";
    echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n";
    echo "✨ All exams now use the correct 'out of' marks from Subject Settings!\n";
    echo "🔄 Refresh your Key Results page to see the changes.\n";
    
} catch (Exception $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    echo "❌ ERROR: " . $e->getMessage() . "\n";
    exit(1);
}
