<?php
$pageTitle = 'Job Opportunities';
require_once __DIR__ . '/../init.php';

if (!$user->isLoggedIn()) {
    header('Location: login.php');
    exit;
}
requireRole(['lydo', 'employer']);

$opportunity = new Opportunity($database);
$message = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Prevent duplicate submissions using server-side form nonce
    if (!consumeFormNonce($_POST['form_nonce'] ?? '')) {
        $message = 'This form has already been submitted or the session expired. Please refresh and try again.';
    } else {
        $requiredSkills = array_filter(array_map('trim', explode(',', $_POST['required_skills'] ?? '')));

        if (isset($_POST['create_opportunity'])) {
            $result = $opportunity->create([
                'title' => $_POST['title'],
                'type' => $_POST['type'],
                'location' => $_POST['location'],
                'employment_type' => $_POST['employment_type'] ?? null,
                'work_schedule' => $_POST['work_schedule'] ?? null,
                'experience_req' => isset($_POST['experience_years']) && $_POST['experience_years'] !== ''
                    ? max(0, intval($_POST['experience_years'])) . ' year(s)'
                    : null,
                'education_level' => !empty($_POST['education_level']) ? $_POST['education_level'] : null,
                'course' => !empty($_POST['course']) ? trim($_POST['course']) : null,
                'experience_years' => isset($_POST['experience_years']) && $_POST['experience_years'] !== '' ? max(0, intval($_POST['experience_years'])) : null,
                'compensation' => $_POST['compensation'] ?? null,
                'benefits' => $_POST['benefits'] ?? null,
                'certification' => !empty($_POST['certification']) ? trim($_POST['certification']) : null,
                'description' => $_POST['description'] ?? null,
                'total_slots' => $_POST['total_slots'],
                'deadline' => $_POST['deadline'],
                'age_min' => !empty($_POST['age_min']) ? intval($_POST['age_min']) : null,
                'age_max' => !empty($_POST['age_max']) ? intval($_POST['age_max']) : null
            ]);
            if ($result['success'] && !empty($requiredSkills)) {
                $opportunity->updateRequiredSkills($result['id'], $requiredSkills);
            }
            $message = $result['message'];
            if ($result['success']) {
                header('Location: job-openings.php?success=created');
                exit;
            }
        } elseif (isset($_POST['update_opportunity'])) {
            $result = $opportunity->update($_POST['opportunity_id'], [
                'title' => $_POST['title'],
                'type' => $_POST['type'],
                'location' => $_POST['location'],
                'employment_type' => $_POST['employment_type'] ?? null,
                'work_schedule' => $_POST['work_schedule'] ?? null,
                'experience_req' => isset($_POST['experience_years']) && $_POST['experience_years'] !== ''
                    ? max(0, intval($_POST['experience_years'])) . ' year(s)'
                    : null,
                'education_level' => !empty($_POST['education_level']) ? $_POST['education_level'] : null,
                'course' => !empty($_POST['course']) ? trim($_POST['course']) : null,
                'experience_years' => isset($_POST['experience_years']) && $_POST['experience_years'] !== '' ? max(0, intval($_POST['experience_years'])) : null,
                'compensation' => $_POST['compensation'] ?? null,
                'benefits' => $_POST['benefits'] ?? null,
                'certification' => !empty($_POST['certification']) ? trim($_POST['certification']) : null,
                'description' => $_POST['description'] ?? null,
                'total_slots' => $_POST['total_slots'],
                'deadline' => $_POST['deadline'],
                'age_min' => !empty($_POST['age_min']) ? intval($_POST['age_min']) : null,
                'age_max' => !empty($_POST['age_max']) ? intval($_POST['age_max']) : null,
                'status' => $_POST['status']
            ]);
            if ($result['success']) {
                $opportunity->updateRequiredSkills($_POST['opportunity_id'], $requiredSkills);
            }
            $message = $result['message'];
            if ($result['success']) {
                header('Location: job-openings.php?success=updated');
                exit;
            }
        } elseif (isset($_POST['close_opportunity'])) {
            $result = $opportunity->update((int) ($_POST['opportunity_id'] ?? 0), ['status' => 'Closed']);
            $message = $result['message'];
            if ($result['success']) {
                header('Location: job-openings.php?success=closed');
                exit;
            }
        } elseif (isset($_POST['delete_opportunity'])) {
            $result = $opportunity->delete($_POST['opportunity_id']);
            $message = $result['message'];
            if ($result['success']) {
                header('Location: job-openings.php?success=deleted');
                exit;
            }
        }
    }
}

if (isset($_GET['success'])) {
    $actions = [
        'created' => 'Opportunity created successfully!',
        'updated' => 'Opportunity updated successfully!',
        'closed' => 'Job opportunity closed successfully!',
        'deleted' => 'Opportunity deleted successfully!'
    ];
    $message = $actions[$_GET['success']] ?? 'Action completed!';
}

require_once __DIR__ . '/../includes/header.php';
?>

<!-- Page Header -->
<div class="flex flex-col md:flex-row md:items-end justify-between gap-6 mb-10">
    <div class="space-y-1">
        <h1 class="text-4xl font-extrabold text-blue-900 tracking-tight">Job Opportunities</h1>
        <p class="text-slate-600 max-w-2xl">Manage employment opportunities and professional roles available for the youth community.</p>
    </div>
    <div class="flex flex-col sm:flex-row gap-3">
        <button onclick="openCreateModal('Job Opening')" class="px-6 py-3 bg-gradient-to-r from-blue-900 to-blue-800 text-white rounded-xl font-bold text-sm shadow-lg hover:shadow-xl transition-all flex items-center gap-2">
            <span class="material-symbols-outlined">work</span>
            Encode New Job
        </button>
    </div>
