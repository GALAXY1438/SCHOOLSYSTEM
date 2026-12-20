<?php
/**
 * Staff (custom-role) access control.
 *
 * Central page -> permission map used to guarantee that a user signed in with
 * custom roles can only reach the pages their permissions allow. This is the
 * single source of truth for "no bypass": every protected page funnels through
 * requireLogin()/requireRole() (see includes/functions.php), which call
 * staffCanAccessCurrentPage() below.
 *
 * Super admin, teacher and parent portals are NOT affected here - they use the
 * existing requireRole('super_admin'|'teacher'|'parent') guards.
 */

if (!function_exists('sms_current_page_key')) {
    /**
     * Basename of the current request without the .php extension, lowercased.
     */
    function sms_current_page_key(): string
    {
        $script = $_SERVER['SCRIPT_NAME'] ?? ($_SERVER['PHP_SELF'] ?? '');
        $page = strtolower(basename((string)$script));
        return (string)preg_replace('/\.php$/', '', $page);
    }
}

if (!function_exists('sms_staff_page_permissions')) {
    /**
     * Map of page key => required permission key for staff (custom-role) users.
     *
     * Any page NOT listed here and NOT in sms_staff_always_allowed() is denied
     * to custom-role users (fail-closed) so a typed URL cannot bypass the menu.
     *
     * @return array<string,string>
     */
    function sms_staff_page_permissions(): array
    {
        return [
            // ---- Finance ----
            'finance'                     => 'finance.view',
            'payment_settings'            => 'finance.view',
            'sms_payment_settings'        => 'finance.view',
            'manage_fee_components'       => 'finance.fee_structures',
            'view_fee_structure'          => 'finance.fee_structures',
            'print_fee_structure'         => 'finance.fee_structures',
            'print_fee_balances'          => 'finance.view_balances',
            'carry_forward_balances'      => 'finance.fee_structures',
            'get_fee_structure'           => 'finance.fee_structures',
            'get_payment'                 => 'finance.view',
            'send_payment_sms'            => 'finance.record_payments',
            'payment_history'             => 'finance.view',
            'print_expense_report'        => 'finance.view',
            'school_fee_summary'          => 'finance.view_balances',

            // ---- HR ----
            'staff'                       => 'hr.view_staff',
            'departments'                 => 'hr.departments',
            'generate_staff_id'           => 'hr.view_staff',
            'payroll'                     => 'hr.payroll',
            'payroll_employees'           => 'hr.payroll',
            'payroll_salary'              => 'hr.payroll',
            'payroll_components'          => 'hr.payroll',
            'payroll_setup'               => 'hr.payroll',
            'payroll_attendance'          => 'hr.payroll',
            'payroll_leave'               => 'hr.payroll',
            'payroll_payslips'            => 'hr.payroll',
            'payroll_payments'            => 'hr.payroll',
            'payroll_reports'             => 'hr.payroll',
            'teachers'                    => 'hr.view_staff',
            'teacher_analytics'           => 'hr.view_staff',
            'assign_teachers_quick'       => 'hr.edit_staff',
            'student_attendance'          => 'hr.view_attendance',
            'print_attendance'            => 'hr.view_attendance',
            'print_class_register'        => 'hr.view_attendance',

            // ---- Students ----
            'students'                    => 'students.view',
            'student_details'             => 'students.view',
            'student_reports'             => 'students.view',
            'student_academic_records'    => 'students.view',
            'add_student'                 => 'students.add',
            'edit_student'                => 'students.edit',
            'import_students'             => 'students.add',
            'parents'                     => 'students.view',
            'parent_details'              => 'students.view',
            'edit_parent'                 => 'students.edit',
            'classes'                     => 'students.manage_classes',
            'get_students_by_grade'       => 'students.view',
            'school_resources'            => 'students.view',
            'school_resources_view'       => 'students.view',

            // ---- Boarding ----
            'boarding_management'         => 'boarding.view',
            'boarding_reports'            => 'boarding.view',

            // ---- Exams ----
            'new_exams'                   => 'exams.view',
            'exams'                       => 'exams.view',
            'result_approvals'            => 'exams.approve_results',
            'configure_exam'              => 'exams.create',
            'exam_reports'                => 'exams.print_reports',
            'exam_analytics'              => 'exams.view',
            'publish_exam_results'        => 'exams.create',
            'view_exam_results'           => 'exams.view',
            'view_saved_results'          => 'exams.view',
            'sync_exam_marks_with_settings' => 'exams.enter_results',
            'update_exam_subjects_marks'  => 'exams.enter_results',
            'migrate_exam_subject_settings' => 'exams.create',
            'print_report_card'           => 'exams.print_reports',
            'print_progress_report'       => 'exams.print_reports',
            'print_merit_list'            => 'exams.print_reports',
            'print_grade_report'          => 'exams.print_reports',
            'print_bulk_transcripts'      => 'exams.print_reports',
            'print_all_reports'           => 'exams.print_reports',
            'print_selected_reports'      => 'exams.print_reports',
            'print_transcript'            => 'exams.print_reports',
            'print_subject_analysis'      => 'exams.print_reports',
            'printouts'                   => 'exams.print_reports',

            // ---- Academic ----
            'subjects'                    => 'academic.subjects',
            'academic_configuration'      => 'academic.settings',
            'academic_year_management'    => 'academic.settings',
            'setup_cbc_curriculum'        => 'academic.settings',
            'add_preprimary_grades'       => 'academic.grades',
            'fix_subjects_table'          => 'academic.subjects',
            'setup_grade_subject_settings'=> 'academic.settings',
            'print_subjects'              => 'academic.subjects',
            'print_timetable'             => 'academic.settings',

            // ---- Secretariat ----
            'secretariat'                 => 'secretariat.view',
            'secretariat_reports'         => 'secretariat.view',
            'secretariat_meeting_reports'  => 'secretariat.view',
            'secretariat_attendance_register' => 'secretariat.view',

            // ---- Clearance ----
            'clearance'                   => 'clearance.view',
            'clearance_print'             => 'clearance.view',
            'clearance_certificate_print' => 'clearance.view',
            'clearance_collections_print' => 'clearance.view',

            // ---- File Organization ----
            'file_organization'           => 'files.view',

            // ---- Library ----
            'library'                     => 'library.view',
            'library_register'            => 'library.view',
            'library_borrowers'           => 'library.view',

            // ---- System ----
            'users'                       => 'system.users',
            'manage_credentials'          => 'system.users',
            'permissions'                 => 'system.roles',
            'get_role'                    => 'system.roles',
            'get_user_roles'              => 'system.roles',
            'settings'                    => 'system.settings',
            'app_config'                  => 'system.settings',
            'backup_settings'             => 'system.backup',
        ];
    }
}

