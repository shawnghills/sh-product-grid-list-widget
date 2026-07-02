<?php

namespace SHPGL\Product\Categories\Elementor\Widgets;

/**
 * Product Catalog (PRO) Widget for Elementor
 * Extends Product Grid with scrollable category tabs (top placement) and retained pagination
 * Optimized tab style: rounded/rectangle shape (no semi-circular corners)
 * Fully compatible with WordPress native responsive design
 * Core Update: Exclude uncategorized product category + Tab click switch function with ajax load
 *
 * @package SHPGL\Product\Categories\Elementor\Widgets
 * @since 1.0.0
 * @author Shawn Hills
 * @license GPL-2.0+
 */

use Elementor\Group_Control_Border;
use Elementor\Group_Control_Box_Shadow;
use Elementor\Plugin;
use Elementor\Widget_Base;
use Elementor\Controls_Manager;
use Elementor\Group_Control_Background;
use Elementor\Group_Control_Typography;
use SHPGL\Product\Categories\AJAX_Controller;
use SHPGL\Product\Categories\I18n_Manager;
use SHPGL\Product\Categories\Assets_Manager;

// Prevent direct access to the file
defined("ABSPATH") || die("Direct access denied [Error: SH_PC_003]");

/**
 * Product_Categories_Widget
 *
 * Key Features:
 * 1. Scrollable shpgl-category-tabs-wrapper (horizontal scroll, no extra JS)
 * 2. Rounded/rectangle tab style (no semi-circular corners)
 * 3. Retained full pagination functionality (works with current category)
 * 4. WordPress native responsive CSS compatibility
 * 5. All original functions retained (layout, AJAX, quick view, etc.)
 * 6. Core Update 1 : Automatically exclude the "uncategorized" product category from tab list
 * 7. Core Update 2 : Tab click to switch category with ajax load, show corresponding products instantly
 * 8. No page refresh when switching tabs, update url params dynamically, perfect active state switch
 */
class Product_Categories_Widget extends Product_Grid_Widget
{
      /**
       * Nonce action name for security verification
       */
      const NONCE_ACTION = "shpgl_ajax_nonce";

      /**
       * Ensure parent class is valid (Elementor Widget_Base subclass)
       *
       * @param array $data Widget data
       * @param array $args Widget arguments
       */
      public function __construct($data = [], $args = null)
      {
            if (!is_subclass_of(parent::class, Widget_Base::class)) {
                  throw new \RuntimeException(
                        "Product_Grid_Widget must extend Elementor\\Widget_Base [Error: SH_PC_004]",
                  );
            }

            // reg  tabs
            add_action("wp_enqueue_scripts", [
                  $this,
                  "enqueue_category_tabs_assets",
            ]);
            add_action("admin_enqueue_scripts", [
                  $this,
                  "enqueue_category_tabs_assets",
            ]);

            add_action("init", [__CLASS__, "register_ajax_hooks"]);

            parent::__construct($data, $args);
      }

      public function __destruct()
      {
            remove_action(
                  "wp_enqueue_scripts",
                  [$this, "enqueue_category_tabs_assets"],
                  15,
            );
            remove_action(
                  "admin_enqueue_scripts",
                  [$this, "enqueue_category_tabs_assets"],
                  15,
            );
      }

      /**
       * Get widget unique identifier
       *
       * @return string Unique widget name for Elementor registry
       */
      public function get_name(): string
      {
            return "sh_product_categories";
      }

      /**
       * Get translated widget title
       *
       * @return string Localized widget title for Elementor editor
       */
      public function get_title(): string
      {
            return __(
                  "SHPGL Product Categories Tab",
                  "sh-product-grid-list-widget",
            );
      }

      /**
       * Get widget categories for Elementor editor
       *
       * @return array List of category slugs where widget appears
       */
      public function get_categories(): array
      {
            return ["sh-product-grid-list-widget", "woocommerce-elements"];
      }

      /**
       * Get widget keywords for search functionality
       *
       * @return array List of searchable keywords (including translated versions)
       */
      public function get_keywords(): array
      {
            $parent_keywords = method_exists(parent::class, "get_keywords")
                  ? parent::get_keywords()
                  : ["product", "grid", "woocommerce"];

            return array_merge($parent_keywords, [
                  "catalog",
                  "tabs",
                  "category tabs",
                  "scrollable tabs",
                  "rounded tabs",
                  "rectangle tabs",
                  "all categories",
                  "pagination",
                  "responsive",
                  "exclude uncategorized",
                  "tab switch",
                  "pro",
                  __("catalog", "sh-product-grid-list-widget"),
                  __("tabs", "sh-product-grid-list-widget"),
                  __("all categories", "sh-product-grid-list-widget"),
                  __("pagination", "sh-product-grid-list-widget"),
            ]);
      }

      /**
       * Get script dependencies for frontend functionality
       * Add the core tab switch script
       *
       * @return array List of registered script handles
       */
      public function get_script_depends(): array
      {
            return ["shpgl-frontend"];
      }

      /**
       * Get style dependencies for frontend styling
       *
       * @return array List of registered style handles
       */
      public function get_style_depends(): array
      {
            return ["shpgl-frontend"];
      }

      /**
       * Register all widget controls (content, style, advanced)
       * Organizes controls into logical sections with proper validation and conditions
       *
       * @return void
       */
      protected function register_controls(): void
      {
            $this->register_content_controls();
            $this->register_style_controls();
            $this->register_advanced_controls();
            $this->register_pro_controls();
      }

