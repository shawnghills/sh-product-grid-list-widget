<?php
namespace SHPGL\Product\Categories;
/**
 * Core plugin singleton class
 * Manages initialization of all sub-components
 *
 * @package SHPGL\Product\Categories
 * @since 1.0.0
 */

if (!defined("ABSPATH")) {
      exit();
}



class Plugin
{
      /**
       * Singleton instance
       *
       * @var self|null
       */
      private static ?self $instance = null;

      /**
       * Sub-component instances
       *
       * @var array
       */
      private array $components = [];

      /**
       * Private constructor (singleton pattern)
       */
      private function __construct() {}

      /**
       * Prevent cloning (singleton pattern)
       */
      private function __clone() {}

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
       * Initialize all plugin components
       *
       * @return void
       */
      public function init(): void
      {
            // Verify dependencies
            if (!$this->verify_dependencies()) {
                  return;
            }

            // Initialize core components
            $this->init_components();

            // Initialize Elementor integration
            $this->init_elementor_integration();
      }

      /**
       * Verify required dependencies (WooCommerce + Elementor)
       *
       * @return bool
       */
      private function verify_dependencies(): bool
      {
            $errors = [];

            // Check WooCommerce
            if (!class_exists("WooCommerce")) {
                  $errors[] = _x(
                        "WooCommerce must be installed and activated",
                        "[dependency]",
                         "sh-product-grid-list-widget",
                  );
            }

            // Check Elementor
            if (!did_action("elementor/loaded")) {
                  $errors[] = _x(
                        "Elementor must be installed and activated",
                        "[dependency]",
                         "sh-product-grid-list-widget",
                  );
            }

            // Show errors if any
            if (!empty($errors)) {
                  add_action("admin_notices", function () use ($errors): void {
                        echo '<div class="notice notice-error"><p><strong>SH Product Grid & List Widget:</strong></p><ul>';
                        foreach ($errors as $error) {
                              echo "<li>" . esc_html($error) . "</li>";
                        }
                        echo "</ul></div>";
                  });
                  return false;
            }

            return true;
      }

      /**
       * Initialize core components
       *
       * @return void
       */
      private function init_components(): void
      {
            // Assets manager (conditional loading)
            $this->components["assets"] = Assets_Manager::get_instance();
            $this->components["assets"]->init();

            // Cache manager (multi-tier caching)
            $this->components["cache"] = Cache_Manager::get_instance();

            // AJAX controller (secure routing)
            $this->components["ajax"] = AJAX_Controller::get_instance();
            $this->components["ajax"]->init();
      }

      /**
       * Initialize Elementor integration
       *
       * @return void
       */
      private function init_elementor_integration(): void
      {
            $widget_provider_class =
                  "SHPGL\\Product\\Categories\\Elementor\\Widget_Provider";
            if (class_exists($widget_provider_class)) {
                  $widget_provider = $widget_provider_class::get_instance();
                  $widget_provider->init();
            }
      }

      /**
       * Get component instance by key
       *
       * @param string $key Component key (assets/cache/ajax)
       * @return object|null
       */
      public function get_component(string $key): ?object
      {
            return $this->components[$key] ?? null;
      }
}
