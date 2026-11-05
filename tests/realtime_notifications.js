const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '..', 'assets', 'js', 'push-notifications.js'), 'utf8');
const events = [];
const pushRequests = [];
let pollTimer;
let serviceWorkerMessageListener;
let notificationResponse = {
    success: true,
    unread_count: 1,
    notifications: [{ id: 1, title: 'Initial', message: 'Already present' }]
};
let topBadge = null;
let toast = null;

const notificationBell = {
    querySelector() {
        return topBadge;
    },
    appendChild(element) {
        topBadge = element;
    }
};
const pageBadge = { innerHTML: '' };
const document = {
    visibilityState: 'visible',
    body: {
        appendChild(element) {
            toast = element;
        }
    },
    getElementById(id) {
        if (id === 'notificationBell') return notificationBell;
        if (id === 'unread-badge-container') return pageBadge;
        if (id === 'realtimeNotificationToast') return toast;
        return null;
    },
    createElement() {
        return {
            children: [],
            dataset: {},
            setAttribute() {},
            append(...children) {
                this.children.push(...children);
            },
            replaceChildren(...children) {
                this.children = children;
            },
            remove() {
                if (toast === this) toast = null;
            }
        };
    },
    addEventListener() {}
};

class TestCustomEvent {
    constructor(type, options) {
        this.type = type;
        this.detail = options.detail;
    }
}

const window = {
    PANAON_PUSH_BASE: '',
    PushManager: {},
    Notification: { permission: 'granted' },
    setInterval(callback) {
        pollTimer = callback;
    },
    setTimeout() {
        return 1;
    },
    clearTimeout() {},
    dispatchEvent(event) {
        events.push(event);
    }
};

const registration = {
    pushManager: {
        async getSubscription() {
            return {};
        }
    }
};
const navigator = {
    serviceWorker: {
        addEventListener(type, listener) {
            if (type === 'message') serviceWorkerMessageListener = listener;
        },
        async getRegistration() {
            return registration;
        }
    }
};

async function fetchMock(url) {
    if (url.includes('get_notifications_data.php')) {
        return {
            ok: true,
            async json() {
                return notificationResponse;
            }
        };
    }
    if (url.includes('push_unread_notifications.php')) {
        pushRequests.push(url);
        return {
            ok: true,
            async json() {
                return { success: true, delivered: 0 };
            }
        };
    }
    throw new Error(`Unexpected request: ${url}`);
}

async function settle() {
    await new Promise(resolve => setImmediate(resolve));
}

async function main() {
    vm.runInNewContext(source, {
        window,
        document,
        navigator,
        Notification: window.Notification,
        CustomEvent: TestCustomEvent,
        fetch: fetchMock,
        console,
        atob,
        Uint8Array,
        Set,
        String,
        Number,
        Boolean,
        Error,
        Promise
    });

    await settle();
    assert.equal(typeof pollTimer, 'function', 'A periodic notification poll should be installed.');
    assert.equal(topBadge.textContent, '1', 'The top-bar unread badge should update from the inbox.');

    notificationResponse = {
        success: true,
        unread_count: 2,
        notifications: [
            { id: 2, title: 'New notification', message: 'Arrived while online' },
            { id: 1, title: 'Initial', message: 'Already present' }
        ]
    };
    serviceWorkerMessageListener({ data: { type: 'PANAON_NOTIFICATION_PUSH' } });
    await settle();

    assert.equal(topBadge.textContent, '2', 'The unread badge should reflect new unread notifications.');
    assert.equal(toast.children[0].textContent, 'New notification', 'The live toast should show the new notification title.');
    assert.equal(toast.children[1].textContent, 'Arrived while online', 'The live toast should show the new notification message.');
    assert.equal(events.length, 1, 'A notification-received event should be emitted for live inbox updates.');
    assert.equal(events[0].detail.notifications[0].id, 2, 'The event should contain only the new notification.');
    assert.equal(pushRequests.length, 2, 'Push delivery fallback should be checked on each notification poll.');

    const serviceWorkerSource = fs.readFileSync(path.join(__dirname, '..', 'sw.js'), 'utf8');
    const serviceWorkerEvents = {};
    const shownNotifications = [];
    const postedMessages = [];
    const serviceWorker = {
        addEventListener(type, listener) {
            serviceWorkerEvents[type] = listener;
        },
        registration: {
            scope: 'https://portal.example.test/osy_db/',
            showNotification(title, options) {
                shownNotifications.push({ title, options });
                return Promise.resolve();
            }
        },
        clients: {
            async matchAll() {
                return [{
                    postMessage(message) {
                        postedMessages.push(message);
                    }
                }];
            }
        }
    };
    vm.runInNewContext(serviceWorkerSource, { self: serviceWorker, URL, Promise, console });
    let pushWork;
    serviceWorkerEvents.push({
        data: {
            json() {
                return { title: 'Push title', message: 'Push message' };
            }
        },
        waitUntil(work) {
            pushWork = work;
        }
    });
    await pushWork;
    assert.equal(shownNotifications[0].title, 'Push title', 'The service worker should display the incoming browser push.');
    assert.equal(shownNotifications[0].options.silent, false, 'The service worker should allow the platform default notification sound.');
    assert.deepEqual(
        Array.from(shownNotifications[0].options.vibrate),
        [200, 100, 200],
        'The service worker should request vibration on supported devices.'
    );
    assert.equal(postedMessages[0].type, 'PANAON_NOTIFICATION_PUSH', 'The service worker should tell open pages to refresh the inbox.');

    serviceWorker.clients.matchAll = async () => [];
    serviceWorkerEvents.push({
        data: {
            json() {
                return { title: 'Background push', message: 'No portal tabs are open.' };
            }
        },
        waitUntil(work) {
            pushWork = work;
        }
    });
    await pushWork;
    assert.equal(
        shownNotifications[1].title,
        'Background push',
        'The service worker should display a push even when no portal tabs are open.'
    );
    console.log('Real-time notification polling checks passed.');
}

main().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
