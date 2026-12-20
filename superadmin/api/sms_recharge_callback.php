<?php
/**
 * SMS Recharge Callback — owner side (super admin)
 *
 * PayHero posts the M-Pesa result here (the callback URL configured on the
 * owner's PayHero settings points to this file). On success the school's SMS
 * balance is topped up directly in the school's own database — the school
 * machine never needs any of the owner's payment credentials.
 *
 * This folder is NOT installed on client machines.
 */

header('Content-Type: application/json');
require_once __DIR__ . '/../config/database.php';

http_response_code(200);

$logFile = __DIR__ . '/sms_recharge_callback_log.txt';
$raw = file_get_contents('php://input');

function sms_recharge_log(string $file, string $line): void {
    @file_put_contents($file, date('Y-m-d H:i:s') . ' - ' . $line . "\n", FILE_APPEND);
}

sms_recharge_log($logFile, 'Callback received: ' . substr((string)$raw, 0, 2000));

$data = json_decode((string)$raw, true);
if (!is_array($data)) {
    echo json_encode(['status' => 'ignored', 'message' => 'Invalid payload']);
    exit;
}

// PayHero nests the result under "response"; some payloads are flat.
$resp = isset($data['response']) && is_array($data['response']) ? $data['response'] : $data;

$resultCode  = $resp['ResultCode'] ?? $resp['result_code'] ?? null;
$externalRef = (string)($resp['ExternalReference'] ?? $resp['external_reference'] ?? '');
$receipt     = (string)($resp['MpesaReceiptNumber'] ?? $resp['mpesa_receipt_number'] ?? '');

if ($externalRef === '') {
    sms_recharge_log($logFile, 'No ExternalReference in payload — ignoring');
    echo json_encode(['status' => 'ignored', 'message' => 'Missing ExternalReference']);
    exit;
}

try {
    $db = (new SuperAdminDatabase())->connect();
    if (!$db) {
        throw new Exception('Owner database unavailable');
    }

    $stmt = $db->prepare("SELECT * FROM sms_recharge_orders WHERE reference = ? LIMIT 1");
    $stmt->execute([$externalRef]);
    $order = $stmt->fetch();

    if (!$order) {
        sms_recharge_log($logFile, "No order found for reference {$externalRef}");
        echo json_encode(['status' => 'ignored', 'message' => 'Unknown order']);
        exit;
    }

    // Already settled — acknowledge without crediting twice.
    if ($order['status'] === 'completed') {
        echo json_encode(['status' => 'received', 'message' => 'Already processed']);
        exit;
    }

    if ((string)$resultCode === '0') {
        $stmt = $db->prepare("
            UPDATE sms_recharge_orders
            SET status = 'completed', mpesa_receipt = ?, completed_at = NOW()
            WHERE reference = ? AND status <> 'completed'
        ");
        $stmt->execute([$receipt, $externalRef]);

        // Credit the school's own database with the purchased SMS credits.
        $credited = false;
        if (!empty($order['database_name'])) {
            $schoolDb = (new SchoolDatabase($order['database_name']))->connect();
            if ($schoolDb) {
                try {
                    $upd = $schoolDb->prepare("
                        UPDATE school_settings
                        SET school_sms_balance = COALESCE(school_sms_balance, 0) + ?
                        WHERE id = 1
                    ");
                    $upd->execute([(int)$order['credits']]);
                    $credited = $upd->rowCount() >= 0;
                } catch (Exception $e) {
                    sms_recharge_log($logFile, "Failed to credit school {$order['database_name']}: " . $e->getMessage());
                }
            } else {
                sms_recharge_log($logFile, "Could not connect to school database {$order['database_name']}");
            }
        }

        sms_recharge_log($logFile, sprintf(
            'SUCCESS %s: %d credits (%s) to %s — credited=%s',
            $externalRef,
            (int)$order['credits'],
            $receipt,
            $order['database_name'],
            $credited ? 'yes' : 'no'
        ));

        echo json_encode(['status' => 'received', 'credited' => $credited]);
        exit;
    }

    // Payment failed / cancelled.
    $stmt = $db->prepare("UPDATE sms_recharge_orders SET status = 'failed' WHERE reference = ?");
    $stmt->execute([$externalRef]);
    sms_recharge_log($logFile, "FAILED {$externalRef} (ResultCode " . $resultCode . ")");
    echo json_encode(['status' => 'received']);

} catch (Exception $e) {
    sms_recharge_log($logFile, 'ERROR: ' . $e->getMessage());
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
