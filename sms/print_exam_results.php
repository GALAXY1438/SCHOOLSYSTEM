<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';
requireLogin();

$db      = (new Database())->connect();
$exam_id = (int)$_GET['exam_id'];
$stream  = isset($_GET['stream']) ? trim($_GET['stream']) : '';

// Selected column indices (comma-separated), empty = show all
$cols_param    = isset($_GET['cols']) ? trim($_GET['cols']) : '';
$selected_cols = [];
if ($cols_param !== '') {
    $selected_cols = array_map('intval', explode(',', $cols_param));
    $selected_cols = array_flip($selected_cols); // use as lookup: isset($selected_cols[$i])
}
$filter_cols = count($selected_cols) > 0;

// Exam details
$stmt = $db->prepare("
    SELECT e.*, et.type_name, g.grade_name, t.term_name, ay.year_name
    FROM exams_new e
    JOIN exam_types et ON e.exam_type_id = et.id
    JOIN cbc_grades g  ON e.grade_id = g.id
    JOIN terms t       ON e.term_id = t.id
    JOIN academic_years ay ON e.academic_year_id = ay.id
    WHERE e.id = ?");
$stmt->execute([$exam_id]);
$exam = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$exam) die("Exam not found");

// Subjects ordered by sort_order
$stmt = $db->prepare("
    SELECT es.subject_id as id, es.subject_id, es.total_marks,
           s.subject_name, s.subject_code
    FROM exam_subjects_new es
    JOIN subjects s ON es.subject_id = s.id
    WHERE es.exam_id = ?
    ORDER BY es.sort_order, s.subject_name");
$stmt->execute([$exam_id]);
$subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);
$total_possible = array_sum(array_column($subjects, 'total_marks'));

