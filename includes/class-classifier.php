<?php
/**
 * Link-tag and referrer traffic source classifier with custom & auto categories.
 *
 * @package QuietPulseAnalytics
 */

namespace QuietPulse;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Classifier {

	/**
	 * Request-scoped categories cache sorted by priority ASC.
	 *
	 * @var array<int,array<string,mixed>>|null
	 */
	private static ?array $categories = null;

	/**
	 * Color palette for auto-created link tag categories.
	 *
	 * @var array<int,string>
	 */
	private const AUTO_COLORS = array(
		'#0d9488',
		'#2563eb',
		'#7c3aed',
		'#db2777',
		'#ea580c',
		'#0891b2',
		'#4f46e5',
		'#059669',
		'#ca8a04',
		'#be123c',
	);

	/**
	 * Flush category cache.
	 */
	public static function flush_cache(): void {
		self::$categories = null;
	}

	/**
	 * Return all categories ordered by priority ascending.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function get_categories(): array {
		if ( null !== self::$categories ) {
			return self::$categories;
		}
		global $wpdb;
		$table = Schema::table( 'categories' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY priority ASC, id ASC", ARRAY_A );
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$rules = json_decode( (string) ( $row['rules_json'] ?? '{}' ), true );
			if ( ! is_array( $rules ) ) {
				$rules = array();
			}
			$row['rules'] = array(
				'tags'      => array_values( array_filter( array_map( 'strtolower', (array) ( $rules['tags'] ?? array() ) ) ) ),
				'referrers' => array_values( array_filter( array_map( 'strtolower', (array) ( $rules['referrers'] ?? array() ) ) ) ),
			);
			$out[]        = $row;
		}
		self::$categories = $out;
		return $out;
	}

	/**
	 * Parse allow-listed link tags from a URL query string.
	 *
	 * @param string $query_string Query string with or without leading '?'.
	 * @return array{link_tag_key:string,link_tag_val:string,utm_medium:string,utm_campaign:string,all_tags:array<string,string>}
	 */
	public static function parse_link_tags( string $query_string ): array {
		$result = array(
			'link_tag_key' => '',
			'link_tag_val' => '',
			'utm_medium'   => '',
			'utm_campaign' => '',
			'all_tags'     => array(),
		);
		$qs     = ltrim( trim( $query_string ), '?' );
		if ( '' === $qs ) {
			return $result;
		}
		parse_str( $qs, $params );
		if ( ! is_array( $params ) ) {
			return $result;
		}

		$allow = array_map( 'strtolower', (array) Settings::get( 'query_params_allow_list', array( 'utm_source', 'ref', 'source', 'utm_medium', 'utm_campaign' ) ) );
		$lower = array();
		foreach ( $params as $k => $v ) {
			if ( is_string( $k ) && is_scalar( $v ) ) {
				$lk = strtolower( trim( $k ) );
				if ( in_array( $lk, $allow, true ) ) {
					$lv = sanitize_text_field( trim( (string) $v ) );
					if ( '' !== $lv ) {
						$lower[ $lk ] = substr( $lv, 0, 100 );
					}
				}
			}
		}

		$result['all_tags']     = $lower;
		$result['utm_medium']   = substr( $lower['utm_medium'] ?? '', 0, 80 );
		$result['utm_campaign'] = substr( $lower['utm_campaign'] ?? '', 0, 100 );

		// Primary source tag priority: utm_source -> ref -> source.
		foreach ( array( 'utm_source', 'ref', 'source' ) as $pk ) {
			if ( ! empty( $lower[ $pk ] ) ) {
				$result['link_tag_key'] = $pk;
				$result['link_tag_val'] = $lower[ $pk ];
				break;
			}
		}

		return $result;
	}

