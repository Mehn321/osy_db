<?php
$pageTitle = 'Profile Details';
require_once __DIR__ . '/../init.php';

if (!$user->isLoggedIn()) {
    header('Location: login.php');
    exit;
}
requireRole(['lydo', 'sk_chairman']);

require_once __DIR__ . '/../includes/header.php';

$profile_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$osyProfile = new OSYProfile($database);
$message = '';
$messageType = '';

// Placeholder structure for initial load
$profile = [
    'id' => $profile_id,
    'first_name' => '',
    'last_name' => '',
    'middle_name' => '',
    'profile_type' => 'OSY',
    'status' => '',
    'age' => 0,
    'gender' => '',
    'email' => '',
    'phone' => '',
    'suffix' => '',
    'civil_status' => '',
    'date_of_birth' => '',
    'govt_id_type' => '',
    'education_level' => '',
    'course' => '',
    'experience_years' => '',
    'occupation' => '',
    'primary_skill' => '',
    'skills' => '',
    'certificates' => '',
    'interests' => '',
    'region' => '',
    'province' => '',
    'municipality' => '',
    'purok' => '',
    'address' => '',
    'barangay' => $_SESSION['role'] === 'sk_chairman' ? $_SESSION['barangay'] : '',
    'reason_for_not_in_school' => '',
    'image_path' => '',
    'created_at' => date('Y-m-d')
];

$matches = [];
?>

<div id="skeleton-container" class="animate-pulse">
    <!-- Breadcrumb Skeleton -->
    <div class="h-6 bg-slate-200 dark:bg-slate-700 rounded w-1/3 mb-6"></div>

    <!-- Profile Header Skeleton -->
    <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 p-4 sm:p-8 mb-8 min-w-0">
        <div class="flex flex-col md:flex-row items-start gap-4 sm:gap-8 min-w-0">
            <div class="w-24 h-24 rounded-full bg-slate-200 dark:bg-slate-700 flex-shrink-0"></div>
            <div class="flex-1 w-full space-y-4">
                <div class="h-8 bg-slate-200 dark:bg-slate-700 rounded w-1/2"></div>
                <div class="flex gap-4">
                    <div class="h-6 bg-slate-200 dark:bg-slate-700 rounded w-24"></div>
                    <div class="h-6 bg-slate-200 dark:bg-slate-700 rounded w-24"></div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-4 mt-4">
                    <div class="h-4 bg-slate-200 dark:bg-slate-700 rounded"></div>
                    <div class="h-4 bg-slate-200 dark:bg-slate-700 rounded"></div>
                    <div class="h-4 bg-slate-200 dark:bg-slate-700 rounded"></div>
                </div>
            </div>
        </div>
    </div>
</div>

