<?php
/**
 * Server Status & Connections — JSON endpoint for the dashboard monitor.
 *
 * GET  ?action=list                 → server info + tracked connections
 * POST action=disconnect & id=<n>   → revoke a connection (sign the device out)
 * POST action=reconnect  & id=<n>   → clear a revocation so it may sign in again
 *
 * Restricted to signed-in super admins; state changes require a valid CSRF token.
 */

require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';
require_once 'includes/security.php';
require_once 'includes/activity_log.php';
require_once 'includes/server_monitor.php';

header('Content-Type: application/json');

$isSuperAdmin = isset($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === 'super_admin';
if (!$isSuperAdmin) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Not authorised.']);
    exit;
}

$db = (new Database())->connect();
server_monitor_ensure_table($db);

$action = (string)($_POST['action'] ?? $_GET['action'] ?? 'list');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Your session token expired. Refresh the page and try again.']);
        exit;
    }

    if ($action === 'disconnect' || $action === 'reconnect') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) {
            echo json_encode(['success' => false, 'error' => 'No connection selected.']);
            exit;
        }

        $revoke = ($action === 'disconnect');
        $ok = server_monitor_set_revoked($db, $id, $revoke);

        if ($ok) {
            activity_log($db, 'system.connection.' . ($revoke ? 'disconnect' : 'reconnect'),
                'Server monitor: ' . $action . ' connection #' . $id, ['category' => 'system']);
        }

        echo json_encode([
            'success' => $ok,
            'error'   => $ok ? null : 'That connection cannot be changed (it may be your own device).',
        ]);
        exit;
    }

    echo json_encode(['success' => false, 'error' => 'Unknown action.']);
    exit;
}

// ---- Default: list ----
$window = server_monitor_online_window();
$now    = time();
$rows   = server_monitor_list($db);

$selfDevice = (string)($_COOKIE['sms_device_id'] ?? '');

$connections = [];
foreach ($rows as $r) {
    $last    = strtotime((string)$r['last_seen']);
    $elapsed = $last !== false ? ($now - $last) : null;
    $revoked = (int)$r['revoked'] === 1;
    $online  = !$revoked && $elapsed !== null && $elapsed <= $window;

    $connections[] = [
        'id'              => (int)$r['id'],
        'user'            => $r['full_name'] ?: ($r['username'] ?: 'Unknown user'),
        'username'        => (string)($r['username'] ?? ''),
        'role'            => (string)($r['role'] ?? ''),
        'ip'              => (string)($r['ip_address'] ?? ''),
        'device'          => (string)($r['device'] ?? ''),
        'connected_at'    => (string)($r['connected_at'] ?? ''),
        'last_seen'       => (string)($r['last_seen'] ?? ''),
        'last_seen_ago'   => $elapsed !== null ? server_monitor_human_ago($elapsed) : '—',
        'revoked'         => $revoked,
        'online'          => $online,
        'self'            => $selfDevice !== '' && !empty($r['device_id'])
                                && hash_equals((string)$r['device_id'], $selfDevice),
    ];
}

echo json_encode([
    'success'     => true,
    'server'      => server_monitor_info(),
    'net'         => server_monitor_net_status(),
    'school'      => server_monitor_school_name($db),
    'online_window' => $window,
    'generated_at'  => date('H:i:s'),
    'total'       => count($connections),
    'online'      => count(array_filter($connections, fn($c) => $c['online'])),
    'connections' => $connections,
]);
