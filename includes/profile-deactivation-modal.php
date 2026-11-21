<div id="profileDeactivationModal" class="fixed inset-0 z-[60] hidden items-center justify-center bg-black/50 p-4" role="dialog" aria-modal="true" aria-labelledby="profileDeactivationTitle">
    <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-xl dark:bg-slate-800">
        <h2 id="profileDeactivationTitle" class="text-xl font-bold text-slate-900 dark:text-white">Deactivate youth profile</h2>
        <p class="mt-2 text-sm text-slate-600 dark:text-slate-300">Choose a reason. The linked youth login will also be disabled.</p>
        <form id="profileDeactivationForm" class="mt-5 space-y-4">
            <input type="hidden" id="profileDeactivationId">
            <div>
                <label for="profileDeactivationReason" class="mb-1 block text-sm font-semibold text-slate-700 dark:text-slate-200">Reason</label>
                <select id="profileDeactivationReason" required class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 focus:ring-2 focus:ring-blue-700 dark:border-slate-600 dark:bg-slate-700 dark:text-white">
                    <option value="">Select a reason</option>
                    <?php foreach (OSYProfile::DEACTIVATION_REASONS as $deactivationReason): ?>
                        <option value="<?= htmlspecialchars($deactivationReason, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($deactivationReason, ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div id="profileDeactivationNoteContainer" class="hidden">
                <label for="profileDeactivationNote" class="mb-1 block text-sm font-semibold text-slate-700 dark:text-slate-200">Short note</label>
                <textarea id="profileDeactivationNote" rows="3" maxlength="500" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 focus:ring-2 focus:ring-blue-700 dark:border-slate-600 dark:bg-slate-700 dark:text-white" placeholder="Briefly explain the reason"></textarea>
            </div>
            <p id="profileDeactivationError" class="hidden text-sm font-medium text-red-600" role="alert"></p>
            <div class="flex justify-end gap-3 pt-2">
                <button type="button" onclick="closeProfileDeactivationModal()" class="rounded-xl bg-slate-100 px-4 py-2.5 text-sm font-bold text-slate-700 hover:bg-slate-200 dark:bg-slate-700 dark:text-slate-200 dark:hover:bg-slate-600">Cancel</button>
                <button id="profileDeactivationSubmit" type="submit" class="rounded-xl bg-rose-700 px-4 py-2.5 text-sm font-bold text-white hover:bg-rose-800">Deactivate</button>
            </div>
        </form>
    </div>
</div>
<script src="../assets/js/profile-deactivation.js"></script>
