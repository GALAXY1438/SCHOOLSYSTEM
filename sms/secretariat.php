<?php
/**
 * Secretariat — front-office desk.
 *
 * Tabs: Overview | Visitors | Meetings
 *   - Visitors: record who came in, who they came to see, badge, check-out.
 *   - Meetings: schedule meetings with agenda, venue, attendees and minutes.
 *
 * Access is governed by requireRole('super_admin') (which lets custom-role
 * users in through the central page->permission map) plus the
 * secretariat.view / secretariat.visitors / secretariat.meetings permissions.
 */
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';
require_once 'includes/secretariat_core.php';
require_once 'includes/departments_core.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();
secretariat_ensure($db);
departments_ensure($db);

$is_super      = ($_SESSION['role'] ?? '') === 'super_admin';
$can_view      = $is_super || userHasPermission('secretariat.view');
$can_visitors  = $is_super || userHasPermission('secretariat.visitors');
$can_meetings  = $is_super || userHasPermission('secretariat.meetings');

if (!$can_view) {
    header('Location: index.php');
    exit;
}

function sec_e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function sec_redirect(string $tab, string $msg = '', string $type = 'success'): void
{
    if ($msg !== '') {
        $_SESSION['sec_flash'] = ['msg' => $msg, 'type' => $type];
    }
    header('Location: secretariat?tab=' . $tab);
    exit;
}

// ---- Handle actions -------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    try {
        switch ($action) {
            case 'save_visitor': {
                if (!$can_visitors) {
                    throw new Exception('You do not have permission to record visitors.');
                }
                $full_name = trim($_POST['full_name'] ?? '');
                if ($full_name === '') {
                    throw new Exception('Enter the visitor\'s name.');
                }
                $visit_date = trim($_POST['visit_date'] ?? '') ?: date('Y-m-d');
                $stmt = $db->prepare("INSERT INTO visitors
                    (full_name, phone, id_number, organization, purpose, person_to_visit,
                     department, badge_no, visit_date, time_in, status, notes, recorded_by)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'in', ?, ?)");
                $stmt->execute([
                    $full_name,
                    trim($_POST['phone'] ?? '') ?: null,
                    trim($_POST['id_number'] ?? '') ?: null,
                    trim($_POST['organization'] ?? '') ?: null,
                    trim($_POST['purpose'] ?? '') ?: null,
                    trim($_POST['person_to_visit'] ?? '') ?: null,
                    trim($_POST['department'] ?? '') ?: null,
                    trim($_POST['badge_no'] ?? '') ?: null,
                    $visit_date,
                    date('H:i:s'),
                    trim($_POST['notes'] ?? '') ?: null,
                    (int)($_SESSION['user_id'] ?? 0) ?: null,
                ]);
                sec_redirect('visitors', 'Visitor "' . $full_name . '" recorded.');
            }

            case 'checkout_visitor': {
                if (!$can_visitors) {
                    throw new Exception('You do not have permission to update visitors.');
                }
                $id = (int)($_POST['id'] ?? 0);
                $vs = $db->prepare("SELECT * FROM visitors WHERE id = ?");
                $vs->execute([$id]);
                $visitor = $vs->fetch(PDO::FETCH_ASSOC);
                if (!$visitor) {
                    throw new Exception('Visitor record not found.');
                }

                $db->prepare("UPDATE visitors SET status = 'out', time_out = ? WHERE id = ?")
                   ->execute([date('H:i:s'), $id]);

                // Thank the visitor by SMS (uses the configured SMS settings).
                $sms_note = secretariat_send_thankyou_sms($db, $visitor);
                sec_redirect('visitors', 'Visitor checked out.' . $sms_note);
            }

            case 'delete_visitor': {
                if (!$can_visitors) {
                    throw new Exception('You do not have permission to delete visitors.');
                }
                $id = (int)($_POST['id'] ?? 0);
                $db->prepare("DELETE FROM visitors WHERE id = ?")->execute([$id]);
                sec_redirect('visitors', 'Visitor record deleted.');
            }

            case 'save_meeting': {
                if (!$can_meetings) {
                    throw new Exception('You do not have permission to manage meetings.');
                }
                $title = trim($_POST['title'] ?? '');
                if ($title === '') {
                    throw new Exception('Enter a meeting title.');
                }
                $meeting_id = (int)($_POST['meeting_id'] ?? 0);
                $data = [
                    $title,
                    trim($_POST['agenda'] ?? '') ?: null,
                    trim($_POST['venue'] ?? '') ?: null,
                    trim($_POST['meeting_date'] ?? '') ?: date('Y-m-d'),
                    trim($_POST['start_time'] ?? '') ?: null,
                    trim($_POST['end_time'] ?? '') ?: null,
                    trim($_POST['organizer'] ?? '') ?: null,
                    trim($_POST['attendees'] ?? '') ?: null,
                    in_array($_POST['status'] ?? '', array_keys(secretariat_meeting_statuses()), true)
                        ? $_POST['status'] : 'scheduled',
                ];

                if ($meeting_id > 0) {
                    $data[] = date('Y-m-d H:i:s');
                    $data[] = $meeting_id;
                    $stmt = $db->prepare("UPDATE secretariat_meetings SET
                        title = ?, agenda = ?, venue = ?, meeting_date = ?, start_time = ?,
                        end_time = ?, organizer = ?, attendees = ?, status = ?, updated_at = ?
                        WHERE id = ?");
                    $stmt->execute($data);
                    sec_redirect('meetings', 'Meeting updated.');
                }

                $stmt = $db->prepare("INSERT INTO secretariat_meetings
                    (title, agenda, venue, meeting_date, start_time, end_time, organizer,
                     attendees, status, created_by)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $data[] = (int)($_SESSION['user_id'] ?? 0) ?: null;
                $stmt->execute($data);
                sec_redirect('meetings', 'Meeting "' . $title . '" scheduled.');
            }

            case 'complete_meeting':
            case 'cancel_meeting':
            case 'reopen_meeting': {
                if (!$can_meetings) {
                    throw new Exception('You do not have permission to manage meetings.');
                }
                $id = (int)($_POST['id'] ?? 0);
                $status = $action === 'complete_meeting' ? 'completed'
                        : ($action === 'cancel_meeting' ? 'cancelled' : 'scheduled');
                $db->prepare("UPDATE secretariat_meetings SET status = ?, updated_at = ? WHERE id = ?")
                   ->execute([$status, date('Y-m-d H:i:s'), $id]);
                sec_redirect('meetings', 'Meeting marked as ' . $status . '.');
            }

            case 'delete_meeting': {
                if (!$can_meetings) {
                    throw new Exception('You do not have permission to delete meetings.');
                }
                $id = (int)($_POST['id'] ?? 0);
                $db->prepare("DELETE FROM secretariat_meetings WHERE id = ?")->execute([$id]);
                sec_redirect('meetings', 'Meeting deleted.');
            }
        }
    } catch (Throwable $e) {
        sec_redirect(
            in_array($action, ['save_meeting', 'complete_meeting', 'cancel_meeting', 'reopen_meeting', 'delete_meeting'], true) ? 'meetings' : 'visitors',
            $e->getMessage(),
            'error'
        );
    }
}

