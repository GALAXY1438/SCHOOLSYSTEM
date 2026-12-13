<?php
require_once 'config/database.php';
require_once 'config/session.php';

requireSuperAdminLogin();

// Get school details from session
$school_details = $_SESSION['new_school_details'] ?? null;

if (!$school_details) {
    header('Location: schools.php');
    exit;
}

// Clear session
unset($_SESSION['new_school_details']);

$page_title = "School Added Successfully";
include 'includes/header.php';
?>

<style>
.success-container {
    max-width: 700px;
    margin: 0 auto;
}

.success-card {
    background: white;
    border-radius: 8px;
    padding: 48px 32px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    text-align: center;
}

.success-icon {
    width: 80px;
    height: 80px;
    background: #2e7d32;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 24px;
}

.success-icon .material-icons {
    font-size: 48px;
    color: white;
}

.success-title {
    font-size: 28px;
    font-weight: 500;
    color: #202124;
    margin-bottom: 12px;
}

.success-message {
    font-size: 16px;
    color: #5f6368;
    margin-bottom: 32px;
}

.details-card {
    background: #f8f9fa;
    border-radius: 8px;
    padding: 24px;
    margin: 32px 0;
    text-align: left;
}

.detail-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 12px 0;
    border-bottom: 1px solid #e0e0e0;
}

.detail-row:last-child {
    border-bottom: none;
}

.detail-label {
    font-size: 12px;
    font-weight: 500;
    color: #5f6368;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.detail-value {
    font-size: 16px;
    font-weight: 500;
    color: #202124;
    display: flex;
    align-items: center;
    gap: 8px;
}

.activation-key {
    background: #fff3e0;
    border: 2px dashed #f57c00;
    border-radius: 8px;
    padding: 20px;
    margin: 24px 0;
}

.activation-key-label {
    font-size: 12px;
    font-weight: 500;
    color: #f57c00;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    margin-bottom: 8px;
}

.activation-key-value {
    font-size: 32px;
    font-weight: 700;
    color: #f57c00;
    font-family: 'Courier New', monospace;
    letter-spacing: 4px;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 12px;
}

.copy-btn {
    background: #f57c00;
    color: white;
    border: none;
    border-radius: 4px;
    padding: 8px 12px;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 4px;
    font-size: 14px;
}

.copy-btn:hover {
    background: #e65100;
}

.warning-box {
    background: #fff3e0;
    border-left: 4px solid #f57c00;
    padding: 16px;
    margin: 24px 0;
    text-align: left;
}

.warning-box .material-icons {
    color: #f57c00;
    vertical-align: middle;
    margin-right: 8px;
}

.warning-box p {
    margin: 0;
    color: #5f6368;
    font-size: 14px;
}

.action-buttons {
    display: flex;
    gap: 12px;
    justify-content: center;
    margin-top: 32px;
}

.btn {
    padding: 12px 24px;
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
    background: #1976d2;
    color: white;
}

.btn-primary:hover {
    background: #1565c0;
}

.btn-secondary {
    background: #f5f5f5;
    color: #5f6368;
}

.btn-secondary:hover {
    background: #e0e0e0;
}
</style>

<div class="success-container">
    <div class="success-card">
        <div class="success-icon">
            <span class="material-icons">check</span>
        </div>
        
        <h1 class="success-title">School Added Successfully!</h1>
        <p class="success-message">
            <?php echo htmlspecialchars($school_details['school_name']); ?> has been registered in the system.
        </p>

        <div class="activation-key">
            <div class="activation-key-label">Activation Key</div>
            <div class="activation-key-value">
                <span id="activationKey"><?php echo htmlspecialchars($school_details['activation_key']); ?></span>
                <button class="copy-btn" onclick="copyActivationKey()">
                    <span class="material-icons" style="font-size: 16px;">content_copy</span>
                    Copy
                </button>
            </div>
        </div>

        <div class="warning-box">
            <span class="material-icons">warning</span>
            <p><strong>Important:</strong> Save this activation key! The school will need it to activate their system. You can also find it later in the school details page.</p>
        </div>

        <div class="details-card">
            <div class="detail-row">
                <span class="detail-label">School Code</span>
                <span class="detail-value"><?php echo htmlspecialchars($school_details['school_code']); ?></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Database Name</span>
                <span class="detail-value"><?php echo htmlspecialchars($school_details['database_name']); ?></span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Subscription Plan</span>
                <span class="detail-value" style="text-transform: capitalize;">
                    <?php echo htmlspecialchars($school_details['plan']); ?>
                </span>
            </div>
            <div class="detail-row">
                <span class="detail-label">Valid Until</span>
                <span class="detail-value">
                    <?php echo date('F d, Y', strtotime($school_details['expires'])); ?>
                </span>
            </div>
        </div>

        <div class="action-buttons">
            <a href="schools.php" class="btn btn-secondary">
                <span class="material-icons">list</span>
                View All Schools
            </a>
            <a href="add_school.php" class="btn btn-primary">
                <span class="material-icons">add</span>
                Add Another School
            </a>
        </div>
    </div>
</div>

<script>
function copyActivationKey() {
    const key = document.getElementById('activationKey').textContent;
    navigator.clipboard.writeText(key).then(() => {
        const btn = event.target.closest('.copy-btn');
        const originalHTML = btn.innerHTML;
        btn.innerHTML = '<span class="material-icons" style="font-size: 16px;">check</span> Copied!';
        setTimeout(() => {
            btn.innerHTML = originalHTML;
        }, 2000);
    });
}
</script>

<?php include 'includes/footer.php'; ?>
