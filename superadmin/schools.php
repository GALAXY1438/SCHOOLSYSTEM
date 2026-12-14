<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'config/license.php';

requireSuperAdminLogin();

$db = (new SuperAdminDatabase())->connect();

$message = '';
$message_type = '';

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    try {
        if ($_POST['action'] === 'toggle_activation') {
            $school_id = $_POST['school_id'];
            $new_status = $_POST['new_status'];
            
            $stmt = $db->prepare("UPDATE schools SET is_activated = ? WHERE id = ?");
            $stmt->execute([$new_status, $school_id]);
            
            $message = $new_status ? 'School activated successfully!' : 'School deactivated successfully!';
            $message_type = 'success';
        }
        
        if ($_POST['action'] === 'regenerate_key') {
            $school_id = (int)$_POST['school_id'];

            $stmt = $db->prepare("SELECT school_name FROM schools WHERE id = ?");
            $stmt->execute([$school_id]);
            $school_name = $stmt->fetchColumn();

            if (!$school_name) {
                throw new Exception('School not found.');
            }

            // Signed, school-bound offline license key.
            $license = generateLicenseKey($school_name, null, 12);

            $stmt = $db->prepare("UPDATE schools SET activation_key = ?, activation_expiry = ?, is_activated = 0, activated_at = NULL WHERE id = ?");
            $stmt->execute([$license['key'], $license['expiry'], $school_id]);

            $message = "New license key generated for <strong>" . htmlspecialchars($school_name) . "</strong>:"
                . "<br><br><code style='font-family:monospace; font-size:15px; letter-spacing:1px; word-break:break-all;'>"
                . htmlspecialchars($license['key']) . "</code>"
                . "<br><small>Valid until " . htmlspecialchars($license['expiry']) . "</small>";
            $message_type = 'success';
        }

        if ($_POST['action'] === 'generate_license') {
            $school_name = trim($_POST['license_school_name'] ?? '');
            $months = (int)($_POST['license_months'] ?? 12);

            if ($school_name === '') {
                throw new Exception('Please enter the school name the license is bound to.');
            }
            if ($months < 1 || $months > 120) {
                $months = 12;
            }

            $license = generateLicenseKey($school_name, null, $months);

            $message = "License key for <strong>" . htmlspecialchars($school_name) . "</strong> (valid until "
                . htmlspecialchars($license['expiry']) . "):"
                . "<br><br><code style='font-family:monospace; font-size:15px; letter-spacing:1px; word-break:break-all;'>"
                . htmlspecialchars($license['key']) . "</code>"
                . "<br><small>Paste this key into the school's activation page. It only works for a school whose name matches.</small>";
            $message_type = 'success';
        }
    } catch (Exception $e) {
        $message = 'Error: ' . $e->getMessage();
        $message_type = 'error';
    }
}

// Get all schools
$stmt = $db->query("SELECT * FROM schools ORDER BY created_at DESC");
$schools = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get statistics
$total_schools = count($schools);
$active_schools = count(array_filter($schools, function($s) { return $s['is_activated']; }));
$inactive_schools = $total_schools - $active_schools;

$page_title = "Schools Management";
include 'includes/header.php';
?>

<style>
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