</div>

<?php if ($message): ?>
    <div class="mb-6 p-4 <?php echo strpos($message, 'successfully') !== false || strpos($message, 'success') !== false ? 'bg-green-50 border border-green-200' : 'bg-red-50 border border-red-200'; ?> rounded-xl">
        <p class="<?php echo strpos($message, 'successfully') !== false || strpos($message, 'success') !== false ? 'text-green-800' : 'text-red-800'; ?> flex items-center gap-2">
            <span class="material-symbols-outlined text-base">check_circle</span>
            <?php echo htmlspecialchars($message); ?>
        </p>
    </div>
<?php endif; ?>

<!-- Filter Bar -->
<div class="bg-white dark:bg-slate-800 p-6 rounded-2xl border border-slate-200 dark:border-slate-700 shadow-sm mb-8">
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 items-end">
        <div>
            <label class="text-xs font-bold text-slate-600 dark:text-slate-400 uppercase pl-1">Search</label>
            <input type="text" id="job_search"  placeholder="Search job opportunities..." class="w-full bg-slate-100 dark:bg-slate-700 rounded-xl py-3 px-4 text-sm text-slate-900 dark:text-white focus:ring-2 focus:ring-blue-900 border border-transparent transition-all" />
        </div>
        <div>
            <label class="text-xs font-bold text-slate-600 dark:text-slate-400 uppercase pl-1">Status</label>
            <select id="job_status"  class="w-full bg-slate-100 dark:bg-slate-700 rounded-xl py-3 px-4 text-sm text-slate-900 dark:text-white focus:ring-2 focus:ring-blue-900 border border-transparent transition-all">
                <option value="All">All Status</option>
                <option value="Open">Open</option>
                <option value="Closed">Closed</option>
            </select>
        </div>
        <div class="flex gap-3">
            <a href="job-openings.php" class="w-full py-3 bg-slate-100 dark:bg-slate-700 text-slate-900 dark:text-white rounded-xl font-bold text-sm text-center hover:bg-slate-200 dark:hover:bg-slate-600 transition-all">Reset List</a>
        </div>
    </div>
</div>

<!-- Opportunities Cards Grid -->
<div id="jobCardsGrid" class="grid grid-cols-1 lg:grid-cols-2 gap-6 min-w-0 w-full max-w-6xl mx-auto">
    <?php for ($i=0; $i<4; $i++): ?>
        <div class="bg-white dark:bg-slate-800 rounded-xl overflow-hidden shadow-sm border border-slate-200 dark:border-slate-700">
            <div class="p-6 border-b border-slate-200 dark:border-slate-700"><div class="skeleton-pulse h-4 w-24 rounded mb-2"></div><div class="skeleton-pulse h-6 w-48 rounded"></div></div>
            <div class="p-6 space-y-4"><div class="skeleton-pulse h-4 w-full rounded"></div><div class="skeleton-pulse h-4 w-3/4 rounded"></div><div class="skeleton-pulse h-16 w-full rounded mt-4"></div></div>
        </div>
    <?php endfor; ?>
</div>
<div id="jobsLoading" class="hidden flex items-center justify-center gap-2 mt-4 text-sm text-slate-500">
    <span class="material-symbols-outlined text-base animate-spin">refresh</span> Loading jobs...
</div>

