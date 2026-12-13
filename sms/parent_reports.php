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
    SELECT s.id, s.first_name, s.last_name, s.admission_number, c.class_name, c.grade_level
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
$selected_child = null;

foreach ($children as $child) {
    if ($child['id'] == $selected_child_id) {
        $selected_child = $child;
        break;
    }
}

// Get available exam reports for this student
$exam_reports = [];
if ($selected_child_id > 0) {
    $stmt = $db->prepare("
        SELECT DISTINCT
            e.id,
            e.exam_name,
            et.type_name as exam_type,
            ay.year_name as academic_year,
            t.term_name as term,
            e.exam_date,
            COUNT(DISTINCT ser.subject_id) as subjects_count
        FROM exams_new e
        JOIN exam_types et ON e.exam_type_id = et.id
        JOIN academic_years ay ON e.academic_year_id = ay.id
        JOIN terms t ON e.term_id = t.id
        JOIN student_exam_results_new ser ON e.id = ser.exam_id
        WHERE ser.student_id = ?
        GROUP BY e.id, e.exam_name, et.type_name, ay.year_name, t.term_name, e.exam_date
        ORDER BY e.exam_date DESC
    ");
    $stmt->execute([$selected_child_id]);
    $exam_reports = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$page_title = "Reports";
$page_subtitle = "View and download reports";
include 'includes/parent_material_header.php';
?>

<style>
.reports-container {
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

.reports-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
    gap: 20px;
}

.report-card {
    background: white;
    border-radius: 12px;
    padding: 24px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.12);
    transition: all 0.3s;
    border-top: 4px solid #ff9800;
}

.report-card:hover {
    box-shadow: 0 4px 8px rgba(0,0,0,0.16);
    transform: translateY(-2px);
}

.report-icon {
    width: 56px;
    height: 56px;
    border-radius: 12px;
    background: linear-gradient(135deg, #ff6f00 0%, #ff9800 100%);
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    margin-bottom: 16px;
}

.report-icon .material-icons {
    font-size: 32px;
}

.report-title {
    font-size: 18px;
    font-weight: 500;
    color: #202124;
    margin-bottom: 8px;
}

.report-meta {
    display: flex;
    flex-direction: column;
    gap: 8px;
    margin-bottom: 16px;
    font-size: 13px;
    color: #5f6368;
}

.meta-row {
    display: flex;
    align-items: center;
    gap: 8px;
}

.meta-row .material-icons {
    font-size: 18px;
    color: #ff9800;
}

.report-actions {
    display: flex;
    gap: 12px;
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
    text-decoration: none;
    transition: all 0.2s;
}

.btn-primary {
    background: linear-gradient(135deg, #ff6f00 0%, #ff9800 100%);
    color: white;
}

.btn-primary:hover {
    transform: translateY(-1px);
    box-shadow: 0 4px 8px rgba(255, 111, 0, 0.3);
}

.btn-secondary {
    background: #fff3e0;
    color: #e65100;
    border: 1px solid #ffb74d;
}

.btn-secondary:hover {
    background: #ffe0b2;
}

.btn-action .material-icons {
    font-size: 18px;
}

.empty-state {
    text-align: center;
    padding: 60px 20px;
    color: #5f6368;
    background: white;
    border-radius: 12px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.12);
}

.empty-state .material-icons {
    font-size: 64px;
    color: #dadce0;
    margin-bottom: 16px;
}

.section-title {
    font-size: 20px;
    font-weight: 500;
    color: #202124;
    margin: 32px 0 16px 0;
    padding-bottom: 8px;
    border-bottom: 2px solid #e0e0e0;
}

.section-title:first-child {
    margin-top: 0;
}
</style>

<div class="reports-container">
    <div class="page-header">
        <h1>Reports & Documents</h1>
        <p class="page-subtitle">View and download academic reports</p>
    </div>
    
    <?php if (!empty($children)): ?>
    <div class="child-selector">
        <label>Select Child</label>
        <select onchange="window.location.href='parent_reports.php?student_id=' + this.value">
            <?php foreach ($children as $child): ?>
            <option value="<?php echo $child['id']; ?>" <?php echo $selected_child_id == $child['id'] ? 'selected' : ''; ?>>
                <?php echo htmlspecialchars($child['first_name'] . ' ' . $child['last_name'] . ' - ' . $child['class_name']); ?>
            </option>
            <?php endforeach; ?>
        </select>
    </div>
    
    <?php if ($selected_child): ?>
    
    <!-- Exam Reports Section -->
    <div class="section-title">Exam Reports</div>
    <?php if (empty($exam_reports)): ?>
    <div class="empty-state">
        <span class="material-icons">assessment</span>
        <h3>No Exam Reports</h3>
        <p>No exam results available yet</p>
    </div>
    <?php else: ?>
    <div class="reports-grid">
        <?php foreach ($exam_reports as $exam): ?>
        <div class="report-card">
            <div class="report-icon">
                <span class="material-icons">assessment</span>
            </div>
            <h3 class="report-title"><?php echo htmlspecialchars($exam['exam_name']); ?></h3>
            <div class="report-meta">
                <div class="meta-row">
                    <span class="material-icons">event</span>
                    <span><?php echo date('M j, Y', strtotime($exam['exam_date'])); ?></span>
                </div>
                <div class="meta-row">
                    <span class="material-icons">book</span>
                    <span><?php echo $exam['subjects_count']; ?> Subjects</span>
                </div>
                <div class="meta-row">
                    <span class="material-icons">school</span>
                    <span><?php echo htmlspecialchars($exam['academic_year'] . ' - Term ' . $exam['term']); ?></span>
                </div>
            </div>
            <div class="report-actions">
                <a href="parent_view_results.php?student_id=<?php echo $selected_child_id; ?>&exam_id=<?php echo $exam['id']; ?>" class="btn-action btn-secondary">
                    <span class="material-icons">visibility</span>
                    View Results
                </a>
                <a href="print_transcript.php?student_id=<?php echo $selected_child_id; ?>&exam_id=<?php echo $exam['id']; ?>" target="_blank" class="btn-action btn-primary">
                    <span class="material-icons">print</span>
                    Print
                </a>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
    
    <!-- Other Reports Section -->
    <div class="section-title">Other Reports</div>
    <div class="reports-grid">
        <div class="report-card">
            <div class="report-icon">
                <span class="material-icons">how_to_reg</span>
            </div>
            <h3 class="report-title">Attendance Report</h3>
            <div class="report-meta">
                <div class="meta-row">
                    <span class="material-icons">info</span>
                    <span>View attendance history and statistics</span>
                </div>
            </div>
            <div class="report-actions">
                <a href="attendance_reports.php?student_id=<?php echo $selected_child_id; ?>" class="btn-action btn-primary">
                    <span class="material-icons">visibility</span>
                    View Report
                </a>
            </div>
        </div>
        
        <div class="report-card">
            <div class="report-icon">
                <span class="material-icons">account_balance_wallet</span>
            </div>
            <h3 class="report-title">Fee Statement</h3>
            <div class="report-meta">
                <div class="meta-row">
                    <span class="material-icons">info</span>
                    <span>View fee payments and balance</span>
                </div>
            </div>
            <div class="report-actions">
                <a href="fee_statements.php?student_id=<?php echo $selected_child_id; ?>" class="btn-action btn-primary">
                    <span class="material-icons">visibility</span>
                    View Statement
                </a>
            </div>
        </div>
        
        <div class="report-card">
            <div class="report-icon">
                <span class="material-icons">assignment</span>
            </div>
            <h3 class="report-title">Assignments Report</h3>
            <div class="report-meta">
                <div class="meta-row">
                    <span class="material-icons">info</span>
                    <span>View homework and assignment submissions</span>
                </div>
            </div>
            <div class="report-actions">
                <a href="parent_assignments.php?student_id=<?php echo $selected_child_id; ?>" class="btn-action btn-primary">
                    <span class="material-icons">visibility</span>
                    View Assignments
                </a>
            </div>
        </div>
    </div>
    
    <?php endif; ?>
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