// Students sorted by position
if ($stream !== '') {
    // For a specific stream: rank students by their marks within this class only
    $stmt = $db->prepare("
        SELECT s.id, CONCAT(s.first_name,' ',s.last_name) as full_name,
               s.admission_number, c.class_name,
               ep.position     AS overall_position,
               ep.total_marks  AS ep_total,
               ep.average_percentage
        FROM students s
        JOIN classes c ON s.class_id = c.id
        LEFT JOIN exam_positions_new ep ON s.id = ep.student_id AND ep.exam_id = ?
        WHERE c.grade_level = ? AND c.class_name = ? AND s.status = 'active'
        ORDER BY ep.total_marks DESC, s.first_name");
    $stmt->execute([$exam_id, $exam['grade_name'], $stream]);
    $raw = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Assign stream-level position (1, 2, 3...) ignoring ABS students
    $stream_pos = 1;
    $students = [];
    foreach ($raw as &$stu) {
        // Will be adjusted after marks are computed; store placeholder
        $stu['position'] = null; // recalculated below
        $students[] = $stu;
    }
    unset($stu);
} else {
    $stmt = $db->prepare("
        SELECT s.id, CONCAT(s.first_name,' ',s.last_name) as full_name,
               s.admission_number, c.class_name,
               ep.position, ep.total_marks as ep_total, ep.average_percentage
        FROM students s
        JOIN classes c ON s.class_id = c.id
        LEFT JOIN exam_positions_new ep ON s.id = ep.student_id AND ep.exam_id = ?
        WHERE c.grade_level = ? AND s.status = 'active'
        ORDER BY ep.position ASC, s.first_name");
    $stmt->execute([$exam_id, $exam['grade_name']]);
    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $stream = ''; // ensure blank
}

// Results map
$existing_results = [];
if (!empty($students)) {
    $sids = array_column($students, 'id');
    $ph   = rtrim(str_repeat('?,', count($sids)), ',');
    $stmt = $db->prepare("
        SELECT student_id, subject_id, marks_obtained, percentage, grade, remarks
        FROM student_exam_results_new
        WHERE exam_id = ? AND student_id IN ($ph)");
    $stmt->execute(array_merge([$exam_id], $sids));
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $existing_results[$r['student_id']][$r['subject_id']] = $r;
    }
}

// Grade scale
$grade_scale = $db->query("SELECT * FROM grade_scale ORDER BY display_order")->fetchAll(PDO::FETCH_ASSOC);
function calcGrade($pct, $gs) {
    foreach ($gs as $s) {
        if ($pct >= $s['min_percentage'] && $pct <= $s['max_percentage']) return $s['grade_code'];
    }
    return end($gs)['grade_code'] ?? 'BE2';
}

// School
$school      = $db->query("SELECT * FROM school_settings LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$school_name = $school['school_name']    ?? 'School';
$school_addr = $school['school_address'] ?? '';
$school_tel  = $school['school_phone']   ?? '';
$school_logo = $school['school_logo']    ?? '';

// Pre-compute totals
$subj_totals  = array_fill(0, count($subjects), 0);
$subj_sitters = array_fill(0, count($subjects), 0);
$grand_sum    = 0;
$grand_sit    = 0;
$rows         = [];

foreach ($students as $stu) {
    $marks = []; $tm = 0; $has = false; $abs = false;
    foreach ($subjects as $si => $subj) {
        $r     = $existing_results[$stu['id']][$subj['subject_id']] ?? null;
        $isAbs = $r && ($r['remarks'] === 'ABS' || $r['marks_obtained'] === null);
        if ($isAbs)       { $marks[] = 'ABS'; $has = true; $abs = true; }
        elseif ($r)       { $m = (float)$r['marks_obtained']; $marks[] = $m; $tm += $m; $has = true;
                            $subj_totals[$si] += $m; $subj_sitters[$si]++; }
        else              { $marks[] = null; }
    }
    $avg   = $total_possible > 0 ? ($tm / $total_possible * 100) : 0;
    $grade = $abs ? 'ABS' : ($has ? calcGrade($avg, $grade_scale) : '-');
    if ($has && !$abs) { $grand_sum += $tm; $grand_sit++; }
    $pos = $stu['position'];
    if ($pos == 0 || $abs) $pos = 'ABS';
    elseif (!$pos)         $pos = '-';
    $rows[] = compact('stu','marks','tm','avg','grade','has','abs','pos');
}

// Rank rows by total marks descending (ABS / no-marks students unranked).
// Positions are computed here rather than read from exam_positions_new, which is
// only populated when marks are saved through the exam form.
usort($rows, function($a, $b) {
    $aUnranked = $a['abs'] || !$a['has'];
    $bUnranked = $b['abs'] || !$b['has'];
    if ($aUnranked && !$bUnranked) return 1;
    if (!$aUnranked && $bUnranked) return -1;
    return $b['tm'] <=> $a['tm'];
});
$rank = 1;
foreach ($rows as &$row) {
    if ($row['abs'])          { $row['pos'] = 'ABS'; }
    elseif (!$row['has'])     { $row['pos'] = '-'; }
    else                      { $row['pos'] = $rank++; }
}
unset($row);

// Dynamic font size based on subject count — keep readable at all counts
$nc = count($subjects);
$fs = $nc <= 8 ? '10px' : ($nc <= 12 ? '9.5px' : ($nc <= 16 ? '9px' : '8.5px'));
$hs = $nc <= 8 ? '9.5px' : ($nc <= 12 ? '9px'  : ($nc <= 16 ? '8.5px' : '8px'));
$sl = $stream ? " - $stream" : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title><?php echo htmlspecialchars($exam['exam_name'].$sl); ?></title>
<style>
@page { size: A4 landscape; margin: 4mm 5mm; }
*     { box-sizing: border-box; margin: 0; padding: 0; }
html  { margin: 0; padding: 0; }
body  {
    margin: 0; padding: 4px 6px;
    font-family: Arial, Helvetica, sans-serif;
    font-size: <?php echo $fs; ?>;
    color: #000;
    background: #fff;
}

/* hide everything except content when printing */
.no-print { display:block; }
@media print {
    .no-print { display:none!important; }
    html,body { margin:0; padding:0; }
    table     { page-break-inside:auto; }
    thead     { display:table-header-group; }
    tr        { page-break-inside:avoid; }
    .row-total { page-break-before:avoid; }
    .row-ms    { page-break-before:avoid; page-break-after:avoid; }
}

/* print button */
.btn-print {
    display:inline-block; margin-bottom:6px;
    padding:6px 18px; background:#c62828; color:white;
    border:none; border-radius:4px; cursor:pointer;
    font-size:12px; font-weight:bold;
}

/* header */
.hdr { text-align:center; margin-bottom:3px; padding-bottom:3px; border-bottom:2px solid #000; }
.hdr-row { display:flex; align-items:center; justify-content:center; gap:10px; }
.hdr img  { width:50px; height:50px; object-fit:contain; }
.hdr h1   { font-size:14px; text-transform:uppercase; font-weight:bold; margin-bottom:1px; }
.hdr h2   { font-size:12px; margin:2px 0; }
.hdr .sub { font-size:10px; color:#333; }
.hdr .meta{ font-size:9px; color:#444; margin-top:1px; }

/* table — key: table-layout:fixed forces equal-width columns */
table { width:100%; border-collapse:collapse; table-layout:fixed; margin-top:2px; }
th,td {
    border:1px solid #888;
    padding:1px 2px;
    text-align:center;
    font-size:<?php echo $fs; ?>;
    overflow:hidden;
    white-space:nowrap;
}
thead th {
    background:#ddd;
    font-size:<?php echo $hs; ?>;
    font-weight:bold;
    line-height:1.15;
    padding:2px 1px;
}

/* fixed narrow columns */
.cp  { width:16px; }
.ca  { width:38px; font-size:8px; }
.cn  { width:75px; text-align:left; white-space:normal; word-break:break-word; }
.cc  { width:34px; white-space:normal; word-break:break-word; font-size:8px; }
.ct  { width:32px; font-weight:bold; }
.cav { width:28px; }
.cg  { width:24px; font-weight:bold; }

/* striping */
tbody tr:nth-child(even) td { background:#f5f5f5; }

/* TOTAL / M.S */
.row-total td { background:#d6e4ff!important; font-weight:800; border-top:2px solid #1a56c4; }
.row-ms    td { background:#fff8dc!important; font-weight:800; border-bottom:2px solid #e6900a; }

/* grades */
.abs { color:#b71c1c; font-weight:bold; }
.ee  { color:#1b5e20; font-weight:bold; }
.me  { color:#2e7d32; }
.ae  { color:#e65100; }
.be  { color:#b71c1c; }

/* footer */
.footer { margin-top:3px; font-size:8px; color:#666; text-align:center; border-top:1px solid #ccc; padding-top:2px; }
</style>
</head>
<body>

<button class="btn-print no-print" onclick="window.print()">&#128438; Print / Save as PDF</button>

<div class="hdr">
  <div class="hdr-row">
    <?php if ($school_logo): ?><img src="<?php echo htmlspecialchars($school_logo); ?>" alt=""><?php endif; ?>
    <div>
      <h1><?php echo htmlspecialchars($school_name); ?></h1>
      <?php if ($school_addr): ?><p class="sub"><?php echo htmlspecialchars($school_addr); ?></p><?php endif; ?>
      <?php if ($school_tel):  ?><p class="sub">Tel: <?php echo htmlspecialchars($school_tel); ?></p><?php endif; ?>
    </div>
    <?php if ($school_logo): ?><img src="<?php echo htmlspecialchars($school_logo); ?>" alt=""><?php endif; ?>
  </div>
  <h2><?php echo htmlspecialchars($exam['exam_name'].$sl); ?></h2>
  <p class="meta">
    Grade: <?php echo htmlspecialchars($exam['grade_name']); ?> &nbsp;|&nbsp;
    Term: <?php echo htmlspecialchars($exam['term_name']); ?> &nbsp;|&nbsp;
    Year: <?php echo htmlspecialchars($exam['year_name']); ?> &nbsp;|&nbsp;
    Students: <?php echo count($students); ?> &nbsp;|&nbsp;
    Date: <?php echo date('d/m/Y'); ?>
  </p>
</div>

<table>
<?php
// Helper: should this global column index be shown?
// Fixed cols: 0=POS, 1=ADM, 2=NAME, 3=CLASS, then 4..4+n-1=subjects, then 4+n=TOT, 4+n+1=AVG, 4+n+2=GRD
$nc = count($subjects);
function showCol($i, $fc, $sc) { return !$fc || isset($sc[$i]); }
?>
  <thead>
    <tr>
      <?php if (showCol(0,$filter_cols,$selected_cols)): ?><th class="cp">POS</th><?php endif; ?>
      <?php if (showCol(1,$filter_cols,$selected_cols)): ?><th class="ca">ADM</th><?php endif; ?>
      <?php if (showCol(2,$filter_cols,$selected_cols)): ?><th class="cn">NAME</th><?php endif; ?>
      <?php if (showCol(3,$filter_cols,$selected_cols)): ?><th class="cc">CLASS</th><?php endif; ?>
      <?php foreach ($subjects as $si => $s):
        if (showCol(4 + $si, $filter_cols, $selected_cols)): ?>
        <th title="<?php echo htmlspecialchars($s['subject_name']); ?>">
          <?php echo htmlspecialchars($s['subject_code'] ?: substr($s['subject_name'],0,4)); ?><br>
          <span style="font-weight:normal;font-size:8px;">/<?php echo (int)$s['total_marks']; ?></span>
        </th>
      <?php endif; endforeach; ?>
      <?php if (showCol(4+$nc,$filter_cols,$selected_cols)): ?>
        <th class="ct">TOT<br><span style="font-weight:normal;font-size:8px;">/<?php echo (int)$total_possible; ?></span></th>
      <?php endif; ?>
      <?php if (showCol(4+$nc+1,$filter_cols,$selected_cols)): ?><th class="cav">AVG%</th><?php endif; ?>
      <?php if (showCol(4+$nc+2,$filter_cols,$selected_cols)): ?><th class="cg">GRD</th><?php endif; ?>
    </tr>
  </thead>

  <tbody>
    <?php foreach ($rows as $row):
      $s  = $row['stu'];
      $pd = $row['pos'];
      $g  = $row['grade'];
      $gc = strpos($g,'EE')===0?'ee':(strpos($g,'ME')===0?'me':(strpos($g,'AE')===0?'ae':(strpos($g,'BE')===0?'be':'')));
    ?>
    <tr>
      <?php if (showCol(0,$filter_cols,$selected_cols)): ?><td class="cp"><?php echo htmlspecialchars((string)$pd); ?></td><?php endif; ?>
      <?php if (showCol(1,$filter_cols,$selected_cols)): ?><td class="ca"><?php echo htmlspecialchars($s['admission_number']); ?></td><?php endif; ?>
      <?php if (showCol(2,$filter_cols,$selected_cols)): ?><td class="cn" style="font-weight:600;"><?php echo htmlspecialchars($s['full_name']); ?></td><?php endif; ?>
      <?php if (showCol(3,$filter_cols,$selected_cols)): ?><td class="cc"><?php echo htmlspecialchars($s['class_name']); ?></td><?php endif; ?>
      <?php foreach ($row['marks'] as $mi => $m):
        if (!showCol(4+$mi,$filter_cols,$selected_cols)) continue;
        if ($m==='ABS'): echo '<td class="abs">ABS</td>';
        elseif($m===null): echo '<td>-</td>';
        else: echo '<td>'.($m==floor($m)?(int)$m:number_format($m,1)).'</td>';
        endif;
      endforeach; ?>
      <?php if (showCol(4+$nc,$filter_cols,$selected_cols)): ?>
        <td class="ct"><?php echo $row['has'] ? ($row['tm']==floor($row['tm'])?(int)$row['tm']:number_format($row['tm'],1)) : '-'; ?></td>
      <?php endif; ?>
      <?php if (showCol(4+$nc+1,$filter_cols,$selected_cols)): ?>
        <td class="cav"><?php echo $row['has'] ? number_format($row['avg'],1).'%' : '-'; ?></td>
      <?php endif; ?>
      <?php if (showCol(4+$nc+2,$filter_cols,$selected_cols)): ?>
        <td class="cg <?php echo $gc; ?><?php echo $g==='ABS'?' abs':''; ?>"><?php echo $g; ?></td>
      <?php endif; ?>
    </tr>
    <?php endforeach; ?>

    <!-- ── TOTAL row — inside tbody so it renders AFTER all student rows ── -->
    <?php
    $span = (showCol(0,$filter_cols,$selected_cols)?1:0)+(showCol(1,$filter_cols,$selected_cols)?1:0)
           +(showCol(2,$filter_cols,$selected_cols)?1:0)+(showCol(3,$filter_cols,$selected_cols)?1:0);
    ?>
    <tr class="row-total">
      <?php if ($span > 0) echo '<td colspan="'.$span.'" style="text-align:left;padding:2px 4px;font-weight:800;">TOTAL</td>'; ?>
      <?php $gc=0;
      foreach($subj_totals as $si=>$c):
        $gc+=$c;
        if (showCol(4+$si,$filter_cols,$selected_cols))
          echo '<td>'.($c==floor($c)?(int)$c:number_format($c,2)).'</td>';
      endforeach; ?>
      <?php if (showCol(4+$nc,$filter_cols,$selected_cols)) echo '<td>'.($gc==floor($gc)?(int)$gc:number_format($gc,2)).'</td>'; ?>
      <?php if (showCol(4+$nc+1,$filter_cols,$selected_cols)) echo '<td></td>'; ?>
      <?php if (showCol(4+$nc+2,$filter_cols,$selected_cols)) echo '<td></td>'; ?>
    </tr>

    <!-- ── M.S row — inside tbody after TOTAL ── -->
    <tr class="row-ms">
      <?php if ($span > 0) echo '<td colspan="'.$span.'" style="text-align:left;padding:2px 4px;font-weight:800;">M.S</td>'; ?>
      <?php foreach($subj_totals as $si=>$c):
        $sit=$subj_sitters[$si]; $m=$sit>0?$c/$sit:0;
        if (showCol(4+$si,$filter_cols,$selected_cols))
          echo '<td>'.number_format($m,2).'</td>';
      endforeach; ?>
      <?php if (showCol(4+$nc,$filter_cols,$selected_cols))
        echo '<td>'.($grand_sit>0?number_format($grand_sum/$grand_sit,2):'0.00').'</td>'; ?>
      <?php if (showCol(4+$nc+1,$filter_cols,$selected_cols)) echo '<td></td>'; ?>
      <?php if (showCol(4+$nc+2,$filter_cols,$selected_cols)) echo '<td></td>'; ?>
    </tr>
  </tbody>
</table>

<p class="footer">
  Printed by <?php echo htmlspecialchars($school_name); ?> School Management System &nbsp;|&nbsp;
  <?php echo date('d M Y H:i'); ?> &nbsp;|&nbsp; Computer generated document.
</p>

<script>
// Auto-open print dialog when page loads — user just clicks Save as PDF
window.addEventListener('load', function() {
    setTimeout(function() { window.print(); }, 400);
});
</script>
</body>
</html>
