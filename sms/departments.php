<?php
/**
 * Departments — add, edit and remove the school's departments.
 *
 * Lives under HR. The list feeds the dropdown on the Secretariat desk and any
 * other module that needs a department picker.
 */
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';
require_once 'includes/departments_core.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();
departments_ensure($db);

function dept_e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function dept_redirect(string $msg = '', string $type = 'success'): void
{
    if ($msg !== '') {
        $_SESSION['dept_flash'] = ['msg' => $msg, 'type' => $type];
    }
    header('Location: departments');
    exit;
}

// ---- Actions --------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    try {
        switch ($action) {
            case 'save_department': {
                $id = (int)($_POST['id'] ?? 0);
                $name = trim($_POST['name'] ?? '');
                $head = trim($_POST['head'] ?? '');
                $description = trim($_POST['description'] ?? '');

                if ($name === '') {
                    throw new Exception('Enter the department name.');
                }

                // Names must be unique (case-insensitive).
                $chk = $db->prepare("SELECT id FROM departments WHERE LOWER(name) = LOWER(?) AND id <> ?");
                $chk->execute([$name, $id]);
                if ($chk->fetchColumn()) {
                    throw new Exception('A department called "' . $name . '" already exists.');
                }

                if ($id > 0) {
                    $db->prepare("UPDATE departments SET name = ?, head = ?, description = ? WHERE id = ?")
                       ->execute([$name, $head ?: null, $description ?: null, $id]);
                    dept_redirect('Department updated.');
                }

                $db->prepare("INSERT INTO departments (name, head, description) VALUES (?, ?, ?)")
                   ->execute([$name, $head ?: null, $description ?: null]);
                dept_redirect('Department "' . $name . '" added.');
            }

            case 'delete_department': {
                $id = (int)($_POST['id'] ?? 0);
                $db->prepare("DELETE FROM departments WHERE id = ?")->execute([$id]);
                dept_redirect('Department removed.');
            }
        }
    } catch (Throwable $e) {
        dept_redirect($e->getMessage(), 'error');
    }
}

// ---- Flash ----------------------------------------------------------------
$message = '';
$message_type = 'success';
if (!empty($_SESSION['dept_flash'])) {
    $message = (string)($_SESSION['dept_flash']['msg'] ?? '');
    $message_type = (string)($_SESSION['dept_flash']['type'] ?? 'success');
    unset($_SESSION['dept_flash']);
}

// ---- Data -----------------------------------------------------------------
$q = trim($_GET['q'] ?? '');
$departments = departments_all($db);
if ($q !== '') {
    $needle = mb_strtolower($q);
    $departments = array_values(array_filter($departments, static function ($d) use ($needle) {
        return mb_strpos(mb_strtolower((string)$d['name']), $needle) !== false
            || mb_strpos(mb_strtolower((string)($d['head'] ?? '')), $needle) !== false;
    }));
}

$page_title = 'Departments';
include 'includes/header.php';
?>
<style>
.dept-head { display: flex; justify-content: space-between; align-items: flex-end; gap: 16px; flex-wrap: wrap; margin-bottom: 12px; }
.dept-head h2 { margin: 0 0 3px; font-size: 20px; font-weight: 600; color: var(--mono-text); }
.dept-head p { margin: 0; font-size: 12.5px; color: var(--mono-muted); }

body .card { background: var(--mono-surface) !important; border: 1px solid var(--mono-border) !important; border-radius: 10px !important; box-shadow: none !important; margin-bottom: 12px !important; }
.card-header { padding: 12px 14px; border-bottom: 1px solid var(--mono-border); display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; }
.card-title { font-size: 14px; font-weight: 600; color: var(--mono-text); margin: 0; }
.card-sub { font-size: 11.5px; color: var(--mono-muted); }
.table-container { overflow-x: auto; }

body .data-table { width: 100%; border-collapse: collapse; }
body .data-table th { background: var(--mono-surface-2) !important; padding: 9px 12px; text-align: left; font-weight: 600; font-size: 10.5px; letter-spacing: .4px; text-transform: uppercase; color: var(--mono-muted) !important; border-bottom: 1px solid var(--mono-border) !important; white-space: nowrap; }
body .data-table td { padding: 10px 12px; border-bottom: 1px solid var(--mono-border) !important; font-size: 12.5px; color: var(--mono-text); vertical-align: middle; }
body .data-table tbody tr:hover { background: var(--mono-hover) !important; }
body .data-table td[colspan] { text-align: center; color: var(--mono-muted) !important; padding: 24px 12px; }

body .badge { display: inline-block; padding: 1px 8px; border-radius: 999px; font-size: 10px; font-weight: 600; letter-spacing: .4px; text-transform: uppercase; background: transparent !important; border: 1px solid var(--mono-border) !important; color: var(--mono-text-2) !important; }

