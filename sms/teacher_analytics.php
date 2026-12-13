<?php
require_once 'config/database.php';
require_once 'config/session.php';
require_once 'includes/functions.php';

requireLogin();
requireRole('super_admin');

$db = (new Database())->connect();

function ta_query($db, $sql, $fallback = [])
{
    try {
        $stmt = $db->query($sql);
        return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : $fallback;
    } catch (Exception $e) {
        return $fallback;
    }
}

function ta_scalar($db, $sql, $default = 0)
{
    try {
        $val = $db->query($sql)->fetchColumn();
        return $val === false || $val === null ? $default : $val;
    } catch (Exception $e) {
        return $default;
    }
}

/* ---------- KPIs ---------- */
$teacher_count   = (int) ta_scalar($db, "SELECT COUNT(*) FROM users WHERE role ILIKE '%teacher%' AND status = 'active'");
$student_count   = (int) ta_scalar($db, "SELECT COUNT(*) FROM students WHERE status = 'active'");
$class_count     = (int) ta_scalar($db, "SELECT COUNT(*) FROM classes");
$exam_count      = (int) ta_scalar($db, "SELECT COUNT(*) FROM exams_new");
$avg_percentage  = ta_scalar($db, "SELECT ROUND(AVG(percentage), 1) FROM student_exam_results_new WHERE percentage IS NOT NULL", null);
$result_count    = (int) ta_scalar($db, "SELECT COUNT(*) FROM student_exam_results_new WHERE percentage IS NOT NULL");

