<?php
/**
 * Secretariat — printable meeting attendance register.
 *
 * Generates a register with blank lines for names and signatures, so attendees
 * can be written in and sign by hand. Open either for a saved meeting
 * (?meeting_id=) or as a blank register (?title=&date=&venue=&rows=).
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

function ar_e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$meeting_id = (int)($_GET['meeting_id'] ?? 0);
$title    = trim((string)($_GET['title'] ?? ''));
$date     = trim((string)($_GET['date'] ?? ''));
$venue    = trim((string)($_GET['venue'] ?? ''));
$chair    = trim((string)($_GET['organizer'] ?? ''));
$rows     = (int)($_GET['rows'] ?? 0);
$show_phone = !empty($_GET['phone']);
$attendees = [];

if ($meeting_id > 0) {
    $stmt = $db->prepare("SELECT * FROM secretariat_meetings WHERE id = ?");
    $stmt->execute([$meeting_id]);
    $meeting = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($meeting) {
        $title = (string)$meeting['title'];
        $date  = (string)$meeting['meeting_date'];
        $venue = (string)($meeting['venue'] ?? '');
        $chair = (string)($meeting['organizer'] ?? '');
        $raw = trim((string)($meeting['attendees'] ?? ''));
        if ($raw !== '') {
            $attendees = array_values(array_filter(array_map('trim', preg_split('/[\r\n,;]+/', $raw)), static fn($a) => $a !== ''));
        }
    }
}

if ($title === '') {
    $title = 'Meeting Attendance Register';
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    $date = date('Y-m-d');
}

// Work out how many rows to print.
$min_rows = max(count($attendees) + 12, 20);
if ($rows <= 0) {
    $rows = $min_rows;
}
$rows = max(5, min(80, $rows));

$school = function_exists('getSchoolSettings') ? getSchoolSettings() : [];
$school_name = trim((string)($school['school_name'] ?? '')) ?: 'School Management System';
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Attendance Register - <?php echo ar_e($title); ?></title>
    <style>
        @media print {
            .no-print { display: none !important; }
            @page { margin: 1cm; }
            body { margin: 0; }
            .sheet { border: 0; }
        }
        body { font-family: Arial, sans-serif; margin: 20px; color: #111; }
        .toolbar { text-align: right; margin-bottom: 12px; }
        .toolbar button { padding: 8px 16px; font-size: 13px; border: 1px solid #111; border-radius: 6px; background: #111; color: #fff; cursor: pointer; }
        .sheet { border: 1px solid #ddd; border-radius: 8px; padding: 22px; }
        .header { text-align: center; margin-bottom: 18px; border-bottom: 2px solid #111; padding-bottom: 12px; }
        .header h1 { margin: 0; font-size: 22px; }
        .header h2 { margin: 6px 0 0; font-size: 14px; font-weight: normal; color: #555; letter-spacing: 1px; text-transform: uppercase; }
        .details { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
        .details td { padding: 5px 8px; font-size: 12.5px; vertical-align: top; }
        .details .lbl { width: 110px; color: #666; text-transform: uppercase; font-size: 10px; letter-spacing: .5px; font-weight: bold; }
        .details .val { border-bottom: 1px solid #ccc; }
        table.reg { width: 100%; border-collapse: collapse; }
        table.reg th, table.reg td { border: 1px solid #999; padding: 6px 8px; font-size: 12px; }
        table.reg th { background: #f2f2f2; text-transform: uppercase; font-size: 10px; letter-spacing: .4px; color: #333; }
        table.reg td { height: 30px; }
        table.reg td.no { width: 40px; text-align: center; color: #666; }
        table.reg td.phone, table.reg th.phone { width: 150px; }
        table.reg td.sig { width: 180px; }
        .signoff { margin-top: 26px; display: flex; justify-content: space-between; gap: 40px; }
        .signoff div { flex: 1; font-size: 12px; color: #444; }
        .signoff .line { border-top: 1px solid #333; margin-top: 34px; padding-top: 4px; }
        .footer { margin-top: 24px; font-size: 10.5px; color: #999; text-align: center; }
    </style>
</head>
<body>
    <div class="toolbar no-print">
        <button type="button" onclick="window.print()">Print / Save as PDF</button>
    </div>

    <div class="sheet">
        <div class="header">
            <h1><?php echo ar_e($school_name); ?></h1>
            <h2>Meeting Attendance Register</h2>
        </div>

        <table class="details">
            <tr>
                <td class="lbl">Meeting</td>
                <td class="val"><?php echo ar_e($title); ?></td>
                <td class="lbl">Date</td>
                <td class="val"><?php echo ar_e(date('d M Y', strtotime($date))); ?></td>
            </tr>
            <tr>
                <td class="lbl">Venue</td>
                <td class="val"><?php echo ar_e($venue !== '' ? $venue : ' ____________________'); ?></td>
                <td class="lbl">Chairperson</td>
                <td class="val"><?php echo ar_e($chair !== '' ? $chair : ' ____________________'); ?></td>
            </tr>
        </table>

        <table class="reg">
            <thead>
                <tr>
                    <th class="no">S/No</th>
                    <th>Name (write clearly)</th>
                    <?php if ($show_phone): ?><th class="phone">Phone No.</th><?php endif; ?>
                    <th>Designation / Department</th>
                    <th class="sig">Signature</th>
                </tr>
            </thead>
            <tbody>
                <?php for ($i = 0; $i < $rows; $i++): ?>
                <tr>
                    <td class="no"><?php echo $i + 1; ?></td>
                    <td><?php echo isset($attendees[$i]) ? ar_e($attendees[$i]) : ''; ?></td>
                    <?php if ($show_phone): ?><td class="phone"></td><?php endif; ?>
                    <td></td>
                    <td class="sig"></td>
                </tr>
                <?php endfor; ?>
            </tbody>
        </table>

        <div class="signoff">
            <div>
                <div class="line">Prepared by (name &amp; signature)</div>
            </div>
            <div>
                <div class="line">Chairperson (name &amp; signature)</div>
            </div>
        </div>

        <div class="footer">
            <?php echo ar_e($school_name); ?> &middot; Attendance register generated <?php echo ar_e(date('d M Y, g:i A')); ?>
        </div>
    </div>
</body>
</html>
