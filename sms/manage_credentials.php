<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$message = '';
$message_type = '';
$toast_message = '';
$toast_type = '';
$activeTab = $_GET['tab'] ?? 'teachers';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $action = $_POST['action'] ?? '';
    
    try {
        if ($action == 'update_teacher_credentials') {
            $user_id = (int)$_POST['user_id'];
            $new_username = sanitize($_POST['new_username']);
            $new_password = $_POST['new_password'];
            
            if (empty($new_username)) {
                throw new Exception("Username cannot be empty");
            }
            
            // Check if username already exists for another user
            $stmt = $db->prepare("SELECT COUNT(*) FROM users WHERE username = ? AND id != ?");
            $stmt->execute([$new_username, $user_id]);
            if ($stmt->fetchColumn() > 0) {
                throw new Exception("Username already exists");
            }
            
            // Update username
            $stmt = $db->prepare("UPDATE users SET username = ? WHERE id = ?");
            $stmt->execute([$new_username, $user_id]);
            
            // Update password if provided
            if (!empty($new_password)) {
                $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                $stmt = $db->prepare("UPDATE users SET password = ? WHERE id = ?");
                $stmt->execute([$hashed_password, $user_id]);
                $message = "Credentials updated successfully! New username: $new_username, New password: $new_password";
            } else {
                $message = "Username updated successfully! New username: $new_username";
            }
            
            $message_type = 'success';
            $activeTab = 'teachers';
        }
        
        if ($action == 'update_parent_credentials') {
            $user_id = (int)$_POST['user_id'];
            $new_username = sanitize($_POST['new_username']);
            $new_password = $_POST['new_password'];
            
            if (empty($new_username)) {
                throw new Exception("Username cannot be empty");
            }
            
            // Check if username already exists for another user
            $stmt = $db->prepare("SELECT COUNT(*) FROM users WHERE username = ? AND id != ?");
            $stmt->execute([$new_username, $user_id]);
            if ($stmt->fetchColumn() > 0) {
                throw new Exception("Username already exists");
            }
            
            // Update username
            $stmt = $db->prepare("UPDATE users SET username = ? WHERE id = ?");
            $stmt->execute([$new_username, $user_id]);
            
            // Update password if provided
            if (!empty($new_password)) {
                $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                $stmt = $db->prepare("UPDATE users SET password = ? WHERE id = ?");
                $stmt->execute([$hashed_password, $user_id]);
                $message = "Credentials updated successfully! New username: $new_username, New password: $new_password";
            } else {
                $message = "Username updated successfully! New username: $new_username";
            }
            
            $message_type = 'success';
            $activeTab = 'parents';
        }
        
        if ($action == 'reset_teacher_password') {
            $user_id = (int)$_POST['user_id'];
            $teacher_id = sanitize($_POST['teacher_id']);
            
            // Reset password to teacher_id
            $hashed_password = password_hash($teacher_id, PASSWORD_DEFAULT);
            $stmt = $db->prepare("UPDATE users SET password = ? WHERE id = ?");
            $stmt->execute([$hashed_password, $user_id]);
            
            $message = "Password reset successfully! New password: $teacher_id";
            $message_type = 'success';
            $activeTab = 'teachers';
        }
        
        if ($action == 'reset_parent_password') {
            $user_id = (int)$_POST['user_id'];
            $parent_phone = sanitize($_POST['parent_phone']);
            
            // Reset password to parent phone
            $hashed_password = password_hash($parent_phone, PASSWORD_DEFAULT);
            $stmt = $db->prepare("UPDATE users SET password = ? WHERE id = ?");
            $stmt->execute([$hashed_password, $user_id]);
            
            $message = "Password reset successfully! New password: $parent_phone";
            $message_type = 'success';
            $activeTab = 'parents';
        }
        
        if ($action == 'send_credentials_sms') {
            $user_id = (int)($_POST['user_id'] ?? 0);
            $type = (($_POST['recipient_type'] ?? '') === 'parent') ? 'parent' : 'teacher';

            if ($type === 'parent') {
                $stmt = $db->prepare("
                    SELECT u.username, u.full_name, p.phone
                    FROM users u
                    JOIN parents p ON p.user_id = u.id
                    WHERE u.id = ? AND u.role = 'parent'
                ");
                $stmt->execute([$user_id]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!$row) {
                    throw new Exception('Parent not found');
                }
                $username = (string)$row['username'];
                $password = (string)$row['phone'];
                $phone    = (string)$row['phone'];
            } else {
                $stmt = $db->prepare("
                    SELECT u.username, u.full_name, t.teacher_id, t.phone
                    FROM users u
                    JOIN teachers t ON t.user_id = u.id
                    WHERE u.id = ? AND u.role = 'teacher'
                ");
                $stmt->execute([$user_id]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!$row) {
                    throw new Exception('Teacher not found');
                }
                $username = (string)$row['username'];
                $password = (string)$row['teacher_id'];
                $phone    = (string)$row['phone'];
            }

            $phone = trim($phone);
            if ($phone === '') {
                throw new Exception('No phone number is on file for this user');
            }

            $settings    = getSchoolSettings();
            $school_name = trim((string)($settings['school_name'] ?? '')) ?: 'School';
            $full_name   = trim((string)($row['full_name'] ?? ''));

            $sms_message = "Hello $full_name, your $school_name login details are: Username: $username  Password: $password. Please keep them private.";

            require_once 'includes/sms_wrapper.php';
            $result = sendSingleSMSWithBalance($db, $_SESSION['user_id'] ?? null, $phone, $sms_message);

            if (empty($result['success'])) {
                throw new Exception($result['error'] ?? 'Failed to send SMS');
            }

            // Best-effort log — never blocks the send result.
            try {
                $stmt = $db->prepare("
                    INSERT INTO sms_logs
                        (recipient_type, recipients_count, recipient_id, phone_number, message, message_type, status, sent_at, sms_id)
                    VALUES (?, 1, ?, ?, ?, 'credentials', 'sent', NOW(), ?)
                ");
                $stmt->execute([$type, $user_id, $phone, $sms_message, $result['message_id'] ?? null]);
            } catch (Exception $e) {
                // ignore logging errors
            }

            $message = "Login credentials sent to $phone via SMS.";
            $message_type = 'success';
            $activeTab = $type === 'parent' ? 'parents' : 'teachers';
        }
        
    } catch (Exception $e) {
        $message = "Error: " . $e->getMessage();
        $message_type = 'error';
    }
}

// The SMS send result is shown as a floating toast instead of the inline alert.
if (($_POST['action'] ?? '') === 'send_credentials_sms' && $message !== '') {
    $toast_message = $message;
    $toast_type = ($message_type === 'error') ? 'error' : 'success';
    $message = '';
    $message_type = '';
}

// Get all teachers with their credentials
$stmt = $db->query("
    SELECT u.id as user_id, u.username, u.email, u.full_name, u.status, 
           t.teacher_id, t.phone
    FROM users u
    JOIN teachers t ON u.id = t.user_id
    WHERE u.role = 'teacher'
    ORDER BY t.teacher_id
");
$teachers = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get all parents with their credentials
$stmt = $db->query("
    SELECT u.id as user_id, u.username, u.email, u.full_name, u.status,
           p.phone, p.id as parent_id,
           GROUP_CONCAT(CONCAT(s.first_name, ' ', s.last_name, ' (', s.admission_number, ')') SEPARATOR ', ') as children
    FROM users u
    JOIN parents p ON u.id = p.user_id
    LEFT JOIN student_parents sp ON p.id = sp.parent_id
    LEFT JOIN students s ON sp.student_id = s.id
    WHERE u.role = 'parent'
    GROUP BY u.id, u.username, u.email, u.full_name, u.status, p.phone, p.id
    ORDER BY u.full_name
");
$parents = $stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = "Manage Login Credentials";
include 'includes/header.php';
?>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

.credentials-container {
    max-width: 100%;
    padding: 0;
}

.page-header {
    background: var(--mono-surface, #ffffff);
    color: var(--mono-text, #0f0f0f);
    padding: 20px 22px;
    margin: 0 0 24px;
    border: 1px solid var(--mono-border, #dedede);
    border-radius: 10px;
    box-shadow: none;
}

.page-header h1 {
    font-size: 20px;
    font-weight: 600;
    margin-bottom: 6px;
    display: flex;
    align-items: center;
    gap: 12px;
    color: var(--mono-text, #0f0f0f);
}

.page-header h1 .material-icons {
    font-size: 24px;
    color: var(--mono-text, #0f0f0f);
}

.page-header p {
    font-size: 13px;
    color: var(--mono-muted, #7c7c7c);
    font-weight: 400;
}

.info-card {
    background: var(--mono-surface, #ffffff);
    border-radius: 10px;
    padding: 20px 22px;
    margin-bottom: 24px;
    box-shadow: var(--mono-shadow);
    border: 1px solid var(--mono-border, #dedede);
    border-left: 4px solid var(--mono-border-strong, #111111);
}

.info-card-header {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 14px;
}

.info-card-header .material-icons {
    color: var(--mono-text-2, #4a4a4a);
    font-size: 20px;
}

.info-card-title {
    font-size: 15px;
    font-weight: 600;
    color: var(--mono-text, #0f0f0f);
}

.info-card-subtitle {
    font-size: 14px;
    font-weight: 600;
    color: var(--mono-text, #0f0f0f);
    margin-bottom: 8px;
    display: flex;
    align-items: center;
    gap: 8px;
}

.info-card-subtitle .material-icons {
    font-size: 18px;
    color: var(--mono-text-2, #4a4a4a);
}

.info-card-text {
    font-size: 13px;
    color: var(--mono-text-2, #4a4a4a);
    margin-bottom: 4px;
}

.modal-note {
    color: var(--mono-text-2, #4a4a4a);
    font-size: 14px;
    margin-bottom: 20px;
    line-height: 1.5;
}

.empty-state h3 {
    font-size: 16px;
    font-weight: 600;
    color: var(--mono-text, #0f0f0f);
    margin-bottom: 6px;
}

.empty-state p {
    font-size: 13px;
    color: var(--mono-muted, #7c7c7c);
}

.credentials-grid {
    display: block;
}

/* Tab content visibility (Teachers / Parents) */
.tab-content { display: none; }
.tab-content.active { display: block; }

/* Teachers / Parents — 2-tab bar */
.sidebar-nav {
    display: flex;
    gap: 4px;
    margin-bottom: 18px;
    border-bottom: 1px solid var(--mono-border, #dedede);
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
}

.nav-item {
    display: inline-flex;
    align-items: center;
    gap: 9px;
    padding: 12px 16px;
    margin-bottom: -1px;
    border: 0;
    border-bottom: 2px solid transparent;
    background: none;
    cursor: pointer;
    transition: color 0.15s ease, border-color 0.15s ease;
    font-family: inherit;
    font-weight: 500;
    font-size: 14px;
    color: var(--mono-muted, #7c7c7c);
    white-space: nowrap;
}

.nav-item:hover {
    color: var(--mono-text, #0f0f0f);
}

.nav-item.active {
    color: var(--mono-text, #0f0f0f);
    border-bottom-color: var(--mono-solid, #111111);
    font-weight: 600;
}

.nav-item .material-icons {
    font-size: 19px;
}

.nav-item .nav-text {
    font-size: 14px;
}

.nav-item .nav-count {
    background: var(--mono-surface-2, #f5f5f5);
    color: var(--mono-muted, #7c7c7c);
    padding: 1px 8px;
    border-radius: 12px;
    font-size: 11.5px;
    font-weight: 600;
}

.nav-item.active .nav-count {
    background: var(--mono-solid, #111111);
    color: var(--mono-on-solid, #ffffff);
}

.content-area {
    background: var(--mono-surface, #ffffff);
    border: 1px solid var(--mono-border, #dedede);
    border-radius: 10px;
    box-shadow: none;
    overflow: hidden;
}

.content-header {
    background: var(--mono-surface-2, #f5f5f5);
    padding: 18px 22px;
    border-bottom: 1px solid var(--mono-border, #dedede);
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
}

.content-title {
    font-size: 18px;
    font-weight: 600;
    color: var(--mono-text, #0f0f0f);
    display: flex;
    align-items: center;
    gap: 12px;
}

.search-box {
    position: relative;
    width: 300px;
}

.search-box input {
    width: 100%;
    padding: 10px 16px 10px 48px;
    border: 1px solid var(--mono-border, #dedede);
    border-radius: 8px;
    font-size: 14px;
    background: var(--mono-surface, #ffffff);
    color: var(--mono-text, #0f0f0f);
    transition: all 0.2s ease;
}

.search-box input:focus {
    outline: none;
    border-color: var(--mono-border-strong, #111111);
    box-shadow: 0 0 0 3px var(--mono-ring, rgba(0,0,0,0.08));
}

.search-box .material-icons {
    position: absolute;
    left: 16px;
    top: 50%;
    transform: translateY(-50%);
    color: var(--mono-muted, #7c7c7c);
    font-size: 20px;
}

.table-container {
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
}

.modern-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 14px;
}

.modern-table thead {
    position: sticky;
    top: 0;
    z-index: 10;
}

.modern-table th {
    background: var(--mono-surface-2, #f5f5f5);
    padding: 14px 20px;
    text-align: left;
    font-weight: 600;
    color: var(--mono-text-2, #4a4a4a);
    font-size: 12px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    border-bottom: 1px solid var(--mono-border, #dedede);
}

.modern-table td {
    padding: 14px 20px;
    border-bottom: 1px solid var(--mono-border, #dedede);
    color: var(--mono-text-2, #4a4a4a);
    vertical-align: middle;
}

.modern-table tbody tr {
    transition: background 0.15s ease;
}

.modern-table tbody tr:hover {
    background: var(--mono-hover, #f2f2f2);
}

.user-info {
    display: flex;
    align-items: center;
    gap: 12px;
}

.user-avatar {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    background: var(--mono-solid, #111111);
    display: flex;
    align-items: center;
    justify-content: center;
    color: var(--mono-on-solid, #ffffff);
    font-weight: 600;
    font-size: 16px;
}

.user-details h4 {
    font-size: 14px;
    font-weight: 600;
    color: var(--mono-text, #0f0f0f);
    margin-bottom: 2px;
}

.user-details p {
    font-size: 12px;
    color: var(--mono-muted, #7c7c7c);
    margin: 0;
}

.credential-info {
    background: var(--mono-surface-2, #f5f5f5);
    padding: 8px 12px;
    border-radius: 6px;
    font-family: 'Courier New', monospace;
    font-size: 13px;
    color: var(--mono-text, #0f0f0f);
    border: 1px solid var(--mono-border, #dedede);
}

.status-badge {
    padding: 5px 12px;
    border-radius: 16px;
    font-size: 11px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    display: inline-flex;
    align-items: center;
    gap: 4px;
}

.status-active {
    background: var(--mono-solid, #111111);
    color: var(--mono-on-solid, #ffffff);
}

.status-inactive {
    background: var(--mono-surface-2, #f5f5f5);
    color: var(--mono-muted, #7c7c7c);
    border: 1px solid var(--mono-border, #dedede);
}

.action-buttons {
    display: flex;
    gap: 8px;
}

.btn {
    padding: 8px 16px;
    border: none;
    border-radius: 6px;
    font-size: 13px;
    font-weight: 500;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    text-decoration: none;
    transition: all 0.2s ease;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.btn:hover {
    opacity: 0.9;
}

.btn-primary {
    background: var(--mono-solid, #111111);
    color: var(--mono-on-solid, #ffffff);
}

.btn-secondary {
    background: var(--mono-surface, #ffffff);
    color: var(--mono-text-2, #4a4a4a);
    border: 1px solid var(--mono-border-strong, #111111);
}

.btn-warning {
    background: var(--mono-surface-2, #f5f5f5);
    color: var(--mono-text, #0f0f0f);
    border: 1px solid var(--mono-border, #dedede);
}

.btn .material-icons {
    font-size: 16px;
}

.modal {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0,0,0,0.6);
    z-index: 2000;
    align-items: center;
    justify-content: center;
    backdrop-filter: blur(4px);
}

.modal.show {
    display: flex;
}

.modal-content {
    background: var(--mono-surface, #ffffff);
    border: 1px solid var(--mono-border, #dedede);
    border-radius: 12px;
    padding: 28px;
    max-width: 500px;
    width: 90%;
    max-height: 90vh;
    overflow-y: auto;
    box-shadow: var(--mono-shadow);
    animation: modalSlideIn 0.3s ease;
}

@keyframes modalSlideIn {
    from {
        opacity: 0;
        transform: translateY(-20px) scale(0.95);
    }
    to {
        opacity: 1;
        transform: translateY(0) scale(1);
    }
}

.modal-header {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 20px;
    padding-bottom: 14px;
    border-bottom: 1px solid var(--mono-border, #dedede);
}

.modal-header .material-icons {
    color: var(--mono-text, #0f0f0f);
    font-size: 26px;
}

.modal-header h3 {
    font-size: 18px;
    font-weight: 600;
    color: var(--mono-text, #0f0f0f);
    margin: 0;
}

.form-group {
    margin-bottom: 18px;
}

.form-group label {
    display: block;
    font-weight: 600;
    margin-bottom: 8px;
    color: var(--mono-text, #0f0f0f);
    font-size: 13px;
}

.form-control {
    width: 100%;
    padding: 12px 14px;
    border: 1px solid var(--mono-border, #dedede);
    border-radius: 8px;
    font-size: 14px;
    transition: all 0.2s ease;
    background: var(--mono-surface, #ffffff);
    color: var(--mono-text, #0f0f0f);
}

.form-control:focus {
    outline: none;
    border-color: var(--mono-border-strong, #111111);
    box-shadow: 0 0 0 3px var(--mono-ring, rgba(0,0,0,0.08));
}

.form-control:read-only {
    background: var(--mono-surface-2, #f5f5f5);
    color: var(--mono-muted, #7c7c7c);
}

.form-help {
    font-size: 12px;
    color: var(--mono-muted, #7c7c7c);
    margin-top: 4px;
}

.password-preview {
    background: var(--mono-surface-2, #f5f5f5);
    border: 1px solid var(--mono-border, #dedede);
    padding: 16px;
    border-radius: 8px;
    margin: 16px 0;
    text-align: center;
}

.password-preview strong {
    color: var(--mono-text, #0f0f0f);
    font-size: 15px;
}

.modal-actions {
    display: flex;
    gap: 12px;
    justify-content: flex-end;
    margin-top: 28px;
    padding-top: 16px;
    border-top: 1px solid var(--mono-border, #dedede);
}

.alert {
    padding: 14px 18px;
    border-radius: 8px;
    margin-bottom: 24px;
    display: flex;
    align-items: center;
    gap: 12px;
    font-weight: 500;
    font-size: 14px;
}

.alert-success {
    background: var(--mono-solid, #111111);
    color: var(--mono-on-solid, #ffffff);
    border: 1px solid var(--mono-border-strong, #111111);
}

.alert-error {
    background: var(--mono-surface, #ffffff);
    color: var(--mono-text, #0f0f0f);
    border: 1px solid var(--mono-border-strong, #111111);
}

.empty-state {
    text-align: center;
    padding: 60px 20px;
    color: var(--mono-muted, #7c7c7c);
}

.empty-state .material-icons {
    font-size: 64px;
    margin-bottom: 16px;
    opacity: 0.5;
}

/* Default Credentials Information — two columns, stacks on small screens */
.info-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 24px;
}

@media (max-width: 768px) {
    .page-header {
        padding: 16px 18px;
    }

    .info-card {
        padding: 16px 18px;
    }

    .info-grid {
        grid-template-columns: 1fr;
        gap: 16px;
    }

    .sidebar-nav {
        padding-bottom: 2px;
    }

    .nav-item {
        flex: 1 1 auto;
        justify-content: center;
        padding: 12px 12px;
    }

    .content-header {
        flex-direction: column;
        gap: 12px;
        align-items: stretch;
    }

    .search-box {
        width: 100%;
    }

    .modern-table {
        min-width: 680px;
    }

    .modern-table th,
    .modern-table td {
        padding: 12px 14px;
    }

    .empty-state {
        padding: 40px 16px;
    }

    .modal-content {
        margin: 16px;
        width: calc(100% - 32px);
        padding: 20px;
    }

    .modal-actions {
        flex-direction: column-reverse;
    }

    .modal-actions .btn {
        width: 100%;
        justify-content: center;
    }
}

@media (max-width: 420px) {
    .nav-item .nav-text {
        font-size: 13px;
    }

    .content-title {
        font-size: 16px;
    }

    .modern-table {
        min-width: 560px;
    }
}

/* Actions dropdown */
.credentials-container .row-actions { position: relative; display: inline-block; }
.credentials-container .row-actions-btn { display: inline-flex; align-items: center; gap: 4px; height: 32px; padding: 0 12px; font-family: inherit; font-size: 12.5px; font-weight: 500; color: var(--mono-text, #0f0f0f); background: var(--mono-surface, #ffffff); border: 1px solid var(--mono-border, #dedede); border-radius: 6px; cursor: pointer; white-space: nowrap; }
.credentials-container .row-actions-btn:hover { background: var(--mono-hover, #f5f5f5); border-color: var(--mono-border-strong, #111111); }
.credentials-container .row-actions-btn .material-icons { font-size: 16px; }
.credentials-container .row-actions.open .row-actions-btn { background: var(--mono-solid, #111111); color: var(--mono-on-solid, #ffffff); border-color: var(--mono-solid, #111111); }
.credentials-container .row-actions-menu { position: fixed; top: 0; left: 0; z-index: 3000; display: none; min-width: 190px; padding: 6px; background: var(--mono-surface, #ffffff); border: 1px solid var(--mono-border, #dedede); border-radius: 8px; box-shadow: var(--mono-shadow, 0 8px 24px rgba(0,0,0,0.15)); }
.credentials-container .row-actions.open .row-actions-menu { display: block; }
.credentials-container .row-action-item { display: flex; align-items: center; gap: 8px; width: 100%; padding: 8px 10px; border: none; border-radius: 6px; background: transparent; color: var(--mono-text, #0f0f0f); font-family: inherit; font-size: 12.5px; text-align: left; cursor: pointer; }
.credentials-container .row-action-item .material-icons { font-size: 16px; color: var(--mono-text-2, #4a4a4a); }
.credentials-container .row-action-item:hover { background: var(--mono-hover, #f5f5f5); }
.credentials-container .row-action-divider { height: 1px; margin: 4px 2px; background: var(--mono-border, #dedede); }

/* Floating toast notifications */
.toast-container { position: fixed; top: 20px; right: 20px; z-index: 4000; display: flex; flex-direction: column; gap: 10px; }
.toast { display: flex; align-items: flex-start; gap: 10px; min-width: 280px; max-width: 380px; padding: 14px 16px; border-radius: 10px; background: var(--mono-solid, #111111); color: var(--mono-on-solid, #ffffff); box-shadow: var(--mono-shadow, 0 12px 30px rgba(0,0,0,0.25)); font-size: 13.5px; opacity: 0; transform: translateY(-10px); transition: opacity .25s ease, transform .25s ease; }
.toast.show { opacity: 1; transform: translateY(0); }
.toast.is-error { background: #b3261e; }
.toast > .material-icons { font-size: 18px; margin-top: 1px; }
.toast .toast-text { flex: 1; line-height: 1.45; }
.toast .toast-close { background: none; border: 0; padding: 0; color: inherit; cursor: pointer; opacity: .8; display: inline-flex; }
.toast .toast-close:hover { opacity: 1; }
.toast .toast-close .material-icons { font-size: 16px; }
@media (max-width: 480px) { .toast-container { top: 12px; left: 12px; right: 12px; } .toast { max-width: none; min-width: 0; } }
</style>

<div class="credentials-container">
    <?php if ($message): ?>
    <div class="alert alert-<?php echo $message_type; ?>">
        <span class="material-icons"><?php echo $message_type == 'success' ? 'check_circle' : 'error'; ?></span>
        <span><?php echo $message; ?></span>
    </div>
    <?php endif; ?>

    <div class="page-header">
        <h1>
            <span class="material-icons">admin_panel_settings</span>
            Manage Login Credentials
        </h1>
        <p>Manage and reset login credentials for teachers and parents</p>
    </div>

    <div class="info-card">
        <div class="info-card-header">
            <span class="material-icons">info</span>
            <div class="info-card-title">Default Credentials Information</div>
        </div>
        <div class="info-grid">
            <div>
                <h4 class="info-card-subtitle">
                    <span class="material-icons">people</span>
                    Teachers
                </h4>
                <p class="info-card-text"><strong>Username:</strong> Teacher ID</p>
                <p class="info-card-text"><strong>Password:</strong> Teacher ID</p>
            </div>
            <div>
                <h4 class="info-card-subtitle">
                    <span class="material-icons">family_restroom</span>
                    Parents
                </h4>
                <p class="info-card-text"><strong>Username:</strong> Student Admission Number</p>
                <p class="info-card-text"><strong>Password:</strong> Parent Phone Number</p>
            </div>
        </div>
    </div>

    <div class="credentials-grid">
        <div class="sidebar-nav">
            <div class="nav-item <?php echo $activeTab == 'teachers' ? 'active' : ''; ?>" onclick="switchTab('teachers', this)">
                <span class="material-icons">people</span>
                <div class="nav-text">Teachers</div>
                <div class="nav-count"><?php echo count($teachers); ?></div>
            </div>
            <div class="nav-item <?php echo $activeTab == 'parents' ? 'active' : ''; ?>" onclick="switchTab('parents', this)">
                <span class="material-icons">family_restroom</span>
                <div class="nav-text">Parents</div>
                <div class="nav-count"><?php echo count($parents); ?></div>
            </div>
        </div>

        <div class="content-area">
            <!-- Teachers Tab -->
            <div id="teachers-tab" class="tab-content <?php echo $activeTab == 'teachers' ? 'active' : ''; ?>">
                <div class="content-header">
                    <div class="content-title">
                        <span class="material-icons">people</span>
                        Teacher Credentials
                    </div>
                    <div class="search-box">
                        <span class="material-icons">search</span>
                        <input type="text" placeholder="Search teachers..." id="teacherSearch" onkeyup="filterTable('teachersTable', this.value)">
                    </div>
                </div>
                
                <div class="table-container">
                    <?php if (empty($teachers)): ?>
                        <div class="empty-state">
                            <span class="material-icons">people_outline</span>
                            <h3>No Teachers Found</h3>
                            <p>No teachers have been added to the system yet.</p>
                        </div>
                    <?php else: ?>
                        <table class="modern-table" id="teachersTable">
                            <thead>
                                <tr>
                                    <th>Teacher</th>
                                    <th>Teacher ID</th>
                                    <th>Username</th>
                                    <th>Contact</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($teachers as $teacher): ?>
                                <tr>
                                    <td>
                                        <div class="user-info">
                                            <div class="user-avatar">
                                                <?php echo strtoupper(substr((string)($teacher['full_name'] ?? 'T'), 0, 1)); ?>
                                            </div>
                                            <div class="user-details">
                                                <h4><?php echo htmlspecialchars($teacher['full_name'] ?? ''); ?></h4>
                                                <p><?php echo htmlspecialchars($teacher['email'] ?? ''); ?></p>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="credential-info">
                                            <?php echo htmlspecialchars($teacher['teacher_id'] ?? ''); ?>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="credential-info">
                                            <?php echo htmlspecialchars($teacher['username'] ?? ''); ?>
                                        </div>
                                    </td>
                                    <td><?php echo htmlspecialchars($teacher['phone'] ?? ''); ?></td>
                                    <td>
                                        <span class="status-badge status-<?php echo htmlspecialchars($teacher['status'] ?? 'active'); ?>">
                                            <span class="material-icons" style="font-size: 12px;">
                                                <?php echo ($teacher['status'] ?? '') == 'active' ? 'check_circle' : 'cancel'; ?>
                                            </span>
                                            <?php echo ucfirst(htmlspecialchars($teacher['status'] ?? 'active')); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="row-actions">
                                            <button type="button" class="row-actions-btn" onclick="toggleRowActions(this, event)" aria-haspopup="true" aria-expanded="false" title="Teacher actions">
                                                <span>Actions</span>
                                                <span class="material-icons">expand_more</span>
                                            </button>
                                            <div class="row-actions-menu" role="menu">
                                                <button type="button" class="row-action-item" role="menuitem" onclick='editTeacherCredentials(<?php echo json_encode($teacher); ?>)'>
                                                    <span class="material-icons">edit</span>
                                                    <span>Edit</span>
                                                </button>
                                                <button type="button" class="row-action-item" role="menuitem" onclick='resetTeacherPassword(<?php echo json_encode($teacher); ?>)'>
                                                    <span class="material-icons">refresh</span>
                                                    <span>Reset</span>
                                                </button>
                                                <div class="row-action-divider"></div>
                                                <button type="button" class="row-action-item" role="menuitem" onclick="sendCredentialsSMS(<?php echo (int)$teacher['user_id']; ?>, 'teacher', <?php echo htmlspecialchars(json_encode($teacher['phone'] ?? ''), ENT_QUOTES); ?>)">
                                                    <span class="material-icons">sms</span>
                                                    <span>Send SMS</span>
                                                </button>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Parents Tab -->
            <div id="parents-tab" class="tab-content <?php echo $activeTab == 'parents' ? 'active' : ''; ?>">
                <div class="content-header">
                    <div class="content-title">
                        <span class="material-icons">family_restroom</span>
                        Parent Credentials
                    </div>
                    <div class="search-box">
                        <span class="material-icons">search</span>
                        <input type="text" placeholder="Search parents..." id="parentSearch" onkeyup="filterTable('parentsTable', this.value)">
                    </div>
                </div>
                
                <div class="table-container">
                    <?php if (empty($parents)): ?>
                        <div class="empty-state">
                            <span class="material-icons">family_restroom</span>
                            <h3>No Parents Found</h3>
                            <p>No parents have been added to the system yet.</p>
                        </div>
                    <?php else: ?>
                        <table class="modern-table" id="parentsTable">
                            <thead>
                                <tr>
                                    <th>Parent</th>
                                    <th>Username</th>
                                    <th>Phone</th>
                                    <th>Children</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($parents as $parent): ?>
                                <tr>
                                    <td>
                                        <div class="user-info">
                                            <div class="user-avatar">
                                                <?php echo strtoupper(substr((string)($parent['full_name'] ?? 'P'), 0, 1)); ?>
                                            </div>
                                            <div class="user-details">
                                                <h4><?php echo htmlspecialchars($parent['full_name'] ?? ''); ?></h4>
                                                <p><?php echo htmlspecialchars($parent['email'] ?? ''); ?></p>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="credential-info">
                                            <?php echo htmlspecialchars($parent['username'] ?? ''); ?>
                                        </div>
                                    </td>
                                    <td><?php echo htmlspecialchars($parent['phone'] ?? ''); ?></td>
                                    <td>
                                        <div style="max-width: 200px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="<?php echo htmlspecialchars($parent['children'] ?? 'No children linked'); ?>">
                                            <?php echo htmlspecialchars($parent['children'] ?? 'No children linked'); ?>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="status-badge status-<?php echo htmlspecialchars($parent['status'] ?? 'active'); ?>">
                                            <span class="material-icons" style="font-size: 12px;">
                                                <?php echo ($parent['status'] ?? '') == 'active' ? 'check_circle' : 'cancel'; ?>
                                            </span>
                                            <?php echo ucfirst(htmlspecialchars($parent['status'] ?? 'active')); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="row-actions">
                                            <button type="button" class="row-actions-btn" onclick="toggleRowActions(this, event)" aria-haspopup="true" aria-expanded="false" title="Parent actions">
                                                <span>Actions</span>
                                                <span class="material-icons">expand_more</span>
                                            </button>
                                            <div class="row-actions-menu" role="menu">
                                                <button type="button" class="row-action-item" role="menuitem" onclick='editParentCredentials(<?php echo json_encode($parent); ?>)'>
                                                    <span class="material-icons">edit</span>
                                                    <span>Edit</span>
                                                </button>
                                                <button type="button" class="row-action-item" role="menuitem" onclick='resetParentPassword(<?php echo json_encode($parent); ?>)'>
                                                    <span class="material-icons">refresh</span>
                                                    <span>Reset</span>
                                                </button>
                                                <div class="row-action-divider"></div>
                                                <button type="button" class="row-action-item" role="menuitem" onclick="sendCredentialsSMS(<?php echo (int)$parent['user_id']; ?>, 'parent', <?php echo htmlspecialchars(json_encode($parent['phone'] ?? ''), ENT_QUOTES); ?>)">
                                                    <span class="material-icons">sms</span>
                                                    <span>Send SMS</span>
                                                </button>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Edit Teacher Credentials Modal -->
<div id="editTeacherModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <span class="material-icons">edit</span>
            <h3>Edit Teacher Credentials</h3>
        </div>
        
        <form method="POST">
            <input type="hidden" name="action" value="update_teacher_credentials">
            <input type="hidden" name="user_id" id="edit_teacher_user_id">
            
            <div class="form-group">
                <label>Teacher ID</label>
                <input type="text" id="edit_teacher_id" class="form-control" readonly>
            </div>
            
            <div class="form-group">
                <label>Full Name</label>
                <input type="text" id="edit_teacher_name" class="form-control" readonly>
            </div>
            
            <div class="form-group">
                <label>New Username *</label>
                <input type="text" name="new_username" id="edit_teacher_username" class="form-control" required>
                <div class="form-help">Enter a unique username for this teacher</div>
            </div>
            
            <div class="form-group">
                <label>New Password</label>
                <input type="text" name="new_password" id="edit_teacher_password" class="form-control" placeholder="Leave empty to keep current password">
                <div class="form-help">Password will be visible after update for sharing with the teacher</div>
            </div>
            
            <div class="modal-actions">
                <button type="button" onclick="closeEditTeacherModal()" class="btn btn-secondary">
                    <span class="material-icons">close</span>
                    Cancel
                </button>
                <button type="submit" class="btn btn-primary">
                    <span class="material-icons">save</span>
                    Update Credentials
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Reset Teacher Password Modal -->
<div id="resetTeacherModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <span class="material-icons">refresh</span>
            <h3>Reset Teacher Password</h3>
        </div>
        
        <p class="modal-note">This will reset the password to the default Teacher ID. The teacher will need to use this new password to log in.</p>
        
        <form method="POST">
            <input type="hidden" name="action" value="reset_teacher_password">
            <input type="hidden" name="user_id" id="reset_teacher_user_id">
            <input type="hidden" name="teacher_id" id="reset_teacher_id">
            
            <div class="password-preview">
                <strong>New Password: </strong>
                <span id="reset_teacher_password_display" style="font-family: monospace; font-size: 18px;"></span>
            </div>
            
            <div class="modal-actions">
                <button type="button" onclick="closeResetTeacherModal()" class="btn btn-secondary">
                    <span class="material-icons">close</span>
                    Cancel
                </button>
                <button type="submit" class="btn btn-warning">
                    <span class="material-icons">refresh</span>
                    Reset Password
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Parent Credentials Modal -->
<div id="editParentModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <span class="material-icons">edit</span>
            <h3>Edit Parent Credentials</h3>
        </div>
        
        <form method="POST">
            <input type="hidden" name="action" value="update_parent_credentials">
            <input type="hidden" name="user_id" id="edit_parent_user_id">
            
            <div class="form-group">
                <label>Full Name</label>
                <input type="text" id="edit_parent_name" class="form-control" readonly>
            </div>
            
            <div class="form-group">
                <label>Children</label>
                <input type="text" id="edit_parent_children" class="form-control" readonly>
            </div>
            
            <div class="form-group">
                <label>New Username *</label>
                <input type="text" name="new_username" id="edit_parent_username" class="form-control" required>
                <div class="form-help">Enter a unique username for this parent</div>
            </div>
            
            <div class="form-group">
                <label>New Password</label>
                <input type="text" name="new_password" id="edit_parent_password" class="form-control" placeholder="Leave empty to keep current password">
                <div class="form-help">Password will be visible after update for sharing with the parent</div>
            </div>
            
            <div class="modal-actions">
                <button type="button" onclick="closeEditParentModal()" class="btn btn-secondary">
                    <span class="material-icons">close</span>
                    Cancel
                </button>
                <button type="submit" class="btn btn-primary">
                    <span class="material-icons">save</span>
                    Update Credentials
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Reset Parent Password Modal -->
<div id="resetParentModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <span class="material-icons">refresh</span>
            <h3>Reset Parent Password</h3>
        </div>
        
        <p class="modal-note">This will reset the password to the default Parent Phone Number. The parent will need to use this new password to log in.</p>
        
        <form method="POST">
            <input type="hidden" name="action" value="reset_parent_password">
            <input type="hidden" name="user_id" id="reset_parent_user_id">
            <input type="hidden" name="parent_phone" id="reset_parent_phone">
            
            <div class="password-preview">
                <strong>New Password: </strong>
                <span id="reset_parent_password_display" style="font-family: monospace; font-size: 18px;"></span>
            </div>
            
            <div class="modal-actions">
                <button type="button" onclick="closeResetParentModal()" class="btn btn-secondary">
                    <span class="material-icons">close</span>
                    Cancel
                </button>
                <button type="submit" class="btn btn-warning">
                    <span class="material-icons">refresh</span>
                    Reset Password
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Send Credentials SMS Confirmation Modal -->
<div id="sendSmsModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <span class="material-icons">sms</span>
            <h3>Send Login Credentials</h3>
        </div>

        <p class="modal-note" id="sendSmsNote">Send the login credentials (username and password) to this user via SMS?</p>

        <form method="POST">
            <input type="hidden" name="action" value="send_credentials_sms">
            <input type="hidden" name="user_id" id="send_sms_user_id">
            <input type="hidden" name="recipient_type" id="send_sms_recipient_type">

            <div class="modal-actions">
                <button type="button" onclick="closeSendSmsModal()" class="btn btn-secondary">
                    <span class="material-icons">close</span>
                    Cancel
                </button>
                <button type="submit" class="btn btn-primary">
                    <span class="material-icons">sms</span>
                    Send SMS
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function switchTab(tabName, el) {
    // Update navigation
    document.querySelectorAll('.sidebar-nav .nav-item').forEach(item => item.classList.remove('active'));
    if (el) {
        el.classList.add('active');
    } else if (typeof event !== 'undefined' && event.target) {
        var nav = event.target.closest('.nav-item');
        if (nav) nav.classList.add('active');
    }
    
    // Update content
    document.querySelectorAll('.tab-content').forEach(content => content.classList.remove('active'));
    document.getElementById(tabName + '-tab').classList.add('active');
    
    // Update URL
    const url = new URL(window.location);
    url.searchParams.set('tab', tabName);
    window.history.pushState({}, '', url);
}

function filterTable(tableId, searchValue) {
    const table = document.getElementById(tableId);
    const rows = table.getElementsByTagName('tbody')[0].getElementsByTagName('tr');
    
    for (let i = 0; i < rows.length; i++) {
        const row = rows[i];
        const cells = row.getElementsByTagName('td');
        let found = false;
        
        for (let j = 0; j < cells.length; j++) {
            const cellText = cells[j].textContent || cells[j].innerText;
            if (cellText.toLowerCase().indexOf(searchValue.toLowerCase()) > -1) {
                found = true;
                break;
            }
        }
        
        row.style.display = found ? '' : 'none';
    }
}

// Teacher functions
function editTeacherCredentials(teacher) {
    document.getElementById('edit_teacher_user_id').value = teacher.user_id;
    document.getElementById('edit_teacher_id').value = teacher.teacher_id;
    document.getElementById('edit_teacher_name').value = teacher.full_name;
    document.getElementById('edit_teacher_username').value = teacher.username;
    document.getElementById('edit_teacher_password').value = '';
    document.getElementById('editTeacherModal').classList.add('show');
}

function closeEditTeacherModal() {
    document.getElementById('editTeacherModal').classList.remove('show');
}

function resetTeacherPassword(teacher) {
    document.getElementById('reset_teacher_user_id').value = teacher.user_id;
    document.getElementById('reset_teacher_id').value = teacher.teacher_id;
    document.getElementById('reset_teacher_password_display').textContent = teacher.teacher_id;
    document.getElementById('resetTeacherModal').classList.add('show');
}

function closeResetTeacherModal() {
    document.getElementById('resetTeacherModal').classList.remove('show');
}

// Parent functions
function editParentCredentials(parent) {
    document.getElementById('edit_parent_user_id').value = parent.user_id;
    document.getElementById('edit_parent_name').value = parent.full_name;
    document.getElementById('edit_parent_children').value = parent.children || 'No children linked';
    document.getElementById('edit_parent_username').value = parent.username;
    document.getElementById('edit_parent_password').value = '';
    document.getElementById('editParentModal').classList.add('show');
}

function closeEditParentModal() {
    document.getElementById('editParentModal').classList.remove('show');
}

function resetParentPassword(parent) {
    document.getElementById('reset_parent_user_id').value = parent.user_id;
    document.getElementById('reset_parent_phone').value = parent.phone;
    document.getElementById('reset_parent_password_display').textContent = parent.phone;
    document.getElementById('resetParentModal').classList.add('show');
}

function closeResetParentModal() {
    document.getElementById('resetParentModal').classList.remove('show');
}

// Actions dropdown
function toggleRowActions(btn, event) {
    if (event) event.stopPropagation();
    const wrap = btn.closest('.row-actions');
    if (!wrap) return;
    const wasOpen = wrap.classList.contains('open');
    closeRowActionMenus();
    if (wasOpen) return;
    wrap.classList.add('open');
    btn.setAttribute('aria-expanded', 'true');
    positionRowActionsMenu(wrap);
}

function positionRowActionsMenu(wrap) {
    const btn = wrap.querySelector('.row-actions-btn');
    const menu = wrap.querySelector('.row-actions-menu');
    if (!btn || !menu) return;

    const rect = btn.getBoundingClientRect();
    const menuWidth = menu.offsetWidth;
    const menuHeight = menu.offsetHeight;

    let left = rect.right - menuWidth;
    left = Math.max(8, Math.min(left, window.innerWidth - menuWidth - 8));

    let top = rect.bottom + 6;
    if (top + menuHeight > window.innerHeight - 8) {
        top = Math.max(8, rect.top - menuHeight - 6);
    }

    menu.style.left = left + 'px';
    menu.style.top = top + 'px';
}

function closeRowActionMenus() {
    document.querySelectorAll('.row-actions.open').forEach(function (wrap) {
        wrap.classList.remove('open');
        const btn = wrap.querySelector('.row-actions-btn');
        if (btn) btn.setAttribute('aria-expanded', 'false');
    });
}

document.addEventListener('click', function (e) {
    const inside = e.target.closest('.row-actions');
    if (!inside || e.target.closest('.row-action-item')) {
        closeRowActionMenus();
    }
});
document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') closeRowActionMenus();
});
window.addEventListener('scroll', closeRowActionMenus, true);
window.addEventListener('resize', closeRowActionMenus);

// Send login credentials (username + password) via SMS
function sendCredentialsSMS(userId, type, phone) {
    closeRowActionMenus();
    const label = type === 'parent' ? 'parent' : 'teacher';
    document.getElementById('send_sms_user_id').value = userId;
    document.getElementById('send_sms_recipient_type').value = type;
    document.getElementById('sendSmsNote').textContent = phone
        ? ('Send the login credentials (username and password) to ' + phone + ' for this ' + label + '?')
        : ('This ' + label + ' has no phone number on file. Add one before sending.');
    document.getElementById('sendSmsModal').classList.add('show');
}

function closeSendSmsModal() {
    document.getElementById('sendSmsModal').classList.remove('show');
}

// Floating toast notifications
function showToast(message, type) {
    let container = document.getElementById('toastContainer');
    if (!container) {
        container = document.createElement('div');
        container.id = 'toastContainer';
        container.className = 'toast-container';
        document.body.appendChild(container);
    }

    const toast = document.createElement('div');
    toast.className = 'toast' + (type === 'error' ? ' is-error' : '');

    const icon = document.createElement('span');
    icon.className = 'material-icons';
    icon.textContent = type === 'error' ? 'error' : 'check_circle';

    const text = document.createElement('div');
    text.className = 'toast-text';
    text.textContent = message;

    const close = document.createElement('button');
    close.type = 'button';
    close.className = 'toast-close';
    close.setAttribute('aria-label', 'Close');
    close.innerHTML = '<span class="material-icons">close</span>';
    close.addEventListener('click', function () { removeToast(toast); });

    toast.appendChild(icon);
    toast.appendChild(text);
    toast.appendChild(close);
    container.appendChild(toast);

    requestAnimationFrame(function () { toast.classList.add('show'); });
    setTimeout(function () { removeToast(toast); }, 6000);
}

function removeToast(toast) {
    toast.classList.remove('show');
    setTimeout(function () { if (toast.parentNode) toast.parentNode.removeChild(toast); }, 260);
}

// Close modals on outside click
window.onclick = function(event) {
    if (event.target.classList.contains('modal')) {
        event.target.classList.remove('show');
    }
}

// Auto-hide alerts
setTimeout(function() {
    const alerts = document.querySelectorAll('.alert');
    alerts.forEach(alert => {
        alert.style.opacity = '0';
        alert.style.transition = 'opacity 0.5s ease';
        setTimeout(() => alert.remove(), 500);
    });
}, 5000);

<?php if ($toast_message !== ''): ?>
showToast(<?php echo json_encode($toast_message); ?>, <?php echo json_encode($toast_type); ?>);
<?php endif; ?>
</script>

<?php include 'includes/footer.php'; ?>