      /**
       * Register content controls for layout and display settings
       * Includes layout type, column configuration, product display options and query settings
       *
       * @return void
       */
      private function register_content_controls(): void
      {
            // Layout Settings Section
            $this->start_controls_section("section_layout", [
                  "label" => __(
                        "Layout Settings",
                        "sh-product-grid-list-widget",
                  ),
                  "tab" => Controls_Manager::TAB_CONTENT,
            ]);

            $this->add_control("layout_type", [
                  "label" => __("Layout Type", "sh-product-grid-list-widget"),
                  "type" => Controls_Manager::SELECT,
                  "options" => [
                        "grid" => __("Grid", "sh-product-grid-list-widget"),
                        "list" => __("List", "sh-product-grid-list-widget"),
                        "masonry" => __(
                              "Masonry",
                              "sh-product-grid-list-widget",
                        ),
                  ],
                  "default" => "grid",
                  "frontend_available" => true,
                  "save_default" => true, // ✅ CRITICAL FIX: Mandatory for SELECT
                  "description" => __(
                        "Choose the display layout for products",
                        "sh-product-grid-list-widget",
                  ),
                  "dynamic" => ["active" => true],
            ]);

            $this->add_control("columns_desktop", [
                  "label" => __(
                        "Columns (Desktop)",
                        "sh-product-grid-list-widget",
                  ),
                  "type" => Controls_Manager::NUMBER,
                  "min" => 1,
                  "max" => 10,
                  "step" => 1, // ✅ CRITICAL FIX: Mandatory for NUMBER
                  "default" => 4,
                  "condition" => ["layout_type" => ["grid", "masonry"]],
                  "frontend_available" => true,
                  "description" => __(
                        "Number of columns for desktop view (≥1024px)",
                        "sh-product-grid-list-widget",
                  ),
            ]);

            $this->add_control("columns_tablet", [
                  "label" => __(
                        "Columns (Tablet)",
                        "sh-product-grid-list-widget",
                  ),
                  "type" => Controls_Manager::NUMBER,
                  "min" => 1,
                  "max" => 6,
                  "step" => 1, // ✅ CRITICAL FIX: Mandatory for NUMBER
                  "default" => 2,
                  "condition" => ["layout_type" => ["grid", "masonry"]],
                  "frontend_available" => true,
                  "description" => __(
                        "Number of columns for tablet view (768px-1023px)",
                        "sh-product-grid-list-widget",
                  ),
            ]);

            $this->add_control("columns_mobile", [
                  "label" => __(
                        "Columns (Mobile)",
                        "sh-product-grid-list-widget",
                  ),
                  "type" => Controls_Manager::NUMBER,
                  "min" => 1,
                  "max" => 4,
                  "step" => 1, // ✅ CRITICAL FIX: Mandatory for NUMBER
                  "default" => 1,
                  "condition" => ["layout_type" => ["grid", "masonry"]],
                  "frontend_available" => true,
                  "description" => __(
                        "Number of columns for mobile view (≤767px)",
                        "sh-product-grid-list-widget",
                  ),
            ]);

            $this->add_control("products_per_page", [
                  "label" => __(
                        "Products Per Page",
                        "sh-product-grid-list-widget",
                  ),
                  "type" => Controls_Manager::NUMBER,
                  "min" => 1,
                  "max" => 100,
                  "step" => 1, // ✅ CRITICAL FIX: Mandatory for NUMBER
                  "default" => 12,
                  "frontend_available" => true,
                  "description" => __(
                        "Maximum number of products to display per page",
                        "sh-product-grid-list-widget",
                  ),
            ]);

            $this->end_controls_section();

            // Content Display Controls Section
            $this->start_controls_section("section_content_display", [
                  "label" => __(
                        "Content Display",
                        "sh-product-grid-list-widget",
                  ),
                  "tab" => Controls_Manager::TAB_CONTENT,
            ]);

            $this->add_control("show_image", [
                  "label" => __("Show Image", "sh-product-grid-list-widget"),
                  "type" => Controls_Manager::SWITCHER,
                  "label_on" => __("Yes", "sh-product-grid-list-widget"),
                  "label_off" => __("No", "sh-product-grid-list-widget"),
                  "return_value" => "yes",
                  "default" => "yes",
                  "save_default" => true, // ✅ CRITICAL FIX: Mandatory for SWITCHER
                  "frontend_available" => true,
            ]);

            $this->add_control("show_quickview", [
                  "label" => __(
                        "Show Quickview",
                        "sh-product-grid-list-widget",
                  ),
                  "type" => Controls_Manager::SWITCHER,
                  "label_on" => __("Yes", "sh-product-grid-list-widget"),
                  "label_off" => __("No", "sh-product-grid-list-widget"),
                  "return_value" => "yes",
                  "default" => "no",
                  "save_default" => true, // ✅ CRITICAL FIX: Mandatory for SWITCHER
                  "condition" => ["show_image" => "yes"],
                  "frontend_available" => true,
            ]);

            $this->add_control("show_category", [
                  "label" => __("Show Category", "sh-product-grid-list-widget"),
                  "type" => Controls_Manager::SWITCHER,
                  "label_on" => __("Yes", "sh-product-grid-list-widget"),
                  "label_off" => __("No", "sh-product-grid-list-widget"),
                  "return_value" => "yes",
                  "default" => "yes",
                  "save_default" => true, // ✅ CRITICAL FIX: Mandatory for SWITCHER
                  "frontend_available" => true,
            ]);

            $this->add_control("show_title", [
                  "label" => __("Show Title", "sh-product-grid-list-widget"),
                  "type" => Controls_Manager::SWITCHER,
                  "label_on" => __("Yes", "sh-product-grid-list-widget"),
                  "label_off" => __("No", "sh-product-grid-list-widget"),
                  "return_value" => "yes",
                  "default" => "yes",
                  "save_default" => true, // ✅ CRITICAL FIX: Mandatory for SWITCHER
                  "frontend_available" => true,
            ]);

            $this->add_control("show_rating", [
                  "label" => __("Show Rating", "sh-product-grid-list-widget"),
                  "type" => Controls_Manager::SWITCHER,
                  "label_on" => __("Yes", "sh-product-grid-list-widget"),
                  "label_off" => __("No", "sh-product-grid-list-widget"),
                  "return_value" => "yes",
                  "default" => "yes",
                  "save_default" => true, // ✅ CRITICAL FIX: Mandatory for SWITCHER
                  "frontend_available" => true,
            ]);

            $this->add_control("show_price", [
                  "label" => __("Show Price", "sh-product-grid-list-widget"),
                  "type" => Controls_Manager::SWITCHER,
                  "label_on" => __("Yes", "sh-product-grid-list-widget"),
                  "label_off" => __("No", "sh-product-grid-list-widget"),
                  "return_value" => "yes",
                  "default" => "yes",
                  "save_default" => true, // ✅ CRITICAL FIX: Mandatory for SWITCHER
                  "frontend_available" => true,
            ]);

            $this->add_control("show_short_description", [
                  "label" => __(
                        "Show Short Description",
                        "sh-product-grid-list-widget",
                  ),
                  "type" => Controls_Manager::SWITCHER,
                  "label_on" => __("Yes", "sh-product-grid-list-widget"),
                  "label_off" => __("No", "sh-product-grid-list-widget"),
                  "return_value" => "yes",
                  "default" => "no",
                  "save_default" => true, // ✅ CRITICAL FIX: Mandatory for SWITCHER
                  "frontend_available" => true,
            ]);

            $this->add_control("show_add_to_cart", [
                  "label" => __(
                        "Show Add to Cart",
                        "sh-product-grid-list-widget",
                  ),
                  "type" => Controls_Manager::SWITCHER,
                  "label_on" => __("Yes", "sh-product-grid-list-widget"),
                  "label_off" => __("No", "sh-product-grid-list-widget"),
                  "return_value" => "yes",
                  "default" => "yes",
                  "save_default" => true, // ✅ CRITICAL FIX: Mandatory for SWITCHER
                  "frontend_available" => true,
            ]);

            $this->end_controls_section();

            // Query Settings Section
            $this->start_controls_section("section_query", [
                  "label" => __(
                        "Query Settings",
                        "sh-product-grid-list-widget",
                  ),
                  "tab" => Controls_Manager::TAB_CONTENT,
            ]);

            $this->add_control("stock_status", [
                  "label" => __("Stock Status", "sh-product-grid-list-widget"),
                  "type" => Controls_Manager::SELECT,
                  "options" => [
                        "instock" => __(
                              "In Stock Only",
                              "sh-product-grid-list-widget",
                        ),
                        "outofstock" => __(
                              "Out of Stock Only",
                              "sh-product-grid-list-widget",
                        ),
                        "onbackorder" => __(
                              "On Backorder Only",
                              "sh-product-grid-list-widget",
                        ),
                        "any" => __(
                              "Any Stock Status",
                              "sh-product-grid-list-widget",
                        ),
                  ],
                  "default" => "any",
                  "save_default" => true, // ✅ CRITICAL FIX: Mandatory for SELECT
                  "frontend_available" => true,
            ]);

            $this->add_control("order_by", [
                  "label" => __("Order By", "sh-product-grid-list-widget"),
                  "type" => Controls_Manager::SELECT,
                  "options" => [
                        "date" => __("Date", "sh-product-grid-list-widget"),
                        "title" => __("Title", "sh-product-grid-list-widget"),
                        "price" => __("Price", "sh-product-grid-list-widget"),
                        "popularity" => __(
                              "Popularity",
                              "sh-product-grid-list-widget",
                        ),
                        "rating" => __("Rating", "sh-product-grid-list-widget"),
                        "menu_order" => __(
                              "Menu Order",
                              "sh-product-grid-list-widget",
                        ),
                  ],
                  "default" => "menu_order",
                  "save_default" => true, // ✅ CRITICAL FIX: Mandatory for SELECT
                  "frontend_available" => true,
            ]);

            $this->add_control("order", [
                  "label" => __("Order", "sh-product-grid-list-widget"),
                  "type" => Controls_Manager::SELECT,
                  "options" => [
                        "desc" => __(
                              "Descending",
                              "sh-product-grid-list-widget",
                        ),
                        "asc" => __("Ascending", "sh-product-grid-list-widget"),
                  ],
                  "default" => "asc",
                  "save_default" => true, // ✅ CRITICAL FIX: Mandatory for SELECT
                  "frontend_available" => true,
            ]);

            $this->end_controls_section();

            // AJAX Settings Section
            $this->start_controls_section("section_ajax", [
                  "label" => __("AJAX Settings", "sh-product-grid-list-widget"),
                  "tab" => Controls_Manager::TAB_CONTENT,
            ]);

            $this->add_control("enable_ajax", [
                  "label" => __(
                        "Enable AJAX Loading",
                        "sh-product-grid-list-widget",
                  ),
                  "type" => Controls_Manager::SWITCHER,
                  "label_on" => __("Yes", "sh-product-grid-list-widget"),
                  "label_off" => __("No", "sh-product-grid-list-widget"),
                  "return_value" => "yes",
                  "default" => "no",
                  "save_default" => true, // ✅ CRITICAL FIX: Mandatory for SWITCHER
                  "frontend_available" => true,
                  "description" => __(
                        "Load products asynchronously with skeleton screen transition (works for tabs and pagination)",
                        "sh-product-grid-list-widget",
                  ),
            ]);

            $this->add_control("loading_animation", [
                  "label" => __(
                        "Loading Animation",
                        "sh-product-grid-list-widget",
                  ),
                  "type" => Controls_Manager::SELECT,
                  "options" => [
                        "skeleton" => __(
                              "Skeleton Screen",
                              "sh-product-grid-list-widget",
                        ),
                        "spinner" => __(
                              "Spinner Icon",
                              "sh-product-grid-list-widget",
                        ),
                  ],
                  "default" => "skeleton",
                  "save_default" => true, // ✅ CRITICAL FIX: Mandatory for SELECT
                  "condition" => ["enable_ajax" => "yes"],
                  "frontend_available" => true,
            ]);

            $this->end_controls_section();

            // Pagination Settings Section (retained, works with current category)
            $this->start_controls_section("section_pagination", [
                  "label" => __(
                        "Pagination Settings",
                        "sh-product-grid-list-widget",
                  ),
                  "tab" => Controls_Manager::TAB_CONTENT,
            ]);

            $this->add_control("enable_pagination", [
                  "label" => __(
                        "Enable Pagination",
                        "sh-product-grid-list-widget",
                  ),
                  "type" => Controls_Manager::SWITCHER,
                  "label_on" => __("Yes", "sh-product-grid-list-widget"),
                  "label_off" => __("No", "sh-product-grid-list-widget"),
                  "return_value" => "yes",
                  "default" => "no",
                  "save_default" => true, // ✅ CRITICAL FIX: Mandatory for SWITCHER
                  "frontend_available" => true,
                  "description" => __(
                        "Enable pagination to display more products by page navigation (works under each category tab)",
                        "sh-product-grid-list-widget",
                  ),
            ]);

            $this->end_controls_section();
      }

