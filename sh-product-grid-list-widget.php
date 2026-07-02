<?php
/**
 * Plugin Name: SH Product Grid & List Widget
 * Plugin URI: https://profiles.wordpress.org/shawnhills/
 * Description: High-performance product grid & list widget for WordPress with skeleton loading, AJAX pagination, and Elementor compatibility. Resolves common AJAX and layout issues.
 * Version: 1.0.1
 * Author: Shawn Hills
 * Author URI: https://profiles.wordpress.org/shawnhills
 * License: GPL2
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: sh-product-grid-list-widget
 * Domain Path: /languages
 * Requires at least: 6.0
 * Tested up to: 7.0
 * Requires PHP: 7.4
 * WC requires at least: 7.0
 * WC tested up to: 10.4
 * Elementor tested up to: 3.33
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}

// PHP version compatibility check
if (version_compare(PHP_VERSION, "7.4", "<")) {
    add_action("admin_notices", function (): void {
        printf(
            '<div class="notice notice-error"><p><strong>%1$s</strong> requires PHP 7.4 or higher. Current version: %2$s</p></div>',
            esc_html__('SH Product Grid & List Widget', "sh-product-grid-list-widget"),
            esc_html(PHP_VERSION)
        );
    });
    return;
}

// Elementor dependency check
if (!did_action("elementor/loaded")) {
    add_action("admin_notices", function () {
        printf(
            '<div class="notice notice-error"><p><strong>%1$s</strong> %2$s</p></div>',
            esc_html__('SH Product Grid & List Widget',"sh-product-grid-list-widget"),
            esc_html__('requires Elementor plugin to be installed and activated!', "sh-product-grid-list-widget"),
        );
    });
    return;
}

// Immutable core constants
if (!defined("SHPGL_VERSION")) {
    define("SHPGL_VERSION", "1.0.0");
}
if (!defined("SHPGL_PLUGIN_FILE")) {
    define("SHPGL_PLUGIN_FILE", __FILE__);
}
if (!defined("SHPGL_PLUGIN_DIR")) {
    define("SHPGL_PLUGIN_DIR", plugin_dir_path(__FILE__));
}
if (!defined("SHPGL_PLUGIN_URL")) {
    define("SHPGL_PLUGIN_URL", plugin_dir_url(__FILE__));
}
if (!defined("SHPGL_TEXT_DOMAIN")) {
    define("SHPGL_TEXT_DOMAIN", "sh-product-grid-list-widget");
}
if (!defined("SHPGL_ASSETS_BUILD_DIR")) {
    define("SHPGL_ASSETS_BUILD_DIR", SHPGL_PLUGIN_DIR . "assets/build/");
}
if (!defined("SHPGL_ASSETS_BUILD_URL")) {
    define("SHPGL_ASSETS_BUILD_URL", SHPGL_PLUGIN_URL . "assets/build/");
}

// PSR-4 Autoloader initialization
require_once SHPGL_PLUGIN_DIR . "includes/Autoloader.php";
require_once SHPGL_PLUGIN_DIR . "includes/Plugin.php";
require_once SHPGL_PLUGIN_DIR . "includes/Elementor/Widget_Provider.php";
require_once SHPGL_PLUGIN_DIR . "includes/AJAX_Controller.php";
require_once SHPGL_PLUGIN_DIR . "includes/Assets_Manager.php";
require_once SHPGL_PLUGIN_DIR . "includes/Cache_Manager.php";
require_once SHPGL_PLUGIN_DIR . "includes/I18n_Manager.php";

SHPGL\Product\Categories\Autoloader::init();

// Initialize plugin singleton
add_action(
    "plugins_loaded",
    [SHPGL\Product\Categories\Plugin::get_instance(), "init"],
    10
);

// Load text domain
add_action(
    "init",
    [
        SHPGL\Product\Categories\I18n_Manager::get_instance(),
        "load_plugin_textdomain",
    ],
    5
);

/**
 * Enqueue compiled frontend assets
 */
