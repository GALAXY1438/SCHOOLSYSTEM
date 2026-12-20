<?php
/**
 * Payroll — Employee Management (Module 1)
 *
 * Register staff into payroll, maintain their employment / statutory / bank
 * details and manage their HR documents.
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

/* --------------------------------------------------------------- actions */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        switch ($action) {
            case 'save_profile':
                $staff_id = (int)($_POST['staff_id'] ?? 0);
                if ($staff_id <= 0) { throw new Exception('Select an employee.'); }

                $fields = [
                    'employment_type'   => trim(strip_tags((string)($_POST['employment_type'] ?? 'permanent'))),
                    'employment_status' => trim(strip_tags((string)($_POST['employment_status'] ?? 'active'))),
                    'employment_date'   => ($_POST['employment_date'] ?? '') ?: null,
                    'kra_pin'           => trim(strip_tags((string)($_POST['kra_pin'] ?? ''))),
                    'nssf_no'           => trim(strip_tags((string)($_POST['nssf_no'] ?? ''))),
                    'shif_no'           => trim(strip_tags((string)($_POST['shif_no'] ?? ''))),
                    'bank_name'         => trim(strip_tags((string)($_POST['bank_name'] ?? ''))),
                    'bank_branch'       => trim(strip_tags((string)($_POST['bank_branch'] ?? ''))),
                    'bank_account'      => trim(strip_tags((string)($_POST['bank_account'] ?? ''))),
                    'salary_scale'      => trim(strip_tags((string)($_POST['salary_scale'] ?? ''))),
                    'hourly_rate'       => (float)($_POST['hourly_rate'] ?? 0),
                    'payment_method'    => trim(strip_tags((string)($_POST['payment_method'] ?? 'bank'))),
                ];

                $exists = $db->prepare("SELECT id FROM payroll_employee WHERE staff_id = ?");
                $exists->execute([$staff_id]);

                if ($exists->fetchColumn()) {
                    $db->prepare("UPDATE payroll_employee SET employment_type=?, employment_status=?, employment_date=?,
                                  kra_pin=?, nssf_no=?, shif_no=?, bank_name=?, bank_branch=?, bank_account=?,
                                  salary_scale=?, hourly_rate=?, payment_method=?, updated_at=CURRENT_TIMESTAMP
                                  WHERE staff_id=?")
                       ->execute(array_merge(array_values($fields), [$staff_id]));
                } else {
                    $db->prepare("INSERT INTO payroll_employee
                                  (staff_id, employment_type, employment_status, employment_date, kra_pin, nssf_no,
                                   shif_no, bank_name, bank_branch, bank_account, salary_scale, hourly_rate, payment_method)
                                  VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)")
                       ->execute(array_merge([$staff_id], array_values($fields)));
                }
                $_SESSION['payroll_flash'] = 'Employee payroll profile saved.';
                header('Location: payroll_employees');
                exit;

            case 'upload_doc':
                $staff_id = (int)($_POST['staff_id'] ?? 0);
                $title    = trim(strip_tags((string)($_POST['title'] ?? 'Document')));
                $doc_type = trim(strip_tags((string)($_POST['doc_type'] ?? 'general')));
                if ($staff_id <= 0) { throw new Exception('Select an employee.'); }
                if (empty($_FILES['document']['name'])) { throw new Exception('Choose a file to upload.'); }

                $dir = __DIR__ . '/uploads/payroll';
                if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
                $safe = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($_FILES['document']['name']));
                $file = time() . '_' . $safe;
                if (!move_uploaded_file($_FILES['document']['tmp_name'], $dir . '/' . $file)) {
                    throw new Exception('Upload failed.');
                }
                $db->prepare("INSERT INTO payroll_documents (staff_id, title, doc_type, file_name) VALUES (?,?,?,?)")
                   ->execute([$staff_id, $title, $doc_type, $file]);
                $_SESSION['payroll_flash'] = 'Document uploaded.';
                header('Location: payroll_employees?staff=' . $staff_id);
                exit;

            case 'delete_doc':
                $id = (int)($_POST['doc_id'] ?? 0);
                $staff_id = (int)($_POST['staff_id'] ?? 0);
                $stmt = $db->prepare("SELECT file_name FROM payroll_documents WHERE id = ?");
                $stmt->execute([$id]);
                $fn = $stmt->fetchColumn();
                if ($fn) { @unlink(__DIR__ . '/uploads/payroll/' . basename((string)$fn)); }
                $db->prepare("DELETE FROM payroll_documents WHERE id = ?")->execute([$id]);
                $_SESSION['payroll_flash'] = 'Document removed.';
                header('Location: payroll_employees?staff=' . $staff_id);
                exit;
        }
    } catch (Throwable $e) {
        $message = $e->getMessage();
        $message_type = 'error';
    }
}

