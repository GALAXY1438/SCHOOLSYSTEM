<?php
/**
 * First-run installer for fresh school databases (PostgreSQL).
 *
 * The schema template in install/schema.sql is a schema-only dump of the
 * reference database, so new schools start with the full table set and no
 * pupil, parent or finance data.
 */

function installer_lock_path(): string
{
    return __DIR__ . '/../config/install.lock';
}

function installer_is_installed(): bool
{
    return is_file(installer_lock_path());
}

function installer_schema_path(): string
{
    return __DIR__ . '/../install/schema.sql';
}

function installer_table_count(): int
{
    $sql = @file_get_contents(installer_schema_path());
    return $sql === false ? 0 : preg_match_all('/^CREATE TABLE /m', $sql);
}

/**
 * @param array{host:string,port:string,name:string,user:string,pass:string} $cfg
 */
function installer_pdo(array $cfg): PDO
{
    $dsn = 'pgsql:host=' . $cfg['host'] . ';port=' . $cfg['port'] . ';dbname=' . $cfg['name'];
    $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    return $pdo;
}

/**
 * Create the target database if it does not exist yet.
 *
 * A brand-new school starts from an empty database, so the wizard is allowed to
 * create it automatically (connecting via the maintenance "postgres" database).
 * Returns true when the database is ready to be used.
 *
 * @param array{host:string,port:string,name:string,user:string,pass:string} $cfg
 */
function installer_ensure_database(array $cfg): bool
{
    $name = (string)$cfg['name'];
    // The database name is used as an SQL identifier, so restrict it strictly.
    if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) {
        return false;
    }
    try {
        $admin = new PDO(
            'pgsql:host=' . $cfg['host'] . ';port=' . $cfg['port'] . ';dbname=postgres',
            $cfg['user'],
            $cfg['pass'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );
        $exists = $admin->query(
            'SELECT 1 FROM pg_database WHERE datname = ' . $admin->quote($name)
        )->fetchColumn();
        if (!$exists) {
            $admin->exec('CREATE DATABASE "' . $name . '"');
        }
        return true;
    } catch (Throwable $e) {
        return false;
    }
}

function installer_database_state(PDO $pdo): array
{
    $tables = (int)$pdo->query(
        "SELECT count(*) FROM information_schema.tables WHERE table_schema = 'public'"
    )->fetchColumn();
    $hasSchoolSettings = (bool)$pdo->query(
        "SELECT 1 FROM information_schema.tables WHERE table_schema = 'public' AND table_name = 'school_settings'"
    )->fetchColumn();
    return ['tables' => $tables, 'has_school_settings' => $hasSchoolSettings];
}

function installer_write_lock(array $meta = []): bool
{
    $payload = array_merge([
        'installed_at' => date('c'),
        'app' => 'school-management-system',
    ], $meta);
    $dir = dirname(installer_lock_path());
    if (!is_dir($dir)) {
        return false;
    }
    return file_put_contents(installer_lock_path(), json_encode($payload, JSON_PRETTY_PRINT)) !== false;
}

/**
 * Seeded rows use explicit ids, which leaves identity sequences at their
 * starting value. Advance every public identity sequence past the current
 * max id so the first INSERT after install does not collide.
 */
function installer_sync_sequences(PDO $pdo): void
{
    $tables = $pdo->query(
        "SELECT c.relname
         FROM pg_class c
         JOIN pg_namespace n ON n.oid = c.relnamespace
         WHERE n.nspname = 'public' AND c.relkind = 'r'
           AND EXISTS (
               SELECT 1 FROM pg_attribute a
               WHERE a.attrelid = c.oid AND a.attname = 'id' AND a.attidentity <> ''
           )"
    )->fetchAll(PDO::FETCH_COLUMN);

    foreach ($tables as $table) {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $table)) {
            continue;
        }
        $pdo->exec(
            'SELECT setval(pg_get_serial_sequence(\'"' . $table . '"\', \'id\'), '
            . 'GREATEST((SELECT COALESCE(MAX(id), 1) FROM "' . $table . '"), 1))'
        );
    }
}

/**
 * Run the full install inside one transaction: schema, reference data,
 * school profile, academic year/terms and the first administrator.
 */
