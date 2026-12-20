<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();
$school = getSchoolSettings();

// Null-safe number formatter (AVG() returns NULL when there are no marks).
function ea_num($value, $decimals = 1): string
{
    return ($value === null || $value === '') ? '-' : number_format((float)$value, $decimals);
}

// Exams that have results entered — used to pick which exam to report on.
$exams = $db->query("
    SELECT e.id, e.exam_name, e.exam_date, e.created_at,
           et.type_name, g.grade_name, g.grade_number,
           t.term_name, ay.year_name,
           COUNT(DISTINCT ser.student_id) AS students
    FROM exams_new e
    JOIN exam_types et ON e.exam_type_id = et.id
    JOIN cbc_grades g ON e.grade_id = g.id
    JOIN terms t ON e.term_id = t.id
    JOIN academic_years ay ON e.academic_year_id = ay.id
    LEFT JOIN student_exam_results_new ser ON ser.exam_id = e.id
    GROUP BY e.id, et.type_name, g.grade_name, g.grade_number, t.term_name, ay.year_name
    HAVING COUNT(DISTINCT ser.student_id) > 0
    ORDER BY e.created_at DESC
")->fetchAll(PDO::FETCH_ASSOC);

// Selected exam (falls back to the most recent one with results).
$selected_id = isset($_GET['exam_id']) ? (int)$_GET['exam_id'] : 0;
$selected = null;
foreach ($exams as $ex) {
    if ((int)$ex['id'] === $selected_id) {
        $selected = $ex;
        break;
    }
}
if (!$selected && !empty($exams)) {
    $selected = $exams[0];
    $selected_id = (int)$selected['id'];
}

$summary      = ['students' => 0, 'avg_pct' => null, 'avg_marks' => null];
$subjects     = [];
$classes      = [];
$top_students = [];

if ($selected) {
    // Overall totals for this exam.
    $stmt = $db->prepare("
        SELECT COUNT(DISTINCT student_id) AS students,
               AVG(percentage) AS avg_pct,
               AVG(marks_obtained) AS avg_marks
        FROM student_exam_results_new
        WHERE exam_id = ?
    ");
    $stmt->execute([$selected_id]);
    $summary = $stmt->fetch(PDO::FETCH_ASSOC) ?: $summary;

    // Subject performance, best first.
    $stmt = $db->prepare("
        SELECT s.subject_name,
               COUNT(DISTINCT ser.student_id) AS students,
               AVG(ser.percentage) AS avg_pct,
               AVG(ser.marks_obtained) AS avg_marks
        FROM student_exam_results_new ser
        JOIN subjects s ON s.id = ser.subject_id
        WHERE ser.exam_id = ?
        GROUP BY s.id, s.subject_name
        ORDER BY avg_pct DESC
    ");
    $stmt->execute([$selected_id]);
    $subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Class performance, best first.
    $stmt = $db->prepare("
        SELECT c.class_name,
               COUNT(DISTINCT ser.student_id) AS students,
               AVG(ser.percentage) AS avg_pct
        FROM student_exam_results_new ser
        JOIN students st ON st.id = ser.student_id
        JOIN classes c ON c.id = st.class_id
        WHERE ser.exam_id = ?
        GROUP BY c.id, c.class_name
        ORDER BY avg_pct DESC
    ");
    $stmt->execute([$selected_id]);
    $classes = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Top students by average across subjects in this exam.
    $stmt = $db->prepare("
        SELECT st.first_name, st.last_name, st.admission_number,
               c.class_name,
               AVG(ser.percentage) AS avg_pct,
               SUM(ser.marks_obtained) AS total_marks,
               COUNT(*) AS subjects
        FROM student_exam_results_new ser
        JOIN students st ON st.id = ser.student_id
        LEFT JOIN classes c ON c.id = st.class_id
        WHERE ser.exam_id = ?
        GROUP BY st.id, st.first_name, st.last_name, st.admission_number, c.class_name
        ORDER BY avg_pct DESC
        LIMIT 10
    ");
    $stmt->execute([$selected_id]);
    $top_students = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$best_subject = $subjects[0] ?? null;
$weak_subject = count($subjects) > 1 ? $subjects[count($subjects) - 1] : null;
$best_class   = $classes[0] ?? null;
$top_student  = $top_students[0] ?? null;

// Bar width helper (relative to the highest value in a set).
function ea_bar_width($value, $max): float
{
    if ($max <= 0 || $value === null) {
        return 0;
    }
    return max(2, min(100, ((float)$value / (float)$max) * 100));
}
$max_subject_pct = 0;
foreach ($subjects as $s) {
    $max_subject_pct = max($max_subject_pct, (float)$s['avg_pct']);
}
$max_class_pct = 0;
foreach ($classes as $c) {
    $max_class_pct = max($max_class_pct, (float)$c['avg_pct']);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Exam Performance Summary</title>
    <script>(function(){try{var m=localStorage.getItem('sms_theme')||'system';var t=(m==='light'||m==='dark')?m:((window.matchMedia&&window.matchMedia('(prefers-color-scheme: dark)').matches)?'dark':'light');document.documentElement.setAttribute('data-theme-mode',m);document.documentElement.setAttribute('data-theme',t);}catch(e){}})();</script>
    <link href="assets/css/icons.css?v=3" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/mono-theme.css?v=9">
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 16px;
            background: var(--bg-page, #f4f4f4);
            color: var(--text-primary, #0f0f0f);
            font-family: 'Roboto', system-ui, -apple-system, 'Segoe UI', Arial, sans-serif;
            font-size: 13px;
            line-height: 1.45;
        }
        .ea-wrap { max-width: 1080px; margin: 0 auto; }

        /* Filter bar */
        .ea-filter { display: flex; align-items: flex-end; gap: 12px; flex-wrap: wrap; margin-bottom: 14px; }
        .ea-filter label { display: flex; flex-direction: column; gap: 5px; font-size: 10.5px; font-weight: 600; text-transform: uppercase; letter-spacing: .05em; color: var(--text-muted); }
        .ea-filter select { min-width: 340px; max-width: 100%; padding: 9px 10px; font-family: inherit; font-size: 13px; color: var(--text-primary); background: var(--bg-input, #fff); border: 1px solid var(--border-color); border-radius: 8px; }
        .ea-btn { display: inline-flex; align-items: center; gap: 8px; padding: 10px 16px; font-family: inherit; font-size: 13px; font-weight: 600; color: var(--text-active-nav); background: var(--color-primary); border: 1px solid var(--color-primary); border-radius: 8px; cursor: pointer; }
        .ea-btn:hover { opacity: .9; }
        .ea-btn .mi { font-size: 16px; }

        /* Report header */
        .ea-head { display: flex; flex-wrap: wrap; gap: 16px 28px; justify-content: space-between; padding: 18px; background: var(--bg-card); border: 1px solid var(--border-color); border-radius: 12px; box-shadow: var(--shadow-card); margin-bottom: 14px; }
        .ea-head h1 { margin: 0 0 3px; font-size: 18px; }
        .ea-head .ea-school { margin: 0; font-size: 12.5px; color: var(--text-secondary); font-weight: 600; }
        .ea-head .ea-gen { margin: 2px 0 0; font-size: 11.5px; color: var(--text-muted); }
        .ea-meta { display: grid; grid-template-columns: repeat(2, minmax(120px, auto)); gap: 6px 26px; align-content: start; }
        .ea-meta span { display: block; font-size: 10px; text-transform: uppercase; letter-spacing: .05em; color: var(--text-muted); }
        .ea-meta strong { font-size: 13px; }

        /* Summary tiles */
        .ea-tiles { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 12px; margin-bottom: 14px; }
        .ea-tile { padding: 14px 16px; background: var(--bg-card); border: 1px solid var(--border-color); border-radius: 10px; box-shadow: var(--shadow-card); }
        .ea-tile .k { font-size: 10.5px; text-transform: uppercase; letter-spacing: .05em; color: var(--text-muted); margin-bottom: 7px; }
        .ea-tile .v { font-size: 22px; font-weight: 700; }

        /* Highlights */
        .ea-callouts { display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 12px; margin-bottom: 14px; }
        .ea-callout { display: flex; gap: 11px; align-items: flex-start; padding: 12px 14px; background: var(--bg-card); border: 1px solid var(--border-color); border-left: 3px solid var(--mono-border-strong, #111); border-radius: 8px; }
        .ea-callout .mi { font-size: 19px; color: var(--text-secondary); flex: 0 0 auto; }
        .ea-callout .k { font-size: 10px; text-transform: uppercase; letter-spacing: .05em; color: var(--text-muted); }
        .ea-callout .v { font-size: 14px; font-weight: 600; }
        .ea-callout .d { font-size: 11.5px; color: var(--text-muted); }

        /* Cards / tables */
        .ea-card { background: var(--bg-card); border: 1px solid var(--border-color); border-radius: 12px; box-shadow: var(--shadow-card); margin-bottom: 14px; overflow: hidden; }
        .ea-card h2 { margin: 0; padding: 13px 16px; font-size: 14px; border-bottom: 1px solid var(--border-color); }
        table { width: 100%; border-collapse: collapse; font-size: 12.5px; }
        th, td { padding: 9px 16px; text-align: left; border-bottom: 1px solid var(--border-color); }
        th { font-size: 10px; text-transform: uppercase; letter-spacing: .05em; color: var(--text-muted); font-weight: 600; background: var(--bg-hover); }
        tr:last-child td { border-bottom: none; }
        .num { text-align: right; }
        .rank { display: inline-flex; width: 22px; height: 22px; align-items: center; justify-content: center; border-radius: 50%; background: var(--bg-hover); font-weight: 700; font-size: 11.5px; }
        .rank.top { background: var(--color-primary); color: var(--text-active-nav); }
        .bar { height: 6px; border-radius: 3px; background: var(--bg-hover); overflow: hidden; min-width: 60px; }
        .bar > i { display: block; height: 100%; background: var(--color-primary); }
        .ea-empty { padding: 44px 20px; text-align: center; color: var(--text-muted); background: var(--bg-card); border: 1px solid var(--border-color); border-radius: 12px; }
        .ea-empty .mi { display: block; font-size: 38px; margin-bottom: 10px; }

        @media print {
            body { padding: 0; background: #fff; }
            .no-print { display: none !important; }
            .ea-head, .ea-tile, .ea-card, .ea-callout { box-shadow: none !important; background: #fff !important; border: 1px solid #cfcfcf !important; }
            .ea-head, .ea-tiles, .ea-callouts, .ea-card { page-break-inside: avoid; }
            .ea-card h2, th { background: #f2f2f2 !important; }
            .rank.top, .bar > i { background: #000 !important; color: #fff !important; }
        }
    </style>
</head>
<body>
<div class="ea-wrap">

    <?php if (empty($exams)): ?>
        <div class="ea-empty">
            <span class="mi mi-assessment"></span>
            No exam results have been entered yet, so there is nothing to report.
        </div>
    <?php else: ?>

    <!-- Exam filter + print -->
    <form class="ea-filter no-print" method="get" action="">
        <label>
            Choose exam
            <select name="exam_id" onchange="this.form.submit()">
                <?php foreach ($exams as $ex): ?>
                    <option value="<?php echo (int)$ex['id']; ?>" <?php echo (int)$ex['id'] === $selected_id ? 'selected' : ''; ?>>
                        <?php
                        echo htmlspecialchars(
                            $ex['exam_name'] . ' — ' . $ex['grade_name'] . ' · ' . $ex['type_name']
                            . ' · ' . $ex['term_name'] . ' ' . $ex['year_name']
                            . ' (' . (int)$ex['students'] . ' students)'
                        );
                        ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <button type="button" class="ea-btn" onclick="eaPrint()">
            <span class="mi mi-print"></span> Print report
        </button>
    </form>

    <!-- Report header -->
    <div class="ea-head">
        <div>
            <h1>Exam Performance Summary</h1>
            <p class="ea-school"><span class="mi mi-school"></span> <?php echo htmlspecialchars($school['school_name'] ?? 'School'); ?></p>
            <p class="ea-gen">Generated <?php echo date('d M Y, H:i'); ?></p>
        </div>
        <div class="ea-meta">
            <div><span>Exam</span><strong><?php echo htmlspecialchars($selected['exam_name']); ?></strong></div>
            <div><span>Grade</span><strong><?php echo htmlspecialchars($selected['grade_name']); ?></strong></div>
            <div><span>Type</span><strong><?php echo htmlspecialchars($selected['type_name']); ?></strong></div>
            <div><span>Term</span><strong><?php echo htmlspecialchars($selected['term_name'] . ' ' . $selected['year_name']); ?></strong></div>
        </div>
    </div>

    <!-- Summary tiles -->
    <div class="ea-tiles">
        <div class="ea-tile">
            <div class="k">Students assessed</div>
            <div class="v"><?php echo (int)$summary['students']; ?></div>
        </div>
        <div class="ea-tile">
            <div class="k">Mean score</div>
            <div class="v"><?php echo ea_num($summary['avg_pct']) . '%'; ?></div>
        </div>
        <div class="ea-tile">
            <div class="k">Mean marks</div>
            <div class="v"><?php echo ea_num($summary['avg_marks']); ?></div>
        </div>
        <div class="ea-tile">
            <div class="k">Subjects assessed</div>
            <div class="v"><?php echo count($subjects); ?></div>
        </div>
    </div>

    <!-- Highlights -->
    <div class="ea-callouts">
        <?php if ($best_subject): ?>
        <div class="ea-callout">
            <span class="mi mi-emoji_events"></span>
            <div>
                <div class="k">Top subject</div>
                <div class="v"><?php echo htmlspecialchars($best_subject['subject_name']); ?></div>
                <div class="d"><?php echo ea_num($best_subject['avg_pct']) . '% mean'; ?></div>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($best_class): ?>
        <div class="ea-callout">
            <span class="mi mi-workspace_premium"></span>
            <div>
                <div class="k">Best class</div>
                <div class="v"><?php echo htmlspecialchars($best_class['class_name']); ?></div>
                <div class="d"><?php echo ea_num($best_class['avg_pct']) . '% mean'; ?></div>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($top_student): ?>
        <div class="ea-callout">
            <span class="mi mi-person"></span>
            <div>
                <div class="k">Top student</div>
                <div class="v"><?php echo htmlspecialchars($top_student['first_name'] . ' ' . $top_student['last_name']); ?></div>
                <div class="d"><?php echo ea_num($top_student['avg_pct']) . '% mean' . ($top_student['admission_number'] ? ' · ' . htmlspecialchars($top_student['admission_number']) : ''); ?></div>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($weak_subject): ?>
        <div class="ea-callout">
            <span class="mi mi-warning"></span>
            <div>
                <div class="k">Needs attention</div>
                <div class="v"><?php echo htmlspecialchars($weak_subject['subject_name']); ?></div>
                <div class="d">Lowest mean at <?php echo ea_num($weak_subject['avg_pct']) . '%'; ?></div>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- Top subjects -->
    <section class="ea-card">
        <h2>Top performing subjects</h2>
        <table>
            <thead>
                <tr>
                    <th style="width:46px;">#</th>
                    <th>Subject</th>
                    <th class="num">Students</th>
                    <th class="num">Mean %</th>
                    <th class="num">Mean marks</th>
                    <th style="width:16%;">Relative</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($subjects)): ?>
                    <tr><td colspan="6" style="text-align:center; color: var(--text-muted); padding: 18px;">No subject results for this exam.</td></tr>
                <?php else: ?>
                    <?php foreach ($subjects as $i => $s): ?>
                    <tr>
                        <td><span class="rank <?php echo $i === 0 ? 'top' : ''; ?>"><?php echo $i + 1; ?></span></td>
                        <td><?php echo htmlspecialchars($s['subject_name']); ?></td>
                        <td class="num"><?php echo (int)$s['students']; ?></td>
                        <td class="num"><?php echo ea_num($s['avg_pct']) . '%'; ?></td>
                        <td class="num"><?php echo ea_num($s['avg_marks']); ?></td>
                        <td><span class="bar"><i style="width: <?php echo ea_bar_width($s['avg_pct'], $max_subject_pct); ?>%"></i></span></td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </section>

    <!-- Best classes -->
    <section class="ea-card">
        <h2>Best performing classes</h2>
        <table>
            <thead>
                <tr>
                    <th style="width:46px;">#</th>
                    <th>Class</th>
                    <th class="num">Students</th>
                    <th class="num">Mean %</th>
                    <th style="width:16%;">Relative</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($classes)): ?>
                    <tr><td colspan="5" style="text-align:center; color: var(--text-muted); padding: 18px;">No class results for this exam.</td></tr>
                <?php else: ?>
                    <?php foreach ($classes as $i => $c): ?>
                    <tr>
                        <td><span class="rank <?php echo $i === 0 ? 'top' : ''; ?>"><?php echo $i + 1; ?></span></td>
                        <td><?php echo htmlspecialchars($c['class_name']); ?></td>
                        <td class="num"><?php echo (int)$c['students']; ?></td>
                        <td class="num"><?php echo ea_num($c['avg_pct']) . '%'; ?></td>
                        <td><span class="bar"><i style="width: <?php echo ea_bar_width($c['avg_pct'], $max_class_pct); ?>%"></i></span></td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </section>

    <!-- Top students -->
    <section class="ea-card">
        <h2>Top students</h2>
        <table>
            <thead>
                <tr>
                    <th style="width:46px;">#</th>
                    <th>Student</th>
                    <th>Adm. no.</th>
                    <th>Class</th>
                    <th class="num">Subjects</th>
                    <th class="num">Mean %</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($top_students)): ?>
                    <tr><td colspan="6" style="text-align:center; color: var(--text-muted); padding: 18px;">No student results for this exam.</td></tr>
                <?php else: ?>
                    <?php foreach ($top_students as $i => $t): ?>
                    <tr>
                        <td><span class="rank <?php echo $i === 0 ? 'top' : ''; ?>"><?php echo $i + 1; ?></span></td>
                        <td><?php echo htmlspecialchars($t['first_name'] . ' ' . $t['last_name']); ?></td>
                        <td><?php echo htmlspecialchars($t['admission_number'] ?? '-'); ?></td>
                        <td><?php echo htmlspecialchars($t['class_name'] ?? '-'); ?></td>
                        <td class="num"><?php echo (int)$t['subjects']; ?></td>
                        <td class="num"><?php echo ea_num($t['avg_pct']) . '%'; ?></td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </section>

    <?php endif; ?>
</div>

<script>
    // Print just this report. When embedded (iframe) we ask the parent to print
    // only this frame, after temporarily expanding it so nothing is clipped.
    function eaPrint() {
        try {
            if (window.frameElement && window.parent && typeof window.parent.smsPrintFrame === 'function') {
                window.parent.smsPrintFrame(window.frameElement);
                return;
            }
        } catch (e) { /* cross-origin or no parent */ }
        window.print();
    }
</script>
</body>
</html>
