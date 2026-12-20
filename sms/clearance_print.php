<?php
/**
 * Clearance — printable Student Clearance Form.
 *
 * Lists every school department as a sign-off row (department, cleared &
 * remarks, signature/date). When the school has uploaded its own clearance
 * form (Templates tab), a button opens that custom form instead.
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

$id = (int)($_GET['id'] ?? 0);
$blank = !empty($_GET['blank']) && $id === 0;

if ($id > 0) {
    $stmt = $db->prepare("SELECT * FROM clearances WHERE id = ?");
    $stmt->execute([$id]);
    $c = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$c) {
        http_response_code(404);
        echo 'Clearance record not found.';
        exit;
    }

    $d = $db->prepare("SELECT * FROM clearance_departments WHERE clearance_id = ? ORDER BY id");
    $d->execute([$id]);
    $deps = $d->fetchAll(PDO::FETCH_ASSOC);
} elseif ($blank) {
    // Blank system template: empty fields plus every department as a sign-off row.
    $c = [
        'student_name' => '', 'admission_number' => '', 'upi_number' => '',
        'class_name' => '', 'reason' => '', 'destination' => '',
        'request_date' => date('Y-m-d'), 'status' => '', 'cleared_date' => null,
        'clearance_type' => '',
    ];
    $deps = [];
    foreach (clearance_department_names($db) as $dept_name) {
        $deps[] = ['department' => $dept_name, 'status' => 'pending', 'remarks' => ''];
    }
} else {
    http_response_code(400);
    echo 'No clearance selected.';
    exit;
}

$settings = function_exists('getSchoolSettings') ? getSchoolSettings() : [];
$school_name = trim((string)($settings['school_name'] ?? '')) ?: 'School Name';
$school_address = trim((string)($settings['school_address'] ?? ''));
$school_phone = trim((string)($settings['school_phone'] ?? ($settings['school_mobile'] ?? '')));
$school_email = trim((string)($settings['school_email'] ?? ''));
$logo = trim((string)($settings['school_logo'] ?? ''));

$custom = clearance_active_template($db, 'clearance');

$display_name = $blank ? 'Blank Template' : $c['student_name'];

function clrp_e($v): string
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Clearance Form - <?php echo clrp_e($display_name); ?></title>
<style>
* { box-sizing: border-box; }
body { font-family: 'Segoe UI', Roboto, Arial, sans-serif; margin: 0; background: #eef0f3; color: #1a1a1a; }
.toolbar { position: sticky; top: 0; background: #fff; border-bottom: 1px solid #d5d9df; padding: 10px 16px; display: flex; gap: 8px; align-items: center; justify-content: space-between; flex-wrap: wrap; }
.toolbar .tb-title { font-size: 13px; color: #5f6368; }
.btn { height: 34px; padding: 0 14px; border: 1px solid #b9bec6; border-radius: 6px; background: #fff; color: #1a1a1a; font-family: inherit; font-size: 13px; font-weight: 500; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; }
.btn.primary { background: #1a1a1a; color: #fff; border-color: #1a1a1a; }
.sheet { background: #fff; max-width: 820px; margin: 20px auto; padding: 34px 40px 48px; box-shadow: 0 2px 10px rgba(0,0,0,.08); }
.head { display: flex; align-items: center; gap: 16px; border-bottom: 3px double #1a1a1a; padding-bottom: 14px; margin-bottom: 6px; }
.head img { width: 70px; height: 70px; object-fit: contain; }
.head .names { flex: 1; text-align: center; }
.head .names h1 { margin: 0; font-size: 23px; letter-spacing: 1px; text-transform: uppercase; }
.head .names .meta { font-size: 11.5px; color: #444; margin-top: 3px; }
.title { text-align: center; font-size: 16px; font-weight: 700; letter-spacing: 3px; text-transform: uppercase; margin: 18px 0 4px; }
.subtitle { text-align: center; font-size: 12px; color: #555; margin-bottom: 18px; }
.info { display: grid; grid-template-columns: 1fr 1fr; gap: 8px 30px; font-size: 13px; margin-bottom: 18px; }
.info .row { display: flex; border-bottom: 1px dotted #999; padding: 5px 0; }
.info .row .lbl { width: 150px; color: #555; }
.info .row .val { flex: 1; font-weight: 600; }
table { width: 100%; border-collapse: collapse; font-size: 12.5px; margin-top: 6px; }
th, td { border: 1px solid #333; padding: 7px 9px; text-align: left; vertical-align: middle; }
th { background: #f0f1f3; font-size: 11px; text-transform: uppercase; letter-spacing: .5px; }
td.sig { height: 42px; }
.statement { font-size: 12.5px; line-height: 1.6; margin: 18px 0; }
.foot { display: flex; justify-content: space-between; gap: 20px; margin-top: 34px; font-size: 12px; }
.foot .line { flex: 1; border-top: 1px solid #333; padding-top: 5px; text-align: center; }
.note { font-size: 11px; color: #666; margin-top: 22px; font-style: italic; }
@media print {
    body { background: #fff; }
    .toolbar { display: none !important; }
    .sheet { box-shadow: none; margin: 0; max-width: none; padding: 10mm 12mm; }
    @page { size: A4 portrait; margin: 10mm; }
}
</style>
</head>
<body>
<div class="toolbar">
    <span class="tb-title">Clearance Form &mdash; <?php echo clrp_e($display_name); ?></span>
    <span>
        <?php if ($custom): ?>
        <a class="btn" href="<?php echo clrp_e($custom['file_path']); ?>" target="_blank">Use school's own form</a>
        <?php endif; ?>
        <button class="btn primary" onclick="window.print()">Print</button>
        <button class="btn" onclick="window.close()">Close</button>
    </span>
</div>

<div class="sheet">
    <div class="head">
        <?php if ($logo !== '' && is_file($logo)): ?>
        <img src="<?php echo clrp_e($logo); ?>" alt="Logo">
        <?php endif; ?>
        <div class="names">
            <h1><?php echo clrp_e($school_name); ?></h1>
            <div class="meta">
                <?php echo clrp_e($school_address); ?>
                <?php if ($school_phone !== ''): ?> &nbsp;&middot;&nbsp; Tel: <?php echo clrp_e($school_phone); ?><?php endif; ?>
                <?php if ($school_email !== ''): ?> &nbsp;&middot;&nbsp; <?php echo clrp_e($school_email); ?><?php endif; ?>
            </div>
        </div>
    </div>

    <div class="title">Student Clearance Form</div>
    <div class="subtitle"><?php echo clrp_e(clearance_type_label($c['clearance_type'])); ?> Clearance</div>

    <div class="info">
        <?php $dash = $blank ? '' : '-'; ?>
        <div class="row"><span class="lbl">Student name</span><span class="val"><?php echo clrp_e($c['student_name'] ?: $dash); ?></span></div>
        <div class="row"><span class="lbl">Admission No.</span><span class="val"><?php echo clrp_e($c['admission_number'] ?: $dash); ?></span></div>
        <div class="row"><span class="lbl">UPI / ULI No.</span><span class="val"><?php echo clrp_e($c['upi_number'] ?: $dash); ?></span></div>
        <div class="row"><span class="lbl">Class</span><span class="val"><?php echo clrp_e($c['class_name'] ?: $dash); ?></span></div>
        <div class="row"><span class="lbl">Reason</span><span class="val"><?php echo clrp_e($c['reason'] ?: $dash); ?></span></div>
        <div class="row"><span class="lbl">Destination</span><span class="val"><?php echo clrp_e($c['destination'] ?: $dash); ?></span></div>
        <div class="row"><span class="lbl">Date opened</span><span class="val"><?php echo $blank ? '' : clrp_e(date('d M Y', strtotime($c['request_date']))); ?></span></div>
        <?php if (!$blank): ?>
        <div class="row"><span class="lbl">Status</span><span class="val"><?php echo clrp_e(clearance_statuses()[$c['status']] ?? $c['status']); ?><?php echo $c['cleared_date'] ? ' (' . clrp_e(date('d M Y', strtotime($c['cleared_date']))) . ')' : ''; ?></span></div>
        <?php endif; ?>
    </div>

    <table>
        <thead>
            <tr>
                <th style="width:34px;">#</th>
                <th>Department / Office</th>
                <th style="width:90px;">Cleared</th>
                <th>Remarks</th>
                <th style="width:170px;">Signature &amp; Date</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($deps)): ?>
            <tr><td colspan="5" style="text-align:center; color:#777;">No departments configured.</td></tr>
            <?php else: foreach ($deps as $i => $dep): ?>
            <tr>
                <td><?php echo $i + 1; ?></td>
                <td><?php echo clrp_e($dep['department']); ?></td>
                <td style="text-align:center;"><?php echo $dep['status'] === 'cleared' ? '&#10003;' : ''; ?></td>
                <td><?php echo clrp_e($dep['remarks'] ?: ''); ?></td>
                <td class="sig"></td>
            </tr>
            <?php endforeach; endif; ?>
        </tbody>
    </table>

    <div class="statement">
        The above named student has been cleared by all the departments listed above, and has returned
        all school property in his/her possession. This form authorises the release of the student's
        certificates and records.
    </div>

    <div class="foot">
        <div class="line">Class Teacher<br>Name &amp; Signature</div>
        <div class="line">Finance / Bursar<br>Name &amp; Signature</div>
        <div class="line">Principal<br>Name &amp; Signature &amp; School Stamp</div>
    </div>

    <div class="note">Printed on <?php echo clrp_e(date('d M Y, H:i')); ?>.</div>
</div>

<script>
if (window.location.search.indexOf('auto=1') !== -1) { window.print(); }
</script>
</body>
</html>
