<?php
/**
 * Teacher - Enter Exam Marks (with approval workflow)
 * ---------------------------------------------------------------------------
 * A teacher keys in marks for the subjects and classes they are assigned to.
 * The marks are held as a draft or submitted for approval; they only become
 * live exam results once a class teacher or the secretary approves the sheet.
 */
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';
require_once 'includes/results_workflow.php';

requireLogin();
requireRole('teacher');

$db = (new Database())->connect();
rw_ensure_tables($db);

$teacher = rw_teacher_record_ensure($db, (int)$_SESSION['user_id']);
if (!$teacher) {
    die('Teacher record not found');
}
$teacher_id = (int)$teacher['id'];

// ---- Save / submit a mark sheet (POST -> redirect) --------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_marks') {
    $exam_id    = (int)($_POST['exam_id'] ?? 0);
    $class_id   = (int)($_POST['class_id'] ?? 0);
    $subject_id = (int)($_POST['subject_id'] ?? 0);
    $mode       = (($_POST['mode'] ?? 'draft') === 'submit') ? 'pending' : 'draft';
    $marks      = $_POST['marks'] ?? [];

    // The teacher may only key marks for their own assigned subject + class.
    $allowed = false;
    foreach (rw_teacher_subjects($db, $teacher_id, $class_id, $exam_id) as $s) {
        if ((int)$s['id'] === $subject_id) {
            $allowed = true;
            break;
        }
    }

    if (!$allowed) {
        $_SESSION['grades_flash'] = ['type' => 'error', 'msg' => 'You are not assigned to that subject in this class.'];
    } elseif (count(rw_live_marks($db, $exam_id, $class_id, $subject_id)) > 0
              && !rw_edit_grant($db, $exam_id, $class_id, $subject_id)) {
        // Results already on record stay locked until an administrator allows editing.
        $_SESSION['grades_flash'] = ['type' => 'error', 'msg' => 'These results were already entered. Ask the administrator to allow editing from the Exams page.'];
    } else {
        $result = rw_save_submission($db, $exam_id, $class_id, $subject_id, $teacher_id, is_array($marks) ? $marks : [], $mode);
        if ($result['ok']) {
            $_SESSION['grades_flash'] = [
                'type' => 'success',
                'msg'  => $mode === 'pending'
                    ? 'Submitted for approval. The class teacher or secretary will review these ' . $result['saved'] . ' marks before they are processed.'
                    : 'Draft saved (' . $result['saved'] . ' marks). Keep editing until you are ready to submit for approval.',
            ];
        } else {
            $_SESSION['grades_flash'] = ['type' => 'error', 'msg' => $result['error']];
        }
    }

    header('Location: grades?' . http_build_query(['exam_id' => $exam_id, 'class_id' => $class_id, 'subject_id' => $subject_id]));
    exit;
}

// ---- Flash message ---------------------------------------------------------
$message = '';
$message_type = '';
if (!empty($_SESSION['grades_flash'])) {
    $message = (string)$_SESSION['grades_flash']['msg'];
    $message_type = (string)$_SESSION['grades_flash']['type'];
    unset($_SESSION['grades_flash']);
}

// ---- Filters ---------------------------------------------------------------
$exam_filter    = isset($_GET['exam_id']) ? (int)$_GET['exam_id'] : 0;
$class_filter   = isset($_GET['class_id']) ? (int)$_GET['class_id'] : 0;
$subject_filter = isset($_GET['subject_id']) ? (int)$_GET['subject_id'] : 0;

$exams          = rw_exams_for_teacher($db, $teacher_id);
$teacher_classes = rw_teacher_classes($db, $teacher_id);

// Subjects the teacher teaches in the selected class (for the selected exam).
$subjects = [];
if ($class_filter > 0) {
    $subjects = rw_teacher_subjects($db, $teacher_id, $class_filter, $exam_filter);
}

// Reset an invalid subject selection.
if ($subject_filter > 0) {
    $valid = false;
    foreach ($subjects as $s) {
        if ((int)$s['id'] === $subject_filter) { $valid = true; break; }
    }
    if (!$valid) {
        $subject_filter = 0;
    }
}

