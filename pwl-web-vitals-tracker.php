<?php
/**
 * Plugin Name:       PWL Web Vitals Tracker
 * Description:       Monitor Core Web Vitals, Performance, Accessibility, Best Practices, and SEO via Google PageSpeed Insights from post and taxonomy screens.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Prime Web Labs
 * Author URI:        https://primeweblabs.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       pwl-web-vitals-tracker
 * Update URI:        https://github.com/primeweblabs/pwl-web-vitals-tracker
 *
 * @package PWL_Web_Vitals_Tracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PWL_WVT_VERSION', '1.0.0' );
define( 'PWL_WVT_PLUGIN_FILE', __FILE__ );
define( 'PWL_WVT_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'PWL_WVT_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'PWL_WVT_OPTION_NAME', 'pwl_wvt_settings' );

require_once PWL_WVT_PLUGIN_DIR . 'includes/class-pwl-wvt-settings.php';
require_once PWL_WVT_PLUGIN_DIR . 'includes/class-pwl-wvt-api.php';
require_once PWL_WVT_PLUGIN_DIR . 'includes/class-pwl-wvt-history.php';
require_once PWL_WVT_PLUGIN_DIR . 'includes/class-pwl-wvt-placements.php';
require_once PWL_WVT_PLUGIN_DIR . 'includes/class-pwl-wvt-ajax.php';
require_once PWL_WVT_PLUGIN_DIR . 'includes/class-pwl-wvt-updater.php';

/**
 * Sets default plugin options upon activation when none exist yet.
 *
 * @since 1.0.0
 */
function pwl_wvt_activate() {
	if ( false === get_option( PWL_WVT_OPTION_NAME, false ) ) {
		add_option( PWL_WVT_OPTION_NAME, PWL_WVT_Settings::get_default_settings(), '', false );
	}
	PWL_WVT_History::create_table();
}
register_activation_hook( __FILE__, 'pwl_wvt_activate' );

/**
 * Initializes the plugin components in the WordPress admin area.
 *
 * @since 1.0.0
 */
function pwl_wvt_init() {
	if ( is_admin() ) {
		$updater = new PWL_WVT_Updater( PWL_WVT_PLUGIN_FILE, PWL_WVT_VERSION );
		$updater->init();
	}

	if ( ! PWL_WVT_Settings::current_user_can_access() ) {
		return;
	}

	$settings = new PWL_WVT_Settings();

	if ( ! is_admin() ) {
		$placements = new PWL_WVT_Placements( $settings );
		$placements->init_frontend();
		return;
	}

	$history = new PWL_WVT_History( $settings );
	$history->init();

	$settings->init();

	$api = new PWL_WVT_API();

	$placements = new PWL_WVT_Placements( $settings );
	$placements->init();

	$ajax = new PWL_WVT_Ajax( $settings, $api, $history );
	$ajax->init();
}
add_action( 'plugins_loaded', 'pwl_wvt_init' );
