<?php
/**
 * Boarding — printable occupancy report.
 *
 * Opens from Boarding Management → "Print report". Shows hostel occupancy,
 * bed availability and the active assignment list, and prints cleanly
 * (use the browser's "Save as PDF").
 */
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();
if (!$db) {
    die('Database connection failed!');
}

// Ensure the rooms table exists (created on demand by Boarding Management too).
try {
    $db->exec("CREATE TABLE IF NOT EXISTS hostel_rooms (
        id SERIAL PRIMARY KEY,
        hostel_id INTEGER NOT NULL,
        room_number VARCHAR(40) NOT NULL,
        capacity INTEGER NOT NULL DEFAULT 0,
        notes TEXT DEFAULT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    )");
} catch (Throwable $e) {
    // ignore
}

function bpr_e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/* ── Optional hostel filter ── */
$hostel_filter = (int)($_GET['hostel_id'] ?? 0);
$where_hostel  = $hostel_filter > 0 ? ' AND h.id = ' . $hostel_filter : '';

/* ── Hostels with occupancy + warden ── */
$hostels = [];
try {
    $hostels = $db->query("SELECT h.*,
            COALESCE(u.full_name, u.username, '') AS warden_name,
            COALESCE(u.phone, '') AS warden_phone,
            COUNT(DISTINCT ba.student_id) AS current_occupancy,
            (SELECT COUNT(*) FROM hostel_rooms r WHERE r.hostel_id = h.id) AS rooms_count
        FROM hostels h
        LEFT JOIN staff st ON st.id = h.warden_staff_id
        LEFT JOIN users u ON u.id = st.user_id
        LEFT JOIN boarding_assignments ba ON ba.hostel_id = h.id AND ba.status = 'active'
        WHERE 1=1" . $where_hostel . "
        GROUP BY h.id, u.full_name, u.username, u.phone
        ORDER BY h.hostel_type, h.hostel_name")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $hostels = [];
}

/* ── Rooms + per-room occupancy ── */
$rooms = [];
try {
    $rooms = $db->query("SELECT r.*, h.hostel_name, h.hostel_type,
            (SELECT COUNT(*) FROM boarding_assignments ba
              WHERE ba.hostel_id = r.hostel_id AND ba.room_number = r.room_number AND ba.status = 'active') AS occupied
        FROM hostel_rooms r
        JOIN hostels h ON h.id = r.hostel_id
        WHERE 1=1" . $where_hostel . "
        ORDER BY h.hostel_name, r.room_number")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $rooms = [];
}

/* ── Active assignments ── */
$assignments = [];
try {
    $assignments = $db->query("SELECT ba.*, s.first_name, s.last_name, s.admission_number, c.class_name,
            h.hostel_name, h.hostel_type
        FROM boarding_assignments ba
        JOIN students s ON ba.student_id = s.id
        LEFT JOIN classes c ON s.class_id = c.id
        JOIN hostels h ON ba.hostel_id = h.id
        WHERE ba.status = 'active'" . $where_hostel . "
        ORDER BY h.hostel_name, ba.room_number, ba.bed_number")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $assignments = [];
}

/* ── Figures ── */
$total_beds = 0;
$total_occupied = 0;
$total_rooms = 0;
foreach ($hostels as $h) {
    $total_beds += (int)$h['capacity'];
    $total_occupied += (int)$h['current_occupancy'];
    $total_rooms += (int)$h['rooms_count'];
}
$free_beds = max(0, $total_beds - $total_occupied);
$occupancy_pct = $total_beds > 0 ? round(($total_occupied / $total_beds) * 100, 1) : 0;

$boarders_total = 0;
$boarders_assigned = 0;
try {
    $boarders_total = (int)$db->query("SELECT COUNT(*) FROM students WHERE status = 'active' AND student_type = 'Boarding'")->fetchColumn();
    $boarders_assigned = (int)$db->query("SELECT COUNT(DISTINCT student_id) FROM boarding_assignments WHERE status = 'active'")->fetchColumn();
} catch (Throwable $e) {
    // ignore
}
$boarders_unassigned = max(0, $boarders_total - $boarders_assigned);

$school = function_exists('getSchoolSettings') ? getSchoolSettings() : [];
$school_name = trim((string)($school['school_name'] ?? '')) ?: 'School Management System';
$school_sub  = trim((string)($school['school_motto'] ?? ($school['motto'] ?? '')));
$school_addr = trim((string)($school['school_address'] ?? ''));
$filter_label = '';
if ($hostel_filter > 0) {
    foreach ($hostels as $h) {
        $filter_label = (string)$h['hostel_name'];
        break;
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Boarding Occupancy Report</title>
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
        .header .addr { margin: 6px 0 0; color: #888; font-size: 12px; }
        .toolbar { text-align: right; margin-bottom: 12px; display: flex; gap: 10px; justify-content: flex-end; align-items: center; }
        .toolbar select { padding: 8px 10px; font-size: 13px; border: 1px solid #ccc; border-radius: 6px; }
        .toolbar button { padding: 8px 16px; font-size: 13px; border: 1px solid #111; border-radius: 6px; background: #111; color: #fff; cursor: pointer; }
        .summary-cards { display: grid; grid-template-columns: repeat(6, 1fr); gap: 12px; margin-bottom: 24px; }
        .summary-card { padding: 14px; border: 1px solid #ddd; border-radius: 8px; text-align: center; }
        .summary-card h4 { margin: 0 0 6px; font-size: 11px; text-transform: uppercase; letter-spacing: .5px; color: #666; }
        .summary-card .amount { font-size: 22px; font-weight: bold; margin: 0; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
        table thead { background: #f2f2f2; }
        th, td { border: 1px solid #ddd; padding: 7px 9px; font-size: 12px; text-align: left; }
        th { font-weight: 600; text-transform: uppercase; letter-spacing: .3px; font-size: 10.5px; color: #444; }
        h3 { font-size: 15px; border-bottom: 2px solid #111; padding-bottom: 6px; margin: 22px 0 12px; }
        .bar-wrap { background: #eee; border-radius: 999px; height: 10px; width: 120px; overflow: hidden; }
        .bar-wrap > span { display: block; height: 100%; background: #111; }
        .bar-wrap > span.high { background: #e08a00; }
        .bar-wrap > span.full { background: #c0392b; }
        .tag { font-size: 10.5px; font-weight: 700; padding: 2px 8px; border-radius: 999px; border: 1px solid #ccc; text-transform: uppercase; }
        .tag-boys { color: #1565c0; border-color: #90caf9; }
        .tag-girls { color: #ad1457; border-color: #f48fb1; }
        .muted { color: #888; text-align: center; padding: 12px; }
        .footer { margin-top: 30px; font-size: 11px; color: #888; text-align: center; border-top: 1px solid #ddd; padding-top: 10px; }
        .sign-row { display: flex; gap: 40px; margin-top: 40px; }
        .sign-row > div { flex: 1; border-top: 1px solid #333; padding-top: 6px; font-size: 11px; color: #555; text-align: center; }
    </style>
</head>
<body>
    <div class="toolbar no-print">
        <form method="get" onchange="this.submit()" style="margin:0;">
            <select name="hostel_id">
                <option value="0">All hostels</option>
                <?php foreach ($hostels as $h): ?>
                <option value="<?php echo (int)$h['id']; ?>" <?php echo $hostel_filter === (int)$h['id'] ? 'selected' : ''; ?>>
                    <?php echo bpr_e($h['hostel_name']); ?>
                </option>
                <?php endforeach; ?>
            </select>
        </form>
        <button type="button" onclick="window.print()">Print / Save as PDF</button>
    </div>

    <div class="header">
        <h1><?php echo bpr_e($school_name); ?></h1>
        <h2>Boarding Occupancy Report</h2>
        <h2 style="font-size:13px;"><?php echo $filter_label !== '' ? bpr_e('Hostel: ' . $filter_label) : 'All hostels'; ?> &middot; <?php echo bpr_e(date('d M Y')); ?></h2>
        <?php if ($school_sub !== ''): ?><h2 style="font-size:12px;"><?php echo bpr_e($school_sub); ?></h2><?php endif; ?>
        <?php if ($school_addr !== ''): ?><p class="addr"><?php echo bpr_e($school_addr); ?></p><?php endif; ?>
    </div>

    <div class="summary-cards">
        <div class="summary-card"><h4>Hostels</h4><p class="amount"><?php echo count($hostels); ?></p></div>
        <div class="summary-card"><h4>Rooms</h4><p class="amount"><?php echo $total_rooms; ?></p></div>
        <div class="summary-card"><h4>Total beds</h4><p class="amount"><?php echo $total_beds; ?></p></div>
        <div class="summary-card"><h4>Occupied</h4><p class="amount"><?php echo $total_occupied; ?></p></div>
        <div class="summary-card"><h4>Free beds</h4><p class="amount"><?php echo $free_beds; ?></p></div>
        <div class="summary-card"><h4>Occupancy</h4><p class="amount"><?php echo $occupancy_pct; ?>%</p></div>
    </div>

    <p style="font-size:12px;color:#666;margin:-12px 0 18px;">
        Boarders: <strong><?php echo $boarders_total; ?></strong> &middot;
        Assigned: <strong><?php echo $boarders_assigned; ?></strong> &middot;
        Waiting for a bed: <strong><?php echo $boarders_unassigned; ?></strong>
    </p>

    <h3>Hostel occupancy</h3>
    <table>
        <thead>
            <tr>
                <th>Hostel</th>
                <th>Type</th>
                <th>Warden</th>
                <th>Warden contact</th>
                <th>Rooms</th>
                <th>Beds</th>
                <th>Occupied</th>
                <th>Free</th>
                <th>Occupancy</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($hostels)): ?>
            <tr><td colspan="9" class="muted">No hostels found.</td></tr>
            <?php endif; ?>
            <?php foreach ($hostels as $h):
                $cap = (int)$h['capacity'];
                $occ = (int)$h['current_occupancy'];
                $free = max(0, $cap - $occ);
                $pct = $cap > 0 ? round(($occ / $cap) * 100, 1) : 0;
                $cls = $pct >= 100 ? 'full' : ($pct >= 85 ? 'high' : '');
            ?>
            <tr>
                <td><?php echo bpr_e($h['hostel_name']); ?></td>
                <td><span class="tag <?php echo $h['hostel_type'] === 'girls' ? 'tag-girls' : 'tag-boys'; ?>"><?php echo bpr_e(ucfirst($h['hostel_type'])); ?></span></td>
                <td><?php echo bpr_e($h['warden_name'] !== '' ? $h['warden_name'] : '—'); ?></td>
                <td><?php echo bpr_e(($h['warden_contact'] ?? '') !== '' ? $h['warden_contact'] : ($h['warden_phone'] !== '' ? $h['warden_phone'] : '—')); ?></td>
                <td><?php echo (int)$h['rooms_count']; ?></td>
                <td><?php echo $cap; ?></td>
                <td><?php echo $occ; ?></td>
                <td><?php echo $free; ?></td>
                <td>
                    <div style="display:flex;align-items:center;gap:8px;">
                        <div class="bar-wrap"><span class="<?php echo $cls; ?>" style="width:<?php echo min(100, $pct); ?>%;"></span></div>
                        <span><?php echo $pct; ?>%</span>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <h3>Bed availability by room</h3>
    <table>
        <thead>
            <tr><th>Hostel</th><th>Room</th><th>Capacity</th><th>Occupied</th><th>Free</th><th>Notes</th></tr>
        </thead>
        <tbody>
            <?php if (empty($rooms)): ?>
            <tr><td colspan="6" class="muted">No rooms defined.</td></tr>
            <?php endif; ?>
            <?php foreach ($rooms as $r):
                $rcap = (int)$r['capacity'];
                $rocc = (int)$r['occupied'];
            ?>
            <tr>
                <td><?php echo bpr_e($r['hostel_name']); ?></td>
                <td><?php echo bpr_e($r['room_number']); ?></td>
                <td><?php echo $rcap; ?></td>
                <td><?php echo $rocc; ?></td>
                <td><?php echo max(0, $rcap - $rocc); ?></td>
                <td><?php echo bpr_e($r['notes'] ?? ''); ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <h3>Active assignments (<?php echo count($assignments); ?>)</h3>
    <table>
        <thead>
            <tr>
                <th>#</th>
                <th>Student</th>
                <th>Admission No.</th>
                <th>Class</th>
                <th>Hostel</th>
                <th>Room</th>
                <th>Bed</th>
                <th>Since</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($assignments)): ?>
            <tr><td colspan="8" class="muted">No active assignments.</td></tr>
            <?php endif; ?>
            <?php foreach ($assignments as $i => $a): ?>
            <tr>
                <td><?php echo $i + 1; ?></td>
                <td><?php echo bpr_e(trim(($a['first_name'] ?? '') . ' ' . ($a['last_name'] ?? ''))); ?></td>
                <td><?php echo bpr_e($a['admission_number'] ?? ''); ?></td>
                <td><?php echo bpr_e($a['class_name'] ?? '—'); ?></td>
                <td><?php echo bpr_e($a['hostel_name']); ?></td>
                <td><?php echo bpr_e($a['room_number'] !== '' ? $a['room_number'] : '—'); ?></td>
                <td><?php echo bpr_e($a['bed_number'] !== '' ? $a['bed_number'] : '—'); ?></td>
                <td><?php echo $a['start_date'] ? bpr_e(date('d M Y', strtotime($a['start_date']))) : '—'; ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <div class="sign-row">
        <div>Boarding Master</div>
        <div>Warden</div>
        <div>Head Teacher / Principal</div>
    </div>

    <div class="footer">
        Generated on <?php echo bpr_e(date('d M Y, g:i A')); ?> &middot; Boarding Management
    </div>
</body>
</html>
