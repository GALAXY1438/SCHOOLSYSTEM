<?php
/**
 * Payroll core — schema, settings, statutory configuration and the payroll
 * computation engine shared by every payroll module page.
 *
 * Flat-file architecture; works on PostgreSQL (PgCompatPdo) and MySQL.
 */

if (!function_exists('payroll_driver')) {

/* ------------------------------------------------------------------ driver */

function payroll_driver(): string
{
    return (defined('DB_DRIVER') && strtolower((string)DB_DRIVER) === 'mysql') ? 'mysql' : 'pgsql';
}

function payroll_pk(): string
{
    return payroll_driver() === 'mysql' ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'SERIAL PRIMARY KEY';
}

/* ------------------------------------------------------------------ schema */

/**
 * Create every payroll table (idempotent) and add any missing columns to the
 * pre-existing `payroll` table.
 */
function payroll_schema($db): void
{
    $pk = payroll_pk();

    $tables = [
        "CREATE TABLE IF NOT EXISTS payroll_employee (
            id $pk,
            staff_id INTEGER NOT NULL,
            employment_type VARCHAR(30) DEFAULT 'permanent',
            employment_status VARCHAR(30) DEFAULT 'active',
            employment_date DATE,
            kra_pin VARCHAR(40),
            nssf_no VARCHAR(40),
            shif_no VARCHAR(40),
            bank_name VARCHAR(80),
            bank_branch VARCHAR(80),
            bank_account VARCHAR(50),
            salary_scale VARCHAR(50),
            hourly_rate NUMERIC(12,2) DEFAULT 0,
            payment_method VARCHAR(40) DEFAULT 'bank',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT uniq_payroll_employee UNIQUE (staff_id)
        )",
        "CREATE TABLE IF NOT EXISTS payroll_salary (
            id $pk,
            staff_id INTEGER NOT NULL,
            basic_salary NUMERIC(12,2) DEFAULT 0,
            house_allowance NUMERIC(12,2) DEFAULT 0,
            transport_allowance NUMERIC(12,2) DEFAULT 0,
            medical_allowance NUMERIC(12,2) DEFAULT 0,
            other_allowance NUMERIC(12,2) DEFAULT 0,
            effective_date DATE,
            reason VARCHAR(120),
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )",
        "CREATE TABLE IF NOT EXISTS payroll_allowance_types (
            id $pk,
            name VARCHAR(80) NOT NULL,
            code VARCHAR(40),
            calc_type VARCHAR(20) DEFAULT 'fixed',
            amount NUMERIC(12,2) DEFAULT 0,
            taxable SMALLINT DEFAULT 1,
            auto_apply SMALLINT DEFAULT 0,
            enabled SMALLINT DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )",
        "CREATE TABLE IF NOT EXISTS payroll_deduction_types (
            id $pk,
            name VARCHAR(80) NOT NULL,
            code VARCHAR(40),
            calc_type VARCHAR(20) DEFAULT 'fixed',
            amount NUMERIC(12,2) DEFAULT 0,
            base VARCHAR(20) DEFAULT 'gross',
            auto_apply SMALLINT DEFAULT 0,
            enabled SMALLINT DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )",
        "CREATE TABLE IF NOT EXISTS payroll_tax_bands (
            id $pk,
            band_min NUMERIC(14,2) DEFAULT 0,
            band_max NUMERIC(14,2),
            rate NUMERIC(6,3) DEFAULT 0,
            sort_order INTEGER DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )",
        "CREATE TABLE IF NOT EXISTS payroll_statutory (
            id $pk,
            name VARCHAR(80) NOT NULL,
            code VARCHAR(40),
            calc_type VARCHAR(20) DEFAULT 'percent',
            rate NUMERIC(6,3) DEFAULT 0,
            amount NUMERIC(12,2) DEFAULT 0,
            base VARCHAR(20) DEFAULT 'gross',
            min_amount NUMERIC(12,2) DEFAULT 0,
            enabled SMALLINT DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )",
        "CREATE TABLE IF NOT EXISTS payroll_loans (
            id $pk,
            staff_id INTEGER NOT NULL,
            loan_type VARCHAR(20) DEFAULT 'loan',
            principal NUMERIC(12,2) DEFAULT 0,
            balance NUMERIC(12,2) DEFAULT 0,
            monthly_deduction NUMERIC(12,2) DEFAULT 0,
            status VARCHAR(20) DEFAULT 'active',
            issued_date DATE,
            notes VARCHAR(200),
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )",
        "CREATE TABLE IF NOT EXISTS payroll_attendance (
            id $pk,
            staff_id INTEGER NOT NULL,
            work_date DATE NOT NULL,
            status VARCHAR(20) DEFAULT 'present',
            hours_worked NUMERIC(6,2) DEFAULT 0,
            overtime_hours NUMERIC(6,2) DEFAULT 0,
            remarks VARCHAR(200),
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT uniq_payroll_attendance UNIQUE (staff_id, work_date)
        )",
        "CREATE TABLE IF NOT EXISTS payroll_leave (
            id $pk,
            staff_id INTEGER NOT NULL,
            leave_type VARCHAR(30) DEFAULT 'annual',
            start_date DATE NOT NULL,
            end_date DATE NOT NULL,
            days NUMERIC(6,1) DEFAULT 0,
            reason VARCHAR(200),
            status VARCHAR(20) DEFAULT 'pending',
            approved_by INTEGER,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )",
        "CREATE TABLE IF NOT EXISTS payroll_items (
            id $pk,
            payroll_id INTEGER NOT NULL,
            item_type VARCHAR(20) NOT NULL,
            name VARCHAR(80),
            amount NUMERIC(12,2) DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )",
        "CREATE TABLE IF NOT EXISTS payroll_payments (
            id $pk,
            payroll_id INTEGER,
            staff_id INTEGER NOT NULL,
            amount NUMERIC(12,2) DEFAULT 0,
            method VARCHAR(40),
            reference VARCHAR(80),
            paid_date DATE,
            status VARCHAR(20) DEFAULT 'paid',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )",
        "CREATE TABLE IF NOT EXISTS payroll_documents (
            id $pk,
            staff_id INTEGER NOT NULL,
            title VARCHAR(120),
            doc_type VARCHAR(40),
            file_name VARCHAR(200),
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )",
        "CREATE TABLE IF NOT EXISTS payroll_settings (
            setting_key VARCHAR(60) PRIMARY KEY,
            setting_value TEXT
        )",
    ];

    foreach ($tables as $sql) {
        try { $db->exec($sql); } catch (Throwable $e) { /* already exists */ }
    }

    // Extend the pre-existing `payroll` table with computation columns.
    $columns = [
        'gross_salary'     => 'NUMERIC(12,2) DEFAULT 0',
        'taxable_pay'      => 'NUMERIC(12,2) DEFAULT 0',
        'paye'             => 'NUMERIC(12,2) DEFAULT 0',
        'statutory_total'  => 'NUMERIC(12,2) DEFAULT 0',
        'loan_deduction'   => 'NUMERIC(12,2) DEFAULT 0',
        'other_deductions' => 'NUMERIC(12,2) DEFAULT 0',
        'overtime_pay'     => 'NUMERIC(12,2) DEFAULT 0',
        'total_allowances' => 'NUMERIC(12,2) DEFAULT 0',
        'total_deductions' => 'NUMERIC(12,2) DEFAULT 0',
        'attendance_days'  => 'NUMERIC(6,1) DEFAULT 0',
        'overtime_hours'   => 'NUMERIC(6,2) DEFAULT 0',
        'generated_by'     => 'INTEGER',
    ];
    foreach ($columns as $col => $type) {
        payroll_ensure_column($db, 'payroll', $col, $type);
    }
}

