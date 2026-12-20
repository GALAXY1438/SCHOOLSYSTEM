<?php
/**
 * Boarding Management — hostels, rooms & beds, wardens, boarders and assignments.
 *
 * Full-width module. Extra tables/columns (rooms, warden) are created on demand
 * so existing installations keep working.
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

/**
 * Create the boarding additions once (rooms table + warden columns).
 * Wrapped so an existing schema or restricted DB user never fatals the page.
 */
function bm_ensure_schema(PDO $db): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        $db->exec("CREATE TABLE IF NOT EXISTS hostel_rooms (
            id SERIAL PRIMARY KEY,
            hostel_id INTEGER NOT NULL,
            room_number VARCHAR(40) NOT NULL,
            capacity INTEGER NOT NULL DEFAULT 0,
            notes TEXT DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        )");
        $db->exec("CREATE INDEX IF NOT EXISTS idx_hostel_rooms_hostel ON hostel_rooms(hostel_id)");
        $db->exec("ALTER TABLE hostels ADD COLUMN IF NOT EXISTS warden_staff_id INTEGER DEFAULT NULL");
        $db->exec("ALTER TABLE hostels ADD COLUMN IF NOT EXISTS warden_contact VARCHAR(60) DEFAULT NULL");
    } catch (Throwable $e) {
        // Already present, or the DB user cannot run DDL — ignore.
    }
}

function bm_e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

bm_ensure_schema($db);

$message = '';
$message_type = '';
$activeTab = $_GET['tab'] ?? 'overview';

/* ───────────────────────────── POST actions ───────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    try {
        switch ($action) {

            case 'add_hostel':
                $name  = sanitize($_POST['hostel_name'] ?? '');
                $type  = ($_POST['hostel_type'] ?? '') === 'girls' ? 'girls' : 'boys';
                $cap   = (int)($_POST['capacity'] ?? 0);
                $desc  = sanitize($_POST['description'] ?? '');
                $ward  = trim($_POST['warden_staff_id'] ?? '');
                $wcontact = sanitize($_POST['warden_contact'] ?? '');
                if ($name === '' || $cap < 1) {
                    $message = 'Hostel name and a capacity of at least 1 bed are required.';
                    $message_type = 'error';
                } else {
                    $stmt = $db->prepare("INSERT INTO hostels (hostel_name, hostel_type, capacity, description, status, warden_staff_id, warden_contact)
                                          VALUES (?, ?, ?, ?, 'active', ?, ?)");
                    $stmt->execute([$name, $type, $cap, $desc, ($ward === '' ? null : (int)$ward), ($wcontact === '' ? null : $wcontact)]);
                    $message = "Hostel \"$name\" added.";
                    $message_type = 'success';
                }
                $activeTab = 'hostels';
                break;

            case 'update_hostel':
                $id    = (int)($_POST['hostel_id'] ?? 0);
                $name  = sanitize($_POST['hostel_name'] ?? '');
                $type  = ($_POST['hostel_type'] ?? '') === 'girls' ? 'girls' : 'boys';
                $cap   = (int)($_POST['capacity'] ?? 0);
                $desc  = sanitize($_POST['description'] ?? '');
                $status = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';
                $ward  = trim($_POST['warden_staff_id'] ?? '');
                $wcontact = sanitize($_POST['warden_contact'] ?? '');
                $stmt = $db->prepare("UPDATE hostels SET hostel_name = ?, hostel_type = ?, capacity = ?, description = ?,
                                      status = ?, warden_staff_id = ?, warden_contact = ?, updated_at = NOW() WHERE id = ?");
                $stmt->execute([$name, $type, $cap, $desc, $status, ($ward === '' ? null : (int)$ward), ($wcontact === '' ? null : $wcontact), $id]);
                $message = "Hostel \"$name\" updated.";
                $message_type = 'success';
                $activeTab = 'hostels';
                break;

            case 'delete_hostel':
                $id = (int)($_POST['hostel_id'] ?? 0);
                $db->prepare("DELETE FROM boarding_assignments WHERE hostel_id = ?")->execute([$id]);
                $db->prepare("DELETE FROM hostel_rooms WHERE hostel_id = ?")->execute([$id]);
                $db->prepare("DELETE FROM hostels WHERE id = ?")->execute([$id]);
                $message = 'Hostel removed along with its rooms and assignments.';
                $message_type = 'success';
                $activeTab = 'hostels';
                break;

            case 'add_room':
            case 'update_room':
                $hid  = (int)($_POST['hostel_id'] ?? 0);
                $room = sanitize($_POST['room_number'] ?? '');
                $rcap = (int)($_POST['capacity'] ?? 0);
                $notes = sanitize($_POST['notes'] ?? '');
                if ($hid < 1 || $room === '') {
                    $message = 'Choose a hostel and enter a room name.';
                    $message_type = 'error';
                } elseif ($action === 'add_room') {
                    $stmt = $db->prepare("INSERT INTO hostel_rooms (hostel_id, room_number, capacity, notes) VALUES (?, ?, ?, ?)");
                    $stmt->execute([$hid, $room, $rcap, $notes]);
                    $message = "Room \"$room\" added.";
                    $message_type = 'success';
                } else {
                    $rid = (int)($_POST['room_id'] ?? 0);
                    $stmt = $db->prepare("UPDATE hostel_rooms SET hostel_id = ?, room_number = ?, capacity = ?, notes = ? WHERE id = ?");
                    $stmt->execute([$hid, $room, $rcap, $notes, $rid]);
                    $message = "Room \"$room\" updated.";
                    $message_type = 'success';
                }
                $activeTab = 'rooms';
                break;

            case 'delete_room':
                $rid = (int)($_POST['room_id'] ?? 0);
                $db->prepare("DELETE FROM hostel_rooms WHERE id = ?")->execute([$rid]);
                $message = 'Room removed.';
                $message_type = 'success';
                $activeTab = 'rooms';
                break;

            case 'assign_student':
                $student_id = (int)($_POST['student_id'] ?? 0);
                $hostel_id  = (int)($_POST['hostel_id'] ?? 0);
                $room       = sanitize($_POST['room_number'] ?? '');
                $bed        = sanitize($_POST['bed_number'] ?? '');
                $start      = sanitize($_POST['start_date'] ?? date('Y-m-d'));

                $chk = $db->prepare("SELECT student_type FROM students WHERE id = ?");
                $chk->execute([$student_id]);
                $stype = (string)$chk->fetchColumn();

                $already = $db->prepare("SELECT COUNT(*) FROM boarding_assignments WHERE student_id = ? AND status = 'active'");
                $already->execute([$student_id]);

                $hostel = $db->prepare("SELECT capacity FROM hostels WHERE id = ?");
                $hostel->execute([$hostel_id]);
                $capacity = (int)$hostel->fetchColumn();

                $occ = $db->prepare("SELECT COUNT(*) FROM boarding_assignments WHERE hostel_id = ? AND status = 'active'");
                $occ->execute([$hostel_id]);
                $occupied = (int)$occ->fetchColumn();

                if ($stype !== 'Boarding') {
                    $message = 'That student is not marked as a boarder. Open the Boarders tab and mark them as Boarding first.';
                    $message_type = 'error';
                } elseif ($already->fetchColumn() > 0) {
                    $message = 'That student already has an active hostel assignment.';
                    $message_type = 'error';
                } elseif ($capacity > 0 && $occupied >= $capacity) {
                    $message = 'That hostel is full (' . $occupied . '/' . $capacity . ' beds). Add capacity or free a bed first.';
                    $message_type = 'error';
                } else {
                    $stmt = $db->prepare("INSERT INTO boarding_assignments (student_id, hostel_id, room_number, bed_number, start_date, status)
                                          VALUES (?, ?, ?, ?, ?, 'active')");
                    $stmt->execute([$student_id, $hostel_id, $room, $bed, $start]);
                    $message = 'Student assigned to hostel.';
                    $message_type = 'success';
                }
                $activeTab = 'assignments';
                break;

            case 'update_assignment':
                $aid    = (int)($_POST['assignment_id'] ?? 0);
                $hostel_id = (int)($_POST['hostel_id'] ?? 0);
                $room   = sanitize($_POST['room_number'] ?? '');
                $bed    = sanitize($_POST['bed_number'] ?? '');
                $stmt = $db->prepare("UPDATE boarding_assignments SET hostel_id = ?, room_number = ?, bed_number = ?, updated_at = NOW() WHERE id = ?");
                $stmt->execute([$hostel_id, $room, $bed, $aid]);
                $message = 'Assignment updated.';
                $message_type = 'success';
                $activeTab = 'assignments';
                break;

            case 'end_assignment':
                $aid = (int)($_POST['assignment_id'] ?? 0);
                $stmt = $db->prepare("UPDATE boarding_assignments SET status = 'inactive', end_date = ?, updated_at = NOW() WHERE id = ?");
                $stmt->execute([date('Y-m-d'), $aid]);
                $message = 'Boarding assignment ended.';
                $message_type = 'success';
                $activeTab = 'assignments';
                break;

            case 'set_student_type':
                $student_id = (int)($_POST['student_id'] ?? 0);
                $new_type = ($_POST['student_type'] ?? '') === 'Boarding' ? 'Boarding' : 'Day Scholar';
                $active = $db->prepare("SELECT COUNT(*) FROM boarding_assignments WHERE student_id = ? AND status = 'active'");
                $active->execute([$student_id]);
                if ($new_type === 'Day Scholar' && $active->fetchColumn() > 0) {
                    $message = 'End their hostel assignment before changing them to a day scholar.';
                    $message_type = 'error';
                } else {
                    $db->prepare("UPDATE students SET student_type = ? WHERE id = ?")->execute([$new_type, $student_id]);
                    $message = 'Student marked as ' . $new_type . '.';
                    $message_type = 'success';
                }
                $activeTab = 'boarders';
                break;
        }
    } catch (Throwable $e) {
        $message = 'Error: ' . $e->getMessage();
        $message_type = 'error';
    }
}

/* ───────────────────────────── Data ───────────────────────────── */
$wards_sql = "SELECT h.*,
        COALESCE(u.full_name, u.username, '') AS warden_name,
        COALESCE(u.phone, '') AS warden_phone,
        COUNT(DISTINCT ba.student_id) AS current_occupancy,
        (SELECT COUNT(*) FROM hostel_rooms r WHERE r.hostel_id = h.id) AS rooms_count
    FROM hostels h
    LEFT JOIN staff st ON st.id = h.warden_staff_id
    LEFT JOIN users u ON u.id = st.user_id
    LEFT JOIN boarding_assignments ba ON ba.hostel_id = h.id AND ba.status = 'active'
    GROUP BY h.id, u.full_name, u.username, u.phone
    ORDER BY h.hostel_type, h.hostel_name";

