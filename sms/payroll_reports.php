<?php
/**
 * Payroll — Reports & Analytics (Module 6)
 *
 * Monthly / annual payroll reports, employee salary, tax deduction, department
 * payroll and allowance & deduction reports, with CSV export.
 */
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';
require_once 'includes/payroll_core.php';

requireLogin();
requireRole('super_admin');

// Payroll is protected by the Settings → Security access gate.
require_once 'includes/payroll_access_check.php';

$db = (new Database())->connect();
payroll_bootstrap($db);

$report = (string)($_GET['report'] ?? 'monthly');
$allowed = ['monthly', 'annual', 'employee', 'tax', 'department', 'components'];
if (!in_array($report, $allowed, true)) { $report = 'monthly'; }

$period = (string)($_GET['period'] ?? date('Y-m'));
if (!preg_match('/^\d{4}-\d{2}$/', $period)) { $period = date('Y-m'); }
[$start, $end] = payroll_month_bounds($period);
$year = (string)($_GET['year'] ?? date('Y'));
if (!preg_match('/^\d{4}$/', $year)) { $year = date('Y'); }

$title   = '';
$headings = [];
$rows    = [];      // each row: array of cell values (numbers as float where numeric)
$totals  = [];

try {
    switch ($report) {
        case 'monthly':
            $title = 'Monthly payroll report — ' . date('F Y', strtotime($start));
            $headings = ['Staff ID', 'Name', 'Department', 'Basic', 'Allowances', 'Gross', 'PAYE', 'Statutory', 'Other ded.', 'Net pay'];
            $stmt = $db->prepare("
                SELECT s.staff_id AS code, u.full_name, s.department, p.basic_salary, p.total_allowances,
                       p.gross_salary, p.paye, p.statutory_total, p.other_deductions, p.net_salary
                FROM payroll p JOIN staff s ON s.id = p.staff_id JOIN users u ON u.id = s.user_id
                WHERE p.period_start = ? ORDER BY u.full_name
            ");
            $stmt->execute([$start]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $rows[] = [$r['code'], $r['full_name'], $r['department'] ?: '-',
                    (float)$r['basic_salary'], (float)$r['total_allowances'], (float)$r['gross_salary'],
                    (float)$r['paye'], (float)$r['statutory_total'], (float)$r['other_deductions'], (float)$r['net_salary']];
            }
            $totals = [null, null, null, 0, 0, 0, 0, 0, 0, 0];
            foreach ($rows as $r) { for ($i = 3; $i <= 9; $i++) { $totals[$i] += $r[$i]; } }
            break;

        case 'annual':
            $title = 'Annual payroll report — ' . $year;
            $headings = ['Month', 'Employees', 'Gross', 'PAYE', 'Statutory', 'Deductions', 'Net pay'];
            for ($m = 1; $m <= 12; $m++) {
                $ms = sprintf('%04d-%02d-01', (int)$year, $m);
                $stmt = $db->prepare("SELECT COUNT(*) c, COALESCE(SUM(gross_salary),0) g, COALESCE(SUM(paye),0) pa,
                                             COALESCE(SUM(statutory_total),0) st, COALESCE(SUM(total_deductions),0) td,
                                             COALESCE(SUM(net_salary),0) net
                                      FROM payroll WHERE period_start = ?");
                $stmt->execute([$ms]);
                $r = $stmt->fetch(PDO::FETCH_ASSOC);
                $rows[] = [date('F', strtotime($ms)), (int)$r['c'], (float)$r['g'], (float)$r['pa'], (float)$r['st'], (float)$r['td'], (float)$r['net']];
            }
            $totals = [null, 0, 0, 0, 0, 0, 0];
            foreach ($rows as $r) { for ($i = 1; $i <= 6; $i++) { $totals[$i] += $r[$i]; } }
            break;

        case 'employee':
            $title = 'Employee salary report — ' . $year;
            $headings = ['Staff ID', 'Name', 'Department', 'Payslips', 'Basic', 'Gross', 'Deductions', 'Net pay'];
            $stmt = $db->prepare("
                SELECT s.staff_id AS code, u.full_name, s.department,
                       COUNT(*) cnt, COALESCE(SUM(p.basic_salary),0) basic, COALESCE(SUM(p.gross_salary),0) gross,
                       COALESCE(SUM(p.total_deductions),0) ded, COALESCE(SUM(p.net_salary),0) net
                FROM payroll p JOIN staff s ON s.id = p.staff_id JOIN users u ON u.id = s.user_id
                WHERE p.period_start BETWEEN ? AND ?
                GROUP BY s.staff_id, u.full_name, s.department ORDER BY u.full_name
            ");
            $stmt->execute([$year . '-01-01', $year . '-12-31']);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $rows[] = [$r['code'], $r['full_name'], $r['department'] ?: '-', (int)$r['cnt'],
                    (float)$r['basic'], (float)$r['gross'], (float)$r['ded'], (float)$r['net']];
            }
            $totals = [null, null, null, 0, 0, 0, 0, 0];
            foreach ($rows as $r) { for ($i = 3; $i <= 7; $i++) { $totals[$i] += $r[$i]; } }
            break;

        case 'tax':
            $title = 'Tax deduction report — ' . date('F Y', strtotime($start));
            $headings = ['Staff ID', 'Name', 'Gross', 'Taxable', 'PAYE', 'SHIF / statutory', 'Total tax'];
            $stmt = $db->prepare("
                SELECT s.staff_id AS code, u.full_name, p.gross_salary, p.taxable_pay, p.paye, p.statutory_total
                FROM payroll p JOIN staff s ON s.id = p.staff_id JOIN users u ON u.id = s.user_id
                WHERE p.period_start = ? ORDER BY u.full_name
            ");
            $stmt->execute([$start]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $rows[] = [$r['code'], $r['full_name'], (float)$r['gross_salary'], (float)$r['taxable_pay'],
                    (float)$r['paye'], (float)$r['statutory_total'], (float)$r['paye'] + (float)$r['statutory_total']];
            }
            $totals = [null, null, 0, 0, 0, 0, 0];
            foreach ($rows as $r) { for ($i = 2; $i <= 6; $i++) { $totals[$i] += $r[$i]; } }
            break;

        case 'department':
            $title = 'Department payroll report — ' . date('F Y', strtotime($start));
            $headings = ['Department', 'Employees', 'Gross', 'PAYE', 'Deductions', 'Net pay'];
            $stmt = $db->prepare("
                SELECT COALESCE(NULLIF(s.department,''), 'Unassigned') dept,
                       COUNT(*) cnt, COALESCE(SUM(p.gross_salary),0) gross, COALESCE(SUM(p.paye),0) paye,
                       COALESCE(SUM(p.total_deductions),0) ded, COALESCE(SUM(p.net_salary),0) net
                FROM payroll p JOIN staff s ON s.id = p.staff_id
                WHERE p.period_start = ?
                GROUP BY COALESCE(NULLIF(s.department,''), 'Unassigned') ORDER BY dept
            ");
            $stmt->execute([$start]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $rows[] = [$r['dept'], (int)$r['cnt'], (float)$r['gross'], (float)$r['paye'], (float)$r['ded'], (float)$r['net']];
            }
            $totals = [null, 0, 0, 0, 0, 0];
            foreach ($rows as $r) { for ($i = 1; $i <= 5; $i++) { $totals[$i] += $r[$i]; } }
            break;

        case 'components':
            $title = 'Allowance & deduction report — ' . date('F Y', strtotime($start));
            $headings = ['Item', 'Type', 'Occurrences', 'Total amount'];
            $stmt = $db->prepare("
                SELECT i.name, i.item_type, COUNT(*) cnt, COALESCE(SUM(i.amount),0) total
                FROM payroll_items i JOIN payroll p ON p.id = i.payroll_id
                WHERE p.period_start = ?
                GROUP BY i.name, i.item_type ORDER BY i.item_type, i.name
            ");
            $stmt->execute([$start]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $rows[] = [$r['name'], ucfirst((string)$r['item_type']), (int)$r['cnt'], (float)$r['total']];
            }
            $totals = [null, null, null, 0];
            foreach ($rows as $r) { $totals[3] += $r[3]; }
            break;
    }
} catch (Throwable $e) {
    $rows = [];
}

/* ------------------------------------------------------- CSV export */
if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="payroll_report_' . $report . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, $headings);
    foreach ($rows as $r) { fputcsv($out, array_map(fn($v) => $v === null ? '' : $v, $r)); }
    if ($totals) {
        $t = [];
        foreach ($totals as $v) { $t[] = $v === null ? '' : $v; }
        fputcsv($out, $t);
    }
    fclose($out);
    exit;
}

$reports = [
    'monthly'    => 'Monthly payroll',
    'annual'     => 'Annual payroll',
    'employee'   => 'Employee salary',
    'tax'        => 'Tax deduction',
    'department' => 'Department payroll',
    'components' => 'Allowances & deductions',
];

$page_title = 'Payroll — Reports';
include 'includes/header.php';
require_once 'includes/payroll_nav.php';
payroll_admin_css();
payroll_render_nav('payroll_reports');
?>
<div class="page-head">
    <h2>Reports &amp; Analytics</h2>
    <p>Monthly, annual, employee, tax, department and component reports</p>
</div>

<div class="card">
    <div class="card-header">
        <div><h3 class="card-title"><?php echo htmlspecialchars($title); ?></h3><p class="card-sub"><?php echo count($rows); ?> row(s)</p></div>
        <form method="GET" class="pay-toolbar">
            <input type="hidden" name="report" value="<?php echo htmlspecialchars($report); ?>">
            <?php if ($report === 'annual' || $report === 'employee'): ?>
                <input type="number" name="year" min="2000" max="2100" value="<?php echo htmlspecialchars($year); ?>" onchange="this.form.submit()">
            <?php else: ?>
                <input type="month" name="period" value="<?php echo htmlspecialchars($period); ?>" onchange="this.form.submit()">
            <?php endif; ?>
        </form>
        <div class="pay-toolbar">
            <a class="mbtn" href="payroll_reports?report=<?php echo urlencode($report); ?>&<?php echo ($report === 'annual' || $report === 'employee') ? 'year=' . urlencode($year) : 'period=' . urlencode($period); ?>&export=csv"><span class="mi mi-description"></span> Export CSV</a>
            <button type="button" class="mbtn primary" onclick="window.print()"><span class="mi mi-print"></span> Print</button>
        </div>
    </div>
    <div class="table-container">
        <table class="data-table">
            <thead><tr>
                <?php foreach ($headings as $i => $h): ?>
                <th class="<?php echo $i > 0 ? 'num' : ''; ?>"><?php echo htmlspecialchars($h); ?></th>
                <?php endforeach; ?>
            </tr></thead>
            <tbody>
                <?php if (empty($rows)): ?>
                <tr><td colspan="<?php echo count($headings); ?>">No data for the selected period.</td></tr>
                <?php endif; ?>
                <?php foreach ($rows as $r): ?>
                <tr>
                    <?php foreach ($r as $i => $v): ?>
                    <td class="<?php echo $i > 0 ? 'num' : ''; ?>"><?php echo is_float($v) ? payroll_fmt($v) : htmlspecialchars((string)$v); ?></td>
                    <?php endforeach; ?>
                </tr>
                <?php endforeach; ?>
            </tbody>
            <?php if (!empty($rows) && $totals): ?>
            <tfoot>
                <tr>
                    <?php foreach ($totals as $i => $v): ?>
                    <td class="<?php echo $i > 0 ? 'num' : ''; ?>"><strong><?php echo $v === null ? ($i === 0 ? 'Total' : '') : (is_float($v) ? payroll_fmt($v) : htmlspecialchars((string)$v)); ?></strong></td>
                    <?php endforeach; ?>
                </tr>
            </tfoot>
            <?php endif; ?>
        </table>
    </div>
</div>

<div class="card">
    <div class="card-header"><div><h3 class="card-title">Available reports</h3><p class="card-sub">Select a report to generate</p></div></div>
    <div style="padding:14px; display:flex; gap:8px; flex-wrap:wrap;">
        <?php foreach ($reports as $key => $label): ?>
        <a class="mbtn <?php echo $key === $report ? 'primary' : ''; ?>" href="payroll_reports?report=<?php echo urlencode($key); ?><?php echo ($key === 'annual' || $key === 'employee') ? '&year=' . urlencode($year) : '&period=' . urlencode($period); ?>"><?php echo htmlspecialchars($label); ?></a>
        <?php endforeach; ?>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
