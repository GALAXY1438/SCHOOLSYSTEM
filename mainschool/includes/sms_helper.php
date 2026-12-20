<?php
/**
 * BlessedTexts SMS API Helper Class
 * 
 * This class provides methods to interact with the BlessedTexts SMS API
 * Base URL: https://sms.blessedtexts.com/api/sms/v1
 */

class BlessedTextsSMS {
    private $api_key;
    private $sender_id;
    private $base_url = 'https://sms.blessedtexts.com/api/sms/v1';
    
    /**
     * Constructor
     * 
     * @param string $api_key Your BlessedTexts API key
     * @param string $sender_id Your approved sender ID
     */
    public function __construct($api_key, $sender_id) {
        $this->api_key = $api_key;
        $this->sender_id = $sender_id;
    }
    
    /**
     * Send SMS to single or multiple recipients
     * 
     * @param string|array $phone Phone number(s) - can be single or comma-separated
     * @param string $message Message to send
     * @param string|null $attachment Optional file attachment path
     * @return array Response with success status and details
     */
    public function sendSMS($phone, $message, $attachment = null) {
        $endpoint = $this->base_url . '/sendsms';
        
        $data = [
            'api_key' => $this->api_key,
            'sender_id' => $this->sender_id,
            'message' => $message,
            'phone' => is_array($phone) ? implode(',', $phone) : $phone
        ];
        
        if ($attachment && file_exists($attachment)) {
            // Use multipart/form-data for file upload
            return $this->sendWithAttachment($endpoint, $data, $attachment);
        }
        
        return $this->makeRequest($endpoint, $data);
    }
    
    /**
     * Send different messages to different recipients
     * 
     * @param array $messages Array of ['phone' => '254...', 'message' => 'text']
     * @return array Response with success status and details
     */
    public function sendMultipleMessages($messages) {
        $endpoint = $this->base_url . '/sendsms';
        
        $data = [
            'api_key' => $this->api_key,
            'sender_id' => $this->sender_id,
            'messages' => $messages
        ];
        
        return $this->makeRequest($endpoint, $data);
    }
    
    /**
     * Get SMS credit balance
     * 
     * @return array Response with balance information
     */
    public function getBalance() {
        $endpoint = $this->base_url . '/credit-balance';
        
        $data = [
            'api_key' => $this->api_key
        ];
        
        return $this->makeRequest($endpoint, $data, 'GET');
    }
    
    /**
     * Upload contacts to address book
     * 
     * @param array $contacts Array of contact details
     * @param int|null $group_id Optional group ID
     * @return array Response with success status
     */
    public function uploadContacts($contacts, $group_id = null) {
        $endpoint = 'https://sms.blessedtexts.com/api/contacts/v1/upload';
        
        $data = [
            'api_key' => $this->api_key,
            'contacts' => $contacts
        ];
        
        if ($group_id) {
            $data['group_id'] = $group_id;
        }
        
        return $this->makeRequest($endpoint, $data);
    }
    