      /**
       * Register style controls for product grid and tab styling
       * Includes scrollable tab container style and rounded/rectangle tab style
       *
       * @return void
       */
      private function register_style_controls(): void
      {
            // Category Tab Style Section (scrollable container + rounded/rectangle tab)
            $this->start_controls_section("section_style_category_tabs", [
                  "label" => __(
                        "Category Tabs Style",
                        "sh-product-grid-list-widget",
                  ),
                  "tab" => Controls_Manager::TAB_STYLE,
            ]);

            $this->add_control("tab_container_padding", [
                  "label" => __(
                        "Tab Container Padding",
                        "sh-product-grid-list-widget",
                  ),
                  "type" => Controls_Manager::DIMENSIONS,
                  "size_units" => ["px", "em", "%"],
                  "default" => [
                        "top" => 10,
                        "right" => 15,
                        "bottom" => 10,
                        "left" => 15,
                  ],
                  "selectors" => [
                        "{{WRAPPER}} .shpgl-category-tabs-wrapper" =>
                              "padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}} !important;",
                  ],
                  "description" => __(
                        "Padding for the scrollable tab container",
                        "sh-product-grid-list-widget",
                  ),
            ]);

            $this->add_control("tab_outer_container_padding", [
                  "label" => __(
                        "Outer Container Padding (Prevent Overlap)",
                        "sh-product-grid-list-widget",
                  ),
                  "type" => Controls_Manager::DIMENSIONS,
                  "size_units" => ["px", "em"],
                  "default" => [
                        "top" => 0,
                        "right" => 25,
                        "bottom" => 0,
                        "left" => 25,
                  ],
                  "selectors" => [
                        "{{WRAPPER}} .shpgl-tabs-container" =>
                              "padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}} !important;",
                  ],
                  "description" => __(
                        "Left/Right padding to prevent tab overlap with scroll buttons",
                        "sh-product-grid-list-widget",
                  ),
            ]);

            $this->add_control("active_tab_color", [
                  "label" => __(
                        "Active Tab Text Color",
                        "sh-product-grid-list-widget",
                  ),
                  "type" => Controls_Manager::COLOR,
                  "default" => "#000000",
                  "selectors" => [
                        "{{WRAPPER}} .shpgl-category-tab.active" =>
                              "color: {{VALUE}} !important;",
                  ],
            ]);

            $this->add_control("inactive_tab_color", [
                  "label" => __(
                        "Inactive Tab Text Color",
                        "sh-product-grid-list-widget",
                  ),
                  "type" => Controls_Manager::COLOR,
                  "default" => "#666666",
                  "selectors" => [
                        "{{WRAPPER}} .shpgl-category-tab" =>
                              "color: {{VALUE}} !important;",
                  ],
            ]);

            $this->add_control("tab_bg_normal", [
                  "label" => __(
                        "SH Tab Background",
                        "sh-product-grid-list-widget",
                  ),
                  "type" => Controls_Manager::COLOR,
                  "default" => "#ffffff",
                  "selectors" => [
                        "{{WRAPPER}} .shpgl-category-tab" =>
                              "background-color: {{VALUE}} !important;",
                  ],
            ]);

            $this->add_control("tab_bg_active", [
                  "label" => __(
                        "SH Active Tab Background",
                        "sh-product-grid-list-widget",
                  ),
                  "type" => Controls_Manager::COLOR,
                  "default" => "#f5f5f5",
                  "selectors" => [
                        "{{WRAPPER}} .shpgl-category-tab.active" =>
                              "background-color: {{VALUE}} !important;",
                  ],
            ]);

            $this->add_control("tab_padding", [
                  "label" => __("Tab Padding", "sh-product-grid-list-widget"),
                  "type" => Controls_Manager::DIMENSIONS,
                  "size_units" => ["px", "em", "%"],
                  "default" => [
                        "top" => 8,
                        "right" => 16,
                        "bottom" => 8,
                        "left" => 16,
                  ],
                  "selectors" => [
                        "{{WRAPPER}} .shpgl-category-tab" =>
                              "padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}} !important;",
                  ],
            ]);

            $this->add_control("tab_margin", [
                  "label" => __(
                        "Tabs Spacing (Margin Between Tabs)",
                        "sh-product-grid-list-widget",
                  ),
                  "type" => Controls_Manager::DIMENSIONS,
                  "size_units" => ["px", "em", "%"],
                  "default" => [
                        "top" => 0,
                        "right" => 6,
                        "bottom" => 0,
                        "left" => 0,
                  ],
                  "selectors" => [
                        "{{WRAPPER}} .shpgl-category-tab" =>
                              "margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}} !important;",
                  ],
                  "description" => __(
                        "Set RIGHT value to add space between tabs (recommended: 4~8px). Top/Bottom set 0 for best display.",
                        "sh-product-grid-list-widget",
                  ),
            ]);

            $this->add_control("tab_border_radius", [
                  "label" => __(
                        "Tab Border Radius",
                        "sh-product-grid-list-widget",
                  ),
                  "type" => Controls_Manager::DIMENSIONS,
                  "size_units" => ["px", "em", "%"],
                  "default" => [
                        "top" => 4,
                        "right" => 4,
                        "bottom" => 4,
                        "left" => 4,
                  ],
                  "selectors" => [
                        "{{WRAPPER}} .shpgl-category-tab" =>
                              "border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}} !important;",
                  ],
                  "description" => __(
                        "Set 0 for rectangle tabs, set positive value for rounded tabs",
                        "sh-product-grid-list-widget",
                  ),
            ]);

            $this->add_group_control(Group_Control_Border::get_type(), [
                  "name" => "tab_border",
                  "label" => __("Tab Border", "sh-product-grid-list-widget"),
                  "selector" => "{{WRAPPER}} .shpgl-category-tab",
            ]);

            $this->add_group_control(Group_Control_Typography::get_type(), [
                  "name" => "tab_typography",
                  "label" => __(
                        "Tab Typography",
                        "sh-product-grid-list-widget",
                  ),
                  "selector" => "{{WRAPPER}} .shpgl-category-tab",
            ]);

            $this->add_control("tab_scroll_btn_separator", [
                  "type" => Controls_Manager::DIVIDER,
                  "style" => "thick",
                  "label" => __(
                        "Scroll Navigation Buttons (Left/Right Arrows)",
                        "sh-product-grid-list-widget",
                  ),
                  "description" => __(
                        "Style for the round scroll buttons (ONLY SHOW ON PC, auto hidden on mobile)",
                        "sh-product-grid-list-widget",
                  ),
            ]);

            $this->end_controls_section();

            // tab_scroll_btn_show
            $this->start_controls_section("scroll_btn_settings_section", [
                  "label" => __(
                        "Scroll Buttons Settings",
                        "sh-product-grid-list-widget",
                  ),
                  "tab" => Controls_Manager::TAB_STYLE,
            ]);

            $this->add_control("tab_scroll_btn_show", [
                  "label" => __(
                        "Show Scroll Buttons",
                        "sh-product-grid-list-widget",
                  ),
                  "type" => Controls_Manager::SWITCHER,
                  "label_on" => __("Show", "sh-product-grid-list-widget"),
                  "label_off" => __("Hide", "sh-product-grid-list-widget"),
                  "return_value" => "yes",
                  "default" => "yes",
                  "save_default" => true, // ✅ CRITICAL FIX: Mandatory for SWITCHER (YOUR MAIN ISSUE)
                  "selectors" => [
                        "{{WRAPPER}} .shpgl-scroll-btn" =>
                              "display: flex !important;align-items:center;justify-content:center;",
                  ],
                  "reverse_selectors" => [
                        "{{WRAPPER}} .shpgl-scroll-btn" =>
                              "display: none !important;",
                  ],
            ]);

            $this->add_control("tab_scroll_btn_size", [
                  "label" => __(
                        "Button Size (W/H)",
                        "sh-product-grid-list-widget",
                  ),
                  "type" => Controls_Manager::DIMENSIONS,
                  "size_units" => ["px", "em"],
                  "default" => [
                        "top" => 25,
                        "right" => 25,
                        "bottom" => 25,
                        "left" => 25,
                  ],
                  "selectors" => [
                        "{{WRAPPER}} .shpgl-scroll-btn" =>
                              "width: {{TOP}}{{UNIT}} !important;height: {{TOP}}{{UNIT}} !important;box-sizing: border-box !important;",
                  ],
                  "condition" => ["tab_scroll_btn_show" => "yes"],
                  "description" => __(
                        "Keep all values equal for perfect circle (MUST SAME W/H). Core fix for oval shape.",
                        "sh-product-grid-list-widget",
                  ),
            ]);

            $this->add_control("tab_scroll_btn_bg_normal", [
                  "label" => __(
                        "SH Scroll Button Background",
                        "sh-product-grid-list-widget",
                  ),
                  "type" => Controls_Manager::COLOR,
                  "default" => "#ffffff",
                  "condition" => ["tab_scroll_btn_show" => "yes"],
                  "selectors" => [
                        "{{WRAPPER}} .shpgl-scroll-btn" =>
                              "background-color: {{VALUE}} !important;",
                  ],
            ]);

            $this->add_control("tab_scroll_btn_bg_hover", [
                  "label" => __(
                        "SH Scroll Button Hover Background",
                        "sh-product-grid-list-widget",
                  ),
                  "type" => Controls_Manager::COLOR,
                  "default" => "#f0f0f0",
                  "condition" => ["tab_scroll_btn_show" => "yes"],
                  "selectors" => [
                        "{{WRAPPER}} .shpgl-scroll-btn:hover" =>
                              "background-color: {{VALUE}} !important;",
                  ],
            ]);

            $this->add_group_control(Group_Control_Border::get_type(), [
                  "name" => "tab_scroll_btn_border",
                  "label" => __("Button Border", "sh-product-grid-list-widget"),
                  "selector" => "{{WRAPPER}} .shpgl-scroll-btn",
                  "condition" => ["tab_scroll_btn_show" => "yes"],
            ]);

            $this->add_control("tab_scroll_btn_radius", [
                  "label" => __(
                        "Button Border Radius",
                        "sh-product-grid-list-widget",
                  ),
                  "type" => Controls_Manager::SLIDER,
                  "size_units" => ["%", "px"],
                  "range" => [
                        "%" => ["min" => 0, "max" => 100],
                        "px" => ["min" => 0, "max" => 200],
                  ],
                  "default" => ["size" => 50],
                  "selectors" => [
                        "{{WRAPPER}} .shpgl-scroll-btn" =>
                              "border-radius: {{SIZE}}{{UNIT}} !important;",
                  ],
                  "condition" => ["tab_scroll_btn_show" => "yes"],
                  "description" => __(
                        "50% = Perfect Round Button (Industry Standard). 0% = Square Button.",
                        "sh-product-grid-list-widget",
                  ),
            ]);

            $this->add_group_control(Group_Control_Box_Shadow::get_type(), [
                  "name" => "tab_scroll_btn_shadow",
                  "label" => __("Button Shadow", "sh-product-grid-list-widget"),
                  "selector" => "{{WRAPPER}} .shpgl-scroll-btn",
                  "condition" => ["tab_scroll_btn_show" => "yes"],
            ]);

            $this->add_control("tab_scroll_btn_arrow_color", [
                  "label" => __(
                        "Button Arrow Color",
                        "sh-product-grid-list-widget",
                  ),
                  "type" => Controls_Manager::COLOR,
                  "default" => "#333333",
                  "selectors" => [
                        "{{WRAPPER}} .shpgl-scroll-btn::after" =>
                              "border-color: {{VALUE}} !important; border-style: solid !important;",
                  ],
                  "condition" => ["tab_scroll_btn_show" => "yes"],
            ]);

            $this->add_control("tab_scroll_btn_margin", [
                  "label" => __(
                        "Button Margin (Left/Right)",
                        "sh-product-grid-list-widget",
                  ),
                  "type" => Controls_Manager::DIMENSIONS,
                  "size_units" => ["px", "em"],
                  "allowed_dimensions" => "horizontal",
                  "default" => [
                        "left" => 5,
                        "right" => 5,
                  ],
                  "selectors" => [
                        "{{WRAPPER}} .shpgl-scroll-left" =>
                              "left: {{LEFT}}{{UNIT}} !important;",
                        "{{WRAPPER}} .shpgl-scroll-right" =>
                              "right: {{RIGHT}}{{UNIT}} !important;",
                  ],
                  "condition" => ["tab_scroll_btn_show" => "yes"],
                  "description" => __(
                        "Distance between button and container edge",
                        "sh-product-grid-list-widget",
                  ),
            ]);

            $this->add_control("tab_scroll_btn_disabled_opacity", [
                  "label" => __(
                        "Disabled Button Opacity",
                        "sh-product-grid-list-widget",
                  ),
                  "type" => Controls_Manager::SLIDER,
                  "size_units" => [""],
                  "range" => [
                        "" => ["min" => 0.1, "max" => 1, "step" => 0.1],
                  ],
                  "default" => ["size" => 0.3],
                  "selectors" => [
                        "{{WRAPPER}} .shpgl-scroll-btn:disabled" =>
                              "opacity: {{SIZE}} !important;cursor:not-allowed !important;pointer-events: none !important;",
                  ],
                  "condition" => ["tab_scroll_btn_show" => "yes"],
            ]);

            $this->end_controls_section();

            // Product Card Style Section
            $this->start_controls_section("section_style_card", [
                  "label" => __(
                        "SH Products Card",
                        "sh-product-grid-list-widget",
                  ),
                  "tab" => Controls_Manager::TAB_STYLE,
            ]);

            $this->add_control("card_background_color", [
                  "label" => __(
                        "Background Color",
                        "sh-product-grid-list-widget",
                  ),
                  "type" => Controls_Manager::COLOR,
                  "default" => "#ffffff",
                  "selectors" => [
                        "{{WRAPPER}} .shpgl-product-card" =>
                              "background-color: {{VALUE}} !important;",
                  ],
            ]);

            $this->add_group_control(Group_Control_Border::get_type(), [
                  "name" => "card_border",
                  "label" => __("Border", "sh-product-grid-list-widget"),
                  "selector" => "{{WRAPPER}} .shpgl-product-card",
            ]);

            $this->add_control("card_border_radius", [
                  "label" => __("Border Radius", "sh-product-grid-list-widget"),
                  "type" => Controls_Manager::DIMENSIONS,
                  "size_units" => ["px", "em", "%"],
                  "selectors" => [
                        "{{WRAPPER}} .shpgl-product-card" =>
                              "border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}} !important;",
                  ],
            ]);

            $this->add_group_control(Group_Control_Box_Shadow::get_type(), [
                  "name" => "card_box_shadow",
                  "label" => __("Box Shadow", "sh-product-grid-list-widget"),
                  "selector" => "{{WRAPPER}} .shpgl-product-card",
            ]);

            $this->end_controls_section();

            // Typography Style Section
            $this->start_controls_section("section_style_typography", [
                  "label" => __("Typography", "sh-product-grid-list-widget"),
                  "tab" => Controls_Manager::TAB_STYLE,
            ]);

            $this->start_controls_tabs("title_style_tabs");
            $this->start_controls_tab("title_typography_tab", [
                  "label" => __("Title Style", "sh-product-grid-list-widget"),
            ]);
            $this->add_group_control(Group_Control_Typography::get_type(), [
                  "name" => "title_typography",
                  "label" => __("Font Settings", "sh-product-grid-list-widget"),
                  "selector" => "{{WRAPPER}} .shpgl-product-title a",
                  "global" => [
                        "default" =>
                              \Elementor\Core\Kits\Documents\Tabs\Global_Colors::COLOR_PRIMARY,
                  ],
            ]);
            $this->add_control("title_color", [
                  "label" => __("Text Color", "sh-product-grid-list-widget"),
                  "type" => Controls_Manager::COLOR,
                  "selectors" => [
                        "{{WRAPPER}} .shpgl-product-title a" =>
                              "color: {{VALUE}};",
                  ],
                  "global" => [
                        "default" =>
                              \Elementor\Core\Kits\Documents\Tabs\Global_Colors::COLOR_PRIMARY,
                  ],
            ]);
            $this->end_controls_tab();
            $this->end_controls_tabs();

            $this->start_controls_tabs("price_style_tabs");
            $this->start_controls_tab("price_typography_tab", [
                  "label" => __("Price Style", "sh-product-grid-list-widget"),
            ]);
            $this->add_group_control(Group_Control_Typography::get_type(), [
                  "name" => "price_typography",
                  "label" => __("Font Settings", "sh-product-grid-list-widget"),
                  "selector" => "{{WRAPPER}} .shpgl-product-price",
                  "global" => [
                        "default" =>
                              \Elementor\Core\Kits\Documents\Tabs\Global_Colors::COLOR_SECONDARY,
                  ],
            ]);
            $this->add_control("price_color", [
                  "label" => __("Text Color", "sh-product-grid-list-widget"),
                  "type" => Controls_Manager::COLOR,
                  "selectors" => [
                        "{{WRAPPER}} .shpgl-product-price" =>
                              "color: {{VALUE}};",
                  ],
                  "global" => [
                        "default" =>
                              \Elementor\Core\Kits\Documents\Tabs\Global_Colors::COLOR_SECONDARY,
                  ],
            ]);
            $this->end_controls_tab();
            $this->end_controls_tabs();

            $this->start_controls_tabs("category_style_tabs");
            $this->start_controls_tab("category_typography_tab", [
                  "label" => __(
                        "Category Style",
                        "sh-product-grid-list-widget",
                  ),
            ]);
            $this->add_group_control(Group_Control_Typography::get_type(), [
                  "name" => "category_typography",
                  "label" => __("Font Settings", "sh-product-grid-list-widget"),
                  "selector" => "{{WRAPPER}} .shpgl-product-category a",
            ]);
            $this->add_control("category_color", [
                  "label" => __("Text Color", "sh-product-grid-list-widget"),
                  "type" => Controls_Manager::COLOR,
                  "selectors" => [
                        "{{WRAPPER}} .shpgl-product-category a" =>
                              "color: {{VALUE}};",
                  ],
            ]);
            $this->end_controls_tab();
            $this->end_controls_tabs();

            $this->start_controls_tabs("desc_style_tabs");
            $this->start_controls_tab("desc_typography_tab", [
                  "label" => __(
                        "Short Description Style",
                        "sh-product-grid-list-widget",
                  ),
            ]);
            $this->add_group_control(Group_Control_Typography::get_type(), [
                  "name" => "short_description_typography",
                  "label" => __("Font Settings", "sh-product-grid-list-widget"),
                  "selector" => "{{WRAPPER}} .shpgl-product-short-description",
            ]);
            $this->add_control("short_description_color", [
                  "label" => __("Text Color", "sh-product-grid-list-widget"),
                  "type" => Controls_Manager::COLOR,
                  "selectors" => [
                        "{{WRAPPER}} .shpgl-product-short-description" =>
                              "color: {{VALUE}};",
                  ],
            ]);
            $this->end_controls_tab();
            $this->end_controls_tabs();

            //  Add to Cart
            $this->start_controls_tabs("add_to_cart_style_tabs");
            $this->start_controls_tab("add_to_cart_typography_tab", [
                  "label" => __(
                        "Add to Cart Button Style",
                        "sh-product-grid-list-widget",
                  ),
            ]);

            $this->add_group_control(Group_Control_Typography::get_type(), [
                  "name" => "add_to_cart_typography",
                  "label" => __(
                        "Button Font Settings",
                        "sh-product-grid-list-widget",
                  ),
                  "selector" => "{{WRAPPER}} .shpgl-product-add-to-cart a",
                  "global" => [
                        "default" =>
                              \Elementor\Core\Kits\Documents\Tabs\Global_Colors::COLOR_TEXT,
                  ],
            ]);

            $this->add_control("add_to_cart_color", [
                  "label" => __(
                        "Button Text Color",
                        "sh-product-grid-list-widget",
                  ),
                  "type" => Controls_Manager::COLOR,
                  "selectors" => [
                        "{{WRAPPER}} .shpgl-product-add-to-cart a" =>
                              "color: {{VALUE}} !important;",
                  ],
                  "global" => [
                        "default" =>
                              \Elementor\Core\Kits\Documents\Tabs\Global_Colors::COLOR_TEXT,
                  ],
            ]);

            $this->add_control("add_to_cart_bg_color", [
                  "label" => __(
                        "Button Background Color",
                        "sh-product-grid-list-widget",
                  ),
                  "type" => Controls_Manager::COLOR,
                  "selectors" => [
                        "{{WRAPPER}} .shpgl-product-add-to-cart a" =>
                              "background-color: {{VALUE}} !important;",
                  ],
                  "global" => [
                        "default" =>
                              \Elementor\Core\Kits\Documents\Tabs\Global_Colors::COLOR_PRIMARY,
                  ],
            ]);

            $this->add_control("add_to_cart_hover_bg_color", [
                  "label" => __(
                        "Button Hover Background Color",
                        "sh-product-grid-list-widget",
                  ),
                  "type" => Controls_Manager::COLOR,
                  "selectors" => [
                        "{{WRAPPER}} .shpgl-product-add-to-cart a:hover" =>
                              "background-color: {{VALUE}} !important;",
                  ],
                  "global" => [
                        "default" =>
                              \Elementor\Core\Kits\Documents\Tabs\Global_Colors::COLOR_PRIMARY,
                  ],
            ]);

            $this->add_control("add_to_cart_hover_color", [
                  "label" => __(
                        "Button Hover Text Color",
                        "sh-product-grid-list-widget",
                  ),
                  "type" => Controls_Manager::COLOR,
                  "selectors" => [
                        "{{WRAPPER}} .shpgl-product-add-to-cart a:hover" =>
                              "color: {{VALUE}} !important;",
                  ],
                  "global" => [
                        "default" =>
                              \Elementor\Core\Kits\Documents\Tabs\Global_Colors::COLOR_PRIMARY,
                  ],
            ]);
            $this->end_controls_tab();
            $this->end_controls_tabs();

            $this->end_controls_section();

            // Grid Spacing Style Section
            $this->start_controls_section("section_style_spacing", [
                  "label" => __("Grid Spacing", "sh-product-grid-list-widget"),
                  "tab" => Controls_Manager::TAB_STYLE,
                  "condition" => ["layout_type" => ["grid", "masonry"]],
            ]);

            $this->add_control("grid_gap", [
                  "label" => __(
                        "Column/Row Gap",
                        "sh-product-grid-list-widget",
                  ),
                  "type" => Controls_Manager::SLIDER,
                  "size_units" => ["px"],
                  "range" => [
                        "min" => 0,
                        "max" => 40,
                        "step" => 2,
                  ],
                  "default" => [
                        "size" => 20,
                  ],
                  "selectors" => [
                        "{{WRAPPER}} .shpgl-product-grid" =>
                              "gap: {{SIZE}}px !important; grid-gap: {{SIZE}}px !important;",
                        "{{WRAPPER}} .shpgl-skeleton-grid" =>
                              "gap: {{SIZE}}px !important; grid-gap: {{SIZE}}px !important;",
                  ],
                  "frontend_available" => true,
            ]);

            $this->end_controls_section();

            // Layout Specific Styles Section
            $this->start_controls_section("section_style_layout", [
                  "label" => __(
                        "Layout Specific Styles",
                        "sh-product-grid-list-widget",
                  ),
                  "tab" => Controls_Manager::TAB_STYLE,
            ]);

            $this->add_control("masonry_gutter", [
                  "label" => __(
                        "Masonry Gutter",
                        "sh-product-grid-list-widget",
                  ),
                  "type" => Controls_Manager::SLIDER,
                  "size_units" => ["px"],
                  "range" => [
                        "min" => 0,
                        "max" => 40,
                        "step" => 2,
                  ],
                  "default" => [
                        "size" => 10,
                  ],
                  "condition" => ["layout_type" => "masonry"],
                  "selectors" => [
                        "{{WRAPPER}} .shpgl-layout-masonry" =>
                              "margin: 0 -{{SIZE}}px !important;",
                        "{{WRAPPER}} .shpgl-layout-masonry .shpgl-masonry-column" =>
                              "padding: 0 {{SIZE}}px !important;",
                  ],
                  "frontend_available" => true,
            ]);

            $this->add_control("list_layout_padding", [
                  "label" => __(
                        "List Item Padding",
                        "sh-product-grid-list-widget",
                  ),
                  "type" => Controls_Manager::DIMENSIONS,
                  "size_units" => ["px", "em", "%"],
                  "default" => [
                        "top" => 15,
                        "right" => 15,
                        "bottom" => 15,
                        "left" => 15,
                  ],
                  "condition" => ["layout_type" => "list"],
                  "selectors" => [
                        "{{WRAPPER}} .shpgl-layout-list .shpgl-list-card" =>
                              "padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}} !important;",
                  ],
                  "frontend_available" => true,
            ]);

            $this->add_control("spinner_color", [
                  "label" => __("Spinner Color", "sh-product-grid-list-widget"),
                  "type" => Controls_Manager::COLOR,
                  "default" => "#007cba",
                  "condition" => [
                        "enable_ajax" => "yes",
                        "loading_animation" => "spinner",
                  ],
                  "selectors" => [
                        "{{WRAPPER}} .shpgl-spinner" =>
                              "border-color: {{VALUE}}33 !important; border-top-color: {{VALUE}} !important;",
                  ],
            ]);

            $this->add_control("spinner_size", [
                  "label" => __(
                        "Spinner Size (px)",
                        "sh-product-grid-list-widget",
                  ),
                  "type" => Controls_Manager::NUMBER,
                  "min" => 20,
                  "max" => 100,
                  "step" => 1,
                  "default" => 40,
                  "condition" => [
                        "enable_ajax" => "yes",
                        "loading_animation" => "spinner",
                  ],
                  "selectors" => [
                        "{{WRAPPER}} .shpgl-spinner" =>
                              "width: {{VALUE}}px !important; height: {{VALUE}}px !important;",
                  ],
            ]);

            $this->end_controls_section();
      }

