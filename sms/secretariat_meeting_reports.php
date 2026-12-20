<?php
/**
 * Secretariat — meeting reports.
 *
 * An overview of meetings over a period plus a place to generate / print an
 * attendance register (blank lines for names and signatures) for any meeting.
 *
 * Access: secretariat.view (super admin always allowed).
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

function mr_e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/** Count comma / newline separated attendees. */
function mr_attendee_count(?string $attendees): int
{
    $attendees = trim((string)$attendees);
    if ($attendees === '') {
        return 0;
    }
    $parts = preg_split('/[\r\n,;]+/', $attendees);
    return count(array_filter(array_map('trim', $parts), static fn($p) => $p !== ''));
}

$statuses = secretariat_meeting_statuses();

// Date range — defaults to the current month.
$rfrom = trim($_GET['rfrom'] ?? '');
$rto   = trim($_GET['rto'] ?? '');
$date_ok = static function (string $d): bool {
    return (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $d);
};
if (!$date_ok($rfrom) || !$date_ok($rto)) {
    $rfrom = date('Y-m-01');
    $rto   = date('Y-m-t');
}
if ($rfrom > $rto) {
    [$rfrom, $rto] = [$rto, $rfrom];
}

$s = $db->prepare("SELECT * FROM secretariat_meetings WHERE meeting_date BETWEEN ? AND ?
    ORDER BY meeting_date DESC, start_time ASC");
$s->execute([$rfrom, $rto]);
$meetings = $s->fetchAll(PDO::FETCH_ASSOC);

$counts = ['scheduled' => 0, 'completed' => 0, 'cancelled' => 0];
$total_attendance = 0;
foreach ($meetings as $m) {
    $st = (string)($m['status'] ?? 'scheduled');
    if (isset($counts[$st])) {
        $counts[$st]++;
    }
    $total_attendance += mr_attendee_count($m['attendees'] ?? '');
}
$range_label = date('d M Y', strtotime($rfrom)) . ' – ' . date('d M Y', strtotime($rto));

$page_title = 'Meeting Reports';
include 'includes/header.php';
?>
<style>
.mr-head { display: flex; justify-content: space-between; align-items: flex-end; gap: 16px; flex-wrap: wrap; margin-bottom: 12px; }
.mr-head h2 { margin: 0 0 3px; font-size: 20px; font-weight: 600; color: var(--mono-text); }
.mr-head p { margin: 0; font-size: 12.5px; color: var(--mono-muted); }

body .card { background: var(--mono-surface) !important; border: 1px solid var(--mono-border) !important; border-radius: 10px !important; box-shadow: none !important; margin-bottom: 12px !important; }
.card-header { padding: 12px 14px; border-bottom: 1px solid var(--mono-border); display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; }
.card-title { font-size: 14px; font-weight: 600; color: var(--mono-text); margin: 0; }
.card-sub { font-size: 11.5px; color: var(--mono-muted); }
.table-container { overflow-x: auto; }

.mr-stats { display: grid; grid-template-columns: repeat(4, 1fr); gap: 12px; margin-bottom: 12px; }
.mr-stat { padding: 14px; border: 1px solid var(--mono-border); border-radius: 10px; background: var(--mono-surface); }
.mr-stat b { display: block; font-size: 22px; font-weight: 600; color: var(--mono-text); line-height: 1.15; }
.mr-stat span { font-size: 10px; font-weight: 600; letter-spacing: .5px; text-transform: uppercase; color: var(--mono-muted); }

body .data-table { width: 100%; border-collapse: collapse; }
body .data-table th { background: var(--mono-surface-2) !important; padding: 9px 12px; text-align: left; font-weight: 600; font-size: 10.5px; letter-spacing: .4px; text-transform: uppercase; color: var(--mono-muted) !important; border-bottom: 1px solid var(--mono-border) !important; white-space: nowrap; }
body .data-table td { padding: 10px 12px; border-bottom: 1px solid var(--mono-border) !important; font-size: 12.5px; color: var(--mono-text); vertical-align: middle; }
body .data-table tbody tr:hover { background: var(--mono-hover) !important; }
body .data-table td[colspan] { text-align: center; color: var(--mono-muted) !important; padding: 24px 12px; }

body .badge { display: inline-block; padding: 1px 8px; border-radius: 999px; font-size: 10px; font-weight: 600; letter-spacing: .4px; text-transform: uppercase; background: transparent !important; border: 1px solid var(--mono-border) !important; color: var(--mono-text-2) !important; }
.sec-badge-ok { border-color: var(--mono-border-strong) !important; color: var(--mono-text) !important; }
.sec-badge-no { border-style: dashed !important; }
.sec-badge-wait { border-style: dashed !important; }

body .material-btn, body .mbtn { height: 32px; padding: 0 13px; display: inline-flex; align-items: center; justify-content: center; gap: 6px; font-family: inherit; font-size: 12.5px; font-weight: 500; border-radius: 6px; background: transparent; color: var(--mono-text); border: 1px solid var(--mono-border-strong); cursor: pointer; text-decoration: none; white-space: nowrap; }
body .material-btn:hover, body .mbtn:hover { background: var(--mono-hover); }
body .material-btn .mi, body .mbtn .mi { font-size: 16px; }
body .material-btn.primary, body .mbtn.primary { background: var(--mono-solid) !important; color: var(--mono-on-solid) !important; border-color: var(--mono-solid) !important; }

.mr-filters { padding: 12px 14px; display: flex; gap: 10px; flex-wrap: wrap; align-items: flex-end; }
.mr-field { display: flex; flex-direction: column; gap: 4px; }
.mr-field label { font-size: 10.5px; font-weight: 600; letter-spacing: .4px; text-transform: uppercase; color: var(--mono-muted); }
.mr-field input, .mr-field select { height: 32px; padding: 0 10px; border: 1px solid var(--mono-border); border-radius: 6px; background: var(--mono-surface); color: var(--mono-text); font-family: inherit; font-size: 12px; }
.mr-field input:focus, .mr-field select:focus { outline: none; border-color: var(--mono-border-strong); box-shadow: 0 0 0 2px var(--mono-ring); }
.mr-check { display: flex; align-items: center; gap: 7px; height: 32px; padding: 0 10px; border: 1px solid var(--mono-border); border-radius: 6px; background: var(--mono-surface); font-family: inherit; font-size: 12px; color: var(--mono-text); cursor: pointer; white-space: nowrap; }
.mr-check input { width: auto; height: auto; margin: 0; }

@media (max-width: 860px) {
    .mr-stats { grid-template-columns: 1fr 1fr; }
}

.mr-modal { display: none; position: fixed; inset: 0; background: rgba(0,0,0,.45); z-index: 1000; align-items: center; justify-content: center; padding: 16px; }
.mr-modal.show { display: flex; }
.mr-modal-content { background: var(--mono-surface); border: 1px solid var(--mono-border); border-radius: 10px; box-shadow: var(--mono-shadow); width: 92%; max-width: 420px; }
.mr-modal-header { padding: 12px 14px; border-bottom: 1px solid var(--mono-border); display: flex; justify-content: space-between; align-items: center; }
.mr-modal-body { padding: 14px; }
.mr-modal-footer { padding: 10px 14px; border-top: 1px solid var(--mono-border); display: flex; justify-content: flex-end; gap: 8px; }
.mr-modal .close-btn { display: flex; align-items: center; justify-content: center; width: 26px; height: 26px; padding: 0; background: none; border: none; border-radius: 6px; color: var(--mono-text-2); cursor: pointer; }
.mr-modal .close-btn:hover { background: var(--mono-hover); }
.mr-modal .close-btn .mi { font-size: 17px; }
.mr-modal .mr-field input { width: 100%; box-sizing: border-box; }
</style>

<div class="mr-head">
    <div>
        <h2>Meeting Reports</h2>
        <p>Meetings held and a printable attendance register</p>
    </div>
</div>

<div class="card">
    <form method="GET" class="mr-filters">
        <div class="mr-field">
            <label>From</label>
            <input type="date" name="rfrom" value="<?php echo mr_e($rfrom); ?>">
        </div>
        <div class="mr-field">
            <label>To</label>
            <input type="date" name="rto" value="<?php echo mr_e($rto); ?>">
        </div>
        <button type="submit" class="mbtn"><span class="mi mi-search"></span> Apply</button>
        <span class="card-sub"><?php echo mr_e($range_label); ?></span>
    </form>
</div>

<div class="mr-stats">
    <div class="mr-stat"><b><?php echo count($meetings); ?></b><span>Meetings</span></div>
    <div class="mr-stat"><b><?php echo $counts['scheduled']; ?></b><span>Scheduled</span></div>
    <div class="mr-stat"><b><?php echo $counts['completed']; ?></b><span>Completed</span></div>
    <div class="mr-stat"><b><?php echo $counts['cancelled']; ?></b><span>Cancelled</span></div>
</div>

<div class="card">
    <div class="card-header">
        <h3 class="card-title">Meetings in period <span class="card-sub">(<?php echo count($meetings); ?>)</span></h3>
    </div>
    <div class="table-container">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Meeting</th>
                    <th>Venue</th>
                    <th>Organizer</th>
                    <th>Attendees</th>
                    <th>Status</th>
                    <th>Register</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($meetings)): ?>
                <tr><td colspan="7">No meetings in this period.</td></tr>
                <?php endif; ?>
                <?php foreach ($meetings as $m): ?>
                <tr>
                    <td><?php echo mr_e(date('d M Y', strtotime($m['meeting_date']))); ?><?php echo $m['start_time'] ? '<br><span class="card-sub">' . mr_e(date('g:i A', strtotime($m['start_time']))) . '</span>' : ''; ?></td>
                    <td><strong><?php echo mr_e($m['title']); ?></strong></td>
                    <td><?php echo mr_e($m['venue'] ?: '-'); ?></td>
                    <td><?php echo mr_e($m['organizer'] ?: '-'); ?></td>
                    <td><?php echo mr_attendee_count($m['attendees'] ?? ''); ?></td>
                    <td><span class="badge <?php echo secretariat_meeting_status_class((string)$m['status']); ?>"><?php echo mr_e($statuses[$m['status']] ?? ucfirst((string)$m['status'])); ?></span></td>
                    <td>
                        <button type="button" class="mbtn" onclick="openRegisterModal(<?php echo (int)$m['id']; ?>, <?php echo htmlspecialchars(json_encode((string)$m['title']), ENT_QUOTES); ?>)">
                            <span class="mi mi-print"></span> Print Register
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <div>
            <h3 class="card-title">Generate a blank register</h3>
            <div class="card-sub">For a meeting not in the list, or a one-off register to fill in by hand.</div>
        </div>
    </div>
    <form method="GET" action="secretariat_attendance_register.php" target="_blank" class="mr-filters">
        <div class="mr-field" style="flex:1; min-width:200px;">
            <label>Meeting title</label>
            <input type="text" name="title" placeholder="e.g. Staff briefing" value="Meeting Attendance Register">
        </div>
        <div class="mr-field">
            <label>Date</label>
            <input type="date" name="date" value="<?php echo mr_e(date('Y-m-d')); ?>">
        </div>
        <div class="mr-field">
            <label>Venue</label>
            <input type="text" name="venue" placeholder="e.g. Boardroom">
        </div>
        <div class="mr-field">
            <label>Chairperson</label>
            <input type="text" name="organizer" placeholder="Who chairs?">
        </div>
        <div class="mr-field">
            <label>Rows</label>
            <input type="number" name="rows" min="5" max="80" value="25" style="width:90px;">
        </div>
        <label class="mr-check" title="Include the Phone No. column on the printout">
            <input type="checkbox" name="phone" value="1">
            <span>Phone No.</span>
        </label>
        <button type="submit" class="mbtn primary"><span class="mi mi-print"></span> Generate / Print</button>
    </form>
