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

// Get all children linked to this parent
$stmt = $db->prepare("
    SELECT 
        s.id,
        s.admission_number,
        s.first_name,
        s.last_name,
        s.date_of_birth,
        s.gender,
        s.photo,
        c.class_name,
        c.grade_level,
        sp.relationship
    FROM students s
    JOIN student_parents sp ON s.id = sp.student_id
    JOIN classes c ON s.class_id = c.id
    WHERE sp.parent_id = ? AND s.status = 'active'
    ORDER BY s.first_name, s.last_name
");
$stmt->execute([$parent['id']]);
$children = $stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = "My Children";
$page_subtitle = "View and manage your children's information";
include 'includes/parent_material_header.php';
?>

<style>
html, body {
    max-width: 100vw;
    overflow-x: hidden;
}

body {
    padding-bottom: 70px;
}

.children-container {
    padding: 24px;
    max-width: 1400px;
    margin: 0 auto;
    width: 100%;
    overflow-x: hidden;
}

.page-header {
    margin-bottom: 32px;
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

.children-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
    gap: 24px;
    width: 100%;
}

.child-card {
    background: white;
    border-radius: 12px;
    padding: 24px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.12), 0 1px 2px rgba(0,0,0,0.24);
    transition: all 0.3s;
    border-top: 4px solid #ff9800;
}

.child-card:hover {
    box-shadow: 0 4px 8px rgba(0,0,0,0.16), 0 3px 6px rgba(0,0,0,0.23);
    transform: translateY(-2px);
}

.child-header {
    display: flex;
    align-items: center;
    gap: 20px;
    margin-bottom: 20px;
    padding-bottom: 20px;
    border-bottom: 1px solid #e0e0e0;
}

