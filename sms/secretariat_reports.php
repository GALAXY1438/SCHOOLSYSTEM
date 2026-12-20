<?php
/**
 * Secretariat — visitation report (printable / PDF).
 *
 * Opens from the Secretariat → Reports tab. Shows an overview of visitors and
 * meetings for a date range and prints cleanly (use the browser's "Save as PDF").
 */
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';
require_once 'includes/secretariat_core.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();
secretariat_ensure($db);

$is_super = ($_SESSION['role'] ?? '') === 'super_admin';
if (!$is_super && !userHasPermission('secretariat.view')) {
    header('Location: index.php');
    exit;
}

function rpt_e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$rfrom = trim($_GET['rfrom'] ?? '');
$rto   = trim($_GET['rto'] ?? '');
$date_ok = static function (string $d): bool {
    return (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $d);
};
if (!$date_ok($rfrom) || !$date_ok($rto)) {
    $rfrom = date('Y-m-d', strtotime('monday this week'));
    $rto   = date('Y-m-d', strtotime('sunday this week'));
}
if ($rfrom > $rto) {
    [$rfrom, $rto] = [$rto, $rfrom];
}

$s = $db->prepare("SELECT COUNT(*) FROM visitors WHERE visit_date BETWEEN ? AND ?");
$s->execute([$rfrom, $rto]);
$rep_total = (int)$s->fetchColumn();

$s = $db->prepare("SELECT COUNT(*) FROM visitors WHERE visit_date BETWEEN ? AND ? AND status = 'out'");
$s->execute([$rfrom, $rto]);
$rep_out = (int)$s->fetchColumn();
$rep_in = $rep_total - $rep_out;

$s = $db->prepare("SELECT COUNT(*) FROM secretariat_meetings WHERE meeting_date BETWEEN ? AND ?");
$s->execute([$rfrom, $rto]);
$rep_meetings = (int)$s->fetchColumn();

// Daily breakdown.
$vmap = [];
$s = $db->prepare("SELECT visit_date, COUNT(*) AS c,
        SUM(CASE WHEN status = 'out' THEN 1 ELSE 0 END) AS outc
    FROM visitors WHERE visit_date BETWEEN ? AND ? GROUP BY visit_date");
$s->execute([$rfrom, $rto]);
foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $vmap[(string)$row['visit_date']] = $row;
}

$mmap = [];
$s = $db->prepare("SELECT meeting_date, COUNT(*) AS c FROM secretariat_meetings
    WHERE meeting_date BETWEEN ? AND ? GROUP BY meeting_date");
$s->execute([$rfrom, $rto]);
foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $mmap[(string)$row['meeting_date']] = (int)$row['c'];
}

$report_days = [];
$cursor = strtotime($rfrom);
$end = strtotime($rto);
while ($cursor !== false && $cursor <= $end) {
    $d = date('Y-m-d', $cursor);
    $v = $vmap[$d] ?? null;
    $report_days[] = [
        'date'     => $d,
        'visitors' => $v ? (int)$v['c'] : 0,
        'out'      => $v ? (int)$v['outc'] : 0,
        'meetings' => $mmap[$d] ?? 0,
    ];
    $cursor = strtotime('+1 day', $cursor);
}

