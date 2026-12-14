(function () {
    'use strict';

    if (window.localStorage.getItem('panaon_cookie_notice_seen') === '1') return;

    const banner = document.createElement('aside');
    banner.setAttribute('role', 'dialog');
    banner.setAttribute('aria-live', 'polite');
    banner.setAttribute('aria-label', 'Cookie notice');
    banner.className = 'fixed bottom-4 left-4 right-4 z-[300] mx-auto max-w-4xl rounded-2xl border border-slate-200 bg-white p-4 shadow-2xl dark:border-slate-700 dark:bg-slate-800 sm:flex sm:items-center sm:gap-4';
    banner.style.zIndex = '300';
    banner.style.maxHeight = 'calc(100vh - 2rem)';
    banner.style.maxHeight = 'calc(100dvh - 2rem)';
    banner.style.overflowY = 'auto';
    banner.style.overscrollBehavior = 'contain';

    const content = document.createElement('div');
    content.className = 'min-w-0 flex-1';

    const title = document.createElement('p');
    title.className = 'font-bold text-slate-900 dark:text-white';
    title.textContent = 'About cookies';

    const message = document.createElement('p');
    message.className = 'mt-1 text-sm leading-5 text-slate-600 dark:text-slate-300';
    message.append(document.createTextNode('This portal uses essential cookies for login sessions, security, and your selected portal. It does not use advertising cookies. '));

    const policyLink = document.createElement('a');
    policyLink.href = (window.PANAON_BASE_PATH || '') + '/pages/privacy-policy.php';
    policyLink.className = 'font-semibold text-blue-700 underline dark:text-blue-300';
    policyLink.textContent = 'Privacy Policy';
    message.append(policyLink);

    content.append(title, message);

    const closeButton = document.createElement('button');
    closeButton.type = 'button';
    closeButton.className = 'mt-3 w-full rounded-xl bg-blue-900 px-4 py-2 text-sm font-bold text-white hover:bg-blue-800 sm:mt-0 sm:w-auto';
    closeButton.textContent = 'Got it';
    closeButton.addEventListener('click', function () {
        try {
            window.localStorage.setItem('panaon_cookie_notice_seen', '1');
        } catch (error) {
            // The notice can still be dismissed for the current page.
        }
        banner.remove();
    });

    banner.append(content, closeButton);
    document.body.append(banner);
    closeButton.focus();
})();