[$message, $message_type] = payroll_pull_flash($message, $message_type);

/* ------------------------------------------------------------------ data */
$search = trim((string)($_GET['q'] ?? ''));
$employees = payroll_employee_list($db);
if ($search !== '') {
    $employees = array_values(array_filter($employees, function ($e) use ($search) {
        $hay = strtolower(($e['full_name'] ?? '') . ' ' . ($e['code'] ?? '') . ' ' . ($e['department'] ?? '') . ' ' . ($e['position'] ?? ''));
        return strpos($hay, strtolower($search)) !== false;
    }));
}

$selected = null;
$documents = [];
$view_staff = (int)($_GET['staff'] ?? 0);
if ($view_staff > 0) {
    $selected = payroll_employee_get($db, $view_staff);
    if ($selected) {
        try {
            $stmt = $db->prepare("SELECT * FROM payroll_documents WHERE staff_id = ? ORDER BY id DESC");
            $stmt->execute([$view_staff]);
            $documents = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) { $documents = []; }
    }
}

$stats = [
    'total'    => count($employees),
    'active'   => count(array_filter($employees, fn($e) => ($e['employment_status'] ?? 'active') === 'active')),
    'permanent'=> count(array_filter($employees, fn($e) => ($e['employment_type'] ?? 'permanent') === 'permanent')),
    'contract' => count(array_filter($employees, fn($e) => ($e['employment_type'] ?? '') === 'contract')),
];

$page_title = 'Payroll — Employees';
include 'includes/header.php';
require_once 'includes/payroll_nav.php';
payroll_admin_css();
payroll_alert($message, $message_type);
payroll_render_nav('payroll_employees');
?>
<div class="page-head">
    <h2>Employee Management</h2>
    <p>Employment details, statutory numbers, bank accounts and HR documents</p>
</div>

<div class="kpis">
    <div class="kpi"><b><?php echo $stats['total']; ?></b><span>Employees on payroll</span></div>
    <div class="kpi"><b><?php echo $stats['active']; ?></b><span>Active</span></div>
    <div class="kpi"><b><?php echo $stats['permanent']; ?></b><span>Permanent</span></div>
    <div class="kpi"><b><?php echo $stats['contract']; ?></b><span>Contract</span></div>
</div>

