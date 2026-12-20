<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$exam_id = $_GET['exam_id'] ?? '';
$stream = $_GET['stream'] ?? '';

if (empty($exam_id)) {
    die("Exam ID is required");
}

// Get exam details
$stmt = $db->prepare("
    SELECT e.*, et.type_name, g.grade_name, t.term_name, ay.year_name
    FROM exams_new e
    JOIN exam_types et ON e.exam_type_id = et.id
    JOIN cbc_grades g ON e.grade_id = g.id
    JOIN terms t ON e.term_id = t.id
    JOIN academic_years ay ON e.academic_year_id = ay.id
    WHERE e.id = ?
");
$stmt->execute([$exam_id]);
$exam = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$exam) {
    die("Exam not found");
}

// Get school settings
$stmt = $db->query("SELECT * FROM school_settings WHERE id = 1");
$school = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

// Students in this grade (optionally filtered to one stream)
$query = "
    SELECT s.id, s.admission_number, s.first_name, s.last_name, c.stream_name
    FROM students s
    JOIN classes c ON s.class_id = c.id
    WHERE c.grade_level = ? AND s.status = 'active'
";
$params = [$exam['grade_name']];

if (!empty($stream)) {
    $query .= " AND c.stream_name = ?";
    $params[] = $stream;
}

$stmt = $db->prepare($query);
$stmt->execute($params);
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Marks are calculated from the actual results for this exam. exam_positions_new
// is only a cache of a ranking run, so we never depend on it being populated.
$stmt = $db->prepare("
    SELECT student_id,
           SUM(marks_obtained) AS obtained,
           SUM(total_marks) AS possible,
           COUNT(DISTINCT subject_id) AS subject_count
    FROM student_exam_results_new
    WHERE exam_id = ?
    GROUP BY student_id
");
$stmt->execute([$exam_id]);
$results_by_student = [];
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $results_by_student[$row['student_id']] = $row;
}

foreach ($students as &$student) {
    $r = $results_by_student[$student['id']] ?? null;
    $student['obtained'] = $r ? (float)$r['obtained'] : null;
    $student['possible'] = $r ? (float)$r['possible'] : 0;
    $student['subject_count'] = $r ? (int)$r['subject_count'] : 0;
    $student['average'] = ($r && (float)$r['possible'] > 0)
        ? round(((float)$r['obtained'] / (float)$r['possible']) * 100, 2)
        : null;
    $student['position'] = null;
}
unset($student);

// Competition ranking by average (equal averages share a position)
$ranked = array_values(array_filter($students, fn($s) => $s['average'] !== null));
usort($ranked, fn($a, $b) => $b['average'] <=> $a['average']);
$prev_average = null;
$position = 0;
foreach ($ranked as $i => $s) {
    if ($prev_average === null || $s['average'] != $prev_average) {
        $position = $i + 1;
        $prev_average = $s['average'];
    }
    foreach ($students as &$student) {
        if ($student['id'] === $s['id']) {
            $student['position'] = $position;
            break;
        }
    }
    unset($student);
}

// Display order: ranked first (best to worst), then unranked alphabetically
usort($students, function ($a, $b) {
    $pa = $a['position'] ?? PHP_INT_MAX;
    $pb = $b['position'] ?? PHP_INT_MAX;
    if ($pa !== $pb) {
        return $pa <=> $pb;
    }
    return [strtolower((string)$a['stream_name']), strtolower((string)$a['first_name'])]
        <=> [strtolower((string)$b['stream_name']), strtolower((string)$b['first_name'])];
});

// Summary figures
$total_students = count($students);
$ranked_count = count($ranked);
$averages = array_column($ranked, 'average');
$class_average = !empty($averages) ? round(array_sum($averages) / count($averages), 1) : null;

