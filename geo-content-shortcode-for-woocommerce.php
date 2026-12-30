<?php
/**
 * Plugin Name: Geo Content Shortcode for WooCommerce
 * Description: Display or hide content by visitor country using WooCommerce geolocation, with fallback text and an admin debug shortcode.
 * Version: 1.0.0
 * Author: Sonic Pixel
 * Author URI: https://sonicpixel.io
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: geo-content-shortcode-for-woocommerce
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 7.0
 * WC tested up to:   11.3
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

add_action('before_woocommerce_init', function() {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
});

// Define plugin constants
define('GCSWC_PLUGIN_VERSION', '1.0.0');
define('GCSWC_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('GCSWC_PLUGIN_URL', plugin_dir_url(__FILE__));
define('GCSWC_PLUGIN_BASENAME', plugin_basename(__FILE__));

/**
 * Main plugin class
 */
class Geo_Content_Shortcode_For_WooCommerce {
    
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
        
        // Add plugin action links
        add_filter('plugin_action_links_' . GCSWC_PLUGIN_BASENAME, array($this, 'add_action_links'));
    }
    
    /**
     * Initialize plugin
     */
    public function init() {
        // Text domain is loaded automatically since WordPress 4.6
        
        // Register shortcodes
        add_shortcode('geo_content', array($this, 'geo_content_shortcode'));
        add_shortcode('group', array($this, 'compat_group_shortcode'));
        
        // Always register; output is gated by manage_options
        add_shortcode('debug_geo', array($this, 'debug_geo_shortcode'));
        
        // Ensure WooCommerce geolocation is initialized
        $this->ensure_woocommerce_geolocation();
    }
    
    /**
     * Plugin activation
     */
    public static function activate() {
        // Check if WooCommerce is active
        if (!class_exists('WooCommerce')) {
            deactivate_plugins(GCSWC_PLUGIN_BASENAME);
            wp_die(
                esc_html__('Geo Content Shortcode for WooCommerce requires WooCommerce to be installed and active.', 'geo-content-shortcode-for-woocommerce'),
                esc_html__('Plugin Activation Error', 'geo-content-shortcode-for-woocommerce'),
                array('back_link' => true)
            );
        }
        
        // Set default options if needed
        self::set_default_options();
        
        // Clear any cached data
        flush_rewrite_rules();
    }
    
    /**
     * Plugin deactivation
     */
    public static function deactivate() {
        // Clean up if needed
        flush_rewrite_rules();
    }
    
    /**
     * Set default plugin options
     */
    private static function set_default_options() {
        // Add version to database
        update_option('wgc_version', GCSWC_PLUGIN_VERSION);
        
        // Set default settings if they don't exist
        if (get_option('wgc_fallback_behavior') === false) {
            update_option('wgc_fallback_behavior', 'hide');
        }
    }
    
    /**
     * Check plugin dependencies
     */
    public function check_dependencies() {
        if (!current_user_can('activate_plugins')) {
            return;
        }

        if (!class_exists('WooCommerce')) {
            echo '<div class="notice notice-error"><p>';
            echo '<strong>' . esc_html__('Geo Content Shortcode for WooCommerce:', 'geo-content-shortcode-for-woocommerce') . '</strong> ';
            echo esc_html__('WooCommerce must be installed and active for the geolocation features to work properly.', 'geo-content-shortcode-for-woocommerce');
            echo '</p></div>';
        }

        // Check if geolocation is enabled in WooCommerce
        if (class_exists('WooCommerce') && get_option('woocommerce_default_customer_address') !== 'geolocation') {
            echo '<div class="notice notice-warning is-dismissible"><p>';
            echo '<strong>' . esc_html__('Geo Content Shortcode for WooCommerce:', 'geo-content-shortcode-for-woocommerce') . '</strong> ';
            /* translators: %1$s: opening link tag, %2$s: closing link tag */
            echo sprintf(
                wp_kses(
                    __('For best results, enable geolocation in %1$sWooCommerce Settings%2$s.', 'geo-content-shortcode-for-woocommerce'),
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
            '<a href="' . esc_url(admin_url('admin.php?page=wc-settings')) . '">' . esc_html__('Settings', 'geo-content-shortcode-for-woocommerce') . '</a>',
        );
        return array_merge($action_links, $links);
    }

    /**
     * Render shortcode inner content or fallback HTML safely
     */
    private function render_allowed_content($content) {
        if ($content === null || $content === '') {
            return '';
        }

        return do_shortcode(wp_kses_post($content));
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
        
        // Get visitor's country
        $visitor_country = $this->get_visitor_country();
        
        // If we couldn't determine the country, use fallback behavior
        if (empty($visitor_country)) {
            $fallback_behavior = get_option('wgc_fallback_behavior', 'hide');
            if ($fallback_behavior === 'show') {
                return $this->render_allowed_content($content);
            }
            return $this->render_allowed_content($attributes['fallback']);
        }
        
        // Process include countries
        if (!empty($attributes['country'])) {
            $allowed_countries = array_map('trim', explode(',', strtoupper($attributes['country'])));
            // Validate country codes (2-letter ISO codes)
            $allowed_countries = array_filter($allowed_countries, function($code) {
                return preg_match('/^[A-Z]{2}$/', $code);
            });

            if (in_array($visitor_country, $allowed_countries, true)) {
                return $this->render_allowed_content($content);
            } else {
                return $this->render_allowed_content($attributes['fallback']);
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
                return $this->render_allowed_content($content);
            } else {
                return $this->render_allowed_content($attributes['fallback']);
            }
        }
        
        // If no country rules specified, show content to everyone
        return $this->render_allowed_content($content);
    }
    
    /**
     * Compatibility shortcode for legacy [group] tags
     */
    public function compat_group_shortcode($atts, $content = null) {
        if (empty($content)) {
            return '';
        }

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
        return $this->render_allowed_content($content);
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
        $output .= '<strong>' . esc_html__('Geo Debug Info:', 'geo-content-shortcode-for-woocommerce') . '</strong><br>';
        $output .= esc_html__('Detected Country: ', 'geo-content-shortcode-for-woocommerce') . esc_html($country ?: 'Unable to detect') . '<br>';
        $output .= esc_html__('IP Address: ', 'geo-content-shortcode-for-woocommerce') . esc_html($ip ?: 'Unable to detect') . '<br>';
        $output .= esc_html__('Detection Method: ', 'geo-content-shortcode-for-woocommerce') . esc_html($this->get_last_detection_method());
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

        // Check cache first (skip when IP is unknown to avoid colliding visitors)
        $ip_address = $this->get_visitor_ip();
        $cache_key = ($ip_address !== '') ? 'wgc_country_' . md5($ip_address) : '';
        if ($cache_key !== '') {
            $cached_country = get_transient($cache_key);

            if ($cached_country !== false) {
                $this->last_detection_method = 'Cache';
                return $cached_country;
            }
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
            $allow_lookup = true;
            if ($ip_address !== '') {
                $rate_limit_key = 'wgc_rate_limit_' . md5($ip_address);
                $attempts = get_transient($rate_limit_key);

                if ($attempts !== false && $attempts >= 10) {
                    $allow_lookup = false;
                } else {
                    set_transient($rate_limit_key, ($attempts ?: 0) + 1, HOUR_IN_SECONDS);
                }
            }

            if ($allow_lookup) {
                $location = WC_Geolocation::geolocate_ip($ip_address);

                if (!empty($location['country'])) {
                    $country = $location['country'];
                    $this->last_detection_method = 'WC Geolocation';
                }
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
                if ($cache_key !== '') {
                    set_transient($cache_key, $country, 12 * HOUR_IN_SECONDS);
                }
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

register_activation_hook(__FILE__, array('Geo_Content_Shortcode_For_WooCommerce', 'activate'));
register_deactivation_hook(__FILE__, array('Geo_Content_Shortcode_For_WooCommerce', 'deactivate'));

// Initialize the plugin
add_action('plugins_loaded', function() {
    Geo_Content_Shortcode_For_WooCommerce::get_instance();
});

// Make plugin instance available globally for developers
if (!function_exists('wgc_plugin')) {
    function wgc_plugin() {
        return Geo_Content_Shortcode_For_WooCommerce::get_instance();
    }
}
