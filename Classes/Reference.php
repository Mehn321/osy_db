<?php

/**
 * Reference Class
 * 
 * Handles fetching static reference data (Barangay, Skills, Education levels, etc.) used in dropdowns.
 */

class Reference
{
    private $db;
    private $table = 'system_references';
    private static array $memoryCache = [];

    public function __construct($database)
    {
        $this->db = $database;
    }

    /**
     * Get active references by category
     * 
     * @param string $category The category to fetch (e.g. 'barangay', 'primary_skill')
     * @return array
     */
    public function getByCategory($category)
    {
        if (isset(self::$memoryCache[$category])) {
            return self::$memoryCache[$category];
        }

        try {
            if (class_exists('Cache')) {
                $cache = new Cache(3600);
                $cached = $cache->get('ref_cat_' . $category);
                if ($cached !== null && is_array($cached)) {
                    return self::$memoryCache[$category] = $cached;
                }
            }
        } catch (Throwable $e) {}

        $query = "SELECT value FROM {$this->table} WHERE category = ? AND is_active = 1 ORDER BY id ASC";
        $results = $this->db->fetchAll($query, [$category], "s");
        
        $flattened = [];
        foreach ($results as $row) {
            $flattened[] = $row['value'];
        }

        self::$memoryCache[$category] = $flattened;

        try {
            if (isset($cache)) {
                $cache->set('ref_cat_' . $category, $flattened, 3600);
            }
        } catch (Throwable $e) {}
        
        return $flattened;
    }

    /**
     * Merge reference values with fallback defaults and preserve a legacy selected value.
     */
    public function getOptionsWithFallback(string $category, array $fallback, ?string $current = null): array
    {
        $items = $this->getByCategory($category);
        if (empty($items)) {
            $items = $fallback;
        }

        $out = [];
        foreach ($items as $item) {
            $val = trim((string) $item);
            if ($val !== '' && !in_array($val, $out, true)) {
                $out[] = $val;
            }
        }

        $current = trim((string) ($current ?? ''));
        if ($current !== '' && !in_array($current, $out, true)) {
            array_unshift($out, $current);
        }

        return $out;
    }

    public function getEducationLevels(?string $current = null): array
    {
        require_once __DIR__ . '/Location.php';
        return $this->getOptionsWithFallback('education_level', Location::defaultEducationLevels(), $current);
    }

    public function getGovtIdTypes(?string $current = null): array
    {
        require_once __DIR__ . '/Location.php';
        $items = $this->getByCategory('govt_id_type');
        $merged = [];
        foreach (array_merge($items, Location::defaultGovtIdTypes()) as $item) {
            $val = trim((string) $item);
            if ($val !== '' && !in_array($val, $merged, true)) {
                $merged[] = $val;
            }
        }

        $current = trim((string) ($current ?? ''));
        if ($current !== '' && !in_array($current, $merged, true)) {
            array_unshift($merged, $current);
        }

        return $merged;
    }
}