<div class="card">
    <div class="card-header">
        <div><h3 class="card-title">Employees</h3><p class="card-sub">Staff records joined with their payroll profile</p></div>
        <form method="GET" class="pay-toolbar">
            <input type="text" name="q" value="<?php echo htmlspecialchars($search); ?>" placeholder="Search name, ID, department">
            <button type="submit" class="mbtn ghost"><span class="mi mi-people"></span> Search</button>
            <a href="staff" class="mbtn primary"><span class="mi mi-add"></span> Register staff</a>
        </form>
    </div>
    <div class="table-container">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Staff ID</th><th>Name</th><th>Department</th><th>Position</th>
                    <th>Type</th><th class="num">Basic salary</th><th>Status</th><th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($employees)): ?>
                <tr><td colspan="8">No staff found. Add staff first from the <a href="staff">Staff</a> page.</td></tr>
                <?php endif; ?>
                <?php foreach ($employees as $e): ?>
                <tr>
                    <td><strong><?php echo htmlspecialchars((string)$e['code']); ?></strong></td>
                    <td><?php echo htmlspecialchars((string)$e['full_name']); ?></td>
                    <td><?php echo htmlspecialchars((string)($e['department'] ?: '-')); ?></td>
                    <td><?php echo htmlspecialchars((string)($e['position'] ?: '-')); ?></td>
                    <td><?php echo htmlspecialchars(ucfirst((string)($e['employment_type'] ?: 'permanent'))); ?></td>
                    <td class="num"><?php echo payroll_fmt($e['salary']); ?></td>
                    <td><span class="badge <?php echo ($e['employment_status'] ?? 'active') === 'active' ? 'is-active' : 'is-pending'; ?>"><?php echo htmlspecialchars(ucfirst((string)($e['employment_status'] ?: 'active'))); ?></span></td>
                    <td>
                        <button type="button" class="action-btn" title="Edit payroll profile"
                            data-emp='<?php echo htmlspecialchars(json_encode([
                                'staff_id' => (int)$e['staff_id'],
                                'name' => $e['full_name'],
                                'employment_type' => $e['employment_type'] ?: 'permanent',
                                'employment_status' => $e['employment_status'] ?: 'active',
                                'employment_date' => $e['employment_date'],
                                'kra_pin' => $e['kra_pin'], 'nssf_no' => $e['nssf_no'], 'shif_no' => $e['shif_no'],
                                'bank_name' => $e['bank_name'], 'bank_branch' => $e['bank_branch'],
                                'bank_account' => $e['bank_account'], 'salary_scale' => $e['salary_scale'],
                                'hourly_rate' => (float)$e['hourly_rate'], 'payment_method' => $e['payment_method'] ?: 'bank',
                            ]), ENT_QUOTES); ?>'
                            onclick="editEmployee(this)"><span class="mi mi-edit"></span></button>
                        <a class="action-btn" title="Documents" href="payroll_employees?staff=<?php echo (int)$e['staff_id']; ?>"><span class="mi mi-description"></span></a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($selected): ?>
