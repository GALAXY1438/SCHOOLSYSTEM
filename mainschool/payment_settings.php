<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$message = '';
$message_type = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'update_payment_settings') {
        try {
            $paybill = sanitize($_POST['payment_paybill']);
            $account_number = sanitize($_POST['payment_account_number']);
            $till_number = sanitize($_POST['payment_till_number']);
            $instructions = sanitize($_POST['payment_instructions']);
            
            $stmt = $db->prepare("
                UPDATE school_settings 
                SET payment_paybill = ?,
                    payment_account_number = ?,
                    payment_till_number = ?,
                    payment_instructions = ?,
                    updated_at = NOW()
                WHERE id = 1
            ");
            
            $result = $stmt->execute([
                $paybill,
                $account_number,
                $till_number,
                $instructions
            ]);
            
            if ($result) {
                $message = "Payment settings updated successfully!";
                $message_type = 'success';
            } else {
                $message = "Failed to update payment settings.";
                $message_type = 'error';
            }
        } catch (Exception $e) {
            $message = "Error: " . $e->getMessage();
            $message_type = 'error';
        }
    }
}

// Get current payment settings
$stmt = $db->query("SELECT * FROM school_settings WHERE id = 1");
$settings = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$settings) {
    die("School settings not found. Please run setup first.");
}

$page_title = "Payment Settings";
include 'includes/header.php';
?>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

.settings-container {
    max-width: 900px;
    margin: 0 auto;
    padding: 24px;
}

.page-header {
    display: flex;
    align-items: center;
    gap: 16px;
    margin-bottom: 32px;
    padding-bottom: 16px;
    border-bottom: 2px solid #e0e0e0;
}

.page-header .material-icons {
    font-size: 40px;
    color: #1976d2;
}

.page-header-content h1 {
    font-size: 28px;
    font-weight: 500;
    color: #202124;
    margin-bottom: 4px;
}

.page-header-content p {
    font-size: 14px;
    color: #5f6368;
}

.settings-card {
    background: white;
    border-radius: 12px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
    overflow: hidden;
    margin-bottom: 24px;
}

