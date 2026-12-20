<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$page_title = "View Saved Results";
include 'includes/header.php';
?>

<div style="padding: 20px;">
    <h2>📊 Saved Exam Results</h2>
    <p>View all saved exam results in the system</p>

    <?php
    // Get all saved results
    $stmt = $db->query("
        SELECT 
            e.exam_name,
            c.class_name,
            CONCAT(s.first_name, ' ', s.last_name) as student_name,
            s.admission_number,
            sub.subject_name,
            ser.marks_obtained,
            ser.total_marks,
            ser.percentage,
            ser.grade,
            ser.remarks,
            ser.created_at
        FROM student_exam_results ser
        JOIN exams e ON ser.exam_id = e.id
        JOIN classes c ON e.class_id = c.id
        JOIN students s ON ser.student_id = s.id
        JOIN subjects sub ON ser.subject_id = sub.id
        ORDER BY e.exam_name, c.class_name, s.first_name, sub.subject_name
    ");
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    ?>

    <?php if (empty($results)): ?>
        <div style="text-align: center; padding: 40px; background: #f8f9fa; border-radius: 8px; margin: 20px 0;">
            <span class="mi mi-assignment" style="font-size: 64px; color: #e0e0e0;"></span>
            <h3>No Results Saved Yet</h3>
            <p>No exam results have been saved in the system.</p>
            <a href="new_exams" class="material-btn" style="background: #1976d2; color: white; text-decoration: none;">
                <span class="mi mi-edit"></span>
                Go to Key Results
            </a>
        </div>
    <?php else: ?>
        <div style="background: white; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); overflow: hidden;">
            <div style="padding: 16px; background: #f8f9fa; border-bottom: 1px solid #e0e0e0;">
                <strong>Total Results: <?php echo count($results); ?></strong>
            </div>
            
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse;">
                    <thead>
                        <tr style="background: #f8f9fa;">
                            <th style="padding: 12px; text-align: left; border-bottom: 1px solid #e0e0e0;">Exam</th>
                            <th style="padding: 12px; text-align: left; border-bottom: 1px solid #e0e0e0;">Class</th>
                            <th style="padding: 12px; text-align: left; border-bottom: 1px solid #e0e0e0;">Student</th>
                            <th style="padding: 12px; text-align: left; border-bottom: 1px solid #e0e0e0;">Subject</th>
                            <th style="padding: 12px; text-align: center; border-bottom: 1px solid #e0e0e0;">Marks</th>
                            <th style="padding: 12px; text-align: center; border-bottom: 1px solid #e0e0e0;">Percentage</th>
                            <th style="padding: 12px; text-align: center; border-bottom: 1px solid #e0e0e0;">Grade</th>
                            <th style="padding: 12px; text-align: left; border-bottom: 1px solid #e0e0e0;">Saved</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($results as $result): ?>
                        <tr style="border-bottom: 1px solid #f0f0f0;">
                            <td style="padding: 12px;"><?php echo htmlspecialchars($result['exam_name']); ?></td>
                            <td style="padding: 12px;"><?php echo htmlspecialchars($result['class_name']); ?></td>
                            <td style="padding: 12px;">
                                <strong><?php echo htmlspecialchars($result['student_name']); ?></strong><br>
                                <small style="color: #666;"><?php echo htmlspecialchars($result['admission_number']); ?></small>
                            </td>
                            <td style="padding: 12px;"><?php echo htmlspecialchars($result['subject_name']); ?></td>
                            <td style="padding: 12px; text-align: center;">
                                <strong><?php echo $result['marks_obtained']; ?></strong> / <?php echo $result['total_marks']; ?>
                            </td>
                            <td style="padding: 12px; text-align: center;">
                                <?php echo $result['percentage'] !== null ? number_format((float)$result['percentage'], 1) . '%' : 'ABS'; ?>
                            </td>
                            <td style="padding: 12px; text-align: center;">
                                <span style="padding: 4px 8px; border-radius: 12px; font-weight: 600; 
                                    <?php 
                                    $grade_colors = [
                                        '7' => 'background: #1b5e20; color: #ffffff;', // Exceeding Expectations
                                        '6' => 'background: #2e7d32; color: #ffffff;', // Above Expectations
                                        '5' => 'background: #388e3c; color: #ffffff;', // Meeting Expectations
                                        '4' => 'background: #fbc02d; color: #000000;', // Approaching Expectations
                                        '3' => 'background: #f57c00; color: #ffffff;', // Below Expectations
                                        '2' => 'background: #e64a19; color: #ffffff;', // Emerging
                                        '1' => 'background: #d32f2f; color: #ffffff;'  // Needs Support
                                    ];
                                    echo $grade_colors[$result['grade']] ?? $grade_colors['1'];
                                    ?>">
                                    <?php echo $result['grade']; ?>
                                </span>
                            </td>
                            <td style="padding: 12px;">
                                <small style="color: #666;">
                                    <?php echo date('M d, Y H:i', strtotime($result['created_at'])); ?>
                                </small>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div style="margin-top: 20px; text-align: center;">
            <a href="new_exams" class="material-btn" style="background: #1976d2; color: white; text-decoration: none;">
                <span class="mi mi-arrow_back"></span>
                Back to Exams
            </a>
        </div>
    <?php endif; ?>
</div>

<?php include 'includes/footer.php'; ?>