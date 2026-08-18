<?php
/**
 * Plugin Name: Geo Shortcode for WooCommerce
 * Plugin URI: 
 * Description: Display content based on visitor location using WooCommerce's geolocation. Supports [geo_content] and legacy [group] shortcodes.
 * Version: 1.0.0
 * Author: Mike Sewell
 * Author URI: https://sonicpixel.ca
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: woo-geo-shortcode
 * Domain Path: /languages
 * Requires at least: 5.0
 * Requires PHP: 7.2
 * WC requires at least: 3.0
 * WC tested up to: 8.5
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Define plugin constants
define('WGC_PLUGIN_VERSION', '1.0.0');
define('WGC_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('WGC_PLUGIN_URL', plugin_dir_url(__FILE__));
define('WGC_PLUGIN_BASENAME', plugin_basename(__FILE__));

/**
 * Main plugin class
 */
class WooCommerce_Geo_Content {
    
    /**
     * Instance of this class
     */
    private static $instance = null;
    
    /**
     * Get single instance of this class
     */
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Constructor
     */
    private function __construct() {
        // Hook into WordPress
        add_action('init', array($this, 'init'));
        add_action('admin_notices', array($this, 'check_dependencies'));
        
        // Register activation/deactivation hooks
        register_activation_hook(__FILE__, array($this, 'activate'));
        register_deactivation_hook(__FILE__, array($this, 'deactivate'));
        
        // Add plugin action links
        add_filter('plugin_action_links_' . WGC_PLUGIN_BASENAME, array($this, 'add_action_links'));
    }
    
    /**
     * Initialize plugin
     */
    public function init() {
        // Text domain is loaded automatically since WordPress 4.6
        
        // Register shortcodes
        add_shortcode('geo_content', array($this, 'geo_content_shortcode'));
        add_shortcode('group', array($this, 'compat_group_shortcode'));
        
        // Debug shortcode (disabled by default)
        if (defined('WP_DEBUG') && WP_DEBUG) {
            add_shortcode('debug_geo', array($this, 'debug_geo_shortcode'));
        }
        
        // Ensure WooCommerce geolocation is initialized
        $this->ensure_woocommerce_geolocation();
    }
    
    /**
     * Plugin activation
     */
    public function activate() {
        // Check if WooCommerce is active
        if (!class_exists('WooCommerce')) {
            deactivate_plugins(WGC_PLUGIN_BASENAME);
            wp_die(
                esc_html__('Geo Shortcode for WooCommerce requires WooCommerce to be installed and active.', 'woo-geo-shortcode'),
                esc_html__('Plugin Activation Error', 'woo-geo-shortcode'),
                array('back_link' => true)
            );
        }
        
        // Set default options if needed
        $this->set_default_options();
        
        // Clear any cached data
        flush_rewrite_rules();
    }
    
    /**
     * Plugin deactivation
     */
    public function deactivate() {
        // Clean up if needed
        flush_rewrite_rules();
    }
    
    /**
     * Set default plugin options
     */
    private function set_default_options() {
        // Add version to database
        update_option('wgc_version', WGC_PLUGIN_VERSION);
        
        // Set default settings if they don't exist
        if (get_option('wgc_fallback_behavior') === false) {
            update_option('wgc_fallback_behavior', 'hide');
        }
    }
    
    /**
     * Check plugin dependencies
     */
    public function check_dependencies() {
        if (!class_exists('WooCommerce')) {
            echo '<div class="notice notice-error"><p>';
            echo '<strong>' . esc_html__('Geo Shortcode for WooCommerce:', 'woo-geo-shortcode') . '</strong> ';
            echo esc_html__('WooCommerce must be installed and active for the geolocation features to work properly.', 'woo-geo-shortcode');
            echo '</p></div>';
        }

        // Check if geolocation is enabled in WooCommerce
        if (class_exists('WooCommerce') && get_option('woocommerce_default_customer_address') !== 'geolocation') {
            echo '<div class="notice notice-warning is-dismissible"><p>';
            echo '<strong>' . esc_html__('Geo Shortcode for WooCommerce:', 'woo-geo-shortcode') . '</strong> ';
            /* translators: %1$s: opening link tag, %2$s: closing link tag */
            echo sprintf(
                wp_kses(
                    __('For best results, enable geolocation in %1$sWooCommerce Settings%2$s.', 'woo-geo-shortcode'),
                    array('a' => array('href' => array()))
                ),
                '<a href="' . esc_url(admin_url('admin.php?page=wc-settings')) . '">',
                '</a>'
            );
            echo '</p></div>';
        }
    }
    