	/**
	 * Normalize a raw referrer URL (including android-app:// mobile schemes and bare hostnames).
	 *
	 * @param string $referrer Raw referrer string.
	 * @param string $site_host Current site host to treat as internal/direct.
	 * @return array{raw:string,domain:string}
	 */
	public static function normalize_referrer( string $referrer, string $site_host = '' ): array {
		$raw = trim( $referrer );
		if ( '' === $raw ) {
			return array(
				'raw'    => '',
				'domain' => '',
			);
		}
		if ( '' === $site_host ) {
			$site_host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		}
		$site_host = preg_replace( '/^www\./', '', strtolower( $site_host ) );

		// Handle android-app://com.linkedin.android/ style referrers cleanly.
		if ( str_starts_with( strtolower( $raw ), 'android-app://' ) ) {
			$pkg = (string) wp_parse_url( $raw, PHP_URL_HOST );
			$pkg = strtolower( trim( $pkg ) );
			return array(
				'raw'    => substr( $raw, 0, 255 ),
				'domain' => substr( $pkg, 0, 120 ),
			);
		}

		// Bare domain (e.g. from WP Statistics migrated rows like "linkedin.com").
		$to_parse = str_contains( $raw, '://' ) ? $raw : 'https://' . $raw;
		$host     = strtolower( (string) wp_parse_url( $to_parse, PHP_URL_HOST ) );
		$host     = preg_replace( '/^www\./', '', $host );

		if ( '' === $host || $host === $site_host || str_ends_with( $host, '.' . $site_host ) ) {
			return array(
				'raw'    => '',
				'domain' => '',
			);
		}

		return array(
			'raw'    => substr( $raw, 0, 255 ),
			'domain' => substr( $host, 0, 120 ),
		);
	}

	/**
	 * Classify a visit into a category using link tags first, then referrer domain, then fallback.
	 *
	 * @param string $referrer     Raw referrer URL or bare domain.
	 * @param string $query_string Landing page query string.
	 * @param bool   $allow_auto   Whether unrecognized link tags may auto-create categories.
	 * @return array<string,mixed>
	 */
	public static function classify( string $referrer, string $query_string = '', bool $allow_auto = true ): array {
		$ref_info = self::normalize_referrer( $referrer );
		$tag_info = self::parse_link_tags( $query_string );
		$cats     = self::get_categories();

		$tag_val_lower = strtolower( $tag_info['link_tag_val'] );
		$domain_lower  = strtolower( $ref_info['domain'] );
		$raw_lower     = strtolower( $ref_info['raw'] );

		$direct_cat   = null;
		$referral_cat = null;

		foreach ( $cats as $cat ) {
			$slug = (string) $cat['slug'];
			if ( 'direct' === $slug ) {
				$direct_cat = $cat;
				continue;
			}
			if ( 'referral' === $slug ) {
				$referral_cat = $cat;
				continue;
			}
		}

		// Pass 1: Match explicit link tag rules first (highest attribution signal).
		if ( '' !== $tag_val_lower ) {
			foreach ( $cats as $cat ) {
				if ( empty( $cat['rules']['tags'] ) ) {
					continue;
				}
				foreach ( $cat['rules']['tags'] as $rule_tag ) {
					if ( self::match_tag( $tag_val_lower, $rule_tag ) ) {
						return self::format_match( $cat, $ref_info, $tag_info );
					}
				}
			}

			// Auto-create a category for this new unrecognized link tag if enabled.
			if ( $allow_auto && Settings::get( 'auto_create_link_tag_cats', true ) ) {
				$auto_cat = self::create_auto_category( $tag_info['link_tag_val'] );
				if ( $auto_cat ) {
					return self::format_match( $auto_cat, $ref_info, $tag_info );
				}
			}
		}

		// Pass 2: Match referrer domain / app scheme rules.
		if ( '' !== $domain_lower || '' !== $raw_lower ) {
			foreach ( $cats as $cat ) {
				if ( empty( $cat['rules']['referrers'] ) ) {
					continue;
				}
				foreach ( $cat['rules']['referrers'] as $rule_ref ) {
					if ( self::match_referrer( $domain_lower, $raw_lower, $rule_ref ) ) {
						return self::format_match( $cat, $ref_info, $tag_info );
					}
				}
			}

			if ( $referral_cat ) {
				return self::format_match( $referral_cat, $ref_info, $tag_info );
			}
		}

		// Pass 3: Fallback to Direct.
		if ( $direct_cat ) {
			return self::format_match( $direct_cat, $ref_info, $tag_info );
		}

		return array(
			'source_category_id' => null,
			'source_channel'     => '' !== $domain_lower ? 'referral' : 'direct',
			'source_label'       => '' !== $domain_lower ? $ref_info['domain'] : 'Direct',
			'referrer_domain'    => $ref_info['domain'],
			'referrer_raw'       => $ref_info['raw'],
			'link_tag_key'       => $tag_info['link_tag_key'],
			'link_tag_val'       => $tag_info['link_tag_val'],
			'utm_medium'         => $tag_info['utm_medium'],
			'utm_campaign'       => $tag_info['utm_campaign'],
		);
	}