<!-- Create/Edit Opportunity Modal -->
<div id="opportunityModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm hidden z-50 overflow-y-auto p-3 sm:p-4 md:p-6 flex items-center justify-center" onclick="if(event.target === this) closeModal()">
    <div class="bg-white dark:bg-slate-800 rounded-2xl max-w-2xl w-full max-h-[90vh] my-auto flex flex-col shadow-2xl border border-slate-200 dark:border-slate-700 overflow-hidden transform transition-all">
        <div class="px-5 sm:px-6 py-4 border-b border-slate-200 dark:border-slate-700 flex items-center justify-between flex-shrink-0 bg-slate-50 dark:bg-slate-700/50">
            <h3 id="modalTitle" class="text-lg sm:text-xl font-bold text-slate-900 dark:text-white">Create New Opportunity</h3>
            <button type="button" onclick="closeModal()" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 p-1.5 rounded-lg transition-colors">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>
        <form id="opportunityForm" method="POST" class="p-5 sm:p-6 space-y-4 overflow-y-auto flex-1">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(getCsrfToken()); ?>">
            <input type="hidden" name="form_nonce" value="<?php echo htmlspecialchars(getFormNonce()); ?>">
            <input type="hidden" id="opportunityId" name="opportunity_id">
            <input type="hidden" id="isUpdate" name="update_opportunity" value="0">

            <div>
                <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Title</label>
                <input type="text" name="title" id="opp_title" required class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white">
            </div>

            <div>
                <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Type</label>
                <select name="type" id="opp_type" required class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white">
                    <option value="">Select Type</option>
                    <option value="Job Opening">Job Opportunity</option>
                    <option value="Vocational Training">Vocational Training</option>
                </select>
            </div>

            <div>
                <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Location</label>
                <input type="text" name="location" id="opp_location" required class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white">
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Total Slots</label>
                    <input type="number" name="total_slots" id="opp_total_slots" min="1" required class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white">
                </div>
                <div>
                    <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Deadline</label>
                    <input type="date" name="deadline" id="opp_deadline" required class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Employment Type</label>
                    <select name="employment_type" id="opp_employment_type" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white">
                        <option value="">Select Type</option>
                        <option value="Full-time">Full-time</option>
                        <option value="Part-time">Part-time</option>
                        <option value="Contract">Contract</option>
                        <option value="Freelance">Freelance</option>
                    </select>
                </div>
                <div>
                    <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Work Schedule</label>
                    <select name="work_schedule" id="opp_work_schedule" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white">
                        <option value="">Select Schedule</option>
                        <option value="Day Shift">Day Shift</option>
                        <option value="Night Shift">Night Shift</option>
                        <option value="Flexible">Flexible</option>
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Years of Experience Required</label>
                    <input type="number" name="experience_years" id="opp_experience_years" min="0" step="1"
                        placeholder="e.g., 2"
                        class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white">
                </div>
                <div>
                    <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Compensation</label>
                    <input type="text" name="compensation" id="opp_compensation" placeholder="e.g., ₱15,000/month" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white">
                </div>
            </div>

            <div>
                <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Benefits</label>
                <textarea name="benefits" id="opp_benefits" rows="2" placeholder="e.g., Health insurance, 13th month pay" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white"></textarea>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Education Level Required</label>
                    <select name="education_level" id="opp_education_level" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white">
                        <option value="">No specific requirement</option>
                        <option value="None">None</option>
                        <option value="Elementary Graduate">Elementary Graduate</option>
                        <option value="High School Graduate">High School Graduate</option>
                        <option value="Senior High School Graduate">Senior High School Graduate</option>
                        <option value="Vocational">Vocational</option>
                        <option value="College Undergraduate">College Undergraduate</option>
                        <option value="College Graduate">College Graduate</option>
                    </select>
                </div>
                <div>
                    <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Course / Field of Study Required</label>
                    <input type="text" name="course" id="opp_course" placeholder="e.g., Information Technology"
                        class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white">
                </div>
            </div>

            <div>
                <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Certificates / Licenses Required</label>
                <input type="text" name="certification" id="opp_certification" placeholder="e.g., TESDA NC II, driver's license"
                    class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white">
            </div>

            <div>
                <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Job Description</label>
                <textarea name="description" id="opp_description" rows="3" placeholder="Details about the job role..." class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white"></textarea>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Minimum Age</label>
                    <input type="number" name="age_min" id="opp_age_min" min="1" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white">
                </div>
                <div>
                    <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Maximum Age</label>
                    <input type="number" name="age_max" id="opp_age_max" min="1" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white">
                </div>
            </div>

            <div>
                <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Required Skills</label>
                <input type="text" name="required_skills" id="opp_required_skills" placeholder="e.g., welding, customer service, communication" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white" />
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Separate skills with commas so matching improves candidate suggestions.</p>
            </div>

            <div id="statusContainer" class="hidden">
                <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Status</label>
                <select name="status" id="opp_status" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white">
                    <option value="Open">Open</option>
                    <option value="Closed">Closed</option>
                </select>
            </div>

            <div class="flex flex-col-reverse sm:flex-row justify-end gap-3 pt-4 border-t border-slate-100 dark:border-slate-700/50">
                <button type="button" onclick="closeModal()" class="w-full sm:w-auto px-6 py-2.5 bg-slate-100 dark:bg-slate-700 text-slate-700 dark:text-slate-300 rounded-xl font-bold text-sm hover:bg-slate-200 dark:hover:bg-slate-600 transition-colors">
                    Cancel
                </button>
                <button type="submit" id="submitBtn" class="w-full sm:w-auto px-6 py-2.5 bg-blue-900 text-white rounded-xl font-bold text-sm hover:bg-blue-800 transition-colors">
                    Create Opportunity
                </button>
            </div>
        </form>
    </div>
</div>

<!-- View Detail Modal -->
<div id="detailModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm hidden z-50 overflow-y-auto p-3 sm:p-4 md:p-6 flex items-center justify-center" onclick="if(event.target === this) document.getElementById('detailModal').classList.add('hidden')">
    <div class="bg-white dark:bg-slate-800 rounded-2xl max-w-lg w-full max-h-[90vh] my-auto flex flex-col shadow-2xl border border-slate-200 dark:border-slate-700 overflow-hidden transform transition-all">
        <div class="px-5 sm:px-6 py-4 border-b border-slate-200 dark:border-slate-700 flex items-center justify-between flex-shrink-0 bg-slate-50 dark:bg-slate-700/50">
            <h3 class="text-lg sm:text-xl font-bold text-slate-900 dark:text-white flex items-center gap-2">
                <span class="material-symbols-outlined text-blue-600 dark:text-blue-400">info</span>
                Opportunity Details
            </h3>
            <button type="button" onclick="document.getElementById('detailModal').classList.add('hidden')" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 p-1.5 rounded-lg transition-colors"><span class="material-symbols-outlined">close</span></button>
        </div>
        <div class="p-5 sm:p-6 space-y-4 overflow-y-auto flex-1 break-words min-w-0" id="detailContent"></div>
        <div class="px-5 sm:px-6 py-3.5 border-t border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-700/50 flex justify-end flex-shrink-0">
            <button type="button" onclick="document.getElementById('detailModal').classList.add('hidden')" class="w-full sm:w-auto px-5 py-2.5 bg-slate-200 dark:bg-slate-600 text-slate-800 dark:text-slate-200 rounded-xl text-sm font-semibold hover:bg-slate-300 dark:hover:bg-slate-500 transition-colors">Close</button>
        </div>
    </div>
</div>

