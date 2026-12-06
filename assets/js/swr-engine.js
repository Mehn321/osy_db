/**
 * SWR (Stale-While-Revalidate) Universal Client Cache Engine
 * 
 * Provides instant 0ms data presentation from memory/sessionStorage cache
 * while silently fetching updates in the background ("in secret").
 * Deduplicates concurrent in-flight requests and supports background warming
 * so even never-opened pages render immediately with cached data.
 */
(() => {
    'use strict';

    window.__swrMemory = window.__swrMemory || new Map();
    window.__swrInFlight = window.__swrInFlight || new Map();

    const CACHE_SCOPE = (typeof window.PANAON_CACHE_SCOPE === 'string' && window.PANAON_CACHE_SCOPE)
        ? window.PANAON_CACHE_SCOPE
        : 'anonymous';
    const MEMORY_SCOPE_PREFIX = CACHE_SCOPE + ':';
    const STORAGE_PREFIX = 'swr_v1:' + MEMORY_SCOPE_PREFIX;
    const DEFAULT_TTL = 5 * 60 * 1000; // 5 minutes

    for (const key of window.__swrMemory.keys()) {
        if (!key.startsWith(MEMORY_SCOPE_PREFIX)) {
            window.__swrMemory.delete(key);
        }
    }

    try {
        const staleKeys = [];
        for (let i = 0; i < sessionStorage.length; i++) {
            const key = sessionStorage.key(i);
            if (key && key.startsWith('swr_v1:') && !key.startsWith(STORAGE_PREFIX)) {
                staleKeys.push(key);
            }
        }
        staleKeys.forEach(key => sessionStorage.removeItem(key));
    } catch (e) {}

    function scopedKey(key) {
        return MEMORY_SCOPE_PREFIX + key;
    }

    function getStorage(key) {
        try {
            const raw = sessionStorage.getItem(STORAGE_PREFIX + key);
            if (!raw) return null;
            const parsed = JSON.parse(raw);
            if (!parsed || typeof parsed !== 'object') return null;
            if (Date.now() > parsed.exp) {
                sessionStorage.removeItem(STORAGE_PREFIX + key);
                return null;
            }
            return parsed.val;
        } catch (e) {
            return null;
        }
    }

    function setStorage(key, val, ttl) {
        try {
            const item = {
                val: val,
                exp: Date.now() + (ttl || DEFAULT_TTL)
            };
            sessionStorage.setItem(STORAGE_PREFIX + key, JSON.stringify(item));
        } catch (e) {
            // Quota exceeded or disabled, ignore
        }
    }

    function removeStorage(key) {
        try {
            sessionStorage.removeItem(STORAGE_PREFIX + key);
        } catch (e) {}
    }

    function clearStorage(prefix) {
        try {
            const target = STORAGE_PREFIX + (prefix || '');
            const keysToRemove = [];
            for (let i = 0; i < sessionStorage.length; i++) {
                const k = sessionStorage.key(i);
                if (k && k.startsWith(target)) {
                    keysToRemove.push(k);
                }
            }
            keysToRemove.forEach(k => sessionStorage.removeItem(k));
        } catch (e) {}
    }

    function fetchJsonOnce(url, cacheKey, fetchOptions = {}) {
        if (window.__swrInFlight.has(cacheKey)) {
            return window.__swrInFlight.get(cacheKey);
        }

        const fetchOpts = Object.assign({
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }, fetchOptions);

        const promise = fetch(url, fetchOpts)
            .then(response => {
                if (!response.ok) {
                    throw new Error(`HTTP ${response.status}`);
                }
                return response.json();
            })
            .finally(() => {
                window.__swrInFlight.delete(cacheKey);
            });

        window.__swrInFlight.set(cacheKey, promise);
        return promise;
    }

    const swr = {
        get: function(key) {
            const cacheKey = scopedKey(key);
            if (window.__swrMemory.has(cacheKey)) {
                const item = window.__swrMemory.get(cacheKey);
                if (Date.now() < item.exp) {
                    return item.val;
                }
                window.__swrMemory.delete(cacheKey);
            }
            const fromStorage = getStorage(key);
            if (fromStorage !== null) {
                window.__swrMemory.set(cacheKey, { val: fromStorage, exp: Date.now() + DEFAULT_TTL });
                return fromStorage;
            }
            return null;
        },

        set: function(key, val, ttl) {
            const duration = ttl || DEFAULT_TTL;
            window.__swrMemory.set(scopedKey(key), { val: val, exp: Date.now() + duration });
            setStorage(key, val, duration);
        },

        delete: function(key) {
            window.__swrMemory.delete(scopedKey(key));
            removeStorage(key);
        },

        clear: function(prefix) {
            const p = prefix || '';
            for (const k of window.__swrMemory.keys()) {
                if (k.startsWith(MEMORY_SCOPE_PREFIX) && (!p || k.slice(MEMORY_SCOPE_PREFIX.length).includes(p))) {
                    window.__swrMemory.delete(k);
                }
            }
            clearStorage(p);
        },

        /**
         * Silently pre-warm a cache slot in the background without triggering UI callbacks.
         */
        warm: async function(url, options = {}) {
            const cacheKey = options.cacheKey || url;
            const requestKey = scopedKey(cacheKey);
            const ttl = options.ttl || DEFAULT_TTL;
            if (swr.get(cacheKey) !== null) {
                return swr.get(cacheKey);
            }
            try {
                const data = await fetchJsonOnce(url, requestKey, Object.assign({ priority: 'low' }, options.fetchOptions || {}));
                if (data && typeof data === 'object' && data.success !== false) {
                    swr.set(cacheKey, data, ttl);
                }
                return data;
            } catch (e) {
                return null;
            }
        },

        /**
         * Fetch with Stale-While-Revalidate:
         * 1. If cached data exists: calls onCacheHit(cached) and onData(cached, true) IMMEDIATELY (0ms).
         * 2. If NO cached data: calls onSkeleton() once.
         * 3. Fetches fresh data from network in background ("in secret") — reusing any in-flight warm request.
         * 4. If network data is received: calls onFreshData(fresh) and onData(fresh, false) and updates cache.
         */
        fetch: async function(url, options = {}) {
            const cacheKey = options.cacheKey || url;
            const requestKey = scopedKey(cacheKey);
            const ttl = options.ttl || DEFAULT_TTL;
            const onData = typeof options.onData === 'function' ? options.onData : null;
            const onCacheHit = typeof options.onCacheHit === 'function' ? options.onCacheHit : null;
            const onFreshData = typeof options.onFreshData === 'function' ? options.onFreshData : null;
            const onSkeleton = typeof options.onSkeleton === 'function' ? options.onSkeleton : null;
            const onError = typeof options.onError === 'function' ? options.onError : null;
            const compare = typeof options.compare === 'function'
                ? options.compare
                : (a, b) => JSON.stringify(a) === JSON.stringify(b);

            const pageSignal = options.signal || window.__spaPageSignal || null;
            const cachedData = swr.get(cacheKey);

            if (pageSignal && pageSignal.aborted) {
                return null;
            }

            if (cachedData !== null) {
                if (onCacheHit) {
                    try {
                        onCacheHit(cachedData);
                    } catch (e) {
                        console.warn('SWR onCacheHit error:', e);
                    }
                }
                if (onData) {
                    try {
                        onData(cachedData, true);
                    } catch (e) {
                        console.warn('SWR cached onData error:', e);
                    }
                }
            } else {
                if (onSkeleton) {
                    try {
                        onSkeleton();
                    } catch (e) {
                        console.warn('SWR onSkeleton error:', e);
                    }
                }
            }

            // Silent network fetch in background (deduped with any active warm-up)
            try {
                const freshData = await fetchJsonOnce(url, requestKey, options.fetchOptions || {});

                const isDifferent = (cachedData === null) || !compare(cachedData, freshData);

                if (isDifferent) {
                    swr.set(cacheKey, freshData, ttl);
                    if (pageSignal && pageSignal.aborted) {
                        return freshData;
                    }
                    if (onFreshData) {
                        try {
                            onFreshData(freshData);
                        } catch (e) {
                            console.warn('SWR onFreshData error:', e);
                        }
                    }
                    if (onData) {
                        try {
                            onData(freshData, false);
                        } catch (e) {
                            console.warn('SWR fresh onData error:', e);
                        }
                    }
                }

                return freshData;
            } catch (err) {
                if (pageSignal && pageSignal.aborted) {
                    return null;
                }
                console.warn('SWR background fetch failed for', url, err);
                if (onError) {
                    try {
                        onError(err);
                    } catch (e) {
                        console.warn('SWR onError error:', e);
                    }
                }
                return null;
            }
        }
    };

    window.swr = swr;

    // Auto-invalidate relevant caches when any mutative POST occurs
    document.addEventListener('submit', (e) => {
        const form = e.target;
        const method = (form.method || 'GET').toUpperCase();
        if (method !== 'POST') return;
        const action = (form.action || window.location.href).toLowerCase();
        swr.clear('dashboard');
        if (action.includes('opportunity') || action.includes('job') || action.includes('training')) {
            swr.clear('opportunity');
            swr.clear('opportunities');
            swr.clear('job');
            swr.clear('training');
            swr.clear('provider_reports');
            swr.clear('opp_apps');
        }
        if (action.includes('notif')) {
            swr.clear('notif');
        }
        if (action.includes('profile') || action.includes('verify') || action.includes('sk')) {
            swr.clear('profile');
            swr.clear('sk_');
            swr.clear('verify_');
        }
        if (action.includes('setting')) {
            swr.clear('settings');
        }
    }, true);

})();