	/**
	 * Match a normalized tag value against a rule pattern.
	 */
	private static function match_tag( string $value, string $pattern ): bool {
		$pattern = trim( strtolower( $pattern ) );
		if ( '' === $pattern ) {
			return false;
		}
		if ( str_ends_with( $pattern, '*' ) ) {
			return str_starts_with( $value, substr( $pattern, 0, -1 ) );
		}
		return $value === $pattern;
	}

	/**
	 * Match a normalized referrer domain or raw scheme against a rule pattern.
	 */
	private static function match_referrer( string $domain, string $raw, string $pattern ): bool {
		$pattern = trim( strtolower( $pattern ) );
		if ( '' === $pattern ) {
			return false;
		}
		if ( str_ends_with( $pattern, '.' ) ) {
			// Prefix domain pattern like "google.".
			return str_starts_with( $domain, $pattern ) || str_contains( $domain, '.' . $pattern );
		}
		return $domain === $pattern
			|| str_ends_with( $domain, '.' . $pattern )
			|| str_contains( $raw, $pattern );
	}

	/**
	 * Format classifier output array.
	 *
	 * @param array<string,mixed> $cat      Matched category row.
	 * @param array<string,string> $ref_info Normalized referrer info.
	 * @param array<string,mixed> $tag_info Parsed link tag info.
	 * @return array<string,mixed>
	 */
	private static function format_match( array $cat, array $ref_info, array $tag_info ): array {
		return array(
			'source_category_id' => (int) $cat['id'],
			'source_channel'     => (string) $cat['channel'],
			'source_label'       => (string) $cat['name'],
			'referrer_domain'    => $ref_info['domain'],
			'referrer_raw'       => $ref_info['raw'],
			'link_tag_key'       => $tag_info['link_tag_key'],
			'link_tag_val'       => $tag_info['link_tag_val'],
			'utm_medium'         => $tag_info['utm_medium'],
			'utm_campaign'       => $tag_info['utm_campaign'],
		);
	}

