<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

// Check if user is logged in and is super admin
requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

if (!$db) {
    die("Database connection failed!");
}

// Get parent ID from URL
$parent_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($parent_id <= 0) {
    header('Location: parents.php');
    exit;
}

// Get parent details with user information
try {
    $stmt = $db->prepare("
        SELECT p.*, u.full_name, u.email, u.phone, u.username, u.last_login, u.created_at as user_created_at,
               COUNT(DISTINCT sp.student_id) as children_count
        FROM parents p 
        JOIN users u ON p.user_id = u.id
        LEFT JOIN student_parents sp ON p.id = sp.parent_id
        WHERE p.id = ?
        GROUP BY p.id, u.id
    ");
    $stmt->execute([$parent_id]);
    $parent = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$parent) {
        header('Location: parents.php');
        exit;
    }
} catch (Exception $e) {
    header('Location: parents.php');
    exit;
}

// Get parent's children
try {
    $stmt = $db->prepare("
        SELECT s.*, c.class_name, c.grade_level, c.stream_name,
               CONCAT(s.first_name, ' ', s.last_name) as student_full_name,
               sp.relationship
        FROM students s
        JOIN student_parents sp ON s.id = sp.student_id
        LEFT JOIN classes c ON s.class_id = c.id
        WHERE sp.parent_id = ?
        ORDER BY s.first_name, s.last_name
    ");
    $stmt->execute([$parent_id]);
    $children = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $children = [];
}

// Get communication history
try {
    $stmt = $db->prepare("
        SELECT sl.*, 'SMS' as type, sl.created_at as sent_at
        FROM sms_logs sl
        WHERE sl.recipient_type = 'parent' AND sl.recipient_id = ?
        ORDER BY sl.created_at DESC
        LIMIT 10
    ");
    $stmt->execute([$parent_id]);
    $communications = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $communications = [];
}

// Calculate fee balance for all children
$total_fee_balance = 0;
foreach ($children as $child) {
    // This would normally come from a fees table
    // For now, we'll use a placeholder
    $total_fee_balance += 0; // Replace with actual fee calculation
}

$page_title = "Parent Details - " . $parent['full_name'];
include 'includes/header.php';
?>

<style>
.parent-details-container {
    max-width: 1200px;
    margin: 0 auto;
    padding: 20px;
}

.profile-card {
    background: white;
    border-radius: 12px;
    padding: 24px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
    margin-bottom: 24px;
}

.profile-header {
    display: flex;
    align-items: center;
    gap: 24px;
}

.parent-avatar {
    width: 80px;
    height: 80px;
    border-radius: 50%;
    background: #e3f2fd;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #1976d2;
}

.parent-avatar .material-icons {
    font-size: 32px;
}

.profile-info h2 {
    margin: 0 0 8px 0;
    font-size: 24px;
    font-weight: 500;
    color: #202124;
}

.parent-id {
    font-size: 14px;
    color: #5f6368;
    margin: 0 0 16px 0;
}

.status-badges {
    display: flex;
    gap: 12px;
}

.status-badge, .children-badge {
    padding: 6px 12px;
    border-radius: 16px;
    font-size: 12px;
    font-weight: 500;
    text-transform: uppercase;
}

.status-active {
    background: #e8f5e8;
    color: #2e7d32;
}

.children-badge {
    background: #e3f2fd;
    color: #1976d2;
}

.details-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
    gap: 24px;
    margin-bottom: 24px;
}

.detail-card {
    background: white;
    border-radius: 12px;
    padding: 24px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
}

.detail-card h3 {
    margin: 0 0 20px 0;
    font-size: 18px;
    font-weight: 500;
    color: #202124;
    border-bottom: 2px solid #1976d2;
    padding-bottom: 8px;
}

.detail-items {
    display: flex;
    flex-direction: column;
    gap: 16px;
}

.detail-item {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 16px;
}

.detail-item .label {
    font-weight: 500;
    color: #5f6368;
    min-width: 120px;
    font-size: 14px;
}

.detail-item .value {
    color: #202124;
    text-align: right;
    flex: 1;
    font-size: 14px;
}

.fee-balance {
    font-weight: 600;
    color: #d32f2f;
}

.children-section, .communication-section {
    background: white;
    border-radius: 12px;
    padding: 24px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
    margin-bottom: 24px;
}

.children-section h3, .communication-section h3 {
    margin: 0 0 20px 0;
    font-size: 18px;
    font-weight: 500;
    color: #202124;
    border-bottom: 2px solid #1976d2;
    padding-bottom: 8px;
}

.table-container {
    background: white;
    border-radius: 8px;
    overflow: hidden;
    box-shadow: 0 1px 3px rgba(0,0,0,0.1);
}

.material-table {
    width: 100%;
    border-collapse: collapse;
}

.material-table th {
    background: #f8f9fa;
    padding: 12px;
    text-align: left;
    font-weight: 500;
    font-size: 14px;
    color: #202124;
    border-bottom: 1px solid #e0e0e0;
}

.material-table td {
    padding: 12px;
    border-bottom: 1px solid #f0f0f0;
    font-size: 14px;
    color: #202124;
}

.material-table tbody tr:hover {
    background: #f8f9fa;
}

.btn-sm {
    padding: 8px;
    border: none;
    border-radius: 4px;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    transition: all 0.2s;
    min-width: 36px;
    height: 36px;
    text-decoration: none;
}

.btn-sm .material-icons {
    font-size: 18px;
}

.btn-primary {
    background: #1976d2;
    color: white;
}

.btn-primary:hover {
    background: #1565c0;
}

.type-badge {
    display: flex;
    align-items: center;
    gap: 4px;
    padding: 4px 8px;
    border-radius: 12px;
    font-size: 12px;
    font-weight: 500;
}

.type-sms {
    background: #e3f2fd;
    color: #1976d2;
}

.type-badge .material-icons {
    font-size: 14px;
}

.message-preview {
    font-size: 13px;
    line-height: 1.4;
}

.back-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 40px;
    height: 40px;
    border-radius: 50%;
    background: #f8f9fa;
    color: #5f6368;
    text-decoration: none;
    margin-right: 16px;
    transition: background-color 0.2s;
}

