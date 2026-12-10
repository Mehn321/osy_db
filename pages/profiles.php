<?php
$pageTitle = 'KK Profiles';
$breadcrumbs = [['label' => 'Home', 'url' => 'dashboard.php'], ['label' => 'Youth Profiles']];
require_once __DIR__ . '/../init.php';

if (!$user->isLoggedIn()) {
    header('Location: login.php');
    exit;
}
requireRole('lydo');
require_once __DIR__ . '/../Classes/Reference.php';
require_once __DIR__ . '/../Classes/Cache.php';
require_once __DIR__ . '/../includes/staff-profile-helpers.php';

$message = '';

// Handle form submissions first so redirect headers work
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Prevent duplicate submissions using server-side form nonce
    if (!consumeFormNonce($_POST['form_nonce'] ?? '')) {
        $message = 'This form has already been submitted or the session expired. Please refresh and try again.';
    } else {
        $osyProfile = new OSYProfile($database);

        if (isset($_POST['create_profile'])) {
            $data = osy_collect_profile_post_data($_POST, [], false);
            $data['profile_type'] = $data['profile_type'] ?? 'OSY';
            $data['status'] = $_POST['status'] ?? 'Active';
            $data['registration_status'] = 'Submitted';
            $data['consent_accepted'] = 1;
            $data['data_privacy_accepted'] = 1;
            $result = $osyProfile->create($data);
            $message = $result['message'];
            if ($result['success']) {
                header('Location: profiles.php');
                exit;
            }
        } elseif (isset($_POST['update_profile'])) {
            $profileId = (int) ($_POST['profile_id'] ?? 0);
            $existingProfile = $profileId > 0 ? ($osyProfile->getById($profileId) ?? []) : [];
            $data = osy_collect_profile_post_data($_POST, $existingProfile, true);
            $result = $osyProfile->update($profileId, $data);
            $message = $result['message'];
            if ($result['success']) {
                header('Location: profiles.php');
                exit;
            }
        } elseif (isset($_POST['delete_profile'])) {
            $message = 'Profiles can no longer be deleted. Deactivate the profile instead.';
        }
    }
}

// Keep the LYDO directory filters for visits that do not include a query string.
$filterDefaults = [
    'profile_type' => 'All Types',
    'barangay' => 'All Barangays',
    'gender' => 'All Genders',
    'education' => 'Any Level',
    'status' => 'All Status',
    'youth_classification' => 'All Classifications',
    'work_status' => 'All Work Status',
    'youth_age_group' => 'All Age Groups',
    'profile_visibility' => 'active',
    'search' => '',
];
$filters = $filterDefaults;
if (is_array($_SESSION['lydo_profiles_filters'] ?? null)) {
    foreach ($filterDefaults as $key => $value) {
        if (isset($_SESSION['lydo_profiles_filters'][$key]) && is_string($_SESSION['lydo_profiles_filters'][$key])) {
            $filters[$key] = $_SESSION['lydo_profiles_filters'][$key];
        }
    }
}
foreach ($filterDefaults as $key => $value) {
    if (isset($_GET[$key]) && is_string($_GET[$key])) {
        $filters[$key] = $_GET[$key];
    }
}
if (!in_array($filters['profile_visibility'], ['active', 'deactivated', 'both'], true)) {
    $filters['profile_visibility'] = 'active';
}
$_SESSION['lydo_profiles_filters'] = $filters;

// Reference data for filter dropdowns (fast, cached separately)
$reference = new Reference($database);
$cache = new Cache(300); // Reference data cached 5 min

$govtIdTypes = $cache->remember('ref_govt_id_types_v2', fn() => $reference->getGovtIdTypes(), 300);
$barangays   = $cache->remember('ref_barangays',     fn() => $reference->getByCategory('barangay'),     300);
$eduLevels   = $cache->remember('ref_edu_levels_v2',    fn() => $reference->getEducationLevels(), 300);
$reasons     = $cache->remember('ref_reasons',       fn() => $reference->getByCategory('reason'),       300);

// NOTE: Heavy $profiles and $totalFiltered queries removed — now fetched via AJAX
require_once __DIR__ . '/../includes/header.php';
?>

<!-- Page Header -->

<div class="flex flex-col md:flex-row md:items-end justify-between gap-4 mb-8">
    <div>
        <nav class="flex items-center gap-2 text-xs font-medium text-slate-600 mb-2">
            <span>Directory</span>
            <span class="material-symbols-outlined text-[14px]">chevron_right</span>
            <span class="text-blue-900 font-semibold">KK Profiles</span>
        </nav>
        <h2 class="text-3xl font-extrabold text-slate-900 tracking-tight">KK Profile Management</h2>
        <p class="text-slate-600 mt-1">Manage and track all youth profiles (15-30) in your jurisdiction.</p>
    </div>
</div>

<?php if ($message): ?>
    <div class="mb-6 p-4 <?php echo strpos($message, 'successfully') !== false ? 'bg-green-50 border border-green-200' : 'bg-red-50 border border-red-200'; ?> rounded-xl">
        <p class="<?php echo strpos($message, 'successfully') !== false ? 'text-green-800' : 'text-red-800'; ?>"><?php echo htmlspecialchars($message); ?></p>
    </div>
<?php endif; ?>