      /**
       * Register advanced controls for debugging and performance
       * Includes cache settings, debug mode and editor preview options
       *
       * @return void
       */
      private function register_advanced_controls(): void
      {
            $this->start_controls_section("section_advanced", [
                  "label" => __(
                        "Advanced Settings",
                        "sh-product-grid-list-widget",
                  ),
                  "tab" => Controls_Manager::TAB_ADVANCED,
            ]);

            $this->add_control("cache_duration", [
                  "label" => __(
                        "Cache Duration (seconds)",
                        "sh-product-grid-list-widget",
                  ),
                  "type" => Controls_Manager::NUMBER,
                  "min" => 60,
                  "max" => 3600,
                  "step" => 60, // ✅ CRITICAL FIX: Mandatory for NUMBER
                  "default" => 300,
                  "description" => __(
                        "Time to cache product data (5-60 minutes) - improves performance",
                        "sh-product-grid-list-widget",
                  ),
            ]);

            if (current_user_can("manage_options")) {
                  $this->add_control("debug_mode", [
                        "label" => __(
                              "Debug Mode",
                              "sh-product-grid-list-widget",
                        ),
                        "type" => Controls_Manager::SWITCHER,
                        "label_on" => __("On", "sh-product-grid-list-widget"), // ✅ FIX: i18n compliant
                        "label_off" => __("Off", "sh-product-grid-list-widget"), // ✅ FIX: i18n compliant
                        "return_value" => "yes",
                        "default" => "no",
                        "save_default" => true, // ✅ CRITICAL FIX: Mandatory for SWITCHER
                        "frontend_available" => true,
                        "description" => __(
                              "Show debug information (only visible to administrators)",
                              "sh-product-grid-list-widget",
                        ),
                  ]);
            }

            $this->add_control("enable_preview_data", [
                  "label" => __(
                        "Enable Preview Data (Editor)",
                        "sh-product-grid-list-widget",
                  ),
                  "type" => Controls_Manager::SWITCHER,
                  "label_on" => __("On", "sh-product-grid-list-widget"),
                  "label_off" => __("Off", "sh-product-grid-list-widget"),
                  "return_value" => "yes",
                  "default" => "yes",
                  "save_default" => true, // ✅ CRITICAL FIX: Mandatory for SWITCHER
                  "description" => __(
                        "Show mock preview data in Elementor editor (no real product query)",
                        "sh-product-grid-list-widget",
                  ),
                  "condition" => [
                        "editor" => \Elementor\Plugin::$instance->editor->is_edit_mode(),
                  ], // ✅ FIX: New compatible syntax
            ]);

            $this->end_controls_section();
      }

