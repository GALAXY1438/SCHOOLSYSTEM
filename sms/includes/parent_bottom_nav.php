<!-- Material Bottom Navigation (Mobile Only) -->
<?php
// Keep the app theme colour available even on parent pages that don't include
// the shared parent header, so the bar is always themed.
$__nav_cfg    = function_exists('app_config') ? app_config('parent') : [];
$__nav_accent = $__nav_cfg['color'] ?? '#ff9800';
?>
<style>
    :root { --app-accent: <?php echo htmlspecialchars($__nav_accent); ?>; }
    /* Bottom Navigation Styles */
    .parent-bottom-nav {
        position: fixed;
        bottom: 0;
        left: 0;
        right: 0;
        background: var(--app-accent, #ff9800);
        box-shadow: 0 -1px 0 rgba(0, 0, 0, .15);
        display: flex;
        justify-content: space-around;
        padding: 10px 0 14px 0;
        z-index: 9999;
        width: 100%;
        max-width: 100vw;
    }
    
    .parent-bottom-nav .nav-item {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 4px;
        padding: 4px 4px;
        text-decoration: none;
        color: rgba(255, 255, 255, .78);
        transition: color 0.3s;
        flex: 1;
        max-width: 80px;
        min-width: 0;
    }
    
    .parent-bottom-nav .nav-item.active {
        color: #ffffff;
        font-weight: 700;
    }
    
    .parent-bottom-nav .nav-item .mi {
        font-size: 24px;
    }
    
    .parent-bottom-nav .nav-item span {
        font-size: 10px;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        max-width: 100%;
    }
    
    /* Floating chat button (bottom-right) */
    .parent-chat-fab {
        position: fixed;
        right: 18px;
        bottom: 96px;
        width: 56px;
        height: 56px;
        border-radius: 50%;
        background: var(--app-accent, #ff9800);
        color: #ffffff;
        display: flex;
        align-items: center;
        justify-content: center;
        box-shadow: 0 6px 18px rgba(0, 0, 0, .3);
        z-index: 9998;
        text-decoration: none;
        transition: transform .15s ease;
    }

    .parent-chat-fab .mi {
        font-size: 26px;
        color: #ffffff;
    }

    .parent-chat-fab:active {
        transform: scale(.94);
    }

    /* The floating dark/light toggle is injected bottom-right by the theme
       injector; lift it above the chat button so the two never overlap. */
    .mono-theme-toggle {
        bottom: 164px !important;
        right: 16px !important;
    }

    /* Hide on desktop */
    @media (min-width: 769px) {
        .parent-bottom-nav {
            display: none;
        }
        .parent-chat-fab {
            right: 24px;
            bottom: 24px;
        }
        .mono-theme-toggle {
            bottom: 96px !important;
            right: 24px !important;
        }
    }
    
    /* Add padding to body on mobile to prevent content being hidden */
    @media (max-width: 768px) {
        body {
            padding-bottom: 80px !important;
        }
    }
</style>

<?php
$current_page = basename($_SERVER['PHP_SELF']);
// Get first child ID for results link
$first_child_id = 0;
if (isset($children) && !empty($children)) {
    $first_child_id = $children[0]['id'];
}
?>

<div class="parent-bottom-nav">
    <a href="parent_dashboard" class="nav-item <?php echo ($current_page == 'parent_dashboard.php') ? 'active' : ''; ?>">
        <span class="mi mi-home"></span>
        <span>Home</span>
    </a>
    <?php if (app_feature_enabled('parent', 'children')): ?>
    <a href="my_children" class="nav-item <?php echo ($current_page == 'my_children.php') ? 'active' : ''; ?>">
        <span class="mi mi-groups"></span>
        <span>Children</span>
    </a>
    <?php endif; ?>
    <?php if (app_feature_enabled('parent', 'results')): ?>
    <a href="parent_view_results<?php echo $first_child_id ? '?student_id='.$first_child_id : ''; ?>" class="nav-item <?php echo ($current_page == 'parent_view_results.php') ? 'active' : ''; ?>">
        <span class="mi mi-assessment"></span>
        <span>Results</span>
    </a>
    <?php endif; ?>
    <?php if (app_feature_enabled('parent', 'assignments')): ?>
    <a href="parent_assignments" class="nav-item <?php echo ($current_page == 'parent_assignments.php') ? 'active' : ''; ?>">
        <span class="mi mi-assignment"></span>
        <span>Homework</span>
    </a>
    <?php endif; ?>
</div>

<?php if (app_feature_enabled('parent', 'chat') && $current_page !== 'parent_chat.php'): ?>
<!-- Floating chat button (bottom-right), instead of a nav bar item -->
<a href="parent_chat" class="parent-chat-fab" title="Chat with teachers" aria-label="Chat with teachers">
    <span class="mi mi-chat"></span>
</a>
<?php endif; ?>

<!-- PWA Install Prompt - Parent Portal -->
<div id="pwa-install-banner" style="
    display: none;
    position: fixed;
    bottom: 90px;
    left: 12px;
    right: 12px;
    background: var(--mono-surface, #ffffff);
    border-radius: 12px;
    box-shadow: var(--mono-shadow, 0 4px 20px rgba(0,0,0,0.15));
    padding: 14px;
    z-index: 10000;
    align-items: center;
    gap: 10px;
    border-left: 4px solid var(--mono-solid, #111111);
    font-family: 'Roboto', sans-serif;
">
    <div style="width:40px;height:40px;background:var(--mono-solid, #111111);border-radius:8px;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
        <span class="mi mi-family_restroom" style="color:var(--mono-on-solid, #ffffff);font-size:22px;"></span>
    </div>
    <div style="flex:1;min-width:0;">
        <div style="font-size:13px;font-weight:600;color:var(--mono-text, #0f0f0f);">Install Parent App</div>
        <div style="font-size:11px;color:var(--mono-muted, #7c7c7c);">Add to home screen for quick access</div>
    </div>
    <div style="display:flex;gap:6px;flex-shrink:0;">
        <button id="pwa-install-btn" style="background:var(--mono-solid, #111111);color:var(--mono-on-solid, #ffffff);border:none;border-radius:6px;padding:7px 14px;font-size:12px;font-weight:500;cursor:pointer;">Install</button>
        <button id="pwa-dismiss-btn" style="background:transparent;color:var(--mono-text-2, #4a4a4a);border:1px solid var(--mono-border, #dedede);border-radius:6px;padding:7px 10px;font-size:12px;cursor:pointer;">✕</button>
    </div>
</div>

<script>
(function() {
    let deferredPrompt = null;
    const banner = document.getElementById('pwa-install-banner');
    const installBtn = document.getElementById('pwa-install-btn');
    const dismissBtn = document.getElementById('pwa-dismiss-btn');
    if (!banner) return;
    if (sessionStorage.getItem('pwa-parent-dismissed')) return;
    if (window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone) return;
    window.addEventListener('beforeinstallprompt', (e) => {
        e.preventDefault();
        deferredPrompt = e;
        banner.style.display = 'flex';
    });
    installBtn && installBtn.addEventListener('click', async () => {
        if (!deferredPrompt) return;
        deferredPrompt.prompt();
        await deferredPrompt.userChoice;
        deferredPrompt = null;
        banner.style.display = 'none';
    });
    dismissBtn && dismissBtn.addEventListener('click', () => {
        banner.style.display = 'none';
        sessionStorage.setItem('pwa-parent-dismissed', '1');
    });
    window.addEventListener('appinstalled', () => { banner.style.display = 'none'; });
})();
</script>
