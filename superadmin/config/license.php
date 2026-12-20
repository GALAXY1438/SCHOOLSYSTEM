<?php
/**
 * Offline License Library — SuperAdmin (generator side)
 *
 * Produces self-contained, signed license keys that are bound to a school name
 * and an expiry date. The key can be validated offline by a school install
 * (see sms/config/license.php) with no server or database connection required.
 *
 * IMPORTANT: SMS_LICENSE_SECRET below MUST be identical to the value used in
 * sms/config/license.php, otherwise generated keys will not validate.
 */

if (!defined('SMS_LICENSE_SECRET')) {
    // 64-hex shared secret. Keep the generator (SuperAdmin) and the schools in sync.
    define('SMS_LICENSE_SECRET', '7c1f4a9e2d8b6035f5a2c7e9b1d48306e9f2a5c8b3d70614a8e2c5f9b3d6017a');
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
 * Generate a signed, school-bound license key.
 *
 * @param string      $schoolName  Exact school name the key is bound to
 * @param string|null $expiryDate  Expiry date (Y-m-d). Defaults to $months from today.
 * @param int         $months      Validity in months when $expiryDate is null
 * @param array|null  $modules     Module keys the school may use (baked into the key)
 * @return array ['key' => string, 'expiry' => 'Y-m-d', 'school_name' => string, 'modules' => array]
 */
function generateLicenseKey($schoolName, $expiryDate = null, $months = 12, $modules = null) {
    $normalized = sms_license_normalize_name($schoolName);

    if ($expiryDate === null || $expiryDate === '') {
        $expiryDate = date('Y-m-d', strtotime("+{$months} months"));
    }
    $expiryTs = strtotime($expiryDate . ' 23:59:59');
    if ($expiryTs === false) {
        $expiryTs = time() + (86400 * 365);
    }

    // Payload = "<normalized name>\x1F<packed expiry>"; signature = first 6 bytes of HMAC.
    $payload = $normalized . "\x1F" . pack('N', $expiryTs);

    // Optional module list, appended after a \x1E record separator. Keys older
    // build (no module data) stay valid — the school then treats it as "all".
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

    $sig = substr(hash_hmac('sha256', $payload, SMS_LICENSE_SECRET, true), 0, 6);

    $encoded = sms_license_b32_encode($payload . $sig);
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
