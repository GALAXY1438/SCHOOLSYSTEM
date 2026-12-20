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

// Get filter parameters
$class_filter = isset($_GET['class_id']) ? (int)$_GET['class_id'] : 0;
$search = isset($_GET['search']) ? sanitize($_GET['search']) : '';

// Get teacher's assigned classes for filter dropdown
$stmt = $db->prepare("
    SELECT DISTINCT c.id, c.class_name, c.grade_level
    FROM teacher_subject_assignments tsa
    JOIN classes c ON tsa.class_id = c.id
    WHERE tsa.teacher_id = ? AND tsa.is_active = TRUE
    ORDER BY c.class_name
");
$stmt->execute([$teacher['id']]);
$teacher_classes = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Build query for students
$query = "
    SELECT DISTINCT
        s.id,
        s.admission_number,
        s.first_name,
        s.last_name,
        s.date_of_birth,
        s.gender,
        c.class_name,
        c.grade_level,
        u.phone as parent_phone,
        u.email as parent_email
    FROM students s
    JOIN classes c ON s.class_id = c.id
    JOIN teacher_subject_assignments tsa ON s.class_id = tsa.class_id
    LEFT JOIN student_parents sp ON s.id = sp.student_id AND sp.is_primary = TRUE
    LEFT JOIN parents p ON sp.parent_id = p.id
    LEFT JOIN users u ON p.user_id = u.id
    WHERE tsa.teacher_id = ? 
    AND tsa.is_active = TRUE
    AND s.status = 'active'
";

$params = [$teacher['id']];

if ($class_filter > 0) {
    $query .= " AND s.class_id = ?";
    $params[] = $class_filter;
}

if (!empty($search)) {
    $query .= " AND (s.first_name LIKE ? OR s.last_name LIKE ? OR s.admission_number LIKE ?)";
    $search_param = "%$search%";
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
}

$query .= " ORDER BY c.class_name, s.first_name, s.last_name";

$stmt = $db->prepare($query);
$stmt->execute($params);
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = "My Students";
$page_subtitle = "Students in your assigned classes";
include 'includes/teacher_material_header.php';
?>

<style>
.students-container {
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

.filters-bar {
    background: white;
    border-radius: 8px;
    padding: 20px;
    margin-bottom: 24px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.12);
    display: flex;
    gap: 16px;
    flex-wrap: wrap;
}

.filter-group {
    flex: 1;
    min-width: 200px;
}

.filter-group label {
    display: block;
    font-size: 13px;
    font-weight: 500;
    color: #5f6368;
    margin-bottom: 8px;
}

.filter-control {
    width: 100%;
    padding: 10px 12px;
    border: 1px solid #dadce0;
    border-radius: 6px;
    font-size: 14px;
}

.filter-control:focus {
    outline: none;
    border-color: #2e7d32;
    box-shadow: 0 0 0 2px rgba(46, 125, 50, 0.1);
}

.btn-filter {
    background: linear-gradient(135deg, #2e7d32 0%, #4caf50 100%);
    color: white;
    border: none;
    padding: 10px 24px;
    border-radius: 6px;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    display: flex;
    align-items: center;
    gap: 8px;
    align-self: flex-end;
}

.btn-filter:hover {
    transform: translateY(-1px);
    box-shadow: 0 4px 8px rgba(46, 125, 50, 0.3);
}

.students-table-container {
    background: white;
    border-radius: 8px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.12);
    overflow: hidden;
}

.table-header {
    padding: 16px 20px;
    background: linear-gradient(135deg, #2e7d32 0%, #4caf50 100%);
    color: white;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.table-header h2 {
    font-size: 18px;
    font-weight: 500;
}

.students-table {
    width: 100%;
    border-collapse: collapse;
}

.students-table thead {
    background: #f8f9fa;
}

.students-table th {
    padding: 12px 16px;
    text-align: left;
    font-size: 13px;
    font-weight: 600;
    color: #202124;
    border-bottom: 2px solid #e0e0e0;
}

.students-table td {
    padding: 16px;
    border-bottom: 1px solid #e0e0e0;
    font-size: 14px;
    color: #5f6368;
}

.students-table tbody tr:hover {
    background: #f8f9fa;
}

.student-name {
    font-weight: 500;
    color: #202124;
    display: flex;
    align-items: center;
    gap: 12px;
}

.student-avatar {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    background: linear-gradient(135deg, #2e7d32 0%, #4caf50 100%);
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-weight: 600;
    font-size: 16px;
}

.gender-badge {
    padding: 4px 8px;
    border-radius: 12px;
    font-size: 11px;
    font-weight: 500;
}

.gender-male {
    background: #e3f2fd;
    color: #1565c0;
}

.gender-female {
    background: #fce4ec;
    color: #c2185b;
}

.btn-action {
    padding: 6px 12px;
    border: none;
    border-radius: 4px;
    font-size: 12px;
    font-weight: 500;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 4px;
    text-decoration: none;
    transition: all 0.2s;
}

.btn-view {
    background: #e8f5e9;
    color: #2e7d32;
}

.btn-view:hover {
    background: #c8e6c9;
}

.btn-action .mi {
    font-size: 16px;
}

.empty-state {
    text-align: center;
    padding: 60px 20px;
    color: #5f6368;
}

.empty-state .mi {
    font-size: 64px;
    color: #dadce0;
    margin-bottom: 16px;
}

.stats-summary {
    display: flex;
    gap: 16px;
    margin-bottom: 24px;
}

.stat-card {
    flex: 1;
    background: white;
    border-radius: 8px;
    padding: 20px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.12);
    display: flex;
    align-items: center;
    gap: 16px;
}

.stat-icon {
    width: 56px;
    height: 56px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
}

.stat-icon.green {
    background: linear-gradient(135deg, #2e7d32 0%, #4caf50 100%);
    color: white;
}

.stat-icon .mi {
    font-size: 32px;
}

.stat-info h3 {
    font-size: 28px;
    font-weight: 600;
    color: #202124;
    margin-bottom: 4px;
}

.stat-info p {
    font-size: 13px;
    color: #5f6368;
}

/* Mobile Responsive */
@media (max-width: 768px) {
    .students-container {
        padding: 16px;
        max-width: 100%;
        overflow-x: hidden;
    }
    
    .filters-bar {
        padding: 16px;
        flex-direction: column;
    }
    
    .filter-group {
        min-width: 100%;
    }
    
    .stats-summary {
        flex-direction: column;
    }
    
    .students-table-container {
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
    }
    
    .students-table {
        min-width: 600px;
    }
    
    .table-header {
        padding: 16px;
    }
}
</style>

<div class="container">
<div class="students-container">
    <div class="page-header">
        <h1>My Students</h1>
        <p class="page-subtitle">Students in your assigned classes</p>
    </div>
    
    <div class="stats-summary">
        <div class="stat-card">
            <div class="stat-icon green">
                <span class="mi mi-groups"></span>
            </div>
            <div class="stat-info">
                <h3><?php echo count($students); ?></h3>
                <p>Total Students</p>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon green">
                <span class="mi mi-school"></span>
            </div>
            <div class="stat-info">
                <h3><?php echo count($teacher_classes); ?></h3>
                <p>Classes</p>
            </div>
        </div>
    </div>
    
    <form method="GET" class="filters-bar">
        <div class="filter-group">
            <label>Filter by Class</label>
            <select name="class_id" class="filter-control">
                <option value="0">All Classes</option>
                <?php foreach ($teacher_classes as $class): ?>
                <option value="<?php echo $class['id']; ?>" <?php echo $class_filter == $class['id'] ? 'selected' : ''; ?>>
                    <?php echo htmlspecialchars($class['class_name']); ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
        
        <div class="filter-group">
            <label>Search Student</label>
            <input type="text" name="search" class="filter-control" placeholder="Name or admission number..." value="<?php echo htmlspecialchars($search); ?>">
        </div>
        
        <button type="submit" class="btn-filter">
            <span class="mi mi-search"></span>
            Filter
        </button>
    </form>
    
    <?php if (empty($students)): ?>
    <div class="students-table-container">
        <div class="empty-state">
            <span class="mi mi-groups"></span>
            <h3>No Students Found</h3>
            <p>No students match your search criteria</p>
        </div>
    </div>
    <?php else: ?>
    <div class="students-table-container">
        <div class="table-header">
            <h2>Students (<?php echo count($students); ?>)</h2>
        </div>
        
        <table class="students-table">
            <thead>
                <tr>
                    <th>Admission No.</th>
                    <th>Student Name</th>
                    <th>Class</th>
                    <th>Gender</th>
                    <th>Age</th>
                    <th>Parent Contact</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($students as $student): 
                    $age_display = '—';
                    if (!empty($student['date_of_birth'])) {
                        $dob = date_create($student['date_of_birth']);
                        if ($dob) {
                            $age_display = date_diff($dob, date_create('today'))->y . ' years';
                        }
                    }
                    $initials = strtoupper(substr($student['first_name'], 0, 1) . substr($student['last_name'], 0, 1));
                ?>
                <tr>
                    <td><?php echo htmlspecialchars($student['admission_number']); ?></td>
                    <td>
                        <div class="student-name">
                            <div class="student-avatar"><?php echo $initials; ?></div>
                            <span><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></span>
                        </div>
                    </td>
                    <td><?php echo htmlspecialchars($student['class_name']); ?></td>
                    <td>
                        <span class="gender-badge gender-<?php echo strtolower($student['gender']); ?>">
                            <?php echo htmlspecialchars($student['gender']); ?>
                        </span>
                    </td>
                    <td><?php echo $age_display; ?></td>
                    <td>
                        <?php if ($student['parent_phone']): ?>
                            <div style="font-size: 13px;">
                                <div><?php echo htmlspecialchars($student['parent_phone']); ?></div>
                                <?php if ($student['parent_email']): ?>
                                <div style="color: #9e9e9e;"><?php echo htmlspecialchars($student['parent_email']); ?></div>
                                <?php endif; ?>
                            </div>
                        <?php else: ?>
                            <span style="color: #9e9e9e;">-</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <a href="student_profile?id=<?php echo $student['id']; ?>" class="btn-action btn-view">
                            <span class="mi mi-visibility"></span>
                            View
                        </a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>
</div>

<?php include 'includes/teacher_bottom_nav.php'; ?>
<?php include 'includes/footer.php'; ?>
