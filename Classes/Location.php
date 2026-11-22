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
}
