<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

// Check if user is logged in
requireLogin();

$db = (new Database())->connect();

// Get user's roles and permissions
$stmt = $db->prepare("
    SELECT r.role_name, r.description
    FROM user_roles ur
    JOIN roles r ON ur.role_id = r.id
    WHERE ur.user_id = ?
");
$stmt->execute([$_SESSION['user_id']]);
$user_roles = $stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = "Dashboard";
include 'includes/header.php';
?>

<style>
.dashboard-container {
    padding: 24px;
}

.welcome-card {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    padding: 32px;
    border-radius: 12px;
    color: white;
    margin-bottom: 24px;
    box-shadow: 0 4px 12px rgba(102, 126, 234, 0.3);
}

.welcome-card h2 {
    margin: 0 0 8px 0;
    font-size: 28px;
    font-weight: 600;
}

.welcome-card p {
    margin: 0;
    opacity: 0.9;
    font-size: 16px;
}

.roles-card {
    background: white;
    padding: 24px;
    border-radius: 12px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
    margin-bottom: 24px;
}

.roles-card h3 {
    margin: 0 0 16px 0;
    font-size: 20px;
    font-weight: 600;
    color: #202124;
    display: flex;
    align-items: center;
    gap: 8px;
}

.role-badge {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 12px 16px;
    background: #e3f2fd;
    color: #1976d2;
    border-radius: 8px;
    margin: 8px 8px 8px 0;
    font-weight: 500;
}

.quick-links {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 20px;
    margin-top: 24px;
}

.quick-link-card {
    background: white;
    padding: 24px;
    border-radius: 12px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
    text-decoration: none;
    color: #202124;
    transition: all 0.3s;
    display: flex;
    align-items: center;
    gap: 16px;
}

.quick-link-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 4px 16px rgba(0,0,0,0.15);
}

.quick-link-icon {
    width: 56px;
    height: 56px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 28px;
}

.quick-link-content h4 {
    margin: 0 0 4px 0;
    font-size: 16px;
    font-weight: 600;
}

.quick-link-content p {
    margin: 0;
    font-size: 13px;
    color: #5f6368;
}
</style>

<div class="dashboard-container">
    <div class="welcome-card">
        <h2>Welcome, <?php echo htmlspecialchars($_SESSION['full_name']); ?>!</h2>
        <p>You're logged in with custom role permissions</p>
    </div>
    
    <div class="roles-card">
        <h3>
            <span class="material-icons">admin_panel_settings</span>
            Your Roles
        </h3>
        <?php if (empty($user_roles)): ?>
            <p style="color: #5f6368;">No roles assigned yet. Please contact your administrator.</p>
        <?php else: ?>
            <?php foreach ($user_roles as $role): ?>
                <div class="role-badge">
                    <span class="material-icons">verified_user</span>
                    <div>
                        <div style="font-weight: 600;"><?php echo htmlspecialchars($role['role_name']); ?></div>
                        <div style="font-size: 12px; opacity: 0.8;"><?php echo htmlspecialchars($role['description']); ?></div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
    
    <div class="quick-links">
        <a href="finance.php" class="quick-link-card">
            <div class="quick-link-icon" style="background: #e3f2fd; color: #1976d2;">
                <span class="material-icons">account_balance</span>
            </div>
            <div class="quick-link-content">
                <h4>Finance Management</h4>
                <p>Manage school finances</p>
            </div>
        </a>
        
        <a href="my_account.php" class="quick-link-card">
            <div class="quick-link-icon" style="background: #f3e5f5; color: #7b1fa2;">
                <span class="material-icons">account_circle</span>
            </div>
            <div class="quick-link-content">
                <h4>My Account</h4>
                <p>Update your profile</p>
            </div>
        </a>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
