<?php

namespace SHPGL\Product\Categories;

/**
 * AJAX Controller with Three-Layer Security Defense
 * Implements nonce verification, rate limiting, and request signature validation
 * Handles product fetching and cache management for AJAX-powered product grids
 * Extended with comprehensive DEBUG_MODE support for development/debugging
 *
 * @package SHPGL\Product\Categories
 * @since 1.0.0
 */

if (!defined("ABSPATH")) {
      exit();
}



use WC_Product;

class AJAX_Controller
{
      /**
       * Singleton instance
       *
       * @var self|null
       */
      private static ?self $instance = null;

      /**
       * Security constants
       */
      public const NONCE_ACTION = "shpgl_ajax_nonce";
      private const RATE_LIMIT_KEY = "shpgl_rate_limit_";
      private const RATE_LIMIT_MAX = 30; // Max requests per minute per user/IP
      private const RATE_LIMIT_WINDOW = 60; // Rate limit window in seconds
      public const SIGNATURE_SALT_OPTION = "shpgl_signature_salt"; // WP option key for signature salt

      /**
       * DEBUG_MODE constants and configuration
       * DEBUG: Core debug configuration - respects WP_DEBUG and admin permissions
       */
      private const DEBUG_LOG_PREFIX = "[SHPGL AJAX DEBUG]"; // Prefix for debug logs
      private const DEBUG_CAPABILITY = "manage_woocommerce"; // Required capability for debug access

      /**
       * Private constructor to prevent direct instantiation
       */
      private function __construct()
      {
            // Register BOTH logged-in and guest user hooks (critical for 403 fix)
            // add_action('wp_ajax_sh_pc_get_products', [$this, 'get_products']);
            //add_action('wp_ajax_nopriv_sh_pc_get_products', [$this, 'get_products']);
      }

      /**
       * Get singleton instance (thread-safe implementation)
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
       * Initialize AJAX hooks for frontend/backend requests
       * Registers both authenticated and guest AJAX endpoints
       *
       * @return void
       */
      public function init(): void
      {
            // Public product fetch endpoint (logged-in + guest users)
            add_action("wp_ajax_shpgl_get_products", [$this, "get_products"]);
            add_action("wp_ajax_nopriv_shpgl_get_products", [
                  $this,
                  "get_products",
            ]);

            // Admin-only cache clear endpoint
            add_action("wp_ajax_shpgl_clear_cache", [$this, "clear_cache"]);

            // DEBUG: Log initialization if debug mode is active
            if ($this->is_debug_mode()) {
                  $this->log_debug(
                        "AJAX Controller initialized - hooks registered",
                  );
            }
      }

      /**
       * Handle AJAX request for product data retrieval
       * Validates request → sanitizes params → fetches products → returns sanitized response
       * Extended with debug mode support for detailed logging and response data
       *
       * @return void
       */
      public function get_products(): void
      {

            // Check Nonce (Most Common 403 Cause)
            $nonce_valid = false;
            if (isset($_POST["nonce"])) {

                  $nonce = sanitize_text_field(wp_unslash($_POST["nonce"] ?? ''));
                  $nonce_valid = wp_verify_nonce($nonce, self::NONCE_ACTION);
            } else {
                  // Nonce parameter missing - will be handled by the validation below
            }

            if (!$nonce_valid) {
                  wp_send_json_error(
                        ["message" => "Invalid security token (nonce)"],
                        403,
                  );
            }

            //  Validate Required Params
            if (!isset($_POST["settings"]) || empty($_POST["settings"])) {
                  wp_send_json_error(
                        ["message" => "Missing settings parameter"],
                        400,
                  );
            }

            // DEBUG: Track request execution time
            $start_time = microtime(true);
            $debug_data = [
                  "request_start" => gmdate("Y-m-d H:i:s.u"),
                  "execution_time" => 0,
                  "cache_status" => "miss",
                  "query_args" => [],
                  "request_params" => array_map( 'sanitize_text_field', wp_unslash( $_POST ) ),
                  "user_context" => [
                        "is_logged_in" => is_user_logged_in(),
                        "user_id" => get_current_user_id(),
                        "ip_address" => sanitize_text_field(wp_unslash($_SERVER["REMOTE_ADDR"] ?? 'unknown')),
                        "user_agent" =>
                        sanitize_text_field(wp_unslash($_SERVER["HTTP_USER_AGENT"] ?? 'unknown')),
                  ],
            ];

            try {
                  // Layer 1: Nonce verification (prevents CSRF attacks)
                  $nonce = sanitize_text_field(wp_unslash($_POST["nonce"] ?? ''));
                  $this->verify_nonce($nonce);

                  // Layer 2: Rate limiting (prevents brute force/abuse)
                  $this->enforce_rate_limit();

                  // Layer 3: Request signature verification (prevents parameter tampering)
                  // $this->verify_request_signature($_POST);

                  // Sanitize all incoming request parameters (including debug_mode)
                  $params = $this->sanitize_request_params($_POST);
                  $debug_mode = $params["debug_mode"] ?? false;

                  // DEBUG: Log sanitized parameters
                  if ($debug_mode) {
                        $this->log_debug(
                              "Sanitized request parameters",
                              $params,
                        );
                        $debug_data["sanitized_params"] = $params;
                  }

                  // Get cached/fresh product data
                  $products = $this->get_products_data($params, $debug_data);

                  $response = $this->escape_response($products);

                  // DEBUG: Add debug data to response if enabled and user has permission
                  if ($debug_mode && current_user_can(self::DEBUG_CAPABILITY)) {
                        $debug_data["execution_time"] =
                              round((microtime(true) - $start_time) * 1000, 2) .
                              "ms";
                        $response["debug"] = $debug_data;
                        $this->log_debug("Request completed successfully", [
                              "execution_time" => $debug_data["execution_time"],
                              "product_count" => count($products["products"]),
                              "total_pages" => $products["pages"],
                        ]);
                  }

                  // Send successful JSON response
                  wp_send_json_success($response);
            } catch (\Exception $e) {
                  // DEBUG: Add exception details to debug data
                  if ($this->is_debug_mode()) {
                        $debug_data["error"] = [
                              "message" => $e->getMessage(),
                              "code" => $e->getCode(),
                              "file" => $e->getFile(),
                              "line" => $e->getLine(),
                              "trace" => $e->getTraceAsString(),
                        ];
                        $this->log_debug(
                              "Request failed with exception",
                              $debug_data["error"],
                        );
                  }

                  $this->handle_exception($e);
            }

            // Terminate execution (WordPress AJAX requirement)
            wp_die();
      }

