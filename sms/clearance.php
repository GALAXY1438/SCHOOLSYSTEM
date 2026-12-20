<?php
/**
 * Clearance — Secretarial desk.
 *
 * Tabs: Clearances | Alumni & Certificates | Templates
 *   - Clearances: record transfer / leaving / graduation / alumni clearances,
 *     sign off each department, then mark cleared (sends the parent an SMS).
 *   - Alumni & Certificates: register of certificates collected, with a
 *     printable hard-copy list that carries a signature line.
 *   - Templates: upload the school's own clearance / school-leaving /
 *     good-conduct forms so the printer uses the custom layout.
 *
 * Access is governed by requireRole('super_admin') (which lets custom-role
 * users in through the central page->permission map) plus the
 * clearance.view / clearance.manage permissions.
 */
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';
require_once 'includes/clearance_core.php';
require_once 'includes/departments_core.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();
clearance_ensure($db);
try { departments_ensure($db); } catch (Throwable $e) { /* optional */ }

$is_super = ($_SESSION['role'] ?? '') === 'super_admin';
$can_view = $is_super || userHasPermission('clearance.view');
$can_manage = $is_super || userHasPermission('clearance.manage');

if (!$can_view) {
    header('Location: index.php');
    exit;
}

function clr_e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function clr_redirect(string $tab, string $msg = '', string $type = 'success', int $manage = 0): void
{
    if ($msg !== '') {
        $_SESSION['clr_flash'] = ['msg' => $msg, 'type' => $type];
    }
    $url = 'clearance?tab=' . $tab;
    if ($manage > 0) {
        $url .= '&manage=' . $manage;
    }
    header('Location: ' . $url);
    exit;
}

$uploads_dir = 'uploads/clearance/';

