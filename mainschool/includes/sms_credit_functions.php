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
        // Create SMS transactions table if it doesn't exist
        $db->exec("CREATE TABLE IF NOT EXISTS sms_transactions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT,
            transaction_type ENUM('credit', 'debit') NOT NULL,
            amount INT NOT NULL,
            description TEXT,
            balance_after INT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id)
        )");
        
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
?>