    /**
     * Add plugin action links
     */
    public function add_action_links($links) {
        $action_links = array(
            '<a href="' . esc_url(admin_url('admin.php?page=wc-settings')) . '">' . esc_html__('Settings', 'woo-geo-shortcode') . '</a>',
        );
        return array_merge($action_links, $links);
    }
    
    /**
     * Main geo content shortcode handler
     */
    public function geo_content_shortcode($atts, $content = null) {
        // Don't process if no content
        if (empty($content)) {
            return '';
        }

        // Parse shortcode attributes
        $attributes = shortcode_atts(array(
            'country' => '',      // Countries to include (comma-separated)
            'exclude' => '',      // Countries to exclude (comma-separated)
            'fallback' => '',     // Fallback content for non-matching visitors
        ), $atts, 'geo_content');

        // Sanitize attributes
        $attributes['country'] = sanitize_text_field($attributes['country']);
        $attributes['exclude'] = sanitize_text_field($attributes['exclude']);
        // Note: fallback content should go through do_shortcode, not be sanitized
        
        // Get visitor's country
        $visitor_country = $this->get_visitor_country();
        
        // If we couldn't determine the country, use fallback behavior
        if (empty($visitor_country)) {
            $fallback_behavior = get_option('wgc_fallback_behavior', 'hide');
            if ($fallback_behavior === 'show') {
                return do_shortcode($content);
            }
            return $attributes['fallback'];
        }
        
        // Process include countries
        if (!empty($attributes['country'])) {
            $allowed_countries = array_map('trim', explode(',', strtoupper($attributes['country'])));
            // Validate country codes (2-letter ISO codes)
            $allowed_countries = array_filter($allowed_countries, function($code) {
                return preg_match('/^[A-Z]{2}$/', $code);
            });

            if (in_array($visitor_country, $allowed_countries, true)) {
                return do_shortcode($content);
            } else {
                return do_shortcode($attributes['fallback']);
            }
        }

        // Process exclude countries
        if (!empty($attributes['exclude'])) {
            $excluded_countries = array_map('trim', explode(',', strtoupper($attributes['exclude'])));
            // Validate country codes (2-letter ISO codes)
            $excluded_countries = array_filter($excluded_countries, function($code) {
                return preg_match('/^[A-Z]{2}$/', $code);
            });

            if (!in_array($visitor_country, $excluded_countries, true)) {
                return do_shortcode($content);
            } else {
                return do_shortcode($attributes['fallback']);
            }
        }
        
        // If no country rules specified, show content to everyone
        return do_shortcode($content);
    }
    
    /**
     * Compatibility shortcode for legacy [group] tags
     */
    public function compat_group_shortcode($atts, $content = null) {
        // Get the group name (first attribute without a key)
        $group_name = isset($atts[0]) ? $atts[0] : '';
        
        // Map old group names to country codes
        $group_mappings = apply_filters('wgc_group_mappings', array(
            'US-Visitors' => 'US',
            'US-Visitors-Only' => 'US',
            'Canada-Visitors' => 'CA',
            'CA-Visitors' => 'CA',
            'North-America' => 'US,CA',
            'US-CA-Visitors' => 'US,CA',
        ));
        
        // Check if we have a mapping for this group
        if (isset($group_mappings[$group_name])) {
            return $this->geo_content_shortcode(
                array('country' => $group_mappings[$group_name]), 
                $content
            );
        }
        
        // If no mapping found, show content to everyone
        return do_shortcode($content);
    }
    
    /**
     * Debug shortcode to display detected country
     */
    public function debug_geo_shortcode($atts) {
        if (!current_user_can('manage_options')) {
            return '';
        }

        $country = $this->get_visitor_country();
        $ip = $this->get_visitor_ip();

        $output = '<div style="padding: 10px; background: #f0f0f0; border: 1px solid #ccc; margin: 10px 0;">';
        $output .= '<strong>' . esc_html__('Geo Debug Info:', 'woo-geo-shortcode') . '</strong><br>';
        $output .= esc_html__('Detected Country: ', 'woo-geo-shortcode') . esc_html($country ?: 'Unable to detect') . '<br>';
        $output .= esc_html__('IP Address: ', 'woo-geo-shortcode') . esc_html($ip ?: 'Unable to detect') . '<br>';
        $output .= esc_html__('Detection Method: ', 'woo-geo-shortcode') . esc_html($this->get_last_detection_method());
        $output .= '</div>';

        return $output;
    }
    
