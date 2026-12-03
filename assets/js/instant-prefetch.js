/**
 * Instant Background Page & Data Pre-Warmer
 * 
 * Makes even never-opened pages open near-instantaneously:
 * 1. Queued Background Warming (concurrency = 2): Silently preloads role-specific
 *    HTML pages AND their corresponding SWR API JSON payloads while the browser is idle,
 *    without flooding the backend with simultaneous requests.
 * 2. Hover / Touch Priority Boost: Immediately prioritizes any link the user hovers/touches
 *    (~100-200ms head start before click).
 * 3. Service Worker Auto-Registration: Ensures static CSS/JS/fonts/images stay cached locally.
 */
(() => {
    'use strict';

    // Respect user data saver and very slow cellular connections
    if (navigator.connection && (navigator.connection.saveData || /(2g)/.test(navigator.connection.effectiveType || ''))) {
        return;
    }

    const currentOrigin = window.location.origin;
    const basePath = (typeof window.PANAON_BASE_PATH === 'string') ? window.PANAON_BASE_PATH : '';
    const userRole = (typeof window.PANAON_USER_ROLE === 'string') ? window.PANAON_USER_ROLE : '';

    window.__pageHtmlCache = window.__pageHtmlCache || new Map();

    const queuedKeys = new Set();
    const taskQueue = [];
    let activeWorkers = 0;
    const MAX_CONCURRENT = 2;

    function normalizeKey(rawUrl) {
        if (typeof window.__normalizeSpaCacheKey === 'function') {
            return window.__normalizeSpaCacheKey(rawUrl);
        }
        try {
            const u = new URL(rawUrl, currentOrigin);
            u.pathname = u.pathname.replace(/\.php$/, '');
            return u.href;
        } catch (e) {
            return rawUrl;
        }
    }

    function isPrefetchable(anchor) {
        if (!anchor || !anchor.href) return false;
        if (anchor.target && anchor.target !== '_self') return false;
        if (anchor.hasAttribute('download') || anchor.getAttribute('rel') === 'nofollow') return false;
        if (anchor.hasAttribute('data-no-prefetch') || anchor.hasAttribute('data-confirm')) return false;

        try {
            const url = new URL(anchor.href, window.location.href);
            if (url.origin !== currentOrigin) return false;
            if (normalizeKey(url.href) === normalizeKey(window.location.href)) return false;

            const path = url.pathname.toLowerCase();
            if (path.includes('/api/') ||
                path.includes('logout') ||
                path.includes('delete') ||
                path.includes('export') ||
                path.includes('provider-document') ||
                path.includes('youth-document') ||
                /\.(pdf|zip|xlsx|csv|jpg|jpeg|png|webp|gif|svg|mp4)$/.test(path)) {
                return false;
            }
            return true;
        } catch (e) {
            return false;
        }
    }

    function pumpQueue() {
        if (window.__spaNavigating) {
            setTimeout(pumpQueue, 120);
            return;
        }
        while (activeWorkers < MAX_CONCURRENT && taskQueue.length > 0) {
            const task = taskQueue.shift();
            activeWorkers++;
            Promise.resolve()
                .then(() => task())
                .catch(() => {})
                .finally(() => {
                    activeWorkers--;
                    pumpQueue();
                });
        }
    }

    function enqueueTask(key, fn, highPriority = false) {
        if (!key || queuedKeys.has(key)) return;
        queuedKeys.add(key);
        if (highPriority) {
            taskQueue.unshift(fn);
        } else {
            taskQueue.push(fn);
        }
        pumpQueue();
    }

    function warmPageHtml(rawUrl, highPriority = false) {
        if (!rawUrl) return;
        let fullUrl = rawUrl;
        try {
            fullUrl = new URL(rawUrl, currentOrigin).href;
        } catch (e) {}

        const cacheKey = normalizeKey(fullUrl);
        if (cacheKey === normalizeKey(window.location.href)) return;

        const existing = window.__pageHtmlCache.get(cacheKey);
        if (existing && (Date.now() - existing.time < 120000)) return;

        enqueueTask('html:' + cacheKey, () => {
            const fetchPromise = fetch(fullUrl, {
                priority: highPriority ? 'high' : 'low',
                credentials: 'same-origin',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-SPA-Nav': '1',
                    'Purpose': 'prefetch',
                    'Sec-Purpose': 'prefetch'
                }
            }).then(r => {
                if (!r.ok) throw new Error('Prefetch HTTP ' + r.status);
                return r.text();
            }).catch(() => {
                window.__pageHtmlCache.delete(cacheKey);
                return null;
            });

            window.__pageHtmlCache.set(cacheKey, {
                time: Date.now(),
                promise: fetchPromise
            });

            return fetchPromise;
        }, highPriority);
    }

    function warmApiData(apiRelativeUrl, cacheKey, ttl, highPriority = false) {
        if (!window.swr || !apiRelativeUrl) return;
        const resolvedUrl = basePath + '/api/' + apiRelativeUrl.replace(/^(\.\.\/)?api\//, '');
        const effectiveKey = cacheKey || ('../api/' + apiRelativeUrl.replace(/^(\.\.\/)?api\//, ''));
        if (window.swr.get(effectiveKey) !== null) return;

        enqueueTask('api:' + effectiveKey, () => {
            return window.swr.warm(resolvedUrl, { cacheKey: effectiveKey, ttl: ttl });
        }, highPriority);
    }

    // Role-specific map of pages -> default SWR API endpoints so never-opened pages
    // already have both their HTML shell AND their JSON data ready in memory.
    function getRoleWarmTargets() {
        const profilesDefaultParams = 'profile_type=All+Types&barangay=All+Barangays&gender=All+Genders&education=Any+Level&status=All+Status&profile_visibility=active&search=&page=1&limit=50';
        const map = {
            lydo: [
                { page: 'dashboard', api: 'get_dashboard_data.php', key: 'dashboard_lydo', ttl: 60000 },
                { page: 'profiles', api: 'get_profiles_data.php?' + profilesDefaultParams, key: 'profiles_list_' + profilesDefaultParams },
                { page: 'my-notifications', api: 'get_notifications_data.php?view=inbox', key: '../api/get_notifications_data.php?view=inbox' },
                { page: 'notifications', api: 'get_notifications_data.php?view=sent', key: '../api/get_notifications_data.php?view=sent' },
                { page: 'notification-templates', api: 'get_notifications_data.php?view=templates', key: '../api/get_notifications_data.php?view=templates' },
                { page: 'manage-sk-chairmen', api: 'get_system_data.php?view=sk_chairmen', key: 'sk_chairmen_list' },
                { page: 'settings', api: 'get_settings_data.php', key: 'settings_data', ttl: 30000 }
            ],
            sk_chairman: [
                { page: 'dashboard', api: 'get_dashboard_data.php', key: 'dashboard_sk_chairman', ttl: 60000 },
                { page: 'verify-youth', api: 'get_system_data.php?view=verify_youth', key: 'verify_youth_list' },
                { page: 'sk-barangay-youth', api: 'get_profiles_data.php?limit=10&page=1&verification_status=verified', key: 'sk_registry_p1' },
                { page: 'my-notifications', api: 'get_notifications_data.php?view=inbox', key: '../api/get_notifications_data.php?view=inbox' }
            ],
            employer: [
                { page: 'dashboard', api: 'get_dashboard_data.php', key: 'dashboard_employer', ttl: 60000 },
                { page: 'job-openings', api: 'get_opportunities_data.php?type=Job+Opening&search=&status=All', key: '../api/get_opportunities_data.php?type=Job+Opening&search=&status=All' },
                { page: 'provider-reports', api: 'get_provider_reports_data.php', key: 'provider_reports' },
                { page: 'my-notifications', api: 'get_notifications_data.php?view=inbox', key: '../api/get_notifications_data.php?view=inbox' }
            ],
            training_provider: [
                { page: 'dashboard', api: 'get_dashboard_data.php', key: 'dashboard_training_provider', ttl: 60000 },
                { page: 'training-programs', api: 'get_opportunities_data.php?type=All&search=&status=All', key: '../api/get_opportunities_data.php?type=All&search=&status=All' },
                { page: 'provider-reports', api: 'get_provider_reports_data.php', key: 'provider_reports' },
                { page: 'my-notifications', api: 'get_notifications_data.php?view=inbox', key: '../api/get_notifications_data.php?view=inbox' }
            ],
            youth: [
                { page: 'opportunities', api: 'get_opportunities_data.php?type=All&search=&status=All', key: '../api/get_opportunities_data.php?type=All&search=&status=All' },
                { page: 'my-notifications', api: 'get_notifications_data.php?view=inbox', key: '../api/get_notifications_data.php?view=inbox' },
                { page: 'my-profile' },
                { page: 'dashboard' }
            ]
        };
        return map[userRole] || [];
    }

    const roleTargets = getRoleWarmTargets();
    const targetBySlug = new Map(roleTargets.map(t => [t.page, t]));

    function warmForAnchor(anchor, highPriority = false) {
        if (!isPrefetchable(anchor)) return;
        warmPageHtml(anchor.href, highPriority);
        try {
            const slug = new URL(anchor.href, currentOrigin).pathname.split('/').pop().replace(/\.php$/, '');
            const match = targetBySlug.get(slug);
            if (match && match.api) {
                warmApiData(match.api, match.key, match.ttl, highPriority);
            }
        } catch (e) {}
    }

    // 1. Hover / Touch Priority Boost
    let hoverTimer = null;
    document.addEventListener('mouseover', (e) => {
        const anchor = e.target.closest('a');
        if (!isPrefetchable(anchor)) return;
        clearTimeout(hoverTimer);
        hoverTimer = setTimeout(() => warmForAnchor(anchor, true), 50);
    }, { passive: true });

    document.addEventListener('mouseout', () => {
        if (hoverTimer) {
            clearTimeout(hoverTimer);
            hoverTimer = null;
        }
    }, { passive: true });

    document.addEventListener('touchstart', (e) => {
        const anchor = e.target.closest('a');
        if (isPrefetchable(anchor)) {
            warmForAnchor(anchor, true);
        }
    }, { passive: true });

    // 2. Idle Role & Sidebar Pre-Warming (HTML + API Data, queued 2 at a time)
    function startIdlePrewarming() {
        // Warm primary role pages + their API datasets in priority order
        roleTargets.forEach(item => {
            const pageUrl = basePath + '/pages/' + item.page;
            warmPageHtml(pageUrl, false);
            if (item.api) {
                warmApiData(item.api, item.key, item.ttl, false);
            }
        });

        // Warm any remaining sidebar links (e.g., reports, logs, account, help)
        document.querySelectorAll('aside nav a[href]').forEach(a => {
            if (isPrefetchable(a)) {
                warmPageHtml(a.href, false);
            }
        });

        // Preload ApexCharts in idle time for roles with charts so reports/dashboard open instantly
        if (typeof window.ensureApexCharts === 'function' && ['lydo', 'employer', 'training_provider'].includes(userRole)) {
            window.ensureApexCharts().catch(() => {});
        }
    }

    // 3. Auto-register Service Worker across all pages
    function initServiceWorker() {
        if (!('serviceWorker' in navigator)) return;
        let swPath = (basePath || '') + '/sw.js';
        const currentScript = document.querySelector('script[src*="instant-prefetch.js"]');
        if (currentScript && currentScript.src) {
            try {
                const scriptUrl = new URL(currentScript.src);
                const resolvedBase = scriptUrl.pathname.replace(/\/assets\/js\/instant-prefetch\.js.*$/, '');
                swPath = (resolvedBase || '') + '/sw.js';
            } catch (e) {}
        }
        navigator.serviceWorker.register(swPath).catch(() => {});
    }

    const startBackgroundTasks = () => {
        initServiceWorker();
        if (window.requestIdleCallback) {
            requestIdleCallback(startIdlePrewarming, { timeout: 1500 });
        } else {
            setTimeout(startIdlePrewarming, 500);
        }
    };

    if (document.readyState === 'complete') {
        startBackgroundTasks();
    } else {
        window.addEventListener('load', startBackgroundTasks, { once: true });
    }
})();
