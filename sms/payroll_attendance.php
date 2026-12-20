<?php
/**
 * Payroll — Attendance & Leave: Attendance (Module 4)
 *
 * Record daily attendance, working hours, lateness, absences and overtime.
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

$message = '';
$message_type = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        switch ($action) {
            case 'save_attendance':
                $staff_id = (int)($_POST['staff_id'] ?? 0);
                $date     = ($_POST['work_date'] ?? '') ?: date('Y-m-d');
                $status   = trim(strip_tags((string)($_POST['status'] ?? 'present')));
                $hours    = max(0, (float)($_POST['hours_worked'] ?? 0));
                $ot       = max(0, (float)($_POST['overtime_hours'] ?? 0));
                $remarks  = trim(strip_tags((string)($_POST['remarks'] ?? '')));
                if ($staff_id <= 0) { throw new Exception('Select an employee.'); }

                $exists = $db->prepare("SELECT id FROM payroll_attendance WHERE staff_id = ? AND work_date = ?");
                $exists->execute([$staff_id, $date]);
                $rowId = $exists->fetchColumn();
                if ($rowId) {
                    $db->prepare("UPDATE payroll_attendance SET status=?, hours_worked=?, overtime_hours=?, remarks=? WHERE id=?")
                       ->execute([$status, $hours, $ot, $remarks, $rowId]);
                } else {
                    $db->prepare("INSERT INTO payroll_attendance (staff_id, work_date, status, hours_worked, overtime_hours, remarks) VALUES (?,?,?,?,?,?)")
                       ->execute([$staff_id, $date, $status, $hours, $ot, $remarks]);
                }
                $_SESSION['payroll_flash'] = 'Attendance saved.';
                header('Location: payroll_attendance?period=' . urlencode(substr($date, 0, 7))); exit;

            case 'delete_attendance':
                $id = (int)($_POST['id'] ?? 0);
                $db->prepare("DELETE FROM payroll_attendance WHERE id = ?")->execute([$id]);
                $_SESSION['payroll_flash'] = 'Attendance record deleted.';
                header('Location: payroll_attendance?period=' . urlencode((string)($_POST['period'] ?? date('Y-m')))); exit;
        }
    } catch (Throwable $e) {
        $message = $e->getMessage();
        $message_type = 'error';
    }
}

[$message, $message_type] = payroll_pull_flash($message, $message_type);

/* ------------------------------------------------------------------ data */
$period = (string)($_GET['period'] ?? date('Y-m'));
if (!preg_match('/^\d{4}-\d{2}$/', $period)) { $period = date('Y-m'); }
[$start, $end] = payroll_month_bounds($period);
$filter_staff = (int)($_GET['staff'] ?? 0);

$employees = payroll_employee_list($db);

$where = "WHERE a.work_date BETWEEN ? AND ?";
$params = [$start, $end];
if ($filter_staff > 0) { $where .= " AND a.staff_id = ?"; $params[] = $filter_staff; }