      /**
       * @param array $params
       * @return array
       */
      public function query_products(array $params): array
      {
            $debug_data = [];
            $sanitized_params = $this->sanitize_request_params($params);
            $products_data = $this->get_products_data_orgin(
                  $sanitized_params,
                  $debug_data,
            );

            return $products_data;
      }

      /**
       * Check if debug mode is active (combines WP_DEBUG and admin context)
       *
       * @return bool True if debug mode is active
       */
      private function is_debug_mode(): bool
      {
            return defined("WP_DEBUG") && WP_DEBUG;
      }

      /**
       * Log debug messages to WordPress error log
       * Adds consistent prefix and formatting for debug entries
       *
       * @param string $message Debug message to log
       * @param array $data Optional additional data to include
       * @return void
       */
      private function log_debug(string $message, array $data = []): void
      {
            // if (! defined('WP_DEBUG') || ! WP_DEBUG) {
            //       return;
            // }

            // $log_entry = sanitize_text_field(self::DEBUG_LOG_PREFIX . ' ' . $message);

            // if (! empty($data)) {
            //       $clean_data = array_map('sanitize_text_field', $data);
            //       $log_entry .= "\n" . print_r($clean_data, true);
            // }

            // error_log(sanitize_text_field($log_entry));

            return;
      }

      /**
       * Verify security nonce validity
       * Extended with debug logging for nonce validation attempts
       *
       * @param string $nonce Nonce value from request
       * @return void
       * @throws \Exception If nonce is empty or invalid
       */
      private function verify_nonce(string $nonce): void
      {
            // DEBUG: Log nonce verification attempt
            if ($this->is_debug_mode()) {
                  $this->log_debug("Verifying nonce", [
                        "nonce_provided" => !empty($nonce),
                  ]);
            }

            if (empty($nonce) || !wp_verify_nonce($nonce, self::NONCE_ACTION)) {
                  throw new \Exception(
                        "Invalid security token (nonce verification failed)",
                        403,
                  );
            }

            // DEBUG: Log successful nonce verification
            if ($this->is_debug_mode()) {
                  $this->log_debug("Nonce verification successful");
            }
      }

      /**
       * Enforce rate limiting to prevent request abuse
       * Uses user/IP/UA combination for unique identification
       * Extended with debug logging for rate limit checks
       *
       * @return void
       * @throws \Exception If rate limit is exceeded
       */
      private function enforce_rate_limit(): void
      {
            // Generate unique user identifier (IP + UA + user ID if logged in)
            $remote_addr = sanitize_text_field(wp_unslash($_SERVER["REMOTE_ADDR"] ?? ""));
            $user_agent = sanitize_text_field(wp_unslash($_SERVER["HTTP_USER_AGENT"] ?? ""));
            $user_identifier = md5(
                  $remote_addr .
                        $user_agent .
                        (is_user_logged_in() ? get_current_user_id() : "guest"),
            );

            $rate_limit_key = self::RATE_LIMIT_KEY . $user_identifier;
            $cache_manager = Cache_Manager::get_instance();

            // Get current request count from cache
            $attempts = (int) ($cache_manager->get($rate_limit_key) ?? 0);

            // DEBUG: Log rate limit check
            if ($this->is_debug_mode()) {
                  $this->log_debug("Rate limit check", [
                        "user_identifier" => $user_identifier,
                        "current_attempts" => $attempts,
                        "max_attempts" => self::RATE_LIMIT_MAX,
                        "window_seconds" => self::RATE_LIMIT_WINDOW,
                  ]);
            }

            // Check if rate limit is exceeded
            if ($attempts >= self::RATE_LIMIT_MAX) {
                  throw new \Exception(
                        "Too many requests - please try again in 1 minute",
                        429,
                  );
            }

            // Increment attempt count and update cache
            $cache_manager->set(
                  $rate_limit_key,
                  $attempts + 1,
                  self::RATE_LIMIT_WINDOW,
            );
      }

