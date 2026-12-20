<?php
/**
 * Minimal SMTP sender for the owner portal.
 *
 * No external dependencies — talks SMTP directly so "Send test email"
 * actually exercises the configured credentials. Supports implicit TLS
 * (ssl, port 465) and STARTTLS (tls, port 587), with AUTH LOGIN.
 */

/** Read the SMTP configuration saved on the Mail Settings page. */
function sa_mail_config(PDO $db): array
{
    $keys = [
        'mail_smtp_host', 'mail_smtp_port', 'mail_smtp_encryption',
        'mail_smtp_username', 'mail_smtp_password', 'mail_from_email', 'mail_from_name',
    ];
    $values = [];
    $stmt = $db->prepare("SELECT setting_value FROM system_settings WHERE setting_key = ?");
    foreach ($keys as $k) {
        $stmt->execute([$k]);
        $values[$k] = (string)($stmt->fetchColumn() ?: '');
    }

    return [
        'host'       => $values['mail_smtp_host'],
        'port'       => (int)($values['mail_smtp_port'] ?: 587),
        'encryption' => $values['mail_smtp_encryption'] ?: 'tls',
        'username'   => $values['mail_smtp_username'],
        'password'   => $values['mail_smtp_password'],
        'from_email' => $values['mail_from_email'],
        'from_name'  => $values['mail_from_name'],
    ];
}

/** RFC 2047 encode a header value. */
function sa_mail_encode_header(string $text): string
{
    $text = str_replace(["\r", "\n"], '', $text);
    return '=?UTF-8?B?' . base64_encode($text) . '?=';
}

/**
 * Send an HTML email through the configured SMTP server.
 *
 * @return array{success: bool, message: string}
 */
function sa_smtp_send(array $cfg, string $to, string $subject, string $htmlBody): array
{
    $host = trim((string)($cfg['host'] ?? ''));
    $port = (int)($cfg['port'] ?? 587);
    $user = (string)($cfg['username'] ?? '');
    $pass = (string)($cfg['password'] ?? '');
    $enc  = strtolower(trim((string)($cfg['encryption'] ?? 'tls')));
    $from = trim((string)($cfg['from_email'] ?? ''));
    $name = (string)($cfg['from_name'] ?? '');

    if ($host === '' || $from === '') {
        return ['success' => false, 'message' => 'SMTP host and From email must be configured first.'];
    }
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return ['success' => false, 'message' => 'The recipient email address is not valid.'];
    }
    if ($port <= 0 || $port > 65535) {
        $port = $enc === 'ssl' ? 465 : 587;
    }

    $timeout = 20;
    $prefix  = $enc === 'ssl' ? 'ssl://' : '';
    $context = stream_context_create([
        'ssl' => ['verify_peer' => false, 'verify_peer_name' => false, 'allow_self_signed' => true],
    ]);

    $errno = 0;
    $errstr = '';
    $fp = @stream_socket_client($prefix . $host . ':' . $port, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $context);
    if (!$fp) {
        return ['success' => false, 'message' => "Could not connect to {$host}:{$port} — {$errstr} ({$errno})."];
    }
    stream_set_timeout($fp, $timeout);

    $readReply = function () use ($fp) {
        $data = '';
        while (($line = fgets($fp, 515)) !== false) {
            $data .= $line;
            if (isset($line[3]) && $line[3] === ' ') { break; }
        }
        return $data;
    };
    $write = function (string $cmd) use ($fp) { fwrite($fp, $cmd . "\r\n"); };
    $code  = function (string $reply) { return (int)substr(ltrim($reply), 0, 3); };
    $ehlo  = 'EHLO ' . (gethostname() ?: 'localhost');

    try {
        $banner = $readReply();
        if ($code($banner) !== 220) {
            throw new Exception('Server did not greet: ' . trim($banner));
        }

        $write($ehlo);
        $reply = $readReply();
        if ($code($reply) !== 250) {
            throw new Exception('EHLO rejected: ' . trim($reply));
        }

        if ($enc === 'tls') {
            $write('STARTTLS');
            $reply = $readReply();
            if ($code($reply) !== 220) {
                throw new Exception('STARTTLS rejected: ' . trim($reply));
            }
            if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new Exception('Could not negotiate TLS encryption.');
            }
            $write($ehlo);
            $reply = $readReply();
            if ($code($reply) !== 250) {
                throw new Exception('EHLO rejected after STARTTLS.');
            }
        }

        if ($user !== '') {
            $write('AUTH LOGIN');
            if ($code($readReply()) !== 334) { throw new Exception('AUTH LOGIN rejected.'); }
            $write(base64_encode($user));
            if ($code($readReply()) !== 334) { throw new Exception('SMTP username rejected.'); }
            $write(base64_encode($pass));
            $auth = $readReply();
            if ($code($auth) !== 235) {
                throw new Exception('SMTP authentication failed: ' . trim($auth));
            }
        }

        $write('MAIL FROM:<' . $from . '>');
        if ($code($readReply()) !== 250) { throw new Exception('Sender address rejected.'); }

        $write('RCPT TO:<' . $to . '>');
        $rcpt = $readReply();
        if (!in_array($code($rcpt), [250, 251], true)) {
            throw new Exception('Recipient address rejected: ' . trim($rcpt));
        }

        $write('DATA');
        if ($code($readReply()) !== 354) { throw new Exception('DATA command rejected.'); }

        $headers  = 'From: ' . sa_mail_encode_header($name) . ' <' . $from . '>' . "\r\n";
        $headers .= 'To: <' . $to . '>' . "\r\n";
        $headers .= 'Subject: ' . sa_mail_encode_header($subject) . "\r\n";
        $headers .= 'MIME-Version: 1.0' . "\r\n";
        $headers .= 'Content-Type: text/html; charset=UTF-8' . "\r\n";
        $headers .= 'Date: ' . date('r') . "\r\n";
        $headers .= 'Message-ID: <' . bin2hex(random_bytes(8)) . '@' . $host . '>' . "\r\n";

        // Dot-stuffing: a line starting with "." must be doubled.
        $body = str_replace(["\r\n.", "\n."], ["\r\n..", "\n.."], $htmlBody);
        $write($headers . "\r\n" . $body . "\r\n.");
        $end = $readReply();
        if ($code($end) !== 250) {
            throw new Exception('Message was not accepted: ' . trim($end));
        }

        $write('QUIT');
        fclose($fp);

        return ['success' => true, 'message' => 'Test email accepted by the mail server.'];

    } catch (Throwable $e) {
        @fclose($fp);
        return ['success' => false, 'message' => $e->getMessage()];
    }
}