function installer_run(PDO $pdo, array $data): void
{
    $schemaFile = installer_schema_path();
    $schema = @file_get_contents($schemaFile);
    if ($schema === false || trim($schema) === '') {
        throw new RuntimeException('Schema template install/schema.sql is missing or empty.');
    }

    $pdo->beginTransaction();
    try {
        $pdo->exec($schema);

        // The dump clears search_path; restore it for the seed statements.
        $pdo->exec('SET search_path TO public');

        installer_seed_school($pdo, $data);
        installer_apply_license($pdo, $data);
        installer_seed_academic($pdo, $data);
        installer_seed_reference($pdo);
        installer_seed_admin($pdo, $data);
        installer_sync_sequences($pdo);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function installer_seed_school(PDO $pdo, array $data): void
{
    $school = $data['school'];
    $pay = $data['payment'];
    $stmt = $pdo->prepare(
        'INSERT INTO school_settings (
            id, school_name, school_motto, school_email, school_phone, school_address,
            school_website, academic_year, current_term, currency,
            payment_paybill, payment_account_number, payment_till_number, payment_instructions,
            bank_name, bank_account_number, bank_account_name, bank_branch, bank_swift_code,
            bank_instructions, is_activated, subscription_active
         ) VALUES (
            1, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 0
         )'
    );
    $stmt->execute([
        $school['name'],
        $school['motto'] !== '' ? $school['motto'] : null,
        $school['email'] !== '' ? $school['email'] : null,
        $school['phone'] !== '' ? $school['phone'] : null,
        $school['address'] !== '' ? $school['address'] : null,
        $school['website'] !== '' ? $school['website'] : null,
        $data['academic']['year'],
        'Term ' . (int)$data['academic']['current_term'],
        $data['academic']['currency'],
        $pay['paybill'] !== '' ? $pay['paybill'] : null,
        $pay['account'] !== '' ? $pay['account'] : null,
        $pay['till'] !== '' ? $pay['till'] : null,
        $pay['instructions'] !== '' ? $pay['instructions'] : null,
        $pay['bank_name'] !== '' ? $pay['bank_name'] : null,
        $pay['bank_account_number'] !== '' ? $pay['bank_account_number'] : null,
        $pay['bank_account_name'] !== '' ? $pay['bank_account_name'] : null,
        $pay['bank_branch'] !== '' ? $pay['bank_branch'] : null,
        $pay['bank_swift_code'] !== '' ? $pay['bank_swift_code'] : null,
        $pay['bank_instructions'] !== '' ? $pay['bank_instructions'] : null,
    ]);
}

/**
 * Activate the freshly created school with the license key supplied in the
 * wizard. The key has already been validated offline against the school name
 * before the install runs, so here we only persist it.
 */
function installer_apply_license(PDO $pdo, array $data): void
{
    $key = (string)($data['license']['key'] ?? '');
    $expiry = (string)($data['license']['expiry'] ?? '');
    if ($key === '' || $expiry === '') {
        return;
    }
    $stmt = $pdo->prepare(
        'UPDATE school_settings
            SET is_activated = 1,
                activated_at = NOW(),
                activation_key = ?,
                activation_expiry = ?,
                subscription_active = 1,
                subscription_expiry = ?
          WHERE id = 1'
    );
    $stmt->execute([$key, $expiry, $expiry]);
}

function installer_seed_academic(PDO $pdo, array $data): void
{
    $year = $data['academic']['year'];
    $yearStart = $year . '-01-01';
    $yearEnd = $year . '-12-31';

    $stmt = $pdo->prepare(
        'INSERT INTO academic_years (id, year_name, start_date, end_date, is_current)
         VALUES (1, ?, ?, ?, 1)'
    );
    $stmt->execute([$year, $yearStart, $yearEnd]);

    $termStmt = $pdo->prepare(
        'INSERT INTO terms (id, academic_year_id, term_number, term_name, start_date, end_date, is_current)
         VALUES (?, 1, ?, ?, ?, ?, ?)'
    );
    foreach ($data['academic']['terms'] as $i => $term) {
        $termStmt->execute([
            $i + 1,
            $i + 1,
            'Term ' . ($i + 1),
            $term['start'],
            $term['end'],
            ((int)$data['academic']['current_term'] === $i + 1) ? 1 : 0,
        ]);
    }
}

function installer_seed_reference(PDO $pdo): void
{
    $pdo->prepare("INSERT INTO roles (id, role_name, description, is_system_role) VALUES (1, 'Super Admin', 'Full system access with all permissions', 1)")->execute();

    $permissions = [
        ['View Finance Dashboard', 'finance.view', 'Finance'],
        ['Manage Fee Structures', 'finance.fee_structures', 'Finance'],
        ['Record Payments', 'finance.record_payments', 'Finance'],
        ['View Student Balances', 'finance.view_balances', 'Finance'],
        ['Manage Discounts', 'finance.manage_discounts', 'Finance'],
        ['M-Pesa Integration', 'finance.mpesa', 'Finance'],
        ['Print Receipts', 'finance.print_receipts', 'Finance'],
        ['View Staff', 'hr.view_staff', 'HR'],
        ['Add Staff', 'hr.add_staff', 'HR'],
        ['Edit Staff', 'hr.edit_staff', 'HR'],
        ['Delete Staff', 'hr.delete_staff', 'HR'],
        ['Manage Payroll', 'hr.payroll', 'HR'],
        ['View Attendance', 'hr.view_attendance', 'HR'],
        ['View Students', 'students.view', 'Students'],
        ['Add Students', 'students.add', 'Students'],
        ['Edit Students', 'students.edit', 'Students'],
        ['Delete Students', 'students.delete', 'Students'],
        ['Manage Classes', 'students.manage_classes', 'Students'],
        ['View Exams', 'exams.view', 'Exams'],
        ['Create Exams', 'exams.create', 'Exams'],
        ['Enter Results', 'exams.enter_results', 'Exams'],
        ['Print Reports', 'exams.print_reports', 'Exams'],
        ['Manage Subjects', 'academic.subjects', 'Academic'],
        ['Manage Grades', 'academic.grades', 'Academic'],
        ['Academic Settings', 'academic.settings', 'Academic'],
        ['User Management', 'system.users', 'System'],
        ['Role Management', 'system.roles', 'System'],
        ['System Settings', 'system.settings', 'System'],
        ['View Reports', 'system.reports', 'System'],
        ['Backup Database', 'system.backup', 'System'],
    ];
    $permStmt = $pdo->prepare('INSERT INTO permissions (id, permission_name, permission_key, module) VALUES (?, ?, ?, ?)');
    $linkStmt = $pdo->prepare('INSERT INTO role_permissions (id, role_id, permission_id) VALUES (?, 1, ?)');
    foreach ($permissions as $i => [$name, $key, $module]) {
        $id = $i + 1;
        $permStmt->execute([$id, $name, $key, $module]);
        $linkStmt->execute([$id, $id]);
    }

    $gradeScale = [
        ['EE1', 'Exceeding Expectations', 90.00, 100.00, 7.0, 'Exceptional mastery', 1],
        ['EE2', 'Exceeding Expectations', 75.00, 89.99, 6.5, 'Exceeding expectations', 2],
        ['ME1', 'Meeting Expectations', 58.00, 74.99, 6.0, 'Meeting expectations', 3],
        ['ME2', 'Meeting Expectations', 41.00, 57.99, 5.0, 'Meeting expectations', 4],
        ['AE1', 'Approaching Expectations', 31.00, 40.99, 4.0, 'Approaching expectations', 5],
        ['AE2', 'Approaching Expectations', 21.00, 30.99, 3.0, 'Approaching expectations', 6],
        ['BE1', 'Below Expectations', 11.00, 20.99, 2.0, 'Below expectations', 7],
        ['BE2', 'Below Expectations', 0.00, 10.99, 1.0, 'Needs support', 8],
    ];
    $gsStmt = $pdo->prepare(
        'INSERT INTO grade_scale (id, grade_code, grade_name, min_percentage, max_percentage, grade_point, description, display_order)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($gradeScale as $i => $row) {
        $gsStmt->execute([$i + 1, ...$row]);
    }

    $gradeStmt = $pdo->prepare(
        'INSERT INTO cbc_grades (id, grade_name, grade_number, description, is_active) VALUES (?, ?, ?, NULL, 1)'
    );
    for ($n = 1; $n <= 9; $n++) {
        $gradeStmt->execute([$n, 'Grade ' . $n, $n]);
    }

    $components = [
        ['Tuition Fee', 'tuition_fee', 'Main academic instruction fees', 1, 1],
        ['Transport Fee', 'transport_fee', 'School bus and transportation services', 0, 3],
        ['Lunch Fee', 'lunch_fee', 'Midday meal for day scholars', 0, 4],
        ['Activity Fee', 'activity_fee', 'Co-curricular activities and sports', 0, 5],
        ['Exam Fee', 'exam_fee', 'Examination and assessment costs', 0, 6],
        ['Other Fees', 'other_fees', 'Miscellaneous fees', 0, 8],
    ];
    $fcStmt = $pdo->prepare(
        'INSERT INTO fee_component_types (id, component_name, component_key, description, is_required, is_active, display_order)
         VALUES (?, ?, ?, ?, ?, 1, ?)'
    );
    foreach ($components as $i => [$name, $key, $desc, $required, $order]) {
        $fcStmt->execute([$i + 1, $name, $key, $desc, $required, $order]);
    }
}

function installer_seed_admin(PDO $pdo, array $data): void
{
    $admin = $data['admin'];
    $stmt = $pdo->prepare(
        "INSERT INTO users (id, username, email, password, full_name, role, status)
         VALUES (1, ?, ?, ?, ?, 'super_admin', 'active')"
    );
    $stmt->execute([
        $admin['username'],
        $admin['email'],
        password_hash($admin['password'], PASSWORD_DEFAULT),
        $admin['full_name'],
    ]);
}
