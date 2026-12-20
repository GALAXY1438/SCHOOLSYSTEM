<?php
/**
 * SMS Credit System Functions
 * Manages SMS balance for users and school
 */

function getUserSMSBalance($db, $user_id) {
    try {
        $stmt = $db->prepare("SELECT sms_balance FROM users WHERE id = ?");
        $stmt->execute([$user_id]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result ? (int)$result['sms_balance'] : 0;
    } catch (Exception $e) {
        return 0;
    }
}

function getSchoolSMSBalance($db) {
    try {
        $stmt = $db->query("SELECT school_sms_balance FROM school_settings WHERE id = 1");
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result ? (int)$result['school_sms_balance'] : 0;
    } catch (Exception $e) {
        return 0;
    }
}

function addUserSMSCredits($db, $user_id, $credits) {
    try {
        $stmt = $db->prepare("UPDATE users SET sms_balance = sms_balance + ? WHERE id = ?");
        return $stmt->execute([$credits, $user_id]);
    } catch (Exception $e) {
        return false;
    }
}

function addSchoolSMSCredits($db, $credits) {
    try {
        $stmt = $db->prepare("UPDATE school_settings SET school_sms_balance = school_sms_balance + ? WHERE id = 1");
        return $stmt->execute([$credits]);
    } catch (Exception $e) {
        return false;
    }
}

function deductUserSMSCredit($db, $user_id) {
    try {
        $stmt = $db->prepare("UPDATE users SET sms_balance = sms_balance - 1 WHERE id = ? AND sms_balance > 0");
        $stmt->execute([$user_id]);
        return $stmt->rowCount() > 0; // Returns true if balance was deducted
    } catch (Exception $e) {
        return false;
    }
}

function deductSchoolSMSCredit($db) {
    try {
        $stmt = $db->prepare("UPDATE school_settings SET school_sms_balance = school_sms_balance - 1 WHERE id = 1 AND school_sms_balance > 0");
        $stmt->execute();
        return $stmt->rowCount() > 0; // Returns true if balance was deducted
    } catch (Exception $e) {
        return false;
    }
}

function canUserSendSMS($db, $user_id) {
    return getUserSMSBalance($db, $user_id) > 0;
}

function canSchoolSendSMS($db) {
    return getSchoolSMSBalance($db) > 0;
}

function logSMSTransaction($db, $user_id, $type, $amount, $description) {
    try {
        $balance_after = getUserSMSBalance($db, $user_id);

        $stmt = $db->prepare("INSERT INTO sms_transactions (user_id, transaction_type, amount, description, balance_after) VALUES (?, ?, ?, ?, ?)");
        return $stmt->execute([$user_id, $type, $amount, $description, $balance_after]);
    } catch (Exception $e) {
        return false;
    }
}

function getSMSTransactionHistory($db, $user_id, $limit = 10) {
    try {
        $stmt = $db->prepare("SELECT * FROM sms_transactions WHERE user_id = ? ORDER BY created_at DESC LIMIT ?");
        $stmt->execute([$user_id, $limit]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        return [];
    }
}

/**
 * Ensure the manual SMS credit-request table exists (self-healing, idempotent).
 */
function smsCreditRequestsEnsureTable($db) {
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        if (defined('DB_DRIVER') && DB_DRIVER === 'mysql') {
            $db->exec("CREATE TABLE IF NOT EXISTS sms_credit_requests (
                id INT AUTO_INCREMENT PRIMARY KEY,
                school_name VARCHAR(150) NOT NULL,
                transaction_code VARCHAR(50) NOT NULL,
                amount INT NOT NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'pending',
                requested_by INT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            )");
        } else {
            $db->exec("CREATE TABLE IF NOT EXISTS sms_credit_requests (
                id SERIAL PRIMARY KEY,
                school_name VARCHAR(150) NOT NULL,
                transaction_code VARCHAR(50) NOT NULL,
                amount INTEGER NOT NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'pending',
                requested_by INTEGER NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            )");
        }
    } catch (Throwable $e) {
        // Non-fatal: the request simply won't be recorded.
    }

    // Upgrade an earlier "credits" column to "amount" when present.
    try {
        if (defined('DB_DRIVER') && DB_DRIVER === 'mysql') {
            $stmt = $db->prepare("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'sms_credit_requests' AND column_name = 'credits'");
        } else {
            $stmt = $db->prepare("SELECT COUNT(*) FROM information_schema.columns WHERE table_name = 'sms_credit_requests' AND column_name = 'credits'");
        }
        $stmt->execute();
        if ((int)$stmt->fetchColumn() > 0) {
            $db->exec("ALTER TABLE sms_credit_requests RENAME COLUMN credits TO amount");
        }
    } catch (Throwable $e) {
        // Non-fatal.
    }
}

/**
 * Record a manual M-PESA payment so an administrator can verify it and add
 * the SMS credits. STK push will replace this once it is implemented.
 */
function saveSMSCreditRequest($db, $school_name, $transaction_code, $amount, $user_id = null) {
    smsCreditRequestsEnsureTable($db);

    $stmt = $db->prepare("INSERT INTO sms_credit_requests (school_name, transaction_code, amount, requested_by) VALUES (?, ?, ?, ?)");
    return $stmt->execute([$school_name, $transaction_code, (int)$amount, $user_id]);
}
?>