function payroll_ensure_column($db, string $table, string $column, string $type): void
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

/* ---------------------------------------------------------------- defaults */

function payroll_default_settings(): array
{
    return [
        'currency'             => 'KSH',
        'pay_day'              => '28',
        'working_days'         => '22',
        'hours_per_day'        => '8',
        'overtime_rate'        => '1.5',
        'personal_relief'      => '2400',
        'paye_enabled'         => '1',
        'nssf_enabled'         => '1',
        'nssf_rate'            => '6',
        'nssf_tier1'           => '8000',
        'nssf_tier2'           => '72000',
        'payslip_footer'       => 'This is a system generated payslip.',
        'tax_pin'              => '',
    ];
}

/** Seed configuration tables the very first time only. */
function payroll_seed_defaults($db): void
{
    try {
        // One-time marker: once set, defaults are NEVER re-created, so rows a
        // user deletes (e.g. all tax bands) stay deleted.
        $marker = $db->prepare("SELECT 1 FROM payroll_settings WHERE setting_key = '_seed_defaults_done'");
        $marker->execute();
        if ($marker->fetchColumn()) {
            return;
        }

        if (!(int)$db->query("SELECT COUNT(*) FROM payroll_settings")->fetchColumn()) {
            foreach (payroll_default_settings() as $k => $v) {
                $db->prepare("INSERT INTO payroll_settings (setting_key, setting_value) VALUES (?, ?)")
                   ->execute([$k, $v]);
            }
        }
        if (!(int)$db->query("SELECT COUNT(*) FROM payroll_tax_bands")->fetchColumn()) {
            $bands = [
                [0,      24000,  10.000],
                [24000,  32333,  25.000],
                [32333,  500000, 30.000],
                [500000, 800000, 32.500],
                [800000, null,   35.000],
            ];
            $i = 0;
            foreach ($bands as $b) {
                $db->prepare("INSERT INTO payroll_tax_bands (band_min, band_max, rate, sort_order) VALUES (?, ?, ?, ?)")
                   ->execute([$b[0], $b[1], $b[2], $i++]);
            }
        }
        if (!(int)$db->query("SELECT COUNT(*) FROM payroll_statutory")->fetchColumn()) {
            $rows = [
                ['SHIF',         'shif',         2.75, 'gross', 300],
                ['Housing Levy', 'housing_levy', 1.50, 'gross', 0],
                ['Pension',      'pension',      5.00, 'basic', 0],
            ];
            foreach ($rows as $r) {
                $db->prepare("INSERT INTO payroll_statutory (name, code, calc_type, rate, base, min_amount, enabled) VALUES (?, ?, 'percent', ?, ?, ?, 1)")
                   ->execute([$r[0], $r[1], $r[2], $r[3], $r[4]]);
            }
        }
        if (!(int)$db->query("SELECT COUNT(*) FROM payroll_allowance_types")->fetchColumn()) {
            $rows = [
                ['House Allowance',     'house',     'fixed', 0, 1],
                ['Transport Allowance', 'transport', 'fixed', 0, 1],
                ['Medical Allowance',   'medical',   'fixed', 0, 1],
                ['Overtime',            'overtime',  'fixed', 0, 1],
                ['Bonus',               'bonus',     'fixed', 0, 1],
            ];
            foreach ($rows as $r) {
                $db->prepare("INSERT INTO payroll_allowance_types (name, code, calc_type, amount, taxable, auto_apply, enabled) VALUES (?, ?, ?, ?, ?, 0, 1)")
                   ->execute([$r[0], $r[1], $r[2], $r[3], $r[4]]);
            }
        }
        if (!(int)$db->query("SELECT COUNT(*) FROM payroll_deduction_types")->fetchColumn()) {
            $rows = [
                ['Salary Advance',  'advance', 'fixed', 0, 'gross'],
                ['Loan Repayment',  'loan',    'fixed', 0, 'gross'],
            ];
            foreach ($rows as $r) {
                $db->prepare("INSERT INTO payroll_deduction_types (name, code, calc_type, amount, base, auto_apply, enabled) VALUES (?, ?, ?, ?, ?, 0, 1)")
                   ->execute([$r[0], $r[1], $r[2], $r[3], $r[4]]);
            }
        }

        // Mark seeding as done so deletions are permanent.
        $db->prepare("INSERT INTO payroll_settings (setting_key, setting_value) VALUES ('_seed_defaults_done', '1')")
           ->execute();
    } catch (Throwable $e) {
        // non-fatal
    }
}

