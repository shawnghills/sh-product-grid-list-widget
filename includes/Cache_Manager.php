<?php
namespace SHPGL\Product\Categories;
/**
 * Multi-tier Cache Manager
 * Implements APCu (process-level) + WordPress Object Cache (Redis/Memcached)
 *
 * @package SHPGL\Product\Categories
 * @since 1.0.0
 */
if (!defined("ABSPATH")) {
      exit();
}



class Cache_Manager
{
      /**
       * Singleton instance
       *
       * @var self|null
       */
      private static ?self $instance = null;

      /**
       * Cache group (isolates our cache entries)
       *
       * @var string
       */
      private const GROUP = "shpgl_pc_cache";

      /**
       * Default TTL (5 minutes)
       *
       * @var int
       */
      private const DEFAULT_TTL = 300;

      /**
       * APCu availability flag
       *
       * @var bool
       */
      private bool $apcu_available;

      /**
       * Private constructor
       */
      private function __construct()
      {
            // Check APCu availability (CLI excluded)
            $this->apcu_available =
                  function_exists("apcu_fetch") &&
                  function_exists("apcu_store") &&
                  !(
                        php_sapi_name() === "cli" &&
                        ini_get("apc.enable_cli") != 1
                  );
      }

      /**
       * Get singleton instance
       *
       * @return self
       */
      public static function get_instance(): self
      {
            if (self::$instance === null) {
                  self::$instance = new self();
            }
            return self::$instance;
      }

      /**
       * Get cached data (APCu first, then object cache)
       *
       * @param string $key Unique cache key
       * @return mixed|null Cached data or null if not found
       */
      public function get(string $key)
      {
            // Sanitize key (prevent invalid characters)
            $key = $this->sanitize_key($key);

            // Tier 1: APCu (process-level cache)
            if ($this->apcu_available) {
                  $data = apcu_fetch($key);
                  if ($data !== false) {
                        return $data;
                  }
            }

            // Tier 2: WordPress Object Cache (Redis/Memcached)
            $data = wp_cache_get($key, self::GROUP);
            return $data !== false ? $data : null;
      }

      /**
       * Set cached data (both APCu and object cache)
       *
       * @param string $key Unique cache key
       * @param mixed $data Data to cache (must be serializable)
       * @param int|null $ttl Time to live in seconds (null = default)
       * @return bool True on success
       */
      public function set(string $key, $data, ?int $ttl = null): bool
      {
            // Sanitize key
            $key = $this->sanitize_key($key);

            // Use default TTL if not provided
            $ttl = $ttl ?? apply_filters("shpgl_cache_ttl", self::DEFAULT_TTL);

            // Tier 1: APCu (if available)
            if ($this->apcu_available) {
                  apcu_store($key, $data, $ttl);
            }

            // Tier 2: WordPress Object Cache
            return wp_cache_set($key, $data, self::GROUP, $ttl);
      }

      /**
       * Delete cached data (both tiers)
       *
       * @param string $key Cache key
       * @return bool True on success
       */
      public function delete(string $key): bool
      {
            $key = $this->sanitize_key($key);
            $success = true;

            // Tier 1: APCu
            if ($this->apcu_available) {
                  $success = apcu_delete($key) && $success;
            }

            // Tier 2: Object cache
            $success = wp_cache_delete($key, self::GROUP) && $success;

            return $success;
      }

      /**
       * Flush all cache entries in our group
       *
       * @return bool True on success
       */
      public function flush_group(): bool
      {
            // Flush APCu (prefix-based)
            if ($this->apcu_available) {
                  $cache_info = apcu_cache_info();
                  foreach ($cache_info["cache_list"] as $entry) {
                        if (str_starts_with($entry["key"], "shpgl_pc_")) {
                              apcu_delete($entry["key"]);
                        }
                  }
            }

            // Flush object cache group (WordPress 6.0+)
            if (function_exists("wp_cache_flush_group")) {
                  return call_user_func("wp_cache_flush_group", self::GROUP);
            }

            // Fallback: Delete all keys (inefficient but works)
            global $wp_object_cache;
            if (
                  is_object($wp_object_cache) &&
                  method_exists($wp_object_cache, "delete_group")
            ) {
                  $wp_object_cache->delete_group(self::GROUP);
                  return true;
            }

            return false;
      }

      /**
       * Sanitize cache key (prevent invalid characters)
       *
       * @param string $key Raw cache key
       * @return string Sanitized key
       */
      private function sanitize_key(string $key): string
      {
            // Replace invalid characters with underscores
            $key = preg_replace("/[^a-zA-Z0-9_.-]/", "_", $key);

            // Prefix with our namespace to avoid collisions
            return "sh_pc_" . $key;
      }

      /**
       * Check if APCu is available
       *
       * @return bool
       */
      public function is_apcu_available(): bool
      {
            return $this->apcu_available;
      }
}
