<?php
/**
 * File Organization — a register of the school's files for easy tracking.
 *
 * Records what each file is, where it is kept, who is responsible for it and
 * whether it is still open, so any document can be traced quickly.
 *
 * Access: files.view to open the register, files.manage to add/edit/delete.
 */
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';
require_once 'includes/files_core.php';
require_once 'includes/departments_core.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();
files_ensure($db);
departments_ensure($db);

$is_super    = ($_SESSION['role'] ?? '') === 'super_admin';
$can_view    = $is_super || userHasPermission('files.view');
$can_manage  = $is_super || userHasPermission('files.manage');

if (!$can_view) {
    header('Location: index.php');
    exit;
}

function file_e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function file_redirect(string $msg = '', string $type = 'success'): void
{
    if ($msg !== '') {
        $_SESSION['file_flash'] = ['msg' => $msg, 'type' => $type];
    }
    header('Location: file_organization');
    exit;
}

$statuses = files_statuses();
$categories = files_categories();
$department_options = files_departments($db);

// ---- Actions --------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    try {
        switch ($action) {
            case 'save_file': {
                if (!$can_manage) {
                    throw new Exception('You do not have permission to manage files.');
                }
                $id = (int)($_POST['id'] ?? 0);
                $title = trim($_POST['title'] ?? '');
                if ($title === '') {
                    throw new Exception('Enter the file title.');
                }
                $status = in_array($_POST['status'] ?? '', array_keys($statuses), true) ? $_POST['status'] : 'open';

                $data = [
                    trim($_POST['file_no'] ?? '') ?: null,
                    $title,
                    trim($_POST['category'] ?? '') ?: null,
                    trim($_POST['department'] ?? '') ?: null,
                    trim($_POST['location'] ?? '') ?: null,
                    trim($_POST['custodian'] ?? '') ?: null,
                    $status,
                    trim($_POST['opened_date'] ?? '') ?: null,
                    trim($_POST['due_date'] ?? '') ?: null,
                    trim($_POST['notes'] ?? '') ?: null,
                ];

                if ($id > 0) {
                    $data[] = date('Y-m-d H:i:s');
                    $data[] = $id;
                    $db->prepare("UPDATE file_records SET file_no = ?, title = ?, category = ?,
                        department = ?, location = ?, custodian = ?, status = ?, opened_date = ?,
                        due_date = ?, notes = ?, updated_at = ? WHERE id = ?")->execute($data);
                    file_redirect('File updated.');
                }

                $data[] = (int)($_SESSION['user_id'] ?? 0) ?: null;
                $db->prepare("INSERT INTO file_records (file_no, title, category, department,
                    location, custodian, status, opened_date, due_date, notes, created_by)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")->execute($data);
                file_redirect('File "' . $title . '" recorded.');
            }

            case 'delete_file': {
                if (!$can_manage) {
                    throw new Exception('You do not have permission to delete files.');
                }
                $id = (int)($_POST['id'] ?? 0);
                $db->prepare("DELETE FROM file_records WHERE id = ?")->execute([$id]);
                file_redirect('File removed.');
            }
        }
    } catch (Throwable $e) {
        file_redirect($e->getMessage(), 'error');
    }
}

// ---- Flash ----------------------------------------------------------------
$message = '';
$message_type = 'success';
if (!empty($_SESSION['file_flash'])) {
    $message = (string)($_SESSION['file_flash']['msg'] ?? '');
    $message_type = (string)($_SESSION['file_flash']['type'] ?? 'success');
    unset($_SESSION['file_flash']);
}

// ---- Data -----------------------------------------------------------------
$q = trim($_GET['q'] ?? '');
$fstatus = trim($_GET['status'] ?? '');
if ($fstatus !== '' && !isset($statuses[$fstatus])) {
    $fstatus = '';
}
$files = files_all($db, $q, $fstatus);

