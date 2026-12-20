<?php
/**
 * SMS Recharge API — owner side (super admin)
 *
 * A school install calls this endpoint to buy SMS credits. The school sends
 * only its API key + phone number + package; the OWNER's PayHero / M-Pesa
 * credentials (stored in the super admin database) are used here to start the
 * STK push. The credentials never leave this folder.
 *
 * This folder is NOT installed on client machines — it stays with the owner.
 *
 * Request  (POST, JSON):
 *   { api_key, phone_number, amount, credits, package, reference, customer_name }
 *
 * Response (JSON):
 *   { success, message, reference, data }
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

require_once __DIR__ . '/../config/database.php';

/** Allow-list of the packages sold on the recharge page (package => credits/amount). */
function sms_recharge_packages(): array {
    return [
        'bronze' => ['amount' => 1000, 'credits' => 1000],
        'silver' => ['amount' => 2500, 'credits' => 2500],
        'gold'   => ['amount' => 5000, 'credits' => 5000],
    ];
}

/** Normalise a Kenyan phone number to the 2547XXXXXXXX form. */
function sms_recharge_normalize_phone(string $phone): ?string {
    $digits = preg_replace('/\D/', '', $phone);
    if (strlen($digits) === 10 && $digits[0] === '0') {
        $digits = '254' . substr($digits, 1);
    } elseif (strlen($digits) === 9 && in_array($digits[0], ['7', '1'], true)) {
        $digits = '254' . $digits;
    }
    return preg_match('/^254[17]\d{8}$/', $digits) ? $digits : null;
}

/** Locate an available CA bundle, or return null when none can be found. */
function sms_recharge_ca_bundle(): ?string {
    $candidates = [];
    if (function_exists('openssl_get_cert_locations')) {
        $loc = openssl_get_cert_locations();
        if (!empty($loc['default_cert_file'])) {
            $candidates[] = $loc['default_cert_file'];
        }
    }
    foreach (['curl.cainfo', 'openssl.cafile'] as $ini) {
        $v = ini_get($ini);
        if (is_string($v) && trim($v) !== '') {
            $candidates[] = trim($v);
        }
    }
    $candidates[] = __DIR__ . '/../assets/cacert.pem';
    $candidates[] = 'C:/php/extras/ssl/cacert.pem';
    $candidates[] = 'C:/php/cacert.pem';
    foreach ($candidates as $file) {
        if (is_string($file) && $file !== '' && is_file($file) && is_readable($file)) {
            return $file;
        }
    }
    return null;
}