<!-- Delete Confirmation Modal -->
<div id="deleteModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm hidden z-50 overflow-y-auto p-3 sm:p-4 md:p-6 flex items-center justify-center" onclick="if(event.target === this) closeDeleteModal()">
    <div class="bg-white dark:bg-slate-800 rounded-2xl max-w-md w-full my-auto shadow-2xl border border-slate-200 dark:border-slate-700 p-5 sm:p-6 transform transition-all">
        <div class="flex items-center justify-center w-12 h-12 mx-auto bg-red-100 dark:bg-red-900/30 rounded-full mb-4">
            <span class="material-symbols-outlined text-red-600 dark:text-red-400">warning</span>
        </div>
        <h3 class="text-lg font-bold text-slate-900 dark:text-white text-center mb-2">Delete Opportunity</h3>
        <p class="text-slate-600 dark:text-slate-300 text-center text-sm mb-6">Are you sure? This action cannot be undone.</p>
        <form method="POST" class="flex flex-col-reverse sm:flex-row gap-3">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(getCsrfToken()); ?>">
            <input type="hidden" name="form_nonce" value="<?php echo htmlspecialchars(getFormNonce()); ?>">
            <input type="hidden" id="deleteOpportunityId" name="opportunity_id">
            <input type="hidden" name="delete_opportunity" value="1">
            <button type="button" onclick="closeDeleteModal()" class="w-full sm:flex-1 px-4 py-2.5 bg-slate-100 dark:bg-slate-700 text-slate-700 dark:text-slate-300 rounded-xl font-bold text-sm hover:bg-slate-200 dark:hover:bg-slate-600 transition-colors">
                Cancel
            </button>
            <button type="submit" class="w-full sm:flex-1 px-4 py-2.5 bg-red-600 text-white rounded-xl font-bold text-sm hover:bg-red-700 transition-colors">
                Delete
            </button>
        </form>
    </div>
</div>

<div id="closeOpportunityModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm hidden z-50 overflow-y-auto p-3 sm:p-4 md:p-6 flex items-center justify-center" onclick="if(event.target === this) closeCloseModal()">
    <div class="bg-white dark:bg-slate-800 rounded-2xl max-w-md w-full my-auto shadow-2xl border border-slate-200 dark:border-slate-700 p-5 sm:p-6">
        <h3 class="text-lg font-bold text-slate-900 dark:text-white text-center mb-2">Close Job Opportunity</h3>
        <p class="text-slate-600 dark:text-slate-300 text-center text-sm mb-6">This stops new applications while keeping the listing and its history.</p>
        <form method="POST" class="flex flex-col-reverse sm:flex-row gap-3">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(getCsrfToken()); ?>">
            <input type="hidden" name="form_nonce" value="<?php echo htmlspecialchars(getFormNonce()); ?>">
            <input type="hidden" id="closeOpportunityId" name="opportunity_id">
            <input type="hidden" name="close_opportunity" value="1">
            <button type="button" onclick="closeCloseModal()" class="w-full sm:flex-1 px-4 py-2.5 bg-slate-100 dark:bg-slate-700 text-slate-700 dark:text-slate-300 rounded-xl font-bold text-sm">Cancel</button>
            <button type="submit" class="w-full sm:flex-1 px-4 py-2.5 bg-slate-700 text-white rounded-xl font-bold text-sm hover:bg-slate-800">Close Job</button>
        </form>
    </div>
</div>

<div id="expiredDeadlineModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm hidden z-[60] flex items-center justify-center p-4" onclick="if(event.target === this) closeExpiredDeadlineModal()">
    <div class="bg-white dark:bg-slate-800 rounded-2xl max-w-md w-full shadow-2xl border border-slate-200 dark:border-slate-700 p-6">
        <div class="flex items-center justify-center w-12 h-12 mx-auto bg-amber-100 dark:bg-amber-900/30 rounded-full mb-4">
            <span class="material-symbols-outlined text-amber-700 dark:text-amber-300">event_busy</span>
        </div>
        <h3 class="text-lg font-bold text-slate-900 dark:text-white text-center mb-2">Update the Job Deadline</h3>
        <p class="text-slate-600 dark:text-slate-300 text-center text-sm mb-6">This job's deadline has passed or is missing. Set the deadline to today or a future date before opening the job.</p>
        <div class="flex flex-col-reverse sm:flex-row gap-3">
            <button type="button" onclick="closeExpiredDeadlineModal()" class="w-full sm:flex-1 px-4 py-2.5 bg-slate-100 dark:bg-slate-700 text-slate-700 dark:text-slate-300 rounded-xl font-bold text-sm hover:bg-slate-200 dark:hover:bg-slate-600">
                Cancel
            </button>
            <button type="button" onclick="focusExpiredJobDeadline()" class="w-full sm:flex-1 px-4 py-2.5 bg-blue-900 text-white rounded-xl font-bold text-sm hover:bg-blue-800">
                Update Deadline
            </button>
        </div>
    </div>
</div>

