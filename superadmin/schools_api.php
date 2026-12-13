<?php
require_once 'config/database.php';
require_once 'config/session.php';

requireSuperAdminLogin();

$db = (new SuperAdminDatabase())->connect();

$message = '';
$message_type = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'register_school') {
        try {
            $school_name = trim($_POST['school_name']);
            $school_code = trim($_POST['school_code']);
            $database_name = trim($_POST['database_name']);
            $contact_person = trim($_POST['contact_person']);
            $email = trim($_POST['email']);
            $phone = trim($_POST['phone']);
            $address = trim($_POST['address']);
            
            // Generate activation key in format XXXX-XXXX-XXXX-XXXX
            $activation_key = strtoupper(sprintf(
                '%04X-%04X-%04X-%04X',
                mt_rand(0, 0xFFFF),
                mt_rand(0, 0xFFFF),
                mt_rand(0, 0xFFFF),
                mt_rand(0, 0xFFFF)
            ));
            
            // Set activation expiry (1 year from now by default)
            $activation_expiry = date('Y-m-d', strtotime('+365 days'));
            
            // Insert school
            $stmt = $db->prepare("
                INSERT INTO schools 
                (school_name, school_code, database_name, contact_person, email, phone, address,
                 activation_key, activation_expiry, is_active, is_activated, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, 0, NOW())
            ");
            $stmt->execute([
                $school_name, $school_code, $database_name, $contact_person, $email, $phone, $address,
                $activation_key, $activation_expiry
            ]);
            
            $message = "School registered successfully!<br>Activation Key: <strong>{$activation_key}</strong><br>Expires: {$activation_expiry}";
            $message_type = 'success';
            
            logSuperAdminActivity($db, 'school_registered', "Registered school: {$school_name}");
        } catch (Exception $e) {
            $message = 'Error registering school: ' . $e->getMessage();
            $message_type = 'error';
        }
    } elseif ($_POST['action'] === 'toggle_status') {
        try {
            $school_id = $_POST['school_id'];
            $new_status = $_POST['new_status'];
            
            $stmt = $db->prepare("UPDATE schools SET is_active = ? WHERE id = ?");
            $stmt->execute([$new_status, $school_id]);
            
            $status_text = $new_status ? 'activated' : 'deactivated';
            $message = "School {$status_text} successfully!";
            $message_type = 'success';
            
            logSuperAdminActivity($db, 'school_status_changed', "School ID {$school_id} {$status_text}");
        } catch (Exception $e) {
            $message = 'Error updating status: ' . $e->getMessage();
            $message_type = 'error';
        }
    } elseif ($_POST['action'] === 'update_school') {
        try {
            $school_id = $_POST['school_id'];
            $school_name = trim($_POST['school_name']);
            $email = trim($_POST['email']);
            $phone = trim($_POST['phone']);
            
            $stmt = $db->prepare("
                UPDATE schools 
                SET school_name = ?, email = ?, phone = ?
                WHERE id = ?
            ");
            $stmt->execute([$school_name, $email, $phone, $school_id]);
            
            $message = "School updated successfully!";
            $message_type = 'success';
            
            logSuperAdminActivity($db, 'school_updated', "Updated school ID: {$school_id}");
        } catch (Exception $e) {
            $message = 'Error updating school: ' . $e->getMessage();
            $message_type = 'error';
        }
    }
}

// Get all schools
$stmt = $db->query("SELECT * FROM schools ORDER BY created_at DESC");
$schools = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get statistics
$total_schools = count($schools);
$active_schools = count(array_filter($schools, function($s) { return $s['is_active']; }));
$inactive_schools = $total_schools - $active_schools;

$page_title = "Schools API Management";
include 'includes/header.php';
?>

<style>
.api-card {
    background: white;
    border-radius: 8px;
    padding: 32px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    margin-bottom: 24px;
}

.stats-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 20px;
    margin-bottom: 32px;
}

.stat-card {
    background: white;
    border-radius: 8px;
    padding: 24px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    display: flex;
    align-items: center;
    gap: 16px;
}

.stat-icon {
    width: 60px;
    height: 60px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
}