// ---- Flash ---------------------------------------------------------------
$message = '';
$message_type = 'success';
if (!empty($_SESSION['sec_flash'])) {
    $message = (string)($_SESSION['sec_flash']['msg'] ?? '');
    $message_type = (string)($_SESSION['sec_flash']['type'] ?? 'success');
    unset($_SESSION['sec_flash']);
}

// ---- Current tab ---------------------------------------------------------
$tabs = ['overview', 'visitors', 'meetings', 'reports'];
$activeTab = in_array($_GET['tab'] ?? '', $tabs, true) ? $_GET['tab'] : 'overview';
if ($activeTab === 'visitors' && !$can_visitors) {
    $activeTab = 'overview';
}
if ($activeTab === 'meetings' && !$can_meetings) {
    $activeTab = 'overview';
}

$today     = date('Y-m-d');
$weekEnd   = date('Y-m-d', strtotime('+7 days'));

// ---- Overview stats ------------------------------------------------------
$s = $db->prepare("SELECT COUNT(*) FROM visitors WHERE visit_date = ?");
$s->execute([$today]);
$stat_visitors_today = (int)$s->fetchColumn();

$stat_in_premises = (int)$db->query("SELECT COUNT(*) FROM visitors WHERE status = 'in'")->fetchColumn();

$s = $db->prepare("SELECT COUNT(*) FROM secretariat_meetings WHERE status = 'scheduled' AND meeting_date >= ?");
$s->execute([$today]);
$stat_upcoming_meetings = (int)$s->fetchColumn();

$s = $db->prepare("SELECT COUNT(*) FROM secretariat_meetings WHERE meeting_date BETWEEN ? AND ?");
$s->execute([$today, $weekEnd]);
$stat_week_meetings = (int)$s->fetchColumn();

// Recent visitors + upcoming meetings for the overview.
$recent_visitors = $db->query("SELECT * FROM visitors ORDER BY visit_date DESC, id DESC LIMIT 6")->fetchAll(PDO::FETCH_ASSOC);
$s = $db->prepare("SELECT * FROM secretariat_meetings WHERE meeting_date >= ? ORDER BY meeting_date ASC, start_time ASC LIMIT 5");
$s->execute([$today]);
$upcoming_list = $s->fetchAll(PDO::FETCH_ASSOC);

