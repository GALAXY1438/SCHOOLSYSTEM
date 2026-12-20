<?php
/**
 * Clearance — printable register of certificates collected (alumni list).
 *
 * Hard-copy list that carries a blank signature line for the collector.
 */
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';
require_once 'includes/clearance_core.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();
clearance_ensure($db);

$is_super = ($_SESSION['role'] ?? '') === 'super_admin';
if (!$is_super && !userHasPermission('clearance.view')) {
    header('Location: index.php');
    exit;
}

$from = trim($_GET['from'] ?? '');
$to = trim($_GET['to'] ?? '');
$date_ok = static fn(string $d): bool => (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $d);
if (!$date_ok($from)) { $from = ''; }
if (!$date_ok($to)) { $to = ''; }

$type = $_GET['type'] ?? '';
if ($type !== '' && !array_key_exists($type, clearance_certificate_types())) {
    $type = '';
}

$sql = "SELECT * FROM clearance_collections WHERE 1 = 1";
$params = [];
if ($from !== '') { $sql .= " AND collected_date >= ?"; $params[] = $from; }
if ($to !== '') { $sql .= " AND collected_date <= ?"; $params[] = $to; }
if ($type !== '') { $sql .= " AND certificate_type = ?"; $params[] = $type; }
$sql .= " ORDER BY collected_date ASC, id ASC";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

$settings = function_exists('getSchoolSettings') ? getSchoolSettings() : [];
$school_name = trim((string)($settings['school_name'] ?? '')) ?: 'School Name';
$school_address = trim((string)($settings['school_address'] ?? ''));
$logo = trim((string)($settings['school_logo'] ?? ''));

$range_label = 'All records';
if ($from !== '' || $to !== '') {
    $range_label = ($from !== '' ? date('d M Y', strtotime($from)) : 'Start')
                 . ' – ' . ($to !== '' ? date('d M Y', strtotime($to)) : 'Today');
}
$type_label = $type !== '' ? clearance_certificate_label($type) : 'All certificates';

