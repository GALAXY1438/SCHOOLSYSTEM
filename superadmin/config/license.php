<?php
/**
 * Offline License Library — SuperAdmin (generator side)
 *
 * Produces self-contained keys that are bound to a school name, an expiry date
 * and an optional module list. Keys are signed with Ed25519 using the OWNER's
 * private key, so any school install can verify them offline with the matching
 * public key (see sms/config/license.php) — no server or database connection
 * required, and no secret shared with the schools.
 *
 * The key-pair is created once with:
 *     php tools/generate_license_keys.php
 * and stored in config/license_keys.php (git-ignored).
 */

require_once __DIR__ . '/license_keys.php';

// ── Legacy HMAC support (v1 keys) ────────────────────────────────────────────
// Kept only so the owner can temporarily accept old keys during a re-issue
// window. New keys are always Ed25519.
if (!defined('SMS_LICENSE_SECRET')) {
    define('SMS_LICENSE_SECRET', '7c1f4a9e2d8b6035f5a2c7e9b1d48306e9f2a5c8b3d70614a8e2c5f9b3d6017a');
}
if (!defined('SMS_LICENSE_ALLOW_LEGACY_HMAC')) {
    define('SMS_LICENSE_ALLOW_LEGACY_HMAC', false);
}

// First byte of an Ed25519 key. Legacy keys begin with text, never 0x02.
if (!defined('SMS_LICENSE_VERSION_ED25519')) {
    define('SMS_LICENSE_VERSION_ED25519', 0x02);
}

/**
 * Whether this PHP build can create/verify Ed25519 signatures.
 */
function sms_license_ed25519_available() {
    return extension_loaded('sodium') && function_exists('sodium_crypto_sign_detached');
}

/**
 * Base32 (RFC 4648, alphabet A-Z2-7) encoder. Output is uppercase alphanumeric,
 * which survives copy/paste and is safe for the activation form.
 */
function sms_license_b32_encode($data) {
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $out = '';
    $buffer = 0;
    $bits = 0;
    $len = strlen($data);
    for ($i = 0; $i < $len; $i++) {
        $buffer = ($buffer << 8) | ord($data[$i]);
        $bits += 8;
        while ($bits >= 5) {
            $bits -= 5;
            $out .= $alphabet[($buffer >> $bits) & 31];
        }
    }
    if ($bits > 0) {
        $out .= $alphabet[($buffer << (5 - $bits)) & 31];
    }
    return $out;
}

/**
 * Base32 decoder (ignores any non-alphanumeric characters such as dashes/spaces).
 */
function sms_license_b32_decode($str) {
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $str = strtoupper(preg_replace('/[^A-Za-z2-7]/', '', (string)$str));
    $out = '';
    $buffer = 0;
    $bits = 0;
    $len = strlen($str);
    for ($i = 0; $i < $len; $i++) {
        $pos = strpos($alphabet, $str[$i]);
        if ($pos === false) {
            continue;
        }
        $buffer = ($buffer << 5) | $pos;
        $bits += 5;
        if ($bits >= 8) {
            $bits -= 8;
            $out .= chr(($buffer >> $bits) & 0xFF);
        }
    }
    return $out;
}

/**
 * Normalise a school name so that trivial differences (case, extra spaces)
 * do not break a legitimate key.
 */
function sms_license_normalize_name($name) {
    $name = preg_replace('/\s+/', ' ', (string)$name);
    return mb_strtolower(trim($name));
}

/**
 * Split a signed payload into [school name, expiry timestamp, modules].
 *
 * @return array|null Null when the payload is malformed.
 */
function sms_license_parse_payload($payload) {
    $modules = [];
    $recSep = strpos($payload, "\x1E");
    if ($recSep !== false) {
        $moduleCsv = substr($payload, $recSep + 1);
        $payload = substr($payload, 0, $recSep);
        foreach (explode(',', $moduleCsv) as $m) {
            $m = strtolower(trim($m));
            if ($m !== '') {
                $modules[] = $m;
            }
        }
    }

    $sep = strrpos($payload, "\x1F");
    if ($sep === false) {
        return null;
    }
    $boundName = substr($payload, 0, $sep);
    $expiryTail = substr($payload, $sep + 1);
    if (strlen($expiryTail) < 4) {
        return null;
    }
    $expiryTs = unpack('N', substr($expiryTail, 0, 4))[1];

    return [$boundName, $expiryTs, $modules];
}

/**
 * Generate a signed, school-bound license key.
 *
 * @param string      $schoolName  Exact school name the key is bound to
 * @param string|null $expiryDate  Expiry date (Y-m-d). Defaults to $months from today.
 * @param int         $months      Validity in months when $expiryDate is null
 * @param array|null  $modules     Module keys the school may use (baked into the key)
 * @return array ['key' => string, 'expiry' => 'Y-m-d', 'school_name' => string, 'modules' => array]
 * @throws RuntimeException When the Ed25519 key material is unavailable.
 */
