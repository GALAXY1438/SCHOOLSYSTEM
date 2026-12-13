<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('teacher');

$db = (new Database())->connect();

// Get teacher information
$stmt = $db->prepare("SELECT id FROM teachers WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$teacher = $stmt->fetch();

if (!$teacher) {
    die("Teacher record not found");
}

// Get teacher's assigned classes with subjects
$stmt = $db->prepare("
    SELECT 
        c.id as class_id,
        c.class_name,
        c.grade_level,
        GROUP_CONCAT(DISTINCT s.subject_name ORDER BY s.subject_name SEPARATOR ', ') as subjects,
        COUNT(DISTINCT st.id) as student_count
    FROM teacher_subject_assignments tsa
    JOIN classes c ON tsa.class_id = c.id
    JOIN subjects s ON tsa.subject_id = s.id
    LEFT JOIN students st ON st.class_id = c.id AND st.status = 'active'
    WHERE tsa.teacher_id = ? AND tsa.is_active = TRUE
    GROUP BY c.id, c.class_name, c.grade_level
    ORDER BY c.class_name
");
$stmt->execute([$teacher['id']]);
$classes = $stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = "My Classes";
include 'includes/header.php';
?>

<style>
.classes-container {
    padding: 24px;
    max-width: 1400px;
    margin: 0 auto;
}

.page-header {
    margin-bottom: 24px;
}

.page-header h1 {
    font-size: 28px;
    font-weight: 500;
    color: #202124;
    margin-bottom: 8px;
}

.page-subtitle {
    font-size: 14px;
    color: #5f6368;
}

.classes-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
    gap: 24px;
}

.class-card {
    background: white;
    border-radius: 12px;
    padding: 24px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.12), 0 1px 2px rgba(0,0,0,0.24);
    transition: all 0.3s;
    border-top: 4px solid #2e7d32;
}

.class-card:hover {
    box-shadow: 0 4px 8px rgba(0,0,0,0.16), 0 3px 6px rgba(0,0,0,0.23);
    transform: translateY(-2px);
}

.class-header {
    display: flex;
    align-items: center;
    gap: 16px;
    margin-bottom: 16px;
}

.class-icon {
    width: 56px;
    height: 56px;
    border-radius: 12px;
    background: linear-gradient(135deg, #2e7d32 0%, #4caf50 100%);
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
}

.class-icon .material-icons {
    font-size: 32px;
}

.class-info h3 {
    font-size: 20px;
    font-weight: 500;
    color: #202124;
    margin-bottom: 4px;
}

.grade-badge {
    display: inline-block;
    padding: 4px 12px;
    background: #e8f5e9;
    color: #2e7d32;
    border-radius: 12px;
    font-size: 12px;
    font-weight: 500;
}

.class-details {
    margin-top: 16px;
    padding-top: 16px;
    border-top: 1px solid #e0e0e0;
}

.detail-item {
    display: flex;
    align-items: start;
    gap: 12px;
    margin-bottom: 12px;
    font-size: 14px;
    color: #5f6368;
}

.detail-item .material-icons {
    font-size: 20px;
    color: #2e7d32;
}

.detail-item strong {
    color: #202124;
}

.class-actions {
    display: flex;
    gap: 12px;
    margin-top: 20px;
}

.btn-action {
    flex: 1;
    padding: 10px 16px;
    border: none;
    border-radius: 6px;
    font-size: 13px;
    font-weight: 500;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    transition: all 0.2s;
    text-decoration: none;
}

.btn-primary {
    background: linear-gradient(135deg, #2e7d32 0%, #4caf50 100%);
    color: white;
}

.btn-primary:hover {
    transform: translateY(-1px);
    box-shadow: 0 4px 8px rgba(46, 125, 50, 0.3);
}

.btn-secondary {
    background: #f8f9fa;
    color: #5f6368;
    border: 1px solid #dadce0;
}

.btn-secondary:hover {
    background: #e8eaed;
}

.btn-action .material-icons {
    font-size: 18px;
}

.empty-state {
    text-align: center;
    padding: 80px 20px;
    color: #5f6368;
}

.empty-state .material-icons {
    font-size: 80px;
    color: #dadce0;
    margin-bottom: 16px;
}

.empty-state h3 {
    font-size: 20px;
    color: #202124;
    margin-bottom: 8px;
}

.stats-bar {
    display: flex;
    gap: 16px;
    margin-top: 16px;
    padding: 12px;
    background: #f8f9fa;
    border-radius: 8px;
}

.stat-item {
    flex: 1;
    text-align: center;
}

.stat-number {
    font-size: 24px;
    font-weight: 600;
    color: #2e7d32;
}

.stat-label {
    font-size: 12px;
    color: #5f6368;
    margin-top: 4px;
}
</style>

<div class="classes-container">
    <div class="page-header">
        <h1>My Classes</h1>
        <p class="page-subtitle">Classes you are teaching this academic year</p>
    </div>
    
    <?php if (empty($classes)): ?>
    <div class="empty-state">
        <span class="material-icons">school</span>
        <h3>No Classes Assigned</h3>
        <p>You don't have any classes assigned yet. Contact the administrator.</p>
    </div>
    <?php else: ?>
    <div class="classes-grid">
        <?php foreach ($classes as $class): ?>
        <div class="class-card">
            <div class="class-header">
                <div class="class-icon">
                    <span class="material-icons">school</span>
                </div>
                <div class="class-info">
                    <h3><?php echo htmlspecialchars($class['class_name']); ?></h3>
                    <span class="grade-badge">Grade <?php echo htmlspecialchars($class['grade_level']); ?></span>
                </div>
            </div>
            
            <div class="class-details">
                <div class="detail-item">
                    <span class="material-icons">groups</span>
                    <div>
                        <strong><?php echo $class['student_count']; ?></strong> Students
                    </div>
                </div>
                
                <div class="detail-item">
                    <span class="material-icons">book</span>
                    <div>
                        <strong>Subjects:</strong><br>
                        <?php echo htmlspecialchars($class['subjects']); ?>
                    </div>
                </div>
            </div>
            
            <div class="class-actions">
                <a href="my_students.php?class_id=<?php echo $class['class_id']; ?>" class="btn-action btn-primary">
                    <span class="material-icons">groups</span>
                    View Students
                </a>
                <a href="mark_attendance.php?class_id=<?php echo $class['class_id']; ?>" class="btn-action btn-secondary">
                    <span class="material-icons">how_to_reg</span>
                    Attendance
                </a>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

<?php include 'includes/teacher_bottom_nav.php'; ?>
<?php include 'includes/footer.php'; ?>