<!-- Filters -->
<form method="GET" id="filterForm" class="bg-white dark:bg-slate-800 p-5 rounded-2xl border border-slate-200 dark:border-slate-700 shadow-sm space-y-4 mb-8">
    <div class="relative mb-2">
        <span class="material-symbols-outlined absolute left-4 top-1/2 -translate-y-1/2 text-slate-400">search</span>
        <input type="text" name="search" id="filter_search" value="<?php echo htmlspecialchars($filters['search']); ?>" placeholder="Search profiles by name or email..." class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 pl-12 pr-4 text-sm focus:ring-2 focus:ring-blue-900 transition-all text-slate-900 dark:text-white" />
    </div>
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-4">
        <div>
            <label class="text-xs font-bold text-slate-600 dark:text-slate-400 uppercase pl-1">Profile Type</label>
            <select name="profile_type" id="filter_type" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-2.5 pl-4 pr-4 text-sm mt-1.5 text-slate-900 dark:text-white focus:ring-2 focus:ring-blue-900">
                <option value="All Types" <?php echo $filters['profile_type'] === 'All Types' ? 'selected' : ''; ?>>All Types</option>
                <option value="OSY" <?php echo $filters['profile_type'] === 'OSY' ? 'selected' : ''; ?>>OSY</option>
                <option value="Regular" <?php echo $filters['profile_type'] === 'Regular' ? 'selected' : ''; ?>>Regular</option>
            </select>
        </div>
        <div>
            <label class="text-xs font-bold text-slate-600 dark:text-slate-400 uppercase pl-1">Barangay</label>
            <select name="barangay" id="filter_barangay" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-2.5 pl-4 pr-4 text-sm mt-1.5 text-slate-900 dark:text-white focus:ring-2 focus:ring-blue-900">
                <option value="All Barangays" <?php echo $filters['barangay'] === 'All Barangays' ? 'selected' : ''; ?>>All Barangays</option>
                <?php foreach ($barangays as $b): ?>
                    <option value="<?php echo htmlspecialchars($b); ?>" <?php echo $filters['barangay'] === $b ? 'selected' : ''; ?>><?php echo htmlspecialchars($b); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="text-xs font-bold text-slate-600 dark:text-slate-400 uppercase pl-1">Sex</label>
            <select name="gender" id="filter_gender" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-2.5 pl-4 pr-4 text-sm mt-1.5 text-slate-900 dark:text-white focus:ring-2 focus:ring-blue-900">
                <option value="All Genders" <?php echo $filters['gender'] === 'All Genders' ? 'selected' : ''; ?>>All Sex</option>
                <?php foreach (Location::genders() as $gOpt): ?>
                    <option value="<?php echo htmlspecialchars($gOpt); ?>" <?php echo $filters['gender'] === $gOpt ? 'selected' : ''; ?>><?php echo htmlspecialchars($gOpt); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="text-xs font-bold text-slate-600 dark:text-slate-400 uppercase pl-1">Educational Attainment</label>
            <select name="education" id="filter_education" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-2.5 pl-4 pr-4 text-sm mt-1.5 text-slate-900 dark:text-white focus:ring-2 focus:ring-blue-900">
                <option value="Any Level" <?php echo $filters['education'] === 'Any Level' ? 'selected' : ''; ?>>Any Level</option>
                <?php foreach ($eduLevels as $e): ?>
                    <option value="<?php echo htmlspecialchars($e); ?>" <?php echo $filters['education'] === $e ? 'selected' : ''; ?>><?php echo htmlspecialchars($e); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="text-xs font-bold text-slate-600 dark:text-slate-400 uppercase pl-1">Youth Status</label>
            <select name="status" id="filter_status" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-2.5 pl-4 pr-4 text-sm mt-1.5 text-slate-900 dark:text-white focus:ring-2 focus:ring-blue-900">
                <option value="All Status" <?php echo $filters['status'] === 'All Status' ? 'selected' : ''; ?>>All Status</option>
                <option value="Pending" <?php echo $filters['status'] === 'Pending' ? 'selected' : ''; ?>>Pending</option>
                <option value="Active" <?php echo $filters['status'] === 'Active' ? 'selected' : ''; ?>>Active</option>
                <option value="Employed" <?php echo $filters['status'] === 'Employed' ? 'selected' : ''; ?>>Employed</option>
                <option value="In Training" <?php echo $filters['status'] === 'In Training' ? 'selected' : ''; ?>>In Training</option>
            </select>
        </div>
        <div>
            <label class="text-xs font-bold text-slate-600 dark:text-slate-400 uppercase pl-1">Profile Visibility</label>
            <select name="profile_visibility" id="filter_visibility" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-2.5 pl-4 pr-4 text-sm mt-1.5 text-slate-900 dark:text-white focus:ring-2 focus:ring-blue-900">
                <option value="active" <?php echo $filters['profile_visibility'] === 'active' ? 'selected' : ''; ?>>Active</option>
                <option value="deactivated" <?php echo $filters['profile_visibility'] === 'deactivated' ? 'selected' : ''; ?>>Deactivated</option>
                <option value="both" <?php echo $filters['profile_visibility'] === 'both' ? 'selected' : ''; ?>>Both</option>
            </select>
        </div>
    </div>
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 pt-2 border-t border-slate-100 dark:border-slate-700">
        <div>
            <label class="text-xs font-bold text-slate-600 dark:text-slate-400 uppercase pl-1">Youth Classification</label>
            <select name="youth_classification" id="filter_classification" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-2.5 pl-4 pr-4 text-sm mt-1.5 text-slate-900 dark:text-white focus:ring-2 focus:ring-blue-900">
                <option value="All Classifications" <?php echo $filters['youth_classification'] === 'All Classifications' ? 'selected' : ''; ?>>All Classifications</option>
                <?php foreach (Location::youthClassifications() as $ycOpt): ?>
                    <option value="<?php echo htmlspecialchars($ycOpt); ?>" <?php echo $filters['youth_classification'] === $ycOpt ? 'selected' : ''; ?>><?php echo htmlspecialchars($ycOpt); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="text-xs font-bold text-slate-600 dark:text-slate-400 uppercase pl-1">Work Status</label>
            <select name="work_status" id="filter_work_status" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-2.5 pl-4 pr-4 text-sm mt-1.5 text-slate-900 dark:text-white focus:ring-2 focus:ring-blue-900">
                <option value="All Work Status" <?php echo $filters['work_status'] === 'All Work Status' ? 'selected' : ''; ?>>All Work Status</option>
                <?php foreach (Location::workStatuses() as $wsOpt): ?>
                    <option value="<?php echo htmlspecialchars($wsOpt); ?>" <?php echo $filters['work_status'] === $wsOpt ? 'selected' : ''; ?>><?php echo htmlspecialchars($wsOpt); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="text-xs font-bold text-slate-600 dark:text-slate-400 uppercase pl-1">Youth Age Group</label>
            <select name="youth_age_group" id="filter_age_group" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-2.5 pl-4 pr-4 text-sm mt-1.5 text-slate-900 dark:text-white focus:ring-2 focus:ring-blue-900">
                <option value="All Age Groups" <?php echo $filters['youth_age_group'] === 'All Age Groups' ? 'selected' : ''; ?>>All Age Groups</option>
                <option value="Child Youth (15-17 yrs old)" <?php echo $filters['youth_age_group'] === 'Child Youth (15-17 yrs old)' ? 'selected' : ''; ?>>Child Youth (15-17 yrs old)</option>
                <option value="Core Youth (18-24 yrs old)" <?php echo $filters['youth_age_group'] === 'Core Youth (18-24 yrs old)' ? 'selected' : ''; ?>>Core Youth (18-24 yrs old)</option>
                <option value="Young Adult (25-30 yrs old)" <?php echo $filters['youth_age_group'] === 'Young Adult (25-30 yrs old)' ? 'selected' : ''; ?>>Young Adult (25-30 yrs old)</option>
            </select>
        </div>
    </div>
    <input type="submit" class="hidden" />
</form>

<!-- Profiles Table -->
<div class="bg-white dark:bg-slate-800 rounded-2xl shadow-sm border border-slate-200 dark:border-slate-700 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="profile-directory-table responsive-table w-full text-left border-collapse">
            <thead>
                <tr class="bg-slate-100 dark:bg-slate-700">
                    <th class="px-6 py-4 text-xs font-bold text-slate-600 dark:text-slate-300 uppercase">Profile</th>
                    <th class="px-6 py-4 text-xs font-bold text-slate-600 dark:text-slate-300 uppercase">Full Name</th>
                    <th class="px-6 py-4 text-xs font-bold text-slate-600 dark:text-slate-300 uppercase">Type</th>
                    <th class="px-6 py-4 text-xs font-bold text-slate-600 dark:text-slate-300 uppercase">Age</th>
                    <th class="px-6 py-4 text-xs font-bold text-slate-600 dark:text-slate-300 uppercase">Barangay</th>
                    <th class="px-6 py-4 text-xs font-bold text-slate-600 dark:text-slate-300 uppercase">Skill</th>
                    <th class="px-6 py-4 text-xs font-bold text-slate-600 dark:text-slate-300 uppercase">Status</th>
                    <th class="px-6 py-4 text-xs font-bold text-slate-600 dark:text-slate-300 uppercase">Actions</th>
                </tr>
            </thead>
            <tbody id="profilesTableBody" class="divide-y divide-slate-200 dark:divide-slate-700">
                <!-- Skeleton rows -->
                <?php for ($i = 0; $i < 8; $i++): ?>
                <tr class="skeleton-row">
                    <td class="px-6 py-4"><div class="w-10 h-10 rounded-full skeleton-pulse"></div></td>
                    <td class="px-6 py-4"><div class="skeleton-pulse h-4 w-32 rounded mb-1"></div><div class="skeleton-pulse h-3 w-24 rounded"></div></td>
                    <td class="px-6 py-4"><div class="skeleton-pulse h-5 w-14 rounded-md"></div></td>
                    <td class="px-6 py-4"><div class="skeleton-pulse h-4 w-8 rounded"></div></td>
                    <td class="px-6 py-4"><div class="skeleton-pulse h-4 w-20 rounded"></div></td>
                    <td class="px-6 py-4"><div class="skeleton-pulse h-5 w-20 rounded-md"></div></td>
                    <td class="px-6 py-4"><div class="skeleton-pulse h-6 w-16 rounded-full"></div></td>
                    <td class="px-6 py-4"><div class="skeleton-pulse h-8 w-20 rounded-lg"></div></td>
                </tr>
                <?php endfor; ?>
            </tbody>
        </table>
    </div>

    <!-- Pagination & count -->
    <div class="px-6 py-4 bg-slate-100 dark:bg-slate-700 flex flex-col md:flex-row items-center justify-between gap-4">
        <span id="profilesCount" class="text-sm text-slate-600 dark:text-slate-400">
            <span class="skeleton-pulse inline-block h-4 w-40 rounded align-middle"></span>
        </span>
        <div id="profilesPagination" class="flex gap-2"></div>
    </div>
