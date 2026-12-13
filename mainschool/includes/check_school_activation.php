<?php
/**
 * School Activation Check for SMS System
 * Include this file in your SMS system to check activation status
 * 
 * This file is automatically included by config/session.php
 */

// Load school configuration
require_once __DIR__ . '/../config/school_config.php';

/**
 * Check if school is activated
 * 
 * @return array Response with activation status
 */
function checkSchoolActivation() {
    // Skip check if disabled or API key not configured
    if (!ENABLE_ACTIVATION_CHECK || SCHOOL_API_KEY === 'YOUR_API_KEY_HERE') {
        return [
            'success' => true,
            'is_active' => true,
            'message' => 'Activation check disabled or API key not configured'
        ];
    }
    
    try {
        $ch = curl_init(CENTRAL_API_URL);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode(['api_key' => SCHOOL_API_KEY]),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_TIMEOUT => 5
        ]);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($httpCode === 200) {
            $result = json_decode($response, true);
            return $result;
        }
        
        // If API fails, allow access (fail-safe)
        return [
            'success' => true,
            'is_active' => true,
            'error' => 'Unable to verify activation status - allowing access'
        ];
        
    } catch (Exception $e) {
        // If check fails, allow access (fail-safe)
        return [
            'success' => true,
            'is_active' => true,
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
    
    // Only block if explicitly deactivated
    if ($status['success'] && isset($status['is_active']) && !$status['is_active']) {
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
                    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    min-height: 100vh;
                    margin: 0;
                }
                .deactivation-card {
                    background: white;
                    border-radius: 12px;
                    padding: 48px;
                    max-width: 500px;
                    text-align: center;
                    box-shadow: 0 20px 60px rgba(0,0,0,0.3);
                    animation: slideIn 0.5s ease;
                }
                @keyframes slideIn {
                    from {
                        opacity: 0;
                        transform: translateY(-30px);
                    }
                    to {
                        opacity: 1;
                        transform: translateY(0);
                    }
                }
                .icon {
                    width: 120px;
                    height: 120px;
                    background: #ffebee;
                    border-radius: 50%;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    margin: 0 auto 24px;
                    animation: pulse 2s infinite;
                }
                @keyframes pulse {
                    0%, 100% { transform: scale(1); }
                    50% { transform: scale(1.05); }
                }
                .icon .material-icons {
                    font-size: 72px;
                    color: #f44336;
                }
                h1 {
                    font-size: 32px;
                    font-weight: 600;
                    color: #202124;
                    margin-bottom: 16px;
                }
                p {
                    font-size: 16px;
                    color: #5f6368;
                    line-height: 1.8;
                    margin-bottom: 32px;
                }
                .contact-info {
                    background: #f5f5f5;
                    padding: 20px;
                    border-radius: 8px;
                    font-size: 14px;
                    color: #5f6368;
                }
                .contact-info strong {
                    display: block;
                    color: #202124;
                    margin-bottom: 8px;
                    font-size: 16px;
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
                    <strong>Need Help?</strong>
                    Contact your system administrator to reactivate your account.
                </div>
            </div>
        </body>
        </html>
        <?php
        exit;
    }
}
