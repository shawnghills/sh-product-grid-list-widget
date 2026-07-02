<?php

namespace SHPGL\Product\Categories\Elementor\Widgets;

/**
 * Product Grid Widget for Elementor
 * Integrates with AJAX client for dynamic product loading with skeleton screen transition
 * Handles responsive layout, secure AJAX requests, and masonry layout support
 *
 * @package SHPGL\Product\Categories\Elementor\Widgets
 * @since 1.0.0
 * @author Shawn Hills
 * @license GPL-2.0+
 */

use Elementor\Widget_Base;
use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;
use Elementor\Group_Control_Box_Shadow;
use Elementor\Group_Control_Border;
use SHPGL\Product\Categories\AJAX_Controller;
use Elementor\Plugin;

use WP_Error;

// Prevent direct file access
defined("ABSPATH") || die("Direct access denied [Error: SH_PC_002]");

/**
 * Product Grid Widget Class
 * Core functionality for rendering product grids with Elementor integration
 */
class Product_Grid_Widget extends Widget_Base
{
      /**
       * Store last query arguments for debugging purposes
       *
       * @var array
       */
      protected array $last_query_args = [];

      /**
       * Security nonce action name
       *
       * @var string
       */
      const NONCE_ACTION = "shpgl_ajax_nonce";

      /**
       * Get widget unique identifier
       *
       * @return string Unique widget slug
       */
      public function get_name(): string
      {
            return "sh_product_grid";
      }

      /**
       * Get translated widget title for Elementor editor
       *
       * @return string Localized widget title
       */
      public function get_title(): string
      {
            return __("SHPGL Products Grid", "sh-product-grid-list-widget");
      }

      /**
       * Get widget icon from Elementor icon library
       *
       * @return string Elementor icon class
       */
      public function get_icon(): string
      {
            return "eicon-products";
      }

      /**
       * Get widget categories for Elementor editor placement
       *
       * @return array List of category slugs
       */
      public function get_categories(): array
      {
            return ["sh-product-grid-list-widget", "woocommerce-elements"];
      }

