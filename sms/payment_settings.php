<?php
/**
 * Payment details now live in Settings → Payments.
 * This file only keeps old links and form posts working.
 */
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_payment_settings') {
    $db = (new Database())->connect();
    try {
        $stmt = $db->prepare("
            UPDATE school_settings
            SET payment_paybill = ?,
                payment_account_number = ?,
                payment_till_number = ?,
                payment_instructions = ?,
                updated_at = NOW()
            WHERE id = 1
        ");
        $stmt->execute([
            sanitize($_POST['payment_paybill'] ?? ''),
            sanitize($_POST['payment_account_number'] ?? ''),
            sanitize($_POST['payment_till_number'] ?? ''),
            sanitize($_POST['payment_instructions'] ?? ''),
        ]);
    } catch (Throwable $e) {
        error_log('payment_settings redirect save failed: ' . $e->getMessage());
    }
}

header('Location: settings.php?tab=payments');
exit;