$records = [];
try {
    $stmt = $db->prepare("
        SELECT a.*, s.staff_id AS code, u.full_name
        FROM payroll_attendance a
        JOIN staff s ON s.id = a.staff_id
        JOIN users u ON u.id = s.user_id
        $where
        ORDER BY a.work_date DESC, u.full_name
    ");
    $stmt->execute($params);
    $records = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) { $records = []; }

$summary = ['present' => 0, 'absent' => 0, 'late' => 0, 'leave' => 0, 'half_day' => 0, 'hours' => 0.0, 'overtime' => 0.0];
foreach ($records as $r) {
    if (isset($summary[$r['status']])) { $summary[$r['status']]++; }
    $summary['hours'] += (float)$r['hours_worked'];
    $summary['overtime'] += (float)$r['overtime_hours'];
}

$page_title = 'Payroll — Attendance';
include 'includes/header.php';
require_once 'includes/payroll_nav.php';
payroll_admin_css();
payroll_alert($message, $message_type);
payroll_render_nav('payroll_attendance');
?>
<div class="page-head">
    <h2>Attendance &amp; Working Hours</h2>
    <p>Daily attendance, lateness, absence and overtime for <?php echo htmlspecialchars(date('F Y', strtotime($start))); ?></p>
</div>

<div class="kpis">
    <div class="kpi"><b><?php echo $summary['present']; ?></b><span>Present</span></div>
    <div class="kpi"><b><?php echo $summary['absent']; ?></b><span>Absent</span></div>
    <div class="kpi"><b><?php echo $summary['late']; ?></b><span>Late</span></div>
    <div class="kpi"><b><?php echo payroll_fmt($summary['hours']); ?></b><span>Hours worked</span></div>
    <div class="kpi"><b><?php echo payroll_fmt($summary['overtime']); ?></b><span>Overtime hours</span></div>
</div>

<div class="card">
    <div class="card-header">
        <div><h3 class="card-title">Attendance records</h3><p class="card-sub">One row per employee per day</p></div>
        <form method="GET" class="pay-toolbar">
            <input type="month" name="period" value="<?php echo htmlspecialchars($period); ?>" onchange="this.form.submit()">
            <select name="staff" onchange="this.form.submit()">
                <option value="">All employees</option>
                <?php foreach ($employees as $e): ?>
                <option value="<?php echo (int)$e['staff_id']; ?>" <?php echo $filter_staff === (int)$e['staff_id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars((string)$e['full_name']); ?></option>
                <?php endforeach; ?>
            </select>
        </form>
        <button type="button" class="mbtn primary" onclick="newAttendance()"><span class="mi mi-add"></span> Record</button>
    </div>
    <div class="table-container">
        <table class="data-table">
            <thead><tr><th>Date</th><th>Staff ID</th><th>Employee</th><th>Status</th><th class="num">Hours</th><th class="num">Overtime</th><th>Remarks</th><th></th></tr></thead>
            <tbody>
                <?php if (empty($records)): ?>
                <tr><td colspan="8">No attendance recorded for this month.</td></tr>
                <?php endif; ?>
                <?php foreach ($records as $r): ?>
                <tr>
                    <td><?php echo htmlspecialchars((string)$r['work_date']); ?></td>
                    <td><?php echo htmlspecialchars((string)$r['code']); ?></td>
                    <td><?php echo htmlspecialchars((string)$r['full_name']); ?></td>
                    <td><span class="badge <?php echo in_array($r['status'], ['present'], true) ? 'is-active' : 'is-pending'; ?>"><?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', (string)$r['status']))); ?></span></td>
                    <td class="num"><?php echo payroll_fmt($r['hours_worked']); ?></td>
                    <td class="num"><?php echo payroll_fmt($r['overtime_hours']); ?></td>
                    <td><?php echo htmlspecialchars((string)($r['remarks'] ?: '-')); ?></td>
                    <td>
                        <button type="button" class="action-btn" title="Edit"
                            data-row='<?php echo htmlspecialchars(json_encode($r), ENT_QUOTES); ?>' onclick="editAttendance(this)"><span class="mi mi-edit"></span></button>
                        <form method="POST" style="display:inline" onsubmit="return confirm('Delete this record?');">
                            <input type="hidden" name="action" value="delete_attendance">
                            <input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>">
                            <input type="hidden" name="period" value="<?php echo htmlspecialchars($period); ?>">
                            <button type="submit" class="action-btn" title="Delete"><span class="mi mi-delete"></span></button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div id="attendanceModal" class="modal">
    <div class="modal-content">
        <div class="modal-header"><h3 class="modal-title">Attendance record</h3>
            <button type="button" class="close-btn" onclick="closeModal('attendanceModal')"><span class="mi mi-close"></span></button></div>
        <form method="POST">
            <input type="hidden" name="action" value="save_attendance">
            <div class="modal-body">
                <div class="form-group"><label>Employee</label>
                    <select name="staff_id" id="atStaff" required>
                        <option value="">Select employee</option>
                        <?php foreach ($employees as $e): ?>
                        <option value="<?php echo (int)$e['staff_id']; ?>"><?php echo htmlspecialchars((string)$e['full_name'] . ' (' . $e['code'] . ')'); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-row">
                    <div class="form-group"><label>Date</label><input type="date" name="work_date" id="atDate" value="<?php echo date('Y-m-d'); ?>" required></div>
                    <div class="form-group"><label>Status</label>
                        <select name="status" id="atStatus">
                            <option value="present">Present</option>
                            <option value="late">Late</option>
                            <option value="absent">Absent</option>
                            <option value="half_day">Half day</option>
                            <option value="leave">On leave</option>
                        </select>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group"><label>Hours worked</label><input type="number" step="0.5" min="0" name="hours_worked" id="atHours" value="8"></div>
                    <div class="form-group"><label>Overtime hours</label><input type="number" step="0.5" min="0" name="overtime_hours" id="atOt" value="0"></div>
                </div>
                <div class="form-group"><label>Remarks</label><input type="text" name="remarks" id="atRemarks"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="mbtn ghost" onclick="closeModal('attendanceModal')">Cancel</button>
                <button type="submit" class="mbtn primary">Save</button>
            </div>
        </form>
    </div>
</div>

<script>
function openModal(id){ document.getElementById(id).classList.add('show'); }
function closeModal(id){ document.getElementById(id).classList.remove('show'); }
function newAttendance(){
    document.getElementById('atStaff').value = '';
    document.getElementById('atDate').value = '<?php echo date('Y-m-d'); ?>';
    document.getElementById('atStatus').value = 'present';
    document.getElementById('atHours').value = '8';
    document.getElementById('atOt').value = '0';
    document.getElementById('atRemarks').value = '';
    openModal('attendanceModal');
}
function editAttendance(btn){
    var d = JSON.parse(btn.getAttribute('data-row'));
    document.getElementById('atStaff').value = d.staff_id;
    document.getElementById('atDate').value = d.work_date;
    document.getElementById('atStatus').value = d.status;
    document.getElementById('atHours').value = Number(d.hours_worked).toFixed(1);
    document.getElementById('atOt').value = Number(d.overtime_hours).toFixed(1);
    document.getElementById('atRemarks').value = d.remarks || '';
    openModal('attendanceModal');
}
document.addEventListener('click', function(e){ if (e.target.classList.contains('modal')) { e.target.classList.remove('show'); } });
</script>

<?php include 'includes/footer.php'; ?>
