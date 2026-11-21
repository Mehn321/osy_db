(function () {
    const modal = document.getElementById('profileDeactivationModal');
    const form = document.getElementById('profileDeactivationForm');
    if (!modal || !form) return;

    const profileIdInput = document.getElementById('profileDeactivationId');
    const reasonSelect = document.getElementById('profileDeactivationReason');
    const noteContainer = document.getElementById('profileDeactivationNoteContainer');
    const noteInput = document.getElementById('profileDeactivationNote');
    const errorElement = document.getElementById('profileDeactivationError');
    const submitButton = document.getElementById('profileDeactivationSubmit');

    function showError(message) {
        errorElement.textContent = message;
        errorElement.classList.remove('hidden');
    }

    function closeModal() {
        modal.classList.add('hidden');
        modal.classList.remove('flex');
        form.reset();
        noteContainer.classList.add('hidden');
        noteInput.required = false;
        errorElement.textContent = '';
        errorElement.classList.add('hidden');
        submitButton.disabled = false;
        submitButton.textContent = 'Deactivate';
    }

    function openModal(profileId) {
        profileIdInput.value = String(profileId);
        errorElement.textContent = '';
        errorElement.classList.add('hidden');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        reasonSelect.focus();
    }

    async function saveStatus(profileId, status, reason, reasonNote) {
        const response = await fetch('../api/update_profile_status.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                profile_id: Number(profileId),
                status,
                reason,
                reason_note: reasonNote
            })
        });
        const data = await response.json();
        if (!response.ok || !data.success) {
            throw new Error(data.message || 'The profile status could not be updated.');
        }

        document.dispatchEvent(new CustomEvent('profile-status-updated', { detail: data }));
    }

    window.openProfileDeactivationModal = openModal;
    window.closeProfileDeactivationModal = closeModal;
    window.setProfileStatus = function (profileId, status) {
        if (status === 'Deactivated') {
            openModal(profileId);
            return;
        }

        saveStatus(profileId, status, '', '').catch(error => {
            window.alert(error.message || 'The profile status could not be updated.');
        });
    };

    reasonSelect.addEventListener('change', function () {
        const isOther = reasonSelect.value === 'Other';
        noteContainer.classList.toggle('hidden', !isOther);
        noteInput.required = isOther;
        if (!isOther) noteInput.value = '';
    });

    form.addEventListener('submit', async function (event) {
        event.preventDefault();
        submitButton.disabled = true;
        submitButton.textContent = 'Saving...';
        errorElement.textContent = '';
        errorElement.classList.add('hidden');

        try {
            await saveStatus(
                profileIdInput.value,
                'Deactivated',
                reasonSelect.value,
                noteInput.value.trim()
            );
            closeModal();
        } catch (error) {
            showError(error.message || 'The profile status could not be updated.');
            submitButton.disabled = false;
            submitButton.textContent = 'Deactivate';
        }
    });

    modal.addEventListener('click', function (event) {
        if (event.target === modal) closeModal();
    });
})();
