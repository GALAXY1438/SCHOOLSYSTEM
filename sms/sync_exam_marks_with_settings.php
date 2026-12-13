<?php
/**
 * Sync Exam Subject Marks with Grade-Specific Settings
 * 
 * This script updates existing exams to use the configured marks from grade_subject_settings
 * instead of the default 100 marks that were set when the exam was created.
 */

require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['sync_exam_id'])) {
    $exam_id = (int)$_POST['sync_exam_id'];
    
    try {
        $db->beginTransaction();
        
        // Get exam grade
        $stmt = $db->prepare("SELECT grade_id FROM exams_new WHERE id = ?");
        $stmt->execute([$exam_id]);
        $grade_id = $stmt->fetchColumn();
        
        if (!$grade_id) {
            throw new Exception("Exam not found");
        }
        
        // Get all exam subjects for this exam
        $stmt = $db->prepare("
            SELECT es.id, es.subject_id, es.total_marks as current_marks, es.pass_percentage as current_pass
            FROM exam_subjects_new es
            WHERE es.exam_id = ?
        ");
        $stmt->execute([$exam_id]);
        $exam_subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $updated_count = 0;
        $skipped_count = 0;
        
        foreach ($exam_subjects as $exam_subject) {
            // Check if there's a grade-specific setting for this subject
            $stmt = $db->prepare("
                SELECT total_marks, pass_mark 
                FROM grade_subject_settings 
                WHERE grade_id = ? AND subject_id = ?
            ");
            $stmt->execute([$grade_id, $exam_subject['subject_id']]);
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
                
                $updated_count++;
            } else {
                $skipped_count++;
            }
        }
        
        $db->commit();
        
        $message = "✅ Sync completed! Updated: $updated_count subjects, Skipped: $skipped_count (no custom settings)";
        $message_type = 'success';
        
    } catch (Exception $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        $message = "❌ Error: " . $e->getMessage();
        $message_type = 'error';
    }
}

// Get all exams
$stmt = $db->query("
    SELECT e.id, e.exam_name, e.status, g.grade_name, t.term_name, ay.year_name,
           COUNT(es.id) as subject_count
    FROM exams_new e
    JOIN cbc_grades g ON e.grade_id = g.id
    JOIN terms t ON e.term_id = t.id
    JOIN academic_years ay ON e.academic_year_id = ay.id
    LEFT JOIN exam_subjects_new es ON e.id = es.exam_id
    GROUP BY e.id
    ORDER BY e.created_at DESC
");
$exams = $stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = "Sync Exam Marks with Settings";
include 'includes/header.php';
?>

<style>
.sync-container {
    max-width: 1200px;
    margin: 0 auto;
    padding: 24px;
}

.info-box {
    background: #e3f2fd;
    border-left: 4px solid #1976d2;
    padding: 16px;
    margin-bottom: 24px;
    border-radius: 4px;
}

.exam-card {
    background: white;
    border-radius: 8px;
    padding: 20px;
    margin-bottom: 16px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.exam-info h3 {
    margin: 0 0 8px 0;
    color: #202124;
}

.exam-meta {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
    margin-bottom: 8px;
}

.badge {
    padding: 4px 12px;
    border-radius: 12px;
    font-size: 12px;
    font-weight: 500;
}

.badge-grade { background: #e8f5e9; color: #2e7d32; }
.badge-term { background: #fff3e0; color: #f57c00; }
.badge-year { background: #f3e5f5; color: #7b1fa2; }
.badge-status { background: #e0e0e0; color: #5f6368; }

.btn {
    padding: 10px 20px;
    border: none;
    border-radius: 4px;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    text-decoration: none;
    transition: all 0.2s;
}

.btn-primary { background: #1976d2; color: white; }
.btn-success { background: #2e7d32; color: white; }
.btn:hover { opacity: 0.9; transform: translateY(-1px); }

.message {
    padding: 16px;
    border-radius: 4px;
    margin-bottom: 20px;
}

.message.success {
    background: #e8f5e9;
    color: #2e7d32;
    border-left: 4px solid #2e7d32;
}

.message.error {
    background: #ffebee;
    color: #c62828;
    border-left: 4px solid #c62828;
}
</style>

<div class="sync-container">
    <h1 style="margin: 0 0 8px 0;">Sync Exam Marks with Grade Settings</h1>
    <p style="color: #5f6368; margin: 0 0 24px 0;">Update existing exams to use the configured "out of" marks from Subject Settings</p>
    
    <?php if ($message): ?>
        <div class="message <?php echo $message_type; ?>">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>
    
    <div class="info-box">
        <h4 style="margin: 0 0 8px 0; color: #1976d2;">ℹ️ How This Works</h4>
        <p style="margin: 0; color: #5f6368;">
            When you create an exam before configuring Subject Settings, it uses default marks (100). 
            This tool updates existing exams to use the custom marks you've configured in Subject Settings 
            (e.g., Kiswahili out of 20, Mathematics out of 50, etc.).
        </p>
    </div>
    
    <?php if (empty($exams)): ?>
        <div style="text-align: center; padding: 60px 20px; color: #5f6368;">
            <span class="material-icons" style="font-size: 64px; color: #e0e0e0;">assignment</span>
            <h3>No Exams Found</h3>
            <p>Create some exams first, then come back here to sync them.</p>
        </div>
    <?php else: ?>
        <h3 style="margin: 24px 0 16px 0;">Select Exam to Sync</h3>
        
        <?php foreach ($exams as $exam): ?>
            <div class="exam-card">
                <div class="exam-info">
                    <h3><?php echo htmlspecialchars($exam['exam_name']); ?></h3>
                    <div class="exam-meta">
                        <span class="badge badge-grade"><?php echo htmlspecialchars($exam['grade_name']); ?></span>
                        <span class="badge badge-term"><?php echo htmlspecialchars($exam['term_name']); ?></span>
                        <span class="badge badge-year"><?php echo htmlspecialchars($exam['year_name']); ?></span>
                        <span class="badge badge-status"><?php echo htmlspecialchars($exam['status']); ?></span>
                    </div>
                    <p style="margin: 0; font-size: 13px; color: #5f6368;">
                        <?php echo $exam['subject_count']; ?> subjects
                    </p>
                </div>
                <form method="POST" style="display: inline;">
                    <input type="hidden" name="sync_exam_id" value="<?php echo $exam['id']; ?>">
                    <button type="submit" class="btn btn-primary" onclick="return confirm('Sync this exam with current Subject Settings?')">
                        <span class="material-icons">sync</span>
                        Sync Marks
                    </button>
                </form>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
    
    <div style="margin-top: 32px; padding-top: 24px; border-top: 1px solid #e0e0e0;">
        <a href="new_exams.php" class="btn" style="background: #5f6368; color: white;">
            <span class="material-icons">arrow_back</span>
            Back to Exams
        </a>
        <a href="academic_configuration.php" class="btn" style="background: #f57c00; color: white; margin-left: 12px;">
            <span class="material-icons">settings</span>
            Subject Settings
        </a>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
