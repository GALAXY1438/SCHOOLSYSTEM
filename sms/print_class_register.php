<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

$grade_id = $_GET['grade_id'] ?? '';
$stream = $_GET['stream'] ?? '';

if (empty($grade_id)) {
    die("Grade is required");
}

// Get grade details
$stmt = $db->prepare("SELECT * FROM cbc_grades WHERE id = ?");
$stmt->execute([$grade_id]);
$grade = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

if (empty($grade)) {
    die("Grade not found");
}

// Get school settings
$school = $db->query("SELECT * FROM school_settings WHERE id = 1")->fetch(PDO::FETCH_ASSOC) ?: [];

// Get students
$query = "SELECT s.*, c.class_name, c.stream_name
          FROM students s
          JOIN classes c ON s.class_id = c.id
          WHERE c.grade_level = ? AND s.status = 'active'";
$params = [$grade['grade_name']];

if (!empty($stream)) {
    $query .= " AND c.stream_name = ?";
    $params[] = $stream;
}

$query .= " ORDER BY c.stream_name, s.first_name, s.last_name";

$stmt = $db->prepare($query);
$stmt->execute($params);
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);

$grade_name = (string)($grade['grade_name'] ?? '');
$school_name = (string)($school['school_name'] ?? 'School Name');

// School contact line for the document header
$meta_bits = [];
if (!empty($school['school_address'])) { $meta_bits[] = (string)$school['school_address']; }
if (!empty($school['school_phone']))   { $meta_bits[] = 'Tel: ' . (string)$school['school_phone']; }
if (!empty($school['school_email']))   { $meta_bits[] = (string)$school['school_email']; }
$school_meta = implode('  •  ', $meta_bits);

// Academic period line
$period_bits = [];
if (!empty($school['academic_year'])) { $period_bits[] = 'Academic Year ' . (string)$school['academic_year']; }
if (!empty($school['current_term']))  { $period_bits[] = 'Term ' . (string)$school['current_term']; }
$academic_period = implode('  •  ', $period_bits);