function clrl_e($v): string
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Certificates Collected - <?php echo clrl_e($school_name); ?></title>
<style>
* { box-sizing: border-box; }
body { font-family: 'Segoe UI', Roboto, Arial, sans-serif; margin: 0; background: #eef0f3; color: #1a1a1a; }
.toolbar { position: sticky; top: 0; background: #fff; border-bottom: 1px solid #d5d9df; padding: 10px 16px; display: flex; gap: 8px; align-items: center; justify-content: space-between; flex-wrap: wrap; }
.toolbar form { display: flex; gap: 8px; align-items: flex-end; flex-wrap: wrap; }
.field { display: flex; flex-direction: column; gap: 3px; }
.field label { font-size: 10px; font-weight: 600; letter-spacing: .4px; text-transform: uppercase; color: #5f6368; }
.field input, .field select { height: 32px; padding: 0 9px; border: 1px solid #b9bec6; border-radius: 6px; font-family: inherit; font-size: 12.5px; background: #fff; color: #1a1a1a; }
.btn { height: 32px; padding: 0 14px; border: 1px solid #b9bec6; border-radius: 6px; background: #fff; color: #1a1a1a; font-family: inherit; font-size: 12.5px; font-weight: 500; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; }
.btn.primary { background: #1a1a1a; color: #fff; border-color: #1a1a1a; }
.sheet { background: #fff; max-width: 1000px; margin: 20px auto; padding: 30px 34px 40px; box-shadow: 0 2px 10px rgba(0,0,0,.08); }
.head { display: flex; align-items: center; gap: 14px; border-bottom: 2px solid #1a1a1a; padding-bottom: 12px; }
.head img { width: 60px; height: 60px; object-fit: contain; }
.head .names h1 { margin: 0; font-size: 21px; letter-spacing: 1px; text-transform: uppercase; }
.head .names .meta { font-size: 11.5px; color: #555; margin-top: 3px; }
.title { text-align: center; font-size: 15px; font-weight: 700; letter-spacing: 2px; text-transform: uppercase; margin: 18px 0 3px; }
.subtitle { text-align: center; font-size: 12px; color: #555; margin-bottom: 16px; }
table { width: 100%; border-collapse: collapse; font-size: 12px; }
th, td { border: 1px solid #333; padding: 6px 8px; text-align: left; vertical-align: middle; }
th { background: #f0f1f3; font-size: 10.5px; text-transform: uppercase; letter-spacing: .4px; }
td.sig { height: 30px; }
.totals { margin-top: 12px; font-size: 12px; color: #333; }
.note { font-size: 11px; color: #666; margin-top: 20px; font-style: italic; }
@media print {
    body { background: #fff; }
    .toolbar { display: none !important; }
    .sheet { box-shadow: none; margin: 0; max-width: none; padding: 10mm 12mm; }
    @page { size: A4 landscape; margin: 8mm; }
}
</style>
</head>
<body>
<div class="toolbar">
    <form method="GET">
        <div class="field">
            <label>From</label>
            <input type="date" name="from" value="<?php echo clrl_e($from); ?>">
        </div>
        <div class="field">
            <label>To</label>
            <input type="date" name="to" value="<?php echo clrl_e($to); ?>">
        </div>
        <div class="field">
            <label>Certificate</label>
            <select name="type">
                <option value="">All certificates</option>
                <?php foreach (clearance_certificate_types() as $k => $label): ?>
                <option value="<?php echo clrl_e($k); ?>" <?php echo $type === $k ? 'selected' : ''; ?>><?php echo clrl_e($label); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="btn">Apply</button>
        <button type="button" class="btn primary" onclick="window.print()">Print</button>
        <button type="button" class="btn" onclick="window.close()">Close</button>
    </form>
</div>

<div class="sheet">
    <div class="head">
        <?php if ($logo !== '' && is_file($logo)): ?>
        <img src="<?php echo clrl_e($logo); ?>" alt="Logo">
        <?php endif; ?>
        <div class="names">
            <h1><?php echo clrl_e($school_name); ?></h1>
            <div class="meta"><?php echo clrl_e($school_address); ?></div>
        </div>
    </div>

    <div class="title">Register of Certificates Collected</div>
    <div class="subtitle"><?php echo clrl_e($type_label); ?> &nbsp;&middot;&nbsp; <?php echo clrl_e($range_label); ?></div>

    <table>
        <thead>
            <tr>
                <th style="width:34px;">#</th>
                <th style="width:90px;">Date</th>
                <th>Student / Alumnus</th>
                <th style="width:110px;">Admission No.</th>
                <th style="width:170px;">Certificate</th>
                <th style="width:55px;">Copies</th>
                <th>Collected by</th>
                <th style="width:110px;">ID No.</th>
                <th style="width:150px;">Signature</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($rows)): ?>
            <tr><td colspan="9" style="text-align:center; color:#777;">No certificates recorded for this selection.</td></tr>
            <?php else: $n = 0; $total_copies = 0; foreach ($rows as $r): $n++; $total_copies += (int)$r['copies']; ?>
            <tr>
                <td><?php echo $n; ?></td>
                <td><?php echo clrl_e(date('d M Y', strtotime($r['collected_date']))); ?></td>
                <td><?php echo clrl_e($r['student_name']); ?></td>
                <td><?php echo clrl_e($r['admission_number'] ?: ''); ?></td>
                <td><?php echo clrl_e(clearance_certificate_label($r['certificate_type'])); ?></td>
                <td style="text-align:center;"><?php echo (int)$r['copies']; ?></td>
                <td><?php echo clrl_e($r['collected_by'] ?: ''); ?></td>
                <td><?php echo clrl_e($r['collector_id_number'] ?: ''); ?></td>
                <td class="sig"><?php echo clrl_e($r['signature'] ?: ''); ?></td>
            </tr>
            <?php endforeach; endif; ?>
        </tbody>
    </table>

    <div class="totals">
        Total records: <strong><?php echo isset($n) ? $n : 0; ?></strong>
        &nbsp;&middot;&nbsp; Total copies: <strong><?php echo isset($total_copies) ? $total_copies : 0; ?></strong>
    </div>

    <div class="note">Signature column is signed by the person collecting the certificate. Printed on <?php echo clrl_e(date('d M Y, H:i')); ?>.</div>
</div>
</body>
</html>