</div>

<!-- Loading indicator at bottom -->
<div id="profilesLoading" class="flex items-center justify-center gap-2 mt-4 text-sm text-slate-500 dark:text-slate-400">
    <span class="material-symbols-outlined text-base animate-spin">refresh</span> Loading profiles…
</div>

<!-- Youth Profile Detail Modal -->
<div id="lydoProfileModal" class="fixed inset-0 z-50 hidden items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="lydoProfileModalTitle">
    <div class="absolute inset-0 bg-black/60 backdrop-blur-sm" onclick="closeLydoProfileModal()"></div>
    <div class="relative z-10 flex max-h-[90vh] w-full max-w-4xl flex-col overflow-y-auto rounded-2xl border border-slate-200 bg-white shadow-2xl dark:border-slate-700 dark:bg-slate-800">
        <div class="sticky top-0 z-10 flex items-center justify-between gap-4 border-b border-slate-200 bg-slate-50 px-6 py-4 dark:border-slate-700 dark:bg-slate-800/95">
            <div class="flex items-center gap-3">
                <span class="material-symbols-outlined text-2xl text-blue-700 dark:text-blue-400">person</span>
                <div>
                    <h2 id="lydoProfileModalTitle" class="text-lg font-extrabold text-slate-900 dark:text-white"></h2>
                    <p id="lydoProfileModalSubtitle" class="text-xs text-slate-500 dark:text-slate-400"></p>
                </div>
            </div>
            <div class="flex items-center gap-2">
                <a id="lydoProfileFullLink" href="#" class="hidden rounded-lg bg-blue-900 px-3 py-1.5 text-xs font-bold text-white hover:bg-blue-800 transition-colors sm:inline-flex items-center gap-1">
                    <span class="material-symbols-outlined text-xs">open_in_new</span> Full Profile
                </a>
                <button type="button" onclick="closeLydoProfileModal()" class="rounded-lg p-2 text-slate-500 hover:bg-slate-200 dark:hover:bg-slate-700" aria-label="Close profile details">
                    <span class="material-symbols-outlined">close</span>
                </button>
            </div>
        </div>

        <div id="lydoProfileModalLoading" class="flex flex-col items-center justify-center gap-4 p-10">
            <div class="h-10 w-10 animate-spin rounded-full border-4 border-blue-200 border-t-blue-700"></div>
            <p class="text-sm text-slate-500">Loading profile...</p>
        </div>

        <div id="lydoProfileModalError" class="hidden p-10 text-center">
            <span class="material-symbols-outlined mb-3 block text-4xl text-rose-400">error</span>
            <p class="font-medium text-slate-600 dark:text-slate-300">Failed to load profile details.</p>
        </div>

        <div id="lydoProfileModalContent" class="hidden p-6 space-y-6">
            <div class="flex items-start gap-5">
                <div id="lydoProfilePhoto" class="flex h-20 w-20 shrink-0 items-center justify-center overflow-hidden rounded-full bg-slate-100 text-2xl font-bold uppercase text-slate-400 dark:bg-slate-700"></div>
                <div class="min-w-0 flex-1">
                    <h3 id="lydoProfileName" class="break-words text-2xl font-extrabold text-slate-900 dark:text-white"></h3>
                    <div class="mt-1 flex flex-wrap items-center gap-2">
                        <span id="lydoProfileType" class="rounded px-2 py-0.5 text-[10px] font-black uppercase tracking-widest"></span>
                        <span id="lydoProfileVerification" class="rounded-full px-2 py-0.5 text-xs font-bold"></span>
                    </div>
                    <p id="lydoProfileAgeSex" class="mt-1 text-sm text-slate-500 dark:text-slate-400"></p>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-4 text-sm sm:grid-cols-2">
                <section class="space-y-3 rounded-xl bg-slate-50 p-4 dark:bg-slate-700/40">
                    <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Personal Information</p>
                    <div><span class="text-slate-500 dark:text-slate-400">Date of Birth:</span> <span id="lydoProfileDob" class="font-semibold text-slate-900 dark:text-white"></span></div>
                    <div><span class="text-slate-500 dark:text-slate-400">Civil Status:</span> <span id="lydoProfileCivil" class="font-semibold text-slate-900 dark:text-white"></span></div>
                    <div><span class="text-slate-500 dark:text-slate-400">Email:</span> <span id="lydoProfileEmail" class="break-all font-semibold text-slate-900 dark:text-white"></span></div>
                    <div><span class="text-slate-500 dark:text-slate-400">Phone:</span> <span id="lydoProfilePhone" class="font-semibold text-slate-900 dark:text-white"></span></div>
                </section>
                <section class="space-y-3 rounded-xl bg-slate-50 p-4 dark:bg-slate-700/40">
                    <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Address</p>
                    <div><span class="text-slate-500 dark:text-slate-400">Region:</span> <span id="lydoProfileRegion" class="font-semibold text-slate-900 dark:text-white"></span></div>
                    <div><span class="text-slate-500 dark:text-slate-400">Purok:</span> <span id="lydoProfilePurok" class="font-semibold text-slate-900 dark:text-white"></span></div>
                    <div><span class="text-slate-500 dark:text-slate-400">Barangay:</span> <span id="lydoProfileBarangay" class="font-semibold text-slate-900 dark:text-white"></span></div>
                    <div><span class="text-slate-500 dark:text-slate-400">Municipality:</span> <span id="lydoProfileMunicipality" class="font-semibold text-slate-900 dark:text-white"></span></div>
                    <div><span class="text-slate-500 dark:text-slate-400">Province:</span> <span id="lydoProfileProvince" class="font-semibold text-slate-900 dark:text-white"></span></div>
                </section>
                <section class="space-y-3 rounded-xl bg-slate-50 p-4 dark:bg-slate-700/40">
                    <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Education and Employment</p>
                    <div><span class="text-slate-500 dark:text-slate-400">Education:</span> <span id="lydoProfileEducation" class="font-semibold text-slate-900 dark:text-white"></span></div>
                    <div><span class="text-slate-500 dark:text-slate-400">Course:</span> <span id="lydoProfileCourse" class="font-semibold text-slate-900 dark:text-white"></span></div>
                    <div><span class="text-slate-500 dark:text-slate-400">Experience:</span> <span id="lydoProfileExperience" class="font-semibold text-slate-900 dark:text-white"></span></div>
                    <div><span class="text-slate-500 dark:text-slate-400">Occupation:</span> <span id="lydoProfileOccupation" class="font-semibold text-slate-900 dark:text-white"></span></div>
                    <div><span class="text-slate-500 dark:text-slate-400">Work Status:</span> <span id="lydoProfileWorkStatus" class="font-semibold text-slate-900 dark:text-white"></span></div>
                    <div><span class="text-slate-500 dark:text-slate-400">Engagement:</span> <span id="lydoProfileEngagement" class="font-semibold text-slate-900 dark:text-white"></span></div>
                    <div><span class="text-slate-500 dark:text-slate-400">Primary Skill:</span> <span id="lydoProfileSkill" class="font-semibold text-blue-700 dark:text-blue-400"></span></div>
                </section>
                <section class="space-y-3 rounded-xl bg-slate-50 p-4 dark:bg-slate-700/40">
                    <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Profile Status</p>
                    <div><span class="text-slate-500 dark:text-slate-400">Youth Status:</span> <span id="lydoProfileStatus" class="font-semibold text-slate-900 dark:text-white"></span></div>
                    <div><span class="text-slate-500 dark:text-slate-400">Registration:</span> <span id="lydoProfileRegistration" class="font-semibold text-slate-900 dark:text-white"></span></div>
                    <div><span class="text-slate-500 dark:text-slate-400">Verification:</span> <span id="lydoProfileVerif" class="font-semibold text-slate-900 dark:text-white"></span></div>
                    <div><span class="text-slate-500 dark:text-slate-400">ID Type:</span> <span id="lydoProfileGovtId" class="font-semibold text-slate-900 dark:text-white"></span></div>
                    <div><span class="text-slate-500 dark:text-slate-400">Registered:</span> <span id="lydoProfileRegistered" class="font-semibold text-slate-900 dark:text-white"></span></div>
                </section>
            </div>

            <section class="space-y-3 rounded-xl bg-slate-50 p-4 text-sm dark:bg-slate-700/40">
                <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400">KK Survey Demographics (Annex 3)</p>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div><span class="text-slate-500 dark:text-slate-400">Youth Age Group:</span> <span id="lydoProfileAgeGroup" class="font-semibold text-slate-900 dark:text-white"></span></div>
                    <div><span class="text-slate-500 dark:text-slate-400">Youth Classification:</span> <span id="lydoProfileClassification" class="font-semibold text-slate-900 dark:text-white"></span></div>
                    <div id="lydoProfileNeedsWrap" class="hidden sm:col-span-2"><span class="text-slate-500 dark:text-slate-400">Specific Needs:</span> <span id="lydoProfileNeeds" class="font-semibold text-amber-700 dark:text-amber-300"></span></div>
                    <div><span class="text-slate-500 dark:text-slate-400">Registered SK Voter:</span> <span id="lydoProfileSkVoter" class="font-semibold text-slate-900 dark:text-white"></span></div>
                    <div><span class="text-slate-500 dark:text-slate-400">Registered National Voter:</span> <span id="lydoProfileNationalVoter" class="font-semibold text-slate-900 dark:text-white"></span></div>
                    <div><span class="text-slate-500 dark:text-slate-400">Voted Last SK Election:</span> <span id="lydoProfileVotedSk" class="font-semibold text-slate-900 dark:text-white"></span></div>
                    <div><span class="text-slate-500 dark:text-slate-400">Attended KK Assembly:</span> <span id="lydoProfileAssembly" class="font-semibold text-slate-900 dark:text-white"></span></div>
                </div>
            </section>

            <div id="lydoProfileDeactivationWrap" class="hidden rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-700 dark:bg-slate-900/30">
                <p class="mb-1 text-[10px] font-bold uppercase tracking-widest text-slate-400">Deactivation Reason</p>
                <p id="lydoProfileDeactivation" class="text-sm text-slate-900 dark:text-white"></p>
            </div>
            <div id="lydoProfileReasonWrap" class="hidden rounded-xl border border-amber-200 bg-amber-50 p-4 dark:border-amber-800 dark:bg-amber-900/20">
                <p class="mb-1 text-[10px] font-bold uppercase tracking-widest text-amber-600 dark:text-amber-400">Reason Not in School</p>
                <p id="lydoProfileReason" class="text-sm text-slate-900 dark:text-white"></p>
            </div>
            <div id="lydoProfileSkillsWrap" class="hidden rounded-xl bg-slate-50 p-4 dark:bg-slate-700/40">
                <p class="mb-1 text-[10px] font-bold uppercase tracking-widest text-slate-400">Additional Skills</p>
                <p id="lydoProfileSkills" class="text-sm text-slate-900 dark:text-white"></p>
            </div>
            <div id="lydoProfileCertificatesWrap" class="hidden rounded-xl bg-slate-50 p-4 dark:bg-slate-700/40">
                <p class="mb-1 text-[10px] font-bold uppercase tracking-widest text-slate-400">Certifications</p>
                <p id="lydoProfileCertificates" class="text-sm text-slate-900 dark:text-white"></p>
            </div>
            <div id="lydoProfileInterestsWrap" class="hidden rounded-xl bg-slate-50 p-4 dark:bg-slate-700/40">
                <p class="mb-1 text-[10px] font-bold uppercase tracking-widest text-slate-400">Interests</p>
                <p id="lydoProfileInterests" class="text-sm text-slate-900 dark:text-white"></p>
            </div>
            <div class="rounded-xl bg-slate-50 p-4 dark:bg-slate-700/40">
                <p class="mb-2 text-[10px] font-bold uppercase tracking-widest text-slate-400">Uploaded Documents</p>
                <div id="lydoProfileDocs" class="flex flex-wrap gap-2 text-xs"></div>
            </div>
        </div>
    </div>
