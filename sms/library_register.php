<?php
/**
 * Library — printable Book Register.
 *
 * Gives the borrower (or a whole class) a signed record of the books they have
 * borrowed: the grade/class, the student, the book codes, the condition of each
 * book and the issue / return (due) dates.
 *
 * Filters (all optional):
 *   ?borrower_ref=<admission no.>   one borrower
 *   ?class_id=<id>                  every borrower in a class
 *   ?all=1                          every book currently out
 *   &include_returned=1             also list books already returned
 *   &print=1                        open the print dialog automatically
 */
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';
require_once 'includes/library_core.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();
library_ensure($db);

$is_super = ($_SESSION['role'] ?? '') === 'super_admin';
if (!$is_super && !userHasPermission('library.view')) {
    header('Location: index.php');
    exit;
}

function reg_e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function reg_date($value): string
{
    if (!$value) {
        return '—';
    }
    $ts = strtotime((string)$value);
    return $ts ? date('d M Y', $ts) : '—';
}

$class_id     = (int)($_GET['class_id'] ?? 0);
$borrower_ref = trim((string)($_GET['borrower_ref'] ?? ''));
$borrower_name = trim((string)($_GET['borrower_name'] ?? ''));
$include_ret  = !empty($_GET['include_returned']);
$auto_print   = !empty($_GET['print']);

$sql = "SELECT l.*, b.title AS book_title, b.book_code, b.barcode AS book_barcode,
               b.book_condition, b.is_consumable AS book_consumable, c.class_name
        FROM library_loans l
        LEFT JOIN library_books b ON b.id = l.book_id
        LEFT JOIN students s ON s.admission_number = l.borrower_ref
        LEFT JOIN classes c ON c.id = s.class_id
        WHERE 1 = 1";
$params = [];

if (!$include_ret) {
    $sql .= " AND l.status = 'borrowed'";
}
if ($borrower_ref !== '') {
    $sql .= " AND l.borrower_ref = ?";
    $params[] = $borrower_ref;
} elseif ($borrower_name !== '') {
    $sql .= " AND l.borrower_name = ?";
    $params[] = $borrower_name;
} elseif ($class_id > 0) {
    $sql .= " AND s.class_id = ?";
    $params[] = $class_id;
}

$sql .= " ORDER BY c.class_name ASC, l.borrower_name ASC, l.id ASC LIMIT 3000";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$loans = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Group loans by borrower so each person gets their own register block.
$borrowers = [];
foreach ($loans as $l) {
    $key = ($l['borrower_ref'] ?: '') . '|' . $l['borrower_name'];
    if (!isset($borrowers[$key])) {
        $borrowers[$key] = [
            'name'       => $l['borrower_name'],
            'ref'        => $l['borrower_ref'],
            'type'       => $l['borrower_type'],
            'class_name' => $l['class_name'],
            'loans'      => [],
        ];
    }
    $borrowers[$key]['loans'][] = $l;
}

$school      = function_exists('getSchoolSettings') ? getSchoolSettings() : [];
$school_name = trim((string)($school['school_name'] ?? '')) ?: 'School';
$school_addr = trim((string)($school['school_address'] ?? ($school['address'] ?? '')));
$school_phone = trim((string)($school['school_phone'] ?? ''));

$scope_label = 'All borrowers';
if ($borrower_ref !== '') {
    $scope_label = 'Borrower register';
} elseif ($class_id > 0) {
    $first = $loans[0]['class_name'] ?? '';
    $stmtc = $db->prepare("SELECT class_name FROM classes WHERE id = ?");
    $stmtc->execute([$class_id]);
    $cn = $stmtc->fetchColumn();
    $scope_label = 'Class register — ' . ($cn ?: ($first ?: ('Class #' . $class_id)));
}

