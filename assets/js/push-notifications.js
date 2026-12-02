(function () {
    'use strict';

    function apiUrl(path) {
        return (window.PANAON_PUSH_BASE || '') + '/api/' + path;
    }

    let permissionPromptShown = false;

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

    async function subscribeForPush() {
        const configResponse = await fetch(apiUrl('push_config.php'), { credentials: 'same-origin' });
        const config = await configResponse.json();
        if (!configResponse.ok || !config.enabled || !config.public_key) {
            throw new Error(config.message || 'Push notifications are not configured on the server.');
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
            credentials: 'same-origin',
            body: JSON.stringify(subscription.toJSON())
        });
        const result = await response.json();
        if (!response.ok || !result.success) {
            throw new Error(result.message || 'Unable to save the browser push subscription.');
        }
    }

    function showPermissionPrompt() {
        if (permissionPromptShown) return;
        permissionPromptShown = true;

        const overlay = document.createElement('div');
        overlay.className = 'fixed inset-0 z-[200] flex items-center justify-center bg-slate-950/60 p-4';
        overlay.setAttribute('role', 'presentation');

        const dialog = document.createElement('section');
        dialog.className = 'w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl dark:bg-slate-800';
        dialog.setAttribute('role', 'dialog');
        dialog.setAttribute('aria-modal', 'true');
        dialog.setAttribute('aria-labelledby', 'pushPermissionTitle');

        const title = document.createElement('h2');
        title.id = 'pushPermissionTitle';
        title.className = 'text-xl font-bold text-slate-900 dark:text-white';
        title.textContent = 'Get notifications';

        const message = document.createElement('p');
        message.className = 'mt-2 text-sm text-slate-600 dark:text-slate-300';
        message.textContent = 'Allow notifications to receive updates from Panaon Youth Portal on this device.';

        const errorMessage = document.createElement('p');
        errorMessage.className = 'mt-3 hidden text-sm text-red-600';
        errorMessage.setAttribute('role', 'alert');

        const actions = document.createElement('div');
        actions.className = 'mt-6 flex justify-end gap-3';
        const laterButton = document.createElement('button');
        laterButton.type = 'button';
        laterButton.className = 'rounded-xl px-4 py-2 text-sm font-semibold text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-700';
        laterButton.textContent = 'Not now';
        const allowButton = document.createElement('button');
        allowButton.type = 'button';
        allowButton.className = 'rounded-xl bg-blue-900 px-4 py-2 text-sm font-bold text-white hover:bg-blue-800';
        allowButton.textContent = 'Allow notifications';

        laterButton.addEventListener('click', () => overlay.remove());
        allowButton.addEventListener('click', async () => {
            allowButton.disabled = true;
            errorMessage.classList.add('hidden');
            try {
                const permission = await Notification.requestPermission();
                if (permission !== 'granted') {
                    overlay.remove();
                    return;
                }
                await subscribeForPush();
                overlay.remove();
            } catch (error) {
                console.error('Automatic push subscription setup failed:', error);
                errorMessage.textContent = error.message || 'Unable to enable notifications right now.';
                errorMessage.classList.remove('hidden');
                allowButton.disabled = false;
                allowButton.textContent = 'Retry';
            }
        });

        actions.append(laterButton, allowButton);
        dialog.append(title, message, errorMessage, actions);
        overlay.append(dialog);
        document.body.append(overlay);
        allowButton.focus();
    }

    function shouldPromptForPermission() {
        const loginKey = window.PANAON_PUSH_LOGIN_KEY;
        if (!loginKey) return true;

        const promptKey = 'panaon-push-prompt-' + (window.PANAON_PUSH_USER_ID || 'user');
        try {
            if (window.localStorage.getItem(promptKey) === loginKey) return false;
            window.localStorage.setItem(promptKey, loginKey);
        } catch (error) {
            console.warn('Unable to persist notification prompt state:', error);
        }
        return true;
    }

    function initializePushForLogin() {
        if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) return;

        if (Notification.permission === 'granted') {
            subscribeForPush().catch(error => {
                console.error('Unable to restore the browser push subscription:', error);
            });
            return;
        }
        if (Notification.permission === 'default' && shouldPromptForPermission()) {
            showPermissionPrompt();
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

    let knownNotificationIds = null;
    let notificationPollInProgress = false;

    async function pollNotifications() {
        if (notificationPollInProgress || document.visibilityState === 'hidden') return;
        notificationPollInProgress = true;
        try {
            const response = await fetch(apiUrl('get_notifications_data.php?view=inbox&limit=50&include_attachments=0'), {
                cache: 'no-store',
                credentials: 'same-origin'
            });
            const result = await response.json();
            if (!response.ok || !result.success || !Array.isArray(result.notifications)) {
                throw new Error(result.message || 'Unable to refresh notifications.');
            }

            const unreadCount = Number(result.unread_count) || 0;
            updateNotificationCount(unreadCount);
            const currentIds = new Set(result.notifications.map(notification => String(notification.id)));
            let hasNewNotifications = knownNotificationIds === null;
            if (knownNotificationIds !== null) {
                const newNotifications = result.notifications.filter(notification =>
                    !knownNotificationIds.has(String(notification.id))
                );
                if (newNotifications.length > 0) {
                    hasNewNotifications = true;
                    window.dispatchEvent(new CustomEvent('panaon:notifications-received', {
                        detail: { notifications: newNotifications, unreadCount }
                    }));
                }
            }
            knownNotificationIds = currentIds;

            if (unreadCount > 0 && hasNewNotifications) {
                await pushUnreadNotificationsOnOpen();
            }
        } catch (error) {
            console.warn('Unable to refresh real-time notifications:', error);
        } finally {
            notificationPollInProgress = false;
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
    initializePushForLogin();
})();