if (!function_exists('sms_staff_always_allowed')) {
    /**
     * Pages every signed-in staff user may always reach (account + portals).
     *
     * @return string[]
     */
    function sms_staff_always_allowed(): array
    {
        return [
            'finance_dashboard',
            'hr_dashboard',
            'security_dashboard',
            'custom_dashboard',
            'my_account',
            'profile',
            'notifications',
            'logout',
            'documentation',
            'change_password',
        ];
    }
}

if (!function_exists('staffCanWritePageModule')) {
    /**
     * For a custom-role user, decide whether they may perform a *write*
     * (POST/PUT/PATCH/DELETE) on a page that maps to the given permission.
     *
     * A page may be viewable (GET) but still be a CRUD page (e.g. students.php
     * both lists AND edits). To guarantee a view-only role can never mutate
     * data, a write is allowed only when the user holds at least one
     * non-view permission in the same module.
     */
    function staffCanWritePageModule(string $permissionKey): bool
    {
        if (!isset($_SESSION['user_id'])) {
            return false;
        }

        static $moduleCache = [];
        static $resultCache = [];
        $key = strtolower($permissionKey);
        if (array_key_exists($key, $resultCache)) {
            return $resultCache[$key];
        }

        try {
            $db = (new Database())->connect();

            if (!isset($moduleCache[$key])) {
                $stmt = $db->prepare("SELECT module FROM permissions WHERE permission_key = ?");
                $stmt->execute([$permissionKey]);
                $moduleCache[$key] = (string)$stmt->fetchColumn();
            }
            $module = $moduleCache[$key];
            if ($module === '') {
                return $resultCache[$key] = false;
            }

            $stmt = $db->prepare("
                SELECT COUNT(*)
                FROM user_roles ur
                JOIN role_permissions rp ON ur.role_id = rp.role_id
                JOIN permissions p ON rp.permission_id = p.id
                WHERE ur.user_id = ?
                  AND p.module = ?
                  AND p.permission_key NOT LIKE '%.view'
                  AND p.permission_key NOT LIKE '%.view_balances'
                  AND p.permission_key NOT LIKE '%.view_attendance'
                  AND p.permission_key NOT LIKE '%.view_staff'
            ");
            $stmt->execute([$_SESSION['user_id'], $module]);
            $resultCache[$key] = ((int)$stmt->fetchColumn()) > 0;
        } catch (Throwable $e) {
            $resultCache[$key] = false;
        }

        return $resultCache[$key];
    }
}

if (!function_exists('staffCanAccessCurrentPage')) {
    /**
     * Decide whether a custom-role (staff) user may open the current page.
     * Returns true for non-staff roles (they are governed elsewhere).
     */
    function staffCanAccessCurrentPage(): bool
    {
        if (($_SESSION['role'] ?? '') !== 'custom') {
            return true;
        }

        $page = sms_current_page_key();
        if ($page === '') {
            return true;
        }

        // Account/portal pages are always reachable (their own POSTs included).
        if (in_array($page, sms_staff_always_allowed(), true)) {
            return true;
        }

        $map = sms_staff_page_permissions();
        if (!isset($map[$page])) {
            return false; // fail-closed: unmapped pages are denied
        }

        $required = $map[$page];
        if (!userHasPermission($required)) {
            return false;
        }

        // Mutating requests need a write-level permission, not just view.
        $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            if (!staffCanWritePageModule($required)) {
                return false;
            }
        }

        return true;
    }
}

