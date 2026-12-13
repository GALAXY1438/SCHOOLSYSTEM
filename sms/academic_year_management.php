<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$message = '';
$message_type = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'create_year':
                $year_name = sanitize($_POST['year_name']);
                $start_date = sanitize($_POST['start_date']);
                $end_date = sanitize($_POST['end_date']);
                $set_current = isset($_POST['set_current']) ? 1 : 0;
                
                try {
                    $db->beginTransaction();
                    
                    // If setting as current, unset other current years
                    if ($set_current) {
                        $db->exec("UPDATE academic_years SET is_current = 0");
                        $db->exec("UPDATE terms SET is_current = 0");
                    }
                    
                    // Insert academic year
                    $stmt = $db->prepare("INSERT INTO academic_years (year_name, start_date, end_date, is_current) VALUES (?, ?, ?, ?)");
                    $stmt->execute([$year_name, $start_date, $end_date, $set_current]);
                    $year_id = $db->lastInsertId();
                    
                    // Automatically create 3 terms for this academic year
                    $stmt = $db->prepare("INSERT INTO terms (academic_year_id, term_number, term_name, start_date, end_date, is_current) VALUES (?, ?, ?, ?, ?, ?)");
                    
                    // Calculate term dates based on academic year
                    $year_start = new DateTime($start_date);
                    $year_end = new DateTime($end_date);
                    
                    // Term 1: First 4 months
                    $term1_start = clone $year_start;
                    $term1_end = clone $year_start;
                    $term1_end->modify('+4 months');
                    
                    // Term 2: Next 4 months
                    $term2_start = clone $term1_end;
                    $term2_start->modify('+1 day');
                    $term2_end = clone $term2_start;
                    $term2_end->modify('+3 months');
                    
                    // Term 3: Remaining months
                    $term3_start = clone $term2_end;
                    $term3_start->modify('+1 day');
                    $term3_end = clone $year_end;
                    
                    $terms = [
                        [$year_id, 1, 'Term 1', $term1_start->format('Y-m-d'), $term1_end->format('Y-m-d'), $set_current ? 1 : 0],
                        [$year_id, 2, 'Term 2', $term2_start->format('Y-m-d'), $term2_end->format('Y-m-d'), 0],
                        [$year_id, 3, 'Term 3', $term3_start->format('Y-m-d'), $term3_end->format('Y-m-d'), 0]
                    ];
                    
                    foreach ($terms as $term) {
                        $stmt->execute($term);
                    }

                    // Mirror the choice into Settings so all modules agree
                    if ($set_current) {
                        $db->prepare("UPDATE school_settings SET academic_year = ?, current_term = 'Term 1' WHERE id = 1")
                           ->execute([$year_name]);
                    }
                    
                    $db->commit();
                    $message = "Academic year '$year_name' created successfully with 3 terms!";
                    $message_type = 'success';
                } catch (Exception $e) {
                    $db->rollBack();
                    $message = "Error: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
                
            case 'set_current_year':
                $year_id = (int)$_POST['year_id'];
                
                try {
                    $db->beginTransaction();
                    
                    // Unset all current years and terms
                    $db->exec("UPDATE academic_years SET is_current = 0");
                    $db->exec("UPDATE terms SET is_current = 0");
                    
                    // Set selected year as current
                    $stmt = $db->prepare("UPDATE academic_years SET is_current = 1 WHERE id = ?");
                    $stmt->execute([$year_id]);
                    
                    // Set Term 1 of this year as current
                    $stmt = $db->prepare("UPDATE terms SET is_current = 1 WHERE academic_year_id = ? AND term_number = 1");
                    $stmt->execute([$year_id]);

                    // Mirror the choice into Settings
                    $year_stmt = $db->prepare("SELECT year_name FROM academic_years WHERE id = ?");
                    $year_stmt->execute([$year_id]);
                    $year_name = $year_stmt->fetchColumn();
                    if ($year_name) {
                        $db->prepare("UPDATE school_settings SET academic_year = ?, current_term = 'Term 1' WHERE id = 1")
                           ->execute([$year_name]);
                    }
                    
                    $db->commit();
                    $message = "Academic year set as current successfully!";
                    $message_type = 'success';
                } catch (Exception $e) {
                    $db->rollBack();
                    $message = "Error: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
                
            case 'set_current_term':
                $term_id = (int)$_POST['term_id'];
                
                try {
                    // Unset all current terms
                    $db->exec("UPDATE terms SET is_current = 0");
                    
                    // Set selected term as current
                    $stmt = $db->prepare("UPDATE terms SET is_current = 1 WHERE id = ?");
                    $stmt->execute([$term_id]);

                    // Mirror the choice into Settings
                    $term_stmt = $db->prepare("
                        SELECT t.term_number, ay.year_name
                        FROM terms t
                        JOIN academic_years ay ON ay.id = t.academic_year_id
                        WHERE t.id = ?
                    ");
                    $term_stmt->execute([$term_id]);
                    $term_row = $term_stmt->fetch(PDO::FETCH_ASSOC);
                    if ($term_row) {
                        $db->prepare("UPDATE school_settings SET current_term = ?, academic_year = ? WHERE id = 1")
                           ->execute(['Term ' . (int)$term_row['term_number'], $term_row['year_name']]);
                    }
                    
                    $message = "Current term updated successfully!";
                    $message_type = 'success';
                } catch (Exception $e) {
                    $message = "Error: " . $e->getMessage();
                    $message_type = 'error';
                }
                break;
        }
    }
}

