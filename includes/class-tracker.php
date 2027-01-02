<?php
/**
 * Frontend tracker injector and cache-safe REST endpoints (quietpulse/v1).
 * Zero cookies, daily rotating salt, stateless HMAC signatures.
 *
 * @package QuietPulseAnalytics
 */

namespace QuietPulse;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Tracker {

	/**
	 * Register lightweight hooks.
	 */
	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		if ( ! is_admin() ) {
			add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_tracker' ), 99 );
			add_filter( 'wp_script_attributes', array( __CLASS__, 'filter_script_attributes' ), 10, 1 );
			add_filter( 'wp_inline_script_attributes', array( __CLASS__, 'filter_inline_script_attributes' ), 10, 2 );
		}
	}

	/**
	 * Ensure our tracker script stays untouched by LiteSpeed Cache / Cloudflare optimization.
	 * Uses wp_script_attributes so the inline `before` script does not mask the external tag.
	 *
	 * @param array<string,mixed> $attrs Script tag attributes.
	 * @return array<string,mixed>
	 */
	public static function filter_script_attributes( array $attrs ): array {
		if ( isset( $attrs['id'] ) && 'quietpulse-tracker-js' === $attrs['id'] ) {
			$attrs['data-no-optimize'] = '1';
			$attrs['data-cfasync']     = 'false';
			$attrs['defer']            = true;
		}
		return $attrs;
	}

	/**
	 * Ensure inline tracker config stays untouched by LiteSpeed Cache / Cloudflare optimization.
	 *
	 * @param array<string,mixed> $attrs Script tag attributes.
	 * @param string              $data  Inline script code.
	 * @return array<string,mixed>
	 */
	public static function filter_inline_script_attributes( array $attrs, string $data ): array {
		if ( str_contains( $data, 'window.quietpulseCfg=' ) || ( isset( $attrs['id'] ) && str_starts_with( (string) $attrs['id'], 'quietpulse-tracker-js' ) ) ) {
			$attrs['data-no-optimize'] = '1';
			$attrs['data-cfasync']     = 'false';
		}
		return $attrs;
	}

	/**
	 * Register neutral REST API namespace (ad-blocker friendly).
	 */
	public static function register_routes(): void {
		register_rest_route(
			'quietpulse/v1',
			'/hit',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'handle_hit' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			'quietpulse/v1',
			'/ping',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'handle_ping' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			'quietpulse/v1',
			'/event',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'handle_event' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Enqueue deferred tracker script + tiny inline config on eligible public requests.
	 */
	public static function enqueue_tracker(): void {
		if ( is_preview() || is_customize_preview() || is_trackback() || is_robots() ) {
			return;
		}
		if ( Settings::get( 'exclude_feeds', true ) && is_feed() ) {
			return;
		}
		if ( Settings::get( 'exclude_404s', false ) && is_404() ) {
			return;
		}
		if ( isset( $_GET['et_fb'] ) || isset( $_GET['et_pb_preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		// Exclude logged-in users by configured role.
		if ( is_user_logged_in() ) {
			$user           = wp_get_current_user();
			$excluded_roles = (array) Settings::get( 'exclude_roles', array( 'administrator' ) );
			if ( array_intersect( (array) $user->roles, $excluded_roles ) ) {
				return;
			}
		}

		// Exclude query parameters (e.g., preview, page builder previews).
		$exclude_params = (array) Settings::get( 'exclude_query_params', array( 'preview', 'et_fb', 'et_pb_preview' ) );
		foreach ( $exclude_params as $param ) {
			if ( '' !== $param && isset( $_GET[ $param ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				return;
			}
		}

		// Determine current WordPress object.
		$object_id   = 0;
		$object_type = 'other';
		if ( is_front_page() ) {
			$object_id   = (int) get_option( 'page_on_front', 0 );
			$object_type = 'home';
		} elseif ( is_home() ) {
			$object_id   = (int) get_option( 'page_for_posts', 0 );
			$object_type = 'blog';
		} elseif ( is_singular() ) {
			$object_id   = (int) get_queried_object_id();
			$object_type = (string) get_post_type( $object_id );
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$term        = get_queried_object();
			$object_id   = is_object( $term ) && isset( $term->term_id ) ? (int) $term->term_id : 0;
			$object_type = is_object( $term ) && isset( $term->taxonomy ) ? 'tax_' . (string) $term->taxonomy : 'taxonomy';
		} elseif ( is_search() ) {
			$object_type = 'search';
		} elseif ( is_404() ) {
			$object_type = '404';
		} elseif ( is_archive() ) {
			$object_type = 'archive';
		}

		$sig = self::make_page_sig( $object_id, $object_type );
		$cfg = array(
			'u'   => esc_url_raw( rest_url( 'quietpulse/v1/' ) ),
			'i'   => $object_id,
			't'   => $object_type,
			's'   => $sig,
			'd'   => Settings::get( 'real_use_dwell', true ) ? max( 0, (int) Settings::get( 'real_min_dwell', 10 ) ) : 0,
			'o'   => (bool) Settings::get( 'track_outbound', true ) ? 1 : 0,
			'dl'  => (bool) Settings::get( 'track_downloads', true ) ? 1 : 0,
			'cf'  => (bool) Settings::get( 'track_cf7', true ) ? 1 : 0,
			'dnt' => (bool) Settings::get( 'respect_dnt', false ) ? 1 : 0,
			'sz'  => (bool) Settings::get( 'skip_zero_dwell_storage', false ) ? 1 : 0,
			'xp'  => array_values( (array) Settings::get( 'exclude_query_params', array( 'preview', 'et_fb', 'et_pb_preview' ) ) ),
			'h'   => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
		);

		$js_ver = QUIETPULSE_VERSION . '.' . (int) @filemtime( QUIETPULSE_PLUGIN_DIR . 'assets/js/pulse.min.js' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		wp_enqueue_script(
			'quietpulse-tracker',
			QUIETPULSE_PLUGIN_URL . 'assets/js/pulse.min.js',
			array(),
			$js_ver,
			true
		);
		wp_add_inline_script(
			'quietpulse-tracker',
			'window.quietpulseCfg=' . wp_json_encode( $cfg ) . ';',
			'before'
		);
	}

	/**
	 * Stateless HMAC signature for page hits (never expires behind LiteSpeed Cache).
	 */
	public static function make_page_sig( int $object_id, string $object_type ): string {
		return substr( hash_hmac( 'sha256', $object_id . '|' . $object_type, wp_salt( 'auth' ) ), 0, 16 );
	}

	/**
	 * Stateless HMAC signature for view pings & events.
	 */
	public static function make_view_sig( int $view_id, int $visitor_id ): string {
		return substr( hash_hmac( 'sha256', $view_id . ':' . $visitor_id, wp_salt( 'auth' ) ), 0, 16 );
	}

	/**
	 * Parse JSON or form-encoded REST payload cleanly.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return array<string,mixed>
	 */
	private static function read_payload( \WP_REST_Request $request ): array {
		$json = $request->get_json_params();
		if ( is_array( $json ) && ! empty( $json ) ) {
			return $json;
		}
		$body = $request->get_body();
		if ( is_string( $body ) && '' !== $body ) {
			$decoded = json_decode( $body, true );
			if ( is_array( $decoded ) ) {
				return $decoded;
			}
		}
		return $request->get_params();
	}

	/**
	 * Resolve client IP according to configured header setting.
	 */
	private static function get_client_ip(): string {
		$pref = (string) Settings::get( 'ip_header', 'auto' );

		if ( 'auto' !== $pref && ! empty( $_SERVER[ $pref ] ) ) {
			$candidate = self::extract_first_ip( sanitize_text_field( wp_unslash( $_SERVER[ $pref ] ) ) );
			if ( '' !== $candidate ) {
				return $candidate;
			}
		}

		$order = array( 'HTTP_CF_CONNECTING_IP', 'HTTP_X_CLIENT_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR' );
		foreach ( $order as $hdr ) {
			if ( ! empty( $_SERVER[ $hdr ] ) ) {
				$candidate = self::extract_first_ip( sanitize_text_field( wp_unslash( $_SERVER[ $hdr ] ) ) );
				if ( '' !== $candidate ) {
					return $candidate;
				}
			}
		}
		return '';
	}

	/**
	 * Extract first valid IP from header string (supports comma-separated XFF).
	 */
	private static function extract_first_ip( string $raw ): string {
		$parts = explode( ',', $raw );
		foreach ( $parts as $p ) {
			$ip = trim( $p );
			if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
				return $ip;
			}
		}
		return '';
	}

	/**
	 * Anonymize IP address (mask last octet for IPv4, last 80 bits for IPv6).
	 */
	private static function anonymize_ip( string $ip ): string {
		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			$parts = explode( '.', $ip );
			$parts[3] = '0';
			return implode( '.', $parts );
		}
		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			$packed = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( false !== $packed ) {
				return (string) inet_ntop( substr( $packed, 0, 6 ) . str_repeat( "\x00", 10 ) );
			}
		}
		return $ip;
	}

	/**
	 * Check whether IP matches any entry (exact IP or CIDR) in exclusion list.
	 *
	 * @param string            $ip   Client IP.
	 * @param array<int,string> $list Excluded IPs/CIDRs.
	 */
	private static function is_ip_excluded( string $ip, array $list ): bool {
		if ( '' === $ip ) {
			return false;
		}
		foreach ( $list as $entry ) {
			$entry = trim( $entry );
			if ( '' === $entry ) {
				continue;
			}
			if ( ! str_contains( $entry, '/' ) ) {
				if ( $ip === $entry ) {
					return true;
				}
				continue;
			}
			list( $subnet, $mask ) = explode( '/', $entry, 2 );
			$ip_bin                = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			$sub_bin               = @inet_pton( $subnet ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( false === $ip_bin || false === $sub_bin || strlen( $ip_bin ) !== strlen( $sub_bin ) ) {
				continue;
			}
			$mask_bits = (int) $mask;
			$byte_len  = strlen( $ip_bin );
			$full      = intdiv( $mask_bits, 8 );
			$rem       = $mask_bits % 8;
			if ( $full > 0 && substr( $ip_bin, 0, $full ) !== substr( $sub_bin, 0, $full ) ) {
				continue;
			}
			if ( $rem > 0 && $full < $byte_len ) {
				$m = ( 0xFF << ( 8 - $rem ) ) & 0xFF;
				if ( ( ord( $ip_bin[ $full ] ) & $m ) !== ( ord( $sub_bin[ $full ] ) & $m ) ) {
					continue;
				}
			}
			return true;
		}
		return false;
	}

	/**
	 * Retrieve or rotate today's cookieless daily salt.
	 */
	private static function get_daily_salt( string $today ): string {
		$stored = get_option( QUIETPULSE_SALT_KEY, array() );
		if ( is_array( $stored ) && ( $stored['date'] ?? '' ) === $today && ! empty( $stored['salt'] ) ) {
			return (string) $stored['salt'];
		}
		$salt = wp_generate_password( 48, true, true );
		update_option(
			QUIETPULSE_SALT_KEY,
			array(
				'date' => $today,
				'salt' => $salt,
			),
			true
		);
		return $salt;
	}

	/**
	 * Lazy-load tracking helper classes only during REST tracking requests.
	 */
	private static function load_helpers(): void {
		require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-schema.php';
		require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-ua-parser.php';
		require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-classifier.php';
		require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-geoip.php';
	}

	/**
	 * Handle initial pageview hit (POST /wp-json/quietpulse/v1/hit).
	 */
	public static function handle_hit( \WP_REST_Request $request ): \WP_REST_Response {
		self::load_helpers();

		$data        = self::read_payload( $request );
		$object_id   = isset( $data['i'] ) ? (int) $data['i'] : 0;
		$object_type = isset( $data['t'] ) ? sanitize_key( (string) $data['t'] ) : 'other';
		$sig         = isset( $data['s'] ) ? (string) $data['s'] : '';

		if ( ! hash_equals( self::make_page_sig( $object_id, $object_type ), $sig ) ) {
			return new \WP_REST_Response( array( 'ok' => 0 ), 403 );
		}

		// Respect DNT header if enabled.
		$dnt = isset( $_SERVER['HTTP_DNT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_DNT'] ) ) : '';
		if ( Settings::get( 'respect_dnt', false ) && '1' === $dnt ) {
			return new \WP_REST_Response( array( 'ok' => 0, 'skip' => 'dnt' ), 200 );
		}

		// Exclude logged-in users by configured role (if cookies sent with same-origin fetch).
		if ( is_user_logged_in() ) {
			$user           = wp_get_current_user();
			$excluded_roles = (array) Settings::get( 'exclude_roles', array( 'administrator' ) );
			if ( array_intersect( (array) $user->roles, $excluded_roles ) ) {
				return new \WP_REST_Response( array( 'ok' => 0, 'skip' => 'role' ), 200 );
			}
		}

		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		if ( UA_Parser::is_bot( $ua, (array) Settings::get( 'bot_ua_list', array() ) ) ) {
			return new \WP_REST_Response( array( 'ok' => 0, 'skip' => 'bot' ), 200 );
		}

		$raw_ip = self::get_client_ip();
		if ( self::is_ip_excluded( $raw_ip, (array) Settings::get( 'exclude_ips', array() ) ) ) {
			return new \WP_REST_Response( array( 'ok' => 0, 'skip' => 'ip' ), 200 );
		}

		$path = isset( $data['p'] ) ? (string) $data['p'] : '/';
		$path = '/' . ltrim( sanitize_text_field( $path ), '/' );
		$path = substr( $path, 0, 191 );

		foreach ( (array) Settings::get( 'exclude_paths', array() ) as $ex_path ) {
			if ( '' !== $ex_path && str_starts_with( $path, $ex_path ) ) {
				return new \WP_REST_Response( array( 'ok' => 0, 'skip' => 'path' ), 200 );
			}
		}

		$qs = isset( $data['q'] ) ? ltrim( sanitize_text_field( (string) $data['q'] ), '?' ) : '';
		$qs = substr( $qs, 0, 191 );

		// Double-check excluded query params.
		if ( '' !== $qs ) {
			parse_str( $qs, $qp_arr );
			foreach ( (array) Settings::get( 'exclude_query_params', array( 'preview', 'et_fb', 'et_pb_preview' ) ) as $ep ) {
				if ( '' !== $ep && array_key_exists( $ep, $qp_arr ) ) {
					return new \WP_REST_Response( array( 'ok' => 0, 'skip' => 'param' ), 200 );
				}
			}
		}

		$referrer    = isset( $data['r'] ) ? sanitize_text_field( (string) $data['r'] ) : '';
		$init_dwell  = max( 0, min( 300, (int) ( $data['d'] ?? 0 ) ) );
		$init_scroll = max( 0, min( 100, (int) ( $data['sc'] ?? 0 ) ) );
		$today       = current_time( 'Y-m-d' );
		$now         = current_time( 'mysql' );

		// Daily cookieless visitor hash (anonymized IP + UA family + daily rotating salt).
		$ip_for_hash = Settings::get( 'anonymize_ip', true ) ? self::anonymize_ip( $raw_ip ) : $raw_ip;
		$ua_parsed   = UA_Parser::parse( $ua );
		$salt        = self::get_daily_salt( $today );
		$hash_input  = $today . '|' . $ip_for_hash . '|' . $ua_parsed['browser'] . '|' . $ua_parsed['os'] . '|' . $ua_parsed['device_type'];
		$hash        = substr( hash_hmac( 'sha256', $hash_input, $salt ), 0, 40 );

		global $wpdb;
		$t_vis   = Schema::table( 'visitors' );
		$t_views = Schema::table( 'views' );
		$t_daily = Schema::table( 'daily_stats' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$visitor = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, hits, total_dwell, max_scroll, is_real FROM {$t_vis} WHERE visit_date = %s AND visitor_hash = %s",
				$today,
				$hash
			),
			ARRAY_A
		);

		$is_new_visitor = false;
		$became_real    = false;

		if ( ! $visitor ) {
			$is_new_visitor = true;
			$geo            = Settings::get( 'geoip_enabled', true ) ? GeoIP::lookup_ip( $raw_ip ) : array( 'country_code' => '', 'region' => '', 'city' => '' );
			$class          = Classifier::classify( $referrer, $qs, true );
			$initial_real   = Settings::is_real_visitor( 1, $init_dwell, $init_scroll ) ? 1 : 0;

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->insert(
				$t_vis,
				array(
					'visit_date'         => $today,
					'visitor_hash'       => $hash,
					'is_real'            => $initial_real,
					'hits'               => 1,
					'total_dwell'        => $init_dwell,
					'max_scroll'         => $init_scroll,
					'source_category_id' => $class['source_category_id'],
					'source_channel'     => $class['source_channel'],
					'source_label'       => $class['source_label'],
					'referrer_domain'    => $class['referrer_domain'],
					'referrer_raw'       => $class['referrer_raw'],
					'link_tag_key'       => $class['link_tag_key'],
					'link_tag_val'       => $class['link_tag_val'],
					'utm_medium'         => $class['utm_medium'],
					'utm_campaign'       => $class['utm_campaign'],
					'country_code'       => $geo['country_code'],
					'region'             => $geo['region'],
					'city'               => $geo['city'],
					'device_type'        => $ua_parsed['device_type'],
					'browser'            => $ua_parsed['browser'],
					'os'                 => $ua_parsed['os'],
					'entry_path'         => $path,
					'exit_path'          => $path,
					'first_seen'         => $now,
					'last_seen'          => $now,
				),
				array( '%s', '%s', '%d', '%d', '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
			);
			$visitor_id  = (int) $wpdb->insert_id;
			$new_hits    = 1;
			$new_real    = $initial_real;
			$inc_real_dw = 1 === $initial_real ? $init_dwell : 0;
			if ( 1 === $initial_real ) {
				$became_real = true;
			}
		} else {
			$visitor_id  = (int) $visitor['id'];
			$old_hits    = (int) $visitor['hits'];
			$new_hits    = $old_hits + 1;
			$old_dwell   = (int) $visitor['total_dwell'];
			$new_dwell   = $old_dwell + $init_dwell;
			$new_scroll  = max( (int) $visitor['max_scroll'], $init_scroll );
			$old_real    = (int) $visitor['is_real'];
			$new_real    = Settings::is_real_visitor( $new_hits, $new_dwell, $new_scroll ) ? 1 : 0;
			$became_real = ( 0 === $old_real && 1 === $new_real );
			$inc_real_dw = $became_real ? $new_dwell : ( 1 === $new_real ? $init_dwell : 0 );

			$update_data = array(
				'hits'        => $new_hits,
				'total_dwell' => $new_dwell,
				'max_scroll'  => $new_scroll,
				'is_real'     => $new_real,
				'exit_path'   => $path,
				'last_seen'   => $now,
			);
			$update_fmt  = array( '%d', '%d', '%d', '%d', '%s', '%s' );

			// Support last-touch attribution if enabled and a fresh non-direct signal arrives.
			if ( 'last-touch' === Settings::get( 'attribution_model', 'first-touch' ) && ( '' !== $qs || '' !== $referrer ) ) {
				$class = Classifier::classify( $referrer, $qs, true );
				if ( 'direct' !== $class['source_channel'] ) {
					$update_data['source_category_id'] = $class['source_category_id'];
					$update_data['source_channel']     = $class['source_channel'];
					$update_data['source_label']       = $class['source_label'];
					$update_data['referrer_domain']    = $class['referrer_domain'];
					$update_data['referrer_raw']       = $class['referrer_raw'];
					$update_data['link_tag_key']       = $class['link_tag_key'];
					$update_data['link_tag_val']       = $class['link_tag_val'];
					$update_data['utm_medium']         = $class['utm_medium'];
					$update_data['utm_campaign']       = $class['utm_campaign'];
					$update_fmt                        = array_merge( $update_fmt, array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' ) );
				}
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->update( $t_vis, $update_data, array( 'id' => $visitor_id ), $update_fmt, array( '%d' ) );
		}

		// Insert individual view row.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->insert(
			$t_views,
			array(
				'visitor_id'    => $visitor_id,
				'visit_date'    => $today,
				'object_id'     => $object_id,
				'object_type'   => $object_type,
				'path'          => $path,
				'query_string'  => $qs,
				'dwell_seconds' => $init_dwell,
				'scroll_pct'    => $init_scroll,
				'viewed_at'     => $now,
			),
			array( '%d', '%s', '%d', '%s', '%s', '%s', '%d', '%d', '%s' )
		);
		$view_id = (int) $wpdb->insert_id;

		// Atomically update daily rollup.
		$inc_all_vis   = $is_new_visitor ? 1 : 0;
		$inc_real_vis  = $became_real ? 1 : 0;
		$inc_real_view = $became_real ? $new_hits : ( 1 === $new_real ? 1 : 0 );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$t_daily} (stat_date, all_visitors, real_visitors, all_views, real_views, total_dwell, real_dwell, events_count, is_legacy_summary)
				 VALUES (%s, %d, %d, 1, %d, %d, %d, 0, 0)
				 ON DUPLICATE KEY UPDATE
				 all_visitors = all_visitors + %d,
				 real_visitors = real_visitors + %d,
				 all_views = all_views + 1,
				 real_views = real_views + %d,
				 total_dwell = total_dwell + %d,
				 real_dwell = real_dwell + %d",
				$today,
				$inc_all_vis,
				$inc_real_vis,
				$inc_real_view,
				$init_dwell,
				$inc_real_dw,
				$inc_all_vis,
				$inc_real_vis,
				$inc_real_view,
				$init_dwell,
				$inc_real_dw
			)
		);

		delete_transient( 'quietpulse_admin_bar_stats' );

		return new \WP_REST_Response(
			array(
				'ok' => 1,
				'v'  => $view_id,
				'u'  => $visitor_id,
				's'  => self::make_view_sig( $view_id, $visitor_id ),
				't'  => Settings::get( 'real_use_dwell', true ) ? max( 0, (int) Settings::get( 'real_min_dwell', 10 ) ) : 0,
			),
			200
		);
	}

	/**
	 * Handle engagement ping (dwell time & scroll depth) -> promotes visitor to real if threshold met.
	 */
	public static function handle_ping( \WP_REST_Request $request ): \WP_REST_Response {
		$data       = self::read_payload( $request );
		$view_id    = isset( $data['v'] ) ? (int) $data['v'] : 0;
		$visitor_id = isset( $data['u'] ) ? (int) $data['u'] : 0;
		$sig        = isset( $data['s'] ) ? (string) $data['s'] : '';

		if ( $view_id <= 0 || $visitor_id <= 0 || ! hash_equals( self::make_view_sig( $view_id, $visitor_id ), $sig ) ) {
			return new \WP_REST_Response( array( 'ok' => 0 ), 403 );
		}

		require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-schema.php';

		$dwell  = max( 0, min( 7200, (int) ( $data['d'] ?? 0 ) ) );
		$scroll = max( 0, min( 100, (int) ( $data['sc'] ?? 0 ) ) );

		global $wpdb;
		$t_views = Schema::table( 'views' );
		$t_vis   = Schema::table( 'visitors' );
		$t_daily = Schema::table( 'daily_stats' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$view = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, visitor_id, dwell_seconds, scroll_pct FROM {$t_views} WHERE id = %d AND visitor_id = %d",
				$view_id,
				$visitor_id
			),
			ARRAY_A
		);
		if ( ! $view ) {
			return new \WP_REST_Response( array( 'ok' => 0 ), 404 );
		}

		$new_dwell  = max( (int) $view['dwell_seconds'], $dwell );
		$new_scroll = max( (int) $view['scroll_pct'], $scroll );
		$d_diff     = $new_dwell - (int) $view['dwell_seconds'];

		if ( $d_diff > 0 || $new_scroll > (int) $view['scroll_pct'] ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->update(
				$t_views,
				array(
					'dwell_seconds' => $new_dwell,
					'scroll_pct'    => $new_scroll,
				),
				array( 'id' => $view_id ),
				array( '%d', '%d' ),
				array( '%d' )
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$vis = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, visit_date, hits, total_dwell, max_scroll, is_real FROM {$t_vis} WHERE id = %d",
				$visitor_id
			),
			ARRAY_A
		);
		if ( ! $vis ) {
			return new \WP_REST_Response( array( 'ok' => 0 ), 404 );
		}

		$old_total = (int) $vis['total_dwell'];
		$old_real  = (int) $vis['is_real'];
		$new_total = $old_total + $d_diff;
		$new_max_s = max( (int) $vis['max_scroll'], $new_scroll );
		$new_real  = Settings::is_real_visitor( (int) $vis['hits'], $new_total, $new_max_s ) ? 1 : 0;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update(
			$t_vis,
			array(
				'total_dwell' => $new_total,
				'max_scroll'  => $new_max_s,
				'is_real'     => $new_real,
				'last_seen'   => current_time( 'mysql' ),
			),
			array( 'id' => $visitor_id ),
			array( '%d', '%d', '%d', '%s' ),
			array( '%d' )
		);

		$became_real   = ( 0 === $old_real && 1 === $new_real );
		$inc_real_vis  = $became_real ? 1 : 0;
		$inc_real_view = $became_real ? (int) $vis['hits'] : 0;
		$inc_real_dw   = $became_real ? $new_total : ( 1 === $new_real ? $d_diff : 0 );

		if ( $d_diff > 0 || $became_real ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$t_daily}
					 SET real_visitors = real_visitors + %d,
					     real_views = real_views + %d,
					     total_dwell = total_dwell + %d,
					     real_dwell = real_dwell + %d
					 WHERE stat_date = %s",
					$inc_real_vis,
					$inc_real_view,
					$d_diff,
					$inc_real_dw,
					(string) $vis['visit_date']
				)
			);
			if ( $became_real ) {
				delete_transient( 'quietpulse_admin_bar_stats' );
			}
		}

		return new \WP_REST_Response(
			array(
				'ok'      => 1,
				'is_real' => $new_real,
			),
			200
		);
	}

	/**
	 * Handle custom cookieless events (outbound link, download, CF7 submission).
	 */
	public static function handle_event( \WP_REST_Request $request ): \WP_REST_Response {
		$data       = self::read_payload( $request );
		$view_id    = isset( $data['v'] ) ? (int) $data['v'] : 0;
		$visitor_id = isset( $data['u'] ) ? (int) $data['u'] : 0;
		$sig        = isset( $data['s'] ) ? (string) $data['s'] : '';

		if ( $view_id <= 0 || $visitor_id <= 0 || ! hash_equals( self::make_view_sig( $view_id, $visitor_id ), $sig ) ) {
			return new \WP_REST_Response( array( 'ok' => 0 ), 403 );
		}

		$type = sanitize_key( (string) ( $data['et'] ?? '' ) );
		if ( ! in_array( $type, array( 'outbound', 'download', 'cf7_submit', 'form_submit' ), true ) ) {
			return new \WP_REST_Response( array( 'ok' => 0 ), 400 );
		}

		require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-schema.php';

		$label  = substr( sanitize_text_field( (string) ( $data['l'] ?? '' ) ), 0, 120 );
		$target = substr( esc_url_raw( (string) ( $data['tg'] ?? '' ) ), 0, 255 );
		$src    = substr( sanitize_text_field( (string) ( $data['p'] ?? '/' ) ), 0, 191 );
		$today  = current_time( 'Y-m-d' );

		global $wpdb;
		$t_events = Schema::table( 'events' );
		$t_daily  = Schema::table( 'daily_stats' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->insert(
			$t_events,
			array(
				'visitor_id'  => $visitor_id,
				'visit_date'  => $today,
				'event_type'  => $type,
				'label'       => $label,
				'target_url'  => $target,
				'source_path' => $src,
				'created_at'  => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$t_daily} SET events_count = events_count + 1 WHERE stat_date = %s",
				$today
			)
		);

		// Promote visitor to Real immediately if action-based qualification is enabled.
		if ( Settings::get( 'real_count_events', true ) ) {
			$t_vis = Schema::table( 'visitors' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$vis = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT id, visit_date, hits, total_dwell, is_real FROM {$t_vis} WHERE id = %d",
					$visitor_id
				),
				ARRAY_A
			);
			if ( $vis && 0 === (int) $vis['is_real'] ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->update(
					$t_vis,
					array(
						'is_real'   => 1,
						'last_seen' => current_time( 'mysql' ),
					),
					array( 'id' => $visitor_id ),
					array( '%d', '%s' ),
					array( '%d' )
				);
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->query(
					$wpdb->prepare(
						"UPDATE {$t_daily}
						 SET real_visitors = real_visitors + 1,
						     real_views = real_views + %d,
						     real_dwell = real_dwell + %d
						 WHERE stat_date = %s",
						(int) $vis['hits'],
						(int) $vis['total_dwell'],
						(string) $vis['visit_date']
					)
				);
				delete_transient( 'quietpulse_admin_bar_stats' );
			}
		}

		return new \WP_REST_Response( array( 'ok' => 1 ), 200 );
	}
}
