<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

// Central guard: this page is in the "always allowed" staff list.
requireLogin();

$db = (new Database())->connect();

$current_year = getCurrentAcademicYear();
$current_term = (int)getCurrentTerm();

$total_collected = 0.0;
$payments_count  = 0;
$total_outstanding = 0.0;
$students_with_balance = 0;
$active_students = 0;

// Total collected this term + number of payments.
try {
    $stmt = $db->prepare("SELECT COALESCE(SUM(amount_paid), 0), COUNT(*) FROM fee_payments WHERE academic_year = ? AND term = ?");
    $stmt->execute([$current_year, $current_term]);
    $row = $stmt->fetch(PDO::FETCH_NUM);
    if ($row) {
        $total_collected = (float)$row[0];
        $payments_count  = (int)$row[1];
    }
} catch (Throwable $e) {
}

// Active students.
try {
    $active_students = (int)$db->query("SELECT COUNT(*) FROM students WHERE status = 'active'")->fetchColumn();
} catch (Throwable $e) {
}

// Outstanding balances (active students, current term).
try {
    $stmt = $db->prepare("
        SELECT COUNT(*) AS with_balance, COALESCE(SUM(bal), 0) AS total_balance
        FROM (
            SELECT s.id,
                   COALESCE(fs.total_amount, 0) - COALESCE(SUM(fp.amount_paid), 0) - COALESCE(SUM(fd.discount_value), 0) AS bal
            FROM students s
            LEFT JOIN classes c ON c.id = s.class_id
            LEFT JOIN fee_structures fs ON c.grade_level = (SELECT grade_name FROM cbc_grades WHERE id = fs.grade_id)
                                        AND s.student_type = fs.student_type
                                        AND fs.academic_year = ? AND fs.term = ?
            LEFT JOIN fee_payments fp ON fp.student_id = s.id
                                       AND fp.academic_year = ? AND fp.term = ?
            LEFT JOIN fee_discounts fd ON fd.student_id = s.id
                                        AND fd.academic_year = ? AND fd.term = ?
                                        AND fd.is_active = 1
            WHERE s.status = 'active'
            GROUP BY s.id, fs.total_amount
        ) t
        WHERE t.bal > 0
    ");
    $stmt->execute([$current_year, $current_term, $current_year, $current_term, $current_year, $current_term]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($row) {
        $students_with_balance = (int)$row['with_balance'];
        $total_outstanding = (float)$row['total_balance'];
    }
} catch (Throwable $e) {
}

// Recent payments.
$recent_payments = [];
try {
    $recent_payments = $db->query("
        SELECT fp.id, fp.payment_date, fp.amount_paid, fp.payment_method,
               s.first_name, s.last_name, s.admission_number
        FROM fee_payments fp
        JOIN students s ON fp.student_id = s.id
        ORDER BY fp.payment_date DESC, fp.id DESC
        LIMIT 6
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
}

$collect_rate = 0;
if ($total_collected + $total_outstanding > 0) {
    $collect_rate = round(($total_collected / ($total_collected + $total_outstanding)) * 100);
}

// Quick links, gated by the same permission each page enforces.
$quick_links = [];
if (userHasPermission('finance.view')) {
    $quick_links[] = ['finance.php', 'account_balance', 'Finance', 'Fees, payments and balances'];
    $quick_links[] = ['reports/payment_history.php', 'history', 'Payment History', 'All recorded payments'];
}
if (userHasPermission('finance.fee_structures')) {
    $quick_links[] = ['manage_fee_components.php', 'receipt_long', 'Fee Structures', 'Manage fee components'];
}
if (userHasPermission('finance.view_balances')) {
    $quick_links[] = ['reports/print_fee_balances.php', 'balance', 'Fee Balances', 'Outstanding balances report'];
}

$page_title = "Finance Dashboard";
include 'includes/header.php';
?>

<style>
.dash-wrap { padding: 20px 22px; display: flex; flex-direction: column; gap: 16px; }
.dash-head h2 { margin: 0; font-size: 20px; font-weight: 600; color: var(--mono-text); }
.dash-head p { margin: 3px 0 0; font-size: 12.5px; color: var(--mono-muted); }
.dash-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; }
.stat-card { background: var(--mono-surface); border: 1px solid var(--mono-border); border-radius: 10px; padding: 14px 16px; display: flex; align-items: center; gap: 12px; }
.stat-icon { width: 40px; height: 40px; border-radius: 10px; background: var(--mono-surface-2); display: flex; align-items: center; justify-content: center; flex: 0 0 auto; }
.stat-icon .material-icons { font-size: 20px; color: var(--mono-text); }
.stat-meta { display: flex; flex-direction: column; min-width: 0; }
.stat-meta b { font-size: 19px; font-weight: 700; color: var(--mono-text); line-height: 1.15; }
.stat-meta span { font-size: 10.5px; text-transform: uppercase; letter-spacing: .06em; color: var(--mono-muted); }
.dash-card { background: var(--mono-surface); border: 1px solid var(--mono-border); border-radius: 10px; overflow: hidden; }
.dash-card-header { padding: 12px 14px; border-bottom: 1px solid var(--mono-border); display: flex; align-items: center; justify-content: space-between; gap: 10px; }
.dash-card-header h3 { margin: 0; font-size: 14px; font-weight: 600; color: var(--mono-text); }
.dash-body { padding: 14px; }
.dash-links { display: grid; grid-template-columns: repeat(auto-fill, minmax(210px, 1fr)); gap: 10px; }
.dash-link { display: flex; align-items: center; gap: 10px; border: 1px solid var(--mono-border); border-radius: 8px; padding: 12px; text-decoration: none; color: var(--mono-text); transition: background .15s ease, border-color .15s ease; }
.dash-link:hover { background: var(--mono-hover); border-color: var(--mono-border-strong); }
.dash-link-icon { width: 32px; height: 32px; border-radius: 8px; background: var(--mono-surface-2); display: flex; align-items: center; justify-content: center; flex: 0 0 auto; }
.dash-link b { display: block; font-size: 13px; font-weight: 600; }
.dash-link span.sub { display: block; font-size: 11.5px; color: var(--mono-muted); }
.dash-empty { text-align: center; padding: 22px; font-size: 12.5px; color: var(--mono-muted); }
.dash-progress { height: 8px; border-radius: 999px; background: var(--mono-surface-2); overflow: hidden; margin-top: 6px; }
.dash-progress > span { display: block; height: 100%; background: var(--mono-solid, #111); }
table.mini { width: 100%; border-collapse: collapse; font-size: 12.5px; }
table.mini th, table.mini td { text-align: left; padding: 8px 10px; border-bottom: 1px solid var(--mono-border); }
table.mini th { font-size: 10px; text-transform: uppercase; letter-spacing: .05em; color: var(--mono-muted); font-weight: 600; }
</style>

<div class="dash-wrap">
    <div class="dash-head">
        <h2>Finance Dashboard</h2>
        <p>Signed in as <?php echo htmlspecialchars($_SESSION['full_name'] ?? 'User'); ?> &middot; <?php echo htmlspecialchars((string)$current_year); ?> &middot; Term <?php echo (int)$current_term; ?></p>
    </div>

    <div class="dash-stats">
        <div class="stat-card">
            <div class="stat-icon"><span class="material-icons">payments</span></div>
            <div class="stat-meta"><b>KES <?php echo number_format($total_collected, 2); ?></b><span>Collected this term</span></div>
        </div>
        <div class="stat-card">
            <div class="stat-icon"><span class="material-icons">request_quote</span></div>
            <div class="stat-meta"><b>KES <?php echo number_format($total_outstanding, 2); ?></b><span>Outstanding</span></div>
        </div>
        <div class="stat-card">
            <div class="stat-icon"><span class="material-icons">receipt_long</span></div>
            <div class="stat-meta"><b><?php echo number_format($payments_count); ?></b><span>Payments this term</span></div>
        </div>
        <div class="stat-card">
            <div class="stat-icon"><span class="material-icons">warning</span></div>
            <div class="stat-meta"><b><?php echo number_format($students_with_balance); ?></b><span>Students with balance</span></div>
        </div>
        <div class="stat-card">
            <div class="stat-icon"><span class="material-icons">groups</span></div>
            <div class="stat-meta"><b><?php echo number_format($active_students); ?></b><span>Active students</span></div>
        </div>
    </div>

    <div class="dash-card">
        <div class="dash-card-header">
            <h3>Fee collection rate</h3>
            <strong style="font-size:13px;"><?php echo (int)$collect_rate; ?>%</strong>
        </div>
        <div class="dash-body">
            <div class="dash-progress"><span style="width: <?php echo max(0, min(100, (int)$collect_rate)); ?>%;"></span></div>
            <p style="margin:8px 0 0; font-size:11.5px; color: var(--mono-muted);">Collected vs expected for the current term.</p>
        </div>
    </div>

    <div class="dash-card">
        <div class="dash-card-header"><h3>Recent payments</h3></div>
        <div class="dash-body">
            <?php if (empty($recent_payments)): ?>
                <div class="dash-empty">No payments recorded yet.</div>
            <?php else: ?>
                <div style="overflow-x:auto;">
                    <table class="mini">
                        <thead>
                            <tr><th>Receipt</th><th>Date</th><th>Student</th><th>Amount</th><th>Method</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recent_payments as $p): ?>
                            <tr>
                                <td>#<?php echo str_pad((string)$p['id'], 6, '0', STR_PAD_LEFT); ?></td>
                                <td><?php echo htmlspecialchars(date('d/m/Y', strtotime((string)$p['payment_date']))); ?></td>
                                <td><?php echo htmlspecialchars(trim(($p['first_name'] ?? '') . ' ' . ($p['last_name'] ?? ''))); ?></td>
                                <td>KES <?php echo number_format((float)$p['amount_paid'], 2); ?></td>
                                <td><?php echo htmlspecialchars((string)($p['payment_method'] ?? '-')); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="dash-card">
        <div class="dash-card-header"><h3>Quick access</h3></div>
        <div class="dash-body">
            <?php if (empty($quick_links)): ?>
                <div class="dash-empty">No finance modules are enabled for your role yet.</div>
            <?php else: ?>
                <div class="dash-links">
                    <?php foreach ($quick_links as $link): ?>
                    <a href="<?php echo htmlspecialchars($link[0], ENT_QUOTES, 'UTF-8'); ?>" class="dash-link">
                        <div class="dash-link-icon"><span class="material-icons"><?php echo $link[1]; ?></span></div>
                        <div><b><?php echo htmlspecialchars($link[2], ENT_QUOTES, 'UTF-8'); ?></b><span class="sub"><?php echo htmlspecialchars($link[3], ENT_QUOTES, 'UTF-8'); ?></span></div>
                    </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
