(function () {
    function initializeLoginLoading() {
        document.querySelectorAll('form[data-login-form="true"]').forEach(function (form) {
            if (form.dataset.loginLoadingBound === 'true') return;
            form.dataset.loginLoadingBound = 'true';

            form.addEventListener('submit', function (event) {
                if (event.defaultPrevented || form.dataset.loginSubmitting === 'true') return;

                var submitButton = event.submitter || form.querySelector('button[type="submit"]');
                if (!submitButton) return;

                form.dataset.loginSubmitting = 'true';
                submitButton.disabled = true;
                submitButton.setAttribute('aria-busy', 'true');

                var defaultContent = submitButton.querySelector('.login-submit-default');
                var loadingContent = submitButton.querySelector('.login-submit-loading');
                if (defaultContent) defaultContent.classList.add('hidden');
                if (loadingContent) loadingContent.classList.remove('hidden');
            });
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initializeLoginLoading);
    } else {
        initializeLoginLoading();
    }
})();
