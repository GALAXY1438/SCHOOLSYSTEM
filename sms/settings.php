<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$message = '';
$message_type = '';
$toast_message = '';
$toast_type = '';

$tab_aliases = ['school' => 'general', 'signatures' => 'general', 'branding' => 'general'];
$activeTab = $_GET['tab'] ?? 'general';
$activeTab = $tab_aliases[$activeTab] ?? $activeTab;
$valid_tabs = ['general', 'system', 'network', 'sms', 'email', 'payments', 'security', 'roles', 'docs', 'license'];
if (!in_array($activeTab, $valid_tabs, true)) {
    $activeTab = 'general';
}

function settings_e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

// Handle AJAX test SMS before any output
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'send_test_sms') {
    header('Content-Type: application/json');
    $test_phone   = trim($_POST['test_phone'] ?? '');
    $test_message = trim($_POST['test_message'] ?? '');

    if ($test_phone === '') {
        echo json_encode(['success' => false, 'error' => 'Enter the phone number that should receive the test message.']);
        exit;
    }
    if ($test_message === '') {
        $test_message = 'This is a test message from the school SMS system.';
    }

    try {
        $stmt = $db->prepare("SELECT * FROM api_settings WHERE api_type = 'sms' LIMIT 1");
        $stmt->execute();
        $cfg = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $mode = (($cfg['sms_mode'] ?? 'system') === 'own') ? 'own' : 'system';

        if ($mode === 'own') {
            $key = trim($_POST['test_api_key'] ?? '');
            if ($key === '') {
                $key = $_SESSION['own_sms_api_key'] ?? '';
            }
            if ($key === '') {
                $key = (string)($cfg['own_api_key'] ?? '');
            }
            $sender = trim($_POST['test_sender_id'] ?? '');
            if ($sender === '') {
                $sender = $cfg['own_sender_id'] ?? '';
            }
            $url = trim($_POST['test_api_url'] ?? '');
            if ($url === '') {
                $url = !empty($cfg['own_api_url']) ? $cfg['own_api_url'] : null;
            }
        } else {
            $key    = $cfg['api_key'] ?? '';
            $sender = $cfg['sender_id'] ?? '';
            $url    = null;
        }

        if ($key === '' || $sender === '') {
            echo json_encode(['success' => false, 'error' => 'Enter your API key and sender ID first, then try again.']);
            exit;
        }

        require_once 'includes/sms_helper.php';
        $formatted = BlessedTextsSMS::formatPhoneNumber($test_phone);
        if (!preg_match('/^254\d{9}$/', $formatted)) {
            echo json_encode(['success' => false, 'error' => 'Enter a valid Kenyan phone number, e.g. 0712 345 678.']);
            exit;
        }

        $sms = new BlessedTextsSMS($key, $sender, $url);
        $result = $sms->sendSMS($formatted, $test_message);

        if (!empty($result['success'])) {
            $reply = 'Test message sent to ' . $formatted . '. Check the phone.';
            if (!empty($result['message_id'])) {
                $reply .= ' Message ID: ' . $result['message_id'];
            }
            echo json_encode(['success' => true, 'message' => $reply]);
        } else {
            echo json_encode(['success' => false, 'error' => $result['error'] ?? 'The SMS gateway rejected the message.']);
        }
    } catch (Exception $e) {
        error_log('send_test_sms: ' . $e->getMessage());
        echo json_encode(['success' => false, 'error' => 'Could not send the test message. Check the saved settings and try again.']);
    }
    exit;
}

// ── Network & hosting helpers ─────────────────────────────────────────────
function settings_env_quote(string $value): string
{
    if ($value === '' || preg_match('/[\s#"\'\\\\]/', $value)) {
        return '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $value) . '"';
    }
    return $value;
}

/**
 * Update (or append) keys in the sms/.env file.
 * @return array{0:bool,1:string} [success, error]
 */
function settings_write_env(array $values): array
{
    $path = __DIR__ . '/.env';
    if (!is_file($path)) {
        return [false, '.env file not found at ' . $path];
    }
    if (!is_writable($path)) {
        return [false, 'The .env file is not writable. Grant write permission and try again.'];
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES);
    $remaining = $values;
    foreach ($lines as $i => $line) {
        if (preg_match('/^\s*([A-Za-z0-9_]+)\s*=/', $line, $m)) {
            $key = strtoupper($m[1]);
            foreach ($remaining as $rk => $rv) {
                if (strtoupper((string)$rk) === $key) {
                    $lines[$i] = $key . '=' . settings_env_quote((string)$rv);
                    unset($remaining[$rk]);
                    break;
                }
            }
        }
    }
    foreach ($remaining as $key => $val) {
        $lines[] = strtoupper((string)$key) . '=' . settings_env_quote((string)$val);
    }

    if (@file_put_contents($path, implode(PHP_EOL, $lines) . PHP_EOL) === false) {
        return [false, 'Could not write to the .env file.'];
    }
    return [true, ''];
}

/** LAN IPv4 addresses of this computer, for sharing the database on the network. */
function settings_local_ipv4(): array
{
    $ips = [];
    $host = gethostname();
    if ($host) {
        $resolved = @gethostbynamel($host);
        if (is_array($resolved)) {
            foreach ($resolved as $ip) {
                if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && strpos($ip, '127.') !== 0) {
                    $ips[] = $ip;
                }
            }
        }
    }
    $server = (string)($_SERVER['SERVER_ADDR'] ?? '');
    if ($server !== '' && filter_var($server, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && strpos($server, '127.') !== 0) {
        $ips[] = $server;
    }
    return array_values(array_unique($ips));
}