	/**
	 * Auto-create a category for an unknown link tag value.
	 *
	 * @param string $tag_val Original link tag value.
	 * @return array<string,mixed>|null
	 */
	public static function create_auto_category( string $tag_val ): ?array {
		$clean = trim( sanitize_text_field( $tag_val ) );
		if ( '' === $clean || strlen( $clean ) > 60 ) {
			return null;
		}
		$slug = 'tag-' . sanitize_title( $clean );
		$slug = substr( $slug, 0, 64 );
		if ( 'tag-' === $slug ) {
			return null;
		}

		global $wpdb;
		$table = Schema::table( 'categories' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$existing = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE slug = %s", $slug ), ARRAY_A );
		if ( $existing ) {
			$existing['rules'] = json_decode( (string) $existing['rules_json'], true ) ?: array( 'tags' => array(), 'referrers' => array() );
			return $existing;
		}

		$name  = ucwords( str_replace( array( '-', '_' ), ' ', $clean ) );
		$color = self::AUTO_COLORS[ abs( crc32( $slug ) ) % count( self::AUTO_COLORS ) ];
		$rules = array(
			'tags'      => array( strtolower( $clean ) ),
			'referrers' => array(),
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$ok = $wpdb->insert(
			$table,
			array(
				'slug'       => $slug,
				'name'       => substr( $name, 0, 80 ),
				'channel'    => 'link_tag',
				'color'      => $color,
				'priority'   => 200,
				'is_auto'    => 1,
				'rules_json' => wp_json_encode( $rules ),
				'created_at' => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s' )
		);

		if ( ! $ok ) {
			return null;
		}

		self::flush_cache();
		$row = array(
			'id'         => (int) $wpdb->insert_id,
			'slug'       => $slug,
			'name'       => substr( $name, 0, 80 ),
			'channel'    => 'link_tag',
			'color'      => $color,
			'priority'   => 200,
			'is_auto'    => 1,
			'rules_json' => wp_json_encode( $rules ),
			'rules'      => $rules,
		);
		return $row;
	}

	/**
	 * Save (create or update) a custom traffic category.
	 *
	 * @param array<string,mixed> $data Category fields.
	 * @return array{ok:bool,id?:int,message:string}
	 */
	public static function save_category( array $data ): array {
		global $wpdb;
		$table = Schema::table( 'categories' );

		$id       = isset( $data['id'] ) ? (int) $data['id'] : 0;
		$name     = substr( sanitize_text_field( (string) ( $data['name'] ?? '' ) ), 0, 80 );
		$slug_raw = (string) ( $data['slug'] ?? $name );
		$slug     = substr( sanitize_title( $slug_raw ), 0, 64 );
		$channel  = (string) ( $data['channel'] ?? 'custom' );
		$allowed  = array( 'link_tag', 'social', 'search', 'ai', 'referral', 'direct', 'custom' );
		if ( ! in_array( $channel, $allowed, true ) ) {
			$channel = 'custom';
		}
		$color = sanitize_hex_color( (string) ( $data['color'] ?? '#64748b' ) );
		if ( ! $color ) {
			$color = '#64748b';
		}
		$priority = max( 1, min( 999, (int) ( $data['priority'] ?? 100 ) ) );

		$tags      = array_map( 'strtolower', Settings::normalize_list( $data['tags'] ?? array() ) );
		$referrers = array_map( 'strtolower', Settings::normalize_list( $data['referrers'] ?? array() ) );

		if ( '' === $name || '' === $slug ) {
			return array(
				'ok'      => false,
				'message' => __( 'Category name is required.', 'quietpulse-analytics' ),
			);
		}

		$rules_json = wp_json_encode(
			array(
				'tags'      => $tags,
				'referrers' => $referrers,
			)
		);

		if ( $id > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->update(
				$table,
				array(
					'name'       => $name,
					'channel'    => $channel,
					'color'      => $color,
					'priority'   => $priority,
					'is_auto'    => 0,
					'rules_json' => $rules_json,
				),
				array( 'id' => $id ),
				array( '%s', '%s', '%s', '%d', '%d', '%s' ),
				array( '%d' )
			);
			self::flush_cache();
			return array(
				'ok'      => true,
				'id'      => $id,
				'message' => __( 'Category updated.', 'quietpulse-analytics' ),
			);
		}

		// Ensure unique slug.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE slug = %s", $slug ) );
		if ( $exists ) {
			$slug = substr( $slug, 0, 58 ) . '-' . substr( md5( (string) wp_rand() ), 0, 5 );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$ok = $wpdb->insert(
			$table,
			array(
				'slug'       => $slug,
				'name'       => $name,
				'channel'    => $channel,
				'color'      => $color,
				'priority'   => $priority,
				'is_auto'    => 0,
				'rules_json' => $rules_json,
				'created_at' => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s' )
		);

		self::flush_cache();
		return array(
			'ok'      => (bool) $ok,
			'id'      => (int) $wpdb->insert_id,
			'message' => $ok ? __( 'Category created.', 'quietpulse-analytics' ) : __( 'Could not create category.', 'quietpulse-analytics' ),
		);
	}

	/**
	 * Delete a non-core category (direct/referral are protected).
	 */
	public static function delete_category( int $id ): bool {
		global $wpdb;
		$table = Schema::table( 'categories' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$cat = $wpdb->get_row( $wpdb->prepare( "SELECT slug FROM {$table} WHERE id = %d", $id ), ARRAY_A );
		if ( ! $cat || in_array( $cat['slug'], array( 'direct', 'referral' ), true ) ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$deleted = $wpdb->delete( $table, array( 'id' => $id ), array( '%d' ) );
		self::flush_cache();
		if ( $deleted ) {
			self::recategorize_all();
		}
		return (bool) $deleted;
	}

	/**
	 * Re-classify all stored visitors against current category rules and recompute is_real/daily stats.
	 *
	 * @return array{updated:int,categories:int}
	 */
	public static function recategorize_all(): array {
		global $wpdb;
		self::flush_cache();

		$t_vis    = Schema::table( 'visitors' );
		$t_views  = Schema::table( 'views' );
		$t_events = Schema::table( 'events' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$visitors = $wpdb->get_results(
			"SELECT v.id, v.referrer_raw, v.referrer_domain, v.link_tag_key, v.link_tag_val, v.utm_medium, v.utm_campaign, v.hits, v.total_dwell, v.max_scroll, v.visit_date,
			 (SELECT vw.query_string FROM {$t_views} vw WHERE vw.visitor_id = v.id ORDER BY vw.viewed_at ASC, vw.id ASC LIMIT 1) AS first_qs,
			 (SELECT COUNT(*) FROM {$t_events} e WHERE e.visitor_id = v.id) AS events_cnt
			 FROM {$t_vis} v",
			ARRAY_A
		);

		$updated = 0;
		foreach ( (array) $visitors as $v ) {
			$qs = (string) ( $v['first_qs'] ?? '' );
			if ( '' === $qs && '' !== (string) $v['link_tag_key'] && '' !== (string) $v['link_tag_val'] ) {
				$qs = $v['link_tag_key'] . '=' . rawurlencode( (string) $v['link_tag_val'] );
			}
			$ref     = '' !== (string) $v['referrer_raw'] ? (string) $v['referrer_raw'] : (string) $v['referrer_domain'];
			$class   = self::classify( $ref, $qs, true );
			$is_real = Settings::is_real_visitor( (int) $v['hits'], (int) $v['total_dwell'], (int) $v['max_scroll'], (int) ( $v['events_cnt'] ?? 0 ) ) ? 1 : 0;

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->update(
				$t_vis,
				array(
					'source_category_id' => $class['source_category_id'],
					'source_channel'     => $class['source_channel'],
					'source_label'       => $class['source_label'],
					'referrer_domain'    => $class['referrer_domain'],
					'link_tag_key'       => $class['link_tag_key'] ?: (string) $v['link_tag_key'],
					'link_tag_val'       => $class['link_tag_val'] ?: (string) $v['link_tag_val'],
					'utm_medium'         => $class['utm_medium'] ?: (string) $v['utm_medium'],
					'utm_campaign'       => $class['utm_campaign'] ?: (string) $v['utm_campaign'],
					'is_real'            => $is_real,
				),
				array( 'id' => (int) $v['id'] ),
				array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d' ),
				array( '%d' )
			);
			$updated++;
		}

		self::rebuild_daily_stats_from_visitors();
		delete_transient( 'quietpulse_admin_bar_stats' );

		return array(
			'updated'    => $updated,
			'categories' => count( self::get_categories() ),
		);
	}

	/**
	 * Rebuild quietpulse_daily_stats for every date that has granular visitor records
	 * (leaving older legacy summary-only rows intact).
	 */
	public static function rebuild_daily_stats_from_visitors(): void {
		global $wpdb;
		$t_vis    = Schema::table( 'visitors' );
		$t_events = Schema::table( 'events' );
		$t_daily  = Schema::table( 'daily_stats' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results(
			"SELECT visit_date,
				COUNT(*) AS all_visitors,
				SUM(CASE WHEN is_real = 1 THEN 1 ELSE 0 END) AS real_visitors,
				COALESCE(SUM(hits), 0) AS all_views,
				COALESCE(SUM(CASE WHEN is_real = 1 THEN hits ELSE 0 END), 0) AS real_views,
				COALESCE(SUM(total_dwell), 0) AS total_dwell,
				COALESCE(SUM(CASE WHEN is_real = 1 THEN total_dwell ELSE 0 END), 0) AS real_dwell
			 FROM {$t_vis}
			 GROUP BY visit_date",
			ARRAY_A
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$ev_rows = $wpdb->get_results(
			"SELECT visit_date, COUNT(*) AS cnt FROM {$t_events} GROUP BY visit_date",
			ARRAY_A
		);
		$ev_map  = array();
		foreach ( (array) $ev_rows as $er ) {
			$ev_map[ $er['visit_date'] ] = (int) $er['cnt'];
		}

		foreach ( (array) $rows as $r ) {
			$d = (string) $r['visit_date'];
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->replace(
				$t_daily,
				array(
					'stat_date'         => $d,
					'all_visitors'      => (int) $r['all_visitors'],
					'real_visitors'     => (int) $r['real_visitors'],
					'all_views'         => (int) $r['all_views'],
					'real_views'        => (int) $r['real_views'],
					'total_dwell'       => (int) $r['total_dwell'],
					'real_dwell'        => (int) $r['real_dwell'],
					'events_count'      => $ev_map[ $d ] ?? 0,
					'is_legacy_summary' => 0,
				),
				array( '%s', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d' )
			);
		}
	}

	/**
	 * Rebuild quietpulse_daily_stats for a single date (fast path after synthetic test cleanup or updates).
	 */
	public static function rebuild_single_day( string $date ): void {
		global $wpdb;
		$t_vis    = Schema::table( 'visitors' );
		$t_events = Schema::table( 'events' );
		$t_daily  = Schema::table( 'daily_stats' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$r = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(*) AS all_visitors,
					SUM(CASE WHEN is_real = 1 THEN 1 ELSE 0 END) AS real_visitors,
					COALESCE(SUM(hits), 0) AS all_views,
					COALESCE(SUM(CASE WHEN is_real = 1 THEN hits ELSE 0 END), 0) AS real_views,
					COALESCE(SUM(total_dwell), 0) AS total_dwell,
					COALESCE(SUM(CASE WHEN is_real = 1 THEN total_dwell ELSE 0 END), 0) AS real_dwell
				 FROM {$t_vis}
				 WHERE visit_date = %s",
				$date
			),
			ARRAY_A
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$ev = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t_events} WHERE visit_date = %s", $date ) );

		if ( empty( $r['all_visitors'] ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->delete( $t_daily, array( 'stat_date' => $date ), array( '%s' ) );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->replace(
				$t_daily,
				array(
					'stat_date'         => $date,
					'all_visitors'      => (int) $r['all_visitors'],
					'real_visitors'     => (int) $r['real_visitors'],
					'all_views'         => (int) $r['all_views'],
					'real_views'        => (int) $r['real_views'],
					'total_dwell'       => (int) $r['total_dwell'],
					'real_dwell'        => (int) $r['real_dwell'],
					'events_count'      => $ev,
					'is_legacy_summary' => 0,
				),
				array( '%s', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d' )
			);
		}
		delete_transient( 'quietpulse_admin_bar_stats' );
	}
}
