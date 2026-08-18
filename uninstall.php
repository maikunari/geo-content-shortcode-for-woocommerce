<?php
/**
 * Uninstall script for Geo Shortcode for WooCommerce
 *
 * This file is executed when the plugin is deleted via the WordPress admin.
 * It cleans up all plugin data from the database.
 *
 * @package Geo_Shortcode_WooCommerce
 * @since 1.0.0
 */

// Exit if uninstall not called from WordPress
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

/**
 * Clean up plugin data
 */
function wgc_uninstall_cleanup() {
    global $wpdb;

    // Delete plugin options
    delete_option('wgc_version');
    delete_option('wgc_fallback_behavior');

    // Delete all transients created by the plugin
    // This matches transients with our plugin prefix
    // Using $wpdb->esc_like() for proper LIKE escaping
    $transient_keys = $wpdb->get_col(
        $wpdb->prepare(
            "SELECT option_name FROM {$wpdb->options}
             WHERE option_name LIKE %s
             OR option_name LIKE %s",
            $wpdb->esc_like('_transient_wgc_') . '%',
            $wpdb->esc_like('_transient_timeout_wgc_') . '%'
        )
    );

    foreach ($transient_keys as $transient_key) {
        delete_option($transient_key);
    }

    // Clean up user meta if any (for future features)
    // Using prepared statement with proper LIKE escaping
    $wpdb->query(
        $wpdb->prepare(
            "DELETE FROM {$wpdb->usermeta}
             WHERE meta_key LIKE %s",
            $wpdb->esc_like('wgc_') . '%'
        )
    );

    // Clean up any scheduled cron jobs (if implemented in future)
    wp_clear_scheduled_hook('wgc_cleanup_transients');

    // Flush rewrite rules to clean up any custom endpoints
    flush_rewrite_rules();
}

// Run the cleanup
wgc_uninstall_cleanup();