<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

echo "<h2>Migrating Subject Settings to be Exam-Specific</h2>";
echo "<hr>";

try {
    // Step 1: Create new exam_subject_settings table
    echo "<p>Step 1: Creating exam_subject_settings table...</p>";
    
    $db->exec("
        CREATE TABLE IF NOT EXISTS exam_subject_settings (
            id INT PRIMARY KEY AUTO_INCREMENT,
            exam_id INT NOT NULL,
            subject_id INT NOT NULL,
            pass_mark INT NOT NULL DEFAULT 40,
            total_marks INT NOT NULL DEFAULT 100,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY unique_exam_subject (exam_id, subject_id),
            FOREIGN KEY (exam_id) REFERENCES exams_new(id) ON DELETE CASCADE,
            FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE
        )
    ");
    
    echo "<p style='color: green;'>✓ Table created successfully</p>";
    
    // Step 2: Migrate existing data from grade_subject_settings to exam_subject_settings
    echo "<p>Step 2: Migrating existing settings...</p>";
    
    // Get all exams
    $stmt = $db->query("SELECT id, grade_id FROM exams_new");
    $exams = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $migrated_count = 0;
    
    foreach ($exams as $exam) {
        // Get grade subject settings for this exam's grade
        $stmt = $db->prepare("
            SELECT subject_id, pass_mark, total_marks 
            FROM grade_subject_settings 
            WHERE grade_id = ?
        ");
        $stmt->execute([$exam['grade_id']]);
        $grade_settings = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Copy to exam_subject_settings
        foreach ($grade_settings as $setting) {
            $stmt = $db->prepare("
                INSERT IGNORE INTO exam_subject_settings 
                (exam_id, subject_id, pass_mark, total_marks)
                VALUES (?, ?, ?, ?)
            ");
            $stmt->execute([
                $exam['id'],
                $setting['subject_id'],
                $setting['pass_mark'],
                $setting['total_marks']
            ]);
            $migrated_count++;
        }
    }
    
    echo "<p style='color: green;'>✓ Migrated {$migrated_count} settings</p>";
    
    // Step 3: Show summary
    echo "<hr>";
    echo "<h3>Migration Summary</h3>";
    
    $stmt = $db->query("SELECT COUNT(*) FROM exam_subject_settings");
    $total_settings = $stmt->fetchColumn();
    
    echo "<p><strong>Total exam-specific settings:</strong> {$total_settings}</p>";
    
    echo "<hr>";
    echo "<p style='color: green; font-weight: bold;'>✓ Migration completed successfully!</p>";
    echo "<p><strong>Note:</strong> The old grade_subject_settings table has been kept for reference. Each exam now has its own independent subject settings.</p>";
    
    echo "<br><br>";
    echo "<a href='new_exams.php' style='padding: 10px 20px; background: #1976d2; color: white; text-decoration: none; border-radius: 4px;'>Go to Exams</a>";
    
} catch (Exception $e) {
    echo "<p style='color: red;'>✗ Error: " . $e->getMessage() . "</p>";
}
?>
