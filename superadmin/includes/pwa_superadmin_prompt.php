<!-- PWA Install Prompt - Super Admin -->
<div id="pwa-install-banner" style="
    display: none;
    position: fixed;
    bottom: 16px;
    left: 16px;
    right: 16px;
    background: white;
    border-radius: 12px;
    box-shadow: 0 4px 20px rgba(0,0,0,0.15);
    padding: 16px;
    z-index: 9999;
    align-items: center;
    gap: 12px;
    border-left: 4px solid #1976d2;
    font-family: 'Segoe UI', 'Segoe UI Variable', system-ui, -apple-system, BlinkMacSystemFont, 'Inter', Roboto, 'Helvetica Neue', Arial, sans-serif;
    max-width: 480px;
    margin: 0 auto;
">
    <div style="
        width: 44px;
        height: 44px;
        background: #1976d2;
        border-radius: 10px;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    ">
        <span class="mi mi-admin_panel_settings" style="color: white; font-size: 24px;"></span>
    </div>
    <div style="flex: 1; min-width: 0;">
        <div style="font-size: 14px; font-weight: 600; color: #202124; margin-bottom: 2px;">Install Super Admin App</div>
        <div style="font-size: 12px; color: #5f6368;">Add to your home screen for quick access</div>
    </div>
    <div style="display: flex; gap: 8px; flex-shrink: 0;">
        <button id="pwa-install-btn" style="
            background: #1976d2;
            color: white;
            border: none;
            border-radius: 6px;
            padding: 8px 16px;
            font-size: 13px;
            font-weight: 500;
            cursor: pointer;
            font-family: 'Segoe UI', 'Segoe UI Variable', system-ui, -apple-system, BlinkMacSystemFont, 'Inter', Roboto, 'Helvetica Neue', Arial, sans-serif;
        ">Install</button>
        <button id="pwa-dismiss-btn" style="
            background: transparent;
            color: #5f6368;
            border: 1px solid #e0e0e0;
            border-radius: 6px;
            padding: 8px 12px;
            font-size: 13px;
            cursor: pointer;
            font-family: 'Segoe UI', 'Segoe UI Variable', system-ui, -apple-system, BlinkMacSystemFont, 'Inter', Roboto, 'Helvetica Neue', Arial, sans-serif;
        ">✕</button>
    </div>
</div>

<script>
(function() {
    let deferredPrompt = null;
    const banner = document.getElementById('pwa-install-banner');
    const installBtn = document.getElementById('pwa-install-btn');
    const dismissBtn = document.getElementById('pwa-dismiss-btn');

    if (!banner) return;
    if (sessionStorage.getItem('pwa-banner-dismissed')) return;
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