// ---- Visitors tab --------------------------------------------------------
$vq = trim($_GET['vq'] ?? '');
if ($vq !== '') {
    $stmt = $db->prepare("SELECT * FROM visitors
        WHERE LOWER(full_name) LIKE LOWER(?) OR LOWER(person_to_visit) LIKE LOWER(?)
           OR LOWER(organization) LIKE LOWER(?) OR LOWER(badge_no) LIKE LOWER(?)
        ORDER BY visit_date DESC, id DESC LIMIT 300");
    $like = '%' . $vq . '%';
    $stmt->execute([$like, $like, $like, $like]);
} else {
    $stmt = $db->query("SELECT * FROM visitors ORDER BY visit_date DESC, id DESC LIMIT 300");
}
$visitors = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ---- Meetings tab --------------------------------------------------------
$mq = trim($_GET['mq'] ?? '');
if ($mq !== '') {
    $stmt = $db->prepare("SELECT * FROM secretariat_meetings
        WHERE LOWER(title) LIKE LOWER(?) OR LOWER(venue) LIKE LOWER(?) OR LOWER(organizer) LIKE LOWER(?)
        ORDER BY meeting_date DESC, start_time ASC LIMIT 300");
    $like = '%' . $mq . '%';
    $stmt->execute([$like, $like, $like]);
} else {
    $stmt = $db->query("SELECT * FROM secretariat_meetings ORDER BY meeting_date DESC, start_time ASC LIMIT 300");
}
$meetings = $stmt->fetchAll(PDO::FETCH_ASSOC);

$meeting_statuses = secretariat_meeting_statuses();

// Departments for the dropdown — managed under HR > Departments, with a
// fallback to departments already recorded against staff.
$departments = departments_names($db);
if (empty($departments)) {
    try {
        $departments = $db->query("SELECT DISTINCT department FROM staff
            WHERE department IS NOT NULL AND department <> ''
            ORDER BY department")->fetchAll(PDO::FETCH_COLUMN);
    } catch (Throwable $e) {
        $departments = [];
    }
}

// ---- Reports tab ---------------------------------------------------------
$rfrom = trim($_GET['rfrom'] ?? '');
$rto   = trim($_GET['rto'] ?? '');
$date_ok = static function (string $d): bool {
    return (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $d);
};
if (!$date_ok($rfrom) || !$date_ok($rto)) {
    // Default range: this week (Monday → Sunday).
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

// Daily breakdown for the period.
$vmap = [];
$s = $db->prepare("SELECT visit_date, COUNT(*) AS c,
        SUM(CASE WHEN status = 'out' THEN 1 ELSE 0 END) AS outc
    FROM visitors WHERE visit_date BETWEEN ? AND ?
    GROUP BY visit_date");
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
$max_day = 0;
$cursor = strtotime($rfrom);
$end = strtotime($rto);
while ($cursor !== false && $cursor <= $end) {
    $d = date('Y-m-d', $cursor);
    $v = $vmap[$d] ?? null;
    $visitors_n = $v ? (int)$v['c'] : 0;
    $report_days[] = [
        'date'     => $d,
        'visitors' => $visitors_n,
        'out'      => $v ? (int)$v['outc'] : 0,
        'meetings' => $mmap[$d] ?? 0,
    ];
    $max_day = max($max_day, $visitors_n);
    $cursor = strtotime('+1 day', $cursor);
}

// Top hosts and departments over the period.
$s = $db->prepare("SELECT person_to_visit AS label, COUNT(*) AS c FROM visitors
    WHERE visit_date BETWEEN ? AND ? AND person_to_visit IS NOT NULL AND person_to_visit <> ''
    GROUP BY person_to_visit ORDER BY c DESC LIMIT 5");
$s->execute([$rfrom, $rto]);
$top_hosts = $s->fetchAll(PDO::FETCH_ASSOC);

$s = $db->prepare("SELECT department AS label, COUNT(*) AS c FROM visitors
    WHERE visit_date BETWEEN ? AND ? AND department IS NOT NULL AND department <> ''
    GROUP BY department ORDER BY c DESC LIMIT 5");
$s->execute([$rfrom, $rto]);
$top_depts = $s->fetchAll(PDO::FETCH_ASSOC);

$report_range_label = date('d M Y', strtotime($rfrom)) . ' – ' . date('d M Y', strtotime($rto));

$page_title = 'Secretariat';
include 'includes/header.php';
?>
<style>
.sec-head { display: flex; justify-content: space-between; align-items: flex-end; gap: 16px; flex-wrap: wrap; margin-bottom: 12px; }
.sec-head h2 { margin: 0 0 3px; font-size: 20px; font-weight: 600; color: var(--mono-text); }
.sec-head p { margin: 0; font-size: 12.5px; color: var(--mono-muted); }

body .card { background: var(--mono-surface) !important; border: 1px solid var(--mono-border) !important; border-radius: 10px !important; box-shadow: none !important; margin-bottom: 12px !important; }
.card-header { padding: 12px 14px; border-bottom: 1px solid var(--mono-border); display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; }
.card-title { font-size: 14px; font-weight: 600; color: var(--mono-text); margin: 0; }
.card-sub { font-size: 11.5px; color: var(--mono-muted); }
.table-container { overflow-x: auto; }

.sec-tabs { display: flex; gap: 6px; margin-bottom: 12px; flex-wrap: wrap; }
.sec-tab { height: 32px; padding: 0 14px; display: inline-flex; align-items: center; gap: 6px; border: 1px solid var(--mono-border); border-radius: 6px; background: var(--mono-surface); color: var(--mono-text-2); font-family: inherit; font-size: 12.5px; font-weight: 500; cursor: pointer; }
.sec-tab .mi { font-size: 16px; }
.sec-tab:hover { background: var(--mono-hover); }
.sec-tab.active { background: var(--mono-solid); border-color: var(--mono-solid); color: var(--mono-on-solid); }
.sec-panel { display: none; }
.sec-panel.active { display: block; }

.sec-stats { display: grid; grid-template-columns: repeat(4, 1fr); gap: 12px; margin-bottom: 12px; }
.sec-stat { padding: 14px; border: 1px solid var(--mono-border); border-radius: 10px; background: var(--mono-surface); display: flex; align-items: center; gap: 12px; }
.sec-stat .sec-stat-icon { width: 40px; height: 40px; border-radius: 10px; border: 1px solid var(--mono-border); background: var(--mono-surface-2); display: flex; align-items: center; justify-content: center; flex: none; }
.sec-stat .sec-stat-icon .mi { font-size: 21px; }
.sec-stat b { display: block; font-size: 22px; font-weight: 600; color: var(--mono-text); line-height: 1.15; }
.sec-stat span { font-size: 10px; font-weight: 600; letter-spacing: .5px; text-transform: uppercase; color: var(--mono-muted); }

.sec-cols { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }

body .data-table { width: 100%; border-collapse: collapse; }
body .data-table th { background: var(--mono-surface-2) !important; padding: 9px 12px; text-align: left; font-weight: 600; font-size: 10.5px; letter-spacing: .4px; text-transform: uppercase; color: var(--mono-muted) !important; border-bottom: 1px solid var(--mono-border) !important; white-space: nowrap; }
body .data-table td { padding: 9px 12px; border-bottom: 1px solid var(--mono-border) !important; font-size: 12.5px; color: var(--mono-text); vertical-align: middle; }
body .data-table tbody tr:hover { background: var(--mono-hover) !important; }
body .data-table td[colspan] { text-align: center; color: var(--mono-muted) !important; padding: 24px 12px; }
.data-table code { font-size: 11.5px; padding: 1px 6px; border: 1px solid var(--mono-border); border-radius: 4px; background: var(--mono-surface-2); }

body .badge { display: inline-block; padding: 1px 8px; border-radius: 999px; font-size: 10px; font-weight: 600; letter-spacing: .4px; text-transform: uppercase; background: transparent !important; border: 1px solid var(--mono-border) !important; color: var(--mono-text-2) !important; }
.sec-badge-ok { border-color: var(--mono-border-strong) !important; color: var(--mono-text) !important; }
.sec-badge-no { border-style: dashed !important; }
.sec-badge-wait { border-style: dashed !important; }

body .material-btn, body .mbtn { height: 32px; padding: 0 13px; display: inline-flex; align-items: center; justify-content: center; gap: 6px; font-family: inherit; font-size: 12.5px; font-weight: 500; border-radius: 6px; background: transparent; color: var(--mono-text); border: 1px solid var(--mono-border-strong); cursor: pointer; text-decoration: none; white-space: nowrap; }
body .material-btn:hover, body .mbtn:hover { background: var(--mono-hover); }
body .material-btn .mi, body .mbtn .mi { font-size: 16px; }
body .material-btn.primary, body .mbtn.primary { background: var(--mono-solid) !important; color: var(--mono-on-solid) !important; border-color: var(--mono-solid) !important; }
body .mbtn.ghost { border-color: var(--mono-border) !important; }

body .action-btn { height: 28px; width: 28px; padding: 0; display: inline-flex; align-items: center; justify-content: center; border: 1px solid var(--mono-border) !important; border-radius: 6px; background: var(--mono-surface) !important; color: var(--mono-text-2) !important; margin-right: 4px; cursor: pointer; }
body .action-btn:hover { background: var(--mono-hover) !important; color: var(--mono-text) !important; border-color: var(--mono-border-strong) !important; }
body .action-btn .mi { font-size: 16px; }

.sec-search { position: relative; width: 240px; max-width: 100%; }
.sec-search input { width: 100%; height: 32px; padding: 0 10px 0 32px; border: 1px solid var(--mono-border); border-radius: 6px; background: var(--mono-surface); color: var(--mono-text); font-family: inherit; font-size: 12px; box-sizing: border-box; }
.sec-search input:focus { outline: none; border-color: var(--mono-border-strong); box-shadow: 0 0 0 2px var(--mono-ring); }
.sec-search .mi { position: absolute; left: 9px; top: 50%; transform: translateY(-50%); font-size: 16px; color: var(--mono-muted); }

.alert { padding: 10px 12px; border-radius: 8px; margin-bottom: 12px; display: flex; align-items: center; gap: 8px; font-size: 12.5px; background: var(--mono-surface-2) !important; color: var(--mono-text) !important; border: 1px solid var(--mono-border) !important; border-left: 3px solid var(--mono-border-strong) !important; }
.alert .mi { font-size: 16px; }

.modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,.45); z-index: 1000; align-items: center; justify-content: center; padding: 16px; }
.modal.show { display: flex; }
body .modal-content { background: var(--mono-surface) !important; border: 1px solid var(--mono-border) !important; border-radius: 10px !important; box-shadow: var(--mono-shadow); width: 92%; max-height: 90vh; overflow-y: auto; padding: 0 !important; }
#visitorModal.modal .modal-content, #meetingModal.modal .modal-content { max-width: 620px; }
#deleteModal.modal .modal-content { max-width: 420px; }
.modal-header { padding: 12px 14px; border-bottom: 1px solid var(--mono-border); display: flex; justify-content: space-between; align-items: center; position: sticky; top: 0; background: var(--mono-surface); z-index: 2; }
.modal-title { font-size: 14px; font-weight: 600; color: var(--mono-text); margin: 0; }
.modal-body { padding: 14px; }
.modal-body p { margin: 0 0 10px; font-size: 12.5px; color: var(--mono-muted); }
.modal-footer { padding: 10px 14px; border-top: 1px solid var(--mono-border); display: flex; justify-content: flex-end; gap: 8px; }
.close-btn { display: flex; align-items: center; justify-content: center; width: 26px; height: 26px; padding: 0; background: none; border: none; border-radius: 6px; color: var(--mono-text-2); cursor: pointer; }
.close-btn:hover { background: var(--mono-hover); }
.close-btn .mi { font-size: 17px; }

.form-group { margin-bottom: 10px; }
.form-group label { display: block; margin-bottom: 4px; font-weight: 600; font-size: 10.5px; letter-spacing: .4px; text-transform: uppercase; color: var(--mono-muted); }
.form-group input, .form-group select, .form-group textarea { width: 100%; height: 36px; padding: 0 10px; border: 1px solid var(--mono-border); border-radius: 6px; font-family: inherit; font-size: 12.5px; background: var(--mono-surface); color: var(--mono-text); box-sizing: border-box; }
.form-group textarea { height: auto; min-height: 60px; padding: 8px 10px; resize: vertical; }
.form-group input:focus, .form-group select:focus, .form-group textarea:focus { outline: none; border-color: var(--mono-border-strong); box-shadow: 0 0 0 2px var(--mono-ring); }
.form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 0 12px; }
.form-row.three { grid-template-columns: 1fr 1fr 1fr; }

.sec-empty { padding: 22px 12px; text-align: center; color: var(--mono-muted); font-size: 12.5px; }

.sec-filters { padding: 12px 14px; display: flex; gap: 10px; flex-wrap: wrap; align-items: flex-end; border-bottom: 1px solid var(--mono-border); }
.rpt-field { display: flex; flex-direction: column; gap: 4px; }
.rpt-field label { font-size: 10.5px; font-weight: 600; letter-spacing: .4px; text-transform: uppercase; color: var(--mono-muted); }
.rpt-field input { height: 32px; padding: 0 10px; border: 1px solid var(--mono-border); border-radius: 6px; background: var(--mono-surface); color: var(--mono-text); font-family: inherit; font-size: 12px; }
.rpt-field input:focus { outline: none; border-color: var(--mono-border-strong); box-shadow: 0 0 0 2px var(--mono-ring); }
.rpt-bar { height: 6px; border-radius: 3px; background: var(--mono-surface-2); border: 1px solid var(--mono-border); overflow: hidden; min-width: 80px; }
.rpt-bar span { display: block; height: 100%; background: var(--mono-solid); }
.rpt-list { display: flex; justify-content: space-between; align-items: center; gap: 12px; padding: 8px 0; border-bottom: 1px solid var(--mono-border); }
.rpt-list:last-child { border-bottom: 0; }
.rpt-list .rpt-name { font-size: 13px; color: var(--mono-text); }
.rpt-list .rpt-count { font-size: 11px; text-transform: uppercase; letter-spacing: .05em; color: var(--mono-text-2); border: 1px solid var(--mono-border); border-radius: 999px; padding: 3px 9px; }

@media (max-width: 860px) {
    .sec-stats { grid-template-columns: 1fr 1fr; }
    .sec-cols { grid-template-columns: 1fr; }
    .form-row, .form-row.three { grid-template-columns: 1fr; }
    .sec-search { width: 100%; }
}
</style>

<?php if ($message !== ''): ?>
<div class="alert">
    <span class="mi <?php echo 'mi-' . ($message_type === 'success' ? 'check_circle' : 'error'); ?>"></span>
    <span><?php echo sec_e($message); ?></span>
</div>
<?php endif; ?>

<div class="sec-head">
    <div>
        <h2>Secretariat</h2>
        <p>Front-office desk &mdash; visitors and meetings</p>
    </div>
    <div style="display:flex; gap:8px; flex-wrap:wrap;">
        <?php if ($can_visitors): ?>
        <button type="button" class="material-btn primary" onclick="openVisitorModal()">
            <span class="mi mi-person_add"></span> Record Visitor
        </button>
        <?php endif; ?>
        <?php if ($can_meetings): ?>
        <button type="button" class="material-btn" onclick="openMeetingModal()">
            <span class="mi mi-event"></span> Schedule Meeting
        </button>
        <?php endif; ?>
    </div>
</div>

<div class="sec-tabs">
    <button type="button" class="sec-tab <?php echo $activeTab === 'overview' ? 'active' : ''; ?>" onclick="secTab('overview', this)">
        <span class="mi mi-dashboard"></span> Overview
    </button>
    <?php if ($can_visitors): ?>
    <button type="button" class="sec-tab <?php echo $activeTab === 'visitors' ? 'active' : ''; ?>" onclick="secTab('visitors', this)">
        <span class="mi mi-how_to_reg"></span> Visitors
    </button>
    <?php endif; ?>
    <?php if ($can_meetings): ?>
    <button type="button" class="sec-tab <?php echo $activeTab === 'meetings' ? 'active' : ''; ?>" onclick="secTab('meetings', this)">
        <span class="mi mi-event"></span> Meetings
    </button>
    <?php endif; ?>
    <button type="button" class="sec-tab <?php echo $activeTab === 'reports' ? 'active' : ''; ?>" onclick="secTab('reports', this)">
        <span class="mi mi-assessment"></span> Reports
    </button>
</div>

<!-- ============================ OVERVIEW ============================ -->
<div id="overview-panel" class="sec-panel <?php echo $activeTab === 'overview' ? 'active' : ''; ?>">
    <div class="sec-stats">
        <div class="sec-stat">
            <div class="sec-stat-icon"><span class="mi mi-how_to_reg"></span></div>
            <div><b><?php echo $stat_visitors_today; ?></b><span>Visitors today</span></div>
        </div>
        <div class="sec-stat">
            <div class="sec-stat-icon"><span class="mi mi-groups"></span></div>
            <div><b><?php echo $stat_in_premises; ?></b><span>Currently in</span></div>
        </div>
        <div class="sec-stat">
            <div class="sec-stat-icon"><span class="mi mi-event"></span></div>
            <div><b><?php echo $stat_upcoming_meetings; ?></b><span>Upcoming meetings</span></div>
        </div>
        <div class="sec-stat">
            <div class="sec-stat-icon"><span class="mi mi-schedule"></span></div>
            <div><b><?php echo $stat_week_meetings; ?></b><span>Meetings next 7 days</span></div>
        </div>
    </div>

    <div class="sec-cols">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Recent visitors</h3>
                <?php if ($can_visitors): ?>
                <a class="mbtn ghost" href="secretariat?tab=visitors">View all</a>
                <?php endif; ?>
            </div>
            <div class="table-container">
                <table class="data-table">
                    <thead><tr><th>Visitor</th><th>Seen by</th><th>Status</th></tr></thead>
                    <tbody>
                        <?php if (empty($recent_visitors)): ?>
                        <tr><td colspan="3">No visitors recorded yet.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($recent_visitors as $v): ?>
                        <tr>
                            <td><strong><?php echo sec_e($v['full_name']); ?></strong><br><span class="card-sub"><?php echo sec_e(date('d M Y', strtotime($v['visit_date']))); ?></span></td>
                            <td><?php echo sec_e($v['person_to_visit'] ?: '-'); ?></td>
                            <td><span class="badge <?php echo $v['status'] === 'out' ? 'sec-badge-no' : 'sec-badge-ok'; ?>"><?php echo $v['status'] === 'out' ? 'Out' : 'In'; ?></span></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Upcoming meetings</h3>
                <?php if ($can_meetings): ?>
                <a class="mbtn ghost" href="secretariat?tab=meetings">View all</a>
                <?php endif; ?>
            </div>
            <div class="table-container">
                <table class="data-table">
                    <thead><tr><th>Meeting</th><th>When</th><th>Venue</th></tr></thead>
                    <tbody>
                        <?php if (empty($upcoming_list)): ?>
                        <tr><td colspan="3">No upcoming meetings.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($upcoming_list as $m): ?>
                        <tr>
                            <td><strong><?php echo sec_e($m['title']); ?></strong></td>
                            <td><?php echo sec_e(date('d M Y', strtotime($m['meeting_date']))); ?><?php echo $m['start_time'] ? ' &middot; ' . sec_e(date('g:i A', strtotime($m['start_time']))) : ''; ?></td>
                            <td><?php echo sec_e($m['venue'] ?: '-'); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- ============================ VISITORS ============================ -->
<?php if ($can_visitors): ?>
<div id="visitors-panel" class="sec-panel <?php echo $activeTab === 'visitors' ? 'active' : ''; ?>">
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Visitor log</h3>
            <form method="GET" class="sec-search">
                <input type="hidden" name="tab" value="visitors">
                <span class="mi mi-search"></span>
                <input type="text" name="vq" value="<?php echo sec_e($vq); ?>" placeholder="Search name, host, badge...">
            </form>
        </div>
        <div class="table-container">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Visitor</th>
                        <th>Contact</th>
                        <th>Visiting</th>
                        <th>Purpose</th>
                        <th>Badge</th>
                        <th>In</th>
                        <th>Out</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($visitors)): ?>
                    <tr><td colspan="9">No visitor records<?php echo $vq !== '' ? ' match your search' : ''; ?>. Use “Record Visitor” to add one.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($visitors as $v): ?>
                    <tr>
                        <td>
                            <strong><?php echo sec_e($v['full_name']); ?></strong><br>
                            <span class="card-sub"><?php echo sec_e(date('d M Y', strtotime($v['visit_date']))); ?><?php echo $v['organization'] ? ' &middot; ' . sec_e($v['organization']) : ''; ?></span>
                        </td>
                        <td><?php echo sec_e($v['phone'] ?: '-'); ?><?php echo $v['id_number'] ? '<br><span class="card-sub">ID ' . sec_e($v['id_number']) . '</span>' : ''; ?></td>
                        <td><?php echo sec_e($v['person_to_visit'] ?: '-'); ?><?php echo $v['department'] ? '<br><span class="card-sub">' . sec_e($v['department']) . '</span>' : ''; ?></td>
                        <td><?php echo sec_e($v['purpose'] ?: '-'); ?></td>
                        <td><?php echo sec_e($v['badge_no'] ?: '-'); ?></td>
                        <td><?php echo $v['time_in'] ? sec_e(date('g:i A', strtotime($v['time_in']))) : '-'; ?></td>
                        <td><?php echo $v['time_out'] ? sec_e(date('g:i A', strtotime($v['time_out']))) : '-'; ?></td>
                        <td><span class="badge <?php echo $v['status'] === 'out' ? 'sec-badge-no' : 'sec-badge-ok'; ?>"><?php echo $v['status'] === 'out' ? 'Out' : 'In'; ?></span></td>
                        <td>
                            <?php if ($v['status'] !== 'out'): ?>
                            <button type="button" class="action-btn" title="Check out"
                                    onclick="submitAction('checkout_visitor', <?php echo (int)$v['id']; ?>)">
                                <span class="mi mi-logout"></span>
                            </button>
                            <?php endif; ?>
                            <button type="button" class="action-btn" title="Delete"
                                    data-name="<?php echo sec_e($v['full_name']); ?>"
                                    onclick="confirmDelete('delete_visitor', <?php echo (int)$v['id']; ?>, this, 'visitor')">
                                <span class="mi mi-delete"></span>
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- ============================ MEETINGS ============================ -->
<?php if ($can_meetings): ?>
<div id="meetings-panel" class="sec-panel <?php echo $activeTab === 'meetings' ? 'active' : ''; ?>">
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Meetings</h3>
            <form method="GET" class="sec-search">
                <input type="hidden" name="tab" value="meetings">
                <span class="mi mi-search"></span>
                <input type="text" name="mq" value="<?php echo sec_e($mq); ?>" placeholder="Search title, venue, organizer...">
            </form>
        </div>
        <div class="table-container">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Meeting</th>
                        <th>Date</th>
                        <th>Time</th>
                        <th>Venue</th>
                        <th>Organizer</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($meetings)): ?>
                    <tr><td colspan="7">No meetings<?php echo $mq !== '' ? ' match your search' : ''; ?>. Use “Schedule Meeting” to add one.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($meetings as $m): ?>
                    <tr>
                        <td>
                            <strong><?php echo sec_e($m['title']); ?></strong>
                            <?php if (!empty($m['agenda'])): ?><br><span class="card-sub"><?php echo sec_e(mb_strimwidth($m['agenda'], 0, 70, '…')); ?></span><?php endif; ?>
                        </td>
                        <td><?php echo sec_e(date('d M Y', strtotime($m['meeting_date']))); ?></td>
                        <td>
                            <?php
                            if ($m['start_time']) {
                                echo sec_e(date('g:i A', strtotime($m['start_time'])));
                                if ($m['end_time']) {
                                    echo ' &ndash; ' . sec_e(date('g:i A', strtotime($m['end_time'])));
                                }
                            } else {
                                echo '-';
                            }
                            ?>
                        </td>
                        <td><?php echo sec_e($m['venue'] ?: '-'); ?></td>
                        <td><?php echo sec_e($m['organizer'] ?: '-'); ?></td>
                        <td><span class="badge <?php echo secretariat_meeting_status_class($m['status']); ?>"><?php echo sec_e($meeting_statuses[$m['status']] ?? ucfirst($m['status'])); ?></span></td>
                        <td>
                            <button type="button" class="action-btn" title="Edit"
                                    onclick='editMeeting(<?php echo json_encode([
                                        "id" => (int)$m["id"],
                                        "title" => $m["title"],
                                        "agenda" => $m["agenda"],
                                        "venue" => $m["venue"],
                                        "meeting_date" => $m["meeting_date"],
                                        "start_time" => $m["start_time"],
                                        "end_time" => $m["end_time"],
                                        "organizer" => $m["organizer"],
                                        "attendees" => $m["attendees"],
                                        "status" => $m["status"],
                                    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>)'>
                                <span class="mi mi-edit"></span>
                            </button>
                            <?php if ($m['status'] === 'scheduled'): ?>
                            <button type="button" class="action-btn" title="Mark completed"
                                    onclick="submitAction('complete_meeting', <?php echo (int)$m['id']; ?>)">
                                <span class="mi mi-check_circle"></span>
                            </button>
                            <button type="button" class="action-btn" title="Cancel meeting"
                                    onclick="submitAction('cancel_meeting', <?php echo (int)$m['id']; ?>)">
                                <span class="mi mi-cancel"></span>
                            </button>
                            <?php else: ?>
                            <button type="button" class="action-btn" title="Reopen"
                                    onclick="submitAction('reopen_meeting', <?php echo (int)$m['id']; ?>)">
                                <span class="mi mi-restart_alt"></span>
                            </button>
                            <?php endif; ?>
                            <button type="button" class="action-btn" title="Delete"
                                    data-name="<?php echo sec_e($m['title']); ?>"
                                    onclick="confirmDelete('delete_meeting', <?php echo (int)$m['id']; ?>, this, 'meeting')">
                                <span class="mi mi-delete"></span>
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- ============================ REPORTS ============================ -->
<div id="reports-panel" class="sec-panel <?php echo $activeTab === 'reports' ? 'active' : ''; ?>">
    <div class="card">
        <div class="card-header">
            <div>
                <h3 class="card-title">Visitation report</h3>
                <div class="card-sub"><?php echo sec_e($report_range_label); ?></div>
            </div>
            <a class="mbtn primary" target="_blank"
               href="secretariat_reports.php?rfrom=<?php echo urlencode($rfrom); ?>&rto=<?php echo urlencode($rto); ?>">
                <span class="mi mi-print"></span> Print / PDF
            </a>
        </div>
        <form method="GET" class="sec-filters">
            <input type="hidden" name="tab" value="reports">
            <div class="rpt-field">
                <label>From</label>
                <input type="date" name="rfrom" value="<?php echo sec_e($rfrom); ?>">
            </div>
            <div class="rpt-field">
                <label>To</label>
                <input type="date" name="rto" value="<?php echo sec_e($rto); ?>">
            </div>
            <button type="submit" class="mbtn"><span class="mi mi-search"></span> Apply</button>
        </form>
    </div>

    <div class="sec-stats">
        <div class="sec-stat">
            <div class="sec-stat-icon"><span class="mi mi-how_to_reg"></span></div>
            <div><b><?php echo $rep_total; ?></b><span>Total visitors</span></div>
        </div>
        <div class="sec-stat">
            <div class="sec-stat-icon"><span class="mi mi-logout"></span></div>
            <div><b><?php echo $rep_out; ?></b><span>Checked out</span></div>
        </div>
        <div class="sec-stat">
            <div class="sec-stat-icon"><span class="mi mi-groups"></span></div>
            <div><b><?php echo $rep_in; ?></b><span>In premises</span></div>
        </div>
        <div class="sec-stat">
            <div class="sec-stat-icon"><span class="mi mi-event"></span></div>
            <div><b><?php echo $rep_meetings; ?></b><span>Meetings</span></div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Daily breakdown</h3>
        </div>
        <div class="table-container">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Day</th>
                        <th>Visitors</th>
                        <th style="width:30%;">Trend</th>
                        <th>Checked out</th>
                        <th>Meetings</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($report_days as $day): ?>
                    <tr>
                        <td><?php echo sec_e(date('d M Y', strtotime($day['date']))); ?></td>
                        <td><?php echo sec_e(date('D', strtotime($day['date']))); ?></td>
                        <td><strong><?php echo (int)$day['visitors']; ?></strong></td>
                        <td>
                            <div class="rpt-bar">
                                <span style="width:<?php echo $max_day > 0 ? round(($day['visitors'] / $max_day) * 100) : 0; ?>%;"></span>
                            </div>
                        </td>
                        <td><?php echo (int)$day['out']; ?></td>
                        <td><?php echo (int)$day['meetings']; ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="sec-cols">
        <div class="card">
            <div class="card-header"><h3 class="card-title">Top hosts</h3></div>
            <div class="modal-body" style="padding:8px 14px;">
                <?php if (empty($top_hosts)): ?>
                <div class="sec-empty">No visitor data in this period.</div>
                <?php else: ?>
                <?php foreach ($top_hosts as $h): ?>
                <div class="rpt-list">
                    <span class="rpt-name"><?php echo sec_e($h['label']); ?></span>
                    <span class="rpt-count"><?php echo (int)$h['c']; ?> visit<?php echo (int)$h['c'] === 1 ? '' : 's'; ?></span>
                </div>
                <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h3 class="card-title">Top departments</h3></div>
            <div class="modal-body" style="padding:8px 14px;">
                <?php if (empty($top_depts)): ?>
                <div class="sec-empty">No visitor data in this period.</div>
                <?php else: ?>
                <?php foreach ($top_depts as $d): ?>
                <div class="rpt-list">
                    <span class="rpt-name"><?php echo sec_e($d['label']); ?></span>
                    <span class="rpt-count"><?php echo (int)$d['c']; ?> visit<?php echo (int)$d['c'] === 1 ? '' : 's'; ?></span>
                </div>
                <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- ============================ MODALS ============================ -->
<?php if ($can_visitors): ?>
<div id="visitorModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title">Record Visitor</h3>
            <button type="button" class="close-btn" onclick="closeModal('visitorModal')"><span class="mi mi-close"></span></button>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="save_visitor">
            <div class="modal-body">
                <div class="form-row">
                    <div class="form-group">
                        <label>Full name *</label>
                        <input type="text" name="full_name" required maxlength="160" placeholder="e.g. Jane Wanjiku">
                    </div>
                    <div class="form-group">
                        <label>Phone</label>
                        <input type="text" name="phone" maxlength="40" placeholder="07xx xxx xxx">
                    </div>
                </div>
                <div class="form-row three">
                    <div class="form-group">
                        <label>ID / Pass no.</label>
                        <input type="text" name="id_number" maxlength="60">
                    </div>
                    <div class="form-group">
                        <label>Organization</label>
                        <input type="text" name="organization" maxlength="160" placeholder="Company / school">
                    </div>
                    <div class="form-group">
                        <label>Badge no.</label>
                        <input type="text" name="badge_no" maxlength="40" placeholder="e.g. V-014">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Person to see</label>
                        <input type="text" name="person_to_visit" maxlength="160" placeholder="Who is he/she visiting?">
                    </div>
                    <div class="form-group">
                        <label>Department</label>
                        <select name="department">
                            <option value="">Select department</option>
                            <?php foreach ($departments as $dept): ?>
                            <option value="<?php echo sec_e($dept); ?>"><?php echo sec_e($dept); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Purpose of visit</label>
                        <input type="text" name="purpose" maxlength="200" placeholder="e.g. Fee payment enquiry">
                    </div>
                    <div class="form-group">
                        <label>Date</label>
                        <input type="date" name="visit_date" value="<?php echo sec_e(date('Y-m-d')); ?>">
                    </div>
                </div>
                <div class="form-group">
                    <label>Notes</label>
                    <textarea name="notes" placeholder="Any extra details"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="mbtn ghost" onclick="closeModal('visitorModal')">Cancel</button>
                <button type="submit" class="mbtn primary">Save Visitor</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php if ($can_meetings): ?>
<div id="meetingModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title" id="meetingModalTitle">Schedule Meeting</h3>
            <button type="button" class="close-btn" onclick="closeModal('meetingModal')"><span class="mi mi-close"></span></button>
        </div>
        <form method="POST" id="meetingForm">
            <input type="hidden" name="action" value="save_meeting">
            <input type="hidden" name="meeting_id" id="meetingId" value="">
            <div class="modal-body">
                <div class="form-group">
                    <label>Title *</label>
                    <input type="text" name="title" id="meetingTitle" required maxlength="200" placeholder="e.g. Staff briefing">
                </div>
                <div class="form-row three">
                    <div class="form-group">
                        <label>Date</label>
                        <input type="date" name="meeting_date" id="meetingDate" value="<?php echo sec_e(date('Y-m-d')); ?>">
                    </div>
                    <div class="form-group">
                        <label>Start time</label>
                        <input type="time" name="start_time" id="meetingStart">
                    </div>
                    <div class="form-group">
                        <label>End time</label>
                        <input type="time" name="end_time" id="meetingEnd">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Venue</label>
                        <input type="text" name="venue" id="meetingVenue" maxlength="160" placeholder="e.g. Boardroom">
                    </div>
                    <div class="form-group">
                        <label>Organizer</label>
                        <input type="text" name="organizer" id="meetingOrganizer" maxlength="160" placeholder="Who called the meeting?">
                    </div>
                </div>
                <div class="form-group">
                    <label>Attendees</label>
                    <input type="text" name="attendees" id="meetingAttendees" placeholder="e.g. All HODs, Bursar">
                </div>
                <div class="form-group">
                    <label>Agenda</label>
                    <textarea name="agenda" id="meetingAgenda" placeholder="Items to discuss"></textarea>
                </div>
                <div class="form-group">
                    <label>Status</label>
                    <select name="status" id="meetingStatus">
                        <?php foreach ($meeting_statuses as $sk => $slabel): ?>
                        <option value="<?php echo sec_e($sk); ?>"><?php echo sec_e($slabel); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="mbtn ghost" onclick="closeModal('meetingModal')">Cancel</button>
                <button type="submit" class="mbtn primary">Save Meeting</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<div id="deleteModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title" id="deleteTitle">Delete</h3>
            <button type="button" class="close-btn" onclick="closeModal('deleteModal')"><span class="mi mi-close"></span></button>
        </div>
        <form method="POST" id="deleteForm">
            <input type="hidden" name="action" id="deleteAction" value="">
            <input type="hidden" name="id" id="deleteId" value="">
            <div class="modal-body">
                <p id="deleteText"></p>
            </div>
            <div class="modal-footer">
                <button type="button" class="mbtn ghost" onclick="closeModal('deleteModal')">Cancel</button>
                <button type="submit" class="mbtn primary">Delete</button>
            </div>
        </form>
    </div>
</div>

<!-- generic action form (checkout / complete / cancel / reopen) -->
<form method="POST" id="actionForm" style="display:none;">
    <input type="hidden" name="action" id="actionName" value="">
    <input type="hidden" name="id" id="actionId" value="">
</form>

<script>
function secTab(name, btn) {
    document.querySelectorAll('.sec-panel').forEach(function (el) { el.classList.remove('active'); });
    document.querySelectorAll('.sec-tab').forEach(function (el) { el.classList.remove('active'); });
    var panel = document.getElementById(name + '-panel');
    if (panel) panel.classList.add('active');
    if (btn) btn.classList.add('active');
    history.replaceState(null, '', '?tab=' + name);
}

function openModal(id) { document.getElementById(id).classList.add('show'); }
function closeModal(id) { document.getElementById(id).classList.remove('show'); }

function submitAction(name, id) {
    document.getElementById('actionName').value = name;
    document.getElementById('actionId').value = id;
    document.getElementById('actionForm').submit();
}

function confirmDelete(action, id, btn, kind) {
    var name = btn ? btn.getAttribute('data-name') : 'this record';
    document.getElementById('deleteTitle').textContent = kind === 'meeting' ? 'Delete Meeting' : 'Delete Visitor';
    document.getElementById('deleteAction').value = action;
    document.getElementById('deleteId').value = id;
    document.getElementById('deleteText').textContent = 'Delete the ' + (kind === 'meeting' ? 'meeting' : 'visitor record') + ' "' + name + '"? This cannot be undone.';
    openModal('deleteModal');
}

<?php if ($can_visitors): ?>
function openVisitorModal() {
    var form = document.querySelector('#visitorModal form');
    if (form) form.reset();
    var d = document.querySelector('#visitorModal input[name="visit_date"]');
    if (d) d.value = '<?php echo sec_e(date('Y-m-d')); ?>';
    openModal('visitorModal');
}
<?php endif; ?>

<?php if ($can_meetings): ?>
function openMeetingModal() {
    var form = document.getElementById('meetingForm');
    form.reset();
    document.getElementById('meetingModalTitle').textContent = 'Schedule Meeting';
    document.getElementById('meetingId').value = '';
    document.getElementById('meetingDate').value = '<?php echo sec_e(date('Y-m-d')); ?>';
    document.getElementById('meetingStatus').value = 'scheduled';
    openModal('meetingModal');
}

function editMeeting(m) {
    document.getElementById('meetingModalTitle').textContent = 'Edit Meeting';
    document.getElementById('meetingId').value = m.id;
    document.getElementById('meetingTitle').value = m.title || '';
    document.getElementById('meetingDate').value = m.meeting_date || '';
    document.getElementById('meetingStart').value = m.start_time ? m.start_time.substring(0, 5) : '';
    document.getElementById('meetingEnd').value = m.end_time ? m.end_time.substring(0, 5) : '';
    document.getElementById('meetingVenue').value = m.venue || '';
    document.getElementById('meetingOrganizer').value = m.organizer || '';
    document.getElementById('meetingAttendees').value = m.attendees || '';
    document.getElementById('meetingAgenda').value = m.agenda || '';
    document.getElementById('meetingStatus').value = m.status || 'scheduled';
    openModal('meetingModal');
}
<?php endif; ?>

document.addEventListener('click', function (event) {
    if (event.target.classList && event.target.classList.contains('modal')) {
        event.target.classList.remove('show');
    }
});
</script>

<?php include 'includes/footer.php'; ?>
