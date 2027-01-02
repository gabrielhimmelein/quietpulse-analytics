<?php
/**
 * Analytics query engine for dashboard, tables, journeys, and exports.
 *
 * @package QuietPulseAnalytics
 */

namespace QuietPulse;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Analytics {

	/**
	 * Validate strict YYYY-MM-DD date string.
	 */
	public static function is_valid_date( string $date ): bool {
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m ) ) {
			return false;
		}
		return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
	}

	/**
	 * Resolve date range window from preset key or explicit custom From/To dates.
	 *
	 * @param string $range Range key (today|7d|30d|90d|all|custom).
	 * @param string $from  Optional YYYY-MM-DD start date.
	 * @param string $to    Optional YYYY-MM-DD end date.
	 * @return array{range:string,start:string,end:string,prev_start:string,prev_end:string,label:string,from:string,to:string}
	 */
	public static function resolve_range( string $range, string $from = '', string $to = '' ): array {
		$today = current_time( 'Y-m-d' );
		$from  = trim( $from );
		$to    = trim( $to );
		$has_f = self::is_valid_date( $from );
		$has_t = self::is_valid_date( $to );

		if ( $has_f || $has_t ) {
			if ( ! $has_f ) {
				$from = $to;
			}
			if ( ! $has_t ) {
				$to = $from;
			}
			if ( $from > $to ) {
				$tmp  = $from;
				$from = $to;
				$to   = $tmp;
			}
			$days       = max( 1, (int) round( ( strtotime( $to ) - strtotime( $from ) ) / DAY_IN_SECONDS ) + 1 );
			$prev_end   = gmdate( 'Y-m-d', strtotime( $from . ' -1 day' ) );
			$prev_start = gmdate( 'Y-m-d', strtotime( $prev_end . ' -' . ( $days - 1 ) . ' days' ) );
			$label      = $from === $to
				? gmdate( 'M j, Y', strtotime( $from ) )
				: gmdate( 'M j, Y', strtotime( $from ) ) . ' – ' . gmdate( 'M j, Y', strtotime( $to ) );

			return array(
				'range'      => 'custom',
				'start'      => $from,
				'end'        => $to,
				'prev_start' => $prev_start,
				'prev_end'   => $prev_end,
				'label'      => $label,
				'from'       => $from,
				'to'         => $to,
			);
		}

		switch ( $range ) {
			case 'today':
				$start      = $today;
				$end        = $today;
				$prev_start = gmdate( 'Y-m-d', strtotime( $today . ' -1 day' ) );
				$prev_end   = $prev_start;
				$label      = __( 'Today', 'quietpulse-analytics' );
				break;
			case '7d':
				$start      = gmdate( 'Y-m-d', strtotime( $today . ' -6 days' ) );
				$end        = $today;
				$prev_start = gmdate( 'Y-m-d', strtotime( $today . ' -13 days' ) );
				$prev_end   = gmdate( 'Y-m-d', strtotime( $today . ' -7 days' ) );
				$label      = __( 'Last 7 days', 'quietpulse-analytics' );
				break;
			case '90d':
				$start      = gmdate( 'Y-m-d', strtotime( $today . ' -89 days' ) );
				$end        = $today;
				$prev_start = gmdate( 'Y-m-d', strtotime( $today . ' -179 days' ) );
				$prev_end   = gmdate( 'Y-m-d', strtotime( $today . ' -90 days' ) );
				$label      = __( 'Last 90 days', 'quietpulse-analytics' );
				break;
			case 'all':
				$start      = '2000-01-01';
				$end        = $today;
				$prev_start = '';
				$prev_end   = '';
				$label      = __( 'All time', 'quietpulse-analytics' );
				break;
			case '30d':
			default:
				$range      = '30d';
				$start      = gmdate( 'Y-m-d', strtotime( $today . ' -29 days' ) );
				$end        = $today;
				$prev_start = gmdate( 'Y-m-d', strtotime( $today . ' -59 days' ) );
				$prev_end   = gmdate( 'Y-m-d', strtotime( $today . ' -30 days' ) );
				$label      = __( 'Last 30 days', 'quietpulse-analytics' );
				break;
		}

		return array(
			'range'      => $range,
			'start'      => $start,
			'end'        => $end,
			'prev_start' => $prev_start,
			'prev_end'   => $prev_end,
			'label'      => $label,
			'from'       => '',
			'to'         => '',
		);
	}

	/**
	 * Format seconds nicely as "1m 12s" or "18s".
	 */
	public static function format_duration( int $seconds ): string {
		$seconds = max( 0, $seconds );
		if ( $seconds < 60 ) {
			return $seconds . 's';
		}
		$m = intdiv( $seconds, 60 );
		$s = $seconds % 60;
		if ( $m < 60 ) {
			return $s > 0 ? sprintf( '%dm %ds', $m, $s ) : sprintf( '%dm', $m );
		}
		$h  = intdiv( $m, 60 );
		$rm = $m % 60;
		return sprintf( '%dh %dm', $h, $rm );
	}

	/**
	 * Map ISO country code to readable name (backed by local Natural Earth world map dataset).
	 */
	public static function country_name( string $code ): string {
		$code = strtoupper( trim( $code ) );
		if ( '' === $code ) {
			return 'Unknown';
		}
		static $map = null;
		if ( null === $map ) {
			$file = QUIETPULSE_PLUGIN_DIR . 'includes/world-map-data.php';
			if ( is_file( $file ) ) {
				$data = require $file;
				$map  = is_array( $data ) && isset( $data['names'] ) && is_array( $data['names'] ) ? $data['names'] : array();
			} else {
				$map = array();
			}
		}
		return $map[ $code ] ?? $code;
	}

	/**
	 * Return display label and color for a traffic channel slug.
	 *
	 * @param string $channel Channel slug.
	 * @return array{slug:string,label:string,color:string}
	 */
	public static function channel_meta( string $channel ): array {
		$key = sanitize_key( $channel );
		$map = array(
			'direct'   => array( 'label' => 'Direct', 'color' => '#64748b' ),
			'social'   => array( 'label' => 'Social', 'color' => '#0a66c2' ),
			'search'   => array( 'label' => 'Search', 'color' => '#059669' ),
			'link_tag' => array( 'label' => 'Link Tags', 'color' => '#0d9488' ),
			'ai'       => array( 'label' => 'AI Assistants', 'color' => '#7c3aed' ),
			'referral' => array( 'label' => 'Referral', 'color' => '#d97706' ),
			'custom'   => array( 'label' => 'Custom', 'color' => '#4f46e5' ),
		);
		$info = $map[ $key ] ?? array( 'label' => ucwords( str_replace( '_', ' ', $key ?: 'other' ) ), 'color' => '#64748b' );
		return array(
			'slug'  => $key ?: 'direct',
			'label' => $info['label'],
			'color' => $info['color'],
		);
	}

	/**
	 * Discover registered public WordPress post types dynamically (excluding attachments).
	 *
	 * @param bool $published_only Only return post types with at least 1 published item.
	 * @return array<string,array{slug:string,plural:string,singular:string,published:int}>
	 */
	public static function get_public_post_types( bool $published_only = false ): array {
		$objects = get_post_types( array( 'public' => true ), 'objects' );
		$out     = array();
		foreach ( $objects as $pt => $obj ) {
			if ( 'attachment' === $pt ) {
				continue;
			}
			$counts    = wp_count_posts( $pt );
			$published = isset( $counts->publish ) ? (int) $counts->publish : 0;
			if ( $published_only && $published <= 0 ) {
				continue;
			}
			$plural   = ( isset( $obj->labels->name ) && '' !== (string) $obj->labels->name ) ? (string) $obj->labels->name : ucwords( str_replace( '_', ' ', $pt ) );
			$singular = ( isset( $obj->labels->singular_name ) && '' !== (string) $obj->labels->singular_name ) ? (string) $obj->labels->singular_name : $plural;
			$out[ $pt ] = array(
				'slug'      => $pt,
				'plural'    => $plural,
				'singular'  => $singular,
				'published' => $published,
			);
		}
		return $out;
	}

	/**
	 * Reconcile legacy/mismatched view object_type values against published WordPress content.
	 * Fixes '/' stored as 'other' and CPT URLs (e.g. /projects/...) historically stored as 'page'.
	 *
	 * @return array{updated_rows:int}
	 */
	public static function reconcile_view_post_types(): array {
		global $wpdb;
		require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-schema.php';

		$t_views  = Schema::table( 'views' );
		$front_id = (int) get_option( 'page_on_front', 0 );
		$updated  = 0;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$distinct = $wpdb->get_results(
			"SELECT DISTINCT path, object_type, object_id FROM {$t_views}",
			ARRAY_A
		);

		foreach ( (array) $distinct as $row ) {
			$path     = (string) $row['path'];
			$old_type = (string) $row['object_type'];
			$old_id   = (int) $row['object_id'];

			// Normalize '/' marked as 'other' to 'home'.
			if ( '/' === $path && 'other' === $old_type ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$res      = $wpdb->update(
					$t_views,
					array(
						'object_type' => 'home',
						'object_id'   => $front_id,
					),
					array(
						'path'        => $path,
						'object_type' => $old_type,
						'object_id'   => $old_id,
					),
					array( '%s', '%d' ),
					array( '%s', '%s', '%d' )
				);
				$updated += max( 0, (int) $res );
				continue;
			}

			// Re-resolve non-home/non-404 paths that look like generic 'page', 'other', or missing object_id.
			if ( in_array( $old_type, array( 'home', '404' ), true ) ) {
				continue;
			}
			if ( ! in_array( $old_type, array( 'page', 'other' ), true ) && $old_id > 0 ) {
				continue;
			}

			$pid = (int) url_to_postid( home_url( $path ) );
			if ( $pid <= 0 || 'publish' !== get_post_status( $pid ) ) {
				continue;
			}
			$new_type = ( $front_id > 0 && $pid === $front_id ) ? 'home' : (string) get_post_type( $pid );
			if ( '' === $new_type || ( $new_type === $old_type && $pid === $old_id ) ) {
				continue;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$res      = $wpdb->update(
				$t_views,
				array(
					'object_id'   => $pid,
					'object_type' => $new_type,
				),
				array(
					'path'        => $path,
					'object_type' => $old_type,
					'object_id'   => $old_id,
				),
				array( '%d', '%s' ),
				array( '%s', '%s', '%d' )
			);
			$updated += max( 0, (int) $res );
		}

		return array( 'updated_rows' => $updated );
	}

	/**
	 * Count active visitors seen within the last N minutes (default 5).
	 */
	public static function get_online_count( int $minutes = 5 ): int {
		global $wpdb;
		require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-schema.php';
		$minutes    = max( 1, min( 60, $minutes ) );
		$cutoff_ts  = (int) current_time( 'timestamp' ) - ( $minutes * MINUTE_IN_SECONDS );
		$cutoff_dt  = gmdate( 'Y-m-d H:i:s', $cutoff_ts );
		$cutoff_day = gmdate( 'Y-m-d', $cutoff_ts );
		$t_vis      = Schema::table( 'visitors' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$t_vis} WHERE visit_date >= %s AND last_seen >= %s",
				$cutoff_day,
				$cutoff_dt
			)
		);
	}

	/**
	 * Overview dashboard payload.
	 *
	 * @param string $range Range preset.
	 * @param string $from  Optional YYYY-MM-DD start date.
	 * @param string $to    Optional YYYY-MM-DD end date.
	 * @return array<string,mixed>
	 */
	public static function get_overview( string $range = '30d', string $from = '', string $to = '' ): array {
		global $wpdb;
		require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-schema.php';

		$win     = self::resolve_range( $range, $from, $to );
		$t_daily = Schema::table( 'daily_stats' );
		$t_vis   = Schema::table( 'visitors' );
		$t_views = Schema::table( 'views' );
		$t_cats  = Schema::table( 'categories' );

		// Granular KPI totals (accurate separation of Real vs All + Legacy summary totals noted).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$cur_sum = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(all_visitors),0) AS all_visitors,
					COALESCE(SUM(real_visitors),0) AS real_visitors,
					COALESCE(SUM(all_views),0) AS all_views,
					COALESCE(SUM(real_views),0) AS real_views,
					COALESCE(SUM(total_dwell),0) AS total_dwell,
					COALESCE(SUM(real_dwell),0) AS real_dwell,
					COALESCE(SUM(events_count),0) AS events_count,
					COALESCE(SUM(CASE WHEN is_legacy_summary = 0 THEN all_visitors ELSE 0 END),0) AS granular_visitors,
					COALESCE(SUM(CASE WHEN is_legacy_summary = 1 THEN all_visitors ELSE 0 END),0) AS legacy_visitors,
					COALESCE(SUM(CASE WHEN is_legacy_summary = 1 THEN all_views ELSE 0 END),0) AS legacy_views
				 FROM {$t_daily}
				 WHERE stat_date BETWEEN %s AND %s",
				$win['start'],
				$win['end']
			),
			ARRAY_A
		);

		$all_v  = (int) ( $cur_sum['all_visitors'] ?? 0 );
		$real_v = (int) ( $cur_sum['real_visitors'] ?? 0 );
		$all_vw = (int) ( $cur_sum['all_views'] ?? 0 );
		$real_vw = (int) ( $cur_sum['real_views'] ?? 0 );
		$gran_v = (int) ( $cur_sum['granular_visitors'] ?? 0 );
		$real_d = (int) ( $cur_sum['real_dwell'] ?? 0 );
		$ev_cnt = (int) ( $cur_sum['events_count'] ?? 0 );

		$real_rate      = $gran_v > 0 ? round( ( $real_v / $gran_v ) * 100, 1 ) : 0.0;
		$real_view_rate = $all_vw > 0 ? round( ( $real_vw / $all_vw ) * 100, 1 ) : 0.0;
		$avg_real_dwell = $real_v > 0 ? (int) round( $real_d / $real_v ) : 0;

		// Average scroll depth among real visitors who have scroll data recorded.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$avg_real_scroll = (int) round(
			(float) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COALESCE(AVG(max_scroll), 0) FROM {$t_vis} WHERE visit_date BETWEEN %s AND %s AND is_real = 1 AND max_scroll > 0",
					$win['start'],
					$win['end']
				)
			)
		);

		// Previous period deltas.
		$prev_real_v  = null;
		$prev_all_v   = null;
		$prev_real_vw = null;
		$prev_all_vw  = null;
		if ( '' !== $win['prev_start'] ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$prev_sum = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT COALESCE(SUM(all_visitors),0) AS all_visitors,
						COALESCE(SUM(real_visitors),0) AS real_visitors,
						COALESCE(SUM(all_views),0) AS all_views,
						COALESCE(SUM(real_views),0) AS real_views
					 FROM {$t_daily}
					 WHERE stat_date BETWEEN %s AND %s",
					$win['prev_start'],
					$win['prev_end']
				),
				ARRAY_A
			);
			$prev_all_v   = (int) ( $prev_sum['all_visitors'] ?? 0 );
			$prev_real_v  = (int) ( $prev_sum['real_visitors'] ?? 0 );
			$prev_all_vw  = (int) ( $prev_sum['all_views'] ?? 0 );
			$prev_real_vw = (int) ( $prev_sum['real_views'] ?? 0 );
		}

		// Time series for dual-line SVG chart.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$series_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT stat_date, all_visitors, real_visitors, all_views, real_views, is_legacy_summary
				 FROM {$t_daily}
				 WHERE stat_date BETWEEN %s AND %s
				 ORDER BY stat_date ASC",
				$win['start'],
				$win['end']
			),
			ARRAY_A
		);

		$series    = array();
		$fill_days = in_array( $win['range'], array( 'today', '7d', '30d', '90d' ), true )
			|| ( 'custom' === $win['range'] && ( strtotime( $win['end'] ) - strtotime( $win['start'] ) ) <= ( 120 * DAY_IN_SECONDS ) );
		if ( $fill_days ) {
			$by_date = array();
			foreach ( (array) $series_rows as $sr ) {
				$by_date[ $sr['stat_date'] ] = $sr;
			}
			$cur = strtotime( $win['start'] );
			$end = strtotime( $win['end'] );
			while ( $cur <= $end ) {
				$d        = gmdate( 'Y-m-d', $cur );
				$row      = $by_date[ $d ] ?? null;
				$series[] = array(
					'date'     => $d,
					'label'    => gmdate( 'M j', $cur ),
					'real_vis' => $row ? (int) $row['real_visitors'] : 0,
					'all_vis'  => $row ? (int) $row['all_visitors'] : 0,
					'real_vw'  => $row ? (int) $row['real_views'] : 0,
					'all_vw'   => $row ? (int) $row['all_views'] : 0,
					'legacy'   => $row ? (int) $row['is_legacy_summary'] : 0,
				);
				$cur += DAY_IN_SECONDS;
			}
		} else {
			foreach ( (array) $series_rows as $sr ) {
				$series[] = array(
					'date'     => (string) $sr['stat_date'],
					'label'    => gmdate( 'M j', strtotime( (string) $sr['stat_date'] ) ),
					'real_vis' => (int) $sr['real_visitors'],
					'all_vis'  => (int) $sr['all_visitors'],
					'real_vw'  => (int) $sr['real_views'],
					'all_vw'   => (int) $sr['all_views'],
					'legacy'   => (int) $sr['is_legacy_summary'],
				);
			}
		}

		// Top Sources & Categories.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$sources = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT COALESCE(c.id, 0) AS cat_id,
					COALESCE(c.name, v.source_label) AS name,
					COALESCE(c.color, '#64748b') AS color,
					COALESCE(c.channel, v.source_channel) AS channel,
					COUNT(*) AS all_visitors,
					SUM(CASE WHEN v.is_real = 1 THEN 1 ELSE 0 END) AS real_visitors,
					COALESCE(SUM(v.hits), 0) AS all_views,
					COALESCE(SUM(CASE WHEN v.is_real = 1 THEN v.hits ELSE 0 END), 0) AS real_views
				 FROM {$t_vis} v
				 LEFT JOIN {$t_cats} c ON c.id = v.source_category_id
				 WHERE v.visit_date BETWEEN %s AND %s
				 GROUP BY cat_id, name, color, channel
				 ORDER BY real_visitors DESC, all_visitors DESC
				 LIMIT 10",
				$win['start'],
				$win['end']
			),
			ARRAY_A
		);

		// Top Pages & Projects.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$pages = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT vw.path, vw.object_type, vw.object_id,
					COUNT(*) AS all_views,
					SUM(CASE WHEN v.is_real = 1 THEN 1 ELSE 0 END) AS real_views,
					COUNT(DISTINCT CASE WHEN v.is_real = 1 THEN v.id ELSE NULL END) AS real_visitors,
					COALESCE(AVG(CASE WHEN vw.dwell_seconds > 0 THEN vw.dwell_seconds ELSE NULL END), 0) AS avg_dwell
				 FROM {$t_views} vw
				 INNER JOIN {$t_vis} v ON v.id = vw.visitor_id
				 WHERE vw.visit_date BETWEEN %s AND %s
				 GROUP BY vw.path, vw.object_type, vw.object_id
				 ORDER BY real_views DESC, all_views DESC
				 LIMIT 10",
				$win['start'],
				$win['end']
			),
			ARRAY_A
		);

		// All countries (unbounded for interactive world map; top 10 slice for sidebar list).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$all_countries = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT UPPER(country_code) AS country_code,
					COUNT(*) AS all_visitors,
					SUM(CASE WHEN is_real = 1 THEN 1 ELSE 0 END) AS real_visitors
				 FROM {$t_vis}
				 WHERE visit_date BETWEEN %s AND %s AND country_code != ''
				 GROUP BY UPPER(country_code)
				 ORDER BY real_visitors DESC, all_visitors DESC",
				$win['start'],
				$win['end']
			),
			ARRAY_A
		);
		$countries = array_slice( (array) $all_countries, 0, 10 );

		// Traffic channels summary.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$channel_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT COALESCE(NULLIF(c.channel, ''), NULLIF(v.source_channel, ''), 'direct') AS channel,
					COUNT(DISTINCT v.source_category_id) AS cat_count,
					COUNT(*) AS all_visitors,
					SUM(CASE WHEN v.is_real = 1 THEN 1 ELSE 0 END) AS real_visitors,
					COALESCE(SUM(v.hits), 0) AS all_views,
					COALESCE(SUM(CASE WHEN v.is_real = 1 THEN v.hits ELSE 0 END), 0) AS real_views,
					COALESCE(AVG(CASE WHEN v.is_real = 1 AND v.total_dwell > 0 THEN v.total_dwell ELSE NULL END), 0) AS avg_dwell
				 FROM {$t_vis} v
				 LEFT JOIN {$t_cats} c ON c.id = v.source_category_id
				 WHERE v.visit_date BETWEEN %s AND %s
				 GROUP BY channel
				 ORDER BY real_visitors DESC, all_visitors DESC",
				$win['start'],
				$win['end']
			),
			ARRAY_A
		);
		$channels = array();
		foreach ( (array) $channel_rows as $cr ) {
			$meta       = self::channel_meta( (string) $cr['channel'] );
			$channels[] = array_merge(
				$cr,
				array(
					'channel' => $meta['slug'],
					'label'   => $meta['label'],
					'color'   => $meta['color'],
				)
			);
		}

		// Devices (real vs all).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$devices = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT device_type,
					COUNT(*) AS all_visitors,
					SUM(CASE WHEN is_real = 1 THEN 1 ELSE 0 END) AS real_visitors
				 FROM {$t_vis}
				 WHERE visit_date BETWEEN %s AND %s
				 GROUP BY device_type
				 ORDER BY real_visitors DESC, all_visitors DESC",
				$win['start'],
				$win['end']
			),
			ARRAY_A
		);

		return array(
			'window'        => $win,
			'kpis'          => array(
				'real_visitors'   => $real_v,
				'all_visitors'    => $all_v,
				'filtered_out'    => max( 0, $gran_v - $real_v ),
				'real_views'      => $real_vw,
				'all_views'       => $all_vw,
				'real_rate'       => $real_rate,
				'real_view_rate'  => $real_view_rate,
				'avg_real_dwell'  => $avg_real_dwell,
				'avg_real_scroll' => $avg_real_scroll,
				'events_count'    => $ev_cnt,
				'online_now'      => self::get_online_count( 5 ),
				'legacy_visitors' => (int) ( $cur_sum['legacy_visitors'] ?? 0 ),
				'legacy_views'    => (int) ( $cur_sum['legacy_views'] ?? 0 ),
				'prev_real_vis'   => $prev_real_v,
				'prev_all_vis'    => $prev_all_v,
				'prev_real_views' => $prev_real_vw,
				'prev_all_views'  => $prev_all_vw,
			),
			'series'        => $series,
			'sources'       => (array) $sources,
			'channels'      => $channels,
			'pages'         => (array) $pages,
			'countries'     => $countries,
			'all_countries' => (array) $all_countries,
			'devices'       => (array) $devices,
		);
	}

	/**
	 * Fetch paginated visitors list with Real/All/Filtered filtering.
	 *
	 * @param array<string,mixed> $args Filter arguments.
	 * @return array{rows:array<int,array<string,mixed>>,total:int,real_total:int,all_total:int,page:int,per_page:int}
	 */
	public static function get_visitors( array $args = array() ): array {
		global $wpdb;
		require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-schema.php';

		$t_vis   = Schema::table( 'visitors' );
		$t_cats  = Schema::table( 'categories' );
		$t_ev    = Schema::table( 'events' );

		$filter   = (string) ( $args['filter'] ?? 'real' ); // real | all | filtered
		$cat_id   = isset( $args['category_id'] ) ? (int) $args['category_id'] : 0;
		$channel  = sanitize_key( (string) ( $args['channel'] ?? '' ) );
		$country  = strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) ( $args['country'] ?? '' ) ) );
		$device   = sanitize_key( (string) ( $args['device'] ?? '' ) );
		$search   = trim( (string) ( $args['search'] ?? '' ) );
		$range    = (string) ( $args['range'] ?? 'all' );
		$from     = (string) ( $args['from'] ?? '' );
		$to       = (string) ( $args['to'] ?? '' );
		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );
		$per_page = max( 10, min( 100, (int) ( $args['per_page'] ?? 30 ) ) );
		$offset   = ( $page - 1 ) * $per_page;

		$win = self::resolve_range( $range, $from, $to );

		$base_where  = array( 'v.visit_date BETWEEN %s AND %s' );
		$base_params = array( $win['start'], $win['end'] );

		if ( $cat_id > 0 ) {
			$base_where[]  = 'v.source_category_id = %d';
			$base_params[] = $cat_id;
		}
		$allowed_channels = array( 'direct', 'social', 'search', 'link_tag', 'ai', 'referral', 'custom' );
		if ( '' !== $channel && in_array( $channel, $allowed_channels, true ) ) {
			$base_where[]  = 'v.source_channel = %s';
			$base_params[] = $channel;
		}
		if ( 2 === strlen( $country ) ) {
			$base_where[]  = 'UPPER(v.country_code) = %s';
			$base_params[] = $country;
		}
		if ( '' !== $device && in_array( $device, array( 'desktop', 'mobile', 'tablet', 'unknown' ), true ) ) {
			$base_where[]  = 'v.device_type = %s';
			$base_params[] = $device;
		}
		if ( '' !== $search ) {
			$like          = '%' . $wpdb->esc_like( $search ) . '%';
			$base_where[]  = '(v.visitor_hash LIKE %s OR v.referrer_domain LIKE %s OR v.link_tag_val LIKE %s OR v.entry_path LIKE %s OR v.city LIKE %s OR v.source_label LIKE %s)';
			$base_params[] = $like;
			$base_params[] = $like;
			$base_params[] = $like;
			$base_params[] = $like;
			$base_params[] = $like;
			$base_params[] = $like;
		}

		$base_sql = implode( ' AND ', $base_where );

		// Overall counts matching base filters (always show both Real and All counts in pills).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$cnt_row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(*) AS all_total, SUM(CASE WHEN v.is_real = 1 THEN 1 ELSE 0 END) AS real_total FROM {$t_vis} v WHERE {$base_sql}",
				...$base_params
			),
			ARRAY_A
		);
		$all_total  = (int) ( $cnt_row['all_total'] ?? 0 );
		$real_total = (int) ( $cnt_row['real_total'] ?? 0 );

		$where  = $base_where;
		$params = $base_params;
		if ( 'real' === $filter ) {
			$where[] = 'v.is_real = 1';
			$total   = $real_total;
		} elseif ( 'filtered' === $filter ) {
			$where[] = 'v.is_real = 0';
			$total   = max( 0, $all_total - $real_total );
		} else {
			$total = $all_total;
		}

		$where_sql = implode( ' AND ', $where );
		$params[]  = $per_page;
		$params[]  = $offset;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT v.*, COALESCE(c.name, v.source_label) AS cat_name, COALESCE(c.color, '#64748b') AS cat_color,
				 (SELECT COUNT(*) FROM {$t_ev} e WHERE e.visitor_id = v.id) AS events_cnt
				 FROM {$t_vis} v
				 LEFT JOIN {$t_cats} c ON c.id = v.source_category_id
				 WHERE {$where_sql}
				 ORDER BY v.last_seen DESC, v.id DESC
				 LIMIT %d OFFSET %d",
				...$params
			),
			ARRAY_A
		);

		return array(
			'window'     => $win,
			'rows'       => (array) $rows,
			'total'      => $total,
			'real_total' => $real_total,
			'all_total'  => $all_total,
			'page'       => $page,
			'per_page'   => $per_page,
		);
	}

	/**
	 * Fetch chronological pageviews and events for a single visitor hash row.
	 *
	 * @param int $visitor_id Visitor row ID.
	 * @return array{visitor:array<string,mixed>|null,views:array<int,array<string,mixed>>,events:array<int,array<string,mixed>>}
	 */
	public static function get_visitor_journey( int $visitor_id ): array {
		global $wpdb;
		require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-schema.php';

		$t_vis   = Schema::table( 'visitors' );
		$t_views = Schema::table( 'views' );
		$t_ev    = Schema::table( 'events' );
		$t_cats  = Schema::table( 'categories' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$visitor = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT v.*, COALESCE(c.name, v.source_label) AS cat_name, COALESCE(c.color, '#64748b') AS cat_color
				 FROM {$t_vis} v
				 LEFT JOIN {$t_cats} c ON c.id = v.source_category_id
				 WHERE v.id = %d",
				$visitor_id
			),
			ARRAY_A
		);

		if ( ! $visitor ) {
			return array(
				'visitor' => null,
				'views'   => array(),
				'events'  => array(),
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$views = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, object_id, object_type, path, query_string, dwell_seconds, scroll_pct, viewed_at
				 FROM {$t_views}
				 WHERE visitor_id = %d
				 ORDER BY viewed_at ASC, id ASC",
				$visitor_id
			),
			ARRAY_A
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$events = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, event_type, label, target_url, source_path, created_at
				 FROM {$t_ev}
				 WHERE visitor_id = %d
				 ORDER BY created_at ASC, id ASC",
				$visitor_id
			),
			ARRAY_A
		);

		return array(
			'visitor' => $visitor,
			'views'   => (array) $views,
			'events'  => (array) $events,
		);
	}

	/**
	 * Fetch sources, link tags, and raw referrers breakdown.
	 *
	 * @param string $range Range preset.
	 * @param string $from  Optional YYYY-MM-DD start date.
	 * @param string $to    Optional YYYY-MM-DD end date.
	 * @return array<string,mixed>
	 */
	public static function get_sources_report( string $range = 'all', string $from = '', string $to = '' ): array {
		global $wpdb;
		require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-schema.php';
		require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-classifier.php';

		$win    = self::resolve_range( $range, $from, $to );
		$t_vis  = Schema::table( 'visitors' );
		$t_cats = Schema::table( 'categories' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$by_cat = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT c.id, c.slug, c.name, c.channel, c.color, c.priority, c.is_auto, c.rules_json,
					COUNT(v.id) AS all_visitors,
					SUM(CASE WHEN v.is_real = 1 THEN 1 ELSE 0 END) AS real_visitors,
					COALESCE(SUM(v.hits), 0) AS all_views,
					COALESCE(SUM(CASE WHEN v.is_real = 1 THEN v.hits ELSE 0 END), 0) AS real_views,
					COALESCE(AVG(CASE WHEN v.is_real = 1 AND v.total_dwell > 0 THEN v.total_dwell ELSE NULL END), 0) AS avg_dwell
				 FROM {$t_cats} c
				 LEFT JOIN {$t_vis} v ON v.source_category_id = c.id AND v.visit_date BETWEEN %s AND %s
				 GROUP BY c.id
				 ORDER BY real_visitors DESC, all_visitors DESC, c.priority ASC",
				$win['start'],
				$win['end']
			),
			ARRAY_A
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$by_tag = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT v.link_tag_key, v.link_tag_val, COALESCE(c.name, v.source_label) AS cat_name, COALESCE(c.color, '#64748b') AS cat_color,
					COUNT(*) AS all_visitors,
					SUM(CASE WHEN v.is_real = 1 THEN 1 ELSE 0 END) AS real_visitors,
					COALESCE(SUM(v.hits), 0) AS all_views,
					COALESCE(SUM(CASE WHEN v.is_real = 1 THEN v.hits ELSE 0 END), 0) AS real_views
				 FROM {$t_vis} v
				 LEFT JOIN {$t_cats} c ON c.id = v.source_category_id
				 WHERE v.visit_date BETWEEN %s AND %s AND v.link_tag_val != ''
				 GROUP BY v.link_tag_key, v.link_tag_val, cat_name, cat_color
				 ORDER BY real_visitors DESC, all_visitors DESC
				 LIMIT 40",
				$win['start'],
				$win['end']
			),
			ARRAY_A
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$by_ref = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT v.referrer_domain, v.referrer_raw, COALESCE(c.name, v.source_label) AS cat_name, COALESCE(c.color, '#64748b') AS cat_color,
					COUNT(*) AS all_visitors,
					SUM(CASE WHEN v.is_real = 1 THEN 1 ELSE 0 END) AS real_visitors
				 FROM {$t_vis} v
				 LEFT JOIN {$t_cats} c ON c.id = v.source_category_id
				 WHERE v.visit_date BETWEEN %s AND %s AND v.referrer_domain != ''
				 GROUP BY v.referrer_domain, v.referrer_raw, cat_name, cat_color
				 ORDER BY real_visitors DESC, all_visitors DESC
				 LIMIT 40",
				$win['start'],
				$win['end']
			),
			ARRAY_A
		);

		// Aggregate visitors by channel.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$by_channel_raw = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT COALESCE(NULLIF(c.channel, ''), NULLIF(v.source_channel, ''), 'direct') AS channel,
					COUNT(DISTINCT c.id) AS cat_count,
					COUNT(v.id) AS all_visitors,
					SUM(CASE WHEN v.is_real = 1 THEN 1 ELSE 0 END) AS real_visitors,
					COALESCE(SUM(v.hits), 0) AS all_views,
					COALESCE(SUM(CASE WHEN v.is_real = 1 THEN v.hits ELSE 0 END), 0) AS real_views,
					COALESCE(AVG(CASE WHEN v.is_real = 1 AND v.total_dwell > 0 THEN v.total_dwell ELSE NULL END), 0) AS avg_dwell
				 FROM {$t_vis} v
				 LEFT JOIN {$t_cats} c ON c.id = v.source_category_id
				 WHERE v.visit_date BETWEEN %s AND %s
				 GROUP BY channel
				 ORDER BY real_visitors DESC, all_visitors DESC",
				$win['start'],
				$win['end']
			),
			ARRAY_A
		);
		$channels = array();
		foreach ( (array) $by_channel_raw as $cr ) {
			$meta       = self::channel_meta( (string) $cr['channel'] );
			$channels[] = array_merge(
				$cr,
				array(
					'channel' => $meta['slug'],
					'label'   => $meta['label'],
					'color'   => $meta['color'],
				)
			);
		}

		// Also include registered channels with 0 visits so users see full structure.
		$seen_channels = array_column( $channels, 'channel' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$cat_channel_counts = $wpdb->get_results( "SELECT channel, COUNT(*) AS cnt FROM {$t_cats} GROUP BY channel", ARRAY_A );
		$cat_cnt_map        = array();
		foreach ( (array) $cat_channel_counts as $ccr ) {
			$cat_cnt_map[ (string) $ccr['channel'] ] = (int) $ccr['cnt'];
		}
		foreach ( $channels as &$ch_ref ) {
			$ch_ref['cat_count'] = $cat_cnt_map[ $ch_ref['channel'] ] ?? (int) $ch_ref['cat_count'];
		}
		unset( $ch_ref );
		foreach ( $cat_cnt_map as $ch_slug => $cnt ) {
			if ( ! in_array( $ch_slug, $seen_channels, true ) ) {
				$meta       = self::channel_meta( $ch_slug );
				$channels[] = array(
					'channel'       => $meta['slug'],
					'label'         => $meta['label'],
					'color'         => $meta['color'],
					'cat_count'     => $cnt,
					'all_visitors'  => 0,
					'real_visitors' => 0,
					'all_views'     => 0,
					'real_views'    => 0,
					'avg_dwell'     => 0,
				);
			}
		}

		return array(
			'window'        => $win,
			'channels'      => $channels,
			'categories'    => (array) $by_cat,
			'link_tags'     => (array) $by_tag,
			'raw_referrers' => (array) $by_ref,
		);
	}

	/**
	 * Fetch pages & dynamic post-type content metrics.
	 *
	 * @param string $range     Range preset.
	 * @param string $post_type Optional object_type filter.
	 * @param string $from      Optional YYYY-MM-DD start date.
	 * @param string $to        Optional YYYY-MM-DD end date.
	 * @return array<string,mixed>
	 */
	public static function get_pages_report( string $range = 'all', string $post_type = '', string $from = '', string $to = '' ): array {
		global $wpdb;
		require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-schema.php';

		$win     = self::resolve_range( $range, $from, $to );
		$t_views = Schema::table( 'views' );
		$t_vis   = Schema::table( 'visitors' );
		$t_cats  = Schema::table( 'categories' );

		$where  = array( 'vw.visit_date BETWEEN %s AND %s' );
		$params = array( $win['start'], $win['end'] );
		if ( '' !== $post_type ) {
			$where[]  = 'vw.object_type = %s';
			$params[] = sanitize_key( $post_type );
		}
		$where_sql = implode( ' AND ', $where );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT vw.path, vw.object_type, MAX(vw.object_id) AS object_id,
					COUNT(*) AS all_views,
					SUM(CASE WHEN v.is_real = 1 THEN 1 ELSE 0 END) AS real_views,
					COUNT(DISTINCT v.id) AS all_visitors,
					COUNT(DISTINCT CASE WHEN v.is_real = 1 THEN v.id ELSE NULL END) AS real_visitors,
					COALESCE(AVG(CASE WHEN vw.dwell_seconds > 0 THEN vw.dwell_seconds ELSE NULL END), 0) AS avg_dwell,
					COALESCE(AVG(CASE WHEN vw.scroll_pct > 0 THEN vw.scroll_pct ELSE NULL END), 0) AS avg_scroll
				 FROM {$t_views} vw
				 INNER JOIN {$t_vis} v ON v.id = vw.visitor_id
				 WHERE {$where_sql}
				 GROUP BY vw.path, vw.object_type
				 ORDER BY real_views DESC, all_views DESC
				 LIMIT 100",
				...$params
			),
			ARRAY_A
		);

		// Lookup top source category only for the displayed top paths.
		$paths       = array_values( array_unique( array_filter( array_column( (array) $rows, 'path' ) ) ) );
		$top_src_map = array();
		if ( ! empty( $paths ) ) {
			$path_placeholders = implode( ',', array_fill( 0, count( $paths ), '%s' ) );
			$src_params        = array_merge( array( $win['start'], $win['end'] ), $paths );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$top_src_rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT vw.path, COALESCE(c.name, v.source_label) AS cat_name, COALESCE(c.color, '#64748b') AS cat_color, COUNT(*) AS cnt
					 FROM {$t_views} vw
					 INNER JOIN {$t_vis} v ON v.id = vw.visitor_id
					 LEFT JOIN {$t_cats} c ON c.id = v.source_category_id
					 WHERE vw.visit_date BETWEEN %s AND %s AND vw.path IN ({$path_placeholders})
					 GROUP BY vw.path, cat_name, cat_color
					 ORDER BY vw.path ASC, cnt DESC",
					...$src_params
				),
				ARRAY_A
			);
			foreach ( (array) $top_src_rows as $tr ) {
				if ( ! isset( $top_src_map[ $tr['path'] ] ) ) {
					$top_src_map[ $tr['path'] ] = array(
						'name'  => (string) $tr['cat_name'],
						'color' => (string) $tr['cat_color'],
					);
				}
			}
		}

		// Build dynamic ordered object types: home -> published public post types -> remaining view types.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$db_types      = (array) $wpdb->get_col( "SELECT DISTINCT object_type FROM {$t_views} WHERE object_type != '' ORDER BY object_type ASC" );
		$pub_types     = self::get_public_post_types( true );
		$ordered_types = array();

		if ( in_array( 'home', $db_types, true ) ) {
			$ordered_types[] = 'home';
		}
		foreach ( array_keys( $pub_types ) as $pt_slug ) {
			if ( ! in_array( $pt_slug, $ordered_types, true ) ) {
				$ordered_types[] = $pt_slug;
			}
		}
		foreach ( $db_types as $dt ) {
			if ( ! in_array( $dt, $ordered_types, true ) ) {
				$ordered_types[] = (string) $dt;
			}
		}

		// Lookup top external referrer per 404 path (helps spot broken inbound links).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$err_ref_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT vw.path, v.referrer_domain, v.referrer_raw, COUNT(*) AS cnt
				 FROM {$t_views} vw
				 INNER JOIN {$t_vis} v ON v.id = vw.visitor_id
				 WHERE vw.visit_date BETWEEN %s AND %s AND vw.object_type = '404' AND v.referrer_domain != ''
				 GROUP BY vw.path, v.referrer_domain, v.referrer_raw
				 ORDER BY vw.path ASC, cnt DESC",
				$win['start'],
				$win['end']
			),
			ARRAY_A
		);
		$err_ref_map  = array();
		foreach ( (array) $err_ref_rows as $er ) {
			if ( ! isset( $err_ref_map[ $er['path'] ] ) ) {
				$err_ref_map[ $er['path'] ] = array(
					'domain' => (string) $er['referrer_domain'],
					'raw'    => (string) $er['referrer_raw'],
					'count'  => (int) $er['cnt'],
				);
			}
		}

		return array(
			'window'          => $win,
			'rows'            => (array) $rows,
			'top_sources'     => $top_src_map,
			'error_referrers' => $err_ref_map,
			'types'           => $ordered_types,
		);
	}

	/**
	 * Fetch events (outbound links, downloads, CF7 submissions).
	 *
	 * @param string $range Range preset.
	 * @param string $from  Optional YYYY-MM-DD start date.
	 * @param string $to    Optional YYYY-MM-DD end date.
	 * @return array<string,mixed>
	 */
	public static function get_events_report( string $range = '30d', string $from = '', string $to = '' ): array {
		global $wpdb;
		require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-schema.php';

		$win    = self::resolve_range( $range, $from, $to );
		$t_ev   = Schema::table( 'events' );
		$t_vis  = Schema::table( 'visitors' );
		$t_cats = Schema::table( 'categories' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$summary = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT event_type, COUNT(*) AS cnt FROM {$t_ev} WHERE visit_date BETWEEN %s AND %s GROUP BY event_type",
				$win['start'],
				$win['end']
			),
			ARRAY_A
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$recent = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT e.*, v.visitor_hash, COALESCE(c.name, v.source_label) AS cat_name, COALESCE(c.color, '#64748b') AS cat_color
				 FROM {$t_ev} e
				 INNER JOIN {$t_vis} v ON v.id = e.visitor_id
				 LEFT JOIN {$t_cats} c ON c.id = v.source_category_id
				 WHERE e.visit_date BETWEEN %s AND %s
				 ORDER BY e.created_at DESC
				 LIMIT 100",
				$win['start'],
				$win['end']
			),
			ARRAY_A
		);

		return array(
			'window'  => $win,
			'summary' => (array) $summary,
			'recent'  => (array) $recent,
		);
	}

	/**
	 * Compact summary cached for 60s for the WordPress Admin Bar.
	 *
	 * @return array<string,mixed>
	 */
	public static function get_admin_bar_stats(): array {
		$cached = get_transient( 'quietpulse_admin_bar_stats' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		global $wpdb;
		require_once QUIETPULSE_PLUGIN_DIR . 'includes/class-schema.php';

		$today     = current_time( 'Y-m-d' );
		$yesterday = gmdate( 'Y-m-d', strtotime( $today . ' -1 day' ) );
		$d7        = gmdate( 'Y-m-d', strtotime( $today . ' -6 days' ) );
		$d30       = gmdate( 'Y-m-d', strtotime( $today . ' -29 days' ) );

		$t_daily = Schema::table( 'daily_stats' );
		$t_vis   = Schema::table( 'visitors' );
		$t_cats  = Schema::table( 'categories' );

		$fetch = static function ( string $s, string $e ) use ( $wpdb, $t_daily ): array {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$row = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT COALESCE(SUM(real_visitors),0) AS rv, COALESCE(SUM(all_visitors),0) AS av, COALESCE(SUM(real_views),0) AS rvw, COALESCE(SUM(all_views),0) AS avw FROM {$t_daily} WHERE stat_date BETWEEN %s AND %s",
					$s,
					$e
				),
				ARRAY_A
			);
			return array(
				'rv'  => (int) ( $row['rv'] ?? 0 ),
				'av'  => (int) ( $row['av'] ?? 0 ),
				'rvw' => (int) ( $row['rvw'] ?? 0 ),
				'avw' => (int) ( $row['avw'] ?? 0 ),
			);
		};

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$top_src = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COALESCE(c.name, v.source_label) AS name, COUNT(*) AS cnt
				 FROM {$t_vis} v
				 LEFT JOIN {$t_cats} c ON c.id = v.source_category_id
				 WHERE v.visit_date BETWEEN %s AND %s AND v.is_real = 1
				 GROUP BY name ORDER BY cnt DESC LIMIT 1",
				$d30,
				$today
			),
			ARRAY_A
		);

		$stats = array(
			'online_now' => self::get_online_count( 5 ),
			'today'      => $fetch( $today, $today ),
			'yesterday'  => $fetch( $yesterday, $yesterday ),
			'last_7d'    => $fetch( $d7, $today ),
			'last_30d'   => $fetch( $d30, $today ),
			'top_source' => $top_src ? (string) $top_src['name'] : ' – ',
		);

		set_transient( 'quietpulse_admin_bar_stats', $stats, 60 );
		return $stats;
	}
}