if (!function_exists('denyStaffAccess')) {
    /**
     * Send a 403 and stop. Renders JSON for API/AJAX callers.
     */
    function denyStaffAccess(): void
    {
        $wantsJson = (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest')
            || (strpos((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false)
            || (strpos((string)($_SERVER['REQUEST_URI'] ?? ''), '/ajax/') !== false)
            || (strpos((string)($_SERVER['SCRIPT_NAME'] ?? ''), '/ajax/') !== false);

        http_response_code(403);

        if ($wantsJson) {
            header('Content-Type: application/json');
            echo json_encode(['error' => 'Access denied. You do not have permission for this page.']);
            exit;
        }

        header('Content-Type: text/html; charset=UTF-8');
        $home = function_exists('sms_home_for_session') ? sms_home_for_session() : 'index.php';
        $home = htmlspecialchars($home, ENT_QUOTES, 'UTF-8');
        ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Access denied - School Management System</title>
    <link href="assets/css/icons.css?v=3" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/mono-theme.css?v=9">
    <style>
        body { min-height: 100vh; margin: 0; display: flex; align-items: center; justify-content: center;
               font-family: 'Roboto','Segoe UI',Tahoma,sans-serif; background: var(--mono-bg, #f4f4f4); color: var(--mono-text, #0f0f0f); padding: 24px; }
        .na-card { width: 100%; max-width: 420px; background: var(--mono-surface, #fff); border: 1px solid var(--mono-border, #dedede);
                   border-radius: 12px; padding: 26px; text-align: center; }
        .na-badge { width: 48px; height: 48px; margin: 0 auto 14px; border-radius: 12px; border: 1px solid var(--mono-border, #dedede);
                    background: var(--mono-surface-2, #f0f0f0); display: flex; align-items: center; justify-content: center; }
        .na-badge .mi { font-size: 24px; }
        h1 { font-size: 18px; font-weight: 600; margin: 0 0 6px; }
        p { font-size: 13px; line-height: 1.5; color: var(--mono-muted, #7c7c7c); margin: 0 0 18px; }
        a.btn { display: inline-flex; align-items: center; gap: 6px; height: 36px; padding: 0 16px; border-radius: 8px;
                background: var(--mono-solid, #111); color: var(--mono-on-solid, #fff); text-decoration: none; font-size: 13px; font-weight: 500; }
        a.btn .mi { font-size: 17px; }
    </style>
</head>
<body>
    <div class="na-card">
        <div class="na-badge"><span class="mi mi-lock"></span></div>
        <h1>Access denied</h1>
        <p>Your role does not have permission to open this page. If you believe this is a mistake, contact your administrator.</p>
        <a class="btn" href="<?php echo $home; ?>"><span class="mi mi-arrow_back"></span> Back to dashboard</a>
    </div>
</body>
</html>
        <?php
        exit;
    }
}