      /**
       * Register pro controls (empty for compatibility, can be extended)
       *
       * @return void
       */
      protected function register_pro_controls(): void
      {
            // ✅ FIX: Access modifier unified to private
            // Reserved for pro features extension
      }

      /**
       * Get product categories for control options and tab rendering with caching
       * Retrieves and caches WooCommerce product categories with product counts
       * Core Update : Exclude the "uncategorized" category by slug filter, permanent hidden
       *
       * @return array Associative array of category IDs => "Name (Count)"
       */
      private function get_product_categories(): array
      {
            $cache_key = "sh_pc_categories_" . get_current_blog_id();
            $cached_categories = wp_cache_get($cache_key);

            if ($cached_categories) {
                  return $cached_categories;
            }

            $terms = get_terms([
                  "taxonomy" => "product_cat",
                  "hide_empty" => false,
                  "orderby" => "name",
                  "order" => "ASC",
            ]);

            $categories = [];

            if (!is_wp_error($terms) && !empty($terms)) {
                  foreach ($terms as $term) {
                        // Core Filter : Skip the uncategorized product category, never show in tab list
                        if ($term->slug !== "uncategorized") {
                              $categories[$term->term_id] = sprintf(
                                    // "%s (%d)",
                                    "%s ",
                                    esc_html($term->name),
                                    // ,intval($term->count)
                              );
                        }
                  }
            }

            wp_cache_set($cache_key, $categories, "", 3600);

            return $categories;
      }

      /**
       * Get current active category ID from URL parameter or default to 'all'
       *
       * @return string Current category ID (or 'all' for all categories)
       */
      private function get_current_category(): string
      {
          $raw_cat_id = filter_input( INPUT_GET, "shpgl_cat_id", FILTER_SANITIZE_NUMBER_INT );

            if (null === $raw_cat_id || "" === $raw_cat_id) {
                  return "all";
            }

            $cat_id = trim(wp_unslash($raw_cat_id));

            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            return !empty($cat_id) ? sanitize_key($cat_id) : "all";
      }

      /**
       * Generate security signature for AJAX requests
       * Creates a hash based on user ID, timestamp and settings for additional security
       *
       * @param array $settings Widget settings array
       * @return string Generated security signature
       */
      private function generate_signature(array $settings): string
      {
            $user_id = get_current_user_id();
            $timestamp = floor(time() / 3600);
            $salt = defined("SH_PC_SECURITY_SALT")
                  ? SECURE_AUTH_SALT
                  : wp_hash(get_bloginfo("url"));

            $signature_string =
                  $user_id .
                  "|" .
                  $timestamp .
                  "|" .
                  $salt .
                  "|" .
                  md5(serialize($settings));

            return hash("sha256", $signature_string);
      }

      /**
       * Register and enqueue scripts/styles for category tabs
       *
       * Handles asset registration/enqueuing for the scrollable category tab component,
       * including base styles, core scripts, and localized dynamic data.
       *
       * @return void
       */
      public function enqueue_category_tabs_assets()
      {
            // 1. Register base styles (reusable with global styles if available)
            wp_register_style(
                  "shpgl-category-tabs",
                  SHPGL_ASSETS_BUILD_URL . "css/frontend.min.css", // pro category-tabs.min.css
                  [],
                  SHPGL_VERSION,
                  "all",
            );
            wp_enqueue_style("shpgl-category-tabs");

            // 2. Register core script (category tab core functionality)
            wp_register_script(
                  "shpgl-category-tabs",
                  SHPGL_ASSETS_BUILD_URL . "js/frontend.min.js", // pro ategory-tabs.min.js
                  ["jquery"], // jQuery dependency
                  SHPGL_VERSION,
                  true, // Load in footer for performance
            );

            // 3. Pass dynamic PHP parameters to JS (replaces direct PHP variable concatenation)
            $localize_data = [
                  "ajaxUrl" => admin_url("admin-ajax.php"),
                  "baseUrl" => get_permalink(),
                  "currentCat" => $this->get_current_category(),
                  "i18n" => [
                        "scrollLeft" => esc_attr__(
                              "Scroll Left",
                              "sh-product-grid-list-widget",
                        ),
                        "scrollRight" => esc_attr__(
                              "Scroll Right",
                              "sh-product-grid-list-widget",
                        ),
                        "productCategories" => esc_attr__(
                              "Product Categories",
                              "sh-product-grid-list-widget",
                        ),
                        "allCategories" => esc_html__(
                              "All Categories",
                              "sh-product-grid-list-widget",
                        ),
                  ],
            ];
            wp_localize_script(
                  "shpgl-category-tabs",
                  "SHPGL_Tabs_Data",
                  $localize_data,
            );

            // 4. Enqueue core script
            wp_enqueue_script("shpgl-category-tabs");
      }

      /**
       * Add inline scripts for category tabs (dynamic configuration)
       *
       * Injects context-specific inline scripts based on runtime parameters
       * (AJAX enabled status, scroll button visibility).
       *
       * @param string $base_url Base URL for tab redirection (non-AJAX mode)
       * @param bool $enable_ajax Whether AJAX loading is enabled for tabs
       * @param bool $show_scroll_btn Whether to display scroll buttons
       * @return void
       */
      public function add_inline_tabs_scripts(
            $base_url,
            $enable_ajax,
            $show_scroll_btn,
      ) {
            $enable_ajax = filter_var($enable_ajax, FILTER_VALIDATE_BOOLEAN);
            $show_scroll_btn = filter_var(
                  $show_scroll_btn,
                  FILTER_VALIDATE_BOOLEAN,
            );
            $escaped_base_url = esc_js($base_url ?? "");

            // Inline script 1: Base configuration (global variables)
            $inline_config =
                  "
    window.SHPGL_Tabs_Config = {
        enableAjax: " .
                  json_encode($enable_ajax) .
                  ",
        showScrollBtn: " .
                  json_encode($show_scroll_btn) .
                  "
    };
    ";

            wp_add_inline_script(
                  "shpgl-category-tabs", // Associated script handle
                  trim($inline_config),
                  "after",
            );

            $ajax_script =
                  "window.isEnableAjax = " . json_encode($enable_ajax) . ";";
            wp_add_inline_script("shpgl-category-tabs", $ajax_script, "after");

            // Inline script 2: Tab click logic (non-AJAX mode only)
            if (!$enable_ajax) {
                  $non_ajax_script = "
        document.addEventListener('DOMContentLoaded', function () {
            const tabWrapper = document.querySelector('.shpgl-category-tabs-wrapper');
            const tabItems = tabWrapper?.querySelectorAll('.shpgl-category-tab');
            if (!tabWrapper || !tabItems || tabItems.length === 0) return;

            tabItems.forEach(tab => {
                tab.addEventListener('click', function (e) {
                    e.preventDefault();
                    const catId = this.getAttribute('data-cat-id');
                    if (!catId) return;

                    // Toggle active state
                    tabItems.forEach(item => item.classList.remove('active'));
                    this.classList.add('active');

                    // Build URL and redirect
                    const baseUrl = '{$escaped_base_url}';
                    if (!baseUrl) return;
                    const url = new URL(baseUrl);
                    if (catId === 'all') {
                        url.searchParams.delete('shpgl_cat_id');
                    } else {
                        url.searchParams.set('shpgl_cat_id', catId);
                    }
                    url.searchParams.delete('shpgl_page');
                    window.location.href = url.href;
                });
            });
        });
        ";
                  wp_add_inline_script(
                        "shpgl-category-tabs",
                        trim($non_ajax_script),
                        "after",
                  );
            }

            // Inline script 3: Scroll button functionality (conditional loading)
            if ($show_scroll_btn) {
                  $scroll_btn_script = "
        document.addEventListener('DOMContentLoaded', function(){
            const tabWrapper = document.querySelector('.shpgl-category-tabs-wrapper');
            const scrollLeftBtn = document.querySelector('.shpgl-scroll-btn.shpgl-scroll-left');
            const scrollRightBtn = document.querySelector('.shpgl-scroll-btn.shpgl-scroll-right');
            if(!tabWrapper || !scrollLeftBtn || !scrollRightBtn) return;
            const scrollStep = 200;

            const checkScrollPosition = () => {
                scrollLeftBtn.classList.remove('shpgl-btn-hidden');
                scrollRightBtn.classList.remove('shpgl-btn-hidden');

                if (tabWrapper.scrollLeft <= 0) scrollLeftBtn.classList.add('shpgl-btn-hidden');
                if (tabWrapper.scrollLeft >= (tabWrapper.scrollWidth - tabWrapper.clientWidth - 1)) scrollRightBtn.classList.add('shpgl-btn-hidden');
            };


            const debouncedCheck = debounce(checkScrollPosition, 3);
            checkScrollPosition();

            scrollLeftBtn.addEventListener('click', () => tabWrapper.scrollBy({ left: -scrollStep, behavior: 'smooth' }));
            scrollRightBtn.addEventListener('click', () => tabWrapper.scrollBy({ left: scrollStep, behavior: 'smooth' }));

            tabWrapper.addEventListener('scroll', debouncedCheck);

            window.addEventListener('resize', debouncedCheck);
        });


        function debounce(func, wait) {
            let timeout;
            return function() {
                clearTimeout(timeout);
                timeout = setTimeout(() => func.apply(this, arguments), wait);
            };
        }
        ";
            } else {
                  $scroll_btn_script = "
        document.addEventListener('DOMContentLoaded', function(){

            const isElementorEdit = document.body?.classList.contains('elementor-editor-active') ||
                                    typeof window.elementor !== 'undefined' ||
                                    (window.location.href && window.location.href.includes('elementor'));
            if(!isElementorEdit) return;

            const scrollLeftBtn = document.querySelector('.shpgl-scroll-btn.shpgl-scroll-left');
            const scrollRightBtn = document.querySelector('.shpgl-scroll-btn.shpgl-scroll-right');
            if(scrollLeftBtn) scrollLeftBtn.classList.add('shpgl-btn-hidden');
            if(scrollRightBtn) scrollRightBtn.classList.add('shpgl-btn-hidden');
        });
        ";
            }

            wp_add_inline_script(
                  "shpgl-category-tabs",
                  trim($scroll_btn_script),
                  "after",
            );
      }