</div>

<!-- Create/Edit Profile Modal -->
<div id="profileModal" class="fixed inset-0 bg-black bg-opacity-50 hidden z-50">
    <div class="flex items-center justify-center min-h-screen p-4">
        <div class="bg-white dark:bg-slate-800 rounded-2xl max-w-2xl w-full max-h-[90vh] overflow-y-auto">
            <div class="p-6 border-b border-slate-200 dark:border-slate-700">
                <h3 id="modalTitle" class="text-xl font-bold text-slate-900 dark:text-white">Add New Profile</h3>
            </div>
            <form id="profileForm" method="POST" class="p-6 space-y-4">
                <input type="hidden" name="form_nonce" value="<?php echo htmlspecialchars(getFormNonce()); ?>">
                <input type="hidden" id="profileId" name="profile_id">
                <input type="hidden" id="isUpdate" name="update_profile" value="0">

                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                    <div>
                        <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">First Name</label>
                        <input type="text" name="first_name" id="first_name" required class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white">
                    </div>
                    <div>
                        <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Middle Name</label>
                        <input type="text" name="middle_name" id="middle_name" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white">
                    </div>
                    <div>
                        <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Last Name</label>
                        <input type="text" name="last_name" id="last_name" required class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white">
                    </div>
                    <div>
                        <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Suffix</label>
                        <select name="suffix" id="suffix" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white">
                            <option value="">None</option>
                            <?php foreach (Location::suffixes() as $suffixOption): ?>
                                <option value="<?php echo htmlspecialchars($suffixOption); ?>"><?php echo htmlspecialchars($suffixOption); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Email</label>
                        <input type="email" name="email" id="email" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white">
                    </div>
                    <div>
                        <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Phone</label>
                        <input type="tel" name="phone" id="phone" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white">
                    </div>
                </div>

                <div class="grid grid-cols-3 gap-4">
                    <div>
                        <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Date of Birth</label>
                        <input type="date" name="date_of_birth" id="date_of_birth" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white">
                    </div>
                    <div>
                        <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Age</label>
                        <input type="number" name="age" id="age" min="10" max="99" required class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white">
                    </div>
                    <div>
                        <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Sex</label>
                        <select name="gender" id="gender" required class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white">
                            <option value="">Select</option>
                            <option value="Male">Male</option>
                            <option value="Female">Female</option>
                            <option value="Other">Other</option>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Civil Status</label>
                        <select name="civil_status" id="civil_status" required class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white">
                            <?php foreach (Location::civilStatuses() as $csOpt): ?>
                                <option value="<?php echo htmlspecialchars($csOpt); ?>"><?php echo htmlspecialchars($csOpt); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Work Status (KK Survey)</label>
                        <select name="work_status" id="work_status" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white">
                            <option value="">Select work status</option>
                            <?php foreach (Location::workStatuses() as $wsOpt): ?>
                                <option value="<?php echo htmlspecialchars($wsOpt); ?>"><?php echo htmlspecialchars($wsOpt); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-4">
                    <?php
                    $selectedRegion = Location::DEFAULT_REGION;
                    $selectedProvince = Location::DEFAULT_PROVINCE;
                    $selectedMunicipality = Location::DEFAULT_MUNICIPALITY;
                    $selectedBarangay = '';
                    $selectedPurok = '';
                    $inputClass = 'w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white';
                    $labelClass = 'text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block';
                    $fieldPrefix = 'modal_';
                    $purokRequired = true;
                    $lockBarangay = null;
                    require __DIR__ . '/../includes/location-fields.php';
                    ?>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Govt ID Type</label>
                        <select name="govt_id_type" id="govt_id_type" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white">
                            <option value="">None</option>
                            <?php foreach ($govtIdTypes as $idType): ?>
                                <option value="<?php echo htmlspecialchars($idType); ?>"><?php echo htmlspecialchars($idType); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Govt ID Number</label>
                        <input type="text" name="govt_id_number" id="govt_id_number" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white">
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Educational Attainment</label>
                        <select name="education_level" id="education_level" required class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white">
                            <option value="">Select educational attainment</option>
                            <?php foreach ($eduLevels as $lvl): ?>
                                <option value="<?php echo htmlspecialchars($lvl); ?>"><?php echo htmlspecialchars($lvl); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Course / Field of Study</label>
                        <input type="text" name="course" id="course" maxlength="255" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white" placeholder="e.g., Information Technology">
                    </div>
                    <div>
                        <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Years of Experience</label>
                        <input type="number" name="experience_years" id="experience_years" min="0" step="1" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white">
                    </div>
                    <div>
                        <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Occupation</label>
                        <input type="text" name="occupation" id="occupation" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white" placeholder="e.g., Farmer, Student, Vendor">
                    </div>
                    <div>
                        <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Primary Skill</label>
                        <input type="text" name="primary_skill" id="primary_skill" required class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white">
                    </div>
                    <div>
                        <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Youth Classification</label>
                        <select name="youth_classification" id="youth_classification" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white">
                            <option value="">Select classification</option>
                            <?php foreach (Location::youthClassifications() as $ycOpt): ?>
                                <option value="<?php echo htmlspecialchars($ycOpt); ?>"><?php echo htmlspecialchars($ycOpt); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Additional Skills</label>
                        <textarea name="skills" id="skills" rows="2" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white"></textarea>
                    </div>
                    <div>
                        <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Certifications</label>
                        <textarea name="certificates" id="certificates" rows="2" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white"></textarea>
                    </div>
                </div>

                <div>
                    <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Interests</label>
                    <textarea name="interests" id="interests" rows="2" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white"></textarea>
                </div>

                <div>
                    <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Reason Not in School</label>
                    <input type="text" name="reason_for_not_in_school" id="reason_for_not_in_school" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white">
                </div>

                <div id="statusContainer" class="grid grid-cols-1 gap-4">
                    <div>
                        <label class="text-sm font-bold text-slate-700 dark:text-slate-300 mb-2 block">Engagement Status</label>
                        <select name="engagement_status" id="engagement_status" class="w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white">
                            <option value="">Select Status</option>
                            <?php foreach (Location::engagementStatuses() as $engOpt): ?>
                                <option value="<?php echo htmlspecialchars($engOpt); ?>"><?php echo htmlspecialchars($engOpt); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="flex justify-end gap-3 pt-4">
                    <button type="button" onclick="closeModal()" class="px-6 py-3 bg-slate-100 dark:bg-slate-700 text-slate-700 dark:text-slate-300 rounded-xl font-bold text-sm hover:bg-slate-200 dark:hover:bg-slate-600">
                        Cancel
                    </button>
                    <button type="submit" id="submitBtn" class="px-6 py-3 bg-blue-900 text-white rounded-xl font-bold text-sm hover:bg-blue-800">
                        Add Profile
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../includes/profile-deactivation-modal.php'; ?>

