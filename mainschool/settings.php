<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$message = '';
$message_type = '';
$activeTab = $_GET['tab'] ?? 'school';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $tab = $_POST['tab'] ?? 'school';
    $activeTab = $tab;
    
    try {
        if ($tab == 'school_basic') {
            $school_name = sanitize($_POST['school_name']);
            $school_motto = sanitize($_POST['school_motto']);
            $school_website = sanitize($_POST['school_website']);
            
            $stmt = $db->prepare("UPDATE school_settings SET 
                school_name = ?, 
                school_motto = ?, 
                school_website = ?
                WHERE id = 1");
            $stmt->execute([$school_name, $school_motto, $school_website]);
            
            $message = "Basic information updated successfully!";
            $message_type = 'success';
            $activeTab = 'school';
        }
        
        if ($tab == 'school_contact') {
            $school_email = sanitize($_POST['school_email']);
            $school_phone = sanitize($_POST['school_phone']);
            $school_mobile = sanitize($_POST['school_mobile']);
            $school_address = sanitize($_POST['school_address']);
            
            $stmt = $db->prepare("UPDATE school_settings SET 
                school_email = ?, 
                school_phone = ?, 
                school_mobile = ?,
                school_address = ?
                WHERE id = 1");
            $stmt->execute([$school_email, $school_phone, $school_mobile, $school_address]);
            
            $message = "Contact details updated successfully!";
            $message_type = 'success';
            $activeTab = 'school';
        }

        
        if ($tab == 'school_academic') {
            $principal_name = sanitize($_POST['principal_name']);
            $deputy_principal_name = sanitize($_POST['deputy_principal_name']);
            $academic_year = sanitize($_POST['academic_year']);
            $current_term = sanitize($_POST['current_term']);
            
            $stmt = $db->prepare("UPDATE school_settings SET 
                principal_name = ?, 
                deputy_principal_name = ?, 
                academic_year = ?, 
                current_term = ?
                WHERE id = 1");
            $stmt->execute([$principal_name, $deputy_principal_name, $academic_year, $current_term]);
            
            $message = "Academic information updated successfully!";
            $message_type = 'success';
            $activeTab = 'school';
        }
        
        if ($tab == 'upload_logo') {
            if (isset($_FILES['school_logo']) && $_FILES['school_logo']['error'] == 0) {
                $allowed = ['jpg', 'jpeg', 'png', 'gif'];
                $filename = $_FILES['school_logo']['name'];
                $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
                
                if (in_array($ext, $allowed)) {
                    $upload_dir = 'uploads/school/';
                    if (!file_exists($upload_dir)) {
                        mkdir($upload_dir, 0777, true);
                    }
                    
                    $new_filename = 'school_logo_' . time() . '.' . $ext;
                    $upload_path = $upload_dir . $new_filename;
                    
                    if (move_uploaded_file($_FILES['school_logo']['tmp_name'], $upload_path)) {
                        $stmt = $db->prepare("UPDATE school_settings SET school_logo = ? WHERE id = 1");
                        $stmt->execute([$upload_path]);
                        
                        $message = "School logo uploaded successfully!";
                        $message_type = 'success';
                        $activeTab = 'school';
                    } else {
                        $message = "Error uploading file!";
                        $message_type = 'error';
                    }
                } else {
                    $message = "Invalid file type. Only JPG, PNG, and GIF allowed.";
                    $message_type = 'error';
                }
            }
        }

        
        if ($tab == 'upload_signature') {
            if (isset($_FILES['school_signature']) && $_FILES['school_signature']['error'] == 0) {
                $allowed = ['jpg', 'jpeg', 'png', 'gif'];
                $filename = $_FILES['school_signature']['name'];
                $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
                
                if (in_array($ext, $allowed)) {
                    $upload_dir = 'uploads/school/';
                    if (!file_exists($upload_dir)) {
                        mkdir($upload_dir, 0777, true);
                    }
                    
                    $new_filename = 'school_signature_' . time() . '.' . $ext;
                    $upload_path = $upload_dir . $new_filename;
                    
                    if (move_uploaded_file($_FILES['school_signature']['tmp_name'], $upload_path)) {
                        $stmt = $db->prepare("UPDATE school_settings SET school_signature = ? WHERE id = 1");
                        $stmt->execute([$upload_path]);
                        
                        $message = "School signature uploaded successfully!";
                        $message_type = 'success';
                        $activeTab = 'school';
                    } else {
                        $message = "Error uploading file!";
                        $message_type = 'error';
                    }
                } else {
                    $message = "Invalid file type. Only JPG, PNG, and GIF allowed.";
                    $message_type = 'error';
                }
            }
        }
        
        if ($tab == 'upload_principal_signature') {
            if (isset($_FILES['principal_signature']) && $_FILES['principal_signature']['error'] == 0) {
                $allowed = ['jpg', 'jpeg', 'png', 'gif'];
                $filename = $_FILES['principal_signature']['name'];
                $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
                
                if (in_array($ext, $allowed)) {
                    $upload_dir = 'uploads/school/';
                    if (!file_exists($upload_dir)) {
                        mkdir($upload_dir, 0777, true);
                    }
                    
                    $new_filename = 'principal_signature_' . time() . '.' . $ext;
                    $upload_path = $upload_dir . $new_filename;
                    
                    if (move_uploaded_file($_FILES['principal_signature']['tmp_name'], $upload_path)) {
                        $stmt = $db->prepare("UPDATE school_settings SET principal_signature = ? WHERE id = 1");
                        $stmt->execute([$upload_path]);
                        
                        $message = "Principal signature uploaded successfully!";
                        $message_type = 'success';
                        $activeTab = 'school';
                    } else {
                        $message = "Error uploading file!";
                        $message_type = 'error';
                    }
                } else {
                    $message = "Invalid file type. Only JPG, PNG, and GIF allowed.";
                    $message_type = 'error';
                }
            }
        }
        
    } catch (Exception $e) {
        $message = "Error: " . $e->getMessage();
        $message_type = 'error';
    }
}

// Get current settings
try {
    $stmt = $db->query("SELECT * FROM school_settings WHERE id = 1");
    $settings = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$settings) {
        $message = "Please run the setup script first to initialize school settings.";
        $message_type = 'error';
        $settings = [];
    }
} catch (Exception $e) {
    $message = "Error loading settings. Please run create_school_settings_table.php first.";
    $message_type = 'error';
    $settings = [];
}

$page_title = "School Settings";
include 'includes/header.php';
?>


<style>
.settings-container {
    max-width: 100%;
    margin: 0 auto;
}

.settings-tabs {
    display: flex;
    gap: 8px;
    border-bottom: 2px solid #e0e0e0;
    margin-bottom: 24px;
    overflow-x: auto;
    background: white;
    padding: 0 20px;
    border-radius: 8px 8px 0 0;
}

.tab-button {
    padding: 16px 24px;
    background: none;
    border: none;
    cursor: pointer;
    font-size: 14px;
    font-weight: 500;
    color: #5f6368;
    border-bottom: 3px solid transparent;
    transition: all 0.2s;
    white-space: nowrap;
    display: flex;
    align-items: center;
    gap: 8px;
}

.tab-button.active {
    color: #1976d2;
    border-bottom-color: #1976d2;
}

.tab-button:hover {
    background: #f8f9fa;
    color: #1976d2;
}

.tab-content {
    display: none;
    animation: fadeIn 0.3s;
}

.tab-content.active {
    display: block;
}

@keyframes fadeIn {
    from { opacity: 0; transform: translateY(10px); }
    to { opacity: 1; transform: translateY(0); }
}

.settings-card {
    background: white;
    border-radius: 8px;
    padding: 24px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    margin-bottom: 20px;
}

.settings-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
    gap: 20px;
    margin-bottom: 24px;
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
    transition: border-color 0.2s;
}

