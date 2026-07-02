<?php
namespace SHPGL\Product\Categories;
/**
 * Assets management class
 * Handles conditional loading, localization, and performance optimization
 *
 * @package SHPGL\Product\Categories
 * @since 1.0.0
 */
if (!defined("ABSPATH")) {
    exit();
}

class Assets_Manager
{
    /**
     * Singleton instance
     *
     * @var self|null
     */
    private static ?self $instance = null;

    /**
     * Private constructor
     */
    private function __construct() {}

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
     * Initialize asset hooks
     *
     * @return void
     */
    public function init(): void
    {
        // Frontend assets (priority 15 - after Elementor)
        add_action(
            "wp_enqueue_scripts",
            [$this, "enqueue_frontend_assets"],
            15,
        );

        // Elementor editor assets
        add_action(
            "elementor/editor/after_enqueue_scripts",
            [$this, "enqueue_editor_assets"],
            15,
        );


        add_action(
            "wp_enqueue_scripts",
            [$this, "add_critical_inline_css"],
            20
        );

        // Resource hints (preload/prefetch)
        add_filter(
            "wp_resource_hints",
            [$this, "add_resource_hints"],
            10,
            2,
        );




    }

    /**
     * Check if page contains our Elementor widgets
     *
     * @return bool
     */
    private function has_product_widgets(): bool
    {
        global $post;

        // No post context - skip
        if (!$post || !is_a($post, "WP_Post")) {
            return false;
        }

        // Check Elementor meta data (primary storage)
        $elementor_data = get_post_meta($post->ID, "_elementor_data", true);
        if (!empty($elementor_data) && is_string($elementor_data)) {
            if (
                strpos(
                    $elementor_data,
                    '"widgetType":"shpgl_product_grid"',
                ) !== false ||
                strpos(
                    $elementor_data,
                    '"widgetType":"shpgl_product_catalog"',
                ) !== false
            ) {
                return true;
            }
        }

        // Fallback: Check post content
        $content = $post->post_content;
        return strpos($content, "shpgl_product_grid") !== false ||
            strpos($content, "shpgl_product_catalog") !== false;
    }

    /**
     * Enqueue frontend assets (conditional loading)
     *
     * @return void
     */
    public function enqueue_frontend_assets(): void
    {
        // Only load assets if widgets are present
        if (!$this->has_product_widgets()) {
            return;
        }

     
        $skeleton_css = SHPGL_ASSETS_BUILD_URL . "css/skeleton.min.css";
        if ($this->asset_exists($skeleton_css)) {
            wp_register_style(
                "shpgl-skeleton",
                $skeleton_css,
                [],
                SHPGL_VERSION,
                "all",
            );
            wp_enqueue_style("shpgl-skeleton");
        }

        // Main frontend CSS
        $frontend_css = SHPGL_ASSETS_BUILD_URL . "css/frontend.min.css";
        if ($this->asset_exists($frontend_css)) {
            wp_enqueue_style(
                "shpgl-frontend",
                $frontend_css,
                ["shpgl-skeleton"],
                SHPGL_VERSION,
                "all",
            );
        }

        // RTL support
        if (is_rtl()) {
            $rtl_css =
                SHPGL_ASSETS_BUILD_URL . "css/frontend-rtl.min.css";
            if ($this->asset_exists($rtl_css)) {
                wp_enqueue_style(
                    "shpgl-frontend-rtl",
                    $rtl_css,
                    ["shpgl-frontend"],
                    SHPGL_VERSION,
                    "all",
                );
            }
        }

        // Skeleton JS
        $skeleton_js = SHPGL_ASSETS_BUILD_URL . "js/skeleton.min.js";
        if ($this->asset_exists($skeleton_js)) {
            wp_enqueue_script(
                "shpgl-skeleton",
                $skeleton_js,
                [],
                SHPGL_VERSION,
                true,
            );
        }

        // Main frontend JS (with jQuery dependency)
        $frontend_js = SHPGL_ASSETS_BUILD_URL . "js/frontend.min.js";
        if ($this->asset_exists($frontend_js)) {
            wp_enqueue_script(
                "shpgl-frontend",
                $frontend_js,
                ["shpgl-skeleton", "jquery"],
                SHPGL_VERSION,
                true,
            );

            // Localize script with translations
            $this->localize_frontend_script("shgl-frontend");
        }
    }