.back-btn:hover {
    background: #e8eaed;
}

@media (max-width: 768px) {
    .profile-header {
        flex-direction: column;
        text-align: center;
    }
    
    .details-grid {
        grid-template-columns: 1fr;
    }
    
    .detail-item {
        flex-direction: column;
        align-items: flex-start;
        gap: 4px;
    }
    
    .detail-item .value {
        text-align: left;
    }
}

/* Compact monochrome layout */
.back-btn {
    width: 30px !important;
    height: 30px !important;
    border-radius: 6px !important;
    background: transparent !important;
    border: 1px solid var(--mono-border-strong) !important;
    color: var(--mono-text) !important;
    margin-right: 12px !important;
}
.back-btn:hover { background: var(--mono-hover) !important; }
.back-btn .material-icons { font-size: 16px !important; }
.page-header h1 { font-size: 20px !important; font-weight: 600 !important; color: var(--mono-text) !important; }
.page-header p { font-size: 12.5px !important; color: var(--mono-muted) !important; }
.profile-card { padding: 16px 18px !important; border-radius: 10px !important; }
.profile-header { gap: 14px !important; }
.parent-avatar {
    width: 44px !important;
    height: 44px !important;
    border-radius: 10px !important;
    background: var(--mono-surface-2) !important;
    color: var(--mono-muted) !important;
}
.parent-avatar .material-icons { font-size: 22px !important; }
.profile-info h2 { font-size: 20px !important; font-weight: 600 !important; color: var(--mono-text) !important; margin-bottom: 2px !important; }
.parent-id { font-size: 12.5px !important; color: var(--mono-muted) !important; margin-bottom: 10px !important; }
.profile-card .profile-header { padding: 0 !important; }
.profile-header .status-badge,
.profile-header .children-badge { font-size: 10px !important; }
.status-badges { gap: 6px !important; }
.status-badge, .children-badge {
    padding: 2px 9px !important;
    border-radius: 999px !important;
    font-size: 10px !important;
    font-weight: 600 !important;
    background: var(--mono-surface-2) !important;
    color: var(--mono-text) !important;
    border: 1px solid var(--mono-border) !important;
}
.status-active { background: var(--mono-surface-2) !important; color: var(--mono-text) !important; border-color: var(--mono-border-strong) !important; }
.details-grid { gap: 12px !important; margin-bottom: 14px !important; }
.detail-card,
.children-section,
.communication-section {
    padding: 14px 16px !important;
    border-radius: 10px !important;
    border: 1px solid var(--mono-border) !important;
    background: var(--mono-surface) !important;
    box-shadow: none !important;
    margin-bottom: 14px !important;
}
.detail-card h3,
.children-section h3,
.communication-section h3 {
    font-size: 14px !important;
    font-weight: 600 !important;
    color: var(--mono-text) !important;
    border-bottom: 1px solid var(--mono-border) !important;
    padding-bottom: 8px !important;
    margin-bottom: 10px !important;
}
.detail-items { gap: 8px !important; }
.detail-item .label { font-size: 11.5px !important; color: var(--mono-muted) !important; }
.detail-item .value { font-size: 12.5px !important; color: var(--mono-text) !important; }
.table-container { border: 1px solid var(--mono-border) !important; box-shadow: none !important; }
.material-table th { background: var(--mono-surface-2) !important; color: var(--mono-muted) !important; font-size: 10.5px !important; padding: 8px 10px !important; border-bottom: 1px solid var(--mono-border) !important; }
.material-table td { font-size: 12.5px !important; padding: 8px 10px !important; color: var(--mono-text) !important; border-bottom: 1px solid var(--mono-border) !important; }
.material-table tbody tr:hover { background: var(--mono-hover) !important; }
.btn-primary { background: var(--mono-solid) !important; color: var(--mono-on-solid) !important; }
.type-badge, .type-sms {
    background: var(--mono-surface-2) !important;
    color: var(--mono-text) !important;
    border: 1px solid var(--mono-border) !important;
    font-size: 10px !important;
    padding: 2px 8px !important;
    border-radius: 999px !important;
}
</style>