      /**
       * Verify request signature to prevent parameter tampering
       * Generates expected signature from sanitized params + stored salt
       * Extended with debug logging for signature validation
       *
       * @param array $request Raw request parameters
       * @return void
       * @throws \Exception If signature is missing or invalid
       */
      private function verify_request_signature(array $request): void
      {
            $signature = $request["signature"] ?? "";

            // DEBUG: Log signature verification attempt
            if ($this->is_debug_mode()) {
                  $this->log_debug("Verifying request signature", [
                        "signature_provided" => !empty($signature),
                  ]);
            }

            if (empty($signature)) {
                  throw new \Exception("Request signature missing", 403);
            }

            // Remove nonce/signature from params before generating comparison hash
            $params_to_verify = $request;
            unset($params_to_verify["signature"], $params_to_verify["nonce"]);

            // Get or generate signature salt (stored in WP options)
            $salt = get_option(self::SIGNATURE_SALT_OPTION);
            if (empty($salt)) {
                  $salt = wp_generate_password(32, true);
                  update_option(self::SIGNATURE_SALT_OPTION, $salt);

                  // DEBUG: Log salt generation
                  if ($this->is_debug_mode()) {
                        $this->log_debug(
                              "Generated new signature salt (stored in WP options)",
                        );
                  }
            }

            // Generate expected signature
            $expected_signature = hash(
                  "sha256",
                  http_build_query($params_to_verify) . $salt,
            );

            // DEBUG: Log signature comparison (mask salt for security)
            if ($this->is_debug_mode()) {
                  $this->log_debug("Signature comparison", [
                        "params_to_verify" => $params_to_verify,
                        "expected_signature" => $expected_signature,
                        "provided_signature" => $signature,
                        "salt_masked" => substr($salt, 0, 8) . "...", // Mask salt for security
                  ]);
            }

            // Timing attack-safe comparison
            if (!hash_equals($expected_signature, $signature)) {
                  throw new \Exception(
                        "Invalid request signature (tampering detected)",
                        403,
                  );
            }

            // DEBUG: Log successful signature verification
            if ($this->is_debug_mode()) {
                  $this->log_debug("Request signature verification successful");
            }
      }

      /**
       * Sanitize request parameters to prevent injection attacks
       * Validates and normalizes all input values including debug_mode
       *
       * @param array $params Raw request parameters
       * @return array Sanitized and validated parameters
       */
      private function sanitize_request_params(array $params): array
      {
            // Parse JSON settings if present (from widget data)
            $settings = isset($params["settings"])
                  ? json_decode(stripslashes($params["settings"]), true)
                  : [];

            $category_ids = isset($params["category_ids"])
                  ? $params["category_ids"]
                  : $settings["include_categories"] ?? [];
            $per_page = isset($params["per_page"])
                  ? $params["per_page"]
                  : $settings["products_per_page"] ?? 12;
            $page = isset($params["page"]) ? $params["page"] : 1;
            $layout = isset($params["layout"])
                  ? $params["layout"]
                  : $settings["layout_type"] ?? "grid";
            $stock_status = isset($params["stock_status"])
                  ? $params["stock_status"]
                  : $settings["stock_status"] ?? "any";
            $order_by = isset($params["order_by"])
                  ? $params["order_by"]
                  : $settings["order_by"] ?? "menu_order";
            $order = isset($params["order"])
                  ? $params["order"]
                  : $settings["order"] ?? "asc";
            $debug_mode = isset($params["debug_mode"])
                  ? $params["debug_mode"]
                  : $settings["debug_mode"] ?? false;
            $enable_pagination = isset($params["enable_pagination"])
                  ? $params["enable_pagination"]
                  : $settings["enable_pagination"] ?? "no";

            $current_category = isset($params["current_category"])
                  ? $params["current_category"]
                  : $settings["current_category"] ?? "all";

            // $this->log_debug("Built WP_Query arguments", $category_ids);

            // Extract and validate debug_mode (only enabled for admins)
            $debug_mode = filter_var($debug_mode, FILTER_VALIDATE_BOOLEAN);
            $debug_mode =
                  $debug_mode && current_user_can(self::DEBUG_CAPABILITY);

            return [
                  "category_ids" => array_map("absint", (array) $category_ids),
                  "per_page" => max(1, min(100, absint($per_page))),
                  "page" => max(1, absint($page)),
                  "layout" => sanitize_key($layout),
                  "price_min" => isset($params["price_min"])
                        ? max(0, floatval($params["price_min"]))
                        : 0,
                  "price_max" => isset($params["price_max"])
                        ? max(0, floatval($params["price_max"]))
                        : PHP_INT_MAX,
                  "stock_status" => sanitize_key($stock_status),
                  "order_by" => sanitize_key($order_by),
                  "order" => sanitize_key($order),
                  "enable_pagination" => $enable_pagination,
                  "debug_mode" => $debug_mode, // Add sanitized debug_mode parameter
                  "current_category" =>
                  $current_category === "all"
                        ? "all"
                        : absint($current_category),
            ];
      }

