/**
 * SmartB Buyer Push Notifications & Live Device Delivery
 * - Prompts buyers to enable device notifications for a store
 * - Registers device in notification_subscribers via api/notifications.php
 * - Polls for new seller notifications (new products, stock updates, new categories, broadcasts)
 *   and fires real OS/device notifications via Service Worker (showNotification) + in-page toast
 */
(() => {
    const vendorId  = Number(window.SMARTB_VENDOR_ID || 0);
    const storeName = window.SMARTB_STORE_NAME || 'This Store';
    const storeSlug = window.SMARTB_STORE_SLUG || '';
    if (vendorId <= 0) return;

    const SUB_KEY      = `smartb_notif_sub_${vendorId}`;
    const LAST_ID_KEY  = `smartb_notif_last_${vendorId}`;
    const DISMISS_KEY  = `smartb_notif_dismiss_${vendorId}`;
    const TOKEN_KEY    = 'smartb_device_token';

    function getDeviceToken() {
        let tok = localStorage.getItem(TOKEN_KEY);
        if (!tok) {
            tok = 'dev_' + Math.random().toString(36).slice(2) + '_' + Date.now().toString(36);
            localStorage.setItem(TOKEN_KEY, tok);
        }
        return tok;
    }

    function getDeviceLabel() {
        const ua = navigator.userAgent || '';
        if (/Android/i.test(ua)) return 'Android Device';
        if (/iPhone|iPad/i.test(ua)) return 'iOS Device';
        if (/Windows/i.test(ua)) return 'Windows Browser';
        if (/Mac/i.test(ua)) return 'macOS Browser';
        return 'Web Browser';
    }

    async function showDeviceNotification(title, body, targetUrl) {
        const url = targetUrl || (storeSlug ? `index.php?store=${encodeURIComponent(storeSlug)}` : './');
        const options = {
            body,
            icon: 'assets/icons/icon-192.png',
            badge: 'assets/icons/icon-192.png',
            tag: 'smartb-' + vendorId + '-' + Date.now(),
            data: { url },
        };

        try {
            if ('serviceWorker' in navigator) {
                const reg = await navigator.serviceWorker.ready;
                if (reg && reg.showNotification) {
                    await reg.showNotification(title, options);
                    return true;
                }
            }
            if ('Notification' in window && Notification.permission === 'granted') {
                const n = new Notification(title, options);
                n.onclick = () => {
                    window.focus();
                    window.location.href = url;
                };
                return true;
            }
        } catch (err) {
            console.warn('Device notification fallback:', err);
        }
        return false;
    }

    function showInPageToast(title, body, targetUrl) {
        let stack = document.getElementById('smartbToastStack');
        if (!stack) {
            stack = document.createElement('div');
            stack.id = 'smartbToastStack';
            stack.style.cssText = 'position:fixed;top:16px;right:16px;z-index:2000;display:flex;flex-direction:column;gap:10px;max-width:340px;width:calc(100vw - 32px);';
            document.body.appendChild(stack);
        }
        const card = document.createElement('div');
        card.style.cssText = 'background:#FFFFFF;border:1px solid #DCE5F4;border-left:4px solid #FF7A00;border-radius:16px;padding:12px 14px;box-shadow:0 16px 38px rgba(7,25,58,0.16);cursor:pointer;';
        card.innerHTML = `
            <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:8px;">
                <div style="min-width:0;">
                    <div style="font-weight:700;font-size:0.84rem;color:#07193A;margin-bottom:2px;">
                        <i class="bi bi-bell-fill me-1" style="color:#FF7A00;"></i>${escapeHtml(title)}
                    </div>
                    <div style="font-size:0.78rem;color:#475569;line-height:1.4;">${escapeHtml(body)}</div>
                </div>
                <button type="button" aria-label="Close" style="border:none;background:transparent;color:#94A3B8;font-size:1rem;line-height:1;padding:0;">&times;</button>
            </div>
        `;
        card.querySelector('button')?.addEventListener('click', (e) => {
            e.stopPropagation();
            card.remove();
        });
        card.addEventListener('click', () => {
            if (targetUrl) window.location.href = targetUrl;
        });
        stack.appendChild(card);
        setTimeout(() => card.remove(), 7500);
    }

    function escapeHtml(str) {
        return String(str || '').replace(/[&<>"']/g, (m) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[m]));
    }

    function urlBase64ToUint8Array(base64String) {
        const padding = '='.repeat((4 - (base64String.length % 4)) % 4);
        const base64  = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
        const rawData = window.atob(base64);
        const output  = new Uint8Array(rawData.length);
        for (let i = 0; i < rawData.length; ++i) {
            output[i] = rawData.charCodeAt(i);
        }
        return output;
    }

    async function subscribeToStore() {
        if (!('Notification' in window)) {
            alert('Your browser does not support device notifications.');
            return false;
        }

        let perm = Notification.permission;
        if (perm === 'default') {
            perm = await Notification.requestPermission();
        }
        if (perm !== 'granted') {
            showInPageToast('Notifications Blocked', 'Enable notifications in your browser settings to receive live store alerts.');
            return false;
        }

        // Subscribe to real background Web Push via PushManager + VAPID public key
        let pushEndpoint = '';
        let pushP256dh   = '';
        let pushAuth     = '';
        try {
            if ('serviceWorker' in navigator && 'PushManager' in window) {
                await navigator.serviceWorker.register('./sw.js', { scope: './' });
                const reg = await navigator.serviceWorker.ready;
                const keyResp = await fetch('api/notifications.php?action=vapid_public_key', { cache: 'no-store' });
                const keyData = await keyResp.json();
                if (keyData.ok && keyData.public_key) {
                    const appKeyBytes = urlBase64ToUint8Array(keyData.public_key);
                    let sub = await reg.pushManager.getSubscription();
                    if (sub) {
                        // Re-subscribe cleanly if VAPID key changed (e.g. after server deploy)
                        try {
                            await sub.unsubscribe();
                        } catch {}
                        sub = null;
                    }
                    sub = await reg.pushManager.subscribe({
                        userVisibleOnly: true,
                        applicationServerKey: appKeyBytes,
                    });
                    const subJson = sub.toJSON();
                    pushEndpoint  = subJson.endpoint || '';
                    pushP256dh    = (subJson.keys && subJson.keys.p256dh) || '';
                    pushAuth      = (subJson.keys && subJson.keys.auth) || '';
                }
            }
        } catch (pushErr) {
            console.warn('Background PushManager subscribe fallback:', pushErr);
        }

        try {
            const resp = await fetch('api/notifications.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    vendor_id: vendorId,
                    subscriber_token: getDeviceToken(),
                    device_label: getDeviceLabel(),
                    push_endpoint: pushEndpoint,
                    push_p256dh: pushP256dh,
                    push_auth: pushAuth,
                }),
            });
            const data = await resp.json();
            if (data.ok) {
                localStorage.setItem(SUB_KEY, '1');
                if (typeof data.latest_id === 'number') {
                    localStorage.setItem(LAST_ID_KEY, String(data.latest_id));
                }
                removePromptBanner();
                updateBellButtons(true);
                await showDeviceNotification(
                    `Alerts Enabled for ${storeName}`,
                    data.background_push
                        ? 'Background push active! You will receive alerts even when the app is closed.'
                        : 'You will now get instant notifications for new products, restocks & categories!',
                    `index.php?store=${encodeURIComponent(storeSlug)}`
                );
                showInPageToast(
                    `Subscribed to ${storeName}`,
                    data.background_push
                        ? 'Background device push enabled — alerts will arrive even when the app is closed!'
                        : 'You will receive device alerts whenever new products, stock, or categories drop.'
                );
                return true;
            }
        } catch (err) {
            console.warn('Subscribe failed:', err);
        }
        return false;
    }

    function updateBellButtons(isSubscribed) {
        document.querySelectorAll('[data-store-notify-btn]').forEach((btn) => {
            const icon = btn.querySelector('i');
            if (icon) {
                icon.className = isSubscribed ? 'bi bi-bell-fill text-warning' : 'bi bi-bell';
            }
            btn.title = isSubscribed ? 'Notifications Enabled (Click to view alerts)' : 'Enable Store Notifications';
        });
    }

    function removePromptBanner() {
        document.getElementById('smartbNotifyPrompt')?.remove();
    }

    function renderOptInPrompt() {
        if (!('Notification' in window)) return;
        if (Notification.permission === 'denied') return;
        if (localStorage.getItem(SUB_KEY) === '1' && Notification.permission === 'granted') {
            updateBellButtons(true);
            return;
        }
        if (sessionStorage.getItem(DISMISS_KEY) === '1') return;

        const bar = document.createElement('div');
        bar.id = 'smartbNotifyPrompt';
        bar.style.cssText = 'position:fixed;bottom:84px;left:50%;transform:translateX(-50%);z-index:1060;width:calc(100vw - 24px);max-width:440px;background:#FFFFFF;border:1px solid #DCE5F4;border-radius:18px;padding:12px 14px;box-shadow:0 18px 42px rgba(7,25,58,0.18);display:flex;align-items:center;gap:12px;';
        bar.innerHTML = `
            <div style="width:40px;height:40px;border-radius:12px;background:#FFF2E6;color:#FF7A00;display:flex;align-items:center;justify-content:center;font-size:1.15rem;flex-shrink:0;">
                <i class="bi bi-bell-fill"></i>
            </div>
            <div style="min-width:0;flex:1;">
                <div style="font-weight:700;font-size:0.84rem;color:#07193A;">Get alerts from ${escapeHtml(storeName)}</div>
                <div style="font-size:0.74rem;color:#64748B;line-height:1.35;">New drops, restocks &amp; new categories directly on your device.</div>
            </div>
            <div style="display:flex;align-items:center;gap:6px;flex-shrink:0;">
                <button type="button" id="smartbNotifyAllow" style="background:#003B95;color:#fff;border:none;border-radius:999px;padding:6px 12px;font-size:0.75rem;font-weight:700;cursor:pointer;">Enable</button>
                <button type="button" id="smartbNotifyLater" style="background:#F1F5F9;color:#475569;border:none;border-radius:999px;padding:6px 9px;font-size:0.75rem;font-weight:600;cursor:pointer;">Later</button>
            </div>
        `;
        document.body.appendChild(bar);

        document.getElementById('smartbNotifyAllow')?.addEventListener('click', subscribeToStore);
        document.getElementById('smartbNotifyLater')?.addEventListener('click', () => {
            sessionStorage.setItem(DISMISS_KEY, '1');
            removePromptBanner();
        });
    }

    async function pollNotifications() {
        const isSub = localStorage.getItem(SUB_KEY) === '1' && ('Notification' in window) && Notification.permission === 'granted';
        if (!isSub) return;

        const lastId = Number(localStorage.getItem(LAST_ID_KEY) || 0);
        try {
            const resp = await fetch(`api/notifications.php?vendor_id=${vendorId}&since_id=${lastId}`, { cache: 'no-store' });
            const data = await resp.json();
            if (!data.ok || !Array.isArray(data.notifications) || data.notifications.length === 0) return;

            for (const item of data.notifications) {
                await showDeviceNotification(item.title, item.body, item.target_url);
                showInPageToast(item.title, item.body, item.target_url);
                if (Number(item.id) > lastId) {
                    localStorage.setItem(LAST_ID_KEY, String(item.id));
                }
            }
        } catch (err) {
            // Silent retry on next interval
        }
    }

    // Bind Bell buttons in header
    document.querySelectorAll('[data-store-notify-btn]').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const isSub = localStorage.getItem(SUB_KEY) === '1' && ('Notification' in window) && Notification.permission === 'granted';
            if (!isSub) {
                await subscribeToStore();
            } else {
                // Show latest alert in-page so buyer can inspect recent store updates
                try {
                    const resp = await fetch(`api/notifications.php?vendor_id=${vendorId}`, { cache: 'no-store' });
                    const data = await resp.json();
                    if (data.ok && data.notifications && data.notifications.length > 0) {
                        const latest = data.notifications[0];
                        showInPageToast(latest.title, latest.body, latest.target_url);
                    } else {
                        showInPageToast(`${storeName} Alerts Active`, 'You are subscribed! New drops & restocks will pop up here.');
                    }
                } catch {
                    showInPageToast(`${storeName} Alerts Active`, 'Notifications are enabled on this device.');
                }
            }
        });
    });

    // Show opt-in prompt after 1.5s, ensure SW is registered, & poll every 10s
    if ('serviceWorker' in navigator) {
        navigator.serviceWorker.register('./sw.js', { scope: './' }).catch(() => {});
    }
    setTimeout(renderOptInPrompt, 1500);
    setInterval(pollNotifications, 10000);
})();
