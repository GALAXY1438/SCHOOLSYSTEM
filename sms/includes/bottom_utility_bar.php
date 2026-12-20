<?php
$bu_role = $_SESSION['role'] ?? '';
// The parent app has its own bottom navigation, so this extra Home/Back bar is
// redundant on phones and is hidden there (it stays on desktop).
$bu_hide_mobile = ($bu_role === 'parent');
$bu_home = 'dashboard.php';
if ($bu_role === 'teacher') {
    $bu_home = 'teacher_dashboard.php';
} elseif ($bu_role === 'parent') {
    $bu_home = 'parent_dashboard.php';
}
$bu_current = basename($_SERVER['PHP_SELF'] ?? '');
$bu_on_home = ($bu_current === $bu_home);
?>
<nav class="bottom-utility-bar no-print" aria-label="Page navigation">
    <div class="bu-inner">
        <a class="bu-btn<?php echo $bu_on_home ? ' is-current' : ''; ?>" href="<?php echo htmlspecialchars($bu_home); ?>"<?php echo $bu_on_home ? ' aria-current="page"' : ''; ?>>
            <span class="mi mi-home"></span><span>Home</span>
        </a>
        <button type="button" class="bu-btn" id="bu-back" data-home="<?php echo htmlspecialchars($bu_home); ?>">
            <span class="mi mi-arrow_back"></span><span>Back</span>
        </button>
    </div>
</nav>
<style>
    .bottom-utility-bar {
        position: fixed;
        left: 0;
        right: 0;
        bottom: 0;
        z-index: 900;
        background: var(--mono-surface, #fff);
        border-top: 1px solid var(--mono-border, #dedede);
        padding: 6px 16px;
        padding-bottom: max(6px, env(safe-area-inset-bottom));
    }
    .bu-inner {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        max-width: 520px;
        margin: 0 auto;
    }
    .bu-btn {
        height: 32px;
        padding: 0 14px;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        border: 1px solid var(--mono-border, #dedede);
        border-radius: 6px;
        background: var(--mono-surface, #fff);
        color: var(--mono-text, #0f0f0f);
        font-family: inherit;
        font-size: 12px;
        font-weight: 500;
        text-decoration: none;
        cursor: pointer;
        transition: background-color .15s ease, border-color .15s ease;
    }
    .bu-btn:hover {
        background: var(--mono-hover, #ededed);
        border-color: var(--mono-border-strong, #111);
    }
    .bu-btn.is-current {
        background: var(--mono-solid, #111);
        border-color: var(--mono-border-strong, #111);
        color: var(--mono-on-solid, #fff);
    }
    .bu-btn .mi { font-size: 16px; }
    body { padding-bottom: 56px; }
    body.bu-raised { padding-bottom: 136px !important; }
    .bottom-utility-bar.bu-raised { bottom: 78px; }
    <?php if ($bu_hide_mobile): ?>
    /* Parent app: the parent bottom nav handles navigation on phones */
    @media (max-width: 768px) {
        .bottom-utility-bar { display: none !important; }
        body, body.bu-raised { padding-bottom: 80px !important; }
    }
    <?php endif; ?>
    @media (min-width: 769px) {
        body.super_admin-portal .bottom-utility-bar,
        body.custom-portal .bottom-utility-bar { left: 280px; }
    }
    @media print {
        .bottom-utility-bar { display: none !important; }
        body { padding-bottom: 0 !important; }
    }
</style>
<script>
    (function () {
        var back = document.getElementById('bu-back');
        if (back) {
            back.addEventListener('click', function () {
                if (window.history.length > 1) {
                    window.history.back();
                } else {
                    window.location.href = this.getAttribute('data-home');
                }
            });
        }
        function hasOwnBottomBar() {
            var selectors = ['.teacher-bottom-nav', '.parent-bottom-nav', '.mobile-quick-actions'];
            for (var i = 0; i < selectors.length; i++) {
                var el = document.querySelector(selectors[i]);
                if (el && window.getComputedStyle(el).display !== 'none') {
                    return true;
                }
            }
            return false;
        }
        function sync() {
            var bar = document.querySelector('.bottom-utility-bar');
            if (!bar) return;
            var raised = hasOwnBottomBar();
            bar.classList.toggle('bu-raised', raised);
            document.body.classList.toggle('bu-raised', raised);
        }
        sync();
        var mq = window.matchMedia('(max-width: 768px)');
        if (mq.addEventListener) mq.addEventListener('change', sync);
    })();
</script>