$flash = '';
if (!empty($_SESSION['library_flash'])) {
    $flash = (string)($_SESSION['library_flash']['msg'] ?? '');
    unset($_SESSION['library_flash']);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Book Register — <?php echo reg_e($scope_label); ?></title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: Arial, Helvetica, sans-serif; background: #f1f3f4; color: #202124; padding: 18px; }

        .toolbar { max-width: 900px; margin: 0 auto 14px; display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; }
        .toolbar .filters { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
        .toolbar select { height: 34px; padding: 0 8px; border: 1px solid #dadce0; border-radius: 6px; font-size: 13px; background: #fff; }
        .btn { height: 34px; padding: 0 14px; display: inline-flex; align-items: center; gap: 6px; border: 1px solid #dadce0; border-radius: 6px; background: #fff; color: #202124; font-size: 13px; text-decoration: none; cursor: pointer; }
        .btn.primary { background: #202124; color: #fff; border-color: #202124; }
        .notice { max-width: 900px; margin: 0 auto 14px; padding: 10px 12px; border: 1px solid #dadce0; border-left: 4px solid #202124; border-radius: 6px; background: #fff; font-size: 13px; }

        .sheet { max-width: 900px; margin: 0 auto; background: #fff; border: 1px solid #dadce0; border-radius: 8px; padding: 22px 24px; }
        .sheet + .sheet { margin-top: 14px; }
        .head { display: flex; align-items: center; gap: 14px; border-bottom: 2px solid #202124; padding-bottom: 12px; margin-bottom: 14px; }
        .head img { width: 54px; height: 54px; object-fit: contain; }
        .head .names { flex: 1; }
        .head .names h1 { font-size: 20px; letter-spacing: .4px; text-transform: uppercase; }
        .head .names p { font-size: 11.5px; color: #5f6368; margin-top: 2px; }
        .head .doc { text-align: right; }
        .head .doc .t { font-size: 14px; font-weight: bold; }
        .head .doc .d { font-size: 11.5px; color: #5f6368; }

        .meta { display: grid; grid-template-columns: repeat(3, 1fr); gap: 6px 18px; margin-bottom: 12px; font-size: 13px; }
        .meta div { border-bottom: 1px dotted #bdc1c6; padding: 4px 0; }
        .meta .k { color: #5f6368; font-size: 11px; text-transform: uppercase; letter-spacing: .4px; display: block; }

        table { width: 100%; border-collapse: collapse; font-size: 12px; }
        th, td { border: 1px solid #dadce0; padding: 6px 8px; text-align: left; vertical-align: top; }
        th { background: #f1f3f4; font-size: 10.5px; text-transform: uppercase; letter-spacing: .4px; color: #3c4043; white-space: nowrap; }
        td.num { text-align: center; width: 30px; }
        td .sub { display: block; font-size: 10.5px; color: #5f6368; font-weight: normal; }

        .signs { display: grid; grid-template-columns: 1fr 1fr; gap: 30px; margin-top: 26px; font-size: 12px; color: #3c4043; }
        .signs .line { border-top: 1px solid #3c4043; margin-top: 30px; padding-top: 4px; }
        .empty { text-align: center; color: #5f6368; padding: 30px; font-size: 13px; }
        .foot { text-align: center; font-size: 10.5px; color: #80868b; margin-top: 16px; }

        @media print {
            body { background: #fff; padding: 0; }
            .toolbar, .notice { display: none !important; }
            .sheet { border: none; border-radius: 0; padding: 0; max-width: none; }
            .sheet + .sheet { margin-top: 0; page-break-before: always; }
            th { background: #eee !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        }
    </style>
</head>
<body>

<div class="toolbar">
    <form class="filters" method="GET">
        <select name="class_id" onchange="this.form.submit()">
            <option value="0">All classes</option>
            <?php
            try {
                $cls = $db->query("SELECT id, class_name FROM classes ORDER BY class_name")->fetchAll(PDO::FETCH_ASSOC);
            } catch (Throwable $e) {
                $cls = [];
            }
            foreach ($cls as $c): ?>
            <option value="<?php echo (int)$c['id']; ?>" <?php echo $class_id === (int)$c['id'] ? 'selected' : ''; ?>><?php echo reg_e($c['class_name']); ?></option>
            <?php endforeach; ?>
        </select>
        <label style="font-size:12.5px; display:flex; align-items:center; gap:5px;">
            <input type="checkbox" name="include_returned" value="1" <?php echo $include_ret ? 'checked' : ''; ?> onchange="this.form.submit()"> Include returned
        </label>
    </form>
    <div style="display:flex; gap:8px;">
        <a class="btn" href="library?tab=loans">Back to Library</a>
        <button type="button" class="btn primary" onclick="window.print()">Print</button>
    </div>
</div>

<?php if ($flash !== ''): ?>
<div class="notice"><?php echo reg_e($flash); ?></div>
<?php endif; ?>

<?php
$total_loans     = count($loans);
$total_borrowers = count($borrowers);
?>
<?php if (empty($loans)): ?>
<div class="sheet">
    <div class="head">
        <div class="names">
            <h1><?php echo reg_e($school_name); ?></h1>
            <p>Library Book Register<?php echo $school_addr !== '' ? ' · ' . reg_e($school_addr) : ''; ?></p>
        </div>
    </div>
    <div class="empty">No books on loan for this selection.</div>
</div>
<?php else: ?>
<div class="sheet">
    <div class="head">
        <?php if (!empty($school['school_logo']) && file_exists($school['school_logo'])): ?>
        <img src="<?php echo reg_e($school['school_logo']); ?>" alt="Logo">
        <?php endif; ?>
        <div class="names">
            <h1><?php echo reg_e($school_name); ?></h1>
            <p>Library Book Register<?php echo $school_addr !== '' ? ' · ' . reg_e($school_addr) : ''; ?><?php echo $school_phone !== '' ? ' · ' . reg_e($school_phone) : ''; ?></p>
        </div>
        <div class="doc">
            <div class="t">BOOK REGISTER</div>
            <div class="d">Printed <?php echo date('d M Y'); ?></div>
        </div>
    </div>

    <div class="meta">
        <div><span class="k">Scope</span><?php echo reg_e($scope_label); ?></div>
        <div><span class="k">Students / borrowers</span><?php echo $total_borrowers; ?></div>
        <div><span class="k">Books on loan</span><?php echo $total_loans; ?></div>
    </div>

    <table>
        <thead>
            <tr>
                <th class="num">#</th>
                <th>Student / borrower</th>
                <th>Book code / barcode</th>
                <th>Title</th>
                <th>Condition</th>
                <th>Issue date</th>
                <th>Return / replace date</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($loans as $i => $l):
                $codes = array_filter([$l['book_code'] ?? '', $l['book_barcode'] ?? '']);
                $sub = [];
                if (!empty($l['borrower_ref'])) {
                    $sub[] = 'Adm: ' . $l['borrower_ref'];
                }
                if (!empty($l['class_name'])) {
                    $sub[] = $l['class_name'];
                } elseif (!empty($l['borrower_type'])) {
                    $sub[] = $l['borrower_type'];
                }
            ?>
            <tr>
                <td class="num"><?php echo $i + 1; ?></td>
                <td>
                    <strong><?php echo reg_e($l['borrower_name'] ?: '—'); ?></strong>
                    <?php if ($sub): ?><span class="sub"><?php echo reg_e(implode(' · ', $sub)); ?></span><?php endif; ?>
                </td>
                <td><?php echo reg_e($codes ? implode(' / ', $codes) : '—'); ?></td>
                <td><?php echo reg_e($l['book_title'] ?: '(deleted book)'); ?></td>
                <td><?php echo reg_e($l['book_condition'] ?: '—'); ?></td>
                <td><?php echo reg_date($l['issued_date']); ?></td>
                <td>
                    <?php if (!empty($l['book_consumable'])): ?>
                        <?php echo !empty($l['returned_date']) ? reg_date($l['returned_date']) . ' <span class="sub">(replaced)</span>' : '<span class="sub">not replaced</span>'; ?>
                    <?php elseif (!empty($l['returned_date'])): ?>
                        <?php echo reg_date($l['returned_date']); ?> <span class="sub">(returned)</span>
                    <?php else: ?>
                        <?php echo reg_date($l['due_date']); ?> <span class="sub">(due)</span>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <div class="signs">
        <div>Borrower's signature<div class="line"></div></div>
        <div>Librarian / Class teacher<div class="line"></div></div>
    </div>

    <div class="foot">Books must be returned by the due date. Late returns attract a fine as per the library rules.</div>
</div>
<?php endif; ?>

<?php if ($auto_print): ?>
<script>window.addEventListener('load', function () { window.print(); });</script>
<?php endif; ?>
</body>
</html>