$page_title = 'File Organization';
include 'includes/header.php';
?>
<style>
.file-head { display: flex; justify-content: space-between; align-items: flex-end; gap: 16px; flex-wrap: wrap; margin-bottom: 12px; }
.file-head h2 { margin: 0 0 3px; font-size: 20px; font-weight: 600; color: var(--mono-text); }
.file-head p { margin: 0; font-size: 12.5px; color: var(--mono-muted); }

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
.file-badge-ok { border-color: var(--mono-border-strong) !important; color: var(--mono-text) !important; }
.file-badge-no { border-style: dashed !important; }
.file-badge-wait { border-style: dashed !important; }

body .material-btn, body .mbtn { height: 32px; padding: 0 13px; display: inline-flex; align-items: center; justify-content: center; gap: 6px; font-family: inherit; font-size: 12.5px; font-weight: 500; border-radius: 6px; background: transparent; color: var(--mono-text); border: 1px solid var(--mono-border-strong); cursor: pointer; text-decoration: none; white-space: nowrap; }
body .material-btn:hover, body .mbtn:hover { background: var(--mono-hover); }
body .material-btn .mi, body .mbtn .mi { font-size: 16px; }
body .material-btn.primary, body .mbtn.primary { background: var(--mono-solid) !important; color: var(--mono-on-solid) !important; border-color: var(--mono-solid) !important; }
body .mbtn.ghost { border-color: var(--mono-border) !important; }

body .action-btn { height: 28px; width: 28px; padding: 0; display: inline-flex; align-items: center; justify-content: center; border: 1px solid var(--mono-border) !important; border-radius: 6px; background: var(--mono-surface) !important; color: var(--mono-text-2) !important; margin-right: 4px; cursor: pointer; }
body .action-btn:hover { background: var(--mono-hover) !important; color: var(--mono-text) !important; border-color: var(--mono-border-strong) !important; }
body .action-btn .mi { font-size: 16px; }

.file-filters { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
.file-search { position: relative; width: 220px; max-width: 100%; }
.file-search input { width: 100%; height: 32px; padding: 0 10px 0 32px; border: 1px solid var(--mono-border); border-radius: 6px; background: var(--mono-surface); color: var(--mono-text); font-family: inherit; font-size: 12px; box-sizing: border-box; }
.file-search input:focus { outline: none; border-color: var(--mono-border-strong); box-shadow: 0 0 0 2px var(--mono-ring); }
.file-search .mi { position: absolute; left: 9px; top: 50%; transform: translateY(-50%); font-size: 16px; color: var(--mono-muted); }
.file-filters select { height: 32px; padding: 0 10px; border: 1px solid var(--mono-border); border-radius: 6px; background: var(--mono-surface); color: var(--mono-text); font-family: inherit; font-size: 12px; }

.alert { padding: 10px 12px; border-radius: 8px; margin-bottom: 12px; display: flex; align-items: center; gap: 8px; font-size: 12.5px; background: var(--mono-surface-2) !important; color: var(--mono-text) !important; border: 1px solid var(--mono-border) !important; border-left: 3px solid var(--mono-border-strong) !important; }
.alert .mi { font-size: 16px; }

.modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,.45); z-index: 1000; align-items: center; justify-content: center; padding: 16px; }
.modal.show { display: flex; }
body .modal-content { background: var(--mono-surface) !important; border: 1px solid var(--mono-border) !important; border-radius: 10px !important; box-shadow: var(--mono-shadow); width: 92%; max-width: 560px; max-height: 90vh; overflow-y: auto; padding: 0 !important; }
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
.form-group textarea { height: auto; min-height: 64px; padding: 8px 10px; resize: vertical; }
.form-group input:focus, .form-group select:focus, .form-group textarea:focus { outline: none; border-color: var(--mono-border-strong); box-shadow: 0 0 0 2px var(--mono-ring); }
.form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 0 12px; }

@media (max-width: 720px) {
    .file-search { width: 100%; }
    .form-row { grid-template-columns: 1fr; }
}
</style>

<?php if ($message !== ''): ?>
<div class="alert">
    <span class="mi <?php echo 'mi-' . ($message_type === 'success' ? 'check_circle' : 'error'); ?>"></span>
    <span><?php echo file_e($message); ?></span>
