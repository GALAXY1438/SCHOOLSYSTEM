<?php
/**
 * Control Manifest — School side (verify + cache)
 *
 * The owner's control centre publishes a small Ed25519-signed document (see
 * superadmin/api/control_manifest.php). A school install verifies it with the
 * PUBLIC key it already ships (config/license_public_key.php) and caches it.
 * Everything here works OFFLINE: the app only ever reads the cached, verified
 * copy. A networked install opportunistically refreshes the cache in the
 * background; an offline install simply keeps using the last verified copy.
 *
 * This is how the owner can revoke a school or advertise an update feed to
 * offline schools without those schools needing permanent connectivity.
 */

require_once __DIR__ . '/license.php';

/** Where the verified, cached manifest is stored (writable, not published). */
function sms_control_cache_path() {
    return dirname(__DIR__) . '/cache/control_manifest.json';
}

/**
 * Verify a detached Ed25519 signature over the raw manifest payload.
 *
 * @param string $payload      The exact bytes that were signed
 * @param string $signatureB64 Base64 detached signature
 * @return bool
 */
function sms_control_verify($payload, $signatureB64) {
    if (!sms_license_ed25519_available()) {
        return false;
    }
    $publicKey = base64_decode(SMS_LICENSE_PUBLIC_KEY, true);
    $signature = base64_decode((string)$signatureB64, true);
    if ($publicKey === false || strlen($publicKey) !== 32 || $signature === false) {
        return false;
    }
    try {
        return sodium_crypto_sign_verify_detached($signature, $payload, $publicKey);
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * Load and verify the cached manifest.
 *
 * @return array|null Verified manifest, or null when absent/invalid (offline
 *                    installs with no cache must keep working unchanged).
 */
function sms_control_manifest_load() {
    static $memo = false; // false = not loaded yet, null = none, array = loaded
    if ($memo !== false) {
        return $memo;
    }
    $memo = null;

    $path = sms_control_cache_path();
    if (!is_file($path)) {
        return $memo;
    }
    $raw = @file_get_contents($path);
    if ($raw === false || $raw === '') {
        return $memo;
    }
    $doc = json_decode($raw, true);
    if (!is_array($doc) || !isset($doc['payload'], $doc['signature'])) {
        return $memo;
    }
    if (!sms_control_verify($doc['payload'], $doc['signature'])) {
        return $memo; // tampered or wrong key → ignore entirely
    }
    $manifest = json_decode($doc['payload'], true);
    if (is_array($manifest) && ($manifest['type'] ?? '') === 'sms-control') {
        $memo = $manifest;
    }
    return $memo;
}

/**
 * Persist a freshly verified manifest document ({payload, signature}).
 */
function sms_control_manifest_store($payload, $signatureB64) {
    if (!sms_control_verify($payload, $signatureB64)) {
        return false;
    }
    $dir = dirname(sms_control_cache_path());
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $doc = json_encode(
        ['payload' => $payload, 'signature' => $signatureB64],
        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
    );
    return @file_put_contents(sms_control_cache_path(), $doc) !== false;
}

/**
 * Fetch the control manifest from the owner's control centre, verify and cache.
 *
 * @param string $baseUrl Control-centre API base URL (no trailing slash)
 * @param int    $timeout Seconds
 * @return bool True when a fresh, valid manifest was stored
 */
function sms_control_manifest_refresh($baseUrl, $timeout = 5) {
    $baseUrl = rtrim(trim((string)$baseUrl), '/');
    if ($baseUrl === '' || !function_exists('curl_init')) {
        return false;
    }
    $ch = curl_init($baseUrl . '/control_manifest.php');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, max(2, (int)$timeout));
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    $response = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($code !== 200 || !$response) {
        return false;
    }
    $doc = json_decode($response, true);
    if (!is_array($doc) || empty($doc['success']) || !isset($doc['payload'], $doc['signature'])) {
        return false;
    }
    return sms_control_manifest_store($doc['payload'], $doc['signature']);
}

/**
 * Opportunistically refresh the cache at most once per $maxAge seconds.
 * Never blocks or throws — safe to call on a normal page load.
 *
 * @param string $baseUrl Control-centre API base URL
 * @param int    $maxAge  Minimum age (seconds) before another attempt
 */
function sms_control_maybe_refresh($baseUrl, $maxAge = 21600) {
    $stamp = sms_control_cache_path() . '.at';
    if (is_file($stamp) && (time() - (int)@file_get_contents($stamp)) < $maxAge) {
        return;
    }
    @file_put_contents($stamp, (string)time());
    try {
        sms_control_manifest_refresh($baseUrl, 4);
    } catch (Throwable $e) {
        // ignore — offline is the normal case
    }
}

/**
 * Whether this school has been revoked by the owner.
 *
 * @param string $dbName This school's database name
 * @return bool
 */
function sms_school_is_revoked($dbName) {
    $manifest = sms_control_manifest_load();
    if (!is_array($manifest) || empty($manifest['revoked'])) {
        return false;
    }
    $needle = strtolower(trim((string)$dbName));
    foreach ($manifest['revoked'] as $revoked) {
        if (strtolower(trim((string)$revoked)) === $needle) {
            return true;
        }
    }
    return false;
}

/**
 * Update feed URL advertised by the control centre ('' when none).
 */
function sms_control_update_feed() {
    $manifest = sms_control_manifest_load();
    return is_array($manifest) ? (string)($manifest['update_feed'] ?? '') : '';
}
