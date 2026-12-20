<?php
/**
 * Send a test email using the SMTP configuration saved on mail_settings.php.
 *
 * Called by the "Send test email" modal. Returns JSON.
 */
header('Content-Type: application/json');
header('Cache-Control: no-store');

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/mailer.php';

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

$to = trim((string)($_POST['to'] ?? ''));
if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['success' => false, 'message' => 'Enter a valid email address to send the test to.']);
    exit;
}

try {
    $db = (new SuperAdminDatabase())->connect();
    if (!$db) {
        throw new Exception('Could not connect to the database.');
    }

    $cfg = sa_mail_config($db);
    if ($cfg['host'] === '' || $cfg['from_email'] === '') {
        echo json_encode(['success' => false, 'message' => 'No SMTP configuration saved yet. Save your settings first.']);
        exit;
    }

    $subject = 'Test email from the Super Admin portal';
    $body = '<html><body style="font-family:Arial,sans-serif;color:#333;">'
          . '<h2 style="margin:0 0 8px;">SMTP test email</h2>'
          . '<p>This is a test email from the School Management System owner portal.</p>'
          . '<p>If you received it, your SMTP configuration is working correctly.</p>'
          . '<p style="color:#777;font-size:12px;">Sent ' . date('F j, Y, g:i a') . ' via ' . htmlspecialchars($cfg['host']) . '</p>'
          . '</body></html>';

    $result = sa_smtp_send($cfg, $to, $subject, $body);

    if (!empty($result['success'])) {
        logSuperAdminActivity($db, 'mail_test_sent', "Test email sent to {$to}");
    }

    echo json_encode([
        'success' => !empty($result['success']),
        'message' => $result['message'] ?? 'Unknown result',
    ]);

} catch (Throwable $e) {
    error_log('send_test_email.php error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Server error: ' . $e->getMessage()]);
}