body .material-btn, body .mbtn { height: 32px; padding: 0 13px; display: inline-flex; align-items: center; justify-content: center; gap: 6px; font-family: inherit; font-size: 12.5px; font-weight: 500; border-radius: 6px; background: transparent; color: var(--mono-text); border: 1px solid var(--mono-border-strong); cursor: pointer; text-decoration: none; white-space: nowrap; }
body .material-btn:hover, body .mbtn:hover { background: var(--mono-hover); }
body .material-btn .mi, body .mbtn .mi { font-size: 16px; }
body .material-btn.primary, body .mbtn.primary { background: var(--mono-solid) !important; color: var(--mono-on-solid) !important; border-color: var(--mono-solid) !important; }
body .mbtn.ghost { border-color: var(--mono-border) !important; }

body .action-btn { height: 28px; width: 28px; padding: 0; display: inline-flex; align-items: center; justify-content: center; border: 1px solid var(--mono-border) !important; border-radius: 6px; background: var(--mono-surface) !important; color: var(--mono-text-2) !important; margin-right: 4px; cursor: pointer; }
body .action-btn:hover { background: var(--mono-hover) !important; color: var(--mono-text) !important; border-color: var(--mono-border-strong) !important; }
body .action-btn .mi { font-size: 16px; }

.dept-search { position: relative; width: 240px; max-width: 100%; }
.dept-search input { width: 100%; height: 32px; padding: 0 10px 0 32px; border: 1px solid var(--mono-border); border-radius: 6px; background: var(--mono-surface); color: var(--mono-text); font-family: inherit; font-size: 12px; box-sizing: border-box; }
.dept-search input:focus { outline: none; border-color: var(--mono-border-strong); box-shadow: 0 0 0 2px var(--mono-ring); }
.dept-search .mi { position: absolute; left: 9px; top: 50%; transform: translateY(-50%); font-size: 16px; color: var(--mono-muted); }

.alert { padding: 10px 12px; border-radius: 8px; margin-bottom: 12px; display: flex; align-items: center; gap: 8px; font-size: 12.5px; background: var(--mono-surface-2) !important; color: var(--mono-text) !important; border: 1px solid var(--mono-border) !important; border-left: 3px solid var(--mono-border-strong) !important; }
.alert .mi { font-size: 16px; }

.modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,.45); z-index: 1000; align-items: center; justify-content: center; padding: 16px; }
.modal.show { display: flex; }
body .modal-content { background: var(--mono-surface) !important; border: 1px solid var(--mono-border) !important; border-radius: 10px !important; box-shadow: var(--mono-shadow); width: 92%; max-width: 520px; max-height: 90vh; overflow-y: auto; padding: 0 !important; }
#deleteModal.modal .modal-content { max-width: 420px; }
.modal-header { padding: 12px 14px; border-bottom: 1px solid var(--mono-border); display: flex; justify-content: space-between; align-items: center; }
.modal-title { font-size: 14px; font-weight: 600; color: var(--mono-text); margin: 0; }
.modal-body { padding: 14px; }
.modal-body p { margin: 0 0 10px; font-size: 12.5px; color: var(--mono-muted); }
.modal-footer { padding: 10px 14px; border-top: 1px solid var(--mono-border); display: flex; justify-content: flex-end; gap: 8px; }
.close-btn { display: flex; align-items: center; justify-content: center; width: 26px; height: 26px; padding: 0; background: none; border: none; border-radius: 6px; color: var(--mono-text-2); cursor: pointer; }
.close-btn:hover { background: var(--mono-hover); }
.close-btn .mi { font-size: 17px; }

.form-group { margin-bottom: 10px; }
.form-group label { display: block; margin-bottom: 4px; font-weight: 600; font-size: 10.5px; letter-spacing: .4px; text-transform: uppercase; color: var(--mono-muted); }
.form-group input, .form-group textarea { width: 100%; height: 36px; padding: 0 10px; border: 1px solid var(--mono-border); border-radius: 6px; font-family: inherit; font-size: 12.5px; background: var(--mono-surface); color: var(--mono-text); box-sizing: border-box; }
.form-group textarea { height: auto; min-height: 64px; padding: 8px 10px; resize: vertical; }
.form-group input:focus, .form-group textarea:focus { outline: none; border-color: var(--mono-border-strong); box-shadow: 0 0 0 2px var(--mono-ring); }

@media (max-width: 720px) {
    .dept-search { width: 100%; }
}
</style>

<?php if ($message !== ''): ?>
<div class="alert">
    <span class="mi <?php echo 'mi-' . ($message_type === 'success' ? 'check_circle' : 'error'); ?>"></span>
    <span><?php echo dept_e($message); ?></span>
</div>
<?php endif; ?>