<script>
    var opportunitiesData = {};
    var userRole = <?php echo json_encode($_SESSION['role']); ?>;

    function todayForDateInput() {
        const today = new Date();
        return [
            today.getFullYear(),
            String(today.getMonth() + 1).padStart(2, '0'),
            String(today.getDate()).padStart(2, '0')
        ].join('-');
    }

    function getRequiredSkillNames(requiredSkills) {
        if (!Array.isArray(requiredSkills)) return [];

        return requiredSkills.map(requiredSkill => {
            if (typeof requiredSkill === 'string') return requiredSkill;
            return requiredSkill && typeof requiredSkill.skill === 'string' ? requiredSkill.skill : '';
        }).filter(skill => skill.trim() !== '');
    }

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, character => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        }[character]));
    }

    function deadlineIsPastOrMissing(value) {
        return !value || value < todayForDateInput();
    }

    function closeExpiredDeadlineModal() {
        document.getElementById('expiredDeadlineModal').classList.add('hidden');
    }

    function focusExpiredJobDeadline() {
        closeExpiredDeadlineModal();
        const deadline = document.getElementById('opp_deadline');
        deadline.min = todayForDateInput();
        deadline.focus();
    }

    function renderJobCard(opp) {
        const statusCls = opp.status === 'Open' ? 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-400' : 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-400';
        const deadline = opp.deadline ? new Date(opp.deadline).toLocaleDateString('en-US', {month:'short',day:'numeric',year:'numeric'}) : 'No deadline';
        
        let html = `
            <div class="job-card min-w-0 w-full bg-white dark:bg-slate-800 rounded-xl overflow-hidden shadow-sm border border-slate-200 dark:border-slate-700 hover:shadow-lg transition-all">
                <div class="p-6 border-b border-slate-200 dark:border-slate-700">
                    <div class="flex flex-wrap items-start justify-between gap-3 mb-3">
                        <div class="min-w-0 flex-1">
                            <p class="text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-1">${opp.type}</p>
                            <h3 class="text-xl font-bold text-slate-900 dark:text-white break-words">${opp.title}</h3>
                        </div>
                        <span class="shrink-0 px-3 py-1 ${statusCls} rounded-full text-xs font-bold">${opp.status}</span>
                    </div>
                    <p class="min-w-0 text-sm text-slate-600 dark:text-slate-300 flex items-start gap-2 break-words">
                        <span class="material-symbols-outlined text-base shrink-0">location_on</span> <span>${opp.location}</span>
                    </p>
                </div>
                <div class="p-6 space-y-4">`;
                
        if (opp.description) html += `<p class="text-sm text-slate-600 dark:text-slate-300 line-clamp-2">${opp.description}</p>`;
        if (opp.compensation) html += `<div><p class="text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase">Compensation</p><p class="text-lg font-bold text-slate-900 dark:text-white">${opp.compensation}</p></div>`;
        if (opp.certification) html += `<div><p class="text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase">Certification</p><p class="text-sm text-slate-700 dark:text-slate-300">${opp.certification}</p></div>`;
        
        html += `
                    <div class="flex flex-wrap items-start justify-between gap-4 pt-4 border-t border-slate-200 dark:border-slate-700">
                        <div>
                            <p class="text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase">Deadline</p>
                            <p class="text-sm font-bold text-slate-900 dark:text-white">${deadline}</p>
                        </div>
                        <div>
                            <p class="text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase">Slots</p>
                            <p class="text-sm font-bold text-slate-900 dark:text-white">${opp.total_slots} available</p>
                        </div>
                    </div>
                </div>
                <div class="px-4 sm:px-6 py-4 bg-slate-100 dark:bg-slate-700 flex flex-wrap gap-2 justify-center sm:justify-end">
                    <button onclick="viewOpportunityDetail(${opp.id})" class="flex-1 py-2 px-3 bg-blue-900 text-white rounded-lg text-sm font-semibold hover:bg-blue-800 transition-colors flex items-center justify-center gap-2">
                        <span class="material-symbols-outlined text-base">visibility</span> View Details
                    </button>`;
                    
        if (userRole !== 'lydo') {
            html += `<button onclick="openEditModal(${opp.id})" class="py-2 px-3 hover:bg-slate-200 dark:hover:bg-slate-600 rounded-lg text-slate-600 dark:text-slate-300 transition-colors"><span class="material-symbols-outlined">edit</span></button>`;
        }
        if (opp.status === 'Open') {
            html += `<button type="button" onclick="closeOpportunity(${opp.id})" title="Close job opportunity" class="py-2 px-3 hover:bg-amber-100 dark:hover:bg-amber-900/20 rounded-lg text-amber-700 dark:text-amber-300 transition-colors"><span class="material-symbols-outlined">do_not_disturb_on</span></button>`;
        }
        if (opp.can_delete) {
            html += `<button onclick="deleteOpportunity(${opp.id})" title="Delete job opportunity" class="py-2 px-3 hover:bg-red-100 dark:hover:bg-red-900/20 rounded-lg text-red-600 dark:text-red-400 transition-colors"><span class="material-symbols-outlined">delete</span></button>`;
        }
        html += `</div>
            </div>`;
        return html;
    }

    function renderJobResults(res) {
        const loader = document.getElementById('jobsLoading');
        const container = document.getElementById('jobCardsGrid');
        if (loader) loader.classList.add('hidden');
        if (!container) return;

        opportunitiesData = {};
        if (res.success && res.opportunities) {
            res.opportunities.forEach(opp => { opportunitiesData[opp.id] = opp; });
        }
        
        if (!res.success || !res.opportunities || !res.opportunities.length) {
            container.innerHTML = `<div class="lg:col-span-2 text-center py-16 bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700"><span class="material-symbols-outlined text-5xl text-slate-300 mb-3">work_off</span><p class="text-slate-500 font-semibold text-lg">No job opportunities found</p></div>`;
            return;
        }
        
        container.innerHTML = res.opportunities.map(renderJobCard).join('');
    }

    function loadJobs() {
        const searchVal = document.getElementById('job_search')?.value || '';
        const statusVal = document.getElementById('job_status')?.value || 'All';
        
        const loader = document.getElementById('jobsLoading');
        const container = document.getElementById('jobCardsGrid');
        
        const skeletonHtml = `<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">` + 
            Array(4).fill(0).map(() => `
            <div class="bg-white dark:bg-slate-800 rounded-xl overflow-hidden shadow-sm border border-slate-200 dark:border-slate-700">
                <div class="p-6 border-b border-slate-200 dark:border-slate-700"><div class="skeleton-pulse h-4 w-24 rounded mb-2"></div><div class="skeleton-pulse h-6 w-48 rounded"></div></div>
                <div class="p-6 space-y-4"><div class="skeleton-pulse h-4 w-full rounded"></div><div class="skeleton-pulse h-4 w-3/4 rounded"></div><div class="skeleton-pulse h-16 w-full rounded mt-4"></div></div>
            </div>`).join('') + `</div>`;

        const url = `../api/get_opportunities_data.php?type=Job+Opening&search=${encodeURIComponent(searchVal)}&status=${encodeURIComponent(statusVal)}`;

        if (window.swr) {
            window.swr.fetch(url, {
                onSkeleton: () => {
                    if (loader) loader.classList.remove('hidden');
                    if (container) container.innerHTML = skeletonHtml;
                },
                onData: (res) => {
                    renderJobResults(res);
                },
                onError: (err) => {
                    console.error('Failed to load job opportunities:', err);
                    if (loader) loader.classList.add('hidden');
                    if (container) {
                        container.innerHTML = `<div class="lg:col-span-2 text-center py-16 bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700">
                            <span class="material-symbols-outlined text-5xl text-rose-400 mb-3">error</span>
                            <p class="text-slate-600 font-semibold text-lg">Unable to load job opportunities</p>
                            <button onclick="loadJobs()" class="mt-4 px-4 py-2 bg-blue-900 text-white rounded-lg text-sm font-semibold hover:bg-blue-800 transition">Try Again</button>
                        </div>`;
                    }
                }
            });
        } else {
            if (loader) loader.classList.remove('hidden');
            if (container) container.innerHTML = skeletonHtml;
            fetch(url)
                .then(r => r.json())
                .then(res => renderJobResults(res))
                .catch(err => {
                    console.error('Failed to load job opportunities:', err);
                    if (loader) loader.classList.add('hidden');
                    if (container) {
                        container.innerHTML = `<div class="lg:col-span-2 text-center py-16 bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700">
                            <span class="material-symbols-outlined text-5xl text-rose-400 mb-3">error</span>
                            <p class="text-slate-600 font-semibold text-lg">Unable to load job opportunities</p>
                            <button onclick="loadJobs()" class="mt-4 px-4 py-2 bg-blue-900 text-white rounded-lg text-sm font-semibold hover:bg-blue-800 transition">Try Again</button>
                        </div>`;
                    }
                });
        }
    }

    (function() {
        loadJobs();
        
        var searchEl = document.getElementById('job_search');
        if (searchEl) {
            let debounce;
            searchEl.addEventListener('input', () => { clearTimeout(debounce); debounce = setTimeout(loadJobs, 400); });
        }
        var statusEl = document.getElementById('job_status');
        if (statusEl) statusEl.addEventListener('change', loadJobs);
        
        var urlParams = new URLSearchParams(window.location.search);
        if (urlParams.get('create')) setTimeout(() => openCreateModal('Job Opening'), 500);
        if (urlParams.get('edit_id')) setTimeout(() => openEditModal(parseInt(urlParams.get('edit_id'))), 500);
        if (urlParams.get('view_id')) setTimeout(() => viewOpportunityDetail(parseInt(urlParams.get('view_id'))), 500);
    })();


    function openCreateModal(type) {
        document.getElementById('modalTitle').textContent = 'Create New ' + (type === 'Job Opening' ? 'Job' : 'Training');
        document.getElementById('opp_type').value = type;
        document.getElementById('isUpdate').value = '0';
        document.getElementById('isUpdate').name = 'create_opportunity';
        document.getElementById('submitBtn').textContent = 'Create Opportunity';
        document.getElementById('statusContainer').classList.add('hidden');
        document.getElementById('opportunityForm').reset();
        document.getElementById('opp_type').value = type;
        document.getElementById('opp_deadline').min = todayForDateInput();
        document.getElementById('opportunityModal').classList.remove('hidden');
    }

    function openEditModal(id) {
        const opp = opportunitiesData[id];
        if (opp) {
            document.getElementById('modalTitle').textContent = 'Edit Opportunity';
            document.getElementById('opportunityId').value = id;
            document.getElementById('isUpdate').value = '1';
            document.getElementById('isUpdate').name = 'update_opportunity';
            document.getElementById('submitBtn').textContent = 'Update Opportunity';
            document.getElementById('statusContainer').classList.remove('hidden');

            document.getElementById('opp_title').value = opp.title;
            document.getElementById('opp_type').value = opp.type;
            document.getElementById('opp_location').value = opp.location;
            document.getElementById('opp_total_slots').value = opp.total_slots;
            document.getElementById('opp_deadline').value = opp.deadline;
            document.getElementById('opp_deadline').min = todayForDateInput();
            document.getElementById('opp_employment_type').value = opp.employment_type || '';
            document.getElementById('opp_work_schedule').value = opp.work_schedule || '';
            const legacyExperience = String(opp.experience_req || '').match(/\d+/);
            document.getElementById('opp_experience_years').value = opp.experience_years ?? (legacyExperience ? legacyExperience[0] : '');
            document.getElementById('opp_compensation').value = opp.compensation || '';
            document.getElementById('opp_benefits').value = opp.benefits || '';
            document.getElementById('opp_education_level').value = opp.education_level || '';
            document.getElementById('opp_course').value = opp.course || '';
            document.getElementById('opp_certification').value = opp.certification || '';
            document.getElementById('opp_description').value = opp.description || '';
            document.getElementById('opp_age_min').value = opp.age_min || '';
            document.getElementById('opp_age_max').value = opp.age_max || '';
            document.getElementById('opp_required_skills').value = getRequiredSkillNames(opp.required_skills).join(', ');
            const statusSelect = document.getElementById('opp_status');
            statusSelect.value = opp.status;
            if (deadlineIsPastOrMissing(opp.deadline) && statusSelect.value === 'Open') {
                statusSelect.value = 'Closed';
            }

            document.getElementById('opportunityModal').classList.remove('hidden');
        }
    }

    document.getElementById('opp_status').addEventListener('change', function() {
        if (this.value === 'Open' && deadlineIsPastOrMissing(document.getElementById('opp_deadline').value)) {
            this.value = 'Closed';
            document.getElementById('expiredDeadlineModal').classList.remove('hidden');
        }
    });

    document.getElementById('opp_deadline').addEventListener('change', function() {
        const statusSelect = document.getElementById('opp_status');
        if (statusSelect.value === 'Open' && deadlineIsPastOrMissing(this.value)) {
            statusSelect.value = 'Closed';
            document.getElementById('expiredDeadlineModal').classList.remove('hidden');
        }
    });

    document.getElementById('opportunityForm').addEventListener('submit', function(event) {
        const statusSelect = document.getElementById('opp_status');
        if (
            !document.getElementById('statusContainer').classList.contains('hidden')
            && statusSelect.value === 'Open'
            && deadlineIsPastOrMissing(document.getElementById('opp_deadline').value)
        ) {
            event.preventDefault();
            statusSelect.value = 'Closed';
            document.getElementById('expiredDeadlineModal').classList.remove('hidden');
            return;
        }
        const submitBtn = document.getElementById('submitBtn');
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.textContent = 'Saving...';
        }
    });

    function viewOpportunityDetail(id) {
        const opp = opportunitiesData[id];
        if (opp) {
            let html = `
                <div class="space-y-1">
                    <p class="text-xs font-bold text-slate-500 uppercase tracking-wider">Title</p>
                    <p class="font-bold text-slate-900 dark:text-white text-lg sm:text-xl leading-snug break-words">${opp.title}</p>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 sm:gap-4 pt-3 border-t border-slate-100 dark:border-slate-700/50">
                    <div class="bg-slate-50 dark:bg-slate-700/30 p-3 rounded-xl border border-slate-100 dark:border-slate-700/50">
                        <p class="text-xs font-bold text-slate-500 uppercase">Type</p>
                        <p class="text-sm font-semibold text-slate-800 dark:text-slate-200 mt-0.5 break-words">${opp.type}</p>
                    </div>
                    <div class="bg-slate-50 dark:bg-slate-700/30 p-3 rounded-xl border border-slate-100 dark:border-slate-700/50">
                        <p class="text-xs font-bold text-slate-500 uppercase">Status</p>
                        <p class="text-sm font-semibold text-slate-800 dark:text-slate-200 mt-0.5">${opp.status}</p>
                    </div>
                </div>
                <div class="pt-1">
                    <p class="text-xs font-bold text-slate-500 uppercase">Location</p>
                    <p class="text-sm text-slate-700 dark:text-slate-300 mt-0.5 flex items-start gap-1 break-words">
                        <span class="material-symbols-outlined text-base flex-shrink-0 text-slate-400 mt-0.5">location_on</span>
                        <span>${opp.location}</span>
                    </p>
                </div>
            `;
            // Add Posted By if available
            if (opp.provider_name) {
                html += `<div class="pt-1">
                    <p class="text-xs font-bold text-slate-500 uppercase">Posted By</p>
                    <p class="text-sm font-medium text-slate-800 dark:text-slate-200 mt-0.5 break-words">${opp.provider_name}</p>
                </div>`;
            }
            if (opp.employment_type || opp.work_schedule) {
                html += `<div class="grid grid-cols-1 sm:grid-cols-2 gap-3 sm:gap-4 pt-2">
                    <div><p class="text-xs font-bold text-slate-500 uppercase">Employment Type</p><p class="text-sm text-slate-700 dark:text-slate-300 mt-0.5 break-words">${opp.employment_type || 'N/A'}</p></div>
                    <div><p class="text-xs font-bold text-slate-500 uppercase">Work Schedule</p><p class="text-sm text-slate-700 dark:text-slate-300 mt-0.5 break-words">${opp.work_schedule || 'N/A'}</p></div>
                </div>`;
            }
            if (opp.experience_years !== null && opp.experience_years !== '' && opp.experience_years !== undefined) {
                html += `<div class="pt-1"><p class="text-xs font-bold text-slate-500 uppercase">Years of Experience Required</p><p class="text-sm text-slate-700 dark:text-slate-300 mt-0.5 break-words">${opp.experience_years} year(s)</p></div>`;
            } else if (opp.experience_req) {
                html += `<div class="pt-1"><p class="text-xs font-bold text-slate-500 uppercase">Years of Experience Required</p><p class="text-sm text-slate-700 dark:text-slate-300 mt-0.5 break-words">${opp.experience_req}</p></div>`;
            }
            if (opp.education_level) html += `<div class="pt-1"><p class="text-xs font-bold text-slate-500 uppercase">Education Level Required</p><p class="text-sm text-slate-700 dark:text-slate-300 mt-0.5 break-words">${opp.education_level}</p></div>`;
            if (opp.course) html += `<div class="pt-1"><p class="text-xs font-bold text-slate-500 uppercase">Course / Field of Study Required</p><p class="text-sm text-slate-700 dark:text-slate-300 mt-0.5 break-words">${opp.course}</p></div>`;
            if (opp.certification) html += `<div class="pt-1"><p class="text-xs font-bold text-slate-500 uppercase">Certificates / Licenses Required</p><p class="text-sm text-slate-700 dark:text-slate-300 mt-0.5 break-words">${opp.certification}</p></div>`;
            const requiredSkills = getRequiredSkillNames(opp.required_skills);
            if (requiredSkills.length) html += `<div class="pt-1"><p class="text-xs font-bold text-slate-500 uppercase">Required Skills</p><p class="text-sm font-medium text-blue-900 dark:text-blue-400 mt-0.5 break-words">${requiredSkills.map(escapeHtml).join(', ')}</p></div>`;
            if (opp.description) html += `<div class="pt-2"><p class="text-xs font-bold text-slate-500 uppercase mb-1">Job Description</p><div class="text-sm text-slate-700 dark:text-slate-300 bg-slate-50 dark:bg-slate-700/30 p-3.5 rounded-xl border border-slate-100 dark:border-slate-700/50 whitespace-pre-wrap break-words leading-relaxed max-h-48 overflow-y-auto">${opp.description}</div></div>`;
            if (opp.compensation) html += `<div class="pt-1"><p class="text-xs font-bold text-slate-500 uppercase">Compensation</p><p class="text-sm font-bold text-slate-900 dark:text-white mt-0.5 break-words">${opp.compensation}</p></div>`;
            if (opp.provider_type) {
                html += `<div class="pt-1">
                    <p class="text-xs font-bold text-slate-500 uppercase">Provider Type</p>
                    <p class="text-sm text-slate-700 dark:text-slate-300 mt-0.5 break-words">${opp.provider_type}</p>
                </div>`;
            }
            if (opp.duration) {
                html += `<div class="pt-1">
                    <p class="text-xs font-bold text-slate-500 uppercase">Duration</p>
                    <p class="text-sm text-slate-700 dark:text-slate-300 mt-0.5 break-words">${opp.duration}</p>
                </div>`;
            }
            if (opp.modality) {
                html += `<div class="pt-1">
                    <p class="text-xs font-bold text-slate-500 uppercase">Modality</p>
                    <p class="text-sm text-slate-700 dark:text-slate-300 mt-0.5 break-words">${opp.modality}</p>
                </div>`;
            }
            if (opp.training_provider) {
                html += `<div class="pt-1">
                    <p class="text-xs font-bold text-slate-500 uppercase">Training Provider</p>
                    <p class="text-sm text-slate-700 dark:text-slate-300 mt-0.5 break-words">${opp.training_provider}</p>
                </div>`;
            }
            if (opp.certification) {
                html += `<div class="pt-1">
                    <p class="text-xs font-bold text-slate-500 uppercase">Certification</p>
                    <p class="text-sm text-slate-700 dark:text-slate-300 mt-0.5 break-words">${opp.certification}</p>
                </div>`;
            }
            if (opp.age_min !== null || opp.age_max !== null) {
                const min = opp.age_min !== null ? opp.age_min : '';
                const max = opp.age_max !== null ? opp.age_max : '';
                html += `<div class="pt-1">
                    <p class="text-xs font-bold text-slate-500 uppercase">Age Range</p>
                    <p class="text-sm text-slate-700 dark:text-slate-300 mt-0.5">${min}${min && max ? ' - ' : ''}${max} years old</p>
                </div>`;
            }
            if (opp.benefits) html += `<div class="pt-1"><p class="text-xs font-bold text-slate-500 uppercase">Benefits</p><p class="text-sm text-slate-700 dark:text-slate-300 mt-0.5 break-words whitespace-pre-wrap">${opp.benefits}</p></div>`;
            html += `
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 sm:gap-4 pt-4 border-t border-slate-200 dark:border-slate-700">
                    <div class="bg-slate-50 dark:bg-slate-700/30 p-3 rounded-xl border border-slate-100 dark:border-slate-700/50">
                        <p class="text-xs font-bold text-slate-500 uppercase">Slots Available</p>
                        <p class="text-base font-bold text-slate-900 dark:text-white mt-0.5">${opp.total_slots}</p>
                    </div>
                    <div class="bg-slate-50 dark:bg-slate-700/30 p-3 rounded-xl border border-slate-100 dark:border-slate-700/50">
                        <p class="text-xs font-bold text-slate-500 uppercase">Deadline</p>
                        <p class="text-base font-bold text-red-600 dark:text-red-400 mt-0.5">${opp.deadline}</p>
                    </div>
                </div>
            `;
            document.getElementById('detailContent').innerHTML = html;
            document.getElementById('detailModal').classList.remove('hidden');
        }
    }

    function closeModal() {
        document.getElementById('opportunityModal').classList.add('hidden');
    }

    

    function deleteOpportunity(id) {
        document.getElementById('deleteOpportunityId').value = id;
        document.getElementById('deleteModal').classList.remove('hidden');
    }

    function closeDeleteModal() {
        document.getElementById('deleteModal').classList.add('hidden');
    }

    function closeOpportunity(id) {
        document.getElementById('closeOpportunityId').value = id;
        document.getElementById('closeOpportunityModal').classList.remove('hidden');
    }

    function closeCloseModal() {
        document.getElementById('closeOpportunityModal').classList.add('hidden');
    }

</script>
<style>.skeleton-pulse { background: linear-gradient(90deg,#e2e8f0 25%,#f1f5f9 50%,#e2e8f0 75%); background-size: 200% 100%; animation: skeleton-shimmer 1.4s ease-in-out infinite; display: block; } .dark .skeleton-pulse { background: linear-gradient(90deg,#1e293b 25%,#334155 50%,#1e293b 75%); background-size: 200% 100%; } @keyframes skeleton-shimmer{0%{background-position:200% 0}100%{background-position:-200% 0}}</style>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
