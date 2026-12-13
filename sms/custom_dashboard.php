<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();

$db = (new Database())->connect();

$stmt = $db->prepare("
    SELECT r.id, r.role_name, r.description,
           (SELECT COUNT(*) FROM role_permissions rp WHERE rp.role_id = r.id) AS permission_count
    FROM user_roles ur
    JOIN roles r ON ur.role_id = r.id
    WHERE ur.user_id = ?
    ORDER BY r.role_name
");
$stmt->execute([$_SESSION['user_id']]);
$user_roles = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stmt = $db->prepare("
    SELECT DISTINCT p.id, p.permission_name, p.permission_key, p.module
    FROM user_roles ur
    JOIN role_permissions rp ON ur.role_id = rp.role_id
    JOIN permissions p ON rp.permission_id = p.id
    WHERE ur.user_id = ?
    ORDER BY p.module, p.permission_name
");
$stmt->execute([$_SESSION['user_id']]);
$user_permissions = $stmt->fetchAll(PDO::FETCH_ASSOC);
$permission_keys = array_column($user_permissions, 'permission_key');

$quick_links = [];
if (in_array('finance.view', $permission_keys, true)) {
    $quick_links[] = ['finance.php', 'account_balance', 'Finance', 'Fees, payments and balances'];
    $quick_links[] = ['reports/payment_history.php', 'receipt_long', 'Payment History', 'Recorded fee payments'];
}
if (in_array('exams.view', $permission_keys, true)) {
    $quick_links[] = ['new_exams.php', 'quiz', 'Exams', 'Create and manage exams'];
}

$page_title = "Dashboard";
include 'includes/header.php';
?>

<style>
.cd-wrap { padding: 20px 22px; display: flex; flex-direction: column; gap: 16px; }
.cd-head { display: flex; align-items: flex-end; justify-content: space-between; gap: 16px; flex-wrap: wrap; }
.cd-head h2 { margin: 0; font-size: 20px; font-weight: 600; color: var(--mono-text); }
.cd-head p { margin: 3px 0 0; font-size: 12.5px; color: var(--mono-muted); }
.cd-stats { display: flex; gap: 8px; flex-wrap: wrap; }
.cd-stat { background: var(--mono-surface); border: 1px solid var(--mono-border); border-radius: 8px; padding: 6px 10px; display: flex; flex-direction: column; min-width: 84px; }
.cd-stat b { font-size: 15px; font-weight: 600; color: var(--mono-text); line-height: 1.2; }
.cd-stat span { font-size: 9.5px; text-transform: uppercase; letter-spacing: .06em; color: var(--mono-muted); }
.cd-card { background: var(--mono-surface); border: 1px solid var(--mono-border); border-radius: 10px; overflow: hidden; }
.cd-card-header { padding: 12px 14px; border-bottom: 1px solid var(--mono-border); display: flex; align-items: center; justify-content: space-between; gap: 10px; }
.cd-card-header h3 { margin: 0; font-size: 14px; font-weight: 600; color: var(--mono-text); }
.cd-body { padding: 14px; }
.cd-roles { display: flex; flex-direction: column; gap: 8px; }
.cd-role { display: flex; align-items: center; gap: 10px; border: 1px solid var(--mono-border); border-radius: 8px; padding: 9px 12px; }
.cd-role-icon { width: 28px; height: 28px; border-radius: 7px; background: var(--mono-surface-2); display: flex; align-items: center; justify-content: center; flex: 0 0 auto; }
.cd-role-icon .material-icons { font-size: 16px; color: var(--mono-text); }
.cd-role-name { font-size: 13px; font-weight: 600; color: var(--mono-text); }
.cd-role-desc { font-size: 11.5px; color: var(--mono-muted); }
.cd-role-count { margin-left: auto; font-size: 10px; text-transform: uppercase; letter-spacing: .05em; color: var(--mono-text-2); border: 1px solid var(--mono-border); border-radius: 999px; padding: 3px 9px; white-space: nowrap; }
.cd-links { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 10px; }
.cd-link { display: flex; align-items: center; gap: 10px; border: 1px solid var(--mono-border); border-radius: 8px; padding: 12px; text-decoration: none; color: var(--mono-text); transition: background .15s ease, border-color .15s ease; }
.cd-link:hover { background: var(--mono-hover); border-color: var(--mono-border-strong); }
.cd-link-icon { width: 32px; height: 32px; border-radius: 8px; background: var(--mono-surface-2); display: flex; align-items: center; justify-content: center; flex: 0 0 auto; }
.cd-link-icon .material-icons { font-size: 17px; }
.cd-link b { display: block; font-size: 13px; font-weight: 600; }
.cd-link span.cd-link-sub { display: block; font-size: 11.5px; color: var(--mono-muted); }
.cd-perms { display: flex; flex-wrap: wrap; gap: 6px; }
.cd-perm { font-size: 10px; text-transform: uppercase; letter-spacing: .04em; border: 1px solid var(--mono-border); border-radius: 999px; padding: 3px 9px; color: var(--mono-text-2); }
.cd-empty { text-align: center; padding: 22px; font-size: 12.5px; color: var(--mono-muted); }
@media (max-width: 640px) {
    .cd-links { grid-template-columns: 1fr; }
}
</style>

<div class="cd-wrap">
    <div class="cd-head">
        <div>
            <h2>Welcome, <?php echo htmlspecialchars($_SESSION['full_name'] ?? 'User'); ?></h2>
            <p>You are signed in with a custom role.</p>
        </div>
        <div class="cd-stats">
            <div class="cd-stat"><b><?php echo count($user_roles); ?></b><span>Roles</span></div>
            <div class="cd-stat"><b><?php echo count($user_permissions); ?></b><span>Permissions</span></div>
            <div class="cd-stat"><b><?php echo count($quick_links); ?></b><span>Modules</span></div>
        </div>
    </div>

    <div class="cd-card">
        <div class="cd-card-header"><h3>Your roles</h3></div>
        <div class="cd-body">
            <?php if (empty($user_roles)): ?>
                <div class="cd-empty">No roles assigned yet. Please contact your administrator.</div>
            <?php else: ?>
                <div class="cd-roles">
                    <?php foreach ($user_roles as $role): ?>
                        <div class="cd-role">
                            <div class="cd-role-icon"><span class="material-icons">verified_user</span></div>
                            <div>
                                <div class="cd-role-name"><?php echo htmlspecialchars($role['role_name']); ?></div>
                                <div class="cd-role-desc"><?php echo htmlspecialchars($role['description'] ?: 'No description'); ?></div>
                            </div>
                            <span class="cd-role-count"><?php echo (int)$role['permission_count']; ?> perms</span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="cd-card">
        <div class="cd-card-header"><h3>Quick access</h3></div>
        <div class="cd-body">
            <?php if (empty($quick_links)): ?>
                <div class="cd-empty">No modules available for your role yet. Ask an administrator to grant access.</div>
            <?php else: ?>
                <div class="cd-links">
                    <?php foreach ($quick_links as $link): ?>
                        <a href="<?php echo $link[0]; ?>" class="cd-link">
                            <div class="cd-link-icon"><span class="material-icons"><?php echo $link[1]; ?></span></div>
                            <div>
                                <b><?php echo $link[2]; ?></b>
                                <span class="cd-link-sub"><?php echo $link[3]; ?></span>
                            </div>
                        </a>
                    <?php endforeach; ?>
                    <a href="my_account.php" class="cd-link">
                        <div class="cd-link-icon"><span class="material-icons">account_circle</span></div>
                        <div>
                            <b>My Account</b>
                            <span class="cd-link-sub">Profile and password</span>
                        </div>
                    </a>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!empty($user_permissions)): ?>
    <div class="cd-card">
        <div class="cd-card-header"><h3>Granted permissions</h3></div>
        <div class="cd-body">
            <div class="cd-perms">
                <?php foreach ($user_permissions as $perm): ?>
                    <span class="cd-perm"><?php echo htmlspecialchars($perm['permission_name']); ?></span>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>

<?php include 'includes/footer.php'; ?>
