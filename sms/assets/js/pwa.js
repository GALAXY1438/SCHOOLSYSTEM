(function () {
    var deferredPrompt = null;

    function isStandalone() {
        return window.matchMedia('(display-mode: standalone)').matches ||
            window.navigator.standalone === true;
    }

    window.addEventListener('beforeinstallprompt', function (e) {
        e.preventDefault();
        deferredPrompt = e;
    });

    document.addEventListener('DOMContentLoaded', function () {
        var btn = document.getElementById('installAppBtn');
        if (!btn) return;
        if (isStandalone()) {
            btn.style.display = 'none';
            return;
        }
        btn.addEventListener('click', function () {
            if (deferredPrompt) {
                deferredPrompt.prompt();
                deferredPrompt.userChoice.then(function () { deferredPrompt = null; });
                return;
            }
            alert('To install this app:\n\n' +
                '\u2022 Chrome on this computer: browser menu \u2192 "Install app" (or "Create shortcut").\n' +
                '\u2022 Android: browser menu \u2192 "Add to Home screen".\n' +
                '\u2022 iPhone / iPad: Share \u2192 "Add to Home Screen".\n\n' +
                'Full install (standalone window + offline) requires HTTPS. This site is currently served over HTTP, so the browser hides the install prompt.');
        });
    });
})();