/** One-shot bootstrap: schema + seed. Safe to call on every request. */
function payroll_bootstrap($db): void
{
    static $done = false;
    if ($done) { return; }
    payroll_schema($db);
    payroll_seed_defaults($db);
    $done = true;
}

/* ---------------------------------------------------------------- settings */

function payroll_settings($db): array
{
    static $cache = null;
    if ($cache !== null) { return $cache; }
    $cache = payroll_default_settings();
    try {
        foreach ($db->query("SELECT setting_key, setting_value FROM payroll_settings")->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $cache[$row['setting_key']] = $row['setting_value'];
        }
    } catch (Throwable $e) { /* defaults */ }
    return $cache;
}

function payroll_setting($db, string $key, $default = null)
{
    $s = payroll_settings($db);
    return array_key_exists($key, $s) ? $s[$key] : $default;
}

function payroll_set_setting($db, string $key, $value): bool
{
    try {
        $exists = $db->prepare("SELECT 1 FROM payroll_settings WHERE setting_key = ?");
        $exists->execute([$key]);
        if ($exists->fetchColumn()) {
            $db->prepare("UPDATE payroll_settings SET setting_value = ? WHERE setting_key = ?")->execute([$value, $key]);
        } else {
            $db->prepare("INSERT INTO payroll_settings (setting_key, setting_value) VALUES (?, ?)")->execute([$key, $value]);
        }
        return true;
    } catch (Throwable $e) {
        return false;
    }
}

/* ------------------------------------------------------------ config reads */

function payroll_tax_bands($db): array
{
    try {
        return $db->query("SELECT * FROM payroll_tax_bands ORDER BY band_min, sort_order")->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) { return []; }
}