// AJAX: test a database connection (uses the values typed in the form, before saving)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'test_db_connection') {
    header('Content-Type: application/json');
    $host = trim($_POST['db_host'] ?? '');
    $port = trim($_POST['db_port'] ?? '5432');
    $name = trim($_POST['db_name'] ?? '');
    $user = trim($_POST['db_user'] ?? '');
    $pass = (string)($_POST['db_pass'] ?? '');

    if ($host === '' || $name === '' || $user === '') {
        echo json_encode(['success' => false, 'error' => 'Host, database name and user are required to run the test.']);
        exit;
    }
    if (!preg_match('/^\d+$/', $port)) {
        $port = '5432';
    }
    if ($pass === '') {
        try { $pass = (string)Env::get('DB_PASS', ''); } catch (Throwable $e) {}
    }

    try {
        $dsn = "pgsql:host={$host};port={$port};dbname={$name};connect_timeout=5";
        $pdo = new PDO($dsn, $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->query('SELECT 1');
        $version = (string)($pdo->query('SELECT version()')->fetchColumn() ?: '');
        $short = $version !== '' ? explode(' on ', $version)[0] : '';
        echo json_encode([
            'success' => true,
            'message' => 'Connected to "' . $name . '" on ' . $host . ':' . $port . '.' . ($short !== '' ? ' ' . $short . '.' : ''),
        ]);
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'error' => 'Connection failed: ' . $e->getMessage()]);
    }
    exit;
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $tab = $_POST['tab'] ?? 'school';
    $activeTab = $tab_aliases[$tab] ?? $tab;

    try {
        if ($tab == 'school_basic') {
            $school_name = sanitize($_POST['school_name']);
            $school_motto = sanitize($_POST['school_motto']);
            $school_website = sanitize($_POST['school_website']);

            $stmt = $db->prepare("UPDATE school_settings SET
                school_name = ?,
                school_motto = ?,
                school_website = ?
                WHERE id = 1");
            $stmt->execute([$school_name, $school_motto, $school_website]);

            $message = "Basic information updated successfully!";
            $message_type = 'success';
            $activeTab = 'general';
        }

        if ($tab == 'school_contact') {
            $school_email = sanitize($_POST['school_email']);
            $school_phone = sanitize($_POST['school_phone']);
            $school_mobile = sanitize($_POST['school_mobile']);
            $school_address = sanitize($_POST['school_address']);

            $stmt = $db->prepare("UPDATE school_settings SET
                school_email = ?,
                school_phone = ?,
                school_mobile = ?,
                school_address = ?
                WHERE id = 1");
            $stmt->execute([$school_email, $school_phone, $school_mobile, $school_address]);

            $message = "Contact details updated successfully!";
            $message_type = 'success';
            $activeTab = 'general';
        }

        if ($tab == 'school_academic') {
            $principal_name = sanitize($_POST['principal_name']);
            $deputy_principal_name = sanitize($_POST['deputy_principal_name']);
            $academic_year = sanitize($_POST['academic_year']);
            $current_term = sanitize($_POST['current_term']);

            $stmt = $db->prepare("UPDATE school_settings SET
                principal_name = ?,
                deputy_principal_name = ?,
                academic_year = ?,
                current_term = ?
                WHERE id = 1");
            $stmt->execute([$principal_name, $deputy_principal_name, $academic_year, $current_term]);

            // Keep academic_years / terms in step so every module sees the same period
            try {
                $term_number = preg_match('/(\d+)/', $current_term, $m) ? (int)$m[1] : 1;
                $term_number = max(1, min(3, $term_number));
                $year_base = preg_match('/^(\d{4})/', $academic_year, $ym) ? $ym[1] : date('Y');

                $year_stmt = $db->prepare("SELECT id FROM academic_years WHERE year_name = ? LIMIT 1");
                $year_stmt->execute([$academic_year]);
                $year_id = $year_stmt->fetchColumn();

                if (!$year_id) {
                    $db->prepare("INSERT INTO academic_years (year_name, start_date, end_date, is_current) VALUES (?, ?, ?, 0)")
                       ->execute([$academic_year, $year_base . '-01-01', $year_base . '-12-31']);
                    $year_id = $db->lastInsertId();
                }

                $db->exec("UPDATE academic_years SET is_current = 0");
                $db->prepare("UPDATE academic_years SET is_current = 1 WHERE id = ?")->execute([$year_id]);

                $terms_stmt = $db->prepare("SELECT COUNT(*) FROM terms WHERE academic_year_id = ?");
                $terms_stmt->execute([$year_id]);
                if ((int)$terms_stmt->fetchColumn() === 0) {
                    $insert_term = $db->prepare("INSERT INTO terms (academic_year_id, term_number, term_name, start_date, end_date, is_current) VALUES (?, ?, ?, ?, ?, 0)");
                    $segments = [['01-01', '04-30'], ['05-01', '08-31'], ['09-01', '12-31']];
                    foreach ($segments as $i => $seg) {
                        $insert_term->execute([$year_id, $i + 1, 'Term ' . ($i + 1), $year_base . '-' . $seg[0], $year_base . '-' . $seg[1]]);
                    }
                }

                $db->exec("UPDATE terms SET is_current = 0");
                $db->prepare("UPDATE terms SET is_current = 1 WHERE academic_year_id = ? AND term_number = ?")
                   ->execute([$year_id, $term_number]);
            } catch (Throwable $e) {
                error_log('Academic period sync failed: ' . $e->getMessage());
            }

            $message = "Academic information updated successfully!";
            $message_type = 'success';
            $activeTab = 'general';
        }

        if ($tab == 'upload_logo') {
            if (isset($_FILES['school_logo']) && $_FILES['school_logo']['error'] == 0) {
                $allowed = ['jpg', 'jpeg', 'png', 'gif'];
                $filename = $_FILES['school_logo']['name'];
                $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

                if (in_array($ext, $allowed)) {
                    $upload_dir = 'uploads/school/';
                    if (!file_exists($upload_dir)) {
                        mkdir($upload_dir, 0777, true);
                    }

                    $new_filename = 'school_logo_' . time() . '.' . $ext;
                    $upload_path = $upload_dir . $new_filename;

                    if (move_uploaded_file($_FILES['school_logo']['tmp_name'], $upload_path)) {
                        $stmt = $db->prepare("UPDATE school_settings SET school_logo = ? WHERE id = 1");
                        $stmt->execute([$upload_path]);

                        $message = "School logo uploaded successfully!";
                        $message_type = 'success';
                        $activeTab = 'general';
                    } else {
                        $message = "Error uploading file!";
                        $message_type = 'error';
                    }
                } else {
                    $message = "Invalid file type. Only JPG, PNG, and GIF allowed.";
                    $message_type = 'error';
                }
            }
        }

        if ($tab == 'upload_signature') {
            if (isset($_FILES['school_signature']) && $_FILES['school_signature']['error'] == 0) {
                $allowed = ['jpg', 'jpeg', 'png', 'gif'];
                $filename = $_FILES['school_signature']['name'];
                $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

                if (in_array($ext, $allowed)) {
                    $upload_dir = 'uploads/school/';
                    if (!file_exists($upload_dir)) {
                        mkdir($upload_dir, 0777, true);
                    }

                    $new_filename = 'school_signature_' . time() . '.' . $ext;
                    $upload_path = $upload_dir . $new_filename;

                    if (move_uploaded_file($_FILES['school_signature']['tmp_name'], $upload_path)) {
                        $stmt = $db->prepare("UPDATE school_settings SET school_signature = ? WHERE id = 1");
                        $stmt->execute([$upload_path]);

                        $message = "School signature uploaded successfully!";
                        $message_type = 'success';
                        $activeTab = 'general';
                    } else {
                        $message = "Error uploading file!";
                        $message_type = 'error';
                    }
                } else {
                    $message = "Invalid file type. Only JPG, PNG, and GIF allowed.";
                    $message_type = 'error';
                }
            }
        }

        if ($tab == 'upload_principal_signature') {
            if (isset($_FILES['principal_signature']) && $_FILES['principal_signature']['error'] == 0) {
                $allowed = ['jpg', 'jpeg', 'png', 'gif'];
                $filename = $_FILES['principal_signature']['name'];
                $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

                if (in_array($ext, $allowed)) {
                    $upload_dir = 'uploads/school/';
                    if (!file_exists($upload_dir)) {
                        mkdir($upload_dir, 0777, true);
                    }

                    $new_filename = 'principal_signature_' . time() . '.' . $ext;
                    $upload_path = $upload_dir . $new_filename;

                    if (move_uploaded_file($_FILES['principal_signature']['tmp_name'], $upload_path)) {
                        $stmt = $db->prepare("UPDATE school_settings SET principal_signature = ? WHERE id = 1");
                        $stmt->execute([$upload_path]);

                        $message = "Principal signature uploaded successfully!";
                        $message_type = 'success';
                        $activeTab = 'general';
                    } else {
                        $message = "Error uploading file!";
                        $message_type = 'error';
                    }
                } else {
                    $message = "Invalid file type. Only JPG, PNG, and GIF allowed.";
                    $message_type = 'error';
                }
            }
        }

        if ($tab == 'system_config') {
            $currency = strtoupper(trim($_POST['currency'] ?? ''));
            if (!preg_match('/^[A-Z]{3}$/', $currency)) {
                $currency = 'KES';
            }

            $timezone = trim($_POST['timezone'] ?? '');
            if (!in_array($timezone, timezone_identifiers_list(), true)) {
                $timezone = 'Africa/Nairobi';
            }

            $allowed_dates = ['Y-m-d', 'd/m/Y', 'd-m-Y', 'm/d/Y', 'd M Y'];
            $date_format = $_POST['date_format'] ?? 'Y-m-d';
            if (!in_array($date_format, $allowed_dates, true)) {
                $date_format = 'Y-m-d';
            }

            $allowed_times = ['H:i', 'H:i:s', 'h:i A'];
            $time_format = $_POST['time_format'] ?? 'H:i';
            if (!in_array($time_format, $allowed_times, true)) {
                $time_format = 'H:i';
            }

            $stmt = $db->prepare("UPDATE school_settings SET
                currency = ?,
                timezone = ?,
                date_format = ?,
                time_format = ?
                WHERE id = 1");
            $stmt->execute([$currency, $timezone, $date_format, $time_format]);

            $message = "System configuration saved.";
            $message_type = 'success';
            $activeTab = 'system';
        }

        if ($tab == 'payment_details') {
            $payment_paybill = sanitize($_POST['payment_paybill'] ?? '');
            $payment_account_number = sanitize($_POST['payment_account_number'] ?? '');
            $payment_till_number = sanitize($_POST['payment_till_number'] ?? '');
            $payment_instructions = sanitize($_POST['payment_instructions'] ?? '');
            $bank_name = sanitize($_POST['bank_name'] ?? '');
            $bank_account_number = sanitize($_POST['bank_account_number'] ?? '');
            $bank_account_name = sanitize($_POST['bank_account_name'] ?? '');
            $bank_branch = sanitize($_POST['bank_branch'] ?? '');
            $bank_swift_code = sanitize($_POST['bank_swift_code'] ?? '');
            $bank_instructions = sanitize($_POST['bank_instructions'] ?? '');

            $stmt = $db->prepare("UPDATE school_settings SET
                payment_paybill = ?,
                payment_account_number = ?,
                payment_till_number = ?,
                payment_instructions = ?,
                bank_name = ?,
                bank_account_number = ?,
                bank_account_name = ?,
                bank_branch = ?,
                bank_swift_code = ?,
                bank_instructions = ?,
                updated_at = NOW()
                WHERE id = 1");
            $stmt->execute([
                $payment_paybill,
                $payment_account_number,
                $payment_till_number,
                $payment_instructions,
                $bank_name,
                $bank_account_number,
                $bank_account_name,
                $bank_branch,
                $bank_swift_code,
                $bank_instructions,
            ]);

            $message = "Payment details saved. Fee statements and receipts will use them immediately.";
            $message_type = 'success';
            $activeTab = 'payments';
        }

        if ($tab == 'security_settings') {
            $finance_enabled = isset($_POST['finance_access_enabled']) ? 1 : 0;
            $finance_key = sanitize($_POST['finance_access_key'] ?? '');

            if ($finance_enabled && $finance_key === '') {
                throw new Exception('Set an access key before enabling the finance gate.');
            }

            $stmt = $db->prepare("UPDATE school_settings SET
                finance_access_enabled = ?,
                finance_access_key = ?
                WHERE id = 1");
            $stmt->execute([$finance_enabled, $finance_key]);

            $message = $finance_enabled
                ? "Security settings saved. Finance now requires the access key."
                : "Security settings saved. The finance access gate is off.";
            $message_type = 'success';
            $activeTab = 'security';
        }

        if ($tab == 'sms_config') {
            $activeTab = 'sms';
            $mode = (($_POST['sms_mode'] ?? 'system') === 'own') ? 'own' : 'system';
            $provider = sanitize($_POST['provider'] ?? 'BlessedTexts');
            $sender_id = sanitize($_POST['sender_id'] ?? '');
            $api_key = trim($_POST['api_key'] ?? '');
            $own_provider = sanitize($_POST['own_provider'] ?? '');
            $own_sender_id = sanitize($_POST['own_sender_id'] ?? '');
            $own_api_key = trim($_POST['own_api_key'] ?? '');
            $own_api_url = trim($_POST['own_api_url'] ?? '');
            if ($own_api_url !== '') {
                $own_api_url = preg_replace('#/(sendsms|credit-balance)$#i', '', rtrim($own_api_url, '/'));
            }

            if ($own_api_url !== '' && !preg_match('#^https?://#i', $own_api_url)) {
                throw new Exception("The own provider URL must start with http:// or https://");
            }

            $stmt = $db->prepare("SELECT * FROM api_settings WHERE api_type = 'sms' LIMIT 1");
            $stmt->execute();
            $existing = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

            if ($api_key === '') {
                $api_key = $existing['api_key'] ?? '';
            }
            if ($own_api_key === '') {
                $own_api_key = trim((string)($existing['own_api_key'] ?? ''));
            }
            if ($own_api_key === '') {
                $own_api_key = $_SESSION['own_sms_api_key'] ?? '';
            }

            if ($mode === 'own' && $own_api_key === '') {
                throw new Exception("Enter the API key for your own provider.");
            }
            if ($mode === 'own') {
                $_SESSION['own_sms_api_key'] = $own_api_key;
            }
            if ($mode === 'system' && $api_key === '') {
                throw new Exception("The system SMS key is missing. Ask the system administrator to set it.");
            }

            $values = [
                'sms_mode' => $mode,
                'provider' => $provider !== '' ? $provider : 'BlessedTexts',
                'api_key' => $api_key,
                'sender_id' => $sender_id,
                'own_provider' => $own_provider,
                'own_sender_id' => $own_sender_id,
                'own_api_key' => $own_api_key,
                'own_api_url' => $own_api_url,
            ];

            if (!empty($existing)) {
                $stmt = $db->prepare("UPDATE api_settings SET sms_mode = ?, provider = ?, api_key = ?, sender_id = ?, own_provider = ?, own_sender_id = ?, own_api_key = ?, own_api_url = ? WHERE api_type = 'sms'");
                $stmt->execute(array_values($values));
            } else {
                $stmt = $db->prepare("INSERT INTO api_settings (api_type, sms_mode, provider, api_key, sender_id, own_provider, own_sender_id, own_api_key, own_api_url) VALUES ('sms', ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute(array_values($values));
            }

            $message = $mode === 'own'
                ? "SMS settings saved. Messages will use your own provider; the API key is saved and will remain here."
                : "SMS settings saved. Messages will use system credits.";
            $message_type = 'success';
        }

        if ($tab == 'email_config') {
            $activeTab = 'email';
            $smtp_host = trim(strip_tags((string)($_POST['smtp_host'] ?? '')));
            $smtp_port = (int)($_POST['smtp_port'] ?? 587);
            $smtp_username = trim(strip_tags((string)($_POST['smtp_username'] ?? '')));
            $smtp_password = trim((string)($_POST['smtp_password'] ?? ''));
            $from_email = trim(strip_tags((string)($_POST['from_email'] ?? '')));
            $from_name = trim(strip_tags((string)($_POST['from_name'] ?? '')));
            $smtp_encryption = in_array($_POST['smtp_encryption'] ?? '', ['tls', 'ssl', 'none'], true)
                ? $_POST['smtp_encryption'] : 'tls';

            if ($smtp_host === '' || $smtp_username === '' || $from_name === '') {
                throw new Exception("Host, username and sender name are required.");
            }
            if (!filter_var($from_email, FILTER_VALIDATE_EMAIL)) {
                throw new Exception("Enter a valid sender email address.");
            }
            if ($smtp_port < 1 || $smtp_port > 65535) {
                throw new Exception("Enter a valid SMTP port.");
            }

            $stmt = $db->query("SELECT id, api_key FROM api_settings WHERE api_type = 'email' LIMIT 1");
            $existing = $stmt->fetch(PDO::FETCH_ASSOC);
            $existing_data = $existing ? (json_decode($existing['api_key'], true) ?: []) : [];

            if ($smtp_password === '') {
                $smtp_password = $existing_data['smtp_password'] ?? '';
            }
            if ($smtp_password === '') {
                throw new Exception("Enter the SMTP password.");
            }

            $config_data = json_encode([
                'smtp_host' => $smtp_host,
                'smtp_port' => $smtp_port,
                'smtp_username' => $smtp_username,
                'smtp_password' => $smtp_password,
                'smtp_encryption' => $smtp_encryption,
                'from_email' => $from_email,
                'from_name' => $from_name,
            ]);

            if ($existing) {
                $stmt = $db->prepare("UPDATE api_settings SET provider = 'SMTP', api_key = ?, sender_id = ?, is_active = 1 WHERE api_type = 'email'");
                $stmt->execute([$config_data, $from_email]);
            } else {
                $stmt = $db->prepare("INSERT INTO api_settings (api_type, provider, api_key, sender_id, is_active) VALUES ('email', 'SMTP', ?, ?, 1)");
                $stmt->execute([$config_data, $from_email]);
            }

            $message = "SMTP settings saved.";
            $message_type = 'success';
        }

        if ($tab == 'email_test') {
            $activeTab = 'email';
            $test_email = trim(strip_tags((string)($_POST['test_email'] ?? '')));
            if (!filter_var($test_email, FILTER_VALIDATE_EMAIL)) {
                throw new Exception("Enter a valid email address for the test.");
            }
            require_once 'includes/email_helper.php';
            $body = "<p>This is a test message from your school management system.</p>"
                  . "<p>Sent " . date('d M Y, H:i') . ". If you received this, SMTP is working.</p>";
            $result = sendEmail($db, $test_email, "SMTP test", $body);
            if (!$result['success']) {
                throw new Exception($result['message']);
            }
            $message = "Test email sent to {$test_email}.";
            $message_type = 'success';
        }

        if ($tab == 'network') {
            $activeTab = 'network';
            $hosting_mode = (($_POST['hosting_mode'] ?? 'local') === 'online') ? 'online' : 'local';
            $db_host = trim((string)($_POST['db_host'] ?? ''));
            $db_port = trim((string)($_POST['db_port'] ?? '5432'));
            $db_name = trim((string)($_POST['db_name'] ?? ''));
            $db_user = trim((string)($_POST['db_user'] ?? ''));
            $db_pass = (string)($_POST['db_pass'] ?? '');
            $site_url = trim((string)($_POST['site_url'] ?? ''));

            if ($db_host === '' || $db_name === '' || $db_user === '') {
                throw new Exception("Database host, name and user are required.");
            }
            if (!preg_match('/^\d+$/', $db_port) || (int)$db_port < 1 || (int)$db_port > 65535) {
                throw new Exception("Enter a valid database port (1-65535).");
            }
            if ($db_pass === '') {
                $db_pass = (string)Env::get('DB_PASS', '');
            }

            $new_values = [
                'HOSTING_MODE' => $hosting_mode,
                'DB_DRIVER'    => 'pgsql',
                'DB_HOST'      => $db_host,
                'DB_PORT'      => $db_port,
                'DB_NAME'      => $db_name,
                'DB_USER'      => $db_user,
                'DB_PASS'      => $db_pass,
            ];
            if ($site_url !== '') {
                $new_values['SITE_URL'] = rtrim($site_url, '/');
            }

            list($ok, $err) = settings_write_env($new_values);
            if (!$ok) {
                throw new Exception($err);
            }

            // Reflect the saved values in this same request.
            foreach ($new_values as $k => $v) {
                $_ENV[$k] = $v;
                putenv("$k=$v");
            }

            $message = $hosting_mode === 'online'
                ? "Online hosting settings saved. Reload this page so the new connection takes effect."
                : "Local (LAN) hosting settings saved. Reload this page so the new connection takes effect.";
            $message_type = 'success';
        }
    } catch (Exception $e) {
        $message = "Error: " . $e->getMessage();
        $message_type = 'error';
    }
}

// Email results are shown as a floating toast instead of the inline alert.
if ($message !== '' && in_array($tab ?? '', ['email_config', 'email_test'], true)) {
    $toast_message = $message;
    $toast_type = ($message_type === 'error') ? 'error' : 'success';
    $message = '';
    $message_type = '';
}

// Get current settings
try {
    $stmt = $db->query("SELECT * FROM school_settings WHERE id = 1");
    $settings = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$settings) {
        $message = "Please run the setup script first to initialize school settings.";
        $message_type = 'error';
        $settings = [];
    }
} catch (Exception $e) {
    $message = "Error loading settings. Please run create_school_settings_table.php first.";
    $message_type = 'error';
    $settings = [];
}

// SMS gateway summary & configuration state
$sms_api = [];
try {
    $stmt = $db->query("SELECT * FROM api_settings WHERE api_type = 'sms' LIMIT 1");
    $sms_api = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    $sms_api = [];
}

$sms_mode = (($sms_api['sms_mode'] ?? 'system') === 'own') ? 'own' : 'system';
$sms_provider = trim((string)($sms_api['own_provider'] ?? ($sms_api['provider'] ?? 'BlessedTexts')));
$sms_sender = $sms_mode === 'own'
    ? (string)($sms_api['own_sender_id'] ?? '')
    : (string)($sms_api['sender_id'] ?? '');
$sms_base = trim((string)($sms_api['own_api_url'] ?? ''));
$sms_base = $sms_base !== '' ? $sms_base : 'https://api.blessedtexts.com/api/sms/v1';
$system_key_ready = !empty($sms_api['api_key']);
$own_key_ready = !empty($_SESSION['own_sms_api_key']) || !empty($sms_api['own_api_key']);

$sms_provider_balance = null;
if ($sms_mode === 'own' && $own_key_ready) {
    try {
        require_once 'includes/sms_helper.php';
        $own_balance_key = $_SESSION['own_sms_api_key'] ?? '';
        if ($own_balance_key === '') {
            $own_balance_key = (string)($sms_api['own_api_key'] ?? '');
        }
        $sms = new BlessedTextsSMS(
            $own_balance_key,
            $sms_api['own_sender_id'] ?? '',
            !empty($sms_api['own_api_url']) ? $sms_api['own_api_url'] : null
        );
        $bal = $sms->getBalance();
        if (!empty($bal['success'])) {
            $sms_provider_balance = $bal['balance'];
        }
    } catch (Throwable $e) {
    }
} elseif ($sms_mode === 'system' && $system_key_ready) {
    try {
        require_once 'includes/sms_helper.php';
        $sms = new BlessedTextsSMS($sms_api['api_key'], $sms_api['sender_id'] ?? '');
        $bal = $sms->getBalance();
        if (!empty($bal['success'])) {
            $sms_provider_balance = $bal['balance'];
        }
    } catch (Throwable $e) {
    }
}

// Email (SMTP) configuration state
$smtp_config = [];
try {
    $smtp_config = $db->query("SELECT * FROM api_settings WHERE api_type = 'email' LIMIT 1")->fetch(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    $smtp_config = [];
}
$smtp_data = !empty($smtp_config['api_key']) ? (json_decode($smtp_config['api_key'], true) ?: []) : [];
$smtp_configured = !empty($smtp_data['smtp_host']) && !empty($smtp_data['smtp_password']);

$user_credits = 0;
try {
    $stmt = $db->prepare("SELECT sms_balance FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $user_credits = (int)$stmt->fetchColumn();
} catch (Throwable $e) {
    $user_credits = 0;
}

// Role overview
$role_stats = ['roles' => 0, 'users' => 0, 'permissions' => 0, 'rows' => []];
try {
    $role_stats['roles'] = (int)$db->query("SELECT COUNT(*) FROM roles")->fetchColumn();
    $role_stats['users'] = (int)$db->query("SELECT COUNT(*) FROM users")->fetchColumn();
    $role_stats['permissions'] = (int)$db->query("SELECT COUNT(*) FROM permissions")->fetchColumn();
    $role_stats['rows'] = $db->query("
        SELECT r.id, r.role_name, r.description, r.is_system_role,
               (SELECT COUNT(DISTINCT ur.user_id) FROM user_roles ur WHERE ur.role_id = r.id) AS users_count
        FROM roles r
        ORDER BY r.is_system_role DESC, r.role_name ASC
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    // Leave defaults; the tab still renders with links.
}

// Security parameters from environment
$rate_attempts = 5;
$rate_window = 300;
$session_lifetime = 3600;
try {
    $rate_attempts = (int)Env::get('RATE_LIMIT_ATTEMPTS', 5);
    $rate_window = (int)Env::get('RATE_LIMIT_WINDOW', 300);
    $session_lifetime = (int)Env::get('SESSION_LIFETIME', 3600);
} catch (Throwable $e) {
    // Keep defaults.
}

// Licensing summary
$license_active = !empty($settings['is_activated']);
$subscription_active = !empty($settings['subscription_active']);
$plan_label = trim((string)($settings['subscription_plan'] ?? '')) ?: 'Premium';
$license_expiry_raw = $settings['subscription_expiry'] ?: ($settings['activation_expiry'] ?? '');
$license_expiry_label = '—';
$license_days = null;
if (!empty($license_expiry_raw)) {
    $ts = strtotime((string)$license_expiry_raw);
    if ($ts) {
        $license_expiry_label = date('d M Y', $ts);
        $license_days = (int)floor(($ts - strtotime(date('Y-m-d'))) / 86400);
    }
}
$activation_key = (string)($settings['activation_key'] ?? '');
$activation_key_masked = '—';
if ($activation_key !== '') {
    $activation_key_masked = strlen($activation_key) > 9
        ? substr($activation_key, 0, 4) . '-••••-••••-' . substr($activation_key, -4)
        : str_repeat('•', max(0, strlen($activation_key) - 2)) . substr($activation_key, -2);
}

$currency_options = ['KES', 'USD', 'UGX', 'TZS', 'RWF', 'EUR', 'GBP', 'ZAR'];
$current_currency = strtoupper((string)($settings['currency'] ?? 'KES'));
if (!in_array($current_currency, $currency_options, true) && $current_currency !== '') {
    $currency_options[] = $current_currency;
}

$timezone_options = [
    'Africa/Nairobi' => 'Nairobi (EAT)',
    'Africa/Kampala' => 'Kampala (EAT)',
    'Africa/Dar_es_Salaam' => 'Dar es Salaam (EAT)',
    'Africa/Kigali' => 'Kigali (CAT)',
    'Africa/Addis_Ababa' => 'Addis Ababa (EAT)',
    'Africa/Mogadishu' => 'Mogadishu (EAT)',
    'Africa/Lusaka' => 'Lusaka (CAT)',
    'Africa/Harare' => 'Harare (CAT)',
    'Africa/Johannesburg' => 'Johannesburg (SAST)',
    'Africa/Lagos' => 'Lagos (WAT)',
    'Africa/Accra' => 'Accra (GMT)',
    'Europe/London' => 'London',
    'Europe/Paris' => 'Paris',
    'Asia/Dubai' => 'Dubai',
    'UTC' => 'UTC',
];
$current_timezone = (string)($settings['timezone'] ?? 'Africa/Nairobi');
if (!isset($timezone_options[$current_timezone]) && $current_timezone !== '') {
    $timezone_options[$current_timezone] = $current_timezone;
}

$date_format_options = [
    'Y-m-d' => '2026-12-05 (ISO)',
    'd/m/Y' => '05/12/2026',
    'd-m-Y' => '05-12-2026',
    'm/d/Y' => '12/05/2026',
    'd M Y' => '05 Dec 2026',
];
$current_date_format = (string)($settings['date_format'] ?? 'Y-m-d');
if (!isset($date_format_options[$current_date_format]) && $current_date_format !== '') {
    $date_format_options[$current_date_format] = $current_date_format;
}

$time_format_options = [
    'H:i' => '14:30 (24-hour)',
    'H:i:s' => '14:30:00',
    'h:i A' => '02:30 PM',
];
$current_time_format = (string)($settings['time_format'] ?? 'H:i');
if (!isset($time_format_options[$current_time_format]) && $current_time_format !== '') {
    $time_format_options[$current_time_format] = $current_time_format;
}

$school_logo_path = (string)($settings['school_logo'] ?? '');
$has_logo = $school_logo_path !== '' && file_exists($school_logo_path);

// Network & hosting summary
$net_mode = 'local';
$net_host = '127.0.0.1';
$net_port = '5432';
$net_name = 'sms1';
$net_user = 'admin';
$net_site_url = '';
try {
    $net_mode     = Env::get('HOSTING_MODE', 'local') === 'online' ? 'online' : 'local';
    $net_host     = (string)Env::get('DB_HOST', '127.0.0.1');
    $net_port     = (string)Env::get('DB_PORT', '5432');
    $net_name     = (string)Env::get('DB_NAME', 'sms1');
    $net_user     = (string)Env::get('DB_USER', 'admin');
    $net_site_url = (string)Env::get('SITE_URL', '');
} catch (Throwable $e) {
    // Keep defaults.
}
$net_local_ips = settings_local_ipv4();
$net_scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$net_http_host = (string)($_SERVER['HTTP_HOST'] ?? '');
$net_http_port = '';
if (strpos($net_http_host, ':') !== false) {
    $net_http_port = substr($net_http_host, strrpos($net_http_host, ':') + 1);
}
$net_share_url = $net_local_ips
    ? $net_scheme . '://' . $net_local_ips[0] . ($net_http_port !== '' ? ':' . $net_http_port : '')
    : '';

$page_title = "Settings & Configuration";
include 'includes/header.php';
?>

<style>
.settings-container {
    max-width: 1440px;
    margin: 0 auto;
}

/* ── Hero ─────────────────────────────────────── */
.settings-hero {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 22px;
    flex-wrap: wrap;
    padding: 24px 26px;
    border: 1px solid var(--border-color, #e0e0e0);
    border-radius: 18px;
    background: var(--bg-card, #ffffff);
    box-shadow: var(--shadow-card);
    margin-bottom: 22px;
    position: relative;
    overflow: hidden;
}

.settings-hero::after {
    content: "";
    position: absolute;
    right: -90px;
    bottom: -130px;
    width: 300px;
    height: 300px;
    border-radius: 50%;
    background: var(--bg-hover, #f8f9fa);
    pointer-events: none;
}

.hero-main {
    display: flex;
    align-items: center;
    gap: 16px;
    position: relative;
    z-index: 1;
}

.hero-logo {
    width: 54px;
    height: 54px;
    flex: 0 0 auto;
    border: 1px solid var(--border-color, #e0e0e0);
    border-radius: 14px;
    background: var(--bg-hover, #f8f9fa);
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
}

.hero-logo img {
    width: 100%;
    height: 100%;
    object-fit: contain;
    padding: 4px;
}

.hero-logo .material-icons {
    font-size: 26px;
    color: var(--text-primary, #202124);
}

.settings-hero h1 {
    margin: 0 0 4px;
    font-size: 24px;
    font-weight: 700;
    letter-spacing: -0.02em;
    color: var(--text-primary, #202124) !important;
    line-height: 1.2;
}

.settings-hero p {
    margin: 0;
    font-size: 13.5px;
    color: var(--text-secondary, #5f6368);
    max-width: 620px;
}

.hero-chips {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    position: relative;
    z-index: 1;
}

.chip {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 7px 12px;
    border-radius: 999px;
    border: 1px solid var(--border-color, #e0e0e0);
    background: var(--bg-card, #ffffff);
    color: var(--text-secondary, #5f6368);
    font-size: 12px;
    font-weight: 600;
    white-space: nowrap;
}

.chip .dot {
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: var(--text-muted, #9aa0a6);
}

.chip.on .dot { background: var(--mono-solid, #111111); }
.chip.off { color: var(--text-muted, #9aa0a6); }
.chip.off .dot { background: transparent; border: 1px solid var(--text-muted, #9aa0a6); }

/* ── Layout ───────────────────────────────────── */
.settings-shell {
    display: grid;
    grid-template-columns: 268px minmax(0, 1fr);
    gap: 22px;
    align-items: start;
}

.settings-nav {
    position: sticky;
    top: 16px;
    background: var(--bg-card, #ffffff);
    border: 1px solid var(--border-color, #e0e0e0);
    border-radius: 16px;
    padding: 12px;
    box-shadow: var(--shadow-card);
}

.nav-group { margin-bottom: 8px; }
.nav-group:last-child { margin-bottom: 0; }

.nav-group-title {
    padding: 10px 12px 6px;
    font-size: 10.5px;
    letter-spacing: 0.12em;
    text-transform: uppercase;
    font-weight: 700;
    color: var(--text-muted, #9aa0a6);
}

.settings-nav button,
.settings-nav a {
    width: 100%;
    display: flex;
    align-items: center;
    gap: 11px;
    padding: 10px 12px;
    margin: 1px 0;
    border: 0;
    border-radius: 10px;
    background: transparent;
    color: var(--text-secondary, #5f6368);
    font-family: inherit;
    font-size: 13.5px;
    font-weight: 500;
    text-align: left;
    text-decoration: none;
    cursor: pointer;
    transition: background 0.16s ease, color 0.16s ease;
}

.settings-nav button:hover,
.settings-nav a:hover {
    background: var(--bg-hover, #f8f9fa);
    color: var(--text-primary, #202124);
}

.settings-nav button.active {
    background: var(--mono-solid, #111111);
    color: var(--mono-on-solid, #ffffff);
}

.settings-nav button .material-icons,
.settings-nav a .material-icons {
    font-size: 19px;
}

.settings-nav .ext-icon {
    margin-left: auto;
    font-size: 15px !important;
    opacity: 0.55;
}

.settings-content { min-width: 0; }

.settings-panel { display: none; }
.settings-panel.active { display: block; animation: panelIn 0.22s ease; }

@keyframes panelIn {
    from { opacity: 0; transform: translateY(6px); }
    to { opacity: 1; transform: translateY(0); }
}

.panel-head { margin: 0 0 18px; padding: 0 4px; }

.panel-head h2 {
    margin: 0 0 5px;
    font-size: 21px;
    font-weight: 700;
    letter-spacing: -0.01em;
    color: var(--text-primary, #202124) !important;
}

.panel-head p {
    margin: 0;
    font-size: 13.5px;
    color: var(--text-secondary, #5f6368);
}

/* ── Cards & forms ────────────────────────────── */
.settings-card {
    background: var(--bg-card, #ffffff);
    border: 1px solid var(--border-color, #e0e0e0);
    border-radius: 16px;
    padding: 24px;
    box-shadow: var(--shadow-card);
    margin-bottom: 18px;
}

.card-head {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 14px;
    margin-bottom: 20px;
}

.card-head h3 {
    margin: 0;
    display: flex;
    align-items: center;
    gap: 11px;
    font-size: 15.5px;
    font-weight: 700;
    color: var(--text-primary, #202124) !important;
}

.card-head h3 .material-icons {
    font-size: 19px;
    padding: 7px;
    border: 1px solid var(--border-color, #e0e0e0);
    border-radius: 10px;
    background: var(--bg-hover, #f8f9fa);
    color: var(--text-primary, #202124);
}

.card-head .card-note {
    font-size: 12.5px;
    color: var(--text-secondary, #5f6368);
    text-align: right;
    max-width: 300px;
}

.settings-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
    gap: 18px;
    margin-bottom: 20px;
}

.form-group { margin-bottom: 18px; }
.form-group:last-child { margin-bottom: 0; }

.form-group label {
    display: block;
    font-weight: 600;
    margin-bottom: 7px;
    color: var(--text-primary, #202124);
    font-size: 13.5px;
}

.form-control {
    width: 100%;
    padding: 11px 12px;
    border: 1px solid var(--border-input, #dadce0);
    border-radius: 10px;
    background: var(--bg-input, #ffffff);
    color: var(--text-primary, #202124);
    font-size: 14px;
    font-family: inherit;
    box-sizing: border-box;
    transition: border-color 0.16s ease, box-shadow 0.16s ease;
}

.form-control:focus {
    outline: none;
    border-color: var(--mono-border-strong, #111111);
    box-shadow: 0 0 0 3px var(--mono-ring, rgba(0, 0, 0, 0.12));
}

textarea.form-control { resize: vertical; min-height: 90px; }

.field-hint {
    margin-top: 6px;
    font-size: 12px;
    color: var(--text-muted, #9aa0a6);
    line-height: 1.45;
}

.form-section-title {
    margin: 26px 0 14px;
    padding-top: 20px;
    border-top: 1px solid var(--border-light, #f0f0f0);
    font-size: 11px;
    letter-spacing: 0.1em;
    text-transform: uppercase;
    font-weight: 700;
    color: var(--text-muted, #9aa0a6);
}

.form-section-title:first-child { margin-top: 0; padding-top: 0; border-top: 0; }

.btn-primary,
.btn-ghost {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 11px 18px;
    border-radius: 10px;
    border: 1px solid transparent;
    font-family: inherit;
    font-size: 13.5px;
    font-weight: 600;
    cursor: pointer;
    text-decoration: none;
    transition: background 0.16s ease, opacity 0.16s ease, border-color 0.16s ease;
}

.btn-primary {
    background: var(--mono-solid, #111111);
    color: var(--mono-on-solid, #ffffff);
}

.btn-primary:hover { opacity: 0.88; }

.btn-ghost {
    background: transparent;
    border-color: var(--border-input, #dadce0);
    color: var(--text-primary, #202124);
}

.btn-ghost:hover { background: var(--bg-hover, #f8f9fa); }

.btn-primary .material-icons,
.btn-ghost .material-icons { font-size: 18px; }

.actions-row {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    margin-top: 20px;
}

/* ── Alerts ───────────────────────────────────── */
.alert {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 13px 16px;
    border: 1px solid var(--border-color, #e0e0e0);
    border-left: 3px solid var(--mono-solid, #111111);
    border-radius: 10px;
    background: var(--bg-card, #ffffff);
    color: var(--text-primary, #202124);
    font-size: 13.5px;
    box-shadow: var(--shadow-card);
    margin-bottom: 18px;
}

.alert-error { border-left-color: #b3261e; }
.alert .material-icons { font-size: 19px; }

/* ── Info box ─────────────────────────────────── */
.info-box {
    margin-top: 18px;
    padding: 14px 16px;
    border: 1px solid var(--border-color, #e0e0e0);
    border-left: 3px solid var(--mono-solid, #111111);
    border-radius: 10px;
    background: var(--bg-hover, #f8f9fa);
    color: var(--text-secondary, #5f6368);
    font-size: 12.5px;
    line-height: 1.55;
}

.info-box strong { color: var(--text-primary, #202124); }

/* ── Stats ────────────────────────────────────── */
.stat-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(165px, 1fr));
    gap: 13px;
}

.stat {
    padding: 16px 18px;
    border: 1px solid var(--border-color, #e0e0e0);
    border-radius: 13px;
    background: var(--bg-hover, #f8f9fa);
}

.stat .k {
    font-size: 10.5px;
    letter-spacing: 0.09em;
    text-transform: uppercase;
    font-weight: 700;
    color: var(--text-muted, #9aa0a6);
}

.stat .v {
    margin-top: 7px;
    font-size: 22px;
    font-weight: 700;
    letter-spacing: -0.02em;
    color: var(--text-primary, #202124);
    overflow-wrap: anywhere;
}

.stat .v.small { font-size: 15px; line-height: 1.35; }
.stat .h { margin-top: 3px; font-size: 11.5px; color: var(--text-secondary, #5f6368); }

/* ── Key/value rows ───────────────────────────── */
.kv-list { display: flex; flex-direction: column; }

.kv {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 18px;
    padding: 12px 0;
    border-bottom: 1px solid var(--border-light, #f0f0f0);
    font-size: 13.5px;
}

.kv:last-child { border-bottom: 0; }
.kv .k { color: var(--text-secondary, #5f6368); }
.kv .v { font-weight: 600; color: var(--text-primary, #202124); text-align: right; overflow-wrap: anywhere; }
.kv .v.mono { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 12.5px; }

/* ── SMS Mode Switcher ────────────────────────── */
.mode-tabs { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px; margin-bottom: 18px; }
.mode-card {
    display: flex; gap: 10px; align-items: flex-start; padding: 13px 14px;
    border: 1px solid var(--border-input, #dadce0); border-radius: 12px; cursor: pointer;
    background: var(--bg-card, #ffffff); transition: border-color 0.16s ease, background 0.16s ease;
}
.mode-card:has(input:checked) { border-color: var(--mono-border-strong, #111111); background: var(--bg-hover, #f8f9fa); }
.mode-card input { accent-color: var(--mono-solid, #111111); margin-top: 3px; }
.mode-card strong { display: block; font-size: 13.5px; font-weight: 600; color: var(--text-primary, #202124); }
.mode-card small { display: block; margin-top: 2px; font-size: 12px; line-height: 1.4; color: var(--text-secondary, #5f6368); }
.mode-panel[hidden] { display: none; }
.test-sms-box { margin-top: 22px; padding-top: 20px; border-top: 1px solid var(--border-light, #f0f0f0); }

/* ── Branding uploads ─────────────────────────── */
.split-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
    gap: 18px;
}

.image-preview {
    margin-bottom: 16px;
    padding: 12px;
    border: 1px solid var(--border-color, #e0e0e0);
    border-radius: 12px;
    background: var(--bg-hover, #f8f9fa);
    text-align: center;
}

.image-preview img {
    max-width: 100%;
    max-height: 120px;
    object-fit: contain;
    border-radius: 8px;
}

.image-preview p {
    margin: 0 0 8px;
    font-size: 12px;
    font-weight: 600;
    color: var(--text-secondary, #5f6368);
}

.upload-area {
    border: 1.5px dashed var(--border-input, #dadce0);
    border-radius: 12px;
    padding: 22px;
    text-align: center;
    background: var(--bg-hover, #f8f9fa);
    transition: border-color 0.16s ease;
    margin-bottom: 16px;
}

.upload-area:hover { border-color: var(--mono-border-strong, #111111); }
.upload-area .material-icons { font-size: 34px; color: var(--text-muted, #9aa0a6); }
.upload-area p { margin: 8px 0 4px; font-weight: 600; font-size: 13.5px; color: var(--text-primary, #202124); }
.upload-area small { color: var(--text-muted, #9aa0a6); font-size: 11.5px; }
.upload-area input[type="file"] { margin-top: 12px; font-size: 12.5px; }

/* ── Toggle switch ────────────────────────────── */
.switch {
    display: inline-flex;
    align-items: center;
    gap: 11px;
    cursor: pointer;
    font-size: 13.5px;
    font-weight: 600;
    color: var(--text-primary, #202124);
    user-select: none;
}

.switch input { position: absolute; opacity: 0; pointer-events: none; }

.switch .track {
    width: 42px;
    height: 24px;
    flex: 0 0 auto;
    border-radius: 999px;
    border: 1px solid var(--border-input, #dadce0);
    background: var(--bg-hover, #f8f9fa);
    position: relative;
    transition: background 0.16s ease, border-color 0.16s ease;
}

.switch .track::after {
    content: "";
    position: absolute;
    top: 2px;
    left: 2px;
    width: 18px;
    height: 18px;
    border-radius: 50%;
    background: var(--text-muted, #9aa0a6);
    transition: transform 0.16s ease, background 0.16s ease;
}

.switch input:checked + .track {
    background: var(--mono-solid, #111111);
    border-color: var(--mono-solid, #111111);
}

.switch input:checked + .track::after {
    transform: translateX(18px);
    background: var(--mono-on-solid, #ffffff);
}

/* ── Roles & docs ─────────────────────────────── */
.role-list { display: flex; flex-direction: column; }

.role-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    padding: 13px 0;
    border-bottom: 1px solid var(--border-light, #f0f0f0);
}

.role-row:last-child { border-bottom: 0; }
.role-name { font-weight: 600; font-size: 13.5px; color: var(--text-primary, #202124); }
.role-desc { margin-top: 2px; font-size: 12px; color: var(--text-secondary, #5f6368); }
.role-meta { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; justify-content: flex-end; }

.tag {
    font-size: 10.5px;
    font-weight: 700;
    letter-spacing: 0.05em;
    text-transform: uppercase;
    border: 1px solid var(--border-color, #e0e0e0);
    border-radius: 7px;
    padding: 3px 7px;
    color: var(--text-secondary, #5f6368);
    white-space: nowrap;
}

.count-pill {
    font-size: 11.5px;
    color: var(--text-secondary, #5f6368);
    border: 1px solid var(--border-color, #e0e0e0);
    border-radius: 999px;
    padding: 3px 9px;
    white-space: nowrap;
}

.doc-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(230px, 1fr));
    gap: 13px;
}

.doc-link {
    display: flex;
    gap: 13px;
    align-items: flex-start;
    padding: 16px;
    border: 1px solid var(--border-color, #e0e0e0);
    border-radius: 13px;
    background: var(--bg-card, #ffffff);
    color: inherit;
    text-decoration: none;
    transition: border-color 0.16s ease, transform 0.16s ease;
}

.doc-link:hover {
    border-color: var(--mono-border-strong, #111111);
    transform: translateY(-1px);
}

.doc-link .material-icons {
    font-size: 19px;
    padding: 7px;
    border: 1px solid var(--border-color, #e0e0e0);
    border-radius: 9px;
    background: var(--bg-hover, #f8f9fa);
    color: var(--text-primary, #202124);
}

.doc-link h4 {
    margin: 0 0 3px;
    font-size: 13.5px;
    font-weight: 700;
    color: var(--text-primary, #202124) !important;
}

.doc-link p {
    margin: 0;
    font-size: 12px;
    line-height: 1.45;
    color: var(--text-secondary, #5f6368);
}

.terms { font-size: 13px; line-height: 1.65; color: var(--text-secondary, #5f6368); }
.terms h4 { margin: 18px 0 5px; font-size: 13.5px; font-weight: 700; color: var(--text-primary, #202124) !important; }
.terms h4:first-child { margin-top: 0; }
.terms ul { margin: 0 0 0 18px; padding: 0; }
.terms li { margin-bottom: 6px; }

/* ── Licensing ────────────────────────────────── */
.license-banner {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 18px;
    flex-wrap: wrap;
    padding: 22px;
    border: 1px solid var(--border-color, #e0e0e0);
    border-radius: 14px;
    background: var(--bg-hover, #f8f9fa);
    margin-bottom: 20px;
}

.license-banner .license-title {
    display: flex;
    align-items: center;
    gap: 12px;
    font-size: 16px;
    font-weight: 700;
    color: var(--text-primary, #202124);
}

.license-banner .license-title .material-icons {
    font-size: 24px;
    padding: 8px;
    border: 1px solid var(--border-color, #e0e0e0);
    border-radius: 11px;
    background: var(--bg-card, #ffffff);
}

.license-banner .license-sub {
    margin-top: 3px;
    font-size: 12.5px;
    color: var(--text-secondary, #5f6368);
}

.meter {
    height: 8px;
    border-radius: 999px;
    background: var(--bg-card, #ffffff);
    border: 1px solid var(--border-color, #e0e0e0);
    overflow: hidden;
    margin-top: 10px;
}

.meter span {
    display: block;
    height: 100%;
    background: var(--mono-solid, #111111);
    border-radius: 999px;
}

/* ── Responsive ───────────────────────────────── */
@media (max-width: 1000px) {
    .settings-shell { grid-template-columns: 1fr; }

    .settings-nav {
        position: static;
        display: flex;
        flex-wrap: nowrap;
        gap: 6px;
        overflow-x: auto;
        padding: 10px;
    }

    .nav-group { display: contents; }
    .nav-group-title { display: none; }

    .settings-nav button,
    .settings-nav a {
        width: auto;
        flex: 0 0 auto;
        white-space: nowrap;
        border: 1px solid var(--border-color, #e0e0e0);
        margin: 0;
    }

    .settings-nav button.active { border-color: var(--mono-solid, #111111); }
    .settings-nav .ext-icon { display: none; }
}

@media (max-width: 640px) {
    .settings-hero { padding: 20px; }
    .settings-card { padding: 18px; }
    .settings-hero h1 { font-size: 20px; }
}

/* Floating toast notifications */
.toast-container { position: fixed; top: 20px; right: 20px; z-index: 4000; display: flex; flex-direction: column; gap: 10px; }
.toast { display: flex; align-items: flex-start; gap: 10px; min-width: 280px; max-width: 380px; padding: 14px 16px; border-radius: 10px; background: var(--mono-solid, #111111); color: var(--mono-on-solid, #ffffff); box-shadow: 0 12px 30px rgba(0,0,0,0.25); font-size: 13.5px; opacity: 0; transform: translateY(-10px); transition: opacity .25s ease, transform .25s ease; }
.toast.show { opacity: 1; transform: translateY(0); }
.toast.is-error { background: #b3261e; }
.toast > .material-icons { font-size: 18px; margin-top: 1px; }
.toast .toast-text { flex: 1; line-height: 1.45; }
.toast .toast-close { background: none; border: 0; padding: 0; color: inherit; cursor: pointer; opacity: .8; display: inline-flex; }
.toast .toast-close:hover { opacity: 1; }
.toast .toast-close .material-icons { font-size: 16px; }
@media (max-width: 480px) { .toast-container { top: 12px; left: 12px; right: 12px; } .toast { max-width: none; min-width: 0; } }

/* ── Network & hosting ─────────────────────────── */
.net-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 0 16px; }
.net-modes { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
.net-mode { display: flex; align-items: flex-start; gap: 10px; padding: 12px 14px; border: 1px solid var(--mono-border, #dedede); border-radius: 8px; cursor: pointer; background: var(--mono-surface, #fff); }
.net-mode:hover { border-color: var(--mono-border-strong, #111111); }
.net-mode input { margin-top: 2px; accent-color: var(--mono-solid, #111111); }
.net-mode span { display: flex; flex-direction: column; gap: 2px; }
.net-mode strong { font-size: 13.5px; color: var(--mono-text, #0f0f0f); }
.net-mode small { font-size: 11.5px; color: var(--mono-muted, #7c7c7c); line-height: 1.4; }
.net-steps { margin: 4px 0 12px; padding-left: 20px; font-size: 13px; line-height: 1.7; color: var(--mono-text-2, #4a4a4a); }
.net-steps code, .kv .v.mono { font-family: ui-monospace, "SFMono-Regular", Menlo, Consolas, monospace; }
.net-steps code { padding: 1px 5px; background: var(--mono-surface-2, #f0f0f0); border-radius: 4px; font-size: 12px; }
.net-test { margin: 0 0 16px; padding: 11px 14px; border-radius: 8px; font-size: 13px; border: 1px solid var(--mono-border, #dedede); background: var(--mono-surface-2, #f0f0f0); color: var(--mono-text, #0f0f0f); }
.net-test.ok { border-color: #2e7d32; background: rgba(46, 125, 50, 0.10); color: #1b5e20; }
.net-test.err { border-color: #b3261e; background: rgba(179, 38, 30, 0.10); color: #b3261e; }
.net-grid .opt { font-weight: 400; text-transform: none; letter-spacing: 0; color: var(--mono-muted, #7c7c7c); }
@media (max-width: 760px) { .net-grid, .net-modes { grid-template-columns: 1fr; } }
</style>

<div class="settings-container">
    <?php if ($message): ?>
    <div class="alert alert-<?php echo settings_e($message_type); ?>">
        <span class="material-icons"><?php echo $message_type == 'success' ? 'check_circle' : 'error'; ?></span>
        <span><?php echo settings_e($message); ?></span>
    </div>
    <?php endif; ?>

    <div class="settings-hero">
        <div class="hero-main">
            <div class="hero-logo">
                <?php if ($has_logo): ?>
                    <img src="<?php echo settings_e($school_logo_path); ?>" alt="School logo">
                <?php else: ?>
                    <span class="material-icons">settings</span>
                <?php endif; ?>
            </div>
            <div>
                <h1>Settings &amp; Configuration</h1>
                <p>Manage the school profile, system behaviour, SMS, payments, security and licensing from one place.</p>
            </div>
        </div>
        <div class="hero-chips">
            <span class="chip <?php echo $license_active ? 'on' : 'off'; ?>">
                <span class="dot"></span><?php echo $license_active ? 'Activated' : 'Not activated'; ?>
            </span>
            <span class="chip <?php echo $subscription_active ? 'on' : 'off'; ?>">
                <span class="dot"></span><?php echo $subscription_active ? 'Premium plan active' : 'No active plan'; ?>
            </span>
            <span class="chip on">
                <span class="dot"></span>SMS · <?php echo $sms_mode === 'own' ? 'Own provider' : 'System credits'; ?>
            </span>
            <span class="chip on">
                <span class="dot"></span><?php echo settings_e(($settings['academic_year'] ?? '—') . ' · ' . ($settings['current_term'] ?? '—')); ?>
            </span>
        </div>
    </div>

    <div class="settings-shell">
        <aside class="settings-nav" aria-label="Settings sections">
            <div class="nav-group">
                <div class="nav-group-title">General</div>
                <button type="button" data-tab="general" class="<?php echo $activeTab == 'general' ? 'active' : ''; ?>" onclick="switchTab('general')">
                    <span class="material-icons">business</span><span>General &amp; Branding</span>
                </button>
            </div>

            <div class="nav-group">
                <div class="nav-group-title">System</div>
                <button type="button" data-tab="system" class="<?php echo $activeTab == 'system' ? 'active' : ''; ?>" onclick="switchTab('system')">
                    <span class="material-icons">tune</span><span>System Configuration</span>
                </button>
                <button type="button" data-tab="network" class="<?php echo $activeTab == 'network' ? 'active' : ''; ?>" onclick="switchTab('network')">
                    <span class="material-icons">lan</span><span>Network &amp; Hosting</span>
                </button>
                <button type="button" data-tab="sms" class="<?php echo $activeTab == 'sms' ? 'active' : ''; ?>" onclick="switchTab('sms')">
                    <span class="material-icons">sms</span><span>SMS</span>
                </button>
                <button type="button" data-tab="email" class="<?php echo $activeTab == 'email' ? 'active' : ''; ?>" onclick="switchTab('email')">
                    <span class="material-icons">email</span><span>Email</span>
                </button>
                <button type="button" data-tab="payments" class="<?php echo $activeTab == 'payments' ? 'active' : ''; ?>" onclick="switchTab('payments')">
                    <span class="material-icons">payments</span><span>Payments</span>
                </button>
                <button type="button" data-tab="security" class="<?php echo $activeTab == 'security' ? 'active' : ''; ?>" onclick="switchTab('security')">
                    <span class="material-icons">admin_panel_settings</span><span>Security</span>
                </button>
                <button type="button" data-tab="roles" class="<?php echo $activeTab == 'roles' ? 'active' : ''; ?>" onclick="switchTab('roles')">
                    <span class="material-icons">manage_accounts</span><span>Role Management</span>
                </button>
            </div>

            <div class="nav-group">
                <div class="nav-group-title">System Information</div>
                <button type="button" data-tab="docs" class="<?php echo $activeTab == 'docs' ? 'active' : ''; ?>" onclick="switchTab('docs')">
                    <span class="material-icons">menu_book</span><span>Documentation &amp; Terms</span>
                </button>
                <button type="button" data-tab="license" class="<?php echo $activeTab == 'license' ? 'active' : ''; ?>" onclick="switchTab('license')">
                    <span class="material-icons">workspace_premium</span><span>Licensing</span>
                </button>
            </div>
        </aside>

        <div class="settings-content">
            <!-- ══════════════ GENERAL & BRANDING ══════════════ -->
            <section id="general-panel" class="settings-panel <?php echo $activeTab == 'general' ? 'active' : ''; ?>">
                <div class="panel-head">
                    <h2>General &amp; Branding</h2>
                    <p>School identity, contacts, academic period, logo and official signatures used across every module.</p>
                </div>

                <div class="settings-card">
                    <div class="card-head">
                        <h3><span class="material-icons">business</span>Basic Information</h3>
                    </div>

                    <form method="POST">
                        <input type="hidden" name="tab" value="school_basic">

                        <div class="form-group">
                            <label>School Name *</label>
                            <input type="text" name="school_name" class="form-control" value="<?php echo settings_e($settings['school_name'] ?? ''); ?>" required>
                        </div>

                        <div class="form-group">
                            <label>School Motto</label>
                            <input type="text" name="school_motto" class="form-control" value="<?php echo settings_e($settings['school_motto'] ?? ''); ?>" placeholder="e.g., Excellence in Education">
                        </div>

                        <div class="form-group">
                            <label>School Website</label>
                            <input type="url" name="school_website" class="form-control" value="<?php echo settings_e($settings['school_website'] ?? ''); ?>" placeholder="https://www.yourschool.ac.ke">
                        </div>

                        <div class="actions-row">
                            <button type="submit" class="btn-primary">
                                <span class="material-icons">save</span>Save Basic Information
                            </button>
                        </div>
                    </form>
                </div>

                <div class="settings-card">
                    <div class="card-head">
                        <h3><span class="material-icons">contact_mail</span>Contact Details</h3>
                    </div>

                    <form method="POST">
                        <input type="hidden" name="tab" value="school_contact">

                        <div class="settings-grid">
                            <div class="form-group">
                                <label>School Email</label>
                                <input type="email" name="school_email" class="form-control" value="<?php echo settings_e($settings['school_email'] ?? ''); ?>" placeholder="info@yourschool.ac.ke">
                            </div>

                            <div class="form-group">
                                <label>School Phone</label>
                                <input type="tel" name="school_phone" class="form-control" value="<?php echo settings_e($settings['school_phone'] ?? ''); ?>" placeholder="+254700000000">
                            </div>
                        </div>

                        <div class="form-group">
                            <label>School Mobile</label>
                            <input type="tel" name="school_mobile" class="form-control" value="<?php echo settings_e($settings['school_mobile'] ?? ''); ?>" placeholder="+254712345678">
                        </div>

                        <div class="form-group">
                            <label>School Address</label>
                            <textarea name="school_address" class="form-control" rows="3" placeholder="P.O. Box 1234, Nairobi, Kenya"><?php echo settings_e($settings['school_address'] ?? ''); ?></textarea>
                        </div>

                        <div class="actions-row">
                            <button type="submit" class="btn-primary">
                                <span class="material-icons">save</span>Save Contact Details
                            </button>
                        </div>
                    </form>
                </div>

                <div class="settings-card">
                    <div class="card-head">
                        <h3><span class="material-icons">calendar_today</span>Academic Information</h3>
                        <div class="card-note">Changing the year or term keeps academic records and terms in sync.</div>
                    </div>

                    <form method="POST">
                        <input type="hidden" name="tab" value="school_academic">

                        <div class="settings-grid">
                            <div class="form-group">
                                <label>Principal Name</label>
                                <input type="text" name="principal_name" class="form-control" value="<?php echo settings_e($settings['principal_name'] ?? ''); ?>" placeholder="e.g., Dr. John Doe">
                            </div>

                            <div class="form-group">
                                <label>Deputy Principal Name</label>
                                <input type="text" name="deputy_principal_name" class="form-control" value="<?php echo settings_e($settings['deputy_principal_name'] ?? ''); ?>" placeholder="e.g., Mrs. Jane Smith">
                            </div>
                        </div>

                        <div class="settings-grid">
                            <div class="form-group">
                                <label>Academic Year *</label>
                                <input type="text" name="academic_year" class="form-control" value="<?php echo settings_e($settings['academic_year'] ?? ''); ?>" placeholder="2026" required>
                            </div>

                            <div class="form-group">
                                <label>Current Term *</label>
                                <select name="current_term" class="form-control" required>
                                    <option value="Term 1" <?php echo ($settings['current_term'] ?? '') == 'Term 1' ? 'selected' : ''; ?>>Term 1</option>
                                    <option value="Term 2" <?php echo ($settings['current_term'] ?? '') == 'Term 2' ? 'selected' : ''; ?>>Term 2</option>
                                    <option value="Term 3" <?php echo ($settings['current_term'] ?? '') == 'Term 3' ? 'selected' : ''; ?>>Term 3</option>
                                </select>
                            </div>
                        </div>

                        <div class="actions-row">
                            <button type="submit" class="btn-primary">
                                <span class="material-icons">save</span>Save Academic Information
                            </button>
                        </div>
                    </form>
                </div>

                <div class="split-grid">
                    <div class="settings-card">
                        <div class="card-head">
                            <h3><span class="material-icons">image</span>School Logo</h3>
                        </div>

                        <?php if (!empty($settings['school_logo']) && file_exists($settings['school_logo'])): ?>
                        <div class="image-preview">
                            <p>Current logo</p>
                            <img src="<?php echo settings_e($settings['school_logo']); ?>" alt="School Logo">
                        </div>
                        <?php endif; ?>

                        <form method="POST" enctype="multipart/form-data">
                            <input type="hidden" name="tab" value="upload_logo">

                            <div class="upload-area">
                                <span class="material-icons">cloud_upload</span>
                                <p>Upload school logo</p>
                                <small>Recommended 200×200px, PNG or JPG</small>
                                <input type="file" name="school_logo" accept="image/*" class="form-control" required>
                            </div>

                            <div class="actions-row">
                                <button type="submit" class="btn-primary">
                                    <span class="material-icons">upload</span>Upload Logo
                                </button>
                            </div>
                        </form>
                    </div>

                    <div class="settings-card">
                        <div class="card-head">
                            <h3><span class="material-icons">verified</span>School Stamp</h3>
                        </div>

                        <?php if (!empty($settings['school_signature']) && file_exists($settings['school_signature'])): ?>
                        <div class="image-preview">
                            <p>Current stamp / signature</p>
                            <img src="<?php echo settings_e($settings['school_signature']); ?>" alt="School Signature">
                        </div>
                        <?php endif; ?>

                        <form method="POST" enctype="multipart/form-data">
                            <input type="hidden" name="tab" value="upload_signature">

                            <div class="upload-area">
                                <span class="material-icons">draw</span>
                                <p>Upload school stamp / signature</p>
                                <small>Used on official documents and certificates</small>
                                <input type="file" name="school_signature" accept="image/*" class="form-control" required>
                            </div>

                            <div class="actions-row">
                                <button type="submit" class="btn-primary">
                                    <span class="material-icons">upload</span>Upload Stamp
                                </button>
                            </div>
                        </form>
                    </div>

                    <div class="settings-card">
                        <div class="card-head">
                            <h3><span class="material-icons">gesture</span>Principal Signature</h3>
                        </div>

                        <?php if (!empty($settings['principal_signature']) && file_exists($settings['principal_signature'])): ?>
                        <div class="image-preview">
                            <p>Current principal signature</p>
                            <img src="<?php echo settings_e($settings['principal_signature']); ?>" alt="Principal Signature">
                        </div>
                        <?php endif; ?>

                        <form method="POST" enctype="multipart/form-data">
                            <input type="hidden" name="tab" value="upload_principal_signature">

                            <div class="upload-area">
                                <span class="material-icons">gesture</span>
                                <p>Upload principal signature</p>
                                <small>For report cards and official documents</small>
                                <input type="file" name="principal_signature" accept="image/*" class="form-control" required>
                            </div>

                            <div class="actions-row">
                                <button type="submit" class="btn-primary">
                                    <span class="material-icons">upload</span>Upload Signature
                                </button>
                            </div>
                        </form>

                        <div class="info-box">
                            <strong>Tip:</strong> Scan signatures on white paper and save as PNG with a transparent background for the cleanest print.
                        </div>
                    </div>
                </div>
            </section>

            <!-- ══════════════ SYSTEM CONFIGURATION ══════════════ -->
            <section id="system-panel" class="settings-panel <?php echo $activeTab == 'system' ? 'active' : ''; ?>">
                <div class="panel-head">
                    <h2>System Configuration</h2>
                    <p>Regional formats and currency used when displaying money, dates and times.</p>
                </div>

                <div class="settings-card">
                    <div class="card-head">
                        <h3><span class="material-icons">tune</span>Regional &amp; Display Settings</h3>
                    </div>

                    <form method="POST">
                        <input type="hidden" name="tab" value="system_config">

                        <div class="settings-grid">
                            <div class="form-group">
                                <label>Currency</label>
                                <select name="currency" class="form-control">
                                    <?php foreach ($currency_options as $code): ?>
                                    <option value="<?php echo settings_e($code); ?>" <?php echo $current_currency === $code ? 'selected' : ''; ?>><?php echo settings_e($code); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="field-hint">Used on fee statements, receipts and finance screens.</div>
                            </div>

                            <div class="form-group">
                                <label>Timezone</label>
                                <select name="timezone" class="form-control">
                                    <?php foreach ($timezone_options as $tz_value => $tz_label): ?>
                                    <option value="<?php echo settings_e($tz_value); ?>" <?php echo $current_timezone === $tz_value ? 'selected' : ''; ?>><?php echo settings_e($tz_label); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="field-hint">Used for scheduled messages, backups and timestamps.</div>
                            </div>

                            <div class="form-group">
                                <label>Date Format</label>
                                <select name="date_format" class="form-control">
                                    <?php foreach ($date_format_options as $fmt_value => $fmt_label): ?>
                                    <option value="<?php echo settings_e($fmt_value); ?>" <?php echo $current_date_format === $fmt_value ? 'selected' : ''; ?>><?php echo settings_e($fmt_label); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="form-group">
                                <label>Time Format</label>
                                <select name="time_format" class="form-control">
                                    <?php foreach ($time_format_options as $tfmt_value => $tfmt_label): ?>
                                    <option value="<?php echo settings_e($tfmt_value); ?>" <?php echo $current_time_format === $tfmt_value ? 'selected' : ''; ?>><?php echo settings_e($tfmt_label); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div class="actions-row">
                            <button type="submit" class="btn-primary">
                                <span class="material-icons">save</span>Save Configuration
                            </button>
                        </div>
                    </form>
                </div>

                <div class="settings-card">
                    <div class="card-head">
                        <h3><span class="material-icons">monitor_heart</span>System Status</h3>
                    </div>

                    <div class="kv-list">
                        <div class="kv"><span class="k">Application</span><span class="v">School Management System · Premium</span></div>
                        <div class="kv"><span class="k">Environment</span><span class="v"><?php echo settings_e(strtoupper((string)Env::get('APP_ENV', 'production'))); ?></span></div>
                        <div class="kv"><span class="k">Database</span><span class="v">PostgreSQL · <?php echo settings_e((string)Env::get('DB_NAME', 'sms1')); ?></span></div>
                        <div class="kv"><span class="k">PHP Version</span><span class="v"><?php echo settings_e(PHP_VERSION); ?></span></div>
                        <div class="kv"><span class="k">Server Time</span><span class="v"><?php echo settings_e(date('d M Y, H:i')); ?> · <?php echo settings_e(date_default_timezone_get()); ?></span></div>
                    </div>

                    <div class="info-box">
                        Regional settings are stored with the school profile. Modules that print documents use the currency and date preferences shown here.
                    </div>
                </div>
            </section>

            <!-- ══════════════ SMS ══════════════ -->
            <section id="sms-panel" class="settings-panel <?php echo $activeTab == 'sms' ? 'active' : ''; ?>">
                <div class="panel-head">
                    <h2>SMS</h2>
                    <p>Configure message delivery, sender identity, API credentials and test messages.</p>
                </div>

                <div class="settings-card">
                    <div class="card-head">
                        <h3><span class="material-icons">sms</span>Delivery &amp; Gateway</h3>
                        <div class="card-note">
                            <span class="tag"><?php echo (($sms_mode === 'own' && $own_key_ready) || ($sms_mode === 'system' && $system_key_ready)) ? 'Active' : 'Not set'; ?></span>
                        </div>
                    </div>

                    <div class="kv-list" style="margin-bottom: 20px;">
                        <div class="kv">
                            <span class="k">Delivery mode</span>
                            <span class="v"><?php echo $sms_mode === 'own' ? 'Own provider (no credit deduction)' : 'System credits (1 credit per recipient)'; ?></span>
                        </div>
                        <div class="kv">
                            <span class="k">Provider &amp; Sender ID</span>
                            <span class="v"><?php echo settings_e($sms_provider); ?> &middot; <?php echo $sms_sender !== '' ? settings_e($sms_sender) : 'Not set'; ?></span>
                        </div>
                        <div class="kv">
                            <span class="k"><?php echo $sms_mode === 'own' ? 'Provider balance' : 'School credits'; ?></span>
                            <span class="v">
                                <?php if ($sms_mode === 'own'): ?>
                                    <?php echo $sms_provider_balance !== null ? settings_e((string)$sms_provider_balance) : ($own_key_ready ? 'Unavailable' : 'Enter API key below'); ?>
                                <?php else: ?>
                                    <?php echo (int)($settings['school_sms_balance'] ?? 0); ?> credit(s)
                                <?php endif; ?>
                            </span>
                        </div>
                    </div>

                    <form method="POST">
                        <input type="hidden" name="tab" value="sms_config">

                        <div class="form-group">
                            <label>How SMS is provided</label>
                            <div class="mode-tabs">
                                <label class="mode-card">
                                    <input type="radio" name="sms_mode" value="system" <?php echo $sms_mode === 'system' ? 'checked' : ''; ?> onchange="toggleSmsModePanels()">
                                    <span><strong>System SMS</strong><small>Uses credits issued by the system administrator</small></span>
                                </label>
                                <label class="mode-card">
                                    <input type="radio" name="sms_mode" value="own" <?php echo $sms_mode === 'own' ? 'checked' : ''; ?> onchange="toggleSmsModePanels()">
                                    <span><strong>Own provider</strong><small>Uses your school's own SMS account</small></span>
                                </label>
                            </div>
                        </div>

                        <div id="smsSystemPanel" class="mode-panel">
                            <div class="settings-grid">
                                <div class="form-group">
                                    <label>Provider</label>
                                    <input type="text" name="provider" class="form-control" value="<?php echo settings_e($sms_api['provider'] ?? 'BlessedTexts'); ?>" placeholder="BlessedTexts">
                                </div>
                                <div class="form-group">
                                    <label>Sender ID</label>
                                    <input type="text" name="sender_id" class="form-control" value="<?php echo settings_e($sms_api['sender_id'] ?? ''); ?>" placeholder="e.g. BLESSEDTEXT">
                                </div>
                            </div>
                            <div class="form-group">
                                <label>API Key</label>
                                <input type="password" name="api_key" class="form-control" autocomplete="new-password" placeholder="<?php echo $system_key_ready ? 'Stored - leave blank to keep' : 'Enter the system API key'; ?>">
                            </div>
                        </div>

                        <div id="smsOwnPanel" class="mode-panel" hidden>
                            <div class="settings-grid">
                                <div class="form-group">
                                    <label>Provider Name</label>
                                    <input type="text" id="ownProvider" name="own_provider" class="form-control" value="<?php echo settings_e($sms_api['own_provider'] ?? ''); ?>" placeholder="e.g. BlessedTexts">
                                </div>
                                <div class="form-group">
                                    <label>Sender ID</label>
                                    <input type="text" id="ownSenderId" name="own_sender_id" class="form-control" value="<?php echo settings_e($sms_api['own_sender_id'] ?? ''); ?>" placeholder="e.g. KUTUS_M_SCH">
                                </div>
                            </div>
                            <div class="settings-grid">
                                <div class="form-group">
                                    <label>API Base URL</label>
                                    <input type="url" id="ownApiUrl" name="own_api_url" class="form-control" value="<?php echo settings_e($sms_api['own_api_url'] ?? ''); ?>" placeholder="https://api.blessedtexts.com/api/sms/v1">
                                </div>
                                <div class="form-group">
                                    <label>API Key</label>
                                    <input type="password" id="ownApiKey" name="own_api_key" class="form-control" autocomplete="new-password" value="<?php echo settings_e($_SESSION['own_sms_api_key'] ?? ($sms_api['own_api_key'] ?? '')); ?>" placeholder="Enter your provider API key">
                                </div>
                            </div>
                            <div class="info-box">
                                <strong>Your provider API key is saved with your SMS settings and stays here.</strong> Leave the URL blank for BlessedTexts; if you paste the full sendsms URL it is trimmed automatically.
                            </div>
                        </div>

                        <div class="test-sms-box">
                            <div class="form-section-title">Send Test SMS</div>
                            <div class="settings-grid">
                                <div class="form-group">
                                    <label>Test Phone Number</label>
                                    <input type="tel" id="testPhone" class="form-control" placeholder="e.g. 0712 345 678">
                                </div>
                                <div class="form-group">
                                    <label>Test Message</label>
                                    <input type="text" id="testMessage" class="form-control" maxlength="300" value="This is a test message from the school SMS system.">
                                </div>
                            </div>
                            <div class="actions-row" style="margin-top: 8px; align-items: center;">
                                <button type="button" class="btn-ghost" id="testSmsBtn" onclick="sendTestSMS()">
                                    <span class="material-icons">send</span>Send Test SMS
                                </button>
                                <span id="testSmsResult" class="field-hint" style="margin-top: 0;"></span>
                            </div>
                            <p class="field-hint">Sends one real SMS using the current configuration. Normal carrier charges apply.</p>
                        </div>

                        <div class="actions-row">
                            <button type="submit" class="btn-primary">
                                <span class="material-icons">save</span>Save SMS Settings
                            </button>
                        </div>
                    </form>
                </div>
            </section>

            <!-- ══════════════ EMAIL ══════════════ -->
            <section id="email-panel" class="settings-panel <?php echo $activeTab == 'email' ? 'active' : ''; ?>">
                <div class="panel-head">
                    <h2>Email</h2>
                    <p>Configure outgoing SMTP mail server credentials and verify delivery.</p>
                </div>

                <div class="settings-card">
                    <div class="card-head">
                        <h3><span class="material-icons">email</span>SMTP Configuration</h3>
                        <div class="card-note">
                            <span class="tag"><?php echo $smtp_configured ? 'Configured' : 'Not configured'; ?></span>
                        </div>
                    </div>

                    <form method="POST">
                        <input type="hidden" name="tab" value="email_config">

                        <div class="settings-grid">
                            <div class="form-group">
                                <label>SMTP Host *</label>
                                <input type="text" name="smtp_host" class="form-control" value="<?php echo settings_e($smtp_data['smtp_host'] ?? ''); ?>" placeholder="smtp.gmail.com" required>
                            </div>
                            <div class="form-group">
                                <label>Port *</label>
                                <input type="number" name="smtp_port" class="form-control" value="<?php echo settings_e($smtp_data['smtp_port'] ?? '587'); ?>" required>
                            </div>
                            <div class="form-group">
                                <label>Encryption *</label>
                                <select name="smtp_encryption" class="form-control">
                                    <option value="tls" <?php echo ($smtp_data['smtp_encryption'] ?? 'tls') === 'tls' ? 'selected' : ''; ?>>TLS (587)</option>
                                    <option value="ssl" <?php echo ($smtp_data['smtp_encryption'] ?? '') === 'ssl' ? 'selected' : ''; ?>>SSL (465)</option>
                                    <option value="none" <?php echo ($smtp_data['smtp_encryption'] ?? '') === 'none' ? 'selected' : ''; ?>>None</option>
                                </select>
                            </div>
                        </div>

                        <div class="settings-grid">
                            <div class="form-group">
                                <label>SMTP Username *</label>
                                <input type="text" name="smtp_username" class="form-control" value="<?php echo settings_e($smtp_data['smtp_username'] ?? ''); ?>" placeholder="school@example.com" required>
                            </div>
                            <div class="form-group">
                                <label>SMTP Password *</label>
                                <input type="password" name="smtp_password" class="form-control" autocomplete="new-password" value="<?php echo settings_e($smtp_data['smtp_password'] ?? ''); ?>" placeholder="Enter password or app password">
                                <div class="field-hint">Your password is saved with your settings and stays here. Gmail needs an App Password, not the normal account password.</div>
                            </div>
                        </div>

                        <div class="settings-grid">
                            <div class="form-group">
                                <label>From Email *</label>
                                <input type="email" name="from_email" class="form-control" value="<?php echo settings_e($smtp_data['from_email'] ?? ''); ?>" placeholder="school@example.com" required>
                            </div>
                            <div class="form-group">
                                <label>From Name *</label>
                                <input type="text" name="from_name" class="form-control" value="<?php echo settings_e($smtp_data['from_name'] ?? ''); ?>" placeholder="School name" required>
                            </div>
                        </div>

                        <div class="actions-row">
                            <button type="submit" class="btn-primary">
                                <span class="material-icons">save</span>Save SMTP Settings
                            </button>
                        </div>
                    </form>
                </div>

                <div class="settings-card">
                    <div class="card-head">
                        <h3><span class="material-icons">outgoing_mail</span>Send Test Email</h3>
                        <div class="card-note">Verifies the saved SMTP settings</div>
                    </div>

                    <form method="POST">
                        <input type="hidden" name="tab" value="email_test">
                        <div class="form-group" style="max-width: 400px;">
                            <label>Test Email Address *</label>
                            <input type="email" name="test_email" class="form-control" placeholder="you@example.com" required>
                        </div>
                        <div class="actions-row">
                            <button type="submit" class="btn-ghost">
                                <span class="material-icons">outgoing_mail</span>Send Test Email
                            </button>
                        </div>
                    </form>
                </div>
            </section>

            <!-- ══════════════ PAYMENTS ══════════════ -->
            <section id="payments-panel" class="settings-panel <?php echo $activeTab == 'payments' ? 'active' : ''; ?>">
                <div class="panel-head">
                    <h2>Payments</h2>
                    <p>M-PESA and bank details printed on fee statements, receipts and parent notices.</p>
                </div>

                <div class="settings-card">
                    <div class="card-head">
                        <h3><span class="material-icons">payments</span>Payment Channels</h3>
                        <div class="card-note">Saved changes appear immediately on parent-facing documents.</div>
                    </div>

                    <form method="POST">
                        <input type="hidden" name="tab" value="payment_details">

                        <div class="form-section-title">M-PESA</div>

                        <div class="settings-grid">
                            <div class="form-group">
                                <label>Paybill Number</label>
                                <input type="text" name="payment_paybill" class="form-control" value="<?php echo settings_e($settings['payment_paybill'] ?? ''); ?>" placeholder="e.g., 522522">
                            </div>

                            <div class="form-group">
                                <label>Account Number</label>
                                <input type="text" name="payment_account_number" class="form-control" value="<?php echo settings_e($settings['payment_account_number'] ?? ''); ?>" placeholder="e.g., Admission number">
                            </div>

                            <div class="form-group">
                                <label>Till Number</label>
                                <input type="text" name="payment_till_number" class="form-control" value="<?php echo settings_e($settings['payment_till_number'] ?? ''); ?>" placeholder="Optional">
                            </div>
                        </div>

                        <div class="form-group">
                            <label>M-PESA Instructions</label>
                            <textarea name="payment_instructions" class="form-control" rows="4" placeholder="Steps parents should follow when paying"><?php echo settings_e($settings['payment_instructions'] ?? ''); ?></textarea>
                        </div>

                        <div class="form-section-title">Bank Transfer</div>

                        <div class="settings-grid">
                            <div class="form-group">
                                <label>Bank Name</label>
                                <input type="text" name="bank_name" class="form-control" value="<?php echo settings_e($settings['bank_name'] ?? ''); ?>" placeholder="e.g., KCB Bank">
                            </div>

                            <div class="form-group">
                                <label>Account Name</label>
                                <input type="text" name="bank_account_name" class="form-control" value="<?php echo settings_e($settings['bank_account_name'] ?? ''); ?>" placeholder="School account name">
                            </div>

                            <div class="form-group">
                                <label>Account Number</label>
                                <input type="text" name="bank_account_number" class="form-control" value="<?php echo settings_e($settings['bank_account_number'] ?? ''); ?>" placeholder="Bank account number">
                            </div>

                            <div class="form-group">
                                <label>Branch</label>
                                <input type="text" name="bank_branch" class="form-control" value="<?php echo settings_e($settings['bank_branch'] ?? ''); ?>" placeholder="e.g., Kerugoya">
                            </div>

                            <div class="form-group">
                                <label>SWIFT Code</label>
                                <input type="text" name="bank_swift_code" class="form-control" value="<?php echo settings_e($settings['bank_swift_code'] ?? ''); ?>" placeholder="Optional">
                            </div>
                        </div>

                        <div class="form-group">
                            <label>Bank Instructions</label>
                            <textarea name="bank_instructions" class="form-control" rows="3" placeholder="Any notes for bank deposits"><?php echo settings_e($settings['bank_instructions'] ?? ''); ?></textarea>
                        </div>

                        <div class="actions-row">
                            <button type="submit" class="btn-primary">
                                <span class="material-icons">save</span>Save Payment Details
                            </button>
                        </div>
                    </form>

                    <div class="info-box">
                        <strong>How parents use this.</strong>
                        Paybill is the school's M-PESA business number. Account number is the format parents should type (for example the admission number). Till number is optional. Instructions appear under the numbers on statements and receipts. Leave a field empty to hide it.
                    </div>
                </div>

                <div class="settings-card">
                    <div class="card-head">
                        <h3><span class="material-icons">visibility</span>What Parents See</h3>
                        <div class="card-note">Preview of the details printed on fee documents.</div>
                    </div>

                    <?php
                    $has_pay_preview = !empty($settings['payment_paybill'])
                        || !empty($settings['payment_till_number'])
                        || !empty($settings['payment_account_number'])
                        || !empty($settings['bank_name'])
                        || !empty($settings['bank_account_number']);
                    ?>
                    <?php if (!$has_pay_preview): ?>
                        <p class="field-hint">No payment information configured yet. Save the form above and it will show here.</p>
                    <?php else: ?>
                        <div class="kv-list">
                            <?php if (!empty($settings['payment_paybill'])): ?>
                                <div class="kv"><span class="k">Paybill Number</span><span class="v"><?php echo settings_e($settings['payment_paybill']); ?></span></div>
                            <?php endif; ?>
                            <?php if (!empty($settings['payment_account_number'])): ?>
                                <div class="kv"><span class="k">Account Number</span><span class="v"><?php echo settings_e($settings['payment_account_number']); ?></span></div>
                            <?php endif; ?>
                            <?php if (!empty($settings['payment_till_number'])): ?>
                                <div class="kv"><span class="k">Till Number</span><span class="v"><?php echo settings_e($settings['payment_till_number']); ?></span></div>
                            <?php endif; ?>
                            <?php if (!empty($settings['payment_instructions'])): ?>
                                <div class="kv"><span class="k">M-PESA Instructions</span><span class="v"><?php echo nl2br(settings_e($settings['payment_instructions'])); ?></span></div>
                            <?php endif; ?>
                            <?php if (!empty($settings['bank_name'])): ?>
                                <div class="kv"><span class="k">Bank</span><span class="v"><?php echo settings_e($settings['bank_name']); ?></span></div>
                            <?php endif; ?>
                            <?php if (!empty($settings['bank_account_name'])): ?>
                                <div class="kv"><span class="k">Account Name</span><span class="v"><?php echo settings_e($settings['bank_account_name']); ?></span></div>
                            <?php endif; ?>
                            <?php if (!empty($settings['bank_account_number'])): ?>
                                <div class="kv"><span class="k">Bank Account</span><span class="v"><?php echo settings_e($settings['bank_account_number']); ?></span></div>
                            <?php endif; ?>
                            <?php if (!empty($settings['bank_branch'])): ?>
                                <div class="kv"><span class="k">Branch</span><span class="v"><?php echo settings_e($settings['bank_branch']); ?></span></div>
                            <?php endif; ?>
                            <?php if (!empty($settings['bank_instructions'])): ?>
                                <div class="kv"><span class="k">Bank Instructions</span><span class="v"><?php echo nl2br(settings_e($settings['bank_instructions'])); ?></span></div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </section>

            <!-- ══════════════ SECURITY ══════════════ -->
            <section id="security-panel" class="settings-panel <?php echo $activeTab == 'security' ? 'active' : ''; ?>">
                <div class="panel-head">
                    <h2>Security</h2>
                    <p>Control sensitive areas, review login protection and keep data recoverable.</p>
                </div>

                <div class="settings-card">
                    <div class="card-head">
                        <h3><span class="material-icons">lock</span>Finance Access Gate</h3>
                        <div class="card-note">When enabled, staff must enter this key before opening finance pages.</div>
                    </div>

                    <form method="POST">
                        <input type="hidden" name="tab" value="security_settings">

                        <div class="form-group">
                            <label class="switch">
                                <input type="checkbox" name="finance_access_enabled" <?php echo !empty($settings['finance_access_enabled']) ? 'checked' : ''; ?>>
                                <span class="track"></span>
                                <span>Require an access key for the Finance module</span>
                            </label>
                        </div>

                        <div class="form-group">
                            <label>Finance Access Key</label>
                            <input type="text" name="finance_access_key" class="form-control" value="<?php echo settings_e($settings['finance_access_key'] ?? ''); ?>" placeholder="Set a private key">
                            <div class="field-hint">Share only with staff who handle fees. Changing it takes effect the next time finance is opened.</div>
                        </div>

                        <div class="actions-row">
                            <button type="submit" class="btn-primary">
                                <span class="material-icons">save</span>Save Security Settings
                            </button>
                        </div>
                    </form>
                </div>

                <div class="settings-card">
                    <div class="card-head">
                        <h3><span class="material-icons">shield</span>Account &amp; Login Protection</h3>
                    </div>

                    <div class="kv-list">
                        <div class="kv">
                            <span class="k">Two-factor authentication</span>
                            <span class="v">Available per user · <a href="my_account.php" style="color: inherit;">My Account</a></span>
                        </div>
                        <div class="kv">
                            <span class="k">Login rate limiting</span>
                            <span class="v"><?php echo (int)$rate_attempts; ?> attempts / <?php echo max(1, (int)round($rate_window / 60)); ?> min</span>
                        </div>
                        <div class="kv">
                            <span class="k">Session lifetime</span>
                            <span class="v"><?php echo max(1, (int)round($session_lifetime / 60)); ?> minutes</span>
                        </div>
                        <div class="kv">
                            <span class="k">Role-based access</span>
                            <span class="v">Enforced · <a href="permissions.php" style="color: inherit;">Manage roles</a></span>
                        </div>
                    </div>

                    <div class="info-box">
                        Keep the finance key private. If it is shared too widely, change it here; the new key is required from the next finance visit.
                    </div>
                </div>

                <div class="settings-card">
                    <div class="card-head">
                        <h3><span class="material-icons">backup</span>Data Protection</h3>
                    </div>

                    <div class="kv-list">
                        <div class="kv">
                            <span class="k">Last backup</span>
                            <span class="v"><?php echo !empty($settings['last_backup_date']) ? settings_e(date('d M Y', strtotime($settings['last_backup_date']))) : 'No backup recorded'; ?></span>
                        </div>
                        <div class="kv">
                            <span class="k">Backup SMS reminders</span>
                            <span class="v"><?php echo !empty($settings['backup_sms_enabled']) ? 'Enabled' : 'Disabled'; ?></span>
                        </div>
                        <div class="kv">
                            <span class="k">Finance gate</span>
                            <span class="v"><?php echo !empty($settings['finance_access_enabled']) ? 'Enabled' : 'Disabled'; ?></span>
                        </div>
                    </div>

                    <div class="actions-row">
                        <a href="backup_settings.php" class="btn-ghost">
                            <span class="material-icons">settings_backup_restore</span>Backup Settings
                        </a>
                    </div>
                </div>
            </section>

            <!-- ══════════════ ROLE MANAGEMENT ══════════════ -->
            <section id="roles-panel" class="settings-panel <?php echo $activeTab == 'roles' ? 'active' : ''; ?>">
                <div class="panel-head">
                    <h2>Role Management</h2>
                    <p>Who can sign in and what each role is allowed to see or change.</p>
                </div>

                <div class="settings-card">
                    <div class="card-head">
                        <h3><span class="material-icons">manage_accounts</span>Access Overview</h3>
                    </div>

                    <div class="stat-grid">
                        <div class="stat">
                            <div class="k">Roles</div>
                            <div class="v"><?php echo (int)$role_stats['roles']; ?></div>
                            <div class="h">Permission groups</div>
                        </div>
                        <div class="stat">
                            <div class="k">Users</div>
                            <div class="v"><?php echo (int)$role_stats['users']; ?></div>
                            <div class="h">All accounts</div>
                        </div>
                        <div class="stat">
                            <div class="k">Permissions</div>
                            <div class="v"><?php echo (int)$role_stats['permissions']; ?></div>
                            <div class="h">Assignable rights</div>
                        </div>
                    </div>

                    <div class="actions-row">
                        <a href="permissions.php" class="btn-primary">
                            <span class="material-icons">admin_panel_settings</span>Manage Roles &amp; Permissions
                        </a>
                        <a href="users.php" class="btn-ghost">
                            <span class="material-icons">group</span>Manage Users
                        </a>
                        <a href="manage_credentials.php" class="btn-ghost">
                            <span class="material-icons">key</span>Credentials
                        </a>
                    </div>
                </div>

                <div class="settings-card">
                    <div class="card-head">
                        <h3><span class="material-icons">groups</span>Roles</h3>
                    </div>

                    <?php if (!empty($role_stats['rows'])): ?>
                    <div class="role-list">
                        <?php foreach ($role_stats['rows'] as $role): ?>
                        <div class="role-row">
                            <div>
                                <div class="role-name"><?php echo settings_e($role['role_name'] ?? 'Role'); ?></div>
                                <?php if (!empty($role['description'])): ?>
                                <div class="role-desc"><?php echo settings_e($role['description']); ?></div>
                                <?php endif; ?>
                            </div>
                            <div class="role-meta">
                                <?php if (!empty($role['is_system_role'])): ?>
                                <span class="tag">System</span>
                                <?php endif; ?>
                                <span class="count-pill"><?php echo (int)($role['users_count'] ?? 0); ?> user<?php echo ((int)($role['users_count'] ?? 0)) === 1 ? '' : 's'; ?></span>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php else: ?>
                    <div class="info-box">Roles could not be loaded right now. Open the role manager to review access.</div>
                    <?php endif; ?>
                </div>
            </section>

            <!-- ══════════════ DOCUMENTATION & TERMS ══════════════ -->
            <section id="docs-panel" class="settings-panel <?php echo $activeTab == 'docs' ? 'active' : ''; ?>">
                <div class="panel-head">
                    <h2>Documentation &amp; Terms</h2>
                    <p>Guides for the team and the terms that govern use of this system.</p>
                </div>

                <div class="settings-card">
                    <div class="card-head">
                        <h3><span class="material-icons">menu_book</span>Documentation</h3>
                    </div>

                    <div class="doc-grid">
                        <a class="doc-link" href="documentation.php">
                            <span class="material-icons">description</span>
                            <div>
                                <h4>System Documentation</h4>
                                <p>Setup, modules, permissions and day-to-day operations.</p>
                            </div>
                        </a>
                        <a class="doc-link" href="school_resources.php">
                            <span class="material-icons">library_books</span>
                            <div>
                                <h4>School Resources</h4>
                                <p>Upload and share files staff can download from the portal.</p>
                            </div>
                        </a>
                        <a class="doc-link" href="backup_settings.php">
                            <span class="material-icons">settings_backup_restore</span>
                            <div>
                                <h4>Backup &amp; Recovery</h4>
                                <p>Schedule backups and keep a safe copy of school data.</p>
                            </div>
                        </a>
                        <a class="doc-link" href="my_account.php">
                            <span class="material-icons">account_circle</span>
                            <div>
                                <h4>Account &amp; Security</h4>
                                <p>Password, two-factor authentication and personal settings.</p>
                            </div>
                        </a>
                    </div>
                </div>

                <div class="settings-card">
                    <div class="card-head">
                        <h3><span class="material-icons">gavel</span>Terms &amp; Conditions</h3>
                        <div class="card-note">Applies to <strong><?php echo settings_e($settings['school_name'] ?? 'this school'); ?></strong>.</div>
                    </div>

                    <div class="terms">
                        <h4>1. Purpose</h4>
                        <p>This system is provided to manage student records, fees, examinations, staff access and school communication. It is intended for authorised school staff only.</p>

                        <h4>2. Data Ownership</h4>
                        <p>All student, parent, staff and financial records entered here belong to the school. Access is granted only to users with an assigned role.</p>

                        <h4>3. SMS &amp; Communication</h4>
                        <ul>
                            <li>Messages are sent to real guardians and parents.</li>
                            <li>The sender is responsible for the content and audience of every message.</li>
                            <li>In system mode, each recipient uses one SMS credit; in own-provider mode, the provider's charges apply.</li>
                        </ul>

                        <h4>4. Acceptable Use</h4>
                        <ul>
                            <li>Do not share logins or the finance access key with unauthorised people.</li>
                            <li>Do not attempt to access modules your role does not permit.</li>
                            <li>Keep printed documents containing learner data secure.</li>
                        </ul>

                        <h4>5. Privacy</h4>
                        <p>Personal data is used only for school operations and shared only with authorised staff. Reports and exports should be kept private.</p>

                        <h4>6. Support</h4>
                        <p>
                            <?php echo settings_e($settings['school_name'] ?? 'The school'); ?> ·
                            <?php echo settings_e($settings['school_email'] ?? ''); ?>
                            <?php if (!empty($settings['school_phone'])): ?> · <?php echo settings_e($settings['school_phone']); ?><?php endif; ?>
                        </p>
                    </div>
                </div>
            </section>

            <!-- ══════════════ LICENSING ══════════════ -->
            <section id="license-panel" class="settings-panel <?php echo $activeTab == 'license' ? 'active' : ''; ?>">
                <div class="panel-head">
                    <h2>Licensing</h2>
                    <p>Activation status, plan and renewal for this installation.</p>
                </div>

                <div class="settings-card">
                    <div class="license-banner">
                        <div>
                            <div class="license-title">
                                <span class="material-icons">workspace_premium</span>
                                <?php echo settings_e($plan_label); ?> Edition
                            </div>
                            <div class="license-sub">
                                <?php if ($license_active): ?>
                                    Active<?php echo $license_days !== null ? ' · ' . max(0, $license_days) . ' days remaining' : ''; ?>
                                <?php else: ?>
                                    Activation required to unlock the full system
                                <?php endif; ?>
                            </div>
                            <?php if ($license_days !== null): ?>
                            <div class="meter" style="max-width: 320px;">
                                <span style="width: <?php echo max(4, min(100, (int)round(max(0, $license_days) / 365 * 100))); ?>%;"></span>
                            </div>
                            <?php endif; ?>
                        </div>
                        <span class="chip <?php echo $license_active ? 'on' : 'off'; ?>">
                            <span class="dot"></span><?php echo $license_active ? 'Licensed' : 'Unlicensed'; ?>
                        </span>
                    </div>

                    <div class="kv-list">
                        <div class="kv"><span class="k">License key</span><span class="v mono"><?php echo settings_e($activation_key_masked); ?></span></div>
                        <div class="kv"><span class="k">Activation status</span><span class="v"><?php echo $license_active ? 'Activated' : 'Not activated'; ?></span></div>
                        <div class="kv"><span class="k">Activated on</span><span class="v"><?php echo !empty($settings['activated_at']) ? settings_e(date('d M Y', strtotime($settings['activated_at']))) : '—'; ?></span></div>
                        <div class="kv"><span class="k">Plan</span><span class="v"><?php echo settings_e($plan_label); ?></span></div>
                        <div class="kv"><span class="k">Expires</span><span class="v"><?php echo settings_e($license_expiry_label); ?></span></div>
                        <div class="kv"><span class="k">Subscription</span><span class="v"><?php echo $subscription_active ? 'Active' : 'Inactive'; ?></span></div>
                    </div>

                    <div class="actions-row">
                        <a href="activate_school.php" class="btn-primary">
                            <span class="material-icons">verified_user</span>Activate / Renew License
                        </a>
                        <a href="subscription_payment.php" class="btn-ghost">
                            <span class="material-icons">payments</span>Subscription Payment
                        </a>
                    </div>

                    <div class="info-box">
                        <strong>Keep the license key safe.</strong> It is shown masked here and is not displayed anywhere else in the system. Renew before the expiry date to avoid interruption of parent and staff portals.
                    </div>
                </div>
            </section>

            <!-- ══════════════ NETWORK & HOSTING ══════════════ -->
            <section id="network-panel" class="settings-panel <?php echo $activeTab == 'network' ? 'active' : ''; ?>">
                <div class="panel-head">
                    <h2>Network &amp; Hosting</h2>
                    <p>Run the whole system on one computer (the server) and let every other computer share its database over the local network — or point this installation at a remote / online database.</p>
                </div>

                <div class="settings-card">
                    <div class="card-head">
                        <h3><span class="material-icons">dns</span>This server</h3>
                    </div>
                    <div class="kv-list">
                        <div class="kv"><span class="k">Computer name</span><span class="v mono"><?php echo settings_e(gethostname() ?: '—'); ?></span></div>
                        <div class="kv"><span class="k">LAN address(es)</span><span class="v mono"><?php echo $net_local_ips ? settings_e(implode(', ', $net_local_ips)) : 'Not detected'; ?></span></div>
                        <div class="kv"><span class="k">Database engine</span><span class="v">PostgreSQL</span></div>
                        <div class="kv"><span class="k">Current database host</span><span class="v mono"><?php echo settings_e($net_host . ':' . $net_port); ?></span></div>
                        <div class="kv"><span class="k">Database name</span><span class="v mono"><?php echo settings_e($net_name); ?></span></div>
                        <div class="kv"><span class="k">Hosting mode</span><span class="v"><?php echo $net_mode === 'online' ? 'Online (remote database)' : 'Local (LAN)'; ?></span></div>
                    </div>
                </div>

                <?php if ($net_mode === 'local' && $net_local_ips): ?>
                <div class="settings-card">
                    <div class="card-head">
                        <h3><span class="material-icons">devices</span>Connect the other computers</h3>
                    </div>
                    <p style="margin-top:0;color:var(--mono-muted,#7c7c7c);font-size:13px;">On every other computer, point the app at this server's database, then open the app from this server's address. The data all stays on the server.</p>
                    <ol class="net-steps">
                        <li>On the server, let PostgreSQL accept network connections: in <code>postgresql.conf</code> set <code>listen_addresses = '*'</code>, and add the client subnet in <code>pg_hba.conf</code>.</li>
                        <li>On each client computer, edit its <code>.env</code> and set <code>DB_HOST=<?php echo settings_e($net_local_ips[0]); ?></code>, keeping the same <code>DB_PORT</code>, <code>DB_NAME</code>, <code>DB_USER</code> and <code>DB_PASS</code>.</li>
                        <li>Allow port <code><?php echo settings_e($net_port); ?></code> (PostgreSQL) through the server's firewall.</li>
                        <li>Open the shared address below in a browser on the client computers.</li>
                    </ol>
                    <?php if ($net_share_url !== ''): ?>
                    <div class="info-box">
                        <strong>Shared address:</strong> <span class="mono"><?php echo settings_e($net_share_url); ?></span>
                    </div>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

                <div class="settings-card">
                    <div class="card-head">
                        <h3><span class="material-icons">lan</span>Hosting configuration</h3>
                    </div>
                    <form method="POST">
                        <input type="hidden" name="tab" value="network">

                        <div class="form-group">
                            <label>Hosting mode</label>
                            <div class="net-modes">
                                <label class="net-mode">
                                    <input type="radio" name="hosting_mode" value="local" <?php echo $net_mode === 'local' ? 'checked' : ''; ?> onchange="toggleHostingMode()">
                                    <span><strong>Local (LAN)</strong><small>One server computer runs the database for the others.</small></span>
                                </label>
                                <label class="net-mode">
                                    <input type="radio" name="hosting_mode" value="online" <?php echo $net_mode === 'online' ? 'checked' : ''; ?> onchange="toggleHostingMode()">
                                    <span><strong>Online</strong><small>Database lives on a cloud / remote server.</small></span>
                                </label>
                            </div>
                        </div>

                        <div class="net-grid">
                            <div class="form-group">
                                <label>Database host *</label>
                                <input type="text" name="db_host" id="netDbHost" class="form-control" value="<?php echo settings_e($net_host); ?>" placeholder="127.0.0.1 or SERVER-IP" required>
                            </div>
                            <div class="form-group">
                                <label>Port *</label>
                                <input type="text" name="db_port" id="netDbPort" class="form-control" value="<?php echo settings_e($net_port); ?>" placeholder="5432" required>
                            </div>
                        </div>

                        <div class="net-grid">
                            <div class="form-group">
                                <label>Database name *</label>
                                <input type="text" name="db_name" id="netDbName" class="form-control" value="<?php echo settings_e($net_name); ?>" required>
                            </div>
                            <div class="form-group">
                                <label>Database user *</label>
                                <input type="text" name="db_user" id="netDbUser" class="form-control" value="<?php echo settings_e($net_user); ?>" required>
                            </div>
                        </div>

                        <div class="net-grid">
                            <div class="form-group">
                                <label>Database password</label>
                                <input type="password" name="db_pass" id="netDbPass" class="form-control" value="" placeholder="Leave blank to keep the current password" autocomplete="new-password">
                            </div>
                            <div class="form-group">
                                <label>Public site URL <span class="opt">(online hosting)</span></label>
                                <input type="text" name="site_url" id="netSiteUrl" class="form-control" value="<?php echo settings_e($net_site_url); ?>" placeholder="https://school.example.com">
                            </div>
                        </div>

                        <div class="net-test" id="netTestResult" hidden></div>

                        <div class="actions-row">
                            <button type="submit" class="btn-primary">
                                <span class="material-icons">save</span>Save hosting settings
                            </button>
                            <button type="button" class="btn-ghost" id="netTestBtn" onclick="testDbConnection()">
                                <span class="material-icons">cable</span>Test connection
                            </button>
                        </div>

                        <div class="info-box">
                            Connection details are stored in the <code>.env</code> file. Changing the database name points the app at a different database: if that one has not been set up yet, the installer opens automatically on the next page load.
                        </div>
                    </form>
                </div>
            </section>
        </div>
    </div>
</div>

<script>
window.SETTINGS_FLASH = <?php echo $message ? 'true' : 'false'; ?>;

// Floating toast notifications
function showToast(message, type) {
    let container = document.getElementById('toastContainer');
    if (!container) {
        container = document.createElement('div');
        container.id = 'toastContainer';
        container.className = 'toast-container';
        document.body.appendChild(container);
    }

    const toast = document.createElement('div');
    toast.className = 'toast' + (type === 'error' ? ' is-error' : '');

    const icon = document.createElement('span');
    icon.className = 'material-icons';
    icon.textContent = type === 'error' ? 'error' : 'check_circle';

    const text = document.createElement('div');
    text.className = 'toast-text';
    text.textContent = message;

    const close = document.createElement('button');
    close.type = 'button';
    close.className = 'toast-close';
    close.setAttribute('aria-label', 'Close');
    close.innerHTML = '<span class="material-icons">close</span>';
    close.addEventListener('click', function () { removeToast(toast); });

    toast.appendChild(icon);
    toast.appendChild(text);
    toast.appendChild(close);
    container.appendChild(toast);

    requestAnimationFrame(function () { toast.classList.add('show'); });
    setTimeout(function () { removeToast(toast); }, 6000);
}

function removeToast(toast) {
    toast.classList.remove('show');
    setTimeout(function () { if (toast.parentNode) toast.parentNode.removeChild(toast); }, 260);
}

function switchTab(name, silent) {
    document.querySelectorAll('.settings-nav [data-tab]').forEach(function (btn) {
        btn.classList.toggle('active', btn.getAttribute('data-tab') === name);
    });

    document.querySelectorAll('.settings-panel').forEach(function (panel) {
        panel.classList.toggle('active', panel.id === name + '-panel');
    });

    if (!silent) {
        try {
            history.replaceState(null, '', '#' + name);
        } catch (e) {
            /* Ignore environments that block history updates. */
        }
    }
}

function toggleSmsModePanels() {
    var checked = document.querySelector('#sms-panel input[name="sms_mode"]:checked');
    if (!checked) return;
    var mode = checked.value;
    document.getElementById('smsSystemPanel').hidden = mode !== 'system';
    document.getElementById('smsOwnPanel').hidden = mode !== 'own';
}

function sendTestSMS() {
    var phone = document.getElementById('testPhone').value.trim();
    var text  = document.getElementById('testMessage').value.trim();
    var out   = document.getElementById('testSmsResult');
    var btn   = document.getElementById('testSmsBtn');

    if (!phone) {
        out.textContent = 'Enter a phone number for the test.';
        return;
    }

    btn.disabled = true;
    out.textContent = 'Sending test message...';

    var body = new URLSearchParams();
    body.append('action', 'send_test_sms');
    body.append('test_phone', phone);
    body.append('test_message', text);

    var modeEl = document.querySelector('#sms-panel input[name="sms_mode"]:checked');
    if (modeEl && modeEl.value === 'own') {
        body.append('test_api_key', document.getElementById('ownApiKey').value.trim());
        body.append('test_sender_id', document.getElementById('ownSenderId').value.trim());
        body.append('test_api_url', document.getElementById('ownApiUrl').value.trim());
    }

    fetch('settings.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: body.toString()
    })
        .then(function (r) { return r.json(); })
        .then(function (d) {
            out.textContent = d.success ? d.message : (d.error || 'The test message could not be sent.');
        })
        .catch(function () {
            out.textContent = 'Could not reach the server. Try again.';
        })
        .finally(function () {
            btn.disabled = false;
        });
}

function netHostingMode() {
    var checked = document.querySelector('#network-panel input[name="hosting_mode"]:checked');
    return checked ? checked.value : 'local';
}

function toggleHostingMode() {
    var mode = netHostingMode();
    var urlField = document.getElementById('netSiteUrl');
    var hostField = document.getElementById('netDbHost');
    if (urlField) {
        urlField.placeholder = mode === 'online' ? 'https://school.example.com' : 'Leave blank for local hosting';
    }
    if (hostField) {
        hostField.placeholder = mode === 'online'
            ? 'db.school.example.com'
            : '127.0.0.1 or the server computer\'s IP';
    }
}

function testDbConnection() {
    var out = document.getElementById('netTestResult');
    var btn = document.getElementById('netTestBtn');
    if (!out || !btn) return;

    var body = new URLSearchParams();
    body.append('action', 'test_db_connection');
    body.append('db_host', document.getElementById('netDbHost').value.trim());
    body.append('db_port', document.getElementById('netDbPort').value.trim());
    body.append('db_name', document.getElementById('netDbName').value.trim());
    body.append('db_user', document.getElementById('netDbUser').value.trim());
    body.append('db_pass', document.getElementById('netDbPass').value);

    out.hidden = false;
    out.classList.remove('ok', 'err');
    out.textContent = 'Testing connection...';
    btn.disabled = true;

    fetch('settings.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: body.toString()
    })
        .then(function (r) { return r.json(); })
        .then(function (d) {
            out.classList.remove('ok', 'err');
            if (d.success) {
                out.classList.add('ok');
                out.textContent = d.message || 'Connection successful.';
            } else {
                out.classList.add('err');
                out.textContent = d.error || 'Connection failed.';
            }
        })
        .catch(function () {
            out.classList.remove('ok');
            out.classList.add('err');
            out.textContent = 'Could not reach the server. Try again.';
        })
        .finally(function () {
            btn.disabled = false;
        });
}

document.addEventListener('DOMContentLoaded', function () {
    toggleSmsModePanels();
    toggleHostingMode();

    if (window.SETTINGS_FLASH) {
        return;
    }

    var hash = window.location.hash.replace('#', '');
    if (hash && document.getElementById(hash + '-panel')) {
        switchTab(hash, true);
    }
});

<?php if ($toast_message !== ''): ?>
showToast(<?php echo json_encode($toast_message); ?>, <?php echo json_encode($toast_type); ?>);
<?php endif; ?>
</script>

<?php include 'includes/footer.php'; ?>
