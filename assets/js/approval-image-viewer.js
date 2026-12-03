(function () {
    let activeImage = null;
    let previousOverflow = '';

    function closeViewer() {
        const viewer = document.getElementById('approvalImageViewer');
        if (!viewer) return;

        viewer.classList.add('hidden');
        viewer.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = previousOverflow;
        activeImage = null;
    }

    function openViewer(image) {
        let viewer = document.getElementById('approvalImageViewer');
        if (!viewer) {
            viewer = document.createElement('div');
            viewer.id = 'approvalImageViewer';
            viewer.className = 'fixed inset-0 z-[10000] hidden bg-black/95 p-4 sm:p-8';
            viewer.setAttribute('role', 'dialog');
            viewer.setAttribute('aria-modal', 'true');
            viewer.setAttribute('aria-label', 'Full-screen document image');
            viewer.setAttribute('aria-hidden', 'true');
            viewer.innerHTML = `
                <button type="button" class="absolute right-4 top-4 z-10 rounded-full bg-white/10 px-4 py-2 text-sm font-semibold text-white hover:bg-white/20" aria-label="Close image viewer">
                    Close <span aria-hidden="true">&times;</span>
                </button>
                <div class="flex h-full w-full items-center justify-center">
                    <img class="max-h-full max-w-full object-contain" alt="">
                </div>`;
            viewer.addEventListener('click', event => {
                if (event.target === viewer || event.target.closest('button') || !event.target.closest('img')) closeViewer();
            });
            document.body.appendChild(viewer);
        }

        const fullImage = viewer.querySelector('img');
        fullImage.src = image.dataset.fullSrc || image.currentSrc || image.src;
        fullImage.alt = image.alt || 'Uploaded document';
        activeImage = image;
        previousOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        viewer.classList.remove('hidden');
        viewer.setAttribute('aria-hidden', 'false');
        viewer.querySelector('button').focus();
    }

    document.addEventListener('click', event => {
        const image = event.target.closest('img[data-approval-image]');
        if (image) openViewer(image);
    });

    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && activeImage) {
            closeViewer();
            activeImage.focus();
            return;
        }

        if ((event.key === 'Enter' || event.key === ' ') && event.target instanceof Element && event.target.matches('img[data-approval-image]')) {
            event.preventDefault();
            openViewer(event.target);
        }
    });
})();
