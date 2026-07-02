<?php
namespace SHPGL\Product\Categories;
/**
 * Internationalization manager
 * Implements three-tier translation loading with caching
 *
 * @package SHPGL\Product\Categories
 * @since 1.0.0
 */
if (!defined("ABSPATH")) {
      exit();
}



class I18n_Manager
{
      /**
       * Singleton instance
       *
       * @var self|null
       */
      private static ?self $instance = null;

      /**
       * Current locale
       *
       * @var string
       */
      private string $locale;

      /**
       * MO file cache (memory cache for translation files)
       *
       * @var array
       */
      private array $mo_file_cache = [];

      /**
       * Private constructor
       */
      private function __construct()
      {
            $this->locale = get_locale();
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
       * Load plugin textdomain with three-tier priority
       *
       * @return bool True if loaded, false otherwise
       */
      public function load_plugin_textdomain(): bool
      {
            static $loaded = null;

            // Return cached result if already loaded
            if ($loaded !== null) {
                  return $loaded;
            }

            $mofile = sprintf(
                  "%s-%s.mo",
                   "sh-product-grid-list-widget",
                  $this->locale,
            );

            // Priority 1: User custom translations (wp-content/languages/plugins/)
            $global_path = WP_LANG_DIR . "/plugins/" . $mofile;
            if ($this->mo_exists_and_valid($global_path)) {
                  $loaded = load_textdomain(
                         "sh-product-grid-list-widget",
                        $global_path,
                  );
                  $this->mo_file_cache["source"] = "global";
                  return $loaded;
            }

            // Priority 2: Premium built-in translations
            $premium_path = SHPGL_PLUGIN_DIR . "languages/premium/" . $mofile;
            if ($this->mo_exists_and_valid($premium_path)) {
                  $loaded = load_textdomain(
                         "sh-product-grid-list-widget",
                        $premium_path,
                  );
                  $this->mo_file_cache["source"] = "premium";
                  return $loaded;
            }

            // Priority 3: Community translations
            $community_path = SHPGL_PLUGIN_DIR  . "languages/" . $mofile;
            $loaded = $this->mo_exists_and_valid($community_path)
                  ? load_textdomain( "sh-product-grid-list-widget", $community_path)
                  : false;

            if ($loaded) {
                  $this->mo_file_cache["source"] = "community";
            }

            // Debug: Load POT file in WP_DEBUG mode (fallback)
            if (!$loaded && defined("WP_DEBUG") && WP_DEBUG) {
                  $pot_path =
                      SHPGL_PLUGIN_DIR  .
                        "languages/sh-product-grid-list-widget.pot";
                  if (file_exists($pot_path)) {
                        $loaded = load_textdomain(
                               "sh-product-grid-list-widget",
                              $pot_path,
                        );
                        $this->mo_file_cache["source"] = "pot";
                  }
            }

            return $loaded;
      }

      /**
       * Check if MO file exists and is valid
       *
       * @param string $path Path to MO file
       * @return bool
       */
      private function mo_exists_and_valid(string $path): bool
      {
            return file_exists($path) &&
                  is_readable($path) &&
                  filesize($path) > 0;
      }

      /**
       * Get translated control label (context-aware)
       *
       * @param string $label Label text
       * @return string Translated label
       */
      public function control_label(string $label): string
      {
             return $label;
           

      }

      /**
       * Get current locale
       *
       * @return string
       */
      public function get_locale(): string
      {
            return $this->locale;
      }
}
