<?php
/**
 * Heartbeat / Check-in API
 *
 * Optional, best-effort. An online school install posts a small heartbeat so the
 * owner's control centre can show "last seen" and the running version, and the
 * school learns immediately whether it has been revoked and where to get
 * updates. Fully offline schools simply never call this — nothing breaks.
 *
 * POST JSON: { "db_name": "sms1", "app_version": "1.2.2" }
 * Response:  { "success": true, "data": { "revoked": false, "update_feed": "", "min_app_version": "" } }
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once '../config/database.php';

try {
    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $dbName = trim((string)($input['db_name'] ?? ''));
    $appVersion = substr(trim((string)($input['app_version'] ?? '')), 0, 20);

    if ($dbName === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'db_name is required']);
        exit;
    }

    $db = (new SuperAdminDatabase())->connect();

    // Make sure the tracking columns exist (idempotent; cheapest possible path —
    // only touches the schema if the normal UPDATE fails).
    $update = function () use ($db, $dbName, $appVersion) {
        $stmt = $db->prepare(
            "UPDATE schools SET last_seen = NOW(), app_version = ? WHERE database_name = ?"
        );
        $stmt->execute([$appVersion, $dbName]);
        return $stmt->rowCount();
    };

    try {
        $update();
    } catch (Throwable $e) {
        $db->exec("ALTER TABLE schools ADD COLUMN IF NOT EXISTS last_seen TIMESTAMP NULL");
        $db->exec("ALTER TABLE schools ADD COLUMN IF NOT EXISTS app_version VARCHAR(20) NULL");
        $update();
    }

    $stmt = $db->prepare("SELECT is_active FROM schools WHERE database_name = ? LIMIT 1");
    $stmt->execute([$dbName]);
    $isActive = $stmt->fetchColumn();

    // Best-effort control hints (missing settings are fine).
    $hint = function (string $key) use ($db) {
        try {
            $s = $db->prepare("SELECT setting_value FROM system_settings WHERE setting_key = ? LIMIT 1");
            $s->execute([$key]);
            return (string)($s->fetchColumn() ?: '');
        } catch (Throwable $e) {
            return '';
        }
    };

    echo json_encode([
        'success' => true,
        'data' => [
            'revoked'         => ($isActive !== false && (int)$isActive === 0),
            'update_feed'     => $hint('update_feed_url'),
            'min_app_version' => $hint('min_app_version'),
        ],
    ]);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Heartbeat error: ' . $e->getMessage()]);
    error_log('Heartbeat API Error: ' . $e->getMessage());
}