<div id="main-content" style="display: none;">
    <!-- Breadcrumb -->
    <nav class="text-sm text-slate-600 dark:text-slate-400 mb-6">
        <a href="dashboard.php" class="hover:text-blue-900 dark:hover:text-blue-400">Dashboard</a>
        <span class="mx-2">›</span>
        <?php if ($_SESSION['role'] === 'sk_chairman'): ?>
            <a href="sk-barangay-youth.php" class="hover:text-blue-900 dark:hover:text-blue-400">My Barangay</a>
        <?php else: ?>
            <a href="profiles.php" class="hover:text-blue-900 dark:hover:text-blue-400">Profiles</a>
        <?php endif; ?>
        <span class="mx-2">›</span>
        <span id="breadcrumb-name" class="text-blue-900 dark:text-blue-400 font-semibold"></span>
    </nav>

    <?php if ($message): ?>
        <div class="mb-6 p-4 <?php echo $messageType === 'success' ? 'bg-green-50 border border-green-200' : 'bg-red-50 border border-red-200'; ?> rounded-xl">
            <p class="<?php echo $messageType === 'success' ? 'text-green-800' : 'text-red-800'; ?>"><?php echo htmlspecialchars($message); ?></p>
        </div>
    <?php endif; ?>

    <!-- Profile Header -->
    <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 p-8 mb-8">
        <div class="flex flex-col md:flex-row items-start gap-8">
            <!-- Profile Image -->
            <div class="flex-shrink-0" id="profile-image-container">
            </div>

            <!-- Profile Info -->
            <div class="flex-1 min-w-0 w-full">
                <div class="flex flex-wrap items-center gap-3 mb-2">
                    <h1 id="profile-full-name" class="max-w-full break-words text-3xl sm:text-4xl font-bold text-slate-900 dark:text-white"></h1>
                    <span id="profile-type" class="text-xs font-semibold px-2 py-1 rounded-md"></span>
                </div>
                <div class="flex flex-wrap items-center gap-3 sm:gap-4 mb-6">
                    <span id="profile-status" class="inline-flex px-4 py-2 rounded-lg font-semibold text-sm"></span>
                    <span id="profile-age-text" class="text-slate-600 dark:text-slate-400"></span>
                    <span id="profile-gender-text" class="text-slate-600 dark:text-slate-400"></span>
                </div>
                <p id="profile-deactivation-reason" class="hidden mb-5 text-sm text-slate-600 dark:text-slate-400"></p>
                <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-4 text-sm">
                    <div>
                        <span class="text-slate-600 dark:text-slate-400 font-medium">Email:</span>
                        <p id="detail-email" class="text-slate-900 dark:text-white break-all"></p>
                    </div>
                    <div>
                        <span class="text-slate-600 dark:text-slate-400 font-medium">Phone:</span>
                        <p id="detail-phone" class="text-slate-900 dark:text-white break-words"></p>
                    </div>
                    <div>
                        <span class="text-slate-600 dark:text-slate-400 font-medium">Suffix:</span>
                        <p id="detail-suffix" class="text-slate-900 dark:text-white"></p>
                    </div>
                    <div>
                        <span class="text-slate-600 dark:text-slate-400 font-medium">Civil Status:</span>
                        <p id="detail-civil-status" class="text-slate-900 dark:text-white"></p>
                    </div>
                    <div id="container-dob" style="display: none;">
                        <span class="text-slate-600 dark:text-slate-400 font-medium">Date of Birth:</span>
                        <p id="detail-dob" class="text-slate-900 dark:text-white"></p>
                    </div>
                    <div id="container-govt-id" style="display: none;">
                        <span class="text-slate-600 dark:text-slate-400 font-medium">ID Type:</span>
                        <p id="detail-govt-id" class="text-slate-900 dark:text-white"></p>
                    </div>
                    <div>
                        <span class="text-slate-600 dark:text-slate-400 font-medium">Engagement Status:</span>
                        <p id="detail-engagement-status" class="text-slate-900 dark:text-white"></p>
                    </div>
                    <div id="container-verification" style="display: none;">
                        <span class="text-slate-600 dark:text-slate-400 font-medium">Verification:</span>
                        <p id="detail-verification" class="text-slate-900 dark:text-white"></p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Profile Details Grid -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-8 mb-8 min-w-0">
        <!-- Main Details -->
        <div class="lg:col-span-2 space-y-6">
            <!-- Education & Skills -->
            <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 p-4 sm:p-6 min-w-0">
                <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-4">Education, Location &amp; Skills</h3>
                <div class="space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <span class="text-sm font-semibold text-slate-600 dark:text-slate-400">Educational Attainment</span>
                            <p id="detail-education" class="text-slate-900 dark:text-white"></p>
                        </div>
                        <div>
                            <span class="text-sm font-semibold text-slate-600 dark:text-slate-400">Course / Field of Study</span>
                            <p id="detail-course" class="text-slate-900 dark:text-white"></p>
                        </div>
                        <div>
                            <span class="text-sm font-semibold text-slate-600 dark:text-slate-400">Years of Experience</span>
                            <p id="detail-experience-years" class="text-slate-900 dark:text-white"></p>
                        </div>
                        <div>
                            <span class="text-sm font-semibold text-slate-600 dark:text-slate-400">Occupation</span>
                            <p id="detail-occupation" class="text-slate-900 dark:text-white"></p>
                        </div>
                    </div>
                    <div>
                        <span class="text-sm font-semibold text-slate-600 dark:text-slate-400">Primary Skill</span>
                        <p id="detail-primary-skill" class="text-slate-900 dark:text-white font-semibold text-blue-900 dark:text-blue-400"></p>
                    </div>
                    <div id="container-skills" style="display: none;">
                        <span class="text-sm font-semibold text-slate-600 dark:text-slate-400">Additional Skills</span>
                        <p id="detail-skills" class="text-slate-900 dark:text-white break-words"></p>
                    </div>
                    <div id="container-certificates" style="display: none;">
                        <span class="text-sm font-semibold text-slate-600 dark:text-slate-400">Certifications</span>
                        <p id="detail-certificates" class="text-slate-900 dark:text-white break-words"></p>
                    </div>
                    <div id="container-interests" style="display: none;">
                        <span class="text-sm font-semibold text-slate-600 dark:text-slate-400">Interests</span>
                        <p id="detail-interests" class="text-slate-900 dark:text-white break-words"></p>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-3 border-t border-slate-100 dark:border-slate-700">
                        <div>
                            <span class="text-sm font-semibold text-slate-600 dark:text-slate-400">Region</span>
                            <p id="detail-region" class="text-slate-900 dark:text-white"></p>
                        </div>
                        <div>
                            <span class="text-sm font-semibold text-slate-600 dark:text-slate-400">Province</span>
                            <p id="detail-province" class="text-slate-900 dark:text-white"></p>
                        </div>
                        <div>
                            <span class="text-sm font-semibold text-slate-600 dark:text-slate-400">Municipality</span>
                            <p id="detail-municipality" class="text-slate-900 dark:text-white"></p>
                        </div>
                        <div>
                            <span class="text-sm font-semibold text-slate-600 dark:text-slate-400">Barangay</span>
                            <p id="detail-barangay" class="text-slate-900 dark:text-white"></p>
                        </div>
                        <div class="sm:col-span-2">
                            <span class="text-sm font-semibold text-slate-600 dark:text-slate-400">Purok / Address</span>
                            <p id="detail-purok" class="text-slate-900 dark:text-white"></p>
                        </div>
                    </div>
                    <div id="container-reason" style="display: none;">
                        <span class="text-sm font-semibold text-slate-600 dark:text-slate-400">Reason for Not in School</span>
                        <p id="detail-reason" class="text-slate-900 dark:text-white break-words"></p>
                    </div>
                </div>
            </div>

            <!-- KK Survey Demographics (Annex 3) -->
            <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 p-4 sm:p-6 min-w-0">
                <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-4 flex items-center gap-2">
                    <span class="material-symbols-outlined text-blue-700 dark:text-blue-400">fact_check</span>
                    KK Survey Demographics (Annex 3)
                </h3>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <span class="text-sm font-semibold text-slate-600 dark:text-slate-400">Youth Age Group</span>
                        <p id="detail-age-group" class="text-slate-900 dark:text-white font-medium"></p>
                    </div>
                    <div>
                        <span class="text-sm font-semibold text-slate-600 dark:text-slate-400">Youth Classification</span>
                        <p id="detail-classification" class="text-slate-900 dark:text-white font-medium"></p>
                    </div>
                    <div id="container-specific-needs" style="display: none;" class="sm:col-span-2">
                        <span class="text-sm font-semibold text-slate-600 dark:text-slate-400">Specific Needs</span>
                        <p id="detail-specific-needs" class="text-amber-800 dark:text-amber-300 font-medium"></p>
                    </div>
                    <div>
                        <span class="text-sm font-semibold text-slate-600 dark:text-slate-400">Work Status</span>
                        <p id="detail-work-status" class="text-slate-900 dark:text-white font-medium"></p>
                    </div>
                    <div>
                        <span class="text-sm font-semibold text-slate-600 dark:text-slate-400">Registered SK Voter?</span>
                        <p id="detail-sk-voter" class="text-slate-900 dark:text-white font-medium"></p>
                    </div>
                    <div>
                        <span class="text-sm font-semibold text-slate-600 dark:text-slate-400">Registered National Voter?</span>
                        <p id="detail-national-voter" class="text-slate-900 dark:text-white font-medium"></p>
                    </div>
                    <div>
                        <span class="text-sm font-semibold text-slate-600 dark:text-slate-400">Voted in Last SK Election?</span>
                        <p id="detail-voted-sk" class="text-slate-900 dark:text-white font-medium"></p>
                    </div>
                    <div class="sm:col-span-2">
                        <span class="text-sm font-semibold text-slate-600 dark:text-slate-400">Attended KK Assembly?</span>
                        <p id="detail-attended-assembly" class="text-slate-900 dark:text-white font-medium"></p>
                    </div>
                </div>
            </div>

            <!-- Uploaded Documents -->
            <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 p-4 sm:p-6 min-w-0">
                <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-4 flex items-center gap-2">
                    <span class="material-symbols-outlined text-blue-700 dark:text-blue-400">folder_open</span>
                    Uploaded Verification &amp; Supporting Documents
                </h3>
                <div id="documents-container" class="flex flex-wrap gap-3">
                    <!-- Populated via JS using authorized youth-document.php links -->
                </div>
            </div>

            <!-- Matched Opportunities -->
            <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 p-6">
                <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-4">Matched Opportunities</h3>
                <div id="matches-container">
                    <!-- Matches will be loaded here -->
                </div>
            </div>
        </div>

        <!-- Sidebar -->
        <div class="space-y-6">
            <!-- Quick Stats -->
            <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 p-6">
                <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-4">Quick Stats</h3>
                <div class="space-y-4">
                    <div>
                        <span class="text-sm text-slate-600 dark:text-slate-400">Age</span>
                        <p id="stat-age" class="text-2xl font-bold text-blue-900 dark:text-blue-400"></p>
                    </div>
                    <div>
                        <span class="text-sm text-slate-600 dark:text-slate-400">Total Matches</span>
                        <p id="stat-matches" class="text-2xl font-bold text-blue-900 dark:text-blue-400"></p>
                    </div>
                    <div>
                        <span class="text-sm text-slate-600 dark:text-slate-400">Status</span>
                        <p id="stat-status" class="text-lg font-semibold text-slate-900 dark:text-white"></p>
                    </div>
                    <div>
                        <span class="text-sm text-slate-600 dark:text-slate-400">Registered</span>
                        <p id="stat-registered" class="text-sm font-semibold text-slate-900 dark:text-white"></p>
                    </div>
                </div>
            </div>

            <!-- Actions -->
            <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 p-6">
                <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-4">Actions</h3>
                <div class="space-y-3">
                    <a id="btn-edit" href="#" class="block w-full px-4 py-2 bg-blue-900 hover:bg-blue-800 text-white rounded-lg font-semibold text-sm transition-colors text-center">
                        <span class="flex items-center justify-center gap-2">
                            <span class="material-symbols-outlined text-base">edit</span>
                            Edit Profile
                        </span>
                    </a>
                    <button id="btn-toggle-status" type="button" class="hidden w-full px-4 py-2 rounded-lg font-semibold text-sm transition-colors"></button>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../includes/profile-deactivation-modal.php'; ?>