    /**
     * Make HTTP request to API
     * 
     * @param string $endpoint API endpoint URL
     * @param array $data Request data
     * @param string $method HTTP method (POST or GET)
     * @return array Parsed response
     */
    private function makeRequest($endpoint, $data, $method = 'POST') {
        try {
            if ($method == 'GET') {
                $endpoint .= '?' . http_build_query($data);
                $ch = curl_init($endpoint);
                curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'GET');
            } else {
                $ch = curl_init($endpoint);
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
                curl_setopt($ch, CURLOPT_HTTPHEADER, [
                    'Content-Type: application/json',
                    'Accept: application/json'
                ]);
            }
            
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
            curl_setopt($ch, CURLOPT_TIMEOUT, 20);
            
            $response = curl_exec($ch);
            $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curl_error = curl_error($ch);
            curl_close($ch);
            
            if ($curl_error) {
                return [
                    'success' => false,
                    'error' => 'Connection error: ' . $curl_error
                ];
            }
            
            $result = json_decode($response, true);
            
            // Handle balance check response
            if (isset($result['status_code']) && $result['status_code'] == '1000' && isset($result['balance'])) {
                return [
                    'success' => true,
                    'balance' => $result['balance']
                ];
            }
            
            // Handle SMS send response (array of results)
            if (is_array($result) && isset($result[0])) {
                $first_result = $result[0];
                
                if ($first_result['status_code'] == '1000') {
                    return [
                        'success' => true,
                        'message_id' => $first_result['message_id'] ?? '',
                        'phone' => $first_result['phone'] ?? '',
                        'cost' => $first_result['message_cost'] ?? '0',
                        'status_desc' => $first_result['status_desc'] ?? 'Success'
                    ];
                } else {
                    return [
                        'success' => false,
                        'error' => $this->getErrorMessage($first_result['status_code'])
                    ];
                }
            }
            
            return [
                'success' => false,
                'error' => 'Unexpected response format'
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Send SMS with file attachment
     * 
     * @param string $endpoint API endpoint
     * @param array $data Request data
     * @param string $attachment File path
     * @return array Response
     */
    private function sendWithAttachment($endpoint, $data, $attachment) {
        try {
            $ch = curl_init($endpoint);
            
            $post_data = [
                'api_key' => $data['api_key'],
                'sender_id' => $data['sender_id'],
                'message' => $data['message'],
                'phone' => $data['phone'],
                'attachment' => new CURLFile($attachment)
            ];
            
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $post_data);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
            curl_setopt($ch, CURLOPT_TIMEOUT, 20);
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Accept: application/json'
            ]);
            
            $response = curl_exec($ch);
            $curl_error = curl_error($ch);
            curl_close($ch);
            
            if ($curl_error) {
                return [
                    'success' => false,
                    'error' => 'Connection error: ' . $curl_error
                ];
            }
            
            $result = json_decode($response, true);
            
            if (is_array($result) && isset($result[0]) && $result[0]['status_code'] == '1000') {
                return [
                    'success' => true,
                    'message_id' => $result[0]['message_id'] ?? '',
                    'phone' => $result[0]['phone'] ?? '',
                    'cost' => $result[0]['message_cost'] ?? '0'
                ];
            }
            
            return [
                'success' => false,
                'error' => isset($result[0]) ? $this->getErrorMessage($result[0]['status_code']) : 'Unknown error'
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Get error message from status code
     * 
     * @param string $status_code API status code
     * @return string Error message
     */
    private function getErrorMessage($status_code) {
        $errors = [
            '1000' => 'Success',
            '1001' => 'Missing API Key',
            '1002' => 'Invalid API Key',
            '1003' => 'Missing Sender ID',
            '1004' => 'Invalid Sender ID',
            '1005' => 'Missing Message',
            '1006' => 'Missing Phone number',
            '1007' => 'Invalid Phone numbers format',
            '1008' => 'Invalid Phone number',
            '1009' => 'Low bulk credits'
        ];
        
        return $errors[$status_code] ?? 'Unknown error (Code: ' . $status_code . ')';
    }
    
    /**
     * Format phone number to international format
     * 
     * @param string $phone Phone number in any format
     * @return string Formatted phone number (254XXXXXXXXX)
     */
    public static function formatPhoneNumber($phone) {
        // Remove spaces and special characters
        $phone = preg_replace('/[^0-9]/', '', $phone);
        
        // Convert to international format
        if (substr($phone, 0, 1) == '0') {
            // 0722XXXXXX -> 254722XXXXXX
            $phone = '254' . substr($phone, 1);
        } elseif (substr($phone, 0, 3) != '254' && strlen($phone) == 9) {
            // 722XXXXXX -> 254722XXXXXX
            $phone = '254' . $phone;
        }
        
        return $phone;
    }
}

/**
 * SMS Template Helper Functions
 */

/**
 * Get all SMS templates
 * 
 * @param PDO $db Database connection
 * @param string|null $category Filter by category
 * @return array List of templates
 */
function getSMSTemplates($db, $category = null) {
    try {
        if ($category) {
            $stmt = $db->prepare("SELECT * FROM sms_templates WHERE category = :category AND is_active = 1 ORDER BY template_name ASC");
            $stmt->execute([':category' => $category]);
        } else {
            $stmt = $db->query("SELECT * FROM sms_templates WHERE is_active = 1 ORDER BY category, template_name ASC");
        }
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        return [];
    }
}

/**
 * Get a single SMS template by ID
 * 
 * @param PDO $db Database connection
 * @param int $template_id Template ID
 * @return array|false Template data or false
 */
function getSMSTemplate($db, $template_id) {
    try {
        $stmt = $db->prepare("SELECT * FROM sms_templates WHERE id = :id");
        $stmt->execute([':id' => $template_id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        return false;
    }
}

/**
 * Replace placeholders in SMS template
 * 
 * @param string $message Template message with placeholders
 * @param array $data Associative array of placeholder => value
 * @return string Message with placeholders replaced
 */
function replaceSMSPlaceholders($message, $data) {
    foreach ($data as $key => $value) {
        $message = str_replace('{' . $key . '}', $value, $message);
    }
    return $message;
}

/**
 * Get template categories
 * 
 * @param PDO $db Database connection
 * @return array List of unique categories
 */
function getSMSTemplateCategories($db) {
    try {
        $stmt = $db->query("SELECT DISTINCT category FROM sms_templates WHERE is_active = 1 ORDER BY category ASC");
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    } catch (Exception $e) {
        return ['General', 'Onboarding', 'Payroll', 'Leave', 'HR', 'Performance'];
    }
}
?>