<script>
    function closeLydoProfileModal() {
        document.getElementById('lydoProfileModal').classList.add('hidden');
        document.getElementById('lydoProfileModal').classList.remove('flex');
        document.body.classList.remove('overflow-hidden');
    }

    function openLydoProfileModal(id) {
        const modal = document.getElementById('lydoProfileModal');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        document.body.classList.add('overflow-hidden');
        document.getElementById('lydoProfileModalLoading').classList.remove('hidden');
        document.getElementById('lydoProfileModalContent').classList.add('hidden');
        document.getElementById('lydoProfileModalError').classList.add('hidden');

        fetch('../api/get_profile_detail.php?id=' + encodeURIComponent(id))
            .then(response => response.json())
            .then(data => {
                document.getElementById('lydoProfileModalLoading').classList.add('hidden');
                if (!data.success || !data.profile) {
                    document.getElementById('lydoProfileModalError').classList.remove('hidden');
                    return;
                }

                const p = data.profile;
                const value = val => val !== null && val !== undefined && String(val).trim() ? String(val).trim() : '—';
                const dateValue = val => {
                    if (!val) return '—';
                    const date = new Date(val);
                    return Number.isNaN(date.getTime()) ? String(val) : date.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
                };
                let fullName = [p.first_name, p.middle_name, p.last_name, p.suffix].filter(v => v && String(v).trim()).join(' ').trim();

                const fullLink = document.getElementById('lydoProfileFullLink');
                if (fullLink) {
                    fullLink.href = 'profile-detail.php?id=' + encodeURIComponent(p.id);
                    fullLink.classList.remove('hidden');
                }
                document.getElementById('lydoProfileModalTitle').textContent = fullName;
                document.getElementById('lydoProfileModalSubtitle').textContent = value(p.profile_type) + ' · ' + value(p.barangay);
                document.getElementById('lydoProfileName').textContent = fullName;
                document.getElementById('lydoProfileType').textContent = value(p.profile_type);
                document.getElementById('lydoProfileType').className = 'rounded px-2 py-0.5 text-[10px] font-black uppercase tracking-widest ' + (p.profile_type === 'OSY' ? 'bg-orange-100 text-orange-700' : 'bg-blue-100 text-blue-700');

                const verification = value(p.verification_status);
                const verificationEl = document.getElementById('lydoProfileVerification');
                verificationEl.textContent = verification;
                verificationEl.className = 'rounded-full px-2 py-0.5 text-xs font-bold ' +
                    (verification === 'Verified' ? 'bg-emerald-100 text-emerald-700' :
                    verification === 'Action Required' ? 'bg-rose-100 text-rose-700' :
                    verification === 'Pending' ? 'bg-amber-100 text-amber-700' : 'bg-slate-100 text-slate-600');

                document.getElementById('lydoProfileAgeSex').textContent = value(p.age) + ' yrs old · ' + value(p.gender);
                document.getElementById('lydoProfileDob').textContent = dateValue(p.date_of_birth);
                document.getElementById('lydoProfileCivil').textContent = value(p.civil_status);
                document.getElementById('lydoProfileEmail').textContent = value(p.email);
                document.getElementById('lydoProfilePhone').textContent = value(p.phone);
                document.getElementById('lydoProfileRegion').textContent = value(p.region);
                document.getElementById('lydoProfilePurok').textContent = value(p.purok || p.address);
                document.getElementById('lydoProfileBarangay').textContent = value(p.barangay);
                document.getElementById('lydoProfileMunicipality').textContent = value(p.municipality);
                document.getElementById('lydoProfileProvince').textContent = value(p.province);
                document.getElementById('lydoProfileEducation').textContent = value(p.education_level);
                document.getElementById('lydoProfileCourse').textContent = value(p.course);
                document.getElementById('lydoProfileExperience').textContent =
                    (p.experience_years !== null && p.experience_years !== undefined && p.experience_years !== '')
                        ? p.experience_years + ' yr(s)'
                        : '—';
                document.getElementById('lydoProfileOccupation').textContent = value(p.occupation);
                document.getElementById('lydoProfileWorkStatus').textContent = value(p.work_status);
                document.getElementById('lydoProfileEngagement').textContent = value(p.engagement_status);
                document.getElementById('lydoProfileSkill').textContent = value(p.primary_skill);
                document.getElementById('lydoProfileStatus').textContent = value(p.display_status || p.status);
                document.getElementById('lydoProfileRegistration').textContent = value(p.registration_status);
                document.getElementById('lydoProfileVerif').textContent = value(p.verification_status);
                document.getElementById('lydoProfileGovtId').textContent = value(p.govt_id_type);
                document.getElementById('lydoProfileRegistered').textContent = dateValue(p.created_at);

                document.getElementById('lydoProfileAgeGroup').textContent = value(p.youth_age_group);
                document.getElementById('lydoProfileClassification').textContent = value(p.youth_classification);
                document.getElementById('lydoProfileNeedsWrap').classList.toggle('hidden', !p.specific_needs);
                document.getElementById('lydoProfileNeeds').textContent = value(p.specific_needs);
                document.getElementById('lydoProfileSkVoter').textContent = value(p.is_sk_voter);
                document.getElementById('lydoProfileNationalVoter').textContent = value(p.is_national_voter);
                document.getElementById('lydoProfileVotedSk').textContent = value(p.voted_last_sk_election);
                let assemblyText = value(p.attended_kk_assembly);
                if (p.attended_kk_assembly === 'Yes' && p.kk_assembly_attendance_count) {
                    assemblyText += ' (' + p.kk_assembly_attendance_count + ')';
                } else if (p.attended_kk_assembly === 'No' && p.kk_assembly_absence_reason) {
                    assemblyText += ' (' + p.kk_assembly_absence_reason + ')';
                }
                document.getElementById('lydoProfileAssembly').textContent = assemblyText;

                const photo = document.getElementById('lydoProfilePhoto');
                if (p.image_path) {
                    const thumbSrc = '../api/thumb.php?w=160&src=' + encodeURIComponent(String(p.image_path).replace(/^\/+/, ''));
                    photo.innerHTML = '<img src="' + thumbSrc + '" alt="" decoding="async" class="h-full w-full object-cover">';
                } else {
                    photo.textContent = ((p.first_name || '').charAt(0) + (p.last_name || '').charAt(0)).toUpperCase() || '?';
                }

                document.getElementById('lydoProfileDeactivationWrap').classList.toggle('hidden', !p.deactivation_reason);
                document.getElementById('lydoProfileDeactivation').textContent = value(p.deactivation_reason);
                document.getElementById('lydoProfileReasonWrap').classList.toggle('hidden', !p.reason_for_not_in_school);
                document.getElementById('lydoProfileReason').textContent = value(p.reason_for_not_in_school);
                document.getElementById('lydoProfileSkillsWrap').classList.toggle('hidden', !p.skills);
                document.getElementById('lydoProfileSkills').textContent = value(p.skills);
                document.getElementById('lydoProfileCertificatesWrap').classList.toggle('hidden', !p.certificates);
                document.getElementById('lydoProfileCertificates').textContent = value(p.certificates);
                document.getElementById('lydoProfileInterestsWrap').classList.toggle('hidden', !p.interests);
                document.getElementById('lydoProfileInterests').textContent = value(p.interests);

                const docsEl = document.getElementById('lydoProfileDocs');
                const docBtns = [];
                if (p.has_govt_id_document) {
                    docBtns.push('<a href="youth-document.php?type=govt_id&profile_id=' + encodeURIComponent(p.id) + '" target="_blank" rel="noopener noreferrer" class="rounded-lg bg-blue-100 px-3 py-1.5 font-semibold text-blue-900 hover:bg-blue-200">Government ID</a>');
                }
                if (p.has_certificate_document) {
                    docBtns.push('<a href="youth-document.php?type=certificate&profile_id=' + encodeURIComponent(p.id) + '" target="_blank" rel="noopener noreferrer" class="rounded-lg bg-emerald-100 px-3 py-1.5 font-semibold text-emerald-900 hover:bg-emerald-200">Certificate of Residency</a>');
                }
                const supCount = parseInt(p.supporting_document_count || 0, 10);
                for (let i = 0; i < supCount; i++) {
                    docBtns.push('<a href="youth-document.php?type=certification&profile_id=' + encodeURIComponent(p.id) + '&index=' + i + '" target="_blank" rel="noopener noreferrer" class="rounded-lg bg-slate-200 px-3 py-1.5 font-semibold text-slate-800 hover:bg-slate-300">Supporting Doc ' + (i + 1) + '</a>');
                }
                docsEl.innerHTML = docBtns.length ? docBtns.join('') : '<span class="text-slate-400">No documents uploaded.</span>';

                document.getElementById('lydoProfileModalContent').classList.remove('hidden');
            })
            .catch(() => {
                document.getElementById('lydoProfileModalLoading').classList.add('hidden');
                document.getElementById('lydoProfileModalError').classList.remove('hidden');
            });
    }

    document.addEventListener('keydown', function(event) {
        if (event.key === 'Escape') closeLydoProfileModal();
    });

    function ensureSelectValue(selectEl, val, fallback = '') {
        if (!selectEl) return;
        const targetVal = (val !== null && val !== undefined && String(val).trim() !== '') ? String(val).trim() : fallback;
        if (targetVal && !Array.from(selectEl.options).some(opt => opt.value === targetVal)) {
            const opt = document.createElement('option');
            opt.value = targetVal;
            opt.textContent = targetVal;
            selectEl.appendChild(opt);
        }
        selectEl.value = targetVal;
    }

    function openCreateModal(type) {
        document.getElementById('modalTitle').textContent = 'Add New Profile (' + type + ')';
        document.getElementById('isUpdate').value = '0';
        document.getElementById('isUpdate').name = 'create_profile';

        // Let form pass the hidden input 'profile_type'
        let input = document.createElement("input");
        input.setAttribute("type", "hidden");
        input.setAttribute("name", "profile_type");
        input.setAttribute("value", type);
        input.id = "hiddenProfileType";

        let oldInp = document.getElementById("hiddenProfileType");
        if (oldInp) oldInp.remove();
        document.getElementById("profileForm").appendChild(input);

        document.getElementById('submitBtn').textContent = 'Save Profile';
        document.getElementById('statusContainer').classList.remove('hidden');
        document.getElementById('profileForm').reset();
        const regEl = document.getElementById('modal_region');
        const provEl = document.getElementById('modal_province');
        const munEl = document.getElementById('modal_municipality');
        if (regEl) regEl.value = 'Region X (Northern Mindanao)';
        if (provEl) provEl.value = 'Misamis Occidental';
        if (munEl) munEl.value = 'Panaon';
        document.getElementById('profileModal').classList.remove('hidden');
    }

    function openEditModal(id) {
        const profile = profilesData[id];
        if (profile) {
            document.getElementById('modalTitle').textContent = 'Edit OSY Profile';
            document.getElementById('profileId').value = id;
            document.getElementById('isUpdate').value = '1';
            document.getElementById('isUpdate').name = 'update_profile';
            document.getElementById('submitBtn').textContent = 'Update Profile';
            document.getElementById('statusContainer').classList.remove('hidden');

            document.getElementById('first_name').value = profile.first_name || '';
            document.getElementById('middle_name').value = profile.middle_name || '';
            document.getElementById('last_name').value = profile.last_name || '';
            ensureSelectValue(document.getElementById('suffix'), profile.suffix, '');
            document.getElementById('email').value = profile.email || '';
            document.getElementById('phone').value = profile.phone || '';
            document.getElementById('age').value = profile.age || '';
            document.getElementById('date_of_birth').value = profile.date_of_birth || '';
            ensureSelectValue(document.getElementById('gender'), profile.gender, '');
            ensureSelectValue(document.getElementById('civil_status'), profile.civil_status, 'Single');
            ensureSelectValue(document.getElementById('work_status'), profile.work_status, '');
            const regionEl = document.getElementById('modal_region');
            const provinceEl = document.getElementById('modal_province');
            const municipalityEl = document.getElementById('modal_municipality');
            const barangayEl = document.getElementById('modal_barangay');
            const purokEl = document.getElementById('modal_purok');
            if (regionEl) regionEl.value = profile.region || 'Region X (Northern Mindanao)';
            if (provinceEl) provinceEl.value = profile.province || 'Misamis Occidental';
            if (municipalityEl) municipalityEl.value = profile.municipality || 'Panaon';
            if (barangayEl) ensureSelectValue(barangayEl, profile.barangay, '');
            if (purokEl) purokEl.value = profile.purok || profile.address || '';
            ensureSelectValue(document.getElementById('govt_id_type'), profile.govt_id_type, '');
            document.getElementById('govt_id_number').value = profile.govt_id_number || '';
            ensureSelectValue(document.getElementById('education_level'), profile.education_level, '');
            document.getElementById('course').value = profile.course || '';
            document.getElementById('experience_years').value = (profile.experience_years ?? '') !== '' ? profile.experience_years : '';
            const occupationEl = document.getElementById('occupation');
            if (occupationEl) occupationEl.value = profile.occupation || '';
            document.getElementById('primary_skill').value = profile.primary_skill || '';
            ensureSelectValue(document.getElementById('youth_classification'), profile.youth_classification, '');
            document.getElementById('skills').value = profile.skills || '';
            document.getElementById('certificates').value = profile.certificates || '';
            document.getElementById('interests').value = profile.interests || '';
            document.getElementById('reason_for_not_in_school').value = profile.reason_for_not_in_school || '';
            ensureSelectValue(document.getElementById('engagement_status'), profile.engagement_status, '');

            document.getElementById('profileModal').classList.remove('hidden');
        }
    }

    function closeModal() {
        document.getElementById('profileModal').classList.add('hidden');
    }

    // Store profiles data for JS access
    var profilesData = {};

