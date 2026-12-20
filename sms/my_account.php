<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();

$db = (new Database())->connect();

$message = '';
$message_type = '';
$activeTab = $_GET['tab'] ?? 'profile';

// Get current user data
$stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $tab = $_POST['tab'] ?? 'profile';
    $activeTab = $tab;
    
    try {
        if ($tab == 'profile_info') {
            $full_name = sanitize($_POST['full_name']);
            $username = sanitize($_POST['username']);
            $phone = sanitize($_POST['phone']);
            
            // Check if username is taken by another user
            $stmt = $db->prepare("SELECT COUNT(*) FROM users WHERE username = ? AND id != ?");
            $stmt->execute([$username, $_SESSION['user_id']]);
            if ($stmt->fetchColumn() > 0) {
                $message = "Username already taken!";
                $message_type = 'error';
            } else {
                $stmt = $db->prepare("UPDATE users SET full_name = ?, username = ?, phone = ? WHERE id = ?");
                $stmt->execute([$full_name, $username, $phone, $_SESSION['user_id']]);
                
                $_SESSION['full_name'] = $full_name;
                $_SESSION['username'] = $username;
                
                $message = "Profile updated successfully!";
                $message_type = 'success';
                $activeTab = 'profile';
            }
        }
        
        if ($tab == 'upload_avatar') {
            if (isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] == 0) {
                $allowed = ['jpg', 'jpeg', 'png', 'gif'];
                $filename = $_FILES['profile_image']['name'];
                $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
                
                if (in_array($ext, $allowed)) {
                    $upload_dir = 'uploads/profiles/';
                    if (!file_exists($upload_dir)) {
                        mkdir($upload_dir, 0777, true);
                    }
                    
                    $new_filename = 'profile_' . $_SESSION['user_id'] . '_' . time() . '.' . $ext;
                    $upload_path = $upload_dir . $new_filename;
                    
                    if (move_uploaded_file($_FILES['profile_image']['tmp_name'], $upload_path)) {
                        // Delete old profile image if exists
                        if (!empty($user['profile_image']) && file_exists($user['profile_image'])) {
                            unlink($user['profile_image']);
                        }
                        
                        $stmt = $db->prepare("UPDATE users SET profile_image = ? WHERE id = ?");
                        $stmt->execute([$upload_path, $_SESSION['user_id']]);
                        
                        $message = "Profile image uploaded successfully!";
                        $message_type = 'success';
                        $activeTab = 'profile';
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

        
        if ($tab == 'change_email') {
            $new_email = sanitize($_POST['new_email']);
            $current_password = $_POST['current_password'];
            
            // Verify current password
            if (!password_verify($current_password, $user['password'])) {
                $message = "Current password is incorrect!";
                $message_type = 'error';
                $activeTab = 'security';
            } else {
                // Check if email is taken
                $stmt = $db->prepare("SELECT COUNT(*) FROM users WHERE email = ? AND id != ?");
                $stmt->execute([$new_email, $_SESSION['user_id']]);
                if ($stmt->fetchColumn() > 0) {
                    $message = "Email already in use!";
                    $message_type = 'error';
                    $activeTab = 'security';
                } else {
                    $stmt = $db->prepare("UPDATE users SET email = ? WHERE id = ?");
                    $stmt->execute([$new_email, $_SESSION['user_id']]);
                    
                    $message = "Email updated successfully!";
                    $message_type = 'success';
                    $activeTab = 'security';
                }
            }
        }
        
        if ($tab == 'change_password') {
            $current_password = $_POST['current_password'];
            $new_password = $_POST['new_password'];
            $confirm_password = $_POST['confirm_password'];
            
            // Verify current password
            if (!password_verify($current_password, $user['password'])) {
                $message = "Current password is incorrect!";
                $message_type = 'error';
                $activeTab = 'security';
            } elseif ($new_password !== $confirm_password) {
                $message = "New passwords do not match!";
                $message_type = 'error';
                $activeTab = 'security';
            } elseif (strlen($new_password) < 6) {
                $message = "Password must be at least 6 characters!";
                $message_type = 'error';
                $activeTab = 'security';
            } else {
                $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                $stmt = $db->prepare("UPDATE users SET password = ? WHERE id = ?");
                $stmt->execute([$hashed_password, $_SESSION['user_id']]);
                
                $message = "Password changed successfully!";
                $message_type = 'success';
                $activeTab = 'security';
            }
        }
        
        if ($tab == 'toggle_2fa') {
            $enable_2fa = isset($_POST['enable_2fa']) ? 1 : 0;
            
            $stmt = $db->prepare("UPDATE users SET two_factor_enabled = ? WHERE id = ?");
            $stmt->execute([$enable_2fa, $_SESSION['user_id']]);
            
            $message = $enable_2fa ? "Two-Factor Authentication enabled!" : "Two-Factor Authentication disabled!";
            $message_type = 'success';
            $activeTab = '2fa';
        }
        
    } catch (Exception $e) {
        $message = "Error: " . $e->getMessage();
        $message_type = 'error';
    }
    
    // Refresh user data
    $stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
}

$page_title = "My Account";
$page_subtitle = "Manage your profile and account settings";

// Use appropriate header based on user role
if ($_SESSION['role'] == 'super_admin' || $_SESSION['role'] == 'admin' || $_SESSION['role'] == 'custom') {
    include 'includes/header.php';
} else {
    include 'includes/teacher_material_header.php';
}
?>


<style>
.account-container {
    max-width: 880px;
    margin: 0 auto;
}

.account-tabs {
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

.account-card {
    background: white;
    border-radius: 8px;
    padding: 24px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    margin-bottom: 20px;
}

.profile-header {
    display: flex;
    align-items: center;
    gap: 24px;
    padding: 24px;
    background: linear-gradient(135deg, #1976d2 0%, #1565c0 100%);
    border-radius: 8px;
    color: white;
    margin-bottom: 24px;
}

.profile-avatar-large {
    width: 120px;
    height: 120px;
    border-radius: 50%;
    background: white;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 48px;
    font-weight: 500;
    color: #1976d2;
    border: 4px solid rgba(255,255,255,0.3);
    object-fit: cover;
}

.profile-info h2 {
    margin: 0 0 8px 0;
    font-size: 28px;
}

.profile-info p {
    margin: 0;
    opacity: 0.9;
    font-size: 14px;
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

.form-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
    gap: 20px;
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

.btn-danger {
    background: #d32f2f;
    color: white;
}

.btn-danger:hover {
    background: #c62828;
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
    background: #e3f2fd;
    color: #1565c0;
    border-left: 4px solid #1976d2;
}

.alert-error {
    background: #ffebee;
    color: #c62828;
    border-left: 4px solid #f44336;
}

.upload-area {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 14px;
    border: 1px dashed var(--mono-border, #dedede);
    border-radius: 8px;
    padding: 14px 16px;
    text-align: left;
    background: var(--mono-surface-2, #f0f0f0);
    transition: border-color 0.2s, background 0.2s;
}

.upload-area:hover {
    border-color: var(--mono-border-strong, #111111);
    background: var(--mono-hover, #ededed);
}

.upload-icon {
    font-size: 28px;
    color: var(--mono-muted, #7c7c7c);
}

.upload-text {
    flex: 1 1 180px;
    min-width: 150px;
}

.upload-title {
    margin: 0;
    font-weight: 500;
    font-size: 14px;
    color: var(--mono-text, #0f0f0f);
}

.upload-hint {
    margin: 2px 0 0;
    font-size: 12px;
    color: var(--mono-muted, #7c7c7c);
}

.upload-input {
    flex: 0 1 300px;
    max-width: 100%;
    padding: 8px;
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
}

.switch {
    position: relative;
    display: inline-block;
    width: 50px;
    height: 24px;
}

.switch input {
    opacity: 0;
    width: 0;
    height: 0;
}

.slider {
    position: absolute;
    cursor: pointer;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background-color: #ccc;
    transition: .4s;
    border-radius: 24px;
}

.slider:before {
    position: absolute;
    content: "";
    height: 18px;
    width: 18px;
    left: 3px;
    bottom: 3px;
    background-color: white;
    transition: .4s;
    border-radius: 50%;
}

input:checked + .slider {
    background-color: #1976d2;
}

input:checked + .slider:before {
    transform: translateX(26px);
}

@media (max-width: 768px) {
    .profile-header {
        flex-direction: column;
        text-align: center;
    }
    
    .form-grid {
        grid-template-columns: 1fr;
    }

    .upload-input {
        flex: 1 1 100%;
    }
}

/* Compact monochrome layout */
.account-card {
    padding: 14px 16px !important;
    border: 1px solid var(--mono-border) !important;
    border-radius: 10px !important;
    background: var(--mono-surface) !important;
    box-shadow: none !important;
    margin-bottom: 12px !important;
}
.profile-header { gap: 16px !important; }
</style>


<div class="account-container">
    <?php if ($message): ?>
    <div class="alert alert-<?php echo $message_type; ?>">
        <span class="mi <?php echo 'mi-' . ($message_type == 'success' ? 'check_circle' : 'error'); ?>"></span>
        <span><?php echo htmlspecialchars($message); ?></span>
    </div>
    <?php endif; ?>

    <!-- Profile Header -->
    <div class="profile-header">
        <?php if (!empty($user['profile_image']) && file_exists($user['profile_image'])): ?>
            <img src="<?php echo htmlspecialchars($user['profile_image']); ?>" alt="Profile" class="profile-avatar-large">
        <?php else: ?>
            <div class="profile-avatar-large">
                <?php echo strtoupper(substr($user['full_name'], 0, 1)); ?>
            </div>
        <?php endif; ?>
        
        <div class="profile-info">
            <h2><?php echo htmlspecialchars($user['full_name']); ?></h2>
            <p style="font-size: 16px; margin-bottom: 8px;">@<?php echo htmlspecialchars($user['username']); ?></p>
            <p><?php echo htmlspecialchars($user['email']); ?></p>
            <p style="margin-top: 8px;">
                <span style="background: rgba(255,255,255,0.2); padding: 4px 12px; border-radius: 12px; font-size: 12px;">
                    <?php echo ucfirst(str_replace('_', ' ', $user['role'])); ?>
                </span>
            </p>
        </div>
    </div>

    <div class="account-tabs">
        <button class="tab-button <?php echo $activeTab == 'profile' ? 'active' : ''; ?>" onclick="switchTab('profile')">
            <span class="mi mi-person"></span>
            <span>Profile</span>
        </button>
        <button class="tab-button <?php echo $activeTab == 'security' ? 'active' : ''; ?>" onclick="switchTab('security')">
            <span class="mi mi-security"></span>
            <span>Security</span>
        </button>
        <button class="tab-button <?php echo $activeTab == '2fa' ? 'active' : ''; ?>" onclick="switchTab('2fa')">
            <span class="mi mi-verified_user"></span>
            <span>Two-Factor Auth</span>
        </button>
    </div>


    <!-- Profile Tab -->
    <div id="profile-tab" class="tab-content <?php echo $activeTab == 'profile' ? 'active' : ''; ?>">
        
        <!-- Profile Image Upload -->
        <div class="account-card">
            <h3 style="margin: 0 0 20px 0; display: flex; align-items: center; gap: 8px;">
                <span class="mi mi-photo_camera" style="color: #1976d2;"></span>
                Profile Image
            </h3>
            
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="tab" value="upload_avatar">
                
                <div class="upload-area">
                    <span class="mi mi-cloud_upload upload-icon"></span>
                    <div class="upload-text">
                        <p class="upload-title">Upload Profile Image</p>
                        <p class="upload-hint">Square image, 200&times;200px minimum</p>
                    </div>
                    <input type="file" name="profile_image" accept="image/*" class="form-control upload-input" required>
                </div>
                
                <button type="submit" class="btn-primary" style="margin-top: 16px;">
                    <span class="mi mi-upload"></span>
                    Upload Image
                </button>
            </form>
        </div>
        
        <!-- Profile Information -->
        <div class="account-card">
            <h3 style="margin: 0 0 20px 0; display: flex; align-items: center; gap: 8px;">
                <span class="mi mi-edit" style="color: #1976d2;"></span>
                Profile Information
            </h3>
            
            <form method="POST">
                <input type="hidden" name="tab" value="profile_info">
                
                <div class="form-group">
                    <label>Full Name *</label>
                    <input type="text" name="full_name" class="form-control" value="<?php echo htmlspecialchars($user['full_name']); ?>" required>
                </div>
                
                <div class="form-grid">
                    <div class="form-group">
                        <label>Username *</label>
                        <input type="text" name="username" class="form-control" value="<?php echo htmlspecialchars($user['username']); ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label>Phone Number</label>
                        <input type="tel" name="phone" class="form-control" value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>" placeholder="+254712345678">
                    </div>
                </div>
                
                <div class="form-group">
                    <label>Email (Read Only)</label>
                    <input type="email" class="form-control" value="<?php echo htmlspecialchars($user['email']); ?>" disabled>
                    <small style="color: #5f6368; font-size: 12px;">To change email, go to Security tab</small>
                </div>
                
                <div class="form-group">
                    <label>Role (Read Only)</label>
                    <input type="text" class="form-control" value="<?php echo ucfirst(str_replace('_', ' ', $user['role'])); ?>" disabled>
                </div>
                
                <button type="submit" class="btn-primary">
                    <span class="mi mi-save"></span>
                    Save Changes
                </button>
            </form>
        </div>
    </div>


    <!-- Security Tab -->
    <div id="security-tab" class="tab-content <?php echo $activeTab == 'security' ? 'active' : ''; ?>">
        
        <!-- Change Email -->
        <div class="account-card">
            <h3 style="margin: 0 0 20px 0; display: flex; align-items: center; gap: 8px;">
                <span class="mi mi-email" style="color: #1976d2;"></span>
                Change Email Address
            </h3>
            
            <div class="info-box">
                <p style="margin: 0; font-size: 14px; color: #1565c0;">
                    <strong>Current Email:</strong> <?php echo htmlspecialchars($user['email']); ?>
                </p>
            </div>
            
            <form method="POST">
                <input type="hidden" name="tab" value="change_email">
                
                <div class="form-group">
                    <label>New Email Address *</label>
                    <input type="email" name="new_email" class="form-control" required>
                </div>
                
                <div class="form-group">
                    <label>Current Password (for verification) *</label>
                    <input type="password" name="current_password" class="form-control" required>
                </div>
                
                <button type="submit" class="btn-primary">
                    <span class="mi mi-save"></span>
                    Update Email
                </button>
            </form>
        </div>
        
        <!-- Change Password -->
        <div class="account-card">
            <h3 style="margin: 0 0 20px 0; display: flex; align-items: center; gap: 8px;">
                <span class="mi mi-lock" style="color: #1976d2;"></span>
                Change Password
            </h3>
            
            <form method="POST">
                <input type="hidden" name="tab" value="change_password">
                
                <div class="form-group">
                    <label>Current Password *</label>
                    <input type="password" name="current_password" class="form-control" required>
                </div>
                
                <div class="form-grid">
                    <div class="form-group">
                        <label>New Password *</label>
                        <input type="password" name="new_password" class="form-control" minlength="6" required>
                        <small style="color: #5f6368; font-size: 12px;">Minimum 6 characters</small>
                    </div>
                    
                    <div class="form-group">
                        <label>Confirm New Password *</label>
                        <input type="password" name="confirm_password" class="form-control" minlength="6" required>
                    </div>
                </div>
                
                <button type="submit" class="btn-primary">
                    <span class="mi mi-save"></span>
                    Change Password
                </button>
            </form>
        </div>
    </div>


    <!-- Two-Factor Authentication Tab -->
    <div id="2fa-tab" class="tab-content <?php echo $activeTab == '2fa' ? 'active' : ''; ?>">
        
        <div class="account-card">
            <h3 style="margin: 0 0 20px 0; display: flex; align-items: center; gap: 8px;">
                <span class="mi mi-verified_user" style="color: #1976d2;"></span>
                Two-Factor Authentication (2FA)
            </h3>
            
            <div class="info-box">
                <p style="margin: 0 0 8px 0; font-size: 14px; color: #1565c0; font-weight: 500;">
                    <span class="mi mi-info" style="vertical-align: middle; margin-right: 8px;"></span>
                    What is Two-Factor Authentication?
                </p>
                <p style="margin: 0; font-size: 13px; color: #424242; line-height: 1.6;">
                    Two-Factor Authentication adds an extra layer of security to your account. When enabled, you'll need to provide a verification code in addition to your password when logging in.
                </p>
            </div>
            
            <div style="background: white; padding: 24px; border: 1px solid #e0e0e0; border-radius: 8px; margin: 20px 0;">
                <div style="display: flex; justify-content: space-between; align-items: center;">
                    <div>
                        <h4 style="margin: 0 0 8px 0; font-size: 16px;">Two-Factor Authentication Status</h4>
                        <p style="margin: 0; font-size: 14px; color: #5f6368;">
                            <?php if (!empty($user['two_factor_enabled'])): ?>
                                <span style="color: #1976d2; font-weight: 500;">✓ Enabled</span> - Your account is protected with 2FA
                            <?php else: ?>
                                <span style="color: #d32f2f; font-weight: 500;">✗ Disabled</span> - Enable 2FA to secure your account
                            <?php endif; ?>
                        </p>
                    </div>
                    
                    <form method="POST" style="margin: 0;">
                        <input type="hidden" name="tab" value="toggle_2fa">
                        <label class="switch">
                            <input type="checkbox" name="enable_2fa" <?php echo !empty($user['two_factor_enabled']) ? 'checked' : ''; ?> onchange="this.form.submit()">
                            <span class="slider"></span>
                        </label>
                    </form>
                </div>
            </div>
            
            <?php if (!empty($user['two_factor_enabled'])): ?>
            <div class="warning-box">
                <p style="margin: 0; font-size: 13px; color: #e65100;">
                    <strong>Important:</strong> When 2FA is enabled, you'll receive a verification code via email each time you log in. Make sure your email address is correct and accessible.
                </p>
            </div>
            <?php else: ?>
            <div style="background: #f8f9fa; padding: 20px; border-radius: 8px; margin-top: 20px;">
                <h4 style="margin: 0 0 12px 0; font-size: 15px;">Benefits of enabling 2FA:</h4>
                <ul style="margin: 0; padding-left: 20px; line-height: 1.8; color: #5f6368;">
                    <li>Protects your account from unauthorized access</li>
                    <li>Adds an extra security layer beyond passwords</li>
                    <li>Prevents account takeover even if password is compromised</li>
                    <li>Meets security compliance requirements</li>
                </ul>
            </div>
            <?php endif; ?>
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

<?php 
// Use appropriate footer based on user role
if ($_SESSION['role'] == 'teacher') {
    include 'includes/teacher_bottom_nav.php';
}
include 'includes/footer.php'; 
?>