</div>

<!-- Print register settings modal -->
<div id="registerModal" class="mr-modal">
    <div class="mr-modal-content">
        <div class="mr-modal-header">
            <h3 class="card-title">Attendance register</h3>
            <button type="button" class="close-btn" onclick="closeRegisterModal()"><span class="mi mi-close"></span></button>
        </div>
        <form method="GET" action="secretariat_attendance_register.php" target="_blank">
            <input type="hidden" name="meeting_id" id="regMeetingId" value="">
            <div class="mr-modal-body">
                <p class="card-sub" id="regMeetingTitle" style="margin: 0 0 12px;"></p>
                <div class="mr-field">
                    <label>Number of rows</label>
                    <input type="number" name="rows" id="regRows" min="5" max="80" value="25">
                </div>
                <label style="display: flex; align-items: center; gap: 8px; margin-top: 12px; font-size: 12.5px; color: var(--mono-text); cursor: pointer;">
                    <input type="checkbox" name="phone" value="1" style="width: auto; height: auto;">
                    <span>Include <strong>Phone No.</strong> column on the printout</span>
                </label>
                <p class="card-sub" style="margin: 10px 0 0;">Blank lines for names and signatures. Phone column is optional.</p>
            </div>
            <div class="mr-modal-footer">
                <button type="button" class="mbtn" onclick="closeRegisterModal()">Cancel</button>
                <button type="submit" class="mbtn primary"><span class="mi mi-print"></span> Generate / Print</button>
            </div>
        </form>
    </div>
</div>

<script>
function openRegisterModal(id, title) {
    document.getElementById('regMeetingId').value = id;
    document.getElementById('regMeetingTitle').textContent = title;
    document.getElementById('regRows').value = 25;
    var phone = document.querySelector('#registerModal input[name="phone"]');
    if (phone) { phone.checked = false; }
    document.getElementById('registerModal').classList.add('show');
}
function closeRegisterModal() {
    document.getElementById('registerModal').classList.remove('show');
}
document.addEventListener('click', function (event) {
    if (event.target.classList && event.target.classList.contains('mr-modal')) {
        event.target.classList.remove('show');
    }
});
</script>

<?php include 'includes/footer.php'; ?>
