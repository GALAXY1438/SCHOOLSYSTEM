<?php
/**
 * Finance Workspace component
 * ---------------------------
 * Renders the Finance Management workspace as a professional top-tabbed panel
 * for use on the main dashboards. Each section loads the finance module in
 * embed mode (finance.php?embed=1&tab=...) inside a self-sizing frame.
 *
 * Usage:  include 'includes/finance_workspace.php';
 */

if (!function_exists('userHasPermission') || !userHasPermission('finance.view')) {
    return;
}

// Section groups shown as the primary tabs. Each group maps to one or more
// finance module tabs (the same keys finance.php understands via ?tab=).
$fw_groups = [
    'overview' => ['label' => 'Overview', 'icon' => 'dashboard', 'tabs' => [
        ['tab' => 'overview', 'label' => 'Overview', 'icon' => 'dashboard'],
    ]],
    'fees' => ['label' => 'Fees', 'icon' => 'receipt_long', 'tabs' => [
        ['tab' => 'components', 'label' => 'Fee Structures', 'icon' => 'attach_money'],
        ['tab' => 'balances',   'label' => 'Student Balances', 'icon' => 'account_balance_wallet'],
        ['tab' => 'discounts',  'label' => 'Discounts', 'icon' => 'local_offer'],
    ]],
    'payments' => ['label' => 'Payments', 'icon' => 'payments', 'tabs' => [
        ['tab' => 'payments',   'label' => 'Record Payment', 'icon' => 'payment'],
        ['tab' => 'mpesa',      'label' => 'M-Pesa', 'icon' => 'phone_android'],
        ['tab' => 'settings',   'label' => 'Payment Settings', 'icon' => 'settings'],
        ['tab' => 'api_config', 'label' => 'API Channels', 'icon' => 'api'],
    ]],
    'accounts' => ['label' => 'Accounts', 'icon' => 'account_balance', 'tabs' => [
        ['tab' => 'expenses', 'label' => 'Expenses', 'icon' => 'money_off'],
        ['tab' => 'income',   'label' => 'Income', 'icon' => 'trending_up'],
        ['tab' => 'sms',      'label' => 'SMS Alerts', 'icon' => 'sms'],
    ]],
    'reports' => ['label' => 'Reports', 'icon' => 'assessment', 'tabs' => [
        ['tab' => 'reports',  'label' => 'Reports', 'icon' => 'assessment'],
        ['tab' => 'analysis', 'label' => 'Analysis', 'icon' => 'analytics'],
    ]],
];

