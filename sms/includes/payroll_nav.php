<?php
/**
 * Shared navigation for the Payroll Management System modules.
 *
 * Include from any payroll_*.php page, then call payroll_render_nav('<key>').
 */

if (!function_exists('payroll_modules')) {
    function payroll_modules(): array
    {
        return [
            ['key' => 'payroll',             'label' => 'Dashboard',              'icon' => 'payments',              'href' => 'payroll'],
            ['key' => 'payroll_employees',   'label' => 'Employees',              'icon' => 'badge',                 'href' => 'payroll_employees'],
            ['key' => 'payroll_salary',      'label' => 'Salary Structure',       'icon' => 'account_balance_wallet','href' => 'payroll_salary'],
            ['key' => 'payroll_components',  'label' => 'Allowances & Deductions','icon' => 'receipt_long',          'href' => 'payroll_components'],
            ['key' => 'payroll_setup',       'label' => 'Setup & Tax',            'icon' => 'tune',                  'href' => 'payroll_setup'],
            ['key' => 'payroll_attendance',  'label' => 'Attendance',             'icon' => 'how_to_reg',            'href' => 'payroll_attendance'],
            ['key' => 'payroll_leave',       'label' => 'Leave',                  'icon' => 'event_available',       'href' => 'payroll_leave'],
            ['key' => 'payroll_payslips',    'label' => 'Payslips',               'icon' => 'description',           'href' => 'payroll_payslips'],
            ['key' => 'payroll_payments',    'label' => 'Payments',               'icon' => 'add_card',              'href' => 'payroll_payments'],
            ['key' => 'payroll_reports',     'label' => 'Reports',                'icon' => 'analytics',             'href' => 'payroll_reports'],
        ];
    }

    function payroll_render_nav(string $active): void
    {
        echo '<style>
.paynav { display:flex; gap:6px; flex-wrap:wrap; margin-bottom:14px; padding:6px; background:var(--mono-surface); border:1px solid var(--mono-border); border-radius:10px; }
.paynav a { display:inline-flex; align-items:center; gap:6px; padding:6px 11px; border-radius:7px; font-size:12.5px; font-weight:500; color:var(--mono-text-2); text-decoration:none; border:1px solid transparent; white-space:nowrap; }
.paynav a:hover { background:var(--mono-hover); color:var(--mono-text); }
.paynav a.active { background:var(--mono-solid); color:var(--mono-on-solid); border-color:var(--mono-solid); }
.paynav a .mi { font-size:16px; }
@media (max-width:620px){ .paynav { overflow-x:auto; flex-wrap:nowrap; } }
</style>';
        echo '<nav class="paynav" aria-label="Payroll modules">';
        foreach (payroll_modules() as $m) {
            $cls = ($m['key'] === $active) ? ' class="active"' : '';
            echo '<a href="' . htmlspecialchars($m['href']) . '"' . $cls . '>'
                . '<span class="mi mi-' . htmlspecialchars($m['icon']) . '"></span>'
                . '<span>' . htmlspecialchars($m['label']) . '</span></a>';
        }
        echo '</nav>';
    }
}

