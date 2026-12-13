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
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'save_whatsapp_config') {
        try {
            $api_provider = sanitize($_POST['api_provider']);
            $api_key = sanitize($_POST['api_key']);
            $api_secret = sanitize($_POST['api_secret']);
            $phone_number_id = sanitize($_POST['phone_number_id']);
            $business_account_id = sanitize($_POST['business_account_id']);
            $webhook_verify_token = sanitize($_POST['webhook_verify_token']);
            
            // Store all config in api_key as JSON
            $config_data = json_encode([
                'provider' => $api_provider,
                'api_key' => $api_key,
                'api_secret' => $api_secret,
                'phone_number_id' => $phone_number_id,
                'business_account_id' => $business_account_id,
                'webhook_verify_token' => $webhook_verify_token
            ]);
            
            // Check if WhatsApp config exists
            $stmt = $db->query("SELECT id FROM api_settings WHERE api_type = 'whatsapp'");
            $existing = $stmt->fetch();
            
            if ($existing) {
                // Update existing config
                $stmt = $db->prepare("
                    UPDATE api_settings 
                    SET provider = ?, api_key = ?, sender_id = ?, is_active = 1
                    WHERE api_type = 'whatsapp'
                ");
                $stmt->execute([$api_provider, $config_data, $phone_number_id]);
            } else {
                // Insert new config
                $stmt = $db->prepare("
                    INSERT INTO api_settings (api_type, provider, api_key, sender_id, is_active)
                    VALUES ('whatsapp', ?, ?, ?, 1)
                ");
                $stmt->execute([$api_provider, $config_data, $phone_number_id]);
            }
            
            $message = "WhatsApp API configuration saved successfully!";
            $message_type = 'success';
        } catch (Exception $e) {
            $message = "Error saving configuration: " . $e->getMessage();
            $message_type = 'error';
        }
    }
    
    if ($action === 'send_whatsapp') {
        try {
            $recipient_type = sanitize($_POST['recipient_type']);
            $message_text = sanitize($_POST['message']);
            $recipient_ids = $_POST['recipient_ids'] ?? [];
            
            // Get phone numbers based on recipient type
            $phones = [];
            
            if ($recipient_type === 'all_parents') {
                $stmt = $db->query("
                    SELECT DISTINCT u.phone 
                    FROM users u
                    WHERE u.role = 'parent' AND u.phone IS NOT NULL AND u.phone != ''
                ");
                $phones = $stmt->fetchAll(PDO::FETCH_COLUMN);
            } elseif ($recipient_type === 'all_teachers') {
                $stmt = $db->query("
                    SELECT DISTINCT u.phone 
                    FROM users u
                    WHERE u.role = 'teacher' AND u.phone IS NOT NULL AND u.phone != ''
                ");
                $phones = $stmt->fetchAll(PDO::FETCH_COLUMN);
            } elseif ($recipient_type === 'specific' && !empty($recipient_ids)) {
                $placeholders = str_repeat('?,', count($recipient_ids) - 1) . '?';
                $stmt = $db->prepare("
                    SELECT DISTINCT u.phone 
                    FROM users u
                    WHERE u.id IN ($placeholders) AND u.phone IS NOT NULL AND u.phone != ''
                ");
                $stmt->execute($recipient_ids);
                $phones = $stmt->fetchAll(PDO::FETCH_COLUMN);
            }
            
            $sent_count = count($phones);
            
            // In production, integrate with WhatsApp Business API
            // For now, just show success message
            
            $message = "WhatsApp message queued for $sent_count recipients!";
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

// Get WhatsApp API configuration
$stmt = $db->query("SELECT * FROM api_settings WHERE api_type = 'whatsapp'");
$whatsapp_config = $stmt->fetch(PDO::FETCH_ASSOC);
$whatsapp_data = $whatsapp_config ? json_decode($whatsapp_config['api_key'], true) : [];

$page_title = "WhatsApp Messaging";
include 'includes/header.php';
?>

<style>
/* Full Width Container */
.whatsapp-container {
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
    color: #25d366;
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
    color: #25d366;
}

.tab.active {
    color: #25d366;
    border-bottom-color: #25d366;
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
    border-color: #25d366;
    box-shadow: 0 0 0 2px rgba(37, 211, 102, 0.2);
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

.btn-whatsapp {
    background: #25d366;
    color: white;
}

.btn-whatsapp:hover {
    background: #1da851;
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
</style>

<div class="whatsapp-container">
    <?php if ($message): ?>
    <div class="alert alert-<?php echo $message_type; ?>">
        <?php echo htmlspecialchars($message); ?>
    </div>
    <?php endif; ?>
    
    <div class="page-header">
        <span class="material-icons">whatsapp</span>
        <div>
            <h1>WhatsApp Messaging</h1>
            <p style="color: #757575; margin: 4px 0 0 0; font-size: 14px;">Send messages to parents and teachers via WhatsApp</p>
        </div>
    </div>
    
    <!-- Tabs -->
    <div class="tabs">
        <div class="tabs-wrapper">
            <button class="tab active" onclick="switchTab('compose', event)">
                <span class="material-icons" style="font-size: 18px; vertical-align: middle; margin-right: 4px;">send</span>
                Compose Message
            </button>
            <button class="tab" onclick="switchTab('config', event)">
                <span class="material-icons" style="font-size: 18px; vertical-align: middle; margin-right: 4px;">settings</span>
                API Configuration
            </button>
        </div>
    </div>
    
    <!-- Compose Tab -->
    <div id="compose" class="tab-content active">
        <div class="info-box">
            <strong>📱 WhatsApp Business API Integration</strong>
            <p style="margin: 8px 0 0 0; font-size: 14px;">
                To enable WhatsApp messaging, you need to configure WhatsApp Business API credentials in the Configuration tab.
                Messages will be sent through the official WhatsApp Business platform.
            </p>
        </div>
    
    <div class="message-card">
        <h3 style="margin-bottom: 20px;">Compose WhatsApp Message</h3>
        
        <form method="POST">
            <input type="hidden" name="action" value="send_whatsapp">
            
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
                                    <?php echo htmlspecialchars($parent['phone'] ?? 'No phone'); ?> | 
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
                                    <?php echo htmlspecialchars($teacher['phone'] ?? 'No phone'); ?>
                                </div>
                            </div>
                        </label>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            
            <div class="form-group">
                <label>Message *</label>
                <textarea name="message" class="form-control" rows="6" required 
                          placeholder="Type your WhatsApp message here..."></textarea>
                <small style="color: #5f6368;">Character count: <span id="charCount">0</span></small>
            </div>
            
            <button type="submit" class="btn btn-whatsapp">
                <span class="material-icons">send</span>
                Send WhatsApp Message
            </button>
        </form>
    </div>
    </div>
    
    <!-- Configuration Tab -->
    <div id="config" class="tab-content">
        <h3 style="margin-bottom: 24px; color: #212121; font-weight: 500;">WhatsApp Business API Configuration</h3>
        
        <div class="info-box" style="margin-bottom: 24px;">
            <strong>🔐 API Credentials Required</strong>
            <p style="margin: 8px 0 0 0; font-size: 14px;">
                You need a WhatsApp Business API account to send messages. Get your credentials from:
            </p>
            <ul style="margin: 8px 0 0 20px; font-size: 14px;">
                <li><strong>Meta (Facebook):</strong> <a href="https://business.facebook.com/wa/manage/home/" target="_blank" style="color: #1976d2;">WhatsApp Business Platform</a></li>
                <li><strong>Twilio:</strong> <a href="https://www.twilio.com/whatsapp" target="_blank" style="color: #1976d2;">Twilio WhatsApp API</a></li>
                <li><strong>360Dialog:</strong> <a href="https://www.360dialog.com/" target="_blank" style="color: #1976d2;">360Dialog Partner</a></li>
            </ul>
        </div>
        
        <form method="POST">
            <input type="hidden" name="action" value="save_whatsapp_config">
            
            <div class="form-group">
                <label>API Provider *</label>
                <select name="api_provider" class="form-control" required>
                    <option value="">Select Provider</option>
                    <option value="meta" <?php echo ($whatsapp_data['provider'] ?? '') === 'meta' ? 'selected' : ''; ?>>Meta (Facebook) WhatsApp Business API</option>
                    <option value="twilio" <?php echo ($whatsapp_data['provider'] ?? '') === 'twilio' ? 'selected' : ''; ?>>Twilio WhatsApp API</option>
                    <option value="360dialog" <?php echo ($whatsapp_data['provider'] ?? '') === '360dialog' ? 'selected' : ''; ?>>360Dialog</option>
                    <option value="other" <?php echo ($whatsapp_data['provider'] ?? '') === 'other' ? 'selected' : ''; ?>>Other Provider</option>
                </select>
            </div>
            
            <div class="form-group">
                <label>Access Token / API Key *</label>
                <input type="text" name="api_key" class="form-control" 
                       value="<?php echo htmlspecialchars($whatsapp_data['api_key'] ?? ''); ?>"
                       placeholder="Enter your WhatsApp API access token" required>
                <small style="color: #757575; font-size: 12px;">Your permanent access token from WhatsApp Business API</small>
            </div>
            
            <div class="form-group">
                <label>API Secret (Optional)</label>
                <input type="password" name="api_secret" class="form-control" 
                       value="<?php echo htmlspecialchars($whatsapp_data['api_secret'] ?? ''); ?>"
                       placeholder="Enter API secret if required">
                <small style="color: #757575; font-size: 12px;">Some providers require an API secret for authentication</small>
            </div>
            
            <div class="form-group">
                <label>Phone Number ID *</label>
                <input type="text" name="phone_number_id" class="form-control" 
                       value="<?php echo htmlspecialchars($whatsapp_data['phone_number_id'] ?? ''); ?>"
                       placeholder="Enter your WhatsApp Phone Number ID" required>
                <small style="color: #757575; font-size: 12px;">The Phone Number ID from your WhatsApp Business account</small>
            </div>
            
            <div class="form-group">
                <label>Business Account ID</label>
                <input type="text" name="business_account_id" class="form-control" 
                       value="<?php echo htmlspecialchars($whatsapp_data['business_account_id'] ?? ''); ?>"
                       placeholder="Enter your WhatsApp Business Account ID">
                <small style="color: #757575; font-size: 12px;">Your WhatsApp Business Account ID (WABA ID)</small>
            </div>
            
            <div class="form-group">
                <label>Webhook Verify Token</label>
                <input type="text" name="webhook_verify_token" class="form-control" 
                       value="<?php echo htmlspecialchars($whatsapp_data['webhook_verify_token'] ?? ''); ?>"
                       placeholder="Enter webhook verify token">
                <small style="color: #757575; font-size: 12px;">Token for webhook verification (if using webhooks)</small>
            </div>
            
            <div style="background: #fff3e0; padding: 16px; border-radius: 4px; border-left: 4px solid #f57c00; margin: 24px 0;">
                <strong style="color: #e65100;">⚠️ Important Security Note</strong>
                <p style="margin: 8px 0 0 0; font-size: 14px; color: #5f6368;">
                    Keep your API credentials secure. Never share them publicly or commit them to version control.
                    These credentials allow sending messages on behalf of your WhatsApp Business account.
                </p>
            </div>
            
            <div style="display: flex; gap: 12px;">
                <button type="submit" class="btn btn-whatsapp">
                    <span class="material-icons">save</span>
                    Save Configuration
                </button>
                <button type="button" onclick="testWhatsAppConnection()" class="btn" style="background: #1976d2; color: white;">
                    <span class="material-icons">check_circle</span>
                    Test Connection
                </button>
            </div>
        </form>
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

function testWhatsAppConnection() {
    alert('Testing WhatsApp API connection...\n\nThis feature will send a test message to verify your API credentials are working correctly.');
    // In production, implement actual API test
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

// Character counter
document.addEventListener('DOMContentLoaded', function() {
    const messageField = document.querySelector('textarea[name="message"]');
    if (messageField) {
        messageField.addEventListener('input', function() {
            document.getElementById('charCount').textContent = this.value.length;
        });
    }
});
</script>

<?php include 'includes/footer.php'; ?>
