<?php
/**
 * Plugin settings management using a single compact option row.
 *
 * @package QuietPulseAnalytics
 */

namespace QuietPulse;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Settings {

	/**
	 * Cached settings array for current request.
	 *
	 * @var array<string,mixed>|null
	 */
	private static ?array $cache = null;

	/**
	 * Return default plugin settings.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return array(
			// Privacy & hashing (always cookieless).
			'anonymize_ip'              => true,
			'respect_dnt'               => false,
			'store_raw_ua'              => false,
			'retention_days'            => 180,
			'delete_data_on_uninstall'  => false,

			// Real visitor qualification rule (Balanced default: 10s+ active reading or intentional action).
			'real_visitor_mode'         => 'and', // 'or' | 'and'
			'real_use_views'            => false,
			'real_min_views'            => 2,
			'real_use_dwell'            => true,
			'real_min_dwell'            => 10,
			'real_use_scroll'           => false,
			'real_min_scroll'           => 25,
			'real_count_events'         => true,
			'real_filter_bursts'        => true,
			'latest_default_real_only'  => true,
			'bot_burst_threshold'       => 25,

			// Link tags & referrer categorization.
			'query_params_allow_list'   => array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term', 'utm_id', 'ref', 'source' ),
			'auto_create_link_tag_cats' => true,
			'attribution_model'         => 'first-touch',

			// Exclusions.
			'exclude_roles'             => array( 'administrator' ),
			'exclude_ips'               => array(),
			'exclude_query_params'      => array( 'preview', 'et_fb', 'et_pb_preview' ),
			'exclude_paths'             => array( '/wp-login.php', '/xmlrpc.php', '/wp-cron.php' ),
			'exclude_feeds'             => true,
			'exclude_404s'              => false,
			'skip_zero_dwell_storage'   => false,
			'bot_ua_list'               => array(
				'HeadlessChrome',
				'python-requests',
				'curl',
				'Wget',
				'Bytespider',
				'AhrefsBot',
			),

			// Extra tracking & GeoIP.
			'track_outbound'            => true,
			'track_downloads'           => true,
			'track_cf7'                 => true,
			'geoip_enabled'             => true,
			'geoip_provider'            => 'dbip', // dbip | maxmind
			'maxmind_license_key'       => '',
			'ip_header'                 => 'auto', // auto | REMOTE_ADDR | HTTP_X_CLIENT_IP | HTTP_CF_CONNECTING_IP | HTTP_X_FORWARDED_FOR

			// Display, access & digest.
			'admin_bar_enabled'         => true,
			'dashboard_widget_enabled'  => true,
			'post_column_enabled'       => true,
			'read_capability'           => 'manage_options',
			'manage_capability'         => 'manage_options',
			'weekly_digest_enabled'     => false,
			'weekly_digest_email'       => '',
		);
	}

	/**
	 * Ensure the settings option exists in DB.
	 */
	public static function ensure_defaults(): void {
		$current = get_option( QUIETPULSE_OPTION_KEY, null );
		if ( ! is_array( $current ) ) {
			add_option( QUIETPULSE_OPTION_KEY, self::defaults(), '', true );
		}
		self::$cache = null;
	}

	/**
	 * Return merged settings array.
	 *
	 * @return array<string,mixed>
	 */
	public static function all(): array {
		if ( null !== self::$cache ) {
			return self::$cache;
		}
		$saved       = get_option( QUIETPULSE_OPTION_KEY, array() );
		$saved       = is_array( $saved ) ? $saved : array();
		self::$cache = array_merge( self::defaults(), $saved );
		return self::$cache;
	}

	/**
	 * Get a single setting value.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Fallback value.
	 * @return mixed
	 */
	public static function get( string $key, mixed $default = null ): mixed {
		$all = self::all();
		if ( array_key_exists( $key, $all ) ) {
			return $all[ $key ];
		}
		return $default;
	}

