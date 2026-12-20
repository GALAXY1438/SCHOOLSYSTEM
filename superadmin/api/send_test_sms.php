<?php
/**
 * Send a test SMS using the owner's configured provider credentials.
 *
 * Called by the "Send Test SMS" modal on sms_api.php. Returns JSON.
 */
header('Content-Type: application/json');
header('Cache-Control: no-store');

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/session.php';

if (!isSuperAdminLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Your session has expired. Please sign in again.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

$phone   = trim((string)($_POST['phone'] ?? ''));
$message = trim((string)($_POST['message'] ?? ''));

if ($phone === '') {
    echo json_encode(['success' => false, 'message' => 'Enter a phone number to send the test message to.']);
    exit;
}

require_once __DIR__ . '/../../sms/includes/sms_helper.php';

$number = BlessedTextsSMS::formatPhoneNumber($phone);
if (strlen($number) < 12) {
    echo json_encode(['success' => false, 'message' => 'That phone number looks too short. Use 07XXXXXXXX or 2547XXXXXXXX.']);
    exit;
}

if ($message === '') {
    $message = 'This is a test message from the Super Admin portal. Your Blessed Texts configuration is working.';
}
if (mb_strlen($message) > 320) {
    $message = mb_substr($message, 0, 320);
}

try {
    $db = (new SuperAdminDatabase())->connect();
    if (!$db) {
        throw new Exception('Could not connect to the database.');
    }

    // Provider credentials are stored lower-case ('blessedtexts').
    $stmt = $db->prepare("SELECT * FROM sms_api_settings WHERE lower(provider_name) = lower(?) LIMIT 1");
    $stmt->execute(['blessedtexts']);
    $config = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$config || trim((string)$config['api_key']) === '') {
        echo json_encode(['success' => false, 'message' => 'No SMS API key is configured yet. Save your configuration first.']);
        exit;
    }

    $sms = new BlessedTextsSMS($config['api_key'], $config['sender_id'] ?? '', $config['api_url'] ?? null);
    $result = $sms->sendSMS($number, $message);

    if (!empty($result['success'])) {
        logSuperAdminActivity($db, 'sms_test_sent', "Test SMS sent to {$number}");

        $details = 'Test message delivered to ' . $number . '.';
        if (!empty($result['message_id'])) {
            $details .= ' Message ID: ' . $result['message_id'] . '.';
        }
        if (isset($result['cost']) && (float)$result['cost'] > 0) {
            $details .= ' Cost: ' . $result['cost'] . '.';
        }

        echo json_encode(['success' => true, 'message' => $details]);
        exit;
    }

    echo json_encode([
        'success' => false,
        'message' => 'The provider rejected the message: ' . ($result['error'] ?? 'unknown error'),
    ]);

} catch (Throwable $e) {
    error_log('send_test_sms.php error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Server error: ' . $e->getMessage()]);
}
