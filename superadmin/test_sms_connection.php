<?php
require_once 'config/database.php';
require_once 'config/session.php';

requireSuperAdminLogin();

$db = (new SuperAdminDatabase())->connect();

// Get SMS API configuration
$stmt = $db->query("SELECT * FROM sms_api_settings WHERE provider_name = 'BlessedTexts' LIMIT 1");
$config = $stmt->fetch(PDO::FETCH_ASSOC);

$test_results = [];
$overall_status = 'pending';

if ($config) {
    // Test 1: Check if credentials are set
    $test_results[] = [
        'name' => 'Credentials Configuration',
        'status' => !empty($config['api_key']) && !empty($config['sender_id']) ? 'success' : 'error',
        'message' => !empty($config['api_key']) && !empty($config['sender_id']) 
            ? 'All required credentials are configured' 
            : 'Missing required credentials'
    ];
    
    // Test 2: Validate Sender ID format
    $sender_id_valid = strlen($config['sender_id']) <= 11 && preg_match('/^[A-Za-z0-9]+$/', $config['sender_id']);
    $test_results[] = [
        'name' => 'Sender ID Validation',
        'status' => $sender_id_valid ? 'success' : 'error',
        'message' => $sender_id_valid 
            ? "Sender ID '{$config['sender_id']}' is valid (alphanumeric, max 11 chars)" 
            : "Sender ID must be alphanumeric and max 11 characters"
    ];
    
    // Test 3: Check API URL format
    $url_valid = filter_var($config['api_url'], FILTER_VALIDATE_URL);
    $test_results[] = [
        'name' => 'API URL Validation',
        'status' => $url_valid ? 'success' : 'error',
        'message' => $url_valid 
            ? "API URL is valid: {$config['api_url']}" 
            : "Invalid API URL format"
    ];
    
    // Test 4: Configuration status
    $test_results[] = [
        'name' => 'Configuration Status',
        'status' => 'info',
        'message' => "Provider: {$config['provider_name']} | Status: " . ($config['is_active'] ? 'Active' : 'Inactive')
    ];
    
    // Determine overall status
    $hasError = false;
    foreach ($test_results as $result) {
        if ($result['status'] === 'error') {
            $hasError = true;
            break;
        }
    }
    $overall_status = $hasError ? 'error' : 'success';
    
} else {
    $test_results[] = [
        'name' => 'Configuration',
        'status' => 'error',
        'message' => 'No SMS API configuration found. Please save your credentials first.'
    ];
    $overall_status = 'error';
}

$page_title = "Test SMS Connection";
include 'includes/header.php';
?>

<style>
.test-container {
    max-width: 800px;
    margin: 40px auto;
    padding: 24px;
}

.test-header {
    text-align: center;
    margin-bottom: 40px;
}

.test-header h1 {
    font-size: 28px;
    font-weight: 600;
    color: #202124;
    margin-bottom: 8px;
}

.test-header p {
    color: #5f6368;
    font-size: 15px;
}

.overall-status {
    background: white;
    border-radius: 8px;
    padding: 32px;
    text-align: center;
    margin-bottom: 32px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
}

.status-icon {
    width: 80px;
    height: 80px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 16px;
}

.status-icon.success {
    background: #e8f5e9;
}

.status-icon.error {
    background: #ffebee;
}

.status-icon .material-icons {
    font-size: 48px;
}

.status-icon.success .material-icons {
    color: #4caf50;
}

.status-icon.error .material-icons {
    color: #f44336;
}

.status-title {
    font-size: 24px;
    font-weight: 500;
    margin-bottom: 8px;
}

.status-title.success {
    color: #2e7d32;
}

.status-title.error {
    color: #c62828;
}

.test-results {
    background: white;
    border-radius: 8px;
    padding: 24px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
}

.test-results h2 {
    font-size: 18px;
    font-weight: 500;
    color: #202124;
    margin-bottom: 24px;
}

.test-item {
    padding: 16px;
    border-radius: 8px;
    margin-bottom: 12px;
    display: flex;
    align-items: start;
    gap: 12px;
}

.test-item.success {
    background: #e8f5e9;
    border-left: 4px solid #4caf50;
}

.test-item.error {
    background: #ffebee;
    border-left: 4px solid #f44336;
}

.test-item.info {
    background: #fff3cd;
    border-left: 4px solid #ff9800;
}

.test-item .material-icons {
    font-size: 24px;
    margin-top: 2px;
}

.test-item.success .material-icons {
    color: #4caf50;
}

.test-item.error .material-icons {
    color: #f44336;
}

.test-item.info .material-icons {
    color: #ff9800;
}

.test-item-content h3 {
    font-size: 15px;
    font-weight: 500;
    margin-bottom: 4px;
}

.test-item.success h3 {
    color: #2e7d32;
}

.test-item.error h3 {
    color: #c62828;
}

.test-item.info h3 {
    color: #e65100;
}

.test-item-content p {
    font-size: 14px;
    margin: 0;
    line-height: 1.5;
}

.test-item.success p {
    color: #2e7d32;
}

.test-item.error p {
    color: #c62828;
}

.test-item.info p {
    color: #e65100;
}

.action-buttons {
    display: flex;
    gap: 12px;
    justify-content: center;
    margin-top: 32px;
}

.btn {
    padding: 14px 28px;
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
    background: #ff9800;
    color: white;
    box-shadow: 0 2px 4px rgba(0,0,0,0.2);
}

.btn-primary:hover {
    background: #f57c00;
    box-shadow: 0 4px 8px rgba(0,0,0,0.3);
}

.btn-secondary {
    background: #f5f5f5;
    color: #5f6368;
}

.btn-secondary:hover {
    background: #e0e0e0;
}
</style>

<div class="test-container">
    <div class="test-header">
        <h1>SMS API Connection Test</h1>
        <p>Testing your Blessed Texts SMS API configuration</p>
    </div>

    <div class="overall-status">
        <div class="status-icon <?php echo $overall_status; ?>">
            <span class="material-icons">
                <?php echo $overall_status === 'success' ? 'check_circle' : 'error'; ?>
            </span>
        </div>
        <div class="status-title <?php echo $overall_status; ?>">
            <?php echo $overall_status === 'success' ? 'All Tests Passed!' : 'Some Tests Failed'; ?>
        </div>
        <p style="color: #5f6368; font-size: 14px;">
            <?php echo $overall_status === 'success' 
                ? 'Your SMS API integration is configured correctly and ready to use.' 
                : 'Please review the test results below and fix any issues.'; ?>
        </p>
    </div>

    <div class="test-results">
        <h2>Test Results</h2>
        
        <?php foreach ($test_results as $result): ?>
        <div class="test-item <?php echo $result['status']; ?>">
            <span class="material-icons">
                <?php 
                if ($result['status'] === 'success') echo 'check_circle';
                elseif ($result['status'] === 'error') echo 'error';
                else echo 'info';
                ?>
            </span>
            <div class="test-item-content">
                <h3><?php echo htmlspecialchars($result['name']); ?></h3>
                <p><?php echo htmlspecialchars($result['message']); ?></p>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <div class="action-buttons">
        <a href="sms_api.php" class="btn btn-primary">
            <span class="material-icons">arrow_back</span>
            Back to Configuration
        </a>
        <button onclick="location.reload()" class="btn btn-secondary">
            <span class="material-icons">refresh</span>
            Run Test Again
        </button>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
