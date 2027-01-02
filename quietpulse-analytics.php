<?php
/**
 * Plugin Name:       QuietPulse Analytics
 * Plugin URI:        https://github.com/gabrielhimmelein/quietpulse-analytics
 * Description:       GDPR-ready, cookieless WordPress analytics out of the box – no extra settings needed. Real-visitor filtering, journeys, world map, link-tag categories, and local GeoIP.
 * Version:           1.1.1
 * Requires at least: 6.2
 * Requires PHP:      8.0
 * Author:            Gabriel Himmelein
 * Author URI:        https://gabrielhimmelein.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       quietpulse-analytics
 * Domain Path:       /languages
 *
 * @package QuietPulseAnalytics
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'QUIETPULSE_VERSION', '1.1.1' );
define( 'QUIETPULSE_DB_VERSION', '1.1.0' );
define( 'QUIETPULSE_PLUGIN_FILE', __FILE__ );
define( 'QUIETPULSE_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'QUIETPULSE_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'QUIETPULSE_OPTION_KEY', 'quietpulse_settings' );
define( 'QUIETPULSE_DB_VERSION_KEY', 'quietpulse_db_version' );
define( 'QUIETPULSE_SALT_KEY', 'quietpulse_daily_salt' );

/**
 * Activation hook: create tables, seed categories, initialize settings, schedule cron.
 */
function quietpulse_activate_plugin(): void {
	require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-settings.php';
	require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-schema.php';
	require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-cron.php';

	\QuietPulse\Settings::ensure_defaults();
	\QuietPulse\Schema::install();
	\QuietPulse\Cron::schedule();
}
register_activation_hook( __FILE__, 'quietpulse_activate_plugin' );

/**
 * Deactivation hook: clear scheduled cron events (data is preserved).
 */
function quietpulse_deactivate_plugin(): void {
	require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-cron.php';
	\QuietPulse\Cron::unschedule();
}
register_deactivation_hook( __FILE__, 'quietpulse_deactivate_plugin' );

/**
 * Minimal, lazy-loaded bootstrap.
 * On public frontend page requests, only class-settings.php, class-tracker.php
 * (and class-admin-bar.php for authorized logged-in admins) are loaded.
 */
function quietpulse_bootstrap(): void {
	require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-settings.php';
	require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-tracker.php';

	if ( QUIETPULSE_DB_VERSION !== get_option( QUIETPULSE_DB_VERSION_KEY, '' ) ) {
		require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-schema.php';
		\QuietPulse\Schema::install();
	}

	\QuietPulse\Tracker::init();

	// Cron hook listener is tiny; register only when running cron.
	if ( wp_doing_cron() ) {
		require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-cron.php';
		\QuietPulse\Cron::init();
	}

	// Admin bar summary only for logged-in users who can read stats.
	if ( is_user_logged_in() && \QuietPulse\Settings::get( 'admin_bar_enabled', true ) ) {
		$read_cap = (string) \QuietPulse\Settings::get( 'read_capability', 'manage_options' );
		if ( current_user_can( $read_cap ) ) {
			require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-admin-bar.php';
			\QuietPulse\Admin_Bar::init();
		}
	}

	// Full admin dashboard, analytics, tools & columns only in WP Admin.
	if ( is_admin() ) {
		require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-admin.php';
		\QuietPulse\Admin::init();
	}

	// WP-CLI commands only under CLI.
	if ( defined( 'WP_CLI' ) && WP_CLI ) {
		require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-cli.php';
		\WP_CLI::add_command( 'quietpulse', '\\QuietPulse\\CLI' );
	}
}
add_action( 'plugins_loaded', 'quietpulse_bootstrap' );