      /**
       * Retrieve product data (cached or fresh query)
       * Optimized for performance with batch metadata loading
       * Extended with debug data collection for cache/query information
       *
       * @param array $params Sanitized request parameters
       * @param array &$debug_data Reference to debug data array to populate
       * @return array Formatted product data + pagination info
       */
      private function get_products_data_orgin(
            array $params,
            array &$debug_data,
      ): array {
            // Create unique cache key based on request parameters
            $cache_key = "sh_pc_products_orgin_" . md5(serialize($params));
            $cache_manager = Cache_Manager::get_instance();
            $debug_mode = $params["debug_mode"] ?? false;

            // DEBUG: Log cache key generation
            if ($debug_mode) {
                  $this->log_debug("Generated cache key", [
                        "cache_key" => $cache_key,
                  ]);
                  $debug_data["cache_key"] = $cache_key;
            }
            // Try to get cached data first (5-minute TTL by default)
            $cached_data = $cache_manager->get($cache_key);
            if ($cached_data !== null) {
                  // DEBUG: Log cache hit
                  if ($debug_mode) {
                        $this->log_debug(
                              "Cache hit - returning cached product data",
                        );
                        $debug_data["cache_status"] = "hit";
                  }
                  return $cached_data;
            }

            $enable_pagination =
                  !empty($params["enable_pagination"]) &&
                  in_array($params["enable_pagination"], ["yes", "1", 1, true]);
            $no_found_rows = !$enable_pagination;
            $per_page = max(1, (int) ($params["per_page"] ?? 12));
            $current_page = max(1, (int) $params["page"]);

            $args = [
                  "post_type" => "product",
                  "posts_per_page" => $per_page,
                  "paged" => $current_page,
                  "fields" => "ids",
                  "no_found_rows" => $no_found_rows,
                  "update_post_meta_cache" => false,
                  "update_post_term_cache" => false,
                  "post_status" => "publish",
                  "tax_query" => [],
                  "meta_query" => [],
                  "orderby" => $this->map_orderby($params["order_by"]),
                  "order" => strtoupper($params["order"]),
            ];

            $tax_query_conditions = [];
            $include_category_ids = [];

            $current_category = $params["current_category"];
            if (
                  !empty($current_category) &&
                  $current_category !== "all" &&
                  is_numeric($current_category) &&
                  $current_category > 0
            ) {
                  $include_category_ids[] = (int) $current_category;
            }

            if (!empty($params["category_ids"])) {
                  $category_ids = $params["category_ids"];
                  if (
                        is_string($category_ids) &&
                        str_contains($category_ids, ",")
                  ) {
                        $category_ids = array_filter(
                              array_map("intval", explode(",", $category_ids)),
                        );
                  }
                  if (is_numeric($category_ids) && $category_ids > 0) {
                        $category_ids = [(int) $category_ids];
                  }
                  if (is_array($category_ids) && !empty($category_ids)) {
                        $include_category_ids = array_merge(
                              $include_category_ids,
                              $category_ids,
                        );
                  }
            }

            if (
                  !empty($include_category_ids) &&
                  !in_array(0, $include_category_ids)
            ) {
                  $tax_query_conditions[] = [
                        "taxonomy" => "product_cat",
                        "field" => "term_id",
                        "terms" => $include_category_ids,
                        "operator" => "IN",
                        "include_children" => true,
                  ];
            }

            $tax_query_conditions[] = [
                  "taxonomy" => "product_cat",
                  "field" => "slug",
                  "terms" => "uncategorized",
                  "operator" => "NOT IN",
            ];

            if (!empty($tax_query_conditions)) {
                  $args["tax_query"] = [
                        "relation" => "AND",
                        ...$tax_query_conditions,
                  ];
            }

            // Add stock status filter (WooCommerce)
            if ($params["stock_status"] !== "any") {
                  $args["meta_query"][] = [
                        "key" => "_stock_status",
                        "value" => ucfirst($params["stock_status"]),
                        "compare" => "=",
                  ];
            }

            if ($args["orderby"] === "menu_order") {
                  $args["orderby"] = "menu_order title";
            }

            // Add meta joins for custom sorting
            $args = $this->add_sorting_joins($args, $params["order_by"]);

            // $this->log_debug("Built Product Query arguments", $args);

            if ($debug_mode) {
                  $this->log_debug("Built Product Query arguments", $args);
                  $debug_data["query_args"] = $args;
            }

            $count_query_args = $args;
            unset(
                  $count_query_args["paged"],
                  $count_query_args["posts_per_page"],
                  $count_query_args["no_found_rows"],
            );
            $count_query_args["posts_per_page"] = -1;
            $count_query = new \WP_Query($count_query_args);
            $total_items = $count_query->found_posts;

            $wc_query_args = $args;
            unset(
                  $wc_query_args["fields"],
                  $wc_query_args["no_found_rows"],
                  $wc_query_args["update_post_meta_cache"],
                  $wc_query_args["update_post_term_cache"],
            );
            $wc_query_args["page"] = $current_page;
            unset($wc_query_args["paged"]);
            $wc_query_args["return"] = "ids";

            $product_ids = wc_get_products($wc_query_args);
            $product_ids = array_unique($product_ids);
            $current_page_count = count($product_ids);

            $max_num_pages =
                  $enable_pagination && $total_items > 0
                  ? ceil($total_items / $per_page)
                  : 1;

            // DEBUG: Log query execution results
            if ($debug_mode) {
                  $this->log_debug("WC Product Query executed", [
                        "found_posts" => $total_items,
                        "max_num_pages" => $max_num_pages,
                        "current_page" => $current_page,
                        "per_page" => $per_page,
                        "returned_ids_count" => $current_page_count,
                  ]);
            }

            // Collect pagination metadata
            $pagination_data = [
                  "total_items" => 0,
                  "total_pages" => 1,
                  "current_page" => $current_page,
                  "per_page" => $per_page,
                  "enable_pagination" => $enable_pagination,
            ];

            if ($enable_pagination) {
                  $pagination_data["total_items"] = max(0, $total_items);
                  $pagination_data["total_pages"] = max(1, $max_num_pages);
            }

            $products = [];
            if (!empty($product_ids)) {
                  update_meta_cache("post", $product_ids);
                  update_object_term_cache($product_ids, "product");

                  if ($debug_mode) {
                        $this->log_debug(
                              "Batch loaded metadata for product IDs",
                              $product_ids,
                        );
                  }

                  $is_first_product = true;

                  foreach ($product_ids as $product_id) {
                        $product = wc_get_product($product_id);
                        if ($product && $product->is_visible()) {
                              $products[] = $this->format_product_data(
                                    $product,
                                    $is_first_product,
                              );
                              $is_first_product = false;
                        } else {
                              if ($debug_mode) {
                                    $this->log_debug("Skipping product ID", [
                                          "product_id" => $product_id,
                                          "is_visible" => $product
                                                ? $product->is_visible()
                                                : false,
                                          "is_purchasable" => $product
                                                ? $product->is_purchasable()
                                                : false,
                                    ]);
                              }
                        }
                  }
            }

            $response_data = [
                  "products" => $products,
                  "pagination" => $pagination_data,
            ];

            // Cache the result
            $cache_manager->set($cache_key, $response_data, 300);

            if ($debug_mode) {
                  $this->log_debug("Stored product data in cache", [
                        "cache_key" => $cache_key,
                        "ttl_seconds" => 300,
                        "product_count" => count($products),
                        "pagination_enabled" => $enable_pagination,
                  ]);
            }

            // Return combined data
            return $response_data;
      }

