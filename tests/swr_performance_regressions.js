const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.join(__dirname, '..');
const swrSource = fs.readFileSync(path.join(root, 'assets', 'js', 'swr-engine.js'), 'utf8');
const prefetchSource = fs.readFileSync(path.join(root, 'assets', 'js', 'instant-prefetch.js'), 'utf8');

function createStorage(values = new Map()) {
    return {
        get length() {
            return values.size;
        },
        getItem(key) {
            return values.has(key) ? values.get(key) : null;
        },
        setItem(key, value) {
            values.set(key, value);
        },
        removeItem(key) {
            values.delete(key);
        },
        key(index) {
            return [...values.keys()][index] || null;
        },
        values
    };
}

function runSWR(window, sessionStorage) {
    vm.runInNewContext(swrSource, {
        window,
        document: { addEventListener() {} },
        sessionStorage,
        fetch: async () => {
            throw new Error('Unexpected network request');
        },
        console,
        Date,
        Map,
        Set,
        Promise,
        Object,
        JSON,
        Error
    });
}

async function main() {
    const storage = createStorage();
    const window = {
        PANAON_CACHE_SCOPE: 'session-one',
        __swrMemory: new Map(),
        __swrInFlight: new Map()
    };

    runSWR(window, storage);
    window.swr.set('dashboard_employer', { owner: 'first-session' }, 60000);
    assert.ok(storage.getItem('swr_v1:session-one:dashboard_employer'));

    window.PANAON_CACHE_SCOPE = 'session-two';
    runSWR(window, storage);
    assert.equal(window.swr.get('dashboard_employer'), null, 'A new session must not read the previous session cache.');
    assert.equal(storage.getItem('swr_v1:session-one:dashboard_employer'), null, 'Old session cache entries should be removed.');
    window.swr.set('dashboard_employer', { owner: 'second-session' }, 60000);
    assert.deepEqual(window.swr.get('dashboard_employer'), { owner: 'second-session' });

    let fetchCount = 0;
    const prefetchWindow = {
        location: { origin: 'https://portal.example.test', href: 'https://portal.example.test/pages/dashboard.php' },
        PANAON_BASE_PATH: '',
        PANAON_USER_ROLE: 'youth',
        requestIdleCallback(callback) {
            callback();
        },
        addEventListener() {}
    };
    const prefetchDocument = {
        readyState: 'complete',
        addEventListener() {},
        querySelector() {
            return null;
        }
    };
    const prefetchNavigator = {
        serviceWorker: {
            register() {
                return Promise.resolve();
            }
        }
    };

    vm.runInNewContext(prefetchSource, {
        window: prefetchWindow,
        document: prefetchDocument,
        navigator: prefetchNavigator,
        fetch: async () => {
            fetchCount++;
            throw new Error('Unexpected speculative request');
        },
        URL,
        Set,
        Map,
        Promise,
        Date,
        setTimeout(callback) {
            callback();
        },
        clearTimeout() {},
        console
    });
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(fetchCount, 0, 'Idle startup must not fetch speculative page HTML or API data.');

    console.log('SWR session-isolation and prefetch regression checks passed.');
}

main().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
