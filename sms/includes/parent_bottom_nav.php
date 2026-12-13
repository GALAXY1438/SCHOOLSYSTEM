<!-- Material Bottom Navigation (Mobile Only) -->
<style>
    /* Bottom Navigation Styles */
    .parent-bottom-nav {
        position: fixed;
        bottom: 0;
        left: 0;
        right: 0;
        background: var(--mono-surface, #ffffff);
        box-shadow: 0 -1px 0 var(--mono-border, #dedede);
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
        padding: 4px 8px;
        text-decoration: none;
        color: var(--mono-muted, #7c7c7c);
        transition: color 0.3s;
        flex: 1;
        max-width: 80px;
        min-width: 0;
    }
    
    .parent-bottom-nav .nav-item.active {
        color: var(--mono-text, #0f0f0f);
        font-weight: 600;
    }
    
    .parent-bottom-nav .nav-item .material-icons {
        font-size: 24px;
    }
    
    .parent-bottom-nav .nav-item span {
        font-size: 10px;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        max-width: 100%;
    }
    
    /* Hide on desktop */
    @media (min-width: 769px) {
        .parent-bottom-nav {
            display: none;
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
    <a href="parent_dashboard.php" class="nav-item <?php echo ($current_page == 'parent_dashboard.php') ? 'active' : ''; ?>">
        <span class="material-icons">home</span>
        <span>Home</span>
    </a>
    <a href="my_children.php" class="nav-item <?php echo ($current_page == 'my_children.php') ? 'active' : ''; ?>">
        <span class="material-icons">groups</span>
        <span>Children</span>
    </a>
    <a href="parent_view_results.php<?php echo $first_child_id ? '?student_id='.$first_child_id : ''; ?>" class="nav-item <?php echo ($current_page == 'parent_view_results.php') ? 'active' : ''; ?>">
        <span class="material-icons">assessment</span>
        <span>Results</span>
    </a>
    <a href="parent_assignments.php" class="nav-item <?php echo ($current_page == 'parent_assignments.php') ? 'active' : ''; ?>">
        <span class="material-icons">assignment</span>
        <span>Homework</span>
    </a>
    <a href="profile.php" class="nav-item <?php echo ($current_page == 'profile.php') ? 'active' : ''; ?>">
        <span class="material-icons">person</span>
        <span>Profile</span>
    </a>
</div>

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
        <span class="material-icons" style="color:var(--mono-on-solid, #ffffff);font-size:22px;">family_restroom</span>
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
