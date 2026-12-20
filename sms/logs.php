<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';
require_once 'includes/activity_log.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

try {
    activity_log_ensure_table($db);
} catch (Throwable $e) {
    // The page below still renders; the table will be created on first log call.
}

$page_title = 'System Logs';

// ── Filters ────────────────────────────────────────────────────────────────
$f_q        = trim((string)($_GET['q'] ?? ''));
$f_category = trim((string)($_GET['category'] ?? ''));
$f_user     = trim((string)($_GET['user'] ?? ''));
$f_from     = trim((string)($_GET['from'] ?? ''));
$f_to       = trim((string)($_GET['to'] ?? ''));

$filters = [
    'search'   => $f_q,
    'category' => $f_category,
    'user'     => $f_user,
    'from'     => $f_from,
    'to'       => $f_to,
];

$per_page = 40;
$page_no  = max(1, (int)($_GET['page'] ?? 1));
$offset   = ($page_no - 1) * $per_page;

try {
    $total_rows = activity_logs_count($db, $filters);
    $rows       = activity_logs_query($db, $filters, $per_page, $offset);
    $summary    = activity_logs_summary($db);
    $user_list  = activity_logs_users($db);
} catch (Throwable $e) {
    $total_rows = 0;
    $rows       = [];
    $summary    = ['total' => 0, 'today' => 0, 'week' => 0, 'users' => 0];
    $user_list  = [];
}

$total_pages = max(1, (int)ceil($total_rows / $per_page));
$categories  = activity_log_categories();
$has_filters = ($f_q !== '' || $f_category !== '' || $f_user !== '' || $f_from !== '' || $f_to !== '');

/** Category → icon glyph (monochrome theme, so distinction comes from the icon). */
$cat_icons = [
    'auth'     => 'security',
    'users'    => 'person_add',
    'students' => 'school',
    'staff'    => 'badge',
    'fees'     => 'payments',
    'payroll'  => 'account_balance_wallet',
    'settings' => 'settings',
    'system'   => 'storage',
    'other'    => 'label',
];

/** Rebuild the query string for pagination while keeping filters. */
function logs_page_url(int $page): string
{
    $qs = $_GET;
    $qs['page'] = $page;
    return 'logs?' . http_build_query($qs);
}

include 'includes/header.php';
?>

<style>
.logs-wrap { max-width: 1180px; margin: 0 auto; }

