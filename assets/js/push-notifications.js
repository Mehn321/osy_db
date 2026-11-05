(function () {
    'use strict';

    function apiUrl(path) {
        return (window.PANAON_PUSH_BASE || '') + '/api/' + path;
    }

    function setStatus(message, isError) {
        const status = document.getElementById('pushNotificationStatus');
        if (!status) return;
        status.textContent = message;
        status.className = 'mt-2 text-xs ' + (isError ? 'text-red-600' : 'text-slate-500');
    }

    function setButtonState(enabled) {
        const enableButton = document.getElementById('pushEnableButton');
        const disableButton = document.getElementById('pushDisableButton');
        if (!enableButton || !disableButton) return;
        enableButton.classList.toggle('hidden', enabled);
        disableButton.classList.toggle('hidden', !enabled);
        document.getElementById('pushTestButton')?.classList.toggle('hidden', !enabled);
    }

    function setButtonsVisible(enable, disable) {
        const enableButton = document.getElementById('pushEnableButton');
        const disableButton = document.getElementById('pushDisableButton');
        if (!enableButton || !disableButton) return;
        enableButton.classList.toggle('hidden', !enable);
        disableButton.classList.toggle('hidden', !disable);
        document.getElementById('pushTestButton')?.classList.toggle(
            'hidden',
            !disable || !('Notification' in window) || Notification.permission !== 'granted'
        );
    }

    function setControlsVisible(visible) {
        const controls = document.getElementById('pushNotificationControls');
        if (controls) controls.classList.toggle('hidden', !visible);
    }

    function base64ToBytes(value) {
        const padding = '='.repeat((4 - value.length % 4) % 4);
        const normalized = (value + padding).replace(/-/g, '+').replace(/_/g, '/');
        const raw = atob(normalized);
        return Uint8Array.from(raw, character => character.charCodeAt(0));
    }

    async function getRegistration() {
        if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
            throw new Error('This browser does not support push notifications.');
        }
        const registration = await navigator.serviceWorker.register((window.PANAON_PUSH_BASE || '') + '/sw.js', {
            scope: (window.PANAON_PUSH_BASE || '') + '/'
        });
        await registration.update();
        return navigator.serviceWorker.ready;
    }

    async function enablePush() {
        try {
            if (!('Notification' in window)) {
                throw new Error('This browser does not support notifications.');
            }
            if (Notification.permission === 'denied') {
                setButtonsVisible(false, false);
                setStatus('Notifications are blocked. Allow them for this site in your browser settings, then reload.', true);
                return;
            }

            const configResponse = await fetch(apiUrl('push_config.php'));
            const config = await configResponse.json();
            if (!config.enabled || !config.public_key) {
                throw new Error('Push notifications are not configured on the server yet.');
            }
            const permission = Notification.permission === 'granted'
                ? 'granted'
                : await Notification.requestPermission();
            if (permission !== 'granted') {
                throw new Error('Browser notification permission was not granted.');
            }
            const registration = await getRegistration();
            let subscription = await registration.pushManager.getSubscription();
            if (!subscription) {
                subscription = await registration.pushManager.subscribe({
                    userVisibleOnly: true,
                    applicationServerKey: base64ToBytes(config.public_key)
                });
            }
            const response = await fetch(apiUrl('save_push_subscription.php'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(subscription.toJSON())
            });
            const result = await response.json();
            if (!result.success) throw new Error(result.message || 'Unable to save push subscription.');
            setButtonState(true);
            setStatus('Browser notifications are enabled.');
        } catch (error) {
            console.error('Push notification setup failed:', error);
            setStatus(error.message || 'Unable to enable browser notifications.', true);
        }
    }

    async function disablePush() {
        try {
            const registration = await navigator.serviceWorker.ready;
            const subscription = await registration.pushManager.getSubscription();
            if (!subscription) {
                setButtonState(false);
                setStatus('Browser notifications are already disabled.');
                return;
            }
            const response = await fetch(apiUrl('remove_push_subscription.php'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ endpoint: subscription.endpoint })
            });
            const result = await response.json();
            if (!result.success) throw new Error(result.message || 'Unable to disable notifications.');
            await subscription.unsubscribe();
            setButtonState(false);
            setStatus('Browser notifications are disabled.');
        } catch (error) {
            console.error('Push notification removal failed:', error);
            setStatus(error.message || 'Unable to disable browser notifications.', true);
        }
    }

    async function testPush() {
        const button = document.getElementById('pushTestButton');
        if (button) button.disabled = true;
        try {
            const response = await fetch(apiUrl('test_push_notification.php'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                credentials: 'same-origin',
                body: '{}'
            });
            const result = await response.json();
            if (!response.ok || !result.success) {
                throw new Error(result.message || 'The test push could not be delivered.');
            }
            setStatus(result.message || 'Test push sent.');
        } catch (error) {
            console.error('Test push failed:', error);
            setStatus(error.message || 'The test push could not be delivered.', true);
        } finally {
            if (button) button.disabled = false;
        }
    }

    async function pushUnreadNotificationsOnOpen() {
        if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) return;
        if (Notification.permission !== 'granted') return;

        try {
            const registration = await navigator.serviceWorker.getRegistration((window.PANAON_PUSH_BASE || '') + '/');
            if (!registration || !(await registration.pushManager.getSubscription())) return;

            const response = await fetch(apiUrl('push_unread_notifications.php'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: '{}'
            });
            const result = await response.json();
            if (!response.ok || !result.success) {
                throw new Error(result.message || 'Unable to check unread notifications.');
            }
        } catch (error) {
            console.warn('Unable to deliver unread push notifications:', error);
        }
    }

    function updateNotificationCount(count) {
        const bell = document.getElementById('notificationBell');
        if (bell) {
            let badge = bell.querySelector('[data-notification-count]');
            if (count > 0) {
                if (!badge) {
                    badge = document.createElement('span');
                    badge.dataset.notificationCount = '';
                    badge.className = 'absolute -top-1 -right-1 bg-red-500 text-white text-[10px] rounded-full w-5 h-5 flex items-center justify-center font-bold shadow-sm border-2 border-white dark:border-slate-900';
                    bell.appendChild(badge);
                }
                badge.textContent = count > 99 ? '99+' : String(count);
            } else {
                badge?.remove();
            }
        }

        const pageBadge = document.getElementById('unread-badge-container');
        if (pageBadge) {
            pageBadge.innerHTML = count > 0
                ? '<span class="inline-flex items-center gap-2 rounded-full bg-blue-100 text-blue-800 px-3 py-1 text-sm font-semibold"><span class="material-symbols-outlined text-base">notifications_active</span>' + count + ' unread</span>'
                : '';
        }
    }

    function showInAppNotification(notification) {
        let toast = document.getElementById('realtimeNotificationToast');
        if (!toast) {
            toast = document.createElement('div');
            toast.id = 'realtimeNotificationToast';
            toast.setAttribute('role', 'status');
            toast.setAttribute('aria-live', 'polite');
            toast.className = 'fixed bottom-6 right-6 z-[100] max-w-sm rounded-xl bg-slate-900 px-5 py-4 text-white shadow-xl dark:bg-slate-700';
            document.body.appendChild(toast);
        }

        toast.replaceChildren();
        const title = document.createElement('strong');
        title.className = 'block text-sm font-bold';
        title.textContent = notification.title || 'New notification';
        const message = document.createElement('span');
        message.className = 'mt-1 block text-sm';
        message.textContent = notification.message || '';
        toast.append(title, message);

        window.clearTimeout(toast.hideTimer);
        toast.hideTimer = window.setTimeout(() => toast.remove(), 7000);
    }

    let knownNotificationIds = null;
    let notificationPollInProgress = false;

    async function pollNotifications() {
        if (notificationPollInProgress || document.visibilityState === 'hidden') return;
        notificationPollInProgress = true;
        try {
            const response = await fetch(apiUrl('get_notifications_data.php?view=inbox&limit=50'), {
                cache: 'no-store',
                credentials: 'same-origin'
            });
            const result = await response.json();
            if (!response.ok || !result.success || !Array.isArray(result.notifications)) {
                throw new Error(result.message || 'Unable to refresh notifications.');
            }

            updateNotificationCount(Number(result.unread_count) || 0);
            const currentIds = new Set(result.notifications.map(notification => String(notification.id)));
            if (knownNotificationIds !== null) {
                const newNotifications = result.notifications.filter(notification =>
                    !knownNotificationIds.has(String(notification.id))
                );
                newNotifications.reverse().forEach(showInAppNotification);
                if (newNotifications.length > 0) {
                    window.dispatchEvent(new CustomEvent('panaon:notifications-received', {
                        detail: { notifications: newNotifications, unreadCount: Number(result.unread_count) || 0 }
                    }));
                }
            }
            knownNotificationIds = currentIds;

            await pushUnreadNotificationsOnOpen();
        } catch (error) {
            console.warn('Unable to refresh real-time notifications:', error);
        } finally {
            notificationPollInProgress = false;
        }
    }

    window.enablePushNotifications = enablePush;
    window.disablePushNotifications = disablePush;
    window.testPushNotifications = testPush;

    async function initializePushControls() {
        const controls = document.getElementById('pushNotificationControls');
        if (!controls) return;

        try {
            if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
                setControlsVisible(false);
                return;
            }

            let subscription = null;
            const registration = await navigator.serviceWorker.getRegistration((window.PANAON_PUSH_BASE || '') + '/');
            if (registration) {
                await registration.update();
                subscription = await registration.pushManager.getSubscription();
            }

            const permission = Notification.permission;
            setControlsVisible(true);
            if (permission === 'denied') {
                setButtonsVisible(false, Boolean(subscription));
                setStatus('Notifications are blocked. Allow them for this site in your browser settings, then reload.', true);
            } else {
                setButtonState(Boolean(subscription));
                if (permission === 'granted' && subscription) {
                    setStatus('Browser notifications are enabled.');
                } else if (permission === 'granted') {
                    setStatus('Browser permission is allowed. Enable alerts for this account.');
                }
            }
        } catch (error) {
            console.warn('Unable to determine push notification state:', error);
            setControlsVisible(true);
            setButtonState(false);
        }
    }

    pollNotifications();
    window.setInterval(pollNotifications, 15000);
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') pollNotifications();
    });
    if ('serviceWorker' in navigator) {
        navigator.serviceWorker.addEventListener('message', event => {
            if (event.data?.type === 'PANAON_NOTIFICATION_PUSH') pollNotifications();
        });
    }
    initializePushControls();
})();
