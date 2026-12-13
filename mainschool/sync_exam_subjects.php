<?php
/**
 * Sync Exam Subjects
 * Fixes exams that were created with no subjects in exam_subjects_new
 * by re-populating them from grade_subjects.
 */

require_once 'config/database.php';
$database = new Database();
$db = $database->connect();

$action  = $_POST['action'] ?? '';
$results = [];

// ── 1. Diagnose: find all exams missing subjects ──────────────────────────────
$stmt = $db->query("
    SELECT e.id, e.exam_name, e.grade_id, g.grade_name,
           (SELECT COUNT(*) FROM exam_subjects_new es WHERE es.exam_id = e.id) AS subject_count,
           (SELECT COUNT(*) FROM grade_subjects gs WHERE gs.grade_id = e.grade_id) AS grade_subject_count
    FROM exams_new e
    JOIN cbc_grades g ON e.grade_id = g.id
    ORDER BY g.grade_name, e.exam_name
");
$all_exams = $stmt->fetchAll(PDO::FETCH_ASSOC);

$missing = array_filter($all_exams, fn($e) => (int)$e['subject_count'] === 0);

// ── 2. Handle sync action ─────────────────────────────────────────────────────
$sync_log = [];
if ($action === 'sync') {
    $exam_ids = $_POST['exam_ids'] ?? [];
    if (!is_array($exam_ids)) $exam_ids = [$exam_ids];

    foreach ($exam_ids as $eid) {
        $eid = (int)$eid;
        if (!$eid) continue;

        // Get grade_id for this exam
        $stmt = $db->prepare("SELECT grade_id, exam_name FROM exams_new WHERE id = ?");
        $stmt->execute([$eid]);
        $exam = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$exam) { $sync_log[] = "Exam #$eid not found – skipped."; continue; }

        $grade_id = (int)$exam['grade_id'];

        // Count subjects available for grade
        $stmt = $db->prepare("
            SELECT COUNT(*) FROM grade_subjects gs
            JOIN subjects s ON gs.subject_id = s.id
            WHERE gs.grade_id = ? AND s.is_active = 1
        ");
        $stmt->execute([$grade_id]);
        $avail = (int)$stmt->fetchColumn();

        if ($avail === 0) {
            $sync_log[] = "⚠ Exam #{$eid} \"{$exam['exam_name']}\": grade has no subjects assigned in grade_subjects – skipped.";
            continue;
        }

        // Insert missing subjects (IGNORE prevents duplicates)
        $stmt = $db->prepare("
            INSERT IGNORE INTO exam_subjects_new (exam_id, subject_id, total_marks, pass_percentage)
            SELECT ?, gs.subject_id,
                   COALESCE(gss.total_marks, 100),
                   COALESCE(gss.pass_mark, 50)
            FROM grade_subjects gs
            JOIN subjects s ON gs.subject_id = s.id
            LEFT JOIN grade_subject_settings gss
                   ON gss.grade_id = gs.grade_id AND gss.subject_id = gs.subject_id
            WHERE gs.grade_id = ? AND s.is_active = 1
        ");
        $stmt->execute([$eid, $grade_id]);
        $inserted = $stmt->rowCount();

        $sync_log[] = "✓ Exam #{$eid} \"{$exam['exam_name']}\": added $inserted subject(s).";
    }

    // Refresh exam list after sync
    $stmt = $db->query("
        SELECT e.id, e.exam_name, e.grade_id, g.grade_name,
               (SELECT COUNT(*) FROM exam_subjects_new es WHERE es.exam_id = e.id) AS subject_count,
               (SELECT COUNT(*) FROM grade_subjects gs WHERE gs.grade_id = e.grade_id) AS grade_subject_count
        FROM exams_new e
        JOIN cbc_grades g ON e.grade_id = g.id
        ORDER BY g.grade_name, e.exam_name
    ");
    $all_exams = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $missing = array_filter($all_exams, fn($e) => (int)$e['subject_count'] === 0);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Sync Exam Subjects</title>
<link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet">
<style>
  body { font-family: 'Segoe UI', sans-serif; background: #f4f6f8; margin: 0; padding: 24px; color: #202124; }
  .card { background: #fff; border-radius: 8px; box-shadow: 0 1px 4px rgba(0,0,0,.15); padding: 24px; max-width: 900px; margin: 0 auto 24px; }
  h2 { margin: 0 0 4px; font-size: 1.4rem; }
  p.sub { color: #5f6368; margin: 0 0 20px; font-size: .9rem; }
  table { width: 100%; border-collapse: collapse; font-size: .9rem; }
  th { background: #f1f3f4; text-align: left; padding: 10px 12px; font-weight: 600; }
  td { padding: 9px 12px; border-bottom: 1px solid #e8eaed; vertical-align: middle; }
  tr:last-child td { border-bottom: none; }
  .badge { display: inline-block; padding: 2px 10px; border-radius: 12px; font-size: .78rem; font-weight: 600; }
  .badge-ok   { background: #e6f4ea; color: #1e7e34; }
  .badge-warn { background: #fce8e6; color: #c5221f; }
  .badge-info { background: #e8f0fe; color: #1a73e8; }
  .btn { display: inline-flex; align-items: center; gap: 6px; padding: 9px 18px; border: none; border-radius: 6px; cursor: pointer; font-size: .9rem; font-weight: 500; text-decoration: none; }
  .btn-primary { background: #1a73e8; color: #fff; }
  .btn-primary:hover { background: #1558c0; }
  .btn-danger  { background: #d93025; color: #fff; }
  .btn-danger:hover  { background: #b22215; }
  .log-box { background: #1e1e1e; color: #d4d4d4; border-radius: 6px; padding: 16px; font-family: monospace; font-size: .85rem; line-height: 1.7; white-space: pre-wrap; }
  .alert { padding: 12px 16px; border-radius: 6px; margin-bottom: 16px; font-size: .9rem; }
  .alert-success { background: #e6f4ea; color: #1e7e34; border-left: 4px solid #34a853; }
  .alert-info    { background: #e8f0fe; color: #1a73e8; border-left: 4px solid #4285f4; }
  label { display: flex; align-items: center; gap: 8px; cursor: pointer; }
  .actions-row { display: flex; gap: 12px; align-items: center; margin-top: 16px; }
  .back-link { color: #1a73e8; text-decoration: none; font-size: .9rem; display: inline-flex; align-items: center; gap: 4px; margin-bottom: 16px; }
  .back-link:hover { text-decoration: underline; }
</style>
</head>
<body>

<a class="back-link" href="new_exams.php">
  <span class="material-icons" style="font-size:18px;">arrow_back</span> Back to Exam Management
</a>

<div class="card">
  <h2><span class="material-icons" style="vertical-align:middle;color:#1a73e8;">sync</span> Sync Exam Subjects</h2>
  <p class="sub">This tool finds exams that have no subjects linked and re-populates them from the grade's subject assignments.</p>

  <?php if (!empty($sync_log)): ?>
    <div class="alert alert-success">
      <strong>Sync complete.</strong>
    </div>
    <div class="log-box"><?= implode("\n", array_map('htmlspecialchars', $sync_log)) ?></div>
    <br>
  <?php endif; ?>

  <?php if (empty($missing)): ?>
    <div class="alert alert-info">
      <span class="material-icons" style="vertical-align:middle;">check_circle</span>
      All exams already have subjects linked. Nothing to sync.
    </div>
  <?php else: ?>
    <div class="alert alert-info">
      Found <strong><?= count($missing) ?></strong> exam(s) with no subjects. Select which ones to sync.
    </div>

    <form method="post">
      <input type="hidden" name="action" value="sync">
      <table>
        <thead>
          <tr>
            <th style="width:36px;"><input type="checkbox" id="chk_all" onclick="document.querySelectorAll('.chk').forEach(c=>c.checked=this.checked)"></th>
            <th>Exam Name</th>
            <th>Grade</th>
            <th>Subjects in Exam</th>
            <th>Subjects Available for Grade</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($missing as $exam): ?>
          <tr>
            <td><input class="chk" type="checkbox" name="exam_ids[]" value="<?= $exam['id'] ?>" checked></td>
            <td><?= htmlspecialchars($exam['exam_name']) ?></td>
            <td><span class="badge badge-info"><?= htmlspecialchars($exam['grade_name']) ?></span></td>
            <td><span class="badge badge-warn">0 subjects</span></td>
            <td>
              <?php if ((int)$exam['grade_subject_count'] > 0): ?>
                <span class="badge badge-ok"><?= $exam['grade_subject_count'] ?> available</span>
              <?php else: ?>
                <span class="badge badge-warn">None assigned yet</span>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>

      <div class="actions-row">
        <button type="submit" class="btn btn-primary">
          <span class="material-icons" style="font-size:18px;">sync</span> Sync Selected Exams
        </button>
        <span style="color:#5f6368;font-size:.85rem;">Only exams with available grade subjects will be updated.</span>
      </div>
    </form>
  <?php endif; ?>
</div>

<!-- Full exam status table -->
<div class="card">
  <h2>All Exams Status</h2>
  <p class="sub">Overview of subject linkage for every exam.</p>
  <table>
    <thead>
      <tr>
        <th>Exam Name</th>
        <th>Grade</th>
        <th>Subjects in Exam</th>
        <th>Subjects Available for Grade</th>
        <th>Status</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($all_exams as $exam): ?>
      <tr>
        <td><?= htmlspecialchars($exam['exam_name']) ?></td>
        <td><?= htmlspecialchars($exam['grade_name']) ?></td>
        <td><?= $exam['subject_count'] ?></td>
        <td><?= $exam['grade_subject_count'] ?></td>
        <td>
          <?php if ((int)$exam['subject_count'] > 0): ?>
            <span class="badge badge-ok">✓ OK</span>
          <?php elseif ((int)$exam['grade_subject_count'] === 0): ?>
            <span class="badge badge-warn">Grade has no subjects</span>
          <?php else: ?>
            <span class="badge badge-warn">Needs sync</span>
          <?php endif; ?>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

</body>
</html>