/* ---------- Teachers ---------- */
$teachers = ta_query($db, "
    SELECT u.full_name, u.email, u.phone, u.status, u.last_login
    FROM users u
    WHERE u.role ILIKE '%teacher%'
    ORDER BY u.full_name
");

/* ---------- Class performance ---------- */
$class_performance = ta_query($db, "
    SELECT c.id,
           COALESCE(c.class_name, c.grade_level || ' ' || COALESCE(c.stream_name, '')) AS label,
           c.grade_level,
           COUNT(DISTINCT s.id) AS students,
           COUNT(DISTINCT e.id) AS exams,
           ROUND(AVG(r.percentage), 1) AS avg_pct
    FROM classes c
    LEFT JOIN cbc_grades g ON g.grade_name = c.grade_level
    LEFT JOIN students s ON s.class_id = c.id AND s.status = 'active'
    LEFT JOIN exams_new e ON e.grade_id = g.id
    LEFT JOIN student_exam_results_new r ON r.exam_id = e.id AND r.student_id = s.id
    GROUP BY c.id, c.class_name, c.grade_level, c.stream_name
    ORDER BY c.grade_level NULLS LAST, c.class_name
");

$student_avgs = ta_query($db, "
    SELECT c.id AS class_id, s.id AS student_id, AVG(r.percentage) AS avg_pct
    FROM classes c
    JOIN students s ON s.class_id = c.id AND s.status = 'active'
    JOIN cbc_grades g ON g.grade_name = c.grade_level
    JOIN exams_new e ON e.grade_id = g.id
    JOIN student_exam_results_new r ON r.exam_id = e.id AND r.student_id = s.id
    WHERE r.percentage IS NOT NULL
    GROUP BY c.id, s.id
");
$class_bands = [];
foreach ($student_avgs as $sa) {
    $cid = (int)$sa['class_id'];
    if (!isset($class_bands[$cid])) {
        $class_bands[$cid] = ['excellent' => 0, 'good' => 0, 'needs_help' => 0];
    }
    $p = (float)$sa['avg_pct'];
    if ($p >= 75) {
        $class_bands[$cid]['excellent']++;
    } elseif ($p >= 50) {
        $class_bands[$cid]['good']++;
    } else {
        $class_bands[$cid]['needs_help']++;
    }
}

/* ---------- Term performance ---------- */
$term_performance = ta_query($db, "
    SELECT t.term_name, y.year_name,
           COUNT(DISTINCT e.id) AS exams,
           COUNT(DISTINCT r.student_id) AS students,
           COUNT(r.id) AS entries,
           ROUND(AVG(r.percentage), 1) AS avg_pct
    FROM terms t
    LEFT JOIN academic_years y ON y.id = t.academic_year_id
    LEFT JOIN exams_new e ON e.term_id = t.id
    LEFT JOIN student_exam_results_new r ON r.exam_id = e.id AND r.percentage IS NOT NULL
    GROUP BY t.id, t.term_name, y.year_name
    ORDER BY y.year_name NULLS LAST, t.id
");

/* ---------- Recent exams ---------- */
$recent_exams = ta_query($db, "
    SELECT e.exam_name, e.exam_date,
           COALESCE(g.grade_name, 'Unassigned') AS grade_name,
           COUNT(r.id) AS entries,
           ROUND(AVG(r.percentage), 1) AS avg_pct
    FROM exams_new e
    LEFT JOIN cbc_grades g ON g.id = e.grade_id
    LEFT JOIN student_exam_results_new r ON r.exam_id = e.id AND r.percentage IS NOT NULL
    GROUP BY e.id, e.exam_name, e.exam_date, g.grade_name
    ORDER BY e.exam_date DESC NULLS LAST, e.id DESC
    LIMIT 8
");

/* ---------- Trend (last 10 exams) ---------- */
$trend = ta_query($db, "
    SELECT e.exam_name, e.exam_date, ROUND(AVG(r.percentage), 1) AS avg_pct
    FROM exams_new e
    JOIN student_exam_results_new r ON r.exam_id = e.id AND r.percentage IS NOT NULL
    GROUP BY e.id, e.exam_name, e.exam_date
    ORDER BY e.exam_date ASC NULLS LAST, e.id ASC
    LIMIT 10
");

$page_title = "Teacher Performance Analytics";
include 'includes/header.php';
?>

<style>
    .ta-page {
        width: 100%;
        box-sizing: border-box;
        padding: 4px 0 40px;
        font-family: 'Roboto', 'Segoe UI', Arial, sans-serif;
    }
    .ta-topbar {
        display: flex;
        align-items: center;
        gap: 16px;
        margin-bottom: 18px;
        flex-wrap: wrap;
    }
    .ta-title {
        display: flex;
        align-items: center;
        gap: 12px;
        min-width: 0;
    }
    .ta-title-icon {
        width: 40px;
        height: 40px;
        border-radius: 10px;
        display: flex;
        align-items: center;
        justify-content: center;
        background: var(--mono-solid, #111827);
        color: var(--mono-on-solid, #fff);
        flex-shrink: 0;
    }
    .ta-title-icon .material-icons { font-size: 22px; }
    .ta-title h1 {
        margin: 0;
        font-size: 18px;
        font-weight: 600;
        color: var(--mono-text, #111827);
        letter-spacing: -0.2px;
    }
    .ta-title p {
        margin: 2px 0 0;
        font-size: 13px;
        color: var(--mono-muted, #6b7280);
    }
    .ta-toggle {
        margin-left: auto;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        background: var(--mono-surface, #fff);
        border: 1px solid var(--mono-border, #e0e0e0);
        border-radius: 8px;
        padding: 7px 14px;
        font-size: 13px;
        font-family: inherit;
        color: var(--mono-text-2, #374151);
        cursor: pointer;
    }
    .ta-toggle .material-icons { font-size: 18px; }

    .ta-kpis {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
        gap: 12px;
        margin-bottom: 20px;
    }
    .ta-kpi {
        background: var(--mono-surface, #fff);
        border: 1px solid var(--mono-border, #e5e7eb);
        border-radius: 12px;
        padding: 16px 18px;
        display: flex;
        align-items: center;
        gap: 14px;
    }
    .ta-kpi-icon {
        width: 38px;
        height: 38px;
        border-radius: 9px;
        border: 1px solid var(--mono-border, #e5e7eb);
        background: var(--mono-surface-2, #fafafa);
        color: var(--mono-text-2, #374151);
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    .ta-kpi-icon .material-icons { font-size: 20px; }
    .ta-kpi-label {
        font-size: 11.5px;
        font-weight: 600;
        letter-spacing: 0.6px;
        text-transform: uppercase;
        color: var(--mono-muted, #6b7280);
    }
    .ta-kpi-value {
        font-size: 22px;
        font-weight: 600;
        color: var(--mono-text, #111827);
        letter-spacing: -0.4px;
        line-height: 1.25;
    }
    .ta-kpi-sub {
        font-size: 11.5px;
        color: var(--mono-muted, #9ca3af);
        margin-top: 1px;
    }

    .ta-grid {
        display: grid;
        grid-template-columns: minmax(0, 1.15fr) minmax(0, 1fr);
        gap: 16px;
        margin-bottom: 16px;
    }
    @media (max-width: 1100px) { .ta-grid { grid-template-columns: 1fr; } }

    .ta-card {
        background: var(--mono-surface, #fff);
        border: 1px solid var(--mono-border, #e5e7eb);
        border-radius: 12px;
        overflow: hidden;
    }
    .ta-card-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        padding: 15px 18px;
        border-bottom: 1px solid var(--mono-border, #e5e7eb);
    }
    .ta-card-head h2 {
        margin: 0;
        font-size: 14px;
        font-weight: 600;
        color: var(--mono-text, #111827);
    }
    .ta-card-head span.tag {
        font-size: 11px;
        color: var(--mono-muted, #6b7280);
        border: 1px solid var(--mono-border, #e5e7eb);
        border-radius: 999px;
        padding: 3px 9px;
        white-space: nowrap;
    }
    .ta-card-body { padding: 0; overflow-x: auto; }
    .ta-card-body.pad { padding: 16px 18px; }

    .ta-table { width: 100%; border-collapse: collapse; }
    .ta-table th {
        text-align: left;
        font-size: 11px;
        font-weight: 600;
        letter-spacing: 0.6px;
        text-transform: uppercase;
        color: var(--mono-muted, #6b7280);
        background: var(--mono-surface-2, #fafafa);
        padding: 9px 14px;
        border-bottom: 1px solid var(--mono-border, #e5e7eb);
        white-space: nowrap;
    }
    .ta-table td {
        padding: 11px 14px;
        font-size: 13px;
        color: var(--mono-text-2, #374151);
        border-bottom: 1px solid var(--mono-border, #f0f0f0);
        vertical-align: middle;
    }
    .ta-table tr:last-child td { border-bottom: none; }
    .ta-table td.num, .ta-table th.num { text-align: right; }
    .ta-table td.strong { color: var(--mono-text, #111827); font-weight: 500; }
    .ta-table .muted { color: var(--mono-muted, #9ca3af); }

    .ta-pill {
        display: inline-block;
        min-width: 44px;
        text-align: center;
        padding: 3px 8px;
        border-radius: 999px;
        font-size: 12px;
        font-weight: 600;
        border: 1px solid var(--mono-border, #e5e7eb);
        color: var(--mono-text, #111827);
        background: var(--mono-surface-2, #fafafa);
    }

    .ta-empty {
        padding: 40px 20px;
        text-align: center;
        color: var(--mono-muted, #6b7280);
    }
    .ta-empty .material-icons { font-size: 34px; color: var(--mono-border-strong, #d1d5db); display: block; margin: 0 auto 8px; }
    .ta-empty p { margin: 0; font-size: 13px; }

    .ta-bars { padding: 18px; display: flex; flex-direction: column; gap: 14px; }
    .ta-bar-row { display: grid; grid-template-columns: 150px minmax(0, 1fr) 52px; gap: 12px; align-items: center; }
    .ta-bar-name {
        font-size: 12.5px;
        color: var(--mono-text-2, #374151);
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .ta-bar-track {
        height: 8px;
        border-radius: 999px;
        background: var(--mono-hover, #f0f0f0);
        overflow: hidden;
    }
    .ta-bar-fill {
        height: 100%;
        border-radius: 999px;
        background: var(--mono-solid, #111827);
        opacity: 0.82;
    }
    .ta-bar-val {
        font-size: 12px;
        font-weight: 600;
        color: var(--mono-text, #111827);
        text-align: right;
    }
</style>

<div class="content-area">
    <div class="ta-page">

        <div class="ta-topbar">
            <div class="ta-title">
                <div class="ta-title-icon"><span class="material-icons">insights</span></div>
                <div>
                    <h1>Teacher Performance Analytics</h1>
                    <p>Teaching staff, class results and exam trends</p>
                </div>
            </div>
            <button type="button" class="ta-toggle" onclick="toggleTaKpis()">
                <span class="material-icons" id="taKpiIcon">visibility_off</span>
                <span id="taKpiLabel">Hide KPIs</span>
            </button>
        </div>

        <div class="ta-kpis" id="taKpiGrid">
            <div class="ta-kpi">
                <div class="ta-kpi-icon"><span class="material-icons">school</span></div>
                <div>
                    <div class="ta-kpi-label">Teachers</div>
                    <div class="ta-kpi-value"><?php echo number_format($teacher_count); ?></div>
                    <div class="ta-kpi-sub">active teaching accounts</div>
                </div>
            </div>
            <div class="ta-kpi">
                <div class="ta-kpi-icon"><span class="material-icons">groups</span></div>
                <div>
                    <div class="ta-kpi-label">Students</div>
                    <div class="ta-kpi-value"><?php echo number_format($student_count); ?></div>
                    <div class="ta-kpi-sub"><?php echo number_format($class_count); ?> classes</div>
                </div>
            </div>
            <div class="ta-kpi">
                <div class="ta-kpi-icon"><span class="material-icons">assignment</span></div>
                <div>
                    <div class="ta-kpi-label">Exams Recorded</div>
                    <div class="ta-kpi-value"><?php echo number_format($exam_count); ?></div>
                    <div class="ta-kpi-sub"><?php echo number_format($result_count); ?> result entries</div>
                </div>
            </div>
            <div class="ta-kpi">
                <div class="ta-kpi-icon"><span class="material-icons">trending_up</span></div>
                <div>
                    <div class="ta-kpi-label">Average Score</div>
                    <div class="ta-kpi-value"><?php echo $avg_percentage !== null ? number_format((float)$avg_percentage, 1) . '%' : '—'; ?></div>
                    <div class="ta-kpi-sub">across all exams</div>
                </div>
            </div>
        </div>

        <div class="ta-grid">
            <div class="ta-card">
                <div class="ta-card-head">
                    <h2>Teachers Overview</h2>
                    <span class="tag"><?php echo count($teachers); ?> staff</span>
                </div>
                <div class="ta-card-body">
                    <?php if (empty($teachers)): ?>
                        <div class="ta-empty">
                            <span class="material-icons">badge</span>
                            <p>No teacher accounts yet. Add teaching staff under User Management to see them here.</p>
                        </div>
                    <?php else: ?>
                        <table class="ta-table">
                            <thead>
                                <tr>
                                    <th>Teacher</th>
                                    <th>Contact</th>
                                    <th>Status</th>
                                    <th>Last Login</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($teachers as $t): ?>
                                <tr>
                                    <td class="strong"><?php echo htmlspecialchars($t['full_name']); ?></td>
                                    <td><?php echo htmlspecialchars($t['phone'] ?: ($t['email'] ?: '—')); ?></td>
                                    <td><span class="ta-pill"><?php echo htmlspecialchars(ucfirst($t['status'] ?: 'active')); ?></span></td>
                                    <td class="muted"><?php echo $t['last_login'] ? date('d M Y', strtotime($t['last_login'])) : 'Never'; ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </div>

            <div class="ta-card">
                <div class="ta-card-head">
                    <h2>Term-wise Performance</h2>
                    <span class="tag">all terms</span>
                </div>
                <div class="ta-card-body">
                    <?php if (empty($term_performance)): ?>
                        <div class="ta-empty">
                            <span class="material-icons">event_busy</span>
                            <p>No terms recorded.</p>
                        </div>
                    <?php else: ?>
                        <table class="ta-table">
                            <thead>
                                <tr>
                                    <th>Term</th>
                                    <th class="num">Exams</th>
                                    <th class="num">Entries</th>
                                    <th class="num">Average</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($term_performance as $tp): ?>
                                <tr>
                                    <td class="strong">
                                        <?php echo htmlspecialchars(trim(($tp['year_name'] ? $tp['year_name'] . ' · ' : '') . $tp['term_name'])); ?>
                                    </td>
                                    <td class="num"><?php echo number_format((int)$tp['exams']); ?></td>
                                    <td class="num"><?php echo number_format((int)$tp['entries']); ?></td>
                                    <td class="num">
                                        <?php if ($tp['avg_pct'] !== null): ?>
                                            <span class="ta-pill"><?php echo number_format((float)$tp['avg_pct'], 1); ?>%</span>
                                        <?php else: ?>
                                            <span class="muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="ta-card" style="margin-bottom: 16px;">
            <div class="ta-card-head">
                <h2>Class Performance Overview</h2>
                <span class="tag"><?php echo count($class_performance); ?> classes</span>
            </div>
            <div class="ta-card-body">
                <?php if (empty($class_performance)): ?>
                    <div class="ta-empty">
                        <span class="material-icons">class</span>
                        <p>No classes found.</p>
                    </div>
                <?php else: ?>
                    <table class="ta-table">
                        <thead>
                            <tr>
                                <th>Class</th>
                                <th class="num">Students</th>
                                <th class="num">Exams</th>
                                <th class="num">Average</th>
                                <th class="num">Avg &ge; 75%</th>
                                <th class="num">Avg 50–74%</th>
                                <th class="num">Avg &lt; 50%</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($class_performance as $cp): ?>
                            <?php $bands = $class_bands[(int)$cp['id']] ?? ['excellent' => 0, 'good' => 0, 'needs_help' => 0]; ?>
                            <tr>
                                <td class="strong"><?php echo htmlspecialchars(trim($cp['label'])); ?></td>
                                <td class="num"><?php echo number_format((int)$cp['students']); ?></td>
                                <td class="num"><?php echo number_format((int)$cp['exams']); ?></td>
                                <td class="num">
                                    <?php if ($cp['avg_pct'] !== null): ?>
                                        <span class="ta-pill"><?php echo number_format((float)$cp['avg_pct'], 1); ?>%</span>
                                    <?php else: ?>
                                        <span class="muted">—</span>
                                    <?php endif; ?>
                                </td>
                                <td class="num"><?php echo number_format($bands['excellent']); ?></td>
                                <td class="num"><?php echo number_format($bands['good']); ?></td>
                                <td class="num"><?php echo number_format($bands['needs_help']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>

        <div class="ta-grid">
            <div class="ta-card">
                <div class="ta-card-head">
                    <h2>Recent Exam Records</h2>
                    <span class="tag">latest 8</span>
                </div>
                <div class="ta-card-body">
                    <?php if (empty($recent_exams)): ?>
                        <div class="ta-empty">
                            <span class="material-icons">assignment_late</span>
                            <p>No exams recorded yet.</p>
                        </div>
                    <?php else: ?>
                        <table class="ta-table">
                            <thead>
                                <tr>
                                    <th>Exam</th>
                                    <th>Grade</th>
                                    <th>Date</th>
                                    <th class="num">Entries</th>
                                    <th class="num">Average</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($recent_exams as $ex): ?>
                                <tr>
                                    <td class="strong"><?php echo htmlspecialchars($ex['exam_name']); ?></td>
                                    <td><?php echo htmlspecialchars($ex['grade_name']); ?></td>
                                    <td class="muted"><?php echo $ex['exam_date'] ? date('d M Y', strtotime($ex['exam_date'])) : '—'; ?></td>
                                    <td class="num"><?php echo number_format((int)$ex['entries']); ?></td>
                                    <td class="num">
                                        <?php if ($ex['avg_pct'] !== null): ?>
                                            <span class="ta-pill"><?php echo number_format((float)$ex['avg_pct'], 1); ?>%</span>
                                        <?php else: ?>
                                            <span class="muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </div>

            <div class="ta-card">
                <div class="ta-card-head">
                    <h2>Performance Trends</h2>
                    <span class="tag">average per exam</span>
                </div>
                <?php if (empty($trend)): ?>
                    <div class="ta-empty">
                        <span class="material-icons">show_chart</span>
                        <p>No exam results to chart yet.</p>
                    </div>
                <?php else: ?>
                    <div class="ta-bars">
                        <?php foreach ($trend as $tr): ?>
                            <div class="ta-bar-row">
                                <div class="ta-bar-name" title="<?php echo htmlspecialchars($tr['exam_name']); ?>">
                                    <?php echo htmlspecialchars($tr['exam_name']); ?>
                                </div>
                                <div class="ta-bar-track">
                                    <div class="ta-bar-fill" style="width: <?php echo max(2, min(100, (float)$tr['avg_pct'])); ?>%;"></div>
                                </div>
                                <div class="ta-bar-val"><?php echo number_format((float)$tr['avg_pct'], 1); ?>%</div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

    </div>
</div>

<script>
function toggleTaKpis(force) {
    var grid = document.getElementById('taKpiGrid');
    if (!grid) return;
    var hidden = force !== undefined ? !force : !grid.hidden;
    grid.hidden = hidden;
    grid.style.display = hidden ? 'none' : '';
    var icon = document.getElementById('taKpiIcon');
    var label = document.getElementById('taKpiLabel');
    if (icon) icon.textContent = hidden ? 'visibility' : 'visibility_off';
    if (label) label.textContent = hidden ? 'Show KPIs' : 'Hide KPIs';
    try { localStorage.setItem('ta_kpis_hidden', hidden ? '1' : '0'); } catch (e) {}
}
document.addEventListener('DOMContentLoaded', function () {
    var saved = null;
    try { saved = localStorage.getItem('ta_kpis_hidden'); } catch (e) {}
    if (saved === '1') toggleTaKpis(false);
});
</script>

<?php include 'includes/footer.php'; ?>
