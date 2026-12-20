<?php
/**
 * Data Import endpoint (shared by the Data Import/Export module).
 *
 * POST api_data_io.php?action=import
 * Body (JSON): { dataset: string, headers: string[], rows: string[][] }
 * Returns JSON: { success: bool, inserted: int, skipped: int, errors: string[] }
 */
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => 'Not authenticated']);
    exit;
}

$__role = $_SESSION['role'] ?? '';
if (!in_array($__role, ['super_admin', 'custom'], true)) {
    echo json_encode(['success' => false, 'error' => 'You do not have permission to import data.']);
    exit;
}

if (($_GET['action'] ?? '') !== 'import') {
    echo json_encode(['success' => false, 'error' => 'Unsupported action']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'POST request required']);
    exit;
}

/* ───────────────────────── helpers ───────────────────────── */

/** Normalise a header/alias into a comparable key: lowercase, alphanumerics only. */
function dio_key($s) {
    return preg_replace('/[^a-z0-9]+/', '', strtolower((string) $s));
}

/** Read the first present, non-empty value for any of the given aliases. */
function dio_get($row, array $aliases) {
    foreach ($aliases as $a) {
        $k = dio_key($a);
        if ($k !== '' && isset($row[$k]) && $row[$k] !== '') {
            return $row[$k];
        }
    }
    return '';
}

/** Normalise a user role value to one the system understands. */
function dio_role($v) {
    $v = str_replace([' ', '-'], '_', strtolower(trim((string) $v)));
    $allowed = ['super_admin', 'teacher', 'parent', 'custom'];
    if (in_array($v, $allowed, true)) {
        return $v;
    }
    if (strpos($v, 'super') !== false)  return 'super_admin';
    if (strpos($v, 'teach') !== false)  return 'teacher';
    if (strpos($v, 'parent') !== false) return 'parent';
    if (strpos($v, 'staff') !== false || strpos($v, 'custom') !== false || strpos($v, 'admin') !== false) return 'custom';
    return 'parent';
}

/** Normalise a status value to active/inactive. */
function dio_status($v) {
    $v = strtolower(trim((string) $v));
    if (in_array($v, ['inactive', 'disabled', 'suspended', 'blocked', 'closed'], true)) {
        return 'inactive';
    }
    return 'active';
}

/** Return a value or null when empty (keeps numeric/date columns clean). */
function dio_or_null($v) {
    $v = trim((string) $v);
    return $v === '' ? null : $v;
}

/** Parse a boolean-ish cell (Yes/No, true/false, Core/Component) into 1/0. */
function dio_bool($v, $default = true) {
    $v = strtolower(trim((string) $v));
    if ($v === '') {
        return $default ? 1 : 0;
    }
    if (in_array($v, ['0', 'false', 'no', 'n', 'off', 'component', 'elective', 'optional', 'inactive'], true)) {
        return 0;
    }
    if (in_array($v, ['1', 'true', 'yes', 'y', 'on', 'core', 'compulsory', 'active'], true)) {
        return 1;
    }
    return $default ? 1 : 0;
}

/** Generate a unique username from a name, appending a short suffix. */
function dio_username($name) {
    $base = strtolower(preg_replace('/[^a-z0-9]+/i', '', (string) $name));
    if ($base === '') {
        $base = 'user';
    }
    return substr($base, 0, 30) . substr(uniqid('', false), -4);
}

$payload = json_decode(file_get_contents('php://input'), true);
if (!is_array($payload)) {
    $payload = $_POST;
}

$dataset = trim((string) ($payload['dataset'] ?? ''));
$headers = $payload['headers'] ?? [];
$rows    = $payload['rows'] ?? [];

if (!is_array($headers) || !is_array($rows) || !count($rows)) {
    echo json_encode(['success' => false, 'error' => 'No rows supplied to import.']);
    exit;
}

