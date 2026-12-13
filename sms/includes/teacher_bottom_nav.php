<!-- Material Bottom Navigation (Mobile Only) -->
<style>
    /* Bottom Navigation Styles */
    .teacher-bottom-nav {
        position: fixed;
        bottom: 0;
        left: 0;
        right: 0;
        background: white;
        box-shadow: 0 -2px 4px rgba(0,0,0,0.1);
        display: flex;
        justify-content: space-around;
        padding: 10px 0 14px 0;
        z-index: 1000;
        width: 100%;
    }
    
    .teacher-bottom-nav .nav-item {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 4px;
        padding: 4px 8px;
        text-decoration: none;
        color: #757575;
        transition: color 0.3s;
        flex: 1;
        max-width: 80px;
        min-width: 0;
    }
    
    .teacher-bottom-nav .nav-item.active {
        color: #673ab7;
    }
    
    .teacher-bottom-nav .nav-item .material-icons {
        font-size: 24px;
    }
    
    .teacher-bottom-nav .nav-item span {
        font-size: 10px;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        max-width: 100%;
    }
    
    /* Hide on desktop */
    @media (min-width: 769px) {
        .teacher-bottom-nav {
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

<div class="teacher-bottom-nav">
    <a href="teacher_dashboard.php" class="nav-item <?php echo (basename($_SERVER['PHP_SELF']) == 'teacher_dashboard.php') ? 'active' : ''; ?>">
        <span class="material-icons">home</span>
        <span>Home</span>
    </a>
    <a href="my_classes.php" class="nav-item <?php echo (basename($_SERVER['PHP_SELF']) == 'my_classes.php') ? 'active' : ''; ?>">
        <span class="material-icons">class</span>
        <span>Classes</span>
    </a>
    <a href="mark_attendance.php" class="nav-item <?php echo (basename($_SERVER['PHP_SELF']) == 'mark_attendance.php') ? 'active' : ''; ?>">
        <span class="material-icons">how_to_reg</span>
        <span>Attend</span>
    </a>
    <a href="teacher_parent_chat.php" class="nav-item <?php echo (basename($_SERVER['PHP_SELF']) == 'teacher_parent_chat.php') ? 'active' : ''; ?>">
        <span class="material-icons">chat</span>
        <span>Chat</span>
    </a>
    <a href="my_account.php" class="nav-item <?php echo (basename($_SERVER['PHP_SELF']) == 'my_account.php') ? 'active' : ''; ?>">
        <span class="material-icons">person</span>
        <span>Profile</span>
    </a>
</div>

<!-- PWA Install Prompt - Teacher Portal -->
<div id="pwa-install-banner" style="
    display: none;
    position: fixed;
    bottom: 90px;
    left: 12px;
    right: 12px;
    background: white;
    border-radius: 12px;
    box-shadow: 0 4px 20px rgba(0,0,0,0.15);
    padding: 14px;
    z-index: 10000;
    align-items: center;
    gap: 10px;
    border-left: 4px solid #673ab7;
    font-family: 'Roboto', sans-serif;
">
    <div style="width:40px;height:40px;background:#673ab7;border-radius:8px;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
        <span class="material-icons" style="color:white;font-size:22px;">cast_for_education</span>
    </div>
    <div style="flex:1;min-width:0;">
        <div style="font-size:13px;font-weight:600;color:#202124;">Install Teacher App</div>
        <div style="font-size:11px;color:#5f6368;">Add to home screen for quick access</div>
    </div>
    <div style="display:flex;gap:6px;flex-shrink:0;">
        <button id="pwa-install-btn" style="background:#673ab7;color:white;border:none;border-radius:6px;padding:7px 14px;font-size:12px;font-weight:500;cursor:pointer;">Install</button>
        <button id="pwa-dismiss-btn" style="background:transparent;color:#5f6368;border:1px solid #e0e0e0;border-radius:6px;padding:7px 10px;font-size:12px;cursor:pointer;">✕</button>
    </div>
</div>

<script>
(function() {
    let deferredPrompt = null;
    const banner = document.getElementById('pwa-install-banner');
    const installBtn = document.getElementById('pwa-install-btn');
    const dismissBtn = document.getElementById('pwa-dismiss-btn');
    if (!banner) return;
    if (sessionStorage.getItem('pwa-teacher-dismissed')) return;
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
        sessionStorage.setItem('pwa-teacher-dismissed', '1');
    });
    window.addEventListener('appinstalled', () => { banner.style.display = 'none'; });
})();
</script>
