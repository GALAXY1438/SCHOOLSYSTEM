<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();

$db = (new Database())->connect();

$message = '';
$message_type = '';

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'update_profile') {
        try {
            $full_name = sanitize($_POST['full_name']);
            $email = sanitize($_POST['email']);
            $phone = sanitize($_POST['phone']);
            
            $stmt = $db->prepare("UPDATE users SET full_name = ?, email = ?, phone = ? WHERE id = ?");
            $stmt->execute([$full_name, $email, $phone, $_SESSION['user_id']]);
            
            $_SESSION['full_name'] = $full_name;
            $message = "Profile updated successfully!";
            $message_type = 'success';
        } catch (Exception $e) {
            $message = "Error updating profile: " . $e->getMessage();
            $message_type = 'error';
        }
    } elseif ($_POST['action'] === 'change_password') {
        try {
            $current_password = $_POST['current_password'];
            $new_password = $_POST['new_password'];
            $confirm_password = $_POST['confirm_password'];
            
            // Verify current password
            $stmt = $db->prepare("SELECT password FROM users WHERE id = ?");
            $stmt->execute([$_SESSION['user_id']]);
            $user = $stmt->fetch();
            
            if (!password_verify($current_password, $user['password'])) {
                throw new Exception("Current password is incorrect");
            }
            
            if ($new_password !== $confirm_password) {
                throw new Exception("New passwords do not match");
            }
            
            if (strlen($new_password) < 6) {
                throw new Exception("Password must be at least 6 characters");
            }
            
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
            $stmt = $db->prepare("UPDATE users SET password = ? WHERE id = ?");
            $stmt->execute([$hashed_password, $_SESSION['user_id']]);
            
            $message = "Password changed successfully!";
            $message_type = 'success';
        } catch (Exception $e) {
            $message = "Error: " . $e->getMessage();
            $message_type = 'error';
        }
    }
}

// Get user information
$stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

// Get parent-specific information if user is a parent
$parent_info = null;
if ($_SESSION['role'] === 'parent') {
    $stmt = $db->prepare("SELECT * FROM parents WHERE user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $parent_info = $stmt->fetch(PDO::FETCH_ASSOC);
}

$page_title = "My Profile";
$page_subtitle = "Manage your account information";
include 'includes/parent_material_header.php';
?>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

html, body {
    max-width: 100vw;
    overflow-x: hidden;
}

body {
    font-family: 'Segoe UI', 'Segoe UI Variable', system-ui, -apple-system, BlinkMacSystemFont, 'Inter', Roboto, 'Helvetica Neue', Arial, sans-serif;
    background: #f5f5f5;
    padding-bottom: 70px;
}

.profile-container {
    padding: 24px;
    max-width: 800px;
    margin: 0 auto;
    width: 100%;
    overflow-x: hidden;
}

.back-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 8px 16px;
    background: white;
    border: none;
    border-radius: 4px;
    text-decoration: none;
    color: #5f6368;
    font-size: 14px;
    font-weight: 500;
    margin-bottom: 24px;
    box-shadow: 0 1px 2px rgba(0,0,0,0.1);
}

.profile-header {
    background: white;
    padding: 24px;
    border-radius: 8px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.12);
    margin-bottom: 24px;
    text-align: center;
}

.profile-avatar {
    width: 100px;
    height: 100px;
    border-radius: 50%;
    background: linear-gradient(135deg, #ff6f00 0%, #ff9800 100%);
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-size: 40px;
    font-weight: 500;
    margin: 0 auto 16px;
}

.profile-header h2 {
    font-size: 24px;
    font-weight: 500;
    margin-bottom: 4px;
}

.profile-header p {
    color: #5f6368;
    font-size: 14px;
}

.profile-card {
    background: white;
    border-radius: 8px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.12);
    margin-bottom: 24px;
    overflow: hidden;
}