<div class="card">
    <div class="card-header">
        <div>
            <h3 class="card-title">Documents — <?php echo htmlspecialchars((string)$selected['full_name']); ?></h3>
            <p class="card-sub">Contracts, ID copies, certificates and other HR files</p>
        </div>
        <form method="POST" enctype="multipart/form-data" class="pay-toolbar">
            <input type="hidden" name="action" value="upload_doc">
            <input type="hidden" name="staff_id" value="<?php echo (int)$selected['staff_id']; ?>">
            <input type="text" name="title" placeholder="Title" required style="width:150px">
            <select name="doc_type">
                <option value="contract">Contract</option>
                <option value="id">ID / Passport</option>
                <option value="certificate">Certificate</option>
                <option value="kra">KRA</option>
                <option value="general">General</option>
            </select>
            <input type="file" name="document" required>
            <button type="submit" class="mbtn primary"><span class="mi mi-upload_file"></span> Upload</button>
        </form>
    </div>
    <div class="table-container">
        <table class="data-table">
            <thead><tr><th>Title</th><th>Type</th><th>File</th><th>Added</th><th>Actions</th></tr></thead>
            <tbody>
                <?php if (empty($documents)): ?>
                <tr><td colspan="5">No documents uploaded yet.</td></tr>
                <?php endif; ?>
                <?php foreach ($documents as $d): ?>
                <tr>
                    <td><?php echo htmlspecialchars((string)$d['title']); ?></td>
                    <td><?php echo htmlspecialchars(ucfirst((string)$d['doc_type'])); ?></td>
                    <td><a href="uploads/payroll/<?php echo rawurlencode((string)$d['file_name']); ?>" target="_blank"><?php echo htmlspecialchars((string)$d['file_name']); ?></a></td>
                    <td><?php echo htmlspecialchars((string)$d['created_at']); ?></td>
                    <td>
                        <form method="POST" style="display:inline" onsubmit="return confirm('Remove this document?');">
                            <input type="hidden" name="action" value="delete_doc">
                            <input type="hidden" name="doc_id" value="<?php echo (int)$d['id']; ?>">
                            <input type="hidden" name="staff_id" value="<?php echo (int)$selected['staff_id']; ?>">
                            <button type="submit" class="action-btn" title="Delete"><span class="mi mi-delete"></span></button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<div id="employeeModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title">Payroll profile — <span id="empName"></span></h3>
            <button type="button" class="close-btn" onclick="closeModal('employeeModal')"><span class="mi mi-close"></span></button>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="save_profile">
            <input type="hidden" name="staff_id" id="empStaffId">
            <div class="modal-body">
                <div class="form-row">
                    <div class="form-group">
                        <label>Employment type</label>
                        <select name="employment_type" id="empType">
                            <option value="permanent">Permanent</option>
                            <option value="contract">Contract</option>
                            <option value="casual">Casual</option>
                            <option value="intern">Intern</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Employment status</label>
                        <select name="employment_status" id="empStatus">
                            <option value="active">Active</option>
                            <option value="suspended">Suspended</option>
                            <option value="left">Left</option>
                        </select>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group"><label>Employment date</label><input type="date" name="employment_date" id="empDate"></div>
                    <div class="form-group"><label>Salary scale</label><input type="text" name="salary_scale" id="empScale" placeholder="e.g. Grade 5"></div>
                </div>
                <div class="form-row-3">
                    <div class="form-group"><label>KRA PIN</label><input type="text" name="kra_pin" id="empKra"></div>
                    <div class="form-group"><label>NSSF No</label><input type="text" name="nssf_no" id="empNssf"></div>
                    <div class="form-group"><label>SHIF No</label><input type="text" name="shif_no" id="empShif"></div>
                </div>
                <div class="form-row-3">
                    <div class="form-group"><label>Bank</label><input type="text" name="bank_name" id="empBank"></div>
                    <div class="form-group"><label>Branch</label><input type="text" name="bank_branch" id="empBranch"></div>
                    <div class="form-group"><label>Account no</label><input type="text" name="bank_account" id="empAccount"></div>
                </div>
                <div class="form-row">
                    <div class="form-group"><label>Hourly rate (if applicable)</label><input type="number" step="0.01" min="0" name="hourly_rate" id="empHourly" value="0"></div>
                    <div class="form-group">
                        <label>Payment method</label>
                        <select name="payment_method" id="empMethod">
                            <option value="bank">Bank transfer</option>
                            <option value="mpesa">M-Pesa</option>
                            <option value="cash">Cash</option>
                            <option value="cheque">Cheque</option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="mbtn ghost" onclick="closeModal('employeeModal')">Cancel</button>
                <button type="submit" class="mbtn primary">Save profile</button>
            </div>
        </form>
    </div>
</div>

<script>
function openModal(id){ document.getElementById(id).classList.add('show'); }
function closeModal(id){ document.getElementById(id).classList.remove('show'); }
function editEmployee(btn){
    var d = JSON.parse(btn.getAttribute('data-emp'));
    document.getElementById('empStaffId').value = d.staff_id;
    document.getElementById('empName').textContent = d.name || '';
    document.getElementById('empType').value = d.employment_type || 'permanent';
    document.getElementById('empStatus').value = d.employment_status || 'active';
    document.getElementById('empDate').value = d.employment_date || '';
    document.getElementById('empScale').value = d.salary_scale || '';
    document.getElementById('empKra').value = d.kra_pin || '';
    document.getElementById('empNssf').value = d.nssf_no || '';
    document.getElementById('empShif').value = d.shif_no || '';
    document.getElementById('empBank').value = d.bank_name || '';
    document.getElementById('empBranch').value = d.bank_branch || '';
    document.getElementById('empAccount').value = d.bank_account || '';
    document.getElementById('empHourly').value = Number(d.hourly_rate || 0).toFixed(2);
    document.getElementById('empMethod').value = d.payment_method || 'bank';
    openModal('employeeModal');
}
document.addEventListener('click', function(e){ if (e.target.classList.contains('modal')) { e.target.classList.remove('show'); } });
</script>

<?php include 'includes/footer.php'; ?>