add_action("wp_enqueue_scripts", "shpgl_enqueue_assets");
function shpgl_enqueue_assets(): void
{
    $assets_path = SHPGL_ASSETS_BUILD_URL;
    $version = SHPGL_VERSION;

    // Enqueue frontend styles
    wp_enqueue_style(
        "shpgl-frontend",
        $assets_path . "css/frontend.min.css",
        [],
        $version,
        "all"
    );

    $critical_css = '
        .shpgl-product-grid-container {width:100%;box-sizing:border-box;margin:0 auto;}
        .shpgl-category-tabs-wrapper {display:flex;gap:6px;overflow-x:auto;}
        .shpgl-category-tab {padding:8px 14px;border:1px solid #e1e1e1;border-radius:4px;}
        .shpgl-category-tab.active {background:#c7c7c7;color:#fff;}
        body {font-family:Inter, sans-serif;}
      ';
    wp_add_inline_style("shpgl-frontend", $critical_css);

    // Enqueue frontend scripts
    wp_enqueue_script(
        "shpgl-frontend",
        $assets_path . "js/frontend.min.js",
        ["jquery"],
        $version,
        true
    );

    // Localize script
    wp_localize_script("shpgl-frontend", "SHPGL_GLOBALS", [
        "ajaxUrl" => admin_url("admin-ajax.php"),
        "isEditor" => defined("ELEMENTOR_EDITOR") && ELEMENTOR_EDITOR,
        "nonce" => wp_create_nonce("shpgl_ajax_nonce"),
        "i18n" => [
            "loading" => __("Loading products...", "sh-product-grid-list-widget"),
            "error_title" => __("Loading Failed", "sh-product-grid-list-widget"),
            "add_to_cart" => __("add to cart", "sh-product-grid-list-widget"),
            "pagination_total" => __("Total {total_pages} pages / {total_items} products", "sh-product-grid-list-widget"),
            "error_desc" => __("Could not load products. Please try again later.", "sh-product-grid-list-widget"),
        ],
    ]);
}

/**
 * Remove unnecessary WooCommerce/WordPress resources
 */
function shpgl_remove_unnecessary_resources()
{
    $is_editor = (defined("ELEMENTOR_EDITOR") && ELEMENTOR_EDITOR) || is_admin();
    if ($is_editor) {
        return;
    }

    if (!is_checkout() && !is_cart()) {
        wp_dequeue_style("woocommerce-layout");
        wp_dequeue_style("woocommerce-smallscreen-grid");
    }

    if (wp_script_is("jquery-migrate", "enqueued")) {
        wp_dequeue_script("jquery-migrate");
    }
}
add_action("wp_enqueue_scripts", "shpgl_remove_unnecessary_resources", 999);

/**
 * Add font preconnect links via WordPress standard filter
 */
function shpgl_optimize_font_loading($tags)
{
    $preconnect_tags = '
    <link rel="preconnect" href="' . esc_url('https://fonts.googleapis.com') . '">
    <link rel="preconnect" href="' . esc_url('https://fonts.gstatic.com') . '" crossorigin>
    ';
    return $preconnect_tags . $tags;
}
add_filter("wp_resource_hints", function($hints, $relation_type) {
   
    if ('preconnect' === $relation_type) {
        $hints[] = [
            'href' => 'https://fonts.googleapis.com',
            'crossorigin' => 'anonymous',
        ];
        $hints[] = [
            'href' => 'https://fonts.gstatic.com',
            'crossorigin' => 'anonymous',
        ];
    }
    return $hints;
}, 10, 2);
add_filter("wp_head", "shpgl_optimize_font_loading", 1);

/**
 * Enqueue Inter font via WordPress standard API
 */
function shpgl_enqueue_inter_font()
{
    wp_enqueue_style(
        "shpgl-inter-font",
        "https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&display=swap",
        [],
        SHPGL_VERSION,
        "all"
    );
}
add_action("wp_enqueue_scripts", "shpgl_enqueue_inter_font");

// Core required hook for WC10.4.3 1/2: Declare HPOS compatibility
add_action("before_woocommerce_init", function () {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
            "custom_order_tables",
            SHPGL_PLUGIN_FILE,
            true
        );
    }
});

// WC Blocks compatibility
add_filter(
    "woocommerce_blocks_support_status",
    function ($status, $feature) {
        if ("cart_checkout_blocks" === $feature) {
            return "supported";
        }
        return $status;
    },
    10,
    2
);

add_action( 'wp_enqueue_scripts', function() {
	wp_deregister_script( 'elementor-v2-editor-components' );
}, 99 );

add_action( 'admin_enqueue_scripts', function() {
	wp_deregister_script( 'elementor-v2-editor-components' );
}, 99 );