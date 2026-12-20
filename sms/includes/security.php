<?php
/**
 * Security Helper Functions
 */

class Security {
    private $db;
    
    public function __construct($db = null) {
        $this->db = $db;
        $this->initializeDatabase();
    }
    
    private function initializeDatabase() {
        if (!$this->db) return;
        
        try {
            // Tables are created via database_schema.sql
        } catch (Exception $e) {
            error_log("Security initialization error: " . $e->getMessage());
        }
    }
    
    public static function getClientIP() {
        $ip_keys = array(
            'HTTP_CLIENT_IP',
            'HTTP_X_FORWARDED_FOR',
            'HTTP_X_FORWARDED',
            'HTTP_X_CLUSTER_CLIENT_IP',
            'HTTP_FORWARDED_FOR',
            'HTTP_FORWARDED',
            'REMOTE_ADDR'
        );
        
        foreach ($ip_keys as $key) {
            if (array_key_exists($key, $_SERVER) === true) {
                foreach (explode(',', $_SERVER[$key]) as $ip) {
                    $ip = trim($ip);
                    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false) {
                        return $ip;
                    }
                }
            }
        }
        
        return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    }
    
    public function isIPBlocked($ip = null) {
        if (!$this->db) return false;
        
        $ip = $ip ?? self::getClientIP();
        
        try {
            $stmt = $this->db->prepare("SELECT blocked_until FROM blocked_ips WHERE ip_address = :ip AND blocked_until > NOW()");
            $stmt->execute([':ip' => $ip]);
            return $stmt->rowCount() > 0;
        } catch (Exception $e) {
            error_log("IP block check error: " . $e->getMessage());
            return false;
        }
    }
    
    public function checkRateLimit($username = null, $max_attempts = 5, $time_window = 300, $lockout_duration = null) {
        if (!$this->db) {
            return ['allowed' => true, 'remaining' => $max_attempts, 'reset_time' => 0];
        }
        
        $ip = self::getClientIP();
        
        if ($this->isIPBlocked($ip)) {
            return [
                'allowed' => false,
                'remaining' => 0,
                'reset_time' => $this->getBlockedUntilTime($ip),
                'message' => 'Your IP has been temporarily blocked due to too many failed attempts.'
            ];
        }
        
        try {
            $this->cleanOldAttempts($time_window);
            
            $query = "SELECT COUNT(*) as count, MIN(attempt_time) as first_attempt 
                     FROM login_attempts 
                     WHERE ip_address = :ip 
                     AND success = 0 
                     AND attempt_time > DATE_SUB(NOW(), INTERVAL :window SECOND)";
            
            if ($username) {
                $query .= " AND username = :username";
            }
            
            $stmt = $this->db->prepare($query);
            $stmt->bindParam(':ip', $ip);
            $stmt->bindParam(':window', $time_window, PDO::PARAM_INT);
            
            if ($username) {
                $stmt->bindParam(':username', $username);
            }
            
            $stmt->execute();
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            
            $attempts = (int)$result['count'];
            $remaining = max(0, $max_attempts - $attempts);
            
            $reset_time = 0;
            if ($result['first_attempt']) {
                $first_attempt_time = strtotime($result['first_attempt']);
                $reset_time = $first_attempt_time + $time_window;
            }
            
            if ($attempts >= $max_attempts) {
                // A lockout duration of 0 means "do not block the IP".
                if ($lockout_duration === null) {
                    $lockout_duration = $time_window;
                }
                if ((int)$lockout_duration > 0) {
                    $this->blockIP($ip, (int)$lockout_duration, $attempts);
                }
                
                return [
                    'allowed' => false,
                    'remaining' => 0,
                    'reset_time' => time() + ((int)$lockout_duration ?: $time_window),
                    'message' => 'Too many failed login attempts. Please try again in ' . ceil(((int)$lockout_duration ?: $time_window) / 60) . ' minutes.'
                ];
            }
            
            return [
                'allowed' => true,
                'remaining' => $remaining,
                'reset_time' => $reset_time
            ];
            
        } catch (Exception $e) {
            error_log("Rate limit check error: " . $e->getMessage());
            return ['allowed' => true, 'remaining' => $max_attempts, 'reset_time' => 0];
        }
    }
    
    public function logLoginAttempt($username, $success = false) {
        if (!$this->db) return;
        
        $ip = self::getClientIP();
        $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
        
        try {
            $stmt = $this->db->prepare("INSERT INTO login_attempts (ip_address, username, attempt_time, success, user_agent) VALUES (:ip, :username, NOW(), :success, :user_agent)");
            
            $stmt->execute([
                ':ip' => $ip,
                ':username' => $username,
                ':success' => $success ? 1 : 0,
                ':user_agent' => $user_agent
            ]);
            
            if ($success) {
                $this->clearFailedAttempts($ip, $username);
            }
            
        } catch (Exception $e) {
            error_log("Login attempt logging error: " . $e->getMessage());
        }
    }
    
    private function blockIP($ip, $duration = 300, $attempts = 0) {
        if (!$this->db) return;
        
        $duration = max(1, (int)$duration);
        $reason = "Too many failed login attempts ($attempts)";
        
        try {
            $stmt = $this->db->prepare(
                "INSERT INTO blocked_ips (ip_address, blocked_at, blocked_until, reason, attempts_count) "
                . "VALUES (:ip, NOW(), DATE_ADD(NOW(), INTERVAL $duration SECOND), :reason, :attempts) "
                . "ON DUPLICATE KEY UPDATE blocked_at = NOW(), "
                . "blocked_until = DATE_ADD(NOW(), INTERVAL $duration SECOND), "
                . "attempts_count = attempts_count + 1"
            );
            
            $stmt->execute([
                ':ip' => $ip,
                ':reason' => $reason,
                ':attempts' => (int)$attempts
            ]);
            
        } catch (Exception $e) {
            error_log("IP blocking error: " . $e->getMessage());
        }
    }
    
    private function getBlockedUntilTime($ip) {
        if (!$this->db) return 0;
        
        try {
            $stmt = $this->db->prepare("SELECT UNIX_TIMESTAMP(blocked_until) as until_time FROM blocked_ips WHERE ip_address = :ip AND blocked_until > NOW()");
            $stmt->execute([':ip' => $ip]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            
            return $result ? (int)$result['until_time'] : 0;
        } catch (Exception $e) {
            return 0;
        }
    }
    
    private function clearFailedAttempts($ip, $username) {
        if (!$this->db) return;
        
        try {
            $stmt = $this->db->prepare("DELETE FROM login_attempts WHERE ip_address = :ip AND username = :username AND success = 0");
            $stmt->execute([':ip' => $ip, ':username' => $username]);
        } catch (Exception $e) {
            error_log("Clear failed attempts error: " . $e->getMessage());
        }
    }
    
    private function cleanOldAttempts($time_window = 300) {
        if (!$this->db) return;
        
        try {
            $this->db->exec("DELETE FROM login_attempts WHERE attempt_time < DATE_SUB(NOW(), INTERVAL $time_window SECOND)");
            $this->db->exec("DELETE FROM blocked_ips WHERE blocked_until < NOW()");
        } catch (Exception $e) {
            error_log("Clean old attempts error: " . $e->getMessage());
        }
    }
    
    public static function sanitizeInput($input, $type = 'string') {
        if (is_array($input)) {
            return array_map(function($item) use ($type) {
                return self::sanitizeInput($item, $type);
            }, $input);
        }
        
        // Remove null bytes
        $input = str_replace(chr(0), '', $input);
        
        switch ($type) {
            case 'email':
                return filter_var($input, FILTER_SANITIZE_EMAIL);
            case 'int':
                return filter_var($input, FILTER_SANITIZE_NUMBER_INT);
            case 'float':
                return filter_var($input, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
            case 'url':
                return filter_var($input, FILTER_SANITIZE_URL);
            case 'username':
                // Remove HTML tags first, then keep only alphanumeric, underscore, dash, dot
                $input = strip_tags($input);
                return preg_replace('/[^a-zA-Z0-9_\-\.]/', '', $input);
            case 'string':
            default:
                $input = strip_tags($input);
                $input = htmlspecialchars($input, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                return trim($input);
        }
    }
    
    public static function generateCSRFToken() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        
        if (!isset($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        
        return $_SESSION['csrf_token'];
    }
    
    public static function verifyCSRFToken($token) {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        
        return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
    }
    
    public function logSecurityEvent($event_type, $details = '') {
        if (!$this->db) return;
        
        try {
            $ip = self::getClientIP();
            $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
            $user_id = $_SESSION['user_id'] ?? null;
            
            $stmt = $this->db->prepare("INSERT INTO security_logs (event_type, ip_address, user_id, user_agent, details, created_at) VALUES (:type, :ip, :user_id, :user_agent, :details, NOW())");
            
            $stmt->execute([
                ':type' => $event_type,
                ':ip' => $ip,
                ':user_id' => $user_id,
                ':user_agent' => $user_agent,
                ':details' => $details
            ]);
        } catch (Exception $e) {
            error_log("Security event logging error: " . $e->getMessage());
        }
    }
}
?>