</div>
<?php endif; ?>

<div class="file-head">
    <div>
        <h2>File Organization</h2>
        <p>Register of files &mdash; what they are, where they sit and who keeps them</p>
    </div>
    <?php if ($can_manage): ?>
    <button type="button" class="material-btn primary" onclick="openFileModal()">
        <span class="mi mi-add"></span> Add File
    </button>
    <?php endif; ?>
</div>

<div class="card">
    <div class="card-header">
        <h3 class="card-title">Files <span class="card-sub">(<?php echo count($files); ?>)</span></h3>
        <form method="GET" class="file-filters">
            <div class="file-search">
                <span class="mi mi-search"></span>
                <input type="text" name="q" value="<?php echo file_e($q); ?>" placeholder="Search title, ref, custodian...">
            </div>
            <select name="status" onchange="this.form.submit()">
                <option value="">All statuses</option>
                <?php foreach ($statuses as $sk => $slabel): ?>
                <option value="<?php echo file_e($sk); ?>" <?php echo $fstatus === $sk ? 'selected' : ''; ?>><?php echo file_e($slabel); ?></option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>
    <div class="table-container">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Ref</th>
                    <th>File</th>
                    <th>Category</th>
                    <th>Department</th>
                    <th>Location</th>
                    <th>Custodian</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($files)): ?>
                <tr><td colspan="8">No files<?php echo ($q !== '' || $fstatus !== '') ? ' match your filter' : ' yet'; ?>.<?php echo $can_manage ? ' Use “Add File” to record one.' : ''; ?></td></tr>
                <?php endif; ?>
                <?php foreach ($files as $f): ?>
                <tr>
                    <td><?php echo file_e($f['file_no'] ?: '-'); ?></td>
                    <td>
                        <strong><?php echo file_e($f['title']); ?></strong>
                        <?php if (!empty($f['opened_date'])): ?><br><span class="card-sub">Opened <?php echo file_e(date('d M Y', strtotime($f['opened_date']))); ?></span><?php endif; ?>
                    </td>
                    <td><?php echo file_e($f['category'] ?: '-'); ?></td>
                    <td><?php echo file_e($f['department'] ?: '-'); ?></td>
                    <td><?php echo file_e($f['location'] ?: '-'); ?></td>
                    <td><?php echo file_e($f['custodian'] ?: '-'); ?></td>
                    <td><span class="badge <?php echo files_status_class((string)$f['status']); ?>"><?php echo file_e($statuses[$f['status']] ?? ucfirst((string)$f['status'])); ?></span></td>
                    <td>
                        <?php if ($can_manage): ?>
                        <button type="button" class="action-btn" title="Edit"
                                onclick='editFile(<?php echo json_encode([
                                    "id" => (int)$f["id"],
                                    "file_no" => $f["file_no"],
                                    "title" => $f["title"],
                                    "category" => $f["category"],
                                    "department" => $f["department"],
                                    "location" => $f["location"],
                                    "custodian" => $f["custodian"],
                                    "status" => $f["status"],
                                    "opened_date" => $f["opened_date"],
                                    "due_date" => $f["due_date"],
                                    "notes" => $f["notes"],
                                ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>)'>
                            <span class="mi mi-edit"></span>
                        </button>
                        <button type="button" class="action-btn" title="Delete"
                                data-name="<?php echo file_e($f['title']); ?>"
                                onclick="confirmFileDelete(<?php echo (int)$f['id']; ?>, this)">
                            <span class="mi mi-delete"></span>
                        </button>
                        <?php else: ?>
                        <span class="card-sub">View only</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($can_manage): ?>
