<?php
/**
 * Exam Results - Approval Workspace
 * ---------------------------------------------------------------------------
 * The class teacher of a class, the secretary (or a role holding the
 * "exams.approve_results" permission) and the super admin review the mark
 * sheets teachers have submitted. Approving a sheet is what pushes the marks
 * into the live results and recalculates the exam positions.
 */
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';
require_once 'includes/results_workflow.php';

requireLogin();

$db = (new Database())->connect();
rw_ensure_tables($db);

$user_id = (int)$_SESSION['user_id'];
$role    = (string)($_SESSION['role'] ?? '');
$scope   = rw_reviewer_scope($db, $user_id, $role);

// Only class teachers / secretary / super admin may open this workspace.
if ($scope === false) {
    redirect(sms_home_for_session());
}

$reviewer_name = (string)($_SESSION['full_name'] ?? 'Reviewer');
$view_id = isset($_GET['view']) ? (int)$_GET['view'] : 0;

// ---- Review decisions (POST -> redirect) -----------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $submission_id = (int)($_POST['submission_id'] ?? 0);
    $submission = rw_submission_get($db, $submission_id);

    if (!$submission || !rw_can_review_submission($db, $submission, $user_id, $role, $scope)) {
        $_SESSION['ra_flash'] = ['type' => 'error', 'msg' => 'You are not allowed to review that mark sheet.'];
    } elseif ($_POST['action'] === 'approve') {
        $res = rw_approve_submission($db, $submission_id, $user_id, $reviewer_name);
        $_SESSION['ra_flash'] = $res['ok']
            ? ['type' => 'success', 'msg' => 'Mark sheet approved. ' . (int)($res['pushed'] ?? 0) . ' marks were processed into the results.']
            : ['type' => 'error', 'msg' => (string)$res['error']];
    } elseif ($_POST['action'] === 'reject') {
        $res = rw_reject_submission($db, $submission_id, $user_id, $reviewer_name, (string)($_POST['review_note'] ?? ''));
        $_SESSION['ra_flash'] = $res['ok']
            ? ['type' => 'success', 'msg' => 'Mark sheet returned to the teacher for correction.']
            : ['type' => 'error', 'msg' => (string)$res['error']];
    }

    header('Location: result_approvals' . ($view_id ? '?view=' . $view_id : ''));
    exit;
}

// ---- Flash ------------------------------------------------------------------
$message = '';
$message_type = '';
if (!empty($_SESSION['ra_flash'])) {
    $message = (string)$_SESSION['ra_flash']['msg'];
    $message_type = (string)$_SESSION['ra_flash']['type'];
    unset($_SESSION['ra_flash']);
}

// ---- Filters ----------------------------------------------------------------
$status_filter = (string)($_GET['status'] ?? 'pending');
if (!in_array($status_filter, ['pending', 'draft', 'approved', 'rejected', 'all'], true)) {
    $status_filter = 'pending';
}
$exam_filter  = isset($_GET['exam_id']) ? (int)$_GET['exam_id'] : 0;
$class_filter = isset($_GET['class_id']) ? (int)$_GET['class_id'] : 0;
$search       = trim((string)($_GET['q'] ?? ''));

$filters = ['status' => $status_filter, 'search' => $search];
if ($exam_filter > 0)  { $filters['exam_id'] = $exam_filter; }
if ($class_filter > 0) { $filters['class_id'] = $class_filter; }
if (is_array($scope))  { $filters['class_ids'] = $scope; }

$submissions = rw_submissions($db, $filters, 300);
$counts = rw_submission_counts($db, is_array($scope) ? $scope : null, $exam_filter);