$fw_default_group = 'overview';
?>
<style>
.fw { background: var(--mono-surface, #fff); border: 1px solid var(--mono-border, #dedede); border-radius: 12px; overflow: hidden; margin-bottom: 20px; }
.fw-head { display: flex; align-items: center; gap: 12px; padding: 14px 16px; border-bottom: 1px solid var(--mono-border, #dedede); }
.fw-head-icon { width: 40px; height: 40px; border-radius: 10px; background: var(--mono-surface-2, #f2f2f2); display: flex; align-items: center; justify-content: center; flex: 0 0 auto; }
.fw-head-icon .material-icons { font-size: 20px; color: var(--mono-text, #111); }
.fw-head-text h3 { margin: 0; font-size: 15px; font-weight: 600; color: var(--mono-text, #111); }
.fw-head-text p { margin: 2px 0 0; font-size: 12px; color: var(--mono-muted, #7c7c7c); }
.fw-open { margin-left: auto; display: inline-flex; align-items: center; gap: 6px; padding: 7px 12px; border: 1px solid var(--mono-border, #dedede); border-radius: 8px; background: var(--mono-surface, #fff); color: var(--mono-text, #111); font-size: 12px; font-weight: 500; text-decoration: none; white-space: nowrap; }
.fw-open:hover { background: var(--mono-hover, #ededed); border-color: var(--mono-border-strong, #111); }
.fw-open .material-icons { font-size: 16px; }

.fw-tabs { display: flex; gap: 2px; padding: 0 8px; border-bottom: 1px solid var(--mono-border, #dedede); overflow-x: auto; }
.fw-tab { display: inline-flex; align-items: center; gap: 7px; padding: 11px 14px; border: 0; border-bottom: 2px solid transparent; background: none; font-family: inherit; font-size: 13px; font-weight: 500; color: var(--mono-muted, #7c7c7c); cursor: pointer; white-space: nowrap; }
.fw-tab .material-icons { font-size: 17px; }
.fw-tab:hover { color: var(--mono-text, #111); }
.fw-tab.active { color: var(--mono-text, #111); border-bottom-color: var(--mono-solid, #111); font-weight: 600; }

.fw-subtabs { padding: 10px 16px; border-bottom: 1px solid var(--mono-border, #dedede); background: var(--mono-surface-2, #fafafa); }
.fw-substrip { display: none; gap: 6px; flex-wrap: wrap; }
.fw-substrip.active { display: flex; }
.fw-subtab { display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; border: 1px solid var(--mono-border, #dedede); border-radius: 999px; background: var(--mono-surface, #fff); color: var(--mono-text-2, #4a4a4a); font-family: inherit; font-size: 12px; font-weight: 500; cursor: pointer; }
.fw-subtab .material-icons { font-size: 15px; }
.fw-subtab:hover { border-color: var(--mono-border-strong, #111); }
.fw-subtab.active { background: var(--mono-solid, #111); border-color: var(--mono-solid, #111); color: var(--mono-on-solid, #fff); }

.fw-frame { background: var(--mono-bg, #f4f4f4); }
.fw-frame iframe { width: 100%; height: 560px; min-height: 420px; border: 0; display: block; background: var(--mono-bg, #f4f4f4); }
@media (max-width: 640px) {
    .fw-head { flex-wrap: wrap; }
    .fw-open { margin-left: 0; }
}
</style>

<section class="fw" data-fw>
    <div class="fw-head">
        <div class="fw-head-icon"><span class="material-icons">account_balance</span></div>
        <div class="fw-head-text">
            <h3>Finance Management</h3>
            <p>Fee structures, payments, accounts and reports — organised in one workspace.</p>
        </div>
        <a class="fw-open" href="finance.php" target="_blank" rel="noopener">
            <span class="material-icons">open_in_new</span><span>Open full page</span>
        </a>
    </div>

    <nav class="fw-tabs" role="tablist" aria-label="Finance sections">
        <?php foreach ($fw_groups as $gkey => $group): ?>
        <button type="button" class="fw-tab<?php echo $gkey === $fw_default_group ? ' active' : ''; ?>"
                data-group="<?php echo htmlspecialchars($gkey, ENT_QUOTES, 'UTF-8'); ?>" role="tab">
            <span class="material-icons"><?php echo $group['icon']; ?></span><?php echo htmlspecialchars($group['label'], ENT_QUOTES, 'UTF-8'); ?>
        </button>
        <?php endforeach; ?>
    </nav>

    <div class="fw-subtabs">
        <?php foreach ($fw_groups as $gkey => $group): ?>
        <div class="fw-substrip<?php echo $gkey === $fw_default_group ? ' active' : ''; ?>" data-group="<?php echo htmlspecialchars($gkey, ENT_QUOTES, 'UTF-8'); ?>">
            <?php foreach ($group['tabs'] as $t): ?>
            <button type="button" class="fw-subtab" data-tab="<?php echo htmlspecialchars($t['tab'], ENT_QUOTES, 'UTF-8'); ?>">
                <span class="material-icons"><?php echo $t['icon']; ?></span><?php echo htmlspecialchars($t['label'], ENT_QUOTES, 'UTF-8'); ?>
            </button>
            <?php endforeach; ?>
        </div>
        <?php endforeach; ?>
    </div>

    <div class="fw-frame">
        <iframe title="Finance Management workspace" loading="lazy"
                src="finance.php?embed=1&tab=<?php echo htmlspecialchars($fw_groups[$fw_default_group]['tabs'][0]['tab'], ENT_QUOTES, 'UTF-8'); ?>"></iframe>
    </div>
</section>

<script>
(function () {
    var root = document.querySelector('[data-fw]');
    if (!root) { return; }

    var frame = root.querySelector('.fw-frame iframe');
    var topTabs = root.querySelectorAll('.fw-tabs .fw-tab');
    var strips = root.querySelectorAll('.fw-substrip');

    function loadTab(tab) {
        if (!frame || !tab) { return; }
        var url = 'finance.php?embed=1&tab=' + encodeURIComponent(tab);
        if (frame.getAttribute('src') !== url) { frame.setAttribute('src', url); }
    }

    function selectSub(btn) {
        var strip = btn.closest('.fw-substrip');
        if (strip) {
            strip.querySelectorAll('.fw-subtab').forEach(function (b) { b.classList.toggle('active', b === btn); });
        }
        loadTab(btn.getAttribute('data-tab'));
    }

    function selectGroup(group) {
        topTabs.forEach(function (b) { b.classList.toggle('active', b.getAttribute('data-group') === group); });
        strips.forEach(function (s) { s.classList.toggle('active', s.getAttribute('data-group') === group); });
        var strip = root.querySelector('.fw-substrip[data-group="' + group + '"]');
        if (strip) {
            var first = strip.querySelector('.fw-subtab');
            if (first) { selectSub(first); }
        }
    }

    topTabs.forEach(function (b) {
        b.addEventListener('click', function () { selectGroup(b.getAttribute('data-group')); });
    });
    root.querySelectorAll('.fw-subtab').forEach(function (b) {
        b.addEventListener('click', function () { selectSub(b); });
    });

    // Auto-size the frame using the height reported by the embedded page.
    window.addEventListener('message', function (e) {
        var d = e.data;
        if (d && d.type === 'sms-finance-height' && frame) {
            var h = parseInt(d.height, 10);
            if (h && h > 200) { frame.style.height = h + 'px'; }
        }
    });

    selectGroup('overview');
})();
</script>