/* ---------- Page head ---------- */
.logs-head { display: flex; align-items: center; gap: 14px; margin-bottom: 20px; }
.logs-head .head-icon {
    width: 46px; height: 46px; border-radius: 12px; flex: 0 0 auto;
    background: var(--mono-solid, #111); color: var(--mono-on-solid, #fff);
    display: flex; align-items: center; justify-content: center;
}
.logs-head .head-icon .mi { font-size: 24px; }
.logs-head h2 { margin: 0 0 3px; font-size: 22px; }
.logs-head p { margin: 0; font-size: 13px; color: var(--text-secondary, #5f6368); }

/* ---------- Stat cards ---------- */
.logs-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 14px; margin-bottom: 20px; }
.logs-stat {
    display: flex; align-items: center; gap: 14px;
    background: var(--bg-card, #fff); border: 1px solid var(--border-color, #e5e7eb);
    border-radius: 12px; padding: 16px;
}
.logs-stat .chip {
    width: 44px; height: 44px; border-radius: 11px; flex: 0 0 auto;
    background: var(--mono-solid, #111); color: var(--mono-on-solid, #fff);
    display: flex; align-items: center; justify-content: center;
}
.logs-stat .chip .mi { font-size: 22px; }
.logs-stat .meta { min-width: 0; }
.logs-stat .num { font-size: 24px; font-weight: 700; line-height: 1.1; color: var(--text-primary, #111827); }
.logs-stat .lbl { font-size: 11px; font-weight: 600; letter-spacing: .04em; text-transform: uppercase; color: var(--text-secondary, #6b7280); }

/* ---------- Filters ---------- */
.logs-filters { background: var(--bg-card, #fff); border: 1px solid var(--border-color, #e5e7eb); border-radius: 12px; padding: 16px; margin-bottom: 18px; }
.logs-filter-grid { display: grid; grid-template-columns: 2fr 1fr 1fr 1fr 1fr; gap: 12px; }
@media (max-width: 980px) { .logs-filter-grid { grid-template-columns: 1fr 1fr; } }
@media (max-width: 560px) { .logs-filter-grid { grid-template-columns: 1fr; } }
.logs-filters .fld label { display: block; font-size: 12px; font-weight: 600; color: var(--text-secondary, #6b7280); margin-bottom: 5px; }
.logs-filters .form-control { width: 100%; }
.logs-filter-actions { display: flex; gap: 8px; margin-top: 14px; padding-top: 14px; border-top: 1px solid var(--border-light, #f1f3f5); }

/* ---------- Table card ---------- */
.logs-card { background: var(--bg-card, #fff); border: 1px solid var(--border-color, #e5e7eb); border-radius: 12px; overflow: hidden; }
.logs-card .card-top { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 15px 18px; border-bottom: 1px solid var(--border-light, #f1f3f5); }
.logs-card .card-top h3 { margin: 0; font-size: 15px; }
.logs-card .card-top .muted { font-size: 12px; color: var(--text-secondary, #6b7280); }

.logs-table { width: 100%; border-collapse: collapse; font-size: 13px; }
.logs-table th, .logs-table td { padding: 12px 16px; text-align: left; border-bottom: 1px solid var(--border-light, #f1f3f5); vertical-align: middle; }
.logs-table th { font-size: 11px; text-transform: uppercase; letter-spacing: .04em; color: var(--text-secondary, #6b7280); background: var(--bg-hover, #fafafa); font-weight: 600; white-space: nowrap; }
.logs-table tbody tr:last-child td { border-bottom: none; }
.logs-table tbody tr:hover { background: var(--bg-hover, #fafafa); }
.logs-when { white-space: nowrap; color: var(--text-secondary, #4b5563); }
.logs-desc { color: var(--text-primary, #1f2937); }
.logs-ip { font-family: 'Consolas', monospace; font-size: 12px; color: var(--text-secondary, #6b7280); white-space: nowrap; }
.logs-act { font-weight: 600; color: var(--text-primary, #111827); white-space: nowrap; }

.log-user { display: flex; align-items: center; gap: 8px; }
.log-user .avatar {
    width: 28px; height: 28px; border-radius: 50%; flex: 0 0 auto;
    background: var(--mono-surface-2, #f0f0f0); color: var(--mono-text, #111);
    border: 1px solid var(--border-color, #e5e7eb);
    display: flex; align-items: center; justify-content: center;
    font-size: 11px; font-weight: 700; text-transform: uppercase;
}
.log-user .who { display: flex; flex-direction: column; line-height: 1.25; }
.log-user .who strong { font-weight: 600; }
.log-user .who span { font-size: 11px; color: var(--text-secondary, #6b7280); }

.log-badge {
    display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px; border-radius: 999px;
    font-size: 11px; font-weight: 600; white-space: nowrap;
    background: var(--mono-surface-2, #f0f0f0); color: var(--mono-text, #111);
    border: 1px solid var(--border-color, #e5e7eb);
}
.log-badge .mi { font-size: 14px; }

/* ---------- Pagination ---------- */
.logs-pager { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 14px 18px; border-top: 1px solid var(--border-light, #f1f3f5); }
.logs-pager .range { font-size: 12px; color: var(--text-secondary, #6b7280); }
.logs-pager .pages { display: flex; gap: 6px; flex-wrap: wrap; }
.logs-pager a, .logs-pager .cur, .logs-pager .dots {
    display: inline-flex; align-items: center; justify-content: center;
    min-width: 32px; height: 32px; padding: 0 10px; border-radius: 8px;
    border: 1px solid var(--border-color, #e5e7eb); text-decoration: none;
    font-size: 13px; color: var(--text-primary, #111827);
}
.logs-pager a:hover { background: var(--bg-hover, #f3f4f6); }
.logs-pager .cur { background: var(--mono-solid, #111); color: var(--mono-on-solid, #fff); border-color: var(--mono-solid, #111); }
.logs-pager .dots { border-color: transparent; }

/* ---------- Empty state ---------- */
.logs-empty { padding: 54px 24px; text-align: center; color: var(--text-secondary, #6b7280); }
.logs-empty .icon-ring {
    width: 64px; height: 64px; margin: 0 auto 14px; border-radius: 50%;
    border: 1px dashed var(--border-color, #d1d5db);
    display: flex; align-items: center; justify-content: center;
}
.logs-empty .icon-ring .mi { font-size: 30px; opacity: .55; }
.logs-empty h4 { margin: 0 0 6px; color: var(--text-primary, #111827); font-size: 15px; }
.logs-empty p { margin: 0; font-size: 13px; }
</style>

<div class="logs-wrap">
    <div class="logs-head">
        <div class="head-icon"><span class="mi mi-history"></span></div>
        <div>
            <h2>System Logs</h2>
            <p>Every recorded happening on the system — sign-ins, users created or changed, and other activity — newest first.</p>
        </div>
    </div>

    <div class="logs-stats">
        <div class="logs-stat">
            <div class="chip"><span class="mi mi-list_alt"></span></div>
            <div class="meta">
                <div class="num"><?php echo number_format($summary['total']); ?></div>
                <div class="lbl">Total events</div>
            </div>
        </div>
        <div class="logs-stat">
            <div class="chip"><span class="mi mi-calendar_today"></span></div>
            <div class="meta">
                <div class="num"><?php echo number_format($summary['today']); ?></div>
                <div class="lbl">Today</div>
            </div>
        </div>
        <div class="logs-stat">
            <div class="chip"><span class="mi mi-date_range"></span></div>
            <div class="meta">
                <div class="num"><?php echo number_format($summary['week']); ?></div>
                <div class="lbl">Last 7 days</div>
            </div>
        </div>
        <div class="logs-stat">
            <div class="chip"><span class="mi mi-people"></span></div>
            <div class="meta">
                <div class="num"><?php echo number_format($summary['users']); ?></div>
                <div class="lbl">Users on system</div>
            </div>
        </div>
    </div>

    <form method="GET" class="logs-filters">
        <div class="logs-filter-grid">
            <div class="fld">
                <label>Search</label>
                <input type="text" name="q" class="form-control" placeholder="Description, action or user" value="<?php echo htmlspecialchars($f_q); ?>">
            </div>
            <div class="fld">
                <label>Category</label>
                <select name="category" class="form-control">
                    <option value="">All categories</option>
                    <?php foreach ($categories as $ck => $cl): ?>
                        <option value="<?php echo htmlspecialchars($ck); ?>" <?php echo $f_category === $ck ? 'selected' : ''; ?>><?php echo htmlspecialchars($cl); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="fld">
                <label>User</label>
                <select name="user" class="form-control">
                    <option value="">All users</option>
                    <?php foreach ($user_list as $un): ?>
                        <option value="<?php echo htmlspecialchars($un); ?>" <?php echo $f_user === $un ? 'selected' : ''; ?>><?php echo htmlspecialchars($un); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="fld">
                <label>From</label>
                <input type="date" name="from" class="form-control" value="<?php echo htmlspecialchars($f_from); ?>">
            </div>
            <div class="fld">
                <label>To</label>
                <input type="date" name="to" class="form-control" value="<?php echo htmlspecialchars($f_to); ?>">
            </div>
        </div>
        <div class="logs-filter-actions">
            <button type="submit" class="btn btn-primary"><span class="mi mi-tune"></span>Apply filters</button>
            <?php if ($has_filters): ?>
                <a href="logs" class="btn btn-ghost"><span class="mi mi-clear"></span>Clear</a>
            <?php endif; ?>
        </div>
    </form>

    <div class="logs-card">
        <div class="card-top">
            <h3>Activity Timeline</h3>
            <div class="muted">
                <?php echo number_format($total_rows); ?> event<?php echo $total_rows === 1 ? '' : 's'; ?> found
                <?php if ($total_rows > 0): ?>
                    · page <?php echo $page_no; ?> of <?php echo $total_pages; ?>
                <?php endif; ?>
            </div>
        </div>

        <?php if (empty($rows)): ?>
            <div class="logs-empty">
                <div class="icon-ring"><span class="mi mi-history"></span></div>
                <h4>No activity recorded<?php echo $has_filters ? ' for these filters' : ' yet'; ?></h4>
                <p><?php echo $has_filters ? 'Try adjusting or clearing the filters above.' : 'Sign-ins and user management actions are logged here automatically.'; ?></p>
            </div>
        <?php else: ?>
            <div style="overflow-x:auto;">
                <table class="logs-table">
                    <thead>
                        <tr>
                            <th>When</th>
                            <th>User</th>
                            <th>Category</th>
                            <th>Activity</th>
                            <th>Details</th>
                            <th>IP</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                            <?php
                            $cat     = $r['category'] ?? 'other';
                            $icon    = $cat_icons[$cat] ?? 'label';
                            $label   = $categories[$cat] ?? ucfirst($cat);
                            $name    = $r['user_name'] ?: 'System';
                            $initial = mb_substr(trim((string)$name), 0, 1);
                            ?>
                            <tr>
                                <td class="logs-when"><?php echo htmlspecialchars(date('d M Y, H:i', strtotime((string)$r['created_at']))); ?></td>
                                <td>
                                    <div class="log-user">
                                        <div class="avatar"><?php echo htmlspecialchars($initial !== '' ? $initial : '?'); ?></div>
                                        <div class="who">
                                            <strong><?php echo htmlspecialchars($name); ?></strong>
                                            <?php if (!empty($r['user_role'])): ?>
                                                <span><?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', (string)$r['user_role']))); ?></span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <span class="log-badge"><span class="mi mi-<?php echo htmlspecialchars($icon); ?>"></span><?php echo htmlspecialchars($label); ?></span>
                                </td>
                                <td class="logs-act"><?php echo htmlspecialchars(activity_log_action_label((string)$r['action'])); ?></td>
                                <td class="logs-desc"><?php echo htmlspecialchars((string)($r['description'] ?? '')); ?></td>
                                <td class="logs-ip"><?php echo htmlspecialchars((string)($r['ip_address'] ?? '')); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($total_pages > 1): ?>
                <div class="logs-pager">
                    <div class="range">Showing <?php echo $offset + 1; ?>–<?php echo min($offset + $per_page, $total_rows); ?> of <?php echo number_format($total_rows); ?></div>
                    <div class="pages">
                        <?php if ($page_no > 1): ?>
                            <a href="<?php echo htmlspecialchars(logs_page_url($page_no - 1)); ?>"><span class="mi mi-chevron_left"></span></a>
                        <?php endif; ?>
                        <?php
                        $start = max(1, $page_no - 2);
                        $end   = min($total_pages, $page_no + 2);
                        if ($start > 1) {
                            echo '<a href="' . htmlspecialchars(logs_page_url(1)) . '">1</a>';
                            if ($start > 2) { echo '<span class="dots">…</span>'; }
                        }
                        for ($p = $start; $p <= $end; $p++) {
                            if ($p === $page_no) {
                                echo '<span class="cur">' . $p . '</span>';
                            } else {
                                echo '<a href="' . htmlspecialchars(logs_page_url($p)) . '">' . $p . '</a>';
                            }
                        }
                        if ($end < $total_pages) {
                            if ($end < $total_pages - 1) { echo '<span class="dots">…</span>'; }
                            echo '<a href="' . htmlspecialchars(logs_page_url($total_pages)) . '">' . $total_pages . '</a>';
                        }
                        ?>
                        <?php if ($page_no < $total_pages): ?>
                            <a href="<?php echo htmlspecialchars(logs_page_url($page_no + 1)); ?>"><span class="mi mi-chevron_right"></span></a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