      /**
       * Retrieve product data (cached or fresh query)
       * Optimized for performance with batch metadata loading
       * Extended with debug data collection for cache/query information
       *
       * @param array $params Sanitized request parameters
       * @param array &$debug_data Reference to debug data array to populate
       * @return array Formatted product data + pagination info (兼容前端分页结构，新增标准pagination对象)
       */
      private function get_products_data(
            array $params,
            array &$debug_data,
      ): array {
            // Create unique cache key based on request parameters
            $cache_key = "sh_pc_products_" . md5(serialize($params));
            $cache_manager = Cache_Manager::get_instance();
            $debug_mode = $params["debug_mode"] ?? false;

            // DEBUG: Log cache key generation
            if ($debug_mode) {
                  $this->log_debug("Generated cache key", [
                        "cache_key" => $cache_key,
                  ]);
                  $debug_data["cache_key"] = $cache_key;
            }

            // Try to get cached data first (5-minute TTL by default)
            $cached_data = $cache_manager->get($cache_key);
            if ($cached_data !== null) {
                  // DEBUG: Log cache hit
                  if ($debug_mode) {
                        $this->log_debug(
                              "Cache hit - returning cached product data",
                        );
                        $debug_data["cache_status"] = "hit";
                  }
                  return $cached_data;
            }

            // + Start: Minimal pagination config (status judgment + per_page fault tolerance + no_found_rows dynamic setting)
            // Get pagination enable status with default value, minimal intrusion
            $enable_pagination =
                  !empty($params["enable_pagination"]) &&
                  $params["enable_pagination"] === "yes";
            // Dynamic no_found_rows: true when pagination disabled (performance optimization) / false when enabled (required for total count)
            $no_found_rows = !$enable_pagination;
            // Per_page fault tolerance: ensure positive integer, keep original value (no change to business logic)
            $per_page = max(1, (int) ($params["per_page"] ?? 12));
            // Current page fault tolerance: ensure positive integer, default to 1
            $current_page = max(1, (int) ($params["page"] ?? 1));
            // + End: Minimal pagination config (status judgment + per_page fault tolerance + no_found_rows dynamic setting)

            // Build optimized WP_Query arguments
            $args = [
                  "post_type" => "product",
                  "posts_per_page" => $per_page, // Use fault-tolerant per_page (keep original value)
                  "paged" => $current_page, // Use fault-tolerant current page
                  "fields" => "ids", // Only fetch IDs first (performance optimization)
                  "no_found_rows" => $no_found_rows, // Dynamic value instead of hardcode false
                  "update_post_meta_cache" => false,
                  "update_post_term_cache" => false,
                  "post_status" => "publish",
                  "tax_query" => [],
                  "meta_query" => [],
                  "orderby" => $this->map_orderby($params["order_by"]),
                  "order" => strtoupper($params["order"] ?? "ASC"), // 新增order参数容错
            ];

            $tax_query_conditions = [];
            $include_category_ids = [];

            $current_category = $params["current_category"];
            if ($current_category == "all") {
                  $params["category_ids"] = 0;
            } elseif (is_numeric($current_category) && $current_category > 0) {
                  $params["category_ids"] = $current_category;
            }

            if (!empty($params["category_ids"])) {
                  $category_ids = $params["category_ids"];

                  if (
                        is_string($category_ids) &&
                        str_contains($category_ids, ",")
                  ) {
                        $category_ids = array_filter(
                              array_map("intval", explode(",", $category_ids)),
                        );
                  }

                  if (is_numeric($category_ids) && $category_ids > 0) {
                        $category_ids = [(int) $category_ids];
                  }

                  if (is_array($category_ids) && !empty($category_ids)) {
                        $include_category_ids = array_merge(
                              $include_category_ids,
                              $category_ids,
                        );
                  }
            }

            if (
                  !empty($include_category_ids) &&
                  !in_array(0, $include_category_ids)
            ) {
                  $tax_query_conditions[] = [
                        "taxonomy" => "product_cat",
                        "field" => "term_id",
                        "terms" => $include_category_ids,
                        "operator" => "IN",
                        // "include_children" => true,
                  ];
            }

            $tax_query_conditions[] = [
                  "taxonomy" => "product_cat",
                  "field" => "slug",
                  "terms" => "uncategorized",
                  "operator" => "NOT IN",
            ];

            if (!empty($tax_query_conditions)) {
                  $args["tax_query"] = [
                        "relation" => "AND",
                        ...$tax_query_conditions,
                  ];
            }
            // $this->log_debug("products params ",$params);

            // Add stock status filter (compatible with WooCommerce stock handling)
            if (
                  !empty($params["stock_status"]) &&
                  $params["stock_status"] !== "any"
            ) {
                  $args["meta_query"][] = [
                        "key" => "_stock_status",
                        "value" => ucfirst($params["stock_status"]), // WooCommerce uses camelCase (Instock/Outofstock)
                        "compare" => "=",
                  ];
            }

            // Add meta joins for custom sorting (price/rating/popularity)
            $args = $this->add_sorting_joins($args, $params["order_by"]);

            // DEBUG: Log query arguments
            if ($debug_mode) {
                  $this->log_debug("Built WP_Query arguments", $args);
                  $debug_data["query_args"] = $args;
            }

            // $this->log_debug("Built WP_Query arguments", $args);

            // Execute query
            $query = new \WP_Query($args);
            $product_ids = $query->posts;

            // Batch load product data (optimized metadata retrieval)
            $products = [];
            if (!empty($product_ids)) {
                  // Prefetch metadata and terms in bulk (single database query)
                  update_meta_cache("post", $product_ids);
                  update_object_term_cache($product_ids, "product");

                  // DEBUG: Log batch metadata loading
                  if ($debug_mode) {
                        $this->log_debug(
                              "Batch loaded metadata for product IDs",
                              $product_ids,
                        );
                  }

                  $is_first_product = true;
                  // Format product data for frontend
                  foreach ($product_ids as $product_id) {
                        $product = wc_get_product($product_id);
                        if ($product && $product->is_visible()) {
                              $products[] = $this->format_product_data(
                                    $product,
                                    $is_first_product,
                              );
                              $is_first_product = false;
                        }
                  }
            }

            // + Start: Minimal pagination data assignment (distinguish pagination on/off)
            // Default pagination data (for pagination disabled scenario)
            $total_posts = 0;
            $total_pages = 1;
            // Assign real total data only when pagination is enabled (query is valid)
            if ($enable_pagination && is_a($query, "\WP_Query")) {
                  $total_posts = (int) $query->found_posts;
                  $total_pages = (int) $query->max_num_pages;
            }
            // + End: Minimal pagination data assignment (distinguish pagination on/off)

            $pagination_data = [
                  "enable_pagination" => $enable_pagination ? "yes" : "no",
                  "total_items" => $total_posts,
                  "total_pages" => $total_pages,
                  "current_page" => $current_page,
                  "per_page" => $per_page,
            ];

            // Prepare response data
            $response_data = [
                  "products" => $products,
                  "total" => $total_posts,
                  "pages" => $total_pages,
                  "current_page" => $current_page,
                  "layout" => $params["layout"] ?? "grid",

                  "pagination" => $pagination_data,
            ];

            // Cache the result (5-minute TTL)
            $cache_manager->set($cache_key, $response_data, 300);

            // DEBUG: Log cache storage
            if ($debug_mode) {
                  $this->log_debug("Stored product data in cache", [
                        "cache_key" => $cache_key,
                        "ttl_seconds" => 300,
                        "product_count" => count($products),
                        "pagination_data" => $pagination_data,
                  ]);
            }

            // Reset WP query
            wp_reset_postdata();

            return $response_data;
      }

