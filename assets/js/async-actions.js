(function () {
    if (window.PanaonAsyncActions) return;

    const requestHeaders = {
        'X-Requested-With': 'XMLHttpRequest',
        'Accept': 'text/html, application/json'
    };

    function showMessage(message, isError) {
        if (typeof window.customAlert === 'function') {
            window.customAlert(message, isError ? 'Action failed' : 'Done', isError ? 'error' : 'check_circle');
            return;
        }
        window.alert(message);
    }

    function updateAddress(url, addHistoryEntry) {
        const target = new URL(url, window.location.href);
        if (target.origin !== window.location.origin) return false;
        if (target.href !== window.location.href) {
            if (addHistoryEntry) {
                window.history.pushState({ panaonAsync: true }, '', target.href);
            } else {
                window.history.replaceState({ panaonAsync: true }, '', target.href);
            }
        }
        return true;
    }

    function renderResponse(html, url, addHistoryEntry, preserveScroll) {
        if (!updateAddress(url, addHistoryEntry)) {
            window.location.assign(url);
            return;
        }

        const scrollPosition = preserveScroll ? window.scrollY : 0;
        window.document.open();
        window.document.write(html);
        window.document.close();
        window.setTimeout(function () {
            window.scrollTo(0, scrollPosition);
        }, 0);
    }

    async function loadCurrentLocation() {
        if (typeof window.navigateTo === 'function') {
            return;
        }

        try {
            const response = await window.fetch(window.location.href, {
                headers: requestHeaders,
                credentials: 'same-origin'
            });
            const html = await response.text();
            if (!response.ok || !html) {
                throw new Error('Unable to load this page.');
            }
            renderResponse(html, response.url, false, false);
        } catch (error) {
            showMessage(error.message || 'Unable to load this page. Please try again.', true);
        }
    }

    async function handleSubmit(event) {
        const form = event.target;
        if (!(form instanceof HTMLFormElement)
            || form.dataset.noAjax === 'true'
            || form.dataset.ajaxSubmitting === 'true'
            || event.defaultPrevented) {
            return;
        }

        const submitter = event.submitter;
        const method = (submitter && submitter.formMethod || form.method || 'get').toLowerCase();
        const target = submitter && submitter.formTarget || form.target;
        if (method !== 'post' || (target && target.toLowerCase() !== '_self')) return;

        const actionUrl = new URL(submitter && submitter.formAction || form.action || window.location.href, window.location.href);
        if (actionUrl.origin !== window.location.origin) return;

        // Never intercept authentication flows (login, OTP, password reset)
        const authCheckPath = (actionUrl.pathname + ' ' + window.location.pathname).toLowerCase();
        if (authCheckPath.includes('login') || authCheckPath.includes('verify-otp') || authCheckPath.includes('password-reset')) {
            return;
        }

        event.preventDefault();
        form.dataset.ajaxSubmitting = 'true';
        let body;
        try {
            body = submitter ? new FormData(form, submitter) : new FormData(form);
        } catch (error) {
            body = new FormData(form);
            if (submitter && submitter.name && !submitter.disabled) {
                body.append(submitter.name, submitter.value);
            }
        }

        const submitButtons = Array.from(form.querySelectorAll('button[type="submit"], input[type="submit"], button:not([type])'));
        const previousDisabledState = submitButtons.map(function (button) {
            return button.disabled;
        });
        submitButtons.forEach(function (button) {
            button.disabled = true;
            button.setAttribute('aria-busy', 'true');
        });

        try {
            const response = await window.fetch(actionUrl.href, {
                method: 'POST',
                body: body,
                headers: requestHeaders,
                credentials: 'same-origin',
                redirect: 'follow'
            });
            const contentType = response.headers.get('content-type') || '';
            const contentDisposition = response.headers.get('content-disposition') || '';

            if (contentDisposition.toLowerCase().includes('attachment')) {
                if (!response.ok) {
                    throw new Error('The requested download could not be created.');
                }
                const blob = await response.blob();
                const filenameMatch = contentDisposition.match(/filename\*?=(?:UTF-8''|")?([^";]+)/i);
                const filename = filenameMatch ? decodeURIComponent(filenameMatch[1].replace(/"/g, '')) : 'download';
                const downloadUrl = window.URL.createObjectURL(blob);
                const downloadLink = window.document.createElement('a');
                downloadLink.href = downloadUrl;
                downloadLink.download = filename;
                downloadLink.hidden = true;
                window.document.body.appendChild(downloadLink);
                downloadLink.click();
                downloadLink.remove();
                window.setTimeout(function () {
                    window.URL.revokeObjectURL(downloadUrl);
                }, 1000);
                return;
            }

            if (contentType.includes('application/json')) {
                const result = await response.json();
                if (!response.ok || result.success === false) {
                    throw new Error(result.message || 'The action could not be completed.');
                }
                if (result.redirect) {
                    const followUp = await window.fetch(new URL(result.redirect, response.url).href, {
                        headers: requestHeaders,
                        credentials: 'same-origin'
                    });
                    const html = await followUp.text();
                    if (!followUp.ok || !html || !followUp.headers.get('content-type')?.includes('text/html')) {
                        throw new Error('The action succeeded, but the updated page could not be loaded.');
                    }
                    renderResponse(html, followUp.url, true, false);
                    return;
                }
                showMessage(result.message || 'Action completed successfully.', false);
                return;
            }

            const html = await response.text();
            if (!html || !contentType.includes('text/html')) {
                throw new Error('The server returned an unexpected response. Please try again.');
            }
            renderResponse(html, response.url, response.redirected, !response.redirected);
        } catch (error) {
            showMessage(error.message || 'Unable to complete the action. Please try again.', true);
        } finally {
            delete form.dataset.ajaxSubmitting;
            submitButtons.forEach(function (button, index) {
                button.disabled = previousDisabledState[index];
                button.removeAttribute('aria-busy');
            });
        }
    }

    window.PanaonAsyncActions = {
        handleSubmit: handleSubmit,
        loadCurrentLocation: loadCurrentLocation
    };

    window.addEventListener('submit', handleSubmit);
    window.addEventListener('popstate', loadCurrentLocation);
})();