// ---- Handle actions -------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $back_tab = in_array($_POST['back_tab'] ?? '', ['clearances', 'alumni', 'templates'], true)
        ? $_POST['back_tab'] : 'clearances';
    $back_manage = (int)($_POST['back_manage'] ?? 0);

    try {
        switch ($action) {
            case 'create_clearance': {
                if (!$can_manage) {
                    throw new Exception('You do not have permission to record clearances.');
                }
                $student_id = (int)($_POST['student_id'] ?? 0);
                $student_name = trim($_POST['student_name'] ?? '');
                if ($student_name === '' && $student_id > 0) {
                    $s = $db->prepare("SELECT CONCAT(first_name, ' ', last_name) FROM students WHERE id = ?");
                    $s->execute([$student_id]);
                    $student_name = trim((string)$s->fetchColumn());
                }
                if ($student_name === '') {
                    throw new Exception('Enter or select the student name.');
                }
                $type = $_POST['clearance_type'] ?? 'transfer';
                if (!array_key_exists($type, clearance_types())) {
                    $type = 'transfer';
                }
                $parent_phone = trim($_POST['parent_phone'] ?? '');
                if ($parent_phone === '' && $student_id > 0) {
                    $parent_phone = clearance_student_phone($db, $student_id);
                }
                $request_date = trim($_POST['request_date'] ?? '') ?: date('Y-m-d');

                $ins = $db->prepare("INSERT INTO clearances
                    (student_id, student_name, admission_number, upi_number, class_name,
                     clearance_type, reason, destination, parent_phone, request_date,
                     status, notes, created_by)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?, ?)");
                $ins->execute([
                    $student_id > 0 ? $student_id : null,
                    $student_name,
                    trim($_POST['admission_number'] ?? '') ?: null,
                    trim($_POST['upi_number'] ?? '') ?: null,
                    trim($_POST['class_name'] ?? '') ?: null,
                    $type,
                    trim($_POST['reason'] ?? '') ?: null,
                    trim($_POST['destination'] ?? '') ?: null,
                    $parent_phone ?: null,
                    $request_date,
                    trim($_POST['notes'] ?? '') ?: null,
                    (int)($_SESSION['user_id'] ?? 0) ?: null,
                ]);
                $clearance_id = (int)$db->lastInsertId();

                // Seed the department sign-off list.
                $deps = clearance_department_names($db);
                $depIns = $db->prepare("INSERT INTO clearance_departments (clearance_id, department, status) VALUES (?, ?, 'pending')");
                foreach ($deps as $dep) {
                    $depIns->execute([$clearance_id, $dep]);
                }

                clr_redirect('clearances', 'Clearance opened for "' . $student_name . '".', 'success', $clearance_id);
            }

            case 'clear_department': {
                if (!$can_manage) {
                    throw new Exception('You do not have permission to sign off departments.');
                }
                $dep_id = (int)($_POST['dep_id'] ?? 0);
                $clearance_id = (int)($_POST['clearance_id'] ?? 0);
                $stmt = $db->prepare("UPDATE clearance_departments
                    SET status = 'cleared', remarks = ?, cleared_by = ?, cleared_at = ?
                    WHERE id = ? AND clearance_id = ?");
                $stmt->execute([
                    trim($_POST['remarks'] ?? '') ?: null,
                    (int)($_SESSION['user_id'] ?? 0) ?: null,
                    date('Y-m-d H:i:s'),
                    $dep_id,
                    $clearance_id,
                ]);
                clr_redirect('clearances', 'Department signed off.', 'success', $clearance_id);
            }

            case 'reopen_department': {
                if (!$can_manage) {
                    throw new Exception('You do not have permission to update departments.');
                }
                $dep_id = (int)($_POST['dep_id'] ?? 0);
                $clearance_id = (int)($_POST['clearance_id'] ?? 0);
                $db->prepare("UPDATE clearance_departments SET status = 'pending', cleared_at = NULL
                    WHERE id = ? AND clearance_id = ?")->execute([$dep_id, $clearance_id]);
                clr_redirect('clearances', 'Department re-opened.', 'success', $clearance_id);
            }

            case 'mark_cleared': {
                if (!$can_manage) {
                    throw new Exception('You do not have permission to mark clearances.');
                }
                $id = (int)($_POST['id'] ?? 0);
                $stmt = $db->prepare("SELECT * FROM clearances WHERE id = ?");
                $stmt->execute([$id]);
                $clearance = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!$clearance) {
                    throw new Exception('Clearance record not found.');
                }

                // Make sure we have a phone to notify.
                $phone = trim((string)($clearance['parent_phone'] ?? ''));
                if ($phone === '' && !empty($clearance['student_id'])) {
                    $phone = clearance_student_phone($db, $clearance['student_id']);
                }
                $clearance['parent_phone'] = $phone;

                $db->prepare("UPDATE clearances SET status = 'cleared', cleared_date = ?, parent_phone = COALESCE(NULLIF(?, ''), parent_phone), updated_at = ? WHERE id = ?")
                   ->execute([date('Y-m-d'), $phone, date('Y-m-d H:i:s'), $id]);

                // Notify the parent by SMS (uses the configured SMS settings).
                $sms_note = clearance_send_cleared_sms($db, $clearance);
                if (stripos($sms_note, 'SMS sent') !== false) {
                    $db->prepare("UPDATE clearances SET sms_sent = 1 WHERE id = ?")->execute([$id]);
                }

                clr_redirect('clearances', '"' . $clearance['student_name'] . '" marked as cleared.' . $sms_note, 'success', $id);
            }

            case 'reopen_clearance': {
                if (!$can_manage) {
                    throw new Exception('You do not have permission to update clearances.');
                }
                $id = (int)($_POST['id'] ?? 0);
                $db->prepare("UPDATE clearances SET status = 'pending', cleared_date = NULL, updated_at = ? WHERE id = ?")
                   ->execute([date('Y-m-d H:i:s'), $id]);
                clr_redirect('clearances', 'Clearance re-opened.', 'success', $id);
            }

            case 'reject_clearance': {
                if (!$can_manage) {
                    throw new Exception('You do not have permission to update clearances.');
                }
                $id = (int)($_POST['id'] ?? 0);
                $db->prepare("UPDATE clearances SET status = 'rejected', updated_at = ? WHERE id = ?")
                   ->execute([date('Y-m-d H:i:s'), $id]);
                clr_redirect('clearances', 'Clearance rejected.', 'success', $id);
            }

            case 'delete_clearance': {
                if (!$can_manage) {
                    throw new Exception('You do not have permission to delete clearances.');
                }
                $id = (int)($_POST['id'] ?? 0);
                $db->prepare("DELETE FROM clearance_departments WHERE clearance_id = ?")->execute([$id]);
                $db->prepare("DELETE FROM clearances WHERE id = ?")->execute([$id]);
                clr_redirect('clearances', 'Clearance record deleted.');
            }

            case 'record_collection': {
                if (!$can_manage) {
                    throw new Exception('You do not have permission to record certificates.');
                }
                $student_name = trim($_POST['student_name'] ?? '');
                if ($student_name === '') {
                    throw new Exception('Enter the student / alumnus name.');
                }
                $type = $_POST['certificate_type'] ?? 'clearance';
                if (!array_key_exists($type, clearance_certificate_types())) {
                    $type = 'clearance';
                }
                $clearance_id = (int)($_POST['clearance_id'] ?? 0);
                $ins = $db->prepare("INSERT INTO clearance_collections
                    (clearance_id, student_name, admission_number, certificate_type, copies,
                     collected_by, collector_id_number, collector_phone, signature,
                     collected_date, issued_by, remarks)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $ins->execute([
                    $clearance_id > 0 ? $clearance_id : null,
                    $student_name,
                    trim($_POST['admission_number'] ?? '') ?: null,
                    $type,
                    max(1, (int)($_POST['copies'] ?? 1)),
                    trim($_POST['collected_by'] ?? '') ?: null,
                    trim($_POST['collector_id_number'] ?? '') ?: null,
                    trim($_POST['collector_phone'] ?? '') ?: null,
                    trim($_POST['signature'] ?? '') ?: null,
                    trim($_POST['collected_date'] ?? '') ?: date('Y-m-d'),
                    (int)($_SESSION['user_id'] ?? 0) ?: null,
                    trim($_POST['remarks'] ?? '') ?: null,
                ]);
                clr_redirect('alumni', 'Certificate issued to "' . $student_name . '".');
            }

            case 'delete_collection': {
                if (!$can_manage) {
                    throw new Exception('You do not have permission to delete certificates.');
                }
                $id = (int)($_POST['id'] ?? 0);
                $db->prepare("DELETE FROM clearance_collections WHERE id = ?")->execute([$id]);
                clr_redirect('alumni', 'Certificate record deleted.');
            }

            case 'upload_template': {
                if (!$can_manage) {
                    throw new Exception('You do not have permission to upload forms.');
                }
                $type = $_POST['certificate_type'] ?? '';
                if (!array_key_exists($type, clearance_certificate_types())) {
                    throw new Exception('Choose which form you are uploading.');
                }
                if (!isset($_FILES['form_file']) || $_FILES['form_file']['error'] !== UPLOAD_ERR_OK) {
                    throw new Exception('Choose a file to upload.');
                }
                $allowed = ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx'];
                $ext = strtolower(pathinfo($_FILES['form_file']['name'], PATHINFO_EXTENSION));
                if (!in_array($ext, $allowed, true)) {
                    throw new Exception('Allowed file types: PDF, JPG, PNG, DOC, DOCX.');
                }
                if (!is_dir($uploads_dir)) {
                    mkdir($uploads_dir, 0777, true);
                }
                $new_name = $type . '_' . time() . '.' . $ext;
                $path = $uploads_dir . $new_name;
                if (!move_uploaded_file($_FILES['form_file']['tmp_name'], $path)) {
                    throw new Exception('Could not save the uploaded file.');
                }
                // Only one active form per type.
                $db->prepare("UPDATE clearance_templates SET is_active = 0 WHERE certificate_type = ?")->execute([$type]);
                $db->prepare("INSERT INTO clearance_templates (certificate_type, form_name, file_path, is_active, uploaded_by)
                    VALUES (?, ?, ?, 1, ?)")
                   ->execute([
                       $type,
                       trim($_POST['form_name'] ?? '') ?: clearance_certificate_label($type),
                       $path,
                       (int)($_SESSION['user_id'] ?? 0) ?: null,
                   ]);
                clr_redirect('templates', 'Custom form uploaded and set as active.');
            }

            case 'activate_template': {
                if (!$can_manage) {
                    throw new Exception('You do not have permission to update forms.');
                }
                $id = (int)($_POST['id'] ?? 0);
                $t = $db->prepare("SELECT * FROM clearance_templates WHERE id = ?");
                $t->execute([$id]);
                $tpl = $t->fetch(PDO::FETCH_ASSOC);
                if (!$tpl) {
                    throw new Exception('Form not found.');
                }
                $db->prepare("UPDATE clearance_templates SET is_active = 0 WHERE certificate_type = ?")->execute([$tpl['certificate_type']]);
                $db->prepare("UPDATE clearance_templates SET is_active = 1 WHERE id = ?")->execute([$id]);
                clr_redirect('templates', 'Form set as active.');
            }

            case 'delete_template': {
                if (!$can_manage) {
                    throw new Exception('You do not have permission to delete forms.');
                }
                $id = (int)($_POST['id'] ?? 0);
                $t = $db->prepare("SELECT * FROM clearance_templates WHERE id = ?");
                $t->execute([$id]);
                $tpl = $t->fetch(PDO::FETCH_ASSOC);
                if ($tpl && !empty($tpl['file_path']) && is_file($tpl['file_path'])) {
                    @unlink($tpl['file_path']);
                }
                $db->prepare("DELETE FROM clearance_templates WHERE id = ?")->execute([$id]);
                clr_redirect('templates', 'Form deleted.');
            }
        }
    } catch (Throwable $e) {
        clr_redirect($back_tab, $e->getMessage(), 'error', $back_manage);
    }
}

// ---- Flash ---------------------------------------------------------------
$message = '';
$message_type = 'success';
if (!empty($_SESSION['clr_flash'])) {
    $message = (string)($_SESSION['clr_flash']['msg'] ?? '');
    $message_type = (string)($_SESSION['clr_flash']['type'] ?? 'success');
    unset($_SESSION['clr_flash']);
}

// ---- Current tab ---------------------------------------------------------
$tabs = ['clearances', 'alumni', 'templates'];
$activeTab = in_array($_GET['tab'] ?? '', $tabs, true) ? $_GET['tab'] : 'clearances';
$manage_id = (int)($_GET['manage'] ?? 0);

// ---- Clearances tab ------------------------------------------------------
$cq = trim($_GET['cq'] ?? '');
if ($cq !== '') {
    $stmt = $db->prepare("SELECT * FROM clearances
        WHERE LOWER(student_name) LIKE LOWER(?) OR LOWER(admission_number) LIKE LOWER(?)
           OR LOWER(class_name) LIKE LOWER(?)
        ORDER BY id DESC LIMIT 300");
    $like = '%' . $cq . '%';
    $stmt->execute([$like, $like, $like]);
} else {
    $stmt = $db->query("SELECT * FROM clearances ORDER BY id DESC LIMIT 300");
}
$clearances = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Department progress for each clearance.
$dep_counts = [];
$dep_rows = $db->query("SELECT clearance_id,
        COUNT(*) AS total,
        SUM(CASE WHEN status = 'cleared' THEN 1 ELSE 0 END) AS done
    FROM clearance_departments GROUP BY clearance_id")->fetchAll(PDO::FETCH_ASSOC);
foreach ($dep_rows as $r) {
    $dep_counts[(int)$r['clearance_id']] = ['total' => (int)$r['total'], 'done' => (int)$r['done']];
}

// Detail panel (manage).
$manage = null;
$manage_deps = [];
if ($manage_id > 0) {
    $s = $db->prepare("SELECT * FROM clearances WHERE id = ?");
    $s->execute([$manage_id]);
    $manage = $s->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($manage) {
        $d = $db->prepare("SELECT * FROM clearance_departments WHERE clearance_id = ? ORDER BY id");
        $d->execute([$manage_id]);
        $manage_deps = $d->fetchAll(PDO::FETCH_ASSOC);
    }
}

// Students for the "new clearance" picker.
$students = [];
try {
    $students = $db->query("SELECT s.id, s.first_name, s.last_name, s.admission_number,
               s.upi_number, c.class_name
        FROM students s
        LEFT JOIN classes c ON s.class_id = c.id
        ORDER BY s.first_name, s.last_name
        LIMIT 1000")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $students = [];
}

// Parent phone per student (one query, first/primary phone wins).
$student_phones = [];
try {
    $ph_rows = $db->query("SELECT sp.student_id, p.phone
        FROM student_parents sp
        JOIN parents p ON sp.parent_id = p.id
        WHERE p.phone IS NOT NULL AND p.phone <> ''
        ORDER BY sp.is_primary DESC")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($ph_rows as $ph) {
        $sid = (int)$ph['student_id'];
        if (!isset($student_phones[$sid])) {
            $student_phones[$sid] = trim((string)$ph['phone']);
        }
    }
} catch (Throwable $e) {
    $student_phones = [];
}

// ---- Alumni tab ----------------------------------------------------------
$aq = trim($_GET['aq'] ?? '');
if ($aq !== '') {
    $stmt = $db->prepare("SELECT * FROM clearance_collections
        WHERE LOWER(student_name) LIKE LOWER(?) OR LOWER(admission_number) LIKE LOWER(?)
           OR LOWER(collected_by) LIKE LOWER(?)
        ORDER BY id DESC LIMIT 500");
    $like = '%' . $aq . '%';
    $stmt->execute([$like, $like, $like]);
} else {
    $stmt = $db->query("SELECT * FROM clearance_collections ORDER BY id DESC LIMIT 500");
}
$collections = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Alumni (graduated students) list for the Alumni tab.
$alq = trim($_GET['alq'] ?? '');
$alumni = [];
try {
    $alumni_sql = "SELECT s.id, s.first_name, s.last_name, s.admission_number, s.upi_number,
                          c.class_name
                   FROM students s
                   LEFT JOIN classes c ON s.class_id = c.id
                   WHERE s.status = 'graduated'";
    $alumni_params = [];
    if ($alq !== '') {
        $alumni_sql .= " AND (LOWER(s.first_name) LIKE LOWER(?) OR LOWER(s.last_name) LIKE LOWER(?)
                              OR LOWER(s.admission_number) LIKE LOWER(?) OR LOWER(s.upi_number) LIKE LOWER(?))";
        $like = '%' . $alq . '%';
        $alumni_params = [$like, $like, $like, $like];
    }
    $alumni_sql .= " ORDER BY s.admission_number LIMIT 1000";
    $alumni_stmt = $db->prepare($alumni_sql);
    $alumni_stmt->execute($alumni_params);
    $alumni = $alumni_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $alumni = [];
}

// Certificates collected per alumnus (keyed by admission number).
$collected_by_adm = [];
try {
    $cb = $db->query("SELECT admission_number, COUNT(*) AS n
        FROM clearance_collections
        WHERE admission_number IS NOT NULL AND admission_number <> ''
        GROUP BY admission_number")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($cb as $row) {
        $collected_by_adm[trim((string)$row['admission_number'])] = (int)$row['n'];
    }
} catch (Throwable $e) {
    $collected_by_adm = [];
}

// ---- Templates tab -------------------------------------------------------
$templates = $db->query("SELECT * FROM clearance_templates ORDER BY certificate_type, id DESC")->fetchAll(PDO::FETCH_ASSOC);

// ---- Overview stats ------------------------------------------------------
$stat_total = (int)$db->query("SELECT COUNT(*) FROM clearances")->fetchColumn();
$stat_pending = (int)$db->query("SELECT COUNT(*) FROM clearances WHERE status = 'pending'")->fetchColumn();
$stat_cleared = (int)$db->query("SELECT COUNT(*) FROM clearances WHERE status = 'cleared'")->fetchColumn();
$stat_collected = (int)$db->query("SELECT COUNT(*) FROM clearance_collections")->fetchColumn();

$page_title = 'Clearance';
include 'includes/header.php';
?>
<style>
.clr-head { display: flex; justify-content: space-between; align-items: flex-end; gap: 16px; flex-wrap: wrap; margin-bottom: 12px; }
.clr-head h2 { margin: 0 0 3px; font-size: 20px; font-weight: 600; color: var(--mono-text); }
.clr-head p { margin: 0; font-size: 12.5px; color: var(--mono-muted); }

body .card { background: var(--mono-surface) !important; border: 1px solid var(--mono-border) !important; border-radius: 10px !important; box-shadow: none !important; margin-bottom: 12px !important; }
.card-header { padding: 12px 14px; border-bottom: 1px solid var(--mono-border); display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; }
.card-title { font-size: 14px; font-weight: 600; color: var(--mono-text); margin: 0; }
.card-sub { font-size: 11.5px; color: var(--mono-muted); }
.table-container { overflow-x: auto; }

.clr-tabs { display: flex; gap: 6px; margin-bottom: 12px; flex-wrap: wrap; }
.clr-tab { height: 32px; padding: 0 14px; display: inline-flex; align-items: center; gap: 6px; border: 1px solid var(--mono-border); border-radius: 6px; background: var(--mono-surface); color: var(--mono-text-2); font-family: inherit; font-size: 12.5px; font-weight: 500; cursor: pointer; }
.clr-tab .mi { font-size: 16px; }
.clr-tab:hover { background: var(--mono-hover); }
.clr-tab.active { background: var(--mono-solid); border-color: var(--mono-solid); color: var(--mono-on-solid); }
.clr-panel { display: none; }
.clr-panel.active { display: block; }

.clr-stats { display: grid; grid-template-columns: repeat(4, 1fr); gap: 12px; margin-bottom: 12px; }
.clr-stat { padding: 14px; border: 1px solid var(--mono-border); border-radius: 10px; background: var(--mono-surface); display: flex; align-items: center; gap: 12px; }
.clr-stat .clr-stat-icon { width: 40px; height: 40px; border-radius: 10px; border: 1px solid var(--mono-border); background: var(--mono-surface-2); display: flex; align-items: center; justify-content: center; flex: none; }
.clr-stat .clr-stat-icon .mi { font-size: 21px; }
.clr-stat b { display: block; font-size: 22px; font-weight: 600; color: var(--mono-text); line-height: 1.15; }
.clr-stat span { font-size: 10px; font-weight: 600; letter-spacing: .5px; text-transform: uppercase; color: var(--mono-muted); }

body .data-table { width: 100%; border-collapse: collapse; }
body .data-table th { background: var(--mono-surface-2) !important; padding: 9px 12px; text-align: left; font-weight: 600; font-size: 10.5px; letter-spacing: .4px; text-transform: uppercase; color: var(--mono-muted) !important; border-bottom: 1px solid var(--mono-border) !important; white-space: nowrap; }
body .data-table td { padding: 9px 12px; border-bottom: 1px solid var(--mono-border) !important; font-size: 12.5px; color: var(--mono-text); vertical-align: middle; }
body .data-table tbody tr:hover { background: var(--mono-hover) !important; }
body .data-table td[colspan] { text-align: center; color: var(--mono-muted) !important; padding: 24px 12px; }

body .badge { display: inline-block; padding: 1px 8px; border-radius: 999px; font-size: 10px; font-weight: 600; letter-spacing: .4px; text-transform: uppercase; background: transparent !important; border: 1px solid var(--mono-border) !important; color: var(--mono-text-2) !important; }
.clr-badge-ok { border-color: var(--mono-border-strong) !important; color: var(--mono-text) !important; }
.clr-badge-no { border-style: dashed !important; }
.clr-badge-wait { border-style: dashed !important; }

body .material-btn, body .mbtn { height: 32px; padding: 0 13px; display: inline-flex; align-items: center; justify-content: center; gap: 6px; font-family: inherit; font-size: 12.5px; font-weight: 500; border-radius: 6px; background: transparent; color: var(--mono-text); border: 1px solid var(--mono-border-strong); cursor: pointer; text-decoration: none; white-space: nowrap; }
body .material-btn:hover, body .mbtn:hover { background: var(--mono-hover); }
body .material-btn .mi, body .mbtn .mi { font-size: 16px; }
body .material-btn.primary, body .mbtn.primary { background: var(--mono-solid) !important; color: var(--mono-on-solid) !important; border-color: var(--mono-solid) !important; }
body .mbtn.ghost { border-color: var(--mono-border) !important; }
body .action-btn { height: 28px; width: 28px; padding: 0; display: inline-flex; align-items: center; justify-content: center; border: 1px solid var(--mono-border) !important; border-radius: 6px; background: var(--mono-surface) !important; color: var(--mono-text-2) !important; margin-right: 4px; cursor: pointer; text-decoration: none; }
body .action-btn:hover { background: var(--mono-hover) !important; color: var(--mono-text) !important; border-color: var(--mono-border-strong) !important; }
body .action-btn .mi { font-size: 16px; }

.clr-search { position: relative; width: 240px; max-width: 100%; }
.clr-search input { width: 100%; height: 32px; padding: 0 10px 0 32px; border: 1px solid var(--mono-border); border-radius: 6px; background: var(--mono-surface); color: var(--mono-text); font-family: inherit; font-size: 12px; box-sizing: border-box; }
.clr-search .mi { position: absolute; left: 9px; top: 50%; transform: translateY(-50%); font-size: 16px; color: var(--mono-muted); }

.clr-progress { display: inline-flex; align-items: center; gap: 6px; font-size: 11.5px; color: var(--mono-text-2); }
.clr-progress .bar { width: 70px; height: 6px; border-radius: 3px; background: var(--mono-surface-2); border: 1px solid var(--mono-border); overflow: hidden; }
.clr-progress .bar span { display: block; height: 100%; background: var(--mono-solid); }

.alert { padding: 10px 12px; border-radius: 8px; margin-bottom: 12px; display: flex; align-items: center; gap: 8px; font-size: 12.5px; background: var(--mono-surface-2) !important; color: var(--mono-text) !important; border: 1px solid var(--mono-border) !important; border-left: 3px solid var(--mono-border-strong) !important; }
.alert .mi { font-size: 16px; }

.modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,.45); z-index: 1000; align-items: center; justify-content: center; padding: 16px; }
.modal.show { display: flex; }
body .modal-content { background: var(--mono-surface) !important; border: 1px solid var(--mono-border) !important; border-radius: 10px !important; box-shadow: var(--mono-shadow); width: 92%; max-width: 640px; max-height: 90vh; overflow-y: auto; }
.modal-header { padding: 12px 14px; border-bottom: 1px solid var(--mono-border); display: flex; justify-content: space-between; align-items: center; position: sticky; top: 0; background: var(--mono-surface); z-index: 2; }
.modal-title { font-size: 14px; font-weight: 600; color: var(--mono-text); margin: 0; }
.modal-body { padding: 14px; }
.modal-footer { padding: 10px 14px; border-top: 1px solid var(--mono-border); display: flex; justify-content: flex-end; gap: 8px; }
.close-btn { display: flex; align-items: center; justify-content: center; width: 26px; height: 26px; padding: 0; background: none; border: none; border-radius: 6px; color: var(--mono-text-2); cursor: pointer; }
.close-btn:hover { background: var(--mono-hover); }
.close-btn .mi { font-size: 17px; }

.form-group { margin-bottom: 10px; }
.form-group label { display: block; margin-bottom: 4px; font-weight: 600; font-size: 10.5px; letter-spacing: .4px; text-transform: uppercase; color: var(--mono-muted); }
.form-group input, .form-group select, .form-group textarea { width: 100%; height: 36px; padding: 0 10px; border: 1px solid var(--mono-border); border-radius: 6px; font-family: inherit; font-size: 12.5px; background: var(--mono-surface); color: var(--mono-text); box-sizing: border-box; }
.form-group textarea { height: auto; min-height: 60px; padding: 8px 10px; resize: vertical; }
.form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 0 12px; }
.form-row.three { grid-template-columns: 1fr 1fr 1fr; }
.field-hint { font-size: 11px; color: var(--mono-muted); }

.clr-empty { padding: 22px 12px; text-align: center; color: var(--mono-muted); font-size: 12.5px; }
.clr-detail-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px 16px; margin-bottom: 14px; }
.clr-detail-grid .lbl { font-size: 10.5px; font-weight: 600; letter-spacing: .4px; text-transform: uppercase; color: var(--mono-muted); }
.clr-detail-grid .val { font-size: 13px; color: var(--mono-text); }

@media (max-width: 860px) {
    .clr-stats { grid-template-columns: 1fr 1fr; }
    .form-row, .form-row.three { grid-template-columns: 1fr; }
    .clr-detail-grid { grid-template-columns: 1fr 1fr; }
    .clr-search { width: 100%; }
}
</style>

<?php if ($message !== ''): ?>
<div class="alert">
    <span class="mi <?php echo 'mi-' . ($message_type === 'success' ? 'check_circle' : 'error'); ?>"></span>
    <span><?php echo clr_e($message); ?></span>
</div>
<?php endif; ?>

<div class="clr-head">
    <div>
        <h2>Clearance</h2>
        <p>Student &amp; alumni clearing &mdash; certificates, sign-offs and the collection register</p>
    </div>
    <div style="display:flex; gap:8px; flex-wrap:wrap;">
        <?php if ($can_manage): ?>
        <button type="button" class="material-btn primary" onclick="clrOpenNew()">
            <span class="mi mi-add"></span> New Clearance
        </button>
        <button type="button" class="material-btn" onclick="clrOpenCollection()">
            <span class="mi mi-workspace_premium"></span> Record Certificate
        </button>
        <?php endif; ?>
    </div>
</div>

<div class="clr-stats">
    <div class="clr-stat">
        <div class="clr-stat-icon"><span class="mi mi-assignment_turned_in"></span></div>
        <div><b><?php echo $stat_total; ?></b><span>Total clearances</span></div>
    </div>
    <div class="clr-stat">
        <div class="clr-stat-icon"><span class="mi mi-schedule"></span></div>
        <div><b><?php echo $stat_pending; ?></b><span>Pending</span></div>
    </div>
    <div class="clr-stat">
        <div class="clr-stat-icon"><span class="mi mi-verified"></span></div>
        <div><b><?php echo $stat_cleared; ?></b><span>Cleared</span></div>
    </div>
    <div class="clr-stat">
        <div class="clr-stat-icon"><span class="mi mi-workspace_premium"></span></div>
        <div><b><?php echo $stat_collected; ?></b><span>Certificates issued</span></div>
    </div>
</div>

<div class="clr-tabs">
    <button type="button" class="clr-tab <?php echo $activeTab === 'clearances' ? 'active' : ''; ?>" onclick="clrTab('clearances', this)">
        <span class="mi mi-assignment_turned_in"></span> Clearances
    </button>
    <button type="button" class="clr-tab <?php echo $activeTab === 'alumni' ? 'active' : ''; ?>" onclick="clrTab('alumni', this)">
        <span class="mi mi-workspace_premium"></span> Alumni &amp; Certificates
    </button>
    <button type="button" class="clr-tab <?php echo $activeTab === 'templates' ? 'active' : ''; ?>" onclick="clrTab('templates', this)">
        <span class="mi mi-description"></span> Templates
    </button>
</div>

<!-- ============================ CLEARANCES ============================ -->
<div id="clearances-panel" class="clr-panel <?php echo $activeTab === 'clearances' ? 'active' : ''; ?>">

<?php if ($manage): ?>
    <div class="card">
        <div class="card-header">
            <div>
                <h3 class="card-title"><?php echo clr_e($manage['student_name']); ?>
                    <span class="badge <?php echo clearance_status_class($manage['status']); ?>"><?php echo clr_e(clearance_statuses()[$manage['status']] ?? $manage['status']); ?></span>
                </h3>
                <div class="card-sub"><?php echo clr_e(clearance_type_label($manage['clearance_type'])); ?> &middot; opened <?php echo clr_e(date('d M Y', strtotime($manage['request_date']))); ?></div>
            </div>
            <div style="display:flex; gap:8px; flex-wrap:wrap;">
                <a class="mbtn ghost" href="clearance_print?id=<?php echo (int)$manage['id']; ?>" target="_blank"><span class="mi mi-print"></span> Print Clearance Form</a>
                <a class="mbtn ghost" href="clearance_certificate_print?id=<?php echo (int)$manage['id']; ?>&type=school_leaving" target="_blank"><span class="mi mi-school"></span> Leaving Certificate</a>
                <a class="mbtn ghost" href="clearance_certificate_print?id=<?php echo (int)$manage['id']; ?>&type=good_conduct" target="_blank"><span class="mi mi-verified_user"></span> Good Conduct</a>
                <?php if ($manage['status'] === 'cleared' && $can_manage): ?>
                <button type="button" class="mbtn ghost"
                    onclick="clrOpenCollectionFor('<?php echo clr_e($manage['student_name']); ?>', '<?php echo clr_e($manage['admission_number'] ?? ''); ?>', <?php echo (int)$manage['id']; ?>)">
                    <span class="mi mi-workspace_premium"></span> Record Certificate
                </button>
                <?php endif; ?>
                <a class="mbtn ghost" href="clearance?tab=clearances"><span class="mi mi-close"></span> Close</a>
            </div>
        </div>
        <div class="modal-body">
            <div class="clr-detail-grid">
                <div><div class="lbl">Admission No.</div><div class="val"><?php echo clr_e($manage['admission_number'] ?: '-'); ?></div></div>
                <div><div class="lbl">UPI / ULI</div><div class="val"><?php echo clr_e($manage['upi_number'] ?: '-'); ?></div></div>
                <div><div class="lbl">Class</div><div class="val"><?php echo clr_e($manage['class_name'] ?: '-'); ?></div></div>
                <div><div class="lbl">Reason</div><div class="val"><?php echo clr_e($manage['reason'] ?: '-'); ?></div></div>
                <div><div class="lbl">Destination</div><div class="val"><?php echo clr_e($manage['destination'] ?: '-'); ?></div></div>
                <div><div class="lbl">Parent phone</div><div class="val"><?php echo clr_e($manage['parent_phone'] ?: '-'); ?></div></div>
            </div>

            <?php if ($can_manage): ?>
            <div style="display:flex; gap:8px; flex-wrap:wrap; margin-bottom:14px; border-bottom:1px solid var(--mono-border); padding-bottom:14px;">
                <?php if ($manage['status'] !== 'cleared'): ?>
                <form method="POST" onsubmit="return true;" style="display:inline;">
                    <input type="hidden" name="action" value="mark_cleared">
                    <input type="hidden" name="id" value="<?php echo (int)$manage['id']; ?>">
                    <button type="submit" class="mbtn primary"><span class="mi mi-verified"></span> Mark as Cleared &amp; SMS Parent</button>
                </form>
                <?php else: ?>
                <form method="POST" style="display:inline;">
                    <input type="hidden" name="action" value="reopen_clearance">
                    <input type="hidden" name="id" value="<?php echo (int)$manage['id']; ?>">
                    <input type="hidden" name="back_manage" value="<?php echo (int)$manage['id']; ?>">
                    <button type="submit" class="mbtn ghost"><span class="mi mi-refresh"></span> Re-open</button>
                </form>
                <span class="badge clr-badge-ok" style="align-self:center;">Cleared <?php echo $manage['cleared_date'] ? clr_e(date('d M Y', strtotime($manage['cleared_date']))) : ''; ?><?php echo $manage['sms_sent'] ? ' &middot; SMS sent' : ''; ?></span>
                <?php endif; ?>
                <?php if ($manage['status'] !== 'rejected'): ?>
                <form method="POST" style="display:inline;">
                    <input type="hidden" name="action" value="reject_clearance">
                    <input type="hidden" name="id" value="<?php echo (int)$manage['id']; ?>">
                    <input type="hidden" name="back_manage" value="<?php echo (int)$manage['id']; ?>">
                    <button type="submit" class="mbtn ghost"><span class="mi mi-close"></span> Reject</button>
                </form>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <h4 class="card-title" style="margin-bottom:8px;">Department sign-offs</h4>
            <div class="table-container">
                <table class="data-table">
                    <thead>
                        <tr><th>Department</th><th>Status</th><th>Remarks</th><th>Signed</th><th style="width:150px;">Action</th></tr>
                    </thead>
                    <tbody>
                        <?php if (empty($manage_deps)): ?>
                        <tr><td colspan="5">No departments configured.</td></tr>
                        <?php else: foreach ($manage_deps as $dep): ?>
                        <tr>
                            <td><?php echo clr_e($dep['department']); ?></td>
                            <td>
                                <?php if ($dep['status'] === 'cleared'): ?>
                                <span class="badge clr-badge-ok">Cleared</span>
                                <?php else: ?>
                                <span class="badge clr-badge-wait">Pending</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo clr_e($dep['remarks'] ?: '-'); ?></td>
                            <td><?php echo $dep['cleared_at'] ? clr_e(date('d M Y', strtotime($dep['cleared_at']))) : '-'; ?></td>
                            <td>
                                <?php if ($can_manage && $dep['status'] !== 'cleared'): ?>
                                <form method="POST" style="display:flex; gap:6px; align-items:center;">
                                    <input type="hidden" name="action" value="clear_department">
                                    <input type="hidden" name="dep_id" value="<?php echo (int)$dep['id']; ?>">
                                    <input type="hidden" name="clearance_id" value="<?php echo (int)$manage['id']; ?>">
                                    <input type="text" name="remarks" placeholder="Remarks" style="height:30px; padding:0 8px; border:1px solid var(--mono-border); border-radius:6px; background:var(--mono-surface); color:var(--mono-text); font-family:inherit; font-size:12px; width:110px;">
                                    <button type="submit" class="action-btn" title="Sign off"><span class="mi mi-done_all"></span></button>
                                </form>
                                <?php elseif ($can_manage): ?>
                                <form method="POST" style="display:inline;">
                                    <input type="hidden" name="action" value="reopen_department">
                                    <input type="hidden" name="dep_id" value="<?php echo (int)$dep['id']; ?>">
                                    <input type="hidden" name="clearance_id" value="<?php echo (int)$manage['id']; ?>">
                                    <button type="submit" class="action-btn" title="Re-open"><span class="mi mi-refresh"></span></button>
                                </form>
                                <?php else: ?>
                                <span class="card-sub">&mdash;</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?php endif; ?>

    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Clearance records</h3>
            <form method="GET" class="clr-search">
                <input type="hidden" name="tab" value="clearances">
                <span class="mi mi-search"></span>
                <input type="text" name="cq" value="<?php echo clr_e($cq); ?>" placeholder="Search name, admission no...">
            </form>
        </div>
        <div class="table-container">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Student</th><th>Admission</th><th>Class</th><th>Type</th>
                        <th>Departments</th><th>Status</th><th>Opened</th><th style="width:170px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($clearances)): ?>
                    <tr><td colspan="8">No clearance records yet.</td></tr>
                    <?php else: foreach ($clearances as $c):
                        $dc = $dep_counts[(int)$c['id']] ?? ['total' => 0, 'done' => 0];
                        $pct = $dc['total'] > 0 ? round($dc['done'] / $dc['total'] * 100) : 0; ?>
                    <tr>
                        <td><?php echo clr_e($c['student_name']); ?></td>
                        <td><?php echo clr_e($c['admission_number'] ?: '-'); ?></td>
                        <td><?php echo clr_e($c['class_name'] ?: '-'); ?></td>
                        <td><?php echo clr_e(clearance_type_label($c['clearance_type'])); ?></td>
                        <td>
                            <span class="clr-progress">
                                <span class="bar"><span style="width:<?php echo $pct; ?>%;"></span></span>
                                <?php echo $dc['done']; ?>/<?php echo $dc['total']; ?>
                            </span>
                        </td>
                        <td><span class="badge <?php echo clearance_status_class($c['status']); ?>"><?php echo clr_e(clearance_statuses()[$c['status']] ?? $c['status']); ?></span></td>
                        <td><?php echo clr_e(date('d M Y', strtotime($c['request_date']))); ?></td>
                        <td>
                            <a class="action-btn" title="Manage" href="clearance?tab=clearances&manage=<?php echo (int)$c['id']; ?>"><span class="mi mi-edit_note"></span></a>
                            <a class="action-btn" title="Print clearance form" target="_blank" href="clearance_print?id=<?php echo (int)$c['id']; ?>"><span class="mi mi-print"></span></a>
                            <?php if ($can_manage): ?>
                            <button type="button" class="action-btn" title="Delete"
                                onclick="clrConfirmDelete(<?php echo (int)$c['id']; ?>, '<?php echo clr_e($c['student_name']); ?>')"><span class="mi mi-delete"></span></button>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- ============================ ALUMNI ============================ -->
<div id="alumni-panel" class="clr-panel <?php echo $activeTab === 'alumni' ? 'active' : ''; ?>">
    <div class="card">
        <div class="card-header">
            <div>
                <h3 class="card-title">Alumni (Graduated students)</h3>
                <div class="card-sub"><?php echo count($alumni); ?> alumnus<?php echo count($alumni) === 1 ? '' : 'i'; ?> on record.</div>
            </div>
            <form method="GET" class="clr-search">
                <input type="hidden" name="tab" value="alumni">
                <span class="mi mi-search"></span>
                <input type="text" name="alq" value="<?php echo clr_e($alq); ?>" placeholder="Search name, admission no, UPI...">
            </form>
        </div>
        <div class="table-container">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Alumnus</th><th>Admission No.</th><th>UPI / ULI</th><th>Last class</th>
                        <th>Certificates collected</th><th style="width:150px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($alumni)): ?>
                    <tr><td colspan="6">No graduated students found. Promote a final-grade class to alumni from CBC Grades &amp; Streams.</td></tr>
                    <?php else: foreach ($alumni as $al): ?>
                    <?php $adm = trim((string)($al['admission_number'] ?? '')); $full = trim($al['first_name'] . ' ' . $al['last_name']); ?>
                    <tr>
                        <td><?php echo clr_e($full); ?></td>
                        <td><?php echo clr_e($adm ?: '-'); ?></td>
                        <td><?php echo clr_e($al['upi_number'] ?: '-'); ?></td>
                        <td><?php echo clr_e($al['class_name'] ?: '-'); ?></td>
                        <td><?php echo isset($collected_by_adm[$adm]) ? (int)$collected_by_adm[$adm] : 0; ?></td>
                        <td>
                            <?php if ($can_manage): ?>
                            <button type="button" class="mbtn ghost" title="New clearance for this alumnus"
                                onclick="clrOpenNewFor('<?php echo clr_e($full); ?>', '<?php echo clr_e($adm); ?>')">
                                <span class="mi mi-assignment_turned_in"></span> Clearance
                            </button>
                            <button type="button" class="action-btn" title="Record certificate collected"
                                onclick="clrOpenCollectionFor('<?php echo clr_e($full); ?>', '<?php echo clr_e($adm); ?>', 0)">
                                <span class="mi mi-workspace_premium"></span>
                            </button>
                            <?php else: ?>
                            <span class="card-sub">&mdash;</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <div>
                <h3 class="card-title">Certificates collected</h3>
                <div class="card-sub">The hard-copy list carries a signature line for the collector.</div>
            </div>
            <div style="display:flex; gap:8px; flex-wrap:wrap;">
                <a class="mbtn ghost" target="_blank" href="clearance_collections_print"><span class="mi mi-print"></span> Print list</a>
                <?php if ($can_manage): ?>
                <button type="button" class="material-btn primary" onclick="clrOpenCollection()"><span class="mi mi-add"></span> Record Certificate</button>
                <?php endif; ?>
            </div>
        </div>
        <div class="card-header" style="border-top:none;">
            <form method="GET" class="clr-search">
                <input type="hidden" name="tab" value="alumni">
                <span class="mi mi-search"></span>
                <input type="text" name="aq" value="<?php echo clr_e($aq); ?>" placeholder="Search name, admission no, collector...">
            </form>
        </div>
        <div class="table-container">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Date</th><th>Student / Alumnus</th><th>Admission</th><th>Certificate</th>
                        <th>Copies</th><th>Collected by</th><th>Signature</th><th style="width:70px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($collections)): ?>
                    <tr><td colspan="8">No certificates recorded yet.</td></tr>
                    <?php else: foreach ($collections as $col): ?>
                    <tr>
                        <td><?php echo clr_e(date('d M Y', strtotime($col['collected_date']))); ?></td>
                        <td><?php echo clr_e($col['student_name']); ?></td>
                        <td><?php echo clr_e($col['admission_number'] ?: '-'); ?></td>
                        <td><?php echo clr_e(clearance_certificate_label($col['certificate_type'])); ?></td>
                        <td><?php echo (int)$col['copies']; ?></td>
                        <td><?php echo clr_e($col['collected_by'] ?: '-'); ?></td>
                        <td><?php echo clr_e($col['signature'] ?: '-'); ?></td>
                        <td>
                            <?php if ($can_manage): ?>
                            <button type="button" class="action-btn" title="Delete"
                                onclick="clrConfirmDeleteCollection(<?php echo (int)$col['id']; ?>)"><span class="mi mi-delete"></span></button>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- ============================ TEMPLATES ============================ -->
<div id="templates-panel" class="clr-panel <?php echo $activeTab === 'templates' ? 'active' : ''; ?>">
    <div class="card">
        <div class="card-header">
            <div>
                <h3 class="card-title">System clearance form (built-in)</h3>
                <div class="card-sub">A ready-made clearance form that lists every school department with sign-off and signature lines. Print blank copies for manual use, or upload the school's own form below.</div>
            </div>
            <div style="display:flex; gap:8px; flex-wrap:wrap;">
                <a class="mbtn ghost" target="_blank" href="clearance_print?blank=1"><span class="mi mi-print"></span> Print blank form</a>
                <a class="mbtn ghost" target="_blank" href="clearance_print?blank=1&amp;auto=1"><span class="mi mi-description"></span> Open &amp; print</a>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <div>
                <h3 class="card-title">Custom certificate forms</h3>
                <div class="card-sub">Upload the school's own form; the active one is used when printing that certificate.</div>
            </div>
            <?php if ($can_manage): ?>
            <button type="button" class="material-btn primary" onclick="openModal('templateModal')"><span class="mi mi-add"></span> Upload form</button>
            <?php endif; ?>
        </div>
        <div class="table-container">
            <table class="data-table">
                <thead>
                    <tr><th>Certificate</th><th>Form name</th><th>File</th><th>Status</th><th style="width:180px;">Actions</th></tr>
                </thead>
                <tbody>
                    <?php if (empty($templates)): ?>
                    <tr><td colspan="5">No custom forms uploaded &mdash; the system-generated form is used.</td></tr>
                    <?php else: foreach ($templates as $t): ?>
                    <tr>
                        <td><?php echo clr_e(clearance_certificate_label($t['certificate_type'])); ?></td>
                        <td><?php echo clr_e($t['form_name'] ?: '-'); ?></td>
                        <td><a class="mbtn ghost" target="_blank" href="<?php echo clr_e($t['file_path']); ?>"><span class="mi mi-description"></span> Open</a></td>
                        <td>
                            <?php if (!empty($t['is_active'])): ?>
                            <span class="badge clr-badge-ok">Active</span>
                            <?php else: ?>
                            <span class="badge clr-badge-wait">Inactive</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($can_manage && empty($t['is_active'])): ?>
                            <form method="POST" style="display:inline;">
                                <input type="hidden" name="action" value="activate_template">
                                <input type="hidden" name="id" value="<?php echo (int)$t['id']; ?>">
                                <button type="submit" class="action-btn" title="Set active"><span class="mi mi-done_all"></span></button>
                            </form>
                            <?php endif; ?>
                            <?php if ($can_manage): ?>
                            <button type="button" class="action-btn" title="Delete"
                                onclick="clrConfirmDeleteTemplate(<?php echo (int)$t['id']; ?>)"><span class="mi mi-delete"></span></button>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- ============================ MODALS ============================ -->
<?php if ($can_manage): ?>
<div id="newModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title">New Clearance</h3>
            <button type="button" class="close-btn" onclick="closeModal('newModal')"><span class="mi mi-close"></span></button>
        </div>
        <form method="POST">
            <div class="modal-body">
                <input type="hidden" name="action" value="create_clearance">
                <div class="form-group">
                    <label for="clrStudentSel">Student (or leave blank for an alumnus)</label>
                    <select id="clrStudentSel" name="student_id" onchange="clrFillStudent(this)">
                        <option value="">— Not in the list / enter manually below —</option>
                        <?php foreach ($students as $s):
                            $phone = $student_phones[(int)$s['id']] ?? ''; ?>
                        <option value="<?php echo (int)$s['id']; ?>"
                            data-name="<?php echo clr_e(trim($s['first_name'] . ' ' . $s['last_name'])); ?>"
                            data-adm="<?php echo clr_e($s['admission_number'] ?? ''); ?>"
                            data-upi="<?php echo clr_e($s['upi_number'] ?? ''); ?>"
                            data-cls="<?php echo clr_e($s['class_name'] ?? ''); ?>"
                            data-phone="<?php echo clr_e($phone); ?>">
                            <?php echo clr_e(trim($s['first_name'] . ' ' . $s['last_name']) . ($s['admission_number'] ? ' (' . $s['admission_number'] . ')' : '')); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="clrName">Student / alumnus name *</label>
                    <input type="text" name="student_name" id="clrName" required>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="clrAdm">Admission number</label>
                        <input type="text" name="admission_number" id="clrAdm">
                    </div>
                    <div class="form-group">
                        <label for="clrUpi">UPI / ULI number</label>
                        <input type="text" name="upi_number" id="clrUpi">
                    </div>
                </div>
                <div class="form-row three">
                    <div class="form-group">
                        <label for="clrClass">Class</label>
                        <input type="text" name="class_name" id="clrClass">
                    </div>
                    <div class="form-group">
                        <label for="clrType">Type *</label>
                        <select name="clearance_type" id="clrType">
                            <?php foreach (clearance_types() as $k => $label): ?>
                            <option value="<?php echo clr_e($k); ?>"><?php echo clr_e($label); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="clrDate">Request date</label>
                        <input type="date" name="request_date" id="clrDate" value="<?php echo clr_e(date('Y-m-d')); ?>">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="clrReason">Reason</label>
                        <input type="text" name="reason" id="clrReason" placeholder="e.g., Relocating, completed Grade 9">
                    </div>
                    <div class="form-group">
                        <label for="clrDest">Transfer destination</label>
                        <input type="text" name="destination" id="clrDest" placeholder="School / institution">
                    </div>
                </div>
                <div class="form-group">
                    <label for="clrPhone">Parent phone (for the clearance SMS)</label>
                    <input type="text" name="parent_phone" id="clrPhone" placeholder="e.g., 2547XXXXXXXX">
                    <small class="field-hint">Filled automatically from the student's parent record when available.</small>
                </div>
                <div class="form-group">
                    <label for="clrNotes">Notes</label>
                    <textarea name="notes" id="clrNotes" rows="2"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="mbtn ghost" onclick="closeModal('newModal')">Cancel</button>
                <button type="submit" class="mbtn primary"><span class="mi mi-save"></span> Open Clearance</button>
            </div>
        </form>
    </div>
</div>

<div id="collectionModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title">Record Certificate Collected</h3>
            <button type="button" class="close-btn" onclick="closeModal('collectionModal')"><span class="mi mi-close"></span></button>
        </div>
        <form method="POST">
            <div class="modal-body">
                <input type="hidden" name="action" value="record_collection">
                <input type="hidden" name="back_tab" value="alumni">
                <input type="hidden" name="clearance_id" id="colClearanceId" value="">
                <div class="form-group">
                    <label for="colStudent">Student / alumnus name *</label>
                    <input type="text" name="student_name" id="colStudent" required>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="colAdm">Admission number</label>
                        <input type="text" name="admission_number" id="colAdm">
                    </div>
                    <div class="form-group">
                        <label for="colType">Certificate *</label>
                        <select name="certificate_type" id="colType">
                            <?php foreach (clearance_certificate_types() as $k => $label): ?>
                            <option value="<?php echo clr_e($k); ?>"><?php echo clr_e($label); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="form-row three">
                    <div class="form-group">
                        <label for="colCopies">Copies</label>
                        <input type="number" name="copies" id="colCopies" min="1" value="1">
                    </div>
                    <div class="form-group">
                        <label for="colDate">Date collected</label>
                        <input type="date" name="collected_date" id="colDate" value="<?php echo clr_e(date('Y-m-d')); ?>">
                    </div>
                    <div class="form-group">
                        <label for="colBy">Collected by</label>
                        <input type="text" name="collected_by" id="colBy" placeholder="Name of collector">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="colIdNo">Collector ID number</label>
                        <input type="text" name="collector_id_number" id="colIdNo">
                    </div>
                    <div class="form-group">
                        <label for="colPhone">Collector phone</label>
                        <input type="text" name="collector_phone" id="colPhone">
                    </div>
                </div>
                <div class="form-group">
                    <label for="colSignature">Signature (typed name)</label>
                    <input type="text" name="signature" id="colSignature" placeholder="Collector's signature">
                    <small class="field-hint">The hard-copy print-out also has a blank signature line.</small>
                </div>
                <div class="form-group">
                    <label for="colRemarks">Remarks</label>
                    <input type="text" name="remarks" id="colRemarks">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="mbtn ghost" onclick="closeModal('collectionModal')">Cancel</button>
                <button type="submit" class="mbtn primary"><span class="mi mi-save"></span> Save</button>
            </div>
        </form>
    </div>
</div>

<div id="templateModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title">Upload Custom Form</h3>
            <button type="button" class="close-btn" onclick="closeModal('templateModal')"><span class="mi mi-close"></span></button>
        </div>
        <form method="POST" enctype="multipart/form-data">
            <div class="modal-body">
                <input type="hidden" name="action" value="upload_template">
                <input type="hidden" name="back_tab" value="templates">
                <div class="form-group">
                    <label for="tplType">Certificate *</label>
                    <select name="certificate_type" id="tplType" required>
                        <?php foreach (clearance_certificate_types() as $k => $label): ?>
                        <option value="<?php echo clr_e($k); ?>"><?php echo clr_e($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="tplName">Form name</label>
                    <input type="text" name="form_name" id="tplName" placeholder="e.g., Official Clearance Form 2026">
                </div>
                <div class="form-group">
                    <label for="tplFile">Form file * (PDF, JPG, PNG, DOC, DOCX)</label>
                    <input type="file" name="form_file" id="tplFile" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx" required>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="mbtn ghost" onclick="closeModal('templateModal')">Cancel</button>
                <button type="submit" class="mbtn primary"><span class="mi mi-save"></span> Upload</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<form id="clrActionForm" method="POST" style="display:none;">
    <input type="hidden" name="action" id="clrActionName">
    <input type="hidden" name="id" id="clrActionId">
    <input type="hidden" name="back_tab" id="clrActionTab" value="alumni">
</form>

<script>
function clrTab(name, btn) {
    document.querySelectorAll('.clr-panel').forEach(function (p) { p.classList.remove('active'); });
    document.querySelectorAll('.clr-tab').forEach(function (b) { b.classList.remove('active'); });
    var panel = document.getElementById(name + '-panel');
    if (panel) panel.classList.add('active');
    if (btn) btn.classList.add('active');
    history.replaceState(null, '', '?tab=' + name);
}

function openModal(id) { document.getElementById(id).classList.add('show'); }
function closeModal(id) { document.getElementById(id).classList.remove('show'); }

function clrFillStudent(sel) {
    var opt = sel.options[sel.selectedIndex];
    if (!opt || !opt.value) { return; }
    document.getElementById('clrName').value = opt.getAttribute('data-name') || '';
    document.getElementById('clrAdm').value = opt.getAttribute('data-adm') || '';
    document.getElementById('clrUpi').value = opt.getAttribute('data-upi') || '';
    document.getElementById('clrClass').value = opt.getAttribute('data-cls') || '';
    document.getElementById('clrPhone').value = opt.getAttribute('data-phone') || '';
}

function clrOpenNew() {
    var form = document.querySelector('#newModal form');
    if (form) { form.reset(); }
    var d = document.getElementById('clrDate');
    if (d) { d.value = '<?php echo clr_e(date('Y-m-d')); ?>'; }
    openModal('newModal');
}

function clrOpenNewFor(name, adm) {
    clrOpenNew();
    var n = document.getElementById('clrName');
    if (n) { n.value = name || ''; }
    var a = document.getElementById('clrAdm');
    if (a) { a.value = adm || ''; }
    var t = document.getElementById('clrType');
    if (t) { t.value = 'alumni'; }
}

function clrOpenCollection() {
    var form = document.querySelector('#collectionModal form');
    if (form) { form.reset(); }
    var d = document.getElementById('colDate');
    if (d) { d.value = '<?php echo clr_e(date('Y-m-d')); ?>'; }
    openModal('collectionModal');
}

function clrOpenCollectionFor(name, adm, id) {
    clrOpenCollection();
    var s = document.getElementById('colStudent');
    if (s) { s.value = name || ''; }
    var a = document.getElementById('colAdm');
    if (a) { a.value = adm || ''; }
    var cid = document.getElementById('colClearanceId');
    if (cid) { cid.value = id || ''; }
}

function clrConfirmDelete(id, name) {
    if (!confirm('Delete the clearance record for "' + name + '"? This cannot be undone.')) { return; }
    document.getElementById('clrActionName').value = 'delete_clearance';
    document.getElementById('clrActionId').value = id;
    document.getElementById('clrActionTab').value = 'clearances';
    document.getElementById('clrActionForm').submit();
}

function clrConfirmDeleteCollection(id) {
    if (!confirm('Delete this certificate record? This cannot be undone.')) { return; }
    document.getElementById('clrActionName').value = 'delete_collection';
    document.getElementById('clrActionId').value = id;
    document.getElementById('clrActionTab').value = 'alumni';
    document.getElementById('clrActionForm').submit();
}

function clrConfirmDeleteTemplate(id) {
    if (!confirm('Delete this uploaded form?')) { return; }
    document.getElementById('clrActionName').value = 'delete_template';
    document.getElementById('clrActionId').value = id;
    document.getElementById('clrActionTab').value = 'templates';
    document.getElementById('clrActionForm').submit();
}

document.addEventListener('click', function (event) {
    if (event.target.classList && event.target.classList.contains('modal')) {
        event.target.classList.remove('show');
    }
});
</script>

<?php include 'includes/footer.php'; ?>
