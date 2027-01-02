<?php
/**
 * WP-CLI commands for QuietPulse Analytics.
 *
 * @package QuietPulseAnalytics
 */

namespace QuietPulse;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CLI {

	/**
	 * Show QuietPulse Analytics database and configuration status.
	 *
	 * ## EXAMPLES
	 *
	 *     wp quietpulse status
	 */
	public function status(): void {
		global $wpdb;
		require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-schema.php';
		require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-geoip.php';

		$counts = array(
			'categories'  => (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Schema::table( 'categories' ) ), // phpcs:ignore
			'visitors'    => (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Schema::table( 'visitors' ) ), // phpcs:ignore
			'real'        => (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Schema::table( 'visitors' ) . ' WHERE is_real = 1' ), // phpcs:ignore
			'views'       => (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Schema::table( 'views' ) ), // phpcs:ignore
			'events'      => (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Schema::table( 'events' ) ), // phpcs:ignore
			'daily_stats' => (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Schema::table( 'daily_stats' ) ), // phpcs:ignore
		);
		$geo    = GeoIP::status();

		\WP_CLI::log( 'QuietPulse Analytics v' . QUIETPULSE_VERSION );
		\WP_CLI::log( 'Counts: ' . wp_json_encode( $counts ) );
		\WP_CLI::log( 'GeoIP: ' . ( $geo['exists'] ? 'READY (' . size_format( $geo['size_bytes'] ) . ')' : 'MISSING' ) );
		\WP_CLI::log( 'Real rule: ' . Settings::get( 'real_visitor_mode' ) . ' (views>=' . Settings::get( 'real_min_views' ) . ', dwell>=' . Settings::get( 'real_min_dwell' ) . 's)' );
	}

	/**
	 * Import historical data, settings, and GeoIP DB from WP Statistics.
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : Preview what would be imported without writing anything.
	 *
	 * ## EXAMPLES
	 *
	 *     wp quietpulse import-wp-statistics
	 *
	 * @subcommand import-wp-statistics
	 */
	public function import_wp_statistics( array $args, array $assoc_args ): void {
		require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-importer.php';
		$dry = isset( $assoc_args['dry-run'] );
		$res = Importer::run( $dry );
		if ( empty( $res['ok'] ) ) {
			\WP_CLI::error( $res['message'] ?? 'Import failed.' );
		}
		\WP_CLI::success( $res['message'] );
		\WP_CLI::log( wp_json_encode( $res, JSON_PRETTY_PRINT ) );
	}

	/**
	 * Re-categorize all stored visitors against current category rules.
	 */
	public function recategorize(): void {
		require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-schema.php';
		require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-classifier.php';
		$res = Classifier::recategorize_all();
		\WP_CLI::success( sprintf( 'Re-categorized %d visitors across %d categories.', $res['updated'], $res['categories'] ) );
	}

	/**
	 * Prune granular records older than configured retention_days.
	 */
	public function prune(): void {
		require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-cron.php';
		$res = Cron::prune();
		\WP_CLI::success( sprintf( 'Pruned records before %s: %d visitors, %d views, %d events.', $res['cutoff'], $res['visitors'], $res['views'], $res['events'] ) );
	}

	/**
	 * Print resource footprint benchmark JSON for QuietPulse Analytics.
	 */
	public function benchmark(): void {
		global $wpdb;
		$dir   = QUIETPULSE_PLUGIN_DIR;
		$bytes = 0;
		$files = 0;
		$it    = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ) );
		foreach ( $it as $f ) {
			if ( $f->isFile() ) {
				$bytes += $f->getSize();
				$files++;
			}
		}

		$included    = array_filter( get_included_files(), static fn( string $f ): bool => str_contains( $f, 'quietpulse-analytics' ) );
		$opt_bytes   = (int) $wpdb->get_var( "SELECT COALESCE(SUM(LENGTH(option_value)), 0) FROM {$wpdb->options} WHERE option_name LIKE 'quietpulse_%'" ); // phpcs:ignore
		$table_like  = $wpdb->prefix . 'quietpulse_%';
		$tables      = $wpdb->get_results( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $table_like ) ); // phpcs:ignore
		$db_bytes    = 0;
		$table_count = 0;
		foreach ( (array) $tables as $tb ) {
			$db_bytes += (int) $tb->Data_length + (int) $tb->Index_length;
			$table_count++;
		}
		$crons = _get_cron_array();
		$cc    = 0;
		foreach ( (array) $crons as $hooks ) {
			foreach ( (array) $hooks as $hook => $ev ) {
				if ( str_contains( (string) $hook, 'quietpulse' ) ) {
					$cc++;
				}
			}
		}
		$js_min = $dir . 'assets/js/pulse.min.js';
		$out    = array(
			'plugin_dir_bytes'   => $bytes,
			'plugin_file_count'  => $files,
			'included_php_cli'   => count( $included ),
			'options_bytes'      => $opt_bytes,
			'db_tables'          => $table_count,
			'db_bytes'           => $db_bytes,
			'cron_hooks'         => $cc,
			'frontend_js_bytes'  => is_file( $js_min ) ? filesize( $js_min ) : 0,
		);
		\WP_CLI::log( wp_json_encode( $out, JSON_PRETTY_PRINT ) );
	}
}
