<?php

require_once __DIR__ . '/../Classes/Location.php';

/**
 * Normalize and collect profile fields from staff/LYDO/SK form submissions.
 * When $isUpdate is true, omitted fields are excluded so partial modal forms
 * never overwrite existing columns with NULL.
 */
function osy_collect_profile_post_data(array $post, array $existing = [], bool $isUpdate = false): array
{
    $data = [];
    $has = static fn(string $key): bool => !$isUpdate || array_key_exists($key, $post);

    $trimOrNull = static function (mixed $val): ?string {
        $str = trim((string) ($val ?? ''));
        return $str !== '' ? $str : null;
    };

    $nullableStringFields = [
        'middle_name',
        'email',
        'phone',
        'gender',
        'civil_status',
        'education_level',
        'course',
        'occupation',
        'primary_skill',
        'skills',
        'certificates',
        'interests',
        'reason_for_not_in_school',
        'work_status',
        'engagement_status',
        'govt_id_type',
        'govt_id_number',
        'youth_classification',
        'is_sk_voter',
        'is_national_voter',
        'voted_last_sk_election',
        'attended_kk_assembly',
        'kk_assembly_attendance_count',
        'kk_assembly_absence_reason',
        'date_of_birth',
        'profile_type',
    ];

    foreach (['first_name', 'last_name'] as $reqField) {
        if ($has($reqField)) {
            $data[$reqField] = trim((string) ($post[$reqField] ?? ($existing[$reqField] ?? '')));
        }
    }

    if ($has('suffix')) {
        $data['suffix'] = trim((string) ($post['suffix'] ?? ''));
    }

    foreach ($nullableStringFields as $field) {
        if ($has($field)) {
            $data[$field] = $trimOrNull($post[$field] ?? null);
        }
    }

    if ($has('attended_kk_assembly')) {
        $attended = $data['attended_kk_assembly'] ?? null;
        if ($attended === 'Yes' && $has('kk_assembly_absence_reason')) {
            $data['kk_assembly_absence_reason'] = null;
        } elseif ($attended === 'No' && $has('kk_assembly_attendance_count')) {
            $data['kk_assembly_attendance_count'] = null;
        } elseif ($attended === null) {
            if ($has('kk_assembly_attendance_count')) {
                $data['kk_assembly_attendance_count'] = null;
            }
            if ($has('kk_assembly_absence_reason')) {
                $data['kk_assembly_absence_reason'] = null;
            }
        }
    }

    if (!$isUpdate || !empty($post['_specific_needs_present']) || array_key_exists('specific_needs', $post)) {
        $rawNeeds = $post['specific_needs'] ?? [];
        if (is_array($rawNeeds)) {
            $cleanNeeds = array_values(array_filter(array_map('trim', $rawNeeds), static fn(string $v): bool => $v !== ''));
            $data['specific_needs'] = $cleanNeeds ? implode(', ', $cleanNeeds) : null;
        } else {
            $data['specific_needs'] = $trimOrNull($rawNeeds);
        }
        if (($data['youth_classification'] ?? ($existing['youth_classification'] ?? '')) !== 'Youth w/ Specific needs'
            && $has('youth_classification')) {
            $data['specific_needs'] = null;
        }
    }

    if ($has('experience_years')) {
        $rawExp = trim((string) ($post['experience_years'] ?? ''));
        if ($rawExp === '') {
            $data['experience_years'] = null;
        } elseif (preg_match('/^\d+$/D', $rawExp) === 1) {
            $data['experience_years'] = (int) $rawExp;
        }
    }

    // Location normalization
    if ($has('region')) {
        $region = trim((string) ($post['region'] ?? ''));
        $data['region'] = $region !== '' ? $region : ($existing['region'] ?? Location::DEFAULT_REGION);
    } elseif (!$isUpdate) {
        $data['region'] = Location::DEFAULT_REGION;
    }

    if ($has('province')) {
        $province = trim((string) ($post['province'] ?? ''));
        $data['province'] = Location::isValidProvince($province)
            ? $province
            : ($existing['province'] ?? Location::DEFAULT_PROVINCE);
    }

    if ($has('municipality')) {
        $provinceForMuni = $data['province'] ?? ($existing['province'] ?? Location::DEFAULT_PROVINCE);
        $municipality = trim((string) ($post['municipality'] ?? ''));
        $data['municipality'] = Location::isValidMunicipality($provinceForMuni, $municipality)
            ? $municipality
            : ($existing['municipality'] ?? Location::DEFAULT_MUNICIPALITY);
    }

    if ($has('barangay')) {
        $data['barangay'] = trim((string) ($post['barangay'] ?? ($existing['barangay'] ?? '')));
    }

    if ($has('purok')) {
        $data['purok'] = trim((string) ($post['purok'] ?? ''));
    }

    // Age and youth_age_group consistency
    $computedAge = null;
    $dobForAge = $data['date_of_birth'] ?? ($existing['date_of_birth'] ?? null);
    if (($has('date_of_birth') || $has('age')) && is_string($dobForAge) && $dobForAge !== '') {
        $dobObj = DateTime::createFromFormat('!Y-m-d', $dobForAge);
        $dobErr = DateTime::getLastErrors();
        if ($dobObj && ($dobErr === false || ($dobErr['warning_count'] === 0 && $dobErr['error_count'] === 0)) && $dobObj <= new DateTime('today')) {
            $computedAge = (int) $dobObj->diff(new DateTime('today'))->y;
        }
    }
    if ($has('age')) {
        $rawAge = trim((string) ($post['age'] ?? ''));
        if ($computedAge !== null) {
            $data['age'] = $computedAge;
        } elseif ($rawAge !== '' && is_numeric($rawAge)) {
            $data['age'] = (int) $rawAge;
            $computedAge = $data['age'];
        }
    } elseif ($computedAge !== null) {
        $data['age'] = $computedAge;
    }

    if ($computedAge !== null) {
        $ageGroup = Location::ageGroupFromAge($computedAge);
        if ($ageGroup !== null) {
            $data['youth_age_group'] = $ageGroup;
        }
    } elseif ($has('youth_age_group')) {
        $data['youth_age_group'] = $trimOrNull($post['youth_age_group'] ?? null);
    }

    if ($has('consent_accepted')) {
        $data['consent_accepted'] = !empty($post['consent_accepted']) ? 1 : 0;
    }
    if ($has('data_privacy_accepted')) {
        $data['data_privacy_accepted'] = !empty($post['data_privacy_accepted']) ? 1 : 0;
    }

    return $data;
}