$s = $db->prepare("SELECT person_to_visit AS label, COUNT(*) AS c FROM visitors
    WHERE visit_date BETWEEN ? AND ? AND person_to_visit IS NOT NULL AND person_to_visit <> ''
    GROUP BY person_to_visit ORDER BY c DESC LIMIT 10");
$s->execute([$rfrom, $rto]);
$top_hosts = $s->fetchAll(PDO::FETCH_ASSOC);

$s = $db->prepare("SELECT department AS label, COUNT(*) AS c FROM visitors
    WHERE visit_date BETWEEN ? AND ? AND department IS NOT NULL AND department <> ''
    GROUP BY department ORDER BY c DESC LIMIT 10");
$s->execute([$rfrom, $rto]);
$top_depts = $s->fetchAll(PDO::FETCH_ASSOC);

// Full visitor list for the period.
$s = $db->prepare("SELECT * FROM visitors WHERE visit_date BETWEEN ? AND ?
    ORDER BY visit_date ASC, id ASC");
$s->execute([$rfrom, $rto]);
$visitor_rows = $s->fetchAll(PDO::FETCH_ASSOC);

$school = function_exists('getSchoolSettings') ? getSchoolSettings() : [];
$school_name = trim((string)($school['school_name'] ?? '')) ?: 'School Management System';
$school_sub  = trim((string)($school['school_motto'] ?? ($school['motto'] ?? '')));
$range_label = date('d M Y', strtotime($rfrom)) . ' to ' . date('d M Y', strtotime($rto));
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Visitation Report - <?php echo rpt_e($range_label); ?></title>
    <style>
        @media print {
            .no-print { display: none !important; }
            @page { margin: 1cm; }
            body { margin: 0; }
        }
        body { font-family: Arial, sans-serif; margin: 20px; color: #333; }
        .header { text-align: center; margin-bottom: 24px; border-bottom: 3px solid #111; padding-bottom: 16px; }
        .header h1 { margin: 0; font-size: 24px; }
        .header h2 { margin: 8px 0 0; color: #666; font-size: 15px; font-weight: normal; }
        .toolbar { text-align: right; margin-bottom: 12px; }
        .toolbar button { padding: 8px 16px; font-size: 13px; border: 1px solid #111; border-radius: 6px; background: #111; color: #fff; cursor: pointer; }
        .summary-cards { display: grid; grid-template-columns: repeat(4, 1fr); gap: 12px; margin-bottom: 24px; }
        .summary-card { padding: 14px; border: 1px solid #ddd; border-radius: 8px; text-align: center; }
        .summary-card h4 { margin: 0 0 6px; font-size: 12px; text-transform: uppercase; letter-spacing: .5px; color: #666; }
        .summary-card .amount { font-size: 22px; font-weight: bold; margin: 0; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
        table thead { background: #f2f2f2; }
        th, td { border: 1px solid #ddd; padding: 7px 9px; font-size: 12px; text-align: left; }
        th { font-weight: 600; text-transform: uppercase; letter-spacing: .3px; font-size: 10.5px; color: #444; }
        h3 { font-size: 15px; border-bottom: 2px solid #111; padding-bottom: 6px; margin: 22px 0 12px; }
        .two-col { display: grid; grid-template-columns: 1fr 1fr; gap: 24px; }
        .muted { color: #888; text-align: center; padding: 12px; }
        .footer { margin-top: 30px; font-size: 11px; color: #888; text-align: center; border-top: 1px solid #ddd; padding-top: 10px; }
    </style>
</head>
<body>
    <div class="toolbar no-print">
        <button type="button" onclick="window.print()">Print / Save as PDF</button>
    </div>

    <div class="header">
        <h1><?php echo rpt_e($school_name); ?></h1>
        <h2>Visitation Report</h2>
        <h2 style="font-size:13px;"><?php echo rpt_e($range_label); ?></h2>
        <?php if ($school_sub !== ''): ?><h2 style="font-size:12px;"><?php echo rpt_e($school_sub); ?></h2><?php endif; ?>
    </div>

    <div class="summary-cards">
        <div class="summary-card"><h4>Total visitors</h4><p class="amount"><?php echo $rep_total; ?></p></div>
        <div class="summary-card"><h4>Checked out</h4><p class="amount"><?php echo $rep_out; ?></p></div>
        <div class="summary-card"><h4>In premises</h4><p class="amount"><?php echo $rep_in; ?></p></div>
        <div class="summary-card"><h4>Meetings</h4><p class="amount"><?php echo $rep_meetings; ?></p></div>
    </div>

    <h3>Daily breakdown</h3>
    <table>
        <thead>
            <tr><th>Date</th><th>Day</th><th>Visitors</th><th>Checked out</th><th>Meetings</th></tr>
        </thead>
        <tbody>
            <?php foreach ($report_days as $day): ?>
            <tr>
                <td><?php echo rpt_e(date('d M Y', strtotime($day['date']))); ?></td>
                <td><?php echo rpt_e(date('D', strtotime($day['date']))); ?></td>
                <td><?php echo (int)$day['visitors']; ?></td>
                <td><?php echo (int)$day['out']; ?></td>
                <td><?php echo (int)$day['meetings']; ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <div class="two-col">
        <div>
            <h3>Top hosts</h3>
            <table>
                <thead><tr><th>Host</th><th>Visits</th></tr></thead>
                <tbody>
                    <?php if (empty($top_hosts)): ?>
                    <tr><td colspan="2" class="muted">No data</td></tr>
                    <?php endif; ?>
                    <?php foreach ($top_hosts as $h): ?>
                    <tr><td><?php echo rpt_e($h['label']); ?></td><td><?php echo (int)$h['c']; ?></td></tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div>
            <h3>Top departments</h3>
            <table>
                <thead><tr><th>Department</th><th>Visits</th></tr></thead>
                <tbody>
                    <?php if (empty($top_depts)): ?>
                    <tr><td colspan="2" class="muted">No data</td></tr>
                    <?php endif; ?>
                    <?php foreach ($top_depts as $d): ?>
                    <tr><td><?php echo rpt_e($d['label']); ?></td><td><?php echo (int)$d['c']; ?></td></tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <h3>Visitor log (<?php echo count($visitor_rows); ?>)</h3>
    <table>
        <thead>
            <tr>
                <th>Date</th>
                <th>Visitor</th>
                <th>Phone</th>
                <th>Visiting</th>
                <th>Department</th>
                <th>Purpose</th>
                <th>Badge</th>
                <th>In</th>
                <th>Out</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($visitor_rows)): ?>
            <tr><td colspan="10" class="muted">No visitors in this period.</td></tr>
            <?php endif; ?>
            <?php foreach ($visitor_rows as $v): ?>
            <tr>
                <td><?php echo rpt_e(date('d M Y', strtotime($v['visit_date']))); ?></td>
                <td><?php echo rpt_e($v['full_name']); ?></td>
                <td><?php echo rpt_e($v['phone'] ?: '-'); ?></td>
                <td><?php echo rpt_e($v['person_to_visit'] ?: '-'); ?></td>
                <td><?php echo rpt_e($v['department'] ?: '-'); ?></td>
                <td><?php echo rpt_e($v['purpose'] ?: '-'); ?></td>
                <td><?php echo rpt_e($v['badge_no'] ?: '-'); ?></td>
                <td><?php echo $v['time_in'] ? rpt_e(date('g:i A', strtotime($v['time_in']))) : '-'; ?></td>
                <td><?php echo $v['time_out'] ? rpt_e(date('g:i A', strtotime($v['time_out']))) : '-'; ?></td>
                <td><?php echo $v['status'] === 'out' ? 'Out' : 'In'; ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <div class="footer">
        Generated on <?php echo rpt_e(date('d M Y, g:i A')); ?> &middot; Secretariat
    </div>
</body>
</html>
