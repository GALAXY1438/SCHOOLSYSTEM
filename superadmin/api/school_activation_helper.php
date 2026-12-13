<?php
/**
 * School Activation Helper
 * 
 * Include this file in your school's SMS system to check activation status
 * 
 * Usage:
 * 1. Copy this file to your school's SMS folder
 * 2. Set your API_KEY constant
 * 3. Call checkSchoolActivation() before any critical operations
 */

// Configuration
define('CENTRAL_API_URL', 'https://api.yourdomain.com/api/check_activation.php');
define('SCHOOL_API_KEY', 'YOUR_API_KEY_HERE'); // Replace with your school's API key

/**
 * Check if school is activated
 * 
 * @return array Response with activation status
 */
function checkSchoolActivation() {
    try {
        $ch = curl_init(CENTRAL_API_URL);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode(['api_key' => SCHOOL_API_KEY]),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_TIMEOUT => 10
        ]);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($httpCode === 200) {
            $result = json_decode($response, true);
            return $result;
        }
        
        return [
            'success' => false,
            'error' => 'Unable to verify activation status'
        ];
        
    } catch (Exception $e) {
        return [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
}

/**
 * Block access if school is deactivated
 * Call this at the top of important pages
 */
function requireActiveSchool() {
    $status = checkSchoolActivation();
    
    if (!$status['success'] || !$status['is_active']) {
        // Show deactivation message
        ?>
        <!DOCTYPE html>
        <html>
        <head>
            <title>System Deactivated</title>
            <link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet">
            <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700&display=swap" rel="stylesheet">
            <style>
                body {
                    font-family: 'Roboto', sans-serif;
                    background: #f5f5f5;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    min-height: 100vh;
                    margin: 0;
                }
                .deactivation-card {
                    background: white;
                    border-radius: 8px;
                    padding: 48px;
                    max-width: 500px;
                    text-align: center;
                    box-shadow: 0 4px 20px rgba(0,0,0,0.1);
                }
                .icon {
                    width: 100px;
                    height: 100px;
                    background: #ffebee;
                    border-radius: 50%;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    margin: 0 auto 24px;
                }
                .icon .material-icons {
                    font-size: 64px;
                    color: #f44336;
                }
                h1 {
                    font-size: 28px;
                    font-weight: 500;
                    color: #202124;
                    margin-bottom: 16px;
                }
                p {
                    font-size: 16px;
                    color: #5f6368;
                    line-height: 1.6;
                    margin-bottom: 32px;
                }
                .contact-info {
                    background: #f5f5f5;
                    padding: 16px;
                    border-radius: 4px;
                    font-size: 14px;
                    color: #5f6368;
                }
            </style>
        </head>
        <body>
            <div class="deactivation-card">
                <div class="icon">
                    <span class="material-icons">block</span>
                </div>
                <h1>System Deactivated</h1>
                <p>
                    <?php echo htmlspecialchars($status['message'] ?? 'Your school system has been deactivated. Please contact support to reactivate your account.'); ?>
                </p>
                <div class="contact-info">
                    <strong>Need Help?</strong><br>
                    Contact your system administrator
                </div>
            </div>
        </body>
        </html>
        <?php
        exit;
    }
}