<div class="dept-head">
    <div>
        <h2>Departments</h2>
        <p>Organisational departments &mdash; used across HR and the Secretariat desk</p>
    </div>
    <button type="button" class="material-btn primary" onclick="openDeptModal()">
        <span class="mi mi-add"></span> Add Department
    </button>
</div>

<div class="card">
    <div class="card-header">
        <h3 class="card-title">All departments <span class="card-sub">(<?php echo count($departments); ?>)</span></h3>
        <form method="GET" class="dept-search">
            <span class="mi mi-search"></span>
            <input type="text" name="q" value="<?php echo dept_e($q); ?>" placeholder="Search department or head...">
        </form>
    </div>
    <div class="table-container">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Department</th>
                    <th>Head</th>
                    <th>Staff</th>
                    <th>Description</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($departments)): ?>
                <tr><td colspan="5">No departments<?php echo $q !== '' ? ' match your search' : ' yet'; ?>. Use “Add Department” to create one.</td></tr>
                <?php endif; ?>
                <?php foreach ($departments as $d): ?>
                <tr>
                    <td><strong><?php echo dept_e($d['name']); ?></strong></td>
                    <td><?php echo dept_e($d['head'] ?: '-'); ?></td>
                    <td><span class="badge"><?php echo (int)$d['staff_count']; ?> staff</span></td>
                    <td><?php echo dept_e($d['description'] ?: '-'); ?></td>
                    <td>
                        <button type="button" class="action-btn" title="Edit"
                                onclick='editDept(<?php echo json_encode([
                                    "id" => (int)$d["id"],
                                    "name" => $d["name"],
                                    "head" => $d["head"],
                                    "description" => $d["description"],
                                ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>)'>
                            <span class="mi mi-edit"></span>
                        </button>
                        <button type="button" class="action-btn" title="Delete"
                                data-name="<?php echo dept_e($d['name']); ?>"
                                data-staff="<?php echo (int)$d['staff_count']; ?>"
                                onclick="confirmDeptDelete(<?php echo (int)$d['id']; ?>, this)">
                            <span class="mi mi-delete"></span>
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Add / Edit modal -->
<div id="deptModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title" id="deptModalTitle">Add Department</h3>
            <button type="button" class="close-btn" onclick="closeModal('deptModal')"><span class="mi mi-close"></span></button>
        </div>
        <form method="POST" id="deptForm">
            <input type="hidden" name="action" value="save_department">
            <input type="hidden" name="id" id="deptId" value="">
            <div class="modal-body">
                <div class="form-group">
                    <label>Department name *</label>
                    <input type="text" name="name" id="deptName" required maxlength="120" placeholder="e.g. Administration">
                </div>
                <div class="form-group">
                    <label>Head of department</label>
                    <input type="text" name="head" id="deptHead" maxlength="160" placeholder="Who leads this department?">
                </div>
                <div class="form-group">
                    <label>Description</label>
                    <textarea name="description" id="deptDescription" placeholder="What this department does"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="mbtn ghost" onclick="closeModal('deptModal')">Cancel</button>
                <button type="submit" class="mbtn primary">Save Department</button>
            </div>
        </form>
    </div>
</div>

<!-- Delete modal -->
<div id="deleteModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title">Delete Department</h3>
            <button type="button" class="close-btn" onclick="closeModal('deleteModal')"><span class="mi mi-close"></span></button>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="delete_department">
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

<script>
function openModal(id) { document.getElementById(id).classList.add('show'); }
function closeModal(id) { document.getElementById(id).classList.remove('show'); }

function openDeptModal() {
    document.getElementById('deptForm').reset();
    document.getElementById('deptId').value = '';
    document.getElementById('deptModalTitle').textContent = 'Add Department';
    openModal('deptModal');
}

function editDept(d) {
    document.getElementById('deptModalTitle').textContent = 'Edit Department';
    document.getElementById('deptId').value = d.id;
    document.getElementById('deptName').value = d.name || '';
    document.getElementById('deptHead').value = d.head || '';
    document.getElementById('deptDescription').value = d.description || '';
    openModal('deptModal');
}

function confirmDeptDelete(id, btn) {
    var name = btn ? btn.getAttribute('data-name') : 'this department';
    var staff = btn ? parseInt(btn.getAttribute('data-staff'), 10) : 0;
    document.getElementById('deleteId').value = id;
    var text = 'Delete the department "' + name + '"?';
    if (staff > 0) {
        text += ' ' + staff + ' staff member(s) are currently assigned to it — they will keep their department label.';
    }
    document.getElementById('deleteText').textContent = text;
    openModal('deleteModal');
}

document.addEventListener('click', function (event) {
    if (event.target.classList && event.target.classList.contains('modal')) {
        event.target.classList.remove('show');
    }
});
</script>

<?php include 'includes/footer.php'; ?>
