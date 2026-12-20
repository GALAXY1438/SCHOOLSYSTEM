<?php
/**
 * Module entitlement registry — SuperAdmin (owner) side.
 *
 * These keys MUST match the 'admin' features declared in the school app
 * (sms/includes/functions.php → app_config_defaults()['admin']['features']),
 * because the school menu is gated by app_feature_enabled('admin', <key>).
 *
 * The owner decides which modules each school may use. The list is:
 *   1. defaulted from the school's subscription plan, and
 *   2. overridable per school (a full manual override),
 * then baked into the school's signed licence key.
 */

if (!function_exists('sa_optional_modules')) {

/** Modules the owner can sell / toggle per school. */
function sa_optional_modules(): array {
    return [
        'calendar'          => 'Calendar',
        'academics'         => 'Academics (Classes, Students, Teachers, Subjects, Exams)',
        'parents'           => 'Parents',
        'staff'             => 'Human Resource (Staff & Payroll)',
        'printouts'         => 'Printouts & Reports',
        'school_management' => 'School Management (Analytics, Timetable, Learning, Shop)',
        'communication'     => 'Communication (Announcements, SMS, Email, WhatsApp)',
        'finance'           => 'Finance & Operations',
        'boarding'          => 'Boarding Management (Hostels, Rooms & Boarders)',
        'library'           => 'Library (Catalogue, Circulation, Fines & Registers)',
        'secretarial'       => 'Secretarial (Visitors, Meetings, Files & Clearance)',
    ];
}

/** Modules that are always available and can never be switched off. */
function sa_always_modules(): array {
    return ['administration', 'settings', 'system'];
}

/** One-line descriptions of every module, for the owner's Modules page. */
function sa_module_descriptions(): array {
    return [
        'calendar'          => 'Events, holidays and the shared school calendar.',
        'academics'         => 'Classes, students, teachers, subjects, attendance and exams.',
        'parents'           => 'Parent and guardian records.',
        'staff'             => 'Human Resource — staff records, ID cards, leave and payroll.',
        'printouts'         => 'Printable reports, transcripts, receipts and ID badges.',
        'school_management' => 'Analytics, timetable, learning and the school shop.',
        'communication'     => 'Announcements, SMS, email and WhatsApp messaging.',
        'finance'           => 'Fees, invoices, payments, expenses and operations.',
        'boarding'          => 'Hostels, rooms, beds, wardens and student boarding assignments.',
        'library'           => 'Book catalogue, borrowing and returns, late-return fines and registers.',
        'secretarial'       => 'Front-office desk — visitors, meetings, meeting reports, filing and clearance.',
        'administration'    => 'Users, roles, permissions and credentials. Always on.',
        'settings'          => 'School profile and configuration. Always on.',
        'system'            => 'Backup, school resources, documentation and logs. Always on.',
    ];
}

/** Friendly label for any module key (optional or always-on). */
function sa_module_label(string $key): string {
    $optional = sa_optional_modules();
    if (isset($optional[$key])) {
        return $optional[$key];
    }
    return [
        'administration' => 'Administration',
        'settings'       => 'Settings',
        'system'         => 'System & Data',
    ][$key] ?? ucfirst(str_replace('_', ' ', $key));
}

/** Every module key known to the app. */
function sa_all_modules(): array {
    return array_merge(array_keys(sa_optional_modules()), sa_always_modules());
}

/** Default module set per subscription plan. */
function sa_plan_modules(string $planCode): array {
    $plan = strtoupper(trim($planCode));
    $basic = ['calendar', 'academics', 'parents', 'staff', 'printouts'];
    switch ($plan) {
        case 'STANDARD':
            return array_merge($basic, ['school_management', 'communication', 'library']);
        case 'PREMIUM':
            return array_merge($basic, ['school_management', 'communication', 'library', 'secretarial', 'finance', 'boarding']);
        case 'ENTERPRISE':
            return array_keys(sa_optional_modules());
        case 'BASIC':
        default:
            return $basic;
    }
}

/** Clean a CSV / array of module keys down to the known set. */
function sa_parse_modules($csv): array {
    if (is_array($csv)) {
        $csv = implode(',', $csv);
    }
    $csv = trim((string) $csv);
    if ($csv === '') {
        return [];
    }
    $known = sa_all_modules();
    $out = [];
    foreach (preg_split('/[\s,]+/', $csv) as $key) {
        $key = strtolower(trim($key));
        if ($key !== '' && in_array($key, $known, true) && !in_array($key, $out, true)) {
            $out[] = $key;
        }
    }
    return $out;
}

/**
 * Resolve the effective module list for a school row.
 * A non-empty manual override wins; otherwise the plan default applies.
 * Always-on modules are appended so the school can never be locked out.
 */
function sa_school_modules(array $school): array {
    $override = sa_parse_modules($school['enabled_modules'] ?? '');
    $base = $override ?: sa_plan_modules((string) ($school['subscription_plan'] ?? 'basic'));
    return array_values(array_unique(array_merge($base, sa_always_modules())));
}

/**
 * Push a module list straight into a school's own database (best effort).
 * Lets a purchase change take effect without the school re-activating.
 * Returns true when the school database was written.
 */
function sa_sync_modules_to_school(string $databaseName, array $modules): bool {
    if ($databaseName === '' || !class_exists('SchoolDatabase')) {
        return false;
    }
    try {
        $pdo = (new SchoolDatabase($databaseName))->connect();
        if (!$pdo) {
            return false;
        }
        $csv = implode(',', array_values(array_unique(array_map('strtolower', $modules))));
        $stmt = $pdo->prepare(
            "INSERT INTO system_settings (setting_key, setting_value) VALUES ('licensed_modules', ?)
             ON CONFLICT (setting_key) DO UPDATE SET setting_value = EXCLUDED.setting_value, updated_at = CURRENT_TIMESTAMP"
        );
        $stmt->execute([$csv]);
        return true;
    } catch (Throwable $e) {
        return false;
    }
}

}
