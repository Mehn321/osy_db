/**
 * Instant Background Page Prefetcher & Prerenderer
 * 
 * Automatically prefetches and prerenders pages in the background for all users:
 * 1. Viewport Idle Prefetch: Preloads visible links when the browser is idle.
 * 2. Hover / Touch Anticipation: Preloads destination links the instant cursor touches them (~200ms before click).
 * 3. Speculation Rules API: Uses Chrome/Edge Speculation Rules for true instant 0ms prerendering.
 * 4. Service Worker Auto-Registration: Ensures assets are cached locally across all pages.
 */
(() => {
    'use strict';

    // Respect user data saver and slow cellular connections
    if (navigator.connection && (navigator.connection.saveData || /(2g)/.test(navigator.connection.effectiveType || ''))) {
        return;
    }

    const prefetchedUrls = new Set();
    const currentOrigin = window.location.origin;

    // Detect Speculation Rules API support (Chrome/Edge 109+)
    const supportsSpeculationRules = typeof HTMLScriptElement !== 'undefined' &&
        HTMLScriptElement.supports &&
        HTMLScriptElement.supports('speculationrules');

    // Filter out actions, external sites, logouts, files, etc.
    function isPrefetchable(anchor) {
        if (!anchor || !anchor.href) return false;
        if (anchor.target && anchor.target !== '_self') return false;
        if (anchor.hasAttribute('download') || anchor.getAttribute('rel') === 'nofollow') return false;
        if (anchor.hasAttribute('data-no-prefetch') || anchor.hasAttribute('data-confirm')) return false;

        try {
            const url = new URL(anchor.href, window.location.href);

            // Must be same origin
            if (url.origin !== currentOrigin) return false;

            // Don't prefetch current exact page or fragment jumps
            if (url.pathname === window.location.pathname && url.search === window.location.search) return false;

            // Don't prefetch API, auth/logout, media, or action scripts
            const path = url.pathname.toLowerCase();
            if (path.includes('/api/') || 
                path.includes('logout') || 
                path.includes('delete') || 
                path.includes('export') ||
                /\.(pdf|zip|xlsx|csv|jpg|jpeg|png|webp|gif|svg|mp4)$/.test(path)) {
                return false;
            }

            return true;
        } catch (e) {
            return false;
        }
    }

    window.__pageHtmlCache = window.__pageHtmlCache || new Map();

    function prefetchUrl(url) {
        if (!url) return;
        let normalizedUrl = url;
        try {
            normalizedUrl = new URL(url, currentOrigin).href;
        } catch (e) {}

        if (prefetchedUrls.has(normalizedUrl)) return;
        prefetchedUrls.add(normalizedUrl);

        // 1. Put into in-memory page cache for instant 0ms SPA page switching
        try {
            const fetchPromise = fetch(normalizedUrl, {
                priority: 'low',
                credentials: 'include',
                headers: { 'Purpose': 'prefetch', 'Sec-Purpose': 'prefetch' }
            }).then(r => {
                if (!r.ok) throw new Error('Prefetch error');
                return r.text();
            }).catch(() => {
                window.__pageHtmlCache.delete(normalizedUrl);
                return null;
            });

            window.__pageHtmlCache.set(normalizedUrl, {
                time: Date.now(),
                promise: fetchPromise
            });
        } catch (e) {}

        // 2. Chrome / Edge Speculation Rules (Instant 0ms Prerender for full-page navs)
        if (supportsSpeculationRules) {
            try {
                const specScript = document.createElement('script');
                specScript.type = 'speculationrules';
                specScript.textContent = JSON.stringify({
                    prerender: [{
                        source: 'list',
                        urls: [normalizedUrl],
                        eagerness: 'immediate'
                    }]
                });
                document.head.appendChild(specScript);
            } catch (e) {}
        }

        // 3. Browser <link rel="prefetch">
        if (document.createElement('link').relList && document.createElement('link').relList.supports('prefetch')) {
            const link = document.createElement('link');
            link.rel = 'prefetch';
            link.href = normalizedUrl;
            link.as = 'document';
            document.head.appendChild(link);
        }
    }

    // 1. Hover / Touch Prefetch (debounced 60ms to ignore rapid cursor sweeps)
    let hoverTimer = null;
    document.addEventListener('mouseover', (e) => {
        const anchor = e.target.closest('a');
        if (!isPrefetchable(anchor)) return;

        hoverTimer = setTimeout(() => {
            prefetchUrl(anchor.href);
        }, 60);
    }, { passive: true });

    document.addEventListener('mouseout', (e) => {
        if (hoverTimer) {
            clearTimeout(hoverTimer);
            hoverTimer = null;
        }
    }, { passive: true });

    document.addEventListener('touchstart', (e) => {
        const anchor = e.target.closest('a');
        if (isPrefetchable(anchor)) {
            prefetchUrl(anchor.href);
        }
    }, { passive: true });

    // 2. Viewport Idle Prefetch: Preload links sitting in the viewport
    function initViewportPrefetch() {
        if (!('IntersectionObserver' in window)) return;

        const observer = new IntersectionObserver((entries, obs) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    const anchor = entry.target;
                    obs.unobserve(anchor);
                    if (isPrefetchable(anchor)) {
                        prefetchUrl(anchor.href);
                    }
                }
            });
        }, { rootMargin: '0px 0px 50px 0px' });

        document.querySelectorAll('a[href]').forEach(a => {
            if (isPrefetchable(a)) {
                observer.observe(a);
            }
        });
    }

    // 3. Auto-register Service Worker across all pages for all users
    function initServiceWorker() {
        if (!('serviceWorker' in navigator)) return;
        
        let swPath = '/sw.js';
        const currentScript = document.querySelector('script[src*="instant-prefetch.js"]');
        if (currentScript && currentScript.src) {
            try {
                const scriptUrl = new URL(currentScript.src);
                const basePath = scriptUrl.pathname.replace(/\/assets\/js\/instant-prefetch\.js.*$/, '');
                swPath = (basePath || '') + '/sw.js';
            } catch (e) {}
        }
        navigator.serviceWorker.register(swPath).catch(() => {});
    }

    const startBackgroundTasks = () => {
        initServiceWorker();
        if (window.requestIdleCallback) {
            requestIdleCallback(initViewportPrefetch, { timeout: 2000 });
        } else {
            setTimeout(initViewportPrefetch, 1000);
        }
    };

    if (document.readyState === 'complete') {
        startBackgroundTasks();
    } else {
        window.addEventListener('load', startBackgroundTasks, { once: true });
    }
})();
