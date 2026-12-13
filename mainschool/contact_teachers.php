<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('parent');

$db = (new Database())->connect();

// Get parent information
$stmt = $db->prepare("SELECT id FROM parents WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$parent = $stmt->fetch();

if (!$parent) {
    die("Parent record not found");
}

// Get all children
$stmt = $db->prepare("
    SELECT s.id, s.first_name, s.last_name, s.class_id, c.class_name
    FROM students s
    JOIN student_parents sp ON s.id = sp.student_id
    JOIN classes c ON s.class_id = c.id
    WHERE sp.parent_id = ? AND s.status = 'active'
    ORDER BY s.first_name
");
$stmt->execute([$parent['id']]);
$children = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get selected child
$selected_child_id = isset($_GET['student_id']) ? (int)$_GET['student_id'] : ($children[0]['id'] ?? 0);

// Get teachers for the selected child's class
$teachers = [];
if ($selected_child_id > 0) {
    // Get class_id for selected child
    $stmt = $db->prepare("SELECT class_id FROM students WHERE id = ?");
    $stmt->execute([$selected_child_id]);
    $student = $stmt->fetch();
    
    if ($student) {
        // Get all teachers teaching this class
        $stmt = $db->prepare("
            SELECT DISTINCT
                t.id,
                u.full_name as teacher_name,
                u.email,
                u.phone,
                GROUP_CONCAT(DISTINCT s.subject_name ORDER BY s.subject_name SEPARATOR ', ') as subjects
            FROM teacher_subject_assignments tsa
            JOIN teachers t ON tsa.teacher_id = t.id
            JOIN users u ON t.user_id = u.id
            JOIN subjects s ON tsa.subject_id = s.id
            WHERE tsa.class_id = ? AND tsa.is_active = TRUE
            GROUP BY t.id, u.full_name, u.email, u.phone
            ORDER BY u.full_name
        ");
        $stmt->execute([$student['class_id']]);
        $teachers = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Get class teacher
        $stmt = $db->prepare("
            SELECT t.id, u.full_name as teacher_name, u.email, u.phone
            FROM classes c
            JOIN teachers t ON c.class_teacher_id = t.id
            JOIN users u ON t.user_id = u.id
            WHERE c.id = ?
        ");
        $stmt->execute([$student['class_id']]);
        $class_teacher = $stmt->fetch();
    }
}

$page_title = "Contact Teachers";
$page_subtitle = "Send messages to your children's teachers";
include 'includes/parent_material_header.php';
?>

<style>
.contact-container {
    padding: 24px;
    max-width: 1200px;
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

.child-selector {
    background: white;
    border-radius: 8px;
    padding: 20px;
    margin-bottom: 24px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.12);
}

.child-selector label {
    display: block;
    font-size: 14px;
    font-weight: 500;
    color: #5f6368;
    margin-bottom: 8px;
}

.child-selector select {
    width: 100%;
    max-width: 400px;
    padding: 10px 12px;
    border: 1px solid #dadce0;
    border-radius: 6px;
    font-size: 14px;
}

.class-teacher-card {
    background: linear-gradient(135deg, #fff3e0 0%, #ffe0b2 100%);
    border-radius: 12px;
    padding: 24px;
    margin-bottom: 24px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    border-left: 6px solid #ff9800;
}

.class-teacher-card h2 {
    font-size: 18px;
    font-weight: 500;
    color: #202124;
    margin-bottom: 16px;
    display: flex;
    align-items: center;
    gap: 8px;
}

.class-teacher-card .material-icons {
    color: #ff9800;
}

.teachers-section {
    background: white;
    border-radius: 12px;
    padding: 24px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.12);
}

.teachers-section h2 {
    font-size: 18px;
    font-weight: 500;
    color: #202124;
    margin-bottom: 20px;
}

.teachers-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
    gap: 20px;
}

.teacher-card {
    background: #f8f9fa;
    border-radius: 8px;
    padding: 20px;
    border: 1px solid #e0e0e0;
    transition: all 0.3s;
}

.teacher-card:hover {
    box-shadow: 0 4px 8px rgba(0,0,0,0.1);
    transform: translateY(-2px);
}

.teacher-header {
    display: flex;
    align-items: center;
    gap: 16px;
    margin-bottom: 16px;
}

.teacher-avatar {
    width: 56px;
    height: 56px;
    border-radius: 50%;
    background: linear-gradient(135deg, #ff6f00 0%, #ff9800 100%);
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-size: 20px;
    font-weight: 600;
}

.teacher-info h3 {
    font-size: 16px;
    font-weight: 500;
    color: #202124;
    margin-bottom: 4px;
}

.subjects-taught {
    font-size: 13px;
    color: #5f6368;
}

.contact-details {
    display: flex;
    flex-direction: column;
    gap: 12px;
}

.contact-item {
    display: flex;
    align-items: center;
    gap: 10px;
    font-size: 14px;
    color: #5f6368;
}

.contact-item .material-icons {
    font-size: 20px;
    color: #ff9800;
}

.contact-item a {
    color: #1976d2;
    text-decoration: none;
}

.contact-item a:hover {
    text-decoration: underline;
}

.contact-actions {
    display: flex;
    gap: 8px;
    margin-top: 16px;
    padding-top: 16px;
    border-top: 1px solid #e0e0e0;
}

.btn-contact {
    flex: 1;
    padding: 8px 12px;
    border: none;
    border-radius: 6px;
    font-size: 13px;
    font-weight: 500;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    text-decoration: none;
    transition: all 0.2s;
}

.btn-email {
    background: #e3f2fd;
    color: #1565c0;
}

.btn-email:hover {
    background: #bbdefb;
}

.btn-phone {
    background: #e8f5e9;
    color: #2e7d32;
}

.btn-phone:hover {
    background: #c8e6c9;
}

.btn-contact .material-icons {
    font-size: 18px;
}

.empty-state {
    text-align: center;
    padding: 60px 20px;
    color: #5f6368;
}

.empty-state .material-icons {
    font-size: 64px;
    color: #dadce0;
    margin-bottom: 16px;
}
</style>

<div class="contact-container">
    <div class="page-header">
        <h1>Contact Teachers</h1>
        <p class="page-subtitle">Get in touch with your child's teachers</p>
    </div>
    
    <?php if (!empty($children)): ?>
    <div class="child-selector">
        <label>Select Child</label>
        <select onchange="window.location.href='contact_teachers.php?student_id=' + this.value">
            <?php foreach ($children as $child): ?>
            <option value="<?php echo $child['id']; ?>" <?php echo $selected_child_id == $child['id'] ? 'selected' : ''; ?>>
                <?php echo htmlspecialchars($child['first_name'] . ' ' . $child['last_name'] . ' - ' . $child['class_name']); ?>
            </option>
            <?php endforeach; ?>
        </select>
    </div>
    
    <?php if (isset($class_teacher) && $class_teacher): ?>
    <div class="class-teacher-card">
        <h2>
            <span class="material-icons">star</span>
            Class Teacher
        </h2>
        <div class="teacher-header">
            <div class="teacher-avatar">
                <?php echo strtoupper(substr($class_teacher['teacher_name'], 0, 2)); ?>
            </div>
            <div class="teacher-info">
                <h3><?php echo htmlspecialchars($class_teacher['teacher_name']); ?></h3>
                <div class="subjects-taught">Class Teacher</div>
            </div>
        </div>
        <div class="contact-details">
            <?php if ($class_teacher['email']): ?>
            <div class="contact-item">
                <span class="material-icons">email</span>
                <a href="mailto:<?php echo htmlspecialchars($class_teacher['email']); ?>">
                    <?php echo htmlspecialchars($class_teacher['email']); ?>
                </a>
            </div>
            <?php endif; ?>
            <?php if ($class_teacher['phone']): ?>
            <div class="contact-item">
                <span class="material-icons">phone</span>
                <a href="tel:<?php echo htmlspecialchars($class_teacher['phone']); ?>">
                    <?php echo htmlspecialchars($class_teacher['phone']); ?>
                </a>
            </div>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>
    
    <div class="teachers-section">
        <h2>Subject Teachers</h2>
        
        <?php if (empty($teachers)): ?>
        <div class="empty-state">
            <span class="material-icons">school</span>
            <h3>No Teachers Found</h3>
            <p>No teachers assigned to this class yet</p>
        </div>
        <?php else: ?>
        <div class="teachers-grid">
            <?php foreach ($teachers as $teacher): 
                $initials = '';
                $names = explode(' ', $teacher['teacher_name']);
                foreach ($names as $name) {
                    $initials .= strtoupper(substr($name, 0, 1));
                }
                $initials = substr($initials, 0, 2);
            ?>
            <div class="teacher-card">
                <div class="teacher-header">
                    <div class="teacher-avatar"><?php echo $initials; ?></div>
                    <div class="teacher-info">
                        <h3><?php echo htmlspecialchars($teacher['teacher_name']); ?></h3>
                        <div class="subjects-taught"><?php echo htmlspecialchars($teacher['subjects']); ?></div>
                    </div>
                </div>
                
                <div class="contact-details">
                    <?php if ($teacher['email']): ?>
                    <div class="contact-item">
                        <span class="material-icons">email</span>
                        <span><?php echo htmlspecialchars($teacher['email']); ?></span>
                    </div>
                    <?php endif; ?>
                    <?php if ($teacher['phone']): ?>
                    <div class="contact-item">
                        <span class="material-icons">phone</span>
                        <span><?php echo htmlspecialchars($teacher['phone']); ?></span>
                    </div>
                    <?php endif; ?>
                </div>
                
                <div class="contact-actions">
                    <?php if ($teacher['email']): ?>
                    <a href="mailto:<?php echo htmlspecialchars($teacher['email']); ?>" class="btn-contact btn-email">
                        <span class="material-icons">email</span>
                        Email
                    </a>
                    <?php endif; ?>
                    <?php if ($teacher['phone']): ?>
                    <a href="tel:<?php echo htmlspecialchars($teacher['phone']); ?>" class="btn-contact btn-phone">
                        <span class="material-icons">phone</span>
                        Call
                    </a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
    <?php else: ?>
    <div class="empty-state">
        <span class="material-icons">family_restroom</span>
        <h3>No Children Found</h3>
        <p>No children linked to your account</p>
    </div>
    <?php endif; ?>
</div>

<?php include 'includes/parent_bottom_nav.php'; ?>

</body>
</html>