// Fetch all academic years with their terms
$years_query = "SELECT * FROM academic_years ORDER BY year_name DESC";
$years = $db->query($years_query)->fetchAll(PDO::FETCH_ASSOC);

// Fetch all terms
$terms_query = "SELECT t.*, ay.year_name 
                FROM terms t 
                JOIN academic_years ay ON t.academic_year_id = ay.id 
                ORDER BY ay.year_name DESC, t.term_number";
$all_terms = $db->query($terms_query)->fetchAll(PDO::FETCH_ASSOC);

$page_title = "Academic Year Management";
include 'includes/header.php';
?>

<style>
.year-card {
    background: white;
    border-radius: 8px;
    padding: 24px;
    margin-bottom: 20px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

.year-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 16px;
    padding-bottom: 16px;
    border-bottom: 2px solid #e0e0e0;
}

.year-title {
    font-size: 24px;
    font-weight: 500;
    color: #202124;
}

.current-badge {
    background: #4caf50;
    color: white;
    padding: 4px 12px;
    border-radius: 12px;
    font-size: 12px;
    font-weight: 500;
}

.terms-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 16px;
    margin-top: 16px;
}

.term-card {
    background: #f5f5f5;
    padding: 16px;
    border-radius: 4px;
    border-left: 4px solid #1976d2;
}

.term-card.current {
    background: #e8f5e9;
    border-left-color: #4caf50;
}

.term-name {
    font-size: 16px;
    font-weight: 500;
    color: #202124;
    margin-bottom: 8px;
}

.term-dates {
    font-size: 13px;
    color: #5f6368;
}

.material-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 8px 16px;
    border: none;
    border-radius: 4px;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.2s;
}

.material-btn.primary {
    background: #1976d2;
    color: white;
}

.material-btn.success {
    background: #4caf50;
    color: white;
}

.modal {
    display: none;
    position: fixed;
    z-index: 1000;
    left: 0;
    top: 0;
    width: 100%;
    height: 100%;
    background-color: rgba(0, 0, 0, 0.5);
}

.modal-content {
    background-color: white;
    margin: 5% auto;
    padding: 32px;
    border-radius: 8px;
    width: 90%;
    max-width: 600px;
    box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
}

.form-group {
    margin-bottom: 20px;
}

.form-group label {
    display: block;
    font-size: 14px;
    font-weight: 500;
    color: #202124;
    margin-bottom: 8px;
}

.form-control {
    width: 100%;
    padding: 12px;
    border: 1px solid #dadce0;
    border-radius: 4px;
    font-size: 14px;
}

.checkbox-group {
    display: flex;
    align-items: center;
    gap: 8px;
}
</style>

<!-- Breadcrumb Navigation -->
<nav style="margin-bottom: 20px; padding: 12px 0;">
    <ol style="list-style: none; display: flex; align-items: center; gap: 8px; margin: 0; padding: 0; font-size: 14px; color: #5f6368;">
        <li style="display: flex; align-items: center;">
            <a href="super_admin_dashboard.php" style="color: #1976d2; text-decoration: none; display: flex; align-items: center; gap: 4px;">
                <span class="material-icons" style="font-size: 18px;">home</span>
                <span>Dashboard</span>
            </a>
        </li>
        <li style="display: flex; align-items: center;">
            <span class="material-icons" style="font-size: 18px;">chevron_right</span>
        </li>
        <li style="display: flex; align-items: center; color: #202124; font-weight: 500;">
            <span class="material-icons" style="font-size: 18px; margin-right: 4px;">calendar_today</span>
            <span>Academic Year Management</span>
        </li>
    </ol>
</nav>

<?php if ($message): ?>
<div class="material-alert <?php echo $message_type; ?>" style="padding: 12px 16px; border-radius: 4px; margin-bottom: 20px; <?php echo $message_type == 'success' ? 'background: #e8f5e9; color: #2e7d32;' : 'background: #ffebee; color: #c62828;'; ?>">
    <span class="material-icons" style="vertical-align: middle; margin-right: 8px;"><?php echo $message_type == 'success' ? 'check_circle' : 'error'; ?></span>
    <span><?php echo htmlspecialchars($message); ?></span>
