<!-- Material Bottom Navigation (Mobile Only) -->
<?php
// Keep the app theme colour available even if a page omits the shared header,
// so the bar is always themed like the parent portal.
$__tnav_cfg    = function_exists('app_config') ? app_config('teacher') : [];
$__tnav_accent = $__tnav_cfg['color'] ?? '#667eea';
?>
<style>
    :root { --app-accent: <?php echo htmlspecialchars($__tnav_accent); ?>; }
    /* Bottom Navigation Styles */
    .teacher-bottom-nav {
        position: fixed;
        bottom: 0;
        left: 0;
        right: 0;
        background: var(--app-accent, #667eea);
        box-shadow: 0 -1px 0 rgba(0, 0, 0, .15);
        display: flex;
        justify-content: space-around;
        padding: 10px 0 14px 0;
        z-index: 9999;
        width: 100%;
    }
    
    .teacher-bottom-nav .nav-item {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 4px;
        padding: 4px 8px;
        text-decoration: none;
        color: rgba(255, 255, 255, .78);
        transition: color 0.3s;
        flex: 1;
        max-width: 80px;
        min-width: 0;
    }
    
    .teacher-bottom-nav .nav-item.active {
        color: #ffffff;
        font-weight: 700;
    }
    
    .teacher-bottom-nav .nav-item .mi {
        font-size: 24px;
    }
    
    .teacher-bottom-nav .nav-item span {
        font-size: 10px;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        max-width: 100%;
    }

    /* Floating chat button (bottom-right), matching the parent portal */
    .teacher-chat-fab {
        position: fixed;
        right: 18px;
        bottom: 96px;
        width: 56px;
        height: 56px;
        border-radius: 50%;
        background: var(--app-accent, #667eea);
        color: #ffffff;
        display: flex;
        align-items: center;
        justify-content: center;
        box-shadow: 0 6px 18px rgba(0, 0, 0, .3);
        z-index: 9998;
        text-decoration: none;
        transition: transform .15s ease;
    }
    .teacher-chat-fab .mi { font-size: 26px; color: #ffffff; }
    .teacher-chat-fab:active { transform: scale(.94); }

    /* The floating dark/light toggle is injected bottom-right by the theme
       injector; lift it above the chat button so the two never overlap. */
    .mono-theme-toggle {
        bottom: 164px !important;
        right: 16px !important;
    }
    
    /* Hide on desktop */
    @media (min-width: 769px) {
        .teacher-bottom-nav {
            display: none;
        }
        .teacher-chat-fab {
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

<?php $__tnav_current = basename($_SERVER['PHP_SELF']); ?>
<div class="teacher-bottom-nav">
    <a href="teacher_dashboard" class="nav-item <?php echo ($__tnav_current == 'teacher_dashboard.php') ? 'active' : ''; ?>">
        <span class="mi mi-home"></span>
        <span>Home</span>
    </a>
    <?php if (app_feature_enabled('teacher', 'classes')): ?>
    <a href="my_classes" class="nav-item <?php echo ($__tnav_current == 'my_classes.php') ? 'active' : ''; ?>">
        <span class="mi mi-class"></span>
        <span>Classes</span>
    </a>
    <?php endif; ?>
    <?php if (app_feature_enabled('teacher', 'attendance')): ?>
    <a href="mark_attendance" class="nav-item <?php echo ($__tnav_current == 'mark_attendance.php') ? 'active' : ''; ?>">
        <span class="mi mi-how_to_reg"></span>
        <span>Attend</span>
    </a>
    <?php endif; ?>
    <?php if (!empty($sms_teacher_reviewer)): ?>
    <a href="result_approvals" class="nav-item <?php echo ($__tnav_current == 'result_approvals.php') ? 'active' : ''; ?>">
        <span class="mi mi-assignment_turned_in"></span>
        <span>Review</span>
    </a>
    <?php endif; ?>
    <a href="my_account" class="nav-item <?php echo ($__tnav_current == 'my_account.php') ? 'active' : ''; ?>">
        <span class="mi mi-person"></span>
        <span>Profile</span>
    </a>
</div>

<?php if (app_feature_enabled('teacher', 'chat') && $__tnav_current !== 'teacher_parent_chat.php'): ?>
<!-- Floating chat button (bottom-right), instead of a nav bar item -->
<a href="teacher_parent_chat" class="teacher-chat-fab" title="Chat with parents" aria-label="Chat with parents">
    <span class="mi mi-chat"></span>
</a>
<?php endif; ?>

<!-- PWA Install Prompt - Teacher Portal -->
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
    border-left: 4px solid var(--app-accent, #667eea);
    font-family: 'Roboto', sans-serif;
">
    <div style="width:40px;height:40px;background:var(--app-accent, #667eea);border-radius:8px;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
        <span class="mi mi-cast_for_education" style="color:#ffffff;font-size:22px;"></span>
    </div>
    <div style="flex:1;min-width:0;">
        <div style="font-size:13px;font-weight:600;color:var(--mono-text, #0f0f0f);">Install Teacher App</div>
        <div style="font-size:11px;color:var(--mono-muted, #7c7c7c);">Add to home screen for quick access</div>
    </div>
    <div style="display:flex;gap:6px;flex-shrink:0;">
        <button id="pwa-install-btn" style="background:var(--app-accent, #667eea);color:#ffffff;border:none;border-radius:6px;padding:7px 14px;font-size:12px;font-weight:500;cursor:pointer;">Install</button>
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