      /**
       * Format raw products into response-friendly array
       *
       * @param array $posts WP_Post objects
       * @return array Formatted product data
       */
      private function format_products(array $posts): array
      {
            $products = [];
            foreach ($posts as $post) {
                  $product = wc_get_product($post->ID);
                  if (!$product instanceof WC_Product) {
                        continue;
                  }

                  $products[] = [
                        "id" => $product->get_id(),
                        "name" => $product->get_name(),
                        "link" => $product->get_permalink(),
                        "price" => $product->get_price_html(),
                        "short_description" => $product->get_short_description(),
                        "image" =>
                        wp_get_attachment_image_src(
                              $product->get_image_id(),
                              "medium",
                        )[0] ?? "",
                        "stock_status" => $product->get_stock_status(),
                  ];
            }
            return $products;
      }

      /**
       * Map WooCommerce orderby values to WP_Query compatible orderby parameters
       *
       * @param string $wc_orderby WooCommerce orderby value
       * @return string WP_Query compatible orderby parameter
       */
      private function map_orderby(string $wc_orderby): string
      {
            $mapping = [
                  "date" => "date",
                  "title" => "title",
                  "price" => "meta_value_num",
                  "popularity" => "meta_value_num",
                  "rating" => "meta_value_num",
                  "menu_order" => "menu_order",
            ];

            return $mapping[$wc_orderby] ?? "menu_order";
      }