	/**
	 * Persist partial or full settings update.
	 *
	 * @param array<string,mixed> $updates Key/value pairs to update.
	 * @return array<string,mixed> Updated merged settings.
	 */
	public static function update( array $updates ): array {
		$merged = array_merge( self::all(), self::sanitize( $updates ) );
		update_option( QUIETPULSE_OPTION_KEY, $merged, true );
		self::$cache = $merged;
		delete_transient( 'quietpulse_admin_bar_stats' );
		return $merged;
	}

	/**
	 * Reset in-memory cache.
	 */
	public static function flush_cache(): void {
		self::$cache = null;
	}

	/**
	 * Sanitize incoming settings array.
	 *
	 * @param array<string,mixed> $raw Raw input.
	 * @return array<string,mixed>
	 */
	public static function sanitize( array $raw ): array {
		$clean = array();

		$bool_keys = array(
			'anonymize_ip',
			'respect_dnt',
			'store_raw_ua',
			'delete_data_on_uninstall',
			'real_use_views',
			'real_use_dwell',
			'real_use_scroll',
			'real_count_events',
			'real_filter_bursts',
			'latest_default_real_only',
			'auto_create_link_tag_cats',
			'exclude_feeds',
			'exclude_404s',
			'skip_zero_dwell_storage',
			'track_outbound',
			'track_downloads',
			'track_cf7',
			'geoip_enabled',
			'admin_bar_enabled',
			'dashboard_widget_enabled',
			'post_column_enabled',
			'weekly_digest_enabled',
		);
		foreach ( $bool_keys as $bk ) {
			if ( array_key_exists( $bk, $raw ) ) {
				$clean[ $bk ] = (bool) $raw[ $bk ];
			}
		}

		$int_bounds = array(
			'retention_days'      => array( 7, 3650 ),
			'real_min_views'      => array( 1, 20 ),
			'real_min_dwell'      => array( 0, 600 ),
			'real_min_scroll'     => array( 0, 100 ),
			'bot_burst_threshold' => array( 5, 500 ),
		);
		foreach ( $int_bounds as $ik => $bounds ) {
			if ( array_key_exists( $ik, $raw ) ) {
				$val          = (int) $raw[ $ik ];
				$clean[ $ik ] = max( $bounds[0], min( $bounds[1], $val ) );
			}
		}

		if ( isset( $raw['real_visitor_mode'] ) ) {
			$clean['real_visitor_mode'] = in_array( $raw['real_visitor_mode'], array( 'or', 'and' ), true ) ? $raw['real_visitor_mode'] : 'or';
		}

		if ( isset( $raw['attribution_model'] ) ) {
			$clean['attribution_model'] = in_array( $raw['attribution_model'], array( 'first-touch', 'last-touch' ), true ) ? $raw['attribution_model'] : 'first-touch';
		}

		if ( isset( $raw['ip_header'] ) ) {
			$allowed_headers    = array( 'auto', 'REMOTE_ADDR', 'HTTP_X_CLIENT_IP', 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR' );
			$clean['ip_header'] = in_array( $raw['ip_header'], $allowed_headers, true ) ? $raw['ip_header'] : 'auto';
		}

		if ( isset( $raw['geoip_provider'] ) ) {
			$clean['geoip_provider'] = in_array( $raw['geoip_provider'], array( 'dbip', 'maxmind' ), true ) ? $raw['geoip_provider'] : 'dbip';
		}

		if ( array_key_exists( 'maxmind_license_key', $raw ) ) {
			$clean['maxmind_license_key'] = substr( sanitize_text_field( trim( (string) $raw['maxmind_license_key'] ) ), 0, 120 );
		}

		$list_keys = array(
			'query_params_allow_list',
			'exclude_roles',
			'exclude_ips',
			'exclude_query_params',
			'exclude_paths',
			'bot_ua_list',
		);
		foreach ( $list_keys as $lk ) {
			if ( array_key_exists( $lk, $raw ) ) {
				$clean[ $lk ] = self::normalize_list( $raw[ $lk ] );
			}
		}

		$cap_keys = array( 'read_capability', 'manage_capability' );
		foreach ( $cap_keys as $ck ) {
			if ( isset( $raw[ $ck ] ) ) {
				$cap          = sanitize_key( (string) $raw[ $ck ] );
				$clean[ $ck ] = '' !== $cap ? $cap : 'manage_options';
			}
		}

		if ( array_key_exists( 'weekly_digest_email', $raw ) ) {
			$email                        = sanitize_email( (string) $raw['weekly_digest_email'] );
			$clean['weekly_digest_email'] = $email;
		}

		return $clean;
	}

	/**
	 * Convert textarea string or array into a deduplicated trimmed string list.
	 *
	 * @param mixed $input Array or newline/comma-separated string.
	 * @return array<int,string>
	 */
	public static function normalize_list( mixed $input ): array {
		if ( is_string( $input ) ) {
			$parts = preg_split( '/[\r\n,]+/', $input );
		} elseif ( is_array( $input ) ) {
			$parts = $input;
		} else {
			return array();
		}

		$out = array();
		foreach ( (array) $parts as $item ) {
			$val = trim( sanitize_text_field( (string) $item ) );
			if ( '' !== $val && ! in_array( $val, $out, true ) ) {
				$out[] = $val;
			}
		}
		return $out;
	}

	/**
	 * Beginner-friendly presets for the Real Visitor Rule builder.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function real_rule_presets(): array {
		return array(
			'relaxed'  => array(
				'label'             => 'Relaxed',
				'desc'              => 'Filters out 0s instant bots while counting brief readers (5s+) and action-takers.',
				'real_visitor_mode' => 'and',
				'real_use_views'    => false,
				'real_min_views'    => 2,
				'real_use_dwell'    => true,
				'real_min_dwell'    => 5,
				'real_use_scroll'   => false,
				'real_min_scroll'   => 25,
				'real_count_events' => true,
			),
			'balanced' => array(
				'label'             => 'Balanced',
				'badge'             => 'Recommended',
				'desc'              => 'Best default: requires 10s+ active reading (catches single-page readers, blocks 0s multi-hit bots).',
				'real_visitor_mode' => 'and',
				'real_use_views'    => false,
				'real_min_views'    => 2,
				'real_use_dwell'    => true,
				'real_min_dwell'    => 10,
				'real_use_scroll'   => false,
				'real_min_scroll'   => 25,
				'real_count_events' => true,
			),
			'engaged'  => array(
				'label'             => 'Engaged Readers',
				'desc'              => 'Focuses on visitors who actually read (15s+ AND scrolled at least 25%).',
				'real_visitor_mode' => 'and',
				'real_use_views'    => false,
				'real_min_views'    => 2,
				'real_use_dwell'    => true,
				'real_min_dwell'    => 15,
				'real_use_scroll'   => true,
				'real_min_scroll'   => 25,
				'real_count_events' => true,
			),
			'strict'   => array(
				'label'             => 'Strict',
				'desc'              => 'Only deeply interested visitors who open 2+ pages AND spend 15+ seconds.',
				'real_visitor_mode' => 'and',
				'real_use_views'    => true,
				'real_min_views'    => 2,
				'real_use_dwell'    => true,
				'real_min_dwell'    => 15,
				'real_use_scroll'   => false,
				'real_min_scroll'   => 25,
				'real_count_events' => true,
			),
		);
	}

	/**
	 * Detect which preset currently matches saved settings, or 'custom'.
	 */
	public static function active_real_preset(): string {
		$s = self::all();
		foreach ( self::real_rule_presets() as $key => $p ) {
			$match = ( (string) $s['real_visitor_mode'] === (string) $p['real_visitor_mode'] )
				&& ( (bool) $s['real_use_views'] === (bool) $p['real_use_views'] )
				&& ( (bool) $s['real_use_dwell'] === (bool) $p['real_use_dwell'] )
				&& ( (bool) $s['real_use_scroll'] === (bool) $p['real_use_scroll'] )
				&& ( (bool) $s['real_count_events'] === (bool) $p['real_count_events'] );
			if ( ! $match ) {
				continue;
			}
			if ( ! empty( $p['real_use_views'] ) && (int) $s['real_min_views'] !== (int) $p['real_min_views'] ) {
				continue;
			}
			if ( ! empty( $p['real_use_dwell'] ) && (int) $s['real_min_dwell'] !== (int) $p['real_min_dwell'] ) {
				continue;
			}
			if ( ! empty( $p['real_use_scroll'] ) && (int) $s['real_min_scroll'] !== (int) $p['real_min_scroll'] ) {
				continue;
			}
			return $key;
		}
		return 'custom';
	}

	/**
	 * Build a short human-readable summary of the active Real Visitor Rule.
	 */
	public static function describe_real_rule(): string {
		$s     = self::all();
		$parts = array();

		if ( ! empty( $s['real_use_views'] ) ) {
			$parts[] = max( 1, (int) $s['real_min_views'] ) . '+ pages';
		}
		if ( ! empty( $s['real_use_dwell'] ) && (int) $s['real_min_dwell'] > 0 ) {
			$parts[] = (int) $s['real_min_dwell'] . 's+ reading';
		}
		if ( ! empty( $s['real_use_scroll'] ) && (int) $s['real_min_scroll'] > 0 ) {
			$parts[] = (int) $s['real_min_scroll'] . '%+ scroll';
		}

		if ( empty( $parts ) ) {
			$summary = 'All visitors';
		} else {
			$glue    = ( 'and' === (string) $s['real_visitor_mode'] ) ? ' AND ' : ' OR ';
			$summary = implode( $glue, $parts );
		}

		if ( ! empty( $s['real_count_events'] ) ) {
			$summary .= ' (or action)';
		}
		return $summary;
	}

	/**
	 * Evaluate whether a visitor qualifies as a "real" visitor under current settings.
	 *
	 * @param int $hits         Pageviews by visitor.
	 * @param int $total_dwell  Total active dwell seconds.
	 * @param int $max_scroll   Maximum scroll percentage (0-100).
	 * @param int $events_count Outbound clicks, downloads, or form submits.
	 * @return bool
	 */
	public static function is_real_visitor( int $hits, int $total_dwell, int $max_scroll = 0, int $events_count = 0 ): bool {
		$s             = self::all();
		$use_views     = (bool) $s['real_use_views'];
		$use_dwell     = (bool) $s['real_use_dwell'];
		$use_scroll    = (bool) $s['real_use_scroll'];
		$count_events  = (bool) $s['real_count_events'];
		$filter_bursts = (bool) $s['real_filter_bursts'];

		$min_views   = max( 1, (int) $s['real_min_views'] );
		$min_dwell   = max( 0, (int) $s['real_min_dwell'] );
		$min_scroll  = max( 0, (int) $s['real_min_scroll'] );
		$mode        = (string) $s['real_visitor_mode'];
		$burst_limit = max( 5, (int) $s['bot_burst_threshold'] );

		// Guard against runaway crawlers hitting dozens of pages in a single day without dwell.
		if ( $filter_bursts && $hits >= $burst_limit && $total_dwell < max( 5, $min_dwell ) ) {
			return false;
		}

		// Any tracked intentional action (outbound click, file download, form submit) qualifies.
		if ( $count_events && $events_count > 0 ) {
			return true;
		}

		$checks = array();
		if ( $use_views ) {
			$checks[] = ( $hits >= $min_views );
		}
		if ( $use_dwell && $min_dwell > 0 ) {
			$checks[] = ( $total_dwell >= $min_dwell );
		}
		if ( $use_scroll && $min_scroll > 0 ) {
			$checks[] = ( $max_scroll >= $min_scroll );
		}

		// If no thresholds are enabled, count all non-bot visitors.
		if ( empty( $checks ) ) {
			return true;
		}

		if ( 'and' === $mode ) {
			return ! in_array( false, $checks, true );
		}

		return in_array( true, $checks, true );
	}
}
