<?php
/**
 * Activation System Configuration
 * This file contains settings for connecting to the SuperAdmin API
 */

// SuperAdmin API Configuration (legacy/optional fallback — offline keys are primary)
define('SUPERADMIN_API_URL', 'http://localhost/schoolmanagementsystem/superadmin/api');
define('SUPERADMIN_CHECK_ACTIVATION_URL', SUPERADMIN_API_URL . '/check_activation.php');
define('SUPERADMIN_VALIDATE_ACTIVATION_URL', SUPERADMIN_API_URL . '/validate_activation.php');

require_once __DIR__ . '/license.php';

// School Database Name - follows the configured database for each school
if (!class_exists('Env', false)) {
    require_once __DIR__ . '/env.php';
}
$schoolDbName = 'mainschool';
try {
    $schoolDbName = Env::get('DB_NAME', 'mainschool');
} catch (Throwable $e) {
    // .env missing; keep the fallback
}
define('SCHOOL_DB_NAME', $schoolDbName);

/**
 * Check if school is activated
 * @return array Activation status
 */
function checkSchoolActivation() {
    // Local-first check: the school's own settings are authoritative.
    try {
        require_once __DIR__ . '/database.php';
        $localDb = (new Database())->connect();
        $row = $localDb->query(
            "SELECT school_name, is_activated, activated_at, activation_expiry,
                    subscription_active, subscription_expiry
             FROM school_settings WHERE id = 1 LIMIT 1"
        )->fetch(PDO::FETCH_ASSOC);

        if ($row) {
            $isActivated = (int)$row['is_activated'] === 1;
            $subActive = (int)$row['subscription_active'] === 1;
            $expiry = $row['activation_expiry'] ?: $row['subscription_expiry'];
            $notExpired = true;
            if (!empty($expiry)) {
                try {
                    $notExpired = new DateTime($expiry) >= new DateTime('today');
                } catch (Throwable $e) {
                    $notExpired = true;
                }
            }
            $active = $isActivated && $subActive && $notExpired;
            return [
                'is_activated' => $isActivated,
                'is_active' => $active,
                'requires_activation' => !$active,
                'school_name' => $row['school_name'],
                'activated_at' => $row['activated_at'] ?? null,
            ];
        }
    } catch (Throwable $e) {
        // Fall back to the SuperAdmin API below
    }

    $url = SUPERADMIN_CHECK_ACTIVATION_URL . '?db_name=' . urlencode(SCHOOL_DB_NAME);
    
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($http_code === 200 && $response) {
        $data = json_decode($response, true);
        if ($data && $data['success']) {
            return $data['data'];
        }
    }
    
    // If API call fails, assume not activated (fail-safe)
    return [
        'is_activated' => false,
        'is_active' => false,
        'requires_activation' => true,
        'error' => 'Unable to verify activation status'
    ];
}

/**
 * Persist a successful activation into the school's own database.
 *
 * @param string $activation_key The key that was accepted
 * @param string $expiry         Expiry date (Y-m-d)
 * @return bool
 */
function storeLocalActivation($activation_key, $expiry) {
    try {
        require_once __DIR__ . '/database.php';
        $localDb = (new Database())->connect();
        $stmt = $localDb->prepare(
            "UPDATE school_settings
                SET is_activated = 1,
                    activated_at = NOW(),
                    activation_key = ?,
                    activation_expiry = ?,
                    subscription_active = 1,
                    subscription_expiry = ?
              WHERE id = 1"
        );
        $stmt->execute([$activation_key, $expiry, $expiry]);
        return true;
    } catch (Throwable $e) {
        error_log('Failed to store local activation: ' . $e->getMessage());
        return false;
    }
}

/**
 * Validate activation key
 *
 * Offline-first: a signed key is verified locally against this school's own
 * name — no server or database connection required. Only if the key is not a
 * valid offline key do we fall back to the legacy SuperAdmin API.
 *
 * @param string $activation_key The activation key to validate
 * @return array Validation result
 */
function validateActivationKey($activation_key) {
    // Read the school's own name (the key is bound to it).
    $schoolName = '';
    try {
        require_once __DIR__ . '/database.php';
        $localDb = (new Database())->connect();
        $schoolName = (string)$localDb
            ->query("SELECT school_name FROM school_settings WHERE id = 1 LIMIT 1")
            ->fetchColumn();
    } catch (Throwable $e) {
        $schoolName = '';
    }

    // 1) Offline validation.
    $offline = sms_license_validate($activation_key, $schoolName);
    if ($offline['valid']) {
        $stored = storeLocalActivation($activation_key, $offline['expiry']);
        return [
            'success' => true,
            'message' => 'Activation successful! Licensed until ' . date('M d, Y', strtotime($offline['expiry'])) . '.',
            'data' => [
                'is_activated' => true,
                'is_active' => true,
                'activation_expiry' => $offline['expiry'],
                'stored' => $stored,
            ],
        ];
    }

    // 2) Legacy fallback: SuperAdmin API (used only when the key is not an
    //    offline signed key, e.g. an older server-issued key).
    $url = SUPERADMIN_VALIDATE_ACTIVATION_URL;

    $data = json_encode([
        'activation_key' => $activation_key,
        'db_name' => SCHOOL_DB_NAME
    ]);

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json',
        'Content-Length: ' . strlen($data)
    ]);

    $response = curl_exec($ch);
    curl_close($ch);

    if ($response) {
        $result = json_decode($response, true);
        if (is_array($result) && !empty($result['success'])) {
            $expiry = $result['data']['activation_expiry']
                ?? $result['data']['expiry']
                ?? date('Y-m-d', strtotime('+365 days'));
            storeLocalActivation($activation_key, $expiry);
            $result['message'] = $result['message'] ?? 'Activation successful!';
            return $result;
        }
    }

    // Nothing worked: surface the offline validation reason (most specific).
    return [
        'success' => false,
        'message' => $offline['message'] ?? 'Unable to validate the activation key.',
    ];
}

/**
 * Store activation status in session
 * @param array $status Activation status data
 */
function storeActivationStatus($status) {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $_SESSION['activation_status'] = $status;
    $_SESSION['activation_checked_at'] = time();
}

/**
 * Get cached activation status from session
 * @param int $cache_duration Cache duration in seconds (default: 300 = 5 minutes)
 * @return array|null Cached status or null if expired
 */
function getCachedActivationStatus($cache_duration = 300) {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    
    if (isset($_SESSION['activation_status']) && isset($_SESSION['activation_checked_at'])) {
        $age = time() - $_SESSION['activation_checked_at'];
        if ($age < $cache_duration) {
            return $_SESSION['activation_status'];
        }
    }
    
    return null;
}

/**
 * Check if school requires activation (with caching)
 * @return bool True if activation is required
 */
function requiresActivation() {
    // Check cache first
    $cached = getCachedActivationStatus();
    if ($cached !== null) {
        return $cached['requires_activation'] ?? true;
    }
    
    // Check with API
    $status = checkSchoolActivation();
    storeActivationStatus($status);
    
    return $status['requires_activation'] ?? true;
}
?>
