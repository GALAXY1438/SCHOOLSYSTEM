<?php
/**
 * Control Manifest API (public, read-only)
 *
 * Returns a small, Ed25519-signed document that every school install can verify
 * offline with its embedded public key. It is the "remote control" channel from
 * the owner to offline schools without requiring them to be online at all times:
 *
 *   {
 *     "type":            "sms-control",
 *     "issued_at":       "2026-01-01T00:00:00+00:00",
 *     "revoked":         ["sms2", "sms7"],   // deactivated school databases
 *     "update_feed":     "https://.../updates",
 *     "min_app_version": "1.3.0"
 *   }
 *
 * The response body is:
 *   { "payload": "<the exact JSON string that was signed>", "signature": "<base64>" }
 *
 * The signature is a detached Ed25519 signature over the raw payload bytes, so
 * the receiver must verify the string BEFORE decoding it. Nothing secret is
 * exposed: the manifest is designed to be publicly fetchable.
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once '../config/database.php';
require_once '../config/license.php';

/**
 * Reads a control-plane setting, tolerating a missing system_settings row/table.
 */
function cm_setting(PDO $db, string $key, string $default = ''): string {
    try {
        $stmt = $db->prepare("SELECT setting_value FROM system_settings WHERE setting_key = ? LIMIT 1");
        $stmt->execute([$key]);
        $val = $stmt->fetchColumn();
        return ($val === false || $val === null) ? $default : (string)$val;
    } catch (Throwable $e) {
        return $default;
    }
}

try {
    if (!sms_license_ed25519_available()) {
        throw new RuntimeException('The PHP "sodium" extension is required to sign the control manifest.');
    }
    $privateKey = base64_decode(SMS_LICENSE_PRIVATE_KEY, true);
    if ($privateKey === false || strlen($privateKey) !== 64) {
        throw new RuntimeException('Licence private key is missing. Run: php tools/generate_license_keys.php');
    }

    $db = (new SuperAdminDatabase())->connect();

    // Every school that the owner has deactivated is revoked on the school side.
    $revoked = [];
    try {
        $rows = $db->query("SELECT database_name FROM schools WHERE is_active = 0 AND database_name IS NOT NULL")
                   ->fetchAll(PDO::FETCH_COLUMN);
        foreach ($rows as $name) {
            $name = trim((string)$name);
            if ($name !== '') {
                $revoked[] = $name;
            }
        }
    } catch (Throwable $e) {
        $revoked = [];
    }
    sort($revoked);

    $manifest = [
        'type'            => 'sms-control',
        'issued_at'       => gmdate('c'),
        'revoked'         => $revoked,
        'update_feed'     => cm_setting($db, 'update_feed_url', ''),
        'min_app_version' => cm_setting($db, 'min_app_version', ''),
    ];

    $payload   = json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $signature = sodium_crypto_sign_detached($payload, $privateKey);

    echo json_encode([
        'success'   => true,
        'payload'   => $payload,
        'signature' => base64_encode($signature),
    ]);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Control manifest error: ' . $e->getMessage(),
    ]);
    error_log('Control Manifest API Error: ' . $e->getMessage());
}
