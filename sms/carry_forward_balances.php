<?php
/**
 * Carry Forward Fee Balances
 *
 * Transfers unpaid balances from a previous term into the current term.
 * Outstanding balances are computed live from the fee structure less recorded
 * payments and discounts (the same formula the finance module uses), so the
 * figures are always accurate. Every carry forward is stored on the student's
 * current-term balance record and written to fee_balance_history as an audit
 * trail. The operation is idempotent: a student is never carried twice for the
 * same source -> destination term pair.
 */

require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

/**
 * Create the carry-forward audit table when it is missing. This table is not
 * part of the base install schema, so a fresh database will not have it.
 */
function cf_ensure_tables(PDO $db): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    $isMysql = defined('DB_DRIVER') && DB_DRIVER === 'mysql';
    $pk      = $isMysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'SERIAL PRIMARY KEY';
    $engine  = $isMysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';

    try {
        $db->exec("CREATE TABLE IF NOT EXISTS fee_balance_history (
            id $pk,
            student_id INTEGER NOT NULL,
            from_year VARCHAR(20) NOT NULL,
            from_term INTEGER NOT NULL,
            to_year VARCHAR(20) NOT NULL,
            to_term INTEGER NOT NULL,
            amount_carried NUMERIC(10,2) NOT NULL DEFAULT 0,
            carried_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            carried_by INTEGER DEFAULT NULL,
            notes TEXT DEFAULT NULL
        )$engine");
    } catch (Throwable $e) {
        error_log('cf_ensure_tables failed: ' . $e->getMessage());
    }
}

cf_ensure_tables($db);

$message = '';
$message_type = '';

// --- Destination: current academic year & term -----------------------------
$current_year = $db->query("SELECT id, year_name FROM academic_years WHERE is_current = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$current_term = $db->query("SELECT id, term_number FROM terms WHERE is_current = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC);

$to_year = $current_year['year_name'] ?? '';
$to_term = isset($current_term['term_number']) ? (int)$current_term['term_number'] : 0;

$academic_years = $db->query("SELECT id, year_name FROM academic_years ORDER BY year_name DESC")->fetchAll(PDO::FETCH_ASSOC);

/**
 * Active students with an outstanding balance for a given year + term.
 * balance = term fees - payments - discounts
 */