      /**
       * Get script dependencies for frontend functionality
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
       * Get last query arguments for debugging
       *
       * @return array Query arguments array
       */
      public function get_last_query_args(): array
      {
            return $this->last_query_args ?? [];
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

            // Layout Type Control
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
                  "description" => __(
                        "Choose the display layout for products",
                        "sh-product-grid-list-widget",
                  ),
                  "dynamic" => ["active" => true],
            ]);

            // Desktop Columns Control
            $this->add_control("columns_desktop", [
                  "label" => __(
                        "Columns (Desktop)",
                        "sh-product-grid-list-widget",
                  ),
                  "type" => Controls_Manager::NUMBER,
                  "min" => 1,
                  "max" => 10,
                  "default" => 4,
                  "condition" => ["layout_type" => ["grid", "masonry"]],
                  "frontend_available" => true,
                  "description" => __(
                        "Number of columns for desktop view (≥1024px)",
                        "sh-product-grid-list-widget",
                  ),
            ]);

            // Tablet Columns Control
            $this->add_control("columns_tablet", [
                  "label" => __(
                        "Columns (Tablet)",
                        "sh-product-grid-list-widget",
                  ),
                  "type" => Controls_Manager::NUMBER,
                  "min" => 1,
                  "max" => 6,
                  "default" => 2,
                  "condition" => ["layout_type" => ["grid", "masonry"]],
                  "frontend_available" => true,
                  "description" => __(
                        "Number of columns for tablet view (768px-1023px)",
                        "sh-product-grid-list-widget",
                  ),
            ]);

            // Mobile Columns Control
            $this->add_control("columns_mobile", [
                  "label" => __(
                        "Columns (Mobile)",
                        "sh-product-grid-list-widget",
                  ),
                  "type" => Controls_Manager::NUMBER,
                  "min" => 1,
                  "max" => 4,
                  "default" => 1,
                  "condition" => ["layout_type" => ["grid", "masonry"]],
                  "frontend_available" => true,
                  "description" => __(
                        "Number of columns for mobile view (≤767px)",
                        "sh-product-grid-list-widget",
                  ),
            ]);

            // Products Per Page Control
            $this->add_control("products_per_page", [
                  "label" => __(
                        "Products Per Page",
                        "sh-product-grid-list-widget",
                  ),
                  "type" => Controls_Manager::NUMBER,
                  "min" => 1,
                  "max" => 100,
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

            // Show Image Control
            $this->add_control("show_image", [
                  "label" => __("Show Image", "sh-product-grid-list-widget"),
                  "type" => Controls_Manager::SWITCHER,
                  "label_on" => __("Yes", "sh-product-grid-list-widget"),
                  "label_off" => __("No", "sh-product-grid-list-widget"),
                  "return_value" => "yes",
                  "default" => "yes",
                  "frontend_available" => true,
            ]);

            // Show Quickview Control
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
                  "condition" => ["show_image" => "yes"],
                  "frontend_available" => true,
            ]);

            // Show Category Control
            $this->add_control("show_category", [
                  "label" => __("Show Category", "sh-product-grid-list-widget"),
                  "type" => Controls_Manager::SWITCHER,
                  "label_on" => __("Yes", "sh-product-grid-list-widget"),
                  "label_off" => __("No", "sh-product-grid-list-widget"),
                  "return_value" => "yes",
                  "default" => "yes",
                  "frontend_available" => true,
            ]);

            // Show Title Control
            $this->add_control("show_title", [
                  "label" => __("Show Title", "sh-product-grid-list-widget"),
                  "type" => Controls_Manager::SWITCHER,
                  "label_on" => __("Yes", "sh-product-grid-list-widget"),
                  "label_off" => __("No", "sh-product-grid-list-widget"),
                  "return_value" => "yes",
                  "default" => "yes",
                  "frontend_available" => true,
            ]);

            // Show Rating Control
            $this->add_control("show_rating", [
                  "label" => __("Show Rating", "sh-product-grid-list-widget"),
                  "type" => Controls_Manager::SWITCHER,
                  "label_on" => __("Yes", "sh-product-grid-list-widget"),
                  "label_off" => __("No", "sh-product-grid-list-widget"),
                  "return_value" => "yes",
                  "default" => "yes",
                  "frontend_available" => true,
            ]);

            // Show Price Control
            $this->add_control("show_price", [
                  "label" => __("Show Price", "sh-product-grid-list-widget"),
                  "type" => Controls_Manager::SWITCHER,
                  "label_on" => __("Yes", "sh-product-grid-list-widget"),
                  "label_off" => __("No", "sh-product-grid-list-widget"),
                  "return_value" => "yes",
                  "default" => "yes",
                  "frontend_available" => true,
            ]);

            // Show Short Description Control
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
                  "frontend_available" => true,
            ]);

            // Show Add to Cart Control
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

            // Product Categories Control
            $product_categories = $this->get_product_categories();
            $categories_options = [
                  "all" => __("All Categories", "sh-product-grid-list-widget"),
            ];

            if (\Elementor\Plugin::$instance->editor->is_edit_mode()) {
                  wp_cache_delete(
                        "sh_pc_categories_" . get_current_blog_id(),
                        "sh_product_categories",
                  );
            }

            if (is_array($product_categories) && !empty($product_categories)) {
                  $categories_options += $product_categories;
            }

            $this->add_control("include_categories", [
                  "label" => __(
                        "Include Categories",
                        "sh-product-grid-list-widget",
                  ),
                  "type" => Controls_Manager::SELECT2,
                  "multiple" => true,
                  "options" => $categories_options,
                  "default" => "all",
                  "label_block" => true,
                  "frontend_available" => true,
                  "description" => __(
                        "Select product categories to include (leave empty for all)",
                        "sh-product-grid-list-widget",
                  ),
            ]);

            // Stock Status Control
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
                  "frontend_available" => true,
            ]);

            // Order By Control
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
                  "frontend_available" => true,
            ]);

            // Order Direction Control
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
                  "frontend_available" => true,
            ]);

            $this->end_controls_section();

            // AJAX Settings Section
            $this->start_controls_section("section_ajax", [
                  "label" => __("AJAX Settings", "sh-product-grid-list-widget"),
                  "tab" => Controls_Manager::TAB_CONTENT,
            ]);

            // Enable AJAX Loading Control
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
                  "frontend_available" => true,
                  "description" => __(
                        "Load products asynchronously with skeleton screen transition",
                        "sh-product-grid-list-widget",
                  ),
            ]);

            // Loading Animation Control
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
                  "condition" => ["enable_ajax" => "yes"],
                  "frontend_available" => true,
            ]);

            $this->end_controls_section();

            // Pagination Settings Section
            $this->start_controls_section("section_pagination", [
                  "label" => __(
                        "Pagination Settings",
                        "sh-product-grid-list-widget",
                  ),
                  "tab" => Controls_Manager::TAB_CONTENT,
            ]);

            // Enable Pagination Control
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
                  "frontend_available" => true,
                  "description" => __(
                        "Enable pagination to display more products by page navigation",
                        "sh-product-grid-list-widget",
                  ),
            ]);

            $this->end_controls_section();
      }

      /**
       * Register style controls for product grid styling
       * Includes card styling, typography, spacing and layout-specific styles
       *
       * @return void
       */
      private function register_style_controls(): void
      {
            // Product Card Style Section
            $this->start_controls_section("section_style_card", [
                  "label" => __(
                        "SHPGL Products Card",
                        "sh-product-grid-list-widget",
                  ),
                  "tab" => Controls_Manager::TAB_STYLE,
            ]);

            // Card Background Color Control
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

            // Card Border Control
            $this->add_group_control(Group_Control_Border::get_type(), [
                  "name" => "card_border",
                  "label" => __("Border", "sh-product-grid-list-widget"),
                  "selector" => "{{WRAPPER}} .shpgl-product-card",
            ]);

            // Card Border Radius Control
            $this->add_control("card_border_radius", [
                  "label" => __("Border Radius", "sh-product-grid-list-widget"),
                  "type" => Controls_Manager::DIMENSIONS,
                  "size_units" => ["px", "em", "%"],
                  "selectors" => [
                        "{{WRAPPER}} .shpgl-product-card" =>
                              "border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}} !important;",
                  ],
            ]);

            // Card Box Shadow Control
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

            // Title Typography Control
            $this->add_group_control(Group_Control_Typography::get_type(), [
                  "name" => "title_typography",
                  "label" => __(
                        "Title Typography",
                        "sh-product-grid-list-widget",
                  ),
                  "selector" => "{{WRAPPER}} .shpgl-product-title",
            ]);

            // Price Typography Control
            $this->add_group_control(Group_Control_Typography::get_type(), [
                  "name" => "price_typography",
                  "label" => __(
                        "Price Typography",
                        "sh-product-grid-list-widget",
                  ),
                  "selector" => "{{WRAPPER}} .shpgl-product-price",
            ]);

            // Category Typography Control
            $this->add_group_control(Group_Control_Typography::get_type(), [
                  "name" => "category_typography",
                  "label" => __(
                        "Category Typography",
                        "sh-product-grid-list-widget",
                  ),
                  "selector" => "{{WRAPPER}} .shpgl-product-category",
            ]);

            // Short Description Typography Control
            $this->add_group_control(Group_Control_Typography::get_type(), [
                  "name" => "short_description_typography",
                  "label" => __(
                        "Short Description Typography",
                        "sh-product-grid-list-widget",
                  ),
                  "selector" => "{{WRAPPER}} .shpgl-product-short-description",
            ]);

            $this->end_controls_section();

            // Grid Spacing Style Section
            $this->start_controls_section("section_style_spacing", [
                  "label" => __("Grid Spacing", "sh-product-grid-list-widget"),
                  "tab" => Controls_Manager::TAB_STYLE,
                  "condition" => ["layout_type" => ["grid", "masonry"]],
            ]);

            // Grid Gap Control
            $this->add_control("grid_gap", [
                  "label" => __(
                        "Column/Row Gap",
                        "sh-product-grid-list-widget",
                  ),
                  "type" => Controls_Manager::SLIDER,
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

            // Masonry Gutter Control
            $this->add_control("masonry_gutter", [
                  "label" => __(
                        "Masonry Gutter",
                        "sh-product-grid-list-widget",
                  ),
                  "type" => Controls_Manager::SLIDER,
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

            // List Layout Padding Control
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
                        "{{WRAPPER}} .shppgl-layout-list .shpgl-list-card" =>
                              "padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}} !important;",
                  ],
                  "frontend_available" => true,
            ]);

            // Spinner Color Control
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

            // Spinner Size Control
            $this->add_control("spinner_size", [
                  "label" => __(
                        "Spinner Size (px)",
                        "sh-product-grid-list-widget",
                  ),
                  "type" => Controls_Manager::NUMBER,
                  "min" => 20,
                  "max" => 100,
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

            // Cache Duration Control
            $this->add_control("cache_duration", [
                  "label" => __(
                        "Cache Duration (seconds)",
                        "sh-product-grid-list-widget",
                  ),
                  "type" => Controls_Manager::NUMBER,
                  "min" => 60,
                  "max" => 3600,
                  "default" => 300,
                  "description" => __(
                        "Time to cache product data (5-60 minutes) - improves performance",
                        "sh-product-grid-list-widget",
                  ),
            ]);

            // Debug Mode Control (Admin Only)
            if (current_user_can("manage_options")) {
                  $this->add_control("debug_mode", [
                        "label" => __(
                              "Debug Mode",
                              "sh-product-grid-list-widget",
                        ),
                        "type" => Controls_Manager::SWITCHER,
                        "label_on" => "On",
                        "label_off" => "Off",
                        "return_value" => "yes",
                        "default" => "no",
                        "frontend_available" => true,
                        "description" => __(
                              "Show debug information (only visible to administrators)",
                              "sh-product-grid-list-widget",
                        ),
                  ]);
            }

            // Enable Preview Data Control (Editor Only)
            $this->add_control("enable_preview_data", [
                  "label" => __(
                        "Enable Preview Data (Editor)",
                        "sh-product-grid-list-widget",
                  ),
                  "type" => Controls_Manager::SWITCHER,
                  "label_on" => "On",
                  "label_off" => "Off",
                  "return_value" => "yes",
                  "default" => "yes",
                  "description" => __(
                        "Show mock preview data in Elementor editor (no real product query)",
                        "sh-product-grid-list-widget",
                  ),
                  "condition" => ["editor" => true],
            ]);

            $this->end_controls_section();
      }

      /**
       * Register pro version controls (empty base implementation)
       * To be extended/overridden in Pro version of the widget
       *
       * @return void
       */
      protected function register_pro_controls(): void
      {
            $this->start_controls_section("section_advanced_pro", [
                  "label" => __("Pro Version", "sh-product-grid-list-widget"),
                  "tab" => Controls_Manager::TAB_ADVANCED,
            ]);
            if (current_user_can("manage_options")) {
                  $this->add_control("pro_feature_notice", [
                        "type" => Controls_Manager::RAW_HTML,
                        "raw" => __(
                              "This feature is available in the Pro version.",
                              "sh-product-grid-list-widget",
                        ),
                        "content_classes" =>
                              "elementor-panel-alert elementor-panel-alert-info",
                  ]);
            }

            $this->end_controls_section();
      }

      /**
       * Get product categories for control options with caching
       * Retrieves and caches WooCommerce product categories with product counts
       *
       * @return array Associative array of category IDs => "Name (Count)"
       */
      private function get_product_categories(): array
      {
            $cache_key = "shpgl_pc_categories_" . get_current_blog_id();
            $cache_group = "shpgl_product_categories";
            $cached_categories = wp_cache_get($cache_key, $cache_group);

            if ($cached_categories) {
                  return $cached_categories;
            }

            $terms = get_terms([
                  "taxonomy" => "product_cat",
                  "hide_empty" => false,
                  "orderby" => "name",
                  "order" => "ASC",
                  "hierarchical" => true,
            ]);

            $categories = [];

            if (!is_wp_error($terms) && !empty($terms)) {
                  foreach ($terms as $term) {
                        if ($term->slug === "uncategorized") {
                              continue;
                        }

                        // if empty  not display
                        if (
                              $term->count <= 0 &&
                              !$this->has_child_products($term->term_id)
                        ) {
                              continue;
                        }

                        $categories[$term->term_id] = sprintf(
                              "%s (%d)",
                              esc_html($term->name),
                              absint($term->count),
                        );
                  }
            }

            wp_cache_set($cache_key, $categories, $cache_group, 3600);

            return $categories;
      }

      private function has_child_products(int $parent_term_id): bool
      {
            $child_terms = get_terms([
                  "taxonomy" => "product_cat",
                  "parent" => $parent_term_id,
                  "hide_empty" => true,
            ]);
            return !is_wp_error($child_terms) && !empty($child_terms);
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
            $salt = defined("SHPGL_SECURITY_SALT")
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
                  $skeleton_html .= '<div class="shpgl-skeleton-grid">';
                  $skeleton_html .=
                        '<div class=" shpgl-loading-container shpgl-loading-spinner">';
                  $skeleton_html .=
                        '<div class="shpgl-spinner" aria-label="' .
                        esc_attr__(
                              "Loading products...",
                              "sh-product-grid-list-widget",
                        ) .
                        '"></div>';
                  $skeleton_html .= "</div>";
                  $skeleton_html .= "</div>";
            } else {
                  $skeleton_html .=
                        '<div class="shpgl-loading-container shpgl-loading-skeleton" aria-label="' .
                        esc_attr__(
                              "Loading product previews...",
                              "sh-product-grid-list-widget",
                        ) .
                        '">';
                  $skeleton_html .=
                        '<div class="shpgl-skeleton-grid shpgl-layout-' .
                        esc_attr($layout_type) .
                        '"
                 style="--shpgl-cols-desktop: ' .
                        esc_attr($cols_desktop) .
                        ';
                        --shppgl-cols-tablet: ' .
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

                  $skeleton_html .= "</div>";
                  $skeleton_html .= "</div>";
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

            $list_skeleton .=
                  '<div class="shpgl-product-card shpgl-product-list shpgl-skeleton-item">';
            $list_skeleton .=
                  '  <div class="shpgl-product-image shpgl-skeleton-img"></div>';
            $list_skeleton .=
                  '  <div class="shpgl-product-content shpgl-skeleton-content">';
            $list_skeleton .=
                  '    <div class="shpgl-product-category shpgl-skeleton-line shpgl-skeleton-line-sm"></div>';
            $list_skeleton .=
                  '    <div class="shpgl-product-title shpgl-skeleton-line shpgl-skeleton-line-md"></div>';
            $list_skeleton .=
                  '    <div class="shpgl-product-price shpgl-skeleton-line shpgl-skeleton-line-sm"></div>';
            $list_skeleton .=
                  '    <div class="shpgl-product-short-description shpgl-skeleton-line shpgl-skeleton-line-lg shpgl-skeleton-line-multi"></div>';
            $list_skeleton .=
                  '    <div class="shpgl-product-add-to-cart shpgl-skeleton-btn"></div>';
            $list_skeleton .= "  </div>";
            $list_skeleton .= "</div>";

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

            $item_html =
                  '<div class="shpgl-skeleton-card shpgl-skeleton-item">';

            if ($show_image === "yes") {
                  $item_html .=
                        '<div class="shpgl-skeleton-image skeleton-placeholder"></div>';
            }

            $item_html .= '<div class="shpgl-skeleton-content">';

            if ($show_title === "yes") {
                  $item_html .=
                        '<h3 class="shpgl-skeleton-line shpgl-skeleton-line-sm skeleton-placeholder"></h3>';
            }

            if ($show_price === "yes") {
                  $item_html .=
                        '<div class="shpgl-skeleton-line shpgl-skeleton-line-lg skeleton-placeholder"></div>';
            }

            if ($show_add_to_cart === "yes") {
                  $item_html .=
                        '<div class="shpgl-skeleton-line shpgl-skeleton-line-md skeleton-placeholder"></div>';
            }

            $item_html .= "</div></div>";

            return $item_html;
      }

      /**
       * Main render method for the widget
       * Outputs the product grid container with appropriate settings and AJAX configuration
       *
       * @return void
       */
      protected function render(): void
      {
            $settings = $this->get_settings_for_display();

            // error_log('SH PC: Encoded settings - ' .  wp_json_encode($settings));
            $widget_id = $this->get_id();
            $enable_ajax = $settings["enable_ajax"] === "yes";
            $is_editor = Plugin::$instance->editor->is_edit_mode();
            $enable_pagination = $settings["enable_pagination"] ?? "no";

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

            echo '<div id="shpgl-grid-' .
                  esc_attr($widget_id) .
                  '"
                  class="shpgl-product-grid-container"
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
       * Render product grid with actual product data
       * Generates HTML for product cards based on configuration settings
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

            $current_page = 1;
            $is_ajax = $settings["enable_ajax"] ?? false;

            if (!$is_ajax) {
                  $page = absint(get_query_var("paged", 1));
                  // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                  $raw_page = filter_input(
                        INPUT_GET,
                        "shpc_page",
                        FILTER_VALIDATE_INT,
                  );
                  if (null !== $raw_page && $raw_page > 0) {
                        $page = absint($raw_page);
                  }

                  $current_page = max(1, $page);
            }

            $query_params = [
                  "category_ids" => $settings["include_categories"] ?? [],
                  "per_page" => $settings["products_per_page"] ?? 12,
                  "page" => $current_page,
                  "layout" => $settings["layout"] ?? "grid",
                  "stock_status" => $settings["stock_status"] ?? "any",
                  "order_by" => $settings["order_by"] ?? "menu_order",
                  "order" => $settings["order"] ?? "asc",
                  "debug_mode" => $settings["debug_mode"] ?? "no",
                  "enable_pagination" => $enable_pagination,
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
                  // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                  $raw_page = filter_input(
                        INPUT_GET,
                        "shpc_page",
                        FILTER_VALIDATE_INT,
                  );
                  $shpc_page =
                        null !== $raw_page && $raw_page > 0
                              ? absint($raw_page)
                              : 0;

                  $current_get_page =
                        $shpc_page > 0
                              ? $shpc_page
                              : absint(get_query_var("paged", 1));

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
                  echo '<div class="shpgl-empty-state">';
                  echo "<p>" .
                        esc_html__(
                              "No products found",
                              "sh-product-grid-list-widget",
                        ) .
                        "</p>";
                  echo "</div>";
                  return;
            }

            echo '<div class="shpgl-product-grid shpgl-layout-' .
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

            foreach ($products_data as $product) {
                  //                  echo $this->render_product_card(
                  //                        $product,
                  //                        $settings["display"],
                  //                        $settings["layout"],
                  //                  );

                  $display_settings = isset($settings["display"])
                        ? $settings["display"]
                        : [];
                  $layout_type = isset($settings["layout"])
                        ? sanitize_key($settings["layout"])
                        : "grid";

                  $product_card_html = $this->render_product_card(
                        $product,
                        $display_settings,
                        $layout_type,
                  );

                  // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Method internally escapes all HTML output
                  echo $product_card_html;
            }

            echo "</div>";

            if (
                  $settings["debug_mode"] === "yes" &&
                  current_user_can("manage_options")
            ) {
                  echo '<div class="shpgl-debug-info">';

                  $debug_html = sprintf(
                        "<p><strong>Debug Info:</strong> Products: %s, Execution Time: %ss, Current Page: %s, Total Pages: %s</p>",
                        esc_html(count($products_data)),
                        esc_html($execution_time),
                        esc_html($current_page),
                        esc_html($total_pages),
                  );
                  // phpcs:ignore
                  echo $debug_html;
                  echo "</div>";
            }

            if ($enable_pagination === "yes" && $total_pages > 1) {
                  $this->render_pagination(
                        $current_page,
                        $total_pages,
                        $total_products,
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
            $thumbnail_url = $image_id
                  ? wp_get_attachment_image_src(
                        $image_id,
                        "woocommerce_thumbnail",
                  )[0]
                  : wc_placeholder_img_src();
            $full_image_url = $image_id
                  ? wp_get_attachment_image_src($image_id, "full")[0]
                  : $thumbnail_url;

            ob_start();
            ?>
                <div class="shpgl-product-card  <?php echo esc_attr(
                      $main_product_class,
                ); ?>" data-product-id="<?php echo esc_attr(
      $product["id"],
); ?>">
                        <?php if ($display["show_image"] === "yes"): ?>
                                <div class="shpgl-product-image">
                                        <?php if (
                                              $display["show_quickview"] ===
                                              "yes"
                                        ): ?>
                                                <a href="#" class="shpgl-quickview-trigger-img"
                                                        data-product-id="<?php echo esc_attr(
                                                              $product["id"],
                                                        ); ?>"
                                                        data-image="<?php echo esc_url(
                                                              $full_image_url,
                                                        ); ?>"
                                                        data-title="<?php echo esc_attr(
                                                              $product["name"],
                                                        ); ?>">
                                                        <img src="<?php echo esc_url(
                                                              $thumbnail_url,
                                                        ); ?>" alt="<?php echo esc_attr(
      $product["name"],
); ?>" loading="lazy">
                                                </a>
                                        <?php else: ?>
                                                <a href="<?php echo esc_url(
                                                      $product["permalink"],
                                                ); ?>" aria-label="<?php echo esc_attr(
      $product["name"],
); ?>">
                                                        <img src="<?php echo esc_url(
                                                              $thumbnail_url,
                                                        ); ?>" alt="<?php echo esc_attr(
      $product["name"],
); ?>" loading="lazy">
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
                                                <?php echo wp_kses_post(
                                                      wp_trim_words(
                                                            $product[
                                                                  "short_description"
                                                            ],
                                                            20,
                                                      ),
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
                        "shpc_cat_id",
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
                              "shpc_page",
                              $prev_page,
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
                              "shpc_page",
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

            /* translators: 1: Total products count, 2: Current page number, 3: Total pages */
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
                  $page_url = add_query_arg("shpc_page", $page, $base_url);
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