// Headcount breakdown
$total = count($students);
$male = 0;
$female = 0;
foreach ($students as $s) {
    $g = strtolower(trim((string)($s['gender'] ?? '')));
    if ($g === 'male' || $g === 'm') { $male++; }
    elseif ($g === 'female' || $g === 'f') { $female++; }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Class Register - <?php echo htmlspecialchars($grade_name); ?></title>
    <style>
        :root {
            --ink:        #111827;
            --ink-soft:   #374151;
            --muted:      #6b7280;
            --line:       #d1d5db;
            --line-soft:  #e8eaee;
            --zebra:      #f7f9fc;
            --accent:     #1e3a8a;
            --accent-2:   #2563eb;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: 'Inter', 'Roboto', system-ui, -apple-system, 'Segoe UI', Arial, sans-serif;
            font-size: 12px;
            color: var(--ink);
            background: #eceff3;
            padding: 26px 16px 40px;
            -webkit-font-smoothing: antialiased;
        }

        .page {
            position: relative;
            max-width: 820px;
            margin: 0 auto;
            background: #ffffff;
            padding: 30px 34px 36px;
            border-radius: 10px;
            box-shadow: 0 8px 30px rgba(15, 23, 42, .12);
            overflow: hidden;
        }

        /* Top accent rule */
        .page::before {
            content: '';
            position: absolute;
            top: 0; left: 0; right: 0;
            height: 6px;
            background: linear-gradient(90deg, var(--accent) 0%, var(--accent-2) 100%);
        }

        /* ---------- Document header ---------- */
        .doc-header { text-align: center; padding-top: 6px; }
        .school-logo { width: 72px; height: 72px; object-fit: contain; margin-bottom: 10px; }
        .school-name {
            font-size: 25px;
            font-weight: 800;
            letter-spacing: .02em;
            text-transform: uppercase;
            color: var(--ink);
            line-height: 1.15;
        }
        .school-motto {
            font-size: 12px;
            font-style: italic;
            color: var(--muted);
            margin-top: 3px;
        }
        .school-meta {
            font-size: 11px;
            color: var(--muted);
            margin-top: 7px;
            line-height: 1.5;
        }
        .header-rule {
            height: 2px;
            background: var(--ink);
            margin-top: 16px;
        }
        .header-rule.thin {
            height: 1px;
            background: var(--line);
            margin-top: 3px;
        }

        /* ---------- Title ---------- */
        .doc-title { text-align: center; margin: 22px 0 18px; }
        .doc-title .t {
            font-size: 17px;
            font-weight: 800;
            letter-spacing: .18em;
            text-transform: uppercase;
            color: var(--ink);
            padding-left: .18em;
        }
        .doc-title .sub {
            margin-top: 9px;
            display: flex;
            justify-content: center;
            align-items: center;
            flex-wrap: wrap;
            gap: 7px;
        }
        .chip {
            display: inline-block;
            padding: 4px 12px;
            border: 1px solid var(--line);
            border-radius: 999px;
            background: #f3f4f6;
            font-size: 11.5px;
            font-weight: 600;
            color: var(--ink-soft);
            letter-spacing: .02em;
        }
        .chip.accent {
            background: var(--accent);
            border-color: var(--accent);
            color: #ffffff;
        }

        /* ---------- Table ---------- */
        .register-table {
            width: 100%;
            border-collapse: collapse;
            border: 1px solid var(--line);
            border-radius: 6px;
            overflow: hidden;
        }
        .register-table thead th {
            background: var(--accent);
            color: #ffffff;
            padding: 11px 10px;
            text-align: left;
            font-size: 10.5px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .07em;
            white-space: nowrap;
            border-right: 1px solid rgba(255, 255, 255, .16);
        }
        .register-table thead th:last-child { border-right: none; }
        .register-table td {
            padding: 10px 10px;
            border-bottom: 1px solid var(--line-soft);
            font-size: 12.5px;
            color: var(--ink);
            vertical-align: middle;
        }
        .register-table tbody tr:nth-child(even) td { background: var(--zebra); }
        .register-table tbody tr:last-child td { border-bottom: 1px solid var(--line); }
        .register-table .name { font-weight: 600; }

        .col-num { width: 44px; text-align: center !important; color: var(--muted) !important; }
        .col-adm { width: 118px; }
        .col-gender { width: 74px; text-align: center; }
        .col-stream { width: 74px; text-align: center; }
        .col-type { width: 118px; }
        .col-sign { width: 150px; }

        /* ---------- Summary ---------- */
        .summary {
            display: flex;
            justify-content: space-between;
            align-items: stretch;
            gap: 14px;
            flex-wrap: wrap;
            margin-top: 22px;
        }
        .stats { display: flex; gap: 12px; flex-wrap: wrap; }
        .stat {
            border: 1px solid var(--line);
            border-radius: 8px;
            padding: 9px 16px;
            min-width: 104px;
            background: #ffffff;
        }
        .stat .label {
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .07em;
            color: var(--muted);
        }
        .stat .value {
            font-size: 19px;
            font-weight: 800;
            color: var(--ink);
            line-height: 1.15;
            margin-top: 3px;
        }
        .generated {
            align-self: flex-end;
            font-size: 11px;
            color: var(--muted);
            text-align: right;
            line-height: 1.6;
        }

        /* ---------- Sign-off ---------- */
        .sign-off {
            display: flex;
            gap: 40px;
            flex-wrap: wrap;
            margin-top: 40px;
        }
        .sign-off .line {
            flex: 1;
            min-width: 220px;
            border-top: 1px solid var(--ink);
            padding-top: 6px;
            font-size: 11px;
            color: var(--ink-soft);
            letter-spacing: .02em;
        }

        .empty {
            text-align: center;
            color: var(--muted);
            padding: 40px 20px;
            border: 1px dashed var(--line);
            border-radius: 8px;
            font-size: 13px;
        }

        /* ---------- Print button ---------- */
        .print-btn {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 11px 22px;
            background: var(--accent);
            color: #ffffff;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 700;
            font-size: 13px;
            letter-spacing: .02em;
            box-shadow: 0 6px 18px rgba(30, 58, 138, .32);
            transition: filter .15s ease, transform .15s ease;
        }
        .print-btn:hover { filter: brightness(1.08); }
        .print-btn:active { transform: translateY(1px); }

        /* ---------- Print ---------- */
        @page { size: A4; margin: 12mm; }

        @media print {
            body { background: #fff; padding: 0; }
            .no-print { display: none !important; }
            .page {
                max-width: 100%;
                box-shadow: none;
                border-radius: 0;
                padding: 0;
            }
            .page::before { display: none; }
            thead { display: table-header-group; }
            tr { page-break-inside: avoid; }
            .register-table thead th,
            .register-table tbody tr:nth-child(even) td,
            .chip.accent {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
        }
    </style>
</head>
<body>
    <button class="print-btn no-print" onclick="window.print()">Print Register</button>

    <div class="page">
        <div class="doc-header">
            <?php if (!empty($school['school_logo']) && file_exists((string)$school['school_logo'])): ?>
                <img src="<?php echo htmlspecialchars((string)$school['school_logo']); ?>" alt="Logo" class="school-logo">
            <?php endif; ?>
            <div class="school-name"><?php echo htmlspecialchars($school_name); ?></div>
            <?php if (!empty($school['school_motto'])): ?>
                <div class="school-motto"><?php echo htmlspecialchars((string)$school['school_motto']); ?></div>
            <?php endif; ?>
            <?php if ($school_meta !== ''): ?>
                <div class="school-meta"><?php echo htmlspecialchars($school_meta); ?></div>
            <?php endif; ?>
            <div class="header-rule"></div>
            <div class="header-rule thin"></div>
        </div>

        <div class="doc-title">
            <div class="t">Class Register</div>
            <div class="sub">
                <span class="chip accent"><?php echo htmlspecialchars($grade_name); ?></span>
                <?php if ($stream !== ''): ?>
                    <span class="chip">Stream <?php echo htmlspecialchars((string)$stream); ?></span>
                <?php endif; ?>
                <?php if ($academic_period !== ''): ?>
                    <span class="chip"><?php echo htmlspecialchars($academic_period); ?></span>
                <?php endif; ?>
            </div>
        </div>

        <?php if (empty($students)): ?>
            <div class="empty">No active students found for this class<?php echo $stream !== '' ? ' and stream' : ''; ?>.</div>
        <?php else: ?>
            <table class="register-table">
                <thead>
                    <tr>
                        <th class="col-num">#</th>
                        <th class="col-adm">Admission No.</th>
                        <th>Student Name</th>
                        <th class="col-gender">Gender</th>
                        <th class="col-stream">Stream</th>
                        <th class="col-type">Type</th>
                        <th class="col-sign">Signature</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $counter = 1; ?>
                    <?php foreach ($students as $student): ?>
                    <tr>
                        <td class="col-num"><?php echo $counter++; ?></td>
                        <td><?php echo htmlspecialchars((string)($student['admission_number'] ?? '')); ?></td>
                        <td class="name"><?php echo htmlspecialchars(trim((string)($student['first_name'] ?? '') . ' ' . (string)($student['last_name'] ?? ''))); ?></td>
                        <td class="col-gender"><?php echo htmlspecialchars((string)($student['gender'] ?? '')); ?></td>
                        <td class="col-stream"><?php echo htmlspecialchars((string)($student['stream_name'] ?? 'N/A')); ?></td>
                        <td><?php echo htmlspecialchars((string)($student['student_type'] ?? '')); ?></td>
                        <td></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <div class="summary">
                <div class="stats">
                    <div class="stat">
                        <div class="label">Total</div>
                        <div class="value"><?php echo $total; ?></div>
                    </div>
                    <div class="stat">
                        <div class="label">Male</div>
                        <div class="value"><?php echo $male; ?></div>
                    </div>
                    <div class="stat">
                        <div class="label">Female</div>
                        <div class="value"><?php echo $female; ?></div>
                    </div>
                </div>
                <div class="generated">
                    Generated on<br>
                    <strong><?php echo date('d M Y, g:i A'); ?></strong>
                </div>
            </div>

            <div class="sign-off">
                <div class="line">Class Teacher's Signature</div>
                <div class="line">Head Teacher / Date</div>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>
