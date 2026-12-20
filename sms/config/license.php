<?php
/**
 * Offline License Library — School install (validator side)
 *
 * Validates self-contained, signed license keys issued by the SuperAdmin.
 * Validation is fully offline: no server or database connection is required.
 *
 * IMPORTANT: SMS_LICENSE_SECRET below MUST be identical to the value used in
 * superadmin/config/license.php, otherwise valid keys will be rejected.
 */

if (!defined('SMS_LICENSE_SECRET')) {
    // 64-hex shared secret. MUST match superadmin/config/license.php.
    define('SMS_LICENSE_SECRET', '7c1f4a9e2d8b6035f5a2c7e9b1d48306e9f2a5c8b3d70614a8e2c5f9b3d6017a');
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
 * Validate a license key against a school name.
 *
 * @param string $key        Licence key (dashes/spaces allowed)
 * @param string $schoolName School name the key must be bound to
 * @return array ['valid' => bool, 'message' => string, 'expiry' => ?string, 'school_name' => ?string, 'modules' => array]
 */
function sms_license_validate($key, $schoolName) {
    $raw = sms_license_b32_decode($key);
    if (strlen($raw) < 8) {
        return ['valid' => false, 'message' => 'Invalid license key format.'];
    }

    $sig     = substr($raw, -6);
    $payload = substr($raw, 0, -6);

    $expected = substr(hash_hmac('sha256', $payload, SMS_LICENSE_SECRET, true), 0, 6);
    if (!hash_equals($expected, $sig)) {
        return ['valid' => false, 'message' => 'Invalid license key. Please check for typos.'];
    }

    // Split off the optional module list (after \x1E) before parsing the core.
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
        return ['valid' => false, 'message' => 'Invalid license key payload.'];
    }

    $boundName = substr($payload, 0, $sep);
    $expiryTs  = unpack('N', substr($payload, $sep + 1))[1];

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