</div>
<?php endif; ?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px;">
    <div>
        <h2 style="font-size: 24px; font-weight: 500; color: #202124; margin: 0 0 8px 0;">Academic Year Management</h2>
        <p style="color: #5f6368; font-size: 14px; margin: 0;">Manage academic years and terms. Each year automatically gets 3 terms.</p>
    </div>
    <button onclick="openCreateYearModal()" class="material-btn primary">
        <span class="material-icons">add</span>
        <span>Create New Academic Year</span>
    </button>
</div>

<!-- Academic Years List -->
<?php foreach ($years as $year): ?>
<div class="year-card">
    <div class="year-header">
        <div style="display: flex; align-items: center; gap: 12px;">
            <h3 class="year-title"><?php echo htmlspecialchars($year['year_name']); ?></h3>
            <?php if ($year['is_current']): ?>
                <span class="current-badge">CURRENT YEAR</span>
            <?php endif; ?>
        </div>
        <?php if (!$year['is_current']): ?>
            <form method="POST" style="display: inline;">
                <input type="hidden" name="action" value="set_current_year">
                <input type="hidden" name="year_id" value="<?php echo $year['id']; ?>">
                <button type="submit" class="material-btn success">
                    <span class="material-icons">check_circle</span>
                    <span>Set as Current</span>
                </button>
            </form>
        <?php endif; ?>
    </div>
    
    <div style="color: #5f6368; font-size: 14px; margin-bottom: 16px;">
        <strong>Period:</strong> <?php echo date('M d, Y', strtotime($year['start_date'])); ?> - <?php echo date('M d, Y', strtotime($year['end_date'])); ?>
    </div>
    
    <div class="terms-grid">
        <?php
        $year_terms = array_filter($all_terms, function($t) use ($year) {
            return $t['year_name'] == $year['year_name'];
        });
        
        foreach ($year_terms as $term):
        ?>
        <div class="term-card <?php echo $term['is_current'] ? 'current' : ''; ?>">
            <div class="term-name">
                <?php echo htmlspecialchars($term['term_name']); ?>
                <?php if ($term['is_current']): ?>
                    <span style="color: #4caf50; font-size: 12px; margin-left: 8px;">● Current</span>
                <?php endif; ?>
            </div>
            <div class="term-dates">
                <?php echo date('M d', strtotime($term['start_date'])); ?> - <?php echo date('M d, Y', strtotime($term['end_date'])); ?>
            </div>
            <?php if ($year['is_current'] && !$term['is_current']): ?>
                <form method="POST" style="margin-top: 12px;">
                    <input type="hidden" name="action" value="set_current_term">
                    <input type="hidden" name="term_id" value="<?php echo $term['id']; ?>">
                    <button type="submit" style="background: #1976d2; color: white; border: none; padding: 4px 12px; border-radius: 4px; font-size: 12px; cursor: pointer;">
                        Set as Current
                    </button>
                </form>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endforeach; ?>

<!-- Create Year Modal -->
<div id="createYearModal" class="modal">
    <div class="modal-content">
        <h3 style="margin: 0 0 20px 0;">Create New Academic Year</h3>
        
        <form method="POST">
            <input type="hidden" name="action" value="create_year">
            
            <div class="form-group">
                <label>Academic Year Name *</label>
                <input type="text" name="year_name" class="form-control" placeholder="e.g., 2027" required>
            </div>
            
            <div class="form-group">
                <label>Start Date *</label>
                <input type="date" name="start_date" class="form-control" required>
            </div>
            
            <div class="form-group">
                <label>End Date *</label>
                <input type="date" name="end_date" class="form-control" required>
            </div>
            
            <div class="form-group">
                <div class="checkbox-group">
                    <input type="checkbox" name="set_current" id="set_current">
                    <label for="set_current" style="margin: 0;">Set as current academic year</label>
                </div>
                <small style="color: #5f6368; display: block; margin-top: 4px;">This will automatically create Term 1, Term 2, and Term 3</small>
            </div>
            
            <div style="display: flex; justify-content: flex-end; gap: 12px; margin-top: 24px;">
                <button type="button" onclick="closeCreateYearModal()" class="material-btn" style="background: #f5f5f5; color: #5f6368;">
                    Cancel
                </button>
                <button type="submit" class="material-btn primary">
                    <span class="material-icons">add</span>
                    <span>Create Year</span>
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function openCreateYearModal() {
    document.getElementById('createYearModal').style.display = 'block';
}

function closeCreateYearModal() {
    document.getElementById('createYearModal').style.display = 'none';
}

// Close modal when clicking outside
window.onclick = function(event) {
    const modal = document.getElementById('createYearModal');
    if (event.target == modal) {
        closeCreateYearModal();
    }
}
</script>

<?php include 'includes/footer.php'; ?>