// ---- Mark sheet ------------------------------------------------------------
$students = [];
$staged = [];
$live_marks = [];
$display_marks = [];
$edit_grant = null;
$results_locked = false;
$submission = null;
$total_marks = 100.0;
$subject_row = null;
$summary = ['entered' => 0, 'absent' => 0, 'average' => null, 'highest' => null, 'lowest' => null];

if ($exam_filter > 0 && $class_filter > 0 && $subject_filter > 0) {
    foreach ($subjects as $s) {
        if ((int)$s['id'] === $subject_filter) { $subject_row = $s; break; }
    }
    if ($subject_row) {
        $total_marks = rw_exam_subject_total($db, $exam_filter, $subject_filter);
        $submission  = rw_submission_find($db, $exam_filter, $class_filter, $subject_filter, $teacher_id);
        $students    = rw_students_for_class($db, $class_filter);
        $live_marks  = rw_live_marks($db, $exam_filter, $class_filter, $subject_filter);
        $edit_grant  = rw_edit_grant($db, $exam_filter, $class_filter, $subject_filter);

        if ($submission) {
            $staged = rw_submission_marks($db, (int)$submission['id']);
        }

        // The teacher's own sheet wins; otherwise show what is already on record.
        $display_marks = $staged ?: $live_marks;

        // Results that have already been entered stay locked until an
        // administrator allows editing (Exams page -> Key Results).
        $results_locked = !$edit_grant
            && (count($live_marks) > 0 || ($submission && $submission['status'] === 'approved'));

        $values = [];
        foreach ($display_marks as $mark) {
            if (strtoupper((string)($mark['grade'] ?? '')) === 'AB' || (string)($mark['remarks'] ?? '') === 'ABS') {
                $summary['absent']++;
            } elseif ($mark['marks_obtained'] !== null) {
                $summary['entered']++;
                $values[] = (float)$mark['marks_obtained'];
            }
        }
        if ($values) {
            $summary['average'] = round(array_sum($values) / count($values), 1);
            $summary['highest'] = max($values);
            $summary['lowest']  = min($values);
        }
    }
}

// The teacher's own mark sheets, most recent first.
$my_submissions = rw_submissions($db, ['teacher_id' => $teacher_id], 100);

$page_title = 'Enter Exam Marks';
$page_subtitle = 'Key in marks for your subjects, then submit for approval';
include 'includes/teacher_material_header.php';
?>

<style>
.grades-container { padding-bottom: 80px; }