/* Build associative rows keyed by normalised header names. */
$keys = array_map('dio_key', $headers);
$keyed = [];
foreach ($rows as $r) {
    if (!is_array($r)) {
        continue;
    }
    $assoc = [];
    foreach ($keys as $i => $k) {
        if ($k === '') {
            continue;
        }
        $assoc[$k] = isset($r[$i]) ? trim((string) $r[$i]) : '';
    }
    $keyed[] = $assoc;
}

if (!$keyed) {
    echo json_encode(['success' => false, 'error' => 'No rows supplied to import.']);
    exit;
}

$db = (new Database())->connect();
$inserted = 0;
$skipped  = 0;
$errors   = [];

try {
    switch ($dataset) {

        /* ─────────────── Users ─────────────── */
        case 'users':
            foreach ($keyed as $i => $row) {
                $line      = $i + 2;
                $full_name = dio_get($row, ['full_name', 'fullname', 'name', 'display_name', 'user']);
                $username  = dio_get($row, ['username', 'user_name', 'login']);
                $email     = dio_get($row, ['email', 'email_address', 'e_mail', 'mail']);
                $phone     = dio_get($row, ['phone', 'phone_number', 'mobile', 'telephone', 'contact']);
                $role_v    = dio_role(dio_get($row, ['role', 'user_role', 'account_type']));
                $status    = dio_status(dio_get($row, ['status', 'account_status']));
                $password  = dio_get($row, ['password']);

                if ($full_name === '' || $username === '' || $email === '') {
                    $errors[] = "Row $line: full name, username and email are required.";
                    continue;
                }
                $stmt = $db->prepare("SELECT COUNT(*) FROM users WHERE username = ? OR email = ?");
                $stmt->execute([$username, $email]);
                if ((int) $stmt->fetchColumn() > 0) {
                    $skipped++;
                    continue;
                }
                $hash = password_hash($password !== '' ? $password : 'password123', PASSWORD_DEFAULT);
                $stmt = $db->prepare("INSERT INTO users (username, email, password, full_name, phone, role, status) VALUES (?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$username, $email, $hash, $full_name, dio_or_null($phone), $role_v, $status]);
                $inserted++;
            }
            break;

        /* ─────────────── Parents ─────────────── */
        case 'parents':
            foreach ($keyed as $i => $row) {
                $line        = $i + 2;
                $full_name   = dio_get($row, ['full_name', 'fullname', 'name', 'parent_name', 'parent']);
                $phone       = dio_get($row, ['phone', 'phone_number', 'mobile', 'telephone', 'contact']);
                $email       = dio_get($row, ['email', 'email_address', 'e_mail']);
                $national_id = dio_get($row, ['national_id', 'id_number', 'id_no', 'nationalid', 'nid']);
                $occupation  = dio_get($row, ['occupation', 'job', 'profession']);
                $address     = dio_get($row, ['address', 'physical_address', 'home_address']);
                $emergency   = dio_get($row, ['emergency_contact', 'emergency_phone', 'emergency']);
                $status      = dio_status(dio_get($row, ['status', 'account_status']));

                if ($full_name === '' || ($phone === '' && $email === '')) {
                    $errors[] = "Row $line: parent name and a phone or email are required.";
                    continue;
                }

                $user_id = 0;
                if ($email !== '') {
                    $stmt = $db->prepare("SELECT id FROM users WHERE email = ?");
                    $stmt->execute([$email]);
                    $user_id = (int) $stmt->fetchColumn();
                }
                if (!$user_id && $phone !== '') {
                    $stmt = $db->prepare("SELECT id FROM users WHERE phone = ?");
                    $stmt->execute([$phone]);
                    $user_id = (int) $stmt->fetchColumn();
                }

                if ($user_id) {
                    $stmt = $db->prepare("SELECT COUNT(*) FROM parents WHERE user_id = ?");
                    $stmt->execute([$user_id]);
                    if ((int) $stmt->fetchColumn() > 0) {
                        $skipped++;
                        continue;
                    }
                } else {
                    if ($email === '') {
                        $email = dio_username($full_name) . '@school.local';
                    }
                    $stmt = $db->prepare("INSERT INTO users (username, email, password, full_name, phone, role, status) VALUES (?, ?, ?, ?, ?, 'parent', ?)");
                    $stmt->execute([dio_username($full_name), $email, password_hash('parent123', PASSWORD_DEFAULT), $full_name, dio_or_null($phone), $status]);
                    $user_id = (int) $db->lastInsertId();
                }

                $stmt = $db->prepare("INSERT INTO parents (user_id, national_id, phone, occupation, address, emergency_contact) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt->execute([$user_id, dio_or_null($national_id), dio_or_null($phone), dio_or_null($occupation), dio_or_null($address), dio_or_null($emergency)]);
                $inserted++;
            }
            break;

        /* ─────────────── Staff ─────────────── */
        case 'staff':
            foreach ($keyed as $i => $row) {
                $line      = $i + 2;
                $full_name = dio_get($row, ['full_name', 'fullname', 'name']);
                $email     = dio_get($row, ['email', 'email_address', 'e_mail']);
                $phone     = dio_get($row, ['phone', 'phone_number', 'mobile', 'telephone']);
                $staff_id  = dio_get($row, ['staff_id', 'staffid', 'employee_id', 'staff_number']);
                $dept      = dio_get($row, ['department', 'dept']);
                $position  = dio_get($row, ['position', 'job_title', 'designation', 'title']);
                $joining   = dio_get($row, ['joining_date', 'date_joined', 'hire_date', 'start_date']);
                $salary    = dio_get($row, ['salary', 'basic_salary', 'gross_salary']);
                $national  = dio_get($row, ['national_id', 'id_number', 'id_no', 'nationalid']);
                $address   = dio_get($row, ['address', 'physical_address', 'home_address']);
                $emergency = dio_get($row, ['emergency_contact', 'emergency_phone', 'emergency']);
                $role_v    = dio_role(dio_get($row, ['role', 'user_role']) ?: 'custom');
                $status    = dio_status(dio_get($row, ['status', 'account_status']));

                if ($full_name === '' || $email === '' || $staff_id === '') {
                    $errors[] = "Row $line: full name, email and staff ID are required.";
                    continue;
                }
                $stmt = $db->prepare("SELECT COUNT(*) FROM users WHERE email = ?");
                $stmt->execute([$email]);
                if ((int) $stmt->fetchColumn() > 0) {
                    $skipped++;
                    continue;
                }
                $stmt = $db->prepare("SELECT COUNT(*) FROM staff WHERE staff_id = ?");
                $stmt->execute([$staff_id]);
                if ((int) $stmt->fetchColumn() > 0) {
                    $skipped++;
                    continue;
                }
                $stmt = $db->prepare("INSERT INTO users (username, email, password, full_name, phone, role, status) VALUES (?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([dio_username($full_name), $email, password_hash('staff123', PASSWORD_DEFAULT), $full_name, dio_or_null($phone), $role_v, $status]);
                $user_id = (int) $db->lastInsertId();

                $stmt = $db->prepare("INSERT INTO staff (user_id, staff_id, department, \"position\", joining_date, salary, national_id, address, emergency_contact) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$user_id, $staff_id, dio_or_null($dept), dio_or_null($position), dio_or_null($joining), dio_or_null($salary), dio_or_null($national), dio_or_null($address), dio_or_null($emergency)]);
                $inserted++;
            }
            break;

        /* ─────────────── Teachers ─────────────── */
        case 'teachers':
            foreach ($keyed as $i => $row) {
                $line      = $i + 2;
                $full_name = dio_get($row, ['full_name', 'fullname', 'name', 'teacher_name']);
                $email     = dio_get($row, ['email', 'email_address', 'e_mail']);
                $phone     = dio_get($row, ['phone', 'phone_number', 'mobile', 'telephone']);
                $teacher_id = dio_get($row, ['teacher_id', 'teacherid', 'staff_id', 'employee_id']);
                $subject   = dio_get($row, ['subject_specialization', 'subject', 'specialization', 'subjects']);
                $qual      = dio_get($row, ['qualification', 'qualifications', 'education']);
                $status    = dio_status(dio_get($row, ['status', 'account_status']));

                if ($full_name === '' || $email === '' || $teacher_id === '') {
                    $errors[] = "Row $line: full name, email and teacher ID are required.";
                    continue;
                }
                $stmt = $db->prepare("SELECT COUNT(*) FROM users WHERE email = ?");
                $stmt->execute([$email]);
                if ((int) $stmt->fetchColumn() > 0) {
                    $skipped++;
                    continue;
                }
                $stmt = $db->prepare("SELECT COUNT(*) FROM teachers WHERE teacher_id = ?");
                $stmt->execute([$teacher_id]);
                if ((int) $stmt->fetchColumn() > 0) {
                    $skipped++;
                    continue;
                }
                $stmt = $db->prepare("INSERT INTO users (username, email, password, full_name, phone, role, status) VALUES (?, ?, ?, ?, ?, 'teacher', ?)");
                $stmt->execute([$teacher_id, $email, password_hash($teacher_id, PASSWORD_DEFAULT), $full_name, dio_or_null($phone), $status]);
                $user_id = (int) $db->lastInsertId();

                $stmt = $db->prepare("INSERT INTO teachers (user_id, teacher_id, phone, subject_specialization, qualification) VALUES (?, ?, ?, ?, ?)");
                $stmt->execute([$user_id, $teacher_id, dio_or_null($phone), dio_or_null($subject), dio_or_null($qual)]);
                $inserted++;
            }
            break;

        /* ─────────────── Students ─────────────── */
        case 'students':
            foreach ($keyed as $i => $row) {
                $line       = $i + 2;
                $adm        = dio_get($row, ['admission_number', 'admission_no', 'adm_no', 'adm', 'reg_no']);
                $first      = dio_get($row, ['first_name', 'firstname', 'given_name']);
                $last       = dio_get($row, ['last_name', 'lastname', 'surname', 'family_name']);
                $gender     = dio_get($row, ['gender', 'sex']);
                $dob        = dio_get($row, ['date_of_birth', 'dob', 'birth_date']);
                $class_id   = dio_get($row, ['class_id']);
                $stream     = dio_get($row, ['stream', 'stream_name']);
                $address    = dio_get($row, ['address', 'home_address']);
                $status     = dio_status(dio_get($row, ['status', 'student_status']));
                $type       = dio_get($row, ['student_type', 'type', 'boarding']);
                $blood      = dio_get($row, ['blood_group', 'blood']);
                $religion   = dio_get($row, ['religion']);
                $national   = dio_get($row, ['nationality']);
                $medical    = dio_get($row, ['medical_info', 'medical']);

                if ($adm === '' || $first === '' || $last === '') {
                    $errors[] = "Row $line: admission number, first name and last name are required.";
                    continue;
                }
                $stmt = $db->prepare("SELECT COUNT(*) FROM students WHERE admission_number = ?");
                $stmt->execute([$adm]);
                if ((int) $stmt->fetchColumn() > 0) {
                    $skipped++;
                    continue;
                }
                $stmt = $db->prepare("INSERT INTO students (admission_number, first_name, last_name, gender, date_of_birth, class_id, stream, address, status, student_type, blood_group, religion, nationality, medical_info, admission_date) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
                $stmt->execute([
                    $adm, $first, $last,
                    dio_or_null($gender),
                    dio_or_null($dob),
                    $class_id !== '' ? (int) $class_id : null,
                    dio_or_null($stream),
                    dio_or_null($address),
                    $status,
                    $type !== '' ? $type : 'Day Scholar',
                    dio_or_null($blood),
                    dio_or_null($religion),
                    $national !== '' ? $national : 'Kenyan',
                    dio_or_null($medical),
                ]);
                $inserted++;
            }
            break;

        /* ─────────────── Classes ─────────────── */
        case 'classes':
            foreach ($keyed as $i => $row) {
                $line    = $i + 2;
                $name    = dio_get($row, ['class_name', 'class', 'name']);
                $grade   = dio_get($row, ['grade_level', 'grade', 'level']);
                $stream  = dio_get($row, ['stream_name', 'stream', 'section']);
                $cap     = dio_get($row, ['capacity', 'class_capacity']);
                $year    = dio_get($row, ['academic_year', 'year']);
                $teacher = dio_get($row, ['class_teacher_id', 'teacher_id']);
                $cbc     = dio_get($row, ['is_cbc', 'cbc']);

                if ($name === '') {
                    $errors[] = "Row $line: class name is required.";
                    continue;
                }
                $stmt = $db->prepare("SELECT COUNT(*) FROM classes WHERE class_name = ?");
                $stmt->execute([$name]);
                if ((int) $stmt->fetchColumn() > 0) {
                    $skipped++;
                    continue;
                }
                $cbc_val = dio_bool($cbc, true);
                $stmt = $db->prepare("INSERT INTO classes (class_name, grade_level, stream_name, capacity, academic_year, class_teacher_id, is_cbc) VALUES (?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([
                    $name,
                    dio_or_null($grade),
                    dio_or_null($stream),
                    $cap !== '' ? (int) $cap : 40,
                    dio_or_null($year),
                    $teacher !== '' ? (int) $teacher : null,
                    $cbc_val,
                ]);
                $inserted++;
            }
            break;

        /* ─────────────── Subjects ─────────────── */
        case 'subjects':
            foreach ($keyed as $i => $row) {
                $line    = $i + 2;
                $name    = dio_get($row, ['subject_name', 'subject', 'name']);
                $code    = dio_get($row, ['subject_code', 'code']);
                $desc    = dio_get($row, ['description', 'details']);
                $pass    = dio_get($row, ['pass_mark', 'passmark']);
                $total   = dio_get($row, ['total_marks', 'total']);
                $core    = dio_get($row, ['is_core', 'core', 'core_subject', 'type']);

                if ($name === '') {
                    $errors[] = "Row $line: subject name is required.";
                    continue;
                }
                if ($code !== '') {
                    $stmt = $db->prepare("SELECT COUNT(*) FROM subjects WHERE subject_code = ?");
                    $stmt->execute([$code]);
                } else {
                    $stmt = $db->prepare("SELECT COUNT(*) FROM subjects WHERE subject_name = ?");
                    $stmt->execute([$name]);
                }
                if ((int) $stmt->fetchColumn() > 0) {
                    $skipped++;
                    continue;
                }
                $core_val = dio_bool($core, true);
                $stmt = $db->prepare("INSERT INTO subjects (subject_name, subject_code, pass_mark, total_marks, description, is_core) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt->execute([
                    $name,
                    dio_or_null($code),
                    $pass !== '' ? (int) $pass : 40,
                    $total !== '' ? (int) $total : 100,
                    dio_or_null($desc),
                    $core_val,
                ]);
                $inserted++;
            }
            break;

        default:
            echo json_encode(['success' => false, 'error' => 'Unknown dataset: ' . $dataset]);
            exit;
    }
} catch (Throwable $e) {
    echo json_encode(['success' => false, 'error' => 'Import failed: ' . $e->getMessage()]);
    exit;
}

echo json_encode([
    'success'  => true,
    'inserted' => $inserted,
    'skipped'  => $skipped,
    'errors'   => array_slice($errors, 0, 25),
]);
