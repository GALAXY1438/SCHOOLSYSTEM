<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$message = '';
$message_type = '';
$activeTab = $_GET['tab'] ?? 'grading';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $action = $_POST['action'] ?? '';
    
    try {
        if ($action == 'update_grading_system') {
            $grading_system = sanitize($_POST['grading_system']);
            $pass_mark = (int)$_POST['pass_mark'];
            
            // Update or insert configuration
            $stmt = $db->prepare("
                INSERT INTO academic_config (config_key, config_value, updated_at)
                VALUES ('grading_system', ?, NOW()),
                       ('pass_mark', ?, NOW())
                ON DUPLICATE KEY UPDATE 
                    config_value = VALUES(config_value),
                    updated_at = NOW()
            ");
            $stmt->execute([$grading_system, $pass_mark]);
            
            $message = "Grading system updated successfully!";
            $message_type = 'success';
            $activeTab = 'grading';
        }
        
        if ($action == 'update_grade_scale') {
            $grades = $_POST['grades'] ?? [];
            
            // Delete existing grades
            $db->exec("DELETE FROM grade_scale");
            
            // Insert new grades
            $stmt = $db->prepare("
                INSERT INTO grade_scale (grade_code, grade_name, min_percentage, max_percentage, grade_point, description, display_order)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            
            foreach ($grades as $index => $grade) {
                $stmt->execute([
                    sanitize($grade['code']),
                    sanitize($grade['name']),
                    (float)$grade['min'],
                    (float)$grade['max'],
                    (float)$grade['point'],
                    sanitize($grade['description']),
                    $index + 1
                ]);
            }
            
            $message = "Grade scale updated successfully!";
            $message_type = 'success';
            $activeTab = 'grade_scale';
        }
        
        if ($action == 'update_subject_settings') {
            $subject_id = (int)$_POST['subject_id'];
            $pass_mark = (int)$_POST['subject_pass_mark'];
            $total_marks = (int)$_POST['subject_total_marks'];
            
            $stmt = $db->prepare("UPDATE subjects SET pass_mark = ?, total_marks = ? WHERE id = ?");
            $stmt->execute([$pass_mark, $total_marks, $subject_id]);
            
            $message = "Subject settings updated successfully!";
            $message_type = 'success';
            $activeTab = 'subjects';
        }
        
    } catch (Exception $e) {
        $message = "Error: " . $e->getMessage();
        $message_type = 'error';
    }
}

// Get current configuration
$stmt = $db->query("SELECT config_key, config_value FROM academic_config");
$config_rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
$config = [];
foreach ($config_rows as $row) {
    $config[$row['config_key']] = $row['config_value'];
}

$grading_system = $config['grading_system'] ?? 'cbc_numeric';
$pass_mark = $config['pass_mark'] ?? 40;

// Get grade scale
$stmt = $db->query("SELECT * FROM grade_scale ORDER BY display_order");
$grade_scale = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get all subjects
$stmt = $db->query("SELECT * FROM subjects WHERE is_active = TRUE ORDER BY subject_name");
$subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get all grades
$stmt = $db->query("SELECT * FROM cbc_grades WHERE is_active = TRUE ORDER BY grade_number");
$grades = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get grade-subject assignments
$stmt = $db->query("SELECT grade_id, subject_id FROM grade_subjects");
$grade_subjects_raw = $stmt->fetchAll(PDO::FETCH_ASSOC);
$grade_subjects_map = [];
foreach ($grade_subjects_raw as $gs) {
    if (!isset($grade_subjects_map[$gs['grade_id']])) {
        $grade_subjects_map[$gs['grade_id']] = [];
    }
    $grade_subjects_map[$gs['grade_id']][] = $gs['subject_id'];
}

$page_title = "Academic Configuration";
include 'includes/header.php';
?>

<style>
.config-container {
    max-width: 100%;
}

.config-tabs {
    display: flex;
    gap: 0;
    border-bottom: 2px solid #e0e0e0;
    margin-bottom: 24px;
    background: white;
    border-radius: 8px 8px 0 0;
}

.tab-button {
    flex: 1;
    padding: 20px;
    background: #2e7d32;
    border: none;
    cursor: pointer;
    font-size: 16px;
    font-weight: 500;
    color: white;
    transition: all 0.2s;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 12px;
}

.tab-button:first-child {
    border-radius: 8px 0 0 0;
}

.tab-button:last-child {
    border-radius: 0 8px 0 0;
}

.tab-button:hover {
    background: #1b5e20;
}

.tab-button.active {
    background: #1b5e20;
}

.tab-content {
    display: none;
}

.tab-content.active {
    display: block;
}

.config-card {
    background: white;
    border-radius: 8px;
    padding: 24px;
    margin-bottom: 24px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

.form-group {
    margin-bottom: 20px;
}

.form-group label {
    display: block;
    font-weight: 500;
    margin-bottom: 8px;
    color: #202124;
    font-size: 14px;
}

.form-control {
    width: 100%;
    padding: 12px;
    border: 1px solid #dadce0;
    border-radius: 4px;
    font-size: 14px;
    box-sizing: border-box;
}

.form-control:focus {
    outline: none;
    border-color: #2e7d32;
    box-shadow: 0 0 0 2px rgba(46, 125, 50, 0.2);
}

.form-row {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 16px;
}

.btn {
    padding: 12px 24px;
    border: none;
    border-radius: 4px;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    transition: all 0.2s;
}

.btn-primary {
    background: #2e7d32;
    color: white;
}

.btn-primary:hover {
    background: #1b5e20;
}

.btn-secondary {
    background: #1976d2;
    color: white;
}

.btn-secondary:hover {
    background: #1565c0;
}

.alert {
    padding: 16px;
    border-radius: 4px;
    margin-bottom: 20px;
    display: flex;
    align-items: center;
    gap: 12px;
}

.alert-success {
    background: #e8f5e9;
    color: #2e7d32;
    border-left: 4px solid #4caf50;
}

.alert-error {
    background: #ffebee;
    color: #c62828;
    border-left: 4px solid #f44336;
}

.grade-row {
    display: grid;
    grid-template-columns: 100px 200px 100px 100px 100px 1fr 50px;
    gap: 12px;
    margin-bottom: 12px;
    align-items: center;
}

.grade-row input {
    padding: 8px;
    border: 1px solid #dadce0;
    border-radius: 4px;
}

.info-box {
    background: #e3f2fd;
    border-left: 4px solid #1976d2;
    padding: 16px;
    border-radius: 4px;
    margin-bottom: 24px;
}

table {
    width: 100%;
    border-collapse: collapse;
}

table th {
    background: #f5f5f5;
    padding: 12px;
    text-align: left;
    font-weight: 500;
    border-bottom: 2px solid #e0e0e0;
}

table td {
    padding: 12px;
    border-bottom: 1px solid #f0f0f0;
}

table tr:hover {
    background: #f8f9fa;
}
</style>

<div class="config-container">
    <?php if ($message): ?>
    <div class="alert alert-<?php echo $message_type; ?>">
        <span class="material-icons"><?php echo $message_type == 'success' ? 'check_circle' : 'error'; ?></span>
        <span><?php echo htmlspecialchars($message); ?></span>
    </div>
    <?php endif; ?>

    <h2 style="margin: 0 0 24px 0;">Academic Configuration</h2>

    <div class="config-tabs">
        <button class="tab-button <?php echo $activeTab == 'grading' ? 'active' : ''; ?>" onclick="switchTab('grading')">
            <span class="material-icons">grade</span>
            <span>Grading System</span>
        </button>
        <button class="tab-button <?php echo $activeTab == 'grade_scale' ? 'active' : ''; ?>" onclick="switchTab('grade_scale')">
            <span class="material-icons">analytics</span>
            <span>Grade Scale</span>
        </button>
        <button class="tab-button <?php echo $activeTab == 'subjects' ? 'active' : ''; ?>" onclick="switchTab('subjects')">
            <span class="material-icons">subject</span>
            <span>Subject Settings</span>
        </button>
    </div>

    <!-- Grading System Tab -->
    <div id="grading-tab" class="tab-content <?php echo $activeTab == 'grading' ? 'active' : ''; ?>">
        <div class="config-card">
            <h3 style="margin: 0 0 20px 0;">Grading System Configuration</h3>
            
            <form method="POST">
                <input type="hidden" name="action" value="update_grading_system">
                
                <div class="form-group">
                    <label>Select Grading System</label>
                    <select name="grading_system" class="form-control" required>
                        <option value="cbc_numeric" <?php echo $grading_system == 'cbc_numeric' ? 'selected' : ''; ?>>CBC Numeric (1-7)</option>
                        <option value="cbc_indicator" <?php echo $grading_system == 'cbc_indicator' ? 'selected' : ''; ?>>CBC Indicator (EE1, EE2, ME1, etc.)</option>
                        <option value="percentage" <?php echo $grading_system == 'percentage' ? 'selected' : ''; ?>>Percentage Only</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label>Pass Mark (%)</label>
                    <input type="number" name="pass_mark" class="form-control" value="<?php echo $pass_mark; ?>" min="0" max="100" required>
                    <small style="color: #5f6368;">Minimum percentage required to pass a subject</small>
                </div>
                
                <button type="submit" class="btn btn-primary">
                    <span class="material-icons">save</span>
                    Save Configuration
                </button>
            </form>
        </div>

        <div class="info-box">
            <strong>Current System:</strong> 
            <?php
            switch ($grading_system) {
                case 'cbc_numeric':
                    echo "CBC Numeric (1-7 Scale)";
                    break;
                case 'cbc_indicator':
                    echo "CBC Indicator (EE1, EE2, ME1, ME2, AE1, AE2, BE1, BE2)";
                    break;
                case 'percentage':
                    echo "Percentage Only";
                    break;
            }
            ?>
            <br>
            <strong>Pass Mark:</strong> <?php echo $pass_mark; ?>%
        </div>
    </div>

    <!-- Grade Scale Tab -->
    <div id="grade_scale-tab" class="tab-content <?php echo $activeTab == 'grade_scale' ? 'active' : ''; ?>">
        <div class="config-card">
            <h3 style="margin: 0 0 20px 0;">CBC Grade Scale Configuration</h3>
            
            <div class="info-box">
                <strong>Note:</strong> Configure the grade scale based on Kenya's CBC system. The system supports both numeric (1-7) and indicator (EE1, EE2, etc.) grading.
            </div>
            
            <form method="POST" id="gradeScaleForm">
                <input type="hidden" name="action" value="update_grade_scale">
                
                <div class="grade-row" style="font-weight: 500; background: #f5f5f5; padding: 12px; border-radius: 4px;">
                    <div>Code</div>
                    <div>Name</div>
                    <div>Min %</div>
                    <div>Max %</div>
                    <div>Point</div>
                    <div>Description</div>
                    <div></div>
                </div>
                
                <div id="gradeRows">
                    <?php if (empty($grade_scale)): ?>
                    <!-- Default CBC Indicator Grades -->
                    <div class="grade-row">
                        <input type="text" name="grades[0][code]" value="EE1" required>
                        <input type="text" name="grades[0][name]" value="Exceeding Expectations" required>
                        <input type="number" name="grades[0][min]" value="90" step="0.01" required>
                        <input type="number" name="grades[0][max]" value="100" step="0.01" required>
                        <input type="number" name="grades[0][point]" value="7" step="0.1" required>
                        <input type="text" name="grades[0][description]" value="Exceptional mastery">
                        <button type="button" onclick="removeGrade(this)" class="btn" style="padding: 8px; background: #f44336; color: white;">
                            <span class="material-icons">delete</span>
                        </button>
                    </div>
                    <div class="grade-row">
                        <input type="text" name="grades[1][code]" value="EE2" required>
                        <input type="text" name="grades[1][name]" value="Exceeding Expectations" required>
                        <input type="number" name="grades[1][min]" value="75" step="0.01" required>
                        <input type="number" name="grades[1][max]" value="89" step="0.01" required>
                        <input type="number" name="grades[1][point]" value="6.5" step="0.1" required>
                        <input type="text" name="grades[1][description]" value="Exceeding expectations">
                        <button type="button" onclick="removeGrade(this)" class="btn" style="padding: 8px; background: #f44336; color: white;">
                            <span class="material-icons">delete</span>
                        </button>
                    </div>
                    <div class="grade-row">
                        <input type="text" name="grades[2][code]" value="ME1" required>
                        <input type="text" name="grades[2][name]" value="Meeting Expectations" required>
                        <input type="number" name="grades[2][min]" value="58" step="0.01" required>
                        <input type="number" name="grades[2][max]" value="74" step="0.01" required>
                        <input type="number" name="grades[2][point]" value="6" step="0.1" required>
                        <input type="text" name="grades[2][description]" value="Meeting expectations">
                        <button type="button" onclick="removeGrade(this)" class="btn" style="padding: 8px; background: #f44336; color: white;">
                            <span class="material-icons">delete</span>
                        </button>
                    </div>
                    <div class="grade-row">
                        <input type="text" name="grades[3][code]" value="ME2" required>
                        <input type="text" name="grades[3][name]" value="Meeting Expectations" required>
                        <input type="number" name="grades[3][min]" value="41" step="0.01" required>
                        <input type="number" name="grades[3][max]" value="57" step="0.01" required>
                        <input type="number" name="grades[3][point]" value="5" step="0.1" required>
                        <input type="text" name="grades[3][description]" value="Meeting expectations">
                        <button type="button" onclick="removeGrade(this)" class="btn" style="padding: 8px; background: #f44336; color: white;">
                            <span class="material-icons">delete</span>
                        </button>
                    </div>
                    <div class="grade-row">
                        <input type="text" name="grades[4][code]" value="AE1" required>
                        <input type="text" name="grades[4][name]" value="Approaching Expectations" required>
                        <input type="number" name="grades[4][min]" value="31" step="0.01" required>
                        <input type="number" name="grades[4][max]" value="40" step="0.01" required>
                        <input type="number" name="grades[4][point]" value="4" step="0.1" required>
                        <input type="text" name="grades[4][description]" value="Approaching expectations">
                        <button type="button" onclick="removeGrade(this)" class="btn" style="padding: 8px; background: #f44336; color: white;">
                            <span class="material-icons">delete</span>
                        </button>
                    </div>
                    <div class="grade-row">
                        <input type="text" name="grades[5][code]" value="AE2" required>
                        <input type="text" name="grades[5][name]" value="Approaching Expectations" required>
                        <input type="number" name="grades[5][min]" value="21" step="0.01" required>
                        <input type="number" name="grades[5][max]" value="30" step="0.01" required>
                        <input type="number" name="grades[5][point]" value="3" step="0.1" required>
                        <input type="text" name="grades[5][description]" value="Approaching expectations">
                        <button type="button" onclick="removeGrade(this)" class="btn" style="padding: 8px; background: #f44336; color: white;">
                            <span class="material-icons">delete</span>
                        </button>
                    </div>
                    <div class="grade-row">
                        <input type="text" name="grades[6][code]" value="BE1" required>
                        <input type="text" name="grades[6][name]" value="Below Expectations" required>
                        <input type="number" name="grades[6][min]" value="11" step="0.01" required>
                        <input type="number" name="grades[6][max]" value="20" step="0.01" required>
                        <input type="number" name="grades[6][point]" value="2" step="0.1" required>
                        <input type="text" name="grades[6][description]" value="Below expectations">
                        <button type="button" onclick="removeGrade(this)" class="btn" style="padding: 8px; background: #f44336; color: white;">
                            <span class="material-icons">delete</span>
                        </button>
                    </div>
                    <div class="grade-row">
                        <input type="text" name="grades[7][code]" value="BE2" required>
                        <input type="text" name="grades[7][name]" value="Below Expectations" required>
                        <input type="number" name="grades[7][min]" value="0" step="0.01" required>
                        <input type="number" name="grades[7][max]" value="10" step="0.01" required>
                        <input type="number" name="grades[7][point]" value="1" step="0.1" required>
                        <input type="text" name="grades[7][description]" value="Needs support">
                        <button type="button" onclick="removeGrade(this)" class="btn" style="padding: 8px; background: #f44336; color: white;">
                            <span class="material-icons">delete</span>
                        </button>
                    </div>
                    <?php else: ?>
                    <?php foreach ($grade_scale as $index => $grade): ?>
                    <div class="grade-row">
                        <input type="text" name="grades[<?php echo $index; ?>][code]" value="<?php echo htmlspecialchars($grade['grade_code']); ?>" required>
                        <input type="text" name="grades[<?php echo $index; ?>][name]" value="<?php echo htmlspecialchars($grade['grade_name']); ?>" required>
                        <input type="number" name="grades[<?php echo $index; ?>][min]" value="<?php echo $grade['min_percentage']; ?>" step="0.01" required>
                        <input type="number" name="grades[<?php echo $index; ?>][max]" value="<?php echo $grade['max_percentage']; ?>" step="0.01" required>
                        <input type="number" name="grades[<?php echo $index; ?>][point]" value="<?php echo $grade['grade_point']; ?>" step="0.1" required>
                        <input type="text" name="grades[<?php echo $index; ?>][description]" value="<?php echo htmlspecialchars($grade['description']); ?>">
                        <button type="button" onclick="removeGrade(this)" class="btn" style="padding: 8px; background: #f44336; color: white;">
                            <span class="material-icons">delete</span>
                        </button>
                    </div>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                
                <div style="margin: 20px 0;">
                    <button type="button" onclick="addGrade()" class="btn btn-secondary">
                        <span class="material-icons">add</span>
                        Add Grade
                    </button>
                </div>
                
                <button type="submit" class="btn btn-primary">
                    <span class="material-icons">save</span>
                    Save Grade Scale
                </button>
            </form>
        </div>
    </div>

    <!-- Subject Settings Tab -->
    <div id="subjects-tab" class="tab-content <?php echo $activeTab == 'subjects' ? 'active' : ''; ?>">
        <div class="config-card">
            <h3 style="margin: 0 0 20px 0;">Subject-Specific Settings</h3>
            
            <div class="info-box">
                <strong>Note:</strong> Configure pass marks and total marks for each subject per grade. These settings override the global pass mark for specific subjects.
            </div>
            
            <!-- Grade Filter -->
            <div style="margin: 20px 0; padding: 16px; background: #f8f9fa; border-radius: 8px;">
                <label for="grade_filter" style="display: block; font-weight: 500; margin-bottom: 8px; color: #202124;">
                    <span class="material-icons" style="vertical-align: middle; font-size: 20px;">school</span>
                    Select Grade to Configure Subjects:
                </label>
                <select id="grade_filter" onchange="filterSubjectsByGrade()" style="width: 100%; max-width: 400px; padding: 12px; border: 1px solid #dadce0; border-radius: 4px; font-size: 14px;">
                    <option value="">-- Select a Grade --</option>
                    <?php foreach ($grades as $grade): ?>
                    <option value="<?php echo $grade['id']; ?>">
                        <?php echo htmlspecialchars($grade['grade_name'] . ' (Grade ' . $grade['grade_number'] . ')'); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <!-- No Grade Selected Message -->
            <div id="no_grade_selected" style="text-align: center; padding: 60px 20px; color: #5f6368;">
                <span class="material-icons" style="font-size: 64px; color: #e0e0e0; display: block; margin-bottom: 16px;">school</span>
                <p style="font-size: 16px; margin: 0;">Please select a grade to configure subjects</p>
                <p style="font-size: 14px; margin: 8px 0 0 0;">Choose a grade from the dropdown above to see assigned subjects</p>
            </div>
            
            <!-- Subjects Table -->
            <div id="subjects_table_container" style="display: none;">
                <table>
                    <thead>
                        <tr>
                            <th>Subject Name</th>
                            <th>Subject Code</th>
                            <th>Pass Mark (%)</th>
                            <th>Total Marks</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody id="subjects_tbody">
                        <!-- Will be populated by JavaScript -->
                    </tbody>
                </table>
                
                <div id="no_subjects_message" style="display: none; text-align: center; padding: 40px 20px; color: #5f6368;">
                    <span class="material-icons" style="font-size: 48px; color: #e0e0e0; display: block; margin-bottom: 12px;">subject</span>
                    <p style="font-size: 14px; margin: 0;">No subjects assigned to this grade</p>
                    <p style="font-size: 13px; margin: 8px 0 0 0;">Go to Subjects → Grade Subjects to assign subjects to this grade</p>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Store subjects and grade-subject mappings
const allSubjects = <?php echo json_encode($subjects); ?>;
const gradeSubjectsMap = <?php echo json_encode($grade_subjects_map); ?>;

function filterSubjectsByGrade() {
    const gradeId = document.getElementById('grade_filter').value;
    const noGradeSelected = document.getElementById('no_grade_selected');
    const tableContainer = document.getElementById('subjects_table_container');
    const tbody = document.getElementById('subjects_tbody');
    const noSubjectsMessage = document.getElementById('no_subjects_message');
    
    if (!gradeId) {
        // No grade selected
        noGradeSelected.style.display = 'block';
        tableContainer.style.display = 'none';
        return;
    }
    
    // Hide no grade message
    noGradeSelected.style.display = 'none';
    tableContainer.style.display = 'block';
    
    // Get subjects for this grade
    const subjectIds = gradeSubjectsMap[gradeId] || [];
    const gradeSubjects = allSubjects.filter(s => subjectIds.includes(parseInt(s.id)));
    
    if (gradeSubjects.length === 0) {
        // No subjects for this grade
        tbody.innerHTML = '';
        noSubjectsMessage.style.display = 'block';
        return;
    }
    
    // Hide no subjects message
    noSubjectsMessage.style.display = 'none';
    
    // Populate table
    tbody.innerHTML = gradeSubjects.map(subject => `
        <tr>
            <form method="POST" style="display: contents;">
                <input type="hidden" name="action" value="update_subject_settings">
                <input type="hidden" name="subject_id" value="${subject.id}">
                <td>${escapeHtml(subject.subject_name)}</td>
                <td>${escapeHtml(subject.subject_code)}</td>
                <td>
                    <input type="number" name="subject_pass_mark" value="${subject.pass_mark || <?php echo $pass_mark; ?>}" min="0" max="100" style="width: 80px; padding: 6px; border: 1px solid #dadce0; border-radius: 4px;">
                </td>
                <td>
                    <input type="number" name="subject_total_marks" value="${subject.total_marks || 100}" min="1" style="width: 80px; padding: 6px; border: 1px solid #dadce0; border-radius: 4px;">
                </td>
                <td>
                    <button type="submit" class="btn btn-primary" style="padding: 6px 12px;">
                        <span class="material-icons" style="font-size: 18px;">save</span>
                        Save
                    </button>
                </td>
            </form>
        </tr>
    `).join('');
}

function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

function switchTab(tabName) {
    document.querySelectorAll('.tab-button').forEach(btn => btn.classList.remove('active'));
    document.querySelectorAll('.tab-content').forEach(content => content.classList.remove('active'));
    
    event.target.closest('.tab-button').classList.add('active');
    document.getElementById(tabName + '-tab').classList.add('active');
}

let gradeIndex = <?php echo empty($grade_scale) ? 8 : count($grade_scale); ?>;

function addGrade() {
    const container = document.getElementById('gradeRows');
    const newRow = document.createElement('div');
    newRow.className = 'grade-row';
    newRow.innerHTML = `
        <input type="text" name="grades[${gradeIndex}][code]" required>
        <input type="text" name="grades[${gradeIndex}][name]" required>
        <input type="number" name="grades[${gradeIndex}][min]" step="0.01" required>
        <input type="number" name="grades[${gradeIndex}][max]" step="0.01" required>
        <input type="number" name="grades[${gradeIndex}][point]" step="0.1" required>
        <input type="text" name="grades[${gradeIndex}][description]">
        <button type="button" onclick="removeGrade(this)" class="btn" style="padding: 8px; background: #f44336; color: white;">
            <span class="material-icons">delete</span>
        </button>
    `;
    container.appendChild(newRow);
    gradeIndex++;
}

function removeGrade(button) {
    if (confirm('Remove this grade?')) {
        button.closest('.grade-row').remove();
    }
}
</script>

<?php include 'includes/footer.php'; ?>