<script>
    (function() {
        var profileId = <?php echo $profile_id; ?>;

        function escapeHtml(unsafe) {
            if (unsafe == null) return '';
            return (unsafe + '')
                .replace(/&/g, "&amp;")
                .replace(/</g, "&lt;")
                .replace(/>/g, "&gt;")
                .replace(/"/g, "&quot;")
                .replace(/'/g, "&#039;");
        }

        fetch('../api/get_profile_detail.php?id=' + profileId)
            .then(function(response) {
                return response.json();
            })
            .then(function(data) {
                if (data.error) {
                    window.location.href = 'profiles.php?error=' + encodeURIComponent(data.error);
                    return;
                }

                var profile = data.profile;
                var matches = data.matches;

                var fullName = [profile.first_name, profile.middle_name, profile.last_name, profile.suffix]
                    .filter(function(part) { return part !== null && part !== undefined && String(part).trim() !== ''; })
                    .join(' ');

                document.getElementById('breadcrumb-name').innerText = fullName;
                document.getElementById('profile-full-name').innerText = fullName;

                var profileTypeEl = document.getElementById('profile-type');
                profileTypeEl.innerText = profile.profile_type;
                profileTypeEl.className = 'text-xs font-semibold px-2 py-1 rounded-md ' + (profile.profile_type === 'OSY' ? 'bg-orange-100 text-orange-900' : 'bg-green-100 text-green-900');

                var statusEl = document.getElementById('profile-status');
                statusEl.innerText = profile.display_status || profile.status;
                var statusClass = 'inline-flex px-4 py-2 rounded-lg font-semibold text-sm ';
                if ((profile.display_status || profile.status) == 'Active' || profile.status == 'Verified') statusClass += 'bg-green-100 text-green-900';
                else if (profile.status == 'Employed' || profile.status == 'Full-Time Work' || profile.status == 'Working') statusClass += 'bg-blue-100 text-blue-900';
                else if (profile.status == 'In Training' || profile.status == 'Part-Time Work') statusClass += 'bg-orange-100 text-orange-900';
                else if (profile.status == 'Action Required') statusClass += 'bg-rose-100 text-rose-900';
                else if ((profile.display_status || profile.status) == 'Pending') statusClass += 'bg-amber-100 text-amber-900';
                else if (profile.status == 'Deactivated' || profile.status == 'Inactive') statusClass += 'bg-slate-100 text-slate-500';
                else statusClass += 'bg-slate-100 text-slate-900';
                statusEl.className = statusClass;
                updateStatusAction(profile.display_status || profile.status);
                if (profile.deactivation_reason) {
                    var deactivationReason = document.getElementById('profile-deactivation-reason');
                    deactivationReason.textContent = 'Deactivation reason: ' + profile.deactivation_reason;
                    deactivationReason.classList.remove('hidden');
                }

                document.getElementById('profile-age-text').innerText = (profile.age || '0') + ' years old';
                if (profile.gender) {
                    document.getElementById('profile-gender-text').innerText = '• ' + profile.gender;
                }

                var imgContainer = document.getElementById('profile-image-container');
                if (profile.image_path) {
                    imgContainer.innerHTML = '<img src="../api/thumb.php?w=320&src=' + encodeURIComponent(String(profile.image_path).replace(/^\/+/, '')) + '" alt="Profile" decoding="async" class="w-24 h-24 rounded-full object-cover">';
                } else {
                    var initials = ((profile.first_name || '').charAt(0) + (profile.last_name || '').charAt(0)).toUpperCase();
                    imgContainer.innerHTML = '<div class="w-24 h-24 rounded-full bg-gradient-to-br from-blue-400 to-blue-600 flex items-center justify-center text-white text-4xl font-bold">' + escapeHtml(initials) + '</div>';
                }

                document.getElementById('detail-engagement-status').innerText = profile.engagement_status || 'N/A';
                if (profile.verification_status) {
                    document.getElementById('container-verification').style.display = 'block';
                    document.getElementById('detail-verification').innerText = profile.verification_status;
                }
                document.getElementById('detail-email').innerText = profile.email || 'N/A';
                document.getElementById('detail-phone').innerText = profile.phone || 'N/A';
                document.getElementById('detail-suffix').innerText = profile.suffix ? profile.suffix : 'None';
                document.getElementById('detail-civil-status').innerText = profile.civil_status || 'N/A';

                if (profile.date_of_birth) {
                    document.getElementById('container-dob').style.display = 'block';
                    document.getElementById('detail-dob').innerText = new Date(profile.date_of_birth).toLocaleDateString('en-US', {
                        month: 'short',
                        day: 'numeric',
                        year: 'numeric'
                    });
                }

                if (profile.govt_id_type) {
                    document.getElementById('container-govt-id').style.display = 'block';
                    document.getElementById('detail-govt-id').innerText = profile.govt_id_type;
                }

                document.getElementById('detail-education').innerText = profile.education_level || 'N/A';
                document.getElementById('detail-course').innerText = profile.course || 'N/A';
                document.getElementById('detail-experience-years').innerText =
                    (profile.experience_years !== null && profile.experience_years !== undefined && profile.experience_years !== '')
                        ? profile.experience_years + ' yr(s)'
                        : 'N/A';
                document.getElementById('detail-occupation').innerText = profile.occupation || 'N/A';
                document.getElementById('detail-primary-skill').innerText = profile.primary_skill || 'N/A';

                document.getElementById('detail-age-group').innerText = profile.youth_age_group || 'N/A';
                document.getElementById('detail-classification').innerText = profile.youth_classification || 'N/A';
                if (profile.specific_needs) {
                    document.getElementById('container-specific-needs').style.display = 'block';
                    document.getElementById('detail-specific-needs').innerText = profile.specific_needs;
                }
                document.getElementById('detail-work-status').innerText = profile.work_status || 'N/A';
                document.getElementById('detail-sk-voter').innerText = profile.is_sk_voter || 'N/A';
                document.getElementById('detail-national-voter').innerText = profile.is_national_voter || 'N/A';
                document.getElementById('detail-voted-sk').innerText = profile.voted_last_sk_election || 'N/A';
                var assemblyText = profile.attended_kk_assembly || 'N/A';
                if (profile.attended_kk_assembly === 'Yes' && profile.kk_assembly_attendance_count) {
                    assemblyText += ' (' + profile.kk_assembly_attendance_count + ')';
                } else if (profile.attended_kk_assembly === 'No' && profile.kk_assembly_absence_reason) {
                    assemblyText += ' (Reason: ' + profile.kk_assembly_absence_reason + ')';
                }
                document.getElementById('detail-attended-assembly').innerText = assemblyText;

                if (profile.skills) {
                    document.getElementById('container-skills').style.display = 'block';
                    document.getElementById('detail-skills').innerText = profile.skills;
                }
                if (profile.certificates) {
                    document.getElementById('container-certificates').style.display = 'block';
                    document.getElementById('detail-certificates').innerText = profile.certificates;
                }
                if (profile.interests) {
                    document.getElementById('container-interests').style.display = 'block';
                    document.getElementById('detail-interests').innerText = profile.interests;
                }

                document.getElementById('detail-region').innerText = profile.region || 'N/A';
                document.getElementById('detail-province').innerText = profile.province || 'N/A';
                document.getElementById('detail-municipality').innerText = profile.municipality || 'N/A';
                document.getElementById('detail-purok').innerText = profile.purok || profile.address || 'N/A';
                document.getElementById('detail-barangay').innerText = profile.barangay || 'N/A';

                if (profile.reason_for_not_in_school) {
                    document.getElementById('container-reason').style.display = 'block';
                    document.getElementById('detail-reason').innerText = profile.reason_for_not_in_school;
                }

                // Authorized document links (raw paths are never exposed by API)
                var docsContainer = document.getElementById('documents-container');
                var docLinks = [];
                if (profile.has_govt_id_document) {
                    docLinks.push('<a href="youth-document.php?type=govt_id&profile_id=' + encodeURIComponent(profile.id) + '" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-blue-50 dark:bg-blue-900/30 text-blue-800 dark:text-blue-200 text-sm font-semibold hover:bg-blue-100 transition"><span class="material-symbols-outlined text-base">badge</span> View Government ID</a>');
                }
                if (profile.has_certificate_document) {
                    docLinks.push('<a href="youth-document.php?type=certificate&profile_id=' + encodeURIComponent(profile.id) + '" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-emerald-50 dark:bg-emerald-900/30 text-emerald-800 dark:text-emerald-200 text-sm font-semibold hover:bg-emerald-100 transition"><span class="material-symbols-outlined text-base">verified</span> View Certificate of Residency</a>');
                }
                var supCount = parseInt(profile.supporting_document_count || 0, 10);
                for (var idx = 0; idx < supCount; idx++) {
                    docLinks.push('<a href="youth-document.php?type=certification&profile_id=' + encodeURIComponent(profile.id) + '&index=' + idx + '" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-slate-100 dark:bg-slate-700 text-slate-800 dark:text-slate-200 text-sm font-semibold hover:bg-slate-200 transition"><span class="material-symbols-outlined text-base">description</span> Supporting Document ' + (idx + 1) + '</a>');
                }
                docsContainer.innerHTML = docLinks.length
                    ? docLinks.join('')
                    : '<p class="text-sm text-slate-500 dark:text-slate-400">No verification or certification documents attached.</p>';

                document.getElementById('stat-age').innerText = profile.age;
                document.getElementById('stat-matches').innerText = matches.length;
                document.getElementById('stat-status').innerText = profile.display_status || profile.status;
                document.getElementById('stat-registered').innerText = new Date(profile.created_at).toLocaleDateString('en-US', {
                    month: 'short',
                    day: 'numeric',
                    year: 'numeric'
                });

                document.getElementById('btn-edit').href = 'edit-profile.php?id=' + profile.id;

                var matchesContainer = document.getElementById('matches-container');
                if (matches && matches.length > 0) {
                    var html = '<div class="space-y-3">';
                    for (var i = 0; i < matches.length; i++) {
                        var match = matches[i];
                        var statusClassMatch = '';
                        if (match.status == 'Accepted' || match.status == 'Hired') statusClassMatch = 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-400';
                        else if (match.status == 'Pending') statusClassMatch = 'bg-orange-100 text-orange-700 dark:bg-orange-900/30 dark:text-orange-400';
                        else if (match.status == 'Rejected' || match.status == 'Fired') statusClassMatch = 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-400';

                        html += '<div class="p-4 bg-slate-50 dark:bg-slate-700/50 rounded-lg border border-slate-200 dark:border-slate-600">' +
                            '<div class="flex items-start justify-between mb-2">' +
                            '<h4 class="font-semibold text-slate-900 dark:text-white">' + escapeHtml(match.title || 'Unknown Opportunity') + '</h4>' +
                            '<span class="px-2 py-1 text-xs font-bold rounded ' + statusClassMatch + '">' + escapeHtml(match.status) + '</span>' +
                            '</div>' +
                            '<div class="flex items-center justify-between">' +
                            '<span class="text-sm text-slate-600 dark:text-slate-400">' + escapeHtml(match.type || 'N/A') + '</span>' +
                            (match.type === 'Job Opening' && match.match_score !== null && match.match_score !== undefined
                                ? '<span class="text-sm font-bold text-blue-900 dark:text-blue-400">Match Score: ' + match.match_score + '%</span>'
                                : '') +
                            '</div>' +
                            '</div>';
                    }
                    html += '</div>';
                    matchesContainer.innerHTML = html;
                } else {
                    matchesContainer.innerHTML = '<p class="text-slate-600 dark:text-slate-400 text-center py-8">No matched opportunities yet</p>';
                }

                document.getElementById('skeleton-container').style.display = 'none';
                document.getElementById('main-content').style.display = 'block';
            })
            .catch(function(err) {
                console.error('Failed to load profile:', err);
            });
    })();

    function updateStatusAction(status) {
        var button = document.getElementById('btn-toggle-status');
        if (!button) return;
        var isDeactivated = status === 'Deactivated' || status === 'Inactive';
        var isActive = status === 'Active' || status === 'Employed' || status === 'In Training';
        if (!isDeactivated && !isActive) {
            button.classList.add('hidden');
            return;
        }
        var nextStatus = isDeactivated ? 'Active' : 'Deactivated';
        var label = isDeactivated ? 'Activate Profile' : 'Deactivate Profile';
        button.textContent = label;
        button.className = 'w-full px-4 py-2 rounded-lg font-semibold text-sm transition-colors ' +
            (isDeactivated
                ? 'bg-emerald-100 dark:bg-emerald-900/20 hover:bg-emerald-200 dark:hover:bg-emerald-900/30 text-emerald-700 dark:text-emerald-400'
                : 'bg-amber-100 dark:bg-amber-900/20 hover:bg-amber-200 dark:hover:bg-amber-900/30 text-amber-700 dark:text-amber-400');
        button.classList.remove('hidden');
        button.onclick = function () {
            window.setProfileStatus(<?php echo $profile_id; ?>, nextStatus);
        };
    }

    document.addEventListener('profile-status-updated', function (event) {
        if (!event.detail || Number(event.detail.profile_id) !== <?php echo $profile_id; ?>) return;
        var status = event.detail.status;
        var statusEl = document.getElementById('profile-status');
        var statsStatus = document.getElementById('stat-status');
        if (statusEl) {
            statusEl.textContent = status;
            statusEl.className = 'inline-flex px-4 py-2 rounded-lg font-semibold text-sm ' +
                (status === 'Deactivated' ? 'bg-slate-100 text-slate-500' : 'bg-green-100 text-green-900');
        }
        if (statsStatus) statsStatus.textContent = status;
        var reasonEl = document.getElementById('profile-deactivation-reason');
        if (reasonEl) {
            if (event.detail.deactivation_reason) {
                reasonEl.textContent = 'Deactivation reason: ' + event.detail.deactivation_reason;
                reasonEl.classList.remove('hidden');
            } else {
                reasonEl.textContent = '';
                reasonEl.classList.add('hidden');
            }
        }
        updateStatusAction(status);
    });
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
