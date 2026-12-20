<?php
/**
 * Staff core — extended staff/employee profile storage and helpers.
 *
 * The base `staff` and `teachers` tables only hold a handful of columns. This
 * module adds a `staff_profiles` table (keyed by user_id, so it covers both
 * teachers and administrative staff) plus the small helpers used by the staff
 * page and the employment ID card / badge generator.
 *
 * Flat-file architecture; works on PostgreSQL (PgCompatPdo) and MySQL.
 */

if (!function_exists('staff_core_driver')) {

function staff_core_driver(): string
{
    return (defined('DB_DRIVER') && strtolower((string)DB_DRIVER) === 'mysql') ? 'mysql' : 'pgsql';
}

function staff_core_pk(): string
{
    return staff_core_driver() === 'mysql' ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'SERIAL PRIMARY KEY';
}

/* ------------------------------------------------------------------ schema */

/**
 * Create the staff_profiles table (idempotent).
 */
function staff_schema($db): void
{
    $pk = staff_core_pk();
    $db->exec("CREATE TABLE IF NOT EXISTS staff_profiles (
        id $pk,
        user_id INTEGER UNIQUE NOT NULL,
        gender VARCHAR(20),
        date_of_birth DATE,
        marital_status VARCHAR(30),
        nationality VARCHAR(60),
        national_id VARCHAR(50),
        kra_pin VARCHAR(30),
        nssf_no VARCHAR(30),
        shif_no VARCHAR(30),
        employment_type VARCHAR(30),
        employment_status VARCHAR(20),
        joining_date DATE,
        basic_salary VARCHAR(30),
        work_location VARCHAR(120),
        reports_to VARCHAR(120),
        address VARCHAR(200),
        bank_name VARCHAR(120),
        bank_branch VARCHAR(120),
        bank_account VARCHAR(60),
        payment_method VARCHAR(30),
        mobile_money_no VARCHAR(30),
        kin_name VARCHAR(120),
        kin_relationship VARCHAR(60),
        kin_phone VARCHAR(30),
        kin_address VARCHAR(180),
        notes TEXT,
        created_at TIMESTAMP,
        updated_at TIMESTAMP
    )");
}

function staff_ensure_column($db, string $table, string $column, string $type): void
{
    $t = str_replace("'", '', $table);
    $c = str_replace("'", '', $column);
    try {
        $exists = $db->rawQuery(
            "SELECT 1 FROM information_schema.columns WHERE table_name = '$t' AND column_name = '$c'"
        )->fetchColumn();
        if (!$exists) {
            $db->exec("ALTER TABLE $t ADD COLUMN $c $type");
        }
    } catch (Throwable $e) {
        // ignore — column may already exist
    }
}

/** Run schema creation once per request. */
function staff_bootstrap($db): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    try {
        staff_schema($db);
    } catch (Throwable $e) {
        // ignore — table may already exist
    }
}

/* ---------------------------------------------------------------- profiles */

/** Fields stored on staff_profiles (excluding id/user_id/timestamps). */
function staff_profile_fields(): array
{
    return [
        'gender', 'date_of_birth', 'marital_status', 'nationality', 'national_id',
        'kra_pin', 'nssf_no', 'shif_no',
        'employment_type', 'employment_status', 'joining_date', 'basic_salary',
        'work_location', 'reports_to', 'address',
        'bank_name', 'bank_branch', 'bank_account', 'payment_method', 'mobile_money_no',
        'kin_name', 'kin_relationship', 'kin_phone', 'kin_address',
        'notes',
    ];
}

/** POST field name that supplies each profile field, when it differs. */
function staff_profile_aliases(): array
{
    return ['basic_salary' => 'salary'];
}

/** Normalise raw form input into a profile array keyed by profile field names. */
function staff_profile_from_input(array $input): array
{
    $aliases = staff_profile_aliases();
    $out = [];
    foreach (staff_profile_fields() as $f) {
        $key = $aliases[$f] ?? $f;
        $out[$f] = isset($input[$key]) ? trim((string)$input[$key]) : '';
    }
    return $out;
}

