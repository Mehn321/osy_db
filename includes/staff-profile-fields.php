<?php

/**
 * Shared form field sections for LYDO / SK staff youth creation and editing.
 *
 * Expected variables:
 *   $profile (array)
 *   $formOptions (array from osy_staff_form_options)
 *   $lockBarangay (string|null)
 *   $isEditMode (bool)
 */
$profile = $profile ?? [];
$isEditMode = $isEditMode ?? false;
$lockBarangay = $lockBarangay ?? null;
$inputClass = $inputClass ?? 'w-full bg-slate-100 dark:bg-slate-700 border-none rounded-xl py-3 px-4 text-sm focus:ring-2 focus:ring-blue-900 text-slate-900 dark:text-white';
$labelClass = $labelClass ?? 'block text-sm font-bold text-slate-700 dark:text-slate-300 mb-2';
$specificNeedsSelected = array_values(array_filter(array_map(
    'trim',
    explode(',', (string) ($profile['specific_needs'] ?? ''))
)));
$currentClassification = (string) ($profile['youth_classification'] ?? '');
$currentAttended = (string) ($profile['attended_kk_assembly'] ?? '');
?>

<div class="space-y-8">
    <!-- Personal Information -->
    <div class="space-y-6">
        <h3 class="text-sm font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400 border-b border-slate-200 dark:border-slate-700 pb-2">
            Personal &amp; Account Information
        </h3>
        <div class="grid grid-cols-1 md:grid-cols-4 gap-6">
            <div>
                <label class="<?php echo $labelClass; ?>">First Name <span class="text-red-600">*</span></label>
                <input type="text" name="first_name" value="<?php echo htmlspecialchars((string) ($profile['first_name'] ?? '')); ?>" required class="<?php echo $inputClass; ?>">
            </div>
            <div>
                <label class="<?php echo $labelClass; ?>">Middle Name</label>
                <input type="text" name="middle_name" value="<?php echo htmlspecialchars((string) ($profile['middle_name'] ?? '')); ?>" class="<?php echo $inputClass; ?>">
            </div>
            <div>
                <label class="<?php echo $labelClass; ?>">Last Name <span class="text-red-600">*</span></label>
                <input type="text" name="last_name" value="<?php echo htmlspecialchars((string) ($profile['last_name'] ?? '')); ?>" required class="<?php echo $inputClass; ?>">
            </div>
            <div>
                <label class="<?php echo $labelClass; ?>">Suffix</label>
                <select name="suffix" class="<?php echo $inputClass; ?>">
                    <option value="">None</option>
                    <?php foreach (Location::suffixes() as $suffixOption): ?>
                        <option value="<?php echo htmlspecialchars($suffixOption); ?>" <?php echo (($profile['suffix'] ?? '') === $suffixOption) ? 'selected' : ''; ?>><?php echo htmlspecialchars($suffixOption); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <div>
                <label class="<?php echo $labelClass; ?>">Email Address</label>
                <input type="email" name="email" value="<?php echo htmlspecialchars((string) ($profile['email'] ?? '')); ?>" class="<?php echo $inputClass; ?>">
            </div>
            <div>
                <label class="<?php echo $labelClass; ?>">Phone Number</label>
                <input type="tel" name="phone" inputmode="numeric" pattern="[0-9]{11}" maxlength="11" value="<?php echo htmlspecialchars((string) ($profile['phone'] ?? '')); ?>" placeholder="09XXXXXXXXX" class="<?php echo $inputClass; ?>">
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
            <div>
                <label class="<?php echo $labelClass; ?>">Date of Birth</label>
                <input type="date" name="date_of_birth" id="staffDobInput" max="<?php echo htmlspecialchars(date('Y-m-d')); ?>" value="<?php echo htmlspecialchars((string) ($profile['date_of_birth'] ?? '')); ?>" class="<?php echo $inputClass; ?>">
            </div>
            <div>
                <label class="<?php echo $labelClass; ?>">Age <span class="text-red-600">*</span></label>
                <input type="number" name="age" id="staffAgeInput" min="15" max="30" value="<?php echo htmlspecialchars((string) ($profile['age'] ?? '')); ?>" required class="<?php echo $inputClass; ?>">
            </div>
            <div>
                <label class="<?php echo $labelClass; ?>">Sex <span class="text-red-600">*</span></label>
                <select name="gender" required class="<?php echo $inputClass; ?>">
                    <option value="">Select</option>
                    <?php foreach ($formOptions['genders'] as $genderOpt): ?>
                        <option value="<?php echo htmlspecialchars($genderOpt); ?>" <?php echo (($profile['gender'] ?? '') === $genderOpt) ? 'selected' : ''; ?>><?php echo htmlspecialchars($genderOpt); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
            <div>
                <label class="<?php echo $labelClass; ?>">Civil Status <span class="text-red-600">*</span></label>
                <select name="civil_status" required class="<?php echo $inputClass; ?>">
                    <?php foreach ($formOptions['civilStatuses'] as $csOption): ?>
                        <option value="<?php echo htmlspecialchars($csOption); ?>" <?php echo (($profile['civil_status'] ?? 'Single') === $csOption) ? 'selected' : ''; ?>><?php echo htmlspecialchars($csOption); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="<?php echo $labelClass; ?>">Occupation</label>
                <input type="text" name="occupation" value="<?php echo htmlspecialchars((string) ($profile['occupation'] ?? '')); ?>" class="<?php echo $inputClass; ?>" placeholder="e.g., Farmer, Student, Vendor">
            </div>
            <div>
                <label class="<?php echo $labelClass; ?>">Profile Type <span class="text-red-600">*</span></label>
                <select name="profile_type" required class="<?php echo $inputClass; ?>">
                    <option value="OSY" <?php echo (($profile['profile_type'] ?? 'OSY') === 'OSY') ? 'selected' : ''; ?>>OSY (Out-of-School Youth)</option>
                    <option value="Regular" <?php echo (($profile['profile_type'] ?? '') === 'Regular') ? 'selected' : ''; ?>>Regular Youth</option>
                </select>
            </div>
        </div>
    </div>

    <!-- Address -->
    <div class="space-y-4">
        <h3 class="text-sm font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400 border-b border-slate-200 dark:border-slate-700 pb-2">
            Location
        </h3>
        <?php
        $barangays = $formOptions['barangays'];
        $selectedRegion = $profile['region'] ?? Location::DEFAULT_REGION;
        $selectedProvince = $profile['province'] ?? Location::DEFAULT_PROVINCE;
        $selectedMunicipality = $profile['municipality'] ?? Location::DEFAULT_MUNICIPALITY;
        $selectedBarangay = $profile['barangay'] ?? '';
        $selectedPurok = $profile['purok'] ?? ($profile['address'] ?? '');
        $purokRequired = true;
        require __DIR__ . '/location-fields.php';
        ?>
    </div>

    <!-- Education & Status -->
    <div class="space-y-6">
        <h3 class="text-sm font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400 border-b border-slate-200 dark:border-slate-700 pb-2">
            Education &amp; Employment Status
        </h3>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
            <div>
                <label class="<?php echo $labelClass; ?>">Educational Attainment <span class="text-red-600">*</span></label>
                <select name="education_level" required class="<?php echo $inputClass; ?>">
                    <option value="">Select educational attainment</option>
                    <?php foreach ($formOptions['eduLevels'] as $lvl): ?>
                        <option value="<?php echo htmlspecialchars($lvl); ?>" <?php echo (($profile['education_level'] ?? '') === $lvl) ? 'selected' : ''; ?>><?php echo htmlspecialchars($lvl); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="<?php echo $labelClass; ?>">Course / Field of Study</label>
                <input type="text" name="course" maxlength="255" value="<?php echo htmlspecialchars((string) ($profile['course'] ?? '')); ?>" placeholder="e.g., Information Technology" class="<?php echo $inputClass; ?>">
            </div>
            <div>
                <label class="<?php echo $labelClass; ?>">Years of Experience</label>
                <input type="number" name="experience_years" min="0" max="2147483647" step="1" value="<?php echo htmlspecialchars((string) ($profile['experience_years'] ?? '')); ?>" placeholder="0 if none" class="<?php echo $inputClass; ?>">
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <div>
                <label class="<?php echo $labelClass; ?>">Work Status (KK Survey)</label>
                <select name="work_status" class="<?php echo $inputClass; ?>">
                    <option value="">Select work status</option>
                    <?php foreach ($formOptions['workStatuses'] as $ws): ?>
                        <option value="<?php echo htmlspecialchars($ws); ?>" <?php echo (($profile['work_status'] ?? '') === $ws) ? 'selected' : ''; ?>><?php echo htmlspecialchars($ws); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="<?php echo $labelClass; ?>">Engagement Status</label>
                <select name="engagement_status" class="<?php echo $inputClass; ?>">
                    <option value="">Select engagement status</option>
                    <?php foreach ($formOptions['engagementStatuses'] as $eng): ?>
                        <option value="<?php echo htmlspecialchars($eng); ?>" <?php echo (($profile['engagement_status'] ?? '') === $eng) ? 'selected' : ''; ?>><?php echo htmlspecialchars($eng); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div>
            <label class="<?php echo $labelClass; ?>">Reason Not in School (if applicable)</label>
            <input type="text" name="reason_for_not_in_school" value="<?php echo htmlspecialchars((string) ($profile['reason_for_not_in_school'] ?? '')); ?>" placeholder="e.g., Financial problem, employment, family matters" class="<?php echo $inputClass; ?>">
        </div>
    </div>

    <!-- KK Survey Demographics (Annex 3) -->
    <div class="space-y-6">
        <h3 class="text-sm font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400 border-b border-slate-200 dark:border-slate-700 pb-2">
            KK Survey Information (Annex 3)
        </h3>
        <input type="hidden" name="_specific_needs_present" value="1">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <div>
                <label class="<?php echo $labelClass; ?>">Youth Age Group</label>
                <input type="text" name="youth_age_group" id="staffAgeGroupInput" readonly value="<?php echo htmlspecialchars((string) ($profile['youth_age_group'] ?? '')); ?>" placeholder="Auto-categorized from age (15-30)" class="<?php echo $inputClass; ?> opacity-80 cursor-not-allowed">
            </div>
            <div>
                <label class="<?php echo $labelClass; ?>">Youth Classification</label>
                <select name="youth_classification" id="staffYouthClassSelect" class="<?php echo $inputClass; ?>">
                    <option value="">Select classification</option>
                    <?php foreach ($formOptions['youthClassifications'] as $yc): ?>
                        <option value="<?php echo htmlspecialchars($yc); ?>" <?php echo ($currentClassification === $yc) ? 'selected' : ''; ?>><?php echo htmlspecialchars($yc); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div id="staffSpecificNeedsWrap" class="<?php echo $currentClassification === 'Youth w/ Specific needs' ? '' : 'hidden'; ?> p-4 rounded-xl bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-800">
            <span class="block text-xs font-bold uppercase tracking-wider text-amber-800 dark:text-amber-300 mb-2">Specific Need(s)</span>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <?php foreach ($formOptions['specificNeedsOptions'] as $needOpt): ?>
                    <label class="flex items-center gap-2 text-sm text-slate-800 dark:text-slate-200 cursor-pointer">
                        <input type="checkbox" name="specific_needs[]" value="<?php echo htmlspecialchars($needOpt); ?>" <?php echo in_array($needOpt, $specificNeedsSelected, true) ? 'checked' : ''; ?> class="rounded border-slate-300 text-blue-600">
                        <span><?php echo htmlspecialchars($needOpt); ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
            <?php foreach ([
                'is_sk_voter' => 'Registered SK Voter',
                'is_national_voter' => 'Registered National Voter',
                'voted_last_sk_election' => 'Voted in Last SK Election',
            ] as $ynName => $ynLabel): ?>
                <div>
                    <label class="<?php echo $labelClass; ?>"><?php echo htmlspecialchars($ynLabel); ?></label>
                    <select name="<?php echo htmlspecialchars($ynName); ?>" class="<?php echo $inputClass; ?>">
                        <option value="">Not specified</option>
                        <?php foreach (['Yes', 'No'] as $ynOpt): ?>
                            <option value="<?php echo $ynOpt; ?>" <?php echo (($profile[$ynName] ?? '') === $ynOpt) ? 'selected' : ''; ?>><?php echo $ynOpt; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
            <div>
                <label class="<?php echo $labelClass; ?>">Attended a KK Assembly?</label>
                <select name="attended_kk_assembly" id="staffAttendedKkSelect" class="<?php echo $inputClass; ?>">
                    <option value="">Not specified</option>
                    <?php foreach (['Yes', 'No'] as $ynOpt): ?>
                        <option value="<?php echo $ynOpt; ?>" <?php echo ($currentAttended === $ynOpt) ? 'selected' : ''; ?>><?php echo $ynOpt; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div id="staffKkCountWrap" class="<?php echo $currentAttended === 'Yes' ? '' : 'hidden'; ?>">
                <label class="<?php echo $labelClass; ?>">If Yes, How Many Times?</label>
                <select name="kk_assembly_attendance_count" class="<?php echo $inputClass; ?>">
                    <option value="">Select frequency</option>
                    <?php foreach ($formOptions['kkAttendanceCounts'] as $cnt): ?>
                        <option value="<?php echo htmlspecialchars($cnt); ?>" <?php echo (($profile['kk_assembly_attendance_count'] ?? '') === $cnt) ? 'selected' : ''; ?>><?php echo htmlspecialchars($cnt); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div id="staffKkReasonWrap" class="<?php echo $currentAttended === 'No' ? '' : 'hidden'; ?>">
                <label class="<?php echo $labelClass; ?>">If No, Why?</label>
                <select name="kk_assembly_absence_reason" class="<?php echo $inputClass; ?>">
                    <option value="">Select reason</option>
                    <?php foreach ($formOptions['kkAbsenceReasons'] as $rsn): ?>
                        <option value="<?php echo htmlspecialchars($rsn); ?>" <?php echo (($profile['kk_assembly_absence_reason'] ?? '') === $rsn) ? 'selected' : ''; ?>><?php echo htmlspecialchars($rsn); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
    </div>

    <!-- Skills, Certifications & Interests -->
    <div class="space-y-6">
        <h3 class="text-sm font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400 border-b border-slate-200 dark:border-slate-700 pb-2">
            Skills, Certifications &amp; Interests
        </h3>
        <div>
            <label class="<?php echo $labelClass; ?>">Primary Skill <span class="text-red-600">*</span></label>
            <input type="text" name="primary_skill" value="<?php echo htmlspecialchars((string) ($profile['primary_skill'] ?? '')); ?>" required placeholder="e.g., Welding, Carpentry, Electrical" class="<?php echo $inputClass; ?>">
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <div>
                <label class="<?php echo $labelClass; ?>">Additional Skills</label>
                <textarea name="skills" rows="2" placeholder="e.g., Computer Literacy, Driving" class="<?php echo $inputClass; ?>"><?php echo htmlspecialchars((string) ($profile['skills'] ?? '')); ?></textarea>
            </div>
            <div>
                <label class="<?php echo $labelClass; ?>">Certifications</label>
                <textarea name="certificates" rows="2" placeholder="e.g., TESDA NC II, Food Safety" class="<?php echo $inputClass; ?>"><?php echo htmlspecialchars((string) ($profile['certificates'] ?? '')); ?></textarea>
            </div>
        </div>
        <div>
            <label class="<?php echo $labelClass; ?>">Interests / Career Goals</label>
            <textarea name="interests" rows="2" placeholder="Preferred jobs, training, or career goals" class="<?php echo $inputClass; ?>"><?php echo htmlspecialchars((string) ($profile['interests'] ?? '')); ?></textarea>
        </div>
    </div>

    <!-- Government ID -->
    <div class="space-y-6">
        <h3 class="text-sm font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400 border-b border-slate-200 dark:border-slate-700 pb-2">
            Government ID (Optional)
        </h3>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <div>
                <label class="<?php echo $labelClass; ?>">Government ID Type</label>
                <select name="govt_id_type" class="<?php echo $inputClass; ?>">
                    <option value="">Select ID type</option>
                    <?php foreach ($formOptions['govtIdTypes'] as $idTypeOpt): ?>
                        <option value="<?php echo htmlspecialchars($idTypeOpt); ?>" <?php echo (($profile['govt_id_type'] ?? '') === $idTypeOpt) ? 'selected' : ''; ?>><?php echo htmlspecialchars($idTypeOpt); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="<?php echo $labelClass; ?>">Government ID Number</label>
                <input type="text" name="govt_id_number" value="<?php echo htmlspecialchars((string) ($profile['govt_id_number'] ?? '')); ?>" class="<?php echo $inputClass; ?>">
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var dobEl = document.getElementById('staffDobInput');
    var ageEl = document.getElementById('staffAgeInput');
    var groupEl = document.getElementById('staffAgeGroupInput');
    var classEl = document.getElementById('staffYouthClassSelect');
    var needsWrap = document.getElementById('staffSpecificNeedsWrap');
    var attendedEl = document.getElementById('staffAttendedKkSelect');
    var countWrap = document.getElementById('staffKkCountWrap');
    var reasonWrap = document.getElementById('staffKkReasonWrap');

    function syncAgeGroup() {
        if (!ageEl || !groupEl) return;
        var ageVal = parseInt(ageEl.value, 10);
        if (isNaN(ageVal)) {
            groupEl.value = '';
        } else if (ageVal >= 15 && ageVal <= 17) {
            groupEl.value = 'Child Youth (15-17 yrs old)';
        } else if (ageVal >= 18 && ageVal <= 24) {
            groupEl.value = 'Core Youth (18-24 yrs old)';
        } else if (ageVal >= 25 && ageVal <= 30) {
            groupEl.value = 'Young Adult (25-30 yrs old)';
        } else {
            groupEl.value = '';
        }
    }

    if (dobEl && ageEl) {
        dobEl.addEventListener('change', function() {
            if (!dobEl.value) return;
            var birth = new Date(dobEl.value + 'T00:00:00');
            var today = new Date();
            var years = today.getFullYear() - birth.getFullYear();
            var m = today.getMonth() - birth.getMonth();
            if (m < 0 || (m === 0 && today.getDate() < birth.getDate())) years--;
            if (years >= 0) {
                ageEl.value = years;
                syncAgeGroup();
            }
        });
    }
    if (ageEl) {
        ageEl.addEventListener('input', syncAgeGroup);
        ageEl.addEventListener('change', syncAgeGroup);
    }

    function syncKkToggles() {
        if (classEl && needsWrap) {
            var isSpecific = classEl.value === 'Youth w/ Specific needs';
            needsWrap.classList.toggle('hidden', !isSpecific);
            if (!isSpecific) {
                needsWrap.querySelectorAll('input[type="checkbox"]').forEach(function(cb) { cb.checked = false; });
            }
        }
        if (attendedEl && countWrap && reasonWrap) {
            countWrap.classList.toggle('hidden', attendedEl.value !== 'Yes');
            reasonWrap.classList.toggle('hidden', attendedEl.value !== 'No');
        }
    }

    if (classEl) classEl.addEventListener('change', syncKkToggles);
    if (attendedEl) attendedEl.addEventListener('change', syncKkToggles);
    syncAgeGroup();
    syncKkToggles();
});
</script>
