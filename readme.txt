=== Geo Shortcode for WooCommerce ===
Contributors: mikesewell
Donate link: https://sonicpixel.ca/donate
Tags: woocommerce, geolocation, content, shortcode, country
Requires at least: 5.0
Tested up to: 6.6
Requires PHP: 7.2
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
WC requires at least: 3.0
WC tested up to: 8.5

Display content based on visitor location using WooCommerce geolocation. Show or hide content for specific countries.

== Description ==

Geo Shortcode for WooCommerce allows you to display or hide content based on your visitor's geographical location, leveraging WooCommerce's built-in geolocation capabilities.

= Features =

* Display content only to visitors from specific countries
* Hide content from visitors in certain countries
* Provide fallback content for non-matching visitors
* Compatible with legacy [group] shortcodes for easy migration
* Uses WooCommerce's geolocation for accurate detection
* Caching system for optimal performance
* Rate limiting to prevent abuse
* Debug mode for administrators

= Usage =

**Basic usage to show content to specific countries:**

`[geo_content country="US,CA"]
This content is only visible to visitors from the United States and Canada.
[/geo_content]`

**Exclude specific countries:**

`[geo_content exclude="CN,RU"]
This content is hidden from visitors in China and Russia.
[/geo_content]`

**With fallback content:**

`[geo_content country="US" fallback="Sorry, this content is only available in the United States."]
Special offer for US visitors!
[/geo_content]`

**Debug mode (visible only to administrators when WP_DEBUG is enabled):**

`[debug_geo]`

= Requirements =

* WordPress 5.0 or higher
* WooCommerce 3.0 or higher
* PHP 7.2 or higher
* WooCommerce geolocation should be enabled for best results

== Installation ==

1. Upload the `woo-geo-shortcode` folder to the `/wp-content/plugins/` directory
2. Activate the plugin through the 'Plugins' menu in WordPress
3. Ensure WooCommerce is installed and activated
4. Go to WooCommerce > Settings > General and set "Default customer location" to "Geolocate"
5. Start using the [geo_content] shortcode in your posts and pages

== Frequently Asked Questions ==

= Does this plugin require WooCommerce? =

Yes, this plugin requires WooCommerce to be installed and activated as it uses WooCommerce's geolocation functionality.

= How accurate is the geolocation? =

The accuracy depends on WooCommerce's geolocation service, which uses IP-based detection. While generally reliable, VPNs and proxies may affect accuracy.

= Can I use multiple country codes? =

Yes, you can specify multiple country codes separated by commas, e.g., country="US,CA,GB"

= What country code format should I use? =

Use two-letter ISO 3166-1 alpha-2 country codes (e.g., US for United States, GB for United Kingdom, DE for Germany).

= Does this work with caching plugins? =

The plugin implements its own caching for geolocation results. However, page caching plugins may cache the content for all users. Consider using AJAX-based geolocation or excluding pages with geo-targeted content from cache.

= Can I test different countries? =

Developers can use the `wgc_override_country` filter to test different country codes:

`add_filter('wgc_override_country', function() {
    return 'GB'; // Test as a UK visitor
});`

== Screenshots ==

1. Example of geo-targeted content in the editor
2. How the content appears to matching visitors
3. Debug information display for administrators

== Changelog ==

= 1.0.0 =
* Initial release
* Basic geo-targeting functionality
* Support for include/exclude countries
* Fallback content support
* Legacy [group] shortcode compatibility
* Caching system for performance
* Rate limiting for API calls
* Security enhancements and input validation

== Upgrade Notice ==

= 1.0.0 =
Initial release of the WooCommerce Geo Content plugin.

== Privacy Policy ==

This plugin uses visitor IP addresses to determine geographical location through WooCommerce's geolocation service. IP addresses are used solely for location detection and are cached temporarily (12 hours) for performance optimization. No personal data is stored permanently.

== Developer Information ==

= Filters =

* `wgc_override_country` - Override the detected country for testing
* `wgc_group_mappings` - Customize legacy group name mappings

= Actions =

The plugin follows WordPress coding standards and implements proper security measures including:
* Input sanitization and validation
* Output escaping
* Capability checks for admin functions
* Rate limiting for API calls

For more information and support, visit [Plugin Homepage](https://sonicpixel.ca/plugins/geo-shortcode-for-woocommerce/)