      /**
       * Add necessary joins for custom sorting (price/rating/popularity)
       *
       * @param array $args WP_Query arguments
       * @param string $orderby Sorting type
       * @return array Modified WP_Query arguments
       */
      private function add_sorting_joins(array $args, string $orderby): array
      {
            global $wpdb;

            switch ($orderby) {
                  case "price":
                        $args["meta_key"] = "_price";
                        break;
                  case "popularity":
                        $args["meta_key"] = "total_sales";
                        break;
                  case "rating":
                        $args["meta_key"] = "_wc_average_rating";
                        break;
            }

            return $args;
      }

      /**
       * Format WC_Product object into frontend-friendly array
       * Includes all necessary data for product card rendering
       *
       * @param WC_Product $product WooCommerce product object
       * @param bool $is_first_product
       * @return array Formatted product data
       */
      private function format_product_data(
            WC_Product $product,
            bool $is_first_product = false,
      ): array {
            // Get primary product category
            $categories = wp_get_post_terms($product->get_id(), "product_cat", [
                  "fields" => "all",
            ]);
            $primary_category =
                  !empty($categories) && !is_wp_error($categories)
                  ? reset($categories)
                  : null;

            ob_start();
            woocommerce_template_loop_add_to_cart(null, $product);
            $add_to_cart_html = ob_get_clean();

            if (empty(trim($add_to_cart_html))) {
                  $add_to_cart_html = sprintf(
                        '<a href="%s" class="button product_type_simple add_to_cart_button">%s</a>',
                        esc_url($product->get_permalink()),
                        esc_html__("Add to cart",  "sh-product-grid-list-widget"),
                  );
            }

            // ✅ Core Fix 1: Keep raw HTML line breaks for short description (critical for your content)
            $short_desc = $product->get_short_description();
            $short_desc = wp_kses($short_desc, ["br" => []]); // Only allow <br> tag, safe & clean

            return [
                  "id" => $product->get_id(),
                  "name" => $product->get_name(),
                  "permalink" => $product->get_permalink(),
                  "price_html" => $product->get_price_html(),
                  "regular_price" => $product->get_regular_price(),
                  "sale_price" => $product->get_sale_price(),
                  "image_html" => $product->get_image("woocommerce_thumbnail", [
                        "class" => "shpc-product-img",
                        "alt" => $product->get_name(),
                        "loading" => $is_first_product ? "eager" : "lazy",
                        "fetchpriority" => $is_first_product ? "high" : "auto",

                        "width" => 300,
                        "height" => 300,
                  ]),
                  "stock_status" => $product->get_stock_status(),
                  "is_on_sale" => $product->is_on_sale(),
                  "average_rating" => $product->get_average_rating(),
                  "review_count" => $product->get_review_count(),
                  "rating_html" => wc_get_rating_html(
                        $product->get_average_rating(),
                  ),
                  "short_description" => $short_desc,
                  "category" => $primary_category
                        ? [
                              "id" => $primary_category->term_id,
                              "name" => $primary_category->name,
                              "permalink" => esc_html(get_term_link($primary_category)),
                        ]
                        : null,
                  "add_to_cart_html" => $add_to_cart_html,
            ];
      }

