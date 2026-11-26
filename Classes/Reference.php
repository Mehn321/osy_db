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
}
