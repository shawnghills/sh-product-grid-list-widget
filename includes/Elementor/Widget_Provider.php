<?php
namespace SHPGL\Product\Categories\Elementor;
/**
 * Elementor Widget Provider
 * Dependency injection container for widget registration and category setup
 *
 * @package SHPGL\Product\Categories\Elementor
 * @since 1.0.0
 */
if (!defined("ABSPATH")) {
      exit();
}



use SHPGL\Product\Categories\I18n_Manager;

class Widget_Provider
{
      /**
       * Singleton instance of the Widget Provider
       *
       * @var self|null
       */
      private static ?self $instance = null;

      /**
       * List of registered widget class names (fully qualified namespace)
       *
       * @var array
       */
      private array $widgets = [
            "SHPGL\\Product\\Categories\\Elementor\\Widgets\\Product_Grid_Widget",
            "SHPGL\\Product\\Categories\\Elementor\\Widgets\\Product_Categories_Widget",
      ];

      /**
       * Private constructor to prevent direct instantiation (singleton pattern)
       */
      private function __construct() {}

      /**
       * Get singleton instance of Widget_Provider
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
       * Initialize Elementor integration
       * Registers hooks for category creation and widget registration
       *
       * @return void
       */
      public function init(): void
      {
            // Fire action before initialization (for 3rd party extensions)
            do_action("shpgl_elementor_before_init", $this);

            // Check if Elementor is loaded and Widget_Base exists
            //            if (
            //                  !did_action("elementor/loaded") ||
            //                  !class_exists("Elementor\\Widget_Base")
            //            ) {
            //                  return;
            //            }

            // Register custom widget categories
            add_action(
                  "elementor/elements/categories_registered",
                  [$this, "add_widget_categories"],
                  10, // Removed trailing comma (compatible with PHP < 8.0)
            );

            // Register custom widgets
            add_action(
                  "elementor/widgets/register",
                  [$this, "register_widgets"],
                  10, // Removed trailing comma (compatible with PHP < 8.0)
            );

            // Fire action after initialization (for 3rd party extensions)
            do_action("shpgl_elementor_after_init", $this);
      }

      /**
       * Add custom Elementor widget categories
       * Creates main and PRO categories for the plugin's widgets
       *
       * @param \Elementor\Elements_Manager $elements_manager Elementor Elements Manager instance
       * @return void
       */
      public function add_widget_categories(
            \Elementor\Elements_Manager $elements_manager,
      ): void {
            // Defensive check: validate Elements_Manager instance
            if (!is_a($elements_manager, "\Elementor\Elements_Manager")) {
                  return;
            }

            // Filter category arguments (for 3rd party customization)
            $category_args = apply_filters("shpgl_elementor_category_args", [
                  "main" => [
                        "id" =>  "sh-product-grid-list-widget",
                        "title" =>
                              "SH Product Grid & List Widget",
                        
                        "icon" => "eicon-products",
                        "priority" => 1,
                  ],
                  "pro" => [
                        "id" => "sh-product-grid-list-widget-pro",
                        "title" =>
                              "SH Product Grid & List Widget (PRO)",
                        "icon" => "eicon-lock",
                        "priority" => 2,
                  ],
            ]);

            // Add main category (top priority in Elementor panel)
            $elements_manager->add_category(
                  $category_args["main"]["id"],
                  [
                        "title" => $category_args["main"]["title"],
                        "icon" => $category_args["main"]["icon"],
                  ],
                  $category_args["main"]["priority"],
            );

            // Add PRO subcategory (for premium widgets)
            $elements_manager->add_category(
                  $category_args["pro"]["id"],
                  [
                        "title" => $category_args["pro"]["title"],
                        "icon" => $category_args["pro"]["icon"],
                  ],
                  $category_args["pro"]["priority"],
            );

            // Fire action after adding categories (for 3rd party category extensions)
            do_action(
                  "shpgl_elementor_after_add_categories",
                  $elements_manager,
                  $category_args,
            );
      }

      /**
       * Register Elementor widgets from the widget list
       * Validates class existence before registration
       *
       * @param \Elementor\Widgets_Manager $widgets_manager Elementor Widgets Manager instance
       * @return void
       */
      public function register_widgets(
            \Elementor\Widgets_Manager $widgets_manager,
      ): void {
            // Defensive check: validate Widgets_Manager instance
            if (!is_a($widgets_manager, "\Elementor\Widgets_Manager")) {
                  return;
            }

            // Filter widget list (allow 3rd parties to add/remove widgets)
            $this->widgets = apply_filters(
                  "shpgl_elementor_widget_list",
                  $this->widgets,
            );

            // Fire action before widget registration (for pre-registration logic)
            do_action(
                  "shpgl_elementor_before_register_widgets",
                  $widgets_manager,
                  $this->widgets,
            );

            // Register each widget in the list
            foreach ($this->widgets as $widget_class) {
                  // Skip if widget class doesn't exist (log error in debug mode)
                  if (!class_exists($widget_class)) {
                       
                        continue;
                  }

                  // Create widget instance
                  $widget_instance = new $widget_class();

                  // Fire action before registering single widget
                  do_action(
                        "shpgl_elementor_before_register_widget",
                        $widgets_manager,
                        $widget_instance,
                  );

                  // Register widget with Elementor
                  $widgets_manager->register($widget_instance);

                  // Fire action after registering single widget
                  do_action(
                        "shpgl_elementor_after_register_widget",
                        $widgets_manager,
                        $widget_instance,
                  );

                  
            }

            // Fire action after all widgets are registered (for manual widget registration)
            do_action(
                  "shpgl_elementor_after_register_widgets",
                  $widgets_manager,
            );
      }
}
