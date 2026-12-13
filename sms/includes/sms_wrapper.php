<?php
/**
 * SMS Wrapper with Balance Logic
 *
 * Two delivery modes, read from api_settings:
 *  - system: platform provider + school SMS credits issued by the administrator
 *  - own:    the school's own provider credentials, no credit deduction
 */

require_once __DIR__ . '/sms_credit_functions.php';
require_once __DIR__ . '/sms_helper.php';

function sendSMSWithBalance($db, $user_id, $phone_numbers, $message) {
    if (!is_array($phone_numbers)) {
        $phone_numbers = [$phone_numbers];
    }

    $total_recipients = count($phone_numbers);
    $school_balance = getSchoolSMSBalance($db);
    $user_balance = getUserSMSBalance($db, $user_id);

    $failure = function (string $error) use ($school_balance, $user_balance) {
        return [
            'success' => false,
            'error' => $error,
            'school_balance' => $school_balance,
            'user_balance' => $user_balance,
        ];
    };

    try {
        $stmt = $db->prepare("SELECT * FROM api_settings WHERE api_type = 'sms' LIMIT 1");
        $stmt->execute();
        $sms_settings = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$sms_settings) {
            return $failure('SMS is not configured. Open SMS settings to set it up.');
        }

        $mode = sms_delivery_mode($sms_settings);

        $own_key = $_SESSION['own_sms_api_key'] ?? '';
        if ($own_key === '') {
            $own_key = (string)($sms_settings['own_api_key'] ?? '');
        }

        if ($mode === 'own') {
            if ($own_key === '') {
                return $failure('Your own SMS provider is not configured. Open SMS settings, enter your API key, then save.');
            }
        } else {
            if (empty($sms_settings['api_key'])) {
                return $failure('System SMS is not configured. Please contact the system administrator.');
            }
            if ($school_balance < $total_recipients) {
                return $failure("Insufficient SMS credits. Need $total_recipients, have $school_balance.");
            }
        }

        if ($mode === 'own') {
            $sms = new BlessedTextsSMS(
                $own_key,
                $sms_settings['own_sender_id'] ?: ($sms_settings['sender_id'] ?? ''),
                $sms_settings['own_api_url'] ?: null
            );
        } else {
            $sms = new BlessedTextsSMS($sms_settings['api_key'], $sms_settings['sender_id'] ?? '');
        }

        $sms_result = $sms->sendSMS($phone_numbers, $message);

        if (!$sms_result['success']) {
            return $failure('SMS sending failed: ' . ($sms_result['error'] ?? 'Unknown error'));
        }

        if ($mode === 'system') {
            for ($i = 0; $i < $total_recipients; $i++) {
                deductSchoolSMSCredit($db);
            }
            if ($user_id) {
                logSMSTransaction($db, $user_id, 'debit', $total_recipients, "SMS sent to $total_recipients recipients: " . substr($message, 0, 50));
            }
        }

        return [
            'success' => true,
            'mode' => $mode,
            'message' => $mode === 'own'
                ? "Message sent to $total_recipients recipient(s) via your provider"
                : "SMS sent to $total_recipients recipient(s)",
            'school_balance' => getSchoolSMSBalance($db),
            'user_balance' => getUserSMSBalance($db, $user_id),
            'cost' => $mode === 'system' ? ($sms_result['cost'] ?? $total_recipients) : 0,
        ];
    } catch (Exception $e) {
        return $failure('SMS system error: ' . $e->getMessage());
    }
}

function sendSingleSMSWithBalance($db, $user_id, $phone, $message) {
    return sendSMSWithBalance($db, $user_id, [$phone], $message);
}

function checkSMSBalanceBeforeSend($db, $user_id, $recipient_count = 1) {
    $school_balance = getSchoolSMSBalance($db);
    $user_balance = getUserSMSBalance($db, $user_id);

    return [
        'can_send' => $school_balance >= $recipient_count,
        'school_balance' => $school_balance,
        'user_balance' => $user_balance,
        'needed' => $recipient_count,
        'message' => $school_balance >= $recipient_count ?
            "Ready to send $recipient_count SMS" :
            "Need $recipient_count credits, have $school_balance"
    ];
}
