<?php
/**
 * Clearance — printable certificate.
 *
 * Certificate type chosen with ?type=clearance|good_conduct|school_leaving.
 * If the school uploaded its own form for that certificate (Templates tab),
 * a button opens the custom form; otherwise the generated certificate prints.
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
$type = $_GET['type'] ?? 'school_leaving';
if (!array_key_exists($type, clearance_certificate_types())) {
    $type = 'school_leaving';
}

$stmt = $db->prepare("SELECT * FROM clearances WHERE id = ?");
$stmt->execute([$id]);
$c = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$c) {
    http_response_code(404);
    echo 'Clearance record not found.';
    exit;
}

$settings = function_exists('getSchoolSettings') ? getSchoolSettings() : [];
$school_name = trim((string)($settings['school_name'] ?? '')) ?: 'School Name';
$school_address = trim((string)($settings['school_address'] ?? ''));
$school_phone = trim((string)($settings['school_phone'] ?? ($settings['school_mobile'] ?? '')));
$school_email = trim((string)($settings['school_email'] ?? ''));
$logo = trim((string)($settings['school_logo'] ?? ''));
$principal = trim((string)($settings['principal_name'] ?? ''));
$signature = trim((string)($settings['school_signature'] ?? ''));

$custom = clearance_active_template($db, $type);

$cert_title = strtoupper(clearance_certificate_label($type));
$left_date = $c['cleared_date'] ?: $c['request_date'];

function clrc_e($v): string
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?php echo clrc_e($cert_title); ?> - <?php echo clrc_e($c['student_name']); ?></title>
<style>
* { box-sizing: border-box; }
body { font-family: Georgia, 'Times New Roman', serif; margin: 0; background: #eef0f3; color: #14202b; }
.toolbar { position: sticky; top: 0; background: #fff; border-bottom: 1px solid #d5d9df; padding: 10px 16px; display: flex; gap: 8px; align-items: center; justify-content: space-between; flex-wrap: wrap; font-family: 'Segoe UI', Arial, sans-serif; }
.toolbar .tb-title { font-size: 13px; color: #5f6368; }
.btn { height: 34px; padding: 0 14px; border: 1px solid #b9bec6; border-radius: 6px; background: #fff; color: #1a1a1a; font-family: inherit; font-size: 13px; font-weight: 500; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; }
.btn.primary { background: #1a1a1a; color: #fff; border-color: #1a1a1a; }
.sheet { background: #fff; max-width: 820px; margin: 20px auto; padding: 44px 54px 54px; box-shadow: 0 2px 10px rgba(0,0,0,.08); position: relative; }
.frame { border: 6px double #8a6d3b; padding: 34px 30px; min-height: 480px; }
.head { text-align: center; }
.head img { width: 74px; height: 74px; object-fit: contain; margin-bottom: 6px; }
.head h1 { margin: 0; font-size: 26px; letter-spacing: 2px; text-transform: uppercase; color: #8a6d3b; }
.head .meta { font-family: 'Segoe UI', Arial, sans-serif; font-size: 11.5px; color: #555; margin-top: 4px; }
.cert-title { text-align: center; font-size: 22px; letter-spacing: 4px; text-transform: uppercase; margin: 30px 0 4px; border-bottom: 2px solid #8a6d3b; display: inline-block; padding-bottom: 6px; }
.cert-title-wrap { text-align: center; }
.body-text { font-size: 15px; line-height: 2.1; margin: 28px 0 0; text-align: justify; }
.fill { font-weight: bold; border-bottom: 1px dotted #333; padding: 0 6px; font-style: italic; }
.sign { margin-top: 60px; display: flex; justify-content: space-between; align-items: flex-end; }
.sign .block { text-align: center; font-family: 'Segoe UI', Arial, sans-serif; font-size: 12px; }
.sign .block img { max-height: 46px; display: block; margin: 0 auto 4px; }
.sign .line { border-top: 1px solid #333; width: 210px; padding-top: 5px; }
.seal { width: 100px; height: 100px; border: 2px dashed #8a6d3b; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: #8a6d3b; font-family: 'Segoe UI', Arial, sans-serif; font-size: 9px; text-align: center; text-transform: uppercase; }
.ref { position: absolute; top: 22px; right: 30px; font-family: 'Segoe UI', Arial, sans-serif; font-size: 11px; color: #666; }
@media print {
    body { background: #fff; }
    .toolbar { display: none !important; }
    .sheet { box-shadow: none; margin: 0; max-width: none; padding: 12mm 14mm; }
    .frame { min-height: auto; }
    @page { size: A4 portrait; margin: 10mm; }
}
</style>
</head>
<body>
<div class="toolbar">
    <span class="tb-title"><?php echo clrc_e(clearance_certificate_label($type)); ?> &mdash; <?php echo clrc_e($c['student_name']); ?></span>
    <span>
        <?php if ($custom): ?>
        <a class="btn" href="<?php echo clrc_e($custom['file_path']); ?>" target="_blank">Use school's own form</a>
        <?php endif; ?>
        <button class="btn primary" onclick="window.print()">Print</button>
        <button class="btn" onclick="window.close()">Close</button>
    </span>
</div>

<div class="sheet">
    <div class="ref">Ref: CLR/<?php echo (int)$c['id']; ?>/<?php echo date('Y'); ?></div>
    <div class="frame">
        <div class="head">
            <?php if ($logo !== '' && is_file($logo)): ?>
            <img src="<?php echo clrc_e($logo); ?>" alt="Logo">
            <?php endif; ?>
            <h1><?php echo clrc_e($school_name); ?></h1>
            <div class="meta">
                <?php echo clrc_e($school_address); ?>
                <?php if ($school_phone !== ''): ?> &nbsp;&middot;&nbsp; Tel: <?php echo clrc_e($school_phone); ?><?php endif; ?>
                <?php if ($school_email !== ''): ?> &nbsp;&middot;&nbsp; <?php echo clrc_e($school_email); ?><?php endif; ?>
            </div>
        </div>

        <div class="cert-title-wrap"><div class="cert-title"><?php echo clrc_e(clearance_certificate_label($type)); ?></div></div>

        <div class="body-text">
            <?php if ($type === 'good_conduct'): ?>
            This is to certify that <span class="fill"><?php echo clrc_e($c['student_name']); ?></span>
            <?php if (!empty($c['admission_number'])): ?>(Admission No. <span class="fill"><?php echo clrc_e($c['admission_number']); ?></span>)<?php endif; ?>
            <?php if (!empty($c['class_name'])): ?>of <span class="fill"><?php echo clrc_e($c['class_name']); ?></span><?php endif; ?>
            was a student of <?php echo clrc_e($school_name); ?> and maintained <strong>good conduct and discipline</strong>
            throughout his/her stay with us. We wish him/her success in all future endeavours.
            <?php elseif ($type === 'clearance'): ?>
            This is to certify that <span class="fill"><?php echo clrc_e($c['student_name']); ?></span>
            <?php if (!empty($c['admission_number'])): ?>(Admission No. <span class="fill"><?php echo clrc_e($c['admission_number']); ?></span>)<?php endif; ?>
            <?php if (!empty($c['class_name'])): ?>of <span class="fill"><?php echo clrc_e($c['class_name']); ?></span><?php endif; ?>
            has been <strong>fully cleared</strong> by all the departments of <?php echo clrc_e($school_name); ?>
            with effect from <span class="fill"><?php echo clrc_e(date('d M Y', strtotime($left_date))); ?></span>,
            having returned all school property in his/her possession.
            <?php else: ?>
            This is to certify that <span class="fill"><?php echo clrc_e($c['student_name']); ?></span>
            <?php if (!empty($c['admission_number'])): ?>(Admission No. <span class="fill"><?php echo clrc_e($c['admission_number']); ?></span>)<?php endif; ?>
            <?php if (!empty($c['class_name'])): ?>of <span class="fill"><?php echo clrc_e($c['class_name']); ?></span><?php endif; ?>
            was a bonafide student of <?php echo clrc_e($school_name); ?> and has completed his/her studies,
            leaving the school on <span class="fill"><?php echo clrc_e(date('d M Y', strtotime($left_date))); ?></span>.
            This certificate is issued on request for further education or other purposes.
            <?php endif; ?>
        </div>

        <div class="body-text" style="font-size:13px; line-height:1.8; text-align:left;">
            Reason for leaving: <span class="fill"><?php echo clrc_e($c['reason'] ?: clearance_type_label($c['clearance_type'])); ?></span>
            <?php if (!empty($c['destination'])): ?><br>Destination: <span class="fill"><?php echo clrc_e($c['destination']); ?></span><?php endif; ?>
            <br>Date issued: <span class="fill"><?php echo clrc_e(date('d M Y')); ?></span>
        </div>

        <div class="sign">
            <div class="block">
                <?php if ($signature !== '' && is_file($signature)): ?>
                <img src="<?php echo clrc_e($signature); ?>" alt="Signature">
                <?php endif; ?>
                <div class="line"><?php echo $principal !== '' ? clrc_e($principal) : 'Principal'; ?><br>Principal</div>
            </div>
            <div class="seal">School<br>Stamp</div>
        </div>
    </div>
</div>

<script>
if (window.location.search.indexOf('auto=1') !== -1) { window.print(); }
</script>
</body>
</html>
