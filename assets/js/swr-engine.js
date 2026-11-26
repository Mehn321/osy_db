/**
 * SWR (Stale-While-Revalidate) Universal Client Cache Engine
 * 
 * Provides instant 0ms data presentation from memory/sessionStorage cache
 * while silently fetching updates in the background ("in secret").
 * If the database data has changed, it smoothly updates the UI without
 * wiping the DOM or showing annoying skeleton loaders.
 */
(() => {
    'use strict';

    window.__swrMemory = window.__swrMemory || new Map();

    const STORAGE_PREFIX = 'swr_v1:';
    const DEFAULT_TTL = 5 * 60 * 1000; // 5 minutes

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

    const swr = {
        get: function(key) {
            if (window.__swrMemory.has(key)) {
                const item = window.__swrMemory.get(key);
                if (Date.now() < item.exp) {
                    return item.val;
                }
                window.__swrMemory.delete(key);
            }
            const fromStorage = getStorage(key);
            if (fromStorage !== null) {
                window.__swrMemory.set(key, { val: fromStorage, exp: Date.now() + DEFAULT_TTL });
                return fromStorage;
            }
            return null;
        },

        set: function(key, val, ttl) {
            const duration = ttl || DEFAULT_TTL;
            window.__swrMemory.set(key, { val: val, exp: Date.now() + duration });
            setStorage(key, val, duration);
        },

        delete: function(key) {
            window.__swrMemory.delete(key);
            removeStorage(key);
        },

        clear: function(prefix) {
            const p = prefix || '';
            for (const k of window.__swrMemory.keys()) {
                if (!p || k.includes(p)) {
                    window.__swrMemory.delete(k);
                }
            }
            clearStorage(p);
        },

        /**
         * Fetch with Stale-While-Revalidate:
         * 1. If cached data exists: calls onCacheHit(cached) and onData(cached, true) IMMEDIATELY (0ms).
         * 2. If NO cached data: calls onSkeleton() once.
         * 3. Fetches fresh data from network in background ("in secret").
         * 4. If network data is received: calls onFreshData(fresh) and onData(fresh, false) and updates cache.
         */
        fetch: async function(url, options = {}) {
            const cacheKey = options.cacheKey || url;
            const ttl = options.ttl || DEFAULT_TTL;
            const onData = typeof options.onData === 'function' ? options.onData : null;
            const onCacheHit = typeof options.onCacheHit === 'function' ? options.onCacheHit : null;
            const onFreshData = typeof options.onFreshData === 'function' ? options.onFreshData : null;
            const onSkeleton = typeof options.onSkeleton === 'function' ? options.onSkeleton : null;
            const onError = typeof options.onError === 'function' ? options.onError : null;
            const compare = typeof options.compare === 'function'
                ? options.compare
                : (a, b) => JSON.stringify(a) === JSON.stringify(b);

            const cachedData = swr.get(cacheKey);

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

            // Silent network fetch in background
            try {
                const fetchOpts = Object.assign({
                    credentials: 'same-origin',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                }, options.fetchOptions || {});

                const response = await fetch(url, fetchOpts);
                if (!response.ok) {
                    throw new Error(`HTTP ${response.status}`);
                }

                const freshData = await response.json();

                // Check if content has changed compared to cached data
                const isDifferent = (cachedData === null) || !compare(cachedData, freshData);

                if (isDifferent) {
                    swr.set(cacheKey, freshData, ttl);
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
                } else if (cachedData === null) {
                    swr.set(cacheKey, freshData, ttl);
                    if (onFreshData) {
                        try { onFreshData(freshData); } catch (e) { console.warn('SWR onFreshData error:', e); }
                    }
                    if (onData) {
                        try { onData(freshData, false); } catch (e) { console.warn('SWR fresh onData error:', e); }
                    }
                }

                return freshData;
            } catch (err) {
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
        const action = (form.action || '').toLowerCase();
        if (action.includes('opportunity') || action.includes('job') || action.includes('training')) {
            swr.clear('opportunity');
            swr.clear('job');
            swr.clear('training');
        }
        if (action.includes('notif')) {
            swr.clear('notif');
        }
        if (action.includes('profile')) {
            swr.clear('profile');
        }
    }, true);

})();