try {
    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) {
        $input = [];
    }

    $api_key   = trim((string)($input['api_key'] ?? ''));
    $phone     = trim((string)($input['phone_number'] ?? ''));
    $package   = strtolower(trim((string)($input['package'] ?? '')));
    $reference = trim((string)($input['reference'] ?? ''));
    $customer  = trim((string)($input['customer_name'] ?? 'School'));
    $db_name   = trim((string)($input['db_name'] ?? ''));

    if ($api_key === '' || $phone === '' || $package === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'api_key, phone_number and package are required']);
        exit;
    }

    $packages = sms_recharge_packages();
    if (!isset($packages[$package])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Unknown package']);
        exit;
    }
    $amount  = $packages[$package]['amount'];
    $credits = $packages[$package]['credits'];

    $msisdn = sms_recharge_normalize_phone($phone);
    if ($msisdn === null) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Enter a valid M-Pesa phone number (e.g. 0712345678)']);
        exit;
    }

    if ($reference === '') {
        $reference = 'SMS-' . time() . '-' . random_int(1000, 9999);
    }
    $reference = preg_replace('/[^A-Za-z0-9\-_]/', '', $reference);

    $db = (new SuperAdminDatabase())->connect();
    if (!$db) {
        throw new Exception('Owner database is unavailable');
    }

    // Self-healing order table (created once, reused afterwards).
    $db->exec("CREATE TABLE IF NOT EXISTS sms_recharge_orders (
        id SERIAL PRIMARY KEY,
        reference VARCHAR(64) UNIQUE NOT NULL,
        school_id INTEGER,
        school_code VARCHAR(64),
        database_name VARCHAR(100),
        phone_number VARCHAR(20),
        package VARCHAR(30),
        amount INTEGER,
        credits INTEGER,
        status VARCHAR(20) DEFAULT 'pending',
        mpesa_receipt VARCHAR(50),
        provider_response TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        completed_at TIMESTAMP
    )");

    // A school API key is stored per school (added on demand for older DBs).
    try { $db->exec("ALTER TABLE schools ADD COLUMN IF NOT EXISTS api_key VARCHAR(64)"); } catch (Exception $e) {}
    try { $db->exec("CREATE UNIQUE INDEX IF NOT EXISTS schools_api_key_idx ON schools (api_key) WHERE api_key IS NOT NULL"); } catch (Exception $e) {}

    // Identify the school from its API key, falling back to its database name.
    $stmt = $db->prepare("
        SELECT id, school_name, school_code, database_name, api_key, is_active, is_activated
        FROM schools
        WHERE api_key = ?
        LIMIT 1
    ");
    $stmt->execute([$api_key]);
    $school = $stmt->fetch();

    if (!$school && $db_name !== '') {
        $stmt = $db->prepare("
            SELECT id, school_name, school_code, database_name, api_key, is_active, is_activated
            FROM schools
            WHERE database_name = ?
            LIMIT 1
        ");
        $stmt->execute([$db_name]);
        $school = $stmt->fetch();
        if ($school && empty($school['api_key'])) {
            // Bind this school's API key on first use so future calls match by key.
            $upd = $db->prepare("UPDATE schools SET api_key = ? WHERE id = ?");
            $upd->execute([$api_key, $school['id']]);
        }
    }

    if (!$school) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Invalid school API key']);
        exit;
    }
    if (empty($school['is_active'])) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'This school is not active. Please contact support.']);
        exit;
    }

    // Owner's payment credentials (PayHero / M-Pesa).
    // The channel_id column is added on demand so older installs keep working.
    try { $db->exec("ALTER TABLE payment_api_settings ADD COLUMN IF NOT EXISTS channel_id VARCHAR(50)"); } catch (Exception $e) {}

    $stmt = $db->query("SELECT * FROM payment_api_settings WHERE provider_name = 'PayHero' AND is_active = 1 LIMIT 1");
    $payhero = $stmt->fetch();
    if (!$payhero || empty($payhero['auth_token'])) {
        http_response_code(503);
        echo json_encode(['success' => false, 'message' => 'Payment gateway is not configured by the administrator yet']);
        exit;
    }

    // Callback always returns to THIS owner folder, not the school.
    $callback = trim((string)($payhero['callback_url'] ?? ''));
    if ($callback === '') {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $callback = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost')
            . rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/'), '/') . '/sms_recharge_callback.php';
    }

    // PayHero requires the channel id of the registered M-Pesa channel.
    $channel_id = trim((string)($payhero['channel_id'] ?? ''));
    if ($channel_id === '') {
        $channel_id = trim((string)($payhero['account_id'] ?? ''));
    }

    // Record the pending order before charging.
    $stmt = $db->prepare("
        INSERT INTO sms_recharge_orders
            (reference, school_id, school_code, database_name, phone_number, package, amount, credits, status, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending', NOW())
    ");
    $stmt->execute([
        $reference,
        $school['id'],
        $school['school_code'],
        $school['database_name'],
        $msisdn,
        $package,
        $amount,
        $credits,
    ]);

    $paymentData = [
        'amount'             => $amount,
        'phone_number'       => $msisdn,
        'channel_id'         => $channel_id,
        'provider'           => 'm-pesa',
        'external_reference' => $reference,
        'customer_name'      => $customer !== '' ? $customer : ($school['school_name'] ?? 'School'),
        'callback_url'       => $callback,
    ];

    $ch = curl_init('https://backend.payhero.co.ke/api/v2/payments');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($paymentData),
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Authorization: ' . $payhero['auth_token'],
        ],
        CURLOPT_TIMEOUT        => 30,
    ]);
    // Use a CA bundle when one is available; otherwise fall back to relaxing
    // verification so local/dev PHP installs without a cacert.pem still work.
    $caFile = sms_recharge_ca_bundle();
    if ($caFile !== null) {
        curl_setopt($ch, CURLOPT_CAINFO, $caFile);
    } else {
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
    }
    $response  = curl_exec($ch);
    $httpCode  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    $result = json_decode((string)$response, true);
    $ok = ($curlError === '') && $httpCode >= 200 && $httpCode < 300
        && is_array($result) && !empty($result['success']);

    // Store the raw provider response for auditing.
    $stmt = $db->prepare("
        UPDATE sms_recharge_orders
        SET provider_response = ?, status = ?
        WHERE reference = ?
    ");
    $stmt->execute([
        substr((string)$response, 0, 4000),
        $ok ? 'pending' : 'failed',
        $reference,
    ]);

    if (!$ok) {
        $err = $curlError !== '' ? $curlError : ($result['message'] ?? ('Payment gateway error (HTTP ' . $httpCode . ')'));
        http_response_code(502);
        echo json_encode(['success' => false, 'message' => $err, 'reference' => $reference]);
        exit;
    }

    echo json_encode([
        'success'   => true,
        'message'   => 'STK push sent. Enter your M-Pesa PIN to complete the payment.',
        'reference' => $reference,
        'data'      => [
            'package' => $package,
            'amount'  => $amount,
            'credits' => $credits,
        ],
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Server error: ' . $e->getMessage()]);
    error_log('SMS Recharge API Error: ' . $e->getMessage());
}