    /**
     * Get visitor's country using WooCommerce geolocation
     */
    private function get_visitor_country() {
        // Allow filtering for testing or custom logic
        $override = apply_filters('wgc_override_country', false);
        if ($override !== false) {
            $override = strtoupper(sanitize_text_field($override));
            // Validate country code
            if (preg_match('/^[A-Z]{2}$/', $override)) {
                return $override;
            }
        }

        // Make sure WooCommerce is active
        if (!class_exists('WooCommerce')) {
            return '';
        }

        // Check cache first
        $ip_address = $this->get_visitor_ip();
        $cache_key = 'wgc_country_' . md5($ip_address);
        $cached_country = get_transient($cache_key);

        if ($cached_country !== false) {
            $this->last_detection_method = 'Cache';
            return $cached_country;
        }

        // Try multiple detection methods
        $country = '';
        
        // Method 1: WooCommerce customer session
        if (empty($country) && function_exists('WC') && WC()->customer) {
            $country = WC()->customer->get_billing_country();
            if (!empty($country)) {
                $this->last_detection_method = 'WC Customer Session';
            }
        }
        
        // Method 2: WooCommerce Geolocation class
        if (empty($country) && class_exists('WC_Geolocation')) {
            // Apply rate limiting
            $rate_limit_key = 'wgc_rate_limit_' . md5($ip_address);
            $attempts = get_transient($rate_limit_key);

            if ($attempts === false || $attempts < 10) {
                $location = WC_Geolocation::geolocate_ip($ip_address);

                if (!empty($location['country'])) {
                    $country = $location['country'];
                    $this->last_detection_method = 'WC Geolocation';
                }

                // Update rate limit counter
                set_transient($rate_limit_key, ($attempts ?: 0) + 1, HOUR_IN_SECONDS);
            }
        }
        
        // Method 3: Default customer location
        if (empty($country) && function_exists('wc_get_customer_default_location')) {
            $default_location = wc_get_customer_default_location();
            if (!empty($default_location['country'])) {
                $country = $default_location['country'];
                $this->last_detection_method = 'WC Default Location';
            }
        }
        
        // Cache the result
        if (!empty($country)) {
            $country = strtoupper($country);
            // Validate country code before caching
            if (preg_match('/^[A-Z]{2}$/', $country)) {
                set_transient($cache_key, $country, 12 * HOUR_IN_SECONDS);
            } else {
                $country = ''; // Invalid country code
            }
        }

        return $country;
    }
    
    /**
     * Get visitor IP address
     */
    private function get_visitor_ip() {
        if (class_exists('WC_Geolocation')) {
            return WC_Geolocation::get_ip_address();
        }

        // Fallback IP detection
        $ip_keys = array('HTTP_CLIENT_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR');
        foreach ($ip_keys as $key) {
            if (array_key_exists($key, $_SERVER) === true) {
                $ip = sanitize_text_field(wp_unslash($_SERVER[$key]));
                // Handle comma-separated IPs (from proxies)
                if (strpos($ip, ',') !== false) {
                    $ips = explode(',', $ip);
                    $ip = trim($ips[0]);
                }
                $ip = trim($ip);

                // Validate IP (including IPv6)
                if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false) {
                    return $ip;
                }
            }
        }

        // Last resort - sanitize and validate REMOTE_ADDR
        if (isset($_SERVER['REMOTE_ADDR'])) {
            $ip = sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR']));
            if (filter_var($ip, FILTER_VALIDATE_IP) !== false) {
                return $ip;
            }
        }

        return '';
    }
    
    /**
     * Track last detection method for debugging
     */
    private $last_detection_method = 'None';
    
    /**
     * Get last detection method
     */
    private function get_last_detection_method() {
        return $this->last_detection_method;
    }
    
    /**
     * Ensure WooCommerce geolocation is initialized
     */
    private function ensure_woocommerce_geolocation() {
        if (class_exists('WC_Geolocation')) {
            // Initialize geolocation if enabled
            if (get_option('woocommerce_default_customer_address') === 'geolocation' ||
                get_option('woocommerce_default_customer_address') === 'geolocation_ajax') {
                WC_Geolocation::init();
            }
        }
    }
}

// Initialize the plugin
add_action('plugins_loaded', function() {
    WooCommerce_Geo_Content::get_instance();
});

// Make plugin instance available globally for developers
if (!function_exists('wgc_plugin')) {
    function wgc_plugin() {
        return WooCommerce_Geo_Content::get_instance();
    }
}