/** Blank profile row (so the UI never has to null-check). */
function staff_profile_blank(): array
{
    $row = ['id' => null, 'user_id' => null];
    foreach (staff_profile_fields() as $f) {
        $row[$f] = '';
    }
    return $row;
}

/** Fetch one profile by user_id. Returns a blank-but-complete row if missing. */
function staff_profile_get($db, int $user_id): array
{
    $row = staff_profile_blank();
    $row['user_id'] = $user_id;
    try {
        $stmt = $db->prepare("SELECT * FROM staff_profiles WHERE user_id = ? LIMIT 1");
        $stmt->execute([$user_id]);
        $found = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($found) {
            $row = array_merge($row, array_filter($found, fn($v) => $v !== null));
            foreach (staff_profile_fields() as $f) {
                $row[$f] = (string)($row[$f] ?? '');
            }
        }
    } catch (Throwable $e) {
        // ignore — table missing
    }
    return $row;
}

/** All profiles keyed by user_id. */
function staff_profile_all($db): array
{
    $out = [];
    try {
        $rows = $db->query("SELECT * FROM staff_profiles")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $r) {
            $out[(int)$r['user_id']] = $r;
        }
    } catch (Throwable $e) {
        // ignore
    }
    return $out;
}

/** Insert or update a profile keyed by user_id. */
function staff_profile_save($db, int $user_id, array $data): void
{
    $fields = staff_profile_fields();
    $values = [];
    foreach ($fields as $f) {
        $values[$f] = isset($data[$f]) ? trim((string)$data[$f]) : '';
    }
    // Normalise empty dates to null so PostgreSQL accepts them.
    $date_fields = ['date_of_birth', 'joining_date'];
    $bind = function ($f) use ($values, $date_fields) {
        if (in_array($f, $date_fields, true)) {
            return $values[$f] !== '' ? $values[$f] : null;
        }
        return $values[$f];
    };

    $stmt = $db->prepare("SELECT id FROM staff_profiles WHERE user_id = ? LIMIT 1");
    $stmt->execute([$user_id]);
    $existing = $stmt->fetchColumn();

    if ($existing) {
        $set = [];
        $params = [];
        foreach ($fields as $f) {
            $set[] = "$f = ?";
            $params[] = $bind($f);
        }
        $set[] = "updated_at = CURRENT_TIMESTAMP";
        $params[] = $user_id;
        $db->prepare("UPDATE staff_profiles SET " . implode(', ', $set) . " WHERE user_id = ?")->execute($params);
    } else {
        $cols = array_merge(['user_id'], $fields, ['created_at', 'updated_at']);
        $placeholders = array_fill(0, count($cols), '?');
        $params = array_merge([$user_id], array_map($bind, $fields), [date('Y-m-d H:i:s'), date('Y-m-d H:i:s')]);
        $db->prepare("INSERT INTO staff_profiles (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $placeholders) . ")")->execute($params);
    }
}

/* ------------------------------------------------------------------- photo */

/** Directory (relative to the app root) where employee photos are stored. */
function staff_photo_dir(): string
{
    return 'uploads/staff/photos';
}

/**
 * Store an uploaded employee photo and return its web path (or null).
 * The photo is kept on users.profile_image so the avatar and the ID card share it.
 */
function staff_upload_photo(array $file, int $user_id): ?string
{
    if (empty($file['name']) || ($file['error'] ?? 1) !== 0) {
        return null;
    }
    $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
    $ext = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowed, true)) {
        return null;
    }
    if (($file['size'] ?? 0) > 5 * 1024 * 1024) {
        return null;
    }

    $dir = __DIR__ . '/../' . staff_photo_dir();
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    if (!is_dir($dir) || !is_writable($dir)) {
        return null;
    }

    $name = 'staff_' . $user_id . '_' . time() . '.' . $ext;
    $target = $dir . '/' . $name;
    if (!move_uploaded_file($file['tmp_name'], $target)) {
        return null;
    }
    return staff_photo_dir() . '/' . $name;
}

} // function_exists guard
