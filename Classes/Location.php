<?php

/**
 * Official location options for Municipality of Panaon profiling.
 */
class Location
{
    public const DEFAULT_REGION = 'Region X (Northern Mindanao)';
    public const DEFAULT_PROVINCE = 'Misamis Occidental';
    public const DEFAULT_MUNICIPALITY = 'Panaon';

    public static function regions()
    {
        return [self::DEFAULT_REGION];
    }

    public static function suffixes()
    {
        return ['Jr.', 'Sr.', 'I', 'II', 'III', 'IV', 'V'];
    }

    public static function provinces()
    {
        return [self::DEFAULT_PROVINCE];
    }

    public static function municipalities($province = '')
    {
        if ($province === '' || strcasecmp($province, self::DEFAULT_PROVINCE) === 0) {
            return [self::DEFAULT_MUNICIPALITY];
        }
        return [];
    }

    public static function isValidSuffix($suffix)
    {
        $suffix = trim((string) $suffix);
        return $suffix === '' || in_array($suffix, self::suffixes(), true);
    }

    public static function isValidProvince($province)
    {
        $province = trim((string) $province);
        return $province !== '';
    }

    public static function isValidMunicipality($province, $municipality)
    {
        $municipality = trim((string) $municipality);
        return $municipality !== '';
    }

    public static function normalizePurok($purok, $barangay = '')
    {
        $value = trim((string) $purok);
        if ($value === '') {
            return '';
        }

        $value = preg_replace('/\b(?:Panaon|Misamis Occidental)\b/i', '', $value);
        if (preg_match('/^P-(Baga|Bangko|Camanucan|Dela Paz|Lutao|Magsaysay|Map-an|Mohon|Poblacion|Punta|Salimpuno|Salimpono|San Andres|San Juan|San Roque|Sumasap|Villalin)\b/i', $value)) {
            $value = preg_replace('/\b(?:Panaon|Misamis Occidental)\b/i', '', $value);
            $value = preg_replace('/^[\s,;|-]+|[\s,;|-]+$/', '', $value);
            $value = preg_replace('/\s{2,}/', ' ', $value);
            return trim($value);
        }
        $value = preg_replace('/\b(?:Baga|Bangko|Camanucan|Dela Paz|Lutao|Magsaysay|Map-an|Mohon|Poblacion|Punta|Salimpuno|Salimpono|San Andres|San Juan|San Roque|Sumasap|Villalin)\b/i', '', $value);
        $value = preg_replace('/^[\s,;|-]+|[\s,;|-]+$/', '', $value);
        $value = preg_replace('/(?:\s*,\s*){2,}/', ', ', $value);
        $value = preg_replace('/,\s*$/', '', $value);
        $value = preg_replace('/\s{2,}/', ' ', $value);

        return trim($value);
    }

    public static function civilStatuses(): array
    {
        return ['Single', 'Married', 'Widowed', 'Divorced', 'Separated', 'Annulled', 'Unknown', 'Live-in'];
    }

    public static function genders(): array
    {
        return ['Male', 'Female', 'Other'];
    }

    public static function youthClassifications(): array
    {
        return ['In school Youth', 'Out of School Youth', 'Working Youth', 'Youth w/ Specific needs'];
    }

    public static function specificNeedsOptions(): array
    {
        return ['Person w/ Disability', 'Children in Conflict w/ Law', 'Indigenous People'];
    }

    public static function workStatuses(): array
    {
        return [
            'Employed',
            'Unemployed',
            'Self-Employed',
            'Currently looking for a Job',
            'Not Interested Looking for a Job',
        ];
    }

    public static function engagementStatuses(): array
    {
        return [
            'Unemployed',
            'Self-Employed',
            'Part-Time Work',
            'Full-Time Work',
            'In Training',
            'Studying',
            'Working',
            'Seeking Employment',
            'Homemaker',
        ];
    }

    public static function kkAttendanceCounts(): array
    {
        return ['1-2 Times', '3-4 Times', '5 and above'];
    }

    public static function kkAbsenceReasons(): array
    {
        return ['There was no KK Assembly Meeting', 'Not Interested to Attend'];
    }

    public static function defaultEducationLevels(): array
    {
        return [
            'Elementary Level',
            'Elementary Grad',
            'High school level',
            'High school Grad',
            'Vocational Grad',
            'College Level',
            'College Grad',
            'Masters Level',
            'Masters Grad',
            'Doctorate Level',
            'Doctorate Graduate',
        ];
    }

    public static function defaultGovtIdTypes(): array
    {
        return [
            'National ID',
            'Passport',
            "Driver's License",
            "Voter's ID",
            'PRC License',
            'Senior Citizen ID',
            'Postal ID',
            'SSS',
            'GSIS',
            'PhilHealth',
            'Pag-IBIG',
        ];
    }

    public const MIN_YOUTH_AGE = 15;
    public const MAX_YOUTH_AGE = 30;

    public static function isEligibleYouthAge(?int $age): bool
    {
        return $age !== null && $age >= self::MIN_YOUTH_AGE && $age <= self::MAX_YOUTH_AGE;
    }

    public static function calculateAgeFromDob(string $dateOfBirth): ?int
    {
        $trimmed = trim($dateOfBirth);
        if ($trimmed === '') {
            return null;
        }
        $dobObject = DateTime::createFromFormat('!Y-m-d', $trimmed);
        $dobErrors = DateTime::getLastErrors();
        if (
            !$dobObject
            || $dobObject->format('Y-m-d') !== $trimmed
            || ($dobErrors !== false && ($dobErrors['warning_count'] > 0 || $dobErrors['error_count'] > 0))
        ) {
            return null;
        }
        $today = new DateTime('today');
        if ($dobObject > $today) {
            return null;
        }
        return (int) $dobObject->diff($today)->y;
    }

    public static function ageGroupFromAge(?int $age): ?string
    {
        if ($age === null) {
            return null;
        }
        if ($age >= 15 && $age <= 17) {
            return 'Child Youth (15-17 yrs old)';
        }
        if ($age >= 18 && $age <= 24) {
            return 'Core Youth (18-24 yrs old)';
        }
        if ($age >= 25 && $age <= 30) {
            return 'Young Adult (25-30 yrs old)';
        }
        return null;
    }

    public static function formatFullName(array $row): string
    {
        $parts = array_values(array_filter([
            trim((string) ($row['first_name'] ?? '')),
            trim((string) ($row['middle_name'] ?? '')),
            trim((string) ($row['last_name'] ?? '')),
            trim((string) ($row['suffix'] ?? '')),
        ], static fn(string $part): bool => $part !== ''));

        return implode(' ', $parts);
    }
}