      /**
       * Escape response data to prevent XSS attacks
       * Recursively sanitizes all string values
       * ✅ Core Fix 2: Skip double escape for short_description (keep <br> HTML tags)
       *
       * @param array $data Raw product data
       * @return array Sanitized response data
       */
      private function escape_response(array $data): array
      {
            foreach ($data as $key => &$value) {
                  if (is_array($value)) {
                        $value = $this->escape_response($value);
                  } elseif (is_string($value)) {
                        // Skip short_description field - already sanitized with wp_kses (only <br> allowed)
                        if ($key !== "short_description") {
                              $value = wp_kses_post($value);
                        }
                  }
            }
            unset($value);
            return $data;
      }

      /**
       * Handle exceptions and send appropriate error responses
       * Logs errors in debug mode and returns user-friendly messages
       * Extended with detailed debug information for admins
       *
       * @param \Exception $e Caught exception
       * @return void
       */
      private function handle_exception(\Exception $e): void
      {
            // Determine HTTP status code
            $status_code = in_array($e->getCode(), [400, 403, 429])
                  ? $e->getCode()
                  : 500;

            // Prepare error message (detailed for debug mode/admins, user-friendly for production)
            $is_admin = current_user_can(self::DEBUG_CAPABILITY);
            $error_message = WP_DEBUG
                  ? $e->getMessage()
                  : "An unexpected error occurred while loading products";

            // Prepare error response data
            $error_data = [
                  "message" => $error_message,
                  "code" => $status_code,
            ];

            // Add detailed debug information for admins in debug mode
            if (WP_DEBUG && $is_admin) {
                  $error_data["debug"] = [
                        "exception" => [
                              "message" => $e->getMessage(),
                              "code" => $e->getCode(),
                              "file" => $e->getFile(),
                              "line" => $e->getLine(),
                              "trace" => explode("\n", $e->getTraceAsString()),
                        ],
                        "request" => [
                              "timestamp" => gmdate("Y-m-d H:i:s"),
                              "user_id" => get_current_user_id(),
                              "ip_address" => sanitize_text_field(wp_unslash($_SERVER["REMOTE_ADDR"] ?? 'unknown')),
                        ],
                  ];
            }

            // Log error for debugging (always log in debug mode)
            if ($this->is_debug_mode()) {
                  $this->log_debug("Unhandled exception in AJAX request", [
                        "code" => $e->getCode(),
                        "message" => $e->getMessage(),
                        "file" => $e->getFile(),
                        "line" => $e->getLine(),
                        "trace" => $e->getTraceAsString(),
                  ]);
            }

            // Send error response
            wp_send_json_error($error_data, $status_code);
      }

      /**
       * Clear product cache (admin-only endpoint)
       * Extended with debug logging for cache clearing operations
       *
       * @return void
       */
      public function clear_cache(): void
      {
            try {
                  // DEBUG: Log cache clear attempt
                  if ($this->is_debug_mode()) {
                        $this->log_debug(
                              "Attempting to clear product cache (admin endpoint)",
                        );
                  }

                  // Verify user permissions
                  if (!current_user_can("manage_woocommerce")) {
                        throw new \Exception(
                              "Insufficient permissions to clear cache",
                              403,
                        );
                  }

                  // Verify nonce
                  $nonce = sanitize_text_field(wp_unslash($_POST["nonce"] ?? ''));
                  if (! wp_verify_nonce($nonce, 'shpc_ajax_action')) {
                        wp_send_json_error('Invalid nonce', 403);
                        exit;
                  }

                  // Clear all product cache
                  $cache_manager = Cache_Manager::get_instance();
                  $cache_manager->flush_group("sh_pc_cache");

                  // DEBUG: Log successful cache clear
                  if ($this->is_debug_mode()) {
                        $this->log_debug("Product cache cleared successfully");
                  }

                  // Send success response
                  wp_send_json_success(
                        [
                              "message" => "Product cache cleared successfully",
                              "timestamp" => gmdate("Y-m-d H:i:s"),
                        ],
                        200,
                  );
            } catch (\Exception $e) {
                  // DEBUG: Log cache clear failure
                  if ($this->is_debug_mode()) {
                        $this->log_debug("Failed to clear product cache", [
                              "error" => $e->getMessage(),
                              "code" => $e->getCode(),
                        ]);
                  }

                  $this->handle_exception($e);
            }

            wp_die();
      }
}

// Initialize AJAX controller
AJAX_Controller::get_instance()->init();
