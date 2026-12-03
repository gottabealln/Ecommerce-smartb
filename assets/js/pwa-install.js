/**
 * Smartb PWA Install Manager
 * - Registers Service Worker (sw.js)
 * - Captures Chrome/Edge/Android beforeinstallprompt
 * - Wires all [data-pwa-install] buttons to trigger native app installation
 * - Provides a crisp fallback instruction modal for iOS Safari or browsers without native prompt
 */
(() => {
    const swPath = document.currentScript?.dataset.sw || 'sw.js';

    if ('serviceWorker' in navigator) {
        window.addEventListener('load', () => {
            navigator.serviceWorker.register(swPath).catch((err) => {
                console.warn('SW registration skipped:', err);
            });
        });
    }

    let deferredPrompt = null;
    const isStandalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
    const installButtons = Array.from(document.querySelectorAll('[data-pwa-install]'));

    if (isStandalone) {
        installButtons.forEach((btn) => btn.classList.add('d-none'));
        return;
    }

    window.addEventListener('beforeinstallprompt', (e) => {
        e.preventDefault();
        deferredPrompt = e;
        installButtons.forEach((btn) => {
            btn.classList.remove('d-none');
            btn.dataset.nativeReady = '1';
        });
    });

    window.addEventListener('appinstalled', () => {
        deferredPrompt = null;
        installButtons.forEach((btn) => btn.classList.add('d-none'));
    });

    function showInstallGuide() {
        const isIOS = /iPad|iPhone|iPod/.test(navigator.userAgent);
        let modalEl = document.getElementById('pwaInstallGuideModal');
        if (!modalEl) {
            const html = `
                <div class="modal fade" id="pwaInstallGuideModal" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered">
                        <div class="modal-content border-0" style="border-radius: 22px;">
                            <div class="modal-header border-0 pb-0">
                                <h5 class="modal-title fw-bold">
                                    <i class="bi bi-phone me-2" style="color:#003B95;"></i>Install as an App
                                </h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body small text-muted">
                                ${isIOS ? `
                                    <p class="mb-2">Install this store on your iPhone / iPad home screen:</p>
                                    <ol class="ps-3 mb-0 d-flex flex-column gap-2">
                                        <li>Tap the <strong>Share</strong> icon <i class="bi bi-box-arrow-up"></i> in Safari's toolbar.</li>
                                        <li>Scroll down and tap <strong>Add to Home Screen</strong>.</li>
                                        <li>Tap <strong>Add</strong> in the top-right corner.</li>
                                    </ol>
                                ` : `
                                    <p class="mb-2">Install this store directly on your device for instant app-like access:</p>
                                    <ol class="ps-3 mb-0 d-flex flex-column gap-2">
                                        <li>Click the <strong>Install icon</strong> <i class="bi bi-plus-square"></i> on the right side of your browser's address bar (or open the browser menu <strong>⋮</strong>).</li>
                                        <li>Select <strong>Install App</strong> / <strong>Add to Home Screen</strong>.</li>
                                    </ol>
                                `}
                            </div>
                            <div class="modal-footer border-0 pt-0">
                                <button type="button" class="btn btn-sm rounded-pill px-4 fw-bold" style="background:#003B95;color:#fff;" data-bs-dismiss="modal">Got it</button>
                            </div>
                        </div>
                    </div>
                </div>`;
            document.body.insertAdjacentHTML('beforeend', html);
            modalEl = document.getElementById('pwaInstallGuideModal');
        }
        if (window.bootstrap?.Modal) {
            window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
        } else {
            alert('To install as an app, click the Install icon in your browser address bar or choose "Add to Home Screen" from your browser menu.');
        }
    }

    installButtons.forEach((btn) => {
        btn.addEventListener('click', async () => {
            if (deferredPrompt) {
                deferredPrompt.prompt();
                const { outcome } = await deferredPrompt.userChoice;
                if (outcome === 'accepted') {
                    deferredPrompt = null;
                    installButtons.forEach((b) => b.classList.add('d-none'));
                }
            } else {
                showInstallGuide();
            }
        });
    });
})();
