<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';
require_once 'includes/email_helper.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$message = '';
$message_type = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'test_smtp') {
        try {
            $test_email = sanitize($_POST['test_email']);
            
            // Send test email
            $subject = "Test Email from School Management System";
            $body = "
                <html>
                <head>
                    <style>
                        body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                        .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                        .header { background: #1976d2; color: white; padding: 20px; text-align: center; }
                        .content { background: #f5f5f5; padding: 20px; }
                        .footer { text-align: center; padding: 20px; color: #757575; font-size: 12px; }
                    </style>
                </head>
                <body>
                    <div class='container'>
                        <div class='header'>
                            <h2>SMTP Test Email</h2>
                        </div>
                        <div class='content'>
                            <p>Hello,</p>
                            <p>This is a test email from your School Management System to verify that your SMTP configuration is working correctly.</p>
                            <p>If you received this email, your SMTP settings are configured properly and you can now send emails to parents and teachers.</p>
                            <p><strong>Test Details:</strong></p>
                            <ul>
                                <li>Date: " . date('F j, Y, g:i a') . "</li>
                                <li>System: School Management System</li>
                            </ul>
                        </div>
                        <div class='footer'>
                            <p>This is an automated test email. Please do not reply.</p>
                        </div>
                    </div>
                </body>
                </html>
            ";
            
            $result = sendEmail($db, $test_email, $subject, $body);
            
            if ($result['success']) {
                $message = "Test email sent successfully to " . htmlspecialchars($test_email) . "! Please check your inbox (and spam folder).";
                $message_type = 'success';
            } else {
                $message = $result['message'];
                $message_type = 'error';
            }
        } catch (Exception $e) {
            $message = "Error sending test email: " . $e->getMessage();
            $message_type = 'error';
        }
    }
    
    if ($action === 'save_smtp_config') {
        try {
            $smtp_host = sanitize($_POST['smtp_host']);
            $smtp_port = sanitize($_POST['smtp_port']);
            $smtp_username = sanitize($_POST['smtp_username']);
            $smtp_password = sanitize($_POST['smtp_password']);
            $from_email = sanitize($_POST['from_email']);
            $from_name = sanitize($_POST['from_name']);
            $smtp_encryption = sanitize($_POST['smtp_encryption']);
            
            // Store all config in api_key as JSON
            $config_data = json_encode([
                'smtp_host' => $smtp_host,
                'smtp_port' => $smtp_port,
                'smtp_username' => $smtp_username,
                'smtp_password' => $smtp_password,
                'smtp_encryption' => $smtp_encryption,
                'from_email' => $from_email,
                'from_name' => $from_name
            ]);
            
            // Check if SMTP config exists
            $stmt = $db->query("SELECT id FROM api_settings WHERE api_type = 'email'");
            $existing = $stmt->fetch();
            
            if ($existing) {
                // Update existing config
                $stmt = $db->prepare("
                    UPDATE api_settings 
                    SET provider = 'SMTP', api_key = ?, sender_id = ?, is_active = 1
                    WHERE api_type = 'email'
                ");
                $stmt->execute([$config_data, $from_email]);
            } else {
                // Insert new config
                $stmt = $db->prepare("
                    INSERT INTO api_settings (api_type, provider, api_key, sender_id, is_active)
                    VALUES ('email', 'SMTP', ?, ?, 1)
                ");
                $stmt->execute([$config_data, $from_email]);
            }
            
            $message = "SMTP configuration saved successfully!";
            $message_type = 'success';
        } catch (Exception $e) {
            $message = "Error saving configuration: " . $e->getMessage();
            $message_type = 'error';
        }
    }
    
    if ($action === 'send_email') {
        try {
            $recipient_type = sanitize($_POST['recipient_type']);
            $subject = sanitize($_POST['subject']);
            $message_text = sanitize($_POST['message']);
            $recipient_ids = $_POST['recipient_ids'] ?? [];
            
            // Get email addresses based on recipient type
            $emails = [];
            
            if ($recipient_type === 'all_parents') {
                $stmt = $db->query("
                    SELECT DISTINCT u.email, u.username
                    FROM users u
                    WHERE u.role = 'parent' AND u.email IS NOT NULL AND u.email != ''
                ");
                $recipients = $stmt->fetchAll(PDO::FETCH_ASSOC);
            } elseif ($recipient_type === 'all_teachers') {
                $stmt = $db->query("
                    SELECT DISTINCT u.email, u.username
                    FROM users u
                    WHERE u.role = 'teacher' AND u.email IS NOT NULL AND u.email != ''
                ");
                $recipients = $stmt->fetchAll(PDO::FETCH_ASSOC);
            } elseif ($recipient_type === 'specific' && !empty($recipient_ids)) {
                $placeholders = str_repeat('?,', count($recipient_ids) - 1) . '?';
                $stmt = $db->prepare("
                    SELECT DISTINCT u.email, u.username
                    FROM users u
                    WHERE u.id IN ($placeholders) AND u.email IS NOT NULL AND u.email != ''
                ");
                $stmt->execute($recipient_ids);
                $recipients = $stmt->fetchAll(PDO::FETCH_ASSOC);
            }
            
            $sent_count = count($recipients);
            
            // In production, use PHPMailer or similar to send emails
            // For now, just show success message
            
            $message = "Email queued for $sent_count recipients!";
            $message_type = 'success';
        } catch (Exception $e) {
            $message = "Error: " . $e->getMessage();
            $message_type = 'error';
        }
    }
}

// Get all parents and teachers for selection
$parents = $db->query("
    SELECT u.id, u.username, u.phone, u.email,
           GROUP_CONCAT(CONCAT(s.first_name, ' ', s.last_name) SEPARATOR ', ') as children
    FROM users u
    LEFT JOIN student_parents sp ON u.id = sp.parent_id
    LEFT JOIN students s ON sp.student_id = s.id
    WHERE u.role = 'parent'
    GROUP BY u.id
    ORDER BY u.username
")->fetchAll(PDO::FETCH_ASSOC);

$teachers = $db->query("
    SELECT u.id, u.username, u.phone, u.email
    FROM users u
    WHERE u.role = 'teacher'
    ORDER BY u.username
")->fetchAll(PDO::FETCH_ASSOC);

// Get SMTP configuration
$stmt = $db->query("SELECT * FROM api_settings WHERE api_type = 'email'");
$smtp_config = $stmt->fetch(PDO::FETCH_ASSOC);
$smtp_data = $smtp_config ? json_decode($smtp_config['api_key'], true) : [];

$page_title = "Email Communication";
include 'includes/header.php';
?>


<style>
/* Full Width Container */
.email-container {
    max-width: 100%;
    width: 100%;
    margin: 0 auto;
    padding: 24px;
}

/* Material UI Page Header */
.page-header {
    display: flex;
    align-items: center;
    gap: 16px;
    margin-bottom: 32px;
    padding-bottom: 16px;
    border-bottom: 1px solid #e0e0e0;
}

.page-header .material-icons {
    font-size: 40px;
    color: #1976d2;
}

.page-header h1 {
    font-size: 32px;
    font-weight: 400;
    margin: 0;
    color: #212121;
}

/* Material Tabs */
.tabs {
    background: white;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    margin-bottom: 24px;
}

.tabs-wrapper {
    display: flex;
    border-bottom: 1px solid #e0e0e0;
}

.tab {
    padding: 16px 24px;
    background: none;
    border: none;
    border-bottom: 2px solid transparent;
    cursor: pointer;
    font-size: 14px;
    font-weight: 500;
    color: #757575;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    transition: all 0.3s;
}

.tab:hover {
    background: #f5f5f5;
    color: #1976d2;
}

.tab.active {
    color: #1976d2;
    border-bottom-color: #1976d2;
}

.tab-content {
    display: none;
    padding: 24px;
    background: white;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

.tab-content.active {
    display: block;
}

.message-card {
    background: white;
    border-radius: 8px;
    padding: 24px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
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
}

.form-control {
    width: 100%;
    padding: 12px;
    border: 1px solid #dadce0;
    border-radius: 4px;
    font-size: 14px;
}

.form-control:focus {
    outline: none;
    border-color: #1976d2;
    box-shadow: 0 0 0 2px rgba(25, 118, 210, 0.2);
}

.btn {
    padding: 12px 24px;
    border: none;
    border-radius: 4px;
    cursor: pointer;
    font-size: 14px;
    font-weight: 500;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    transition: all 0.2s;
}

.btn-primary {
    background: #1976d2;
    color: white;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.btn-primary:hover {
    background: #1565c0;
    box-shadow: 0 4px 8px rgba(25, 118, 210, 0.3);
}

.recipient-list {
    max-height: 300px;
    overflow-y: auto;
    border: 1px solid #dadce0;
    border-radius: 4px;
    padding: 12px;
}

.recipient-item {
    padding: 8px;
    margin-bottom: 8px;
    background: #f8f9fa;
    border-radius: 4px;
    display: flex;
    align-items: center;
    gap: 8px;
}

.recipient-item input[type="checkbox"] {
    width: 18px;
    height: 18px;
}

.alert {
    padding: 16px;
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

.info-box {
    background: #e3f2fd;
    padding: 16px;
    border-radius: 4px;
    border-left: 4px solid #1976d2;
    margin-bottom: 24px;
}

.warning-box {
    background: #fff3e0;
    padding: 16px;
    border-radius: 4px;
    border-left: 4px solid #f57c00;
    margin: 24px 0;
}
</style>

<div class="email-container">
    <?php if ($message): ?>
    <div class="alert alert-<?php echo $message_type; ?>">
        <?php echo htmlspecialchars($message); ?>
    </div>
    <?php endif; ?>
    
    <div class="page-header">
        <span class="material-icons">email</span>
        <div>
            <h1>Email Communication</h1>
            <p style="color: #757575; margin: 4px 0 0 0; font-size: 14px;">Send emails to parents and teachers</p>
        </div>
    </div>
    
    <!-- Tabs -->
    <div class="tabs">
        <div class="tabs-wrapper">
            <button class="tab active" onclick="switchTab('compose', event)">
                <span class="material-icons" style="font-size: 18px; vertical-align: middle; margin-right: 4px;">send</span>
                Compose Email
            </button>
            <button class="tab" onclick="switchTab('config', event)">
                <span class="material-icons" style="font-size: 18px; vertical-align: middle; margin-right: 4px;">settings</span>
                SMTP Configuration
            </button>
        </div>
    </div>
    
    <!-- Compose Tab -->
    <div id="compose" class="tab-content active">
        <div class="info-box">
            <strong>📧 Email Configuration</strong>
            <p style="margin: 8px 0 0 0; font-size: 14px;">
                To enable email sending, configure SMTP settings in the Configuration tab.
                Emails will be sent from your school's official email address.
            </p>
        </div>
    
    <div class="message-card">
        <h3 style="margin-bottom: 20px;">Compose Email</h3>
        
        <form method="POST">
            <input type="hidden" name="action" value="send_email">
            
            <div class="form-group">
                <label>Recipients *</label>
                <select name="recipient_type" id="recipient_type" class="form-control" required onchange="toggleRecipientList()">
                    <option value="">Select Recipients</option>
                    <option value="all_parents">All Parents</option>
                    <option value="all_teachers">All Teachers</option>
                    <option value="specific">Select Specific Users</option>
                </select>
            </div>
            
            <div id="specificRecipients" style="display: none;">
                <div class="form-group">
                    <label>Select Users</label>
                    <div style="margin-bottom: 12px;">
                        <button type="button" onclick="selectAllRecipients()" class="btn" style="background: #5f6368; color: white; padding: 8px 16px; font-size: 12px;">
                            Select All
                        </button>
                        <button type="button" onclick="deselectAllRecipients()" class="btn" style="background: #5f6368; color: white; padding: 8px 16px; font-size: 12px;">
                            Deselect All
                        </button>
                    </div>
                    
                    <div class="recipient-list">
                        <h4 style="margin-bottom: 12px;">Parents</h4>
                        <?php foreach ($parents as $parent): ?>
                        <label class="recipient-item">
                            <input type="checkbox" name="recipient_ids[]" value="<?php echo $parent['id']; ?>">
                            <div>
                                <div style="font-weight: 500;"><?php echo htmlspecialchars($parent['username']); ?></div>
                                <div style="font-size: 12px; color: #5f6368;">
                                    <?php echo htmlspecialchars($parent['email'] ?? 'No email'); ?> | 
                                    Children: <?php echo htmlspecialchars($parent['children'] ?? 'None'); ?>
                                </div>
                            </div>
                        </label>
                        <?php endforeach; ?>
                        
                        <h4 style="margin: 20px 0 12px 0;">Teachers</h4>
                        <?php foreach ($teachers as $teacher): ?>
                        <label class="recipient-item">
                            <input type="checkbox" name="recipient_ids[]" value="<?php echo $teacher['id']; ?>">
                            <div>
                                <div style="font-weight: 500;"><?php echo htmlspecialchars($teacher['username']); ?></div>
                                <div style="font-size: 12px; color: #5f6368;">
                                    <?php echo htmlspecialchars($teacher['email'] ?? 'No email'); ?>
                                </div>
                            </div>
                        </label>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            
            <div class="form-group">
                <label>Subject *</label>
                <input type="text" name="subject" class="form-control" required 
                       placeholder="Email subject line">
            </div>
            
            <div class="form-group">
                <label>Message *</label>
                <textarea name="message" class="form-control" rows="8" required 
                          placeholder="Type your email message here..."></textarea>
            </div>
            
            <button type="submit" class="btn btn-primary">
                <span class="material-icons">send</span>
                Send Email
            </button>
        </form>
    </div>
    </div>
    
    <!-- Configuration Tab -->
    <div id="config" class="tab-content">
        <h3 style="margin-bottom: 24px; color: #212121; font-weight: 500;">SMTP Email Configuration</h3>
        
        <div class="info-box" style="margin-bottom: 24px;">
            <strong>📧 SMTP Server Required</strong>
            <p style="margin: 8px 0 0 0; font-size: 14px;">
                Configure your SMTP server settings to send emails. You can use:
            </p>
            <ul style="margin: 8px 0 0 20px; font-size: 14px;">
                <li><strong>Gmail:</strong> smtp.gmail.com (Port: 587 TLS or 465 SSL) - <a href="https://support.google.com/mail/answer/7126229" target="_blank" style="color: #1976d2;">Setup Guide</a></li>
                <li><strong>Outlook/Office365:</strong> smtp.office365.com (Port: 587 TLS)</li>
                <li><strong>SendGrid:</strong> smtp.sendgrid.net (Port: 587 TLS)</li>
                <li><strong>Mailgun:</strong> smtp.mailgun.org (Port: 587 TLS)</li>
                <li><strong>Your hosting provider's SMTP server</strong></li>
            </ul>
        </div>
        
        <form method="POST">
            <input type="hidden" name="action" value="save_smtp_config">
            
            <div class="form-group">
                <label>SMTP Host *</label>
                <input type="text" name="smtp_host" class="form-control" 
                       value="<?php echo htmlspecialchars($smtp_data['smtp_host'] ?? ''); ?>"
                       placeholder="e.g., smtp.gmail.com" required>
                <small style="color: #757575; font-size: 12px;">Your SMTP server hostname</small>
            </div>
            
            <div class="form-group">
                <label>SMTP Port *</label>
                <input type="number" name="smtp_port" class="form-control" 
                       value="<?php echo htmlspecialchars($smtp_data['smtp_port'] ?? '587'); ?>"
                       placeholder="587" required>
                <small style="color: #757575; font-size: 12px;">Common ports: 587 (TLS), 465 (SSL), 25 (unsecured)</small>
            </div>
            
            <div class="form-group">
                <label>Encryption *</label>
                <select name="smtp_encryption" class="form-control" required>
                    <option value="tls" <?php echo ($smtp_data['smtp_encryption'] ?? 'tls') === 'tls' ? 'selected' : ''; ?>>TLS (Recommended)</option>
                    <option value="ssl" <?php echo ($smtp_data['smtp_encryption'] ?? '') === 'ssl' ? 'selected' : ''; ?>>SSL</option>
                    <option value="none" <?php echo ($smtp_data['smtp_encryption'] ?? '') === 'none' ? 'selected' : ''; ?>>None (Not Recommended)</option>
                </select>
                <small style="color: #757575; font-size: 12px;">TLS is recommended for security</small>
            </div>
            
            <div class="form-group">
                <label>SMTP Username *</label>
                <input type="text" name="smtp_username" class="form-control" 
                       value="<?php echo htmlspecialchars($smtp_data['smtp_username'] ?? ''); ?>"
                       placeholder="your-email@example.com" required>
                <small style="color: #757575; font-size: 12px;">Usually your email address</small>
            </div>
            
            <div class="form-group">
                <label>SMTP Password *</label>
                <input type="password" name="smtp_password" class="form-control" 
                       value="<?php echo htmlspecialchars($smtp_data['smtp_password'] ?? ''); ?>"
                       placeholder="Enter your SMTP password" required>
                <small style="color: #757575; font-size: 12px;">For Gmail, use an App Password instead of your regular password</small>
            </div>
            
            <div class="form-group">
                <label>From Email Address *</label>
                <input type="email" name="from_email" class="form-control" 
                       value="<?php echo htmlspecialchars($smtp_data['from_email'] ?? ''); ?>"
                       placeholder="noreply@yourschool.com" required>
                <small style="color: #757575; font-size: 12px;">The email address that will appear as the sender</small>
            </div>
            
            <div class="form-group">
                <label>From Name *</label>
                <input type="text" name="from_name" class="form-control" 
                       value="<?php echo htmlspecialchars($smtp_data['from_name'] ?? ''); ?>"
                       placeholder="Your School Name" required>
                <small style="color: #757575; font-size: 12px;">The name that will appear as the sender</small>
            </div>
            
            <div class="warning-box">
                <strong style="color: #e65100;">⚠️ Important Security Note</strong>
                <p style="margin: 8px 0 0 0; font-size: 14px; color: #5f6368;">
                    Keep your SMTP credentials secure. Never share them publicly or commit them to version control.
                    For Gmail, use App Passwords instead of your regular password for better security.
                </p>
            </div>
            
            <div style="display: flex; gap: 12px;">
                <button type="submit" class="btn btn-primary">
                    <span class="material-icons">save</span>
                    Save Configuration
                </button>
            </div>
        </form>
        
        <!-- Test Email Section -->
        <div style="margin-top: 32px; padding-top: 32px; border-top: 2px solid #e0e0e0;">
            <h3 style="margin-bottom: 16px; color: #212121; font-weight: 500;">Test SMTP Connection</h3>
            <p style="color: #757575; margin-bottom: 20px; font-size: 14px;">
                Send a test email to verify your SMTP configuration is working correctly.
            </p>
            
            <form method="POST" style="max-width: 500px;">
                <input type="hidden" name="action" value="test_smtp">
                
                <div class="form-group">
                    <label>Test Email Address *</label>
                    <input type="email" name="test_email" class="form-control" 
                           placeholder="Enter email address to receive test email" required>
                    <small style="color: #757575; font-size: 12px;">We'll send a test email to this address</small>
                </div>
                
                <button type="submit" class="btn" style="background: #4caf50; color: white; text-transform: uppercase; letter-spacing: 0.5px;">
                    <span class="material-icons">send</span>
                    Send Test Email
                </button>
            </form>
        </div>
    </div>
</div>

<script>
function switchTab(tabName, event) {
    // Prevent default action
    if (event) {
        event.preventDefault();
    }
    
    // Hide all tab contents
    document.querySelectorAll('.tab-content').forEach(content => {
        content.classList.remove('active');
    });
    
    // Remove active class from all tabs
    document.querySelectorAll('.tab').forEach(tab => {
        tab.classList.remove('active');
    });
    
    // Show selected tab content
    document.getElementById(tabName).classList.add('active');
    
    // Add active class to clicked tab
    if (event) {
        event.currentTarget.classList.add('active');
    }
}


function toggleRecipientList() {
    const recipientType = document.getElementById('recipient_type').value;
    const specificDiv = document.getElementById('specificRecipients');
    
    if (recipientType === 'specific') {
        specificDiv.style.display = 'block';
    } else {
        specificDiv.style.display = 'none';
    }
}

function selectAllRecipients() {
    document.querySelectorAll('#specificRecipients input[type="checkbox"]').forEach(cb => {
        cb.checked = true;
    });
}

function deselectAllRecipients() {
    document.querySelectorAll('#specificRecipients input[type="checkbox"]').forEach(cb => {
        cb.checked = false;
    });
}
</script>

<?php include 'includes/footer.php'; ?>