    /**
     * Localize frontend script with secure translation injection
     *
     * @param string $handle Script handle
     * @return void
     */
    public function localize_frontend_script(string $handle): void
    {
        if (!wp_script_is($handle, "enqueued")) {
            return;
        }

        $translations = [
            // Status messages
            "loading" => _x(
                "Loading products...",
                "[status]",
                 "sh-product-grid-list-widget",
            ),
            "retry" => _x("Retry", "[button]",  "sh-product-grid-list-widget"),

            // ARIA labels
            "aria_grid" => _x(
                "Product catalog grid",
                "[aria-label]",
                 "sh-product-grid-list-widget",
            ),
            "aria_loading" => _x(
                "Content is loading",
                "[aria-live]",
                 "sh-product-grid-list-widget",
            ),

            // Error messages
            "error_network" => _x(
                "Network error. Check your connection.",
                "[error]",
                 "sh-product-grid-list-widget",
            ),
            "error_server" => _x(
                "Server error. Try again later.",
                "[error]",
                 "sh-product-grid-list-widget",
            ),

            // Empty state
            "no_products" => _x(
                "No products found",
                "[message]",
                 "sh-product-grid-list-widget",
            ),

            // Buttons
            "add_to_cart" => _x(
                "Add to Cart",
                "[button]",
                 "sh-product-grid-list-widget",
            ),
            "load_more" => _x(
                "Load More",
                "[button]",
                 "sh-product-grid-list-widget",
            ),
            "quick_view" => _x(
                "Quick View",
                "[button]",
                 "sh-product-grid-list-widget",
            ),

            // Misc
            "end_of_catalog" => _x(
                'You\'ve reached the end of the catalog',
                "[message]",
                 "sh-product-grid-list-widget",
            ),
        ];

        // Secure JSON encoding (XSS protection)
        $data = wp_json_encode(
            $translations,
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE,
        );

        // Inject as frozen object (prevent modification)
        wp_add_inline_script(
            $handle,
            sprintf("window.SHPGL_i18n = Object.freeze(%s);", $data),
            "before",
        );
    }

    /**
     * Enqueue Elementor editor assets
     *
     * @return void
     */
    public function enqueue_editor_assets(): void
    {
        // Editor CSS (depends on Elementor editor styles)
        $editor_css = SHPGL_ASSETS_BUILD_URL . "css/editor.min.css";
        if ($this->asset_exists($editor_css)) {
            wp_enqueue_style(
                "shpgl-editor",
                $editor_css,
                ["elementor-editor"],
                SHPGL_VERSION,
                "all",
            );
        }

        // Editor JS (depends on Elementor editor and jQuery)
        $editor_js = SHPGL_ASSETS_BUILD_URL . "js/editor.min.js";
        if ($this->asset_exists($editor_js)) {
            wp_enqueue_script(
                "shpgl-editor",
                $editor_js,
                ["elementor-editor", "jquery"],
                SHPGL_VERSION,
                true,
            );
        }
    }





    /**
     *
     * @return void
     */
    public function add_critical_inline_css(): void
    {
        if (!$this->has_product_widgets()) {
            return;
        }


        if (!wp_style_is("shpgl-skeleton", "registered") && !wp_style_is("shpgl-skeleton", "enqueued")) {
            return;
        }

        $skeleton_css_path =
            SHPGL_ASSETS_BUILD_DIR . "css/skeleton.min.css";
        if (
            !file_exists($skeleton_css_path) ||
            !is_readable($skeleton_css_path)
        ) {
            return;
        }

        // Read and minify (production only)
        $critical_css = file_get_contents($skeleton_css_path);
        if ($critical_css === false) {
            return;
        }

        // Minify for production (double-check)
        if (!defined("WP_DEBUG") || !WP_DEBUG) {
            $critical_css = $this->minify_css($critical_css);
        }


        wp_add_inline_style(
            "shpgl-skeleton",
            wp_kses($critical_css, [])
        );
    }


    /**
     * Add resource hints (preload) for critical assets
     *
     * @param array $urls Existing resource hints
     * @param string $relation_type Relation type (preload/prefetch)
     * @return array Modified resource hints
     */
    public function add_resource_hints(
        array $urls,
        string $relation_type,
    ): array {
        if ($relation_type !== "preload" || !$this->has_product_widgets()) {
            return $urls;
        }

        // Preload critical assets
        $preload_assets = [
            esc_url(SHPGL_ASSETS_BUILD_URL . "css/frontend.min.css"),
            esc_url(SHPGL_ASSETS_BUILD_URL . "js/frontend.min.js"),
        ];

        // Add unique assets only
        foreach ($preload_assets as $asset) {
            if (!in_array($asset, $urls, true)) {
                $urls[] = $asset;
            }
        }

        return $urls;
    }

    /**
     * Check if asset file exists on filesystem
     *
     * @param string $url Asset URL
     * @return bool
     */
    private function asset_exists(string $url): bool
    {
        // Convert URL to filesystem path
        $relative_path = str_replace(SHPGL_ASSETS_BUILD_URL, "", $url);
        $file_path = SHPGL_ASSETS_BUILD_DIR . $relative_path;

        return file_exists($file_path) && is_readable($file_path);
    }

    /**
     * Minimal CSS minification (for critical CSS)
     *
     * @param string $css CSS content
     * @return string Minified CSS
     */
    private function minify_css(string $css): string
    {
        // Remove comments (preserve IE conditional comments)
        $css = preg_replace("/\/\*!(?!\[if\s).*?\*\//s", "", $css);

        // Remove whitespace (safe pattern)
        $css = preg_replace("/\s*{\s*/", "{", $css);
        $css = preg_replace("/\s*}\s*/", "}", $css);
        $css = preg_replace("/\s*;\s*/", ";", $css);
        $css = preg_replace("/\s*,\s*/", ",", $css);
        $css = preg_replace("/\s*:\s*/", ":", $css);

        // Remove trailing semicolons
        $css = preg_replace("/;}/", "}", $css);

        return trim($css);
    }
}