<div class="dashboard-container">
    <div class="page-header">
        <div class="header-content">
            <div class="header-left">
                <a href="parents.php" class="back-btn">
                    <span class="material-icons">arrow_back</span>
                </a>
                <div>
                    <h1><?php echo htmlspecialchars($parent['full_name']); ?></h1>
                    <p style="color: #5f6368; margin: 4px 0 0 0;">
                        Parent ID: <?php echo $parent['id']; ?> • 
                        <?php echo $parent['children_count']; ?> <?php echo $parent['children_count'] == 1 ? 'child' : 'children'; ?>
                    </p>
                </div>
            </div>
            <div class="header-actions">
                <button onclick="window.location.href='parents.php?action=sms&id=<?php echo $parent['id']; ?>'" class="material-btn" style="background: #1976d2; color: white;">
                    <span class="material-icons">sms</span>
                    <span>Send SMS</span>
                </button>
                <a href="parents.php?action=edit&id=<?php echo $parent['id']; ?>" class="material-btn" style="background: #388e3c; color: white;">
                    <span class="material-icons">edit</span>
                    <span>Edit Parent</span>
                </a>
            </div>
        </div>
    </div>

    <div class="content-area">
        <div class="parent-details-container">
            <!-- Parent Profile Card -->
            <div class="profile-card">
                <div class="profile-header">
                    <div class="parent-avatar">
                        <span class="material-icons">person</span>
                    </div>
                    <div class="profile-info">
                        <h2><?php echo htmlspecialchars($parent['full_name']); ?></h2>
                        <p class="parent-id">Parent ID: <?php echo $parent['id']; ?></p>
                        <div class="status-badges">
                            <span class="status-badge status-active">Active</span>
                            <span class="children-badge">
                                <?php echo $parent['children_count']; ?> <?php echo $parent['children_count'] == 1 ? 'Child' : 'Children'; ?>
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Details Grid -->
            <div class="details-grid">
                <!-- Contact Information -->
                <div class="detail-card">
                    <h3>Contact Information</h3>
                    <div class="detail-items">
                        <div class="detail-item">
                            <span class="label">Email Address</span>
                            <span class="value"><?php echo htmlspecialchars($parent['email']); ?></span>
                        </div>
                        <div class="detail-item">
                            <span class="label">Phone Number</span>
                            <span class="value"><?php echo $parent['phone'] ? htmlspecialchars($parent['phone']) : 'Not provided'; ?></span>
                        </div>
                        <div class="detail-item">
                            <span class="label">National ID</span>
                            <span class="value"><?php echo $parent['national_id'] ? htmlspecialchars($parent['national_id']) : 'Not provided'; ?></span>
                        </div>
                        <div class="detail-item">
                            <span class="label">Occupation</span>
                            <span class="value"><?php echo $parent['occupation'] ? htmlspecialchars($parent['occupation']) : 'Not provided'; ?></span>
                        </div>
                    </div>
                </div>

                <!-- Account Information -->
                <div class="detail-card">
                    <h3>Account Information</h3>
                    <div class="detail-items">
                        <div class="detail-item">
                            <span class="label">Username</span>
                            <span class="value"><?php echo htmlspecialchars($parent['username']); ?></span>
                        </div>
                        <div class="detail-item">
                            <span class="label">Registration Date</span>
                            <span class="value"><?php echo date('M d, Y', strtotime($parent['user_created_at'])); ?></span>
                        </div>
                        <div class="detail-item">
                            <span class="label">Last Login</span>
                            <span class="value"><?php echo $parent['last_login'] ? date('M d, Y H:i', strtotime($parent['last_login'])) : 'Never logged in'; ?></span>
                        </div>
                        <div class="detail-item">
                            <span class="label">Account Status</span>
                            <span class="value">
                                <span class="status-badge status-active">Active</span>
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Financial Information -->
                <div class="detail-card">
                    <h3>Financial Information</h3>
                    <div class="detail-items">
                        <div class="detail-item">
                            <span class="label">Total Fee Balance</span>
                            <span class="value fee-balance">
                                KES <?php echo number_format($total_fee_balance, 2); ?>
                            </span>
                        </div>
                        <div class="detail-item">
                            <span class="label">Payment Method</span>
                            <span class="value">M-Pesa / Bank Transfer</span>
                        </div>
                        <div class="detail-item">
                            <span class="label">Last Payment</span>
                            <span class="value">Not available</span>
                        </div>
                    </div>
                </div>

                <!-- Communication Preferences -->
                <div class="detail-card">
                    <h3>Communication Preferences</h3>
                    <div class="detail-items">
                        <div class="detail-item">
                            <span class="label">SMS Notifications</span>
                            <span class="value">
                                <span class="status-badge status-active">Enabled</span>
                            </span>
                        </div>
                        <div class="detail-item">
                            <span class="label">Email Notifications</span>
                            <span class="value">
                                <span class="status-badge status-active">Enabled</span>
                            </span>
                        </div>
                        <div class="detail-item">
                            <span class="label">Fee Reminders</span>
                            <span class="value">
                                <span class="status-badge status-active">Enabled</span>
                            </span>
                        </div>
                        <div class="detail-item">
                            <span class="label">Exam Reports</span>
                            <span class="value">
                                <span class="status-badge status-active">Enabled</span>
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Children Section -->
            <?php if (!empty($children)): ?>
            <div class="children-section">
                <h3>Children</h3>
                <div class="table-container">
                    <table class="material-table">
                        <thead>
                            <tr>
                                <th>Student Name</th>
                                <th>Admission Number</th>
                                <th>Class</th>
                                <th>Relationship</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($children as $child): ?>
                            <tr>
                                <td>
                                    <strong><?php echo htmlspecialchars($child['student_full_name']); ?></strong>
                                </td>
                                <td><?php echo htmlspecialchars($child['admission_number']); ?></td>
                                <td><?php echo htmlspecialchars($child['class_name'] ?? 'Not assigned'); ?></td>
                                <td><?php echo htmlspecialchars($child['relationship']); ?></td>
                                <td>
                                    <span class="status-badge status-<?php echo $child['status']; ?>">
                                        <?php echo ucfirst($child['status']); ?>
                                    </span>
                                </td>
                                <td>
                                    <a href="student_details.php?id=<?php echo $child['id']; ?>" class="btn-sm btn-primary" title="View Student">
                                        <span class="material-icons">visibility</span>
                                    </a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endif; ?>

            <!-- Communication History -->
            <?php if (!empty($communications)): ?>
            <div class="communication-section">
                <h3>Recent Communications</h3>
                <div class="table-container">
                    <table class="material-table">
                        <thead>
                            <tr>
                                <th>Type</th>
                                <th>Message</th>
                                <th>Status</th>
                                <th>Date Sent</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($communications as $comm): ?>
                            <tr>
                                <td>
                                    <span class="type-badge type-sms">
                                        <span class="material-icons">sms</span>
                                        <?php echo $comm['type']; ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="message-preview">
                                        <?php echo htmlspecialchars(substr($comm['message'], 0, 100)); ?>
                                        <?php if (strlen($comm['message']) > 100): ?>...<?php endif; ?>
                                    </div>
                                </td>
                                <td>
                                    <span class="status-badge status-<?php echo strtolower($comm['status']); ?>">
                                        <?php echo ucfirst($comm['status']); ?>
                                    </span>
                                </td>
                                <td><?php echo date('M d, Y H:i', strtotime($comm['sent_at'])); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>


<?php include 'includes/footer.php'; ?>