.card-header {
    background: linear-gradient(135deg, #ff6f00 0%, #ff9800 100%);
    color: white;
    padding: 16px 24px;
    font-size: 16px;
    font-weight: 500;
}

.card-body {
    padding: 24px;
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
    font-family: 'Segoe UI', 'Segoe UI Variable', system-ui, -apple-system, BlinkMacSystemFont, 'Inter', Roboto, 'Helvetica Neue', Arial, sans-serif;
}

.form-control:focus {
    outline: none;
    border-color: #ff9800;
    box-shadow: 0 0 0 2px rgba(255, 152, 0, 0.1);
}

.btn {
    padding: 12px 24px;
    border: none;
    border-radius: 4px;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.2s;
}

.btn-primary {
    background: #ff9800;
    color: white;
}

.btn-primary:hover {
    background: #f57c00;
}

.alert {
    padding: 12px 16px;
    border-radius: 4px;
    margin-bottom: 20px;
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



@media (max-width: 768px) {
    html, body {
        max-width: 100vw;
        overflow-x: hidden;
        position: relative;
    }
    
    .profile-container {
        padding: 16px;
        width: 100%;
        max-width: 100vw;
    }
    
    .profile-card {
        width: 100%;
        max-width: 100%;
    }
    
    .form-control {
        width: 100%;
        max-width: 100%;
    }
}
</style>

<div class="profile-container">
    <a href="<?php echo $_SESSION['role']; ?>_dashboard.php" class="back-btn">
        <span class="mi mi-arrow_back"></span>
        Back to Dashboard
    </a>
    
    <?php if ($message): ?>
        <div class="alert alert-<?php echo $message_type; ?>">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>
    
    <div class="profile-header">
        <div class="profile-avatar">
            <?php echo strtoupper(substr($user['full_name'], 0, 2)); ?>
        </div>
        <h2><?php echo htmlspecialchars($user['full_name']); ?></h2>
        <p><?php echo ucfirst(htmlspecialchars($_SESSION['role'])); ?></p>
    </div>
    
    <div class="profile-card">
        <div class="card-header">Personal Information</div>
        <div class="card-body">
            <form method="POST">
                <input type="hidden" name="action" value="update_profile">
                
                <div class="form-group">
                    <label>Full Name</label>
                    <input type="text" name="full_name" class="form-control" value="<?php echo htmlspecialchars($user['full_name']); ?>" required>
                </div>
                
                <div class="form-group">
                    <label>Email</label>
                    <input type="email" name="email" class="form-control" value="<?php echo htmlspecialchars($user['email']); ?>" required>
                </div>
                
                <div class="form-group">
                    <label>Phone</label>
                    <input type="tel" name="phone" class="form-control" value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>">
                </div>
                
                <button type="submit" class="btn btn-primary">
                    <span class="mi mi-save" style="vertical-align: middle; font-size: 18px;"></span>
                    Update Profile
                </button>
            </form>
        </div>
    </div>
    
    <div class="profile-card">
        <div class="card-header">Change Password</div>
        <div class="card-body">
            <form method="POST">
                <input type="hidden" name="action" value="change_password">
                
                <div class="form-group">
                    <label>Current Password</label>
                    <input type="password" name="current_password" class="form-control" required>
                </div>
                
                <div class="form-group">
                    <label>New Password</label>
                    <input type="password" name="new_password" class="form-control" required minlength="6">
                </div>
                
                <div class="form-group">
                    <label>Confirm New Password</label>
                    <input type="password" name="confirm_password" class="form-control" required minlength="6">
                </div>
                
                <button type="submit" class="btn btn-primary">
                    <span class="mi mi-lock" style="vertical-align: middle; font-size: 18px;"></span>
                    Change Password
                </button>
            </form>
        </div>
    </div>
</div>

<!-- Mobile Bottom Navigation (Parent Only) -->
<?php if ($_SESSION['role'] === 'parent'): ?>
    <?php include 'includes/parent_bottom_nav.php'; ?>
<?php endif; ?>

<?php include 'includes/parent_bottom_nav.php'; ?>

</body>
</html>