      /**
       * Add inline styles for category tabs
       *
       * Injects critical CSS for hidden scroll buttons and responsive tab styling,
       * avoiding hardcoded inline styles in HTML markup.
       *
       * @return void
       */
      public function add_inline_tabs_styles()
      {
            $inline_style = "
        .shpgl-btn-hidden {
            display:none !important;
            visibility:hidden !important;
            pointer-events:none !important;
        }
        .shpgl-category-tabs-wrapper.wp-block-navigation.responsive-horizontal-scroll {
            /* Native responsive horizontal scroll styling */
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
            scrollbar-width: none;
            -ms-overflow-style: none;
        }
        .shpgl-category-tabs-wrapper::-webkit-scrollbar {
            display: none;
        }
        .shpgl-category-tab {
            /* Rounded/rectangle style (no semi-circular corners) */
            border-radius: 4px;
            border: 1px solid #e1e1e1;
            padding: 8px 14px;
            margin: 0 2px;
            background: #fff;
            cursor: pointer;
        }
        .shpgl-category-tab.active {
            background: #c7c7c7;
            color: #fff;
        }
    ";
            wp_add_inline_style("shpgl-category-tabs", $inline_style);
      }

      /**
       * @return void
       */
      private function add_quickview_modal_styles()
      {
            $inline_style = "
        .shpgl-quickview-overlay, .shpgl-quickview-modal { display: none !important; }
        .shpgl-quickview-title { display: none !important; }
        .shpgl-btn-hidden {
            display:none !important;
            visibility:hidden !important;
            pointer-events:none !important;
        }
        .shpgl-category-tabs-wrapper.wp-block-navigation.responsive-horizontal-scroll {
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
            scrollbar-width: none;
            -ms-overflow-style: none;
        }
        .shpgl-category-tabs-wrapper::-webkit-scrollbar {
            display: none;
        }
        .shpgl-category-tab {
            border-radius: 4px;
            border: 1px solid #e1e1e1;
            padding: 8px 14px;
            margin: 0 2px;
            background: #fff;
            cursor: pointer;
        }
        .shpgl-category-tab.active {
            background: #c7c7c7;
            color: #fff;
        }
    ";
            wp_add_inline_style("shpgl-frontend", $inline_style);
      }

      /**
       * Render scrollable category tabs (top placement)
       * Uses WordPress native responsive CSS for horizontal scroll (no extra JS required)
       * Tabs support rounded/rectangle styling (no semi-circular corners)
       * JS logic is loaded via WordPress core functions (wp_enqueue_scripts + wp_add_inline_script)
       *
       * @param bool $enable_ajax Whether to enable AJAX loading for tab content
       * @param bool $show_scroll_btn Whether to display left/right scroll buttons
       * @return void
       */
      private function render_category_tabs(
            $enable_ajax,
            $show_scroll_btn,
      ): void {
            $base_url = get_permalink();
            // $this->enqueue_category_tabs_assets();
            $this->add_inline_tabs_scripts(
                  $base_url,
                  $enable_ajax,
                  $show_scroll_btn,
            );
            $this->add_inline_tabs_styles();

            $current_cat = $this->get_current_category();
            $all_categories = $this->get_product_categories();

            echo '<div class="shpgl-tabs-container">';

            // Left scroll button (conditional hidden class)
            $left_btn_class = $show_scroll_btn ? "" : "shpgl-btn-hidden";
            echo '<button class="shpgl-scroll-btn shpgl-scroll-left ' .
                  esc_attr($left_btn_class) .
                  '"
                  aria-label="' .
                  esc_attr__("Scroll Left", "sh-product-grid-list-widget") .
                  '"></button>';

            // Category tabs container (native WP responsive scroll)
            echo '<div class="shpgl-category-tabs-wrapper wp-block-navigation responsive-horizontal-scroll"
              role="tablist"
              aria-label="' .
                  esc_attr__(
                        "Product Categories",
                        "sh-product-grid-list-widget",
                  ) .
                  '">';

            // All categories tab (default active state)
            $all_tab_active = $current_cat === "all" ? "active" : "";
            echo '<button class="shpgl-category-tab ' .
                  esc_attr($all_tab_active) .
                  '"
              data-cat-id="all"
              role="tab"
              aria-selected="' .
                  ($all_tab_active ? "true" : "false") .
                  '">';
            echo esc_html__("All Categories", "sh-product-grid-list-widget");
            echo "</button>";

            // Render individual category tabs
            foreach ($all_categories as $cat_id => $cat_name) {
                  $cat_active =
                        $current_cat === (string) $cat_id ? "active" : "";
                  echo '<button class="shpgl-category-tab ' .
                        esc_attr($cat_active) .
                        '"
                  data-cat-id="' .
                        esc_attr($cat_id) .
                        '"
                  role="tab"
                  aria-selected="' .
                        ($cat_active ? "true" : "false") .
                        '">';
                  echo esc_html($cat_name);
                  echo "</button>";
            }

            echo "</div>";

            // Right scroll button (conditional hidden class)
            $right_btn_class = $show_scroll_btn ? "" : "shpgl-btn-hidden";
            echo '<button class="shpgl-scroll-btn shpgl-scroll-right ' .
                  esc_attr($right_btn_class) .
                  '"
                  aria-label="' .
                  esc_attr__("Scroll Right", "sh-product-grid-list-widget") .
                  '"></button>';

            echo "</div>";
      }

      /**
       * Render skeleton loader HTML for AJAX loading state
       * Generates skeleton elements matching product card structure
       *
       * @param array $settings Widget configuration settings
       * @return string Skeleton loader HTML markup
       */
      private function render_skeleton_loader(array $settings): string
      {
            $layout_type = $settings["layout"] ?? "grid";
            $products_per_page = absint($settings["products_per_page"] ?? 12);
            $loading_animation = $settings["loading_animation"] ?? "skeleton";

            $cols_desktop = 4;
            $cols_tablet = 2;
            $cols_mobile = 1;
            if (in_array($layout_type, ["grid", "masonry"])) {
                  $cols_desktop = absint($settings["columns"]["desktop"] ?? 4);
                  $cols_tablet = absint($settings["columns"]["tablet"] ?? 2);
                  $cols_mobile = absint($settings["columns"]["mobile"] ?? 1);
            } else {
                  $cols_desktop = $cols_tablet = $cols_mobile = 1;
            }

            $skeleton_count = min($products_per_page, 12);

            $skeleton_html = "";
            if ($loading_animation === "spinner") {
                  $skeleton_html .= '
        <div class="shpgl-skeleton-grid">';
                  $skeleton_html .= '
            <div class=" shpgl-loading-container shpgl-loading-spinner">';
                  $skeleton_html .=
                        '
                <div class="shpgl-spinner"
                     aria-label="' .
                        esc_attr__(
                              "Loading products...",
                              "sh-product-grid-list-widget",
                        ) .
                        '"></div>
                ';
                  $skeleton_html .= '
            </div>
            ';
                  $skeleton_html .= '
        </div>';
            } else {
                  $skeleton_html .=
                        '
        <div class="shpgl-loading-container shpgl-loading-skeleton"
             aria-label="' .
                        esc_attr__(
                              "Loading product previews...",
                              "sh-product-grid-list-widget",
                        ) .
                        '">';
                  $skeleton_html .=
                        '
            <div class="shpgl-skeleton-grid shpgl-layout-' .
                        esc_attr($layout_type) .
                        '"
                 style="--shpgl-cols-desktop: ' .
                        esc_attr($cols_desktop) .
                        ';
                        --shpgl-cols-tablet: ' .
                        esc_attr($cols_tablet) .
                        ';
                        --shpgl-cols-mobile: ' .
                        esc_attr($cols_mobile) .
                        ';">';

                  for ($i = 0; $i < $skeleton_count; $i++) {
                        if ($layout_type === "list") {
                              $skeleton_html .= $this->get_list_skeleton_item_html();
                        } else {
                              $skeleton_html .= $this->get_skeleton_item_html(
                                    $settings,
                              );
                        }
                  }

                  $skeleton_html .= '
            </div>
            ';
                  $skeleton_html .= '
        </div>';
            }

            return $skeleton_html;
      }

      /**
       * Get list skeleton item HTML markup
       *
       * @return string List skeleton item HTML
       */
      private function get_list_skeleton_item_html(): string
      {
            $list_skeleton = "";

            $list_skeleton .= '
        <div class="shpgl-product-card shpgl-product-list shpgl-skeleton-item">';
            $list_skeleton .= '
            <div class="shpgl-product-image shpgl-skeleton-img"></div>
            ';
            $list_skeleton .= '
            <div class="shpgl-product-content shpgl-skeleton-content">';
            $list_skeleton .= '
                <div class="shpgl-product-category shpgl-skeleton-line shpgl-skeleton-line-sm"></div>
                ';
            $list_skeleton .= '
                <div class="shpgl-product-title shpgl-skeleton-line shpgl-skeleton-line-md"></div>
                ';
            $list_skeleton .= '
                <div class="shpgl-product-price shpgl-skeleton-line shpgl-skeleton-line-sm"></div>
                ';
            $list_skeleton .= '
                <div class="shpgl-product-short-description shpgl-skeleton-line shpgl-skeleton-line-lg shpgl-skeleton-line-multi"></div>
                ';
            $list_skeleton .= '
                <div class="shpgl-product-add-to-cart shpgl-skeleton-btn"></div>
                ';
            $list_skeleton .= '
            </div>
            ';
            $list_skeleton .= '
        </div>';

            return $list_skeleton;
      }

      /**
       * Get grid/masonry skeleton item HTML markup
       *
       * @param array $settings Widget settings array
       * @return string Skeleton item HTML
       */
      private function get_skeleton_item_html(array $settings): string
      {
            $show_image = $settings["show_image"] ?? "yes";
            $show_title = $settings["show_title"] ?? "yes";
            $show_price = $settings["show_price"] ?? "yes";
            $show_add_to_cart = $settings["show_add_to_cart"] ?? "yes";

            $item_html = '
        <div class="shpgl-skeleton-card shpgl-skeleton-item">';

            if ($show_image === "yes") {
                  $item_html .= '
            <div class="shpgl-skeleton-image skeleton-placeholder"></div>
            ';
            }

            $item_html .= '
            <div class="shpgl-skeleton-content">';

            if ($show_title === "yes") {
                  $item_html .=
                        '<h3 class="shpgl-skeleton-line shpgl-skeleton-line-sm skeleton-placeholder"></h3>';
            }

            if ($show_price === "yes") {
                  $item_html .= '
                <div class="shpgl-skeleton-line shpgl-skeleton-line-lg skeleton-placeholder"></div>
                ';
            }

            if ($show_add_to_cart === "yes") {
                  $item_html .= '
                <div class="shpgl-skeleton-line shpgl-skeleton-line-md skeleton-placeholder"></div>
                ';
            }

            $item_html .= '
            </div>
        </div>';

            return $item_html;
      }