.page-header-section {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    padding: 32px 24px;
    margin: -32px -32px 28px -32px;
    box-shadow: 0 4px 12px rgba(102, 126, 234, 0.2);
}
.page-header { max-width: 1400px; margin: 0 auto; }
.page-header h1 { font-size: 28px; font-weight: 600; color: #fff; margin: 0 0 8px 0; }
.page-header .page-subtitle { font-size: 15px; color: rgba(255,255,255,0.9); margin: 0; }

.filters-card {
    background: #fff; border-radius: 16px; padding: 24px 28px;
    margin: 0 24px 24px 24px; box-shadow: 0 2px 12px rgba(0,0,0,0.08);
    border: 1px solid #f0f0f0;
}
.filters-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 18px; }
.filter-group { display: flex; flex-direction: column; }
.filter-group label { font-size: 13px; font-weight: 500; color: #5f6368; margin-bottom: 8px; }
.filter-control { padding: 10px 12px; border: 1px solid #dadce0; border-radius: 6px; font-size: 14px; background: #fff; }
.filter-control:focus { outline: none; border-color: #667eea; box-shadow: 0 0 0 3px rgba(102,126,234,0.12); }

.status-strip {
    display: flex; flex-wrap: wrap; gap: 12px; align-items: center;
    margin: 0 24px 20px 24px; padding: 16px 20px; border-radius: 14px;
    border: 1px solid #ececec; background: #fff;
}
.status-badge {
    display: inline-flex; align-items: center; gap: 8px; padding: 6px 14px;
    border-radius: 999px; font-size: 13px; font-weight: 600;
}
.status-badge .mi { font-size: 17px; }
.status-note { font-size: 13px; color: #5f6368; flex: 1 1 260px; }

.stat-chips { display: flex; flex-wrap: wrap; gap: 10px; margin-left: auto; }
.chip {
    background: #f6f7fb; border: 1px solid #e7e9f3; border-radius: 10px;
    padding: 6px 12px; font-size: 12px; color: #3c4043; line-height: 1.2;
}
.chip b { display: block; font-size: 15px; color: #202124; }

.grades-card {
    background: #fff; border-radius: 16px; box-shadow: 0 2px 12px rgba(0,0,0,0.08);
    overflow: hidden; margin: 0 24px 24px 24px; border: 1px solid #f0f0f0;
}
.card-header {
    padding: 20px 26px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: #fff; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;
}
.card-header h2 { font-size: 19px; font-weight: 600; margin: 0; }
.card-header .meta { font-size: 13px; opacity: 0.92; }

.grades-table { width: 100%; border-collapse: collapse; }
.grades-table thead { background: #f8f9fa; }
.grades-table th {
    padding: 12px 16px; text-align: left; font-size: 12px; font-weight: 600;
    color: #202124; border-bottom: 2px solid #e0e0e0; text-transform: uppercase; letter-spacing: .3px;
}
.grades-table td { padding: 12px 16px; border-bottom: 1px solid #eef0f2; font-size: 14px; }
.grades-table tr.is-absent { background: #fff8f8; }
.row-num { color: #9aa0a6; font-size: 13px; width: 40px; }

.student-info { display: flex; align-items: center; gap: 12px; }
.student-avatar {
    width: 38px; height: 38px; border-radius: 50%;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    display: flex; align-items: center; justify-content: center;
    color: #fff; font-weight: 600; font-size: 13px; flex-shrink: 0;
}
.student-name { font-weight: 500; color: #202124; }
.student-adm { font-size: 12px; color: #80868b; }

.mark-input {
    width: 92px; padding: 9px 10px; border: 1px solid #dadce0; border-radius: 8px;
    font-size: 14px; text-align: center; font-weight: 600; color: #202124;
}
.mark-input:focus { outline: none; border-color: #667eea; box-shadow: 0 0 0 3px rgba(102,126,234,0.12); }
.mark-input:read-only { background: #f6f7fb; color: #b26a00; }

.grade-pill {
    display: inline-block; min-width: 42px; text-align: center; padding: 4px 10px;
    border-radius: 8px; font-size: 13px; font-weight: 600; background: #f1f3f4; color: #5f6368;
}
.grade-pill.ee { background: #e6f4ea; color: #1b7f3b; }
.grade-pill.me { background: #e8f0fe; color: #1a56db; }
.grade-pill.ae { background: #fff4e5; color: #b26a00; }
.grade-pill.be { background: #fdecea; color: #c62828; }
.grade-pill.ab { background: #f1f3f4; color: #5f6368; }

.abs-toggle { display: inline-flex; align-items: center; gap: 6px; font-size: 12px; color: #5f6368; cursor: pointer; user-select: none; }

.form-actions {
    padding: 18px 26px; background: #f8f9fa; display: flex; justify-content: space-between;
    align-items: center; gap: 16px; flex-wrap: wrap;
}
.hint { color: #5f6368; font-size: 12.5px; display: flex; align-items: center; gap: 6px; }
.btn {
    display: inline-flex; align-items: center; gap: 8px; padding: 12px 22px;
    border-radius: 9px; font-size: 14px; font-weight: 600; cursor: pointer; border: none; transition: all .2s;
}
.btn .mi { font-size: 18px; }
.btn-ghost { background: #fff; color: #5f6368; border: 1px solid #dadce0; }
.btn-ghost:hover { background: #f1f3f4; }
.btn-primary { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: #fff; }
.btn-primary:hover { transform: translateY(-1px); box-shadow: 0 6px 18px rgba(102,126,234,0.35); }
.btn-row { display: flex; gap: 12px; flex-wrap: wrap; }

.alert { padding: 13px 16px; border-radius: 10px; margin: 0 24px 22px 24px; display: flex; align-items: center; gap: 10px; font-size: 14px; }
.alert-success { background: #e8f5e9; color: #2e7d32; border-left: 4px solid #4caf50; }
.alert-error { background: #ffebee; color: #c62828; border-left: 4px solid #f44336; }

.empty-state { text-align: center; padding: 56px 20px; color: #5f6368; }
.empty-state .mi { font-size: 60px; color: #dadce0; margin-bottom: 14px; display: block; }
.empty-state h3 { margin: 0 0 6px; font-size: 17px; color: #202124; }

.sub-list { width: 100%; border-collapse: collapse; }
.sub-list th { padding: 11px 16px; text-align: left; font-size: 12px; font-weight: 600; color: #5f6368; background: #f8f9fa; border-bottom: 1px solid #e0e0e0; text-transform: uppercase; letter-spacing: .3px; }
.sub-list td { padding: 13px 16px; border-bottom: 1px solid #eef0f2; font-size: 13.5px; }
.sub-actions a { color: #667eea; font-weight: 600; text-decoration: none; display: inline-flex; align-items: center; gap: 5px; }
.sub-actions a:hover { text-decoration: underline; }
@media (max-width: 640px) {
    .filters-card, .grades-card, .alert, .status-strip { margin-left: 14px; margin-right: 14px; }
    .page-header-section { padding: 26px 18px; }
    .stat-chips { margin-left: 0; width: 100%; }
}
</style>

<div class="grades-container">
    <div class="page-header-section">
        <div class="page-header">
            <h1>Enter Exam Marks</h1>
            <p class="page-subtitle">Marks are held until the class teacher or secretary approves them.</p>
        </div>
    </div>

    <?php if ($message): ?>
    <div class="alert alert-<?php echo $message_type === 'success' ? 'success' : 'error'; ?>">
        <span class="mi <?php echo $message_type === 'success' ? 'mi-check_circle' : 'mi-error'; ?>"></span>
        <span><?php echo htmlspecialchars($message); ?></span>
    </div>
    <?php endif; ?>

    <?php if (empty($teacher_classes)): ?>
    <div class="grades-card">
        <div class="empty-state">
            <span class="mi mi-school"></span>
            <h3>No Classes Assigned</h3>
            <p>You don't have any classes assigned yet. Contact the administrator.</p>
        </div>
    </div>
    <?php else: ?>

    <div class="filters-card">
        <form method="GET">
            <div class="filters-grid">
                <div class="filter-group">
                    <label>Exam</label>
                    <select name="exam_id" class="filter-control" required onchange="this.form.submit()">
                        <option value="">Choose exam</option>
                        <?php foreach ($exams as $exam): ?>
                        <option value="<?php echo (int)$exam['id']; ?>" <?php echo $exam_filter == $exam['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($exam['exam_name'] . ' - ' . $exam['grade_name'] . ' (' . $exam['academic_year'] . ' ' . $exam['term'] . ')'); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="filter-group">
                    <label>Class</label>
                    <select name="class_id" class="filter-control" required onchange="this.form.submit()">
                        <option value="">Choose class</option>
                        <?php foreach ($teacher_classes as $class): ?>
                        <option value="<?php echo (int)$class['id']; ?>" <?php echo $class_filter == $class['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($class['class_name'] . ($class['class_teacher_id'] == $teacher_id ? ' (Class Teacher)' : '')); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="filter-group">
                    <label>Subject</label>
                    <select name="subject_id" class="filter-control" <?php echo $class_filter > 0 ? '' : 'disabled'; ?> onchange="this.form.submit()">
                        <option value="">Choose subject</option>
                        <?php foreach ($subjects as $subject): ?>
                        <option value="<?php echo (int)$subject['id']; ?>" <?php echo $subject_filter == $subject['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($subject['subject_name']); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </form>
    </div>

    <?php if (!$submission && !$students): ?>
    <div class="grades-card">
        <div class="empty-state">
            <span class="mi mi-grade"></span>
            <h3>Select exam, class and subject</h3>
            <p>Choose the exam, your class and the subject you teach to start keying in marks.</p>
        </div>
    </div>
    <?php else: ?>

    <?php
        if ($submission) {
            $meta = rw_status_meta((string)$submission['status']);
        } elseif (count($display_marks) > 0) {
            $meta = ['label' => 'Entered', 'color' => '#1b7f3b', 'bg' => '#e6f4ea', 'icon' => 'mi-task_alt'];
        } else {
            $meta = ['label' => 'Not saved', 'color' => '#5f6368', 'bg' => '#f1f3f4', 'icon' => 'mi-edit_note'];
        }
        $note = '';
        if ($results_locked) {
            $note = ($submission && $submission['status'] === 'approved' && !empty($submission['reviewed_by_name']))
                ? 'Approved by ' . $submission['reviewed_by_name'] . '. These results are already on record and cannot be edited.'
                : 'These results have already been entered. Editing is disabled.';
            $note .= ' Ask the administrator to allow editing from the Exams page.';
        } elseif ($edit_grant) {
            $note = 'Existing results are shown below. Editing was allowed by ' . ($edit_grant['granted_by_name'] ?: 'an administrator') . ' — update the marks and submit them for approval.';
        } elseif ($submission && $submission['status'] === 'rejected' && !empty($submission['review_note'])) {
            $note = 'Returned by ' . ($submission['reviewed_by_name'] ?: 'reviewer') . ': ' . $submission['review_note'];
        } elseif ($submission && $submission['status'] === 'pending') {
            $note = 'Waiting for the class teacher or secretary to approve these marks.';
        } elseif ($submission && $submission['status'] === 'approved') {
            $note = 'Approved by ' . ($submission['reviewed_by_name'] ?: 'reviewer') . '. These marks are now part of the processed results.';
        } elseif ($submission && $submission['status'] === 'draft') {
            $note = 'Draft saved. Submit it for approval when you are done.';
        } else {
            $note = 'These marks have not been saved yet.';
        }
    ?>
    <div class="status-strip">
        <span class="status-badge" style="background: <?php echo $meta['bg']; ?>; color: <?php echo $meta['color']; ?>;">
            <span class="mi <?php echo $meta['icon']; ?>"></span><?php echo htmlspecialchars($meta['label']); ?>
        </span>
        <span class="status-note"><?php echo htmlspecialchars($note); ?></span>
        <div class="stat-chips">
            <span class="chip">Students <b><?php echo count($students); ?></b></span>
            <span class="chip">Entered <b><?php echo $summary['entered']; ?></b></span>
            <span class="chip">Absent <b><?php echo $summary['absent']; ?></b></span>
            <span class="chip">Average <b><?php echo $summary['average'] !== null ? $summary['average'] : '—'; ?></b></span>
        </div>
    </div>

    <form method="POST" id="marksForm">
        <input type="hidden" name="action" value="save_marks">
        <input type="hidden" name="exam_id" value="<?php echo $exam_filter; ?>">
        <input type="hidden" name="class_id" value="<?php echo $class_filter; ?>">
        <input type="hidden" name="subject_id" value="<?php echo $subject_filter; ?>">
        <input type="hidden" name="mode" id="saveMode" value="draft">

        <div class="grades-card">
            <div class="card-header">
                <h2><?php echo htmlspecialchars($subject_row['subject_name'] ?? 'Marks'); ?></h2>
                <span class="meta">
                    <?php echo count($students); ?> students &middot; out of <?php echo rtrim(rtrim(number_format($total_marks, 2), '0'), '.'); ?> marks
                </span>
            </div>

            <div style="overflow-x:auto;">
                <table class="grades-table">
                    <thead>
                        <tr>
                            <th class="row-num">#</th>
                            <th>Student</th>
                            <th style="text-align:center;">Marks</th>
                            <th style="text-align:center;">Grade</th>
                            <th style="text-align:center;">Absent</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($students as $i => $student):
                            $row = $display_marks[(int)$student['id']] ?? null;
                            $is_abs = $row && (strtoupper((string)($row['grade'] ?? '')) === 'AB' || (string)($row['remarks'] ?? '') === 'ABS');
                            $val = $is_abs ? 'ABS' : ($row && $row['marks_obtained'] !== null ? rtrim(rtrim(number_format((float)$row['marks_obtained'], 2), '0'), '.') : '');
                            $initials = strtoupper(substr((string)$student['first_name'], 0, 1) . substr((string)$student['last_name'], 0, 1));
                        ?>
                        <tr class="mark-row <?php echo $is_abs ? 'is-absent' : ''; ?>">
                            <td class="row-num"><?php echo $i + 1; ?></td>
                            <td>
                                <div class="student-info">
                                    <div class="student-avatar"><?php echo htmlspecialchars($initials); ?></div>
                                    <div>
                                        <div class="student-name"><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></div>
                                        <div class="student-adm"><?php echo htmlspecialchars($student['admission_number']); ?></div>
                                    </div>
                                </div>
                            </td>
                            <td style="text-align:center;">
                                <input type="text" inputmode="decimal"
                                       name="marks[<?php echo (int)$student['id']; ?>]"
                                       class="mark-input"
                                       data-total="<?php echo (float)$total_marks; ?>"
                                       value="<?php echo htmlspecialchars($val); ?>"
                                       placeholder="—"
                                       autocomplete="off"
                                       <?php echo ($is_abs || $results_locked) ? 'readonly' : ''; ?>>
                            </td>
                            <td style="text-align:center;"><span class="grade-pill<?php echo $is_abs ? ' ab' : ''; ?>"><?php echo $is_abs ? 'AB' : ($row && $row['grade'] ? htmlspecialchars((string)$row['grade']) : '—'); ?></span></td>
                            <td style="text-align:center;">
                                <label class="abs-toggle">
                                    <input type="checkbox" class="abs-check" <?php echo $is_abs ? 'checked' : ''; ?> <?php echo $results_locked ? 'disabled' : ''; ?>>
                                    ABS
                                </label>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="form-actions">
                <?php if ($results_locked): ?>
                    <div class="hint">
                        <span class="mi mi-lock" style="font-size:16px;"></span>
                        These results have already been entered and are locked. Ask an administrator to allow editing from the Exams page.
                    </div>
                    <div class="btn-row">
                        <span class="btn btn-ghost" style="cursor:default;">
                            <span class="mi mi-lock"></span> Locked
                        </span>
                    </div>
                <?php else: ?>
                    <div class="hint">
                        <span class="mi mi-info" style="font-size:16px;"></span>
                        Type a mark or tick ABS. Use <b>Save draft</b> to keep editing; <b>Submit for approval</b> sends it to the class teacher / secretary.
                    </div>
                    <div class="btn-row">
                        <button type="submit" class="btn btn-ghost" onclick="document.getElementById('saveMode').value='draft';">
                            <span class="mi mi-save"></span> Save draft
                        </button>
                        <button type="submit" class="btn btn-primary" onclick="document.getElementById('saveMode').value='submit';">
                            <span class="mi mi-send"></span> Submit for approval
                        </button>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </form>
    <?php endif; ?>

    <div class="grades-card">
        <div class="card-header">
            <h2>My Submissions</h2>
            <span class="meta"><?php echo count($my_submissions); ?> sheet(s)</span>
        </div>
        <?php if (empty($my_submissions)): ?>
        <div class="empty-state">
            <span class="mi mi-assignment_turned_in"></span>
            <h3>No submissions yet</h3>
            <p>Once you save a mark sheet it will appear here with its approval status.</p>
        </div>
        <?php else: ?>
        <div style="overflow-x:auto;">
            <table class="sub-list">
                <thead>
                    <tr>
                        <th>Exam</th>
                        <th>Class</th>
                        <th>Subject</th>
                        <th style="text-align:center;">Marks</th>
                        <th>Status</th>
                        <th>Reviewer</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($my_submissions as $sub):
                        $sm = rw_status_meta((string)$sub['status']);
                    ?>
                    <tr>
                        <td><?php echo htmlspecialchars($sub['exam_name']); ?></td>
                        <td><?php echo htmlspecialchars($sub['class_name']); ?></td>
                        <td><?php echo htmlspecialchars($sub['subject_name']); ?></td>
                        <td style="text-align:center;"><?php echo (int)$sub['marks_count']; ?></td>
                        <td>
                            <span class="status-badge" style="background: <?php echo $sm['bg']; ?>; color: <?php echo $sm['color']; ?>; padding: 4px 12px; font-size: 12px;">
                                <span class="mi <?php echo $sm['icon']; ?>"></span><?php echo htmlspecialchars($sm['label']); ?>
                            </span>
                            <?php if ($sub['status'] === 'rejected' && !empty($sub['review_note'])): ?>
                                <div style="font-size:12px;color:#c62828;margin-top:4px;"><?php echo htmlspecialchars($sub['review_note']); ?></div>
                            <?php endif; ?>
                        </td>
                        <td><?php echo htmlspecialchars($sub['reviewed_by_name'] ?: '—'); ?></td>
                        <td class="sub-actions">
                            <a href="grades?<?php echo http_build_query(['exam_id' => (int)$sub['exam_id'], 'class_id' => (int)$sub['class_id'], 'subject_id' => (int)$sub['subject_id']]); ?>">
                                <span class="mi mi-<?php echo $sub['status'] === 'approved' ? 'visibility' : 'edit_note'; ?>"></span>
                                <?php echo $sub['status'] === 'approved' ? 'View' : 'Open'; ?>
                            </a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>

    <?php endif; ?>
</div>

<script>
(function () {
    function gradeCode(pct) {
        if (pct >= 90) return 'EE';
        if (pct >= 75) return 'EE';
        if (pct >= 58) return 'ME';
        if (pct >= 41) return 'ME';
        if (pct >= 31) return 'AE';
        if (pct >= 21) return 'AE';
        if (pct >= 11) return 'BE';
        return 'BE';
    }
    function pillClass(code) {
        if (code === 'EE') return 'grade-pill ee';
        if (code === 'ME') return 'grade-pill me';
        if (code === 'AE') return 'grade-pill ae';
        if (code === 'BE') return 'grade-pill be';
        return 'grade-pill';
    }
    document.querySelectorAll('.mark-row').forEach(function (row) {
        const input = row.querySelector('.mark-input');
        const pill = row.querySelector('.grade-pill');
        const abs = row.querySelector('.abs-check');
        if (!input || !pill) return;

        function refresh() {
            const raw = (input.value || '').trim();
            if (abs && abs.checked || raw.toUpperCase() === 'ABS') {
                pill.className = 'grade-pill ab';
                pill.textContent = 'AB';
                row.classList.add('is-absent');
                return;
            }
            row.classList.remove('is-absent');
            if (raw === '' || isNaN(parseFloat(raw))) {
                pill.className = 'grade-pill';
                pill.textContent = '—';
                return;
            }
            const total = parseFloat(input.dataset.total) || 100;
            let pct = (parseFloat(raw) / total) * 100;
            if (pct < 0) pct = 0;
            if (pct > 100) pct = 100;
            const code = gradeCode(pct);
            pill.className = pillClass(code);
            pill.textContent = code;
        }

        input.addEventListener('input', refresh);
        if (abs) {
            abs.addEventListener('change', function () {
                if (abs.checked) {
                    input.value = 'ABS';
                    input.readOnly = true;
                } else {
                    input.value = '';
                    input.readOnly = false;
                }
                refresh();
            });
        }
        refresh();
    });
})();
</script>

<?php include 'includes/teacher_bottom_nav.php'; ?>