/**
 * Validate required and formatted fields consistently across staff create and edit flows.
 */
function osy_validate_staff_profile_data(array $data, bool $isUpdate = false): ?string
{
    $requiredLabels = [
        'first_name' => 'First name',
        'last_name' => 'Last name',
        'gender' => 'Sex',
        'civil_status' => 'Civil status',
        'profile_type' => 'Profile type',
        'barangay' => 'Barangay',
        'purok' => 'Purok / street address',
        'education_level' => 'Educational attainment',
        'primary_skill' => 'Primary skill',
    ];

    foreach ($requiredLabels as $field => $label) {
        if ($isUpdate && !array_key_exists($field, $data)) {
            continue;
        }
        $val = trim((string) ($data[$field] ?? ''));
        if ($val === '') {
            return $label . ' is required.';
        }
    }

    $dob = trim((string) ($data['date_of_birth'] ?? ''));
    if ($dob !== '') {
        $computedAge = Location::calculateAgeFromDob($dob);
        if ($computedAge === null) {
            return 'Enter a valid date of birth that is not in the future.';
        }
        if (!Location::isEligibleYouthAge($computedAge)) {
            return 'Youth age must be between ' . Location::MIN_YOUTH_AGE . ' and ' . Location::MAX_YOUTH_AGE . ' years old.';
        }
    } elseif (!$isUpdate || array_key_exists('age', $data)) {
        $ageVal = $data['age'] ?? null;
        if ($ageVal === null || $ageVal === '' || !Location::isEligibleYouthAge((int) $ageVal)) {
            return 'Youth age must be between ' . Location::MIN_YOUTH_AGE . ' and ' . Location::MAX_YOUTH_AGE . ' years old.';
        }
    }

    $email = trim((string) ($data['email'] ?? ''));
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return 'Enter a valid email address.';
    }

    $phone = trim((string) ($data['phone'] ?? ''));
    if ($phone !== '') {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (strlen($digits) < 10 || strlen($digits) > 13) {
            return 'Enter a valid phone number with 10 to 13 digits.';
        }
    }

    return null;
}

/**
 * Build option lists needed by staff profile forms, preserving any legacy value on edit.
 */
function osy_staff_form_options(Reference $ref, array $profile = []): array
{
    $mergeWithCurrent = static function (array $base, ?string $current): array {
        $current = trim((string) ($current ?? ''));
        if ($current !== '' && !in_array($current, $base, true)) {
            array_unshift($base, $current);
        }
        return $base;
    };

    return [
        'barangays' => $mergeWithCurrent($ref->getByCategory('barangay'), $profile['barangay'] ?? null),
        'eduLevels' => $ref->getEducationLevels($profile['education_level'] ?? null),
        'govtIdTypes' => $ref->getGovtIdTypes($profile['govt_id_type'] ?? null),
        'civilStatuses' => $mergeWithCurrent(Location::civilStatuses(), $profile['civil_status'] ?? null),
        'genders' => $mergeWithCurrent(Location::genders(), $profile['gender'] ?? null),
        'workStatuses' => $mergeWithCurrent(Location::workStatuses(), $profile['work_status'] ?? null),
        'engagementStatuses' => $mergeWithCurrent(Location::engagementStatuses(), $profile['engagement_status'] ?? null),
        'youthClassifications' => $mergeWithCurrent(Location::youthClassifications(), $profile['youth_classification'] ?? null),
        'specificNeedsOptions' => Location::specificNeedsOptions(),
        'kkAttendanceCounts' => $mergeWithCurrent(Location::kkAttendanceCounts(), $profile['kk_assembly_attendance_count'] ?? null),
        'kkAbsenceReasons' => $mergeWithCurrent(Location::kkAbsenceReasons(), $profile['kk_assembly_absence_reason'] ?? null),
    ];
}