      /**
       * Main render method for the widget
       * Renders scrollable category tabs (top) first, then product grid, then pagination (retained)
       *
       * @return void
       */
      protected function render(): void
      {
            $settings = $this->get_settings_for_display();

            $widget_id = $this->get_id();
            $enable_ajax = $settings["enable_ajax"] === "yes";
            $is_editor = Plugin::$instance->editor->is_edit_mode();
            $enable_pagination = $settings["enable_pagination"] ?? "no";
            $current_cat = $this->get_current_category();

            $show_scroll_btn =
                  isset($settings["tab_scroll_btn_show"]) &&
                  $settings["tab_scroll_btn_show"] === "yes";

            $frontend_settings = [
                  "widget_id" => $widget_id,
                  "columns" => [
                        "desktop" => absint($settings["columns_desktop"] ?? 4),
                        "tablet" => absint($settings["columns_tablet"] ?? 2),
                        "mobile" => absint($settings["columns_mobile"] ?? 1),
                  ],
                  "enable_ajax" => $enable_ajax,
                  "layout" => $settings["layout_type"] ?? "grid",
                  "loading_animation" =>
                        $settings["loading_animation"] ?? "skeleton",
                  "products_per_page" => absint(
                        $settings["products_per_page"] ?? 12,
                  ),
                  "enable_pagination" => $enable_pagination,
                  "current_category" => $current_cat,
                  "include_categories" => $settings["include_categories"] ?? [],
                  "stock_status" => $settings["stock_status"] ?? "any",
                  "order_by" => $settings["order_by"] ?? "menu_order",
                  "order" => $settings["order"] ?? "asc",
                  "display" => [
                        "show_image" => $settings["show_image"] ?? "yes",
                        "show_quickview" => $settings["show_quickview"] ?? "no",
                        "show_category" => $settings["show_category"] ?? "yes",
                        "show_title" => $settings["show_title"] ?? "yes",
                        "show_rating" => $settings["show_rating"] ?? "yes",
                        "show_price" => $settings["show_price"] ?? "yes",
                        "show_short_description" =>
                              $settings["show_short_description"] ?? "no",
                        "show_add_to_cart" =>
                              $settings["show_add_to_cart"] ?? "yes",
                        "show_scroll_btn" => $show_scroll_btn,
                  ],
                  "debug_mode" => $settings["debug_mode"] ?? "no",
                  "cache_duration" => absint(
                        $settings["cache_duration"] ?? 300,
                  ),
                  "current_page" => 1,
                  "total_pages" => 1,
                  "nonce" => wp_create_nonce(self::NONCE_ACTION),
                  "signature" => $this->generate_signature($settings),
            ];

            $encoded_settings = wp_json_encode($frontend_settings);
            $this->last_query_args = $frontend_settings;

            $quickview_modal = $this->render_quickview_modal($settings);
            echo wp_kses_post($quickview_modal);

            $this->render_category_tabs($enable_ajax, $show_scroll_btn);

            echo '
        <div id="shpgl-grid-' .
                  esc_attr($widget_id) .
                  '"
             class="shpgl-product-grid-container"
             data-shpgl-id="' .
                  esc_attr($widget_id) .
                  '"
             data-settings=\'' .
                  esc_attr($encoded_settings) .
                  '\'>';

            if ($is_editor) {
                  $this->render_products($frontend_settings);
            } else {
                  if ($enable_ajax) {
                        $skeleton_loader_html = $this->render_skeleton_loader(
                              $frontend_settings,
                        );
                        echo wp_kses_post($skeleton_loader_html);
                  } else {
                        $this->render_products($frontend_settings);
                  }
            }

            echo "</div>";
      }

      /**
       * Get optimized product images (Prevent CLS + WebP Priority + Lazy Load Differentiation)
       * Optimize product images for Core Web Vitals, reduce LCP time and fix layout shift issues
       * @param int $product_id Product ID
       * @param string $size Image size, default is 300x300
       * @param bool $is_first_screen Whether it is the first screen image (disable lazy load for LCP optimization)
       * @return string Optimized image HTML tag with aspect ratio placeholder
       */
      public function shpc_get_optimized_product_image(
            $product_id,
            $size = "300x300",
            $is_first_screen = false,
      ) {
            $image_id = get_post_thumbnail_id($product_id);
            if (empty($image_id)) {
                  return "";
            }

            $image_url = wp_get_attachment_image_url($image_id, $size);
            $upload_dir = wp_upload_dir();
            $final_image_url = $image_url;

            if (!empty($image_url)) {
                  $image_path = str_replace(
                        $upload_dir["baseurl"],
                        $upload_dir["basedir"],
                        $image_url,
                  );
                  $webp_path = preg_replace(
                        '/\.(jpg|jpeg|png)$/i',
                        ".webp",
                        $image_path,
                  );

                  $is_valid_webp = false;
                  if (file_exists($webp_path)) {
                        if (function_exists("mime_content_type")) {
                              $is_valid_webp =
                                    mime_content_type($webp_path) ==
                                    "image/webp";
                        } else {
                              $is_valid_webp =
                                    strtolower(
                                          pathinfo(
                                                $webp_path,
                                                PATHINFO_EXTENSION,
                                          ),
                                    ) === "webp";
                        }
                  }

                  if ($is_valid_webp) {
                        $final_image_url = str_replace(
                              $upload_dir["basedir"],
                              $upload_dir["baseurl"],
                              $webp_path,
                        );
                  }
            }

            $image_size_data = image_get_intermediate_size($image_id, $size);
            if ($image_size_data) {
                  $width = $image_size_data["width"];
                  $height = $image_size_data["height"];
            } else {
                  $image_meta = wp_get_attachment_metadata($image_id);
                  $width = !empty($image_meta["width"])
                        ? $image_meta["width"]
                        : 300;
                  $height = !empty($image_meta["height"])
                        ? $image_meta["height"]
                        : 300;
            }
            $aspect_ratio = $width / $height;

            $loading = $is_first_screen ? "eager" : "lazy";

            return sprintf(
                  '
        <div class="shpgl-product-image" style="position:relative;width:100%%;aspect-ratio:%s;overflow:hidden;">
            <img src="%s" alt="%s" loading="%s"
                 style="position:absolute;top:0;left:0;width:100%%;height:100%%;object-fit:cover;"/>
        </div>',
                  esc_attr($aspect_ratio),
                  esc_url($final_image_url),
                  esc_attr(get_the_title($product_id)),
                  esc_attr($loading),
            );
      }

      /**
       * Render product grid with actual product data
       * Queries products based on current category and retains pagination
       *
       * @param array $settings Widget configuration settings
       * @return void
       */
      private function render_products(array $settings): void
      {
            $ajax_controller = AJAX_Controller::get_instance();
            $start_time = microtime(true);
            $execution_time = round(microtime(true) - $start_time, 4);
            $enable_pagination = $settings["enable_pagination"] ?? "no";

            $current_page = max(1, absint($settings["current_page"] ?? 1));

            // $is_ajax = $settings['enable_ajax'] ?? false;
            $is_ajax = $settings["enable_ajax"] === "yes";
            $current_cat = $settings["current_category"] ?? "all";

            if (!$is_ajax) {
                  $page = absint(get_query_var("paged", 1));

                  // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                  $raw_page = filter_input(
                        INPUT_GET,
                        "shpgl_page",
                        FILTER_VALIDATE_INT,
                  );
                  if (null !== $raw_page && $raw_page > 0) {
                        $page = absint($raw_page);
                  }
                  $current_page = max(1, $page);

                  // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                $raw_cat = filter_input( INPUT_GET, "shpgl_cat_id", FILTER_SANITIZE_NUMBER_INT );
                  if (null !== $raw_cat && "" !== $raw_cat) {
                        $cat = sanitize_key(wp_unslash($raw_cat));
                        if (!empty($cat)) {
                              $current_cat = $cat;
                        }
                  }
            }

            $query_params = [
                  "current_category" => $current_cat,
                  "category_ids" => $settings["include_categories"] ?? [],
                  "per_page" => $settings["products_per_page"] ?? 12,
                  "page" => $current_page,
                  "layout" => $settings["layout"] ?? "grid",
                  "stock_status" => $settings["stock_status"] ?? "any",
                  "order_by" => $settings["order_by"] ?? "menu_order",
                  "order" => $settings["order"] ?? "asc",
                  "debug_mode" => $settings["debug_mode"] ?? "no",
                  "enable_pagination" => $enable_pagination,
                  "enable_ajax" => $settings["enable_ajax"] ?? "no",
            ];

            $products_response = [];
            if (
                  isset($settings["enable_ajax"]) ||
                  !isset($settings["enable_ajax"])
            ) {
                  $products_response = $ajax_controller->query_products(
                        $query_params,
                  );
            }

            $products_data = $products_response["products"] ?? [];
            $pagination_data = $products_response["pagination"] ?? [];
            $total_products =
                  $pagination_data["total_items"] ??
                  ($products_response["total"] ?? 0);
            $total_pages =
                  $pagination_data["total_pages"] ??
                  ($products_response["total_pages"] ?? 1);

            if (!$is_ajax) {
                  $current_page = min($current_page, $total_pages);
                  $query_params["page"] = $current_page;

                  $current_get_page = absint(get_query_var("paged", 1));
                  // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                  $raw_page = filter_input(
                        INPUT_GET,
                        "shpgl_page",
                        FILTER_VALIDATE_INT,
                  );
                  if (null !== $raw_page && $raw_page > 0) {
                        $current_get_page = absint($raw_page);
                  }