.child-photo {
    width: 80px;
    height: 80px;
    border-radius: 50%;
    background: linear-gradient(135deg, #ff6f00 0%, #ff9800 100%);
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-size: 32px;
    font-weight: 600;
    overflow: hidden;
}

.child-photo img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.child-info h3 {
    font-size: 20px;
    font-weight: 500;
    color: #202124;
    margin-bottom: 4px;
}

.admission-badge {
    display: inline-block;
    padding: 4px 12px;
    background: #fff3e0;
    color: #e65100;
    border-radius: 12px;
    font-size: 12px;
    font-weight: 500;
}

.child-details {
    margin-bottom: 20px;
}

.detail-row {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 12px;
    font-size: 14px;
}

.detail-row .mi {
    font-size: 20px;
    color: #ff9800;
}

.detail-label {
    color: #5f6368;
    min-width: 100px;
}

.detail-value {
    color: #202124;
    font-weight: 500;
}

.gender-badge {
    padding: 4px 12px;
    border-radius: 12px;
    font-size: 12px;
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

.child-actions {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 12px;
}

.action-btn {
    padding: 12px 16px;
    border: none;
    border-radius: 6px;
    font-size: 13px;
    font-weight: 500;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    text-decoration: none;
    transition: all 0.2s;
}

.action-btn.primary {
    background: linear-gradient(135deg, #ff6f00 0%, #ff9800 100%);
    color: white;
}

.action-btn.primary:hover {
    transform: translateY(-1px);
    box-shadow: 0 4px 8px rgba(255, 111, 0, 0.3);
}

.action-btn.secondary {
    background: #fff3e0;
    color: #e65100;
    border: 1px solid #ffb74d;
}

.action-btn.secondary:hover {
    background: #ffe0b2;
}

.action-btn .mi {
    font-size: 18px;
}

.empty-state {
    text-align: center;
    padding: 80px 20px;
    color: #5f6368;
}

.empty-state .mi {
    font-size: 80px;
    color: #dadce0;
    margin-bottom: 16px;
}

.empty-state h3 {
    font-size: 20px;
    color: #202124;
    margin-bottom: 8px;
}

.relationship-badge {
    display: inline-block;
    padding: 4px 12px;
    background: #e8f5e9;
    color: #2e7d32;
    border-radius: 12px;
    font-size: 11px;
    font-weight: 500;
    margin-left: 8px;
}

/* Mobile responsive */
@media (max-width: 768px) {
    html, body {
        max-width: 100vw;
        overflow-x: hidden;
        position: relative;
    }
    
    .children-container {
        padding: 16px;
        width: 100%;
        max-width: 100vw;
    }
    
    .children-grid {
        grid-template-columns: 1fr;
        width: 100%;
    }
    
    .child-card {
        width: 100%;
        max-width: 100%;
    }
    
    .child-actions {
        width: 100%;
    }
}
</style>

<div class="children-container">
    <div class="page-header">
        <h1>My Children</h1>
        <p class="page-subtitle">View and manage your children's information</p>
    </div>
    
    <?php if (empty($children)): ?>
    <div class="empty-state">
        <span class="mi mi-family_restroom"></span>
        <h3>No Children Found</h3>
        <p>No children are linked to your account. Contact the school administrator.</p>
    </div>
    <?php else: ?>
    <div class="children-grid">
        <?php foreach ($children as $child): 
            $age = !empty($child['date_of_birth'])
                ? date_diff(date_create($child['date_of_birth']), date_create('today'))->y
                : null;
            $initials = strtoupper(substr($child['first_name'], 0, 1) . substr($child['last_name'], 0, 1));
        ?>
        <div class="child-card">
            <div class="child-header">
                <div class="child-photo">
                    <?php if ($child['photo'] && file_exists($child['photo'])): ?>
                        <img src="<?php echo htmlspecialchars($child['photo']); ?>" alt="Student Photo">
                    <?php else: ?>
                        <?php echo $initials; ?>
                    <?php endif; ?>
                </div>
                <div class="child-info">
                    <h3>
                        <?php echo htmlspecialchars($child['first_name'] . ' ' . $child['last_name']); ?>
                        <?php if (!empty($child['relationship'])): ?>
                        <span class="relationship-badge"><?php echo htmlspecialchars($child['relationship']); ?></span>
                        <?php endif; ?>
                    </h3>
                    <span class="admission-badge">Adm: <?php echo htmlspecialchars($child['admission_number']); ?></span>
                </div>
            </div>
            
            <div class="child-details">
                <div class="detail-row">
                    <span class="mi mi-school"></span>
                    <span class="detail-label">Class:</span>
                    <span class="detail-value"><?php echo htmlspecialchars($child['class_name'] ?? 'Not assigned'); ?></span>
                </div>
                
                <div class="detail-row">
                    <span class="mi mi-cake"></span>
                    <span class="detail-label">Age:</span>
                    <span class="detail-value"><?php echo $age !== null ? $age . ' years old' : 'N/A'; ?></span>
                </div>
                
                <div class="detail-row">
                    <span class="mi mi-wc"></span>
                    <span class="detail-label">Gender:</span>
                    <span class="gender-badge gender-<?php echo strtolower($child['gender'] ?? ''); ?>">
                        <?php echo htmlspecialchars($child['gender'] ?? 'N/A'); ?>
                    </span>
                </div>
            </div>
            
            <div class="child-actions">
                <a href="parent_view_results?student_id=<?php echo $child['id']; ?>" class="action-btn primary">
                    <span class="mi mi-assessment"></span>
                    View Results
                </a>
                <a href="parent_assignments?student_id=<?php echo $child['id']; ?>" class="action-btn secondary">
                    <span class="mi mi-assignment"></span>
                    Assignments
                </a>
                <a href="all_attendance?student_id=<?php echo $child['id']; ?>" class="action-btn secondary">
                    <span class="mi mi-how_to_reg"></span>
                    Attendance
                </a>
                <a href="fee_statements?student_id=<?php echo $child['id']; ?>" class="action-btn secondary">
                    <span class="mi mi-account_balance_wallet"></span>
                    Fee Statement
                </a>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

<!-- Mobile Bottom Navigation -->
<?php include 'includes/parent_bottom_nav.php'; ?>

</body>
</html>