$hostels = [];
try { $hostels = $db->query($wards_sql)->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) { $hostels = []; }

$rooms = [];
try {
    $rooms = $db->query("SELECT r.*, h.hostel_name, h.hostel_type,
            (SELECT COUNT(*) FROM boarding_assignments ba
              WHERE ba.hostel_id = r.hostel_id AND ba.room_number = r.room_number AND ba.status = 'active') AS occupied
        FROM hostel_rooms r
        JOIN hostels h ON h.id = r.hostel_id
        ORDER BY h.hostel_name, r.room_number")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) { $rooms = []; }

$assignments = [];
try {
    $assignments = $db->query("SELECT ba.*, s.first_name, s.last_name, s.admission_number, c.class_name,
            h.hostel_name, h.hostel_type
        FROM boarding_assignments ba
        JOIN students s ON ba.student_id = s.id
        LEFT JOIN classes c ON s.class_id = c.id
        JOIN hostels h ON ba.hostel_id = h.id
        WHERE ba.status = 'active'
        ORDER BY h.hostel_name, ba.room_number, ba.bed_number")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) { $assignments = []; }

$roster = [];
try {
    $roster = $db->query("SELECT s.id, s.admission_number, s.first_name, s.last_name, s.gender, s.student_type,
            c.class_name,
            ba.hostel_id, ba.room_number, ba.bed_number, h.hostel_name
        FROM students s
        LEFT JOIN classes c ON c.id = s.class_id
        LEFT JOIN boarding_assignments ba ON ba.student_id = s.id AND ba.status = 'active'
        LEFT JOIN hostels h ON h.id = ba.hostel_id
        WHERE s.status = 'active'
        ORDER BY s.student_type, c.grade_level, s.first_name, s.last_name")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) { $roster = []; }

$assignable = [];
try {
    $assignable = $db->query("SELECT s.id, s.admission_number, s.first_name, s.last_name, c.class_name
        FROM students s
        LEFT JOIN classes c ON c.id = s.class_id
        WHERE s.status = 'active' AND s.student_type = 'Boarding'
          AND NOT EXISTS (SELECT 1 FROM boarding_assignments ba WHERE ba.student_id = s.id AND ba.status = 'active')
        ORDER BY s.first_name, s.last_name")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) { $assignable = []; }

$staff_list = [];
try {
    $staff_list = $db->query("SELECT s.id, COALESCE(u.full_name, u.username, 'Staff #' || s.id) AS name,
            COALESCE(u.phone, '') AS phone, COALESCE(s.position, '') AS position
        FROM staff s LEFT JOIN users u ON u.id = s.user_id
        ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) { $staff_list = []; }

/* ───────────────────────────── Figures ───────────────────────────── */
$hostel_count   = count($hostels);
$total_beds     = 0;
$total_occupied = 0;
$boys_hostels = 0;
$girls_hostels = 0;
$boys_beds = 0; $girls_beds = 0;
$boys_occ = 0;  $girls_occ = 0;
foreach ($hostels as $h) {
    $cap = (int)$h['capacity'];
    $occ = (int)$h['current_occupancy'];
    $total_beds += $cap;
    $total_occupied += $occ;
    if ($h['hostel_type'] === 'girls') { $girls_hostels++; $girls_beds += $cap; $girls_occ += $occ; }
    else { $boys_hostels++; $boys_beds += $cap; $boys_occ += $occ; }
}
$free_beds = max(0, $total_beds - $total_occupied);
$occupancy_pct = $total_beds > 0 ? round(($total_occupied / $total_beds) * 100, 1) : 0;

$boarders_total = 0; $boarders_assigned = 0;
foreach ($roster as $r) {
    if ($r['student_type'] === 'Boarding') {
        $boarders_total++;
        if (!empty($r['hostel_id'])) { $boarders_assigned++; }
    }
}
$boarders_unassigned = max(0, $boarders_total - $boarders_assigned);

// Alerts
$alerts = [];
$no_warden = array_values(array_filter($hostels, static fn($h) => empty($h['warden_name'])));
$over_cap  = array_values(array_filter($hostels, static fn($h) => (int)$h['capacity'] > 0 && (int)$h['current_occupancy'] > (int)$h['capacity']));
if ($hostel_count === 0) {
    $alerts[] = ['warn', 'No hostels yet. Add your first hostel to start boarding.', 'hostels'];
}
if ($no_warden) {
    $alerts[] = ['info', count($no_warden) . ' hostel(s) have no warden assigned.', 'hostels'];
}
if ($over_cap) {
    $alerts[] = ['error', count($over_cap) . ' hostel(s) are over capacity.', 'hostels'];
}
if ($boarders_unassigned > 0) {
    $alerts[] = ['warn', $boarders_unassigned . ' boarder(s) are not yet assigned to a bed.', 'boarders'];
}

$page_title = 'Boarding Management';
include 'includes/header.php';
?>

<style>
/* ── Boarding Management (full width, mono-theme aware) ── */
.bm-page { width: 100%; max-width: none; }
.bm-header { display: flex; align-items: flex-end; justify-content: space-between; gap: 18px; flex-wrap: wrap; margin-bottom: 22px; }
.bm-header h1 { margin: 0; font-size: 26px; font-weight: 700; letter-spacing: -0.02em; color: var(--mono-text, #111); }
.bm-header p { margin: 6px 0 0; font-size: 13.5px; color: var(--mono-muted, #6b6b6b); }
.bm-actions { display: flex; gap: 10px; flex-wrap: wrap; }

.bm-btn { display: inline-flex; align-items: center; gap: 8px; padding: 10px 16px; border-radius: 10px; border: 1px solid var(--mono-border, #dcdcdc); background: var(--mono-surface, #fff); color: var(--mono-text, #111); font: inherit; font-size: 13.5px; font-weight: 600; line-height: 1; cursor: pointer; transition: background .18s, color .18s, border-color .18s, opacity .18s; text-decoration: none; }
.bm-btn .mi { font-size: 18px; }
.bm-btn:hover { background: var(--mono-hover, #eee); }
.bm-btn--primary { background: var(--mono-solid, #111) !important; color: var(--mono-on-solid, #fff) !important; border-color: var(--mono-solid, #111) !important; }
.bm-btn--primary:hover { opacity: .88; }
.bm-btn--danger { color: #c0392b; border-color: rgba(192, 57, 43, .35); }
.bm-btn--danger:hover { background: rgba(192, 57, 43, .08); }
.bm-btn--sm { padding: 7px 11px; font-size: 12.5px; border-radius: 8px; }

/* Alerts */
.bm-alerts { display: flex; flex-direction: column; gap: 10px; margin-bottom: 20px; }
.bm-alert { display: flex; align-items: center; gap: 10px; padding: 12px 15px; border: 1px solid; border-radius: 11px; font-size: 13.5px; font-weight: 500; }
.bm-alert .mi { font-size: 20px; flex-shrink: 0; }
.bm-alert a { margin-left: auto; font-weight: 700; color: inherit; text-decoration: underline; cursor: pointer; white-space: nowrap; }
.bm-alert.success { background: rgba(46, 125, 50, .10); border-color: rgba(46, 125, 50, .35); color: #2e7d32; }
.bm-alert.error { background: rgba(211, 47, 47, .10); border-color: rgba(211, 47, 47, .35); color: #d32f2f; }
.bm-alert.warn { background: rgba(230, 145, 0, .12); border-color: rgba(230, 145, 0, .38); color: #b06a00; }
.bm-alert.info { background: rgba(25, 118, 210, .10); border-color: rgba(25, 118, 210, .32); color: #1565c0; }
[data-theme="dark"] .bm-alert.success { color: #7ddc86; }
[data-theme="dark"] .bm-alert.error { color: #ff8a80; }
[data-theme="dark"] .bm-alert.warn { color: #ffcc66; }
[data-theme="dark"] .bm-alert.info { color: #8ecbff; }

/* KPI cards */
.bm-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; margin-bottom: 22px; }
.bm-stat { position: relative; overflow: hidden; padding: 18px 20px 16px; border: 1px solid var(--mono-border, #e6e6e6); border-radius: 14px; background: var(--mono-surface, #fff); box-shadow: var(--mono-shadow, 0 1px 2px rgba(0,0,0,.05)); }
.bm-stat::before { content: ""; position: absolute; left: 0; top: 0; bottom: 0; width: 4px; background: var(--mono-solid, #111); opacity: .85; }
.bm-stat__lbl { display: flex; align-items: center; gap: 6px; font-size: 11.5px; font-weight: 700; letter-spacing: .07em; text-transform: uppercase; color: var(--mono-muted, #6b6b6b); }
.bm-stat__lbl .mi { font-size: 16px; }
.bm-stat__val { margin-top: 8px; font-size: 32px; font-weight: 700; line-height: 1.1; letter-spacing: -0.02em; color: var(--mono-text, #111); }
.bm-stat__val small { font-size: 17px; font-weight: 600; color: var(--mono-muted, #8a8a8a); }
.bm-stat__sub { margin-top: 6px; font-size: 12.5px; color: var(--mono-muted, #7a7a7a); }

/* Panel + tabs */
.bm-panel { border: 1px solid var(--mono-border, #e6e6e6); border-radius: 14px; background: var(--mono-surface, #fff); box-shadow: var(--mono-shadow, 0 1px 2px rgba(0,0,0,.05)); overflow: hidden; }
.bm-tabs { display: flex; border-bottom: 1px solid var(--mono-border, #e6e6e6); overflow-x: auto; }
.bm-tab { display: inline-flex; align-items: center; gap: 8px; padding: 14px 20px; border: 0; border-bottom: 2px solid transparent; background: transparent; color: var(--mono-muted, #6b6b6b); font: inherit; font-size: 13.5px; font-weight: 600; cursor: pointer; white-space: nowrap; transition: background .18s, color .18s; }
.bm-tab .mi { font-size: 18px; }
.bm-tab:hover { color: var(--mono-text, #111); background: var(--mono-hover, #f2f2f2); }
.bm-tab.active { background: var(--mono-solid, #111) !important; color: var(--mono-on-solid, #fff) !important; border-bottom-color: var(--mono-solid, #111) !important; }

.bm-pane { display: none; padding: 22px; }
.bm-pane.active { display: block; animation: bmFade .25s ease; }
@keyframes bmFade { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: none; } }

/* Toolbar */
.bm-toolbar { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 18px; }
.bm-search { position: relative; flex: 1 1 260px; min-width: 200px; }
.bm-search .mi { position: absolute; left: 11px; top: 50%; transform: translateY(-50%); font-size: 18px; color: var(--mono-muted, #8a8a8a); pointer-events: none; }
.bm-search input { width: 100%; padding: 10px 12px 10px 38px; border: 1px solid var(--mono-border, #dcdcdc); border-radius: 10px; background: var(--mono-surface, #fff); color: var(--mono-text, #111); font: inherit; font-size: 13.5px; box-sizing: border-box; }
.bm-search input:focus { outline: none; box-shadow: 0 0 0 2px var(--mono-ring, rgba(0,0,0,.15)); }
.bm-select { padding: 10px 12px; border: 1px solid var(--mono-border, #dcdcdc); border-radius: 10px; background: var(--mono-surface, #fff); color: var(--mono-text, #111); font: inherit; font-size: 13.5px; cursor: pointer; }
.bm-select:focus { outline: none; box-shadow: 0 0 0 2px var(--mono-ring, rgba(0,0,0,.15)); }
.bm-count { font-size: 12.5px; color: var(--mono-muted, #7a7a7a); margin-left: auto; }

/* Hostel cards */
.bm-hostel-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(330px, 1fr)); gap: 16px; }
.bm-hostel { border: 1px solid var(--mono-border, #e6e6e6); border-radius: 12px; padding: 18px; background: var(--mono-surface, #fff); transition: box-shadow .18s, border-color .18s; }
.bm-hostel:hover { box-shadow: var(--mono-shadow, 0 6px 20px rgba(0,0,0,.08)); }
.bm-hostel__top { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; margin-bottom: 14px; }
.bm-hostel__name { font-size: 16.5px; font-weight: 700; color: var(--mono-text, #111); }
.bm-tag { display: inline-flex; align-items: center; gap: 5px; margin-top: 7px; padding: 3px 10px; border-radius: 999px; font-size: 11px; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; border: 1px solid var(--mono-border, #dcdcdc); background: var(--mono-surface-2, #f0f0f0); color: var(--mono-text-2, #444); }
.bm-tag--boys { background: rgba(25, 118, 210, .12); border-color: rgba(25, 118, 210, .3); color: #1565c0; }
.bm-tag--girls { background: rgba(194, 24, 91, .12); border-color: rgba(194, 24, 91, .3); color: #ad1457; }
[data-theme="dark"] .bm-tag--boys { color: #8ecbff; }
[data-theme="dark"] .bm-tag--girls { color: #ff9ecb; }
.bm-row-actions { display: flex; gap: 6px; flex-shrink: 0; }
.bm-icon-btn { display: inline-flex; align-items: center; justify-content: center; width: 34px; height: 34px; border-radius: 9px; border: 1px solid var(--mono-border, #dcdcdc); background: var(--mono-surface, #fff); color: var(--mono-text, #333); cursor: pointer; text-decoration: none; transition: background .18s, color .18s, border-color .18s; }
.bm-icon-btn:hover { background: var(--mono-hover, #eee); }
.bm-icon-btn.danger { color: #c0392b; border-color: rgba(192, 57, 43, .30); }
.bm-icon-btn.danger:hover { background: rgba(192, 57, 43, .10); }
.bm-icon-btn .mi { font-size: 18px; }
.bm-meta { display: flex; align-items: center; justify-content: space-between; font-size: 12.5px; color: var(--mono-muted, #6b6b6b); margin-bottom: 7px; }
.bm-meta strong { color: var(--mono-text, #222); }
.bm-bar { height: 8px; border-radius: 999px; background: var(--mono-surface-2, #ececec); overflow: hidden; }
.bm-bar > span { display: block; height: 100%; border-radius: 999px; background: var(--mono-solid, #111); transition: width .45s ease; }
.bm-bar > span.high { background: #e08a00; }
.bm-bar > span.full { background: #c0392b; }
.bm-hostel__desc { margin: 12px 0 0; font-size: 13px; color: var(--mono-muted, #6b6b6b); }
.bm-hostel__warden { display: flex; align-items: center; gap: 7px; margin-top: 12px; padding-top: 12px; border-top: 1px dashed var(--mono-border, #e6e6e6); font-size: 12.5px; color: var(--mono-muted, #6b6b6b); }
.bm-hostel__warden .mi { font-size: 16px; }
.bm-hostel__warden strong { color: var(--mono-text, #333); font-weight: 600; }
.bm-hostel__warden.none { color: #b06a00; }

/* Empty state */
.bm-empty { text-align: center; padding: 64px 20px; color: var(--mono-muted, #8a8a8a); }
.bm-empty .mi { display: block; margin: 0 auto 14px; font-size: 60px; opacity: .32; }
.bm-empty h3 { margin: 0 0 6px; font-size: 16px; font-weight: 600; color: var(--mono-text, #333); }
.bm-empty p { margin: 0 0 14px; font-size: 13.5px; }

/* Tables */
.bm-tablewrap { overflow-x: auto; border: 1px solid var(--mono-border, #ececec); border-radius: 12px; }
.bm-table { width: 100%; border-collapse: collapse; min-width: 720px; }
.bm-table th { text-align: left; padding: 13px 16px; font-size: 11.5px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; background: var(--mono-surface-2, #f7f7f7); color: var(--mono-muted, #555); }
.bm-table td { padding: 12px 16px; border-top: 1px solid var(--mono-border, #eee); font-size: 13.5px; vertical-align: middle; color: var(--mono-text, #222); }
.bm-name { font-weight: 600; color: var(--mono-text, #111); }
.bm-muted { color: var(--mono-muted, #6b6b6b); font-size: 12px; }
.bm-pill { display: inline-flex; align-items: center; gap: 5px; padding: 3px 9px; border-radius: 999px; font-size: 11px; font-weight: 700; letter-spacing: .03em; }
.bm-pill--ok { background: rgba(46, 125, 50, .13); color: #2e7d32; }
.bm-pill--off { background: var(--mono-surface-2, #eee); color: var(--mono-muted, #666); border: 1px solid var(--mono-border, #ddd); }
[data-theme="dark"] .bm-pill--ok { color: #7ddc86; }

/* Modal */
.bm-modal { position: fixed; inset: 0; display: none; align-items: center; justify-content: center; padding: 20px; background: rgba(0, 0, 0, .55); z-index: 10000; }
.bm-modal.show { display: flex; }
.bm-modal__box { width: 100%; max-width: 620px; max-height: 92vh; display: flex; flex-direction: column; border: 1px solid var(--mono-border, #e0e0e0); border-radius: 16px; background: var(--mono-surface, #fff); color: var(--mono-text, #111); box-shadow: 0 24px 60px rgba(0, 0, 0, .35); animation: bmFade .25s ease; }
.bm-modal__head { display: flex; align-items: center; justify-content: space-between; padding: 18px 22px; border-bottom: 1px solid var(--mono-border, #e6e6e6); }
.bm-modal__head h3 { margin: 0; font-size: 17px; font-weight: 700; }
.bm-close { display: inline-flex; align-items: center; justify-content: center; width: 34px; height: 34px; border: 0; border-radius: 9px; background: transparent; color: var(--mono-muted, #777); cursor: pointer; }
.bm-close:hover { background: var(--mono-hover, #eee); color: var(--mono-text, #111); }
.bm-modal__body { padding: 22px; overflow-y: auto; }
.bm-modal__foot { display: flex; justify-content: flex-end; gap: 10px; padding: 16px 22px; border-top: 1px solid var(--mono-border, #e6e6e6); }

.bm-field { margin-bottom: 16px; }
.bm-field label { display: block; margin-bottom: 7px; font-size: 13px; font-weight: 600; color: var(--mono-text, #222); }
.bm-field input, .bm-field select, .bm-field textarea { width: 100%; padding: 11px 12px; border: 1px solid var(--mono-border, #dcdcdc); border-radius: 9px; background: var(--mono-surface, #fff); color: var(--mono-text, #111); font: inherit; font-size: 13.5px; box-sizing: border-box; }
.bm-field input:focus, .bm-field select:focus, .bm-field textarea:focus { outline: none; border-color: var(--mono-solid, #111); box-shadow: 0 0 0 2px var(--mono-ring, rgba(0,0,0,.15)); }
.bm-grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
.bm-hint { margin-top: 5px; font-size: 12px; color: var(--mono-muted, #7a7a7a); }

@media (max-width: 820px) {
    .bm-stats { grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); }
    .bm-grid-2 { grid-template-columns: 1fr; }
    .bm-header { align-items: flex-start; }
}
</style>

<div class="bm-page">
    <?php if ($message): ?>
    <div class="bm-alerts">
        <div class="bm-alert <?php echo $message_type === 'success' ? 'success' : 'error'; ?>">
            <span class="mi <?php echo 'mi-' . ($message_type === 'success' ? 'check_circle' : 'error'); ?>"></span>
            <span><?php echo bm_e($message); ?></span>
        </div>
    </div>
    <?php endif; ?>

    <!-- Header -->
    <div class="bm-header">
        <div>
            <h1>Boarding Management</h1>
            <p>Hostels, rooms &amp; beds, wardens, boarders and bed assignments</p>
        </div>
        <div class="bm-actions">
            <a class="bm-btn" href="boarding_reports" target="_blank" rel="noopener">
                <span class="mi mi-print"></span><span>Print report</span>
            </a>
            <button type="button" class="bm-btn bm-btn--primary" onclick="bmOpenModal('addHostelModal')">
                <span class="mi mi-add"></span><span>Add Hostel</span>
            </button>
            <button type="button" class="bm-btn" onclick="bmOpenModal('assignStudentModal')">
                <span class="mi mi-person_add"></span><span>Assign Student</span>
            </button>
        </div>
    </div>

    <!-- KPI cards -->
    <div class="bm-stats">
        <div class="bm-stat">
            <div class="bm-stat__lbl"><span class="mi mi-hotel"></span>Hostels</div>
            <div class="bm-stat__val"><?php echo $hostel_count; ?></div>
            <div class="bm-stat__sub"><?php echo $boys_hostels; ?> boys &middot; <?php echo $girls_hostels; ?> girls</div>
        </div>
        <div class="bm-stat">
            <div class="bm-stat__lbl"><span class="mi mi-bed"></span>Total beds</div>
            <div class="bm-stat__val"><?php echo $total_beds; ?></div>
            <div class="bm-stat__sub"><?php echo $boys_beds; ?> boys &middot; <?php echo $girls_beds; ?> girls</div>
        </div>
        <div class="bm-stat">
            <div class="bm-stat__lbl"><span class="mi mi-person"></span>Occupied</div>
            <div class="bm-stat__val"><?php echo $total_occupied; ?></div>
            <div class="bm-stat__sub"><?php echo $boys_occ; ?> boys &middot; <?php echo $girls_occ; ?> girls</div>
        </div>
        <div class="bm-stat">
            <div class="bm-stat__lbl"><span class="mi mi-event_available"></span>Free beds</div>
            <div class="bm-stat__val"><?php echo $free_beds; ?></div>
            <div class="bm-stat__sub">Available right now</div>
        </div>
        <div class="bm-stat">
            <div class="bm-stat__lbl"><span class="mi mi-people"></span>Boarders</div>
            <div class="bm-stat__val"><?php echo $boarders_total; ?></div>
            <div class="bm-stat__sub"><?php echo $boarders_unassigned; ?> not assigned</div>
        </div>
        <div class="bm-stat">
            <div class="bm-stat__lbl"><span class="mi mi-pie_chart"></span>Occupancy</div>
            <div class="bm-stat__val"><?php echo $occupancy_pct; ?><small>%</small></div>
            <div class="bm-bar" style="margin-top:8px;"><span class="<?php echo $occupancy_pct >= 100 ? 'full' : ($occupancy_pct >= 80 ? 'high' : ''); ?>" style="width: <?php echo min($occupancy_pct, 100); ?>%;"></span></div>
        </div>
    </div>

    <?php if ($alerts): ?>
    <div class="bm-alerts">
        <?php foreach ($alerts as $a): ?>
        <div class="bm-alert <?php echo bm_e($a[0]); ?>">
            <span class="mi <?php echo 'mi-' . ($a[0] === 'error' ? 'error' : ($a[0] === 'warn' ? 'warning' : 'info')); ?>"></span>
            <span><?php echo bm_e($a[1]); ?></span>
            <a onclick="bmSwitchTab('<?php echo bm_e($a[2]); ?>')">Open</a>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- Tabs -->
    <div class="bm-panel">
        <div class="bm-tabs" role="tablist">
            <button type="button" class="bm-tab active" data-bm-tab="overview" onclick="bmSwitchTab('overview')"><span class="mi mi-dashboard"></span><span>Overview</span></button>
            <button type="button" class="bm-tab" data-bm-tab="hostels" onclick="bmSwitchTab('hostels')"><span class="mi mi-hotel"></span><span>Hostels</span></button>
            <button type="button" class="bm-tab" data-bm-tab="rooms" onclick="bmSwitchTab('rooms')"><span class="mi mi-meeting_room"></span><span>Rooms &amp; Beds</span></button>
            <button type="button" class="bm-tab" data-bm-tab="assignments" onclick="bmSwitchTab('assignments')"><span class="mi mi-assignment_ind"></span><span>Assignments</span></button>
            <button type="button" class="bm-tab" data-bm-tab="boarders" onclick="bmSwitchTab('boarders')"><span class="mi mi-people"></span><span>Boarders</span></button>
        </div>

        <!-- ══ OVERVIEW ══ -->
        <div class="bm-pane active" id="bm-pane-overview">
            <?php if (empty($hostels)): ?>
            <div class="bm-empty">
                <span class="mi mi-hotel"></span>
                <h3>No hostels yet</h3>
                <p>Create your first hostel, then define rooms and assign boarders.</p>
                <button type="button" class="bm-btn bm-btn--primary" onclick="bmOpenModal('addHostelModal')"><span class="mi mi-add"></span>Add Hostel</button>
            </div>
            <?php else: ?>
            <h3 style="margin:0 0 14px; font-size:15px; font-weight:700;">Occupancy by hostel</h3>
            <div class="bm-hostel-grid">
                <?php foreach ($hostels as $h): ?>
                <?php
                $h_occ = (int)$h['current_occupancy'];
                $h_cap = (int)$h['capacity'];
                $h_pct = $h_cap > 0 ? ($h_occ / $h_cap) * 100 : 0;
                $h_fill = $h_pct >= 100 ? 'full' : ($h_pct >= 80 ? 'high' : '');
                $tag = $h['hostel_type'] === 'girls' ? 'bm-tag--girls' : 'bm-tag--boys';
                ?>
                <div class="bm-hostel">
                    <div class="bm-hostel__top">
                        <div>
                            <div class="bm-hostel__name"><?php echo bm_e($h['hostel_name']); ?></div>
                            <span class="bm-tag <?php echo $tag; ?>"><?php echo bm_e(ucfirst($h['hostel_type'])); ?> hostel</span>
                        </div>
                        <span class="bm-pill <?php echo $h['status'] === 'active' ? 'bm-pill--ok' : 'bm-pill--off'; ?>"><?php echo bm_e(ucfirst($h['status'])); ?></span>
                    </div>
                    <div class="bm-meta"><span>Occupancy</span><span><strong><?php echo $h_occ; ?></strong> / <?php echo $h_cap; ?> &middot; <?php echo round($h_pct, 1); ?>%</span></div>
                    <div class="bm-bar"><span class="<?php echo $h_fill; ?>" style="width: <?php echo min($h_pct, 100); ?>%;"></span></div>
                    <div class="bm-hostel__warden <?php echo empty($h['warden_name']) ? 'none' : ''; ?>">
                        <span class="mi mi-supervisor_account"></span>
                        <?php if (!empty($h['warden_name'])): ?>
                        <span>Warden <strong><?php echo bm_e($h['warden_name']); ?></strong><?php echo !empty($h['warden_contact']) ? ' &middot; ' . bm_e($h['warden_contact']) : ''; ?></span>
                        <?php else: ?>
                        <span>No warden assigned</span>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>

        <!-- ══ HOSTELS ══ -->
        <div class="bm-pane" id="bm-pane-hostels">
            <?php if (empty($hostels)): ?>
            <div class="bm-empty">
                <span class="mi mi-hotel"></span>
                <h3>No hostels found</h3>
                <p>Click "Add Hostel" to create your first hostel.</p>
            </div>
            <?php else: ?>
            <div class="bm-toolbar">
                <div class="bm-search"><span class="mi mi-search"></span><input type="search" id="bmHostelSearch" placeholder="Search hostels..." oninput="bmFilterHostels()"></div>
                <select class="bm-select" id="bmHostelType" onchange="bmFilterHostels()">
                    <option value="">All types</option>
                    <option value="boys">Boys</option>
                    <option value="girls">Girls</option>
                </select>
                <span class="bm-count" id="bmHostelCount"></span>
            </div>
            <div class="bm-hostel-grid" id="bmHostelGrid">
                <?php foreach ($hostels as $h): ?>
                <?php
                $h_occ = (int)$h['current_occupancy'];
                $h_cap = (int)$h['capacity'];
                $h_pct = $h_cap > 0 ? ($h_occ / $h_cap) * 100 : 0;
                $h_fill = $h_pct >= 100 ? 'full' : ($h_pct >= 80 ? 'high' : '');
                $tag = $h['hostel_type'] === 'girls' ? 'bm-tag--girls' : 'bm-tag--boys';
                ?>
                <div class="bm-hostel"
                     data-name="<?php echo bm_e(strtolower($h['hostel_name'])); ?>"
                     data-type="<?php echo bm_e($h['hostel_type']); ?>">
                    <div class="bm-hostel__top">
                        <div>
                            <div class="bm-hostel__name"><?php echo bm_e($h['hostel_name']); ?></div>
                            <span class="bm-tag <?php echo $tag; ?>"><?php echo bm_e(ucfirst($h['hostel_type'])); ?> hostel</span>
                        </div>
                        <div class="bm-row-actions">
                            <button type="button" class="bm-icon-btn" title="Edit hostel" onclick="editHostel(<?php echo (int)$h['id']; ?>)"><span class="mi mi-edit"></span></button>
                            <button type="button" class="bm-icon-btn danger" title="Delete hostel" onclick="deleteHostel(<?php echo (int)$h['id']; ?>, <?php echo bm_e(json_encode($h['hostel_name'])); ?>)"><span class="mi mi-delete"></span></button>
                        </div>
                    </div>
                    <div class="bm-meta"><span>Occupancy</span><span><strong><?php echo $h_occ; ?></strong> / <?php echo $h_cap; ?> &middot; <?php echo round($h_pct, 1); ?>%</span></div>
                    <div class="bm-bar"><span class="<?php echo $h_fill; ?>" style="width: <?php echo min($h_pct, 100); ?>%;"></span></div>
                    <?php if (!empty($h['description'])): ?>
                    <p class="bm-hostel__desc"><?php echo bm_e($h['description']); ?></p>
                    <?php endif; ?>
                    <div class="bm-hostel__warden <?php echo empty($h['warden_name']) ? 'none' : ''; ?>">
                        <span class="mi mi-supervisor_account"></span>
                        <?php if (!empty($h['warden_name'])): ?>
                        <span>Warden <strong><?php echo bm_e($h['warden_name']); ?></strong><?php echo !empty($h['warden_contact']) ? ' &middot; ' . bm_e($h['warden_contact']) : ''; ?></span>
                        <?php else: ?>
                        <span>No warden assigned</span>
                        <?php endif; ?>
                        <span style="margin-left:auto;"><?php echo (int)$h['rooms_count']; ?> room(s)</span>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <div class="bm-empty" id="bmHostelNoMatch" style="display:none;">
                <span class="mi mi-search_off"></span>
                <h3>No hostels match your search</h3>
                <p>Try a different name or type.</p>
            </div>
            <?php endif; ?>
        </div>

        <!-- ══ ROOMS & BEDS ══ -->
        <div class="bm-pane" id="bm-pane-rooms">
            <div class="bm-toolbar">
                <div class="bm-search"><span class="mi mi-search"></span><input type="search" id="bmRoomSearch" placeholder="Search rooms..." oninput="bmFilterRooms()"></div>
                <select class="bm-select" id="bmRoomHostel" onchange="bmFilterRooms()">
                    <option value="">All hostels</option>
                    <?php foreach ($hostels as $h): ?>
                    <option value="<?php echo (int)$h['id']; ?>"><?php echo bm_e($h['hostel_name']); ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="button" class="bm-btn bm-btn--primary" onclick="bmOpenModal('addRoomModal')"><span class="mi mi-add"></span>Add Room</button>
                <span class="bm-count" id="bmRoomCount"></span>
            </div>

            <?php if (empty($rooms)): ?>
            <div class="bm-empty">
                <span class="mi mi-meeting_room"></span>
                <h3>No rooms defined</h3>
                <p>Break each hostel into rooms with their bed counts so you can track availability.</p>
                <button type="button" class="bm-btn bm-btn--primary" onclick="bmOpenModal('addRoomModal')"><span class="mi mi-add"></span>Add Room</button>
            </div>
            <?php else: ?>
            <div class="bm-tablewrap">
                <table class="bm-table">
                    <thead>
                        <tr><th>Hostel</th><th>Room</th><th>Beds</th><th>Occupied</th><th>Free</th><th>Notes</th><th>Actions</th></tr>
                    </thead>
                    <tbody id="bmRoomBody">
                        <?php foreach ($rooms as $r): ?>
                        <?php $r_free = max(0, (int)$r['capacity'] - (int)$r['occupied']); ?>
                        <tr data-search="<?php echo bm_e(strtolower($r['hostel_name'] . ' ' . $r['room_number'] . ' ' . ($r['notes'] ?? ''))); ?>" data-hostel="<?php echo (int)$r['hostel_id']; ?>">
                            <td><span class="bm-name"><?php echo bm_e($r['hostel_name']); ?></span></td>
                            <td class="bm-name"><?php echo bm_e($r['room_number']); ?></td>
                            <td><?php echo (int)$r['capacity']; ?></td>
                            <td><?php echo (int)$r['occupied']; ?></td>
                            <td><span class="bm-pill <?php echo $r_free > 0 ? 'bm-pill--ok' : 'bm-pill--off'; ?>"><?php echo $r_free; ?> free</span></td>
                            <td class="bm-muted"><?php echo bm_e($r['notes'] ?? ''); ?></td>
                            <td>
                                <div class="bm-row-actions">
                                    <button type="button" class="bm-icon-btn" title="Edit room" onclick="editRoom(<?php echo (int)$r['id']; ?>)"><span class="mi mi-edit"></span></button>
                                    <button type="button" class="bm-icon-btn danger" title="Delete room" onclick="deleteRoom(<?php echo (int)$r['id']; ?>, <?php echo bm_e(json_encode($r['room_number'])); ?>)"><span class="mi mi-delete"></span></button>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="bm-empty" id="bmRoomNoMatch" style="display:none;">
                <span class="mi mi-search_off"></span><h3>No rooms match</h3><p>Adjust your search or hostel filter.</p>
            </div>
            <?php endif; ?>
        </div>

        <!-- ══ ASSIGNMENTS ══ -->
        <div class="bm-pane" id="bm-pane-assignments">
            <?php if (empty($assignments)): ?>
            <div class="bm-empty">
                <span class="mi mi-assignment_ind"></span>
                <h3>No active assignments</h3>
                <p>Assign a boarder to a hostel bed to get started.</p>
                <button type="button" class="bm-btn bm-btn--primary" onclick="bmOpenModal('assignStudentModal')"><span class="mi mi-person_add"></span>Assign Student</button>
            </div>
            <?php else: ?>
            <div class="bm-toolbar">
                <div class="bm-search"><span class="mi mi-search"></span><input type="search" id="bmAssignSearch" placeholder="Search by student, class, hostel or room..." oninput="bmFilterAssignments()"></div>
                <select class="bm-select" id="bmAssignHostel" onchange="bmFilterAssignments()">
                    <option value="">All hostels</option>
                    <?php foreach ($hostels as $h): ?>
                    <option value="<?php echo (int)$h['id']; ?>"><?php echo bm_e($h['hostel_name']); ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="button" class="bm-btn bm-btn--primary" onclick="bmOpenModal('assignStudentModal')"><span class="mi mi-person_add"></span>Assign Student</button>
                <span class="bm-count" id="bmAssignCount"></span>
            </div>
            <div class="bm-tablewrap">
                <table class="bm-table">
                    <thead>
                        <tr><th>Student</th><th>Class</th><th>Hostel</th><th>Room</th><th>Bed</th><th>Since</th><th>Actions</th></tr>
                    </thead>
                    <tbody id="bmAssignBody">
                        <?php foreach ($assignments as $a): ?>
                        <tr data-hostel="<?php echo (int)$a['hostel_id']; ?>"
                            data-search="<?php echo bm_e(strtolower($a['first_name'] . ' ' . $a['last_name'] . ' ' . $a['admission_number'] . ' ' . ($a['class_name'] ?? '') . ' ' . $a['hostel_name'] . ' ' . $a['room_number'])); ?>">
                            <td>
                                <div class="bm-name"><?php echo bm_e($a['first_name'] . ' ' . $a['last_name']); ?></div>
                                <div class="bm-muted"><?php echo bm_e($a['admission_number']); ?></div>
                            </td>
                            <td><?php echo bm_e($a['class_name'] ?? 'N/A'); ?></td>
                            <td><span class="bm-tag <?php echo $a['hostel_type'] === 'girls' ? 'bm-tag--girls' : 'bm-tag--boys'; ?>"><?php echo bm_e($a['hostel_name']); ?></span></td>
                            <td><?php echo bm_e($a['room_number']); ?></td>
                            <td><?php echo bm_e($a['bed_number']); ?></td>
                            <td><?php echo $a['start_date'] ? bm_e(date('M d, Y', strtotime($a['start_date']))) : '—'; ?></td>
                            <td>
                                <div class="bm-row-actions">
                                    <button type="button" class="bm-icon-btn" title="Edit / transfer"
                                        onclick="editAssignment(<?php echo (int)$a['id']; ?>, <?php echo (int)$a['hostel_id']; ?>, <?php echo bm_e(json_encode($a['room_number'])); ?>, <?php echo bm_e(json_encode($a['bed_number'])); ?>)">
                                        <span class="mi mi-swap_horiz"></span>
                                    </button>
                                    <button type="button" class="bm-icon-btn danger" title="End assignment"
                                        onclick="endAssignment(<?php echo (int)$a['id']; ?>, <?php echo bm_e(json_encode($a['first_name'] . ' ' . $a['last_name'])); ?>)">
                                        <span class="mi mi-exit_to_app"></span>
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="bm-empty" id="bmAssignNoMatch" style="display:none;">
                <span class="mi mi-search_off"></span><h3>No assignments match</h3><p>Try a different student, class or hostel.</p>
            </div>
            <?php endif; ?>
        </div>

        <!-- ══ BOARDERS ══ -->
        <div class="bm-pane" id="bm-pane-boarders">
            <div class="bm-toolbar">
                <div class="bm-search"><span class="mi mi-search"></span><input type="search" id="bmRosterSearch" placeholder="Search students..." oninput="bmFilterRoster()"></div>
                <select class="bm-select" id="bmRosterType" onchange="bmFilterRoster()">
                    <option value="">All students</option>
                    <option value="Boarding">Boarders only</option>
                    <option value="Day Scholar">Day scholars only</option>
                </select>
                <span class="bm-count" id="bmRosterCount"></span>
            </div>
            <div class="bm-tablewrap">
                <table class="bm-table">
                    <thead>
                        <tr><th>Student</th><th>Class</th><th>Type</th><th>Hostel / Bed</th><th>Actions</th></tr>
                    </thead>
                    <tbody id="bmRosterBody">
                        <?php foreach ($roster as $r): ?>
                        <tr data-type="<?php echo bm_e($r['student_type']); ?>"
                            data-search="<?php echo bm_e(strtolower($r['first_name'] . ' ' . $r['last_name'] . ' ' . $r['admission_number'] . ' ' . ($r['class_name'] ?? ''))); ?>">
                            <td>
                                <div class="bm-name"><?php echo bm_e($r['first_name'] . ' ' . $r['last_name']); ?></div>
                                <div class="bm-muted"><?php echo bm_e($r['admission_number']); ?> &middot; <?php echo bm_e($r['gender'] ?? ''); ?></div>
                            </td>
                            <td><?php echo bm_e($r['class_name'] ?? 'N/A'); ?></td>
                            <td>
                                <span class="bm-pill <?php echo $r['student_type'] === 'Boarding' ? 'bm-pill--ok' : 'bm-pill--off'; ?>"><?php echo bm_e($r['student_type']); ?></span>
                            </td>
                            <td>
                                <?php if (!empty($r['hostel_id'])): ?>
                                <span class="bm-name"><?php echo bm_e($r['hostel_name']); ?></span>
                                <div class="bm-muted">Room <?php echo bm_e($r['room_number']); ?> &middot; Bed <?php echo bm_e($r['bed_number']); ?></div>
                                <?php else: ?>
                                <span class="bm-muted">Not assigned</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="bm-row-actions">
                                    <?php if ($r['student_type'] === 'Boarding'): ?>
                                        <?php if (empty($r['hostel_id'])): ?>
                                        <button type="button" class="bm-btn bm-btn--sm" onclick="bmQuickAssign(<?php echo (int)$r['id']; ?>)"><span class="mi mi-person_add" style="font-size:16px;"></span>Assign</button>
                                        <?php endif; ?>
                                        <button type="button" class="bm-btn bm-btn--sm" onclick="setStudentType(<?php echo (int)$r['id']; ?>, 'Day Scholar')">Mark day scholar</button>
                                    <?php else: ?>
                                        <button type="button" class="bm-btn bm-btn--sm bm-btn--primary" onclick="setStudentType(<?php echo (int)$r['id']; ?>, 'Boarding')"><span class="mi mi-hotel" style="font-size:16px;"></span>Mark boarder</button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="bm-empty" id="bmRosterNoMatch" style="display:none;">
                <span class="mi mi-search_off"></span><h3>No students match</h3><p>Adjust your search or type filter.</p>
            </div>
        </div>
    </div>
</div>

<!-- ══ Add Hostel ══ -->
<div id="addHostelModal" class="bm-modal">
    <div class="bm-modal__box">
        <div class="bm-modal__head">
            <h3>Add New Hostel</h3>
            <button type="button" class="bm-close" onclick="bmCloseModal('addHostelModal')"><span class="mi mi-close"></span></button>
        </div>
        <form method="POST">
            <div class="bm-modal__body">
                <input type="hidden" name="action" value="add_hostel">
                <div class="bm-field">
                    <label for="hostel_name">Hostel Name *</label>
                    <input type="text" name="hostel_name" id="hostel_name" required placeholder="e.g., Mwamba House">
                </div>
                <div class="bm-grid-2">
                    <div class="bm-field">
                        <label for="hostel_type">Hostel Type *</label>
                        <select name="hostel_type" id="hostel_type" required>
                            <option value="">Select Type</option>
                            <option value="boys">Boys Hostel</option>
                            <option value="girls">Girls Hostel</option>
                        </select>
                    </div>
                    <div class="bm-field">
                        <label for="capacity">Capacity (beds) *</label>
                        <input type="number" name="capacity" id="capacity" required min="1">
                    </div>
                </div>
                <div class="bm-grid-2">
                    <div class="bm-field">
                        <label for="warden_staff_id">Warden / Matron</label>
                        <select name="warden_staff_id" id="warden_staff_id" onchange="bmWardenContact(this, 'warden_contact')">
                            <option value="">Not assigned</option>
                            <?php foreach ($staff_list as $st): ?>
                            <option value="<?php echo (int)$st['id']; ?>" data-phone="<?php echo bm_e($st['phone']); ?>">
                                <?php echo bm_e($st['name'] . ($st['position'] ? ' — ' . $st['position'] : '')); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (empty($staff_list)): ?><div class="bm-hint">No staff records yet — add staff in HR to pick a warden.</div><?php endif; ?>
                    </div>
                    <div class="bm-field">
                        <label for="warden_contact">Warden contact</label>
                        <input type="text" name="warden_contact" id="warden_contact" placeholder="Phone (optional)">
                    </div>
                </div>
                <div class="bm-field" style="margin-bottom:0;">
                    <label for="description">Description</label>
                    <textarea name="description" id="description" rows="3" placeholder="Optional notes about this hostel"></textarea>
                </div>
            </div>
            <div class="bm-modal__foot">
                <button type="button" class="bm-btn" onclick="bmCloseModal('addHostelModal')">Cancel</button>
                <button type="submit" class="bm-btn bm-btn--primary"><span class="mi mi-add"></span>Add Hostel</button>
            </div>
        </form>
    </div>
</div>

<!-- ══ Edit Hostel ══ -->
<div id="editHostelModal" class="bm-modal">
    <div class="bm-modal__box">
        <div class="bm-modal__head">
            <h3>Edit Hostel</h3>
            <button type="button" class="bm-close" onclick="bmCloseModal('editHostelModal')"><span class="mi mi-close"></span></button>
        </div>
        <form method="POST">
            <div class="bm-modal__body">
                <input type="hidden" name="action" value="update_hostel">
                <input type="hidden" name="hostel_id" id="edit_hostel_id">
                <div class="bm-field">
                    <label for="edit_hostel_name">Hostel Name *</label>
                    <input type="text" name="hostel_name" id="edit_hostel_name" required>
                </div>
                <div class="bm-grid-2">
                    <div class="bm-field">
                        <label for="edit_hostel_type">Hostel Type *</label>
                        <select name="hostel_type" id="edit_hostel_type" required>
                            <option value="boys">Boys Hostel</option>
                            <option value="girls">Girls Hostel</option>
                        </select>
                    </div>
                    <div class="bm-field">
                        <label for="edit_capacity">Capacity (beds) *</label>
                        <input type="number" name="capacity" id="edit_capacity" required min="1">
                    </div>
                </div>
                <div class="bm-grid-2">
                    <div class="bm-field">
                        <label for="edit_warden_staff_id">Warden / Matron</label>
                        <select name="warden_staff_id" id="edit_warden_staff_id" onchange="bmWardenContact(this, 'edit_warden_contact')">
                            <option value="">Not assigned</option>
                            <?php foreach ($staff_list as $st): ?>
                            <option value="<?php echo (int)$st['id']; ?>" data-phone="<?php echo bm_e($st['phone']); ?>">
                                <?php echo bm_e($st['name'] . ($st['position'] ? ' — ' . $st['position'] : '')); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="bm-field">
                        <label for="edit_warden_contact">Warden contact</label>
                        <input type="text" name="warden_contact" id="edit_warden_contact" placeholder="Phone (optional)">
                    </div>
                </div>
                <div class="bm-field">
                    <label for="edit_description">Description</label>
                    <textarea name="description" id="edit_description" rows="2"></textarea>
                </div>
                <div class="bm-field" style="margin-bottom:0;">
                    <label for="edit_status">Status *</label>
                    <select name="status" id="edit_status" required>
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>
                </div>
            </div>
            <div class="bm-modal__foot">
                <button type="button" class="bm-btn" onclick="bmCloseModal('editHostelModal')">Cancel</button>
                <button type="submit" class="bm-btn bm-btn--primary"><span class="mi mi-save"></span>Update Hostel</button>
            </div>
        </form>
    </div>
</div>

<!-- ══ Add Room ══ -->
<div id="addRoomModal" class="bm-modal">
    <div class="bm-modal__box">
        <div class="bm-modal__head">
            <h3>Add Room</h3>
            <button type="button" class="bm-close" onclick="bmCloseModal('addRoomModal')"><span class="mi mi-close"></span></button>
        </div>
        <form method="POST">
            <div class="bm-modal__body">
                <input type="hidden" name="action" value="add_room">
                <div class="bm-field">
                    <label for="room_hostel_id">Hostel *</label>
                    <select name="hostel_id" id="room_hostel_id" required>
                        <option value="">Select Hostel</option>
                        <?php foreach ($hostels as $h): ?>
                        <option value="<?php echo (int)$h['id']; ?>"><?php echo bm_e($h['hostel_name'] . ' (' . ucfirst($h['hostel_type']) . ')'); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="bm-grid-2">
                    <div class="bm-field">
                        <label for="room_number">Room Name / Number *</label>
                        <input type="text" name="room_number" id="room_number" required placeholder="e.g., R101">
                    </div>
                    <div class="bm-field">
                        <label for="room_capacity">Beds *</label>
                        <input type="number" name="capacity" id="room_capacity" min="0" value="0" required>
                    </div>
                </div>
                <div class="bm-field" style="margin-bottom:0;">
                    <label for="room_notes">Notes</label>
                    <textarea name="notes" id="room_notes" rows="2" placeholder="Optional"></textarea>
                </div>
            </div>
            <div class="bm-modal__foot">
                <button type="button" class="bm-btn" onclick="bmCloseModal('addRoomModal')">Cancel</button>
                <button type="submit" class="bm-btn bm-btn--primary"><span class="mi mi-add"></span>Add Room</button>
            </div>
        </form>
    </div>
</div>

<!-- ══ Edit Room ══ -->
<div id="editRoomModal" class="bm-modal">
    <div class="bm-modal__box">
        <div class="bm-modal__head">
            <h3>Edit Room</h3>
            <button type="button" class="bm-close" onclick="bmCloseModal('editRoomModal')"><span class="mi mi-close"></span></button>
        </div>
        <form method="POST">
            <div class="bm-modal__body">
                <input type="hidden" name="action" value="update_room">
                <input type="hidden" name="room_id" id="edit_room_id">
                <div class="bm-field">
                    <label for="edit_room_hostel_id">Hostel *</label>
                    <select name="hostel_id" id="edit_room_hostel_id" required>
                        <?php foreach ($hostels as $h): ?>
                        <option value="<?php echo (int)$h['id']; ?>"><?php echo bm_e($h['hostel_name'] . ' (' . ucfirst($h['hostel_type']) . ')'); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="bm-grid-2">
                    <div class="bm-field">
                        <label for="edit_room_number">Room Name / Number *</label>
                        <input type="text" name="room_number" id="edit_room_number" required>
                    </div>
                    <div class="bm-field">
                        <label for="edit_room_capacity">Beds *</label>
                        <input type="number" name="capacity" id="edit_room_capacity" min="0" required>
                    </div>
                </div>
                <div class="bm-field" style="margin-bottom:0;">
                    <label for="edit_room_notes">Notes</label>
                    <textarea name="notes" id="edit_room_notes" rows="2"></textarea>
                </div>
            </div>
            <div class="bm-modal__foot">
                <button type="button" class="bm-btn" onclick="bmCloseModal('editRoomModal')">Cancel</button>
                <button type="submit" class="bm-btn bm-btn--primary"><span class="mi mi-save"></span>Update Room</button>
            </div>
        </form>
    </div>
</div>

<!-- ══ Assign Student ══ -->
<div id="assignStudentModal" class="bm-modal">
    <div class="bm-modal__box">
        <div class="bm-modal__head">
            <h3>Assign Boarder to a Bed</h3>
            <button type="button" class="bm-close" onclick="bmCloseModal('assignStudentModal')"><span class="mi mi-close"></span></button>
        </div>
        <form method="POST" id="bmAssignForm">
            <div class="bm-modal__body">
                <input type="hidden" name="action" value="assign_student">
                <div class="bm-field">
                    <label for="student_id">Student * <span class="bm-muted">(boarders without a bed)</span></label>
                    <select name="student_id" id="student_id" required>
                        <option value="">Select Student</option>
                        <?php foreach ($assignable as $s): ?>
                        <option value="<?php echo (int)$s['id']; ?>">
                            <?php echo bm_e($s['admission_number'] . ' - ' . $s['first_name'] . ' ' . $s['last_name'] . ' (' . ($s['class_name'] ?: 'No Class') . ')'); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (empty($assignable)): ?>
                    <div class="bm-hint">No boarders are waiting for a bed. Mark students as Boarding in the Boarders tab first.</div>
                    <?php endif; ?>
                </div>
                <div class="bm-grid-2">
                    <div class="bm-field">
                        <label for="assign_hostel_id">Hostel *</label>
                        <select name="hostel_id" id="assign_hostel_id" required onchange="bmFillRooms('assign_hostel_id', 'assign_room')">
                            <option value="">Select Hostel</option>
                            <?php foreach ($hostels as $h): ?>
                            <option value="<?php echo (int)$h['id']; ?>">
                                <?php echo bm_e($h['hostel_name'] . ' (' . ucfirst($h['hostel_type']) . ') - ' . (int)$h['current_occupancy'] . '/' . (int)$h['capacity']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="bm-field">
                        <label for="assign_room">Room *</label>
                        <input type="text" name="room_number" id="assign_room" list="bmRoomOptions" required placeholder="e.g., R101">
                        <datalist id="bmRoomOptions"></datalist>
                        <div class="bm-hint">Pick a defined room or type any room name.</div>
                    </div>
                </div>
                <div class="bm-grid-2">
                    <div class="bm-field">
                        <label for="bed_number">Bed Number *</label>
                        <input type="text" name="bed_number" id="bed_number" required placeholder="e.g., B1">
                    </div>
                    <div class="bm-field">
                        <label for="start_date">Start Date *</label>
                        <input type="date" name="start_date" id="start_date" required value="<?php echo date('Y-m-d'); ?>">
                    </div>
                </div>
            </div>
            <div class="bm-modal__foot">
                <button type="button" class="bm-btn" onclick="bmCloseModal('assignStudentModal')">Cancel</button>
                <button type="submit" class="bm-btn bm-btn--primary"><span class="mi mi-person_add"></span>Assign Student</button>
            </div>
        </form>
    </div>
</div>

<!-- ══ Edit / Transfer Assignment ══ -->
<div id="editAssignmentModal" class="bm-modal">
    <div class="bm-modal__box">
        <div class="bm-modal__head">
            <h3>Edit / Transfer Assignment</h3>
            <button type="button" class="bm-close" onclick="bmCloseModal('editAssignmentModal')"><span class="mi mi-close"></span></button>
        </div>
        <form method="POST">
            <div class="bm-modal__body">
                <input type="hidden" name="action" value="update_assignment">
                <input type="hidden" name="assignment_id" id="edit_assignment_id">
                <div class="bm-field">
                    <label for="edit_assign_hostel">Hostel *</label>
                    <select name="hostel_id" id="edit_assign_hostel" required onchange="bmFillRooms('edit_assign_hostel', 'edit_assign_room')">
                        <?php foreach ($hostels as $h): ?>
                        <option value="<?php echo (int)$h['id']; ?>"><?php echo bm_e($h['hostel_name'] . ' (' . ucfirst($h['hostel_type']) . ')'); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="bm-grid-2">
                    <div class="bm-field">
                        <label for="edit_assign_room">Room *</label>
                        <input type="text" name="room_number" id="edit_assign_room" list="bmRoomOptions2" required>
                        <datalist id="bmRoomOptions2"></datalist>
                    </div>
                    <div class="bm-field">
                        <label for="edit_assign_bed">Bed Number *</label>
                        <input type="text" name="bed_number" id="edit_assign_bed" required>
                    </div>
                </div>
            </div>
            <div class="bm-modal__foot">
                <button type="button" class="bm-btn" onclick="bmCloseModal('editAssignmentModal')">Cancel</button>
                <button type="submit" class="bm-btn bm-btn--primary"><span class="mi mi-save"></span>Save</button>
            </div>
        </form>
    </div>
</div>

<script>
var BM_HOSTELS = <?php echo json_encode(array_values($hostels), JSON_UNESCAPED_UNICODE); ?>;
var BM_ROOMS   = <?php echo json_encode(array_values($rooms), JSON_UNESCAPED_UNICODE); ?>;

function bmSwitchTab(name) {
    document.querySelectorAll('.bm-tab').forEach(function (b) {
        b.classList.toggle('active', b.getAttribute('data-bm-tab') === name);
    });
    document.querySelectorAll('.bm-pane').forEach(function (p) {
        p.classList.toggle('active', p.id === 'bm-pane-' + name);
    });
    try { history.replaceState(null, '', '#' + name); } catch (e) { /* ignore */ }
}

function bmOpenModal(id) {
    var m = document.getElementById(id);
    if (m) { m.classList.add('show'); document.body.style.overflow = 'hidden'; }
}

function bmCloseModal(id) {
    var m = document.getElementById(id);
    if (m) { m.classList.remove('show'); document.body.style.overflow = ''; }
}

document.querySelectorAll('.bm-modal').forEach(function (modal) {
    modal.addEventListener('click', function (e) { if (e.target === modal) bmCloseModal(modal.id); });
});
document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') { document.querySelectorAll('.bm-modal.show').forEach(function (m) { bmCloseModal(m.id); }); }
});

/* Fill the room datalist for the chosen hostel. */
function bmFillRooms(hostelSelectId, roomInputId) {
    var hid = (document.getElementById(hostelSelectId) || {}).value || '';
    var dl = document.getElementById(roomInputId === 'assign_room' ? 'bmRoomOptions' : 'bmRoomOptions2');
    if (!dl) return;
    dl.innerHTML = '';
    BM_ROOMS.forEach(function (r) {
        if (String(r.hostel_id) === String(hid)) {
            var o = document.createElement('option');
            o.value = r.room_number;
            dl.appendChild(o);
        }
    });
}

/* Auto-fill warden contact from the selected staff's phone. */
function bmWardenContact(sel, contactId) {
    var opt = sel.options[sel.selectedIndex];
    var el = document.getElementById(contactId);
    if (el && opt && opt.getAttribute('data-phone')) { el.value = opt.getAttribute('data-phone'); }
}

function bmFilterHostels() {
    var q = (document.getElementById('bmHostelSearch').value || '').toLowerCase().trim();
    var type = document.getElementById('bmHostelType').value || '';
    var cards = document.querySelectorAll('#bmHostelGrid .bm-hostel');
    var shown = 0;
    cards.forEach(function (card) {
        var name = card.getAttribute('data-name') || '';
        var ctype = card.getAttribute('data-type') || '';
        var ok = (q === '' || name.indexOf(q) !== -1) && (type === '' || ctype === type);
        card.style.display = ok ? '' : 'none';
        if (ok) shown++;
    });
    var nm = document.getElementById('bmHostelNoMatch');
    if (nm) nm.style.display = (shown === 0 && cards.length > 0) ? 'block' : 'none';
    var c = document.getElementById('bmHostelCount');
    if (c) c.textContent = shown + ' of ' + cards.length + ' hostels';
}

function bmFilterRooms() {
    var q = (document.getElementById('bmRoomSearch').value || '').toLowerCase().trim();
    var hid = document.getElementById('bmRoomHostel').value || '';
    var rows = document.querySelectorAll('#bmRoomBody tr');
    var shown = 0;
    rows.forEach(function (row) {
        var hay = row.getAttribute('data-search') || '';
        var rh = row.getAttribute('data-hostel') || '';
        var ok = (q === '' || hay.indexOf(q) !== -1) && (hid === '' || rh === hid);
        row.style.display = ok ? '' : 'none';
        if (ok) shown++;
    });
    var nm = document.getElementById('bmRoomNoMatch');
    if (nm) nm.style.display = (shown === 0 && rows.length > 0) ? 'block' : 'none';
    var c = document.getElementById('bmRoomCount');
    if (c) c.textContent = shown + ' of ' + rows.length + ' rooms';
}

function bmFilterAssignments() {
    var q = (document.getElementById('bmAssignSearch').value || '').toLowerCase().trim();
    var hid = document.getElementById('bmAssignHostel').value || '';
    var rows = document.querySelectorAll('#bmAssignBody tr');
    var shown = 0;
    rows.forEach(function (row) {
        var hay = row.getAttribute('data-search') || '';
        var rh = row.getAttribute('data-hostel') || '';
        var ok = (q === '' || hay.indexOf(q) !== -1) && (hid === '' || rh === hid);
        row.style.display = ok ? '' : 'none';
        if (ok) shown++;
    });
    var nm = document.getElementById('bmAssignNoMatch');
    if (nm) nm.style.display = (shown === 0 && rows.length > 0) ? 'block' : 'none';
    var c = document.getElementById('bmAssignCount');
    if (c) c.textContent = shown + ' of ' + rows.length + ' assignments';
}

function bmFilterRoster() {
    var q = (document.getElementById('bmRosterSearch').value || '').toLowerCase().trim();
    var type = document.getElementById('bmRosterType').value || '';
    var rows = document.querySelectorAll('#bmRosterBody tr');
    var shown = 0;
    rows.forEach(function (row) {
        var hay = row.getAttribute('data-search') || '';
        var rt = row.getAttribute('data-type') || '';
        var ok = (q === '' || hay.indexOf(q) !== -1) && (type === '' || rt === type);
        row.style.display = ok ? '' : 'none';
        if (ok) shown++;
    });
    var nm = document.getElementById('bmRosterNoMatch');
    if (nm) nm.style.display = (shown === 0 && rows.length > 0) ? 'block' : 'none';
    var c = document.getElementById('bmRosterCount');
    if (c) c.textContent = shown + ' of ' + rows.length + ' students';
}

function editHostel(hostelId) {
    var h = BM_HOSTELS.find(function (x) { return String(x.id) === String(hostelId); });
    if (!h) return;
    document.getElementById('edit_hostel_id').value = h.id;
    document.getElementById('edit_hostel_name').value = h.hostel_name;
    document.getElementById('edit_hostel_type').value = h.hostel_type;
    document.getElementById('edit_capacity').value = h.capacity;
    document.getElementById('edit_description').value = h.description || '';
    document.getElementById('edit_status').value = h.status;
    document.getElementById('edit_warden_staff_id').value = h.warden_staff_id || '';
    document.getElementById('edit_warden_contact').value = h.warden_contact || '';
    bmOpenModal('editHostelModal');
}

function editRoom(roomId) {
    var r = BM_ROOMS.find(function (x) { return String(x.id) === String(roomId); });
    if (!r) return;
    document.getElementById('edit_room_id').value = r.id;
    document.getElementById('edit_room_hostel_id').value = r.hostel_id;
    document.getElementById('edit_room_number').value = r.room_number;
    document.getElementById('edit_room_capacity').value = r.capacity;
    document.getElementById('edit_room_notes').value = r.notes || '';
    bmOpenModal('editRoomModal');
}

function editAssignment(id, hostelId, room, bed) {
    document.getElementById('edit_assignment_id').value = id;
    document.getElementById('edit_assign_hostel').value = hostelId;
    bmFillRooms('edit_assign_hostel', 'edit_assign_room');
    document.getElementById('edit_assign_room').value = room;
    document.getElementById('edit_assign_bed').value = bed;
    bmOpenModal('editAssignmentModal');
}

function bmQuickAssign(studentId) {
    var sel = document.getElementById('student_id');
    sel.value = studentId;
    bmOpenModal('assignStudentModal');
}

function bmPost(action, fields) {
    var form = document.createElement('form');
    form.method = 'POST';
    var html = '<input type="hidden" name="action" value="' + action + '">';
    Object.keys(fields).forEach(function (k) {
        html += '<input type="hidden" name="' + k + '" value="' + String(fields[k]).replace(/"/g, '&quot;') + '">';
    });
    form.innerHTML = html;
    document.body.appendChild(form);
    form.submit();
}

function deleteHostel(id, name) {
    if (confirm('Delete "' + name + '"?\n\nThis also removes its rooms and all student assignments.')) {
        bmPost('delete_hostel', { hostel_id: id });
    }
}
function deleteRoom(id, name) {
    if (confirm('Delete room "' + name + '"?')) {
        bmPost('delete_room', { room_id: id });
    }
}
function endAssignment(id, name) {
    if (confirm('End the boarding assignment for ' + name + '?')) {
        bmPost('end_assignment', { assignment_id: id });
    }
}
function setStudentType(id, type) {
    if (confirm('Mark this student as ' + type + '?')) {
        bmPost('set_student_type', { student_id: id, student_type: type });
    }
}

/* Initial state */
(function () {
    bmFilterHostels();
    bmFilterRooms();
    bmFilterAssignments();
    bmFilterRoster();
    var hash = (window.location.hash || '').replace('#', '');
    if (['overview', 'hostels', 'rooms', 'assignments', 'boarders'].indexOf(hash) !== -1) {
        bmSwitchTab(hash);
    }
})();
</script>

<?php include 'includes/footer.php'; ?>