function cf_outstanding_students(PDO $db, string $year, int $term): array
{
    $sql = "
        SELECT
            s.id AS student_id,
            s.admission_number,
            CONCAT(s.first_name, ' ', s.last_name) AS student_name,
            s.student_type,
            c.class_name,
            c.grade_level,
            COALESCE(fs.total_amount, 0) AS term_fees,
            COALESCE(pay.paid, 0)        AS amount_paid,
            COALESCE(disc.discount, 0)   AS discount,
            (COALESCE(fs.total_amount, 0) - COALESCE(pay.paid, 0) - COALESCE(disc.discount, 0)) AS balance
        FROM students s
        LEFT JOIN classes c ON c.id = s.class_id
        LEFT JOIN fee_structures fs
               ON c.grade_level = (SELECT grade_name FROM cbc_grades WHERE id = fs.grade_id)
              AND fs.student_type = s.student_type
              AND fs.academic_year = ?
              AND fs.term = ?
        LEFT JOIN (
            SELECT student_id, SUM(amount_paid) AS paid
            FROM fee_payments
            WHERE academic_year = ? AND term = ?
            GROUP BY student_id
        ) pay ON pay.student_id = s.id
        LEFT JOIN (
            SELECT student_id, SUM(discount_value) AS discount
            FROM fee_discounts
            WHERE academic_year = ? AND term = ?
            GROUP BY student_id
        ) disc ON disc.student_id = s.id
        WHERE s.status = 'active'
          AND (COALESCE(fs.total_amount, 0) - COALESCE(pay.paid, 0) - COALESCE(disc.discount, 0)) > 0
        ORDER BY c.grade_level, s.admission_number
    ";
    $stmt = $db->prepare($sql);
    $stmt->execute([$year, $term, $year, $term, $year, $term]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/** Current-term fee amount for a student's grade + type. */
function cf_term_fee(PDO $db, ?string $grade_level, string $student_type, string $year, int $term): float
{
    if (!$grade_level) {
        return 0.0;
    }
    $stmt = $db->prepare("
        SELECT total_amount
        FROM fee_structures
        WHERE grade_id = (SELECT id FROM cbc_grades WHERE grade_name = ?)
          AND student_type = ?
          AND academic_year = ?
          AND term = ?
        LIMIT 1
    ");
    $stmt->execute([$grade_level, $student_type, $year, $term]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ? (float)$row['total_amount'] : 0.0;
}

/** Student IDs already carried for a given from -> to term pair. */
function cf_already_carried(PDO $db, string $from_year, int $from_term, string $to_year, int $to_term): array
{
    $stmt = $db->prepare("
        SELECT DISTINCT student_id
        FROM fee_balance_history
        WHERE from_year = ? AND from_term = ? AND to_year = ? AND to_term = ?
    ");
    $stmt->execute([$from_year, $from_term, $to_year, $to_term]);
    return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

$preview_year = '';
$preview_term = 0;
$show_preview = false;

// --- Handle carry forward --------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'carry_forward') {
    $from_year = sanitize($_POST['from_year'] ?? '');
    $from_term = (int)($_POST['from_term'] ?? 0);

    if ($to_year === '' || $to_term === 0) {
        $message = "No current academic year/term is set. Please set the current year and term first.";
        $message_type = 'error';
    } elseif ($from_year === '' || $from_term === 0) {
        $message = "Please choose the source academic year and term.";
        $message_type = 'error';
    } elseif ($from_year === $to_year && $from_term === $to_term) {
        $message = "The source term is the current term — nothing to carry forward.";
        $message_type = 'error';
    } else {
        try {
            $db->beginTransaction();

            $students = cf_outstanding_students($db, $from_year, $from_term);
            $already  = array_flip(cf_already_carried($db, $from_year, $from_term, $to_year, $to_term));

            $carried = 0;
            $skipped = 0;
            $total   = 0.0;

            $find = $db->prepare("
                SELECT id FROM student_fee_balances
                WHERE student_id = ? AND academic_year = ? AND term = ?
                LIMIT 1
            ");
            $add = $db->prepare("
                UPDATE student_fee_balances
                SET previous_balance = COALESCE(previous_balance, 0) + ?,
                    balance = balance + ?
                WHERE id = ?
            ");
            $insert = $db->prepare("
                INSERT INTO student_fee_balances
                    (student_id, academic_year, term, total_fees, amount_paid, balance, previous_balance)
                VALUES (?, ?, ?, ?, 0, ?, ?)
            ");
            $log = $db->prepare("
                INSERT INTO fee_balance_history
                    (student_id, from_year, from_term, to_year, to_term, amount_carried, carried_at, carried_by, notes)
                VALUES (?, ?, ?, ?, ?, ?, NOW(), ?, ?)
            ");

            foreach ($students as $student) {
                $student_id = (int)$student['student_id'];
                $previous   = (float)$student['balance'];

                // Skip students already carried for this exact term pair.
                if (isset($already[$student_id])) {
                    $skipped++;
                    continue;
                }

                $find->execute([$student_id, $to_year, $to_term]);
                $existing = $find->fetch(PDO::FETCH_ASSOC);

                if ($existing) {
                    $add->execute([$previous, $previous, $existing['id']]);
                } else {
                    $term_fee = cf_term_fee($db, $student['grade_level'], $student['student_type'], $to_year, $to_term);
                    $insert->execute([$student_id, $to_year, $to_term, $term_fee, $term_fee + $previous, $previous]);
                }

                $log->execute([
                    $student_id,
                    $from_year,
                    $from_term,
                    $to_year,
                    $to_term,
                    $previous,
                    $_SESSION['user_id'],
                    'Balance carried forward to ' . $to_year . ' term ' . $to_term
                ]);

                $carried++;
                $total += $previous;
            }

            $db->commit();

            $message = "Carried forward KES " . number_format($total, 2) . " for {$carried} student"
                     . ($carried === 1 ? '' : 's') . " into {$to_year} · Term {$to_term}.";
            if ($skipped > 0) {
                $message .= " {$skipped} student" . ($skipped === 1 ? '' : 's') . " skipped (already carried forward).";
            }
            $message_type = ($carried > 0 || $skipped > 0) ? 'success' : 'error';
            if ($carried === 0 && $skipped === 0) {
                $message = "No students with outstanding balances were found for {$from_year} · Term {$from_term}.";
            }

            $preview_year = $from_year;
            $preview_term = $from_term;
            $show_preview = true;
        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            $message = "Error carrying forward balances: " . $e->getMessage();
            $message_type = 'error';
        }
    }
}

// --- Preview ---------------------------------------------------------------
if (!$show_preview && isset($_GET['preview'])) {
    $preview_year = sanitize($_GET['year'] ?? '');
    $preview_term = (int)($_GET['term'] ?? 0);
    if ($preview_year !== '' && $preview_term > 0) {
        $show_preview = true;
    }
}

$students_with_balances = [];
$carried_ids = [];
if ($show_preview && $to_year !== '') {
    $students_with_balances = cf_outstanding_students($db, $preview_year, $preview_term);
    $carried_ids = array_flip(cf_already_carried($db, $preview_year, $preview_term, $to_year, $to_term));
}

$preview_total   = 0.0;
$preview_ready   = 0;
$preview_done    = 0;
foreach ($students_with_balances as $s) {
    $is_done = isset($carried_ids[(int)$s['student_id']]);
    $preview_total += $is_done ? 0 : (float)$s['balance'];
    $is_done ? $preview_done++ : $preview_ready++;
}

$page_title = "Carry Forward Fee Balances";
include 'includes/header.php';
?>

<style>
.cf-page { width: 100%; }

.cf-head {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 16px;
    flex-wrap: wrap;
    margin-bottom: 24px;
}
.cf-head h2 {
    font-size: 22px;
    font-weight: 600;
    color: var(--mono-text, #202124);
    margin: 0 0 6px;
}
.cf-head p {
    font-size: 14px;
    color: var(--mono-text-2, #5f6368);
    margin: 0;
}

.cf-stats {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
    gap: 16px;
    margin-bottom: 24px;
}
.cf-stat {
    background: #fff;
    border: 1px solid #e8eaed;
    border-radius: 12px;
    padding: 20px;
    box-shadow: 0 1px 3px rgba(0,0,0,.06);
}
.cf-stat .label {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 12px;
    font-weight: 600;
    letter-spacing: .5px;
    text-transform: uppercase;
    color: #5f6368;
    margin-bottom: 10px;
}
.cf-stat .label .mi { font-size: 18px; }
.cf-stat .value {
    font-size: 24px;
    font-weight: 700;
    color: #202124;
    font-variant-numeric: tabular-nums;
}
.cf-stat .value.blue   { color: #1976d2; }
.cf-stat .value.green  { color: #2e7d32; }
.cf-stat .value.orange { color: #ef6c00; }

.cf-card {
    background: #fff;
    border: 1px solid #e8eaed;
    border-radius: 12px;
    padding: 24px;
    box-shadow: 0 1px 3px rgba(0,0,0,.06);
    margin-bottom: 24px;
}
.cf-card h3 {
    display: flex;
    align-items: center;
    gap: 10px;
    font-size: 16px;
    font-weight: 600;
    color: #202124;
    margin: 0 0 18px;
}
.cf-card h3 .mi { font-size: 20px; color: #1976d2; }

.cf-list {
    margin: 0;
    padding-left: 20px;
    line-height: 1.9;
    color: #3c4043;
    font-size: 14px;
}

.cf-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    gap: 20px;
}
.cf-field label {
    display: block;
    font-size: 13px;
    font-weight: 600;
    color: #3c4043;
    margin-bottom: 8px;
}
.cf-select {
    width: 100%;
    padding: 12px 14px;
    border: 1px solid #dadce0;
    border-radius: 8px;
    font-size: 14px;
    color: #202124;
    background: #fff;
    transition: border-color .15s, box-shadow .15s;
}
.cf-select:focus {
    outline: none;
    border-color: #1976d2;
    box-shadow: 0 0 0 3px rgba(25,118,210,.12);
}

.cf-actions { margin-top: 20px; }

.cf-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 11px 20px;
    border: none;
    border-radius: 8px;
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
    text-decoration: none;
    transition: background .15s, transform .1s;
}
.cf-btn .mi { font-size: 18px; }
.cf-btn-primary { background: #1976d2; color: #fff; }
.cf-btn-primary:hover { background: #1565c0; }
.cf-btn-success { background: #2e7d32; color: #fff; }
.cf-btn-success:hover { background: #276b2b; }
.cf-btn-ghost { background: #fff; color: #3c4043; border: 1px solid #dadce0; }
.cf-btn-ghost:hover { background: #f1f3f4; }

.cf-alert {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 16px 20px;
    border-radius: 10px;
    margin-bottom: 24px;
    font-size: 14px;
    font-weight: 500;
}
.cf-alert .mi { font-size: 22px; }
.cf-alert-success { background: #e8f5e9; color: #2e7d32; border: 1px solid #c8e6c9; }
.cf-alert-error   { background: #ffebee; color: #c62828; border: 1px solid #ffcdd2; }

.cf-note {
    display: flex;
    gap: 12px;
    padding: 16px 20px;
    border-radius: 10px;
    margin-bottom: 24px;
    font-size: 14px;
    line-height: 1.7;
}
.cf-note .mi { font-size: 22px; flex-shrink: 0; }
.cf-note-info    { background: #e8f1fd; color: #17427a; border: 1px solid #d2e3fc; }
.cf-note-warning { background: #fff4e5; color: #8a4b00; border: 1px solid #ffe0b2; }

.cf-summary {
    display: flex;
    flex-wrap: wrap;
    gap: 8px 28px;
    padding: 16px 20px;
    background: #f8f9fb;
    border: 1px solid #eef0f3;
    border-radius: 10px;
    margin-bottom: 20px;
    font-size: 14px;
    color: #3c4043;
}
.cf-summary strong { color: #202124; }
.cf-summary .cf-strong-green  { color: #2e7d32; }
.cf-summary .cf-strong-orange { color: #ef6c00; }

.cf-table-wrap { overflow-x: auto; border: 1px solid #eef0f3; border-radius: 10px; }
.cf-table { width: 100%; border-collapse: collapse; min-width: 720px; }
.cf-table th {
    text-align: left;
    padding: 13px 16px;
    font-size: 12px;
    font-weight: 600;
    letter-spacing: .5px;
    text-transform: uppercase;
    color: #5f6368;
    background: #fafbfc;
    border-bottom: 1px solid #eef0f3;
    white-space: nowrap;
}
.cf-table td {
    padding: 13px 16px;
    font-size: 14px;
    color: #202124;
    border-bottom: 1px solid #f1f3f4;
}
.cf-table tbody tr:last-child td { border-bottom: none; }
.cf-table tbody tr:hover { background: #f8f9fb; }
.cf-table td.money { text-align: right; font-weight: 600; font-variant-numeric: tabular-nums; }
.cf-table tr.is-done { color: #80868b; }
.cf-table tr.is-done td { color: #80868b; }

.cf-badge {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 3px 10px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 600;
    white-space: nowrap;
}
.cf-badge-ready { background: #e8f5e9; color: #2e7d32; }
.cf-badge-done  { background: #eceff1; color: #546e7a; }
.cf-badge .mi { font-size: 14px; }

.cf-empty { text-align: center; padding: 48px 20px; color: #80868b; }
.cf-empty .mi { font-size: 48px; color: #c5c9ce; display: block; margin: 0 auto 12px; }
.cf-empty p { margin: 0; font-size: 14px; }

@media (max-width: 768px) {
    .cf-head { flex-direction: column; }
    .cf-card { padding: 18px; }
}
</style>

<div class="cf-page">
    <div class="cf-head">
        <div>
            <h2>Carry Forward Fee Balances</h2>
            <p>Transfer unpaid balances from a previous term into the current term</p>
        </div>
        <a href="finance" class="cf-btn cf-btn-ghost">
            <span class="mi mi-arrow_back"></span>
            Back to Finance
        </a>
    </div>

    <?php if ($message): ?>
    <div class="cf-alert cf-alert-<?php echo $message_type === 'success' ? 'success' : 'error'; ?>">
        <span class="mi mi-<?php echo $message_type === 'success' ? 'check_circle' : 'error'; ?>"></span>
        <span><?php echo htmlspecialchars($message); ?></span>
    </div>
    <?php endif; ?>

    <?php if ($to_year === '' || $to_term === 0): ?>
        <div class="cf-card">
            <div class="cf-note cf-note-warning">
                <span class="mi mi-warning"></span>
                <div><strong>No current term is set.</strong><br>
                    Set the current academic year and term from <a href="settings">Settings</a> before carrying forward balances.</div>
            </div>
        </div>
    <?php else: ?>

    <!-- Current term + preview stats -->
    <div class="cf-stats">
        <div class="cf-stat">
            <div class="label"><span class="mi mi-event"></span> Current Academic Year</div>
            <div class="value blue"><?php echo htmlspecialchars($to_year); ?></div>
        </div>
        <div class="cf-stat">
            <div class="label"><span class="mi mi-schedule"></span> Current Term</div>
            <div class="value blue">Term <?php echo (int)$to_term; ?></div>
        </div>
        <?php if ($show_preview): ?>
        <div class="cf-stat">
            <div class="label"><span class="mi mi-trending_up"></span> Ready to Carry</div>
            <div class="value green"><?php echo (int)$preview_ready; ?></div>
        </div>
        <div class="cf-stat">
            <div class="label"><span class="mi mi-account_balance"></span> Amount to Carry</div>
            <div class="value orange">KES <?php echo number_format($preview_total, 2); ?></div>
        </div>
        <?php endif; ?>
    </div>

    <!-- How it works -->
    <div class="cf-card">
        <h3><span class="mi mi-info"></span> How carry forward works</h3>
        <ul class="cf-list">
            <li>Finds every <strong>active</strong> student with an outstanding balance in the source term (alumni are excluded).</li>
            <li>Outstanding balance is calculated as <strong>term fees &minus; payments &minus; discounts</strong>.</li>
            <li>The amount is added as a <strong>&ldquo;Previous Balance&rdquo;</strong> on the student's current term record.</li>
            <li>Every transfer is recorded in the balance audit trail.</li>
            <li>It is <strong>safe to run more than once</strong> — a student is never carried twice for the same term.</li>
        </ul>
    </div>

    <!-- Source term form -->
    <div class="cf-card">
        <h3><span class="mi mi-forward"></span> Select source term</h3>
        <form method="GET" action="">
            <input type="hidden" name="preview" value="1">
            <div class="cf-grid">
                <div class="cf-field">
                    <label>From Academic Year *</label>
                    <select name="year" class="cf-select" required>
                        <option value="">Select Year</option>
                        <?php foreach ($academic_years as $yr): ?>
                            <option value="<?php echo htmlspecialchars($yr['year_name']); ?>"
                                <?php echo ($preview_year === $yr['year_name']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($yr['year_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="cf-field">
                    <label>From Term *</label>
                    <select name="term" class="cf-select" required>
                        <option value="">Select Term</option>
                        <?php for ($t = 1; $t <= 3; $t++): ?>
                            <option value="<?php echo $t; ?>" <?php echo ($preview_term === $t) ? 'selected' : ''; ?>>
                                Term <?php echo $t; ?>
                            </option>
                        <?php endfor; ?>
                    </select>
                </div>
            </div>
            <div class="cf-actions">
                <button type="submit" class="cf-btn cf-btn-primary">
                    <span class="mi mi-search"></span>
                    Preview Students
                </button>
            </div>
        </form>
    </div>

    <!-- Preview results -->
    <?php if ($show_preview): ?>
    <div class="cf-card">
        <h3><span class="mi mi-payments"></span>
            Outstanding balances &mdash; <?php echo htmlspecialchars($preview_year); ?> &middot; Term <?php echo (int)$preview_term; ?>
        </h3>

        <?php if (empty($students_with_balances)): ?>
            <div class="cf-empty">
                <span class="mi mi-inbox"></span>
                <p>No active students have an outstanding balance for this term.</p>
            </div>
        <?php else: ?>
            <div class="cf-summary">
                <span><strong><?php echo count($students_with_balances); ?></strong> student<?php echo count($students_with_balances) === 1 ? '' : 's'; ?> found</span>
                <span>Ready: <strong class="cf-strong-green"><?php echo (int)$preview_ready; ?></strong></span>
                <?php if ($preview_done > 0): ?>
                    <span>Already carried: <strong><?php echo (int)$preview_done; ?></strong></span>
                <?php endif; ?>
                <span>Amount to carry: <strong class="cf-strong-orange">KES <?php echo number_format($preview_total, 2); ?></strong></span>
            </div>

            <div class="cf-table-wrap">
                <table class="cf-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Admission No.</th>
                            <th>Student Name</th>
                            <th>Class</th>
                            <th>Type</th>
                            <th class="money">Outstanding</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($students_with_balances as $i => $student): ?>
                        <?php $is_done = isset($carried_ids[(int)$student['student_id']]); ?>
                        <tr class="<?php echo $is_done ? 'is-done' : ''; ?>">
                            <td><?php echo $i + 1; ?></td>
                            <td><?php echo htmlspecialchars($student['admission_number']); ?></td>
                            <td><?php echo htmlspecialchars($student['student_name']); ?></td>
                            <td><?php echo htmlspecialchars($student['class_name'] ?? '—'); ?></td>
                            <td><?php echo htmlspecialchars($student['student_type'] ?? '—'); ?></td>
                            <td class="money">KES <?php echo number_format((float)$student['balance'], 2); ?></td>
                            <td>
                                <?php if ($is_done): ?>
                                    <span class="cf-badge cf-badge-done"><span class="mi mi-done_all"></span> Already carried</span>
                                <?php else: ?>
                                    <span class="cf-badge cf-badge-ready"><span class="mi mi-check_circle"></span> Ready</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($preview_ready > 0): ?>
            <form method="POST" action="" style="margin-top: 24px;"
                  onsubmit="return confirm('Carry forward KES <?php echo number_format($preview_total, 2); ?> for <?php echo (int)$preview_ready; ?> student(s) into <?php echo htmlspecialchars($to_year); ?> Term <?php echo (int)$to_term; ?>?');">
                <input type="hidden" name="action" value="carry_forward">
                <input type="hidden" name="from_year" value="<?php echo htmlspecialchars($preview_year); ?>">
                <input type="hidden" name="from_term" value="<?php echo (int)$preview_term; ?>">
                <button type="submit" class="cf-btn cf-btn-success">
                    <span class="mi mi-forward"></span>
                    Carry Forward <?php echo (int)$preview_ready; ?> Balance<?php echo $preview_ready === 1 ? '' : 's'; ?>
                </button>
            </form>
            <?php endif; ?>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php endif; ?>
</div>

<?php include 'includes/footer.php'; ?>