</script>

<style>
.skeleton-pulse {
    background: linear-gradient(90deg,#e2e8f0 25%,#f1f5f9 50%,#e2e8f0 75%);
    background-size: 200% 100%;
    animation: skeleton-shimmer 1.4s ease-in-out infinite;
    display: block;
}
.dark .skeleton-pulse {
    background: linear-gradient(90deg,#1e293b 25%,#334155 50%,#1e293b 75%);
    background-size: 200% 100%;
}
@keyframes skeleton-shimmer{0%{background-position:200% 0}100%{background-position:-200% 0}}
</style>

<script>
(function(){
    // ── State ────────────────────────────────────────────────────────────────
    let currentPage = 1;
    const limit     = 50;

    // Read initial filter state from PHP-rendered dropdowns
    function getFilters() {
        return {
            profile_type: document.getElementById('filter_type')?.value        || 'All Types',
            barangay:     document.getElementById('filter_barangay')?.value    || 'All Barangays',
            gender:       document.getElementById('filter_gender')?.value      || 'All Genders',
            education:    document.getElementById('filter_education')?.value   || 'Any Level',
            status:       document.getElementById('filter_status')?.value      || 'All Status',
            youth_classification: document.getElementById('filter_classification')?.value || 'All Classifications',
            work_status:  document.getElementById('filter_work_status')?.value || 'All Work Status',
            youth_age_group: document.getElementById('filter_age_group')?.value || 'All Age Groups',
            profile_visibility: document.getElementById('filter_visibility')?.value || 'active',
            search:       document.getElementById('filter_search')?.value      || '',
        };
    }

    function updateFilterUrl(mode) {
        if (mode === 'none') return;
        const params = new URLSearchParams(getFilters());
        const url = `${window.location.pathname}?${params.toString()}`;
        window.history[mode === 'push' ? 'pushState' : 'replaceState']({}, '', url);
    }

    // ── Render helpers ────────────────────────────────────────────────────────
    function typeBadge(type) {
        return type === 'OSY'
            ? `<span class="text-xs font-semibold px-2 py-1 bg-orange-100 text-orange-900 rounded-md">${type}</span>`
            : `<span class="text-xs font-semibold px-2 py-1 bg-green-100 text-green-900 rounded-md">${type}</span>`;
    }
    function statusBadge(status) {
        const cls = ['Deactivated', 'Inactive'].includes(status)
            ? 'bg-slate-100 text-slate-600'
            : status === 'Active'
            ? 'bg-green-100 text-green-700'
            : status === 'Employed' ? 'bg-blue-100 text-blue-700'
            : status === 'In Training' ? 'bg-orange-100 text-orange-700'
            : 'bg-yellow-100 text-yellow-700';
        return `<span class="inline-flex px-3 py-1 rounded-full text-xs font-bold ${cls}">${escapeHtml(status || 'Unknown')}</span>`;
    }
    function statusAction(profile) {
        const effectiveStatus = profile.display_status || profile.status;
        const isDeactivated = ['Deactivated', 'Inactive'].includes(effectiveStatus);
        const isActive = ['Active', 'Employed', 'In Training'].includes(effectiveStatus);
        if (!isDeactivated && !isActive) return '';
        const nextStatus = isDeactivated ? 'Active' : 'Deactivated';
        const buttonClass = isDeactivated
            ? 'text-emerald-700 hover:bg-emerald-100'
            : 'text-amber-700 hover:bg-amber-100';
        const label = isDeactivated ? 'Activate profile' : 'Deactivate profile';
        const icon = isDeactivated ? 'check_circle' : 'block';
        return `<button type="button" onclick="setProfileStatus(${Number(profile.id)}, '${nextStatus}')" class="p-2 ${buttonClass} rounded-lg transition-all inline-block" title="${label}" aria-label="${label}"><span class="material-symbols-outlined text-[20px]">${icon}</span></button>`;
    }
    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, char => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        })[char]);
    }
    function renderRow(p) {
        const profilePhoto = p.image_path
            ? `<img src="../api/thumb.php?w=96&src=${encodeURIComponent(String(p.image_path).replace(/^\/+/, ''))}" alt="" loading="lazy" decoding="async" class="h-full w-full object-cover" onerror="this.classList.add('hidden'); this.nextElementSibling.classList.remove('hidden')">`
            : '';
        const fullName = [p.first_name, p.middle_name, p.last_name, p.suffix]
            .filter(v => v !== null && v !== undefined && String(v).trim() !== '')
            .join(' ');
        return `<tr class="profile-row hover:bg-slate-50 dark:hover:bg-slate-700/50 transition-colors">
            <td data-label="Profile" class="px-6 py-4"><div class="w-10 h-10 shrink-0 overflow-hidden rounded-full bg-blue-200 flex items-center justify-center text-blue-900 font-bold">${profilePhoto}<span class="${profilePhoto ? 'hidden' : ''}">${escapeHtml((p.first_name||'?')[0].toUpperCase())}</span></div></td>
            <td data-label="Full name" class="px-6 py-4"><p class="font-bold text-slate-900 dark:text-white break-words">${escapeHtml(fullName)}</p><p class="text-xs text-slate-500 break-all">${escapeHtml(p.email || '')}</p></td>
            <td data-label="Type" class="px-6 py-4">${typeBadge(p.profile_type)}</td>
            <td data-label="Age" class="px-6 py-4 text-sm text-slate-700 dark:text-slate-300">${escapeHtml(p.age ?? '')}</td>
            <td data-label="Barangay" class="px-6 py-4 text-sm text-slate-700 dark:text-slate-300 break-words">${escapeHtml(p.barangay || '')}</td>
            <td data-label="Skill" class="px-6 py-4"><span class="text-xs font-semibold px-2 py-1 bg-blue-100 text-blue-900 rounded-md break-words">${escapeHtml(p.primary_skill || '')}</span></td>
            <td data-label="Status" class="px-6 py-4">${statusBadge(p.display_status || p.status)}</td>
            <td data-label="Actions" class="table-actions px-6 py-4">
                <div class="flex flex-wrap gap-1 justify-end">
                    <button type="button" onclick="openLydoProfileModal(${Number(p.id)})" class="p-2 text-blue-900 hover:bg-blue-100 rounded-lg transition-all inline-block" title="View"><span class="material-symbols-outlined text-[20px]">visibility</span></button>
                    <button onclick="openEditModal(${Number(p.id)})" class="p-2 text-slate-600 hover:bg-slate-100 rounded-lg transition-all inline-block" title="Edit"><span class="material-symbols-outlined text-[20px]">edit</span></button>
                    ${statusAction(p)}
                </div>
            </td>
        </tr>`;
    }

    // ── Fetch & Render ────────────────────────────────────────────────────────
    let profilesRequestController = null;

    function handleProfilesData(res, loader, tbody) {
        try {
            if (!res || !res.success) {
                const message = (res && res.message) ? res.message : 'The server could not load profiles.';
                if (tbody) tbody.innerHTML = `<tr><td colspan="8" class="px-6 py-12 text-center text-red-600">${escapeHtml(message)}</td></tr>`;
                return;
            }

            window.profilesData = {};
            (res.profiles || []).forEach(p => { window.profilesData[p.id] = p; });

            tbody.innerHTML = (res.profiles && res.profiles.length)
                ? res.profiles.map(renderRow).join('')
                : `<tr><td colspan="8" class="px-6 py-12 text-center"><div class="flex flex-col items-center text-slate-500"><span class="material-symbols-outlined text-4xl mb-2 opacity-30">person_search</span><p class="font-medium">No profiles found</p></div></td></tr>`;

            const countEl = document.getElementById('profilesCount');
            if (countEl) countEl.textContent = `Showing ${res.profiles ? res.profiles.length : 0} of ${res.total || 0} entries (Page ${currentPage} of ${Math.max(1, res.totalPages || 1)})`;

            const pagEl = document.getElementById('profilesPagination');
            if (pagEl) {
                let html = '';
                if (currentPage > 1) html += `<button onclick="loadProfiles(${currentPage-1})" class="px-4 py-2 bg-white border border-slate-200 rounded-lg text-sm font-medium text-slate-700 hover:bg-slate-50 shadow-sm">Previous</button>`;
                if (currentPage < (res.totalPages || 1)) html += `<button onclick="loadProfiles(${currentPage+1})" class="px-4 py-2 bg-white border border-slate-200 rounded-lg text-sm font-medium text-slate-700 hover:bg-slate-50 shadow-sm">Next</button>`;
                pagEl.innerHTML = html;
            }
        } catch (err) {
            console.error('Error rendering profiles:', err);
            if (tbody) tbody.innerHTML = `<tr><td colspan="8" class="px-6 py-12 text-center text-red-600">Failed to render profiles. Please refresh.</td></tr>`;
        } finally {
            if (loader) loader.style.display = 'none';
        }
    }

    function loadProfiles(page, historyMode = 'none') {
        currentPage = page || 1;
        const filters = getFilters();
        const params  = new URLSearchParams({...filters, page: currentPage, limit});
        updateFilterUrl(historyMode);

        const tbody = document.getElementById('profilesTableBody');
        const loader = document.getElementById('profilesLoading');
        if (profilesRequestController) profilesRequestController.abort();
        profilesRequestController = new AbortController();
        const requestController = profilesRequestController;

        const url = `../api/get_profiles_data.php?${params}`;
        const cacheKey = `profiles_list_${params.toString()}`;

        if (window.swr) {
            if (loader && !window.swr.get(cacheKey)) loader.style.display = 'flex';
            window.swr.fetch(url, {
                cacheKey,
                onCacheHit: (res) => {
                    if (loader) loader.style.display = 'none';
                    try { handleProfilesData(res, loader, tbody); } catch(e) {}
                },
                onFreshData: (res) => {
                    try { handleProfilesData(res, loader, tbody); } catch(e) {}
                },
                onError: (error) => {
                    if (error && error.name === 'AbortError') return;
                    if (tbody) tbody.innerHTML = `<tr><td colspan="8" class="px-6 py-12 text-center text-red-600">${escapeHtml(error.message || 'Failed to load profiles. Refresh to retry.')}</td></tr>`;
                    const countEl = document.getElementById('profilesCount');
                    if (countEl) countEl.textContent = 'Profiles could not be loaded.';
                    const pagEl = document.getElementById('profilesPagination');
                    if (pagEl) pagEl.innerHTML = '';
                    if (loader) loader.style.display = 'none';
                }
            });
        } else {
            if (loader) loader.style.display = 'flex';
            fetch(url, {signal: requestController.signal})
                .then(response => {
                    if (!response.ok) throw new Error('The server could not load profiles.');
                    return response.json();
                })
                .then(res => handleProfilesData(res, loader, tbody))
                .catch(error => {
                    if (error.name === 'AbortError') return;
                    if (tbody) tbody.innerHTML = `<tr><td colspan="8" class="px-6 py-12 text-center text-red-600">${escapeHtml(error.message || 'Failed to load profiles. Refresh to retry.')}</td></tr>`;
                    const countEl = document.getElementById('profilesCount');
                    if (countEl) countEl.textContent = 'Profiles could not be loaded.';
                    const pagEl = document.getElementById('profilesPagination');
                    if (pagEl) pagEl.innerHTML = '';
                })
                .finally(() => {
                    if (profilesRequestController === requestController && loader) loader.style.display = 'none';
                });
        }
    }

    // Initial load
    loadProfiles(1, 'replace');

    // Filter changes → AJAX instead of page reload
    ['filter_type','filter_barangay','filter_gender','filter_education','filter_status','filter_classification','filter_work_status','filter_age_group'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.addEventListener('change', () => loadProfiles(1, 'push'));
    });
    const visibilityFilter = document.getElementById('filter_visibility');
    if (visibilityFilter) visibilityFilter.addEventListener('change', () => loadProfiles(1, 'push'));

    // Search: debounce input to avoid a request for every keystroke.
    const searchEl = document.getElementById('filter_search');
    if (searchEl) {
        let debounce;
        searchEl.addEventListener('input', () => {
            clearTimeout(debounce);
            debounce = setTimeout(() => loadProfiles(1, 'replace'), 400);
        });
        // Prevent form submit reload
        searchEl.addEventListener('keydown', e => {
            if (e.key === 'Enter') {
                e.preventDefault();
                clearTimeout(debounce);
                loadProfiles(1, 'push');
            }
        });
    }

    // Prevent filter form from doing a page reload
    const filterForm = document.getElementById('filterForm');
    if (filterForm) filterForm.addEventListener('submit', e => {
        e.preventDefault();
        loadProfiles(1, 'push');
    });

    window.addEventListener('popstate', () => {
        const params = new URLSearchParams(window.location.search);
        const defaults = {
            profile_type: 'All Types',
            barangay: 'All Barangays',
            gender: 'All Genders',
            education: 'Any Level',
            status: 'All Status',
            youth_classification: 'All Classifications',
            work_status: 'All Work Status',
            youth_age_group: 'All Age Groups',
            profile_visibility: 'active',
            search: '',
        };
        const fields = {
            profile_type: 'filter_type',
            barangay: 'filter_barangay',
            gender: 'filter_gender',
            education: 'filter_education',
            status: 'filter_status',
            youth_classification: 'filter_classification',
            work_status: 'filter_work_status',
            youth_age_group: 'filter_age_group',
            profile_visibility: 'filter_visibility',
            search: 'filter_search',
        };
        Object.entries(fields).forEach(([name, id]) => {
            const field = document.getElementById(id);
            if (field) field.value = params.get(name) ?? defaults[name];
        });
        loadProfiles(1);
    });

    // Expose loadProfiles globally for pagination buttons
    window.loadProfiles = loadProfiles;
    document.addEventListener('profile-status-updated', () => loadProfiles(1));
})();
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>