.form-control:focus {
    outline: none;
    border-color: #1976d2;
    box-shadow: 0 0 0 2px rgba(25, 118, 210, 0.2);
}

.btn-primary {
    background: #1976d2;
    color: white;
    padding: 12px 24px;
    border: none;
    border-radius: 4px;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    transition: background 0.2s;
}

.btn-primary:hover {
    background: #1565c0;
}

.alert {
    padding: 12px 16px;
    border-radius: 4px;
    margin-bottom: 20px;
    display: flex;
    align-items: center;
    gap: 12px;
    animation: slideIn 0.3s;
}

@keyframes slideIn {
    from { opacity: 0; transform: translateX(-20px); }
    to { opacity: 1; transform: translateX(0); }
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

.image-preview {
    margin-top: 12px;
    max-width: 300px;
}

.image-preview img {
    max-width: 100%;
    height: auto;
    border: 1px solid #e0e0e0;
    border-radius: 4px;
    padding: 8px;
    background: white;
}

.upload-area {
    border: 2px dashed #dadce0;
    border-radius: 8px;
    padding: 32px;
    text-align: center;
    background: #f8f9fa;
    transition: all 0.2s;
}

.upload-area:hover {
    border-color: #1976d2;
    background: #e3f2fd;
}

.info-box {
    background: #e3f2fd;
    padding: 16px;
    border-radius: 8px;
    border-left: 4px solid #1976d2;
    margin-bottom: 20px;
}

.warning-box {
    background: #fff3e0;
    padding: 16px;
    border-radius: 8px;
    border-left: 4px solid #f57c00;
    margin-top: 20px;
}

@media (max-width: 768px) {
    .settings-grid {
        grid-template-columns: 1fr;
    }
    
    .settings-tabs {
        padding: 0 12px;
    }
    
    .tab-button {
        padding: 12px 16px;
        font-size: 13px;
    }
}
</style>


<div class="settings-container">
    <?php if ($message): ?>
    <div class="alert alert-<?php echo $message_type; ?>">
        <span class="material-icons"><?php echo $message_type == 'success' ? 'check_circle' : 'error'; ?></span>
        <span><?php echo htmlspecialchars($message); ?></span>
    </div>
    <?php endif; ?>

    <div style="margin-bottom: 24px;">
        <h2 style="margin: 0 0 8px 0; display: flex; align-items: center; gap: 12px;">
            <span class="material-icons" style="font-size: 32px; color: #1976d2;">settings</span>
            School Settings & Configuration
        </h2>
        <p style="margin: 0; color: #5f6368;">Manage your school information, branding, and system settings</p>
    </div>

    <div class="settings-tabs">
        <button class="tab-button <?php echo $activeTab == 'school' ? 'active' : ''; ?>" onclick="switchTab('school')">
            <span class="material-icons">school</span>
            <span>School Info</span>
        </button>
        <button class="tab-button <?php echo $activeTab == 'branding' ? 'active' : ''; ?>" onclick="switchTab('branding')">
            <span class="material-icons">image</span>
            <span>Logo & Branding</span>
        </button>
        <button class="tab-button <?php echo $activeTab == 'signatures' ? 'active' : ''; ?>" onclick="switchTab('signatures')">
            <span class="material-icons">draw</span>
            <span>Signatures</span>
        </button>
        <button class="tab-button <?php echo $activeTab == 'resources' ? 'active' : ''; ?>" onclick="window.location.href='school_resources.php'">
            <span class="material-icons">library_books</span>
            <span>School Resources</span>
        </button>
    </div>


    <!-- School Info Tab -->
    <div id="school-tab" class="tab-content <?php echo $activeTab == 'school' ? 'active' : ''; ?>">
        
        <!-- Basic Information -->
        <div class="settings-card">
            <h3 style="margin: 0 0 20px 0; display: flex; align-items: center; gap: 8px;">
                <span class="material-icons" style="color: #1976d2;">business</span>
                Basic Information
            </h3>
            
            <form method="POST">
                <input type="hidden" name="tab" value="school_basic">
                
                <div class="form-group">
                    <label>School Name *</label>
                    <input type="text" name="school_name" class="form-control" value="<?php echo htmlspecialchars($settings['school_name'] ?? ''); ?>" required>
                </div>
                
                <div class="form-group">
                    <label>School Motto</label>
                    <input type="text" name="school_motto" class="form-control" value="<?php echo htmlspecialchars($settings['school_motto'] ?? ''); ?>" placeholder="e.g., Excellence in Education">
                </div>
                
                <div class="form-group">
                    <label>School Website</label>
                    <input type="url" name="school_website" class="form-control" value="<?php echo htmlspecialchars($settings['school_website'] ?? ''); ?>" placeholder="https://www.yourschool.ac.ke">
                </div>
                
                <button type="submit" class="btn-primary">
                    <span class="material-icons">save</span>
                    Save Basic Information
                </button>
            </form>
        </div>
        
        <!-- Contact Details -->
        <div class="settings-card">
            <h3 style="margin: 0 0 20px 0; display: flex; align-items: center; gap: 8px;">
                <span class="material-icons" style="color: #1976d2;">contact_mail</span>
                Contact Details
            </h3>
            
            <form method="POST">
                <input type="hidden" name="tab" value="school_contact">
                
                <div class="settings-grid">
                    <div class="form-group">
                        <label>School Email</label>
                        <input type="email" name="school_email" class="form-control" value="<?php echo htmlspecialchars($settings['school_email'] ?? ''); ?>" placeholder="info@yourschool.ac.ke">
                    </div>
                    
                    <div class="form-group">
                        <label>School Phone</label>
                        <input type="tel" name="school_phone" class="form-control" value="<?php echo htmlspecialchars($settings['school_phone'] ?? ''); ?>" placeholder="+254700000000">
                    </div>
                </div>
                
                <div class="form-group">
                    <label>School Mobile</label>
                    <input type="tel" name="school_mobile" class="form-control" value="<?php echo htmlspecialchars($settings['school_mobile'] ?? ''); ?>" placeholder="+254712345678">
                </div>
                
                <div class="form-group">
                    <label>School Address</label>
                    <textarea name="school_address" class="form-control" rows="4" placeholder="P.O. Box 1234, Nairobi, Kenya"><?php echo htmlspecialchars($settings['school_address'] ?? ''); ?></textarea>
                </div>
                
                <button type="submit" class="btn-primary">
                    <span class="material-icons">save</span>
                    Save Contact Details
                </button>
            </form>
        </div>
        
        <!-- Academic Information -->
        <div class="settings-card">
            <h3 style="margin: 0 0 20px 0; display: flex; align-items: center; gap: 8px;">
                <span class="material-icons" style="color: #1976d2;">calendar_today</span>
                Academic Information
            </h3>
            
            <form method="POST">
                <input type="hidden" name="tab" value="school_academic">
                
                <div class="settings-grid">
                    <div class="form-group">
                        <label>Principal Name</label>
                        <input type="text" name="principal_name" class="form-control" value="<?php echo htmlspecialchars($settings['principal_name'] ?? ''); ?>" placeholder="e.g., Dr. John Doe">
                    </div>
                    
                    <div class="form-group">
                        <label>Deputy Principal Name</label>
                        <input type="text" name="deputy_principal_name" class="form-control" value="<?php echo htmlspecialchars($settings['deputy_principal_name'] ?? ''); ?>" placeholder="e.g., Mrs. Jane Smith">
                    </div>
                </div>
                
                <div class="settings-grid">
                    <div class="form-group">
                        <label>Academic Year *</label>
                        <input type="text" name="academic_year" class="form-control" value="<?php echo htmlspecialchars($settings['academic_year'] ?? ''); ?>" placeholder="2026" required>
                    </div>
                    
                    <div class="form-group">
                        <label>Current Term *</label>
                        <select name="current_term" class="form-control" required>
                            <option value="Term 1" <?php echo ($settings['current_term'] ?? '') == 'Term 1' ? 'selected' : ''; ?>>Term 1</option>
                            <option value="Term 2" <?php echo ($settings['current_term'] ?? '') == 'Term 2' ? 'selected' : ''; ?>>Term 2</option>
                            <option value="Term 3" <?php echo ($settings['current_term'] ?? '') == 'Term 3' ? 'selected' : ''; ?>>Term 3</option>
                        </select>
                    </div>
                </div>
                
                <button type="submit" class="btn-primary">
                    <span class="material-icons">save</span>
                    Save Academic Information
                </button>
            </form>
        </div>
    </div>


    <!-- Logo & Branding Tab -->
    <div id="branding-tab" class="tab-content <?php echo $activeTab == 'branding' ? 'active' : ''; ?>">
        
        <!-- School Logo -->
        <div class="settings-card">
            <h3 style="margin: 0 0 20px 0; display: flex; align-items: center; gap: 8px;">
                <span class="material-icons" style="color: #1976d2;">image</span>
                School Logo
            </h3>
            
            <?php if (!empty($settings['school_logo']) && file_exists($settings['school_logo'])): ?>
            <div class="image-preview">
                <p style="font-weight: 500; margin-bottom: 8px;">Current Logo:</p>
                <img src="<?php echo htmlspecialchars($settings['school_logo']); ?>" alt="School Logo">
            </div>
            <?php endif; ?>
            
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="tab" value="upload_logo">
                
                <div class="upload-area">
                    <span class="material-icons" style="font-size: 48px; color: #5f6368;">cloud_upload</span>
                    <p style="margin: 12px 0 8px 0; font-weight: 500;">Upload School Logo</p>
                    <p style="margin: 0; font-size: 13px; color: #5f6368;">Recommended: 200x200px, PNG or JPG format</p>
                    <input type="file" name="school_logo" accept="image/*" class="form-control" style="margin-top: 16px; max-width: 400px; margin-left: auto; margin-right: auto;" required>
                </div>
                
                <button type="submit" class="btn-primary">
                    <span class="material-icons">upload</span>
                    Upload Logo
                </button>
            </form>
        </div>
        
        <!-- School Stamp/Signature -->
        <div class="settings-card">
            <h3 style="margin: 0 0 20px 0; display: flex; align-items: center; gap: 8px;">
                <span class="material-icons" style="color: #1976d2;">verified</span>
                School Stamp/Signature
            </h3>
            
            <?php if (!empty($settings['school_signature']) && file_exists($settings['school_signature'])): ?>
            <div class="image-preview">
                <p style="font-weight: 500; margin-bottom: 8px;">Current Stamp/Signature:</p>
                <img src="<?php echo htmlspecialchars($settings['school_signature']); ?>" alt="School Signature">
            </div>
            <?php endif; ?>
            
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="tab" value="upload_signature">
                
                <div class="upload-area">
                    <span class="material-icons" style="font-size: 48px; color: #5f6368;">draw</span>
                    <p style="margin: 12px 0 8px 0; font-weight: 500;">Upload School Stamp/Signature</p>
                    <p style="margin: 0; font-size: 13px; color: #5f6368;">For official documents and certificates</p>
                    <input type="file" name="school_signature" accept="image/*" class="form-control" style="margin-top: 16px; max-width: 400px; margin-left: auto; margin-right: auto;" required>
                </div>
                
                <button type="submit" class="btn-primary">
                    <span class="material-icons">upload</span>
                    Upload Stamp/Signature
                </button>
            </form>
        </div>
    </div>


    <!-- Signatures Tab -->
    <div id="signatures-tab" class="tab-content <?php echo $activeTab == 'signatures' ? 'active' : ''; ?>">
        
        <!-- Principal Signature -->
        <div class="settings-card">
            <h3 style="margin: 0 0 20px 0; display: flex; align-items: center; gap: 8px;">
                <span class="material-icons" style="color: #1976d2;">gesture</span>
                Principal Signature
            </h3>
            
            <?php if (!empty($settings['principal_signature']) && file_exists($settings['principal_signature'])): ?>
            <div class="image-preview">
                <p style="font-weight: 500; margin-bottom: 8px;">Current Principal Signature:</p>
                <img src="<?php echo htmlspecialchars($settings['principal_signature']); ?>" alt="Principal Signature">
            </div>
            <?php endif; ?>
            
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="tab" value="upload_principal_signature">
                
                <div class="upload-area">
                    <span class="material-icons" style="font-size: 48px; color: #5f6368;">gesture</span>
                    <p style="margin: 12px 0 8px 0; font-weight: 500;">Upload Principal Signature</p>
                    <p style="margin: 0; font-size: 13px; color: #5f6368;">For report cards and official documents</p>
                    <input type="file" name="principal_signature" accept="image/*" class="form-control" style="margin-top: 16px; max-width: 400px; margin-left: auto; margin-right: auto;" required>
                </div>
                
                <button type="submit" class="btn-primary">
                    <span class="material-icons">upload</span>
                    Upload Signature
                </button>
            </form>
            
            <div class="info-box" style="margin-top: 24px;">
                <p style="margin: 0; font-size: 14px; color: #1565c0;">
                    <strong>Tip:</strong> For best results, scan signatures on white paper and save as PNG with transparent background.
                </p>
            </div>
        </div>
    </div>
</div>

<script>
function switchTab(tabName) {
    // Remove active class from all tabs
    document.querySelectorAll('.tab-button').forEach(btn => btn.classList.remove('active'));
    document.querySelectorAll('.tab-content').forEach(content => content.classList.remove('active'));
    
    // Add active class to clicked tab
    event.target.closest('.tab-button').classList.add('active');
    document.getElementById(tabName + '-tab').classList.add('active');
}
</script>

<?php include 'includes/footer.php'; ?>
