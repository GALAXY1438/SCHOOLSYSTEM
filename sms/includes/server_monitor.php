<?php
/**
 * Server Status & Connections monitor.
 *
 * Tracks every signed-in device that talks to this installation (who, from
 * which IP, on which browser/OS, and when it was last seen) so the dashboard
 * can show a live "connected devices" board. From there the super admin can
 * disconnect a device — which revokes its session and deletes its PHP session
 * file so the device is signed out on its next request — or reconnect it so it
 * may sign in again.
 *
 * Everything here is defensive: a failure to log or look up a connection must
 * never break the page the user is actually loading.
 */

if (!function_exists('server_monitor_ensure_table')) {

    /**
     * Add a column to a table only when it is missing (driver-aware, non-fatal).
     */
    function server_monitor_ensure_column(PDO $db, string $table, string $column, string $ddl): void
    {
        try {
            if (defined('DB_DRIVER') && DB_DRIVER === 'mysql') {
                $stmt = $db->prepare("SELECT COUNT(*) FROM information_schema.columns
                    WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?");
            } else {
                $stmt = $db->prepare("SELECT COUNT(*) FROM information_schema.columns
                    WHERE table_name = ? AND column_name = ?");
            }
            $stmt->execute([$table, $column]);
            if ((int)$stmt->fetchColumn() === 0) {
                $db->exec("ALTER TABLE {$table} ADD COLUMN {$ddl}");
            }
        } catch (Throwable $e) {
            // Non-fatal — an install without the column still runs, just without the feature.
        }
    }

    /**
     * Create the server_connections table once per request (driver-aware DDL) and
     * upgrade older installs that predate the device/school columns.
     */
    function server_monitor_ensure_table(PDO $db): void
    {
        static $done = false;
        if ($done) {
            return;
        }

        $columns = "
            conn_token VARCHAR(64) NOT NULL UNIQUE,
            device_id VARCHAR(64) DEFAULT NULL,
            school_key VARCHAR(32) DEFAULT NULL,
            session_id VARCHAR(128) DEFAULT NULL,
            user_id INT DEFAULT NULL,
            username VARCHAR(120) DEFAULT NULL,
            full_name VARCHAR(160) DEFAULT NULL,
            role VARCHAR(40) DEFAULT NULL,
            ip_address VARCHAR(60) DEFAULT NULL,
            user_agent VARCHAR(255) DEFAULT NULL,
            device VARCHAR(120) DEFAULT NULL,
            connected_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            last_seen TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            revoked SMALLINT NOT NULL DEFAULT 0,
            revoked_at TIMESTAMP DEFAULT NULL";

        if (defined('DB_DRIVER') && DB_DRIVER === 'mysql') {
            $db->exec("CREATE TABLE IF NOT EXISTS server_connections (
                id INT AUTO_INCREMENT PRIMARY KEY,$columns
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        } else {
            $db->exec("CREATE TABLE IF NOT EXISTS server_connections (
                id SERIAL PRIMARY KEY,$columns
            )");
        }

        // Upgrade installs created before device-level tracking existed.
        server_monitor_ensure_column($db, 'server_connections', 'device_id', 'device_id VARCHAR(64) DEFAULT NULL');
        server_monitor_ensure_column($db, 'server_connections', 'school_key', 'school_key VARCHAR(32) DEFAULT NULL');

        // One row per physical device/browser. NULLs (legacy rows) may still repeat.
        try {
            $db->exec("CREATE UNIQUE INDEX IF NOT EXISTS server_connections_device_idx
                ON server_connections (device_id)");
        } catch (Throwable $e) {
            // MySQL does not support IF NOT EXISTS for indexes — safe to ignore.
        }

        $done = true;
    }

    /**
     * Stable, per-login token stored in the session. Unlike the PHP session id
     * (which is regenerated periodically) this value stays the same for the
     * whole signed-in session, so a connection row survives id regeneration.
     */
    function server_monitor_token(): string
    {
        $current = (string)($_SESSION['conn_token'] ?? '');
        if (!preg_match('/^[a-f0-9]{32}$/', $current)) {
            $current = bin2hex(random_bytes(16));
            $_SESSION['conn_token'] = $current;
        }
        return $current;
    }

    /**
     * Stable per-device identifier. A long-lived cookie marks the physical
     * machine/browser, so the same device signing in again updates its existing
     * row instead of creating a duplicate. When cookies cannot be set, a
     * fingerprint of the client falls back so the value is never empty.
     */
    function server_monitor_device_id(): string
    {
        $cookie = (string)($_COOKIE['sms_device_id'] ?? '');
        if (preg_match('/^[a-f0-9]{32}$/', $cookie)) {
            return $cookie;
        }

        $fresh = bin2hex(random_bytes(16));
        if (!headers_sent()) {
            setcookie('sms_device_id', $fresh, [
                'expires'  => time() + 31536000,
                'path'     => '/',
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            $_COOKIE['sms_device_id'] = $fresh;
            return $fresh;
        }

        // Headers already sent — derive a stable fingerprint instead of a NULL.
        $fp = ($_SERVER['HTTP_USER_AGENT'] ?? '') . '|' . server_monitor_client_ip();
        return 'f' . substr(hash('sha256', $fp), 0, 31);
    }

    /**
     * Stable identifier for THIS school/installation. Used to keep the monitor
     * scoped to a single school when several share one database — each school
     * only ever sees its own devices. Empty when it cannot be determined, in
     * which case no school filtering is applied (single-tenant default).
     */
    function server_monitor_school_key(PDO $db): string
    {
        static $cached = null;
        if ($cached !== null) {
            return $cached;
        }
        $cached = '';
        try {
            $name = strtolower(trim((string)$db->query("SELECT school_name FROM school_settings WHERE id = 1")->fetchColumn()));
            if ($name !== '') {
                $cached = substr(hash('sha256', 'sms-school|' . $name), 0, 24);
            }
        } catch (Throwable $e) {
            $cached = '';
        }
        return $cached;
    }

    /** The school's display name for the monitor header. */
    function server_monitor_school_name(PDO $db): string
    {
        try {
            return trim((string)$db->query("SELECT school_name FROM school_settings WHERE id = 1")->fetchColumn());
        } catch (Throwable $e) {
            return '';
        }
    }

    /** The real address the request came from (LAN-aware — no proxy filtering). */
    function server_monitor_client_ip(): string
    {
        return (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    }

    /** Turn a user-agent string into a short "Browser · OS" label. */
    function server_monitor_device_label(?string $ua): string
    {
        $ua = (string)$ua;
        if ($ua === '') {
            return 'Unknown device';
        }

        $os = 'Unknown OS';
        if (stripos($ua, 'Windows') !== false) {
            $os = 'Windows';
        } elseif (stripos($ua, 'Android') !== false) {
            $os = 'Android';
        } elseif (stripos($ua, 'iPhone') !== false || stripos($ua, 'iPad') !== false) {
            $os = 'iOS';
        } elseif (stripos($ua, 'Mac OS') !== false || stripos($ua, 'Macintosh') !== false) {
            $os = 'macOS';
        } elseif (stripos($ua, 'Linux') !== false) {
            $os = 'Linux';
        }

        $browser = 'Browser';
        if (stripos($ua, 'Edg') !== false) {
            $browser = 'Edge';
        } elseif (stripos($ua, 'OPR') !== false || stripos($ua, 'Opera') !== false) {
            $browser = 'Opera';
        } elseif (stripos($ua, 'Chrome') !== false) {
            $browser = 'Chrome';
        } elseif (stripos($ua, 'Firefox') !== false) {
            $browser = 'Firefox';
        } elseif (stripos($ua, 'Safari') !== false) {
            $browser = 'Safari';
        } elseif (stripos($ua, 'curl') !== false || stripos($ua, 'wget') !== false) {
            $browser = 'Command line';
        }

        return $browser . ' · ' . $os;
    }

    /** How long (seconds) after the last request a device is still "online". */
    function server_monitor_online_window(): int
    {
        return 120;
    }

    /** Human "x ago" for a number of elapsed seconds. */
    function server_monitor_human_ago(int $seconds): string
    {
        if ($seconds < 0) {
            $seconds = 0;
        }
        if ($seconds < 5) {
            return 'just now';
        }
        if ($seconds < 60) {
            return $seconds . 's ago';
        }
        if ($seconds < 3600) {
            return floor($seconds / 60) . 'm ago';
        }
        if ($seconds < 86400) {
            return floor($seconds / 3600) . 'h ago';
        }
        return floor($seconds / 86400) . 'd ago';
    }

    /**
     * Record / refresh the current request's connection row.
     */
    function server_monitor_track(PDO $db): void
    {
        try {
            server_monitor_ensure_table($db);

            $token     = server_monitor_token();
            $deviceId  = server_monitor_device_id();
            $schoolKey = server_monitor_school_key($db);
            $sid       = session_id() ?: null;
            $ua        = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
            $ip        = server_monitor_client_ip();
            $device    = server_monitor_device_label($ua);
            $userId    = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
            $username  = isset($_SESSION['username']) ? (string)$_SESSION['username'] : null;
            $fullName  = isset($_SESSION['full_name']) ? (string)$_SESSION['full_name'] : null;
            $role      = isset($_SESSION['role']) ? (string)$_SESSION['role'] : null;
            $uaShort   = mb_substr($ua, 0, 255);

            // Keyed by device: signing in again refreshes the same row instead of
            // creating a duplicate, so each machine appears exactly once.
            $find = $db->prepare("SELECT id FROM server_connections WHERE device_id = ?");
            $find->execute([$deviceId]);
            $id = $find->fetchColumn();

            if ($id) {
                // `revoked` is deliberately NOT reset here: a device an admin
                // disconnected stays blocked until they explicitly reconnect it.
                $up = $db->prepare("UPDATE server_connections SET
                    conn_token = ?, session_id = ?, user_id = ?, username = ?, full_name = ?, role = ?,
                    ip_address = ?, user_agent = ?, device = ?, school_key = ?, last_seen = CURRENT_TIMESTAMP
                    WHERE id = ?");
                $up->execute([$token, $sid, $userId, $username, $fullName, $role, $ip, $uaShort, $device, $schoolKey, $id]);
            } else {
                $ins = $db->prepare("INSERT INTO server_connections
                    (conn_token, device_id, school_key, session_id, user_id, username, full_name, role,
                     ip_address, user_agent, device, connected_at, last_seen)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)");
                $ins->execute([$token, $deviceId, $schoolKey, $sid, $userId, $username, $fullName, $role, $ip, $uaShort, $device]);
            }
        } catch (Throwable $e) {
            // Monitoring must never break the request.
        }
    }

    /**
     * Force the current session to end (used when its connection was revoked).
     */
    function server_monitor_destroy_session(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
        if (!headers_sent()) {
            header('Location: index.php?revoked=1');
        }
        exit;
    }

    /**
     * If this session's connection has been revoked, sign the device out.
     */
    function server_monitor_enforce(PDO $db): void
    {
        if (empty($_SESSION['user_id'])) {
            return;
        }

        try {
            server_monitor_ensure_table($db);
            $stmt = $db->prepare("SELECT revoked FROM server_connections WHERE device_id = ?");
            $stmt->execute([server_monitor_device_id()]);
            $revoked = $stmt->fetchColumn();
            if ($revoked !== false && (int)$revoked === 1) {
                server_monitor_destroy_session();
            }
        } catch (Throwable $e) {
            // On error, fail open — never lock a user out because of a lookup issue.
        }
    }

    /**
     * Called once per request from requireLogin(): enforce revocation, then
     * refresh the current connection's "last seen".
     */
    function server_monitor_boot(): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;

        if (PHP_SAPI === 'cli' || empty($_SESSION['user_id']) || !class_exists('Database')) {
            return;
        }

        try {
            $db = (new Database())->connect();
            server_monitor_enforce($db);
            server_monitor_track($db);
        } catch (Throwable $e) {
            // Ignore — see file header.
        }
    }

    /**
     * Best-effort delete of a PHP session file so a revoked device is signed
     * out immediately rather than only on its next request.
     */
    function server_monitor_delete_session_file(?string $sid): void
    {
        $sid = trim((string)$sid);
        if ($sid === '' || !preg_match('/^[A-Za-z0-9,\-]+$/', $sid)) {
            return;
        }

        $path = (string)session_save_path();
        if (strpos($path, ';') !== false) {
            $parts = explode(';', $path);
            $path = (string)end($parts);
        }
        if ($path === '') {
            $path = sys_get_temp_dir();
        }

        $file = rtrim($path, '/\\') . DIRECTORY_SEPARATOR . 'sess_' . $sid;
        if (is_file($file)) {
            @unlink($file);
        }
    }

    /**
     * Disconnect (revoke) or reconnect (clear revocation for) one connection.
     * The operator's own current connection can never be disconnected.
     */
    function server_monitor_set_revoked(PDO $db, int $id, bool $revoked): bool
    {
        server_monitor_ensure_table($db);

        $stmt = $db->prepare("SELECT conn_token, device_id, session_id FROM server_connections WHERE id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return false;
        }

        // Never let an operator disconnect the very device they are using.
        $selfDevice = (string)($_COOKIE['sms_device_id'] ?? '');
        if ($revoked && $selfDevice !== '' && !empty($row['device_id'])
            && hash_equals((string)$row['device_id'], $selfDevice)) {
            return false;
        }

        $up = $db->prepare("UPDATE server_connections SET revoked = ?, revoked_at = "
            . ($revoked ? 'CURRENT_TIMESTAMP' : 'NULL') . " WHERE id = ?");
        $up->execute([$revoked ? 1 : 0, $id]);

        if ($revoked) {
            server_monitor_delete_session_file($row['session_id']);
        }

        return true;
    }

    /**
     * All tracked connections, newest activity first. Old rows are pruned here
     * (rather than on every request) so the table stays small.
     */
    function server_monitor_list(PDO $db, int $limit = 100): array
    {
        server_monitor_ensure_table($db);

        try {
            $cutoff = date('Y-m-d H:i:s', time() - (30 * 86400));
            $stmt = $db->prepare("DELETE FROM server_connections WHERE last_seen < ?");
            $stmt->execute([$cutoff]);
        } catch (Throwable $e) {
            // Non-fatal.
        }

        // Remove legacy rows written before device-level tracking existed — each
        // was a separate sign-in, which is the duplication this monitor removes.
        // Any device still online re-registers itself (keyed by device) on its
        // next request.
        try {
            $db->exec("DELETE FROM server_connections WHERE device_id IS NULL OR device_id = ''");
        } catch (Throwable $e) {
            // Non-fatal.
        }

        $limit     = max(1, min(500, $limit));
        $schoolKey = server_monitor_school_key($db);

        // No school identity available → single-tenant install, show everything.
        if ($schoolKey === '') {
            return $db->query("SELECT * FROM server_connections ORDER BY last_seen DESC LIMIT " . $limit)
                      ->fetchAll(PDO::FETCH_ASSOC);
        }

        // Back-fill rows that predate the school column, then scope the list to
        // THIS school only so a shared online server never reveals other schools.
        try {
            $b = $db->prepare("UPDATE server_connections SET school_key = ? WHERE school_key IS NULL OR school_key = ''");
            $b->execute([$schoolKey]);
        } catch (Throwable $e) {
            // Non-fatal.
        }

        $stmt = $db->prepare("SELECT * FROM server_connections WHERE school_key = ? ORDER BY last_seen DESC LIMIT " . $limit);
        $stmt->execute([$schoolKey]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Static facts about the machine/process serving the app (for the monitor
     * header).
     */
    function server_monitor_info(): array
    {
        $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
        $hostOnly = preg_replace('/:\d+$/', '', $host);
        $port = (string)($_SERVER['SERVER_PORT'] ?? '');

        return [
            'hostname' => (function_exists('gethostname') && gethostname()) ? gethostname() : $hostOnly,
            'address'  => $hostOnly,
            'url'      => 'http://' . $hostOnly . ($port !== '' ? ':' . $port : ''),
            'port'     => $port,
            'server'   => (string)($_SERVER['SERVER_SOFTWARE'] ?? PHP_SAPI),
            'php'      => PHP_VERSION,
            'os'       => PHP_OS_FAMILY . ' ' . php_uname('r'),
            'time'     => date('D d M Y H:i:s'),
        ];
    }

    /** True when $ip is a private / LAN address. */
    function server_monitor_is_private_ip(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            if (strpos($ip, '10.') === 0 || strpos($ip, '192.168.') === 0) {
                return true;
            }
            if (preg_match('/^172\.(1[6-9]|2\d|3[01])\./', $ip)) {
                return true;
            }
            return $ip === '127.0.0.1';
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            return strpos($ip, 'fe80:') === 0 || strpos($ip, 'fd') === 0 || $ip === '::1';
        }
        return false;
    }

    /** Open a short-lived TCP socket to confirm a host is reachable. */
    function server_monitor_can_reach(string $host, int $port, float $timeout = 2.0): bool
    {
        $errno = 0;
        $errstr = '';
        $fp = @stream_socket_client('tcp://' . $host . ':' . $port, $errno, $errstr, $timeout);
        if ($fp) {
            @fclose($fp);
            return true;
        }
        return false;
    }

    /**
     * Live network status: whether this is a LAN deployment, and whether the
     * server has outbound internet — critical because SMS delivery needs it.
     * The internet result is cached briefly so the 5-second poll stays cheap.
     */
    function server_monitor_net_status(): array
    {
        $host     = (string)($_SERVER['HTTP_HOST'] ?? '');
        $hostOnly = preg_replace('/:\d+$/', '', $host);
        $lan      = server_monitor_is_private_ip((string)$hostOnly);

        $cacheFile = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'sms_net_probe.json';
        $ttl       = 60;
        $internet  = null;
        $checkedAt = 0;

        if (is_file($cacheFile) && (time() - (int)@filemtime($cacheFile)) < $ttl) {
            $cached = json_decode((string)@file_get_contents($cacheFile), true);
            if (is_array($cached) && array_key_exists('internet', $cached)) {
                $internet  = (bool)$cached['internet'];
                $checkedAt = (int)($cached['ts'] ?? 0);
            }
        }

        if ($internet === null) {
            // Prefer the SMS gateway itself, then public DNS resolvers.
            $targets = [['sms.blessedtexts.com', 443], ['1.1.1.1', 53], ['8.8.8.8', 53]];
            $internet = false;
            foreach ($targets as $t) {
                if (server_monitor_can_reach($t[0], $t[1])) {
                    $internet = true;
                    break;
                }
            }
            $checkedAt = time();
            @file_put_contents($cacheFile, json_encode(['internet' => $internet, 'ts' => $checkedAt]), LOCK_EX);
        }

        return [
            'lan'         => $lan,
            'lan_label'   => $lan ? 'LAN reachable' : 'External host',
            'internet'    => $internet,
            'sms_ready'   => $internet,
            'gateway'     => 'sms.blessedtexts.com',
            'checked_ago' => $checkedAt ? server_monitor_human_ago(max(0, time() - $checkedAt)) : 'just now',
        ];
    }
}