// School contact line for the document header
$meta_bits = [];
if (!empty($school['school_address'])) { $meta_bits[] = (string)$school['school_address']; }
if (!empty($school['school_phone']))   { $meta_bits[] = 'Tel: ' . (string)$school['school_phone']; }
if (!empty($school['school_email']))   { $meta_bits[] = (string)$school['school_email']; }
$school_meta = implode('  •  ', $meta_bits);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Grade Report - <?php echo htmlspecialchars($exam['exam_name']); ?></title>
    <style>
        /* Mirrors the system theme (mono-theme.css): Roboto, white surfaces,
           muted borders, solid-black accents. */
        :root {
            --mono-bg:            #f4f4f4;
            --mono-surface:       #ffffff;
            --mono-surface-2:     #f0f0f0;
            --mono-text:          #0f0f0f;
            --mono-text-2:        #4a4a4a;
            --mono-muted:         #7c7c7c;
            --mono-border:        #dedede;
            --mono-border-strong: #111111;
            --mono-solid:         #111111;
            --mono-on-solid:      #ffffff;
            --mono-hover:         #ededed;
            --mono-zebra:         #f7f7f7;
            --mono-shadow:        0 1px 2px rgba(0, 0, 0, .06), 0 10px 28px rgba(0, 0, 0, .07);
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: 'Roboto', 'Segoe UI', Arial, sans-serif;
            font-size: 13px;
            line-height: 1.5;
            color: var(--mono-text);
            background: var(--mono-bg);
            padding: 26px 16px 48px;
            -webkit-font-smoothing: antialiased;
        }

        .sheet {
            max-width: 1000px;
            margin: 0 auto;
            background: var(--mono-surface);
            border: 1px solid var(--mono-border);
            border-radius: 10px;
            box-shadow: var(--mono-shadow);
            padding: 28px 32px 34px;
        }

        /* ---------- Header ---------- */
        .doc-header {
            text-align: center;
            padding-bottom: 16px;
            border-bottom: 1px solid var(--mono-border);
        }

        .school-logo { width: 64px; height: 64px; object-fit: contain; }

        .school-name {
            font-size: 20px;
            font-weight: 600;
            letter-spacing: -0.2px;
            margin: 8px 0 2px;
            color: var(--mono-text);
        }

        .school-meta { font-size: 11px; color: var(--mono-muted); }

        /* ---------- Title block ---------- */
        .doc-title {
            text-align: center;
            margin: 22px 0 18px;
        }

        .doc-title h1 {
            font-size: 18px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.08em;
        }

        .doc-title .doc-subtitle {
            margin-top: 4px;
            font-size: 12px;
            color: var(--mono-text-2);
        }

        .chips {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 8px;
            margin-top: 12px;
        }

        .chip {
            display: inline-block;
            padding: 3px 11px;
            border: 1px solid var(--mono-border);
            border-radius: 999px;
            background: var(--mono-surface-2);
            color: var(--mono-text-2);
            font-size: 11px;
        }

        .chip strong { color: var(--mono-text); font-weight: 600; }

        /* ---------- Table ---------- */
        .report-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 4px;
        }

        .report-table th {
            background: var(--mono-surface-2);
            color: var(--mono-text-2);
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            text-align: left;
            padding: 10px 12px;
            border-bottom: 1px solid var(--mono-border);
            white-space: nowrap;
        }

        .report-table td {
            padding: 9px 12px;
            border-bottom: 1px solid var(--mono-border);
            font-size: 12.5px;
        }

        .report-table tbody tr:nth-child(even) { background: var(--mono-zebra); }
        .report-table tbody tr:hover { background: var(--mono-hover); }

        .col-num { text-align: center; width: 92px; }
        .col-position { width: 84px; }

        .rank { font-weight: 600; font-variant-numeric: tabular-nums; }
        .muted { color: var(--mono-muted); }

        .empty-row td {
            text-align: center;
            color: var(--mono-muted);
            padding: 28px 12px;
        }

        /* ---------- Footer ---------- */
        .doc-footer {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            gap: 16px;
            margin-top: 20px;
            padding-top: 14px;
            border-top: 1px solid var(--mono-border);
            font-size: 11px;
            color: var(--mono-muted);
        }

        .doc-footer strong { color: var(--mono-text); font-weight: 600; }

        /* ---------- Print button ---------- */
        .print-btn {
            position: fixed;
            top: 18px;
            right: 18px;
            height: 30px;
            padding: 0 16px;
            background: var(--mono-solid);
            color: var(--mono-on-solid);
            border: 1px solid var(--mono-border-strong);
            border-radius: 6px;
            font-family: inherit;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            box-shadow: none;
        }

        .print-btn:hover { background: var(--mono-text-2); }

        /* ---------- Print ---------- */
        @page { size: A4; margin: 12mm; }

        @media print {
            body { background: #fff; padding: 0; font-size: 11px; }
            .no-print { display: none !important; }
            .sheet {
                max-width: none;
                border: none;
                border-radius: 0;
                box-shadow: none;
                padding: 0;
            }
            .report-table thead { display: table-header-group; }
            .report-table tr { page-break-inside: avoid; }
            .report-table th,
            .chip,
            .report-table tbody tr:nth-child(even) {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
        }
    </style>
</head>
<body>
    <button class="print-btn no-print" onclick="window.print()">Print Report</button>

    <div class="sheet">
        <div class="doc-header">
            <?php if (!empty($school['school_logo']) && file_exists($school['school_logo'])): ?>
                <img src="<?php echo htmlspecialchars($school['school_logo']); ?>" alt="Logo" class="school-logo">
            <?php endif; ?>
            <div class="school-name"><?php echo htmlspecialchars($school['school_name'] ?? 'School Name'); ?></div>
            <?php if ($school_meta !== ''): ?>
                <div class="school-meta"><?php echo htmlspecialchars($school_meta); ?></div>
            <?php endif; ?>
        </div>

        <div class="doc-title">
            <h1>Grade Report</h1>
            <div class="doc-subtitle"><?php echo htmlspecialchars($exam['exam_name']); ?></div>
            <div class="chips">
                <span class="chip">Grade: <strong><?php echo htmlspecialchars($exam['grade_name']); ?></strong></span>
                <span class="chip">Stream: <strong><?php echo $stream !== '' ? htmlspecialchars($stream) : 'All'; ?></strong></span>
                <span class="chip">Term: <strong><?php echo htmlspecialchars($exam['term_name']); ?></strong></span>
                <span class="chip">Year: <strong><?php echo htmlspecialchars($exam['year_name']); ?></strong></span>
            </div>
        </div>

        <table class="report-table">
            <thead>
                <tr>
                    <th class="col-position">Position</th>
                    <th>Admission No.</th>
                    <th>Student Name</th>
                    <th>Stream</th>
                    <th class="col-num">Total Marks</th>
                    <th class="col-num">Average %</th>
                    <th class="col-num">Subjects</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($students)): ?>
                <tr class="empty-row">
                    <td colspan="7">No active students found for this grade.</td>
                </tr>
                <?php else: ?>
                    <?php foreach ($students as $student): ?>
                    <tr>
                        <td class="rank"><?php echo $student['position'] !== null ? (int)$student['position'] : '<span class="muted">—</span>'; ?></td>
                        <td><?php echo htmlspecialchars($student['admission_number']); ?></td>
                        <td><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></td>
                        <td><?php echo htmlspecialchars($student['stream_name'] ?: '—'); ?></td>
                        <td class="col-num"><?php echo $student['obtained'] !== null ? number_format($student['obtained'], 0) . ' / ' . number_format($student['possible'], 0) : '<span class="muted">—</span>'; ?></td>
                        <td class="col-num"><?php echo $student['average'] !== null ? number_format($student['average'], 1) . '%' : '<span class="muted">—</span>'; ?></td>
                        <td class="col-num"><?php echo $student['subject_count'] > 0 ? (int)$student['subject_count'] : '<span class="muted">—</span>'; ?></td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <div class="doc-footer">
            <div>
                Students listed: <strong><?php echo $total_students; ?></strong>
                &nbsp;•&nbsp; Ranked: <strong><?php echo $ranked_count; ?></strong>
                <?php if ($class_average !== null): ?>
                &nbsp;•&nbsp; Class Average: <strong><?php echo number_format($class_average, 1); ?>%</strong>
                <?php endif; ?>
            </div>
            <div>Generated on <?php echo date('d M Y, g:i A'); ?></div>
        </div>
    </div>
</body>
</html>
