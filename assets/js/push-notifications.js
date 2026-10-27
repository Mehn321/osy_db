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
            const configResponse = await fetch(apiUrl('push_config.php'));
            const config = await configResponse.json();
            if (!config.enabled || !config.public_key) {
                throw new Error('Push notifications are not configured on the server yet.');
            }
            const permission = await Notification.requestPermission();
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

    window.enablePushNotifications = enablePush;
    window.disablePushNotifications = disablePush;

    async function initializePushControls() {
        try {
            if (!('serviceWorker' in navigator) || !('PushManager' in window)) {
                setButtonState(false);
                return;
            }
            const registration = await navigator.serviceWorker.ready;
            setButtonState(Boolean(await registration.pushManager.getSubscription()));
        } catch (error) {
            console.warn('Unable to determine push notification state:', error);
            setButtonState(false);
        }
    }

    initializePushControls();
})();
