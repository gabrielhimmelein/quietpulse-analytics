<?php
/**
 * Scheduled maintenance (1 daily cron hook instead of 6).
 *
 * @package QuietPulseAnalytics
 */

namespace QuietPulse;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Cron {

	public const HOOK_DAILY = 'quietpulse_daily_maintenance';

	/**
	 * Register cron callback.
	 */
	public static function init(): void {
		add_action( self::HOOK_DAILY, array( __CLASS__, 'run_daily' ) );
	}

	/**
	 * Schedule single daily event if not already queued.
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::HOOK_DAILY ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::HOOK_DAILY );
		}
	}

	/**
	 * Unschedule cron events on deactivation.
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::HOOK_DAILY );
	}

	/**
	 * Prune old granular rows beyond retention_days while preserving daily summary rollups.
	 * Also optionally sends a weekly digest email on Mondays.
	 */
	public static function run_daily(): void {
		require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-schema.php';
		require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-settings.php';

		self::prune();

		if ( Settings::get( 'weekly_digest_enabled', false ) && '1' === current_time( 'N' ) ) {
			self::send_weekly_digest();
		}
	}

	/**
	 * Delete granular visitors, views, and events older than configured retention_days.
	 * Daily rollups in quietpulse_daily_stats are retained permanently as lightweight aggregates.
	 *
	 * @return array{cutoff:string,visitors:int,views:int,events:int}
	 */
	public static function prune(): array {
		global $wpdb;
		require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-schema.php';

		$days   = max( 7, (int) Settings::get( 'retention_days', 180 ) );
		$cutoff = gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . " -{$days} days" ) );

		$t_vis    = Schema::table( 'visitors' );
		$t_views  = Schema::table( 'views' );
		$t_events = Schema::table( 'events' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$del_views = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$t_views} WHERE visit_date < %s", $cutoff ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$del_events = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$t_events} WHERE visit_date < %s", $cutoff ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$del_vis = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$t_vis} WHERE visit_date < %s", $cutoff ) );

		delete_transient( 'quietpulse_admin_bar_stats' );

		return array(
			'cutoff'   => $cutoff,
			'visitors' => $del_vis,
			'views'    => $del_views,
			'events'   => $del_events,
		);
	}

	/**
	 * Send optional compact weekly digest email (also callable manually for test sends).
	 *
	 * @param bool $is_test True when triggered manually from Settings.
	 * @return array{ok:bool,to:string,message:string}
	 */
	public static function send_weekly_digest( bool $is_test = false ): array {
		$to = (string) Settings::get( 'weekly_digest_email', '' );
		if ( '' === $to || ! is_email( $to ) ) {
			$to = (string) get_option( 'admin_email' );
		}
		if ( '' === $to || ! is_email( $to ) ) {
			return array(
				'ok'      => false,
				'to'      => '',
				'message' => __( 'No valid recipient email address configured.', 'quietpulse-analytics' ),
			);
		}
		require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-analytics.php';
		$ov         = Analytics::get_overview( '7d' );
		$kpis       = $ov['kpis'];
		$top_source = ! empty( $ov['sources'][0]['name'] ) ? (string) $ov['sources'][0]['name'] : ' – ';
		$top_page   = ! empty( $ov['pages'][0]['path'] ) ? (string) $ov['pages'][0]['path'] : ' – ';
		$site       = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

		$prefix  = $is_test ? '[Test] ' : '';
		$subject = sprintf(
			/* translators: 1: optional test prefix, 2: site name, 3: real visitor count */
			__( '%1$s[%2$s] QuietPulse Weekly Summary (%3$d Real Visitors)', 'quietpulse-analytics' ),
			$prefix,
			$site,
			$kpis['real_visitors']
		);
		$body    = sprintf(
			/* translators: 1: site name, 2: real visitors, 3: all visitors, 4: real views, 5: all views, 6: real rate, 7: avg dwell, 8: events, 9: top source, 10: top page, 11: dashboard URL */
			__( "QuietPulse Analytics – Last 7 Days on %1\$s\n\nReal Visitors: %2\$d (All: %3\$d)\nReal Views: %4\$d (All: %5\$d)\nReal Rate: %6\$.1f%%\nAvg. Real Dwell: %7\$s\nEvents / Conversions: %8\$d\nTop Source: %9\$s\nTop Page: %10\$s\n\nOpen Dashboard: %11\$s\n", 'quietpulse-analytics' ),
			$site,
			$kpis['real_visitors'],
			$kpis['all_visitors'],
			$kpis['real_views'],
			$kpis['all_views'],
			$kpis['real_rate'],
			Analytics::format_duration( (int) $kpis['avg_real_dwell'] ),
			$kpis['events_count'],
			$top_source,
			$top_page,
			admin_url( 'admin.php?page=quietpulse' )
		);
		$sent = (bool) wp_mail( $to, $subject, $body );
		return array(
			'ok'      => $sent,
			'to'      => $to,
			'message' => $sent
				/* translators: %s: recipient email */
				? sprintf( __( 'Test digest sent to %s.', 'quietpulse-analytics' ), $to )
				: __( 'wp_mail() failed to send the email. Check your WordPress mail configuration.', 'quietpulse-analytics' ),
		);
	}
}