.card-header {
    background: linear-gradient(135deg, #1976d2 0%, #1565c0 100%);
    color: white;
    padding: 20px 24px;
    display: flex;
    align-items: center;
    gap: 12px;
}

.card-header .material-icons {
    font-size: 28px;
}

.card-header h2 {
    font-size: 20px;
    font-weight: 500;
}

.card-body {
    padding: 32px 24px;
}

.form-group {
    margin-bottom: 24px;
}

.form-group label {
    display: block;
    font-size: 14px;
    font-weight: 500;
    color: #202124;
    margin-bottom: 8px;
}

.form-group label .material-icons {
    font-size: 18px;
    vertical-align: middle;
    margin-right: 4px;
    color: #1976d2;
}

.form-group input,
.form-group textarea {
    width: 100%;
    padding: 12px 16px;
    border: 2px solid #e0e0e0;
    border-radius: 8px;
    font-size: 15px;
    font-family: inherit;
    transition: all 0.2s;
    background: #fafafa;
}

.form-group input:focus,
.form-group textarea:focus {
    outline: none;
    border-color: #1976d2;
    background: white;
    box-shadow: 0 0 0 3px rgba(25, 118, 210, 0.1);
}

.form-group textarea {
    resize: vertical;
    min-height: 100px;
}

.form-help {
    font-size: 12px;
    color: #5f6368;
    margin-top: 6px;
    display: flex;
    align-items: center;
    gap: 4px;
}

.form-help .material-icons {
    font-size: 16px;
}

.form-actions {
    display: flex;
    gap: 12px;
    justify-content: flex-end;
    padding-top: 24px;
    border-top: 1px solid #e0e0e0;
}

.btn {
    padding: 12px 24px;
    border: none;
    border-radius: 8px;
    font-size: 15px;
    font-weight: 500;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    transition: all 0.2s;
    text-decoration: none;
}

.btn .material-icons {
    font-size: 20px;
}

.btn-primary {
    background: linear-gradient(135deg, #1976d2 0%, #1565c0 100%);
    color: white;
    box-shadow: 0 4px 12px rgba(25, 118, 210, 0.3);
}

.btn-primary:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 16px rgba(25, 118, 210, 0.4);
}

.btn-secondary {
    background: #f5f5f5;
    color: #5f6368;
}

.btn-secondary:hover {
    background: #e0e0e0;
}

.alert {
    padding: 16px 20px;
    border-radius: 8px;
    margin-bottom: 24px;
    display: flex;
    align-items: center;
    gap: 12px;
    font-size: 14px;
    animation: slideDown 0.3s ease-out;
}

@keyframes slideDown {
    from {
        opacity: 0;
        transform: translateY(-10px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.alert .material-icons {
    font-size: 24px;
}

.alert-success {
    background: #e8f5e9;
    color: #2e7d32;
    border-left: 4px solid #2e7d32;
}

.alert-error {
    background: #ffebee;
    color: #c62828;
    border-left: 4px solid #c62828;
}

.info-box {
    background: #e3f2fd;
    border-left: 4px solid #1976d2;
    padding: 16px 20px;
    border-radius: 8px;
    margin-bottom: 24px;
}

.info-box h3 {
    font-size: 16px;
    font-weight: 500;
    color: #1976d2;
    margin-bottom: 8px;
    display: flex;
    align-items: center;
    gap: 8px;
}

.info-box h3 .material-icons {
    font-size: 22px;
}

.info-box p {
    font-size: 13px;
    color: #5f6368;
    line-height: 1.6;
}

.info-box ul {
    margin: 12px 0 0 20px;
    font-size: 13px;
    color: #5f6368;
}

.info-box ul li {
    margin-bottom: 6px;
}

@media (max-width: 768px) {
    .settings-container {
        padding: 16px;
    }
    
    .page-header {
        flex-direction: column;
        align-items: flex-start;
    }
    
    .card-body {
        padding: 20px 16px;
    }
    
    .form-actions {
        flex-direction: column;
    }
    
    .btn {
        width: 100%;
        justify-content: center;
    }
}
</style>

<div class="settings-container">
    <div class="page-header">
        <span class="material-icons">payment</span>
        <div class="page-header-content">
            <h1>Payment Settings</h1>
            <p>Configure M-Pesa and payment options for school fees</p>
        </div>
    </div>
    
    <?php if ($message): ?>
    <div class="alert alert-<?php echo $message_type; ?>">
        <span class="material-icons"><?php echo $message_type === 'success' ? 'check_circle' : 'error'; ?></span>
        <span><?php echo htmlspecialchars($message); ?></span>
    </div>
    <?php endif; ?>
    
    <div class="info-box">
        <h3>
            <span class="material-icons">info</span>
            M-Pesa Payment Information
        </h3>
        <p>Configure your school's M-Pesa payment details. This information will be displayed to parents when making fee payments.</p>
        <ul>
            <li><strong>Paybill Number:</strong> Your M-Pesa business paybill number (e.g., 123456)</li>
            <li><strong>Account Number:</strong> The account number format parents should use (e.g., student admission number)</li>
            <li><strong>Till Number:</strong> Alternative M-Pesa till number if applicable</li>
            <li><strong>Payment Instructions:</strong> Additional instructions for parents</li>
        </ul>
    </div>
    
    <div class="settings-card">
        <div class="card-header">
            <span class="material-icons">settings</span>
            <h2>M-Pesa Payment Configuration</h2>
        </div>
        <div class="card-body">
            <form method="POST" action="">
                <input type="hidden" name="action" value="update_payment_settings">
                
                <div class="form-group">
                    <label>
                        <span class="material-icons">account_balance</span>
                        M-Pesa Paybill Number
                    </label>
                    <input type="text" 
                           name="payment_paybill" 
                           value="<?php echo htmlspecialchars($settings['payment_paybill'] ?? ''); ?>"
                           placeholder="e.g., 123456"
                           maxlength="50">
                    <div class="form-help">
                        <span class="material-icons">help_outline</span>
                        <span>Enter your school's M-Pesa paybill number</span>
                    </div>
                </div>
                
                <div class="form-group">
                    <label>
                        <span class="material-icons">badge</span>
                        Account Number Format
                    </label>
                    <input type="text" 
                           name="payment_account_number" 
                           value="<?php echo htmlspecialchars($settings['payment_account_number'] ?? ''); ?>"
                           placeholder="e.g., Student Admission Number"
                           maxlength="100">
                    <div class="form-help">
                        <span class="material-icons">help_outline</span>
                        <span>Specify what parents should enter as account number (e.g., "Student Admission Number" or "Student ID")</span>
                    </div>
                </div>
                
                <div class="form-group">
                    <label>
                        <span class="material-icons">store</span>
                        M-Pesa Till Number (Optional)
                    </label>
                    <input type="text" 
                           name="payment_till_number" 
                           value="<?php echo htmlspecialchars($settings['payment_till_number'] ?? ''); ?>"
                           placeholder="e.g., 789012"
                           maxlength="50">
                    <div class="form-help">
                        <span class="material-icons">help_outline</span>
                        <span>Enter M-Pesa till number if you use one (optional)</span>
                    </div>
                </div>
                
                <div class="form-group">
                    <label>
                        <span class="material-icons">description</span>
                        Payment Instructions
                    </label>
                    <textarea name="payment_instructions" 
                              rows="5"
                              placeholder="Enter additional payment instructions for parents..."><?php echo htmlspecialchars($settings['payment_instructions'] ?? ''); ?></textarea>
                    <div class="form-help">
                        <span class="material-icons">help_outline</span>
                        <span>Additional instructions or notes for parents making payments</span>
                    </div>
                </div>
                
                <div class="form-actions">
                    <a href="super_admin_dashboard.php" class="btn btn-secondary">
                        <span class="material-icons">arrow_back</span>
                        Back to Dashboard
                    </a>
                    <button type="submit" class="btn btn-primary">
                        <span class="material-icons">save</span>
                        Save Settings
                    </button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Preview Card -->
    <div class="settings-card">
        <div class="card-header" style="background: linear-gradient(135deg, #2e7d32 0%, #1b5e20 100%);">
            <span class="material-icons">visibility</span>
            <h2>Payment Information Preview</h2>
        </div>
        <div class="card-body">
            <div class="info-box" style="background: #f5f5f5; border-left: 4px solid #2e7d32;">
                <h3 style="color: #2e7d32;">
                    <span class="material-icons">payment</span>
                    How Parents Will See Payment Details
                </h3>
                <div style="margin-top: 16px; padding: 16px; background: white; border-radius: 8px; border: 1px solid #e0e0e0;">
                    <?php if (!empty($settings['payment_paybill'])): ?>
                    <p style="margin-bottom: 12px; font-size: 14px; color: #202124;">
                        <strong>Paybill Number:</strong> <?php echo htmlspecialchars($settings['payment_paybill']); ?>
                    </p>
                    <?php endif; ?>
                    
                    <?php if (!empty($settings['payment_account_number'])): ?>
                    <p style="margin-bottom: 12px; font-size: 14px; color: #202124;">
                        <strong>Account Number:</strong> <?php echo htmlspecialchars($settings['payment_account_number']); ?>
                    </p>
                    <?php endif; ?>
                    
                    <?php if (!empty($settings['payment_till_number'])): ?>
                    <p style="margin-bottom: 12px; font-size: 14px; color: #202124;">
                        <strong>Till Number:</strong> <?php echo htmlspecialchars($settings['payment_till_number']); ?>
                    </p>
                    <?php endif; ?>
                    
                    <?php if (!empty($settings['payment_instructions'])): ?>
                    <p style="margin-top: 16px; padding-top: 16px; border-top: 1px solid #e0e0e0; font-size: 13px; color: #5f6368; line-height: 1.6;">
                        <?php echo nl2br(htmlspecialchars($settings['payment_instructions'])); ?>
                    </p>
                    <?php endif; ?>
                    
                    <?php if (empty($settings['payment_paybill']) && empty($settings['payment_till_number'])): ?>
                    <p style="text-align: center; color: #9e9e9e; font-size: 13px; padding: 20px;">
                        <span class="material-icons" style="font-size: 48px; display: block; margin-bottom: 8px; color: #e0e0e0;">payment</span>
                        No payment information configured yet
                    </p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