.stat-icon.total { background: linear-gradient(135deg, #2196f3 0%, #1976d2 100%); }
.stat-icon.active { background: linear-gradient(135deg, #4caf50 0%, #388e3c 100%); }
.stat-icon.inactive { background: linear-gradient(135deg, #f44336 0%, #d32f2f 100%); }

.stat-icon .mi {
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

.schools-card {
    background: white;
    border-radius: 8px;
    padding: 24px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

.alert {
    padding: 16px 20px;
    border-radius: 4px;
    margin-bottom: 24px;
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

.status-active { background: #e8f5e9; color: #2e7d32; }
.status-inactive { background: #ffebee; color: #c62828; }

.btn {
    padding: 8px 16px;
    border: none;
    border-radius: 4px;
    font-size: 13px;
    font-weight: 500;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    text-decoration: none;
    transition: all 0.2s ease;
}

.btn-primary { background: #2196f3; color: white; }
.btn-success { background: #4caf50; color: white; }
.btn-danger { background: #f44336; color: white; }
.btn-warning { background: #ff9800; color: white; }

.btn:hover { opacity: 0.9; }

.action-buttons {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}
</style>

<div style="padding: 24px;">
    <div style="margin-bottom: 32px;">
        <h1 style="font-size: 28px; font-weight: 600; color: #202124; margin-bottom: 8px;">
            Schools Management
        </h1>
        <p style="color: #5f6368; font-size: 15px;">Manage all registered schools and their activation status</p>
    </div>

    <?php if ($message): ?>
        <div class="alert alert-<?php echo $message_type; ?>">
            <span class="mi <?php echo $message_type === 'success' ? 'mi-check_circle' : 'mi-error'; ?>"></span>
            <?php echo $message; ?>
        </div>
    <?php endif; ?>

    <!-- License Key Generator -->
    <div class="schools-card" style="margin-bottom: 32px;">
        <h2 style="font-size: 20px; font-weight: 500; color: #202124; margin-bottom: 8px;">
            License Key Generator
        </h2>
        <p style="color: #5f6368; font-size: 14px; margin-bottom: 20px;">
            Create a unique, signed license key bound to a school name. Paste it into that school's
            activation page — it validates offline and only works for the exact school name.
        </p>

        <form method="POST" action="" style="display: flex; gap: 16px; flex-wrap: wrap; align-items: flex-end;">
            <input type="hidden" name="action" value="generate_license">

            <div style="flex: 1; min-width: 260px;">
                <label style="display:block; font-size:13px; font-weight:500; color:#5f6368; margin-bottom:8px; text-transform:uppercase; letter-spacing:0.5px;">School Name *</label>
                <input type="text" name="license_school_name" required
                       placeholder="e.g., Green Valley High School"
                       value="<?php echo htmlspecialchars($_POST['license_school_name'] ?? ''); ?>"
                       style="width:100%; padding:14px 16px; border:1px solid #dadce0; border-radius:4px; font-size:15px; background:#fafafa;">
            </div>

            <div style="width: 200px;">
                <label style="display:block; font-size:13px; font-weight:500; color:#5f6368; margin-bottom:8px; text-transform:uppercase; letter-spacing:0.5px;">Validity (months)</label>
                <input type="number" name="license_months" min="1" max="120" value="<?php echo htmlspecialchars($_POST['license_months'] ?? '12'); ?>"
                       style="width:100%; padding:14px 16px; border:1px solid #dadce0; border-radius:4px; font-size:15px; background:#fafafa;">
            </div>

            <button type="submit" class="btn btn-primary" style="padding:14px 28px;">
                <span class="mi mi-vpn_key"></span>
                Generate Key
            </button>
        </form>
    </div>

    <!-- Statistics -->
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-icon total">
                <span class="mi mi-school"></span>
            </div>
            <div class="stat-content">
                <h3><?php echo $total_schools; ?></h3>
                <p>Total Schools</p>
            </div>
        </div>
        
        <div class="stat-card">
            <div class="stat-icon active">
                <span class="mi mi-check_circle"></span>
            </div>
            <div class="stat-content">
                <h3><?php echo $active_schools; ?></h3>
                <p>Activated Schools</p>
            </div>
        </div>
        
        <div class="stat-card">
            <div class="stat-icon inactive">
                <span class="mi mi-cancel"></span>
            </div>
            <div class="stat-content">
                <h3><?php echo $inactive_schools; ?></h3>
                <p>Pending Activation</p>
            </div>
        </div>
    </div>

    <!-- Quick Actions -->
    <div style="margin-bottom: 24px;">
        <a href="schools_api.php" class="btn btn-primary">
            <span class="mi mi-add_circle"></span>
            Register New School
        </a>
        <a href="import_existing_school.php" class="btn btn-success">
            <span class="mi mi-upload"></span>
            Import Existing School
        </a>
    </div>

    <!-- Schools List -->
    <div class="schools-card">
        <h2 style="font-size: 20px; font-weight: 500; color: #202124; margin-bottom: 24px;">
            Registered Schools
        </h2>
        
        <?php if (count($schools) > 0): ?>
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
                        <th>Plan</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($schools as $school): ?>
                    <tr>
                        <td><strong><?php echo $school['id']; ?></strong></td>
                        <td><?php echo htmlspecialchars($school['school_name']); ?></td>
                        <td>
                            <code style="background: #f5f5f5; padding: 4px 8px; border-radius: 4px;">
                                <?php echo htmlspecialchars($school['school_code']); ?>
                            </code>
                        </td>
                        <td>
                            <code style="background: #f5f5f5; padding: 4px 8px; border-radius: 4px;">
                                <?php echo htmlspecialchars($school['database_name']); ?>
                            </code>
                        </td>
                        <td style="font-size: 13px;">
                            <?php echo htmlspecialchars($school['email']); ?><br>
                            <?php echo htmlspecialchars($school['phone']); ?>
                        </td>
                        <td>
                            <code id="key-<?php echo $school['id']; ?>" style="background: #fff3e0; padding: 6px 10px; border-radius: 4px; font-weight: bold; color: #ff9800; display: block; text-align: center; word-break: break-all;">
                                <?php echo htmlspecialchars($school['activation_key']); ?>
                            </code>
                            <div style="display:flex; gap:6px; align-items:center; margin-top:6px;">
                                <button type="button" class="btn btn-primary" style="padding:4px 10px; font-size:12px;"
                                        onclick="copyKey('key-<?php echo $school['id']; ?>', this)">
                                    <span class="mi mi-content_copy" style="font-size:14px;"></span> Copy
                                </button>
                                <small style="color: #5f6368; font-size: 11px;">
                                    Expires: <?php echo !empty($school['activation_expiry']) ? date('M d, Y', strtotime($school['activation_expiry'])) : '—'; ?>
                                </small>
                            </div>
                        </td>
                        <td>
                            <span class="status-badge <?php echo $school['is_activated'] ? 'status-active' : 'status-inactive'; ?>">
                                <span class="mi 
                                    <?php echo $school['is_activated'] ? 'mi-check_circle' : 'mi-cancel'; ?>
                                " style="font-size: 14px;"></span>
                                <?php echo $school['is_activated'] ? 'Activated' : 'Pending'; ?>
                            </span>
                            <?php if ($school['is_activated']): ?>
                            <br><small style="color: #5f6368; font-size: 11px;">
                                <?php echo date('M d, Y', strtotime($school['activated_at'])); ?>
                            </small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span style="text-transform: uppercase; font-weight: 500; color: #2196f3;">
                                <?php echo htmlspecialchars($school['subscription_plan']); ?>
                            </span>
                        </td>
                        <td>
                            <div class="action-buttons">
                                <form method="POST" style="display: inline;">
                                    <input type="hidden" name="action" value="toggle_activation">
                                    <input type="hidden" name="school_id" value="<?php echo $school['id']; ?>">
                                    <input type="hidden" name="new_status" value="<?php echo $school['is_activated'] ? 0 : 1; ?>">
                                    <button type="submit" class="btn <?php echo $school['is_activated'] ? 'btn-danger' : 'btn-success'; ?>">
                                        <span class="mi 
                                            <?php echo $school['is_activated'] ? 'mi-block' : 'mi-check_circle'; ?>
                                        " style="font-size: 16px;"></span>
                                        <?php echo $school['is_activated'] ? 'Deactivate' : 'Activate'; ?>
                                    </button>
                                </form>
                                
                                <form method="POST" style="display: inline;">
                                    <input type="hidden" name="action" value="regenerate_key">
                                    <input type="hidden" name="school_id" value="<?php echo $school['id']; ?>">
                                    <button type="submit" class="btn btn-warning" onclick="return confirm('Generate new activation key? This will deactivate the school.')">
                                        <span class="mi mi-refresh" style="font-size: 16px;"></span>
                                        New Key
                                    </button>
                                </form>
                                
                                <button onclick='viewDetails(<?php echo json_encode($school); ?>)' class="btn btn-primary">
                                    <span class="mi mi-visibility" style="font-size: 16px;"></span>
                                    View
                                </button>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
        <div style="text-align: center; padding: 48px; color: #5f6368;">
            <span class="mi mi-school" style="font-size: 64px; opacity: 0.3;"></span>
            <p style="font-size: 18px; margin-top: 16px;">No schools registered yet</p>
            <p style="margin-top: 8px;">Click "Register New School" or "Import Existing School" to get started</p>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- View Details Modal -->
<div id="detailsModal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 9999; align-items: center; justify-content: center;">
    <div style="background: white; border-radius: 8px; width: 90%; max-width: 800px; max-height: 90vh; overflow-y: auto; box-shadow: 0 4px 20px rgba(0,0,0,0.3);">
        <div style="padding: 24px; border-bottom: 1px solid #e0e0e0; display: flex; justify-content: space-between; align-items: center;">
            <h3 style="margin: 0; font-size: 20px; font-weight: 500; color: #202124;">School Details</h3>
            <button onclick="closeDetailsModal()" style="background: none; border: none; cursor: pointer; padding: 8px;">
                <span class="mi mi-close" style="color: #5f6368;"></span>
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
            <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
                <div>
                    <strong style="color: #5f6368; font-size: 13px; text-transform: uppercase;">School Name</strong>
                    <div style="font-size: 16px; margin-top: 4px;">${school.school_name}</div>
                </div>
                
                <div>
                    <strong style="color: #5f6368; font-size: 13px; text-transform: uppercase;">School Code</strong>
                    <div style="font-size: 16px; margin-top: 4px;">
                        <code style="background: #f5f5f5; padding: 8px 12px; border-radius: 4px;">${school.school_code}</code>
                    </div>
                </div>
            </div>
            
            <div>
                <strong style="color: #5f6368; font-size: 13px; text-transform: uppercase;">Activation Key</strong>
                <div style="font-size: 20px; margin-top: 4px; font-weight: bold; color: #ff9800;">
                    <code style="background: #fff3e0; padding: 12px 16px; border-radius: 4px; display: block; text-align: center; letter-spacing: 2px;">${school.activation_key}</code>
                </div>
                <small style="color: #5f6368;">Expires: ${new Date(school.activation_expiry).toLocaleDateString()}</small>
            </div>
            
            <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
                <div>
                    <strong style="color: #5f6368; font-size: 13px; text-transform: uppercase;">Database Name</strong>
                    <div style="font-size: 16px; margin-top: 4px;">
                        <code style="background: #f5f5f5; padding: 8px 12px; border-radius: 4px;">${school.database_name}</code>
                    </div>
                </div>
                
                <div>
                    <strong style="color: #5f6368; font-size: 13px; text-transform: uppercase;">Contact Person</strong>
                    <div style="font-size: 16px; margin-top: 4px;">${school.contact_person}</div>
                </div>
            </div>
            
            <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px;">
                <div>
                    <strong style="color: #5f6368; font-size: 13px; text-transform: uppercase;">Email</strong>
                    <div style="font-size: 16px; margin-top: 4px;">${school.email}</div>
                </div>
                
                <div>
                    <strong style="color: #5f6368; font-size: 13px; text-transform: uppercase;">Phone</strong>
                    <div style="font-size: 16px; margin-top: 4px;">${school.phone}</div>
                </div>
            </div>
            
            <div>
                <strong style="color: #5f6368; font-size: 13px; text-transform: uppercase;">Address</strong>
                <div style="font-size: 16px; margin-top: 4px;">${school.address || 'N/A'}</div>
            </div>
            
            <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px;">
                <div>
                    <strong style="color: #5f6368; font-size: 13px; text-transform: uppercase;">Subscription Plan</strong>
                    <div style="font-size: 16px; margin-top: 4px; text-transform: uppercase; font-weight: 500; color: #2196f3;">${school.subscription_plan}</div>
                </div>
                
                <div>
                    <strong style="color: #5f6368; font-size: 13px; text-transform: uppercase;">Max Students</strong>
                    <div style="font-size: 16px; margin-top: 4px;">${school.max_students}</div>
                </div>
                
                <div>
                    <strong style="color: #5f6368; font-size: 13px; text-transform: uppercase;">Max Teachers</strong>
                    <div style="font-size: 16px; margin-top: 4px;">${school.max_teachers}</div>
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

function copyKey(id, btn) {
    const el = document.getElementById(id);
    if (!el) return;
    const text = el.textContent.trim();
    const done = () => {
        const original = btn.innerHTML;
        btn.innerHTML = '<span class="mi mi-check" style="font-size:14px;"></span> Copied';
        setTimeout(() => { btn.innerHTML = original; }, 1500);
    };
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(done).catch(() => {
            window.prompt('Copy the license key:', text);
        });
    } else {
        window.prompt('Copy the license key:', text);
    }
}
</script>

<?php include 'includes/footer.php'; ?>
