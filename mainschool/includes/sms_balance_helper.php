<?php
/**
 * SMS Balance Helper
 * Functions to check SMS balance from BlessedTexts API
 */

/**
 * Get SMS balance from BlessedTexts API
 * 
 * @param PDO $db Database connection
 * @return array ['success' => bool, 'balance' => int, 'message' => string]
 */
function getSMSBalance($db) {
    try {
        // Get API credentials - check if api_secret column exists first
        $columns = ['api_key'];
        
        // Check if api_secret column exists
        try {
            $stmt = $db->query("SHOW COLUMNS FROM api_settings LIKE 'api_secret'");
            if ($stmt->fetch()) {
                $columns[] = 'api_secret';
            }
        } catch (Exception $e) {
            // Column doesn't exist, continue with just api_key
        }
        
        $column_list = implode(', ', $columns);
        $stmt = $db->query("SELECT $column_list FROM api_settings WHERE api_type = 'sms' LIMIT 1");
        $sms_config = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$sms_config || empty($sms_config['api_key'])) {
            return [
                'success' => false,
                'balance' => 0,
                'message' => 'SMS API not configured. Please configure your SMS settings.',
                'cached' => false,
                'demo_mode' => true
            ];
        }
        
        // BlessedTexts API endpoint for balance check
        $api_url = "https://api.blessedtexts.com/api/balance";
        
        // Prepare request data
        $post_data = ['api_key' => $sms_config['api_key']];
        
        // Add api_secret if it exists
        if (isset($sms_config['api_secret']) && !empty($sms_config['api_secret'])) {
            $post_data['api_secret'] = $sms_config['api_secret'];
        }
        
        // Prepare request
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $api_url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post_data));
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curl_error = curl_error($ch);
        curl_close($ch);
        
        if ($curl_error) {
            return [
                'success' => false,
                'balance' => 0,
                'message' => 'Connection error: ' . $curl_error,
                'cached' => false
            ];
        }
        
        if ($http_code != 200) {
            // Provide more helpful error messages
            $error_message = 'API error (HTTP ' . $http_code . ')';
            
            if ($http_code == 404) {
                $error_message = 'API endpoint not found. Please verify your SMS provider configuration.';
            } elseif ($http_code == 401 || $http_code == 403) {
                $error_message = 'Authentication failed. Please check your API credentials.';
            } elseif ($http_code == 0) {
                $error_message = 'Cannot connect to SMS provider. Please check your internet connection.';
            }
            
            return [
                'success' => false,
                'balance' => 0,
                'message' => $error_message,
                'cached' => false
            ];
        }
        
        $result = json_decode($response, true);
        
        if (isset($result['success']) && $result['success']) {
            return [
                'success' => true,
                'balance' => (int)($result['balance'] ?? 0),
                'message' => 'Balance retrieved successfully',
                'cached' => false
            ];
        } else {
            return [
                'success' => false,
                'balance' => 0,
                'message' => $result['message'] ?? 'Unknown error',
                'cached' => false
            ];
        }
        
    } catch (Exception $e) {
        return [
            'success' => false,
            'balance' => 0,
            'message' => 'Error: ' . $e->getMessage(),
            'cached' => false
        ];
    }
}

/**
 * Get cached SMS balance (to avoid too many API calls)
 * Cache is valid for 1 hour
 * 
 * @param PDO $db Database connection
 * @return array ['success' => bool, 'balance' => int, 'message' => string, 'cached' => bool]
 */
function getCachedSMSBalance($db) {
    try {
        // Check if we have a recent cache
        $cache_file = __DIR__ . '/../cache/sms_balance_cache.json';
        
        if (file_exists($cache_file)) {
            $cache_data = json_decode(file_get_contents($cache_file), true);
            $cache_time = $cache_data['timestamp'] ?? 0;
            
            // Cache is valid for 1 hour
            if (time() - $cache_time < 3600) {
                return [
                    'success' => true,
                    'balance' => $cache_data['balance'] ?? 0,
                    'message' => 'Balance from cache',
                    'cached' => true,
                    'last_updated' => date('Y-m-d H:i:s', $cache_time)
                ];
            }
        }
        
        // Cache expired or doesn't exist, get fresh balance
        $balance_data = getSMSBalance($db);
        
        if ($balance_data['success']) {
            // Save to cache
            $cache_dir = dirname($cache_file);
            if (!file_exists($cache_dir)) {
                mkdir($cache_dir, 0777, true);
            }
            
            file_put_contents($cache_file, json_encode([
                'balance' => $balance_data['balance'],
                'timestamp' => time()
            ]));
            
            $balance_data['cached'] = false;
            $balance_data['last_updated'] = date('Y-m-d H:i:s');
        }
        
        return $balance_data;
        
    } catch (Exception $e) {
        return [
            'success' => false,
            'balance' => 0,
            'message' => 'Error: ' . $e->getMessage(),
            'cached' => false
        ];
    }
}

/**
 * Refresh SMS balance cache
 * 
 * @param PDO $db Database connection
 * @return array Balance data
 */
function refreshSMSBalanceCache($db) {
    $cache_file = __DIR__ . '/../cache/sms_balance_cache.json';
    
    // Delete cache file
    if (file_exists($cache_file)) {
        unlink($cache_file);
    }
    
    // Get fresh balance
    return getCachedSMSBalance($db);
}
?>