function generateLicenseKey($schoolName, $expiryDate = null, $months = 12, $modules = null) {
    if (!sms_license_ed25519_available()) {
        throw new RuntimeException('The PHP "sodium" extension is required to sign licence keys. Enable it with: extension=sodium');
    }
    $privateKey = base64_decode(SMS_LICENSE_PRIVATE_KEY, true);
    if ($privateKey === false || strlen($privateKey) !== 64) {
        throw new RuntimeException('Licence private key is missing. Run: php tools/generate_license_keys.php');
    }

    $normalized = sms_license_normalize_name($schoolName);

    if ($expiryDate === null || $expiryDate === '') {
        $expiryDate = date('Y-m-d', strtotime("+{$months} months"));
    }
    $expiryTs = strtotime($expiryDate . ' 23:59:59');
    if ($expiryTs === false) {
        $expiryTs = time() + (86400 * 365);
    }

    // Payload = "<normalized name>\x1F<packed expiry>", optionally followed by
    // "\x1E<csv modules>". The whole payload is what gets signed.
    $payload = $normalized . "\x1F" . pack('N', $expiryTs);

    $moduleList = [];
    if (is_array($modules)) {
        $moduleList = array_values(array_unique(array_filter(array_map(
            fn($m) => strtolower(trim((string) $m)),
            $modules
        ))));
    }
    if ($moduleList) {
        sort($moduleList);
        $payload .= "\x1E" . implode(',', $moduleList);
    }

    $signature = sodium_crypto_sign_detached($payload, $privateKey);
    $raw = chr(SMS_LICENSE_VERSION_ED25519) . $payload . $signature;

    $encoded = sms_license_b32_encode($raw);
    $key = trim(chunk_split($encoded, 5, '-'), '-');

    return [
        'key'         => $key,
        'expiry'      => date('Y-m-d', $expiryTs),
        'school_name' => trim((string)$schoolName),
        'modules'     => $moduleList,
    ];
}

/**
 * Validate a license key against a school name.
 *
 * @param string $key        Licence key (dashes/spaces allowed)
 * @param string $schoolName School name the key must be bound to
 * @return array ['valid' => bool, 'message' => string, 'expiry' => ?string, 'school_name' => ?string, 'modules' => array]
 */
function validateLicenseKey($key, $schoolName) {
    $raw = sms_license_b32_decode($key);
    if (strlen($raw) < 8) {
        return ['valid' => false, 'message' => 'Invalid license key format.'];
    }

    $version = ord($raw[0]);

    if ($version === SMS_LICENSE_VERSION_ED25519) {
        $body = substr($raw, 1);
        if (strlen($body) < 72) {
            return ['valid' => false, 'message' => 'Invalid license key format.'];
        }
        $sig     = substr($body, -64);
        $payload = substr($body, 0, -64);

        if (!function_exists('sodium_crypto_sign_verify_detached')) {
            return ['valid' => false, 'message' => 'The PHP "sodium" extension is required to verify licence keys.'];
        }
        $publicKey = base64_decode(SMS_LICENSE_PUBLIC_KEY, true);
        if ($publicKey === false || strlen($publicKey) !== 32) {
            return ['valid' => false, 'message' => 'The licence public key is missing or invalid.'];
        }

        $verified = false;
        try {
            $verified = sodium_crypto_sign_verify_detached($sig, $payload, $publicKey);
        } catch (Throwable $e) {
            $verified = false;
        }
        if (!$verified) {
            return ['valid' => false, 'message' => 'Invalid license key. Please check for typos.'];
        }
    } else {
        if (!SMS_LICENSE_ALLOW_LEGACY_HMAC) {
            return ['valid' => false, 'message' => 'This license key uses an obsolete format. Please request a new key.'];
        }
        $sig     = substr($raw, -6);
        $payload = substr($raw, 0, -6);
        $expected = substr(hash_hmac('sha256', $payload, SMS_LICENSE_SECRET, true), 0, 6);
        if (!hash_equals($expected, $sig)) {
            return ['valid' => false, 'message' => 'Invalid license key. Please check for typos.'];
        }
    }

    $parsed = sms_license_parse_payload($payload);
    if ($parsed === null) {
        return ['valid' => false, 'message' => 'Invalid license key payload.'];
    }
    [$boundName, $expiryTs, $modules] = $parsed;

    $localName = sms_license_normalize_name($schoolName);
    if ($localName !== '' && $boundName !== $localName) {
        return ['valid' => false, 'message' => 'This license key was issued for a different school name.'];
    }

    if ($expiryTs < time()) {
        return ['valid' => false, 'message' => 'This license key expired on ' . date('M d, Y', $expiryTs) . '.'];
    }

    return [
        'valid'       => true,
        'message'     => 'License validated successfully.',
        'expiry'      => date('Y-m-d', $expiryTs),
        'school_name' => $boundName,
        'modules'     => $modules,
    ];
}