<!-- Add / Edit modal -->
<div id="fileModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title" id="fileModalTitle">Add File</h3>
            <button type="button" class="close-btn" onclick="closeModal('fileModal')"><span class="mi mi-close"></span></button>
        </div>
        <form method="POST" id="fileForm">
            <input type="hidden" name="action" value="save_file">
            <input type="hidden" name="id" id="fileId" value="">
            <div class="modal-body">
                <div class="form-row">
                    <div class="form-group">
                        <label>File reference / no.</label>
                        <input type="text" name="file_no" id="fileNo" maxlength="60" placeholder="e.g. ADM/2026/014">
                    </div>
                    <div class="form-group">
                        <label>Category</label>
                        <select name="category" id="fileCategory">
                            <option value="">Select category</option>
                            <?php foreach ($categories as $cat): ?>
                            <option value="<?php echo file_e($cat); ?>"><?php echo file_e($cat); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label>File title *</label>
                    <input type="text" name="title" id="fileTitle" required maxlength="200" placeholder="e.g. 2026 BOM minutes">
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Department</label>
                        <select name="department" id="fileDepartment">
                            <option value="">Select department</option>
                            <?php foreach ($department_options as $dept): ?>
                            <option value="<?php echo file_e($dept); ?>"><?php echo file_e($dept); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Kept at (location)</label>
                        <input type="text" name="location" id="fileLocation" maxlength="160" placeholder="e.g. Registry, shelf B2">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Custodian</label>
                        <input type="text" name="custodian" id="fileCustodian" maxlength="160" placeholder="Who is responsible?">
                    </div>
                    <div class="form-group">
                        <label>Status</label>
                        <select name="status" id="fileStatus">
                            <?php foreach ($statuses as $sk => $slabel): ?>
                            <option value="<?php echo file_e($sk); ?>"><?php echo file_e($slabel); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Opened date</label>
                        <input type="date" name="opened_date" id="fileOpened">
                    </div>
                    <div class="form-group">
                        <label>Due / review date</label>
                        <input type="date" name="due_date" id="fileDue">
                    </div>
                </div>
                <div class="form-group">
                    <label>Notes</label>
                    <textarea name="notes" id="fileNotes" placeholder="Any extra details"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="mbtn ghost" onclick="closeModal('fileModal')">Cancel</button>
                <button type="submit" class="mbtn primary">Save File</button>
            </div>
        </form>
    </div>
</div>

<!-- Delete modal -->
<div id="deleteModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title">Delete File</h3>
            <button type="button" class="close-btn" onclick="closeModal('deleteModal')"><span class="mi mi-close"></span></button>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="delete_file">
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
<?php endif; ?>

<script>
function openModal(id) { document.getElementById(id).classList.add('show'); }
function closeModal(id) { document.getElementById(id).classList.remove('show'); }

<?php if ($can_manage): ?>
function openFileModal() {
    document.getElementById('fileForm').reset();
    document.getElementById('fileId').value = '';
    document.getElementById('fileModalTitle').textContent = 'Add File';
    document.getElementById('fileStatus').value = 'open';
    openModal('fileModal');
}

function editFile(f) {
    document.getElementById('fileModalTitle').textContent = 'Edit File';
    document.getElementById('fileId').value = f.id;
    document.getElementById('fileNo').value = f.file_no || '';
    document.getElementById('fileTitle').value = f.title || '';
    document.getElementById('fileCategory').value = f.category || '';
    document.getElementById('fileDepartment').value = f.department || '';
    document.getElementById('fileLocation').value = f.location || '';
    document.getElementById('fileCustodian').value = f.custodian || '';
    document.getElementById('fileStatus').value = f.status || 'open';
    document.getElementById('fileOpened').value = f.opened_date || '';
    document.getElementById('fileDue').value = f.due_date || '';
    document.getElementById('fileNotes').value = f.notes || '';
    openModal('fileModal');
}

function confirmFileDelete(id, btn) {
    var name = btn ? btn.getAttribute('data-name') : 'this file';
    document.getElementById('deleteId').value = id;
    document.getElementById('deleteText').textContent = 'Delete the file record "' + name + '"? This cannot be undone.';
    openModal('deleteModal');
}
<?php endif; ?>

document.addEventListener('click', function (event) {
    if (event.target.classList && event.target.classList.contains('modal')) {
        event.target.classList.remove('show');
    }
});
</script>

<?php include 'includes/footer.php'; ?>
