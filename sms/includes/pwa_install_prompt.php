<?php
/**
 * PWA Install Prompt Banner
 * Include this at the bottom of pages (before </body>) to show an install prompt.
 * Works for admin, teacher, and parent portals.
 */
$pwa_theme = $pwa_theme ?? '#1976d2';
$pwa_role = $pwa_role ?? 'app';
?>
<!-- PWA Install Prompt -->
<div id="pwa-install-banner" style="
    display: none;
    position: fixed;
    bottom: <?php echo (isset($has_bottom_nav) && $has_bottom_nav) ? '80px' : '16px'; ?>;
    left: 16px;
    right: 16px;
    background: white;
    border-radius: 12px;
    box-shadow: 0 4px 20px rgba(0,0,0,0.15);
    padding: 16px;
    z-index: 9999;
    display: none;
    align-items: center;
    gap: 12px;
    border-left: 4px solid <?php echo htmlspecialchars($pwa_theme); ?>;
    font-family: 'Roboto', sans-serif;
">
    <div style="
        width: 44px;
        height: 44px;
        background: <?php echo htmlspecialchars($pwa_theme); ?>;
        border-radius: 10px;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    ">
        <span class="material-icons" style="color: white; font-size: 24px;">school</span>
    </div>
    <div style="flex: 1; min-width: 0;">
        <div style="font-size: 14px; font-weight: 600; color: #202124; margin-bottom: 2px;">Install App</div>
        <div style="font-size: 12px; color: #5f6368; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
            Add to your home screen for quick access
        </div>
    </div>
    <div style="display: flex; gap: 8px; flex-shrink: 0;">
        <button id="pwa-install-btn" style="
            background: <?php echo htmlspecialchars($pwa_theme); ?>;
            color: white;
            border: none;
            border-radius: 6px;
            padding: 8px 16px;
            font-size: 13px;
            font-weight: 500;
            cursor: pointer;
            font-family: 'Roboto', sans-serif;
        ">Install</button>
        <button id="pwa-dismiss-btn" style="
            background: transparent;
            color: #5f6368;
            border: 1px solid #e0e0e0;
            border-radius: 6px;
            padding: 8px 12px;
            font-size: 13px;
            cursor: pointer;
            font-family: 'Roboto', sans-serif;
        ">✕</button>
    </div>
</div>

<script>
(function() {
    let deferredPrompt = null;
    const banner = document.getElementById('pwa-install-banner');
    const installBtn = document.getElementById('pwa-install-btn');
    const dismissBtn = document.getElementById('pwa-dismiss-btn');

    // Don't show if already dismissed in this session
    if (sessionStorage.getItem('pwa-banner-dismissed')) return;

    // Don't show if already installed (standalone mode)
    if (window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone) return;

    window.addEventListener('beforeinstallprompt', (e) => {
        e.preventDefault();
        deferredPrompt = e;
        banner.style.display = 'flex';
    });

    if (installBtn) {
        installBtn.addEventListener('click', async () => {
            if (!deferredPrompt) return;
            deferredPrompt.prompt();
            const { outcome } = await deferredPrompt.userChoice;
            deferredPrompt = null;
            banner.style.display = 'none';
        });
    }

    if (dismissBtn) {
        dismissBtn.addEventListener('click', () => {
            banner.style.display = 'none';
            sessionStorage.setItem('pwa-banner-dismissed', '1');
        });
    }

    window.addEventListener('appinstalled', () => {
        banner.style.display = 'none';
        deferredPrompt = null;
    });
})();
</script>