function payroll_statutory_rows($db): array
{
    try {
        return $db->query("SELECT * FROM payroll_statutory ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) { return []; }
}

function payroll_allowance_types($db): array
{
    try {
        return $db->query("SELECT * FROM payroll_allowance_types ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) { return []; }
}

function payroll_deduction_types($db): array
{
    try {
        return $db->query("SELECT * FROM payroll_deduction_types ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) { return []; }
}

/* ------------------------------------------------------------- formatting */

function payroll_fmt($value): string
{
    return number_format((float)$value, 2);
}

function payroll_currency($value): string
{
    if (function_exists('formatCurrency')) {
        return formatCurrency((float)$value);
    }
    return 'KSH ' . number_format((float)$value, 2);
}

function payroll_month_bounds(string $period): array
{
    if (!preg_match('/^(\d{4})-(\d{2})$/', $period, $m)) {
        $period = date('Y-m');
        $m = [null, date('Y'), date('m')];
    }
    $start = sprintf('%04d-%02d-01', (int)$m[1], (int)$m[2]);
    $end = date('Y-m-t', strtotime($start));
    return [$start, $end];
}

/* --------------------------------------------------------------- employees */

/** Staff joined with their payroll profile (payroll_employee) and user record. */
function payroll_employee_list($db, array $opts = []): array
{
    $where = '';
    if (!empty($opts['active_only'])) {
        $where = "WHERE COALESCE(pe.employment_status, 'active') = 'active'";
    }
    try {
        return $db->query("
            SELECT s.id AS staff_id, s.staff_id AS code, s.department, s.\"position\" AS position,
                   s.salary, s.joining_date, s.user_id,
                   u.full_name, u.email, u.phone, u.status AS user_status,
                   pe.employment_type, pe.employment_status, pe.employment_date,
                   pe.kra_pin, pe.nssf_no, pe.shif_no, pe.bank_name, pe.bank_account,
                   pe.salary_scale, pe.hourly_rate, pe.payment_method
            FROM staff s
            JOIN users u ON u.id = s.user_id
            LEFT JOIN payroll_employee pe ON pe.staff_id = s.id
            $where
            ORDER BY u.full_name
        ")->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return [];
    }
}

function payroll_employee_get($db, int $staff_id): ?array
{
    try {
        $stmt = $db->prepare("
            SELECT s.id AS staff_id, s.staff_id AS code, s.department, s.\"position\" AS position,
                   s.salary, s.joining_date, s.user_id,
                   u.full_name, u.email, u.phone,
                   pe.employment_type, pe.employment_status, pe.employment_date,
                   pe.kra_pin, pe.nssf_no, pe.shif_no, pe.bank_name, pe.bank_branch,
                   pe.bank_account, pe.salary_scale, pe.hourly_rate, pe.payment_method
            FROM staff s
            JOIN users u ON u.id = s.user_id
            LEFT JOIN payroll_employee pe ON pe.staff_id = s.id
            WHERE s.id = ?
        ");
        $stmt->execute([$staff_id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    } catch (Throwable $e) {
        return null;
    }
}

/** Most recent salary structure row for a staff member. */
function payroll_latest_salary($db, int $staff_id): ?array
{
    try {
        $stmt = $db->prepare("SELECT * FROM payroll_salary WHERE staff_id = ? ORDER BY effective_date DESC NULLS LAST, id DESC LIMIT 1");
        $stmt->execute([$staff_id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    } catch (Throwable $e) {
        try {
            $stmt = $db->prepare("SELECT * FROM payroll_salary WHERE staff_id = ? ORDER BY id DESC LIMIT 1");
            $stmt->execute([$staff_id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return $row ?: null;
        } catch (Throwable $e2) { return null; }
    }
}

/** Effective earnings for an employee: latest salary structure, else staff.salary. */
function payroll_employee_earnings($db, array $emp): array
{
    $sal = payroll_latest_salary($db, (int)$emp['staff_id']);
    return [
        'basic'     => (float)($sal['basic_salary'] ?? $emp['salary'] ?? 0),
        'house'     => (float)($sal['house_allowance'] ?? 0),
        'transport' => (float)($sal['transport_allowance'] ?? 0),
        'medical'   => (float)($sal['medical_allowance'] ?? 0),
        'other'     => (float)($sal['other_allowance'] ?? 0),
        'hourly'    => (float)($emp['hourly_rate'] ?? 0),
    ];
}

/* ----------------------------------------------------- attendance & loans */

function payroll_attendance_summary($db, int $staff_id, string $start, string $end): array
{
    $out = ['present' => 0, 'absent' => 0, 'late' => 0, 'leave' => 0, 'half_day' => 0, 'hours' => 0.0, 'overtime' => 0.0];
    try {
        $stmt = $db->prepare("
            SELECT status, COUNT(*) AS cnt, COALESCE(SUM(hours_worked),0) AS hrs, COALESCE(SUM(overtime_hours),0) AS ot
            FROM payroll_attendance
            WHERE staff_id = ? AND work_date BETWEEN ? AND ?
            GROUP BY status
        ");
        $stmt->execute([$staff_id, $start, $end]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $st = $r['status'];
            if (isset($out[$st])) { $out[$st] += (int)$r['cnt']; }
            $out['hours'] += (float)$r['hrs'];
            $out['overtime'] += (float)$r['ot'];
        }
    } catch (Throwable $e) { /* none */ }
    $out['days'] = $out['present'] + $out['late'] + $out['half_day'];
    return $out;
}

function payroll_active_loans($db, int $staff_id): array
{
    try {
        $stmt = $db->prepare("SELECT * FROM payroll_loans WHERE staff_id = ? AND status = 'active' AND balance > 0 ORDER BY id");
        $stmt->execute([$staff_id]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) { return []; }
}

/* ----------------------------------------------------------------- engine */

/** Progressive PAYE from configured bands, less personal relief. */
function payroll_calc_paye(float $taxable, array $bands, float $relief = 0): float
{
    if ($taxable <= 0) { return 0.0; }
    $tax = 0.0;
    foreach ($bands as $b) {
        $lower = (float)$b['band_min'];
        $upper = ($b['band_max'] === null || $b['band_max'] === '') ? INF : (float)$b['band_max'];
        $rate  = (float)$b['rate'] / 100;
        if ($taxable <= $lower) { continue; }
        $portion = min($taxable, $upper) - $lower;
        if ($portion > 0) { $tax += $portion * $rate; }
    }
    $tax -= $relief;
    return $tax > 0 ? round($tax, 2) : 0.0;
}

/** NSSF Tier I + Tier II using configured rate and caps. */
function payroll_calc_nssf(float $gross, array $cfg): float
{
    if (empty($cfg['nssf_enabled']) || (string)$cfg['nssf_enabled'] === '0') { return 0.0; }
    $rate  = (float)($cfg['nssf_rate'] ?? 6) / 100;
    $tier1 = (float)($cfg['nssf_tier1'] ?? 8000);
    $tier2 = (float)($cfg['nssf_tier2'] ?? 72000);
    $t1 = $rate * min($gross, $tier1);
    $t2 = $rate * max(0, min($gross, $tier2) - $tier1);
    return round($t1 + $t2, 2);
}

/**
 * Compute a full payslip breakdown for one employee for a period.
 *
 * @param array $emp    Row from payroll_employee_get()/list().
 * @param array $manual Optional overrides: allowances[], deductions[], overtime_hours, bonus,
 *                      attendance['days'|'overtime'].
 */
function payroll_compute($db, array $emp, array $manual = []): array
{
    $cfg    = payroll_settings($db);
    $bands  = payroll_tax_bands($db);
    $earn   = payroll_employee_earnings($db, $emp);
    $staff  = (int)$emp['staff_id'];

    // Allowances
    $allowances = [
        'House Allowance'     => (float)($manual['allowances']['house'] ?? $earn['house']),
        'Transport Allowance' => (float)($manual['allowances']['transport'] ?? $earn['transport']),
        'Medical Allowance'   => (float)($manual['allowances']['medical'] ?? $earn['medical']),
        'Other Allowance'     => (float)($manual['allowances']['other'] ?? $earn['other']),
    ];

    // Auto-applied allowance types configured by HR
    foreach (payroll_allowance_types($db) as $t) {
        if (empty($t['enabled']) || empty($t['auto_apply'])) { continue; }
        $allowances[$t['name']] = ($t['calc_type'] === 'percent')
            ? round($earn['basic'] * (float)$t['amount'] / 100, 2)
            : (float)$t['amount'];
    }

    // Overtime
    $otHours = (float)($manual['overtime_hours'] ?? 0);
    if ($otHours <= 0 && isset($manual['attendance']['overtime'])) {
        $otHours = (float)$manual['attendance']['overtime'];
    }
    $hourly = $earn['hourly'] > 0
        ? $earn['hourly']
        : ($earn['basic'] / max(1, (float)($cfg['working_days'] ?? 22) * (float)($cfg['hours_per_day'] ?? 8)));
    $overtimePay = round($otHours * $hourly * (float)($cfg['overtime_rate'] ?? 1.5), 2);

    $bonus        = (float)($manual['bonus'] ?? 0);
    $basic        = $earn['basic'];
    $totalAllow   = array_sum($allowances) + $bonus;
    $gross        = $basic + $totalAllow + $overtimePay;
    $taxable      = $gross; // allowances treated as taxable

    // PAYE
    $relief = (float)($cfg['personal_relief'] ?? 2400);
    $paye   = ((string)($cfg['paye_enabled'] ?? '1') === '1')
        ? payroll_calc_paye($taxable, $bands, $relief) : 0.0;

    // Statutory deductions (configurable percentages/fixed)
    $statutory = [];
    foreach (payroll_statutory_rows($db) as $s) {
        if (empty($s['enabled'])) { continue; }
        $baseVal = ($s['base'] === 'basic') ? $basic : $gross;
        $amt = ($s['calc_type'] === 'fixed')
            ? (float)$s['amount']
            : round($baseVal * (float)$s['rate'] / 100, 2);
        if ((float)$s['min_amount'] > 0 && $amt < (float)$s['min_amount']) {
            $amt = (float)$s['min_amount'];
        }
        if ($amt > 0) { $statutory[$s['name']] = $amt; }
    }

    $nssf = payroll_calc_nssf($gross, $cfg);
    $statutoryTotal = array_sum($statutory) + $nssf;

    // Other deductions (auto-applied types)
    $other = [];
    foreach (payroll_deduction_types($db) as $t) {
        if (empty($t['enabled']) || empty($t['auto_apply'])) { continue; }
        $baseVal = ($t['base'] === 'basic') ? $basic : $gross;
        $other[$t['name']] = ($t['calc_type'] === 'percent')
            ? round($baseVal * (float)$t['amount'] / 100, 2)
            : (float)$t['amount'];
    }
    if (!empty($manual['deductions'])) {
        foreach ($manual['deductions'] as $name => $amt) { $other[$name] = (float)$amt; }
    }

    // Loans / advances
    $loanDeduction = 0.0;
    $loanItems = [];
    foreach (payroll_active_loans($db, $staff) as $ln) {
        $due = min((float)$ln['monthly_deduction'], (float)$ln['balance']);
        if ($due > 0) {
            $loanDeduction += $due;
            $loanItems[] = ['name' => $ln['loan_type'] === 'advance' ? 'Salary Advance' : 'Loan Repayment', 'amount' => round($due, 2), 'loan_id' => (int)$ln['id']];
        }
    }

    $totalDed = $paye + $statutoryTotal + array_sum($other) + $loanDeduction;
    $net      = round($gross - $totalDed, 2);

    // Line items
    $items = [];
    foreach ($allowances as $n => $v) { if ($v != 0) { $items[] = ['type' => 'allowance', 'name' => $n, 'amount' => round((float)$v, 2)]; } }
    if ($overtimePay != 0) { $items[] = ['type' => 'allowance', 'name' => 'Overtime', 'amount' => $overtimePay]; }
    if ($bonus != 0) { $items[] = ['type' => 'allowance', 'name' => 'Bonus', 'amount' => round($bonus, 2)]; }
    if ($paye != 0) { $items[] = ['type' => 'deduction', 'name' => 'PAYE', 'amount' => round($paye, 2)]; }
    foreach ($statutory as $n => $v) { $items[] = ['type' => 'statutory', 'name' => $n, 'amount' => round((float)$v, 2)]; }
    if ($nssf != 0) { $items[] = ['type' => 'statutory', 'name' => 'NSSF', 'amount' => $nssf]; }
    foreach ($other as $n => $v) { if ($v != 0) { $items[] = ['type' => 'deduction', 'name' => $n, 'amount' => round((float)$v, 2)]; } }
    foreach ($loanItems as $li) { $items[] = ['type' => 'deduction', 'name' => $li['name'], 'amount' => $li['amount']]; }

    return [
        'basic'            => round($basic, 2),
        'allowances'       => array_map(fn($v) => round((float)$v, 2), $allowances),
        'total_allowances' => round($totalAllow, 2),
        'overtime_hours'   => round($otHours, 2),
        'overtime_pay'     => $overtimePay,
        'bonus'            => round($bonus, 2),
        'gross'            => round($gross, 2),
        'taxable'          => round($taxable, 2),
        'paye'             => $paye,
        'statutory'        => array_map(fn($v) => round((float)$v, 2), $statutory),
        'nssf'             => $nssf,
        'statutory_total'  => round($statutoryTotal, 2),
        'other'            => array_map(fn($v) => round((float)$v, 2), $other),
        'other_total'      => round(array_sum($other), 2),
        'loan_deduction'   => round($loanDeduction, 2),
        'loan_items'       => $loanItems,
        'total_deductions' => round($totalDed, 2),
        'net'              => $net,
        'items'            => $items,
    ];
}

/* ---------------------------------------------------------------- payslips */

function payroll_payslip_data($db, int $payroll_id): ?array
{
    try {
        $stmt = $db->prepare("
            SELECT p.*, s.staff_id AS code, s.department, s.\"position\" AS position,
                   u.full_name, u.email, u.phone,
                   pe.kra_pin, pe.nssf_no, pe.shif_no, pe.bank_name, pe.bank_account, pe.payment_method
            FROM payroll p
            JOIN staff s ON s.id = p.staff_id
            JOIN users u ON u.id = s.user_id
            LEFT JOIN payroll_employee pe ON pe.staff_id = s.id
            WHERE p.id = ?
        ");
        $stmt->execute([$payroll_id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) { return null; }
        $items = $db->prepare("SELECT * FROM payroll_items WHERE payroll_id = ? ORDER BY item_type, id");
        $items->execute([$payroll_id]);
        $row['items'] = $items->fetchAll(PDO::FETCH_ASSOC);
        return $row;
    } catch (Throwable $e) {
        return null;
    }
}

/** Shared CSS for printed payslips. */
function payroll_payslip_css(): string
{
    return '<style>
  * { box-sizing: border-box; }
  body { font-family: Arial, Helvetica, sans-serif; color: #111; margin: 24px; }
  .ps { max-width: 760px; margin: 0 auto 18px; border: 1px solid #111; padding: 22px; page-break-after: always; }
  .ps:last-child { page-break-after: auto; }
  h1 { font-size: 18px; margin: 0; }
  .sub { font-size: 12px; color: #555; }
  .head { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #111; padding-bottom: 10px; margin-bottom: 14px; }
  .meta { display: grid; grid-template-columns: 1fr 1fr; gap: 4px 24px; font-size: 12.5px; margin-bottom: 14px; }
  .meta div { display: flex; justify-content: space-between; border-bottom: 1px dotted #ccc; padding: 3px 0; }
  .meta b { font-weight: 600; }
  table { width: 100%; border-collapse: collapse; font-size: 12.5px; }
  th, td { border: 1px solid #ccc; padding: 6px 8px; text-align: left; }
  th { background: #f0f0f0; font-size: 11px; text-transform: uppercase; letter-spacing: .4px; }
  td.r, th.r { text-align: right; }
  .tot { display: flex; justify-content: space-between; margin-top: 12px; padding: 10px 12px; border: 2px solid #111; font-weight: 700; font-size: 15px; }
  .foot { margin-top: 14px; font-size: 10.5px; color: #777; text-align: center; }
  @media print { body { margin: 0; } .ps { border: none; } .no-print { display: none; } }
</style>';
}

/** Markup for a single payslip card (no <html>/<style> chrome). */
function payroll_payslip_block(array $d, array $school): string
{
    $e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    $schoolName  = $e($school['school_name'] ?? 'School');
    $start       = $d['period_start'] ?? date('Y-m-01');
    $periodLabel = date('F Y', strtotime((string)$start));

    $allowItems = [];
    $dedItems   = [];
    foreach ($d['items'] as $it) {
        if ($it['item_type'] === 'allowance') { $allowItems[] = $it; } else { $dedItems[] = $it; }
    }

    $rows = '';
    $max = max(count($allowItems), count($dedItems));
    for ($i = 0; $i < $max; $i++) {
        $a  = $allowItems[$i] ?? null;
        $dd = $dedItems[$i] ?? null;
        $rows .= '<tr>'
            . '<td>' . ($a ? $e($a['name']) : '') . '</td>'
            . '<td class="r">' . ($a ? payroll_fmt($a['amount']) : '') . '</td>'
            . '<td>' . ($dd ? $e($dd['name']) : '') . '</td>'
            . '<td class="r">' . ($dd ? payroll_fmt($dd['amount']) : '') . '</td>'
            . '</tr>';
    }

    return '<div class="ps">
  <div class="head">
    <div><h1>' . $schoolName . '</h1><div class="sub">' . $e($school['address'] ?? '') . '</div></div>
    <div style="text-align:right"><h1>PAYSLIP</h1><div class="sub">' . $e($periodLabel) . '</div></div>
  </div>
  <div class="meta">
    <div><span>Employee</span><b>' . $e($d['full_name']) . '</b></div>
    <div><span>Staff ID</span><b>' . $e($d['code']) . '</b></div>
    <div><span>Department</span><b>' . $e($d['department'] ?: '-') . '</b></div>
    <div><span>Position</span><b>' . $e($d['position'] ?: '-') . '</b></div>
    <div><span>KRA PIN</span><b>' . $e($d['kra_pin'] ?? '-') . '</b></div>
    <div><span>NSSF No</span><b>' . $e($d['nssf_no'] ?? '-') . '</b></div>
    <div><span>SHIF No</span><b>' . $e($d['shif_no'] ?? '-') . '</b></div>
    <div><span>Bank</span><b>' . $e($d['bank_name'] ?? '-') . ' ' . $e($d['bank_account'] ?? '') . '</b></div>
  </div>
  <table>
    <thead><tr><th>Earnings</th><th class="r">Amount</th><th>Deductions</th><th class="r">Amount</th></tr></thead>
    <tbody>
      <tr><td>Basic Salary</td><td class="r">' . payroll_fmt($d['basic_salary']) . '</td><td></td><td class="r"></td></tr>
      ' . $rows . '
    </tbody>
    <tfoot>
      <tr><th>Gross Pay</th><th class="r">' . payroll_fmt($d['gross_salary']) . '</th><th>Total Deductions</th><th class="r">' . payroll_fmt($d['total_deductions']) . '</th></tr>
    </tfoot>
  </table>
  <div class="tot"><span>NET PAY</span><span>' . payroll_currency($d['net_salary']) . '</span></div>
  <div class="foot">' . $e($school['school_name'] ?? '') . ' &middot; Generated ' . date('d M Y H:i') . '</div>
</div>';
}

/** Full printable payslip document (print to PDF from the browser). */
function payroll_render_payslip(array $d, array $school): string
{
    $e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    return '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>Payslip ' . $e($d['code']) . '</title>'
        . payroll_payslip_css()
        . '</head><body>'
        . '<div class="no-print" style="text-align:right;margin-bottom:10px;">'
        . '<button onclick="window.print()" style="padding:8px 16px;font-size:13px;cursor:pointer;">Print / Save as PDF</button>'
        . '</div>'
        . payroll_payslip_block($d, $school)
        . '</body></html>';
}

/** Combined printable document for many payslips (one per page). */
function payroll_render_payslips(array $docs, array $school, string $title = 'Payslips'): string
{
    $blocks = '';
    foreach ($docs as $d) { $blocks .= payroll_payslip_block($d, $school); }
    return '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>' . htmlspecialchars($title, ENT_QUOTES) . '</title>'
        . payroll_payslip_css()
        . '</head><body>'
        . '<div class="no-print" style="text-align:right;margin-bottom:10px;">'
        . '<button onclick="window.print()" style="padding:8px 16px;font-size:13px;cursor:pointer;">Print / Save as PDF</button>'
        . '</div>'
        . $blocks
        . '</body></html>';
}

if (!function_exists('payroll_apply_loan_repayments')) {
    function payroll_apply_loan_repayments($db, int $staff_id): void
    {
        foreach (payroll_active_loans($db, $staff_id) as $ln) {
            $due = min((float)$ln['monthly_deduction'], (float)$ln['balance']);
            if ($due <= 0) { continue; }
            $balance = (float)$ln['balance'] - $due;
            $status  = $balance <= 0 ? 'cleared' : 'active';
            $db->prepare("UPDATE payroll_loans SET balance = ?, status = ? WHERE id = ?")->execute([$balance, $status, $ln['id']]);
        }
    }
}

/* ---------------------------------------------------- payslip delivery */

if (!function_exists('payroll_payslip_email')) {
    function payroll_payslip_email(array $row, string $school): string
    {
        return '<p>Hello ' . htmlspecialchars((string)$row['full_name']) . ',</p>'
            . '<p>Your payslip for <strong>' . htmlspecialchars(date('F Y', strtotime((string)$row['period_start']))) . '</strong> is ready.</p>'
            . '<table cellpadding="6" style="border-collapse:collapse;font-family:Arial,sans-serif;font-size:14px;">'
            . '<tr><td>Staff ID</td><td><strong>' . htmlspecialchars((string)$row['code']) . '</strong></td></tr>'
            . '<tr><td>Basic salary</td><td>' . payroll_fmt($row['basic_salary']) . '</td></tr>'
            . '<tr><td>Gross pay</td><td>' . payroll_fmt($row['gross_salary']) . '</td></tr>'
            . '<tr><td>PAYE</td><td>' . payroll_fmt($row['paye']) . '</td></tr>'
            . '<tr><td>Total deductions</td><td>' . payroll_fmt($row['total_deductions']) . '</td></tr>'
            . '<tr><td>Net pay</td><td><strong>' . payroll_fmt($row['net_salary']) . '</strong></td></tr>'
            . '</table><p>' . htmlspecialchars($school) . '</p>';
    }
}

if (!function_exists('payroll_sms_body')) {
    function payroll_sms_body(array $row, string $school): string
    {
        return 'PAYSLIP ' . date('M Y', strtotime((string)$row['period_start'])) . ': Net '
            . payroll_fmt($row['net_salary']) . ' (ID ' . $row['code'] . '). - ' . $school;
    }
}

if (!function_exists('payroll_log_sms')) {
    function payroll_log_sms($db, array $row, string $phone, string $msg, array $result): void
    {
        try {
            $ok = !empty($result['success']);
            $db->prepare("
                INSERT INTO sms_logs
                    (recipient_type, recipients_count, recipient_id, phone_number, message,
                     message_type, status, sent_at, cost, sms_id, error_message, created_at)
                VALUES ('staff', 1, ?, ?, ?, 'payroll', ?, CURRENT_TIMESTAMP, ?, ?, ?, CURRENT_TIMESTAMP)
            ")->execute([
                (int)$row['user_id'], $phone, $msg, $ok ? 'sent' : 'failed',
                $ok ? ($result['cost'] ?? 0) : 0,
                $ok ? ($result['message_id'] ?? '') : null,
                $ok ? null : ($result['error'] ?? 'Unknown error'),
            ]);
        } catch (Throwable $e) { /* logging must not break delivery */ }
    }
}

/**
 * Deliver payslips by 'email' or 'sms'.
 *
 * @return array{sent:int,failed:int,errors:array<int,string>}
 */
function payroll_send_payslips($db, array $ids, string $channel, string $school): array
{
    $sent = 0; $failed = 0; $errors = [];
    if ($channel === 'email') {
        require_once __DIR__ . '/email_helper.php';
        foreach ($ids as $id) {
            $row = payroll_payslip_data($db, (int)$id);
            if (!$row || empty($row['email'])) { $failed++; continue; }
            $result = sendEmail($db, $row['email'],
                'Payslip - ' . date('F Y', strtotime((string)$row['period_start'])),
                payroll_payslip_email($row, $school));
            if (!empty($result['success'])) {
                $sent++;
                $db->prepare("UPDATE payroll SET email_sent_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([(int)$id]);
            } else {
                $failed++;
                $errors[] = ($row['full_name'] ?: 'Staff') . ': ' . ($result['message'] ?? 'send failed');
            }
        }
    } else {
        require_once __DIR__ . '/sms_helper.php';
        require_once __DIR__ . '/sms_credit_functions.php';
        $settings = $db->query("SELECT * FROM api_settings WHERE api_type = 'sms' LIMIT 1")->fetch(PDO::FETCH_ASSOC) ?: [];
        $gateway  = sms_gateway($settings);
        foreach ($ids as $id) {
            $row = payroll_payslip_data($db, (int)$id);
            if (!$row || empty($row['phone'])) { $failed++; continue; }
            $phone = BlessedTextsSMS::formatPhoneNumber((string)$row['phone']);
            $body  = payroll_sms_body($row, $school);
            $result = $gateway->sendSMS($phone, $body);
            payroll_log_sms($db, $row, $phone, $body, is_array($result) ? $result : []);
            if (!empty($result['success'])) {
                if (sms_delivery_mode($settings) === 'system') { deductSchoolSMSCredit($db); }
                $sent++;
                $db->prepare("UPDATE payroll SET sms_sent_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([(int)$id]);
            } else {
                $failed++;
                $errors[] = ($row['full_name'] ?: 'Staff') . ': ' . ($result['error'] ?? 'send failed');
            }
        }
    }
    return ['sent' => $sent, 'failed' => $failed, 'errors' => $errors];
}

/* --------------------------------------------------------- shared ui bits */

/**
 * Print the shared admin stylesheet every payroll module page depends on.
 */
function payroll_admin_css(): void
{
    echo '<style>
body .card { background: var(--mono-surface) !important; border: 1px solid var(--mono-border) !important; border-radius: 10px !important; box-shadow: none !important; margin-bottom: 12px !important; }
.card-header { padding: 12px 14px; border-bottom: 1px solid var(--mono-border); display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; }
.card-title { font-size: 14px; font-weight: 600; color: var(--mono-text); margin: 0; }
.card-sub { font-size: 11.5px; color: var(--mono-muted); }
.page-head { margin-bottom: 12px; }
.page-head h2 { margin: 0 0 3px; font-size: 20px; font-weight: 600; color: var(--mono-text); }
.page-head p { margin: 0; font-size: 12.5px; color: var(--mono-muted); }
.kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 10px; margin-bottom: 14px; }
.kpi { padding: 12px 14px; background: var(--mono-surface); border: 1px solid var(--mono-border); border-radius: 10px; }
.kpi b { display: block; font-size: 19px; font-weight: 600; color: var(--mono-text); line-height: 1.25; }
.kpi span { font-size: 10px; font-weight: 600; letter-spacing: .4px; text-transform: uppercase; color: var(--mono-muted); }
.table-container { overflow-x: auto; }
body .data-table { width: 100%; border-collapse: collapse; }
body .data-table th { background: var(--mono-surface-2) !important; padding: 8px 12px; text-align: left; font-weight: 600; font-size: 10.5px; letter-spacing: .4px; text-transform: uppercase; color: var(--mono-muted) !important; border-bottom: 1px solid var(--mono-border) !important; }
body .data-table td { padding: 8px 12px; border-bottom: 1px solid var(--mono-border) !important; font-size: 12.5px; color: var(--mono-text); vertical-align: middle; }
body .data-table tbody tr:hover { background: var(--mono-hover) !important; }
body .data-table td[colspan] { text-align: center; color: var(--mono-muted) !important; padding: 22px 12px; }
body .data-table td.num, body .data-table th.num { text-align: right; font-variant-numeric: tabular-nums; }
body .badge { display: inline-block; padding: 1px 8px; border-radius: 999px; font-size: 10px; font-weight: 600; letter-spacing: .4px; text-transform: uppercase; background: transparent !important; color: var(--mono-text-2) !important; border: 1px solid var(--mono-border) !important; }
body .badge.is-paid { color: var(--mono-text) !important; border-color: var(--mono-border-strong) !important; }
body .badge.is-pending { border-style: dashed !important; }
body .mbtn { height: 30px; padding: 0 12px; display: inline-flex; align-items: center; justify-content: center; gap: 6px; font-family: inherit; font-size: 12px; font-weight: 500; border-radius: 6px; background: transparent; color: var(--mono-text); border: 1px solid var(--mono-border-strong); cursor: pointer; text-decoration: none; }
body .mbtn:hover { background: var(--mono-hover); }
body .mbtn .mi { font-size: 16px; }
body .mbtn.primary { background: var(--mono-solid) !important; color: var(--mono-on-solid) !important; border-color: var(--mono-solid) !important; }
body .mbtn.ghost { border-color: var(--mono-border) !important; }
body .mbtn:disabled { opacity: .45; cursor: not-allowed; }
body .action-btn { height: 28px; min-width: 28px; padding: 0 8px; display: inline-flex; align-items: center; justify-content: center; gap: 4px; border: 1px solid var(--mono-border) !important; border-radius: 6px; background: var(--mono-surface) !important; color: var(--mono-text-2) !important; margin-right: 4px; cursor: pointer; font-family: inherit; font-size: 11.5px; text-decoration: none; }
body .action-btn:hover { background: var(--mono-hover) !important; color: var(--mono-text) !important; border-color: var(--mono-border-strong) !important; }
body .action-btn .mi { font-size: 16px; }
.pay-toolbar { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.pay-toolbar input[type="month"], .pay-toolbar input[type="date"], .pay-toolbar input[type="text"], .pay-toolbar input[type="number"], .pay-toolbar select { height: 30px; padding: 0 10px; border: 1px solid var(--mono-border); border-radius: 6px; background: var(--mono-surface); color: var(--mono-text); font-family: inherit; font-size: 12px; }
.alert { padding: 10px 12px; border-radius: 8px; margin-bottom: 12px; display: flex; align-items: center; gap: 8px; font-size: 12.5px; background: var(--mono-surface-2) !important; color: var(--mono-text) !important; border: 1px solid var(--mono-border) !important; border-left: 3px solid var(--mono-border-strong) !important; }
.alert .mi { font-size: 16px; }
.modal { display: none; position: fixed; inset: 0; background: rgba(0,0,0,.45); z-index: 1000; align-items: center; justify-content: center; padding: 16px; }
.modal.show { display: flex; }
body .modal-content { background: var(--mono-surface) !important; border: 1px solid var(--mono-border) !important; border-radius: 10px !important; box-shadow: var(--mono-shadow); width: 92%; max-width: 460px; max-height: 90vh; overflow-y: auto; padding: 0 !important; }
.modal-header { padding: 12px 14px; border-bottom: 1px solid var(--mono-border); display: flex; justify-content: space-between; align-items: center; }
.modal-title { font-size: 14px; font-weight: 600; color: var(--mono-text); margin: 0; }
.modal-body { padding: 14px; }
.modal-footer { padding: 10px 14px; border-top: 1px solid var(--mono-border); display: flex; justify-content: flex-end; gap: 8px; }
.close-btn { display: flex; align-items: center; justify-content: center; width: 26px; height: 26px; padding: 0; background: none; border: none; border-radius: 6px; color: var(--mono-text-2); cursor: pointer; }
.close-btn:hover { background: var(--mono-hover); }
.form-group { margin-bottom: 10px; }
.form-group label { display: block; margin-bottom: 4px; font-weight: 600; font-size: 10.5px; letter-spacing: .4px; text-transform: uppercase; color: var(--mono-muted); }
.form-group input, .form-group select, .form-group textarea { width: 100%; height: 34px; padding: 0 10px; border: 1px solid var(--mono-border); border-radius: 6px; font-family: inherit; font-size: 12.5px; background: var(--mono-surface); color: var(--mono-text); box-sizing: border-box; }
.form-group textarea { height: auto; min-height: 58px; padding: 8px 10px; resize: vertical; }
.form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 0 12px; }
.form-row-3 { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 0 12px; }
.pay-net { margin-top: 4px; padding: 8px 10px; border: 1px dashed var(--mono-border); border-radius: 6px; font-size: 12.5px; display: flex; justify-content: space-between; }
@media (max-width: 720px) { .form-row-3 { grid-template-columns: 1fr; } }
@media (max-width: 620px) { .form-row { grid-template-columns: 1fr; } }
</style>';
}

/**
 * Render a payroll flash/alert banner.
 */
function payroll_alert(string $message, string $type = 'success'): void
{
    if ($message === '') {
        return;
    }
    echo '<div class="alert">'
        . '<span class="mi ' . ($type === 'success' ? 'mi-check_circle' : 'mi-error') . '"></span>'
        . '<span>' . htmlspecialchars($message) . '</span>'
        . '</div>';
}

/**
 * Merge any session flash into the page's own message/type and return both.
 *
 * @return array{0:string,1:string}
 */
function payroll_pull_flash(string $message = '', string $type = 'success'): array
{
    if ($message === '' && !empty($_SESSION['payroll_flash'])) {
        $message = (string)$_SESSION['payroll_flash'];
        $type    = (string)($_SESSION['payroll_flash_type'] ?? 'success');
        unset($_SESSION['payroll_flash'], $_SESSION['payroll_flash_type']);
    }
    return [$message, $type];
}

} // function_exists guard