                  if ($current_page !== $current_get_page && $total_pages > 0) {
                        $products_response = $ajax_controller->query_products(
                              $query_params,
                        );
                        $products_data = $products_response["products"] ?? [];
                  }
            }

            $current_page = $pagination_data["current_page"] ?? $current_page;
            $execution_time = round(microtime(true) - $start_time, 4);

            if (empty($products_data)) {
                  echo '
        <div class="shpgl-empty-state">';
                  echo "<p>" .
                        esc_html__(
                              "No products found",
                              "sh-product-grid-list-widget",
                        ) .
                        "</p>";
                  echo '
        </div>';
                  return;
            }

            echo '
        <div class="shpgl-product-grid shpgl-layout-' .
                  esc_attr($settings["layout"]) .
                  '"
             style="--shpgl-cols-desktop: ' .
                  esc_attr($settings["columns"]["desktop"]) .
                  ';
                --shpgl-cols-tablet: ' .
                  esc_attr($settings["columns"]["tablet"]) .
                  ';
                --shpgl-cols-mobile: ' .
                  esc_attr($settings["columns"]["mobile"]) .
                  ';">';

            $index = 0;
            $first_screen_num = 4;
            foreach ($products_data as $product) {
                  $is_first_screen = $index < $first_screen_num;

                  $display_settings = isset($settings["display"])
                        ? $settings["display"]
                        : [];
                  $layout_type = isset($settings["layout"])
                        ? sanitize_key($settings["layout"])
                        : "grid";
                  $is_first_screen = (bool) $is_first_screen;

                  $product_card_html = $this->render_product_card(
                        $product,
                        $display_settings,
                        $layout_type,
                        $is_first_screen,
                  );

                  // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Method internally escapes all HTML output
                  echo wp_kses_post($product_card_html);

                  $index++;
            }

            echo '
        </div>';

            if (
                  $settings["debug_mode"] === "yes" &&
                  current_user_can("manage_options")
            ) {
                  echo "<p><strong>Debug Info:</strong> Products: " .
                        esc_html(count($products_data)) .
                        ", Execution Time: " .
                        esc_html($execution_time) .
                        "s, Current Page: " .
                        esc_html($current_page) .
                        ", Total Pages: " .
                        esc_html($total_pages) .
                        ", Current Category: " .
                        esc_html($current_cat) .
                        "</p>";

                  echo '<li class="shpgl-pagination-item"><a href="#" class="shpgl-pagination-link" data-page="' .
                        esc_attr($prev_page) .
                        '" data-cat-id="' .
                        esc_attr($current_cat) .
                        '">&lt;</a></li>';
                  echo '<li class="shpgl-pagination-item"><a href="#" class="shpgl-pagination-link" data-page="' .
                        esc_attr($next_page) .
                        '" data-cat-id="' .
                        esc_attr($current_cat) .
                        '">&gt;</a></li>';

                  echo sprintf(
                        // translators: 1: Total number of products, 2: Current page number, 3: Total number of pages
                        esc_html__(
                              'Total %1$d products · Page %2$d of %3$d',
                              "sh-product-grid-list-widget",
                        ),
                        absint($total_products),
                        absint($current_page),
                        absint($total_pages),
                  );
            }

            if ($enable_pagination === "yes" && $total_pages > 1) {
                  $this->render_pagination(
                        $current_page,
                        $total_pages,
                        $total_products,
                        $current_cat,
                  );
            }
      }

      /**
       * Render quickview modal
       *
       * @param array $settings Widget settings
       * @return string Quickview modal HTML structure
       */
      protected function render_quickview_modal(array $settings): string
      {
            if (
                  !isset($settings["show_quickview"]) ||
                  $settings["show_quickview"] !== "yes"
            ) {
                  return "";
            }

            $modal_max_width = "100%";
            $overlay_color = "rgba(0,0,0,1)";

            return sprintf(
                  '<!-- Quickview Modal -->
        <div class="shpgl-quickview-overlay" style="background: %s; display: none;"></div>
        <div class="shpgl-quickview-modal" style="display: none;">
            <button class="shpgl-quickview-close">&times;</button>
            <div class="shpgl-quickview-content">
                <img src="" alt="Product Quickview" class="shpgl-quickview-image">
                <h3 class="shpgl-quickview-title" style="display: none"></h3>
            </div>
        </div>',
                  esc_attr($overlay_color),
            );
      }

      /**
       * Render individual product card HTML
       * Generates complete HTML markup for a single product card
       *
       * @param array $product Product data array from AJAX Controller
       * @param array $display Display configuration settings
       * @param string $layout_type Layout type (grid/list/masonry)
       * @return string Product card HTML markup
       */
      private function render_product_card(
            array $product,
            array $display,
            string $layout_type,
            $is_first_screen = false,
      ): string {
            if (empty($product["id"])) {
                  return "";
            }

            $layout_type = isset($layout_type)
                  ? esc_attr($layout_type)
                  : "grid";
            $main_product_class =
                  $layout_type === "list" ? "shpgl-product-list" : "";

            $image_id = get_post_thumbnail_id($product["id"]);
            $full_image_url = $image_id
                  ? wp_get_attachment_image_src($image_id, "full")[0]
                  : wc_placeholder_img_src();

            ob_start();
            ?>
                <div class="shpgl-product-card <?php echo esc_attr(
                      $main_product_class,
                ); ?>"
                        data-product-id="<?php echo esc_attr(
                              $product["id"],
                        ); ?>">
                        <?php if ($display["show_image"] === "yes"): ?>
                                <div class="shpgl-product-image">
                                        <?php if (
                                              $display["show_quickview"] ===
                                              "yes"
                                        ): ?>
                                                <a href="javascript:void(0)" class="shpgl-quickview-trigger-img"
                                                        data-product-id="<?php echo esc_attr(
                                                              $product["id"],
                                                        ); ?>"
                                                        data-image="<?php echo esc_url(
                                                              $full_image_url,
                                                        ); ?>"
                                                        data-title="<?php echo esc_attr(
                                                              $product["name"],
                                                        ); ?>">
                                                        <?php
                                                        $product_image_html = $this->shpc_get_optimized_product_image(
                                                              $product["id"],
                                                              "woocommerce_thumbnail",
                                                              $is_first_screen,
                                                        );
                                                        // phpcs:ignore
                                                        echo wp_kses_post(
                                                              $product_image_html,
                                                        );
                                                        ?>
                                                </a>
                                        <?php
                                              // phpcs:ignore

                                              else: ?>
                                                <a href="<?php echo esc_url(
                                                      $product["permalink"],
                                                ); ?>"
                                                        aria-label="<?php echo esc_attr(
                                                              $product["name"],
                                                        ); ?>">
                                                        <?php
                                                        $product_image_html1 = $this->shpc_get_optimized_product_image(
                                                              $product["id"],
                                                              "woocommerce_thumbnail",
                                                              $is_first_screen,
                                                        );
                                                        echo wp_kses_post(
                                                              $product_image_html1,
                                                        );
                                                        ?>
                                                </a>
                                        <?php endif; ?>
                                </div>
                        <?php endif; ?>

                        <div class="shpgl-product-content">
                                <?php if (
                                      $display["show_category"] === "yes"
                                ): ?>
                                        <div class="shpgl-product-category">
                                                <a href="<?php echo esc_url(
                                                      $product["category"][
                                                            "permalink"
                                                      ],
                                                ); ?>">
                                                        <?php echo esc_html(
                                                              $product[
                                                                    "category"
                                                              ]["name"],
                                                        ); ?>
                                                </a>
                                        </div>
                                <?php endif; ?>

                                <?php if ($display["show_title"] === "yes"): ?>
                                        <h3 class="shpgl-product-title">
                                                <a href="<?php echo esc_url(
                                                      $product["permalink"],
                                                ); ?>">
                                                        <?php echo esc_html(
                                                              $product["name"],
                                                        ); ?>
                                                </a>
                                        </h3>
                                <?php endif; ?>

                                <?php if (
                                      $display["show_rating"] === "yes" &&
                                      !empty($product["rating_html"])
                                ): ?>
                                        <div class="shpgl-product-rating">
                                                <?php echo wp_kses_post(
                                                      $product["rating_html"],
                                                ); ?>
                                        </div>
                                <?php endif; ?>

                                <?php if ($display["show_price"] === "yes"): ?>
                                        <div class="shpgl-product-price">
                                                <?php echo wp_kses_post(
                                                      $product["price_html"],
                                                ); ?>
                                        </div>
                                <?php endif; ?>

                                <?php if (
                                      $display["show_short_description"] ===
                                            "yes" &&
                                      !empty($product["short_description"])
                                ): ?>
                                        <div class="shpgl-product-short-description">
                                                <?php
                                      //echo wp_kses_post(wp_trim_words($product['short_description'], 100));
                                      ?>
                                                <?php echo wp_kses_post(
                                                      $product[
                                                            "short_description"
                                                      ],
                                                ); ?>
                                        </div>
                                <?php endif; ?>

                                <?php if (
                                      $display["show_add_to_cart"] === "yes" &&
                                      !empty($product["add_to_cart_html"])
                                ): ?>
                                        <div class="shpgl-product-add-to-cart">
                                                <?php echo wp_kses_post(
                                                      $product[
                                                            "add_to_cart_html"
                                                      ],
                                                ); ?>
                                        </div>
                                <?php endif; ?>
                        </div>
                </div>
<?php return ob_get_clean();
      }

      /**
       * Render pagination links (retained, with current category parameter)
       *
       * @param int $current_page Current active page
       * @param int $total_pages Total number of pages
       * @param int $total_products Total number of products
       * @param string $current_cat Current category ID (or 'all')
       * @return void
       */
      private function render_pagination(
            int $current_page,
            int $total_pages,
            int $total_products,
            string $current_cat = "all",
      ): void {
            $settings = $this->get_settings_for_display();
            $is_ajax = $settings["enable_ajax"] === "yes";

            $base_url = get_permalink();
            if ($current_cat !== "all") {
                  $base_url = add_query_arg(
                        "shpgl_cat_id",
                        $current_cat,
                        $base_url,
                  );
            }

            echo '<div class="shpgl-pagination-container">';
            echo '<ul class="shpgl-pagination-pages">';

            if ($current_page > 1) {
                  $prev_page = $current_page - 1;
                  if ($is_ajax) {
                        echo '<li class="shpgl-pagination-item"><a href="#" class="shpgl-pagination-link" data-page="' .
                              esc_attr($prev_page) .
                              '" data-cat-id="' .
                              esc_attr($current_cat) .
                              '">&lt;</a></li>';
                  } else {
                        $prev_url = add_query_arg(
                              "shpgl_page",
                              esc_attr($prev_page),
                              $base_url,
                        );
                        echo '<li class="shpgl-pagination-item"><a href="' .
                              esc_url($prev_url) .
                              '" class="shpgl-pagination-link">&lt;</a></li>';
                  }
            }

            $show_page_num = 5;
            if ($total_pages <= $show_page_num) {
                  for ($i = 1; $i <= $total_pages; $i++) {
                        $active_class =
                              $i == $current_page
                                    ? "shpgl-pagination-active"
                                    : "";
                        $this->render_single_page_item(
                              $i,
                              $active_class,
                              $is_ajax,
                              $base_url,
                              $current_cat,
                        );
                  }
            } else {
                  $half = floor($show_page_num / 2);

                  $this->render_single_page_item(
                        1,
                        $current_page == 1 ? "shpgl-pagination-active" : "",
                        $is_ajax,
                        $base_url,
                        $current_cat,
                  );

                  if ($current_page > $half + 1) {
                        echo '<li class="shpgl-pagination-item shpgl-pagination-ellipsis">...</li>';
                  }

                  $start = max(2, $current_page - $half + 1);
                  $end = min($total_pages - 1, $current_page + $half - 1);
                  for ($i = $start; $i <= $end; $i++) {
                        $active_class =
                              $i == $current_page
                                    ? "shpgl-pagination-active"
                                    : "";
                        $this->render_single_page_item(
                              $i,
                              $active_class,
                              $is_ajax,
                              $base_url,
                              $current_cat,
                        );
                  }

                  if ($current_page < $total_pages - $half) {
                        echo '<li class="shpgl-pagination-item shpgl-pagination-ellipsis">...</li>';
                  }

                  $this->render_single_page_item(
                        $total_pages,
                        $current_page == $total_pages
                              ? "shpgl-pagination-active"
                              : "",
                        $is_ajax,
                        $base_url,
                        $current_cat,
                  );
            }

            if ($current_page < $total_pages) {
                  $next_page = $current_page + 1;
                  if ($is_ajax) {
                        echo '<li class="shpgl-pagination-item"><a href="#" class="shpgl-pagination-link" data-page="' .
                              esc_attr($next_page) .
                              '" data-cat-id="' .
                              esc_attr($current_cat) .
                              '">&gt;</a></li>';
                  } else {
                        $next_url = add_query_arg(
                              "shpgl_page",
                              $next_page,
                              $base_url,
                        );
                        echo '<li class="shpgl-pagination-item"><a href="' .
                              esc_url($next_url) .
                              '" class="shpgl-pagination-link">&gt;</a></li>';
                  }
            }

            echo "</ul>";
            echo '<div class="shpgl-pagination-stats">';

            /* translators: 1: Total number of products, 2: Current page number, 3: Total number of pages. */

            $text = __(
                  'Total %1$d products · Page %2$d of %3$d',
                  "sh-product-grid-list-widget",
            );
            $text = strpos($text, '%1$d')
                  ? $text
                  : 'Total %1$d products · Page %2$d of %3$d';

            echo "<p>" .
                  sprintf(
                        esc_html($text),
                        absint($total_products),
                        absint($current_page),
                        absint($total_pages),
                  ) .
                  "</p>";

            echo "</div>";
            echo "</div>";
      }

      /**
       *
       * @param int $page
       * @param string $active_class
       * @param bool $is_ajax
       * @param string $base_url
       * @param string $current_cat
       * @return void
       */
      private function render_single_page_item(
            int $page,
            string $active_class,
            bool $is_ajax,
            string $base_url,
            string $current_cat,
      ): void {
            if ($is_ajax) {
                  echo '<li class="shpgl-pagination-item ' .
                        esc_attr($active_class) .
                        '"><a href="#" class="shpgl-pagination-link" data-page="' .
                        esc_attr($page) .
                        '" data-cat-id="' .
                        esc_attr($current_cat) .
                        '">' .
                        esc_attr($page) .
                        "</a></li>";
            } else {
                  $page_url = add_query_arg("shpgl_page", $page, $base_url);
                  echo '<li class="shpgl-pagination-item ' .
                        esc_attr($active_class) .
                        '"><a href="' .
                        esc_url($page_url) .
                        '" class="shpgl-pagination-link">' .
                        esc_attr($page) .
                        "</a></li>";
            }
      }
}