.stat-icon.total {
    background: linear-gradient(135deg, #2196f3 0%, #1976d2 100%);
}

.stat-icon.active {
    background: linear-gradient(135deg, #4caf50 0%, #388e3c 100%);
}

.stat-icon.inactive {
    background: linear-gradient(135deg, #f44336 0%, #d32f2f 100%);
}

.stat-icon .material-icons {
    font-size: 32px;
    color: white;
}

.stat-content h3 {
    font-size: 32px;
    font-weight: 700;
    color: #202124;
    margin: 0 0 4px 0;
}

.stat-content p {
    font-size: 14px;
    color: #5f6368;
    margin: 0;
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 24px;
    margin-bottom: 24px;
}

.form-group {
    margin-bottom: 24px;
}

.form-group label {
    display: block;
    font-size: 13px;
    font-weight: 500;
    color: #5f6368;
    margin-bottom: 8px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.form-control {
    width: 100%;
    padding: 14px 16px;
    border: 1px solid #dadce0;
    border-radius: 4px;
    font-size: 15px;
    font-family: 'Roboto', sans-serif;
    transition: all 0.2s ease;
    background: #fafafa;
}

.form-control:focus {
    outline: none;
    border-color: #2196f3;
    background: white;
    box-shadow: 0 0 0 3px rgba(33, 150, 243, 0.1);
}

.btn {
    padding: 14px 28px;
    border: none;
    border-radius: 4px;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    text-decoration: none;
    transition: all 0.2s ease;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.btn-primary {
    background: #2196f3;
    color: white;
    box-shadow: 0 2px 4px rgba(0,0,0,0.2);
}

.btn-primary:hover {
    background: #1976d2;
    box-shadow: 0 4px 8px rgba(0,0,0,0.3);
}

.btn-success {
    background: #4caf50;
    color: white;
}

.btn-danger {
    background: #f44336;
    color: white;
}

.alert {
    padding: 16px 20px;
    border-radius: 4px;
    margin-bottom: 24px;
    display: flex;
    align-items: center;
    gap: 12px;
    font-size: 14px;
    animation: slideIn 0.3s ease;
}

@keyframes slideIn {
    from {
        opacity: 0;
        transform: translateY(-10px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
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

.status-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 12px;
    border-radius: 16px;
    font-size: 12px;
    font-weight: 500;
    text-transform: uppercase;
}

.status-active {
    background: #e8f5e9;
    color: #2e7d32;
}

.status-inactive {
    background: #ffebee;
    color: #c62828;
}

table {
    width: 100%;
    border-collapse: collapse;
}

thead tr {
    background: #f5f5f5;
    border-bottom: 2px solid #e0e0e0;
}

th {
    padding: 12px;
    text-align: left;
    font-size: 13px;
    font-weight: 500;
    color: #5f6368;
}

td {
    padding: 12px;
    font-size: 14px;
    border-bottom: 1px solid #e0e0e0;
}

.action-buttons {
    display: flex;
    gap: 8px;
}

.action-buttons button {
    padding: 8px 16px;
    font-size: 13px;
}
</style>

<div style="padding: 24px;">
    <div style="margin-bottom: 32px;">
        <h1 style="font-size: 28px; font-weight: 600; color: #202124; margin-bottom: 8px;">
            Schools API Management
        </h1>
        <p style="color: #5f6368; font-size: 15px;">Register and manage school subdomains and databases</p>
    </div>

    <?php if ($message): ?>
        <div class="alert alert-<?php echo $message_type; ?>">
            <span class="material-icons"><?php echo $message_type === 'success' ? 'check_circle' : 'error'; ?></span>
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>

    <!-- Statistics -->
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-icon total">
                <span class="material-icons">school</span>
            </div>
            <div class="stat-content">
                <h3><?php echo $total_schools; ?></h3>
                <p>Total Schools</p>
            </div>
        </div>
        
        <div class="stat-card">
            <div class="stat-icon active">
                <span class="material-icons">check_circle</span>
            </div>
            <div class="stat-content">
                <h3><?php echo $active_schools; ?></h3>
                <p>Active Schools</p>
            </div>
        </div>
        
        <div class="stat-card">
            <div class="stat-icon inactive">
                <span class="material-icons">cancel</span>
            </div>
            <div class="stat-content">
                <h3><?php echo $inactive_schools; ?></h3>
                <p>Inactive Schools</p>
            </div>
        </div>
    </div>

    <!-- Register New School -->
    <div class="api-card">
        <h2 style="font-size: 20px; font-weight: 500; color: #202124; margin-bottom: 24px;">
            Register New School
        </h2>
        
        <form method="POST" action="">
            <input type="hidden" name="action" value="register_school">
            
            <div class="form-grid">
                <div class="form-group">
                    <label>School Name *</label>
                    <input type="text" name="school_name" class="form-control" 
                           placeholder="e.g., Green Valley High School" required>
                </div>

                <div class="form-group">
                    <label>School Code *</label>
                    <input type="text" name="school_code" class="form-control" 
                           placeholder="e.g., GVS001" required>
                    <small style="color: #5f6368; font-size: 12px; display: block; margin-top: 6px;">
                        Unique identifier for the school
                    </small>
                </div>
            </div>

            <div class="form-group">
                <label>Database Name *</label>
                <input type="text" name="database_name" class="form-control" 
                       placeholder="e.g., greenvalley_sms" required>
                <small style="color: #5f6368; font-size: 12px; display: block; margin-top: 6px;">
                    The MySQL database name for this school (must already exist)
                </small>
            </div>

            <div class="form-grid">
                <div class="form-group">
                    <label>Contact Person *</label>
                    <input type="text" name="contact_person" class="form-control" 
                           placeholder="e.g., John Doe" required>
                </div>

                <div class="form-group">
                    <label>Contact Email *</label>
                    <input type="email" name="email" class="form-control" 
                           placeholder="admin@school.com" required>
                </div>
            </div>

            <div class="form-grid">
                <div class="form-group">
                    <label>Contact Phone *</label>
                    <input type="text" name="phone" class="form-control" 
                           placeholder="0712345678" required>
                </div>

                <div class="form-group">
                    <label>Address</label>
                    <input type="text" name="address" class="form-control" 
                           placeholder="School physical address">
                </div>
            </div>

            <button type="submit" class="btn btn-primary">
                <span class="material-icons">add_circle</span>
                Register School
            </button>
        </form>
    </div>

    <!-- Registered Schools -->
    <?php if (count($schools) > 0): ?>
    <div class="api-card">
        <h2 style="font-size: 20px; font-weight: 500; color: #202124; margin-bottom: 24px;">
            Registered Schools
        </h2>
        
        <div style="overflow-x: auto;">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>School Name</th>
                        <th>Code</th>
                        <th>Database</th>
                        <th>Contact</th>
                        <th>Activation Key</th>
                        <th>Status</th>
                        <th>Registered</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($schools as $school): ?>
                    <tr>
                        <td><strong><?php echo $school['id']; ?></strong></td>
                        <td><?php echo htmlspecialchars($school['school_name']); ?></td>
                        <td>
                            <code style="background: #f5f5f5; padding: 4px 8px; border-radius: 4px; font-size: 13px;">
                                <?php echo htmlspecialchars($school['school_code'] ?? 'N/A'); ?>
                            </code>
                        </td>
                        <td>
                            <code style="background: #f5f5f5; padding: 4px 8px; border-radius: 4px; font-size: 13px;">
                                <?php echo htmlspecialchars($school['database_name'] ?? 'N/A'); ?>
                            </code>
                        </td>
                        <td>
                            <div style="font-size: 13px;">
                                <?php echo htmlspecialchars($school['email'] ?? 'N/A'); ?><br>
                                <?php echo htmlspecialchars($school['phone'] ?? 'N/A'); ?>
                            </div>
                        </td>
                        <td>
                            <code style="background: #fff3e0; padding: 6px 10px; border-radius: 4px; font-weight: bold; color: #ff9800; display: block; text-align: center;">
                                <?php echo htmlspecialchars($school['activation_key'] ?? 'N/A'); ?>
                            </code>
                        </td>
                        <td>
                            <span class="status-badge <?php echo ($school['is_activated'] ?? 0) ? 'status-active' : 'status-inactive'; ?>">
                                <span class="material-icons" style="font-size: 14px;">
                                    <?php echo ($school['is_activated'] ?? 0) ? 'check_circle' : 'cancel'; ?>
                                </span>
                                <?php echo ($school['is_activated'] ?? 0) ? 'Activated' : 'Pending'; ?>
                            </span>
                        </td>
                        <td style="font-size: 13px; color: #5f6368;">
                            <?php echo date('M d, Y', strtotime($school['created_at'])); ?>
                        </td>
                        <td>
                            <div class="action-buttons">
                                <form method="POST" style="display: inline;">
                                    <input type="hidden" name="action" value="toggle_status">
                                    <input type="hidden" name="school_id" value="<?php echo $school['id']; ?>">
                                    <input type="hidden" name="new_status" value="<?php echo $school['is_active'] ? 0 : 1; ?>">
                                    <button type="submit" class="btn <?php echo $school['is_active'] ? 'btn-danger' : 'btn-success'; ?>">
                                        <span class="material-icons" style="font-size: 16px;">
                                            <?php echo $school['is_active'] ? 'block' : 'check_circle'; ?>
                                        </span>
                                        <?php echo $school['is_active'] ? 'Deactivate' : 'Activate'; ?>
                                    </button>
                                </form>
                                
                                <button onclick='viewDetails(<?php echo json_encode($school); ?>)' class="btn btn-primary">
                                    <span class="material-icons" style="font-size: 16px;">visibility</span>
                                    View
                                </button>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>
</div>

<!-- View Details Modal -->
<div id="detailsModal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 9999; align-items: center; justify-content: center;">
    <div style="background: white; border-radius: 8px; width: 90%; max-width: 700px; max-height: 90vh; overflow-y: auto; box-shadow: 0 4px 20px rgba(0,0,0,0.3);">
        <div style="padding: 24px; border-bottom: 1px solid #e0e0e0; display: flex; justify-content: space-between; align-items: center;">
            <h3 style="margin: 0; font-size: 20px; font-weight: 500; color: #202124;">School Details</h3>
            <button onclick="closeDetailsModal()" style="background: none; border: none; cursor: pointer; padding: 8px;">
                <span class="material-icons" style="color: #5f6368;">close</span>
            </button>
        </div>
        
        <div id="detailsContent" style="padding: 24px;">
            <!-- Content will be populated by JavaScript -->
        </div>
    </div>
</div>

<script>
function viewDetails(school) {
    const content = `
        <div style="display: grid; gap: 20px;">
            <div>
                <strong style="color: #5f6368; font-size: 13px; text-transform: uppercase;">School Name</strong>
                <div style="font-size: 16px; margin-top: 4px;">${school.school_name}</div>
            </div>
            
            <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
                <div>
                    <strong style="color: #5f6368; font-size: 13px; text-transform: uppercase;">School Code</strong>
                    <div style="font-size: 16px; margin-top: 4px;">
                        <code style="background: #f5f5f5; padding: 8px 12px; border-radius: 4px;">${school.school_code || 'N/A'}</code>
                    </div>
                </div>
                
                <div>
                    <strong style="color: #5f6368; font-size: 13px; text-transform: uppercase;">Database Name</strong>
                    <div style="font-size: 16px; margin-top: 4px;">
                        <code style="background: #f5f5f5; padding: 8px 12px; border-radius: 4px;">${school.database_name || 'N/A'}</code>
                    </div>
                </div>
            </div>
            
            <div>
                <strong style="color: #5f6368; font-size: 13px; text-transform: uppercase;">Activation Key</strong>
                <div style="font-size: 20px; margin-top: 4px; font-weight: bold; color: #ff9800;">
                    <code style="background: #fff3e0; padding: 12px 16px; border-radius: 4px; display: block; text-align: center; letter-spacing: 2px;">${school.activation_key || 'N/A'}</code>
                </div>
            </div>
            
            <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
                <div>
                    <strong style="color: #5f6368; font-size: 13px; text-transform: uppercase;">Contact Email</strong>
                    <div style="font-size: 16px; margin-top: 4px;">${school.email || 'N/A'}</div>
                </div>
                
                <div>
                    <strong style="color: #5f6368; font-size: 13px; text-transform: uppercase;">Contact Phone</strong>
                    <div style="font-size: 16px; margin-top: 4px;">${school.phone || 'N/A'}</div>
                </div>
            </div>
            
            <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
                <div>
                    <strong style="color: #5f6368; font-size: 13px; text-transform: uppercase;">Activation Status</strong>
                    <div style="margin-top: 4px;">
                        <span style="display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; border-radius: 16px; font-size: 12px; font-weight: 500; background: ${school.is_activated ? '#e8f5e9' : '#ffebee'}; color: ${school.is_activated ? '#2e7d32' : '#c62828'};">
                            ${school.is_activated ? 'ACTIVATED' : 'PENDING'}
                        </span>
                    </div>
                </div>
                
                <div>
                    <strong style="color: #5f6368; font-size: 13px; text-transform: uppercase;">Registered</strong>
                    <div style="font-size: 16px; margin-top: 4px;">${new Date(school.created_at).toLocaleDateString()}</div>
                </div>
            </div>
        </div>
    `;
    
    document.getElementById('detailsContent').innerHTML = content;
    document.getElementById('detailsModal').style.display = 'flex';
}

function closeDetailsModal() {
    document.getElementById('detailsModal').style.display = 'none';
}

// Close modal when clicking outside
document.getElementById('detailsModal').addEventListener('click', function(e) {
    if (e.target === this) {
        closeDetailsModal();
    }
});
</script>

<?php include 'includes/footer.php'; ?>