// Filters dropdown data (restricted to the reviewer's scope where relevant).
$exams = [];
try {
    $exams = $db->query("
        SELECT DISTINCT e.id, e.exam_name, g.grade_name, ay.year_name AS academic_year
        FROM exams_new e
        JOIN cbc_grades g ON g.id = e.grade_id
        JOIN academic_years ay ON ay.id = e.academic_year_id
        ORDER BY e.created_at DESC
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $exams = [];
}

$scope_classes = [];
try {
    if (is_array($scope)) {
        if ($scope) {
            $ph = implode(',', array_fill(0, count($scope), '?'));
            $stmt = $db->prepare("SELECT id, class_name FROM classes WHERE id IN ($ph) ORDER BY class_name");
            $stmt->execute($scope);
            $scope_classes = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
    } else {
        $scope_classes = $db->query("SELECT id, class_name FROM classes ORDER BY class_name")->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Throwable $e) {
    $scope_classes = [];
}

// ---- Detail sheet -----------------------------------------------------------
$detail = null;
$detail_marks = [];
$detail_can_review = false;
if ($view_id > 0) {
    $detail = rw_submission_get($db, $view_id);
    if ($detail && rw_can_review_submission($db, $detail, $user_id, $role, $scope)) {
        $detail_can_review = in_array((string)$detail['status'], ['draft', 'pending'], true);
        $detail_marks = rw_submission_marks($db, $view_id);
    } else {
        $detail = null;
    }
}

$page_title = 'Result Approvals';
$page_subtitle = 'Review the mark sheets teachers have submitted';
$current_page = 'result_approvals';

// Header differs by portal.
$is_teacher_portal = ($role === 'teacher');
if ($is_teacher_portal) {
    include 'includes/teacher_material_header.php';
} else {
    include 'includes/header.php';
}
?>

<style>
.ra-wrap { padding: 24px; width: 100%; max-width: none; margin: 0; box-sizing: border-box; }
.ra-title { font-size: 24px; font-weight: 600; margin: 0 0 4px 0; color: var(--mono-text, #202124); }
.ra-sub { font-size: 14px; color: var(--mono-muted, #5f6368); margin: 0 0 22px 0; }

.ra-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 14px; margin-bottom: 22px; }
.ra-stat { background: var(--mono-surface, #fff); border: 1px solid var(--mono-border, #ececec); border-radius: 14px; padding: 16px 18px; box-shadow: 0 1px 6px rgba(0,0,0,0.04); }
.ra-stat .lbl { font-size: 12px; color: var(--mono-muted, #5f6368); text-transform: uppercase; letter-spacing: .4px; margin-bottom: 6px; }
.ra-stat .val { font-size: 26px; font-weight: 700; color: var(--mono-text, #202124); line-height: 1; }
.ra-stat.pending .val { color: #b26a00; }
.ra-stat.approved .val { color: #1b7f3b; }
.ra-stat.rejected .val { color: #c62828; }
.ra-stat.draft .val { color: var(--mono-muted, #5f6368); }

.ra-card { background: var(--mono-surface, #fff); border: 1px solid var(--mono-border, #ececec); border-radius: 14px; box-shadow: 0 1px 6px rgba(0,0,0,0.04); overflow: hidden; margin-bottom: 22px; }
.ra-card-head { padding: 16px 20px; border-bottom: 1px solid var(--mono-border, #eef0f2); display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; }
.ra-card-head h2 { font-size: 16px; font-weight: 600; margin: 0; color: var(--mono-text, #202124); }

.ra-filters { display: flex; gap: 12px; flex-wrap: wrap; align-items: flex-end; padding: 16px 20px; border-bottom: 1px solid var(--mono-border, #eef0f2); background: var(--mono-surface-2, #fbfbfd); }
.ra-fg { display: flex; flex-direction: column; gap: 6px; }
.ra-fg label { font-size: 12px; color: var(--mono-muted, #5f6368); font-weight: 500; }
.ra-fg select, .ra-fg input { padding: 8px 10px; border: 1px solid var(--mono-border, #dadce0); border-radius: 8px; font-size: 13px; background: var(--mono-surface, #fff); color: var(--mono-text, #202124); }
.ra-btn { display: inline-flex; align-items: center; gap: 7px; padding: 9px 16px; border-radius: 9px; font-size: 13px; font-weight: 600; cursor: pointer; border: 1px solid transparent; text-decoration: none; }
.ra-btn .mi { font-size: 17px; }
.ra-btn-primary { background: var(--mono-solid, #111111); color: var(--mono-on-solid, #ffffff); }
.ra-btn-primary:hover { background: var(--mono-text-2, #4a4a4a); color: var(--mono-surface, #ffffff); }
.ra-btn-ghost { background: var(--mono-surface, #fff); color: var(--mono-muted, #5f6368); border-color: var(--mono-border, #dadce0); }
.ra-btn-ghost:hover { background: var(--mono-hover, #f1f3f4); color: var(--mono-text, #202124); }
.ra-btn-approve { background: var(--mono-solid, #111111); color: var(--mono-on-solid, #ffffff); }
.ra-btn-approve:hover { background: var(--mono-text-2, #4a4a4a); color: var(--mono-surface, #ffffff); }
.ra-btn-return { background: transparent; color: var(--mono-text, #202124); border-color: var(--mono-border-strong, #111111); }
.ra-btn-return:hover { background: var(--mono-hover, #f1f3f4); color: var(--mono-text, #202124); }

table.ra-table { width: 100%; border-collapse: collapse; }
table.ra-table th { padding: 11px 16px; text-align: left; font-size: 11.5px; font-weight: 600; color: var(--mono-muted, #5f6368); background: var(--mono-surface-2, #f8f9fa); border-bottom: 1px solid var(--mono-border, #e6e8eb); text-transform: uppercase; letter-spacing: .3px; }
table.ra-table td { padding: 13px 16px; border-bottom: 1px solid var(--mono-border, #eef0f2); font-size: 13.5px; color: var(--mono-text, #202124); vertical-align: middle; }
table.ra-table tr:hover td { background: var(--mono-hover, #fafbff); }

.pill { display: inline-flex; align-items: center; gap: 6px; padding: 4px 12px; border-radius: 999px; font-size: 12px; font-weight: 600; }
.pill .mi { font-size: 15px; }

.ra-empty { padding: 54px 20px; text-align: center; color: var(--mono-muted, #5f6368); }
.ra-empty .mi { font-size: 56px; color: var(--mono-border, #dadce0); display: block; margin-bottom: 12px; }
.ra-empty h3 { margin: 0 0 6px; font-size: 16px; color: var(--mono-text, #202124); }

.ra-flash { padding: 13px 16px; border-radius: 10px; margin-bottom: 20px; display: flex; align-items: center; gap: 10px; font-size: 14px; }
.ra-flash.success { background: #e8f5e9; color: #2e7d32; border-left: 4px solid #4caf50; }
.ra-flash.error { background: #ffebee; color: #c62828; border-left: 4px solid #f44336; }

.detail-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 14px; padding: 18px 20px; }
.detail-item .k { font-size: 11.5px; color: var(--mono-muted, #5f6368); text-transform: uppercase; letter-spacing: .3px; margin-bottom: 4px; }
.detail-item .v { font-size: 14px; color: var(--mono-text, #202124); font-weight: 500; }

.review-bar { display: flex; gap: 12px; flex-wrap: wrap; align-items: center; padding: 16px 20px; border-top: 1px solid var(--mono-border, #eef0f2); background: var(--mono-surface-2, #fbfbfd); }
.review-note { flex: 1 1 260px; padding: 10px 12px; border: 1px solid var(--mono-border, #dadce0); border-radius: 9px; font-size: 13px; background: var(--mono-surface, #fff); color: var(--mono-text, #202124); }
@media (max-width: 640px) { .ra-wrap { padding: 14px; } }
</style>

<div class="ra-wrap">
    <h1 class="ra-title">Result Approvals</h1>
    <p class="ra-sub">
        <?php if ($detail): ?>
            Reviewing the submitted mark sheet below.
        <?php else: ?>
            Approve a teacher's mark sheet to process the marks into the live results, or return it with a reason.
        <?php endif; ?>
    </p>

    <?php if ($message): ?>
    <div class="ra-flash <?php echo $message_type === 'success' ? 'success' : 'error'; ?>">
        <span class="mi <?php echo $message_type === 'success' ? 'mi-check_circle' : 'mi-error'; ?>"></span>
        <span><?php echo htmlspecialchars($message); ?></span>
    </div>
    <?php endif; ?>

    <?php if ($detail): ?>
    <?php
        $dmeta = rw_status_meta((string)$detail['status']);
    ?>
    <div class="ra-card">
        <div class="ra-card-head">
            <h2><?php echo htmlspecialchars($detail['subject_name'] . ' - ' . $detail['class_name']); ?></h2>
            <a href="result_approvals" class="ra-btn ra-btn-ghost"><span class="mi mi-arrow_back"></span> Back to queue</a>
        </div>
        <div class="detail-grid">
            <div class="detail-item"><div class="k">Exam</div><div class="v"><?php echo htmlspecialchars($detail['exam_name']); ?></div></div>
            <div class="detail-item"><div class="k">Grade</div><div class="v"><?php echo htmlspecialchars($detail['grade_name']); ?></div></div>
            <div class="detail-item"><div class="k">Teacher</div><div class="v"><?php echo htmlspecialchars($detail['teacher_name'] ?: '—'); ?></div></div>
            <div class="detail-item"><div class="k">Class</div><div class="v"><?php echo htmlspecialchars($detail['class_name']); ?></div></div>
            <div class="detail-item"><div class="k">Marks entered</div><div class="v"><?php echo (int)$detail['marks_count']; ?></div></div>
            <div class="detail-item"><div class="k">Out of</div><div class="v"><?php echo rtrim(rtrim(number_format((float)$detail['total_marks'], 2), '0'), '.'); ?></div></div>
            <div class="detail-item"><div class="k">Submitted</div><div class="v"><?php echo $detail['submitted_at'] ? htmlspecialchars(date('d M Y, H:i', strtotime((string)$detail['submitted_at']))) : '—'; ?></div></div>
            <div class="detail-item"><div class="k">Status</div><div class="v">
                <span class="pill" style="background: <?php echo $dmeta['bg']; ?>; color: <?php echo $dmeta['color']; ?>;">
                    <span class="mi <?php echo $dmeta['icon']; ?>"></span><?php echo htmlspecialchars($dmeta['label']); ?>
                </span>
            </div></div>
            <?php if (!empty($detail['reviewed_by_name'])): ?>
            <div class="detail-item"><div class="k">Reviewed by</div><div class="v"><?php echo htmlspecialchars((string)$detail['reviewed_by_name']); ?></div></div>
            <?php endif; ?>
            <?php if (!empty($detail['review_note'])): ?>
            <div class="detail-item"><div class="k">Review note</div><div class="v"><?php echo htmlspecialchars((string)$detail['review_note']); ?></div></div>
            <?php endif; ?>
        </div>

        <div style="overflow-x:auto;">
            <table class="ra-table">
                <thead>
                    <tr>
                        <th style="width:52px;">#</th>
                        <th>Student</th>
                        <th style="text-align:center;">Marks</th>
                        <th style="text-align:center;">%</th>
                        <th style="text-align:center;">Grade</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $n = 0; foreach ($detail_marks as $m): $n++; ?>
                    <tr>
                        <td><?php echo $n; ?></td>
                        <td>
                            <div style="font-weight:500;"><?php echo htmlspecialchars($m['first_name'] . ' ' . $m['last_name']); ?></div>
                            <div style="font-size:12px;color:var(--mono-muted,#80868b);"><?php echo htmlspecialchars((string)$m['admission_number']); ?></div>
                        </td>
                        <td style="text-align:center;"><?php echo $m['marks_obtained'] !== null ? rtrim(rtrim(number_format((float)$m['marks_obtained'], 2), '0'), '.') : '—'; ?></td>
                        <td style="text-align:center;"><?php echo $m['percentage'] !== null ? rtrim(rtrim(number_format((float)$m['percentage'], 2), '0'), '.') . '%' : '—'; ?></td>
                        <td style="text-align:center;font-weight:600;"><?php echo htmlspecialchars((string)($m['grade'] ?? '—')); ?></td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if (!$detail_marks): ?>
                    <tr><td colspan="5" style="text-align:center;color:var(--mono-muted,#80868b);padding:24px;">No marks on this sheet.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($detail_can_review): ?>
        <div class="review-bar">
            <form method="POST" style="display:contents;">
                <input type="hidden" name="submission_id" value="<?php echo (int)$detail['id']; ?>">
                <input type="text" name="review_note" class="review-note" placeholder="Reason for returning (required only when returning)">
                <button type="submit" name="action" value="reject" class="ra-btn ra-btn-return" onclick="if(!this.form.review_note.value.trim()){alert('Add a short reason so the teacher knows what to correct.');return false;}">
                    <span class="mi mi-history"></span> Return for correction
                </button>
                <button type="submit" name="action" value="approve" class="ra-btn ra-btn-approve" onclick="return confirm('Approve this sheet and process the marks into the results?');">
                    <span class="mi mi-check_circle"></span> Approve &amp; process
                </button>
            </form>
        </div>
        <?php else: ?>
        <div class="review-bar" style="color:var(--mono-muted,#5f6368);font-size:13px;">
            <span class="mi mi-lock" style="font-size:17px;"></span>
            This sheet is <?php echo htmlspecialchars(strtolower($dmeta['label'])); ?> and can no longer be reviewed.
        </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <div class="ra-stats">
        <div class="ra-stat pending"><div class="lbl">Pending</div><div class="val"><?php echo (int)$counts['pending']; ?></div></div>
        <div class="ra-stat draft"><div class="lbl">Drafts</div><div class="val"><?php echo (int)$counts['draft']; ?></div></div>
        <div class="ra-stat approved"><div class="lbl">Approved</div><div class="val"><?php echo (int)$counts['approved']; ?></div></div>
        <div class="ra-stat rejected"><div class="lbl">Returned</div><div class="val"><?php echo (int)$counts['rejected']; ?></div></div>
        <div class="ra-stat"><div class="lbl">Marks awaiting</div><div class="val"><?php echo (int)$counts['marks_pending']; ?></div></div>
    </div>

    <div class="ra-card">
        <div class="ra-card-head">
            <h2>Review Queue</h2>
            <span style="font-size:13px;color:var(--mono-muted,#5f6368);"><?php echo count($submissions); ?> sheet(s)</span>
        </div>

        <form method="GET" class="ra-filters">
            <div class="ra-fg">
                <label>Status</label>
                <select name="status" onchange="this.form.submit()">
                    <option value="pending" <?php echo $status_filter === 'pending' ? 'selected' : ''; ?>>Pending approval</option>
                    <option value="draft" <?php echo $status_filter === 'draft' ? 'selected' : ''; ?>>Drafts</option>
                    <option value="approved" <?php echo $status_filter === 'approved' ? 'selected' : ''; ?>>Approved</option>
                    <option value="rejected" <?php echo $status_filter === 'rejected' ? 'selected' : ''; ?>>Returned</option>
                    <option value="all" <?php echo $status_filter === 'all' ? 'selected' : ''; ?>>All</option>
                </select>
            </div>
            <div class="ra-fg">
                <label>Exam</label>
                <select name="exam_id">
                    <option value="">All exams</option>
                    <?php foreach ($exams as $ex): ?>
                    <option value="<?php echo (int)$ex['id']; ?>" <?php echo $exam_filter == $ex['id'] ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($ex['exam_name'] . ' - ' . $ex['grade_name']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="ra-fg">
                <label>Class</label>
                <select name="class_id">
                    <option value="">All classes</option>
                    <?php foreach ($scope_classes as $cl): ?>
                    <option value="<?php echo (int)$cl['id']; ?>" <?php echo $class_filter == $cl['id'] ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($cl['class_name']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="ra-fg" style="flex:1 1 200px;">
                <label>Search</label>
                <input type="text" name="q" value="<?php echo htmlspecialchars($search); ?>" placeholder="Class, subject or teacher">
            </div>
            <button type="submit" class="ra-btn ra-btn-primary"><span class="mi mi-search"></span> Filter</button>
            <a href="result_approvals" class="ra-btn ra-btn-ghost"><span class="mi mi-refresh"></span> Reset</a>
        </form>

        <?php if (empty($submissions)): ?>
        <div class="ra-empty">
            <span class="mi mi-assignment_turned_in"></span>
            <h3>Nothing in the queue</h3>
            <p>There are no mark sheets matching these filters.</p>
        </div>
        <?php else: ?>
        <div style="overflow-x:auto;">
            <table class="ra-table">
                <thead>
                    <tr>
                        <th>Exam</th>
                        <th>Class</th>
                        <th>Subject</th>
                        <th>Teacher</th>
                        <th style="text-align:center;">Marks</th>
                        <th>Status</th>
                        <th style="text-align:right;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($submissions as $sub):
                        $sm = rw_status_meta((string)$sub['status']);
                    ?>
                    <tr>
                        <td><?php echo htmlspecialchars($sub['exam_name']); ?></td>
                        <td><?php echo htmlspecialchars($sub['class_name']); ?></td>
                        <td><?php echo htmlspecialchars($sub['subject_name']); ?></td>
                        <td><?php echo htmlspecialchars($sub['teacher_name'] ?: '—'); ?></td>
                        <td style="text-align:center;"><?php echo (int)$sub['marks_count']; ?></td>
                        <td>
                            <span class="pill" style="background: <?php echo $sm['bg']; ?>; color: <?php echo $sm['color']; ?>;">
                                <span class="mi <?php echo $sm['icon']; ?>"></span><?php echo htmlspecialchars($sm['label']); ?>
                            </span>
                        </td>
                        <td style="text-align:right;">
                            <a href="result_approvals?view=<?php echo (int)$sub['id']; ?>" class="ra-btn ra-btn-ghost" style="padding:7px 14px;">
                                <span class="mi mi-<?php echo in_array($sub['status'], ['pending','draft'], true) ? 'edit_note' : 'visibility'; ?>"></span>
                                <?php echo in_array($sub['status'], ['pending','draft'], true) ? 'Review' : 'View'; ?>
                            </a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php
if ($role === 'teacher') {
    include 'includes/teacher_bottom_nav.php';
}
?>
