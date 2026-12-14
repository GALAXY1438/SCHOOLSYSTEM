<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$parent_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($parent_id <= 0) { header('Location: parents.php'); exit; }

$message      = '';
$message_type = '';

// ── Load parent ──────────────────────────────────────────────────────────────
try {
    $stmt = $db->prepare("
        SELECT p.*, u.full_name, u.email, u.username, u.status AS user_status
        FROM parents p
        JOIN users u ON p.user_id = u.id
        WHERE p.id = ?
    ");
    $stmt->execute([$parent_id]);
    $parent = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$parent) { header('Location: parents.php'); exit; }
} catch (Exception $e) {
    header('Location: parents.php'); exit;
}

// ── Handle save ──────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_parent') {

    $full_name      = sanitize($_POST['full_name']      ?? '');
    $email          = sanitize($_POST['email']          ?? '');
    $phone          = sanitize($_POST['phone']          ?? '');
    $national_id    = sanitize($_POST['national_id']    ?? '');
    $occupation     = sanitize($_POST['occupation']     ?? '');
    $address        = sanitize($_POST['address']        ?? '');
    $emergency      = sanitize($_POST['emergency_contact'] ?? '');
    $new_password   = trim($_POST['new_password']       ?? '');

    if (empty($full_name) || empty($email)) {
        $message      = "Full name and email are required.";
        $message_type = 'error';
    } else {
        try {
            $db->beginTransaction();

            // Check email uniqueness (exclude current user)
            $stmt = $db->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
            $stmt->execute([$email, $parent['user_id']]);
            if ($stmt->fetch()) {
                throw new Exception("That email address is already used by another account.");
            }

            // Update users table
            if (!empty($new_password)) {
                $hashed = password_hash($new_password, PASSWORD_DEFAULT);
                $db->prepare("UPDATE users SET full_name=?, email=?, password=? WHERE id=?")
                   ->execute([$full_name, $email, $hashed, $parent['user_id']]);
            } else {
                $db->prepare("UPDATE users SET full_name=?, email=? WHERE id=?")
                   ->execute([$full_name, $email, $parent['user_id']]);
            }

            // Update parents table
            $db->prepare("
                UPDATE parents SET phone=?, national_id=?, occupation=?, address=?, emergency_contact=?
                WHERE id=?
            ")->execute([$phone, $national_id, $occupation, $address, $emergency, $parent_id]);

            $db->commit();

            // Refresh parent data
            $stmt = $db->prepare("
                SELECT p.*, u.full_name, u.email, u.username, u.status AS user_status
                FROM parents p JOIN users u ON p.user_id = u.id WHERE p.id = ?
            ");
            $stmt->execute([$parent_id]);
            $parent = $stmt->fetch(PDO::FETCH_ASSOC);

            $message      = "Parent details updated successfully.";
            $message_type = 'success';

        } catch (Exception $e) {
            if ($db->inTransaction()) $db->rollBack();
            $message      = "Error: " . $e->getMessage();
            $message_type = 'error';
        }
    }
}

// ── Get children ─────────────────────────────────────────────────────────────
$children = $db->prepare("
    SELECT s.id, s.first_name, s.last_name, s.admission_number, c.class_name, sp.relationship
    FROM student_parents sp
    JOIN students s ON sp.student_id = s.id
    LEFT JOIN classes c ON s.class_id = c.id
    WHERE sp.parent_id = ?
    ORDER BY s.first_name
");
$children->execute([$parent_id]);
$children = $children->fetchAll(PDO::FETCH_ASSOC);

$page_title = "Edit Parent — " . htmlspecialchars($parent['full_name']);
include 'includes/header.php';
?>

<style>
.ep-wrap  { max-width: 820px; margin: 0 auto; padding: 24px; }
.ep-card  {
    background: white; border-radius: 8px;
    box-shadow: 0 2px 6px rgba(0,0,0,.1); margin-bottom: 24px; overflow: hidden;
}
.ep-head  {
    padding: 18px 24px; border-bottom: 1px solid #e0e0e0;
    display: flex; align-items: center; gap: 10px;
    font-size: 17px; font-weight: 500; color: #202124;
}
.ep-body  { padding: 24px; }
.fg       { margin-bottom: 18px; }
.fg label {
    display: block; font-size: 12px; font-weight: 600;
    color: #5f6368; text-transform: uppercase; letter-spacing: .5px; margin-bottom: 6px;
}
.fc {
    width: 100%; padding: 11px 14px; border: 1px solid #dadce0;
    border-radius: 4px; font-size: 14px; font-family: 'Segoe UI', 'Segoe UI Variable', system-ui, -apple-system, BlinkMacSystemFont, 'Inter', Roboto, 'Helvetica Neue', Arial, sans-serif;
    background: #fafafa; box-sizing: border-box; transition: border-color .2s;
}
.fc:focus { outline: none; border-color: #1976d2; background: white; box-shadow: 0 0 0 3px rgba(25,118,210,.1); }
.grid2 { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
@media (max-width: 600px) { .grid2 { grid-template-columns: 1fr; } }
.btn { padding: 11px 22px; border: none; border-radius: 4px; font-size: 14px; font-weight: 500;
       font-family: 'Segoe UI', 'Segoe UI Variable', system-ui, -apple-system, BlinkMacSystemFont, 'Inter', Roboto, 'Helvetica Neue', Arial, sans-serif; cursor: pointer;
       display: inline-flex; align-items: center; gap: 7px; transition: all .2s; text-decoration: none; }
.btn-blue  { background: #1976d2; color: white; }
.btn-blue:hover  { background: #1565c0; box-shadow: 0 2px 8px rgba(0,0,0,.2); }
.btn-grey  { background: #f5f5f5; color: #5f6368; border: 1px solid #dadce0; }
.btn-grey:hover  { background: #e0e0e0; }
.alert { padding: 14px 18px; border-radius: 4px; margin-bottom: 20px; font-size: 14px;
         display: flex; align-items: flex-start; gap: 10px; line-height: 1.5; }
.alert.success { background: #e8f5e9; color: #1b5e20; border-left: 4px solid #4caf50; }
.alert.error   { background: #ffebee; color: #b71c1c; border-left: 4px solid #f44336; }
.child-row { display: flex; align-items: center; gap: 12px; padding: 12px 0; border-bottom: 1px solid #f0f0f0; }
.child-row:last-child { border-bottom: none; }
.child-avatar { width: 38px; height: 38px; border-radius: 50%; background: #e3f2fd; color: #1976d2;
                display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 15px; flex-shrink: 0; }
</style>

<div class="ep-wrap">

    <!-- Breadcrumb -->
    <nav style="margin-bottom:18px;font-size:13px;color:#5f6368;display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
        <a href="super_admin_dashboard.php" style="color:#1976d2;text-decoration:none;">Dashboard</a>
        <span class="material-icons" style="font-size:16px;">chevron_right</span>
        <a href="parents.php" style="color:#1976d2;text-decoration:none;">Parents</a>
        <span class="material-icons" style="font-size:16px;">chevron_right</span>
        <span style="color:#202124;font-weight:500;">Edit Parent</span>
    </nav>

    <!-- Page title -->
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;flex-wrap:wrap;gap:12px;">
        <div>
            <h1 style="margin:0;font-size:24px;font-weight:600;color:#202124;display:flex;align-items:center;gap:8px;">
                <span class="material-icons" style="color:#1976d2;">edit</span>
                Edit Parent
            </h1>
            <p style="margin:4px 0 0;font-size:13px;color:#5f6368;">
                Username: <code style="background:#f5f5f5;padding:2px 6px;border-radius:3px;"><?php echo htmlspecialchars($parent['username']); ?></code>
            </p>
        </div>
        <a href="parents.php" class="btn btn-grey">
            <span class="material-icons" style="font-size:18px;">arrow_back</span> Back to Parents
        </a>
    </div>

    <?php if ($message): ?>
    <div class="alert <?php echo $message_type; ?>">
        <span class="material-icons" style="font-size:20px;flex-shrink:0;"><?php echo $message_type === 'success' ? 'check_circle' : 'error'; ?></span>
        <span><?php echo $message; ?></span>
    </div>
    <?php endif; ?>

    <form method="POST">
        <input type="hidden" name="action" value="save_parent">

        <!-- Personal Details -->
        <div class="ep-card">
            <div class="ep-head">
                <span class="material-icons" style="color:#1976d2;">person</span>
                Personal Details
            </div>
            <div class="ep-body">
                <div class="grid2">
                    <div class="fg">
                        <label>Full Name *</label>
                        <input type="text" name="full_name" class="fc" required
                               value="<?php echo htmlspecialchars($parent['full_name']); ?>">
                    </div>
                    <div class="fg">
                        <label>Email Address *</label>
                        <input type="email" name="email" class="fc" required
                               value="<?php echo htmlspecialchars($parent['email']); ?>">
                    </div>
                </div>
                <div class="grid2">
                    <div class="fg">
                        <label>Phone Number</label>
                        <input type="tel" name="phone" class="fc"
                               value="<?php echo htmlspecialchars($parent['phone'] ?? ''); ?>"
                               placeholder="e.g. 0712345678">
                    </div>
                    <div class="fg">
                        <label>National ID</label>
                        <input type="text" name="national_id" class="fc"
                               value="<?php echo htmlspecialchars($parent['national_id'] ?? ''); ?>">
                    </div>
                </div>
                <div class="grid2">
                    <div class="fg">
                        <label>Occupation</label>
                        <input type="text" name="occupation" class="fc"
                               value="<?php echo htmlspecialchars($parent['occupation'] ?? ''); ?>">
                    </div>
                    <div class="fg">
                        <label>Emergency Contact</label>
                        <input type="tel" name="emergency_contact" class="fc"
                               value="<?php echo htmlspecialchars($parent['emergency_contact'] ?? ''); ?>"
                               placeholder="Alternative phone number">
                    </div>
                </div>
                <div class="fg">
                    <label>Address</label>
                    <textarea name="address" class="fc" rows="2"
                              placeholder="Home address"><?php echo htmlspecialchars($parent['address'] ?? ''); ?></textarea>
                </div>
            </div>
        </div>

        <!-- Reset Password -->
        <div class="ep-card">
            <div class="ep-head">
                <span class="material-icons" style="color:#f57c00;">lock_reset</span>
                Reset Portal Password
            </div>
            <div class="ep-body">
                <div style="background:#fff3e0;border-left:4px solid #f57c00;padding:12px 16px;border-radius:4px;font-size:13px;color:#bf360c;margin-bottom:18px;">
                    <span class="material-icons" style="font-size:16px;vertical-align:middle;">info</span>
                    Leave blank to keep the current password unchanged.
                    The parent's login username is <strong><?php echo htmlspecialchars($parent['username']); ?></strong>.
                </div>
                <div class="grid2">
                    <div class="fg">
                        <label>New Password</label>
                        <input type="password" name="new_password" class="fc"
                               placeholder="Leave blank to keep current password"
                               autocomplete="new-password">
                    </div>
                    <div class="fg" style="display:flex;align-items:flex-end;">
                        <button type="button" onclick="setPhoneAsPassword()"
                                style="background:#e3f2fd;border:1px solid #90caf9;color:#1565c0;border-radius:4px;padding:11px 14px;cursor:pointer;font-size:13px;font-family: 'Segoe UI', 'Segoe UI Variable', system-ui, -apple-system, BlinkMacSystemFont, 'Inter', Roboto, 'Helvetica Neue', Arial, sans-serif;display:flex;align-items:center;gap:6px;width:100%;justify-content:center;">
                            <span class="material-icons" style="font-size:17px;">phone</span>
                            Use phone number as password
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Actions -->
        <div style="display:flex;gap:12px;justify-content:flex-end;flex-wrap:wrap;">
            <a href="parents.php" class="btn btn-grey">
                <span class="material-icons">cancel</span> Cancel
            </a>
            <button type="submit" class="btn btn-blue">
                <span class="material-icons">save</span> Save Changes
            </button>
        </div>
    </form>

    <!-- Linked Children -->
    <?php if (!empty($children)): ?>
    <div class="ep-card" style="margin-top:24px;">
        <div class="ep-head">
            <span class="material-icons" style="color:#2e7d32;">groups</span>
            Linked Children (<?php echo count($children); ?>)
        </div>
        <div class="ep-body" style="padding:8px 24px;">
            <?php foreach ($children as $child): ?>
            <div class="child-row">
                <div class="child-avatar"><?php echo strtoupper(substr($child['first_name'], 0, 1)); ?></div>
                <div style="flex:1;">
                    <div style="font-size:14px;font-weight:500;color:#202124;">
                        <?php echo htmlspecialchars($child['first_name'] . ' ' . $child['last_name']); ?>
                    </div>
                    <div style="font-size:12px;color:#5f6368;">
                        <?php echo htmlspecialchars($child['admission_number'] ?? ''); ?>
                        &nbsp;·&nbsp;
                        <?php echo htmlspecialchars($child['class_name'] ?? 'No class'); ?>
                        &nbsp;·&nbsp;
                        <?php echo htmlspecialchars($child['relationship']); ?>
                    </div>
                </div>
                <a href="student_details.php?id=<?php echo $child['id']; ?>"
                   style="color:#1976d2;font-size:13px;text-decoration:none;display:flex;align-items:center;gap:4px;">
                    <span class="material-icons" style="font-size:16px;">open_in_new</span> View
                </a>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

</div>

<script>
function setPhoneAsPassword() {
    const phone = document.querySelector('input[name="phone"]').value.trim();
    if (!phone) {
        alert('Enter a phone number first, then click this button.');
        return;
    }
    document.querySelector('input[name="new_password"]').value = phone;
}
</script>

<?php include 'includes/footer.php'; ?>
